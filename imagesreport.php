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
 * Show proctoring Images report
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

$cmid = required_param('cmid', PARAM_INT);
$deletequizid = optional_param('delete', '', PARAM_INT);
$delcourse = optional_param('delcourse', '', PARAM_INT);
$deleteaudioquiz = optional_param('deleteaudioquiz', '', PARAM_INT);
$deleteaudiocourse = optional_param('deleteaudiocourse', '', PARAM_INT);
$all = optional_param('all', false, PARAM_BOOL);
$reportkind = quizaccess_quizproctoring_report_kind();

// Check login and get context.
$context = context_module::instance($cmid, MUST_EXIST);
$courseandcm = get_course_and_cm_from_cmid($cmid, 'quiz');
$course = $courseandcm[0];
$cm = $courseandcm[1];
require_login($course, true);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

$groupaccess = quizaccess_quizproctoring_report_group_access($cm, $course, $context, 0);
$scopeduserids = quizaccess_quizproctoring_report_scoped_userids($groupaccess);
$groupsql = quizaccess_quizproctoring_report_group_sql('p.userid', $groupaccess, 'imgrep');

if ($deletequizid || $delcourse || $deleteaudioquiz || $deleteaudiocourse) {
    require_sesskey();
}
foreach ([$deletequizid, $deleteaudioquiz] as $targetquizid) {
    if (!$targetquizid) {
        continue;
    }
    $targetcm = get_coursemodule_from_instance('quiz', $targetquizid, $course->id, false, MUST_EXIST);
    require_capability(
        'quizaccess/quizproctoring:quizproctoringoverallreport',
        context_module::instance($targetcm->id)
    );
}
if (
    ($delcourse && (int) $delcourse !== (int) $course->id) ||
    ($deleteaudiocourse && (int) $deleteaudiocourse !== (int) $course->id)
) {
    throw new moodle_exception('invalidcourseid');
}
if ($delcourse || $deleteaudiocourse) {
    $coursequizids = $DB->get_fieldset_sql(
        "SELECT q.id
           FROM {quiz} q
           JOIN {course_modules} cm ON cm.instance = q.id
           JOIN {modules} m ON m.id = cm.module AND m.name = :modname
          WHERE cm.course = :courseid",
        ['modname' => 'quiz', 'courseid' => $course->id]
    );
    foreach ($coursequizids as $coursequizid) {
        $coursecm = get_coursemodule_from_instance('quiz', $coursequizid, $course->id, false, MUST_EXIST);
        require_capability(
            'quizaccess/quizproctoring:quizproctoringoverallreport',
            context_module::instance($coursecm->id)
        );
    }
}

$PAGE->set_url(new moodle_url(
    '/mod/quiz/accessrule/quizproctoring/imagesreport.php',
    ['cmid' => $cmid, 'report' => $reportkind]
));
$PAGE->set_title(get_string('proctoringreport', 'quizaccess_quizproctoring'));
$PAGE->set_pagelayout('report');
$PAGE->activityheader->disable();
$PAGE->requires->css(new moodle_url('https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css'));
$reportingpagination = quizaccess_quizproctoring_get_reporting_pagination();
$PAGE->requires->js_call_amd('quizaccess_quizproctoring/images_report_table', 'init', [[
    'cmid' => $cmid,
    'courseid' => (int) $course->id,
    'pageLength' => $reportingpagination,
    'report' => $reportkind,
    'language' => \quizaccess_quizproctoring\output\page::datatable_strings(),
]]);
$PAGE->requires->js_call_amd('quizaccess_quizproctoring/report', 'init');
if (($deletequizid || $delcourse) && $all) {
    $deletefilters = [];
    if ($scopeduserids !== null) {
        $deletefilters['userids'] = $scopeduserids;
    }
    if ($deletequizid) {
        $deletefilters['quizid'] = (int) $deletequizid;
        quizaccess_quizproctoring_delete_media($deletefilters);
    } else if ($delcourse) {
        $quizids = $DB->get_fieldset_sql(
            "SELECT q.id
               FROM {quiz} q
               JOIN {course_modules} cm ON cm.instance = q.id
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
              WHERE cm.course = :courseid",
            ['modname' => 'quiz', 'courseid' => (int) $delcourse]
        );
        $deletefilters['quizids'] = $quizids;
        quizaccess_quizproctoring_delete_media($deletefilters);
    }
    $notification = new \core\output\notification(
        get_string('imagesdeleted', 'quizaccess_quizproctoring'),
        \core\output\notification::NOTIFY_SUCCESS
    );
    echo $OUTPUT->render($notification);
    $redirecturl = new moodle_url(
        '/mod/quiz/accessrule/quizproctoring/imagesreport.php',
        ['cmid' => $cmid, 'report' => $reportkind]
    );
    redirect($redirecturl, get_string('imagesdeleted', 'quizaccess_quizproctoring'), 3);
}

