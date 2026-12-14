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
 * Attempt proctoring report, rendered with Moodle's table_sql.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\table;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * One row per proctored quiz attempt.
 *
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempt_report extends \table_sql {
    /** @var int */
    protected $cmid;

    /** @var int */
    protected $quizid;

    /** @var \stdClass */
    protected $quiz;

    /** @var int */
    protected $courseid;

    /** @var array Proctor alerts for the current page, keyed by attempt id */
    protected $alertsbyattempt = [];

    /** @var array Fallback deviceinfo by userid when the attempt row has none */
    protected $devicebyuserid = [];

    /** @var bool Show screen-capture evidence chips */
    protected $showscreencaptures = false;

    /** @var bool Show audio evidence chips */
    protected $showaudio = false;

    /** @var array From quizaccess_quizproctoring_report_group_access() */
    protected $groupaccess = [];

    /**
     * Build the attempt overview table for a quiz.
     *
     * @param int $cmid Course module id
     * @param int $quizid Quiz id
     * @param int $courseid Course id
     * @param array $groupaccess From quizaccess_quizproctoring_report_group_access()
     * @param string $scoreband Proctoring risk level: high, medium or low
     * @param bool $showscore Whether this quiz calculates a proctoring score
     * @param bool $showliveproctor Remarks and Terminated (Verify live + Live proctoring only)
     * @param bool $showscreencaptures Screen sharing enabled on the quiz
     * @param bool $showaudio Audio recording enabled on the quiz
     */
    public function __construct(
        int $cmid,
        int $quizid,
        int $courseid,
        array $groupaccess = [],
        string $scoreband = '',
        bool $showscore = true,
        bool $showliveproctor = false,
        bool $showscreencaptures = false,
        bool $showaudio = false
    ) {
        global $DB;
        parent::__construct('attemptoverviewtable');
        $this->cmid = $cmid;
        $this->quizid = $quizid;
        $this->courseid = $courseid;
        $this->showscreencaptures = $showscreencaptures;
        $this->showaudio = $showaudio;
        $this->quiz = $DB->get_record('quiz', ['id' => $quizid], 'id, grade, sumgrades, decimalpoints', MUST_EXIST);
        $this->groupaccess = $groupaccess;

        $columns = ['attemptid', 'fullname', 'lastattempt'];
        $headers = [
            get_string('userreport_attemptid', 'quizaccess_quizproctoring'),
            get_string('fullname', 'quizaccess_quizproctoring'),
            get_string('attemptslast', 'quizaccess_quizproctoring'),
        ];
        // Null where the heading has no _help string. Help is rendered beside
        // the sort link by define_help_for_headers, same as the older reports.
        $helpicons = [null, null, null];
        if ($showscore) {
            $columns[] = 'score';
            $headers[] = get_string('attemptreportscore', 'quizaccess_quizproctoring');
            $helpicons[] = new \help_icon('proctorscore', 'quizaccess_quizproctoring');
        }
        $columns = array_merge($columns, [
            'sumgrades',
            'imagecount',
        ]);
        $headers = array_merge($headers, [
            get_string('grades', 'quizaccess_quizproctoring'),
            get_string('proctoringevidence', 'quizaccess_quizproctoring'),
        ]);
        $helpicons = array_merge($helpicons, [
            new \help_icon('grades', 'quizaccess_quizproctoring'),
            new \help_icon('proctoringevidence', 'quizaccess_quizproctoring'),
        ]);
        if ($showliveproctor) {
            $columns[] = 'alertcount';
            $headers[] = get_string('alerts', 'quizaccess_quizproctoring');
            $helpicons[] = new \help_icon('alerts', 'quizaccess_quizproctoring');
            $columns[] = 'issubmitbyteacher';
            $headers[] = get_string('teachersubmitted', 'quizaccess_quizproctoring');
            $helpicons[] = new \help_icon('teachersubmitted', 'quizaccess_quizproctoring');
        }
        $columns = array_merge($columns, [
            'isautosubmit',
            'report',
            'deleteimages',
        ]);
        $headers = array_merge($headers, [
            get_string('isautosubmit', 'quizaccess_quizproctoring'),
            get_string('generatereport', 'quizaccess_quizproctoring'),
            get_string('delete', 'quizaccess_quizproctoring'),
        ]);
        $helpicons = array_merge($helpicons, [
            new \help_icon('isautosubmit', 'quizaccess_quizproctoring'),
            new \help_icon('generatereport', 'quizaccess_quizproctoring'),
            new \help_icon('delete', 'quizaccess_quizproctoring'),
        ]);
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_help_for_headers($helpicons);
        $this->no_sorting('report');
        $this->no_sorting('deleteimages');
        $this->sortable(true, 'attemptid', SORT_DESC);
        $this->collapsible(false);
        $this->set_attribute('id', 'attemptoverviewtable');
        $this->set_attribute('class', 'attempt-overview-table generaltable');
        $this->column_class('fullname', 'attempt-overview-namecell');

        [$fields, $from, $where, $params] = $this->build_sql($quizid, $scoreband);
        $this->set_sql($fields, $from, $where, $params);
    }

    /**
     * Open the report on the newest attempt.
     *
     * A column heading sends tsort and keeps that order. A plain page load does not,
     * so the saved sort is replaced with attempt id, highest first.
     */
    protected function initialise_table_preferences(): void {
        $tsort = optional_param('tsort', '', PARAM_ALPHANUMEXT);
        if ($tsort === '' || $tsort === 'attempt') {
            $this->sortdata = ['attemptid' => SORT_DESC];
        }
        parent::initialise_table_preferences();
        $sortby = $this->prefs['sortby'] ?? [];
        if ($sortby && $this->baseurl instanceof \moodle_url) {
            $column = (string) key($sortby);
            $this->baseurl->param('tsort', $column);
            $this->baseurl->param('tdir', $sortby[$column]);
        }
    }

    /**
     * SQL for one page of attempts.
     *
     * The user table is not aliased so the core initials bar can filter on firstname and lastname.
     *
     * @param int $quizid Quiz id
     * @param string $scoreband Proctoring risk level: high, medium or low
     * @return array
     */
    protected function build_sql(int $quizid, string $scoreband = ''): array {
        $screenin = quizaccess_quizproctoring_screen_evidence_sql('ovscr');
        $warnings = quizaccess_quizproctoring_warning_image_sql('ovwarn');
        $params = [
            'quizid' => $quizid,
            'quizidpick' => $quizid,
            'status' => 'M',
            'quizidimg' => $quizid,
            'quizidau' => $quizid,
            'quizidalert' => $quizid,
        ];
        $params += $screenin['params'];
        $params += $warnings['params'];

        $groupsql = quizaccess_quizproctoring_report_group_sql(
            '{user}.id',
            $this->groupaccess,
            'ovgrp'
        );
        $params += $groupsql['params'];

        $fields = "qa.id AS attemptid, qa.attempt, qa.userid, qa.sumgrades, qa.timestart, qa.timefinish,
                   {user}.firstname, {user}.lastname, {user}.firstnamephonetic, {user}.lastnamephonetic,
                   {user}.middlename, {user}.alternatename, {user}.username, {user}.email,
                   qmp.isautosubmit, qmp.issubmitbyteacher, qmp.deviceinfo,
                   qmp.timecreated AS lastattempt,
                   sc.score, sc.band,
                   COALESCE(alc.alertcount, 0) AS alertcount,
                   COALESCE(img.images, 0) AS images,
                   COALESCE(img.screens, 0) AS screens,
                   COALESCE(au.audios, 0) AS audios,
                   COALESCE(img.images, 0) AS imagecount";

        $from = "{quiz_attempts} qa
            JOIN {user} ON {user}.id = qa.userid
            JOIN (
                SELECT attemptid, MAX(id) AS id
                  FROM {quizaccess_quizproctoring_ma}
                 WHERE quizid = :quizidpick AND deleted = 0 AND image_status = :status
              GROUP BY attemptid
            ) qpick ON qpick.attemptid = qa.id
            JOIN {quizaccess_quizproctoring_ma} qmp ON qmp.id = qpick.id
            {$groupsql['join']}
            LEFT JOIN {quizaccess_quizproctoring_sc} sc ON sc.attemptid = qa.id
            LEFT JOIN (
                SELECT attemptid,
                       SUM(CASE WHEN {$warnings['sql']} THEN 1 ELSE 0 END) AS images,
                       SUM(CASE WHEN userimg IS NOT NULL AND userimg <> '' AND {$screenin['sql_is']}
                            THEN 1 ELSE 0 END) AS screens
                  FROM {quizaccess_quizproctoring_da}
                 WHERE quizid = :quizidimg AND deleted = 0
              GROUP BY attemptid
            ) img ON img.attemptid = qa.id
            LEFT JOIN (
                SELECT attemptid, COUNT(1) AS audios
                  FROM {quizaccess_quizproctoring_au}
                 WHERE quizid = :quizidau AND deleted = 0
              GROUP BY attemptid
            ) au ON au.attemptid = qa.id
            LEFT JOIN (
                SELECT attemptid, COUNT(1) AS alertcount
                  FROM {quizaccess_quizproctoring_al}
                 WHERE quizid = :quizidalert
                   AND alertmessage IS NOT NULL AND alertmessage <> ''
              GROUP BY attemptid
            ) alc ON alc.attemptid = qa.id";

        $where = 'qa.quiz = :quizid' . $groupsql['where'];
        $riskbands = [
            'high' => 'serious',
            'medium' => 'review',
            'low' => 'clean',
            'clean' => 'full',
        ];
        if (isset($riskbands[$scoreband])) {
            // Use the score, not the stored band. A 55 saved while high risk
            // was under 60 would otherwise stay in the high-risk list.
            $where .= ' AND sc.score IS NOT NULL AND '
                . quizaccess_quizproctoring_score_level_sql('sc.score', $riskbands[$scoreband], 'risk');
            $params += quizaccess_quizproctoring_score_level_params($riskbands[$scoreband], 'risk');
        }

        return [$fields, $from, $where, $params];
    }

    /**
     * Load the proctor alerts for the attempts on this page.
     *
     * @param int $pagesize Page size
     * @param bool $useinitialsbar Initials bar
     */
    public function query_db($pagesize, $useinitialsbar = true) {
        global $DB;

        parent::query_db($pagesize, $useinitialsbar);
        $this->alertsbyattempt = [];
        $this->devicebyuserid = [];
        if (empty($this->rawdata)) {
            return;
        }

        $attemptids = [];
        $needdevice = [];
        foreach ($this->rawdata as $row) {
            $attemptids[] = (int) $row->attemptid;
            if (trim((string) ($row->deviceinfo ?? '')) === '') {
                $needdevice[(int) $row->userid] = (int) $row->userid;
            }
        }
        if ($needdevice) {
            [$uinsql, $uparams] = $DB->get_in_or_equal(array_values($needdevice), SQL_PARAMS_NAMED, 'duid');
            $uparams['quizid'] = $this->quizid;
            // Latest non-empty device string per student on this quiz (same as old report).
            $devices = $DB->get_records_sql(
                "SELECT userid, deviceinfo
                   FROM {quizaccess_quizproctoring_ma}
                  WHERE quizid = :quizid
                    AND deleted = 0
                    AND userid $uinsql
                    AND deviceinfo IS NOT NULL
                    AND deviceinfo <> ''
               ORDER BY timemodified DESC",
                $uparams
            );
            foreach ($devices as $device) {
                $userid = (int) $device->userid;
                if (!isset($this->devicebyuserid[$userid])) {
                    $this->devicebyuserid[$userid] = trim((string) $device->deviceinfo);
                }
            }
        }

        [$insql, $params] = $DB->get_in_or_equal($attemptids, SQL_PARAMS_NAMED);
        $params['quizid'] = $this->quizid;
        $alerts = $DB->get_records_sql(
            "SELECT id, attemptid, alertmessage, teacherid, timecreated
               FROM {quizaccess_quizproctoring_al}
              WHERE quizid = :quizid AND attemptid $insql
                AND alertmessage IS NOT NULL AND alertmessage <> ''
           ORDER BY timecreated ASC",
            $params
        );

        $teacherids = [];
        foreach ($alerts as $alert) {
            if (!empty($alert->teacherid)) {
                $teacherids[(int) $alert->teacherid] = (int) $alert->teacherid;
            }
        }
        $teachers = [];
        if ($teacherids) {
            [$tinsql, $tparams] = $DB->get_in_or_equal(array_values($teacherids), SQL_PARAMS_NAMED, 'tid');
            $teacherrecords = $DB->get_records_sql(
                "SELECT id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename
                   FROM {user}
                  WHERE id $tinsql",
                $tparams
            );
            foreach ($teacherrecords as $teacher) {
                $teachers[$teacher->id] = fullname($teacher);
            }
        }

        foreach ($alerts as $alert) {
            $this->alertsbyattempt[$alert->attemptid][] = [
                'message' => $alert->alertmessage,
                'time' => userdate($alert->timecreated, get_string('strftimerecent', 'langconfig')),
                'timestamp' => (int) $alert->timecreated,
                'teacher' => $teachers[$alert->teacherid] ?? '',
            ];
        }
    }

    /**
     * Render a coloured status pill.
     *
     * @param string $text Visible label
     * @param string $tone blue, green, amber, red or muted
     * @return string
     */
    protected function pill(string $text, string $tone): string {
        $tone = in_array($tone, ['blue', 'green', 'amber', 'red', 'muted'], true) ? $tone : 'muted';
        return \html_writer::span($text, 'attempt-overview-pill attempt-overview-pill-' . $tone);
    }

    /**
     * Attempt id link plus device icon (opens device info), same as the old report.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_attemptid($row) {
        $link = \html_writer::link('#', (int) $row->attemptid, [
            'class' => 'attempt-overview-attempt',
            'data-cmid' => $this->cmid,
            'data-attemptid' => (int) $row->attemptid,
        ]);

        $deviceinfo = trim((string) ($row->deviceinfo ?? ''));
        if ($deviceinfo === '') {
            $deviceinfo = $this->devicebyuserid[(int) $row->userid] ?? '';
        }
        if ($deviceinfo === '') {
            return $link;
        }

        $deviceiconclass = quizaccess_quizproctoring_device_icon_class($deviceinfo);
        $devicetitle = get_string('deviceinfo', 'quizaccess_quizproctoring') . ': ' . $deviceinfo;
        $deviceicon = \html_writer::tag('i', '', [
            'class' => 'icon fa ' . $deviceiconclass . ' device-info-icon attempt-overview-deviceicon',
            'title' => $devicetitle,
            'aria-label' => $devicetitle,
            'data-deviceinfo' => $deviceinfo,
            'role' => 'img',
        ]);

        return \html_writer::span($link . ' ' . $deviceicon, 'attempt-overview-attemptcell');
    }

    /**
     * Student name linked to their course profile.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_fullname($row) {
        $profileurl = new \moodle_url('/user/view.php', [
            'id' => $row->userid,
            'course' => $this->courseid,
        ]);
        return \html_writer::link($profileurl, fullname($row), ['class' => 'attempt-overview-name']);
    }

    /**
     * Attempt date/time, same format as the legacy proctoring report.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_lastattempt($row) {
        if (empty($row->lastattempt)) {
            return '-';
        }
        return userdate($row->lastattempt, get_string('strftimerecent', 'langconfig'));
    }

    /**
     * Proctoring score and risk band for the attempt.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_score($row) {
        if ($row->score === null || $row->band === null) {
            $score = \html_writer::span(
                get_string('scorenotyet', 'quizaccess_quizproctoring'),
                'attempt-overview-unscored'
            );
        } else {
            $tones = [
                'full' => 'blue',
                'clean' => 'green',
                'review' => 'amber',
                'serious' => 'red',
            ];
            $level = quizaccess_quizproctoring_score_level((int) $row->score);
            $score = $this->pill((int) $row->score . '%', $tones[$level] ?? 'muted');
        }
        $journey = get_string('journeyopen', 'quizaccess_quizproctoring');
        return \html_writer::tag('button', $score, [
            'type' => 'button',
            'class' => 'attempt-overview-journey',
            'data-cmid' => $this->cmid,
            'data-attemptid' => (int) $row->attemptid,
            'title' => $journey,
            'aria-label' => $journey,
        ]);
    }

    /**
     * Quiz grade for a finished attempt.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_sumgrades($row) {
        return $this->export_grade($row);
    }

    /**
     * Plain quiz grade, matching the review attempts list.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function export_grade(\stdClass $row): string {
        if ($row->sumgrades === null || empty($row->timefinish)) {
            return '-';
        }
        $rawgrade = (float) $row->sumgrades;
        $maxsumgrades = (float) ($this->quiz->sumgrades ?? 0);
        $maxgrade = (float) ($this->quiz->grade ?? 0);
        $scaledgrade = $maxsumgrades > 0 ? $rawgrade * $maxgrade / $maxsumgrades : 0;
        $formattedgrade = quiz_format_grade($this->quiz, $scaledgrade);
        $formattedmaxgrade = quiz_format_grade($this->quiz, $maxgrade);
        if ($maxgrade <= 0) {
            return $formattedgrade;
        }
        if (abs($maxgrade - 100) < 0.01) {
            $percentage = format_float($scaledgrade, $this->quiz->decimalpoints, true, true);
            return $formattedgrade . ' / ' . $formattedmaxgrade . ' (' . $percentage . '%)';
        }
        return $formattedgrade . ' / ' . $formattedmaxgrade;
    }

    /**
     * Capture count that opens the attempt image gallery.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_imagecount($row) {
        $startdate = $row->timestart
            ? userdate($row->timestart, get_string('strftimerecent', 'langconfig'))
            : '';
        $attrs = [
            'data-attemptid' => (int) $row->attemptid,
            'data-cmid' => $this->cmid,
            'data-quizid' => $this->quizid,
            'data-userid' => (int) $row->userid,
            'data-startdate' => $startdate,
        ];
        $imageattrs = $attrs + [
            'class' => 'attempt-overview-chip proctoringimage',
            'data-evidencetype' => 'webcam',
        ];
        $evidence = \html_writer::link(
            '#',
            get_string('evidenceimages', 'quizaccess_quizproctoring', (int) $row->images),
            $imageattrs
        );
        if ($this->showscreencaptures) {
            $screenattrs = $attrs + [
                'class' => 'attempt-overview-chip proctoringimage',
                'data-evidencetype' => 'screen',
            ];
            $evidence .= \html_writer::link(
                '#',
                get_string('evidencescreens', 'quizaccess_quizproctoring', (int) $row->screens),
                $screenattrs
            );
        }
        if ($this->showaudio) {
            if ((int) $row->audios > 0) {
                $evidence .= \html_writer::link(
                    '#',
                    get_string('evidenceaudio', 'quizaccess_quizproctoring', (int) $row->audios),
                    $attrs + ['class' => 'attempt-overview-chip proctoringaudio']
                );
            } else {
                $evidence .= \html_writer::span(
                    get_string('evidenceaudio', 'quizaccess_quizproctoring', 0),
                    'attempt-overview-chip attempt-overview-chip-static'
                );
            }
        }
        return \html_writer::div($evidence, 'attempt-overview-evidence');
    }

    /**
     * Bell and count, the same control used on the review attempts list.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_alertcount($row) {
        $alerts = $this->alertsbyattempt[$row->attemptid] ?? [];
        if (!$alerts) {
            return '-';
        }
        $alertcount = count($alerts);
        $warningtext = $alertcount == 1
            ? trim(get_string('warning', 'quizaccess_quizproctoring'))
            : trim(get_string('warnings', 'quizaccess_quizproctoring'));
        $json = htmlspecialchars(json_encode($alerts), ENT_QUOTES, 'UTF-8');
        return '<span class="alert-icon-wrapper" style="position: relative; display: inline-block; vertical-align: middle;">' .
            '<i class="icon fa fa-bell alert-icon" ' .
                'style="color: #dc3545; font-size: 1.2em; cursor: pointer; vertical-align: middle; transition: color 0.2s;" ' .
                'data-alerts="' . $json . '" ' .
                'data-attemptid="' . (int) $row->attemptid . '" ' .
                'title="' . s($alertcount . ' ' . $warningtext) . '">' .
            '</i>' .
            '<span class="alert-badge-count" ' .
                  'style="position: absolute; top: -5px; right: -8px; background-color: #dc3545; ' .
                         'color: white; border-radius: 50%; width: 18px; height: 18px; ' .
                         'font-size: 10px; font-weight: bold; display: flex; align-items: center; ' .
                         'justify-content: center; line-height: 1;">' .
                $alertcount .
            '</span>' .
        '</span>';
    }

    /**
     * Whether a teacher ended this attempt.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_issubmitbyteacher($row) {
        if (!empty($row->issubmitbyteacher)) {
            return $this->pill(get_string('yes', 'quizaccess_quizproctoring'), 'red');
        }
        return $this->pill(get_string('no', 'quizaccess_quizproctoring'), 'green');
    }

    /**
     * Whether the attempt was auto-submitted for a warning threshold.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_isautosubmit($row) {
        if (!empty($row->isautosubmit)) {
            return $this->pill(get_string('yes', 'quizaccess_quizproctoring'), 'red');
        }
        return $this->pill(get_string('no', 'quizaccess_quizproctoring'), 'green');
    }

    /**
     * Download link for the student PDF report.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_report($row) {
        global $OUTPUT;
        $label = get_string('generatereport', 'quizaccess_quizproctoring');
        $url = new \moodle_url('/mod/quiz/accessrule/quizproctoring/userreport.php', [
            'attemptid' => $row->attemptid,
            'quizid' => $this->quizid,
            'userid' => $row->userid,
            'username' => $row->username,
        ]);
        return $OUTPUT->action_icon(
            $url,
            new \pix_icon('t/download', $label, 'moodle', ['class' => 'attempt-overview-icon-download']),
            null,
            ['target' => '_blank', 'class' => 'attempt-overview-icon']
        );
    }

    /**
     * Delete-images action for this attempt.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function col_deleteimages($row) {
        return $this->delete_icon($row, 'deleteimages', 'delete');
    }

    /**
     * Rows for the CSV and PDF export, in attempt order.
     *
     * @return array
     */
    public function get_export_records(): array {
        global $DB;
        $sql = "SELECT {$this->sql->fields}
                  FROM {$this->sql->from}
                 WHERE {$this->sql->where}
              ORDER BY qa.attempt DESC";
        return $DB->get_records_sql($sql, $this->sql->params);
    }

    /**
     * Plain proctor score for an export cell.
     *
     * @param \stdClass $row Attempt row
     * @return string
     */
    public function export_score(\stdClass $row): string {
        if ($row->score === null || $row->band === null) {
            return get_string('scorenotyet', 'quizaccess_quizproctoring');
        }
        return (int) $row->score . '%';
    }

    /**
     * Trash icon that posts a delete action for the attempt.
     *
     * @param \stdClass $row Attempt row
     * @param string $param Delete parameter name
     * @param string $labelkey Icon label string
     * @return string
     */
    protected function delete_icon(\stdClass $row, string $param, string $labelkey): string {
        global $OUTPUT;
        $label = get_string($labelkey, 'quizaccess_quizproctoring');
        $url = new \moodle_url($this->baseurl, [
            $param => $row->attemptid,
            'sesskey' => sesskey(),
        ]);
        return $OUTPUT->action_icon(
            $url,
            new \pix_icon('t/delete', $label, 'moodle', ['class' => 'attempt-overview-icon-delete']),
            null,
            [
                'class' => 'attempt-overview-icon attempt-delete-images',
                'data-attempt' => $row->attempt,
                'data-name' => fullname($row),
            ]
        );
    }
}
