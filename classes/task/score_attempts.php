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
 * Score finished attempts so reviewers can sort a list instead of opening it.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\task;

/**
 * Build findings and a proctor score for attempts that have finished.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class score_attempts extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('scoreattempts', 'quizaccess_quizproctoring');
    }

    /**
     * Execute the task.
     *
     * @return bool
     */
    public function execute() {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

        $result = quizaccess_quizproctoring_score_pending();
        mtrace(
            'Proctor score: scored ' . $result['scored'] .
            ' of ' . $result['considered'] . ' attempt(s)'
        );

        return true;
    }
}
