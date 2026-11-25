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

if (!in_array($scoreband, ['gt75', '50to75', '25to50', 'le25'], true)) {
    $scoreband = '';
}
if ($groupid && !$DB->record_exists('groups', ['id' => $groupid, 'courseid' => $course->id])) {
    $groupid = 0;
}

$table = new \quizaccess_quizproctoring\table\attempt_report(
    $cmid,
    $quizid,
    (int) $course->id,
    (int) $groupid,
    $scoreband
);
$records = $table->get_export_records();

$headers = [
    get_string('attempts', 'quizaccess_quizproctoring'),
    get_string('fullname', 'quizaccess_quizproctoring'),
    get_string('username', 'quizaccess_quizproctoring'),
    get_string('email', 'quizaccess_quizproctoring'),
    get_string('attemptreportscore', 'quizaccess_quizproctoring'),
    get_string('grades', 'quizaccess_quizproctoring'),
    trim(get_string('evidenceimages', 'quizaccess_quizproctoring', '')),
    trim(get_string('evidencescreens', 'quizaccess_quizproctoring', '')),
    trim(get_string('evidenceaudio', 'quizaccess_quizproctoring', '')),
    get_string('proctoralert', 'quizaccess_quizproctoring'),
    get_string('isautosubmit', 'quizaccess_quizproctoring'),
];
$rows = [];
foreach ($records as $record) {
    $rows[] = [
        (int) $record->attempt,
        fullname($record),
        $record->username,
        $record->email,
        $table->export_score($record),
        $table->export_grade($record),
        (int) $record->images + (int) $record->mains,
        (int) $record->screens,
        (int) $record->audios,
        (int) $record->alertcount,
        $record->isautosubmit
            ? get_string('yes', 'quizaccess_quizproctoring')
            : get_string('no', 'quizaccess_quizproctoring'),
    ];
}

$filename = clean_filename(format_string($course->shortname) . ' ' . get_string('attemptreport', 'quizaccess_quizproctoring'));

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

$pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetTitle(get_string('attemptreport', 'quizaccess_quizproctoring'));
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(8, 8, 8);
$pdf->SetAutoPageBreak(true, 8);
$pdf->AddPage();
$pdf->SetFont('freeserif', 'B', 14);
$pdf->Cell(0, 8, get_string('attemptreport', 'quizaccess_quizproctoring'), 0, 1, 'C');
$pdf->SetFont('freeserif', '', 10);
$pdf->Cell(0, 6, format_string($course->fullname), 0, 1, 'C');
$pdf->Ln(2);

$widths = [14, 34, 28, 42, 18, 32, 16, 18, 16, 18, 22];
$pdf->SetFont('freeserif', 'B', 8);
$pdf->SetFillColor(241, 243, 245);
foreach ($headers as $index => $header) {
    $pdf->Cell($widths[$index], 8, $header, 1, 0, 'C', true);
}
$pdf->Ln();
$pdf->SetFont('freeserif', '', 8);
foreach ($rows as $row) {
    foreach ($row as $index => $value) {
        $pdf->Cell($widths[$index], 7, (string) $value, 1, 0, 'L');
    }
    $pdf->Ln();
}
$pdf->Output($filename . '.pdf', 'D');
exit;
