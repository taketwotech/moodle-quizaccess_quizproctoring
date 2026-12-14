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

require_login();

$attemptid = required_param('attemptid', PARAM_INT);
$quizid = required_param('quizid', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$username = required_param('username', PARAM_RAW);
[$cm, $course, $context] = quizaccess_quizproctoring_require_report_access($quizid);
if (!quizaccess_quizproctoring_can_view_student_report($cm, $course, $context, $userid)) {
    throw new moodle_exception(
        'nopermissions',
        'error',
        '',
        get_string('userreport_title', 'quizaccess_quizproctoring', $username)
    );
}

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

/**
 * One bordered summary row. Header cells use the attempt-report blue.
 *
 * A value cell may be an array with text, fill and color so the proctor score
 * uses the same colours as the score pills. Text wraps; font stays small so
 * every column heading fits on A4.
 *
 * @param \TCPDF $pdf
 * @param array $cells Strings, or arrays with text, fill and color
 * @param float[] $widths Column widths in millimetres
 * @param bool $header
 * @param float $fontsize
 */
function userreport_tablerow($pdf, array $cells, array $widths, bool $header, float $fontsize = 7.5): void {
    $pdf->SetFont('freeserif', $header ? 'B' : '', $fontsize);
    $height = $header ? 9 : 8;
    foreach ($cells as $index => $cell) {
        $text = is_array($cell) ? (string) $cell['text'] : (string) $cell;
        $height = max($height, $pdf->getStringHeight($widths[$index], $text) + 1);
    }
    foreach ($cells as $index => $cell) {
        $text = is_array($cell) ? (string) $cell['text'] : (string) $cell;
        if ($header) {
            $pdf->SetFillColor(219, 234, 254);
            $pdf->SetTextColor(29, 78, 216);
            $pdf->SetFont('freeserif', 'B', $fontsize);
        } else if (is_array($cell) && isset($cell['fill'])) {
            $pdf->SetFillColor($cell['fill'][0], $cell['fill'][1], $cell['fill'][2]);
            $color = $cell['color'] ?? [33, 37, 41];
            $pdf->SetTextColor($color[0], $color[1], $color[2]);
            $pdf->SetFont('freeserif', '', $fontsize);
        } else {
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetTextColor(33, 37, 41);
            $pdf->SetFont('freeserif', '', $fontsize);
        }
        $pdf->MultiCell($widths[$index], $height, $text, 1, 'C', true, 0, '', '', true, 0, false, true, $height, 'M');
    }
    $pdf->Ln($height);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFillColor(255, 255, 255);
    $pdf->SetFont('freeserif', '', $fontsize);
}

/**
 * Border and caption colour for one picture, matching the image gallery.
 *
 * @param stdClass $img Capture row
 * @return array border and text as RGB triples, and whether the stroke is dashed
 */
function userreport_image_tone($img): array {
    $ismain = ($img->proctoringtable ?? '') === 'quizaccess_quizproctoring_ma'
        || ($img->image_status ?? '') === 'M';
    if ($ismain) {
        return ['border' => [0, 0, 255], 'text' => [0, 0, 255], 'dash' => false];
    }
    if (($img->status ?? '') === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING) {
        return ['border' => [255, 165, 0], 'text' => [255, 165, 0], 'dash' => true];
    }
    if (($img->status ?? '') === QUIZACCESS_QUIZPROCTORING_REPROCESSFAILED) {
        return ['border' => [148, 163, 184], 'text' => [100, 116, 139], 'dash' => false];
    }
    if (($img->status ?? '') === QUIZACCESS_QUIZPROCTORING_NOTPROCTORED) {
        return ['border' => [153, 102, 0], 'text' => [153, 102, 0], 'dash' => false];
    }
    if (($img->status ?? '') === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED) {
        return ['border' => [240, 173, 0], 'text' => [180, 120, 0], 'dash' => false];
    }
    if (in_array((string) ($img->status ?? ''), QUIZACCESS_QUIZPROCTORING_CLEAN_SCREEN_STATUSES, true)) {
        return ['border' => [0, 128, 0], 'text' => [0, 128, 0], 'dash' => false];
    }
    if (!empty($img->teacherapproved)) {
        return ['border' => [21, 128, 61], 'text' => [21, 128, 61], 'dash' => true];
    }
    if (($img->status ?? '') !== '') {
        return ['border' => [220, 38, 38], 'text' => [201, 42, 42], 'dash' => false];
    }
    return ['border' => [0, 128, 0], 'text' => [0, 128, 0], 'dash' => false];
}

$params = ['userid' => $userid, 'quizid' => $quizid, 'attemptid' => $attemptid];

// Screen sharing only never uses the webcam or microphone, so warnings about
// ...either say nothing about this attempt. Rows can still exist from an attempt
// ...taken before the quiz was switched over, and they were being listed.
$statusfilter = '';
$screenshareonly = quizaccess_quizproctoring_screenshare_only_enabled($quizid);
$proctorsettings = quizaccess_quizproctoring_effective_settings(
    $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
);
$screenshareenabled = !empty($proctorsettings->enablescreenshare);
if ($screenshareonly) {
    [$notinsql, $notinparams] = $DB->get_in_or_equal(
        quizaccess_quizproctoring_webcam_statuses(),
        SQL_PARAMS_NAMED,
        'nostatus',
        false
    );
    // A null status is the identity row and the ordinary interval captures, so
    // it has to survive the filter.
    $statusfilter = " AND (status IS NULL OR status $notinsql)";
    $params += $notinparams;
} else if (!$screenshareenabled) {
    // Quiz does not require screen sharing: omit shared-screen stills from the PDF.
    $screen = quizaccess_quizproctoring_screen_evidence_sql('pdfscr');
    $statusfilter = ' AND ' . $screen['sql_not'];
    $params += $screen['params'];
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
// ...independently and the stored file is addressed by table and row id.
foreach ($getmimages as $mrow) {
    $mrow->proctoringtable = 'quizaccess_quizproctoring_ma';
}
foreach ($getimages as $drow) {
    $drow->proctoringtable = 'quizaccess_quizproctoring_da';
}
$combinedimages = array_merge($getmimages, $getimages);

$timeformat = get_string('strftimerecent', 'langconfig');
$timestart = userdate($attempt->timestart, $timeformat);
if (!empty($attempt->timefinish)) {
    $timestr = $timestart . "\n- " . userdate($attempt->timefinish, $timeformat);
} else {
    $timestr = $timestart;
}

$pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Moodle');
$pdf->SetTitle(get_string('userreport_title', 'quizaccess_quizproctoring', $username));
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->AddPage();

$pdf->SetTextColor(29, 78, 216);
$pdf->SetFont('freeserif', 'B', 14);
$pdf->Cell(0, 10, get_string('userreport_title', 'quizaccess_quizproctoring', $username), 0, 1, 'C');

$pdf->SetFont('freeserif', 'B', 14);
$pdf->Cell(0, 10, $quiz->name, 0, 1, 'C');
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(5);

$studentname = $user->firstname . ' ' . $user->lastname;
$attemptidstr = (string) $attemptid;
$mainproctor = reset($getmimages);
$deviceinfo = ($mainproctor && !empty($mainproctor->deviceinfo)) ? $mainproctor->deviceinfo : '-';
$deviceinfo = str_replace(' | ', "\n", $deviceinfo);

$sessionmode = $DB->get_field_sql(
    "SELECT sessionmode
       FROM {quizaccess_quizproctoring_ma}
      WHERE attemptid = :attemptid
        AND quizid = :quizid
        AND deleted = 0
        AND sessionmode IS NOT NULL
        AND sessionmode <> :emptymode
   ORDER BY timemodified DESC",
    ['attemptid' => $attemptid, 'quizid' => $quizid, 'emptymode' => ''],
    IGNORE_MULTIPLE
);
if (!in_array($sessionmode, ['monitor', 'verify_later', 'verify_live'], true)) {
    $modesettings = quizaccess_quizproctoring_get_quiz_settings($quizid);
    $sessionmode = $modesettings ? quizaccess_quizproctoring_session_mode($modesettings) : '';
}
$modestring = 'proctoringmode_' . $sessionmode;
if ($sessionmode === '' || !get_string_manager()->string_exists($modestring, 'quizaccess_quizproctoring')) {
    $proctormode = $sessionmode !== '' ? (string) $sessionmode : '-';
} else {
    $proctormode = get_string($modestring, 'quizaccess_quizproctoring');
}

$email = ($user->email !== '') ? $user->email : '-';

require_once($CFG->dirroot . '/mod/quiz/locallib.php');
if ($attempt->sumgrades === null || empty($attempt->timefinish)) {
    $gradetext = '-';
} else {
    $rawgrade = (float) $attempt->sumgrades;
    $maxsumgrades = (float) $quiz->sumgrades;
    $maxgrade = (float) $quiz->grade;
    $scaledgrade = $maxsumgrades > 0 ? $rawgrade * $maxgrade / $maxsumgrades : 0;
    $gradetext = quiz_format_grade($quiz, $scaledgrade) . ' / ' . quiz_format_grade($quiz, $maxgrade);
}
$quizsettings = quizaccess_quizproctoring_effective_settings(
    quizaccess_quizproctoring_get_quiz_settings($quizid)
);
// Monitor does not generate a proctor score — omit the column entirely.
$showscore = quizaccess_quizproctoring_shows_proctor_score($quizsettings);
$scorerow = null;
$scoretext = '';
$scorefill = [241, 243, 245];
$scorecolor = [108, 117, 125];
if ($showscore) {
    $scorerow = $DB->get_record('quizaccess_quizproctoring_sc', ['attemptid' => $attemptid]);
    if (!$scorerow || $scorerow->score === null || $scorerow->band === null) {
        $scoretext = get_string('scorenotyet', 'quizaccess_quizproctoring');
    } else {
        $scoretext = (int) $scorerow->score . '%';
    }
    if ($scorerow && $scorerow->score !== null && $scorerow->band !== null) {
        $scorepalette = [
            'full' => [[219, 234, 254], [29, 78, 216]],
            'clean' => [[229, 246, 234], [23, 128, 61]],
            'review' => [[255, 244, 214], [148, 98, 0]],
            'serious' => [[253, 232, 232], [201, 42, 42]],
        ];
        $scorelevel = quizaccess_quizproctoring_score_level((int) $scorerow->score);
        if (isset($scorepalette[$scorelevel])) {
            [$scorefill, $scorecolor] = $scorepalette[$scorelevel];
        }
    }
}

// One tabular summary row (smaller font so every heading fits on A4).
$headers = [
    get_string('userreport_attemptid', 'quizaccess_quizproctoring'),
    get_string('userreport_studentname', 'quizaccess_quizproctoring'),
    get_string('email'),
    get_string('userreport_attempttime', 'quizaccess_quizproctoring'),
    get_string('deviceinfo', 'quizaccess_quizproctoring'),
    get_string('proctoringmode', 'quizaccess_quizproctoring'),
    get_string('grades', 'quizaccess_quizproctoring'),
];
$values = [
    $attemptidstr,
    $studentname,
    $email,
    $timestr,
    $deviceinfo,
    $proctormode,
    $gradetext,
];
if ($showscore) {
    // 190mm usable width on A4 with 10mm margins.
    $colwidths = [16, 22, 28, 28, 34, 22, 18, 22];
    $headers[] = get_string('attemptreportscore', 'quizaccess_quizproctoring');
    $values[] = ['text' => $scoretext, 'fill' => $scorefill, 'color' => $scorecolor];
} else {
    $colwidths = [18, 24, 32, 30, 38, 24, 24];
}
userreport_tablerow($pdf, $headers, $colwidths, true, 7);
userreport_tablerow($pdf, $values, $colwidths, false, 7.5);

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

    $ismain = ($img->proctoringtable ?? '') === 'quizaccess_quizproctoring_ma';
    if ($ismain) {
        $status = get_string('mainimage', 'quizaccess_quizproctoring');
    } else if (!empty($img->teacherapproved)) {
        $status = get_string('approvedbyteacher', 'quizaccess_quizproctoring');
    } else {
        $status = $img->status ? get_string($img->status, 'quizaccess_quizproctoring', '') : '';
        if ($img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED) {
            $status = get_string('focusimage_mark', 'quizaccess_quizproctoring') . ' — ' . $status;
        }
    }
    $formattedtime = userdate($img->timecreated, '%H:%M');
    $tone = userreport_image_tone($img);

    $x = $pdf->GetX();
    $y = $pdf->GetY();
    $pdf->Image($imagepath, $x, $y, $imagewidth, $imageheight);
    $pdf->SetLineStyle([
        'width' => 0.6,
        'dash' => $tone['dash'] ? '2,1' : 0,
        'color' => $tone['border'],
    ]);
    $pdf->Rect($x, $y, $imagewidth, $imageheight);
    $pdf->SetLineStyle(['width' => 0.2, 'dash' => 0, 'color' => [0, 0, 0]]);

    $pdf->SetFont('freeserif', '', 7);
    $pdf->SetTextColor($tone['text'][0], $tone['text'][1], $tone['text'][2]);
    $textstarty = $y + $imageheight + 1;
    $pdf->SetXY($x, $textstarty);

    $statusheight = $pdf->getStringHeight($imagewidth, $status);
    $pdf->MultiCell($imagewidth, 3.5, $status, 0, 'C', false, 1, '', '', true, 0, false, true, $statusheight, 'T');

    $statusendy = $pdf->GetY();
    $pdf->SetTextColor(73, 80, 87);
    $pdf->SetXY($x, $statusendy);
    $pdf->Cell($imagewidth, 3.5, $formattedtime, 0, 0, 'C');
    $pdf->SetTextColor(0, 0, 0);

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
