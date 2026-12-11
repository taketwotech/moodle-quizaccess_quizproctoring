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
 * Show attempts image report
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

$userid = required_param('userid', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);
$quizid = required_param('quizid', PARAM_INT);
$reportingpagination = quizaccess_quizproctoring_get_reporting_pagination();
$perpage = $reportingpagination;
$page = optional_param('page', 0, PARAM_INT);

$user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
$context = context_module::instance($cmid, MUST_EXIST);
$coursemodule = get_course_and_cm_from_cmid($cmid, 'quiz');
$course = $coursemodule[0];
$cm = $coursemodule[1];
require_login($course, true, $cm);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);
if (!quizaccess_quizproctoring_can_view_student_report($cm, $course, $context, (int) $userid)) {
    throw new moodle_exception('nopermissions', 'error', '', get_string('reviewattempts', 'quizaccess_quizproctoring'));
}
$proctoringimageshow = 1;
if ($proctoringimageshow == 1) {
    $PAGE->set_url(new moodle_url('/mod/quiz/accessrule/quizproctoring/reviewattempts.php', [
        'userid' => $userid, 'cmid' => $cmid, 'quizid' => $quizid,
    ]));
    $PAGE->set_title(get_string('reviewattempts', 'quizaccess_quizproctoring'));

    $PAGE->navbar->add(
        get_string('quizaccess_quizproctoring', 'quizaccess_quizproctoring'),
        new moodle_url('/mod/quiz/accessrule/quizproctoring/reviewattempts.php', [
            'userid' => $userid,
            'cmid' => $cmid,
            'quizid' => $quizid,
        ])
    );
    $storerecord = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $cm->instance])
    );
    // Terminated / live-proctor columns only in Verify live with Live proctoring on.
    $enableteacherproctor = (
        quizaccess_quizproctoring_session_mode($storerecord) === 'verify_live'
        && !empty($storerecord->enableteacherproctor)
    ) ? 1 : 0;
    $enableteacherproctorjs = $enableteacherproctor;
    $enableeyecheckreal = $storerecord->enableeyecheckreal ?? 0;
    $enableeyecheckrealjs = $enableeyecheckreal;
    $enableaudio = !empty($storerecord->enablerecordaudio);
    $enableaudiojs = $enableaudio ? 1 : 0;

    $PAGE->requires->css(new moodle_url('https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css'));
    // Same as the proctoring report: do not load a second jQuery. Moodle calls
    // noConflict(true) on its own copy, so a CDN DataTables plugin never runs
    // on the first visit and the attempts table stays empty until refresh.
    $lightboxjs = (new moodle_url('/mod/quiz/accessrule/quizproctoring/libraries/js/lightbox.min.js'))->out(false);

    $showscore = quizaccess_quizproctoring_shows_proctor_score($storerecord);
    $columns = $showscore
        ? [true, true, true, true, true, false, false]
        : [true, true, true, true, false, false];
    if ($enableaudio) {
        $columns[] = false;
    }
    $columns[] = true;
    $columns[] = true;
    if ($enableteacherproctor == 1) {
        $columns[] = true;
        $columns[] = true;
    }
    if ($enableeyecheckreal == 1) {
        $columns[] = true;
        $columns[] = true;
    }
    $columns[] = false;

    $PAGE->requires->js_call_amd('quizaccess_quizproctoring/review_attempts_table', 'init', [[
        'userid' => $userid,
        'quizid' => $quizid,
        'cmid' => $cmid,
        'enableteacherproctor' => (int) $enableteacherproctorjs,
        'enableeyecheckreal' => (int) $enableeyecheckrealjs,
        'enableaudio' => $enableaudiojs,
        'pageLength' => $reportingpagination,
        'columns' => $columns,
        'lightboxUrl' => $lightboxjs,
        'language' => \quizaccess_quizproctoring\output\page::datatable_strings(),
    ]]);
    $PAGE->requires->js_call_amd('quizaccess_quizproctoring/report', 'init');
    $PAGE->requires->strings_for_js(['noimageswarning', 'noscreencaptures', 'proctoringimages',
        'usersimages', 'usersscreens',
        'attemptstarted', 'proctoringidentity', 'allimages', 'eyeofferror',
        'alerts', 'proctoringaudio', 'reprocessimages', 'reprocessimages_busy', 'reprocessimages_processing',
        'reprocessimages_error', 'deviceinformation'], 'quizaccess_quizproctoring');
    $PAGE->requires->css(new moodle_url('/mod/quiz/accessrule/quizproctoring/libraries/css/lightbox.min.css'));

    $headers = [
        get_string("attempts", "quizaccess_quizproctoring"),
    ];
    if ($showscore) {
        $headers[] = get_string("proctorscore", "quizaccess_quizproctoring") .
            $OUTPUT->render(new help_icon('proctorscore', 'quizaccess_quizproctoring'));
    }
    $headers = array_merge($headers, [
        get_string("started", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('started', 'quizaccess_quizproctoring')),
        get_string("submitted", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('submitted', 'quizaccess_quizproctoring')),
        get_string("duration", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('duration', 'quizaccess_quizproctoring')),
        get_string("proctoringimages", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('proctoringimages', 'quizaccess_quizproctoring')),
        get_string("proctoringidentity", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('proctoringidentity', 'quizaccess_quizproctoring')),
    ]);

    if ($enableaudio) {
        $headers[] = get_string("proctoringaudio", "quizaccess_quizproctoring") .
            $OUTPUT->render(new help_icon('proctoringaudio', 'quizaccess_quizproctoring'));
    }

    $headers[] = get_string("isautosubmit", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('isautosubmit', 'quizaccess_quizproctoring'));
    $headers[] = get_string("grades", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('grades', 'quizaccess_quizproctoring'));

    if ($enableteacherproctor == 1) {
        $headers[] = get_string("alerts", "quizaccess_quizproctoring") .
            $OUTPUT->render(new help_icon('alerts', 'quizaccess_quizproctoring'));
        $headers[] = get_string("teachersubmitted", "quizaccess_quizproctoring") .
            $OUTPUT->render(new help_icon('teachersubmitted', 'quizaccess_quizproctoring'));
    }

    if ($enableeyecheckreal == 1) {
        $headers[] = get_string("iseyeoff", "quizaccess_quizproctoring") .
            $OUTPUT->render(new help_icon('iseyeoff', 'quizaccess_quizproctoring'));
        $headers[] = get_string("iseyedisabledbyteacher", "quizaccess_quizproctoring") .
            $OUTPUT->render(new help_icon('iseyedisabledbyteacher', 'quizaccess_quizproctoring'));
    }
    $headers[] = get_string("generatereport", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('generatereport', 'quizaccess_quizproctoring'));

    $backurl = '';
    $backlabel = '';
    if (has_capability('quizaccess/quizproctoring:quizproctoringreport', $context)) {
        $backurl = (new moodle_url('/mod/quiz/accessrule/quizproctoring/proctoringreport.php', [
            'cmid' => $cmid, 'quizid' => $quizid,
        ]))->out(false);
        $backlabel = get_string('userimagereport', 'quizaccess_quizproctoring');
    }
    echo $OUTPUT->header();
    echo $PAGE->get_renderer('quizaccess_quizproctoring')->render(new \quizaccess_quizproctoring\output\page(
        'quizaccess_quizproctoring/review_attempts',
        [
            'storeallimages' => (int) $storerecord->storeallimages,
            'enableteacherproctor' => (int) $enableteacherproctor,
            'enablescreenshare' => !empty($storerecord->enablescreenshare) ? 1 : 0,
            'enablerecordaudio' => $enableaudio ? 1 : 0,
            'title' => get_string(
                'reviewattemptsu',
                'quizaccess_quizproctoring',
                fullname($user) . ' (' . $user->email . ')'
            ),
            'backurl' => $backurl,
            'backlabel' => $backlabel,
            'headers' => \quizaccess_quizproctoring\output\page::headers($headers),
        ]
    ));
    echo $OUTPUT->footer();
} else {
    redirect(new moodle_url('/'));
}
