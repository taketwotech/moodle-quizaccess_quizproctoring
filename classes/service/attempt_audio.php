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
 * List audio recordings for one attempt.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * List audio recordings for one attempt.
 *
 * @param int $attemptid Attempt id
 * @param int $page Page number
 * @param int $perpage Page size
 * @return array
 */
function quizaccess_quizproctoring_service_attempt_audio($attemptid, $page, $perpage) {
    global $DB;
    $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
    [$cm, , $context] = quizaccess_quizproctoring_require_report_access((int) $attempt->quiz);
    \external_api::validate_context($context);
    quizaccess_quizproctoring_require_student_report_access($cm, $context, (int) $attempt->userid);
    $settings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => (int) $attempt->quiz])
    );
    if (empty($settings->enablerecordaudio)) {
        return [
            'audios' => [],
            'currentPage' => 1,
            'totalPages' => 1,
            'total' => 0,
        ];
    }
    if ($perpage < 1) {
        $perpage = 20;
    }
    $records = $DB->get_records_sql(
        "SELECT * FROM {quizaccess_quizproctoring_au}
          WHERE attemptid = :attemptid AND deleted = 0
       ORDER BY id ASC",
        ['attemptid' => $attemptid]
    );
    $totalcount = count($records);
    $totalpages = (int) ceil($totalcount / $perpage);
    $records = array_slice($records, ($page - 1) * $perpage, $perpage);
    $audios = [];
    foreach ($records as $record) {
        $audios[] = [
            'audiofile' => (new moodle_url('/mod/quiz/accessrule/quizproctoring/audiofile.php', [
                'file' => $record->audioname,
                'sesskey' => sesskey(),
            ]))->out(false),
            'timecreated' => userdate($record->timecreated, '%H:%M'),
        ];
    }
    return [
        'audios' => $audios,
        'currentPage' => $page,
        'totalPages' => $totalpages,
        'total' => $totalcount,
    ];
}
