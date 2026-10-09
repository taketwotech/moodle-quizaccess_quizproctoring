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

require_login($course, true, $cm);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

$PAGE->set_url(new moodle_url(
    '/mod/quiz/accessrule/quizproctoring/proctoringreport.php',
    ['cmid' => $cmid, 'quizid' => $quizid]
));
$PAGE->set_title(get_string('proctoringreport', 'quizaccess_quizproctoring'));
$PAGE->set_pagelayout('report');
$PAGE->navbar->add(
    get_string('quizaccess_quizproctoring', 'quizaccess_quizproctoring'),
    '/mod/quiz/accessrule/quizproctoring/proctoringreport.php'
);
$PAGE->requires->css(new moodle_url('https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css'));
// DataTables is loaded below onto Moodle's own jQuery. A second jQuery from a
// CDN is removed by Moodle's noConflict(true), so the table plugin is not on
// the jQuery the page actually uses and the first visit never requests rows.
$storerecord = quizaccess_quizproctoring_effective_settings(
    $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
);
$enableaudio = !empty($storerecord->enablerecordaudio);
$proctoringimageshow = 1;
$reportingpagination = quizaccess_quizproctoring_get_reporting_pagination();
$pendingcount = quizaccess_quizproctoring_count_pending_images($quizid);
$allowreprocess = quizaccess_quizproctoring_session_mode($storerecord) === 'verify_live';
$reprocessurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/ajax_reprocess.php');

// Course groups for filter (0 = all participants).
$allowedgroups = groups_get_all_groups($course->id);
if ($groupid && empty($allowedgroups[$groupid])) {
    $groupid = 0;
}

