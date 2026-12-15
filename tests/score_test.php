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
 * Scoring algorithm tests.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Scoring algorithm tests.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class score_test extends \advanced_testcase {
    /**
     * One finding of a known kind.
     *
     * @param string $kind Finding kind
     * @param int $corroborated 1 when the answer trail agreed
     * @param int $timestart Start
     * @param int $timeend End
     * @return \stdClass
     */
    private function finding(string $kind, int $corroborated = 0, int $timestart = 100, int $timeend = 100): \stdClass {
        return (object) [
            'kind' => $kind,
            'corroborated' => $corroborated,
            'severity' => 0,
            'timestart' => $timestart,
            'timeend' => $timeend,
        ];
    }

    /**
     * Each kind moves the score at most three times.
     *
     * @covers ::quizaccess_quizproctoring_score_from_findings
     */
    public function test_kind_is_capped_at_three(): void {
        $findings = [];
        for ($i = 0; $i < 4; $i++) {
            $findings[] = $this->finding('tabswitch');
        }

        $result = quizaccess_quizproctoring_score_from_findings($findings);

        // 3 points each, and the fourth tab switch is recorded but free.
        $this->assertSame(91, $result['score']);
        $this->assertSame(9, $result['deducted']);
        $this->assertSame(9, $result['perkind']['tabswitch']);
        $this->assertSame(3, $findings[3]->severity);
    }

    /**
     * A corroborated finding uses the second weight.
     *
     * @covers ::quizaccess_quizproctoring_score_from_findings
     */
    public function test_corroborated_weight(): void {
        $result = quizaccess_quizproctoring_score_from_findings([
            $this->finding('tabswitch', 1),
        ]);

        $this->assertSame(75, $result['score']);
        $this->assertSame(25, $result['deducted']);
    }

    /**
     * The score cannot go below zero.
     *
     * @covers ::quizaccess_quizproctoring_score_from_findings
     */
    public function test_score_floors_at_zero(): void {
        $findings = [];
        for ($i = 0; $i < 3; $i++) {
            $findings[] = $this->finding('facemismatch');
        }

        $result = quizaccess_quizproctoring_score_from_findings($findings);

        $this->assertSame(0, $result['score']);
        $this->assertSame(135, $result['deducted']);
    }

    /**
     * A microphone alert and an unknown kind are stored and score nothing.
     *
     * @covers ::quizaccess_quizproctoring_score_from_findings
     */
    public function test_unscored_kinds(): void {
        $result = quizaccess_quizproctoring_score_from_findings([
            $this->finding('microphoneoff'),
            $this->finding('notakind'),
        ]);

        $this->assertSame(100, $result['score']);
        $this->assertSame([], $result['perkind']);
    }

    /**
     * A failed proctor costs 50, which is the high-risk line.
     *
     * @covers ::quizaccess_quizproctoring_score_from_findings
     * @covers ::quizaccess_quizproctoring_score_level
     */
    public function test_proctor_failed_is_high_risk(): void {
        $result = quizaccess_quizproctoring_score_from_findings([
            $this->finding('proctorfailed'),
            $this->finding('tabswitch'),
        ]);

        $this->assertSame(47, $result['score']);
        $this->assertSame(50, $result['perkind']['proctorfailed']);
        $this->assertSame('serious', quizaccess_quizproctoring_score_level($result['score']));
    }

    /**
     * Teacher terminate from live proctoring uses the same finding as auto-submit.
     *
     * @covers ::quizaccess_quizproctoring_proctor_failed_reason
     * @covers ::quizaccess_quizproctoring_proctor_failed_finding
     */
    public function test_teacher_terminate_is_proctor_failed(): void {
        global $DB;
        $this->resetAfterTest();
        [$attempt] = $this->start_attempt();
        $attempt->state = 'finished';
        $attempt->timefinish = (int) $attempt->timestart + 120;
        $DB->update_record('quiz_attempts', $attempt);

        $main = $DB->get_record('quizaccess_quizproctoring_ma', [
            'attemptid' => $attempt->id,
            'deleted' => 0,
        ], '*', IGNORE_MISSING);
        if (!$main) {
            $mainid = $DB->insert_record('quizaccess_quizproctoring_ma', (object) [
                'userid' => $attempt->userid,
                'quizid' => $attempt->quiz,
                'attemptid' => $attempt->id,
                'user_identity' => 0,
                'image_status' => 'M',
                'timecreated' => time(),
                'timemodified' => time(),
                'deleted' => 0,
                'status' => '',
                'isautosubmit' => 0,
                'issubmitbyteacher' => 1,
                'iseyedisabledbyteacher' => 0,
                'warningemailtriggered' => 0,
            ]);
            $main = $DB->get_record('quizaccess_quizproctoring_ma', ['id' => $mainid], '*', MUST_EXIST);
        } else {
            $main->issubmitbyteacher = 1;
            $DB->update_record('quizaccess_quizproctoring_ma', $main);
        }

        $this->assertSame('teacher', quizaccess_quizproctoring_proctor_failed_reason((int) $attempt->id));

        $findings = quizaccess_quizproctoring_proctor_failed_finding($attempt, []);
        $this->assertCount(1, $findings);
        $this->assertSame('proctorfailed', $findings[0]->kind);
        $detail = json_decode((string) $findings[0]->detail, true);
        $this->assertSame('teacher', $detail['reason'] ?? null);

        $result = quizaccess_quizproctoring_score_from_findings($findings);
        $this->assertSame(50, $result['score']);
        $this->assertSame(50, $result['deducted']);
    }

    /**
     * Band boundaries, including coverage too thin to judge.
     *
     * @covers ::quizaccess_quizproctoring_score_band
     */
    public function test_score_band(): void {
        $this->assertSame('notassessable', quizaccess_quizproctoring_score_band(100, 79));
        $this->assertSame('full', quizaccess_quizproctoring_score_band(100, 80));
        $this->assertSame('clean', quizaccess_quizproctoring_score_band(99, 80));
        $this->assertSame('clean', quizaccess_quizproctoring_score_band(85, 80));
        $this->assertSame('review', quizaccess_quizproctoring_score_band(84, 80));
        $this->assertSame('review', quizaccess_quizproctoring_score_band(51, 100));
        $this->assertSame('serious', quizaccess_quizproctoring_score_band(50, 80));
    }

    /**
     * Tab switch corroborates any answer after return; other kinds need a change.
     *
     * @covers ::quizaccess_quizproctoring_corroborate
     */
    public function test_corroboration_window(): void {
        $tab = $this->finding('tabswitch', 0, 1000, 1000);
        $face = $this->finding('noface', 0, 1000, 1000);
        $firstanswer = (object) ['time' => 1030, 'slot' => 1, 'sequencenumber' => 1, 'ischanged' => 0];
        $revisit = (object) ['time' => 1030, 'slot' => 1, 'sequencenumber' => 2, 'ischanged' => 1];
        $late = (object) ['time' => 1070, 'slot' => 2, 'sequencenumber' => 1, 'ischanged' => 0];

        // First answer after a tab return is enough.
        $this->assertSame(1, quizaccess_quizproctoring_corroborate([$tab], [$firstanswer], 60));
        $this->assertSame(1, (int) $tab->corroborated);

        // Face findings still need a real change, not a first answer.
        $this->assertSame(0, quizaccess_quizproctoring_corroborate([$face], [$firstanswer], 60));
        $this->assertSame(0, (int) $face->corroborated);

        $this->assertSame(1, quizaccess_quizproctoring_corroborate([$face], [$revisit], 60));
        $this->assertSame(1, (int) $face->corroborated);

        $tablate = $this->finding('tabswitch', 0, 1000, 1000);
        $this->assertSame(0, quizaccess_quizproctoring_corroborate([$tablate], [$late], 60));
        $this->assertSame(0, (int) $tablate->corroborated);
    }

    /**
     * After a long absence, corroboration uses the return time — not the leave stamp.
     *
     * @covers ::quizaccess_quizproctoring_align_tabswitch_findings
     * @covers ::quizaccess_quizproctoring_corroborate
     */
    public function test_corroboration_uses_tab_return_time(): void {
        global $DB;
        $this->resetAfterTest();
        [$attempt] = $this->start_attempt();

        $leftat = (int) $attempt->timestart + 100;
        $returnedat = $leftat + 180;
        $changeat = $returnedat + 30;

        $DB->insert_record('quizaccess_quizproctoring_tb', (object) [
            'userid' => $attempt->userid,
            'quizid' => $attempt->quiz,
            'attemptid' => $attempt->id,
            'cmid' => 0,
            'warningid' => 0,
            'leftat' => $leftat,
            'returnedat' => $returnedat,
            'duration' => 180,
            'leftpage' => 0,
            'leftslot' => 1,
            'leftquestion' => '',
            'returnedpage' => 0,
            'returnedslot' => 1,
            'returnedquestion' => '',
            'activityafter' => '',
            'timecreated' => $leftat,
            'timemodified' => $returnedat,
            'deleted' => 0,
        ]);

        $finding = $this->finding('tabswitch', 0, $leftat, $leftat);
        $finding->id = $DB->insert_record('quizaccess_quizproctoring_fi', (object) [
            'quizid' => $attempt->quiz,
            'userid' => $attempt->userid,
            'attemptid' => $attempt->id,
            'kind' => 'tabswitch',
            'source' => 'local',
            'severity' => 0,
            'corroborated' => 0,
            'occurrences' => 1,
            'timestart' => $leftat,
            'timeend' => $leftat,
            'detail' => null,
            'timecreated' => time(),
        ]);

        $findings = quizaccess_quizproctoring_align_tabswitch_findings([$finding], (int) $attempt->id);
        $this->assertSame($returnedat, (int) $findings[0]->timeend);

        // Without alignment, a change 210s after leave is outside 60s and misses.
        $unaligned = $this->finding('tabswitch', 0, $leftat, $leftat);
        $change = (object) [
            'time' => $changeat,
            'slot' => 1,
            'sequencenumber' => 2,
            'ischanged' => 1,
        ];
        $this->assertSame(0, quizaccess_quizproctoring_corroborate([$unaligned], [$change], 60));

        $this->assertSame(1, quizaccess_quizproctoring_corroborate($findings, [$change], 60));
        $this->assertSame(1, (int) $findings[0]->corroborated);
    }

    /**
     * Captures of one kind inside the gap are one finding. A later one is another.
     *
     * @covers ::quizaccess_quizproctoring_build_findings
     */
    public function test_findings_collapse_inside_the_gap(): void {
        $this->resetAfterTest();
        [$attempt] = $this->start_attempt();
        $start = (int) $attempt->timestart;

        $this->store_capture($attempt, 'minimizedetected', $start + 10, 'a.jpg');
        $this->store_capture($attempt, 'minimizedetected', $start + 40, 'b.jpg');
        $this->store_capture($attempt, 'minimizedetected', $start + 200, 'c.jpg');
        $this->store_capture($attempt, 'nomicrophonedisabled', $start + 50, 'd.jpg');
        $this->store_capture($attempt, 'notastatus', $start + 60, 'e.jpg');

        $findings = quizaccess_quizproctoring_build_findings($attempt);

        $local = array_values(array_filter($findings, function ($finding) {
            return $finding->source === 'local';
        }));
        $this->assertCount(3, $local);
        $this->assertSame('tabswitch', $local[0]->kind);
        $this->assertSame(2, (int) $local[0]->occurrences);
        $this->assertSame($start + 40, (int) $local[0]->timeend);
        $this->assertSame('microphoneoff', $local[1]->kind);
        $this->assertSame('tabswitch', $local[2]->kind);
        $this->assertSame(1, (int) $local[2]->occurrences);
    }

    /**
     * Rebuilding local findings leaves a remote finding in place.
     *
     * @covers ::quizaccess_quizproctoring_build_findings
     */
    public function test_rebuild_keeps_remote_findings(): void {
        global $DB;
        $this->resetAfterTest();
        [$attempt] = $this->start_attempt();

        $remoteid = $DB->insert_record('quizaccess_quizproctoring_fi', (object) [
            'quizid' => $attempt->quiz,
            'userid' => $attempt->userid,
            'attemptid' => $attempt->id,
            'kind' => 'facemismatch',
            'source' => 'remote',
            'severity' => 45,
            'corroborated' => 0,
            'occurrences' => 1,
            'timestart' => (int) $attempt->timestart,
            'timeend' => (int) $attempt->timestart,
            'detail' => null,
            'timecreated' => time(),
        ]);
        $this->store_capture($attempt, 'minimizedetected', (int) $attempt->timestart + 5, 'a.jpg');
        quizaccess_quizproctoring_build_findings($attempt);
        quizaccess_quizproctoring_build_findings($attempt);

        $rows = $DB->get_records('quizaccess_quizproctoring_fi', ['attemptid' => $attempt->id]);
        $remote = array_filter($rows, function ($row) {
            return $row->source === 'remote';
        });
        $local = array_filter($rows, function ($row) {
            return $row->source === 'local';
        });
        $this->assertCount(1, $remote);
        $this->assertArrayHasKey($remoteid, $remote);
        $this->assertCount(1, $local);
    }

    /**
     * An approved face picture removes the remote mismatch from the score.
     *
     * @covers ::quizaccess_quizproctoring_build_findings
     * @covers ::quizaccess_quizproctoring_approved_face_covers_finding
     */
    public function test_approved_face_drops_remote_mismatch(): void {
        global $DB;
        $this->resetAfterTest();
        [$attempt] = $this->start_attempt();
        $time = (int) $attempt->timestart + 20;

        $DB->insert_record('quizaccess_quizproctoring_fi', (object) [
            'quizid' => $attempt->quiz,
            'userid' => $attempt->userid,
            'attemptid' => $attempt->id,
            'kind' => 'facemismatch',
            'source' => 'remote',
            'severity' => 45,
            'corroborated' => 0,
            'occurrences' => 1,
            'timestart' => $time,
            'timeend' => $time,
            'detail' => json_encode(['seq' => 4]),
            'timecreated' => $time,
        ]);
        $DB->insert_record('quizaccess_quizproctoring_da', (object) [
            'userid' => $attempt->userid,
            'quizid' => $attempt->quiz,
            'user_identity' => 0,
            'userimg' => 'p' . $attempt->id . '_4.jpg',
            'image_status' => 'A',
            'timecreated' => $time,
            'timemodified' => $time,
            'attemptid' => $attempt->id,
            'deleted' => 0,
            'status' => 'facesnotmatched',
            'response' => 'proctorlink',
            'isautosubmit' => 0,
            'teacherapproved' => 1,
        ]);

        $findings = quizaccess_quizproctoring_build_findings($attempt);
        $remote = array_filter($findings, function ($finding) {
            return $finding->source === 'remote' && $finding->kind === 'facemismatch';
        });
        $this->assertCount(0, $remote);
        $stored = $DB->get_records('quizaccess_quizproctoring_fi', [
            'attemptid' => $attempt->id,
            'source' => 'remote',
        ]);
        $this->assertCount(1, $stored);
    }

    /**
     * Coverage is captures received against the interval, and unknown coverage is full.
     *
     * @covers ::quizaccess_quizproctoring_attempt_coverage
     */
    public function test_attempt_coverage(): void {
        $this->resetAfterTest();
        [$attempt] = $this->start_attempt();
        $attempt->timestart = 1000;
        $attempt->timefinish = 1600;

        $this->assertSame(100, quizaccess_quizproctoring_attempt_coverage($attempt, (object) ['time_interval' => 0]));
        // One interval or less is treated as full coverage.
        $attempt->timefinish = 1060;
        $this->assertSame(100, quizaccess_quizproctoring_attempt_coverage($attempt, (object) ['time_interval' => 60]));

        $attempt->timefinish = 1600;
        for ($i = 0; $i < 5; $i++) {
            $this->store_capture($attempt, 'minimizedetected', 1000 + $i, 'f' . $i . '.jpg');
        }
        // Ten captures expected, five stored.
        $this->assertSame(50, quizaccess_quizproctoring_attempt_coverage($attempt, (object) ['time_interval' => 60]));
    }

    /**
     * A finished attempt is scored from its captures and can be scored again.
     *
     * @covers ::quizaccess_quizproctoring_score_attempt
     */
    public function test_score_attempt_stores_and_rewrites(): void {
        global $DB;
        $this->resetAfterTest();
        [$attempt, $quiz] = $this->start_attempt();
        set_config('score_basis', 'evidence', 'quizaccess_quizproctoring');
        $DB->delete_records('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
        $DB->insert_record('quizaccess_quizproctoring', (object) [
            'quizid' => $quiz->id,
            'enableproctoring' => 1,
            'proctoringmode' => 'verify_live',
            'time_interval' => 30,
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
        $attempt->timefinish = (int) $attempt->timestart + 20;
        $this->store_capture($attempt, 'minimizedetected', (int) $attempt->timestart + 10, 'a.jpg');

        $row = quizaccess_quizproctoring_score_attempt($attempt);

        $this->assertSame(97, (int) $row->score);
        $this->assertSame('clean', $row->band);
        $this->assertSame('evidence', $row->basis);
        $stored = $DB->get_record('quizaccess_quizproctoring_sc', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertSame((int) $stored->id, (int) $row->id);

        $again = quizaccess_quizproctoring_score_attempt($attempt);
        $this->assertSame((int) $stored->id, (int) $again->id);
        $this->assertSame(1, $DB->count_records('quizaccess_quizproctoring_sc', ['attemptid' => $attempt->id]));
    }

    /**
     * Monitor records the attempt and does not judge it.
     *
     * @covers ::quizaccess_quizproctoring_score_attempt
     * @covers ::quizaccess_quizproctoring_score_pending
     */
    public function test_monitor_is_not_scored(): void {
        global $DB;
        $this->resetAfterTest();
        [$attempt, $quiz] = $this->start_attempt();
        $DB->delete_records('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
        $DB->insert_record('quizaccess_quizproctoring', (object) [
            'quizid' => $quiz->id,
            'enableproctoring' => 1,
            'proctoringmode' => 'monitor',
            'time_interval' => 30,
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
        $attempt->state = 'finished';
        $attempt->timefinish = (int) $attempt->timestart + 20;
        $DB->update_record('quiz_attempts', $attempt);
        $this->store_capture($attempt, 'minimizedetected', (int) $attempt->timestart + 10, 'a.jpg');

        $this->assertNull(quizaccess_quizproctoring_score_attempt($attempt));
        $pending = quizaccess_quizproctoring_score_pending();
        $this->assertSame(0, $pending['scored']);
        $this->assertFalse($DB->record_exists('quizaccess_quizproctoring_sc', ['attemptid' => $attempt->id]));
    }

    /**
     * Verify later is scored only after its stored frames have a response.
     *
     * @covers ::quizaccess_quizproctoring_score_attempt
     * @covers ::quizaccess_quizproctoring_score_pending
     */
    public function test_verify_later_waits_for_pending_images(): void {
        global $DB;
        $this->resetAfterTest();
        [$attempt, $quiz] = $this->start_attempt();
        set_config('score_basis', 'evidence', 'quizaccess_quizproctoring');
        $DB->delete_records('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
        $DB->insert_record('quizaccess_quizproctoring', (object) [
            'quizid' => $quiz->id,
            'enableproctoring' => 1,
            'proctoringmode' => 'verify_later',
            'time_interval' => 30,
            'enableteacherproctor' => 0,
            'storeallimages' => 1,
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
        $attempt->state = 'finished';
        $attempt->timefinish = (int) $attempt->timestart + 60;
        $DB->update_record('quiz_attempts', $attempt);
        $this->store_capture(
            $attempt,
            QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
            (int) $attempt->timestart + 30,
            'p' . $attempt->id . '_1.jpg'
        );

        $this->assertNull(quizaccess_quizproctoring_score_attempt($attempt));
        $waiting = quizaccess_quizproctoring_score_pending();
        $this->assertSame(0, $waiting['scored']);
        $this->assertFalse($DB->record_exists('quizaccess_quizproctoring_sc', ['attemptid' => $attempt->id]));

        $DB->set_field_select(
            'quizaccess_quizproctoring_da',
            'status',
            '',
            'attemptid = :attemptid AND status = :pending',
            ['attemptid' => $attempt->id, 'pending' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING]
        );

        $row = quizaccess_quizproctoring_score_attempt($attempt);
        $this->assertNotNull($row);
        $this->assertSame(100, (int) $row->score);
    }

    /**
     * Start one attempt with a question in it.
     *
     * @return array attempt row and quiz record
     */
    private function start_attempt(): array {
        $course = $this->getDataGenerator()->create_course();
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quiz = $quizgenerator->create_instance([
            'course' => $course->id,
            'questionsperpage' => 0,
            'grade' => 100.0,
            'sumgrades' => 1,
        ]);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('shortanswer', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $user->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $now = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, false);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);

        return [$attempt, $quiz];
    }

    /**
     * Store one capture row for an attempt.
     *
     * @param \stdClass $attempt Attempt row
     * @param string $status Capture status
     * @param int $time Created time
     * @param string $name Image name
     * @return void
     */
    private function store_capture(\stdClass $attempt, string $status, int $time, string $name): void {
        global $DB;
        $DB->insert_record('quizaccess_quizproctoring_da', (object) [
            'userid' => $attempt->userid,
            'quizid' => $attempt->quiz,
            'user_identity' => 0,
            'userimg' => $name,
            'image_status' => 'A',
            'timecreated' => $time,
            'timemodified' => $time,
            'attemptid' => $attempt->id,
            'deleted' => 0,
            'status' => $status,
            'isautosubmit' => 0,
        ]);
    }
}
