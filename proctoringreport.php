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
 * Show proctoring report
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
$quizid = optional_param('quizid', '', PARAM_INT);
$deleteuserid = optional_param('delete', '', PARAM_INT);
$deleteaudio = optional_param('deleteaudio', '', PARAM_INT);
$all = optional_param('all', false, PARAM_BOOL);
$groupid = optional_param('groupid', 0, PARAM_INT);

$context = context_module::instance($cmid, MUST_EXIST);
if (class_exists('\mod_quiz\quiz_settings')) {
    if ($quizid) {
        $quizobj = \mod_quiz\quiz_settings::create($quizid, $USER->id);
    } else {
        $quizobj = \mod_quiz\quiz_settings::create_for_cmid($cmid, $USER->id);
    }
    $quiz = $quizobj->get_quiz();
    $cm = $quizobj->get_cm();
    $course = $quizobj->get_course();
} else {
    $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
}

if ((int) $cm->id !== (int) $cmid) {
    throw new moodle_exception('invalidcoursemodule');
}

require_login($course, true, $cm);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

if ($deleteuserid || $deleteaudio) {
    require_sesskey();
}

$PAGE->set_url(new moodle_url(
    '/mod/quiz/accessrule/quizproctoring/proctoringreport.php',
    ['cmid' => $cmid, 'quizid' => $quizid]
));
$PAGE->set_title(get_string('proctoringreport', 'quizaccess_quizproctoring'));
$PAGE->set_pagelayout('report');
$PAGE->navbar->add(
    get_string('quizaccess_quizproctoring', 'quizaccess_quizproctoring'),
    new moodle_url('/mod/quiz/accessrule/quizproctoring/proctoringreport.php', [
        'cmid' => $cmid,
        'quizid' => $quiz->id,
    ])
);
$PAGE->requires->css(new moodle_url('https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css'));
// DataTables is loaded below onto Moodle's own jQuery. A second jQuery from a
// CDN is removed by Moodle's noConflict(true), so the table plugin is not on
// the jQuery the page actually uses and the first visit never requests rows.
$storerecord = quizaccess_quizproctoring_effective_settings(
    $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
);
$enableaudio = !empty($storerecord->enablerecordaudio);
$enablescreenshare = !empty($storerecord->enablescreenshare);
$proctoringimageshow = 1;
$reportingpagination = quizaccess_quizproctoring_get_reporting_pagination();
$pendingcount = quizaccess_quizproctoring_count_pending_images($quizid);
$allowreprocess = quizaccess_quizproctoring_session_mode($storerecord) === 'verify_live';

// Course groups for filter (0 = all participants).
$allowedgroups = groups_get_all_groups($course->id);
if ($groupid && empty($allowedgroups[$groupid])) {
    $groupid = 0;
}

$PAGE->requires->js_call_amd('quizaccess_quizproctoring/proctoring_report_table', 'init', [[
    'cmid' => $cmid,
    'quizid' => (int) $quiz->id,
    'courseid' => (int) $course->id,
    'proctoringimageshow' => $proctoringimageshow,
    'enableaudio' => $enableaudio ? 1 : 0,
    'enablescreenshare' => $enablescreenshare ? 1 : 0,
    'pageLength' => $reportingpagination,
    'course' => $course->shortname,
    'quizname' => $quiz->name,
    'quizopen' => (int) $quiz->timeopen,
    'ajaxUrl' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/proctoringreport_ajax.php'))->out(false),
    'exportPdfUrl' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/ajaxexport.php'))->out(false),
    'exportCsvUrl' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/csvreport.php'))->out(false),
    'language' => \quizaccess_quizproctoring\output\page::datatable_strings(),
    'strings' => [
        'generatingPdf' => get_string('exportpdf_generating', 'quizaccess_quizproctoring'),
        'exportPdf' => get_string('exportpdf', 'quizaccess_quizproctoring'),
        'generatingCsv' => get_string('exportcsv_generating', 'quizaccess_quizproctoring'),
        'exportCsv' => get_string('exportcsv', 'quizaccess_quizproctoring'),
        'reprocess' => get_string('reprocessimages', 'quizaccess_quizproctoring'),
        'error' => get_string('reportgenerateerror', 'quizaccess_quizproctoring'),
        'unexpected' => get_string('reportunexpected', 'quizaccess_quizproctoring'),
        'ajaxerror' => get_string('reportajaxerror', 'quizaccess_quizproctoring'),
    ],
]]);
$PAGE->requires->js_call_amd('quizaccess_quizproctoring/report', 'init');

