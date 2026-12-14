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
 * Privacy Subsystem implementation for quizaccess_quizproctoring.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Privacy provider for stored proctoring evidence.
 *
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Tables that hold a row per user.
     *
     * @return string[]
     */
    private static function user_tables(): array {
        return [
            'quizaccess_quizproctoring_da',
            'quizaccess_quizproctoring_ma',
            'quizaccess_quizproctoring_au',
            'quizaccess_quizproctoring_al',
            'quizaccess_quizproctoring_fi',
            'quizaccess_quizproctoring_sc',
            'quizaccess_quizproctoring_tb',
        ];
    }

    /**
     * Describe the personal data this plugin stores.
     *
     * @param collection $collection Metadata collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('quizaccess_quizproctoring_da', [
            'userid' => 'privacy:metadata:quizaccess_quizproctoring_da:userid',
            'quizid' => 'privacy:metadata:quizaccess_quizproctoring_da:quizid',
            'attemptid' => 'privacy:metadata:quizaccess_quizproctoring_da:attemptid',
            'userimg' => 'privacy:metadata:quizaccess_quizproctoring_da:userimg',
            'status' => 'privacy:metadata:quizaccess_quizproctoring_da:status',
            'teacherapproved' => 'privacy:metadata:quizaccess_quizproctoring_da:teacherapproved',
            'teacherapprovedby' => 'privacy:metadata:quizaccess_quizproctoring_da:teacherapprovedby',
            'response' => 'privacy:metadata:quizaccess_quizproctoring_da:response',
            'timecreated' => 'privacy:metadata:quizaccess_quizproctoring_da:timecreated',
        ], 'privacy:metadata:quizaccess_quizproctoring_da');

        $collection->add_database_table('quizaccess_quizproctoring_ma', [
            'userid' => 'privacy:metadata:quizaccess_quizproctoring_ma:userid',
            'quizid' => 'privacy:metadata:quizaccess_quizproctoring_ma:quizid',
            'attemptid' => 'privacy:metadata:quizaccess_quizproctoring_ma:attemptid',
            'userimg' => 'privacy:metadata:quizaccess_quizproctoring_ma:userimg',
            'deviceinfo' => 'privacy:metadata:quizaccess_quizproctoring_ma:deviceinfo',
            'response' => 'privacy:metadata:quizaccess_quizproctoring_ma:response',
            'uploadtoken' => 'privacy:metadata:quizaccess_quizproctoring_ma:uploadtoken',
            'timecreated' => 'privacy:metadata:quizaccess_quizproctoring_ma:timecreated',
        ], 'privacy:metadata:quizaccess_quizproctoring_ma');

        $collection->add_database_table('quizaccess_quizproctoring_au', [
            'userid' => 'privacy:metadata:quizaccess_quizproctoring_au:userid',
            'quizid' => 'privacy:metadata:quizaccess_quizproctoring_au:quizid',
            'attemptid' => 'privacy:metadata:quizaccess_quizproctoring_au:attemptid',
            'audioname' => 'privacy:metadata:quizaccess_quizproctoring_au:audioname',
            'timecreated' => 'privacy:metadata:quizaccess_quizproctoring_au:timecreated',
        ], 'privacy:metadata:quizaccess_quizproctoring_au');

        $collection->add_database_table('quizaccess_quizproctoring_al', [
            'userid' => 'privacy:metadata:quizaccess_quizproctoring_al:userid',
            'quizid' => 'privacy:metadata:quizaccess_quizproctoring_al:quizid',
            'attemptid' => 'privacy:metadata:quizaccess_quizproctoring_al:attemptid',
            'teacherid' => 'privacy:metadata:quizaccess_quizproctoring_al:teacherid',
            'alertmessage' => 'privacy:metadata:quizaccess_quizproctoring_al:alertmessage',
            'timecreated' => 'privacy:metadata:quizaccess_quizproctoring_al:timecreated',
        ], 'privacy:metadata:quizaccess_quizproctoring_al');

        $collection->add_database_table('quizaccess_quizproctoring_fi', [
            'userid' => 'privacy:metadata:quizaccess_quizproctoring_fi:userid',
            'quizid' => 'privacy:metadata:quizaccess_quizproctoring_fi:quizid',
            'attemptid' => 'privacy:metadata:quizaccess_quizproctoring_fi:attemptid',
            'kind' => 'privacy:metadata:quizaccess_quizproctoring_fi:kind',
            'source' => 'privacy:metadata:quizaccess_quizproctoring_fi:source',
            'severity' => 'privacy:metadata:quizaccess_quizproctoring_fi:severity',
            'detail' => 'privacy:metadata:quizaccess_quizproctoring_fi:detail',
            'timestart' => 'privacy:metadata:quizaccess_quizproctoring_fi:timestart',
            'timeend' => 'privacy:metadata:quizaccess_quizproctoring_fi:timeend',
        ], 'privacy:metadata:quizaccess_quizproctoring_fi');

        $collection->add_database_table('quizaccess_quizproctoring_sc', [
            'userid' => 'privacy:metadata:quizaccess_quizproctoring_sc:userid',
            'quizid' => 'privacy:metadata:quizaccess_quizproctoring_sc:quizid',
            'attemptid' => 'privacy:metadata:quizaccess_quizproctoring_sc:attemptid',
            'score' => 'privacy:metadata:quizaccess_quizproctoring_sc:score',
            'band' => 'privacy:metadata:quizaccess_quizproctoring_sc:band',
            'summary' => 'privacy:metadata:quizaccess_quizproctoring_sc:summary',
            'timecalculated' => 'privacy:metadata:quizaccess_quizproctoring_sc:timecalculated',
        ], 'privacy:metadata:quizaccess_quizproctoring_sc');

        $collection->add_database_table('quizaccess_quizproctoring_tb', [
            'userid' => 'privacy:metadata:quizaccess_quizproctoring_tb:userid',
            'quizid' => 'privacy:metadata:quizaccess_quizproctoring_tb:quizid',
            'attemptid' => 'privacy:metadata:quizaccess_quizproctoring_tb:attemptid',
            'leftat' => 'privacy:metadata:quizaccess_quizproctoring_tb:leftat',
            'returnedat' => 'privacy:metadata:quizaccess_quizproctoring_tb:returnedat',
            'duration' => 'privacy:metadata:quizaccess_quizproctoring_tb:duration',
            'leftquestion' => 'privacy:metadata:quizaccess_quizproctoring_tb:leftquestion',
            'returnedquestion' => 'privacy:metadata:quizaccess_quizproctoring_tb:returnedquestion',
            'activityafter' => 'privacy:metadata:quizaccess_quizproctoring_tb:activityafter',
            'timecreated' => 'privacy:metadata:quizaccess_quizproctoring_tb:timecreated',
        ], 'privacy:metadata:quizaccess_quizproctoring_tb');

        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_user_preference(
            QUIZACCESS_QUIZPROCTORING_PREF_REPORTING_PAGINATION,
            'privacy:metadata:preference:reporting_pagination'
        );
        $collection->add_external_location_link('proctorlink', [
            'userid' => 'privacy:metadata:proctorlink:userid',
            'quizid' => 'privacy:metadata:proctorlink:quizid',
            'attemptid' => 'privacy:metadata:proctorlink:attemptid',
            'image' => 'privacy:metadata:proctorlink:image',
        ], 'privacy:metadata:proctorlink');

        return $collection;
    }

    /**
     * Export the reporting page size this user chose.
     *
     * @param int $userid User id
     * @return void
     */
    public static function export_user_preferences(int $userid) {
        $value = get_user_preferences(QUIZACCESS_QUIZPROCTORING_PREF_REPORTING_PAGINATION, null, $userid);
        if ($value === null) {
            return;
        }
        writer::export_user_preference(
            'quizaccess_quizproctoring',
            QUIZACCESS_QUIZPROCTORING_PREF_REPORTING_PAGINATION,
            (string) $value,
            get_string('privacy:metadata:preference:reporting_pagination', 'quizaccess_quizproctoring')
        );
    }

    /**
     * Quiz module contexts that hold data for this user.
     *
     * @param int $userid User id
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {%s} t ON t.quizid = cm.instance
                 WHERE t.%s = :userid";
        $params = [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'quiz',
            'userid' => $userid,
        ];
        foreach (self::user_tables() as $table) {
            $contextlist->add_from_sql(sprintf($sql, $table, 'userid'), $params);
        }
        $contextlist->add_from_sql(sprintf($sql, 'quizaccess_quizproctoring_al', 'teacherid'), $params);
        return $contextlist;
    }

    /**
     * Users who have proctoring data in this quiz.
     *
     * @param userlist $userlist User list for the context
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        $quizid = self::quizid_from_context($userlist->get_context());
        if (!$quizid) {
            return;
        }
        $params = ['quizid' => $quizid];
        foreach (self::user_tables() as $table) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}} WHERE quizid = :quizid", $params);
        }
        $userlist->add_from_sql(
            'userid',
            "SELECT teacherid AS userid
               FROM {quizaccess_quizproctoring_al}
              WHERE quizid = :quizid AND teacherid IS NOT NULL AND teacherid <> 0",
            $params
        );
    }

    /**
     * Export proctoring data for the approved quiz contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        $user = $contextlist->get_user();
        foreach ($contextlist as $context) {
            $quizid = self::quizid_from_context($context);
            if (!$quizid) {
                continue;
            }
            self::export_images($context, $quizid, (int) $user->id, 'quizaccess_quizproctoring_da', 'privacy:export:captures');
            self::export_images($context, $quizid, (int) $user->id, 'quizaccess_quizproctoring_ma', 'privacy:export:identity');
            self::export_audio($context, $quizid, (int) $user->id);
            self::export_alerts($context, $quizid, (int) $user->id);
            self::export_findings($context, $quizid, (int) $user->id);
            self::export_scores($context, $quizid, (int) $user->id);
            self::export_tab_sessions($context, $quizid, (int) $user->id);
        }
    }

    /**
     * Delete every proctoring row and file in this quiz.
     *
     * @param \context $context Quiz module context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $quizid = self::quizid_from_context($context);
        if (!$quizid) {
            return;
        }
        self::delete_image_records($quizid, []);
        $audios = $DB->get_records('quizaccess_quizproctoring_au', ['quizid' => $quizid]);
        foreach ($audios as $record) {
            quizaccess_quizproctoring_delete_audio_file($record);
        }
        foreach (self::user_tables() as $table) {
            $DB->delete_records($table, ['quizid' => $quizid]);
        }
        get_file_storage()->delete_area_files($context->id, 'quizaccess_quizproctoring');
    }

    /**
     * Delete one user's proctoring data in the approved quizzes.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist as $context) {
            self::delete_users_in_quiz($context, [$userid]);
        }
    }

    /**
     * Delete the listed users' proctoring data in one quiz.
     *
     * @param approved_userlist $userlist Approved users
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users_in_quiz($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Quiz id for a module context, or 0 when this context is not a quiz.
     *
     * @param \context $context Context
     * @return int
     */
    private static function quizid_from_context(\context $context): int {
        if ($context->contextlevel != CONTEXT_MODULE) {
            return 0;
        }
        $cm = get_coursemodule_from_id('quiz', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }

    /**
     * Path segments for one attempt's export folder.
     *
     * @param int $attemptid Attempt id
     * @param string $leafstring Leaf folder string identifier
     * @return string[]
     */
    private static function attempt_path(int $attemptid, string $leafstring): array {
        return [
            get_string('privacy:export:attempt', 'quizaccess_quizproctoring', $attemptid),
            get_string($leafstring, 'quizaccess_quizproctoring'),
        ];
    }

    /**
     * Export webcam, screen, or identity rows and the files they name.
     *
     * @param \context $context Quiz module context
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @param string $table Image table
     * @param string $leafstring Export folder string identifier
     * @return void
     */
    private static function export_images(\context $context, int $quizid, int $userid, string $table, string $leafstring) {
        global $DB;
        $records = $DB->get_records($table, ['quizid' => $quizid, 'userid' => $userid], 'id ASC');
        $exportwriter = writer::with_context($context);
        foreach ($records as $record) {
            $path = array_merge(
                self::attempt_path((int) $record->attemptid, $leafstring),
                [(string) $record->id]
            );
            $exportwriter->export_data($path, (object) [
                'attemptid' => (int) $record->attemptid,
                'imagestatus' => $record->image_status,
                'status' => $record->status,
                'deviceinfo' => $record->deviceinfo ?? '',
                'response' => $record->response,
                'timecreated' => transform::datetime((int) $record->timecreated),
            ]);
            $file = quizaccess_quizproctoring_get_image_file($record, $table);
            if ($file) {
                $exportwriter->export_file($path, $file);
            } else {
                $content = quizaccess_quizproctoring_get_image_content($record, $table);
                if ($content !== null && quizaccess_quizproctoring_image_is_stored($record)) {
                    $exportwriter->export_custom_file($path, $record->userimg, $content);
                }
            }
            if ($table === 'quizaccess_quizproctoring_ma') {
                $exportwriter->export_area_files($path, 'quizaccess_quizproctoring', 'identity', (int) $record->id);
            }
        }
    }

    /**
     * Export audio recordings for one user in one quiz.
     *
     * @param \context $context Quiz module context
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return void
     */
    private static function export_audio(\context $context, int $quizid, int $userid) {
        global $DB;
        $records = $DB->get_records('quizaccess_quizproctoring_au', [
            'quizid' => $quizid,
            'userid' => $userid,
        ], 'id ASC');
        $exportwriter = writer::with_context($context);
        foreach ($records as $record) {
            $path = array_merge(
                self::attempt_path((int) $record->attemptid, 'privacy:export:audio'),
                [(string) $record->id]
            );
            $exportwriter->export_data($path, (object) [
                'attemptid' => (int) $record->attemptid,
                'audioname' => $record->audioname,
                'timecreated' => transform::datetime((int) $record->timecreated),
            ]);
            $storedfile = quizaccess_quizproctoring_get_audio_file($record);
            if ($storedfile) {
                $exportwriter->export_file($path, $storedfile);
            } else {
                $bytes = quizaccess_quizproctoring_get_audio_content($record);
                if ($bytes !== null && $bytes !== '') {
                    $exportwriter->export_custom_file($path, $record->audioname, $bytes);
                }
            }
        }
    }

    /**
     * Export alerts about this user, and alerts this user sent about someone else.
     *
     * @param \context $context Quiz module context
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return void
     */
    private static function export_alerts(\context $context, int $quizid, int $userid) {
        global $DB;
        $exportwriter = writer::with_context($context);
        $own = $DB->get_records('quizaccess_quizproctoring_al', [
            'quizid' => $quizid,
            'userid' => $userid,
        ], 'id ASC');
        foreach ($own as $record) {
            $path = array_merge(
                self::attempt_path((int) $record->attemptid, 'privacy:export:alerts'),
                [(string) $record->id]
            );
            $exportwriter->export_data($path, self::alert_data($record));
        }
        $sent = $DB->get_records_select(
            'quizaccess_quizproctoring_al',
            'quizid = :quizid AND teacherid = :teacherid AND userid <> :userid',
            ['quizid' => $quizid, 'teacherid' => $userid, 'userid' => $userid],
            'id ASC'
        );
        foreach ($sent as $record) {
            $path = [
                get_string('privacy:export:alertssent', 'quizaccess_quizproctoring'),
                (string) $record->id,
            ];
            $exportwriter->export_data($path, self::alert_data($record));
        }
    }

    /**
     * Exportable fields of one alert.
     *
     * @param \stdClass $record Alert row
     * @return \stdClass
     */
    private static function alert_data(\stdClass $record): \stdClass {
        return (object) [
            'attemptid' => (int) $record->attemptid,
            'teacherid' => (int) $record->teacherid,
            'alertmessage' => $record->alertmessage,
            'timecreated' => transform::datetime((int) $record->timecreated),
        ];
    }

    /**
     * Export behavioural findings for one user in one quiz.
     *
     * @param \context $context Quiz module context
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return void
     */
    private static function export_findings(\context $context, int $quizid, int $userid) {
        global $DB;
        $records = $DB->get_records('quizaccess_quizproctoring_fi', [
            'quizid' => $quizid,
            'userid' => $userid,
        ], 'id ASC');
        $exportwriter = writer::with_context($context);
        foreach ($records as $record) {
            $path = array_merge(
                self::attempt_path((int) $record->attemptid, 'privacy:export:findings'),
                [(string) $record->id]
            );
            $exportwriter->export_data($path, (object) [
                'attemptid' => (int) $record->attemptid,
                'kind' => $record->kind,
                'source' => $record->source,
                'severity' => (int) $record->severity,
                'occurrences' => (int) $record->occurrences,
                'detail' => $record->detail,
                'timestart' => transform::datetime((int) $record->timestart),
                'timeend' => empty($record->timeend) ? '' : transform::datetime((int) $record->timeend),
            ]);
        }
    }

    /**
     * Export proctoring scores for one user in one quiz.
     *
     * @param \context $context Quiz module context
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return void
     */
    private static function export_scores(\context $context, int $quizid, int $userid) {
        global $DB;
        $records = $DB->get_records('quizaccess_quizproctoring_sc', [
            'quizid' => $quizid,
            'userid' => $userid,
        ], 'id ASC');
        $exportwriter = writer::with_context($context);
        foreach ($records as $record) {
            $path = array_merge(
                self::attempt_path((int) $record->attemptid, 'privacy:export:score'),
                [(string) $record->id]
            );
            $exportwriter->export_data($path, (object) [
                'attemptid' => (int) $record->attemptid,
                'score' => (int) $record->score,
                'band' => $record->band,
                'basis' => $record->basis,
                'coverage' => (int) $record->coverage,
                'findings' => (int) $record->findings,
                'summary' => $record->summary,
                'timecalculated' => transform::datetime((int) $record->timecalculated),
            ]);
        }
    }

    /**
     * Export tab leave/return sessions for one user in one quiz.
     *
     * @param \context $context Quiz module context
     * @param int $quizid Quiz id
     * @param int $userid User id
     * @return void
     */
    private static function export_tab_sessions(\context $context, int $quizid, int $userid) {
        global $DB;
        if (!$DB->get_manager()->table_exists('quizaccess_quizproctoring_tb')) {
            return;
        }
        $records = $DB->get_records('quizaccess_quizproctoring_tb', [
            'quizid' => $quizid,
            'userid' => $userid,
        ], 'id ASC');
        $exportwriter = writer::with_context($context);
        foreach ($records as $record) {
            $path = array_merge(
                self::attempt_path((int) $record->attemptid, 'privacy:export:tabsessions'),
                [(string) $record->id]
            );
            $exportwriter->export_data($path, (object) [
                'attemptid' => (int) $record->attemptid,
                'leftat' => transform::datetime((int) $record->leftat),
                'returnedat' => empty($record->returnedat) ? '' : transform::datetime((int) $record->returnedat),
                'duration' => (int) $record->duration,
                'leftquestion' => $record->leftquestion ?? '',
                'returnedquestion' => $record->returnedquestion ?? '',
                'activityafter' => $record->activityafter ?? '',
                'timecreated' => transform::datetime((int) $record->timecreated),
            ]);
        }
    }

    /**
     * Delete the listed users in one quiz. An empty list deletes nobody.
     *
     * Alerts a listed user sent about someone else keep the message and lose the teacher id.
     *
     * @param \context $context Quiz module context
     * @param int[] $userids User ids
     * @return void
     */
    private static function delete_users_in_quiz(\context $context, array $userids) {
        global $DB;
        $quizid = self::quizid_from_context($context);
        $userids = array_values(array_filter(array_map('intval', $userids)));
        if (!$quizid || !$userids) {
            return;
        }
        self::delete_image_records($quizid, $userids);
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
        $params = ['quizid' => $quizid] + $inparams;

        $audios = $DB->get_records_select(
            'quizaccess_quizproctoring_au',
            "quizid = :quizid AND userid $insql",
            $params
        );
        foreach ($audios as $record) {
            quizaccess_quizproctoring_delete_audio_file($record);
        }
        foreach (self::user_tables() as $table) {
            $DB->delete_records_select($table, "quizid = :quizid AND userid $insql", $params);
        }
        $DB->set_field_select(
            'quizaccess_quizproctoring_al',
            'teacherid',
            0,
            "quizid = :quizid AND teacherid $insql",
            $params
        );
    }

    /**
     * Delete image bytes for a quiz, optionally limited to the given users.
     *
     * @param int $quizid Quiz id
     * @param int[] $userids Empty means every user in the quiz
     * @return void
     */
    private static function delete_image_records(int $quizid, array $userids) {
        global $DB;
        $tables = [
            'quizaccess_quizproctoring_da',
            'quizaccess_quizproctoring_ma',
        ];
        foreach ($tables as $table) {
            if ($userids) {
                [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'img');
                $records = $DB->get_records_select(
                    $table,
                    "quizid = :quizid AND userid $insql",
                    ['quizid' => $quizid] + $inparams
                );
            } else {
                $records = $DB->get_records($table, ['quizid' => $quizid]);
            }
            foreach ($records as $record) {
                quizaccess_quizproctoring_delete_record_files($record, $table);
            }
        }
    }
}
