<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Session state, credit ledger and plan clock tests.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Session state, credit ledger and plan clock tests.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class session_test extends \advanced_testcase {

    /**
     * Screen sharing is ignored when the quiz requires Safe Exam Browser.
     *
     * @covers ::quizaccess_quizproctoring_quiz_requires_seb
     * @covers ::quizaccess_quizproctoring_effective_settings
     * @covers ::quizaccess_quizproctoring_screenshare_only_enabled
     */
    public function test_screenshare_disabled_when_seb_required(): void {
        global $DB;
        $this->resetAfterTest();

        $withshare = $this->quiz_row();
        $withshare->enablescreenshare = 1;
        $withshare->screenshareonly = 1;
        $DB->update_record('quizaccess_quizproctoring', $withshare);

        $this->assertFalse(quizaccess_quizproctoring_quiz_requires_seb($withshare->quizid));
        $this->assertTrue(quizaccess_quizproctoring_screenshare_only_enabled($withshare->quizid));
        $effective = quizaccess_quizproctoring_effective_settings($withshare);
        $this->assertSame(1, (int) $effective->enablescreenshare);
        $this->assertSame(1, (int) $effective->screenshareonly);

        if (!$DB->get_manager()->table_exists('quizaccess_seb_quizsettings')) {
            $this->markTestSkipped('quizaccess_seb is not installed');
        }

        $sebquiz = $this->quiz_row();
        $sebquiz->enablescreenshare = 1;
        $sebquiz->screenshareonly = 1;
        $DB->update_record('quizaccess_quizproctoring', $sebquiz);
        $cm = get_coursemodule_from_instance('quiz', $sebquiz->quizid, 0, false, MUST_EXIST);
        $DB->insert_record('quizaccess_seb_quizsettings', (object) [
            'quizid' => $sebquiz->quizid,
            'cmid' => $cm->id,
            'templateid' => 0,
            'requiresafeexambrowser' => 1,
            'usermodified' => 2,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $this->assertTrue(quizaccess_quizproctoring_quiz_requires_seb($sebquiz->quizid));
        $this->assertFalse(quizaccess_quizproctoring_screenshare_only_enabled($sebquiz->quizid));
        $effective = quizaccess_quizproctoring_effective_settings($sebquiz);
        $this->assertSame(0, (int) $effective->enablescreenshare);
        $this->assertSame(0, (int) $effective->screenshareonly);
    }

    /**
     * Screen sharing only bills as monitor. An unknown mode falls back to monitor.
     *
     * @covers ::quizaccess_quizproctoring_session_mode
     */
    public function test_session_mode(): void {
        $this->assertSame('monitor', quizaccess_quizproctoring_session_mode(null));
        $this->assertSame('verify_later', quizaccess_quizproctoring_session_mode((object) [
            'proctoringmode' => 'verify_later',
        ]));
        $this->assertSame('monitor', quizaccess_quizproctoring_session_mode((object) [
            'proctoringmode' => 'verify_live',
            'screenshareonly' => 1,
        ]));
        $this->assertSame('monitor', quizaccess_quizproctoring_session_mode((object) [
            'proctoringmode' => 'other',
        ]));
    }

    /**
     * Credit prices match the plan table.
     *
     * @covers ::quizaccess_quizproctoring_mode_credit_cost
     */
    public function test_credit_cost(): void {
        $this->assertSame(1, quizaccess_quizproctoring_mode_credit_cost('monitor'));
        $this->assertSame(3, quizaccess_quizproctoring_mode_credit_cost('verify_later'));
        $this->assertSame(5, quizaccess_quizproctoring_mode_credit_cost('verify_live'));
        $this->assertSame(1, quizaccess_quizproctoring_mode_credit_cost('other'));
    }

    /**
     * A negative balance is overdraft text. A positive balance is remaining/total.
     *
     * @covers ::quizaccess_quizproctoring_format_balance
     */
    public function test_format_balance(): void {
        $this->assertSame('40/100', quizaccess_quizproctoring_format_balance(40, 100));
        $this->assertSame(
            get_string('sessionoverdraft', 'quizaccess_quizproctoring', 5),
            quizaccess_quizproctoring_format_balance(-5, 100)
        );
    }

    /**
     * Millisecond plan timestamps are stored as seconds. A missing clock is zero.
     *
     * @covers ::quizaccess_quizproctoring_normalize_plan_timestamp
     * @covers ::quizaccess_quizproctoring_get_plan_expiry_timestamp
     */
    public function test_plan_expiry_clock(): void {
        $this->resetAfterTest();
        $this->assertSame(0, quizaccess_quizproctoring_normalize_plan_timestamp(0));
        $this->assertSame(1700000000, quizaccess_quizproctoring_normalize_plan_timestamp(1700000000));
        $this->assertSame(1700000000, quizaccess_quizproctoring_normalize_plan_timestamp(1700000000000));

        set_config('getplanexpiry', 1700000000, 'quizaccess_quizproctoring');
        $this->assertSame(1700000000, quizaccess_quizproctoring_get_plan_expiry_timestamp([]));
        $this->assertSame(1800000000, quizaccess_quizproctoring_get_plan_expiry_timestamp([
            'expiryTimestamp' => 1800000000000,
        ]));
    }

    /**
     * No decision means analyse. Paused, or proctored = 0, means do not.
     *
     * @covers ::quizaccess_quizproctoring_should_analyse_attempt
     * @covers ::quizaccess_quizproctoring_attempt_has_session_decision
     */
    public function test_session_state_gates_analysis(): void {
        global $DB;
        $this->resetAfterTest();
        $quiz = $this->quiz_row();

        $this->assertTrue(quizaccess_quizproctoring_should_analyse_attempt(0));
        $this->assertTrue(quizaccess_quizproctoring_should_analyse_attempt(4401));
        $this->assertFalse(quizaccess_quizproctoring_attempt_has_session_decision(4401));

        $this->session_row($quiz->quizid, 4401, 'proctored', 1);
        $this->assertTrue(quizaccess_quizproctoring_should_analyse_attempt(4401));

        $DB->set_field('quizaccess_quizproctoring_ma', 'proctoringstate', 'paused', ['attemptid' => 4401]);
        $this->assertFalse(quizaccess_quizproctoring_should_analyse_attempt(4401));

        $DB->set_field('quizaccess_quizproctoring_ma', 'proctoringstate', 'proctored', ['attemptid' => 4401]);
        $DB->set_field('quizaccess_quizproctoring_ma', 'proctored', 0, ['attemptid' => 4401]);
        $this->assertFalse(quizaccess_quizproctoring_should_analyse_attempt(4401));
        $this->assertTrue(quizaccess_quizproctoring_attempt_has_session_decision(4401));
    }

    /**
     * The upload ticket expiry is stored as unix time, and a second decision updates the same row.
     *
     * @covers ::quizaccess_quizproctoring_save_session_decision
     */
    public function test_save_session_decision_keeps_upload_clock(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $quiz = $this->quiz_row();
        $expires = '2030-01-15T12:00:00Z';

        quizaccess_quizproctoring_save_session_decision($user->id, $quiz->quizid, 5501, [
            'state' => 'proctored',
            'proctored' => true,
            'sessionId' => 'sess1',
            'reason' => '',
            'mode' => 'verify_later',
            'credits' => 3,
            'uploadSessionId' => 'up1',
            'uploadToken' => 'ticket',
            'uploadExpiresAt' => $expires,
        ]);

        $row = $DB->get_record('quizaccess_quizproctoring_ma', ['attemptid' => 5501], '*', MUST_EXIST);
        $this->assertSame('proctored', $row->proctoringstate);
        $this->assertSame(1, (int) $row->proctored);
        $this->assertSame(3, (int) $row->sessioncredits);
        $this->assertSame(strtotime($expires), (int) $row->uploadexpires);
        $this->assertSame('ticket', $row->uploadtoken);
        $this->assertGreaterThan(time(), (int) $row->uploadexpires);

        quizaccess_quizproctoring_save_session_decision($user->id, $quiz->quizid, 5501, [
            'state' => 'paused',
            'proctored' => false,
            'sessionId' => 'sess1',
            'reason' => 'credits_exhausted',
            'mode' => 'verify_later',
            'uploadExpiresAt' => '2020-01-01T00:00:00Z',
        ]);

        $rows = $DB->get_records('quizaccess_quizproctoring_ma', ['attemptid' => 5501]);
        $this->assertCount(1, $rows);
        $updated = reset($rows);
        $this->assertSame('paused', $updated->proctoringstate);
        $this->assertLessThan(time(), (int) $updated->uploadexpires);
    }

    /**
     * A subscription session is charged once. Running out pauses that attempt and leaves the balance.
     *
     * @covers ::quizaccess_quizproctoring_subscription_session_charge
     */
    public function test_subscription_ledger(): void {
        $this->resetAfterTest();
        $settings = $this->quiz_row('verify_live');
        set_config('getplansubscriptioncredits', 1, 'quizaccess_quizproctoring');
        set_config('getplancredits', 10, 'quizaccess_quizproctoring');
        set_config('getplandisplay', json_encode(['remainingCredits' => 10]), 'quizaccess_quizproctoring');

        $this->assertNull(quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'credit',
        ]));
        $this->assertNull(quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'subscription',
            'preview' => true,
        ]));

        $charged = quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'subscription',
        ]);
        $this->assertSame('verify_live', $charged['sessionmode']);
        $this->assertSame(5, $charged['sessioncredits']);
        $this->assertSame(5, (int) get_config('quizaccess_quizproctoring', 'getplancredits'));
        $display = quizaccess_quizproctoring_get_plan_display();
        $this->assertSame(5, (int) $display['remainingCredits']);

        $existing = (object) [
            'sessionmode' => 'verify_live',
            'sessioncredits' => 5,
            'proctoringstate' => 'proctored',
            'proctored' => 1,
            'proctoringreason' => '',
        ];
        $again = quizaccess_quizproctoring_subscription_session_charge($settings->quizid, $existing, [
            'planCategory' => 'subscription',
        ]);
        $this->assertSame(5, $again['sessioncredits']);
        $this->assertSame(5, (int) get_config('quizaccess_quizproctoring', 'getplancredits'));

        set_config('getplancredits', 2, 'quizaccess_quizproctoring');
        $paused = quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'subscription',
        ]);
        $this->assertSame('paused', $paused['proctoringstate']);
        $this->assertSame(0, $paused['proctored']);
        $this->assertSame(0, $paused['sessioncredits']);
        $this->assertSame('credits_exhausted', $paused['proctoringreason']);
        $this->assertSame(2, (int) get_config('quizaccess_quizproctoring', 'getplancredits'));
    }

    /**
     * Create the quiz settings row the ledger reads.
     *
     * @param string $mode Proctoring mode
     * @return \stdClass
     */
    private function quiz_row(string $mode = 'monitor'): \stdClass {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $id = $DB->insert_record('quizaccess_quizproctoring', (object) [
            'quizid' => $quiz->id,
            'enableproctoring' => 1,
            'proctoringmode' => $mode,
            'enableteacherproctor' => 0,
            'storeallimages' => 0,
            'enableprofilematch' => 0,
            'enablestudentvideo' => 0,
            'enableeyecheck' => 0,
            'enableuploadidentity' => 0,
            'enableeyecheckreal' => 0,
            'enablerecordaudio' => 0,
            'enableobjectdetect' => 0,
            'enablescreenshare' => 0,
            'screenshareonly' => 0,
            'warn_on_tabswitch' => 1,
            'warn_on_facetrack' => 1,
        ]);
        return $DB->get_record('quizaccess_quizproctoring', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Store a session decision row directly.
     *
     * @param int $quizid Quiz id
     * @param int $attemptid Attempt id
     * @param string $state Session state
     * @param int $proctored Whether images should be analysed
     * @return void
     */
    private function session_row(int $quizid, int $attemptid, string $state, int $proctored): void {
        global $DB;
        $DB->insert_record('quizaccess_quizproctoring_ma', (object) [
            'userid' => 3,
            'quizid' => $quizid,
            'user_identity' => 0,
            'image_status' => 'M',
            'timecreated' => time(),
            'timemodified' => time(),
            'attemptid' => $attemptid,
            'deleted' => 0,
            'isautosubmit' => 0,
            'issubmitbyteacher' => 0,
            'iseyedisabledbyteacher' => 0,
            'warningemailtriggered' => 0,
            'proctoringstate' => $state,
            'proctored' => $proctored,
        ]);
    }
}
