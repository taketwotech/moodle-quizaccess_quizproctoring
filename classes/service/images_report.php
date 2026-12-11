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
 * Course images report DataTables rows (Moodle external API backend).
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Build one page of the course images report.
 *
 * @param int $cmid Course module id
 * @param int $courseid Course id
 * @param int $draw DataTables draw counter
 * @param int $start Offset
 * @param int $length Page size
 * @param string $searchvalue Search text
 * @param int $ordercolumnindex Ordered column index
 * @param string $orderdir asc|desc
 * @param string $reportkind legacy|enhanced — which quiz report quiz names open
 * @return array
 */
function quizaccess_quizproctoring_service_images_report(
    $cmid,
    $courseid,
    $draw,
    $start,
    $length,
    $searchvalue,
    $ordercolumnindex,
    $orderdir,
    $reportkind = 'enhanced'
) {
    global $DB, $CFG, $OUTPUT, $PAGE;

    $context = context_module::instance($cmid);
    $PAGE->set_context($context);
    require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);
    $reportkind = quizaccess_quizproctoring_report_kind($reportkind);

    $course = get_course($courseid);
    [$coursecheck, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
    unset($coursecheck);
    $groupaccess = quizaccess_quizproctoring_report_group_access($cm, $course, $context, 0);
    // Distinct prefixes so named params never collide across the subqueries.
    $mpgroup = quizaccess_quizproctoring_report_group_sql('mp.userid', $groupaccess, 'imgmp');
    $pdgroup = quizaccess_quizproctoring_report_group_sql('pd.userid', $groupaccess, 'imgpd');
    $mp2group = quizaccess_quizproctoring_report_group_sql('mp2.userid', $groupaccess, 'imgmp2');
    $pd2group = quizaccess_quizproctoring_report_group_sql('pd2.userid', $groupaccess, 'imgpd2');
    $usergroup = quizaccess_quizproctoring_report_group_sql('mu.userid', $groupaccess, 'imgmu');
    $augroup = quizaccess_quizproctoring_report_group_sql('au.userid', $groupaccess, 'imgau');
    $groupparams = $mpgroup['params'] + $pdgroup['params'] + $mp2group['params']
        + $pd2group['params'] + $usergroup['params'] + $augroup['params'];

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

    $columns = ['quizname', 'total_users', 'total_images', 'actions', 'actionas'];
    $ordercol = 'quizname';
    $orderdirsql = strtoupper((string) $orderdir) === 'DESC' ? 'DESC' : 'ASC';
    $colindex = (int) $ordercolumnindex;
    if (isset($columns[$colindex])) {
        switch ($columns[$colindex]) {
            case 'quizname':
                $ordercol = 'quizname';
                break;
            case 'total_users':
                $ordercol = 'total_users';
                break;
            case 'total_images':
                $ordercol = 'total_images';
                break;
            default:
                $ordercol = 'quizname';
        }
    }
    $orderdir = $orderdirsql;

    $basewhere = 'q.course = :courseid';
    $params = ['courseid' => $courseid] + $groupparams;
    if ($searchvalue !== '') {
        $basewhere .= ' AND (' . $DB->sql_like('q.name', ':searchname', false) . ')';
        $params['searchname'] = '%' . $DB->sql_like_escape($searchvalue) . '%';
    }

    $countsql = "SELECT COUNT(q.id) FROM {quiz} q WHERE $basewhere";
    $recordstotal = $DB->count_records_sql($countsql, $params);
    $recordsfiltered = $recordstotal;

    $basesql = "SELECT
    q.id AS quizid,
    q.name AS quizname,
    (
        SELECT COUNT(mp.userimg)
        FROM {quizaccess_quizproctoring_ma} mp
        {$mpgroup['join']}
        WHERE mp.quizid = q.id
          AND mp.deleted = 0
          AND mp.userimg IS NOT NULL
          AND mp.userimg != ''
          {$mpgroup['where']}
    ) AS main_proctor_images,
    (
        SELECT COUNT(pd.userimg)
        FROM {quizaccess_quizproctoring_da} pd
        {$pdgroup['join']}
        WHERE pd.quizid = q.id
          AND pd.deleted = 0
          AND pd.userimg IS NOT NULL
          AND pd.userimg != ''
          AND pd.image_status != 'M'
          {$pdgroup['where']}
    ) AS proctor_data_images,
    (
        (
            SELECT COUNT(mp2.userimg)
            FROM {quizaccess_quizproctoring_ma} mp2
            {$mp2group['join']}
            WHERE mp2.quizid = q.id
              AND mp2.deleted = 0
              AND mp2.userimg IS NOT NULL
              AND mp2.userimg != ''
              {$mp2group['where']}
        ) +
        (
            SELECT COUNT(pd2.userimg)
            FROM {quizaccess_quizproctoring_da} pd2
            {$pd2group['join']}
            WHERE pd2.quizid = q.id
              AND pd2.deleted = 0
              AND pd2.userimg IS NOT NULL
              AND pd2.userimg != ''
              AND pd2.image_status != 'M'
              {$pd2group['where']}
        )
    ) AS total_images,
    (
        SELECT COUNT(DISTINCT mu.userid)
        FROM {quizaccess_quizproctoring_ma} mu
        {$usergroup['join']}
        WHERE mu.quizid = q.id AND mu.deleted = 0
        {$usergroup['where']}
    ) AS total_users,
    (
        SELECT COUNT(*)
        FROM {quizaccess_quizproctoring_au} au
        {$augroup['join']}
        WHERE au.quizid = q.id AND au.deleted = 0
        {$augroup['where']}
    ) AS total_audios
FROM {quiz} q
WHERE $basewhere";

    $sql = "SELECT * FROM ($basesql) sub ORDER BY $ordercol $orderdirsql";
    $records = $DB->get_records_sql($sql, $params, $start, $length);

    $data = [];
    foreach ($records as $record) {
        if ($record->total_images == 0) {
            $deleteicon = '<span title="' . get_string('delete') . '" class="delete-quizs disabled"
            style="opacity: 0.5; cursor: not-allowed;">
            <i class="icon fa fa-trash"></i>
        </span>';
        } else {
            $deleteicon = '<a href="#" title="' . get_string('delete') . '"
            class="delete-quiz" data-cmid="' . $cmid . '" data-quizid="' . $record->quizid . '"
            data-quiz="' . s($record->quizname) . '">
            <i class="icon fa fa-trash"></i></a>';
        }
        if ($record->total_audios == 0) {
            $deleteaudioicon = '<span title="' . get_string('delete') . '" class="delete-audio-quizs disabled"
            style="opacity: 0.5; cursor: not-allowed;">
            <i class="icon fa fa-trash"></i>
        </span>';
        } else {
            $deleteaudioicon = '<a href="#" title="' . get_string('delete') . '"
            class="delete-audio-quiz" data-cmid="' . $cmid . '" data-quizid="' . $record->quizid . '"
            data-quiz="' . s($record->quizname) . '">
            <i class="icon fa fa-trash"></i></a>';
        }
        $quizcm = get_coursemodule_from_instance('quiz', $record->quizid, $course->id);
        $reportscript = $reportkind === 'legacy' ? 'proctoringreport.php' : 'attemptreport.php';
        $backurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/' . $reportscript, [
            'cmid' => $quizcm->id,
            'quizid' => $record->quizid,
        ]);
        $helptext = get_string('hoverhelptext', 'quizaccess_quizproctoring', $record->quizname);
        $quiznamehtml = '<a href="' . $backurl . '" title="' . s($helptext) . '">' . s($record->quizname) . '</a>';

        $data[] = [
            $quiznamehtml,
            (int) $record->total_users,
            (int) $record->total_images,
            $deleteicon,
            $deleteaudioicon,
        ];
    }

    return [
        'draw' => (int) $draw,
        'recordsTotal' => (int) $recordstotal,
        'recordsFiltered' => (int) $recordsfiltered,
        'data' => $data,
    ];
}
