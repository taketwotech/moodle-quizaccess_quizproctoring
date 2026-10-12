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
 * Read or change eye tracking for an attempt.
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

/**
 * @param int $cmid Course module id
 * @param int $attemptid Attempt id
 * @param int $targetuserid Student user id
 * @param string $action enable, disable or getpreference
 * @param int $setglobal Apply to every quiz
 * @return array
 */
function quizaccess_quizproctoring_service_eye_tracking($cmid, $attemptid, $targetuserid, $action, $setglobal) {
    global $DB;
    $context = context_module::instance($cmid);
    \external_api::validate_context($context);
    require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

    if ($action === 'getpreference') {
        $globalpref = get_user_preferences('eye_detection_global', null, $targetuserid);
        return [
            'success' => true,
            'globalpreference' => $globalpref === null ? null : (int) $globalpref,
        ];
    }

    $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
    if ($attempt->userid != $targetuserid) {
        return ['success' => false, 'error' => 'Invalid attempt'];
    }

    $proctorrecord = $DB->get_record('quizaccess_quizproctoring_ma', [
        'attemptid' => $attemptid,
        'userid' => $targetuserid,
    ], '*', MUST_EXIST);

    $newstate = ($action === 'enable') ? 1 : 0;
    $proctorrecord->iseyecheck = $newstate;
    $proctorrecord->iseyedisabledbyteacher = ($action === 'disable') ? 1 : 0;
    $DB->update_record('quizaccess_quizproctoring_ma', $proctorrecord);
    set_user_preference('eye_detection', $newstate, $targetuserid);
    if ($setglobal == 1) {
        set_user_preference('eye_detection_global', 0, $targetuserid);
    } else {
        unset_user_preference('eye_detection_global', $targetuserid);
    }
    return [
        'success' => true,
        'iseyecheck' => $newstate,
        'action' => $action,
    ];
}

if (!defined('QUIZACCESS_QUIZPROCTORING_AS_LIBRARY')) {
    require_login();
    require_sesskey();
    echo json_encode(quizaccess_quizproctoring_service_eye_tracking(
        required_param('cmid', PARAM_INT),
        required_param('attemptid', PARAM_INT),
        required_param('userid', PARAM_INT),
        required_param('action', PARAM_ALPHA),
        optional_param('setglobal', 0, PARAM_INT)
    ));
}
