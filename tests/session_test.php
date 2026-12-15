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
        $this->assertSame(
            get_string('creditoverdraft', 'quizaccess_quizproctoring', 5),
            quizaccess_quizproctoring_format_balance(-5, 100, 'creditoverdraft')
        );
    }

    /**
     * Credit plans read creditsRemaining and show overdraft when credits are spent.
     *
     * @covers ::quizaccess_quizproctoring_get_plan_credits
     * @covers ::quizaccess_quizproctoring_get_plan_overdraft
     * @covers ::quizaccess_quizproctoring_format_credit_balance
     * @covers ::quizaccess_quizproctoring_format_overdraft_credits
     * @covers ::quizaccess_quizproctoring_plan_credits_status_html
     * @covers ::quizaccess_quizproctoring_plan_spendable_credits
     */
    public function test_credit_overdraft_balance(): void {
        $this->resetAfterTest();
        set_config('getplancredits', 0, 'quizaccess_quizproctoring');
        set_config('getplantotalcredits', 1000, 'quizaccess_quizproctoring');

        $positive = [
            'creditsRemaining' => 137,
            'totalCredits' => 1000,
            'overdraftLimit' => 100,
            'overdraft' => null,
        ];
        $this->assertSame([137, 1000], quizaccess_quizproctoring_get_plan_credits($positive));
        $this->assertSame('137/1000', quizaccess_quizproctoring_format_credit_balance($positive));
        // Remaining credits plus unused overdraft headroom.
        $this->assertSame(237, quizaccess_quizproctoring_plan_spendable_credits($positive));
        $this->assertStringContainsString(
            get_string('creditsremaining', 'quizaccess_quizproctoring'),
            quizaccess_quizproctoring_plan_credits_status_html($positive)
        );

        $zero = [
            'planType' => 'credit',
            'creditBalance' => 0,
            'totalCredits' => 1000,
            'overdraftLimit' => 100,
            'overdraft' => null,
        ];
        $this->assertSame([100, 0], quizaccess_quizproctoring_get_plan_overdraft($zero));
        $this->assertSame('0/1000', quizaccess_quizproctoring_format_credit_balance($zero));
        $this->assertSame(100, quizaccess_quizproctoring_plan_spendable_credits($zero));
        $this->assertFalse(quizaccess_quizproctoring_plan_overdraft_in_use($zero));
        set_config('getplandisplay', json_encode($zero), 'quizaccess_quizproctoring');
        $this->assertFalse(quizaccess_quizproctoring_credits_exhausted());

        $used = [
            'planType' => 'credit',
            'remainingCredits' => 0,
            'totalCredits' => 1000,
            'overdraftLimit' => 100,
            'overdraft' => 40,
        ];
        $this->assertSame('0/1000', quizaccess_quizproctoring_format_credit_balance($used));
        $this->assertSame([100, 40], quizaccess_quizproctoring_get_plan_overdraft($used));
        $this->assertTrue(quizaccess_quizproctoring_plan_overdraft_in_use($used));
        $this->assertSame(60, quizaccess_quizproctoring_plan_spendable_credits($used));
        $this->assertSame('60/100', quizaccess_quizproctoring_format_overdraft_credits($used));
        $status = quizaccess_quizproctoring_plan_credits_status_html($used);
        $this->assertStringContainsString(get_string('overdraftcredits', 'quizaccess_quizproctoring'), $status);
        $this->assertStringContainsString('60/100', $status);
        $this->assertStringContainsString('plan-overdraft-credits', $status);
        // Overdraft label contains "Credits Remaining:"; check the normal label markup is absent.
        $this->assertStringNotContainsString(
            '<strong>' . get_string('creditsremaining', 'quizaccess_quizproctoring') . '</strong>',
            $status
        );
        set_config('getplandisplay', json_encode($used), 'quizaccess_quizproctoring');
        $this->assertFalse(quizaccess_quizproctoring_credits_exhausted());

        $usedobject = [
            'planType' => 'credit',
            'creditsRemaining' => 0,
            'creditBalance' => -5,
            'totalCredits' => 5000,
            'overdraftLimit' => 100,
            'overdraft' => [
                'active' => true,
                'used' => 5,
                'limit' => 100,
                'exhausted' => false,
            ],
        ];
        $this->assertSame('0/5000', quizaccess_quizproctoring_format_credit_balance($usedobject));
        $this->assertSame([100, 5], quizaccess_quizproctoring_get_plan_overdraft($usedobject));
        $this->assertTrue(quizaccess_quizproctoring_plan_overdraft_in_use($usedobject));
        $this->assertSame(95, quizaccess_quizproctoring_plan_spendable_credits($usedobject));
        $this->assertSame('95/100', quizaccess_quizproctoring_format_overdraft_credits($usedobject));

        $exhausted = [
            'planType' => 'credit',
            'remainingCredits' => 0,
            'totalCredits' => 1000,
            'overdraftLimit' => 100,
            'overdraft' => 100,
        ];
        $this->assertSame(0, quizaccess_quizproctoring_plan_spendable_credits($exhausted));
        $this->assertSame('0/100', quizaccess_quizproctoring_format_overdraft_credits($exhausted));
        set_config('getplandisplay', json_encode($exhausted), 'quizaccess_quizproctoring');
        $this->assertTrue(quizaccess_quizproctoring_credits_exhausted());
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
     * @covers ::quizaccess_quizproctoring_store_attempt_credit_balance
     */
    public function test_subscription_ledger(): void {
        $this->resetAfterTest();
        $settings = $this->quiz_row('verify_live');
        set_config('getplansubscriptioncredits', 1, 'quizaccess_quizproctoring');
        set_config('getplancredits', 10, 'quizaccess_quizproctoring');
        set_config('getplantotalcredits', 100, 'quizaccess_quizproctoring');
        set_config('getplandisplay', json_encode(['remainingCredits' => 10]), 'quizaccess_quizproctoring');

        $this->assertNull(quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'subscription',
            'preview' => true,
        ]));
        // Unmetered / unknown plans without a credit balance stay untouched.
        unset_config('getplansubscriptioncredits', 'quizaccess_quizproctoring');
        unset_config('getplancredits', 'quizaccess_quizproctoring');
        unset_config('getplantotalcredits', 'quizaccess_quizproctoring');
        unset_config('getplandisplay', 'quizaccess_quizproctoring');
        $this->assertNull(quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'subscription',
        ]));

        set_config('getplansubscriptioncredits', 1, 'quizaccess_quizproctoring');
        set_config('getplancredits', 10, 'quizaccess_quizproctoring');
        set_config('getplantotalcredits', 100, 'quizaccess_quizproctoring');
        set_config('getplandisplay', json_encode(['remainingCredits' => 10]), 'quizaccess_quizproctoring');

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
        set_config('getplandisplay', json_encode(['remainingCredits' => 2]), 'quizaccess_quizproctoring');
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
     * Credit-plan attempts update Credits Remaining immediately for quiz settings.
     *
     * @covers ::quizaccess_quizproctoring_subscription_session_charge
     * @covers ::quizaccess_quizproctoring_decision_remaining_credits
     * @covers ::quizaccess_quizproctoring_store_attempt_credit_balance
     */
    public function test_credit_plan_ledger_updates_remaining(): void {
        $this->resetAfterTest();
        $settings = $this->quiz_row('verify_later');
        set_config('getplancredits', 20, 'quizaccess_quizproctoring');
        set_config('getplantotalcredits', 100, 'quizaccess_quizproctoring');
        set_config('getplanoverdraftlimit', 50, 'quizaccess_quizproctoring');
        set_config('getplandisplay', json_encode([
            'planType' => 'credit',
            'remainingCredits' => 20,
            'totalCredits' => 100,
            'overdraftLimit' => 50,
        ]), 'quizaccess_quizproctoring');

        $charged = quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'credit',
            'credits' => 3,
            'mode' => 'verify_later',
        ]);
        $this->assertSame('verify_later', $charged['sessionmode']);
        $this->assertSame(3, $charged['sessioncredits']);
        $this->assertSame(17, (int) get_config('quizaccess_quizproctoring', 'getplancredits'));
        $display = quizaccess_quizproctoring_get_plan_display();
        $this->assertSame(17, (int) $display['remainingCredits']);
        $this->assertSame(17, (int) $display['creditsRemaining']);

        // API remaining may lower further, but must never raise the local balance.
        $fromapi = quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'credit',
            'credits' => 3,
            'remainingCredits' => 10,
        ]);
        $this->assertSame(3, $fromapi['sessioncredits']);
        $this->assertSame(10, (int) get_config('quizaccess_quizproctoring', 'getplancredits'));

        set_config('getplancredits', 10, 'quizaccess_quizproctoring');
        set_config('getplandisplay', json_encode([
            'planType' => 'credit',
            'remainingCredits' => 10,
            'totalCredits' => 100,
            'overdraftLimit' => 50,
        ]), 'quizaccess_quizproctoring');
        quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'credit',
            'credits' => 3,
            'remainingCredits' => 99,
        ]);
        $this->assertSame(7, (int) get_config('quizaccess_quizproctoring', 'getplancredits'));
        $this->assertFalse(quizaccess_quizproctoring_credits_exhausted());
    }

    /**
     * Overdraft attempts keep adding to used credits instead of resetting them.
     *
     * @covers ::quizaccess_quizproctoring_subscription_session_charge
     * @covers ::quizaccess_quizproctoring_format_overdraft_credits
     */
    public function test_overdraft_ledger_decreases_left(): void {
        $this->resetAfterTest();
        $settings = $this->quiz_row('monitor');
        set_config('getplancredits', 0, 'quizaccess_quizproctoring');
        set_config('getplantotalcredits', 100, 'quizaccess_quizproctoring');
        set_config('getplanoverdraftlimit', 100, 'quizaccess_quizproctoring');
        set_config('getplanoverdraftused', 40, 'quizaccess_quizproctoring');
        set_config('getplandisplay', json_encode([
            'planType' => 'credit',
            'remainingCredits' => 0,
            'totalCredits' => 100,
            'overdraftLimit' => 100,
            'overdraft' => 40,
        ]), 'quizaccess_quizproctoring');

        $this->assertSame('60/100', quizaccess_quizproctoring_format_overdraft_credits(
            quizaccess_quizproctoring_get_plan_display()
        ));

        $charged = quizaccess_quizproctoring_subscription_session_charge($settings->quizid, false, [
            'planCategory' => 'credit',
            'credits' => 3,
        ]);
        $this->assertSame(3, $charged['sessioncredits']);
        $this->assertSame(-43, (int) get_config('quizaccess_quizproctoring', 'getplancredits'));
        $this->assertSame(43, (int) get_config('quizaccess_quizproctoring', 'getplanoverdraftused'));
        $this->assertSame('57/100', quizaccess_quizproctoring_format_overdraft_credits(
            quizaccess_quizproctoring_get_plan_display()
        ));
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
        // Creating the quiz already saves a disabled row; replace it with the
        // enabled settings this test needs (unique key is quizid+enableproctoring).
        $DB->delete_records('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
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
