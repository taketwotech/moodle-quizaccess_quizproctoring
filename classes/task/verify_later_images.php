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
 * Scheduled task that checks Verify later images after the exam ends.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\task;

/**
 * Face-check images that were only stored during a Verify later attempt.
 *
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_later_images extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('verifylaterimages', 'quizaccess_quizproctoring');
    }

    /**
     * Execute the task.
     *
     * @return bool
     */
    public function execute() {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');
        $results = quizaccess_quizproctoring_verify_later_images();
        mtrace(
            'Verify later images: processed ' . $results['processed'] .
            ', still pending ' . $results['pending'] .
            ', failed ' . $results['failed']
        );
        return true;
    }
}
