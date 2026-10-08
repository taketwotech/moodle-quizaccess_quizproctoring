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
 * AJAX call to show proctor images on review attempt page.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');
require_login();

$userid = required_param('userid', PARAM_INT);
$attemptid = required_param('attemptid', PARAM_INT);
$quizid = required_param('quizid', PARAM_INT);
$all = required_param('all', PARAM_BOOL);
$page = required_param('page', PARAM_INT);
$perpage = required_param('perpage', PARAM_INT);
$offset = ($page - 1) * $perpage;

$addsql = '';
if (!$all) {
    // Warnings only. A paused capture is not a warning and not an approval.
    $addsql = " (status != '' AND status != '" . QUIZACCESS_QUIZPROCTORING_NOTPROCTORED . "') AND ";
}
$sql = "SELECT * FROM {quizaccess_quizproctoring_da}
        WHERE " . $addsql . "userid = " . $userid . "
        AND quizid = " . $quizid . "
        AND attemptid = " . $attemptid . "
        AND deleted = 0 AND image_status != 'M'
        ORDER BY id ASC
        LIMIT " . $perpage . " OFFSET " . $offset;

$getimages = $DB->get_records_sql($sql);
$sqlt = "SELECT * FROM {quizaccess_quizproctoring_da}
        WHERE " . $addsql . "userid = " . $userid . "
        AND quizid = " . $quizid . "
        AND attemptid = " . $attemptid . "
        AND deleted = 0 AND image_status != 'M'
        ORDER BY id ASC";
$totalimages = $DB->get_records_sql($sqlt);
$imgarray = [];
$totalrecord = count($totalimages) + 1;
$totalpages = ceil($totalrecord / $perpage);
$tmpdir = $CFG->dataroot . '/proctorlink';

// Helper function to detect image MIME type.
$getimagemimetype = function ($imagepath) {
    if (!file_exists($imagepath)) {
        return 'image/png'; // Default fallback.
    }
    $extension = strtolower(pathinfo($imagepath, PATHINFO_EXTENSION));
    if ($extension === 'jpg' || $extension === 'jpeg') {
        return 'image/jpeg';
    }
    // Check file signature for more accurate detection.
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimetype = finfo_file($finfo, $imagepath);
    finfo_close($finfo);
    return $mimetype ?: 'image/png';
};

$sqlm = $DB->get_record('quizaccess_quizproctoring_ma', ['userid' => $userid,
            'quizid' => $quizid, 'attemptid' => $attemptid, 'image_status' => 'M', 'deleted' => 0 ]);
$targetm = '';
if ($sqlm && !empty($sqlm->userimg)) {
    $imagepath = $tmpdir . '/' . $sqlm->userimg;
    if (file_exists($imagepath)) {
        $imagedata = file_get_contents($imagepath);
        if ($imagedata) {
            $mimetype = $getimagemimetype($imagepath);
            $targetm = 'data:' . $mimetype . ';base64,' . base64_encode($imagedata);
        }
    }
    array_push($imgarray, [
        'title' => get_string('mainimage', 'quizaccess_quizproctoring'),
        'img' => $targetm,
        'imagestatus' => 'main image',
        'timecreated' => userdate($sqlm->timecreated, '%H:%M'),
        'totalpage' => $totalpages,
        'total' => $totalrecord,
    ]);
}
foreach ($getimages as $img) {
    $target = '';
    if ($img->userimg == '' && $img->image_status != 'M') {
        if ($img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED) {
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/splitscreen.png';
        } else if ($img->status === 'minimizedetected') {
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/tabswitch.png';
        } else if (in_array($img->status, QUIZACCESS_QUIZPROCTORING_SCREEN_STATUSES, true)) {
            // Screen-sharing events carry no image of their own; a screen icon
            // reads correctly where the camera placeholder would be misleading.
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/splitscreen.png';
        } else {
            $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/nocamera.png';
        }
        if (file_exists($imagepath)) {
            $imagecontent = file_get_contents($imagepath);
            $imagebase64 = base64_encode($imagecontent);
            $target = 'data:image/png;base64,' . $imagebase64;
        }
    } else if (strlen($img->userimg) < 50) {
        if (class_exists('\mod_quiz\quiz_settings')) {
            $quizobj = \mod_quiz\quiz_settings::create($img->quizid, $img->userid);
        } else {
            $quizobj = \quiz::create($img->quizid, $img->userid);
        }
        $context = $quizobj->get_context();
        $fs = get_file_storage();
        $f1 = $fs->get_file($context->id, 'quizaccess_quizproctoring', 'cameraimages', $img->id, '/', $img->userimg);
        if (!$f1) {
            $imagepath = $tmpdir . '/' . $img->userimg;
            if (file_exists($imagepath)) {
                $imagedata = file_get_contents($imagepath);
                if ($imagedata) {
                    $mimetype = $getimagemimetype($imagepath);
                    $target = 'data:' . $mimetype . ';base64,' . base64_encode($imagedata);
                }
            }
        } else {
            $target = $f1->get_content();
        }
    } else {
        $target = $img->userimg;
    }
    $status = '';
    if ($img->status) {
        $status = get_string($img->status, 'quizaccess_quizproctoring', '');
    }
    $formattedtime = userdate($img->timecreated, '%H:%M');
    if ($img->image_status == 'M') {
        $imagestatusstr = 'main image';
    } else if ($img->status === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING) {
        $imagestatusstr = 'pending';
    } else if ($img->status === QUIZACCESS_QUIZPROCTORING_NOTPROCTORED) {
        $imagestatusstr = 'notproctored';
    } else if ($img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED) {
        // Split-screen captures are stored, but they are not counted as alert images.
        $imagestatusstr = 'focus';
    } else if ($img->status != '') {
        $imagestatusstr = 'warning';
    } else {
        $imagestatusstr = 'green';
    }
    array_push($imgarray, ['title' => $img->image_status == 'M' ?
        get_string('mainimage', 'quizaccess_quizproctoring') :
        $status,
        'img' => $target,
        'imagestatus' => $imagestatusstr,
        'timecreated' => $formattedtime,
        'totalpage' => $totalpages,
        'total' => $totalrecord,
    ]);
}
$hasfocus = $DB->record_exists('quizaccess_quizproctoring_da', [
    'userid' => $userid,
    'quizid' => $quizid,
    'attemptid' => $attemptid,
    'status' => QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED,
    'deleted' => 0,
]);
$haspending = $DB->record_exists('quizaccess_quizproctoring_da', [
    'userid' => $userid,
    'quizid' => $quizid,
    'attemptid' => $attemptid,
    'status' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
    'deleted' => 0,
]) || $DB->record_exists('quizaccess_quizproctoring_ma', [
    'userid' => $userid,
    'quizid' => $quizid,
    'attemptid' => $attemptid,
    'status' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
    'deleted' => 0,
]);

$response = [
    'images' => $imgarray,
    'hasfocus' => $hasfocus,
    'haspending' => $haspending,
    'pendingcount' => quizaccess_quizproctoring_count_pending_images($quizid, $userid, $attemptid),
    'allowreprocess' => quizaccess_quizproctoring_session_mode(
        quizaccess_quizproctoring_effective_settings(
            $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
        )
    ) === 'verify_live',
    'totalRecords' => $totalrecord,
    'totalPages' => $totalpages,
    'currentPage' => $page,
];
echo json_encode($response);
