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
 * Tab leave and return sessions.
 *
 * One row is the time the student was away, the question they left and
 * returned on, and the answers they saved after coming back.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring;

/**
 * Records when a student leaves the quiz tab and what they answer after returning.
 */
class tabsessions {

    /**
     * Start a tab-away session when the student leaves the quiz tab.
     *
     * @param int $userid User id
     * @param int $quizid Quiz id
     * @param int $attemptid Attempt id
     * @param int $cmid Course module id
     * @param int $leftpage Quiz page index when leaving
     * @param int $leftslot Question slot when leaving
     * @param string $leftquestion Question label when leaving
     * @return int Session id
     */
    public static function record_leave(
        int $userid,
        int $quizid,
        int $attemptid,
        int $cmid,
        int $leftpage = 0,
        int $leftslot = 0,
        string $leftquestion = ''
    ): int {
        global $DB;

        $now = time();
        $leftquestion = self::resolve_question_label($attemptid, $leftslot, $leftquestion, $leftpage);
        $openrows = $DB->get_records_sql(
            "SELECT * FROM {quizaccess_quizproctoring_tb}
              WHERE userid = :userid AND attemptid = :attemptid
                AND returnedat = 0 AND deleted = 0
           ORDER BY leftat DESC, id DESC",
            ['userid' => $userid, 'attemptid' => $attemptid],
            0,
            5
        );
        foreach ($openrows as $open) {
            $duration = max(0, $now - (int) $open->leftat);
            if ($duration < 1) {
                $DB->delete_records('quizaccess_quizproctoring_tb', ['id' => (int) $open->id]);
                continue;
            }
            $open->returnedat = $now;
            $open->duration = $duration;
            $open->timemodified = $now;
            $DB->update_record('quizaccess_quizproctoring_tb', $open);
        }

        $record = (object) [
            'userid' => $userid,
            'quizid' => $quizid,
            'attemptid' => $attemptid,
            'cmid' => $cmid,
            'warningid' => 0,
            'leftat' => $now,
            'returnedat' => 0,
            'duration' => 0,
            'leftpage' => $leftpage,
            'leftslot' => $leftslot,
            'leftquestion' => \core_text::substr($leftquestion, 0, 255),
            'returnedpage' => 0,
            'returnedslot' => 0,
            'returnedquestion' => '',
            'activityafter' => '',
            'timecreated' => $now,
            'timemodified' => $now,
            'deleted' => 0,
        ];

        return (int) $DB->insert_record('quizaccess_quizproctoring_tb', $record);
    }

    /**
     * Close the open session when the student comes back.
     *
     * @param int $userid User id
     * @param int $attemptid Attempt id
     * @param int $returnedpage Quiz page on return
     * @param int $returnedslot Question slot on return
     * @param string $returnedquestion Question label on return
     * @return \stdClass|null Updated session
     */
    public static function record_return(
        int $userid,
        int $attemptid,
        int $returnedpage = 0,
        int $returnedslot = 0,
        string $returnedquestion = ''
    ): ?\stdClass {
        global $DB;

        $rows = $DB->get_records_sql(
            "SELECT * FROM {quizaccess_quizproctoring_tb}
              WHERE userid = :userid AND attemptid = :attemptid
                AND returnedat = 0 AND deleted = 0
           ORDER BY leftat DESC, id DESC",
            ['userid' => $userid, 'attemptid' => $attemptid],
            0,
            1
        );
        $session = $rows ? reset($rows) : null;
        if (!$session) {
            return null;
        }

        $now = time();
        $session->returnedat = $now;
        $session->duration = max(0, $now - (int) $session->leftat);
        $session->returnedpage = $returnedpage;
        $session->returnedslot = $returnedslot;
        $session->returnedquestion = \core_text::substr(
            self::resolve_question_label($attemptid, $returnedslot, $returnedquestion, $returnedpage),
            0,
            255
        );
        $session->activityafter = '';
        $session->timemodified = $now;
        $DB->update_record('quizaccess_quizproctoring_tb', $session);
        return $session;
    }

    /**
     * Close sessions still open when the attempt ends.
     *
     * A short open gap at submit is the finish navigation, so it is dropped.
     * A longer open leave is kept as time away that never returned.
     *
     * @param int $attemptid Attempt id
     * @return void
     */
    public static function close_open_for_attempt(int $attemptid): void {
        global $DB;

        if ($attemptid <= 0 || !$DB->get_manager()->table_exists('quizaccess_quizproctoring_tb')) {
            return;
        }

        $open = $DB->get_records_select(
            'quizaccess_quizproctoring_tb',
            'attemptid = :attemptid AND returnedat = 0 AND deleted = 0',
            ['attemptid' => $attemptid]
        );
        if (empty($open)) {
            return;
        }

        $timefinish = (int) $DB->get_field('quiz_attempts', 'timefinish', ['id' => $attemptid]);
        $closedat = $timefinish > 0 ? $timefinish : time();
        $endedlabel = get_string('journeyended', 'quizaccess_quizproctoring');
        foreach ($open as $session) {
            $away = max(0, $closedat - (int) $session->leftat);
            if ($away < 90) {
                $DB->delete_records('quizaccess_quizproctoring_tb', ['id' => $session->id]);
                continue;
            }
            $session->returnedat = $closedat;
            $session->duration = $away;
            $session->returnedpage = 0;
            $session->returnedslot = 0;
            $session->returnedquestion = \core_text::substr($endedlabel, 0, 255);
            $session->timemodified = time();
            $DB->update_record('quizaccess_quizproctoring_tb', $session);
        }
    }

