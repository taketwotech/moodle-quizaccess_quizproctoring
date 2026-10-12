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
 * Return the identity document URL for an attempt.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (!defined('AJAX_SCRIPT')) {
    define('AJAX_SCRIPT', true);
}
if (!defined('MOODLE_INTERNAL')) {
    require_once(__DIR__ . '/../../../../config.php');
}
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * @param int $userid Student user id
 * @param int $attemptid Attempt id
 * @param int $quizid Quiz id
 * @return array
 */
function quizaccess_quizproctoring_service_identity($userid, $attemptid, $quizid) {
    global $DB;
    [, , $context] = quizaccess_quizproctoring_require_quiz_context($quizid);
    \external_api::validate_context($context);
    $url = '';
    if (
        $proctoringimage = $DB->get_record('quizaccess_quizproctoring_ma', [
            'attemptid' => $attemptid,
            'userid' => $userid,
            'quizid' => $quizid,
            'image_status' => 'M',
        ])
    ) {
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'quizaccess_quizproctoring', 'identity', $proctoringimage->id);
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            $url = moodle_url::make_file_url(
                '/pluginfile.php',
                '/' . $file->get_contextid() . '/quizaccess_quizproctoring/identity/' .
                    $file->get_itemid() . '/' . $file->get_filename()
            )->out(false);
        }
        if ($url) {
            return ['success' => true, 'url' => $url];
        }
    }
    return ['success' => false, 'message' => get_string('noimages', 'quizaccess_quizproctoring')];
}

if (!defined('QUIZACCESS_QUIZPROCTORING_AS_LIBRARY')) {
    require_login();
    echo json_encode(quizaccess_quizproctoring_service_identity(
        required_param('userid', PARAM_INT),
        required_param('attemptid', PARAM_INT),
        required_param('quizid', PARAM_INT)
    ));
}
