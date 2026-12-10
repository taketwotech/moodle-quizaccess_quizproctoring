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
 * Teacher Proctoring access file.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once(__DIR__ . '/lib.php');

$PAGE->set_url(new moodle_url('/mod/quiz/accessrule/quizproctoring/room.php'));
$room = required_param('room', PARAM_INT);
$studenthexstring = get_config('quizaccess_quizproctoring', 'quizproctoringhexstring');
$cmid = required_param('cmid', PARAM_INT);
$context = context_module::instance($cmid, MUST_EXIST);

if (class_exists('\mod_quiz\quiz_settings')) {
    if ($room) {
        $quizobj = \mod_quiz\quiz_settings::create($room, $USER->id);
    } else {
        $quizobj = \mod_quiz\quiz_settings::create_for_cmid($cmid, $USER->id);
    }
    $cm = $quizobj->get_cm();
    $course = $quizobj->get_course();
    $quizname = $quizobj->get_quiz_name();
} else {
    $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $quizname = $DB->get_field('quiz', 'name', ['id' => $room]) ?: '';
}
require_login($course, true, $cm);
$proctorrecord = quizaccess_quizproctoring_effective_settings(
    $DB->get_record('quizaccess_quizproctoring', ['quizid' => $room])
);
// Only live proctoring publishes anything to the live room. Screen sharing is
// captured locally in the student's browser, so without this a teacher reaching
// this URL directly on a screen-sharing-only quiz would sit on an empty page
// waiting for students who are never going to appear.
if (!empty($proctorrecord) && !empty($proctorrecord->enableteacherproctor)) {
    if (!has_capability('quizaccess/quizproctoring:quizproctoringonlinestudent', $context)) {
        redirect(new moodle_url('/mod/quiz/view.php', ['id' => $cmid]));
    }
    $PAGE->set_title(get_string('viewstudentonline', 'quizaccess_quizproctoring'));
    $PAGE->set_pagelayout('report');
    $PAGE->add_body_class('drawer-closed');
    $proctoringgrouping = $DB->get_record('groupings', ['name' => 'proctoring', 'courseid' => $course->id]);
    $usergroup = '';
    // Only the primary (super) admin can switch across all groups and bypass the proctor limit.
    $isadmin = is_primary_admin($USER->id);
    $groupoptions = [];
    $selectedgroupid = optional_param('groupid', -1, PARAM_INT);

    if ($proctoringgrouping) {
        if ($isadmin) {
            // Admins can monitor any proctoring group (first group by name by default) or ungrouped students.
            $admingroups = groups_get_all_groups($course->id, 0, $proctoringgrouping->id);
            if (!empty($admingroups)) {
                if ($selectedgroupid !== 0 && ($selectedgroupid < 0 || !isset($admingroups[$selectedgroupid]))) {
                    $selectedgroupid = (int) reset($admingroups)->id;
                }
                foreach ($admingroups as $group) {
                    $groupoptions[] = [
                        'id' => (int) $group->id,
                        'name' => format_string($group->name),
                        'selected' => $selectedgroupid === (int) $group->id,
                    ];
                    if ($selectedgroupid === (int) $group->id) {
                        $usergroup = $group->name;
                    }
                }
                $groupoptions[] = [
                    'id' => 0,
                    'name' => get_string('nogroup', 'group'),
                    'selected' => $selectedgroupid === 0,
                ];
            }
        } else {
            $sql = "SELECT g.name
                    FROM {groups} g
                    JOIN {groupings_groups} gg ON g.id = gg.groupid
                    JOIN {groups_members} gm ON g.id = gm.groupid
                    WHERE gg.groupingid = :groupingid
                    AND gm.userid = :userid";
            $usergroup = $DB->get_field_sql($sql, ['groupingid' => $proctoringgrouping->id, 'userid' => $USER->id]);
        }
    }
    $PAGE->requires->jquery();
    $PAGE->requires->js(new moodle_url('/mod/quiz/accessrule/quizproctoring/libraries/js/validatelang.js'));
    $teacherurl = get_config('quizaccess_quizproctoring', 'teacher_url') ?: 'https://dev-stream.proctorlink.com/teacher';
    $roomid = $studenthexstring . '_' . $room;
    if ($usergroup != '') {
        $roomid = $studenthexstring . '_' . $room . '_' . $usergroup;
    }
    $coursename = $course->fullname;

    $enableeyeoff = $proctorrecord->enableeyecheckreal;
    $teacherparams = [
        'room' => $roomid,
        'cmid' => $cmid,
        'disablecontrol' => 0,
        'enableeyeoff' => $enableeyeoff,
        'teacherid' => $USER->id,
        'teacher' => 'true',
        'examname' => $quizname,
        'coursename' => $coursename,
        'embedheader' => 1,
        'isadmin' => $isadmin ? 1 : 0,
    ];

    $teacheriframeurl = $teacherurl . '?' . http_build_query($teacherparams, '', '&', PHP_QUERY_RFC3986);

    $groupswitchurl = (new moodle_url('/mod/quiz/accessrule/quizproctoring/room.php', [
        'cmid' => $cmid,
        'room' => $room,
        'teacher' => 'teacher',
    ]))->out(false);

    echo $OUTPUT->header();
    echo $PAGE->get_renderer('quizaccess_quizproctoring')->render(new \quizaccess_quizproctoring\output\page(
        'quizaccess_quizproctoring/teacher_room',
        [
            'url' => $teacheriframeurl,
            'quizname' => $quizname,
            'coursename' => $coursename,
            'room' => $room,
            'roomid' => $roomid,
            'quizurl' => (new moodle_url('/mod/quiz/view.php', ['id' => $cmid]))->out(false),
            'reporturl' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/attemptreport.php', [
                'cmid' => $cmid,
                'quizid' => $room,
            ]))->out(false),
            'isadmin' => $isadmin,
            'hasgroups' => !empty($groupoptions),
            'groups' => $groupoptions,
            'groupswitchurl' => $groupswitchurl,
            'filterbygroup' => get_string('filterbygroup', 'quizaccess_quizproctoring'),
        ]
    ));
    echo $OUTPUT->footer();
} else {
    redirect(new moodle_url('/mod/quiz/view.php', ['id' => $cmid]));
}
