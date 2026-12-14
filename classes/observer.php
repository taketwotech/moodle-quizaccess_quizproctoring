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
 * Proctoring observers.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Proctoring observers class.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * handle quiz attempt started.
     *
     * @param stdClass $event
     * @return void
     */
    public static function quizproctoring_start_camera($event) {
        global $DB;
        // The attempt page embeds the upload ticket. Store /create-session
        // before that page is built, or the first view has no ticket and
        // presign waits for a reload.
        self::open_session_from_event($event, true);
        $eventdata = $event->get_data();
        if ($quizid = $eventdata['other']['quizid']) {
            if ($DB->record_exists('quizaccess_quizproctoring', ['quizid' => $quizid, 'enableproctoring' => 1])) {
                quizproctoring_camera_task($eventdata['contextinstanceid'], $eventdata['objectid'], $quizid);
            }
        }
    }

    /**
     * Open a session when the attempt starts.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function quizproctoring_attempt_started($event) {
        self::open_session_from_event($event, false);
    }

    /**
     * Close the session when the student submits.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function quizproctoring_attempt_submitted($event) {
        self::close_session_from_event($event, 'submitted');
    }

    /**
     * Close the session when the attempt is abandoned.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function quizproctoring_attempt_abandoned($event) {
        self::close_session_from_event($event, 'abandoned');
    }

    /**
     * Call /create-session from a quiz attempt event. Never throws.
     *
     * @param \core\event\base $event
     * @param bool $onlyifmissing Retry only when no decision is stored yet
     * @return void
     */
    private static function open_session_from_event($event, $onlyifmissing) {
        $eventdata = $event->get_data();
        $quizid = $eventdata['other']['quizid'] ?? 0;
        try {
            quizaccess_quizproctoring_open_attempt_session(
                $eventdata['objectid'],
                $quizid,
                $eventdata['relateduserid'] ?? 0,
                $eventdata['contextinstanceid'] ?? 0,
                $onlyifmissing
            );
        } catch (\Throwable $e) {
            return;
        }
    }

    /**
     * Call /end-session from a quiz attempt event. Never throws.
     *
     * @param \core\event\base $event
     * @param string $reason End reason
     * @return void
     */
    private static function close_session_from_event($event, $reason) {
        try {
            quizaccess_quizproctoring_close_attempt_session($event->objectid, $reason);
            tabsessions::close_open_for_attempt((int) $event->objectid);
        } catch (\Throwable $e) {
            return;
        }
    }

    /**
     * Receive a hook when quiz attempt is deleted and update record for proctoring in our DB
     *
     * @param stdClass $event
     * @return void
     */
    public static function quizproctoring_image_delete($event) {
        global $DB;
        $attemptid = (int) $event->objectid;
        if ($attemptid > 0) {
            $frames = $DB->get_records('quizaccess_quizproctoring_da', ['attemptid' => $attemptid]);
            foreach ($frames as $record) {
                quizaccess_quizproctoring_delete_record_files($record, 'quizaccess_quizproctoring_da');
            }
            $DB->set_field('quizaccess_quizproctoring_da', 'deleted', 1, ['attemptid' => $attemptid]);

            $mains = $DB->get_records('quizaccess_quizproctoring_ma', ['attemptid' => $attemptid]);
            foreach ($mains as $record) {
                quizaccess_quizproctoring_delete_record_files($record, 'quizaccess_quizproctoring_ma');
            }
            $DB->set_field('quizaccess_quizproctoring_ma', 'deleted', 1, ['attemptid' => $attemptid]);

            $audios = $DB->get_records('quizaccess_quizproctoring_au', ['attemptid' => $attemptid]);
            foreach ($audios as $record) {
                quizaccess_quizproctoring_delete_audio_file($record);
            }
            $DB->set_field('quizaccess_quizproctoring_au', 'deleted', 1, ['attemptid' => $attemptid]);

            if ($DB->get_manager()->table_exists('quizaccess_quizproctoring_tb')) {
                $DB->set_field('quizaccess_quizproctoring_tb', 'deleted', 1, ['attemptid' => $attemptid]);
            }
        }
        self::close_session_from_event($event, 'deleted');
    }
}
