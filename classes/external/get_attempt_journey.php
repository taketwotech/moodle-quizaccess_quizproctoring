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

namespace quizaccess_quizproctoring\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use moodle_exception;
use quizaccess_quizproctoring\tabsessions;

/**
 * Journey for one attempt, opened from the proctor score.
 *
 * The first row is the start of the attempt. Each later row is one warning,
 * with the question the student was on and the capture taken at that moment.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_attempt_journey extends external_api {
    /**
     * Parameters for the journey.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
        ]);
    }

    /**
     * Return the start of the attempt and each warning.
     *
     * @param int $cmid Course module id
     * @param int $attemptid Quiz attempt id
     * @return array
     */
    public static function execute(int $cmid, int $attemptid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

        [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
        ]);

        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        if ((int) $cm->id !== $cmid) {
            throw new moodle_exception('invalidcoursemodule');
        }
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);
        quizaccess_quizproctoring_require_student_report_access($cm, $context, (int) $attempt->userid);

        $user = $DB->get_record('user', ['id' => $attempt->userid], '*', MUST_EXIST);
        // Approve and recalculate stay hidden until the student has finished.
        $attemptinprogress = ((string) $attempt->state === 'inprogress');
        $timeformat = get_string('strftimerecent', 'langconfig');
        $kinds = quizaccess_quizproctoring_finding_kinds();
        $steps = self::question_steps($attempt);
        $events = [[
            'timevalue' => (int) $attempt->timestart,
            'time' => $attempt->timestart ? userdate($attempt->timestart, $timeformat) : '-',
            'label' => get_string('journeystarted', 'quizaccess_quizproctoring'),
            'question' => '',
            'hasquestion' => false,
            'detail' => '',
            'hasthumb' => false,
            'thumburl' => '',
            'isstart' => true,
        ]];

        // Include every warning capture shown in the evidence gallery, including
        // verify-later frames marked response=proctorlink. Those used to be
        // skipped here, so the journey could show one clustered finding while
        // the report listed many warning images.
        [$insql, $inparams] = $DB->get_in_or_equal(array_keys($kinds), SQL_PARAMS_NAMED, 'st');
        $warnings = $DB->get_records_select(
            'quizaccess_quizproctoring_da',
            "attemptid = :attemptid AND deleted = 0 AND status $insql",
            $inparams + ['attemptid' => $attempt->id],
            'timecreated ASC, id ASC'
        );
        $sessions = tabsessions::get_for_attempt((int) $attempt->id);
        $used = [];
        $seen = [];
        $usedimages = [];
        $approved = [];
        foreach ($warnings as $warning) {
            $time = (int) $warning->timecreated;
            $kind = $kinds[$warning->status];
            $seen[] = ['time' => $time, 'kind' => $kind];
            $usedimages[(int) $warning->id] = true;
            if (!empty($warning->teacherapproved)) {
                $event = self::warning_event($warning, $kind, $time, $steps, $timeformat);
                $event['isapproved'] = true;
                $event['canapprove'] = false;
                $approved[] = $event;
                continue;
            }
            if ($kind === 'tabswitch') {
                $match = self::match_session($time, $sessions, $used);
                if ($match !== null) {
                    $used[$match] = true;
                    $events[] = self::tab_event(
                        $sessions[$match],
                        self::thumbnail($warning),
                        self::report_title((string) $warning->status)
                    );
                    continue;
                }
            }
            $events[] = self::warning_event($warning, $kind, $time, $steps, $timeformat);
        }
        foreach ($sessions as $index => $session) {
            if (!empty($used[$index])) {
                continue;
            }
            $events[] = self::tab_event(
                $session,
                self::pix_data_url('tabswitch.png'),
                self::report_title(QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED)
            );
        }

        $captures = self::attempt_captures((int) $attempt->id);
        $remote = $DB->get_records('quizaccess_quizproctoring_fi', [
            'attemptid' => $attempt->id,
            'source' => 'remote',
        ], 'timestart ASC, id ASC');
        foreach ($remote as $finding) {
            if (
                !isset($kinds[$finding->kind]) &&
                !get_string_manager()->string_exists(
                    'finding_' . $finding->kind,
                    'quizaccess_quizproctoring'
                )
            ) {
                continue;
            }
            $time = (int) $finding->timestart;
            $kind = $finding->kind;
            $covered = false;
            foreach ($seen as $row) {
                if ($row['kind'] === $kind && abs($row['time'] - $time) <= QUIZACCESS_QUIZPROCTORING_FINDING_GAP) {
                    $covered = true;
                    break;
                }
            }
            if ($covered) {
                continue;
            }
            $capture = self::capture_for_finding($finding, $captures);
            if ($capture) {
                $captureid = (int) $capture->id;
                if (!empty($usedimages[$captureid])) {
                    continue;
                }
                $usedimages[$captureid] = true;
                $events[] = self::warning_event($capture, (string) $finding->kind, $time, $steps, $timeformat);
                continue;
            }
            $events[] = self::finding_event($finding, $time, $steps, $timeformat);
        }

        if (!empty($attempt->timefinish)) {
            $failreason = quizaccess_quizproctoring_proctor_failed_reason((int) $attempt->id);
            if ($failreason === 'teacher') {
                $submitlabel = get_string('journeyterminated', 'quizaccess_quizproctoring');
                $submitdetail = get_string('journeyterminated_detail', 'quizaccess_quizproctoring');
            } else if ($failreason === 'autosubmit') {
                $submitlabel = get_string('journeyproctorfailed', 'quizaccess_quizproctoring');
                $submitdetail = get_string('journeyproctorfailed_detail', 'quizaccess_quizproctoring');
            } else {
                $submitlabel = get_string('journeysubmitted', 'quizaccess_quizproctoring');
                $submitdetail = '';
            }
            $events[] = [
                'timevalue' => (int) $attempt->timefinish,
                'time' => userdate((int) $attempt->timefinish, $timeformat),
                'label' => $submitlabel,
                'question' => '',
                'hasquestion' => false,
                'detail' => $submitdetail,
                'hasthumb' => false,
                'thumburl' => '',
                'isstart' => false,
                'issubmitted' => true,
                'isproctorfailed' => $failreason !== null,
            ];
        }

        usort($events, function (array $a, array $b): int {
            if ($a['timevalue'] === $b['timevalue']) {
                $rank = function (array $event): int {
                    if (!empty($event['isstart'])) {
                        return 0;
                    }
                    if (!empty($event['issubmitted'])) {
                        return 2;
                    }
                    return 1;
                };
                return $rank($a) <=> $rank($b);
            }
            return $a['timevalue'] <=> $b['timevalue'];
        });
        $blank = self::empty_tab();
        foreach ($approved as &$event) {
            $event += $blank;
            unset($event['timevalue']);
        }
        unset($event);
        foreach ($events as &$event) {
            $event += $blank;
            unset($event['timevalue']);
        }
        unset($event);
        $events = array_merge($events, $approved);
        $scoremanipulation = quizaccess_quizproctoring_score_manipulation_enabled();
        // Help only while at least one face-mismatch capture can still be approved.
        $showapprovehelp = false;
        if ($scoremanipulation && !$attemptinprogress) {
            foreach ($events as $event) {
                if (!empty($event['canapprove'])) {
                    $showapprovehelp = true;
                    break;
                }
            }
        }
        if ($attemptinprogress || !$scoremanipulation) {
            foreach ($events as &$event) {
                $event['canapprove'] = false;
            }
            unset($event);
        }

        $recalctime = get_config(
            'quizaccess_quizproctoring',
            quizaccess_quizproctoring_recalculated_config_name((int) $attempt->quiz, (int) $attempt->id)
        );
        $hasrecalculated = $recalctime !== false && $recalctime !== null && $recalctime !== '';
        $lastapproval = $DB->get_field_sql(
            "SELECT MAX(timemodified)
               FROM {quizaccess_quizproctoring_da}
              WHERE attemptid = :attemptid AND deleted = 0 AND teacherapproved = 1",
            ['attemptid' => (int) $attempt->id]
        );
        $hasapprovedimage = $lastapproval !== false && $lastapproval !== null && (int) $lastapproval > 0;
        // Show at the top when approvals are waiting for a score pass; hide after
        // recalculate until the admin approves more images in this attempt.
        $needrecalculate = $scoremanipulation && !$attemptinprogress && $hasapprovedimage && (
            !$hasrecalculated || (int) $lastapproval > (int) $recalctime
        );

        return [
            'title' => get_string('attemptjourneytitle', 'quizaccess_quizproctoring', (object) [
                'name' => fullname($user),
                'attempt' => (int) $attempt->attempt,
            ]),
            'cmid' => $cmid,
            'attemptid' => (int) $attempt->id,
            'showrecalculate' => $needrecalculate,
            'recalculated' => ($hasrecalculated && !$needrecalculate) ? 1 : 0,
            'hasapproved' => !empty($approved),
            'showapprovehelp' => $showapprovehelp,
            'events' => $events,
        ];
    }

    /**
     * Question slots the student opened or answered, oldest first.
     *
     * @param \stdClass $attempt Quiz attempt
     * @return array
     */
    protected static function question_steps(\stdClass $attempt): array {
        global $DB;

        if (empty($attempt->uniqueid)) {
            return [];
        }
        $sql = "SELECT qas.id, qas.timecreated, qna.slot
                  FROM {question_attempts} qna
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qna.id
                 WHERE qna.questionusageid = :usageid
              ORDER BY qas.timecreated ASC, qas.id ASC";
        $steps = [];
        foreach ($DB->get_records_sql($sql, ['usageid' => $attempt->uniqueid]) as $step) {
            $steps[] = (object) [
                'time' => (int) $step->timecreated,
                'slot' => (int) $step->slot,
            ];
        }
        return $steps;
    }

    /**
     * The question open at a moment.
     *
     * @param int $time Unix time
     * @param array $steps Question steps
     * @return int Slot, or 0 when none was open yet
     */
    protected static function question_at(int $time, array $steps): int {
        $slot = 0;
        foreach ($steps as $step) {
            if ($step->time > $time) {
                break;
            }
            $slot = $step->slot;
        }
        return $slot;
    }

    /**
     * One stored warning capture.
     *
     * @param \stdClass $warning Image row
     * @param string $kind Finding kind
     * @param int $time Unix time
     * @param array $steps Question steps
     * @param string $timeformat Date format
     * @return array
     */
    protected static function warning_event(
        \stdClass $warning,
        string $kind,
        int $time,
        array $steps,
        string $timeformat
    ): array {
        $label = self::kind_label($kind);
        $detail = '';
        if (get_string_manager()->string_exists($warning->status, 'quizaccess_quizproctoring')) {
            $detail = trim(get_string($warning->status, 'quizaccess_quizproctoring', ''));
            if ($detail === $label) {
                $detail = '';
            }
        }
        if ($kind === 'facemismatch' && !empty($warning->teacherapproved) && $detail !== '') {
            $detail .= ' (' . get_string('approvedbyteacher', 'quizaccess_quizproctoring') . ')';
        }
        $thumb = self::thumbnail($warning);
        $event = self::event($time, $timeformat, $label, self::question_at($time, $steps), $detail, $thumb, false);
        $event['thumbicon'] = self::thumbnail_is_icon($warning);
        $event['thumbtitle'] = self::report_title((string) $warning->status);
        $event['imageid'] = (int) $warning->id;
        $event['canapprove'] = $kind === 'facemismatch' && empty($warning->teacherapproved);
        return $event;
    }

    /**
     * Stored pictures for this attempt.
     *
     * Verify later writes the result onto the picture and the journey reads the
     * finding, which has no file of its own.
     *
     * @param int $attemptid Quiz attempt id
     * @return array byseq and rows
     */
    protected static function attempt_captures(int $attemptid): array {
        global $DB;

        $rows = $DB->get_records_select(
            'quizaccess_quizproctoring_da',
            'attemptid = :attemptid AND deleted = 0 AND userimg IS NOT NULL AND userimg <> :empty',
            ['attemptid' => $attemptid, 'empty' => '']
        );
        $byseq = [];
        foreach ($rows as $row) {
            $seq = quizaccess_quizproctoring_local_frame_seq($row, $attemptid);
            if ($seq <= 0 && preg_match('/^r' . $attemptid . '_(\d+)\.jpg$/', (string) $row->userimg, $match)) {
                $seq = (int) $match[1];
            }
            if ($seq > 0) {
                $byseq[$seq] = $row;
            }
        }
        return ['byseq' => $byseq, 'rows' => $rows];
    }

    /**
     * Picture taken for a remote finding.
     *
     * @param \stdClass $finding Finding row
     * @param array $captures byseq and rows from attempt_captures
     * @return \stdClass|null
     */
    protected static function capture_for_finding(\stdClass $finding, array $captures): ?\stdClass {
        $stored = json_decode((string) $finding->detail, true);
        $seq = is_array($stored) ? (int) ($stored['seq'] ?? 0) : 0;
        if ($seq > 0 && isset($captures['byseq'][$seq])) {
            return $captures['byseq'][$seq];
        }

        $statuses = [
            'facemismatch' => QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED,
            'multifaces' => QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED,
            'noface' => QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED,
        ];
        $status = $statuses[$finding->kind] ?? '';
        if ($status === '') {
            return null;
        }
        $start = (int) $finding->timestart;
        $end = (int) ($finding->timeend ?: $start);
        $best = null;
        $bestdistance = 121;
        foreach ($captures['rows'] as $row) {
            if ((string) $row->status !== $status) {
                continue;
            }
            $time = (int) $row->timecreated;
            if ($time < $start - 30 || $time > $end + 30) {
                continue;
            }
            $distance = min(abs($time - $start), abs($time - $end));
            if ($distance < $bestdistance) {
                $best = $row;
                $bestdistance = $distance;
            }
        }
        return $best;
    }

    /**
     * One analysed finding that has no matching capture already listed.
     *
     * @param \stdClass $finding Finding row
     * @param int $time Unix time
     * @param array $steps Question steps
     * @param string $timeformat Date format
     * @return array
     */
    protected static function finding_event(
        \stdClass $finding,
        int $time,
        array $steps,
        string $timeformat
    ): array {
        $slot = self::question_at($time, $steps);
        $detail = '';
        $stored = json_decode((string) $finding->detail, true);
        if (is_array($stored) && !empty($stored['answeredslot'])) {
            $slot = (int) $stored['answeredslot'];
        }
        $thumb = self::thumbnail($finding);
        $event = self::event($time, $timeformat, self::kind_label($finding->kind), $slot, $detail, $thumb, false);
        $event['thumbicon'] = self::thumbnail_is_icon($finding);
        $event['thumbtitle'] = self::report_title((string) ($finding->status ?? ''));
        if ($event['thumbtitle'] === '') {
            $event['thumbtitle'] = self::report_title_for_kind((string) $finding->kind);
        }
        return $event;
    }

    /**
     * Tab session closest to a warning recorded on return.
     *
     * @param int $time Warning time
     * @param array $sessions Tab sessions
     * @param array $used Indexes already attached to a warning
     * @return int|null Session index
     */
    protected static function match_session(int $time, array $sessions, array $used): ?int {
        $best = null;
        $bestdistance = 31;
        foreach ($sessions as $index => $session) {
            if (!empty($used[$index])) {
                continue;
            }
            $anchor = (int) $session['returnedat'] > 0 ? (int) $session['returnedat'] : (int) $session['leftat'];
            $distance = abs($time - $anchor);
            if ($distance <= 30 && $distance < $bestdistance) {
                $best = (int) $index;
                $bestdistance = $distance;
            }
        }
        return $best;
    }

    /**
     * One tab leave and return, with answers saved after the student came back.
     *
     * @param array $session Session from tabsessions::get_for_attempt
     * @param string $thumb Report thumbnail
     * @param string $thumbtitle Caption used when the thumbnail is opened
     * @return array
     */
    protected static function tab_event(array $session, string $thumb, string $thumbtitle = ''): array {
        $event = self::event(
            (int) $session['leftat'],
            get_string('strftimerecent', 'langconfig'),
            get_string('journeytabswitch', 'quizaccess_quizproctoring'),
            0,
            '',
            $thumb,
            false
        );
        $event['question'] = '';
        $event['hasquestion'] = false;
        $event['istab'] = true;
        $event['leftstr'] = (string) $session['leftstr'];
        $event['leftquestion'] = (string) $session['leftquestion'];
        $event['hasleftquestion'] = !empty($session['hasleftquestion']);
        $event['returnedlabel'] = (string) $session['returnedatlabel'];
        $event['returnedstr'] = (string) $session['returnedstr'];
        $event['returnedquestion'] = (string) $session['returnedquestion'];
        $event['hasreturnedquestion'] = !empty($session['hasreturnedquestion']);
        $event['durationstr'] = (string) $session['durationstr'];
        $event['hasduration'] = true;
        $event['hasactivity'] = !empty($session['hasactivity']);
        $event['activity'] = $session['activity'] ?? [];
        $event['thumbtitle'] = $thumbtitle;
        return $event;
    }

    /**
     * Tab fields for a row that is not a leave/return.
     *
     * @return array
     */
    protected static function empty_tab(): array {
        return [
            'istab' => false,
            'leftstr' => '',
            'leftquestion' => '',
            'hasleftquestion' => false,
            'returnedlabel' => '',
            'returnedstr' => '',
            'returnedquestion' => '',
            'hasreturnedquestion' => false,
            'durationstr' => '',
            'hasduration' => false,
            'hasactivity' => false,
            'activity' => [],
            'thumbicon' => false,
            'thumbtitle' => '',
            'issubmitted' => false,
            'isproctorfailed' => false,
            'imageid' => 0,
            'canapprove' => false,
            'isapproved' => false,
        ];
    }

    /**
     * Image for a warning.
     *
     * Tab-switch and "quiz window was not in focus" use the report graphic.
     * Their shared-screen stills live under Screen captures, not on this row.
     *
     * @param \stdClass $warning Warning or finding row
     * @return string Data URL, or an empty string
     */
    protected static function thumbnail(\stdClass $warning): string {
        $icon = self::thumbnail_icon($warning);
        if ($icon !== '') {
            return self::pix_data_url($icon);
        }
        $table = 'quizaccess_quizproctoring_da';
        if (empty($warning->userimg)) {
            return '';
        }
        return quizaccess_quizproctoring_get_image_data_url($warning, $table);
    }

    /**
     * Whether this warning uses a report graphic rather than a camera frame.
     *
     * @param \stdClass $warning Warning or finding row
     * @return bool
     */
    protected static function thumbnail_is_icon(\stdClass $warning): bool {
        return self::thumbnail_icon($warning) !== '';
    }

    /**
     * Report graphic for a warning, when the report does not show the capture.
     *
     * @param \stdClass $warning Warning or finding row
     * @return string Pix filename, or an empty string
     */
    protected static function thumbnail_icon(\stdClass $warning): string {
        $status = (string) ($warning->status ?? '');
        $kind = (string) ($warning->kind ?? '');
        if ($status === QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED || $kind === 'tabswitch') {
            return 'tabswitch.png';
        }
        if ($status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED || $kind === 'splitscreen') {
            return 'splitscreen.png';
        }
        if ($status === QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED) {
            return 'cameradisabled.png';
        }
        if ($status === QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED || $kind === 'microphoneoff') {
            return 'microphonedisabled.png';
        }
        // Camera or microphone disabled is stored without a picture.
        // The image report shows nocamera.png for that row.
        if (
            $status === QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED ||
            $status === 'nocameradetectedm' ||
            $kind === 'cameraoff'
        ) {
            return 'nocamera.png';
        }
        return '';
    }

    /**
     * Plugin pix file as a data URL, matching the report gallery.
     *
     * @param string $filename File inside pix/
     * @return string Data URL, or an empty string when the file is missing
     */
    protected static function pix_data_url(string $filename): string {
        global $CFG;

        $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/' . $filename;
        if (!is_readable($imagepath)) {
            return '';
        }
        $imagecontent = file_get_contents($imagepath);
        if ($imagecontent === false || $imagecontent === '') {
            return '';
        }
        return 'data:image/png;base64,' . base64_encode($imagecontent);
    }

    /**
     * One journey row.
     *
     * @param int $time Unix time
     * @param string $timeformat Date format
     * @param string $label Row title
     * @param int $slot Question slot
     * @param string $detail Extra text
     * @param string $thumb Image data URL
     * @param bool $isstart Whether this is the start of the attempt
     * @return array
     */
    protected static function event(
        int $time,
        string $timeformat,
        string $label,
        int $slot,
        string $detail,
        string $thumb,
        bool $isstart
    ): array {
        $question = '';
        if ($slot > 0) {
            $question = get_string('journeyquestion', 'quizaccess_quizproctoring', $slot);
        } else if (!$isstart) {
            $question = get_string('journeyquestionunknown', 'quizaccess_quizproctoring');
        }
        return [
            'timevalue' => $time,
            'time' => $time ? userdate($time, $timeformat) : '-',
            'label' => $label,
            'question' => $question,
            'hasquestion' => $question !== '',
            'detail' => $detail,
            'hasthumb' => $thumb !== '',
            'thumburl' => $thumb,
            'isstart' => $isstart,
        ];
    }

    /**
     * Reviewer-facing name of a finding kind.
     *
     * @param string $kind Finding kind
     * @return string
     */
    protected static function kind_label(string $kind): string {
        $key = 'finding_' . $kind;
        if (get_string_manager()->string_exists($key, 'quizaccess_quizproctoring')) {
            return get_string($key, 'quizaccess_quizproctoring');
        }
        return $kind;
    }

    /**
     * Caption the image report shows for this status.
     *
     * @param string $status Stored image status
     * @return string
     */
    protected static function report_title(string $status): string {
        if ($status !== '' && get_string_manager()->string_exists($status, 'quizaccess_quizproctoring')) {
            return get_string($status, 'quizaccess_quizproctoring', '');
        }
        return '';
    }

    /**
     * Report caption for a finding kind, using the status the gallery labels.
     *
     * @param string $kind Finding kind
     * @return string
     */
    protected static function report_title_for_kind(string $kind): string {
        foreach (quizaccess_quizproctoring_finding_kinds() as $status => $mapped) {
            if ($mapped === $kind) {
                return self::report_title($status);
            }
        }
        return '';
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'title' => new external_value(PARAM_TEXT, 'Popup title'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'showrecalculate' => new external_value(PARAM_BOOL, 'Whether Recalculate starts visible at the top'),
            'recalculated' => new external_value(PARAM_INT, '1 when recalculated and no newer approvals exist'),
            'hasapproved' => new external_value(PARAM_BOOL, 'Whether any image was approved'),
            'showapprovehelp' => new external_value(PARAM_BOOL, 'Whether the Approve help text is shown'),
            'events' => new external_multiple_structure(
                new external_single_structure([
                    'time' => new external_value(PARAM_TEXT, 'When this happened'),
                    'label' => new external_value(PARAM_TEXT, 'What happened'),
                    'question' => new external_value(PARAM_TEXT, 'Question the student was on'),
                    'hasquestion' => new external_value(PARAM_BOOL, 'Whether a question is shown'),
                    'detail' => new external_value(PARAM_TEXT, 'Warning detail'),
                    'hasthumb' => new external_value(PARAM_BOOL, 'Whether a thumbnail is shown'),
                    'thumburl' => new external_value(PARAM_RAW, 'Thumbnail data URL'),
                    'thumbicon' => new external_value(PARAM_BOOL, 'Whether the thumbnail is a report graphic'),
                    'thumbtitle' => new external_value(PARAM_TEXT, 'Caption shown when the thumbnail is opened'),
                    'imageid' => new external_value(PARAM_INT, 'Captured image id'),
                    'canapprove' => new external_value(PARAM_BOOL, 'Whether this image can be approved'),
                    'isapproved' => new external_value(PARAM_BOOL, 'Whether this image is already approved'),
                    'isstart' => new external_value(PARAM_BOOL, 'Whether this is the start of the attempt'),
                    'issubmitted' => new external_value(PARAM_BOOL, 'Whether this is the quiz submission'),
                    'isproctorfailed' => new external_value(PARAM_BOOL, 'Whether submit was auto or teacher terminate'),
                    'istab' => new external_value(PARAM_BOOL, 'Whether this is a tab leave and return'),
                    'leftstr' => new external_value(PARAM_TEXT, 'When the student left'),
                    'leftquestion' => new external_value(PARAM_TEXT, 'Question when the student left'),
                    'hasleftquestion' => new external_value(PARAM_BOOL, 'Whether the leave question is shown'),
                    'returnedlabel' => new external_value(PARAM_TEXT, 'Return or ended label'),
                    'returnedstr' => new external_value(PARAM_TEXT, 'When the student returned'),
                    'returnedquestion' => new external_value(PARAM_TEXT, 'Question when the student returned'),
                    'hasreturnedquestion' => new external_value(PARAM_BOOL, 'Whether the return question is shown'),
                    'durationstr' => new external_value(PARAM_TEXT, 'How long the student was away'),
                    'hasduration' => new external_value(PARAM_BOOL, 'Whether time away is shown'),
                    'hasactivity' => new external_value(PARAM_BOOL, 'Whether answers after return are shown'),
                    'activity' => new external_multiple_structure(
                        new external_single_structure([
                            'timestr' => new external_value(PARAM_TEXT, 'When the answer was saved'),
                            'actionlabel' => new external_value(PARAM_TEXT, 'Answered or changed'),
                            'questionlabel' => new external_value(PARAM_TEXT, 'Question'),
                            'statelabel' => new external_value(PARAM_TEXT, 'Save state'),
                            'ischanged' => new external_value(PARAM_BOOL, 'Whether this revised an earlier answer'),
                        ]),
                        'Answers saved after the student returned',
                        VALUE_DEFAULT,
                        []
                    ),
                ]),
                'Journey rows'
            ),
        ]);
    }
}