    /**
     * Sessions for one attempt, with answers saved after each return.
     *
     * @param int $attemptid Attempt id
     * @return array[]
     */
    public static function get_for_attempt(int $attemptid): array {
        global $DB;

        if ($attemptid <= 0 || !$DB->get_manager()->table_exists('quizaccess_quizproctoring_tb')) {
            return [];
        }

        $timefinish = (int) $DB->get_field('quiz_attempts', 'timefinish', ['id' => $attemptid]);
        if ($timefinish > 0) {
            self::close_open_for_attempt($attemptid);
        }

        $sessions = $DB->get_records(
            'quizaccess_quizproctoring_tb',
            ['attemptid' => $attemptid, 'deleted' => 0],
            'leftat ASC, id ASC'
        );
        if (empty($sessions)) {
            return [];
        }

        $list = array_values($sessions);
        $endedlabel = get_string('journeyended', 'quizaccess_quizproctoring');
        $out = [];
        foreach ($list as $index => $session) {
            $leftat = (int) $session->leftat;
            $returnedat = (int) $session->returnedat;
            $duration = (int) $session->duration;
            if ($returnedat > 0 && $duration <= 0) {
                $duration = max(0, $returnedat - $leftat);
            }

            $until = 0;
            if ($returnedat > 0) {
                if (isset($list[$index + 1])) {
                    $until = (int) $list[$index + 1]->leftat;
                } else if ($timefinish > $returnedat) {
                    $until = $timefinish;
                } else {
                    $until = $returnedat + 900;
                }
            }

            $activity = [];
            if ($returnedat > 0 && $until > $returnedat) {
                $activity = self::question_activity_between($attemptid, $returnedat, $until);
                $session->activityafter = json_encode($activity);
                $session->leftquestion = self::resolve_question_label(
                    $attemptid,
                    (int) $session->leftslot,
                    (string) $session->leftquestion,
                    (int) $session->leftpage
                );
                $session->returnedquestion = self::resolve_question_label(
                    $attemptid,
                    (int) $session->returnedslot,
                    (string) $session->returnedquestion,
                    (int) $session->returnedpage
                );
                $session->timemodified = time();
                $DB->update_record('quizaccess_quizproctoring_tb', $session);
            } else if (!empty($session->activityafter)) {
                $decoded = json_decode($session->activityafter, true);
                if (is_array($decoded)) {
                    $activity = $decoded;
                }
            }

            $activityui = [];
            foreach ($activity as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $slot = (int) ($row['slot'] ?? 0);
                $activityui[] = [
                    'timestr' => (string) ($row['timestr'] ?? ''),
                    'questionlabel' => $slot > 0
                        ? get_string('journeyquestion', 'quizaccess_quizproctoring', $slot)
                        : (string) ($row['questionlabel'] ?? ''),
                    'actionlabel' => (string) ($row['actionlabel'] ?? ''),
                    'statelabel' => (string) ($row['statelabel'] ?? ''),
                    'ischanged' => !empty($row['ischanged']),
                ];
            }

            $leftquestion = self::clean_label((string) $session->leftquestion);
            $returnedraw = trim((string) $session->returnedquestion);
            $closedwithoutreturn = $returnedat > 0
                && (int) $session->returnedslot <= 0
                && $returnedraw === $endedlabel;
            $returnedquestion = '';
            if ($returnedat > 0) {
                $returnedquestion = $closedwithoutreturn ? $endedlabel : self::clean_label($returnedraw);
            }

            $out[] = [
                'id' => (int) $session->id,
                'leftat' => $leftat,
                'leftstr' => $leftat ? userdate($leftat, get_string('strftimerecent', 'langconfig')) : '-',
                'returnedat' => $returnedat,
                'returnedatlabel' => $closedwithoutreturn
                    ? get_string('journeyended', 'quizaccess_quizproctoring')
                    : get_string('journeyreturned', 'quizaccess_quizproctoring'),
                'returnedstr' => $returnedat
                    ? userdate($returnedat, get_string('strftimerecent', 'langconfig'))
                    : get_string('journeystillaway', 'quizaccess_quizproctoring'),
                'durationstr' => $returnedat
                    ? ($duration > 0
                        ? format_time($duration)
                        : get_string('journeytimeawayundersecond', 'quizaccess_quizproctoring'))
                    : get_string('journeytabopen', 'quizaccess_quizproctoring'),
                'leftquestion' => $leftquestion,
                'hasleftquestion' => $leftquestion !== '',
                'returnedquestion' => $returnedquestion,
                'hasreturnedquestion' => $returnedquestion !== '',
                'hasactivity' => !empty($activityui),
                'activity' => $activityui,
            ];
        }

        return $out;
    }

