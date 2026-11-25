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
use quizaccess_quizproctoring\tabsessions;

/**
 * Record one tab leave or the matching return.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_tab_session extends external_api {

    /**
     * Parameters for a leave or return.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'action' => new external_value(PARAM_ALPHA, 'leave or return'),
            'page' => new external_value(PARAM_INT, 'Quiz page index', VALUE_DEFAULT, 0),
            'slot' => new external_value(PARAM_INT, 'Question slot', VALUE_DEFAULT, 0),
            'label' => new external_value(PARAM_TEXT, 'Question label from the attempt page', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Store the leave or close it when the student returns.
     *
     * @param int $cmid Course module id
     * @param int $attemptid Quiz attempt id
     * @param string $action leave or return
     * @param int $page Quiz page index
     * @param int $slot Question slot
     * @param string $label Question label
     * @return array
     */
    public static function execute(
        int $cmid,
        int $attemptid,
        string $action,
        int $page = 0,
        int $slot = 0,
        string $label = ''
    ): array {
        global $DB, $USER;

        [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'action' => $action,
            'page' => $page,
            'slot' => $slot,
            'label' => $label,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'action' => $action,
            'page' => $page,
            'slot' => $slot,
            'label' => $label,
        ]);

        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        if ((int) $cm->id !== $cmid) {
            throw new moodle_exception('invalidcoursemodule');
        }
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/quiz:attempt', $context);
        if ((int) $attempt->userid !== (int) $USER->id) {
            throw new moodle_exception('nopermissions', 'error', '', 'record tab session');
        }
        if (!$DB->get_manager()->table_exists('quizaccess_quizproctoring_tb')) {
            return ['success' => false, 'sessionid' => 0];
        }

        if ($action === 'leave') {
            $sessionid = tabsessions::record_leave(
                (int) $USER->id,
                (int) $attempt->quiz,
                (int) $attempt->id,
                $cmid,
                $page,
                $slot,
                $label
            );
            return ['success' => true, 'sessionid' => $sessionid];
        }

        if ($action === 'return') {
            $session = tabsessions::record_return((int) $USER->id, (int) $attempt->id, $page, $slot, $label);
            return ['success' => true, 'sessionid' => $session ? (int) $session->id : 0];
        }

        throw new moodle_exception('invalidparameter', 'error');
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the session was stored'),
            'sessionid' => new external_value(PARAM_INT, 'Tab session id, or 0 when a return had no open leave'),
        ]);
    }
}
