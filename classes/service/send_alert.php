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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Store a teacher alert, finish an attempt, or read the eye-check flag.
 *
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
    $attempt = quizaccess_quizproctoring_require_attempt_actor($attemptid, $quizid, $context, $userid);
    // The posted user id is optional and is 0 when the client omits it. The
    // attempt row is the student this request is allowed to act for.
    $userid = (int) $attempt->userid;

    if ($quizsubmit) {
        $attemptobj = \quizaccess_quizproctoring\quiz_attempt::create($attemptid);
        quizaccess_quizproctoring_close_attempt_session($attemptid, 'terminated');
        $attemptobj->process_finish(time(), false);
        // Prefer the identity/main row. If the attempt never took a photo
        // (screen-share only), still record the terminate so scoring and the
        // journey can treat it like auto-submit (same 50-point finding).
        $main = quizaccess_quizproctoring_get_main_proctor($userid, $quizid, $attemptid);
        if (!$main) {
            $main = $DB->get_record_select(
                'quizaccess_quizproctoring_ma',
                'userid = :userid AND quizid = :quizid AND attemptid = :attemptid AND deleted = 0',
                [
                    'userid' => $userid,
                    'quizid' => $quizid,
                    'attemptid' => $attemptid,
                ],
                '*',
                IGNORE_MULTIPLE
            );
        }
        if ($main) {
            $main->issubmitbyteacher = 1;
            $main->timemodified = time();
            $DB->update_record('quizaccess_quizproctoring_ma', $main);
        } else {
            $DB->insert_record('quizaccess_quizproctoring_ma', (object) [
                'userid' => $userid,
                'quizid' => $quizid,
                'attemptid' => $attemptid,
                'userimg' => '',
                'user_identity' => 0,
                'image_status' => 'M',
                'timecreated' => time(),
                'timemodified' => time(),
                'deleted' => 0,
                'status' => '',
                'isautosubmit' => 0,
                'issubmitbyteacher' => 1,
                'iseyedisabledbyteacher' => 0,
                'warningemailtriggered' => 0,
            ]);
        }
        $finished = $DB->get_record('quiz_attempts', ['id' => $attemptid]);
        if ($finished) {
            quizaccess_quizproctoring_score_attempt($finished);
        }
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
