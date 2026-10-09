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
$proctoringimageshow = 1;
if ($proctoringimageshow == 1) {
    $PAGE->set_url(new moodle_url('/mod/quiz/accessrule/quizproctoring/reviewattempts.php', [
        'userid' => $userid, 'cmid' => $cmid, 'quizid' => $quizid,
    ]));
    $PAGE->set_title(get_string('reviewattempts', 'quizaccess_quizproctoring'));

    $PAGE->navbar->add(
        get_string('quizaccess_quizproctoring', 'quizaccess_quizproctoring'),
        '/mod/quiz/accessrule/quizproctoring/reviewattempts.php'
    );
    $storerecord = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $cm->instance])
    );
    $enableteacherproctor = $storerecord->enableteacherproctor ?? 0;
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

    $columnsconfig = [
        '{ orderable: true }',
        '{ orderable: true }', // Proctor score.
        '{ orderable: true }',
        '{ orderable: true }',
        '{ orderable: true }',
        '{ orderable: false }',
        '{ orderable: false }',
    ];

    if ($enableaudio) {
        $columnsconfig[] = '{ orderable: false }';
    }

    $columnsconfig[] = '{ orderable: true }';
    $columnsconfig[] = '{ orderable: true }';

    if ($enableteacherproctor == 1) {
        $columnsconfig[] = '{ orderable: true }'; // Alerts column.
        $columnsconfig[] = '{ orderable: true }'; // Teacher submitted column.
    }

    if ($enableeyecheckreal == 1) {
        $columnsconfig[] = '{ orderable: true }';
        $columnsconfig[] = '{ orderable: true }';
    }
    $columnsconfig[] = '{ orderable: false }';

    $columnsjs = '[' . implode(',', $columnsconfig) . ']';

    $PAGE->requires->js_init_code("
        require(['jquery'], function($) {
            var enableteacherproctor = {$enableteacherproctorjs};
            var enableeyecheckreal = {$enableeyecheckrealjs};
            function startAttemptsReport() {
                if ($.fn.dataTable && $.fn.dataTable.isDataTable('#attemptsreporttable')) {
                    window.attemptsReportTable = $('#attemptsreporttable').DataTable();
                    return;
                }
                window.attemptsReportTable = $('#attemptsreporttable').DataTable({
                serverSide: true,
                processing: true,
                ajax: {
                    url: M.cfg.wwwroot + '/mod/quiz/accessrule/quizproctoring/reviewattempts_ajax.php',
                    type: 'POST',
                    data: {
                        userid: {$userid},
                        quizid: {$quizid},
                        cmid: {$cmid},
                        enableteacherproctor: enableteacherproctor,
                        enableeyecheckreal: enableeyecheckreal,
                        enableaudio: {$enableaudiojs}
                    }
                },
                pageLength: {$reportingpagination},
                lengthMenu: [ [10, 25, 50, 100], [10, 25, 50, 100] ],
                columns: {$columnsjs},
                // Worst first: the score column exists so a reviewer can
                // open a handful of rows instead of all of them.
                order: [[1, 'asc']],
                language: {
                    search: 'Search:',
                    lengthMenu: 'Show _MENU_ per page',
                    info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                    paginate: {
                        first: 'First',
                        last: 'Last',
                        next: 'Next',
                        previous: 'Previous'
                    },
                    zeroRecords: 'No matching records found',
                    infoEmpty: 'No records available',
                    infoFiltered: '(filtered from _MAX_ total records)'
                }
            });
            }

            function loadScript(url, onload) {
                fetch(url).then(function(response) {
                    return response.text();
                }).then(function(src) {
                    // Hide AMD define so the file attaches to Moodle's jQuery.
                    var loader = new Function('jQuery', 'define', 'exports', 'module', src);
                    loader($, undefined, undefined, undefined);
                    onload();
                    return null;
                }).catch(function() {
                    return null;
                });
            }

            window.jQuery = $;
            loadScript(" . json_encode($lightboxjs) . ", function() {
                if (typeof lightbox === 'undefined' || !lightbox.init) {
                    return;
                }
                var originalInit = lightbox.init.bind(lightbox);
                var started = false;
                lightbox.init = function() {
                    if (started) {
                        return;
                    }
                    started = true;
                    originalInit();
                };
                lightbox.init();
            });

            if ($.fn.DataTable) {
                startAttemptsReport();
            } else {
                loadScript('https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js', startAttemptsReport);
            }
        });
    ");

    $PAGE->requires->js_call_amd('quizaccess_quizproctoring/report', 'init');
    $PAGE->requires->strings_for_js(['noimageswarning', 'proctoringimages',
        'attemptstarted', 'proctoringidentity', 'allimages', 'eyeofferror',
        'alerts', 'proctoringaudio', 'reprocessimages', 'reprocessimages_busy', 'reprocessimages_processing',
        'reprocessimages_error'], 'quizaccess_quizproctoring');
    $PAGE->requires->css(new moodle_url('/mod/quiz/accessrule/quizproctoring/libraries/css/lightbox.min.css'));

    echo '<input type="hidden" id="storeallimages" name="storeallimages" value="' . $storerecord->storeallimages . '" />';
    echo '<input type="hidden" id="enableteacherproctor" name="enableteacherproctor" value="' . $enableteacherproctor . '" />';

    $headers = [
        get_string("attempts", "quizaccess_quizproctoring"),
        get_string("proctorscore", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('proctorscore', 'quizaccess_quizproctoring')),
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
    ];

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

    $btn = '';
    if (has_capability('quizaccess/quizproctoring:quizproctoringreport', $context)) {
        $backurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/proctoringreport.php', [
            'cmid' => $cmid, 'quizid' => $quizid,
        ]);
        $btn = '<a class="btn btn-primary" href="' . $backurl . '">' .
            get_string('userimagereport', 'quizaccess_quizproctoring') .
            '</a>';
    }
    echo $OUTPUT->header();
    echo '<div class="headtitle">' .
        '<p>' . get_string('reviewattemptsu', 'quizaccess_quizproctoring', fullname($user) . ' (' . $user->email . ')') . '</p>' .
        '<div>' . $btn . '</div>' .
        '</div><br/>';

    echo '<table id="attemptsreporttable" class="display" style="width:100%">';
    echo '<thead><tr>';
    foreach ($headers as $headcol) {
        echo '<th>' . $headcol . '</th>';
    }
    echo '</tr></thead>';
    echo '</table>';
    echo $OUTPUT->footer();
} else {
    redirect(new moodle_url('/'));
}