if ($deleteaudioquiz || $deleteaudiocourse) {
    $audiorecords = [];
    $deletequiz = null;
    $audiogroupsql = quizaccess_quizproctoring_report_group_sql('au.userid', $groupaccess, 'imgaugrp');
    if ($deleteaudioquiz) {
        $sql = "SELECT au.* FROM {quizaccess_quizproctoring_au} au
                {$audiogroupsql['join']}
                WHERE au.quizid = :quizid AND au.deleted = 0
                {$audiogroupsql['where']}";
        $params = ['quizid' => $deleteaudioquiz] + $audiogroupsql['params'];
        $audiorecords = $DB->get_records_sql($sql, $params);
        $deletequiz = $deleteaudioquiz;
    } else if ($deleteaudiocourse) {
        $sql = "SELECT q.id AS quizid
            FROM {quiz} q
            JOIN {course_modules} cm ON cm.instance = q.id
            WHERE cm.course = :courseid
            AND cm.module = (
                SELECT id FROM {modules} WHERE name = 'quiz'
            )";
        $params = ['courseid' => $deleteaudiocourse];
        $quizrecords = $DB->get_records_sql($sql, $params);
        $quizids = array_map(function ($record) {
            return $record->quizid;
        }, $quizrecords);
        if (!empty($quizids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
            $sql = "SELECT au.* FROM {quizaccess_quizproctoring_au} au
                    {$audiogroupsql['join']}
                    WHERE au.quizid $insql AND au.deleted = 0
                    {$audiogroupsql['where']}";
            $audiorecords = $DB->get_records_sql($sql, $inparams + $audiogroupsql['params']);
            $deletequiz = $quizids;
        } else {
            $audiorecords = [];
            $deletequiz = [];
        }
    }
    if ($all) {
        foreach ($audiorecords as $audiorecord) {
            quizaccess_quizproctoring_delete_audio_file($audiorecord);
        }
        if (!empty($deletequiz) && !empty($audiorecords)) {
            $audioids = array_map('intval', array_keys($audiorecords));
            [$idinsql, $idinparams] = $DB->get_in_or_equal($audioids, SQL_PARAMS_NAMED, 'auid');
            $DB->execute(
                "UPDATE {quizaccess_quizproctoring_au} SET deleted = 1 WHERE id $idinsql",
                $idinparams
            );
        }
        $notification = new \core\output\notification(
            get_string('audiosdeleted', 'quizaccess_quizproctoring'),
            \core\output\notification::NOTIFY_SUCCESS
        );
        echo $OUTPUT->render($notification);
        $redirecturl = new moodle_url(
            '/mod/quiz/accessrule/quizproctoring/imagesreport.php',
            ['cmid' => $cmid, 'report' => $reportkind]
        );
        redirect($redirecturl, get_string('audiosdeleted', 'quizaccess_quizproctoring'), 3);
    }
}

$headers = [
    get_string("fullquizname", "quizaccess_quizproctoring"),
    get_string("users", "quizaccess_quizproctoring"),
    get_string("usersimages", "quizaccess_quizproctoring"),
    get_string("actions", "quizaccess_quizproctoring"),
    get_string("actionas", "quizaccess_quizproctoring"),
];
$sqlcount = "SELECT COUNT(DISTINCT p.quizid) AS totalcount
             FROM {quizaccess_quizproctoring_ma} p
             JOIN {quiz} q ON p.quizid = q.id
             {$groupsql['join']}
             WHERE p.userimg IS NOT NULL AND p.deleted=0
             AND p.userimg !='' AND q.course = :courseid
             {$groupsql['where']}";
$totalcount = $DB->count_records_sql($sqlcount, ['courseid' => $course->id] + $groupsql['params']);
$noticestring = !empty($groupaccess['restricted'])
    ? 'delinformationgroup'
    : 'delinformation';
echo $OUTPUT->header();
echo $PAGE->get_renderer('quizaccess_quizproctoring')->render(new \quizaccess_quizproctoring\output\page(
    'quizaccess_quizproctoring/images_report',
    [
        'notice' => $totalcount > 0
            ? get_string($noticestring, 'quizaccess_quizproctoring', $course->fullname)
            : '',
        'candelete' => $totalcount > 0 && has_capability('quizaccess/quizproctoring:quizproctoringreport', $context),
        'cmid' => $cmid,
        'courseid' => (int) $course->id,
        'coursename' => $course->fullname,
        'deleteimages' => get_string('delcoursemages', 'quizaccess_quizproctoring', $course->fullname),
        'deleteaudio' => get_string('delcourseaudios', 'quizaccess_quizproctoring', $course->fullname),
        'headers' => \quizaccess_quizproctoring\output\page::headers($headers),
    ]
));
echo $OUTPUT->footer();
