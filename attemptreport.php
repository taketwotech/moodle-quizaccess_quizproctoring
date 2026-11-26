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
 * Attempt proctoring report.
 *
 * Separate from proctoringreport.php, which stays the per-user report.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

$cmid = required_param('cmid', PARAM_INT);
$quizid = optional_param('quizid', 0, PARAM_INT);
$deleteimages = optional_param('deleteimages', 0, PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$scoreband = optional_param('scoreband', '', PARAM_ALPHANUM);
if (!in_array($scoreband, ['high', 'medium', 'low', 'clean'], true)) {
    $scoreband = '';
}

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

if ((int) $cm->id !== (int) $cmid || (int) $cm->instance !== (int) $quiz->id) {
    throw new moodle_exception('invalidcoursemodule');
}
$quizid = (int) $quiz->id;

require_login($course, true, $cm);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

$reporturl = new moodle_url('/mod/quiz/accessrule/quizproctoring/attemptreport.php', [
    'cmid' => $cmid,
    'quizid' => $quizid,
]);
$allowedgroups = groups_get_all_groups($course->id);
if ($groupid && empty($allowedgroups[$groupid])) {
    $groupid = 0;
}
if ($groupid) {
    $reporturl->param('groupid', $groupid);
}
if ($scoreband) {
    $reporturl->param('scoreband', $scoreband);
}

if ($deleteimages) {
    require_sesskey();
    $attempt = $DB->get_record('quiz_attempts', ['id' => $deleteimages, 'quiz' => $quizid], '*', MUST_EXIST);
    $frames = $DB->get_records('quizaccess_quizproctoring_da', [
            'attemptid' => $attempt->id,
            'quizid' => $quizid,
            'deleted' => 0,
        ]);
        foreach ($frames as $frame) {
            quizaccess_quizproctoring_delete_record_files($frame, 'quizaccess_quizproctoring_da');
        }
        $DB->set_field('quizaccess_quizproctoring_da', 'deleted', 1, [
            'attemptid' => $attempt->id,
            'quizid' => $quizid,
        ]);
        $mains = $DB->get_records('quizaccess_quizproctoring_ma', [
            'attemptid' => $attempt->id,
            'quizid' => $quizid,
            'deleted' => 0,
        ]);
        foreach ($mains as $main) {
            quizaccess_quizproctoring_delete_record_files($main, 'quizaccess_quizproctoring_ma');
        }
        $DB->set_field('quizaccess_quizproctoring_ma', 'deleted', 1, [
            'attemptid' => $attempt->id,
            'quizid' => $quizid,
        ]);
        redirect($reporturl, get_string('imagesdeleted', 'quizaccess_quizproctoring'));
}

$PAGE->set_url($reporturl);
$PAGE->set_title(get_string('attemptreport', 'quizaccess_quizproctoring'));
$PAGE->set_pagelayout('report');
$PAGE->navbar->add(
    get_string('attemptreport', 'quizaccess_quizproctoring'),
    $reporturl
);
$PAGE->requires->css(new moodle_url('/mod/quiz/accessrule/quizproctoring/libraries/css/lightbox.min.css'));
// Lightbox's own file calls define() whenever RequireJS is on the page.
// Moodle 5.3 treats that as an anonymous module and then neither the journey
// handler nor the image lightbox is started. Load it from the AMD module instead.
$lightboxjs = (new moodle_url('/mod/quiz/accessrule/quizproctoring/libraries/js/lightbox.min.js'))->out(false);

$storerecord = quizaccess_quizproctoring_effective_settings(
    $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
);
$reportingpagination = quizaccess_quizproctoring_get_reporting_pagination();
$pendingcount = quizaccess_quizproctoring_count_pending_images($quizid);
$showscore = quizaccess_quizproctoring_session_mode($storerecord) !== 'monitor';
if (!$showscore) {
    $scoreband = '';
    $reporturl->remove_params('scoreband');
    $PAGE->set_url($reporturl);
}
$showreprocess = quizaccess_quizproctoring_session_mode($storerecord) === 'verify_live' && $pendingcount > 0;

$PAGE->requires->js_call_amd('quizaccess_quizproctoring/attempt_report_table', 'init', [$lightboxjs]);
$PAGE->requires->js_call_amd('quizaccess_quizproctoring/report', 'init', [$lightboxjs]);
$PAGE->requires->strings_for_js([
    'noimageswarning', 'noscreencaptures', 'proctoringimages',
    'usersimages', 'usersscreens', 'attemptstarted', 'proctoringidentity', 'allimages',
    'proctoringaudio', 'alerts', 'viewallimages_checkbox', 'reprocessimages',
], 'quizaccess_quizproctoring');

$table = new \quizaccess_quizproctoring\table\attempt_report(
    $cmid,
    $quizid,
    (int) $course->id,
    (int) $groupid,
    $scoreband,
    $showscore
);
$table->define_baseurl($reporturl);

$groups = [];
if (!empty($allowedgroups)) {
    $groups[] = [
        'id' => 0,
        'name' => get_string('allparticipants'),
        'selected' => $groupid === 0,
    ];
    foreach ($allowedgroups as $group) {
        $groups[] = [
            'id' => (int) $group->id,
            'name' => format_string($group->name),
            'selected' => $groupid === (int) $group->id,
        ];
    }
}
$scoreoptions = [];
foreach ([
    '' => 'scorefilterall',
    'high' => 'scorefilter_high',
    'medium' => 'scorefilter_medium',
    'low' => 'scorefilter_low',
    'clean' => 'scorefilter_clean',
] as $value => $stringid) {
    $scoreoptions[] = [
        'value' => $value,
        'tone' => $value === '' ? 'all' : $value,
        'label' => get_string($stringid, 'quizaccess_quizproctoring'),
        'selected' => $scoreband === $value,
    ];
}
$exportbase = [
    'cmid' => $cmid,
    'quizid' => $quizid,
    'groupid' => $groupid,
    'scoreband' => $scoreband,
    'sesskey' => sesskey(),
];

echo $OUTPUT->header();
echo $PAGE->get_renderer('quizaccess_quizproctoring')->render(new \quizaccess_quizproctoring\output\page(
    'quizaccess_quizproctoring/attempt_report',
    [
        'notice' => get_string('attemptreportintro', 'quizaccess_quizproctoring'),
        'overallurl' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/imagesreport.php', [
            'cmid' => $cmid,
        ]))->out(false),
        'overalllabel' => get_string(
            'proctoringimagereport',
            'quizaccess_quizproctoring',
            format_string($course->fullname, true, ['context' => $context])
        ),
        'exportpdf' => get_string('exportpdf', 'quizaccess_quizproctoring'),
        'exportpdfbusy' => get_string('exportpdf_generating', 'quizaccess_quizproctoring'),
        'exportpdfurl' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/attemptexport.php', $exportbase + [
            'format' => 'pdf',
        ]))->out(false),
        'exportcsv' => get_string('exportcsv', 'quizaccess_quizproctoring'),
        'exportcsvbusy' => get_string('exportcsv_generating', 'quizaccess_quizproctoring'),
        'exportcsvurl' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/attemptexport.php', $exportbase + [
            'format' => 'csv',
        ]))->out(false),
        'formaction' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/attemptreport.php'))->out(false),
        'cmid' => $cmid,
        'quizid' => $quizid,
        'grouplabel' => get_string('filterbygroup', 'quizaccess_quizproctoring'),
        'hasgroups' => !empty($groups),
        'groups' => $groups,
        'showscore' => $showscore,
        'showfilters' => $showscore || !empty($groups),
        'scorelabel' => get_string('scorefilter', 'quizaccess_quizproctoring'),
        'scoreband' => $scoreband,
        'scoreoptions' => $scoreoptions,
        'storeallimages' => (int) ($storerecord->storeallimages ?? 0),
        'enablescreenshare' => 1,
        'reprocess' => $showreprocess
            ? get_string('reprocessimages', 'quizaccess_quizproctoring') . ' (' . $pendingcount . ')'
            : '',
        'reprocesslabel' => get_string('reprocessimages', 'quizaccess_quizproctoring'),
        'reprocessnote' => $showreprocess ? get_string('reprocessimages_note', 'quizaccess_quizproctoring') : '',
    ]
));
$table->out($reportingpagination, true);
echo $OUTPUT->footer();
