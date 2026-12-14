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
 * Audio File
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

require_login();
require_sesskey();
$filename = required_param('file', PARAM_FILE);
$audiorecord = $DB->get_record('quizaccess_quizproctoring_au', [
    'audioname' => $filename,
    'deleted' => 0,
], '*', MUST_EXIST);
[$cm, , $context] = quizaccess_quizproctoring_require_report_access((int) $audiorecord->quizid);
quizaccess_quizproctoring_require_student_report_access($cm, $context, (int) $audiorecord->userid);

$content = quizaccess_quizproctoring_get_audio_content($audiorecord);
if ($content !== null) {
    // Prefer bytes from the active storage (S3 when selected), then File API /
    // dataroot fallbacks already handled inside get_audio_content().
    $storedfile = quizaccess_quizproctoring_get_audio_file($audiorecord);
    if ($storedfile && quizaccess_quizproctoring_image_storage() !== 's3') {
        send_stored_file($storedfile, null, 0, false);
    }
    send_file(
        $content,
        $filename,
        null,
        0,
        true,
        false,
        quizaccess_quizproctoring_audio_mimetype($filename)
    );
}

throw new moodle_exception('filenotfound', 'error');