if ($deleteuserid) {
    $sqlm = "SELECT * FROM {quizaccess_quizproctoring_ma} WHERE userid = :userid AND quizid = :quizid AND deleted = 0";
    $params = ['userid' => $deleteuserid, 'quizid' => $quizid];
    $usersmrecords = $DB->get_records_sql($sqlm, $params);
    if ($all) {
        foreach ($usersmrecords as $usersmrecord) {
            quizaccess_quizproctoring_delete_image_file($usersmrecord, 'quizaccess_quizproctoring_ma');
        }
        $DB->set_field('quizaccess_quizproctoring_ma', 'deleted', 1, ['userid' => $deleteuserid, 'quizid' => $quizid]);
    }

    $sql = "SELECT * FROM {quizaccess_quizproctoring_da} WHERE userid = :userid AND quizid = :quizid AND deleted = 0";
    $params = ['userid' => $deleteuserid, 'quizid' => $quizid];
    $usersrecords = $DB->get_records_sql($sql, $params);
    if ($all) {
        foreach ($usersrecords as $usersrecord) {
            quizaccess_quizproctoring_delete_camera_image($usersrecord, 'quizaccess_quizproctoring_da');
        }
        $DB->set_field('quizaccess_quizproctoring_da', 'deleted', 1, ['userid' => $deleteuserid, 'quizid' => $quizid]);
        $notification = new \core\output\notification(
            get_string('imagesdeleted', 'quizaccess_quizproctoring'),
            \core\output\notification::NOTIFY_SUCCESS
        );
        echo $OUTPUT->render($notification);
        $redirecturl = new moodle_url(
            '/mod/quiz/accessrule/quizproctoring/proctoringreport.php',
            ['cmid' => $cmid, 'quizid' => $quizid]
        );
        redirect($redirecturl, get_string('imagesdeleted', 'quizaccess_quizproctoring'), 3);
    }
}

if ($deleteaudio) {
    $sqlm = "SELECT * FROM {quizaccess_quizproctoring_au}
             WHERE userid = :userid AND quizid = :quizid AND deleted = 0";
    $params = ['userid' => $deleteaudio, 'quizid' => $quizid];
    $usersmrecords = $DB->get_records_sql($sqlm, $params);
    if ($all) {
        foreach ($usersmrecords as $usersmrecord) {
            quizaccess_quizproctoring_delete_audio_file($usersmrecord);
        }
        $DB->set_field(
            'quizaccess_quizproctoring_au',
            'deleted',
            1,
            ['userid' => $deleteaudio, 'quizid' => $quizid]
        );
        $notification = new \core\output\notification(
            get_string('audiosdeleted', 'quizaccess_quizproctoring'),
            \core\output\notification::NOTIFY_SUCCESS
        );
        echo $OUTPUT->render($notification);
        $redirecturl = new moodle_url(
            '/mod/quiz/accessrule/quizproctoring/proctoringreport.php',
            ['cmid' => $cmid, 'quizid' => $quizid]
        );
        redirect($redirecturl, get_string('audiosdeleted', 'quizaccess_quizproctoring'), 3);
    }
}

$headers = [
    get_string("fullname", "quizaccess_quizproctoring"),
    get_string("username", "quizaccess_quizproctoring"),
    get_string("email", "quizaccess_quizproctoring"),
    get_string("attemptslast", "quizaccess_quizproctoring"),
    get_string("usersimages", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('usersimages', 'quizaccess_quizproctoring')),
];
if ($enablescreenshare) {
    $headers[] = get_string("usersscreens", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('usersscreens', 'quizaccess_quizproctoring'));
}
$headers = array_merge($headers, [
    get_string("usersimageswarning", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('usersimageswarning', 'quizaccess_quizproctoring')),
    get_string("actions", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('actions', 'quizaccess_quizproctoring')),
]);
if ($proctoringimageshow == 1) {
    array_splice($headers, -1, 0, get_string("reviewattempts", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('reviewattempts', 'quizaccess_quizproctoring')));
}
if ($enableaudio) {
    $headers[] = get_string("actionas", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('actionas', 'quizaccess_quizproctoring'));
}

$groups = [];
if (!empty($allowedgroups)) {
    $groups[] = [
        'id' => 0,
        'name' => get_string('allparticipants'),
        'selected' => (int) $groupid === 0,
    ];
    foreach ($allowedgroups as $group) {
        $groups[] = [
            'id' => (int) $group->id,
            'name' => format_string($group->name),
            'selected' => (int) $groupid === (int) $group->id,
        ];
    }
    $groups[0]['first'] = true;
    $groups[count($groups) - 1]['last'] = true;
}
$imagesreporturl = '';
$imagesreportlabel = '';
if (has_capability('quizaccess/quizproctoring:quizproctoringreport', $context)) {
    $imagesreporturl = (new moodle_url(
        '/mod/quiz/accessrule/quizproctoring/imagesreport.php',
        ['cmid' => $cmid]
    ))->out(false);
    $imagesreportlabel = get_string('proctoringimagereport', 'quizaccess_quizproctoring', $course->fullname);
}
$showreprocess = $allowreprocess && $pendingcount > 0;

echo $OUTPUT->header();
echo $PAGE->get_renderer('quizaccess_quizproctoring')->render(new \quizaccess_quizproctoring\output\page(
    'quizaccess_quizproctoring/proctoring_report',
    [
        'notice' => get_string('delinformationu', 'quizaccess_quizproctoring'),
        'imagesreporturl' => $imagesreporturl,
        'imagesreportlabel' => $imagesreportlabel,
        'exportpdf' => get_string('exportpdf', 'quizaccess_quizproctoring'),
        'exportcsv' => get_string('exportcsv', 'quizaccess_quizproctoring'),
        'reprocess' => $showreprocess
            ? get_string('reprocessimages', 'quizaccess_quizproctoring') . ' (' . $pendingcount . ')'
            : '',
        'reprocessnote' => $showreprocess ? get_string('reprocessimages_note', 'quizaccess_quizproctoring') : '',
        'grouplabel' => get_string('filterbygroup', 'quizaccess_quizproctoring'),
        'groups' => $groups,
        'headers' => \quizaccess_quizproctoring\output\page::headers($headers),
    ]
));
echo $OUTPUT->footer();
