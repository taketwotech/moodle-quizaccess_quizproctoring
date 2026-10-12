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
 * Queue the warning-threshold email.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (!defined('AJAX_SCRIPT')) {
    define('AJAX_SCRIPT', true);
}
if (!defined('MOODLE_INTERNAL')) {
    require_once(__DIR__ . '/../../../../config.php');
}
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * @param int $cmid Course module id
 * @param int $quizid Quiz id
 * @param int $attemptid Attempt id
 * @param int $warningemailcount Warnings counted in the browser
 * @return array
 */
function quizaccess_quizproctoring_service_warning_email($cmid, $quizid, $attemptid, $warningemailcount) {
    global $DB, $USER, $PAGE;
    [$cm, $course, $context] = quizaccess_quizproctoring_require_quiz_context_cm($cmid);
    if ((int) $cm->instance !== $quizid) {
        throw new moodle_exception('invalidcoursemodule');
    }
    $PAGE->set_context($context);
    \external_api::validate_context($context);
    $DB->get_record('quiz_attempts', [
        'id' => $attemptid,
        'quiz' => $quizid,
        'userid' => $USER->id,
    ], '*', MUST_EXIST);
    if (has_capability('mod/quiz:attempt', $context)) {
        require_capability('mod/quiz:attempt', $context);
    } else {
        require_capability('mod/quiz:preview', $context);
    }

    $settings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
    );
    if (
        !$settings ||
        (int) $settings->warning_threshold !== 0 ||
        empty($settings->warning_email_threshold)
    ) {
        return ['status' => 'ignored'];
    }
    if ((int) $warningemailcount === (int) $settings->warning_email_threshold) {
        quizaccess_quizproctoring_schedule_warning_email(
            $course->id,
            $cmid,
            $quizid,
            $USER->id,
            $attemptid,
            $warningemailcount
        );
        return ['status' => 'queued'];
    }
    return ['status' => 'noaction'];
}

if (!defined('QUIZACCESS_QUIZPROCTORING_AS_LIBRARY')) {
    require_login();
    require_sesskey();
    echo json_encode(quizaccess_quizproctoring_service_warning_email(
        required_param('cmid', PARAM_INT),
        required_param('quizid', PARAM_INT),
        required_param('attemptid', PARAM_INT),
        required_param('warningemailcount', PARAM_INT)
    ));
}
