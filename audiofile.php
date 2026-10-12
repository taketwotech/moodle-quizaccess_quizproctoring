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
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

require_login();
$filename = required_param('file', PARAM_FILE);
$audiorecord = $DB->get_record('quizaccess_quizproctoring_au', [
    'audioname' => $filename,
    'deleted' => 0,
], '*', MUST_EXIST);
quizaccess_quizproctoring_require_report_access((int) $audiorecord->quizid);

$basedir = $CFG->dataroot . '/quizproctoring/audio';
$filepath = $basedir . '/' . $filename;
$realbase = realpath($basedir);
$realpath = realpath($filepath);
if (
    $realpath === false ||
    $realbase === false ||
    strpos($realpath, $realbase . DIRECTORY_SEPARATOR) !== 0
) {
    header("HTTP/1.0 404 Not Found");
    echo "File not found.";
    exit;
}
$filepath = $realpath;

$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mimes = [
    'webm' => 'audio/webm',
    'm4a' => 'audio/mp4',
    'mp4' => 'audio/mp4',
    'aac' => 'audio/aac',
    'ogg' => 'audio/ogg',
];
$mime = isset($mimes[$ext]) ? $mimes[$ext] : (mime_content_type($filepath) ?: 'application/octet-stream');
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filepath));
header('Accept-Ranges: bytes');
header('Content-Disposition: inline; filename="' . basename($filepath) . '"');
readfile($filepath);
exit;