    /**
     * Answer saves between a return and the next leave.
     *
     * A save is a change when this question already had a completed answer.
     *
     * @param int $attemptid Attempt id
     * @param int $from Return time, inclusive
     * @param int $until Next leave or finish, exclusive
     * @return array[]
     */
    public static function question_activity_between(int $attemptid, int $from, int $until): array {
        global $DB;

        if ($from <= 0 || $until <= $from) {
            return [];
        }

        // Moodle autosave drafts use sequencenumber -1. A later complete from
        // Next/Previous after that draft is a changed answer, not a first one.
        // sequencenumber <> 0 covers both autosave (-1) and prior completes.
        $sql = "SELECT qas.id, qa.slot, q.name AS questionname, qas.timecreated,
                       (SELECT COUNT(1)
                          FROM {question_attempt_steps} prev
                         WHERE prev.questionattemptid = qa.id
                           AND prev.id < qas.id
                           AND prev.sequencenumber <> 0
                       ) AS priorresponses
                  FROM {quiz_attempts} quiza
                  JOIN {question_attempts} qa ON qa.questionusageid = quiza.uniqueid
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                  JOIN {question} q ON q.id = qa.questionid
                 WHERE quiza.id = :attemptid
                   AND qas.timecreated >= :timefrom
                   AND qas.timecreated < :timeuntil
                   AND qas.state = 'complete'
                   AND q.qtype <> 'description'
              ORDER BY qas.timecreated ASC, qas.id ASC";
        $rows = $DB->get_records_sql($sql, [
            'attemptid' => $attemptid,
            'timefrom' => $from,
            'timeuntil' => $until,
        ]);

        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            $slot = (int) $row->slot;
            $ischanged = ((int) $row->priorresponses) > 0;
            if (isset($seen[$slot])) {
                if ($seen[$slot] === 'changed' || !$ischanged) {
                    continue;
                }
                $seen[$slot] = 'changed';
            } else {
                $seen[$slot] = $ischanged ? 'changed' : 'answered';
            }
            $out[] = [
                'slot' => $slot,
                'questionlabel' => get_string('journeyquestion', 'quizaccess_quizproctoring', $slot),
                'timecreated' => (int) $row->timecreated,
                'timestr' => userdate((int) $row->timecreated, get_string('strftimerecent', 'langconfig')),
                'actionlabel' => $ischanged
                    ? get_string('journeyanswerchanged', 'quizaccess_quizproctoring')
                    : get_string('journeyanswered', 'quizaccess_quizproctoring'),
                'statelabel' => get_string('journeyanswersaved', 'quizaccess_quizproctoring'),
                'ischanged' => $ischanged,
            ];
        }
        return $out;
    }

    /**
     * Keep a client label, or build one from the slot or page.
     *
     * @param int $attemptid Attempt id
     * @param int $slot Question slot
     * @param string $fallback Label from the attempt page
     * @param int $page Quiz page index
     * @return string
     */
    public static function resolve_question_label(
        int $attemptid,
        int $slot,
        string $fallback = '',
        int $page = 0
    ): string {
        global $DB;

        $fallback = self::clean_label($fallback);
        if ($fallback !== '') {
            return $fallback;
        }
        if ($slot > 0) {
            $sql = "SELECT q.name
                      FROM {quiz_attempts} quiza
                      JOIN {question_attempts} qa ON qa.questionusageid = quiza.uniqueid AND qa.slot = :slot
                      JOIN {question} q ON q.id = qa.questionid
                     WHERE quiza.id = :attemptid";
            $name = $DB->get_field_sql($sql, ['attemptid' => $attemptid, 'slot' => $slot]);
            if ($name) {
                return self::question_label($slot, (string) $name);
            }
            return get_string('journeyquestionslot', 'quizaccess_quizproctoring', $slot);
        }
        return get_string('journeypage', 'quizaccess_quizproctoring', $page + 1);
    }

    /**
     * Question label used in the activity list.
     *
     * @param int $slot Question slot
     * @param string $name Question name
     * @return string
     */
    protected static function question_label(int $slot, string $name): string {
        $name = trim(format_string($name));
        if ($name === '') {
            return get_string('journeyquestionslot', 'quizaccess_quizproctoring', $slot);
        }
        return get_string('journeyquestionnamed', 'quizaccess_quizproctoring', (object) [
            'slot' => $slot,
            'name' => $name,
        ]);
    }

    /**
     * Drop empty and unknown labels.
     *
     * @param string $label Candidate label
     * @return string
     */
    protected static function clean_label(string $label): string {
        $label = trim($label);
        if ($label === '' || stripos($label, 'unknown') !== false) {
            return '';
        }
        return $label;
    }
}
