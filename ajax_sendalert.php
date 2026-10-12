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
 * AJAX call to save alert in real time and make it part of moodle file
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once(__DIR__ . '/compat.php');
require_once(__DIR__ . '/lib.php');
require_login();
require_sesskey();
global $DB, $USER;
use mod_quiz\quiz_attempt;

$attemptid = required_param('attemptid', PARAM_INT);
$eyeoff = optional_param('eyeoff', false, PARAM_BOOL);

if ($eyeoff) {
    $eyeattempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
    [, , $eyecontext] = quizaccess_quizproctoring_require_quiz_context((int) $eyeattempt->quiz);
    quizaccess_quizproctoring_require_attempt_actor($attemptid, (int) $eyeattempt->quiz, $eyecontext);
    $eyeoffdata = $DB->get_record('quizaccess_quizproctoring_ma', [
        'attemptid' => $attemptid,
        'userid' => $eyeattempt->userid,
    ]);
    $response = [
        'success' => true,
        'eyeoffdisable' => $eyeoffdata ? (int) $eyeoffdata->iseyecheck : 0,
    ];
    echo json_encode($response);
    exit();
}

$quizid = required_param('quizid', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$alertmessage = optional_param('alertmessage', '', PARAM_TEXT);
$quizsubmit = optional_param('quizsubmit', false, PARAM_BOOL);
$teacherid = optional_param('teacherid', '', PARAM_INT);

[$cm, $course, $context] = quizaccess_quizproctoring_require_quiz_context($quizid);
$PAGE->set_context($context);
quizaccess_quizproctoring_require_attempt_actor($attemptid, $quizid, $context, $userid);

if ($quizsubmit) {
    $attemptobj = quiz_attempt::create($attemptid);
    // Before finish, so the session records terminated rather than submitted.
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
    echo json_encode(['success' => 'true', 'redirect' => 'true',
        'msg' => get_string('autosubmitbyteacher', 'quizaccess_quizproctoring'), 'url' => $attemptobj->review_url()->out()]);
    die();
} else {
    $record = new stdClass();
    $record->userid = $userid;
    $record->quizid = $quizid;
    $record->attemptid = $attemptid;
    $record->alertmessage = $alertmessage;
    $record->teacherid = $teacherid;
    $record->timecreated = time();

    $DB->insert_record('quizaccess_quizproctoring_al', $record);

    $response = [
        'success' => true,
        'msg' => 'Alert sent successfully!',
    ];
    echo json_encode($response);
    exit();
}
