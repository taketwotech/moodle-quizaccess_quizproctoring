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
 * Store a teacher alert, finish an attempt, or read the eye-check flag.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (!defined('AJAX_SCRIPT')) {
    define('AJAX_SCRIPT', true);
}
if (!defined('MOODLE_INTERNAL')) {
    require_once(__DIR__ . '/../../../../config.php');
}
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once(__DIR__ . '/compat.php');
require_once(__DIR__ . '/lib.php');

/**
 * @param int $attemptid Attempt id
 * @param bool $eyeoff Read the eye-check flag
 * @param int $quizid Quiz id
 * @param int $userid Student user id
 * @param string $alertmessage Alert text
 * @param bool $quizsubmit Finish the attempt
 * @param int $teacherid Teacher user id
 * @return array
 */
function quizaccess_quizproctoring_service_send_alert(
    $attemptid,
    $eyeoff,
    $quizid,
    $userid,
    $alertmessage,
    $quizsubmit,
    $teacherid
) {
    global $DB, $PAGE;
    if ($eyeoff) {
        $eyeattempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
        [, , $eyecontext] = quizaccess_quizproctoring_require_quiz_context((int) $eyeattempt->quiz);
        \external_api::validate_context($eyecontext);
        quizaccess_quizproctoring_require_attempt_actor($attemptid, (int) $eyeattempt->quiz, $eyecontext);
        $eyeoffdata = $DB->get_record('quizaccess_quizproctoring_ma', [
            'attemptid' => $attemptid,
            'userid' => $eyeattempt->userid,
        ]);
        return [
            'success' => true,
            'eyeoffdisable' => $eyeoffdata ? (int) $eyeoffdata->iseyecheck : 0,
        ];
    }

    [$cm, $course, $context] = quizaccess_quizproctoring_require_quiz_context($quizid);
    $PAGE->set_context($context);
    \external_api::validate_context($context);
    quizaccess_quizproctoring_require_attempt_actor($attemptid, $quizid, $context, $userid);

    if ($quizsubmit) {
        $attemptobj = \mod_quiz\quiz_attempt::create($attemptid);
        quizaccess_quizproctoring_close_attempt_session($attemptid, 'terminated');
        $attemptobj->process_finish(time(), false);
        $autosubmitdata = $DB->get_record('quizaccess_quizproctoring_ma', [
            'userid' => $userid,
            'quizid' => $quizid,
            'attemptid' => $attemptid,
            'image_status' => 'M',
        ]);
        $autosubmitdata->issubmitbyteacher = 1;
        $DB->update_record('quizaccess_quizproctoring_ma', $autosubmitdata);
        return [
            'success' => true,
            'redirect' => true,
            'msg' => get_string('autosubmitbyteacher', 'quizaccess_quizproctoring'),
            'url' => $attemptobj->review_url()->out(false),
        ];
    }

    $record = new stdClass();
    $record->userid = $userid;
    $record->quizid = $quizid;
    $record->attemptid = $attemptid;
    $record->alertmessage = $alertmessage;
    $record->teacherid = $teacherid;
    $record->timecreated = time();
    $DB->insert_record('quizaccess_quizproctoring_al', $record);
    return [
        'success' => true,
        'msg' => 'Alert sent successfully!',
    ];
}

if (!defined('QUIZACCESS_QUIZPROCTORING_AS_LIBRARY')) {
    require_login();
    require_sesskey();
    echo json_encode(quizaccess_quizproctoring_service_send_alert(
        required_param('attemptid', PARAM_INT),
        optional_param('eyeoff', false, PARAM_BOOL),
        optional_param('quizid', 0, PARAM_INT),
        optional_param('userid', 0, PARAM_INT),
        optional_param('alertmessage', '', PARAM_TEXT),
        optional_param('quizsubmit', false, PARAM_BOOL),
        optional_param('teacherid', 0, PARAM_INT)
    ));
}