$PAGE->requires->js_init_code("
    require(['jquery'], function($) {
    var proctoringReportTable = null;
    function startProctoringReport() {
        if ($.fn.dataTable && $.fn.dataTable.isDataTable('#proctoringreporttable')) {
            proctoringReportTable = $('#proctoringreporttable').DataTable();
            return;
        }
        proctoringReportTable = $('#proctoringreporttable').DataTable({
            serverSide: true,
            processing: true,
            pageLength: {$reportingpagination},
            lengthMenu: [ [10, 25, 50, 100], [10, 25, 50, 100] ],
            ajax: {
                url: M.cfg.wwwroot +
                    '/mod/quiz/accessrule/quizproctoring/proctoringreport_ajax.php',
                type: 'POST',
                data: function(d) {
                    d.cmid = {$cmid};
                    d.quizid = {$quizid};
                    d.courseid = {$course->id};
                    d.proctoringimageshow = {$proctoringimageshow};
                    d.enableaudio = " . ($enableaudio ? 1 : 0) . ";
                    d.groupid = $('#groupid').length ? $('#groupid').val() : 0;
                }
            },
            columns: [
                { data: 'fullname', orderable: true },
                { data: 'username', orderable: true },
                { data: 'email', orderable: true },
                { data: 'lastattempt', orderable: true },
                { data: 'totalimages', orderable: true },
                { data: 'totalscreens', orderable: true },
                { data: 'warnings', orderable: true }" .
                ($proctoringimageshow == 1 ? ",
                { data: 'review', orderable: false }" : "") . ",
                { data: 'actions', orderable: false }" .
                ($enableaudio ? ",
                { data: 'actionas', orderable: false }" : "") . "
            ],
            order: [[0, 'asc']],
            responsive: true
        });

        $('#groupid').on('change', function() {
            proctoringReportTable.ajax.reload();
        });
    }

    function getSelectedGroupId() {
        return $('#groupid').length ? $('#groupid').val() : 0;
    }

    $('#exportpdf').on('click', function() {
        const button = $(this);
        button.prop('disabled', true).text('" . get_string('exportpdf_generating', 'quizaccess_quizproctoring') . "');
        $.ajax({
            url: '" . (new moodle_url('/mod/quiz/accessrule/quizproctoring/ajaxexport.php')) . "',
            method: 'GET',
            data: {
                cmid: {$cmid},
                quizid: {$quizid},
                course: " . json_encode($course->shortname) . ",
                quizname: " . json_encode($quiz->name) . ",
                quizopen: {$quiz->timeopen},
                groupid: getSelectedGroupId()
            },
            success: function(response) {
                try {
                    const data = JSON.parse(response);
                    if (data.url) {
                        window.location.href = data.url;
                    } else {
                        alert('Error generating report.');
                    }
                } catch (e) {
                    alert('Unexpected response');
                }
            },
            error: function() {
                alert('AJAX error');
            },
            complete: function() {
                button.prop('disabled', false).text('" . get_string('exportpdf', 'quizaccess_quizproctoring') . "');
            }
        });
    });

    $('#reprocessimages').on('click', function() {
        const button = $(this);
        require(['quizaccess_quizproctoring/report'], function(Report) {
            Report.reprocessPendingImages({
                cmid: {$cmid},
                quizid: {$quizid},
                button: button,
                onComplete: function(message, totals, data) {
                    if (data.remaining > 0) {
                        $('#reprocessimages').text('" . get_string('reprocessimages', 'quizaccess_quizproctoring') .
                            " (' + data.remaining + ')');
                    } else {
                        $('#reprocessimages').hide();
                        $('.report-pending-images-note').hide();
                    }
                    if (proctoringReportTable) {
                        proctoringReportTable.ajax.reload(null, false);
                    }
                }
            });
        });
    });

    $('#exportcsv').on('click', function() {
        const button = $(this);
        button.prop('disabled', true).text('" . get_string('exportcsv_generating', 'quizaccess_quizproctoring') . "');
        $.ajax({
            url: '" . (new moodle_url('/mod/quiz/accessrule/quizproctoring/csvreport.php')) . "',
            method: 'GET',
            data: {
                cmid: {$cmid},
                quizid: {$quizid},
                groupid: getSelectedGroupId()
            },
            success: function(response) {
                try {
                    const data = typeof response === 'string' ? JSON.parse(response) : response;
                    if (data.url) {
                        window.location.href = data.url;
                    } else {
                        alert('Error generating report.');
                    }
                } catch (e) {
                    console.error(e);
                    alert('Unexpected response');
                }
            },
            error: function() {
                alert('AJAX error');
            },
            complete: function() {
                button.prop('disabled', false).text('" . get_string('exportcsv', 'quizaccess_quizproctoring') . "');
            }
        });
    });

    if ($.fn.DataTable) {
        startProctoringReport();
    } else {
        fetch('https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js')
            .then(function(response) {
                return response.text();
            })
            .then(function(src) {
                // Hide AMD define so DataTables attaches to this jQuery instance.
                var loader = new Function('jQuery', 'define', 'exports', 'module', src);
                loader($, undefined, undefined, undefined);
                startProctoringReport();
                return null;
            })
            .catch(function() {
                return null;
            });
    }
    });

");
$PAGE->requires->js_call_amd('quizaccess_quizproctoring/report', 'init');

if ($deleteuserid) {
    $tmpdir = $CFG->dataroot . '/proctorlink';
    $sqlm = "SELECT * FROM {quizaccess_quizproctoring_ma} WHERE userid = :userid AND quizid = :quizid AND deleted = 0";
    $params = ['userid' => $deleteuserid, 'quizid' => $quizid];
    $usersmrecords = $DB->get_records_sql($sqlm, $params);
    if ($all) {
        foreach ($usersmrecords as $usersmrecord) {
            $tempfilepath = $tmpdir . '/' . $usersmrecord->userimg;
            if (file_exists($tempfilepath) && is_file($tempfilepath)) {
                unlink($tempfilepath);
            }
        }
        $DB->set_field('quizaccess_quizproctoring_ma', 'deleted', 1, ['userid' => $deleteuserid, 'quizid' => $quizid]);
    }

    $sql = "SELECT * FROM {quizaccess_quizproctoring_da} WHERE userid = :userid AND quizid = :quizid AND deleted = 0";
    $params = ['userid' => $deleteuserid, 'quizid' => $quizid];
    $usersrecords = $DB->get_records_sql($sql, $params);
    if ($all) {
        foreach ($usersrecords as $usersrecord) {
            quizaccess_quizproctoring_delete_camera_image($usersrecord);

            $tmpdir = $CFG->dataroot . '/proctorlink/';
            $tempfilepath = $tmpdir . $usersrecord->userimg;
            if (file_exists($tempfilepath) && is_file($tempfilepath)) {
                unlink($tempfilepath);
            }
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
    $dest = $CFG->dataroot . '/quizproctoring/audio/';
    $sqlm = "SELECT * FROM {quizaccess_quizproctoring_au}
             WHERE userid = :userid AND quizid = :quizid AND deleted = 0";
    $params = ['userid' => $deleteaudio, 'quizid' => $quizid];
    $usersmrecords = $DB->get_records_sql($sqlm, $params);
    if ($all) {
        foreach ($usersmrecords as $usersmrecord) {
            $tempfilepath = $dest . '/' . $usersmrecord->audioname;
            if (file_exists($tempfilepath) && is_file($tempfilepath)) {
                unlink($tempfilepath);
            }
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
    get_string("usersscreens", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('usersscreens', 'quizaccess_quizproctoring')),
    get_string("usersimageswarning", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('usersimageswarning', 'quizaccess_quizproctoring')),
    get_string("actions", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('actions', 'quizaccess_quizproctoring')),
];
if ($proctoringimageshow == 1) {
    array_splice($headers, -1, 0, get_string("reviewattempts", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('reviewattempts', 'quizaccess_quizproctoring')));
}
if ($enableaudio) {
    $headers[] = get_string("actionas", "quizaccess_quizproctoring") .
        $OUTPUT->render(new help_icon('actionas', 'quizaccess_quizproctoring'));
}

$output = $PAGE->get_renderer('mod_quiz');
echo $output->header();

if (has_capability('quizaccess/quizproctoring:quizproctoringreport', $context)) {
    $url = $CFG->wwwroot . '/mod/quiz/accessrule/quizproctoring/imagesreport.php?cmid=' . $cmid;
    $btn = '<a class="btn btn-primary" href="' . $url . '">' .
        get_string("proctoringimagereport", "quizaccess_quizproctoring", $course->fullname) . '</a>';
}
echo '<div class="headtitle">' .
     '<p>' . get_string("delinformationu", "quizaccess_quizproctoring") . '</p>' .
     '<div>' . $btn . '</div>' .
     '</div><br/>';

echo '<div class="report-export-toolbar">';
echo '<div class="report-export-buttons">';
echo '<button id="exportpdf" class="btn btn-secondary">' . get_string('exportpdf', 'quizaccess_quizproctoring') . '</button>';
echo '<button id="exportcsv" class="btn btn-secondary">' . get_string('exportcsv', 'quizaccess_quizproctoring') . '</button>';
if ($allowreprocess && $pendingcount > 0) {
    echo '<button id="reprocessimages" class="btn btn-warning">' .
        get_string('reprocessimages', 'quizaccess_quizproctoring') . ' (' . $pendingcount . ')</button>';
}
echo '</div>';
if (!empty($allowedgroups)) {
    echo '<div class="mb-2">';
    echo html_writer::label(get_string('filterbygroup', 'quizaccess_quizproctoring'), 'groupid', false, ['class' => 'mr-2']);
    $groupoptions = [0 => get_string('allparticipants')];
    foreach ($allowedgroups as $group) {
        $groupoptions[$group->id] = format_string($group->name);
    }
    echo html_writer::select($groupoptions, 'groupid', $groupid, false, [
        'id' => 'groupid',
        'class' => 'custom-select',
    ]);
    echo '</div>';
}
if ($allowreprocess && $pendingcount > 0) {
    echo '<p class="pending-images-note report-pending-images-note">' .
        get_string('reprocessimages_note', 'quizaccess_quizproctoring') . '</p>';
}
echo '</div>';

echo '<table id="proctoringreporttable" class="generaltable display" style="width:100%">
        <thead>
            <tr>';
foreach ($headers as $headcol) {
    echo '<th>' . $headcol . '</th>';
}
echo '</tr> </thead>       <tbody></tbody>    </table>';
echo $OUTPUT->footer();
