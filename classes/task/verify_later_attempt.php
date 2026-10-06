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
 * Face-check one Verify later attempt as soon as it is submitted.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\task;

/**
 * Keeps checking one attempt until every stored image has a result.
 *
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_later_attempt extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('verifylaterimages', 'quizaccess_quizproctoring');
    }

    /**
     * Check this attempt, then queue another run while images are still pending.
     *
     * @return void
     */
    public function execute() {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

        $data = $this->get_custom_data();
        $attemptid = (int) ($data->attemptid ?? 0);
        if ($attemptid <= 0) {
            return;
        }

        $results = quizaccess_quizproctoring_verify_later_images($attemptid);
        if (!quizaccess_quizproctoring_verify_later_has_pending($attemptid)) {
            mtrace('Verify later attempt ' . $attemptid . ' is fully checked.');
            return;
        }

        $delay = !empty($results['timedout']) ? 15 : 60;
        quizaccess_quizproctoring_queue_verify_later_attempt($attemptid, $delay);
        mtrace(
            'Verify later attempt ' . $attemptid .
            ' still has unchecked images. Next try in ' . $delay . ' seconds.'
        );
    }
}
