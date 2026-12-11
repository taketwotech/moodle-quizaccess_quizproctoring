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
use core_external\external_single_structure;
use core_external\external_value;
use moodle_exception;

/**
 * Rebuild the proctor score after an image was approved.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recalculate_attempt_score extends external_api {

    /**
     * Parameters for recalculating one attempt.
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
     * Score the attempt again, leaving approved impersonation images out.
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
        if (!quizaccess_quizproctoring_score_manipulation_enabled()) {
            throw new moodle_exception(
                'nopermissions',
                'error',
                '',
                get_string('recalculateproctorscore', 'quizaccess_quizproctoring')
            );
        }

        if ((string) $attempt->state === 'inprogress') {
            throw new moodle_exception('attemptinprogress', 'quizaccess_quizproctoring');
        }

        $row = quizaccess_quizproctoring_score_attempt($attempt);
        // Saved for this quiz attempt even when the score row is unchanged, so
        // the next page load does not offer the button again.
        quizaccess_quizproctoring_mark_score_recalculated((int) $attempt->quiz, (int) $attempt->id);
        if (!$row) {
            return [
                'score' => '',
                'hasscore' => false,
            ];
        }

        return [
            'score' => (int) $row->score . '%',
            'hasscore' => true,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'score' => new external_value(PARAM_TEXT, 'Recalculated proctor score'),
            'hasscore' => new external_value(PARAM_BOOL, 'Whether a score was written'),
        ]);
    }
}
