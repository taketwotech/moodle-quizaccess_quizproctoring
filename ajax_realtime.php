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
 * AJAX call to save image file in real time and make it part of moodle file.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');
require_login();
require_sesskey();

$img = optional_param('imgBase64', '', PARAM_RAW);
$cmid = required_param('cmid', PARAM_INT);
$attemptid = required_param('attemptid', PARAM_INT);
$mainimage = optional_param('mainimage', false, PARAM_BOOL);
$validate = required_param('validate', PARAM_RAW);
$teachersub = optional_param('teachersub', 0, PARAM_INT);
$context = context_module::instance($cmid);
$PAGE->set_context($context);

if (!$cm = get_coursemodule_from_id('quiz', $cmid)) {
    throw new moodle_exception('invalidcoursemodule');
}
if (empty($attemptid) || !$DB->record_exists('quiz_attempts', [
    'id' => $attemptid,
    'userid' => $USER->id,
    'quiz' => $cm->instance,
])) {
    throw new moodle_exception('invalidattemptid', 'quiz');
}

// A screen-sharing-only attempt has no webcam and no microphone, so an alert
// about either can only come from a browser running a cached copy of the older
// script. Stored, they turned up as camera and microphone warnings in reports
// for a quiz that never used them.
$realtimecm = get_coursemodule_from_id('quiz', $cmid);
if (
    $realtimecm &&
    in_array($validate, quizaccess_quizproctoring_webcam_statuses(), true) &&
    $DB->get_field('quizaccess_quizproctoring', 'screenshareonly', ['quizid' => $realtimecm->instance])
) {
    echo json_encode(['status' => 'ignored']);
    die();
}

// Face checks run live only in Verify live. Monitor records tab and focus.
// Verify later stores frames and checks them after the exam.
if ($realtimecm && in_array($validate, ['noface', 'multiface', 'eyesnotopen', 'objectsdetected'], true)) {
    $realtimesettings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $realtimecm->instance])
    );
    if (quizaccess_quizproctoring_session_mode($realtimesettings) !== 'verify_live') {
        echo json_encode(['status' => 'ignored']);
        die();
    }
}

if ($validate === 'eyecheckoff') {
    set_user_preference('eye_detection', 0, $USER->id);
    if ($teachersub) {
        $DB->execute(
            "UPDATE {quizaccess_quizproctoring_ma}
                      SET iseyecheck = 0,
                          iseyedisabledbyteacher = 1
                      WHERE attemptid = ? AND userid = ?",
            [$attemptid, $USER->id]
        );
    } else {
        $DB->execute(
            "UPDATE {quizaccess_quizproctoring_ma}
                      SET iseyecheck = 0
                      WHERE attemptid = ? AND userid = ?",
            [$attemptid, $USER->id]
        );
    }
    echo json_encode(['status' => 'eyecheckoff']);
    exit;
}

if (!$mainimage) {
    $attemptstate = $DB->get_field('quiz_attempts', 'state', [
        'id' => $attemptid,
        'userid' => $USER->id,
        'quiz' => $cm->instance,
    ]);
    if ($attemptstate !== 'inprogress') {
        echo json_encode(['success' => 1]);
        exit;
    }
}

$mainentry = quizaccess_quizproctoring_get_main_proctor($USER->id, $cm->instance, $attemptid);
$context = context_module::instance($cm->id);
$PAGE->set_context($context);

if ($validate === 'eyecheckstatus') {
    $iseyecheck = ($mainentry && $mainentry->iseyecheck) ? 1 : 0;
    echo json_encode([
        'status' => $iseyecheck ? 'eyecheckon' : 'eyecheckoff',
        'iseyecheck' => $iseyecheck,
    ]);
    exit;
}

if ($mainentry && !$mainentry->iseyecheck && ($validate === 'eyesnotopen')) {
    echo json_encode(['status' => 'eyecheckoff']);
    exit;
}

$eyecheckon = false;
if ($mainentry && $mainentry->iseyecheck == 1 && $validate === 'eyesnotopen') {
    set_user_preference('eye_detection', 1, $USER->id);
    $eyecheckon = true;
}

// Emit JSON for a realtime store attempt (handles moodle_exception as alert payload).
$emitrealtimeviolation = function (
    string $status,
    bool $useeyecheckon = false
) use (
    $img,
    $cmid,
    $attemptid,
    $cm,
    $mainimage,
    $eyecheckon
): void {
    $json = quizproctoring_storeimage_realtime_response(
        $img,
        $cmid,
        $attemptid,
        $cm->instance,
        $mainimage,
        $status,
        '',
        $useeyecheckon ? $eyecheckon : false
    );
    if ($json !== null) {
        echo json_encode($json);
        die();
    }
};

if ($mainentry && !$mainentry->isautosubmit) {
    switch ($validate) {
        case 'noface':
            if (!$mainimage) {
                $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED);
            } else {
                throw new moodle_exception(
                    QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED,
                    'quizaccess_quizproctoring',
                    '',
                    ''
                );
            }
            break;
        case 'multiface':
            if (!$mainimage) {
                $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED);
            } else {
                throw new moodle_exception(
                    QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED,
                    'quizaccess_quizproctoring',
                    '',
                    ''
                );
            }
            break;
        case 'eyesnotopen':
            if (!$mainimage) {
                $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED, true);
                if ($eyecheckon) {
                    echo json_encode([
                        'status' => 'eyecheckon',
                        'errorcode' => 1,
                        'error' => get_string('eyesnotopened', 'quizaccess_quizproctoring', ''),
                    ]);
                    die();
                }
            } else {
                throw new moodle_exception(
                    QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED,
                    'quizaccess_quizproctoring',
                    '',
                    ''
                );
            }
            break;
        case 'objectsdetected':
            if (!$mainimage) {
                $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_OBJECTDETECTED);
            } else {
                throw new moodle_exception(
                    QUIZACCESS_QUIZPROCTORING_OBJECTDETECTED,
                    'quizaccess_quizproctoring',
                    '',
                    ''
                );
            }
            break;
        case 'nocameradetected':
            if (!$mainimage) {
                $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED);
            } else {
                throw new moodle_exception(
                    QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED,
                    'quizaccess_quizproctoring',
                    '',
                    ''
                );
            }
            break;
        case 'nocameradisabled':
            if (!$mainimage) {
                $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED);
            } else {
                throw new moodle_exception(
                    QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED,
                    'quizaccess_quizproctoring',
                    '',
                    ''
                );
            }
            break;
        case 'nomicrophonedisabled':
            if (!$mainimage) {
                $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED);
            } else {
                throw new moodle_exception(
                    QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED,
                    'quizaccess_quizproctoring',
                    '',
                    ''
                );
            }
            break;
    }
    die();
}
