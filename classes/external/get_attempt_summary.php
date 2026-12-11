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

/**
 * Attempt summary and device information for the attempt report popup.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_attempt_summary extends external_api {

    /**
     * Parameters for the attempt summary.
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
     * Return the summary and device rows for one attempt.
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
        $devices = self::device_rows(self::deviceinfo($attempt));

        return [
            'title' => get_string('attemptpopup', 'quizaccess_quizproctoring', (int) $attempt->attempt),
            'summarylabel' => get_string('attemptsummary', 'quizaccess_quizproctoring'),
            'devicelabel' => get_string('deviceinformation', 'quizaccess_quizproctoring'),
            'detailslabel' => get_string('attemptdetails', 'quizaccess_quizproctoring'),
            'informationlabel' => get_string('attemptinformation', 'quizaccess_quizproctoring'),
            'rows' => self::summary_rows($attempt, $user),
            'devices' => $devices,
            'hasdevice' => !empty($devices),
            'nodevice' => get_string('nodeviceinfo', 'quizaccess_quizproctoring'),
        ];
    }

    /**
     * Summary rows shown on the first tab.
     *
     * @param \stdClass $attempt Quiz attempt
     * @param \stdClass $user Attempt user
     * @return array
     */
    protected static function summary_rows(\stdClass $attempt, \stdClass $user): array {
        $timeformat = get_string('strftimerecent', 'langconfig');
        $started = $attempt->timestart ? userdate($attempt->timestart, $timeformat) : '-';
        $submitted = !empty($attempt->timefinish) ? userdate($attempt->timefinish, $timeformat) : '-';
        $duration = '-';
        if (!empty($attempt->timefinish) && $attempt->timefinish > $attempt->timestart) {
            $minutes = (int) max(1, round(((int) $attempt->timefinish - (int) $attempt->timestart) / 60));
            $duration = get_string('attemptminutes', 'quizaccess_quizproctoring', $minutes);
        }

        $states = [
            'finished' => get_string('submitted', 'quizaccess_quizproctoring'),
            'inprogress' => get_string('stateinprogress', 'quiz'),
            'abandoned' => get_string('stateabandoned', 'quiz'),
            'overdue' => get_string('stateoverdue', 'quiz'),
        ];

        $reviewurl = (new \moodle_url('/mod/quiz/review.php', [
            'attempt' => $attempt->id,
        ]))->out(false);

        return [
            self::row('proctoringmode', self::proctoring_mode($attempt)),
            self::row('attemptstudent', fullname($user)),
            self::row('username', $user->username),
            self::row('email', $user->email),
            self::row('attemptsreview', get_string('attemptsreviewlink', 'quizaccess_quizproctoring'), $reviewurl),
            self::row('quizstatus', $states[$attempt->state] ?? ($attempt->state ?: '-')),
            self::row('startedat', $started),
            self::row('submittedat', $submitted),
            self::row('attemptduration', $duration),
        ];
    }

    /**
     * Proctoring mode used for this attempt.
     *
     * The mode saved on the attempt is preferred. The quiz setting is used when
     * the attempt has no stored mode.
     *
     * @param \stdClass $attempt Quiz attempt
     * @return string
     */
    protected static function proctoring_mode(\stdClass $attempt): string {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

        $mode = $DB->get_field_sql(
            "SELECT sessionmode
               FROM {quizaccess_quizproctoring_ma}
              WHERE attemptid = :attemptid
                AND quizid = :quizid
                AND sessionmode IS NOT NULL
                AND sessionmode <> ''
           ORDER BY timemodified DESC",
            ['attemptid' => $attempt->id, 'quizid' => $attempt->quiz],
            IGNORE_MULTIPLE
        );
        if (!in_array($mode, ['monitor', 'verify_later', 'verify_live'], true)) {
            $settings = quizaccess_quizproctoring_get_quiz_settings((int) $attempt->quiz);
            $mode = $settings ? quizaccess_quizproctoring_session_mode($settings) : '';
        }
        $stringid = 'proctoringmode_' . $mode;
        if ($mode === '' || !get_string_manager()->string_exists($stringid, 'quizaccess_quizproctoring')) {
            return $mode !== '' ? (string) $mode : '-';
        }
        return get_string($stringid, 'quizaccess_quizproctoring');
    }

    /**
     * Latest device string stored for this attempt, then for this user on the quiz.
     *
     * @param \stdClass $attempt Quiz attempt
     * @return string
     */
    protected static function deviceinfo(\stdClass $attempt): string {
        global $DB;

        $device = $DB->get_field_sql(
            "SELECT deviceinfo
               FROM {quizaccess_quizproctoring_ma}
              WHERE attemptid = :attemptid
                AND quizid = :quizid
                AND deleted = 0
                AND deviceinfo IS NOT NULL
                AND deviceinfo <> ''
           ORDER BY timemodified DESC",
            ['attemptid' => $attempt->id, 'quizid' => $attempt->quiz],
            IGNORE_MULTIPLE
        );
        if (!$device) {
            $device = $DB->get_field_sql(
                "SELECT deviceinfo
                   FROM {quizaccess_quizproctoring_ma}
                  WHERE userid = :userid
                    AND quizid = :quizid
                    AND deleted = 0
                    AND deviceinfo IS NOT NULL
                    AND deviceinfo <> ''
               ORDER BY timemodified DESC",
                ['userid' => $attempt->userid, 'quizid' => $attempt->quiz],
                IGNORE_MULTIPLE
            );
        }

        return trim((string) $device);
    }

    /**
     * Split a stored device string into label and value rows.
     *
     * @param string $deviceinfo Stored device text
     * @return array
     */
    protected static function device_rows(string $deviceinfo): array {
        if ($deviceinfo === '') {
            return [];
        }

        $rows = [];
        foreach (preg_split('/\s+\|\s+/', $deviceinfo) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $split = preg_split('/:\s+/', $part, 2);
            if (count($split) === 2 && $split[0] !== '' && $split[1] !== '') {
                $rows[] = self::pair($split[0], $split[1]);
            } else {
                $rows[] = self::pair(get_string('deviceinformation', 'quizaccess_quizproctoring'), $part);
            }
        }

        return $rows;
    }

    /**
     * One label and value pair.
     *
     * @param string $stringid Language string for the label
     * @param string $value Display value
     * @param string $url Optional link for the value
     * @return array
     */
    protected static function row(string $stringid, string $value, string $url = ''): array {
        return self::pair(get_string($stringid, 'quizaccess_quizproctoring'), $value, $url);
    }

    /**
     * One label and value pair.
     *
     * @param string $label Row label
     * @param string $value Display value
     * @param string $url Optional link for the value
     * @return array
     */
    protected static function pair(string $label, string $value, string $url = ''): array {
        return [
            'label' => $label,
            'value' => $value,
            'url' => $url,
            'islink' => $url !== '',
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $pair = new external_single_structure([
            'label' => new external_value(PARAM_TEXT, 'Row label'),
            'value' => new external_value(PARAM_TEXT, 'Row value'),
            'url' => new external_value(PARAM_URL, 'Optional link for the value', VALUE_DEFAULT, ''),
            'islink' => new external_value(PARAM_BOOL, 'Whether the value is a link', VALUE_DEFAULT, false),
        ]);

        return new external_single_structure([
            'title' => new external_value(PARAM_TEXT, 'Popup title'),
            'summarylabel' => new external_value(PARAM_TEXT, 'Attempt summary tab'),
            'devicelabel' => new external_value(PARAM_TEXT, 'Device tab'),
            'detailslabel' => new external_value(PARAM_TEXT, 'Details column'),
            'informationlabel' => new external_value(PARAM_TEXT, 'Information column'),
            'rows' => new external_multiple_structure($pair, 'Summary rows'),
            'devices' => new external_multiple_structure($pair, 'Device rows'),
            'hasdevice' => new external_value(PARAM_BOOL, 'Whether device rows exist'),
            'nodevice' => new external_value(PARAM_TEXT, 'Empty device message'),
        ]);
    }
}
