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
 * CSV and PDF download for the attempt proctoring report.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');
require_once($CFG->libdir . '/csvlib.class.php');
require_once($CFG->libdir . '/pdflib.php');

$format = required_param('format', PARAM_ALPHA);
$cmid = required_param('cmid', PARAM_INT);
$quizid = required_param('quizid', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$scoreband = optional_param('scoreband', '', PARAM_ALPHANUM);

require_sesskey();

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
if ((int) $cm->instance !== $quizid) {
    throw new moodle_exception('invalidcoursemodule');
}
$course = get_course($cm->course);
require_login($course, true, $cm);
$context = context_module::instance($cmid);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

if (!in_array($scoreband, ['high', 'medium', 'low', 'clean'], true)) {
    $scoreband = '';
}
if ($groupid && !$DB->record_exists('groups', ['id' => $groupid, 'courseid' => $course->id])) {
    $groupid = 0;
}

$quiz = $DB->get_record('quiz', ['id' => $quizid], '*', MUST_EXIST);
$settings = quizaccess_quizproctoring_effective_settings(
    $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
);
$showscore = quizaccess_quizproctoring_session_mode($settings) !== 'monitor';
if (!$showscore) {
    $scoreband = '';
}
$groupjoin = '';
$params = [
    'quizid1' => $quizid,
    'quizid2' => $quizid,
];
if ($groupid > 0) {
    $groupjoin = " JOIN {groups_members} gm ON gm.userid = u.id AND gm.groupid = :groupid ";
    $params['groupid'] = $groupid;
}
$scorewhere = '';
$riskbands = [
    'high' => 'serious',
    'medium' => 'review',
    'low' => 'clean',
    'clean' => 'full',
];
if (isset($riskbands[$scoreband])) {
    $scorewhere = ' AND sc.score IS NOT NULL AND '
        . quizaccess_quizproctoring_score_level_sql('sc.score', $riskbands[$scoreband], 'risk');
    $params += quizaccess_quizproctoring_score_level_params($riskbands[$scoreband], 'risk');
}

$sql = "SELECT
    mp.attemptid AS pid, u.id, u.firstname, u.lastname, u.username, mp.deviceinfo,
    sc.score, sc.band,
    COUNT(CASE WHEN p.status = 'nofacedetected' THEN 1 END) AS noface_count,
    COUNT(CASE WHEN p.status = 'minimizedetected' THEN 1 END) AS minimize_count,
    COUNT(CASE WHEN p.status = 'multifacesdetected' THEN 1 END) AS multifacesdetected,
    COUNT(CASE WHEN p.status = 'facesnotmatched'
        AND (p.teacherapproved = 0 OR p.teacherapproved IS NULL) THEN 1 END) AS facesnotmatched,
    COUNT(CASE WHEN p.status IN ('nocameradetected', 'nocameradisabled') THEN 1 END) AS nocameradetected,
    COUNT(CASE WHEN p.status = 'eyesnotopened' THEN 1 END) AS eyesnotopened,
    COUNT(CASE WHEN (p.teacherapproved = 0 OR p.teacherapproved IS NULL)
        AND p.status IN ('minimizedetected', 'multifacesdetected',
    'nofacedetected', 'nocameradetected', 'nocameradisabled', 'eyesnotopened',
    'facesnotmatched') THEN 1 END) AS totalwarnings
FROM {user} u
JOIN {quizaccess_quizproctoring_ma} mp
    ON mp.userid = u.id AND mp.quizid = :quizid1 AND mp.deleted = 0
$groupjoin
LEFT JOIN {quizaccess_quizproctoring_sc} sc ON sc.attemptid = mp.attemptid
LEFT JOIN {quizaccess_quizproctoring_da} p
    ON p.userid = u.id AND p.quizid = :quizid2 AND p.deleted = 0 AND mp.attemptid = p.attemptid
WHERE mp.userimg IS NOT NULL AND mp.userimg != '' AND p.image_status != 'M'
    $scorewhere
GROUP BY mp.attemptid, u.id, u.firstname, u.lastname, u.username, mp.deviceinfo, sc.score, sc.band
ORDER BY totalwarnings DESC";
$records = $DB->get_records_sql($sql, $params);

$headers = [
    get_string('csvheader_student', 'quizaccess_quizproctoring'),
];
if ($showscore) {
    $headers[] = get_string('attemptreportscore', 'quizaccess_quizproctoring');
}
$headers = array_merge($headers, [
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
]);

$rows = [];
foreach ($records as $record) {
    $attempt = $DB->get_record('quiz_attempts', [
        'quiz' => $quizid,
        'userid' => $record->id,
        'id' => $record->pid,
    ]);
    $timestart = $attempt ? userdate($attempt->timestart, get_string('strftimedatetime', 'langconfig')) : '-';
    $photosurl = (new moodle_url('/mod/quiz/accessrule/quizproctoring/reviewattempts.php', [
        'userid' => $record->id,
        'cmid' => $cmid,
        'quizid' => $quizid,
    ]))->out(false);
    if ($record->score === null || $record->band === null) {
        $score = get_string('scorenotyet', 'quizaccess_quizproctoring');
    } else {
        $score = (int) $record->score . '%';
    }
    $row = [
        $record->firstname . ' ' . $record->lastname . ' (' . $record->username . ')',
    ];
    if ($showscore) {
        $row[] = $score;
    }
    $rows[] = array_merge($row, [
        $record->minimize_count,
        $record->nocameradetected,
        $record->noface_count,
        $record->eyesnotopened,
        $record->multifacesdetected,
        $record->facesnotmatched,
        $record->totalwarnings,
        $record->deviceinfo,
        $timestart,
        $photosurl,
    ]);
}

$filename = clean_param('proctoring_report_' . (int) $cmid . '_' . clean_param($course->shortname, PARAM_FILE), PARAM_FILE);

if ($format === 'csv') {
    $writer = new csv_export_writer();
    $writer->set_filename($filename);
    $writer->add_data($headers);
    foreach ($rows as $row) {
        $writer->add_data($row);
    }
    $writer->download_file();
    exit;
}

if ($format !== 'pdf') {
    throw new moodle_exception('invalidparameter');
}

$pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Moodle');
$pdf->SetTitle(get_string('pdf_title', 'quizaccess_quizproctoring'));
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->AddPage();

$pdf->SetFont('freeserif', 'B', 14);
$pdf->Cell(0, 10, get_string('pdf_title', 'quizaccess_quizproctoring'), 0, 1, 'C');
$pdf->Ln(2);

$quizopen = $quiz->timeopen ? userdate($quiz->timeopen, get_string('strftimerecent', 'langconfig')) : '-';
$pdf->SetFont('freeserif', 'B', 11);
$pdf->Cell(60, 8, get_string('pdf_course', 'quizaccess_quizproctoring'), 1, 0, 'C');
$pdf->Cell(80, 8, get_string('pdf_assessment', 'quizaccess_quizproctoring'), 1, 0, 'C');
$pdf->Cell(40, 8, get_string('pdf_date', 'quizaccess_quizproctoring'), 1, 1, 'C');
$pdf->SetFont('freeserif', '', 11);
$pdf->MultiCell(60, 8, format_string($course->fullname), 1, 'C', false, 0);
$pdf->MultiCell(80, 8, format_string($quiz->name), 1, 'C', false, 0);
$pdf->MultiCell(40, 8, $quizopen, 1, 'C', false, 1);
$pdf->Ln(4);

$pdf->SetFont('freeserif', 'B', 12);
$pdf->Cell(0, 8, get_string('pdf_analysis_title', 'quizaccess_quizproctoring', $quizid), 0, 1, 'C');
$pdf->Ln(2);

if (!$rows) {
    $pdf->SetFont('freeserif', '', 11);
    $pdf->Write(0, get_string('norecordsfound', 'quizaccess_quizproctoring'));
    $pdf->Output($filename . '.pdf', 'D');
    exit;
}

$pdfheaders = [
    get_string('pdf_student', 'quizaccess_quizproctoring'),
];
$widths = [24];
if ($showscore) {
    $pdfheaders[] = get_string('attemptreportscore', 'quizaccess_quizproctoring');
    $widths[] = 14;
}
$pdfheaders = array_merge($pdfheaders, [
    get_string('pdf_tabswitch', 'quizaccess_quizproctoring'),
    get_string('pdf_nocamera', 'quizaccess_quizproctoring'),
    get_string('pdf_noface', 'quizaccess_quizproctoring'),
    get_string('pdf_noeye', 'quizaccess_quizproctoring'),
    get_string('pdf_multiface', 'quizaccess_quizproctoring'),
    get_string('pdf_facemismatch', 'quizaccess_quizproctoring'),
    get_string('pdf_total', 'quizaccess_quizproctoring'),
    get_string('deviceinfo', 'quizaccess_quizproctoring'),
    get_string('pdf_time', 'quizaccess_quizproctoring'),
    get_string('pdf_photos', 'quizaccess_quizproctoring'),
]);
$widths = array_merge($widths, [14, 12, 12, 12, 12, 16, 12, 28, 16, 12]);
$pdf->SetFont('freeserif', 'B', 6);
foreach ($pdfheaders as $index => $header) {
    $pdf->Cell($widths[$index], 7, $header, 1, 0, 'C');
}
$pdf->Ln();

$recordlist = array_values($records);
$pdf->SetFont('freeserif', '', 6);
foreach ($recordlist as $index => $record) {
    $row = $rows[$index];
    $values = $row;
    $photocol = count($values) - 1;
    $devicecol = $photocol - 2;
    $values[$devicecol] = str_replace(' | ', "\n", (string) $record->deviceinfo);
    $values[$photocol] = get_string('pdf_view', 'quizaccess_quizproctoring');
    $height = 6;
    foreach ($values as $cellindex => $value) {
        $height = max($height, $pdf->getStringHeight($widths[$cellindex], (string) $value));
    }
    $x = $pdf->GetX();
    $y = $pdf->GetY();
    if ($y + $height > $pdf->getPageHeight() - 12) {
        $pdf->AddPage();
        $x = $pdf->GetX();
        $y = $pdf->GetY();
    }
    $offset = 0;
    foreach ($values as $cellindex => $value) {
        $pdf->SetXY($x + $offset, $y);
        if ($cellindex === $photocol) {
            $pdf->SetFont('freeserif', 'U', 6);
            $pdf->SetTextColor(0, 0, 255);
            $pdf->Cell($widths[$cellindex], $height, (string) $value, 1, 0, 'C', false, $row[$photocol]);
            $pdf->SetFont('freeserif', '', 6);
            $pdf->SetTextColor(0, 0, 0);
        } else {
            $pdf->MultiCell($widths[$cellindex], $height, (string) $value, 1, 'C', false, 0);
        }
        $offset += $widths[$cellindex];
    }
    $pdf->SetXY($x, $y + $height);
}
$pdf->Output($filename . '.pdf', 'D');
exit;
