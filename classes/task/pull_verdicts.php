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
 * Pull finished analyses back from ProctorLink.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\task;

/**
 * Ask ProctorLink what it has analysed, and store it as findings.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pull_verdicts extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pullverdicts', 'quizaccess_quizproctoring');
    }

    /**
     * Execute the task.
     *
     * @return bool
     */
    public function execute() {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

        $result = quizaccess_quizproctoring_pull_verdicts();
        mtrace(
            'ProctorLink verdicts: ' . $result['pulled'] . ' attempt(s), ' .
            $result['findings'] . ' finding(s), ' .
            ($result['images'] ?? 0) . ' image(s)' .
            ($result['moved'] ? '' : ', cursor unchanged')
        );

        return true;
    }
}
