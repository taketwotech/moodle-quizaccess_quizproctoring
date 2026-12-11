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
 * Record that one impersonation image was approved.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class approve_journey_image extends external_api {

    /**
     * Parameters for approving one image.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'imageid' => new external_value(PARAM_INT, 'Captured image id'),
        ]);
    }

    /**
     * Mark the impersonation image approved by the current user.
     *
     * @param int $cmid Course module id
     * @param int $imageid Captured image id
     * @return array
     */
    public static function execute(int $cmid, int $imageid): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

        [
            'cmid' => $cmid,
            'imageid' => $imageid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'imageid' => $imageid,
        ]);

        $image = $DB->get_record('quizaccess_quizproctoring_da', ['id' => $imageid, 'deleted' => 0], '*', MUST_EXIST);
        if ($image->status !== QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED) {
            throw new moodle_exception('invalidparameter');
        }
        $cm = get_coursemodule_from_instance('quiz', $image->quizid, 0, false, MUST_EXIST);
        if ((int) $cm->id !== $cmid) {
            throw new moodle_exception('invalidcoursemodule');
        }
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);
        quizaccess_quizproctoring_require_student_report_access($cm, $context, (int) $image->userid);
        if (!quizaccess_quizproctoring_score_manipulation_enabled()) {
            throw new moodle_exception('nopermissions', 'error', '', get_string('approveimage', 'quizaccess_quizproctoring'));
        }

        $attempt = $DB->get_record('quiz_attempts', ['id' => $image->attemptid], 'id, state', MUST_EXIST);
        if ((string) $attempt->state === 'inprogress') {
            throw new moodle_exception('attemptinprogress', 'quizaccess_quizproctoring');
        }

        $image->teacherapproved = 1;
        $image->teacherapprovedby = (int) $USER->id;
        $image->timemodified = time();
        $DB->update_record('quizaccess_quizproctoring_da', $image);

        return [
            'imageid' => (int) $image->id,
            'approved' => true,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'imageid' => new external_value(PARAM_INT, 'Approved image id'),
            'approved' => new external_value(PARAM_BOOL, 'Whether the image is approved'),
        ]);
    }
}
