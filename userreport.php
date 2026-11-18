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
 * Create user report.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2025 Mahendra Soni
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/pdflib.php');
// Defines the QUIZACCESS_QUIZPROCTORING_* status constants this report reads.
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

$attemptid = required_param('attemptid', PARAM_INT);
$quizid = required_param('quizid', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$username = required_param('username', PARAM_RAW);
quizaccess_quizproctoring_require_report_access($quizid);

$quiz = $DB->get_record('quiz', ['id' => $quizid], '*', MUST_EXIST);
$user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
$attempt = $DB->get_record('quiz_attempts', [
    'quiz' => $quizid,
    'userid' => $userid,
    'id' => $attemptid,
], '*', MUST_EXIST);

/**
 * Preprocesses an image by loading it and saving a re-encoded copy in a temp directory.
 *
 *
 * @param string $sourcepath Path to the original image file.
 * @param string $tempdir Directory path where the processed image will be saved.
 * @return string|false The path to the processed image file, or false on failure.
 */
function preprocessimage($sourcepath, $tempdir) {
    $info = getimagesize($sourcepath);
    if (!$info) {
        return false;
    }

    $mime = $info['mime'];
    $ext = pathinfo($sourcepath, PATHINFO_EXTENSION);
    $filename = basename($sourcepath, '.' . $ext);

    switch ($mime) {
        case 'image/jpeg':
            $image = @imagecreatefromjpeg($sourcepath);
            $ext = '.jpg';
            break;
        case 'image/png':
            $image = @imagecreatefrompng($sourcepath);
            $ext = '.png';
            break;
        default:
            return false;
    }

    if (!$image) {
        return false;
    }

    $temppath = $tempdir . 'processed_' . $filename . $ext;
    $newimage = imagecreatetruecolor(imagesx($image), imagesy($image));
    if (!$newimage) {
        imagedestroy($image);
        return false;
    }

    imagecopy($newimage, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

    $result = ($mime === 'image/png') ?
        imagepng($newimage, $temppath, 9) :
        imagejpeg($newimage, $temppath, 90);

    imagedestroy($image);
    imagedestroy($newimage);

    if (!$result) {
        return false;
    }

    return $temppath;
}

$params = ['userid' => $userid, 'quizid' => $quizid, 'attemptid' => $attemptid];

// Screen sharing only never uses the webcam or microphone, so warnings about
// either say nothing about this attempt. Rows can still exist from an attempt
// taken before the quiz was switched over, and they were being listed.
$statusfilter = '';
$screenshareonly = (bool) $DB->get_field('quizaccess_quizproctoring', 'screenshareonly', ['quizid' => $quizid]);
if ($screenshareonly) {
    list($notinsql, $notinparams) = $DB->get_in_or_equal(
        quizaccess_quizproctoring_webcam_statuses(),
        SQL_PARAMS_NAMED,
        'nostatus',
        false
    );
    // A null status is the identity row and the ordinary interval captures, so
    // it has to survive the filter.
    $statusfilter = " AND (status IS NULL OR status $notinsql)";
    $params += $notinparams;
}

$sqlm = "SELECT * FROM {quizaccess_quizproctoring_ma}
        WHERE userid = :userid AND quizid = :quizid AND attemptid = :attemptid AND deleted = 0
         $statusfilter ORDER BY id ASC";
$getmimages = $DB->get_records_sql($sqlm, $params);

$sql = "SELECT * FROM {quizaccess_quizproctoring_da}
        WHERE userid = :userid AND quizid = :quizid AND attemptid = :attemptid AND deleted = 0
         AND image_status != 'M' $statusfilter ORDER BY id ASC";
$getimages = $DB->get_records_sql($sql, $params);
// Each row has to carry its own table, because the two of them number rows
// independently and the stored file is addressed by table and row id.
foreach ($getmimages as $mrow) {
    $mrow->proctoringtable = 'quizaccess_quizproctoring_ma';
}
foreach ($getimages as $drow) {
    $drow->proctoringtable = 'quizaccess_quizproctoring_da';
}
$combinedimages = array_merge($getmimages, $getimages);

$timestart = userdate($attempt->timestart, get_string('strftimerecent', 'langconfig'));

$pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Moodle');
$pdf->SetTitle(get_string('userreport_title', 'quizaccess_quizproctoring', $username));
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->AddPage();

$pdf->SetFont('freeserif', 'B', 14);
$pdf->Cell(0, 10, get_string('userreport_title', 'quizaccess_quizproctoring', $username), 0, 1, 'C');

$pdf->SetFont('freeserif', 'B', 14);
$pdf->Cell(0, 10, $quiz->name, 0, 1, 'C');
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(5);

$pdf->SetFont('freeserif', 'B', 10);
$pdf->Cell(50, 8, get_string('userreport_studentname', 'quizaccess_quizproctoring'), 1, 0, 'C');
$pdf->Cell(30, 8, get_string('userreport_attemptid', 'quizaccess_quizproctoring'), 1, 0, 'C');
$pdf->Cell(76, 8, get_string('deviceinfo', 'quizaccess_quizproctoring'), 1, 0, 'C');
$pdf->Cell(24, 8, get_string('userreport_attempttime', 'quizaccess_quizproctoring'), 1, 1, 'C');

$wname = 50;
$wattemptid = 30;
$wdevice = 76;
$wtimestart = 24;

$studentname = $user->firstname . ' ' . $user->lastname;
$attemptidstr = (string)$attemptid;
$timestr = $timestart;
$mainproctor = reset($getmimages);
$deviceinfo = ($mainproctor && !empty($mainproctor->deviceinfo)) ? $mainproctor->deviceinfo : '-';
$deviceinfo = str_replace(' | ', "\n", $deviceinfo);

$pdf->SetFont('freeserif', '', 10);
$hname = $pdf->getStringHeight($wname, $studentname);
$hid = $pdf->getStringHeight($wattemptid, $attemptidstr);
$hdevice = $pdf->getStringHeight($wdevice, $deviceinfo);
$htime = $pdf->getStringHeight($wtimestart, $timestr);

$maxheight = max($hname, $hid, $hdevice, $htime);

$pdf->MultiCell($wname, $maxheight, $studentname, 1, 'C', false, 0, '', '', true, 0, false, true, $maxheight, 'M');
$pdf->MultiCell($wattemptid, $maxheight, $attemptidstr, 1, 'C', false, 0, '', '', true, 0, false, true, $maxheight, 'M');
$pdf->MultiCell($wdevice, $maxheight, $deviceinfo, 1, 'C', false, 0, '', '', true, 0, false, true, $maxheight, 'M');
$pdf->MultiCell($wtimestart, $maxheight, $timestr, 1, 'C', false, 1, '', '', true, 0, false, true, $maxheight, 'M');

$pdf->Ln(8);

$imagesperrow = 3;
$imagewidth = 55;
$imageheight = 40;
$textheight = 7;
$cellpadding = 5;
$col = 0;
$startx = $pdf->GetX();
$starty = $pdf->GetY();

// Resized copies for the PDF are working files, not evidence, so they go to
// Moodle's temp directory rather than beside the stored images.
$tempdir = make_temp_directory('quizaccess_quizproctoring/pdf') . '/';

foreach ($combinedimages as $img) {
    $processedpath = null;
    if (empty($img->userimg)) {
        // Screen sharing only takes no identity photo, so that row carries no
        // image, and the camera placeholder printed in its place read as a
        // camera failure in every downloaded report. Tab switches and screen
        // events keep their own placeholders: those say something.
        $isscreenrow = $img->status === QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED ||
            $img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED ||
            in_array((string) $img->status, QUIZACCESS_QUIZPROCTORING_RECORDED_SCREEN_STATUSES, true);
        if ($screenshareonly && !$isscreenrow) {
            continue;
        }
        if ($img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED) {
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/splitscreen.png';
        } else if ($img->status === 'minimizedetected') {
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/tabswitch.png';
        } else if (in_array($img->status, QUIZACCESS_QUIZPROCTORING_SCREEN_STATUSES, true)) {
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/splitscreen.png';
        } else {
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/nocamera.png';
        }
        $imagepath = str_replace('\\', '/', $imagepath);
        if (!file_exists($imagepath)) {
            continue;
        }
        $processedpath = preprocessimage($imagepath, $tempdir);
        if (!$processedpath || !file_exists($processedpath)) {
            continue;
        }
        $imagepath = $processedpath;
    } else {
        // The picture may be held by the File API, which has no path to give
        // GD, so it is copied out to Moodle's temp directory first.
        $sourcepath = quizaccess_quizproctoring_get_image_temp_path(
            $img,
            $img->proctoringtable ?? 'quizaccess_quizproctoring_da'
        );
        if (!$sourcepath) {
            continue;
        }
        $imagepath = str_replace('\\', '/', $sourcepath);
        $processedpath = preprocessimage($imagepath, $tempdir);
        if (!$processedpath || !file_exists($processedpath)) {
            continue;
        }
        $imagepath = $processedpath;
    }

    if (!file_exists($imagepath) || !getimagesize($imagepath)) {
        continue;
    }

    $status = $img->status ? get_string($img->status, 'quizaccess_quizproctoring', '') : '';
    if ($img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED) {
        $status = get_string('focusimage_mark', 'quizaccess_quizproctoring') . ' — ' . $status;
    }
    $formattedtime = userdate($img->timecreated, '%H:%M');

    $x = $pdf->GetX();
    $y = $pdf->GetY();
    $pdf->Image($imagepath, $x, $y, $imagewidth, $imageheight);

    $pdf->SetFont('freeserif', '', 7);
    $textstarty = $y + $imageheight + 1;
    $pdf->SetXY($x, $textstarty);

    $statusheight = $pdf->getStringHeight($imagewidth, $status);
    $pdf->MultiCell($imagewidth, 3.5, $status, 0, 'C', false, 1, '', '', true, 0, false, true, $statusheight, 'T');

    $statusendy = $pdf->GetY();
    $pdf->SetXY($x, $statusendy);
    $pdf->Cell($imagewidth, 3.5, $formattedtime, 0, 0, 'C');

    $totaltextheight = $statusendy - $textstarty + 3.5;

    $col++;
    if ($col % $imagesperrow === 0) {
        $pdf->SetXY($startx, $y + $imageheight + $totaltextheight + 2);
    } else {
        $pdf->SetXY($x + $imagewidth + $cellpadding, $y);
    }

    if ($pdf->GetY() > 240) {
        $pdf->AddPage();
        $startx = $pdf->GetX();
        $starty = $pdf->GetY();
        $col = 0;
    }

    if ($processedpath && file_exists($processedpath)) {
        @unlink($processedpath);
    }
}

$filename = 'facial_analysis_report_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $user->firstname . ' ' . $user->lastname) . '.pdf';
$pdf->Output($filename, 'D');
