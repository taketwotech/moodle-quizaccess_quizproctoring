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
 * Score journey for one proctored attempt.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

$cmid = required_param('cmid', PARAM_INT);
$quizid = required_param('quizid', PARAM_INT);
$attemptid = required_param('attemptid', PARAM_INT);

$context = context_module::instance($cmid, MUST_EXIST);
$coursemodule = get_course_and_cm_from_cmid($cmid, 'quiz');
$course = $coursemodule[0];
$cm = $coursemodule[1];
require_login($course, true, $cm);
require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

if ((int) $cm->instance !== (int) $quizid) {
    throw new moodle_exception('invalidcoursemodule');
}

$attempt = $DB->get_record('quiz_attempts', [
    'id' => $attemptid,
    'quiz' => $quizid,
], '*', MUST_EXIST);
$user = $DB->get_record('user', ['id' => $attempt->userid], '*', MUST_EXIST);
$score = $DB->get_record('quizaccess_quizproctoring_sc', ['attemptid' => $attempt->id]);
$findings = $DB->get_records('quizaccess_quizproctoring_fi', ['attemptid' => $attempt->id], 'timestart ASC');

$reporturl = new moodle_url('/mod/quiz/accessrule/quizproctoring/attemptreport.php', [
    'cmid' => $cmid,
    'quizid' => $quizid,
]);
$pageurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/attemptjourney.php', [
    'cmid' => $cmid,
    'quizid' => $quizid,
    'attemptid' => $attemptid,
]);

$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('detailjourney', 'quizaccess_quizproctoring'));
$PAGE->set_pagelayout('report');
$PAGE->navbar->add(get_string('attemptreport', 'quizaccess_quizproctoring'), $reporturl);
$PAGE->navbar->add(get_string('detailjourney', 'quizaccess_quizproctoring'), $pageurl);

if (!$score) {
    $scorehtml = html_writer::span(
        get_string('attemptjourneynoscore', 'quizaccess_quizproctoring'),
        'attempt-overview-unscored'
    );
    $summary = '';
    $coverage = '';
} else if ($score->band === 'notassessable') {
    $scorehtml = html_writer::span(
        get_string('scoreband_notassessable', 'quizaccess_quizproctoring'),
        'attempt-overview-pill attempt-overview-pill-muted'
    );
    $summary = $score->summary;
    $coverage = get_string('scorecoverage', 'quizaccess_quizproctoring', (int) $score->coverage);
} else {
    $tones = [
        'clean' => 'green',
        'review' => 'amber',
        'serious' => 'red',
    ];
    $tone = $tones[$score->band] ?? 'muted';
    $scorehtml = html_writer::span(
        (int) $score->score . '%',
        'attempt-overview-pill attempt-overview-pill-' . $tone
    );
    $summary = $score->summary;
    $coverage = get_string('scorecoverage', 'quizaccess_quizproctoring', (int) $score->coverage);
}

$rows = [];
foreach ($findings as $finding) {
    $key = 'finding_' . $finding->kind;
    if (get_string_manager()->string_exists($key, 'quizaccess_quizproctoring')) {
        $kind = get_string($key, 'quizaccess_quizproctoring');
    } else {
        $kind = $finding->kind;
    }
    $seconds = max(0, (int) $finding->timeend - (int) $finding->timestart);
    $rows[] = [
        'time' => userdate($finding->timestart, get_string('strftimedatetime', 'langconfig')),
        'kind' => $kind,
        'duration' => $seconds > 0 ? format_time($seconds) : '',
        'times' => (int) $finding->occurrences > 1
            ? get_string('findingtimes', 'quizaccess_quizproctoring', (int) $finding->occurrences)
            : '',
        'detail' => !empty($finding->detail) ? $finding->detail : '',
    ];
}

echo $OUTPUT->header();
echo $PAGE->get_renderer('quizaccess_quizproctoring')->render(new \quizaccess_quizproctoring\output\page(
    'quizaccess_quizproctoring/attempt_journey',
    [
        'backurl' => $reporturl->out(false),
        'backlabel' => get_string('attemptreport', 'quizaccess_quizproctoring'),
        'title' => get_string('attemptjourneytitle', 'quizaccess_quizproctoring', (object) [
            'name' => fullname($user),
            'attempt' => (int) $attempt->attempt,
        ]),
        'scorehtml' => $scorehtml,
        'summary' => $summary,
        'coverage' => $coverage,
        'findings' => $rows,
        'empty' => get_string('attemptjourneyempty', 'quizaccess_quizproctoring'),
    ]
));
echo $OUTPUT->footer();
