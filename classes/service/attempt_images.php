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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Captured images for one attempt.
 *
 * @param int $userid Student user id
 * @param int $attemptid Attempt id
 * @param int $quizid Quiz id
 * @param bool $all Include images that are not warnings
 * @param int $page Page number
 * @param int $perpage Page size
 * @param string $evidencetype webcam, screen, or all
 * @return array
 */
function quizaccess_quizproctoring_service_attempt_images(
    $userid,
    $attemptid,
    $quizid,
    $all,
    $page,
    $perpage,
    $evidencetype = 'all'
) {
    global $DB, $CFG;
    [$cm, , $context] = quizaccess_quizproctoring_require_report_access($quizid);
    quizaccess_quizproctoring_require_student_report_access($cm, $context, (int) $userid);

    $evidencetype = in_array($evidencetype, ['webcam', 'screen', 'all'], true) ? $evidencetype : 'all';
    $settings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
    );
    $screenshareenabled = !empty($settings->enablescreenshare);
    // Screen captures belong only to quizzes that require screen sharing.
    if (!$screenshareenabled && ($evidencetype === 'screen' || $evidencetype === 'all')) {
        $evidencetype = 'webcam';
    }
    $page = max(1, (int) $page);
    $perpage = max(1, (int) $perpage);

    $where = "userid = :userid
        AND quizid = :quizid
        AND attemptid = :attemptid
        AND deleted = 0
        AND image_status <> :mainimage";
    $params = [
        'userid' => $userid,
        'quizid' => $quizid,
        'attemptid' => $attemptid,
        'mainimage' => 'M',
    ];
    if (!$all) {
        // Warnings only. A paused capture is not a warning, and a teacher-approved
        // impersonation image has left the warning list.
        $where = "status <> :emptystatus AND status <> :notproctored" .
            " AND (teacherapproved = 0 OR teacherapproved IS NULL) AND " . $where;
        $params['emptystatus'] = '';
        $params['notproctored'] = QUIZACCESS_QUIZPROCTORING_NOTPROCTORED;
    }

    $screen = quizaccess_quizproctoring_screen_evidence_sql('scrf');
    $params = array_merge($params, $screen['params']);

    $webcamwhere = $where . ' AND ' . $screen['sql_not'];
    // Screen tab: normal screen statuses, plus legacy split-screen rows that
    // still carry the shared-screen still on the warning itself.
    $params['splitst'] = QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED;
    $params['splitempty'] = '';
    $screenwhere = $where . ' AND (' . $screen['sql_is'] .
        ' OR (status = :splitst AND userimg IS NOT NULL AND userimg <> :splitempty))';

    if ($evidencetype === 'webcam') {
        $filterwhere = $webcamwhere;
    } else if ($evidencetype === 'screen') {
        $filterwhere = $screenwhere;
    } else {
        $filterwhere = $where;
    }

    $sql = "SELECT * FROM {quizaccess_quizproctoring_da}
            WHERE $filterwhere
            ORDER BY id ASC";
    $totalimages = $DB->count_records_sql(
        "SELECT COUNT(1) FROM {quizaccess_quizproctoring_da} WHERE $filterwhere",
        $params
    );
    // The webcam badge counts warning images only. Screen captures keep their
    // own total. Neither badge changes when the other tab is opened.
    $countscreen = quizaccess_quizproctoring_screen_evidence_sql('scrc');
    $warningimages = quizaccess_quizproctoring_warning_image_sql('wcwarn');
    $countparams = [
        'cuserid' => $userid,
        'cquizid' => $quizid,
        'cattemptid' => $attemptid,
        'cmainimage' => 'M',
    ] + $countscreen['params'] + $warningimages['params'];
    $countwhere = "userid = :cuserid
        AND quizid = :cquizid
        AND attemptid = :cattemptid
        AND deleted = 0
        AND image_status <> :cmainimage";
    $webcamtotal = $DB->count_records_sql(
        "SELECT COUNT(1) FROM {quizaccess_quizproctoring_da}
          WHERE $countwhere AND {$warningimages['sql']}",
        $countparams
    );
    $screentotal = 0;
    if ($screenshareenabled) {
        $countparams['csplitst'] = QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED;
        $countparams['csplitempty'] = '';
        $screentotal = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {quizaccess_quizproctoring_da}
              WHERE $countwhere AND ({$countscreen['sql_is']}
                 OR (status = :csplitst AND userimg IS NOT NULL AND userimg <> :csplitempty))",
            $countparams
        );
    }

    $sqlm = $DB->get_record('quizaccess_quizproctoring_ma', [
        'userid' => $userid,
        'quizid' => $quizid,
        'attemptid' => $attemptid,
        'image_status' => 'M',
        'deleted' => 0,
    ]);
    $identityexists = $sqlm && !empty($sqlm->userimg);
    // Identity is gallery item 1 on page 1 only. It is counted in the total, so
    // page 1 fetches one fewer capture row and later pages skip that reserved slot.
    $hasmain = $evidencetype !== 'screen' && $identityexists;
    $totalrecord = $totalimages + ($hasmain ? 1 : 0);
    $totalpages = $totalrecord > 0 ? (int) ceil($totalrecord / $perpage) : 1;
    if ($hasmain) {
        if ($page === 1) {
            $daoffset = 0;
            $dalimit = max(0, $perpage - 1);
        } else {
            $daoffset = ($perpage - 1) + (($page - 2) * $perpage);
            $dalimit = $perpage;
        }
    } else {
        $daoffset = ($page - 1) * $perpage;
        $dalimit = $perpage;
    }
    $getimages = $DB->get_records_sql($sql, $params, $daoffset, $dalimit);

    $imgarray = [];
    if ($hasmain && $page === 1) {
        $targetm = quizaccess_quizproctoring_get_image_data_url($sqlm, 'quizaccess_quizproctoring_ma');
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
        // Webcam gallery: tab-switch / split-screen show the event thumbnail.
        // Screen gallery: show the real shared-screen still (awayscreenshot, or
        // a legacy split-screen row that still carries the capture).
        $hassplitstill = $img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED
            && quizaccess_quizproctoring_image_is_stored($img);
        $showsplitscreenstill = $evidencetype === 'screen' && $hassplitstill;
        $useeventicon = ($img->status === QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED
            || $img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED)
            && !$showsplitscreenstill;
        if ($useeventicon || ($img->userimg == '' && $img->image_status != 'M')) {
            if ($img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED) {
                $imagepath = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/splitscreen.png';
            } else if (
                $img->status === QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED
                || $img->status === 'minimizedetected'
            ) {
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
        } else if (quizaccess_quizproctoring_image_is_stored($img)) {
            $target = quizaccess_quizproctoring_get_image_data_url($img, 'quizaccess_quizproctoring_da');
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
        } else if ($img->status === QUIZACCESS_QUIZPROCTORING_REPROCESSFAILED) {
            $imagestatusstr = 'failed';
        } else if ($img->status === QUIZACCESS_QUIZPROCTORING_NOTPROCTORED) {
            $imagestatusstr = 'notproctored';
        } else if (
            $img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED
            || $img->status === QUIZACCESS_QUIZPROCTORING_SPLITSCREENSHOT
        ) {
            // Webcam thumbnail and matching screen still share the focus label.
            $imagestatusstr = 'focus';
        } else if (in_array((string) $img->status, QUIZACCESS_QUIZPROCTORING_CLEAN_SCREEN_STATUSES, true)) {
            // Only periodic attempt-page stills ("Keep a screen capture every" /
            // screenok) are green. Away / same-screen captures are findings.
            $imagestatusstr = 'green';
        } else if (!empty($img->teacherapproved)) {
            // Still an approved image, with its own label so a teacher approval
            // is not the same as a capture that was clean from the start.
            $imagestatusstr = 'approvedbyteacher';
            $status = get_string('approvedbyteacher', 'quizaccess_quizproctoring');
        } else if ($img->status != '') {
            $imagestatusstr = 'warning';
        } else {
            $imagestatusstr = 'green';
        }
        array_push($imgarray, [
            'title' => $img->image_status == 'M' ?
                get_string('mainimage', 'quizaccess_quizproctoring') :
                $status,
            'img' => $target,
            'imagestatus' => $imagestatusstr,
            'timecreated' => $formattedtime,
            'totalpage' => $totalpages,
            'total' => $totalrecord,
        ]);
    }
    $hasfocus = $DB->record_exists_select(
        'quizaccess_quizproctoring_da',
        'userid = :userid AND quizid = :quizid AND attemptid = :attemptid
            AND deleted = 0 AND status IN (:splitwarn, :splitscreenstill)',
        [
            'userid' => $userid,
            'quizid' => $quizid,
            'attemptid' => $attemptid,
            'splitwarn' => QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED,
            'splitscreenstill' => QUIZACCESS_QUIZPROCTORING_SPLITSCREENSHOT,
        ]
    );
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

    $hasteacherapproved = $DB->record_exists_select(
        'quizaccess_quizproctoring_da',
        'userid = :userid AND quizid = :quizid AND attemptid = :attemptid
            AND deleted = 0 AND teacherapproved = 1',
        ['userid' => $userid, 'quizid' => $quizid, 'attemptid' => $attemptid]
    );

    return [
        'images' => $imgarray,
        'hasfocus' => $hasfocus,
        'haspending' => $haspending,
        'hasteacherapproved' => $hasteacherapproved,
        'pendingcount' => quizaccess_quizproctoring_count_pending_images($quizid, $userid, $attemptid),
        'allowreprocess' => quizaccess_quizproctoring_session_mode(
            quizaccess_quizproctoring_effective_settings(
                $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
            )
        ) === 'verify_live',
        'totalRecords' => $totalrecord,
        'totalPages' => $totalpages,
        'currentPage' => $page,
        'evidencetype' => $evidencetype,
        'webcamtotal' => $webcamtotal,
        'screentotal' => $screentotal,
    ];
}
