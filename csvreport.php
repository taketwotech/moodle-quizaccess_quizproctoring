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
 * Create proctoring report in CSV format.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2025 Mahendra Soni
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_login();
require_sesskey();
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');
require_once($CFG->libdir . '/filelib.php');

$quizid = required_param('quizid', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
if ((int) $cm->instance !== $quizid) {
    throw new moodle_exception('invalidcoursemodule');
}

$context = context_module::instance($cmid);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

$course = get_course($cm->course);
$courselabel = clean_param($course->shortname, PARAM_FILE);
if ($courselabel === '') {
    $courselabel = 'course' . $course->id;
}

// Force user's language for translations.
if (!empty($USER->lang)) {
    $curlang = current_language();
    if ($curlang !== $USER->lang) {
        // Temporarily switch to user's language.
        $SESSION->forcelang = $USER->lang;
    }
}

$groupaccess = quizaccess_quizproctoring_report_group_access($cm, $course, $context, $groupid);
$groupsql = quizaccess_quizproctoring_report_group_sql('u.id', $groupaccess, 'csgrp');
$groupjoin = $groupsql['join'];
$params = [
    'quizid1' => $quizid,
    'quizid2' => $quizid,
] + $groupsql['params'];
$groupwhere = $groupsql['where'];

$sql = "SELECT
    mp.attemptid AS pid, u.id, u.firstname, u.lastname, u.username, mp.deviceinfo,
    COUNT(CASE WHEN p.status = 'nofacedetected' THEN 1 END) AS noface_count,
    COUNT(CASE WHEN p.status = 'minimizedetected' THEN 1 END) AS minimize_count,
    COUNT(CASE WHEN p.status = 'multifacesdetected' THEN 1 END) AS multifacesdetected,
    COUNT(CASE WHEN p.status = 'facesnotmatched' THEN 1 END) AS facesnotmatched,
    COUNT(CASE WHEN p.status IN ('nocameradetected', 'nocameradisabled') THEN 1 END) AS nocameradetected,
    COUNT(CASE WHEN p.status = 'eyesnotopened' THEN 1 END) AS eyesnotopened,
    COUNT(CASE WHEN p.status IN ('minimizedetected', 'multifacesdetected',
    'nofacedetected', 'nocameradetected', 'nocameradisabled', 'eyesnotopened',
    'facesnotmatched') THEN 1 END) AS totalwarnings
FROM {user} u
JOIN {quizaccess_quizproctoring_ma} mp
    ON mp.userid = u.id AND mp.quizid = :quizid1 AND mp.deleted = 0
$groupjoin
LEFT JOIN {quizaccess_quizproctoring_da} p
    ON p.userid = u.id AND p.quizid = :quizid2 AND p.deleted = 0 AND mp.attemptid = p.attemptid
WHERE mp.userimg IS NOT NULL AND mp.userimg != ''  AND p.image_status != 'M'
    $groupwhere
GROUP BY mp.attemptid, u.id, u.firstname, u.lastname, u.username, mp.deviceinfo
ORDER BY totalwarnings DESC";

$records = $DB->get_records_sql($sql, $params);

$filename = clean_param('proctoring_report_' . (int) $cmid . '_' . $courselabel . '.csv', PARAM_FILE);
$tempdir = make_temp_directory('quizaccess_quizproctoring/reports');
$filepath = $tempdir . '/' . $filename;

$handle = fopen($filepath, 'w');

fputcsv($handle, [
    get_string('csvheader_student', 'quizaccess_quizproctoring'),
    get_string('csvheader_tabswitch', 'quizaccess_quizproctoring'),
    get_string('csvheader_nocamera', 'quizaccess_quizproctoring'),
    get_string('csvheader_noface', 'quizaccess_quizproctoring'),
    get_string('csvheader_noeye', 'quizaccess_quizproctoring'),
    get_string('csvheader_multiface', 'quizaccess_quizproctoring'),
    get_string('csvheader_facemismatch', 'quizaccess_quizproctoring'),
    get_string('csvheader_totalwarnings', 'quizaccess_quizproctoring'),
    get_string('deviceinfo', 'quizaccess_quizproctoring'),
    get_string('csvheader_starttime', 'quizaccess_quizproctoring'),
    get_string('csvheader_photoslink', 'quizaccess_quizproctoring'),
], ',', '"', '\\');

foreach ($records as $r) {
    $attempt = $DB->get_record('quiz_attempts', [
        'quiz' => $quizid,
        'userid' => $r->id,
        'id' => $r->pid,
    ]);

    $timestart = $attempt ? userdate($attempt->timestart, get_string('strftimedatetime', 'langconfig')) : '-';

    $imagessurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/reviewattempts.php', [
        'userid' => $r->id,
        'cmid' => $cmid,
        'quizid' => $quizid,
    ]);

    $fullname = $r->firstname . ' ' . $r->lastname . ' (' . $r->username . ')';

    fputcsv($handle, [
        $fullname,
        $r->minimize_count,
        $r->nocameradetected,
        $r->noface_count,
        $r->eyesnotopened,
        $r->multifacesdetected,
        $r->facesnotmatched,
        $r->totalwarnings,
        $r->deviceinfo,
        $timestart,
        $imagessurl->out(false),
    ], ',', '"', '\\');
}

fclose($handle);

$fileurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/tempcsvdownload.php', [
    'filename' => $filename,
    'sesskey' => sesskey(),
]);

header('Content-Type: application/json');
echo json_encode(['url' => $fileurl->out(false)]);
