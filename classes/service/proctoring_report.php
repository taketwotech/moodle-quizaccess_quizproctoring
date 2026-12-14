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
 * Proctoring report DataTables rows (Moodle external API backend).
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Build one page of the proctoring users report.
 *
 * @param int $cmid Course module id
 * @param int $quizid Quiz id
 * @param int $courseid Course id
 * @param int $draw DataTables draw counter
 * @param int $start Offset
 * @param int $length Page size
 * @param string $searchvalue Search text
 * @param int $ordercolumnindex Ordered column index
 * @param string $orderdir asc|desc
 * @param int $proctoringimageshow Show review column
 * @param int $enableaudio Show audio delete column
 * @param int $enablescreenshare Show screen captures column
 * @param int $groupid Group filter
 * @return array{draw:int,recordsTotal:int,recordsFiltered:int,data:array}
 */
function quizaccess_quizproctoring_service_proctoring_report(
    $cmid,
    $quizid,
    $courseid,
    $draw,
    $start,
    $length,
    $searchvalue,
    $ordercolumnindex,
    $orderdir,
    $proctoringimageshow = 1,
    $enableaudio = 0,
    $enablescreenshare = 0,
    $groupid = 0
) {
    global $DB, $CFG, $OUTPUT, $PAGE;

    $context = context_module::instance($cmid);
    $PAGE->set_context($context);
    require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

    $defaultlength = quizaccess_quizproctoring_get_reporting_pagination();
    $length = (int) $length;
    if (!in_array($length, [10, 25, 50, 100], true)) {
        $length = $defaultlength;
    } else {
        quizaccess_quizproctoring_set_reporting_pagination($length);
    }
    $start = max(0, (int) $start);
    $draw = max(1, (int) $draw);
    $searchvalue = trim((string) $searchvalue);

    $columns = ['fullname', 'username', 'email', 'lastattempt', 'totalimages'];
    if ($enablescreenshare) {
        $columns[] = 'totalscreens';
    }
    $columns = array_merge($columns, ['warnings', 'review', 'actions']);
    // Screen stills and webcam images live in the same table and are told apart by
    // status. Built once here so the two counting branches below cannot drift, and
    // so the warning count stops including screen evidence: an away still is not a
    // violation, and counting one as a warning is what makes a clean attempt look
    // alarming in the list.
    $screenstatuslist = "'" . implode("', '", array_map(
        function ($status) {
            return addslashes($status);
        },
        QUIZACCESS_QUIZPROCTORING_SCREEN_STATUSES
    )) . "'";
    $isscreensql = "status IN ($screenstatuslist)";
    // NULL is the common case for a clean webcam image, and NULL NOT IN (...) is
    // NULL rather than true, so without the explicit test every clean image would
    // drop out of the count.
    $notscreensql = "(status IS NULL OR status NOT IN ($screenstatuslist))";

    $ordercolumn = 'u.firstname';
    $orderdirsql = strtoupper((string) $orderdir) === 'DESC' ? 'DESC' : 'ASC';
    $needfullcounts = false;
    $colindex = (int) $ordercolumnindex;
    if (isset($columns[$colindex])) {
        switch ($columns[$colindex]) {
            case 'fullname':
                $ordercolumn = 'u.firstname';
                break;
            case 'username':
                $ordercolumn = 'u.username';
                break;
            case 'email':
                $ordercolumn = 'u.email';
                break;
            case 'lastattempt':
                $ordercolumn = 'lastattempt';
                break;
            case 'totalimages':
                $ordercolumn = 'imagetotal';
                $needfullcounts = true;
                break;
            case 'totalscreens':
                $ordercolumn = 'totalscreens';
                $needfullcounts = true;
                break;
            case 'warnings':
                $ordercolumn = 'warnings';
                $needfullcounts = true;
                break;
            default:
                $ordercolumn = 'u.firstname';
        }
    }
    $orderdir = $orderdirsql;

    $searchsql = '';
    $params = ['quizid' => $quizid];
    $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
    $course = get_course($courseid);
    $groupaccess = quizaccess_quizproctoring_report_group_access($cm, $course, $context, (int) $groupid);
    $groupsql = quizaccess_quizproctoring_report_group_sql('u.id', $groupaccess, 'prgrp');
    $groupjoin = $groupsql['join'];
    $params += $groupsql['params'];

    if (!empty($searchvalue)) {
        $searchsql = " AND (
            u.username LIKE :searchusername OR
            u.firstname LIKE :searchfirstname OR
            u.lastname LIKE :searchlastname OR
            u.email LIKE :searchemail
        )";
        $params['searchusername'] = "%{$searchvalue}%";
        $params['searchfirstname'] = "%{$searchvalue}%";
        $params['searchlastname'] = "%{$searchvalue}%";
        $params['searchemail'] = "%{$searchvalue}%";
    }
    $searchsql .= $groupsql['where'];

    $totalsql = "SELECT COUNT(DISTINCT u.id)
                 FROM {user} u
                 JOIN {quizaccess_quizproctoring_ma} mp ON mp.userid = u.id
                 $groupjoin
                 WHERE mp.quizid = :quizid AND mp.deleted = 0 $searchsql";
    $recordstotal = $DB->count_records_sql($totalsql, $params);

    if ($needfullcounts) {
        $sql = "
            SELECT
                u.id,
                u.username,
                u.firstname,
                u.lastname,
                u.email,
                mp.lastattempt,
                COALESCE(img.totalimages, 0) AS totalimages,
                COALESCE(img.totalscreens, 0) AS totalscreens,
                COALESCE(mimg.totalmimages, 0) AS totalmimages,
                COALESCE(img.warnings, 0) AS warnings,
                (COALESCE(img.totalimages, 0) + COALESCE(mimg.totalmimages, 0)) AS imagetotal
            FROM {user} u
            JOIN (
                SELECT userid, MAX(timecreated) AS lastattempt
                FROM {quizaccess_quizproctoring_ma}
                WHERE quizid = :quizid AND deleted = 0
                GROUP BY userid
            ) mp ON mp.userid = u.id
            LEFT JOIN (
                SELECT userid,
                    SUM(CASE WHEN userimg IS NOT NULL AND userimg <> '' AND image_status <> 'M'
                        AND $notscreensql
                        THEN 1 ELSE 0 END) AS totalimages,
                    SUM(CASE WHEN userimg IS NOT NULL AND userimg <> '' AND $isscreensql
                        THEN 1 ELSE 0 END) AS totalscreens,
                    SUM(CASE WHEN status <> '' AND status <> 'pendingprocessing'
                        AND status <> 'notproctored' AND status <> 'reprocessfailed'
                        AND (teacherapproved = 0 OR teacherapproved IS NULL) AND $notscreensql
                        THEN 1 ELSE 0 END) AS warnings
                FROM {quizaccess_quizproctoring_da}
                WHERE quizid = :quizidimg AND deleted = 0
                GROUP BY userid
            ) img ON img.userid = u.id
            LEFT JOIN (
                SELECT userid, COUNT(1) AS totalmimages
                FROM {quizaccess_quizproctoring_ma}
                WHERE quizid = :quizidmimg AND deleted = 0
                  AND userimg IS NOT NULL AND userimg <> ''
                GROUP BY userid
            ) mimg ON mimg.userid = u.id
            $groupjoin
            WHERE 1 = 1 $searchsql
            ORDER BY $ordercolumn $orderdirsql
        ";
        $params['quizidimg'] = $quizid;
        $params['quizidmimg'] = $quizid;
        $records = $DB->get_records_sql($sql, $params, $start, $length);
    } else {
        $sql = "
            SELECT
                u.id,
                u.username,
                u.firstname,
                u.lastname,
                u.email,
                MAX(mp.timecreated) AS lastattempt
            FROM {user} u
            JOIN {quizaccess_quizproctoring_ma} mp ON mp.userid = u.id
            $groupjoin
            WHERE mp.quizid = :quizid AND mp.deleted = 0 $searchsql
            GROUP BY u.id, u.username, u.firstname, u.lastname, u.email
            ORDER BY $ordercolumn $orderdirsql
        ";
        $records = $DB->get_records_sql($sql, $params, $start, $length);

        if (!empty($records)) {
            $userids = array_keys($records);
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
            $countparams = array_merge(['quizid' => $quizid], $inparams);

            $imgcounts = $DB->get_records_sql("
                SELECT userid,
                    SUM(CASE WHEN userimg IS NOT NULL AND userimg <> '' AND image_status <> 'M'
                        AND $notscreensql
                        THEN 1 ELSE 0 END) AS totalimages,
                    SUM(CASE WHEN userimg IS NOT NULL AND userimg <> '' AND $isscreensql
                        THEN 1 ELSE 0 END) AS totalscreens,
                    SUM(CASE WHEN status <> '' AND status <> 'pendingprocessing'
                        AND status <> 'notproctored' AND status <> 'reprocessfailed'
                        AND (teacherapproved = 0 OR teacherapproved IS NULL) AND $notscreensql
                        THEN 1 ELSE 0 END) AS warnings
                FROM {quizaccess_quizproctoring_da}
                WHERE quizid = :quizid AND deleted = 0 AND userid $insql
                GROUP BY userid
            ", $countparams);

            $mimgcounts = $DB->get_records_sql("
                SELECT userid, COUNT(1) AS totalmimages
                FROM {quizaccess_quizproctoring_ma}
                WHERE quizid = :quizid AND deleted = 0
                  AND userimg IS NOT NULL AND userimg <> ''
                  AND userid $insql
                GROUP BY userid
            ", $countparams);

            foreach ($records as $userid => $record) {
                $record->totalimages = isset($imgcounts[$userid]) ? (int) $imgcounts[$userid]->totalimages : 0;
                $record->totalscreens = isset($imgcounts[$userid]) ? (int) $imgcounts[$userid]->totalscreens : 0;
                $record->warnings = isset($imgcounts[$userid]) ? (int) $imgcounts[$userid]->warnings : 0;
                $record->totalmimages = isset($mimgcounts[$userid]) ? (int) $mimgcounts[$userid]->totalmimages : 0;
            }
        }
    }

    $hasaudio = [];
    if ($enableaudio && !empty($records)) {
        $userids = array_keys($records);
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'auid');
        $hasaudio = $DB->get_records_sql("
            SELECT DISTINCT userid
            FROM {quizaccess_quizproctoring_au}
            WHERE quizid = :quizid AND deleted = 0 AND userid $insql
        ", array_merge(['quizid' => $quizid], $inparams));
    }

    $data = [];
    foreach ($records as $r) {
        $fullname = $r->firstname . ' ' . $r->lastname;
        $namelink = html_writer::link(new moodle_url('/user/view.php', ['id' => $r->id]), $fullname);
        $lastattempt = $r->lastattempt ? userdate($r->lastattempt, get_string('strftimerecent', 'langconfig')) : '-';

        $reviewurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/reviewattempts.php', [
            'userid' => $r->id,
            'cmid' => $cmid,
            'quizid' => $quizid,
        ]);
        $reviewicon = html_writer::link($reviewurl, html_writer::empty_tag('img', [
            'src' => $OUTPUT->image_url('review-icon', 'quizaccess_quizproctoring'),
            'class' => 'imageicon',
            'alt' => 'review',
        ]));

        $deleteicon = html_writer::tag('a', '<i class="icon fa fa-trash"></i>', [
            'href' => '#',
            'class' => 'delete-icon',
            'title' => get_string('delete'),
            'data-cmid' => $cmid,
            'data-quizid' => $quizid,
            'data-userid' => $r->id,
            'data-username' => $fullname,
        ]);

        $rowdata = [
            'fullname' => $namelink,
            'username' => s($r->username),
            'email' => $r->email,
            'lastattempt' => $lastattempt,
            'totalimages' => (int) $r->totalimages + (int) $r->totalmimages,
            'totalscreens' => (int) ($r->totalscreens ?? 0),
            'warnings' => (int) $r->warnings,
        ];

        if ($proctoringimageshow == 1) {
            $rowdata['review'] = $reviewicon;
        }
        $rowdata['actions'] = $deleteicon;

        if ($enableaudio) {
            if (!empty($hasaudio[$r->id])) {
                $deleteaicon = html_writer::tag('a', '<i class="icon fa fa-trash"></i>', [
                    'href' => '#',
                    'class' => 'delete-aicon',
                    'title' => get_string('delete'),
                    'data-cmid' => $cmid,
                    'data-quizid' => $quizid,
                    'data-userid' => $r->id,
                    'data-username' => $fullname,
                ]);
            } else {
                $deleteaicon = get_string("noaudio", "quizaccess_quizproctoring");
            }
            $rowdata['actionas'] = $deleteaicon;
        }

        $data[] = $rowdata;
    }

    return [
        'draw' => $draw,
        'recordsTotal' => $recordstotal,
        'recordsFiltered' => $recordstotal,
        'data' => $data,
    ];
}
