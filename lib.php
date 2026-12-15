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
 * library functions for quizaccess_quizproctoring plugin.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Needed when this file is required from a namespaced test (PHPUnit).
global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->libdir . '/filelib.php');
use quizaccess_quizproctoring\quiz_attempt;

/**
 * Raised when the warning threshold finishes the attempt.
 *
 * Carries the review redirect so AJAX callers can return it instead of letting
 * a generic warning handler swallow the auto-submit.
 */
class quizproctoring_autosubmit_exception extends moodle_exception {
    /** @var array */
    public $redirectpayload;

    /**
     * Attach the redirect payload for AJAX auto-submit callers.
     *
     * @param array $payload Redirect payload for the attempt page
     */
    public function __construct(array $payload) {
        $this->redirectpayload = $payload;
        parent::__construct('autosubmit', 'quizaccess_quizproctoring');
    }
}

define('QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED', 'nofacedetected');
define('QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED', 'nocameradetected');
define('QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED', 'nocameradisabled');
define('QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED', 'nomicrophonedisabled');
define('QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED', 'multifacesdetected');
define('QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED', 'facesnotmatched');
define('QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED', 'eyesnotopened');
define('QUIZACCESS_QUIZPROCTORING_FACEMATCHTHRESHOLD', 70);
define('QUIZACCESS_QUIZPROCTORING_FACEMATCHTHRESHOLDT', 55);
define('QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED', 'facemaskdetected');
define('QUIZACCESS_QUIZPROCTORING_FACEMASKTHRESHOLD', 80);
define('QUIZACCESS_QUIZPROCTORING_COMPLETION_PASSED', 'completionpassed');
define('QUIZACCESS_QUIZPROCTORING_COMPLETION_FAILED', 'completionfailed');
define('QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED', 'minimizedetected');
// Another window was used beside the quiz: focus moved away while the quiz
// ...stayed on screen, which no tab-switch event reports because the page is never
// ...hidden.
define('QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED', 'splitscreendetected');
define('QUIZACCESS_QUIZPROCTORING_LEFTMOVEDETECTED', 'leftmovedetected');
define('QUIZACCESS_QUIZPROCTORING_RIGHTMOVEDETECTED', 'rightmovedetected');
define('QUIZACCESS_QUIZPROCTORING_OBJECTDETECTED', 'objectdetected');
define('QUIZACCESS_QUIZPROCTORING_SCREENSHARESTOPPED', 'screensharestopped');
define('QUIZACCESS_QUIZPROCTORING_SCREENSHARESTARTED', 'screensharestarted');
define('QUIZACCESS_QUIZPROCTORING_PAGERELOADED', 'pagereloaded');
define('QUIZACCESS_QUIZPROCTORING_AWAYSCREENSHOT', 'awayscreenshot');
// Shared-screen still taken while the quiz stayed visible but lost focus.
// Lives under Screen captures; the matching webcam row is splitscreendetected.
define('QUIZACCESS_QUIZPROCTORING_SPLITSCREENSHOT', 'splitscreenscreenshot');
// Proof that the candidate was still on the attempt page: a still of the shared
// ...screen taken at an interval while the quiz is showing. Evidence of nothing
// ...happening, which is exactly what a reviewer needs to trust the quiet stretches
// ...between alerts.
define('QUIZACCESS_QUIZPROCTORING_SCREENOK', 'screenok');
// The candidate left the quiz, but the shared screen still showed the exam page.
// Usually a second monitor, or a window that does not cover the quiz. Recorded
// ...rather than dropped: "they switched and we saw the exam page" is a finding,
// ...and a tab switch with no picture at all reads as a broken capture.
define('QUIZACCESS_QUIZPROCTORING_SCREENSAME', 'screensame');
/**
 * Statuses that describe the shared screen rather than the webcam.
 *
 * Used by the reports to pick a screen icon over the camera placeholder. The
 * three lifecycle statuses are no longer written; they stay listed so rows
 * already in the database from earlier builds still render sensibly.
 *
 * These are deliberately absent from the warning-threshold lists in
 * quizaccess_quizproctoring_storeimage(), because they are evidence rather than
 * violations. One tab switch stays worth one warning however many stills we
 * capture while the candidate is away.
 */
define('QUIZACCESS_QUIZPROCTORING_SCREEN_STATUSES', [
    QUIZACCESS_QUIZPROCTORING_SCREENSHARESTOPPED,
    QUIZACCESS_QUIZPROCTORING_SCREENSHARESTARTED,
    QUIZACCESS_QUIZPROCTORING_PAGERELOADED,
    QUIZACCESS_QUIZPROCTORING_AWAYSCREENSHOT,
    QUIZACCESS_QUIZPROCTORING_SPLITSCREENSHOT,
    QUIZACCESS_QUIZPROCTORING_SCREENOK,
    QUIZACCESS_QUIZPROCTORING_SCREENSAME,
]);
/** Screen statuses the client is still allowed to record. */
define('QUIZACCESS_QUIZPROCTORING_RECORDED_SCREEN_STATUSES', [
    QUIZACCESS_QUIZPROCTORING_AWAYSCREENSHOT,
    QUIZACCESS_QUIZPROCTORING_SPLITSCREENSHOT,
    QUIZACCESS_QUIZPROCTORING_SCREENOK,
    QUIZACCESS_QUIZPROCTORING_SCREENSAME,
]);
/** Screen stills that record normality rather than a finding. */
define('QUIZACCESS_QUIZPROCTORING_CLEAN_SCREEN_STATUSES', [
    QUIZACCESS_QUIZPROCTORING_SCREENOK,
]);
define('QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING', 'pendingprocessing');
// Captured while the attempt's session is paused. Not a warning and not an
// ...approval: an empty status is what the reports treat as a clean image.
define('QUIZACCESS_QUIZPROCTORING_NOTPROCTORED', 'notproctored');
// Sent in place of both images when a screen-sharing-only attempt starts. The
// ...validation service does no image work for it; the call exists so the attempt
// ...is logged and counted as a session.
define('QUIZACCESS_QUIZPROCTORING_SCREENSHAREONLY', 'screenshareonly');
define('QUIZACCESS_QUIZPROCTORING_REPROCESS_BATCH_SIZE', 80);
define('QUIZACCESS_QUIZPROCTORING_REPROCESS_TIME_BUDGET', 45);
define('QUIZACCESS_QUIZPROCTORING_REPROCESS_API_TIMEOUT', 10);
define('QUIZACCESS_QUIZPROCTORING_REPROCESS_MIN_REMAINING', 5);
define('QUIZACCESS_QUIZPROCTORING_REPROCESS_ATTEMPTS', 3);
define('QUIZACCESS_QUIZPROCTORING_REPROCESSFAILED', 'reprocessfailed');

/**
 * File area holding the interval and warning captures listed in
 * quizaccess_quizproctoring_da.
 */
define('QUIZACCESS_QUIZPROCTORING_FILEAREA_FRAMES', 'cameraimages');
/**
 * File area holding the identity snapshots listed in
 * quizaccess_quizproctoring_ma.
 *
 * Separate from the frame area because the two tables number their rows
 * independently: one area would put da row 41 and ma row 41 in the same
 * itemid and let one overwrite the other.
 */
define('QUIZACCESS_QUIZPROCTORING_FILEAREA_MAIN', 'mainimages');
/**
 * File area holding the audio recordings listed in quizaccess_quizproctoring_au.
 *
 * Recordings written before this area existed stay in the data directory, and
 * reading still looks there.
 */
define('QUIZACCESS_QUIZPROCTORING_FILEAREA_AUDIO', 'audio');
/**
 * Longest userimg value that names a file we stored.
 *
 * Anything longer is a remote URL written by an older build, and the reports
 * use it as the image source rather than looking for a file.
 */
define('QUIZACCESS_QUIZPROCTORING_IMAGE_NAME_MAX', 50);

/** User preference key for reporting page pagination (records per page). */
define('QUIZACCESS_QUIZPROCTORING_PREF_REPORTING_PAGINATION', 'quizaccess_quizproctoring_reporting_pagination');

/**
 * Plugin config prefix for a saved proctor-score recalculation.
 *
 * The full name is this prefix, the quiz id, and the attempt id.
 */
define('QUIZACCESS_QUIZPROCTORING_RECALCULATED_PREFIX', 'recalculated_');

/** Allowed values for reporting pagination. */
define('QUIZACCESS_QUIZPROCTORING_PAGINATION_OPTIONS', [10, 25, 50, 100]);

/**
 * SQL that separates webcam rows from shared-screen stills in quizproctoring_da.
 *
 * Screen captures are keyed by QUIZACCESS_QUIZPROCTORING_SCREEN_STATUSES. Clean
 * webcam rows often have a NULL status, so the "not screen" branch must treat
 * NULL as webcam evidence (NULL NOT IN (...) is NULL in SQL).
 *
 * @param string $paramprefix Named-parameter prefix unique within the query
 * @return array{sql_is: string, sql_not: string, params: array}
 */
function quizaccess_quizproctoring_screen_evidence_sql(string $paramprefix = 'scrst'): array {
    $placeholders = [];
    $params = [];
    foreach (QUIZACCESS_QUIZPROCTORING_SCREEN_STATUSES as $i => $status) {
        $key = $paramprefix . $i;
        $placeholders[] = ':' . $key;
        $params[$key] = $status;
    }
    $inlist = implode(', ', $placeholders);
    return [
        'sql_is' => "status IN ($inlist)",
        'sql_not' => "(status IS NULL OR status NOT IN ($inlist))",
        'params' => $params,
    ];
}

/**
 * Webcam rows that count as warning images.
 *
 * A clean interval shot, a paused capture, a frame still waiting on analysis,
 * a frame that could not be analyzed, and a screen still are not warning
 * images. Split-screen focus warnings keep their event thumbnail in the webcam
 * gallery; the shared-screen still is counted under screen captures instead.
 *
 * @param string $paramprefix Named-parameter prefix unique within the query
 * @return array{sql: string, params: array}
 */
function quizaccess_quizproctoring_warning_image_sql(string $paramprefix = 'warnimg'): array {
    $screen = quizaccess_quizproctoring_screen_evidence_sql($paramprefix . 'scr');
    $excluded = [
        QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
        QUIZACCESS_QUIZPROCTORING_NOTPROCTORED,
        QUIZACCESS_QUIZPROCTORING_REPROCESSFAILED,
    ];
    $params = $screen['params'];
    $placeholders = [];
    foreach ($excluded as $i => $status) {
        $key = $paramprefix . $i;
        $placeholders[] = ':' . $key;
        $params[$key] = $status;
    }
    $inlist = implode(', ', $placeholders);
    $empty = $paramprefix . 'empty';
    $params[$empty] = '';
    return [
        'sql' => "status <> :{$empty} AND status NOT IN ($inlist) AND {$screen['sql_not']}" .
            " AND (teacherapproved = 0 OR teacherapproved IS NULL)",
        'params' => $params,
    ];
}

/**
 * Which quiz-level report a course overall report should open.
 *
 * legacy → proctoringreport.php (old per-user report)
 * enhanced → attemptreport.php (new attempt overview)
 *
 * @param string|null $value Raw report= query value, or null to read the request
 * @return string legacy or enhanced
 */
function quizaccess_quizproctoring_report_kind(?string $value = null): string {
    if ($value === null) {
        $value = optional_param('report', '', PARAM_ALPHA);
    }
    return $value === 'legacy' ? 'legacy' : 'enhanced';
}

/**
 * Rows per page for proctoring reports.
 *
 * The site "Reporting page pagination" setting wins. A leftover personal
 * preference must not keep a report on 100 after an admin sets 10.
 *
 * @return int Records per page (10, 25, 50, or 100).
 */
function quizaccess_quizproctoring_get_reporting_pagination() {
    $allowed = QUIZACCESS_QUIZPROCTORING_PAGINATION_OPTIONS;
    $site = (int) get_config('quizaccess_quizproctoring', 'reporting_pagination');
    if (in_array($site, $allowed, true)) {
        return $site;
    }
    $userpref = get_user_preferences(QUIZACCESS_QUIZPROCTORING_PREF_REPORTING_PAGINATION, null);
    if ($userpref !== null && in_array((int) $userpref, $allowed, true)) {
        return (int) $userpref;
    }
    return 10;
}

/**
 * Save reporting pagination to user preference (legacy DataTables length menu).
 *
 * New visits prefer the site setting. This only matters when that setting is unset.
 *
 * @param int $length Value to save (10, 25, 50, or 100).
 * @return bool True if value was valid and saved.
 */
function quizaccess_quizproctoring_set_reporting_pagination($length) {
    $allowed = QUIZACCESS_QUIZPROCTORING_PAGINATION_OPTIONS;
    $length = (int) $length;
    if (!in_array($length, $allowed, true)) {
        return false;
    }
    set_user_preference(QUIZACCESS_QUIZPROCTORING_PREF_REPORTING_PAGINATION, $length);
    return true;
}

/**
 * Resolve which course groups a reporter may see for this quiz activity.
 *
 * Matches Moodle separate-groups behaviour: users without
 * moodle/site:accessallgroups only see students in their own groups.
 * "All participants" then means all of those authorised groups, not the
 * whole course.
 *
 * @param stdClass|cm_info $cm Course module
 * @param stdClass $course Course
 * @param context $context Module context
 * @param int $requestedgroupid Requested filter (0 = all authorised)
 * @param int $userid Viewer user id, 0 for current user
 * @return array{
 *     allowedgroups: array<int,stdClass>,
 *     selectedgroupid: int,
 *     canaccessall: bool,
 *     restricted: bool,
 *     empty: bool,
 *     usergroupids: int[],
 *     showfilter: bool
 * }
 */
function quizaccess_quizproctoring_report_group_access(
    $cm,
    $course,
    $context,
    int $requestedgroupid = 0,
    int $userid = 0
): array {
    global $USER;

    $userid = $userid ?: (int) $USER->id;
    $groupmode = groups_get_activity_groupmode($cm, $course);
    $groupingid = (int) ($cm->groupingid ?? 0);
    $membergroups = groups_get_all_groups($course->id, $userid, $groupingid) ?: [];
    $hasaccessall = has_capability('moodle/site:accessallgroups', $context, $userid)
        || is_siteadmin($userid);

    // Invigilators assigned to course groups are scoped to those groups for
    // ProctorLink reports, even when the activity group mode is "No groups"
    // ...or their role still carries accessallgroups (typical editing teacher).
    // Site admins, and users who are not in any group but may access all
    // ...groups, keep the full participant list.
    if (!empty($membergroups) && !is_siteadmin($userid)) {
        $restricted = true;
        $canaccessall = false;
        $allowedgroups = $membergroups;
    } else if ($groupmode == SEPARATEGROUPS && !$hasaccessall) {
        $restricted = true;
        $canaccessall = false;
        $allowedgroups = $membergroups;
    } else {
        $restricted = false;
        $canaccessall = true;
        $allowedgroups = groups_get_all_groups($course->id, 0, $groupingid) ?: [];
    }

    $usergroupids = array_map('intval', array_keys($allowedgroups));
    $selectedgroupid = (int) $requestedgroupid;
    if ($selectedgroupid && empty($allowedgroups[$selectedgroupid])) {
        $selectedgroupid = 0;
    }
    // One authorised group: lock the report to it. No filter choice left.
    if ($restricted && count($usergroupids) === 1) {
        $selectedgroupid = (int) reset($usergroupids);
    }

    return [
        'allowedgroups' => $allowedgroups,
        'selectedgroupid' => $selectedgroupid,
        'canaccessall' => $canaccessall,
        'restricted' => $restricted,
        'empty' => $restricted && empty($usergroupids),
        'usergroupids' => $usergroupids,
        'showfilter' => !$restricted || count($usergroupids) > 1,
    ];
}

/**
 * SQL join/where fragment that limits report rows to authorised group members.
 *
 * @param string $useridcolumn SQL expression for the student user id (e.g. 'u.id')
 * @param array $access Result from quizaccess_quizproctoring_report_group_access()
 * @param string $paramprefix Unique named-parameter prefix
 * @return array{join:string,where:string,params:array}
 */
function quizaccess_quizproctoring_report_group_sql(
    string $useridcolumn,
    array $access,
    string $paramprefix = 'rpg'
): array {
    global $DB;

    if (!empty($access['empty'])) {
        return [
            'join' => '',
            'where' => ' AND 1 = 0 ',
            'params' => [],
        ];
    }

    $selected = (int) ($access['selectedgroupid'] ?? 0);
    if ($selected > 0) {
        $alias = $paramprefix . 'gm';
        return [
            'join' => " JOIN {groups_members} {$alias} ON {$alias}.userid = {$useridcolumn}
                AND {$alias}.groupid = :{$paramprefix}gid ",
            'where' => '',
            'params' => [$paramprefix . 'gid' => $selected],
        ];
    }

    if (!empty($access['restricted'])) {
        $groupids = array_values(array_map('intval', $access['usergroupids'] ?? []));
        if (empty($groupids)) {
            return [
                'join' => '',
                'where' => ' AND 1 = 0 ',
                'params' => [],
            ];
        }
        // Subquery avoids duplicate rows when a student is in several of the
        // ...viewer's authorised groups.
        [$insql, $inparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, $paramprefix . 'g');
        return [
            'join' => '',
            'where' => " AND {$useridcolumn} IN (
                    SELECT {$paramprefix}gm.userid
                      FROM {groups_members} {$paramprefix}gm
                     WHERE {$paramprefix}gm.groupid {$insql}
                ) ",
            'params' => $inparams,
        ];
    }

    return [
        'join' => '',
        'where' => '',
        'params' => [],
    ];
}

/**
 * Whether the viewer may open a specific student's proctoring report.
 *
 * @param stdClass|cm_info $cm Course module
 * @param stdClass $course Course
 * @param context $context Module context
 * @param int $targetuserid Student user id
 * @param int $viewerid Viewer user id, 0 for current user
 * @return bool
 */
function quizaccess_quizproctoring_can_view_student_report(
    $cm,
    $course,
    $context,
    int $targetuserid,
    int $viewerid = 0
): bool {
    global $DB, $USER;

    $viewerid = $viewerid ?: (int) $USER->id;
    $access = quizaccess_quizproctoring_report_group_access($cm, $course, $context, 0, $viewerid);
    if (!$access['restricted']) {
        return true;
    }
    if ($access['empty']) {
        return false;
    }
    [$insql, $params] = $DB->get_in_or_equal($access['usergroupids'], SQL_PARAMS_NAMED, 'cvsg');
    $params['userid'] = $targetuserid;
    return $DB->record_exists_select(
        'groups_members',
        "userid = :userid AND groupid {$insql}",
        $params
    );
}

/**
 * Require group permission to view one student's proctoring data.
 *
 * @param stdClass|cm_info $cm Course module
 * @param context $context Module context
 * @param int $targetuserid Student user id
 * @return void
 */
function quizaccess_quizproctoring_require_student_report_access($cm, $context, int $targetuserid): void {
    $course = get_course($cm->course);
    if (!quizaccess_quizproctoring_can_view_student_report($cm, $course, $context, $targetuserid)) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            '',
            get_string('attemptreport', 'quizaccess_quizproctoring')
        );
    }
}

/**
 * Filter dropdown entries for the report group selector.
 *
 * @param array $access Result from quizaccess_quizproctoring_report_group_access()
 * @return array<int,array{id:int,name:string,selected:bool}>
 */
function quizaccess_quizproctoring_report_group_options(array $access): array {
    $groups = [];
    // Restricted viewers with zero or one group: no selector (that group is locked).
    if (!empty($access['empty']) || empty($access['showfilter'])) {
        return $groups;
    }
    if (empty($access['allowedgroups'])) {
        return $groups;
    }
    $groups[] = [
        'id' => 0,
        'name' => get_string('allparticipants'),
        'selected' => (int) $access['selectedgroupid'] === 0,
    ];
    foreach ($access['allowedgroups'] as $group) {
        $groups[] = [
            'id' => (int) $group->id,
            'name' => format_string($group->name),
            'selected' => (int) $access['selectedgroupid'] === (int) $group->id,
        ];
    }
    return $groups;
}

/**
 * Student user ids in scope for a group-restricted report action.
 *
 * @param array $access Result from quizaccess_quizproctoring_report_group_access()
 * @return int[]|null Null when the viewer is not group-restricted; otherwise the
 *                    authorised student ids (possibly empty).
 */
function quizaccess_quizproctoring_report_scoped_userids(array $access): ?array {
    global $DB;

    if (empty($access['restricted'])) {
        return null;
    }
    if (!empty($access['empty'])) {
        return [];
    }

    $groupids = [];
    $selected = (int) ($access['selectedgroupid'] ?? 0);
    if ($selected > 0) {
        $groupids = [$selected];
    } else {
        $groupids = array_values(array_map('intval', $access['usergroupids'] ?? []));
    }
    if (!$groupids) {
        return [];
    }

    [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'rscuid');
    $userids = $DB->get_fieldset_sql(
        "SELECT DISTINCT userid FROM {groups_members} WHERE groupid {$insql}",
        $params
    );
    return array_values(array_map('intval', $userids ?: []));
}

/**
 * Plugin config name for a saved recalculation of one attempt.
 *
 * The key includes the quiz id so the flag belongs to that quiz, and the
 * attempt id so another attempt in the same quiz can still be recalculated.
 *
 * @param int $quizid Quiz id
 * @param int $attemptid Quiz attempt id
 * @return string
 */
function quizaccess_quizproctoring_recalculated_config_name(int $quizid, int $attemptid): string {
    return QUIZACCESS_QUIZPROCTORING_RECALCULATED_PREFIX . $quizid . '_' . $attemptid;
}

/**
 * Whether recalculation was already saved for this attempt.
 *
 * @param int $quizid Quiz id
 * @param int $attemptid Quiz attempt id
 * @return bool
 */
function quizaccess_quizproctoring_is_score_recalculated(int $quizid, int $attemptid): bool {
    $value = get_config(
        'quizaccess_quizproctoring',
        quizaccess_quizproctoring_recalculated_config_name($quizid, $attemptid)
    );
    return $value !== false && $value !== null && $value !== '';
}

/**
 * Remember that this attempt's proctor score was recalculated.
 *
 * @param int $quizid Quiz id
 * @param int $attemptid Quiz attempt id
 * @return void
 */
function quizaccess_quizproctoring_mark_score_recalculated(int $quizid, int $attemptid): void {
    set_config(
        quizaccess_quizproctoring_recalculated_config_name($quizid, $attemptid),
        time(),
        'quizaccess_quizproctoring'
    );
}

/**
 * Identity photo taken before the attempt exists.
 *
 * Stored with attempt id 0. A capture that sent no id was stored as null, which
 * the attempt-id 0 lookup never found.
 *
 * @param int $userid User id
 * @param int $quizid Quiz id
 * @return stdClass|false
 */
function quizaccess_quizproctoring_unbound_identity($userid, $quizid) {
    global $DB;

    $userimgsql = $DB->sql_compare_text('userimg');
    return $DB->get_record_sql(
        "SELECT *
           FROM {quizaccess_quizproctoring_ma}
          WHERE userid = :userid AND quizid = :quizid AND deleted = 0
            AND image_status IN ('M', 'I')
            AND (attemptid = 0 OR attemptid IS NULL)
            AND userimg IS NOT NULL AND $userimgsql <> ''
       ORDER BY id DESC",
        ['userid' => (int) $userid, 'quizid' => (int) $quizid],
        IGNORE_MULTIPLE
    );
}

/**
 * Resolve the main identity proctor row for a user/quiz/attempt.
 *
 * May write: promotes an unbound identity photo (I/M, attemptid empty) onto this
 * attempt as image_status=M, and deletes an empty placeholder main row when it
 * would otherwise shadow that photo. Callers that only need a read should still
 * tolerate those idempotent updates; open_attempt_session relies on them so the
 * upload ticket lands on the photo row rather than a deleted placeholder.
 *
 * @param int $userid User id
 * @param int $quizid Quiz id
 * @param int $attemptid Attempt id
 * @return stdClass|false
 */
function quizaccess_quizproctoring_get_main_proctor($userid, $quizid, $attemptid) {
    global $DB;

    $userid = (int)$userid;
    $quizid = (int)$quizid;
    $attemptid = (int)$attemptid;

    $main = $DB->get_record('quizaccess_quizproctoring_ma', [
        'userid' => $userid,
        'quizid' => $quizid,
        'attemptid' => $attemptid,
        'image_status' => 'M',
        'deleted' => 0,
    ]);
    if ($main && !empty($main->userimg)) {
        return $main;
    }

    if ($attemptid <= 0) {
        return $main ?: false;
    }

    // The photo taken on the start dialog. Prefer it over an empty main row
    // ...created when the attempt opened before this picture was attached.
    $photo = quizaccess_quizproctoring_unbound_identity($userid, $quizid);
    if ($photo) {
        if ($main && (int) $main->id !== (int) $photo->id && empty($main->userimg)) {
            $DB->delete_records('quizaccess_quizproctoring_ma', ['id' => $main->id]);
        }
        $oldattemptid = (int) ($photo->attemptid ?? 0);
        $photo->image_status = 'M';
        $photo->attemptid = $attemptid;
        $photo->timemodified = time();
        $DB->update_record('quizaccess_quizproctoring_ma', $photo);
        quizaccess_quizproctoring_s3_rebind_image_attempt(
            $photo,
            'quizaccess_quizproctoring_ma',
            $oldattemptid,
            $attemptid
        );
        return $photo;
    }

    if ($main) {
        return $main;
    }

    return false;
}

/**
 * Load the current user's Moodle profile icon content (binary), if any.
 *
 * Tries f1/f2/f3 with common extensions, then any icon file in the user icon area.
 * Returns empty string when the user has no picture or files cannot be read.
 *
 * @param int|null $userid User id; defaults to $USER->id.
 * @return string Binary image content, or ''.
 */
function quizaccess_quizproctoring_get_user_profile_image_content($userid = null) {
    global $DB, $USER;

    $userid = $userid ? (int) $userid : (int) $USER->id;
    if ($userid <= 0) {
        return '';
    }

    $userpicture = (int) $DB->get_field('user', 'picture', ['id' => $userid]);
    if ($userpicture <= 0) {
        return '';
    }

    $context = context_user::instance($userid, IGNORE_MISSING);
    if (!$context) {
        return '';
    }

    $fs = get_file_storage();
    $candidates = [
        'f1.png', 'f1.jpg', 'f1.jpeg', 'f1.gif', 'f1',
        'f3.png', 'f3.jpg', 'f3.jpeg', 'f3.gif', 'f3',
        'f2.png', 'f2.jpg', 'f2.jpeg', 'f2.gif', 'f2',
    ];
    foreach ($candidates as $filename) {
        $file = $fs->get_file($context->id, 'user', 'icon', 0, '/', $filename);
        if ($file && !$file->is_directory() && $file->get_filesize() > 0) {
            return $file->get_content();
        }
    }

    $files = $fs->get_area_files($context->id, 'user', 'icon', 0, 'filename', false);
    foreach ($files as $file) {
        if ($file->is_directory() || $file->get_filesize() <= 0) {
            continue;
        }
        $name = strtolower($file->get_filename());
        if (preg_match('/^f[1-3](\.(jpg|jpeg|png|gif))?$/', $name)) {
            return $file->get_content();
        }
    }

    return '';
}

/**
 * Where new proctoring images (and audio) are written.
 *
 * Images go through Moodle's File API by default, so a site whose Moodle is
 * configured for S3, Azure or any other alternative file system keeps its
 * proctoring images there too, with no configuration from us. Choosing S3
 * writes to the bucket configured under this plugin (bucket, region, access
 * key, secret). The legacy 'dataroot' value is no longer offered; upgrades move
 * that setting to 'files'. Reading still searches File API, S3 (when
 * credentials are available) and $CFG->dataroot/proctorlink/ so older captures
 * stay visible.
 *
 * @return string 'files', 'dataroot' or 's3'
 */
function quizaccess_quizproctoring_image_storage() {
    $storage = (string) get_config('quizaccess_quizproctoring', 'image_storage');
    // Dataroot may still be present until upgrade runs; treat it as files for
    // ...new writes while reads keep checking the legacy directory.
    if ($storage === 's3') {
        return 's3';
    }
    return 'files';
}

/**
 * AWS regions available for S3 (code => display label).
 *
 * @return array<string,string>
 */
function quizaccess_quizproctoring_s3_regions() {
    return [
        'af-south-1' => 'Africa (Cape Town) — af-south-1',
        'ap-east-1' => 'Asia Pacific (Hong Kong) — ap-east-1',
        'ap-east-2' => 'Asia Pacific (Taipei) — ap-east-2',
        'ap-northeast-1' => 'Asia Pacific (Tokyo) — ap-northeast-1',
        'ap-northeast-2' => 'Asia Pacific (Seoul) — ap-northeast-2',
        'ap-northeast-3' => 'Asia Pacific (Osaka) — ap-northeast-3',
        'ap-south-1' => 'Asia Pacific (Mumbai) — ap-south-1',
        'ap-south-2' => 'Asia Pacific (Hyderabad) — ap-south-2',
        'ap-southeast-1' => 'Asia Pacific (Singapore) — ap-southeast-1',
        'ap-southeast-2' => 'Asia Pacific (Sydney) — ap-southeast-2',
        'ap-southeast-3' => 'Asia Pacific (Jakarta) — ap-southeast-3',
        'ap-southeast-4' => 'Asia Pacific (Melbourne) — ap-southeast-4',
        'ap-southeast-5' => 'Asia Pacific (Malaysia) — ap-southeast-5',
        'ap-southeast-6' => 'Asia Pacific (New Zealand) — ap-southeast-6',
        'ap-southeast-7' => 'Asia Pacific (Thailand) — ap-southeast-7',
        'ca-central-1' => 'Canada (Central) — ca-central-1',
        'ca-west-1' => 'Canada West (Calgary) — ca-west-1',
        'cn-north-1' => 'China (Beijing) — cn-north-1',
        'cn-northwest-1' => 'China (Ningxia) — cn-northwest-1',
        'eu-central-1' => 'Europe (Frankfurt) — eu-central-1',
        'eu-central-2' => 'Europe (Zurich) — eu-central-2',
        'eu-north-1' => 'Europe (Stockholm) — eu-north-1',
        'eu-south-1' => 'Europe (Milan) — eu-south-1',
        'eu-south-2' => 'Europe (Spain) — eu-south-2',
        'eu-west-1' => 'Europe (Ireland) — eu-west-1',
        'eu-west-2' => 'Europe (London) — eu-west-2',
        'eu-west-3' => 'Europe (Paris) — eu-west-3',
        'eusc-de-east-1' => 'AWS European Sovereign Cloud (Germany) — eusc-de-east-1',
        'il-central-1' => 'Israel (Tel Aviv) — il-central-1',
        'me-central-1' => 'Middle East (UAE) — me-central-1',
        'me-south-1' => 'Middle East (Bahrain) — me-south-1',
        'mx-central-1' => 'Mexico (Central) — mx-central-1',
        'sa-east-1' => 'South America (São Paulo) — sa-east-1',
        'us-east-1' => 'US East (N. Virginia) — us-east-1',
        'us-east-2' => 'US East (Ohio) — us-east-2',
        'us-gov-east-1' => 'AWS GovCloud (US-East) — us-gov-east-1',
        'us-gov-west-1' => 'AWS GovCloud (US-West) — us-gov-west-1',
        'us-west-1' => 'US West (N. California) — us-west-1',
        'us-west-2' => 'US West (Oregon) — us-west-2',
    ];
}

/**
 * S3 credentials from plugin settings, falling back to environment variables.
 *
 * @return array{bucket:string,region:string,key:string,secret:string}|null
 */
function quizaccess_quizproctoring_s3_config() {
    $bucket = trim((string) (
        get_config('quizaccess_quizproctoring', 's3_bucket') ?:
        (getenv('PROCTORLINK_S3_BUCKET') !== false ? getenv('PROCTORLINK_S3_BUCKET') : '')
    ));
    $region = trim((string) (
        get_config('quizaccess_quizproctoring', 's3_region') ?:
        (getenv('AWS_REGION') !== false ? getenv('AWS_REGION') : '')
    ));
    $key = trim((string) (
        get_config('quizaccess_quizproctoring', 's3_access_key') ?:
        (getenv('AWS_ACCESS_KEY_ID') !== false ? getenv('AWS_ACCESS_KEY_ID') : '')
    ));
    $secret = trim((string) (
        get_config('quizaccess_quizproctoring', 's3_secret_key') ?:
        (getenv('AWS_SECRET_ACCESS_KEY') !== false ? getenv('AWS_SECRET_ACCESS_KEY') : '')
    ));
    if ($bucket === '' || $region === '' || $key === '' || $secret === '') {
        return null;
    }
    return [
        'bucket' => $bucket,
        'region' => $region,
        'key' => $key,
        'secret' => $secret,
    ];
}

/**
 * Shared S3 client for proctoring media, or null when credentials are incomplete.
 *
 * @return \Aws\S3\S3Client|null
 */
function quizaccess_quizproctoring_s3_client() {
    static $client = false;
    if ($client !== false) {
        return $client;
    }
    $config = quizaccess_quizproctoring_s3_config();
    if (!$config) {
        $client = null;
        return null;
    }
    try {
        $client = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $config['region'],
            'credentials' => [
                'key' => $config['key'],
                'secret' => $config['secret'],
            ],
        ]);
    } catch (Throwable $e) {
        debugging(
            'quizproctoring: could not create S3 client (' . $e->getMessage() . ')',
            DEBUG_DEVELOPER
        );
        $client = null;
    }
    return $client;
}

/**
 * Object key for one stored proctoring file.
 *
 * Layout groups every capture for an attempt under one quiz/attempt prefix:
 * quizproctoring/{quizid}/{attemptid}/{filearea}/{itemid}_{filename}
 *
 * @param string $filearea File area name
 * @param int $quizid Quiz id
 * @param int $attemptid Attempt id (0 when not yet bound)
 * @param int $itemid Record id
 * @param string $filename Stored file name
 * @return string
 */
function quizaccess_quizproctoring_s3_object_key($filearea, $quizid, $attemptid, $itemid, $filename) {
    return 'quizproctoring/' . (int) $quizid . '/' . (int) $attemptid . '/' . $filearea . '/' .
        (int) $itemid . '_' . $filename;
}

/**
 * S3 object key for an image row.
 *
 * @param stdClass $record Image record
 * @param string $tablename Image table
 * @return string|null
 */
function quizaccess_quizproctoring_s3_image_key($record, $tablename) {
    if (!quizaccess_quizproctoring_image_is_stored($record) || empty($record->id)) {
        return null;
    }
    return quizaccess_quizproctoring_s3_object_key(
        quizaccess_quizproctoring_image_filearea($tablename),
        (int) ($record->quizid ?? 0),
        (int) ($record->attemptid ?? 0),
        (int) $record->id,
        $record->userimg
    );
}

/**
 * S3 object key for an audio row.
 *
 * @param stdClass $record Audio record
 * @return string|null
 */
function quizaccess_quizproctoring_s3_audio_key($record) {
    if (!quizaccess_quizproctoring_audio_is_stored($record) || empty($record->id)) {
        return null;
    }
    return quizaccess_quizproctoring_s3_object_key(
        QUIZACCESS_QUIZPROCTORING_FILEAREA_AUDIO,
        (int) ($record->quizid ?? 0),
        (int) ($record->attemptid ?? 0),
        (int) $record->id,
        $record->audioname
    );
}

/**
 * Upload bytes to the configured S3 bucket.
 *
 * @param string $key Object key
 * @param string $content File bytes
 * @param string $mimetype Content type
 * @return bool
 */
function quizaccess_quizproctoring_s3_put($key, $content, $mimetype) {
    $client = quizaccess_quizproctoring_s3_client();
    $config = quizaccess_quizproctoring_s3_config();
    if (!$client || !$config || $key === '' || $content === '' || $content === false || $content === null) {
        return false;
    }
    try {
        $client->putObject([
            'Bucket' => $config['bucket'],
            'Key' => $key,
            'Body' => $content,
            'ContentType' => $mimetype,
        ]);
        return true;
    } catch (Throwable $e) {
        debugging(
            'quizproctoring: S3 put failed for ' . $key . ' (' . $e->getMessage() . ')',
            DEBUG_DEVELOPER
        );
        return false;
    }
}

/**
 * Download object bytes from the configured S3 bucket.
 *
 * @param string $key Object key
 * @return string|null
 */
function quizaccess_quizproctoring_s3_get($key) {
    $client = quizaccess_quizproctoring_s3_client();
    $config = quizaccess_quizproctoring_s3_config();
    if (!$client || !$config || $key === '') {
        return null;
    }
    try {
        $result = $client->getObject([
            'Bucket' => $config['bucket'],
            'Key' => $key,
        ]);
        $body = $result['Body'] ?? null;
        if ($body === null) {
            return null;
        }
        $content = method_exists($body, 'getContents') ? $body->getContents() : (string) $body;
        return $content !== '' ? $content : null;
    } catch (Throwable $e) {
        // Missing keys are normal when older rows live in File API / dataroot.
        return null;
    }
}

/**
 * Delete one object from the configured S3 bucket.
 *
 * @param string $key Object key
 * @return void
 */
function quizaccess_quizproctoring_s3_delete($key) {
    $client = quizaccess_quizproctoring_s3_client();
    $config = quizaccess_quizproctoring_s3_config();
    if (!$client || !$config || $key === '') {
        return;
    }
    try {
        $client->deleteObject([
            'Bucket' => $config['bucket'],
            'Key' => $key,
        ]);
    } catch (Throwable $e) {
        debugging(
            'quizproctoring: S3 delete failed for ' . $key . ' (' . $e->getMessage() . ')',
            DEBUG_DEVELOPER
        );
    }
}

/**
 * Move an S3 image object when its attempt id is rebound.
 *
 * Identity photos are written during preflight with attemptid 0. Binding that
 * row onto the real attempt changes the S3 key path. Without a move, reports
 * look under the new attempt id and the main image appears broken.
 *
 * @param stdClass $record Image record (id, quizid, userimg set)
 * @param string $tablename Image table name
 * @param int $fromattemptid Attempt id the object was stored under
 * @param int $toattemptid Attempt id it should be readable under
 * @return bool True when the destination key has the bytes (moved or already there)
 */
function quizaccess_quizproctoring_s3_rebind_image_attempt(
    $record,
    string $tablename,
    int $fromattemptid,
    int $toattemptid
): bool {
    if (
        $fromattemptid === $toattemptid ||
        !quizaccess_quizproctoring_image_is_stored($record) ||
        empty($record->id)
    ) {
        return $fromattemptid === $toattemptid;
    }
    if (quizaccess_quizproctoring_image_storage() !== 's3') {
        return true;
    }

    $from = clone $record;
    $from->attemptid = $fromattemptid;
    $to = clone $record;
    $to->attemptid = $toattemptid;
    $fromkey = quizaccess_quizproctoring_s3_image_key($from, $tablename);
    $tokey = quizaccess_quizproctoring_s3_image_key($to, $tablename);
    if (!$fromkey || !$tokey || $fromkey === $tokey) {
        return true;
    }

    // Destination already has the object (retry / already healed).
    $existing = quizaccess_quizproctoring_s3_get($tokey);
    if ($existing !== null && $existing !== '') {
        if ($fromkey !== $tokey) {
            quizaccess_quizproctoring_s3_delete($fromkey);
        }
        return true;
    }

    $content = quizaccess_quizproctoring_s3_get($fromkey);
    if ($content === null || $content === '') {
        return false;
    }
    $ok = quizaccess_quizproctoring_s3_put(
        $tokey,
        $content,
        quizaccess_quizproctoring_image_mimetype($record->userimg, $content)
    );
    if ($ok) {
        quizaccess_quizproctoring_s3_delete($fromkey);
    }
    return $ok;
}

/**
 * Remove every proctoring object under the quizproctoring/ prefix.
 *
 * @return void
 */
function quizaccess_quizproctoring_s3_purge() {
    $client = quizaccess_quizproctoring_s3_client();
    $config = quizaccess_quizproctoring_s3_config();
    if (!$client || !$config) {
        return;
    }
    try {
        $client->deleteMatchingObjects($config['bucket'], 'quizproctoring/');
    } catch (Throwable $e) {
        debugging(
            'quizproctoring: S3 purge failed (' . $e->getMessage() . ')',
            DEBUG_DEVELOPER
        );
    }
}

/**
 * Put, get and delete a test image using the given S3 credentials.
 *
 * Used by the admin settings "Upload picture" control so site admins can
 * verify the bucket without waiting for a live exam capture.
 *
 * @param array $config Credentials with bucket, region, key and secret
 * @param string $content Image bytes
 * @param string $filename Original file name
 * @param string $mimetype Image mime type
 * @return array success bool and message string
 */
function quizaccess_quizproctoring_s3_test_upload(array $config, $content, $filename, $mimetype) {
    $bucket = trim((string) ($config['bucket'] ?? ''));
    $region = trim((string) ($config['region'] ?? ''));
    $key = trim((string) ($config['key'] ?? ''));
    $secret = trim((string) ($config['secret'] ?? ''));
    if ($bucket === '' || $region === '' || $key === '' || $secret === '') {
        return [
            'success' => false,
            'message' => get_string('s3_test_missingfields', 'quizaccess_quizproctoring'),
        ];
    }

    $objectkey = 'quizproctoring/s3test/' . time() . '_' . clean_param($filename, PARAM_FILE);
    try {
        $client = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $region,
            'credentials' => [
                'key' => $key,
                'secret' => $secret,
            ],
        ]);
        $client->putObject([
            'Bucket' => $bucket,
            'Key' => $objectkey,
            'Body' => $content,
            'ContentType' => $mimetype,
        ]);
        $fetched = $client->getObject([
            'Bucket' => $bucket,
            'Key' => $objectkey,
        ]);
        $body = $fetched['Body'] ?? null;
        $readback = '';
        if ($body !== null) {
            $readback = method_exists($body, 'getContents') ? $body->getContents() : (string) $body;
        }
        $client->deleteObject([
            'Bucket' => $bucket,
            'Key' => $objectkey,
        ]);
    } catch (Throwable $e) {
        return [
            'success' => false,
            'message' => get_string('s3_test_error', 'quizaccess_quizproctoring', $e->getMessage()),
        ];
    }

    if ($readback === '' || strlen($readback) !== strlen($content)) {
        return [
            'success' => false,
            'message' => get_string('s3_test_mismatch', 'quizaccess_quizproctoring'),
        ];
    }

    return [
        'success' => true,
        'message' => get_string('s3_test_success', 'quizaccess_quizproctoring', $bucket),
    ];
}

/**
 * The directory builds before v5.5 wrote images to.
 *
 * Still read, and still written when the site asks for the legacy storage.
 *
 * @return string Directory path with a trailing slash
 */
function quizaccess_quizproctoring_image_dir() {
    global $CFG;
    return $CFG->dataroot . '/proctorlink/';
}

/**
 * File area one of the two image tables stores into.
 *
 * @param string $tablename Image table name
 * @return string File area name
 */
function quizaccess_quizproctoring_image_filearea($tablename) {
    return $tablename === 'quizaccess_quizproctoring_ma'
        ? QUIZACCESS_QUIZPROCTORING_FILEAREA_MAIN
        : QUIZACCESS_QUIZPROCTORING_FILEAREA_FRAMES;
}

/**
 * Whether a record names a file of ours rather than a remote URL.
 *
 * Rows written by much older builds hold a full URL in userimg. Those are
 * handed to the browser as they are, and nothing below should go looking for a
 * file with a URL for a name.
 *
 * @param stdClass $record Image record
 * @return bool
 */
function quizaccess_quizproctoring_image_is_stored($record) {
    $name = (string) ($record->userimg ?? '');
    return $name !== '' &&
        strlen($name) < QUIZACCESS_QUIZPROCTORING_IMAGE_NAME_MAX &&
        strpos($name, '/') === false &&
        strpos($name, '\\') === false;
}

/**
 * Module context an image record's file belongs in.
 *
 * Files live in the quiz's module context, so deleting the quiz takes its
 * proctoring images with it. A record whose quiz is already gone has no
 * context and no file: the caller falls back to the legacy directory, where
 * orphaned images from before this change still sit.
 *
 * @param stdClass $record Image record with a quizid
 * @return context_module|null
 */
function quizaccess_quizproctoring_image_context($record) {
    static $contexts = [];
    $quizid = (int) ($record->quizid ?? 0);
    if ($quizid <= 0) {
        return null;
    }
    if (array_key_exists($quizid, $contexts)) {
        return $contexts[$quizid];
    }
    $context = null;
    try {
        $cm = get_coursemodule_from_instance('quiz', $quizid, 0, false, IGNORE_MISSING);
        if ($cm) {
            $context = context_module::instance($cm->id, IGNORE_MISSING);
        }
    } catch (Throwable $e) {
        $context = null;
    }
    $contexts[$quizid] = $context ?: null;
    return $contexts[$quizid];
}

/**
 * Write one proctoring image.
 *
 * Falls back to the legacy directory whenever the File API cannot take the
 * file, because losing the picture is worse than storing it in the old place:
 * every reader looks in both.
 *
 * @param stdClass $record Image record, already inserted, with id and userimg
 * @param string $tablename Image table the record belongs to
 * @param string $content Image bytes
 * @return bool Whether the bytes were stored anywhere
 */
function quizaccess_quizproctoring_store_image_file($record, $tablename, $content) {
    if (
        !quizaccess_quizproctoring_image_is_stored($record) ||
        empty($record->id) ||
        $content === '' ||
        $content === false ||
        $content === null
    ) {
        return false;
    }

    $storage = quizaccess_quizproctoring_image_storage();

    if ($storage === 's3') {
        $key = quizaccess_quizproctoring_s3_image_key($record, $tablename);
        if (
            $key &&
            quizaccess_quizproctoring_s3_put(
                $key,
                $content,
                quizaccess_quizproctoring_image_mimetype($record->userimg, $content)
            )
        ) {
            return true;
        }
        debugging(
            'quizproctoring: storing image ' . $record->userimg . ' to S3 failed, falling back to dataroot',
            DEBUG_DEVELOPER
        );
    } else if ($storage === 'files') {
        $context = quizaccess_quizproctoring_image_context($record);
        if ($context) {
            $filearea = quizaccess_quizproctoring_image_filearea($tablename);
            try {
                $fs = get_file_storage();
                // Two captures in the same second share a filename. Different
                // ...rows keep them apart, but a retry of the same row must not
                // ...hit "file already exists".
                $existing = $fs->get_file(
                    $context->id,
                    'quizaccess_quizproctoring',
                    $filearea,
                    (int) $record->id,
                    '/',
                    $record->userimg
                );
                if ($existing) {
                    $existing->delete();
                }
                $fs->create_file_from_string([
                    'contextid' => $context->id,
                    'component' => 'quizaccess_quizproctoring',
                    'filearea' => $filearea,
                    'itemid' => (int) $record->id,
                    'filepath' => '/',
                    'filename' => $record->userimg,
                    'userid' => (int) ($record->userid ?? 0),
                    'timecreated' => (int) ($record->timecreated ?? time()),
                    'timemodified' => time(),
                ], $content);
                return true;
            } catch (Throwable $e) {
                debugging(
                    'quizproctoring: storing image ' . $record->userimg . ' through the file API failed (' .
                        $e->getMessage() . '), falling back to dataroot',
                    DEBUG_DEVELOPER
                );
            }
        }
    }

    $dir = quizaccess_quizproctoring_image_dir();
    if (!file_exists($dir)) {
        check_dir_exists($dir, true, true);
    }
    return file_put_contents($dir . $record->userimg, $content) !== false;
}

/**
 * The stored file for an image record, if it is in the File API.
 *
 * @param stdClass $record Image record
 * @param string $tablename Image table the record belongs to
 * @return stored_file|null
 */
function quizaccess_quizproctoring_get_image_file($record, $tablename = 'quizaccess_quizproctoring_da') {
    if (!quizaccess_quizproctoring_image_is_stored($record) || empty($record->id)) {
        return null;
    }
    $context = quizaccess_quizproctoring_image_context($record);
    if (!$context) {
        return null;
    }
    $areas = [quizaccess_quizproctoring_image_filearea($tablename)];
    if ($areas[0] !== QUIZACCESS_QUIZPROCTORING_FILEAREA_FRAMES) {
        // Identity snapshots were looked for under the frame area before the
        // ...two areas were split apart.
        $areas[] = QUIZACCESS_QUIZPROCTORING_FILEAREA_FRAMES;
    }
    $fs = get_file_storage();
    foreach ($areas as $filearea) {
        $file = $fs->get_file(
            $context->id,
            'quizaccess_quizproctoring',
            $filearea,
            (int) $record->id,
            '/',
            $record->userimg
        );
        if ($file) {
            return $file;
        }
    }
    return null;
}

/**
 * Image bytes for a record, from wherever they are.
 *
 * @param stdClass $record Image record
 * @param string $tablename Image table the record belongs to
 * @return string|null Bytes, or null when there is no readable image
 */
function quizaccess_quizproctoring_get_image_content($record, $tablename = 'quizaccess_quizproctoring_da') {
    if (!quizaccess_quizproctoring_image_is_stored($record)) {
        return null;
    }

    // When S3 is selected, reports and other readers hit the bucket first.
    $prefers3 = quizaccess_quizproctoring_image_storage() === 's3';
    $sources = $prefers3 ? ['s3', 'files', 'dataroot'] : ['files', 's3', 'dataroot'];
    foreach ($sources as $source) {
        if ($source === 'files') {
            $file = quizaccess_quizproctoring_get_image_file($record, $tablename);
            if ($file) {
                $content = $file->get_content();
                if ($content !== false && $content !== '') {
                    return $content;
                }
            }
            continue;
        }
        if ($source === 's3') {
            $s3key = quizaccess_quizproctoring_s3_image_key($record, $tablename);
            if ($s3key) {
                $content = quizaccess_quizproctoring_s3_get($s3key);
                if ($content !== null && $content !== '') {
                    return $content;
                }
            }
            // Identity photos saved before the attempt opens live under
            // ...attemptid 0. After bind, heal the key so later reads stay on the
            // ...attempt path.
            $attemptid = (int) ($record->attemptid ?? 0);
            if (
                $tablename === 'quizaccess_quizproctoring_ma' &&
                $attemptid > 0 &&
                quizaccess_quizproctoring_s3_rebind_image_attempt(
                    $record,
                    $tablename,
                    0,
                    $attemptid
                )
            ) {
                $content = quizaccess_quizproctoring_s3_get(
                    quizaccess_quizproctoring_s3_image_key($record, $tablename)
                );
                if ($content !== null && $content !== '') {
                    return $content;
                }
            }
            continue;
        }
        $path = quizaccess_quizproctoring_image_dir() . $record->userimg;
        if (file_exists($path) && is_file($path)) {
            $content = file_get_contents($path);
            if ($content !== false && $content !== '') {
                return $content;
            }
        }
    }
    return null;
}

/**
 * Mime type for stored image bytes.
 *
 * @param string $filename Stored file name
 * @param string|null $content Image bytes, when they are already in hand
 * @return string
 */
function quizaccess_quizproctoring_image_mimetype($filename, $content = null) {
    $extension = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
    if ($extension === 'jpg' || $extension === 'jpeg') {
        return 'image/jpeg';
    }
    if ($extension === 'png') {
        return 'image/png';
    }
    if (!empty($content) && function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_buffer($finfo, $content);
            finfo_close($finfo);
            if ($detected) {
                return $detected;
            }
        }
    }
    return 'image/png';
}

/**
 * A data URL for an image record, ready for an img src.
 *
 * @param stdClass $record Image record
 * @param string $tablename Image table the record belongs to
 * @return string Data URL, or an empty string when there is no image
 */
function quizaccess_quizproctoring_get_image_data_url($record, $tablename = 'quizaccess_quizproctoring_da') {
    $content = quizaccess_quizproctoring_get_image_content($record, $tablename);
    if ($content === null) {
        return '';
    }
    return 'data:' . quizaccess_quizproctoring_image_mimetype($record->userimg, $content) .
        ';base64,' . base64_encode($content);
}

/**
 * A readable file path for an image record.
 *
 * The PDF report works in paths, because it resizes every picture through GD
 * before TCPDF sees it. A file held by the File API has no path, so it is
 * copied into Moodle's temp directory once and read from there.
 *
 * @param stdClass $record Image record
 * @param string $tablename Image table the record belongs to
 * @return string|null Path, or null when there is no readable image
 */
function quizaccess_quizproctoring_get_image_temp_path($record, $tablename = 'quizaccess_quizproctoring_da') {
    if (!quizaccess_quizproctoring_image_is_stored($record)) {
        return null;
    }
    $dir = make_temp_directory('quizaccess_quizproctoring/render');
    $temppath = $dir . '/' . (int) $record->id . '_' . clean_param($record->userimg, PARAM_FILE);
    if (file_exists($temppath) && filesize($temppath) > 0) {
        return $temppath;
    }

    $prefers3 = quizaccess_quizproctoring_image_storage() === 's3';
    $sources = $prefers3 ? ['s3', 'files', 'dataroot'] : ['files', 's3', 'dataroot'];
    foreach ($sources as $source) {
        if ($source === 'files') {
            $file = quizaccess_quizproctoring_get_image_file($record, $tablename);
            if ($file) {
                try {
                    if ($file->copy_content_to($temppath)) {
                        return $temppath;
                    }
                } catch (Throwable $e) {
                    debugging(
                        'quizproctoring: could not copy image ' . $record->userimg . ' out of the file API (' .
                            $e->getMessage() . ')',
                        DEBUG_DEVELOPER
                    );
                }
            }
            continue;
        }
        if ($source === 's3') {
            $s3key = quizaccess_quizproctoring_s3_image_key($record, $tablename);
            if ($s3key) {
                $content = quizaccess_quizproctoring_s3_get($s3key);
                if ($content !== null && $content !== '' && file_put_contents($temppath, $content) !== false) {
                    return $temppath;
                }
            }
            $attemptid = (int) ($record->attemptid ?? 0);
            if (
                $tablename === 'quizaccess_quizproctoring_ma' &&
                $attemptid > 0 &&
                quizaccess_quizproctoring_s3_rebind_image_attempt(
                    $record,
                    $tablename,
                    0,
                    $attemptid
                )
            ) {
                $content = quizaccess_quizproctoring_s3_get(
                    quizaccess_quizproctoring_s3_image_key($record, $tablename)
                );
                if ($content !== null && $content !== '' && file_put_contents($temppath, $content) !== false) {
                    return $temppath;
                }
            }
            continue;
        }
        $path = quizaccess_quizproctoring_image_dir() . $record->userimg;
        if (file_exists($path) && is_file($path)) {
            return $path;
        }
    }
    return null;
}

/**
 * Delete the stored image for a record, wherever it lives.
 *
 * @param stdClass $record Image record
 * @param string $tablename Image table the record belongs to
 * @return void
 */
function quizaccess_quizproctoring_delete_image_file($record, $tablename = 'quizaccess_quizproctoring_da') {
    if (!quizaccess_quizproctoring_image_is_stored($record)) {
        return;
    }
    $file = quizaccess_quizproctoring_get_image_file($record, $tablename);
    if ($file) {
        try {
            $file->delete();
        } catch (Throwable $e) {
            debugging(
                'quizproctoring: deleting image ' . $record->userimg . ' failed (' . $e->getMessage() . ')',
                DEBUG_DEVELOPER
            );
        }
    }
    $s3key = quizaccess_quizproctoring_s3_image_key($record, $tablename);
    if ($s3key) {
        quizaccess_quizproctoring_s3_delete($s3key);
    }
    $path = quizaccess_quizproctoring_image_dir() . $record->userimg;
    if (file_exists($path) && is_file($path)) {
        @unlink($path);
    }
}

/**
 * Move images already on disk into Moodle's file storage.
 *
 * Nothing calls this during an upgrade: a site with a term of exam footage on
 * disk should not have it walked while an admin waits on a page. It is run from
 * cli/migrate_images.php, in batches, as many times as it takes. Rows whose
 * file is already in the File API, or whose file is missing from disk, are
 * skipped, so running it twice costs a pass over the table and changes nothing.
 *
 * The file on disk is left where it is. Reading searches both places, so a
 * migration that is stopped half way leaves every image readable, and a site
 * that has to go back to the legacy storage still has all of them.
 *
 * @param int $limit Rows to look at in this batch
 * @param bool $dryrun Report what would move without writing anything
 * @param array $cursor Highest id already seen, keyed by table. The two tables
 *      number their rows independently, so one cursor cannot serve both.
 * @return array Counts, plus the cursor to pass to the next batch
 */
function quizaccess_quizproctoring_migrate_images($limit = 500, $dryrun = false, array $cursor = []) {
    global $DB;

    $results = [
        'moved' => 0,
        'skipped' => 0,
        'missing' => 0,
        'failed' => 0,
        'seen' => 0,
        'cursor' => [],
    ];
    $remaining = max(1, (int) $limit);

    foreach (['quizaccess_quizproctoring_ma', 'quizaccess_quizproctoring_da'] as $table) {
        $from = (int) ($cursor[$table] ?? 0);
        $results['cursor'][$table] = $from;
        if ($remaining < 1) {
            continue;
        }
        $params = ['empty' => '', 'lastid' => $from];
        $where = 'userimg IS NOT NULL AND userimg <> :empty AND id > :lastid';
        $records = $DB->get_records_select($table, $where, $params, 'id ASC', '*', 0, $remaining);
        foreach ($records as $record) {
            $results['seen']++;
            $remaining--;
            $results['cursor'][$table] = (int) $record->id;

            if (!quizaccess_quizproctoring_image_is_stored($record)) {
                $results['skipped']++;
                continue;
            }
            if (quizaccess_quizproctoring_get_image_file($record, $table)) {
                $results['skipped']++;
                continue;
            }
            $path = quizaccess_quizproctoring_image_dir() . $record->userimg;
            if (!file_exists($path) || !is_file($path)) {
                $results['missing']++;
                continue;
            }
            if ($dryrun) {
                $results['moved']++;
                continue;
            }
            $context = quizaccess_quizproctoring_image_context($record);
            if (!$context) {
                // The quiz is gone, so there is no context to store into. The
                // ...file stays on disk, which is where the reports still look.
                $results['failed']++;
                continue;
            }
            $content = file_get_contents($path);
            if ($content === false || $content === '') {
                $results['failed']++;
                continue;
            }
            try {
                $fs = get_file_storage();
                $fs->create_file_from_string([
                    'contextid' => $context->id,
                    'component' => 'quizaccess_quizproctoring',
                    'filearea' => quizaccess_quizproctoring_image_filearea($table),
                    'itemid' => (int) $record->id,
                    'filepath' => '/',
                    'filename' => $record->userimg,
                    'userid' => (int) ($record->userid ?? 0),
                    'timecreated' => (int) ($record->timecreated ?? time()),
                    'timemodified' => time(),
                ], $content);
                $results['moved']++;
            } catch (Throwable $e) {
                $results['failed']++;
                debugging(
                    'quizproctoring: migrating image ' . $record->userimg . ' failed (' . $e->getMessage() . ')',
                    DEBUG_DEVELOPER
                );
            }
        }
    }

    return $results;
}

/**
 * Delete the stored camera image for one proctoring record.
 *
 * Kept as the name the report pages already call. It now removes the file from
 * both locations, so a site part way through the move to the File API does not
 * leave half its images behind.
 *
 * @param stdClass $record Image record with quizid, userid, id and userimg.
 * @param string $tablename Image table the record belongs to
 * @return void
 */
function quizaccess_quizproctoring_delete_camera_image($record, $tablename = 'quizaccess_quizproctoring_da') {
    quizaccess_quizproctoring_delete_image_file($record, $tablename);
}

/**
 * Soft-delete webcam images, screen captures and audio for a report scope.
 *
 * Screen captures live in the same frame table as webcam stills, so deleting
 * that table clears both. Audio is always removed with images so a "delete
 * images" action on a user, quiz, course or attempt does not leave recordings.
 *
 * @param array $filters Keys: quizid (int), quizids (int[]), userid (int), userids (int[]),
 *                       attemptid (int). At least quizid or quizids is required.
 *                       When userids is present (even empty), deletion is limited to those
 *                       students — used for group-scoped quiz/course deletes.
 * @return void
 */
function quizaccess_quizproctoring_delete_media(array $filters) {
    global $DB;

    $params = [];
    $where = ['deleted = 0'];

    if (!empty($filters['attemptid'])) {
        $where[] = 'attemptid = :attemptid';
        $params['attemptid'] = (int) $filters['attemptid'];
    }
    if (!empty($filters['userid'])) {
        $where[] = 'userid = :userid';
        $params['userid'] = (int) $filters['userid'];
    } else if (array_key_exists('userids', $filters)) {
        $userids = is_array($filters['userids'])
            ? array_values(array_filter(array_map('intval', $filters['userids'])))
            : [];
        if (!$userids) {
            return;
        }
        [$uidinsql, $uidinparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
        $where[] = "userid $uidinsql";
        $params += $uidinparams;
    }
    if (!empty($filters['quizid'])) {
        $where[] = 'quizid = :quizid';
        $params['quizid'] = (int) $filters['quizid'];
    } else if (!empty($filters['quizids']) && is_array($filters['quizids'])) {
        $quizids = array_values(array_filter(array_map('intval', $filters['quizids'])));
        if (!$quizids) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'qid');
        $where[] = "quizid $insql";
        $params += $inparams;
    } else {
        return;
    }

    $wheresql = implode(' AND ', $where);

    foreach (['quizaccess_quizproctoring_ma', 'quizaccess_quizproctoring_da'] as $table) {
        $records = $DB->get_records_select($table, $wheresql, $params);
        foreach ($records as $record) {
            quizaccess_quizproctoring_delete_record_files($record, $table);
        }
        $DB->set_field_select($table, 'deleted', 1, $wheresql, $params);
    }

    $audiorecords = $DB->get_records_select('quizaccess_quizproctoring_au', $wheresql, $params);
    foreach ($audiorecords as $audiorecord) {
        quizaccess_quizproctoring_delete_audio_file($audiorecord);
    }
    $DB->set_field_select('quizaccess_quizproctoring_au', 'deleted', 1, $wheresql, $params);
}

/**
 * Delete every file held for one image row.
 *
 * The named image is removed from the File API and from the legacy directory.
 * An identity document stored against a main-image row is removed as well.
 *
 * @param stdClass $record Image record
 * @param string $tablename Image table the record belongs to
 * @return void
 */
function quizaccess_quizproctoring_delete_record_files($record, $tablename = 'quizaccess_quizproctoring_da') {
    quizaccess_quizproctoring_delete_image_file($record, $tablename);
    if (empty($record->id)) {
        return;
    }
    $context = quizaccess_quizproctoring_image_context($record);
    if (!$context) {
        return;
    }
    $fs = get_file_storage();
    $fs->delete_area_files(
        $context->id,
        'quizaccess_quizproctoring',
        quizaccess_quizproctoring_image_filearea($tablename),
        (int) $record->id
    );
    if ($tablename === 'quizaccess_quizproctoring_ma') {
        $fs->delete_area_files(
            $context->id,
            'quizaccess_quizproctoring',
            'identity',
            (int) $record->id
        );
    }
}

/**
 * Directory that holds recordings written before the audio file area existed.
 *
 * @return string Directory path with a trailing slash
 */
function quizaccess_quizproctoring_audio_dir() {
    global $CFG;
    return $CFG->dataroot . '/quizproctoring/audio/';
}

/**
 * Mime type for a stored recording.
 *
 * @param string $filename Stored file name
 * @return string
 */
function quizaccess_quizproctoring_audio_mimetype($filename) {
    $extension = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
    $types = [
        'webm' => 'audio/webm',
        'm4a' => 'audio/mp4',
        'mp4' => 'audio/mp4',
        'aac' => 'audio/aac',
        'ogg' => 'audio/ogg',
    ];
    return $types[$extension] ?? 'application/octet-stream';
}

/**
 * Whether audioname is a file name we stored, with no directory parts.
 *
 * @param stdClass $record Audio record
 * @return bool
 */
function quizaccess_quizproctoring_audio_is_stored($record) {
    $name = (string) ($record->audioname ?? '');
    return $name !== '' && $name === clean_param($name, PARAM_FILE);
}

/**
 * Write one recording into the audio file area.
 *
 * Falls back to the legacy directory when the File API cannot take the file.
 *
 * @param stdClass $record Audio record, already inserted, with id and audioname
 * @param string $pathname Readable source path, including an upload temp path
 * @return bool Whether the bytes were stored anywhere
 */
function quizaccess_quizproctoring_store_audio_file($record, $pathname) {
    if (!quizaccess_quizproctoring_audio_is_stored($record) || empty($record->id) || !is_readable($pathname)) {
        return false;
    }

    $storage = quizaccess_quizproctoring_image_storage();

    if ($storage === 's3') {
        $content = file_get_contents($pathname);
        $key = quizaccess_quizproctoring_s3_audio_key($record);
        if (
            $content !== false &&
            $key &&
            quizaccess_quizproctoring_s3_put(
                $key,
                $content,
                quizaccess_quizproctoring_audio_mimetype($record->audioname)
            )
        ) {
            if (is_uploaded_file($pathname)) {
                @unlink($pathname);
            }
            return true;
        }
        debugging(
            'quizproctoring: storing audio ' . $record->audioname . ' to S3 failed, falling back to dataroot',
            DEBUG_DEVELOPER
        );
    } else {
        $context = quizaccess_quizproctoring_image_context($record);
        if ($context) {
            try {
                $fs = get_file_storage();
                $existing = $fs->get_file(
                    $context->id,
                    'quizaccess_quizproctoring',
                    QUIZACCESS_QUIZPROCTORING_FILEAREA_AUDIO,
                    (int) $record->id,
                    '/',
                    $record->audioname
                );
                if ($existing) {
                    $existing->delete();
                }
                $fs->create_file_from_pathname([
                    'contextid' => $context->id,
                    'component' => 'quizaccess_quizproctoring',
                    'filearea' => QUIZACCESS_QUIZPROCTORING_FILEAREA_AUDIO,
                    'itemid' => (int) $record->id,
                    'filepath' => '/',
                    'filename' => $record->audioname,
                    'mimetype' => quizaccess_quizproctoring_audio_mimetype($record->audioname),
                    'userid' => (int) ($record->userid ?? 0),
                    'timecreated' => (int) ($record->timecreated ?? time()),
                    'timemodified' => time(),
                ], $pathname);
                return true;
            } catch (Throwable $e) {
                debugging(
                    'quizproctoring: storing audio ' . $record->audioname . ' through the file API failed (' .
                        $e->getMessage() . '), falling back to dataroot',
                    DEBUG_DEVELOPER
                );
            }
        }
    }

    $dir = quizaccess_quizproctoring_audio_dir();
    if (!check_dir_exists($dir, true, true)) {
        return false;
    }
    $destination = $dir . $record->audioname;
    if (is_uploaded_file($pathname)) {
        return move_uploaded_file($pathname, $destination);
    }
    return copy($pathname, $destination);
}

/**
 * The stored file for an audio record, when it is in the File API.
 *
 * @param stdClass $record Audio record
 * @return stored_file|null
 */
function quizaccess_quizproctoring_get_audio_file($record) {
    if (!quizaccess_quizproctoring_audio_is_stored($record) || empty($record->id)) {
        return null;
    }
    $context = quizaccess_quizproctoring_image_context($record);
    if (!$context) {
        return null;
    }
    $file = get_file_storage()->get_file(
        $context->id,
        'quizaccess_quizproctoring',
        QUIZACCESS_QUIZPROCTORING_FILEAREA_AUDIO,
        (int) $record->id,
        '/',
        $record->audioname
    );
    return $file ?: null;
}

/**
 * Absolute path of one recording in the legacy directory, when the name stays inside it.
 *
 * @param stdClass $record Audio record with audioname
 * @return string|null
 */
function quizaccess_quizproctoring_audio_path($record) {
    if (!quizaccess_quizproctoring_audio_is_stored($record)) {
        return null;
    }
    $dir = quizaccess_quizproctoring_audio_dir();
    $path = $dir . $record->audioname;
    if (!is_file($path)) {
        return null;
    }
    $realdir = realpath(rtrim($dir, '/\\'));
    $realpath = realpath($path);
    if (
        $realpath === false ||
        $realdir === false ||
        strpos($realpath, $realdir . DIRECTORY_SEPARATOR) !== 0
    ) {
        return null;
    }
    return $realpath;
}

/**
 * Audio bytes for a record, from wherever they are.
 *
 * @param stdClass $record Audio record
 * @return string|null
 */
function quizaccess_quizproctoring_get_audio_content($record) {
    if (!quizaccess_quizproctoring_audio_is_stored($record)) {
        return null;
    }

    $prefers3 = quizaccess_quizproctoring_image_storage() === 's3';
    $sources = $prefers3 ? ['s3', 'files', 'dataroot'] : ['files', 's3', 'dataroot'];
    foreach ($sources as $source) {
        if ($source === 'files') {
            $file = quizaccess_quizproctoring_get_audio_file($record);
            if ($file) {
                $content = $file->get_content();
                if ($content !== false && $content !== '') {
                    return $content;
                }
            }
            continue;
        }
        if ($source === 's3') {
            $s3key = quizaccess_quizproctoring_s3_audio_key($record);
            if ($s3key) {
                $content = quizaccess_quizproctoring_s3_get($s3key);
                if ($content !== null && $content !== '') {
                    return $content;
                }
            }
            continue;
        }
        $path = quizaccess_quizproctoring_audio_path($record);
        if ($path) {
            $content = file_get_contents($path);
            if ($content !== false && $content !== '') {
                return $content;
            }
        }
    }
    return null;
}

/**
 * Delete one recording from the File API, S3 and the legacy directory.
 *
 * @param stdClass $record Audio record with audioname
 * @return void
 */
function quizaccess_quizproctoring_delete_audio_file($record) {
    $file = quizaccess_quizproctoring_get_audio_file($record);
    if ($file) {
        try {
            $file->delete();
        } catch (Throwable $e) {
            debugging(
                'quizproctoring: deleting audio ' . $record->audioname . ' failed (' . $e->getMessage() . ')',
                DEBUG_DEVELOPER
            );
        }
    }
    if (!empty($record->id)) {
        $context = quizaccess_quizproctoring_image_context($record);
        if ($context) {
            get_file_storage()->delete_area_files(
                $context->id,
                'quizaccess_quizproctoring',
                QUIZACCESS_QUIZPROCTORING_FILEAREA_AUDIO,
                (int) $record->id
            );
        }
    }
    $s3key = quizaccess_quizproctoring_s3_audio_key($record);
    if ($s3key) {
        quizaccess_quizproctoring_s3_delete($s3key);
    }
    $path = quizaccess_quizproctoring_audio_path($record);
    if ($path) {
        @unlink($path);
    }
}

/**
 * Remove every proctoring file this plugin has stored.
 *
 * Used when the plugin is uninstalled. Database tables are dropped by XMLDB.
 *
 * @return void
 */
function quizaccess_quizproctoring_purge_stored_files() {
    global $CFG;
    get_file_storage()->delete_component_files('quizaccess_quizproctoring');
    quizaccess_quizproctoring_s3_purge();
    $dirs = [
        $CFG->dataroot . '/proctorlink',
        rtrim(quizaccess_quizproctoring_audio_dir(), '/\\'),
    ];
    foreach ($dirs as $dir) {
        if (is_dir($dir)) {
            remove_dir($dir);
        }
    }
    $parent = $CFG->dataroot . '/quizproctoring';
    if (is_dir($parent)) {
        $left = array_diff(scandir($parent), ['.', '..']);
        if (!$left) {
            @rmdir($parent);
        }
    }
}

/**
 * Read a request array, including the nested arrays DataTables posts.
 *
 * A flat array is returned by optional_param_array(). order[0][column] is an
 * array of arrays, which that function refuses, so those leaves are cleaned
 * with the same key rules.
 *
 * @param string $name Parameter name
 * @param string $type PARAM constant applied to each leaf
 * @return array
 */
function quizaccess_quizproctoring_optional_request_array(string $name, string $type = PARAM_RAW): array {
    $posted = null;
    if (isset($_POST[$name])) {
        $posted = $_POST[$name];
    } else if (isset($_GET[$name])) {
        $posted = $_GET[$name];
    }
    if (!is_array($posted)) {
        return [];
    }
    foreach ($posted as $value) {
        if (is_array($value)) {
            return quizaccess_quizproctoring_clean_request_array($posted, $type);
        }
    }
    return optional_param_array($name, [], $type);
}

/**
 * Clean a nested request array. Keys that are not parameter names are dropped.
 *
 * @param array $raw Posted array
 * @param string $type PARAM constant applied to each leaf
 * @return array
 */
function quizaccess_quizproctoring_clean_request_array(array $raw, string $type): array {
    $result = [];
    foreach ($raw as $key => $value) {
        if (!preg_match('/^[a-z0-9_-]+$/i', (string) $key)) {
            continue;
        }
        if (is_array($value)) {
            $result[$key] = quizaccess_quizproctoring_clean_request_array($value, $type);
        } else {
            $result[$key] = clean_param($value, $type);
        }
    }
    return $result;
}

/**
 * Log in to the quiz module and return its course module, course and context.
 *
 * @param int $quizid Quiz id
 * @return array Course module, course and module context
 */
function quizaccess_quizproctoring_require_quiz_context(int $quizid): array {
    require_login();
    $cm = get_coursemodule_from_instance('quiz', $quizid, 0, false, MUST_EXIST);
    $course = get_course($cm->course);
    $context = context_module::instance($cm->id);
    require_login($course, true, $cm);
    return [$cm, $course, $context];
}

/**
 * Log in to the quiz module identified by its course-module id.
 *
 * @param int $cmid Course module id
 * @return array Course module, course and module context
 */
function quizaccess_quizproctoring_require_quiz_context_cm(int $cmid): array {
    require_login();
    $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
    $course = get_course($cm->course);
    $context = context_module::instance($cm->id);
    require_login($course, true, $cm);
    return [$cm, $course, $context];
}

/**
 * Require the proctoring report capability in the quiz module context.
 *
 * @param int $quizid Quiz id
 * @return array Course module, course and module context
 */
function quizaccess_quizproctoring_require_report_access(int $quizid): array {
    [$cm, $course, $context] = quizaccess_quizproctoring_require_quiz_context($quizid);
    require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);
    return [$cm, $course, $context];
}

/**
 * Require the proctoring report capability for a quiz course module.
 *
 * @param int $cmid Course module id
 * @return array Course module, course and module context
 */
function quizaccess_quizproctoring_require_report_access_cm(int $cmid): array {
    [$cm, $course, $context] = quizaccess_quizproctoring_require_quiz_context_cm($cmid);
    require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);
    return [$cm, $course, $context];
}

/**
 * Require the caller to be taking this attempt, or to hold a proctoring capability.
 *
 * Students send alerts and warning emails from their own attempt. A proctor
 * reaches the same endpoints for someone else's attempt, and then needs the
 * report or live-proctor capability in that quiz.
 *
 * @param int $attemptid Attempt id
 * @param int $quizid Quiz id
 * @param context $context Quiz module context
 * @param int $posteduserid User id from the request, or 0 when the request does not name one
 * @return stdClass Attempt row
 */
function quizaccess_quizproctoring_require_attempt_actor(
    int $attemptid,
    int $quizid,
    context $context,
    int $posteduserid = 0
): stdClass {
    global $DB, $USER;

    $attempt = $DB->get_record('quiz_attempts', [
        'id' => $attemptid,
        'quiz' => $quizid,
    ], '*', MUST_EXIST);
    if ($posteduserid && (int) $posteduserid !== (int) $attempt->userid) {
        throw new moodle_exception('nopermissions', 'error', '', 'attempt');
    }
    if ((int) $attempt->userid === (int) $USER->id) {
        if (has_capability('mod/quiz:attempt', $context)) {
            require_capability('mod/quiz:attempt', $context);
        } else {
            require_capability('mod/quiz:preview', $context);
        }
    } else if (has_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context)) {
        require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);
    } else {
        require_capability('quizaccess/quizproctoring:quizproctoringonlinestudent', $context);
    }
    return $attempt;
}

/**
 * Open a generated report file after checking the quiz named in its filename.
 *
 * The course-module id is part of the name so a caller cannot pass a quiz they
 * may report on and then download a file that was built for a different one.
 *
 * @param string $filename File name inside the proctoring reports temp directory
 * @return string Absolute path of the file
 */
function quizaccess_quizproctoring_require_temp_report(string $filename): string {
    $filename = clean_param($filename, PARAM_FILE);
    if (!preg_match('/^proctoring_report_(\d+)_/', $filename, $matches)) {
        throw new moodle_exception('filenotfound', 'error');
    }
    quizaccess_quizproctoring_require_report_access_cm((int) $matches[1]);

    $dir = make_temp_directory('quizaccess_quizproctoring/reports');
    $path = $dir . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($path)) {
        throw new moodle_exception('filenotfound', 'error');
    }
    $realdir = realpath($dir);
    $realpath = realpath($path);
    if (
        $realpath === false ||
        $realdir === false ||
        strpos($realpath, $realdir . DIRECTORY_SEPARATOR) !== 0
    ) {
        throw new moodle_exception('filenotfound', 'error');
    }
    return $realpath;
}

/**
 * Serves the quizaccess proctoring files.
 *
 * @param stdClass $course course object
 * @param stdClass $cm course module object
 * @param stdClass $context context object
 * @param string $filearea file area
 * @param array $args extra arguments
 * @param bool $forcedownload whether or not force download
 * @param array $options additional options affecting the file serving
 * @return bool false if file not found, does not return if found - justsend the file
 */
function quizaccess_quizproctoring_pluginfile(
    $course,
    $cm,
    $context,
    $filearea,
    $args,
    $forcedownload,
    array $options = []
) {
    global $DB;

    // This component is not a module, so pluginfile.php performs no login or
    // ...capability check before calling here. Identity documents are the only
    // ...files this serves, and only a user who can view the proctoring report.
    if ($context->contextlevel != CONTEXT_MODULE || empty($cm) || $cm->modname !== 'quiz') {
        return false;
    }
    require_login($course, true, $cm);
    require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

    $itemid = array_shift($args);
    $filename = array_pop($args);

    if (!$args) {
        $filepath = '/';
    } else {
        $filepath = '/' . implode('/', $args) . '/';
    }
    // Captured frames stay refused. The report pages inline them after their
    // ...own access checks. Only the identity document is fetched by URL.
    if ($filearea !== 'identity') {
        return false;
    }
    $proctoringimage = $DB->get_record('quizaccess_quizproctoring_ma', ['id' => $itemid]);
    if (!$proctoringimage || (int) $proctoringimage->quizid !== (int) $cm->instance) {
        return false;
    }
    // Capability alone is not enough under separate groups — match the report
    // pages and refuse identity files for students the viewer cannot see.
    $canview = quizaccess_quizproctoring_can_view_student_report(
        $cm,
        $course,
        $context,
        (int) $proctoringimage->userid
    );
    if (!$canview) {
        return false;
    }

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'quizaccess_quizproctoring', $filearea, $itemid, $filepath, $filename);
    if (!$file) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Camera and microphone warnings.
 *
 * These alert the student and count towards the warning threshold on any quiz
 * that uses the webcam. Leaving a device off can finish the attempt.
 *
 * @return array Status strings
 */
function quizaccess_quizproctoring_device_statuses() {
    return [
        QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED,
        QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED,
        QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED,
    ];
}

/**
 * Face alerts governed by Count face track alerts.
 *
 * @return array Status strings
 */
function quizaccess_quizproctoring_face_alert_statuses() {
    return array_values(array_unique(array_merge(
        array_diff(
            quizaccess_quizproctoring_webcam_statuses(),
            quizaccess_quizproctoring_device_statuses()
        ),
        [
            QUIZACCESS_QUIZPROCTORING_LEFTMOVEDETECTED,
            QUIZACCESS_QUIZPROCTORING_RIGHTMOVEDETECTED,
        ]
    )));
}

/**
 * Violation statuses that can only come from a webcam or microphone.
 *
 * Nothing in a screen-sharing-only attempt can produce one, so they are refused
 * when reported and left out of that quiz's reports. Both spellings of the eye
 * check are listed: the browser sends one and the stored row carries the other.
 *
 * @return array Status strings
 */
function quizaccess_quizproctoring_webcam_statuses() {
    return [
        QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED,
        QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED,
        QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED,
        QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED,
        QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED,
        QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED,
        QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED,
        QUIZACCESS_QUIZPROCTORING_OBJECTDETECTED,
        QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED,
        'eyesnotopen',
    ];
}

/**
 * Statuses that count towards the warning threshold for a quiz.
 *
 * A teacher can hold the threshold to tab switches, to webcam alerts, or keep
 * both. Quizzes saved before this setting existed have both flags at 1, which is
 * what they always did: every alert counted. Alerts that are not counted are
 * still recorded and still warn the student; they simply never end the attempt.
 *
 * An empty list means nothing counts. The settings form refuses to save that
 * while a threshold is set, so it can only arise from a hand-edited row.
 *
 * @param stdClass|false|null $settings Row from quizaccess_quizproctoring
 * @return array Status strings
 */
function quizaccess_quizproctoring_counted_statuses($settings) {
    $mode = quizaccess_quizproctoring_session_mode($settings);
    $counttab = !isset($settings->warn_on_tabswitch) || !empty($settings->warn_on_tabswitch);
    // Face alerts only happen during the exam in Verify live. Monitor records
    // ...tab and focus. Verify later checks faces after the exam, not as warnings.
    $countface = $mode === 'verify_live'
        && (!isset($settings->warn_on_facetrack) || !empty($settings->warn_on_facetrack));

    $statuses = [];
    if ($counttab) {
        // Focus (split screen) is stored and shown, and it does not spend a
        // ...warning. Only leaving the quiz tab moves the threshold.
        $statuses[] = QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED;
    }
    // Camera and microphone alerts are stored in every webcam mode, but only
    // Verify later and Verify live spend a warning on them. Monitor tracks tab
    // ...and focus; device warnings must not move its threshold.
    if ($mode !== 'monitor' && empty($settings->screenshareonly)) {
        $statuses = array_merge($statuses, quizaccess_quizproctoring_device_statuses());
    }
    if ($countface) {
        // Head-turn alerts are read from the webcam as well, so they belong with
        // ...the rest of the webcam group rather than on their own.
        $statuses = array_merge($statuses, quizaccess_quizproctoring_face_alert_statuses());
    }
    return array_values(array_unique($statuses));
}

/**
 * Count the alerts already stored for an attempt that reach the threshold.
 *
 * @param stdClass|false|null $settings Row from quizaccess_quizproctoring
 * @param int $userid User id
 * @param int $quizid Quiz id
 * @param int $attemptid Attempt id
 * @return int Number of counted alerts
 */
function quizaccess_quizproctoring_count_alerts($settings, $userid, $quizid, $attemptid) {
    global $DB;

    $counted = quizaccess_quizproctoring_counted_statuses($settings);
    if (empty($counted)) {
        return 0;
    }

    [$insql, $params] = $DB->get_in_or_equal($counted, SQL_PARAMS_NAMED, 'status');
    $params += [
        'userid' => $userid,
        'quizid' => $quizid,
        'attemptid' => $attemptid,
        'image_status' => 'A',
    ];
    $sql = "SELECT COUNT(1) FROM {quizaccess_quizproctoring_da}
             WHERE userid = :userid AND quizid = :quizid AND attemptid = :attemptid
               AND deleted = 0 AND image_status = :image_status AND status $insql";
    return (int) $DB->count_records_sql($sql, $params);
}

/**
 * Whether this browser is a phone or tablet.
 *
 * Screen sharing is desktop only. The same pattern is used in add_camera.js,
 * so the preflight text and the share prompt agree about the device.
 *
 * @return bool
 */
function quizaccess_quizproctoring_is_mobile_device() {
    $ua = core_useragent::get_user_agent_string();
    return (bool) preg_match('/Mobi|Android|iPhone|iPad|iPod|Opera Mini|IEMobile|WPDesktop/i', $ua);
}

/**
 * Whether this quiz requires Safe Exam Browser.
 *
 * Uses Moodle's quizaccess_seb setting when that plugin is installed. Screen
 * sharing is not available in SEB, so callers force it off when this is true.
 *
 * @param int $quizid Quiz id
 * @return bool
 */
function quizaccess_quizproctoring_quiz_requires_seb($quizid) {
    global $DB;
    static $cache = [];
    static $tableexists = null;

    $quizid = (int) $quizid;
    if ($quizid <= 0) {
        return false;
    }
    if (array_key_exists($quizid, $cache)) {
        return $cache[$quizid];
    }
    if ($tableexists === null) {
        $tableexists = $DB->get_manager()->table_exists('quizaccess_seb_quizsettings');
    }
    if (!$tableexists) {
        $cache[$quizid] = false;
        return false;
    }
    $value = $DB->get_field('quizaccess_seb_quizsettings', 'requiresafeexambrowser', ['quizid' => $quizid]);
    $cache[$quizid] = !empty($value);
    return $cache[$quizid];
}

/**
 * Whether submitted quiz form data requires Safe Exam Browser.
 *
 * Prefers the live seb_requiresafeexambrowser field so a teacher toggling SEB
 * on the same save is respected, then falls back to the stored quiz setting.
 *
 * @param stdClass|array $quiz Submitted quiz settings
 * @return bool
 */
function quizaccess_quizproctoring_form_requires_seb($quiz) {
    if (is_array($quiz)) {
        $quiz = (object) $quiz;
    }
    if (isset($quiz->seb_requiresafeexambrowser)) {
        return (int) $quiz->seb_requiresafeexambrowser !== 0;
    }
    if (!empty($quiz->instance)) {
        return quizaccess_quizproctoring_quiz_requires_seb($quiz->instance);
    }
    if (!empty($quiz->id)) {
        return quizaccess_quizproctoring_quiz_requires_seb($quiz->id);
    }
    return false;
}

/**
 * Whether screen-sharing-only mode applies for this quiz right now.
 *
 * False when Safe Exam Browser is required, even if the stored flag is on.
 *
 * @param int $quizid Quiz id
 * @return bool
 */
function quizaccess_quizproctoring_screenshare_only_enabled($quizid) {
    global $DB;
    $settings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => (int) $quizid])
    );
    return !empty($settings->screenshareonly);
}

/**
 * Quiz proctoring settings as they apply while an attempt runs.
 *
 * Upload ID, student video preview, store-all-images, email threshold, recipient
 * role and demo video link are site settings, so their values always come from
 * plugin config rather than the quiz row.
 *
 * Screen sharing only uses neither the webcam nor the microphone, so everything
 * that depends on them is off for as long as it is on. Applied when the settings
 * are read rather than when they are saved: a quiz switched back to using the
 * webcam then still has the teacher's own choices, instead of the zeroes an
 * earlier save would have left behind.
 *
 * Screen sharing is also forced off when the quiz requires Safe Exam Browser,
 * even if the stored enablescreenshare flag is still on.
 *
 * @param stdClass|false|null $settings Row from quizaccess_quizproctoring
 * @return stdClass|false|null The row to act on, unchanged unless screen sharing only
 */
function quizaccess_quizproctoring_effective_settings($settings) {
    if (empty($settings)) {
        return $settings;
    }

    $settings = clone $settings;

    // Site-wide: these left the quiz form for plugin admin settings.
    // Defaults match settings.php: upload ID No; store-all-images and student video Yes.
    $storeall = get_config('quizaccess_quizproctoring', 'storeallimages');
    $uploadid = get_config('quizaccess_quizproctoring', 'enableuploadidentity');
    $studentvideo = get_config('quizaccess_quizproctoring', 'enablestudentvideo');
    $emailthreshold = get_config('quizaccess_quizproctoring', 'warning_email_threshold');
    $emailrole = get_config('quizaccess_quizproctoring', 'warning_email_trigger_role');
    $videolink = get_config('quizaccess_quizproctoring', 'proctoringvideo_link');
    $settings->storeallimages = ($storeall === false) ? 1 : (int) $storeall;
    $settings->enableuploadidentity = ($uploadid === false) ? 0 : (int) $uploadid;
    $settings->enablestudentvideo = ($studentvideo === false) ? 1 : (int) $studentvideo;
    $settings->warning_email_threshold = ($emailthreshold === false) ? 0 : (int) $emailthreshold;
    $settings->warning_email_trigger_role = ($emailrole === false) ? 0 : (int) $emailrole;
    $settings->proctoringvideo_link = ($videolink === false) ? '' : (string) $videolink;

    $quizid = (int) ($settings->quizid ?? 0);
    if (
        $quizid &&
        quizaccess_quizproctoring_quiz_requires_seb($quizid) &&
        (!empty($settings->enablescreenshare) || !empty($settings->screenshareonly))
    ) {
        $settings->enablescreenshare = 0;
        $settings->screenshareonly = 0;
    }

    // Live proctoring (and its Terminated report column) only applies in Verify live.
    if (quizaccess_quizproctoring_session_mode($settings) !== 'verify_live') {
        $settings->enableteacherproctor = 0;
    }

    if (empty($settings->screenshareonly)) {
        return $settings;
    }

    $off = [
        // Webcam.
        'storeallimages',
        'enableuploadidentity',
        'enableprofilematch',
        'enablestudentvideo',
        'enableeyecheck',
        'enableeyecheckreal',
        'enableobjectdetect',
        // Live proctoring streams the webcam.
        'enableteacherproctor',
        // Microphone.
        'enablerecordaudio',
        // Hidden in the quiz form, so a stored value must not still act.
        // ...warning_threshold and warn_on_tabswitch stay: a tab switch is still a
        // ...tab switch without a webcam. Face tracking is not, and the quiz form
        // ...saves that checkbox as No.
        'warn_on_facetrack',
        'warning_email_threshold',
    ];
    foreach ($off as $field) {
        if (property_exists($settings, $field)) {
            $settings->$field = 0;
        }
    }
    return $settings;
}

/**
 * Count a screen-sharing-only attempt as a session.
 *
 * These attempts send no images, and the validation log is the only thing that
 * counts a session, so the attempt is logged once with a static value in place
 * of both images. Remembered in the session so later pages of the attempt do not
 * call again. A repeat would be harmless anyway, as sessions are counted once per
 * attempt.
 *
 * @param int $userid user id
 * @param int $quizid quiz id
 * @param int $attemptid attempt id
 * @return void
 */
function quizaccess_quizproctoring_count_screenshareonly_session($userid, $quizid, $attemptid) {
    global $SESSION;
    if (empty($attemptid)) {
        return;
    }
    // A paused session stores nothing through /validate. The attempt itself
    // ...was already opened with /create-session.
    if (!quizaccess_quizproctoring_should_analyse_attempt($attemptid)) {
        return;
    }
    if (!empty($SESSION->proctorlinkscreenshareonlycounted[$attemptid])) {
        return;
    }
    $imagedata = [
        'primary' => QUIZACCESS_QUIZPROCTORING_SCREENSHAREONLY,
        'target' => QUIZACCESS_QUIZPROCTORING_SCREENSHAREONLY,
        'type' => QUIZACCESS_QUIZPROCTORING_SCREENSHAREONLY,
    ];
    try {
        // Short timeout: this runs while the attempt page renders.
        $response = \quizaccess_quizproctoring\api::proctor_image_api($imagedata, $userid, $quizid, $attemptid, 5);
    } catch (\Throwable $e) {
        $response = false;
    }
    // Remember only once the service answered, so an unreachable service is
    // ...retried on the next page of the attempt.
    if ($response !== false) {
        if (empty($SESSION->proctorlinkscreenshareonlycounted)) {
            $SESSION->proctorlinkscreenshareonlycounted = [];
        }
        $SESSION->proctorlinkscreenshareonlycounted[$attemptid] = true;
    }
}

/**
 * Ticket the attempt page needs to upload frames as they are captured.
 *
 * Verify later gets one from /create-session, sends each frame to S3, and
 * keeps a copy in Moodle. Monitor keeps frames in Moodle only. Verify live
 * does not upload this way.
 * An empty token still starts the attempt; those frames are not uploaded.
 *
 * @param int $quizid Quiz id
 * @param int $attemptid Attempt id, or 0 before one exists
 * @return array Screen-ok interval, ingest base, session id, token, direct-frame flag
 */
function quizaccess_quizproctoring_frame_upload_params(int $quizid, int $attemptid): array {
    global $DB, $USER;

    $settings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
    );
    $directframes = quizaccess_quizproctoring_session_mode($settings) === 'verify_later' ? 1 : 0;
    $uploadbase = '';
    $uploadsessionid = '';
    $uploadtoken = '';
    if ($directframes && $attemptid) {
        $mainrow = quizaccess_quizproctoring_get_main_proctor($USER->id, $quizid, $attemptid);
        if (
            $mainrow && !empty($mainrow->uploadtoken) && !empty($mainrow->uploadsessionid) &&
            (empty($mainrow->uploadexpires) || (int) $mainrow->uploadexpires > time())
        ) {
            $uploadbase = \quizaccess_quizproctoring\api::ingest_base();
            $uploadsessionid = $mainrow->uploadsessionid;
            $uploadtoken = $mainrow->uploadtoken;
        }
    }
    return [
        (int) get_config('quizaccess_quizproctoring', 'screenok_interval'),
        $uploadbase,
        $uploadsessionid,
        $uploadtoken,
        $directframes,
    ];
}

/**
 * Camera start on page
 *
 * @param int $cmid course module id
 * @param int $attemptid attempt id
 * @param int $quizid quiz id
 */
function quizproctoring_camera_task($cmid, $attemptid, $quizid) {
    global $DB, $PAGE, $OUTPUT, $USER, $COURSE, $SESSION;

    // When the attempt page loads inside the proctoring shell iframe, skip all heavy
    // DB work and camera initialisation — the parent frame already owns the stream
    // (works for both live and non-live proctoring).
    // Before the iframe shortcut below: after preflight the attempt page is
    // ...loaded inside the proctoring shell iframe, so that is where the count has
    // ...to happen. Effective settings so a stored screenshare-only flag is ignored
    // ...when Safe Exam Browser is required.
    $quizaproctoring = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
    );
    $screenshareonly = (int) ($quizaproctoring->screenshareonly ?? 0);
    if ($screenshareonly && !empty($attemptid)) {
        quizaccess_quizproctoring_count_screenshareonly_session($USER->id, $quizid, $attemptid);
    }

    $fetchdest = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '';
    if ($fetchdest === 'iframe') {
        // Still bind the main identity row (attemptid=0) to this attempt.
        // Without this, reviewattempts.php finds nothing (JOIN on attemptid).
        if (!empty($attemptid)) {
            quizaccess_quizproctoring_get_main_proctor($USER->id, $quizid, $attemptid);
        }
        // The quiz iframe does not capture. It does hold the upload ticket,
        // ...which the parent shell reads before it starts the capture loop.
        $frameupload = quizaccess_quizproctoring_frame_upload_params((int) $quizid, (int) $attemptid);
        if (!empty($attemptid)) {
            $PAGE->requires->js_call_amd('quizaccess_quizproctoring/tab_session', 'init', [
                (int) $cmid,
                (int) $attemptid,
            ]);
        }
        $PAGE->requires->js_call_amd('quizaccess_quizproctoring/add_camera', 'init', array_merge([
            (int) $cmid,
            false,
            true,
            (int) $attemptid,
            false,
            (int) $quizid,
            0,
            '',
            0,
            '',
            '',
            0,
            0,
            0,
            quizaccess_quizproctoring_capture_interval($quizaproctoring),
            0,
            (int) $USER->id,
            '',
            null,
            0,
            0,
            0,
            (int) $screenshareonly,
            1,
            0,
        ], $frameupload, [
            quizaccess_quizproctoring_session_mode($quizaproctoring),
        ]));
        return;
    }

    // Update main image attempt id as soon as user landed on attempt page.
    $user = $DB->get_record('user', ['id' => $USER->id], '*', MUST_EXIST);
    $warningsleft = 0;
    $plugin = core_plugin_manager::instance()->get_plugin_info('quizaccess_quizproctoring');
    $SESSION->proctorlink_version = $plugin->release;
    set_config('proctorlink_version', $plugin->release, 'quizaccess_quizproctoring');

    $proctoringgrouping = $DB->get_record('groupings', ['name' => 'proctoring', 'courseid' => $COURSE->id]);
    $usergroup = '';

    if ($proctoringgrouping) {
        $sql = "SELECT g.name
                FROM {groups} g
                JOIN {groupings_groups} gg ON g.id = gg.groupid
                JOIN {groups_members} gm ON g.id = gm.groupid
                WHERE gg.groupingid = :groupingid
                AND gm.userid = :userid";
        $usergroup = $DB->get_field_sql($sql, ['groupingid' => $proctoringgrouping->id, 'userid' => $USER->id]);
    }

    if (isset($quizaproctoring->warning_threshold) && $quizaproctoring->warning_threshold != 0) {
        // Remaining, not the original setting. A main image used to force the
        // ...full threshold back into the page, and the countdown then stayed at
        // ...zero after any earlier alert had cleared the local copy.
        $warningsleft = max(0, (int) $quizaproctoring->warning_threshold -
            quizaccess_quizproctoring_count_alerts($quizaproctoring, $user->id, $quizid, $attemptid));
    }
    $fullname = $user->id . '-' . $user->firstname . ' ' . $user->lastname;
    $securewindow = $DB->get_record('quiz', ['id' => $quizid]);

    $detectionval = null;
    if ($attemptid) {
        $attemptrecord = $DB->get_record('quizaccess_quizproctoring_ma', [
            'userid' => $USER->id,
            'quizid' => $quizid,
            'attemptid' => $attemptid,
            'image_status' => 'M',
        ], 'iseyecheck');
        if ($attemptrecord && isset($attemptrecord->iseyecheck)) {
            $detectionval = $attemptrecord->iseyecheck;
        }
    }

    if ($detectionval === null) {
        $quizspecific = get_user_preferences('eye_detection', null, $USER->id);
        if ($quizspecific !== null) {
            $detectionval = $quizspecific;
        } else {
            $globaldetectionval = get_user_preferences('eye_detection_global', null, $USER->id);
            $detectionval = $globaldetectionval;
        }
    }
    $studenthexstring = get_config('quizaccess_quizproctoring', 'quizproctoringhexstring');
    if (!empty($quizaproctoring->enablerecordaudio)) {
        $PAGE->requires->js_call_amd('quizaccess_quizproctoring/audiorecord', 'init');
    }
    $warningemailthreshold = isset($quizaproctoring->warning_email_threshold) ? (int)$quizaproctoring->warning_email_threshold : 0;
    $PAGE->requires->js_call_amd('quizaccess_quizproctoring/add_camera', 'init', array_merge([
        (int) $cmid,
        false,
        true,
        (int) $attemptid,
        false,
        (int) $quizid,
        (int) $quizaproctoring->enableeyecheckreal,
        (string) $studenthexstring,
        (int) $quizaproctoring->enableteacherproctor,
        (string) $securewindow->browsersecurity,
        (string) $fullname,
        (int) $quizaproctoring->enablestudentvideo,
        (int) $quizaproctoring->enablerecordaudio,
        (int) $quizaproctoring->enableobjectdetect,
        quizaccess_quizproctoring_capture_interval($quizaproctoring),
        (int) $warningsleft,
        (int) $USER->id,
        (string) $usergroup,
        $detectionval === null ? null : (int) $detectionval,
        $warningemailthreshold,
        (int) $quizaproctoring->storeallimages,
        (int) ($quizaproctoring->enablescreenshare ?? 0),
        (int) $screenshareonly,
        (int) ($quizaproctoring->warn_on_tabswitch ?? 1),
        quizaccess_quizproctoring_session_mode($quizaproctoring) === 'verify_live'
            ? (int) ($quizaproctoring->warn_on_facetrack ?? 1) : 0,
    ], quizaccess_quizproctoring_frame_upload_params((int) $quizid, (int) $attemptid), [
        quizaccess_quizproctoring_session_mode($quizaproctoring),
    ]));
    if (!empty($attemptid)) {
        $PAGE->requires->js_call_amd('quizaccess_quizproctoring/tab_session', 'init', [
            (int) $cmid,
            (int) $attemptid,
        ]);
    }
    $PAGE->requires->strings_for_js([
        'tabwarning',
        'tabwarningoneleft',
        'tabwarningmultiple',
        'splitscreenwarning',
        'splitscreenwarningoneleft',
        'splitscreenwarningmultiple',
        'splitscreennudge',
        'warningsleft',
        'warning',
        'warnings',
        'nomicrophonedisabled',
        'nocameradisabled',
        'nocameradetected',
        'nocameradetectedm',
        'screenshareprompt',
        'screensharepromptbody',
        'screensharebutton',
        'screensharetabrejected',
        'screensharewindowrejected',
        'screensharenotsupported',
        'screensharefailed',
        'attemptopenedelsewhere',
        'attemptopenedelsewheretitle',
    ], 'quizaccess_quizproctoring');
}

/**
 * Whether this stored image is a shared-screen still rather than a webcam frame.
 *
 * Tab-switch and split-screen warnings carry the same kind of still. So do the
 * periodic "on the attempt page" captures and the unchanged-screen records.
 * Those have to stay readable in the report, so they use the screen size as well.
 *
 * @param string $status Image status
 * @return bool
 */
function quizaccess_quizproctoring_is_screen_still($status) {
    return in_array($status, [
        QUIZACCESS_QUIZPROCTORING_AWAYSCREENSHOT,
        QUIZACCESS_QUIZPROCTORING_SCREENOK,
        QUIZACCESS_QUIZPROCTORING_SCREENSAME,
        QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED,
        QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED,
    ], true);
}

/**
 * Compress image data to target size (15-20KB) while preserving quality for proctoring analysis.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @param string $imagedata Binary image data
 * @param int $targetsize Target size in bytes (default 17500 = ~17.5KB)
 * @param int $maxwidth Maximum stored image width in pixels
 * @param int $maxheight Maximum stored image height in pixels
 * @param int $minquality Lowest JPEG quality to accept before keeping the image over the target size
 * @return string|false Compressed JPEG image data or false on failure
 */
function quizproctoring_compress_image($imagedata, $targetsize = 17500, $maxwidth = 320, $maxheight = 240, $minquality = 40) {
    // Check if GD extension is available.
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        return false;
    }

    // Create image resource from binary data.
    $sourceimage = @imagecreatefromstring($imagedata);
    if (!$sourceimage) {
        return false;
    }

    // Get original dimensions.
    $width = imagesx($sourceimage);
    $height = imagesy($sourceimage);

    // Calculate optimal dimensions for stored proctoring images.
    if ($width > $maxwidth || $height > $maxheight) {
        $ratio = min($maxwidth / $width, $maxheight / $height);
        $newwidth = (int)($width * $ratio);
        $newheight = (int)($height * $ratio);
    } else {
        $newwidth = $width;
        $newheight = $height;
    }

    // Create resized image if needed.
    if ($newwidth !== $width || $newheight !== $height) {
        $resizedimage = imagecreatetruecolor($newwidth, $newheight);
        // Convert palette images to truecolor for better quality.
        // imagepalettetotruecolor converts in place and returns bool — do not
        // assign the result over the image handle.
        if (!imageistruecolor($sourceimage) && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($sourceimage);
        }
        imagecopyresampled($resizedimage, $sourceimage, 0, 0, 0, 0, $newwidth, $newheight, $width, $height);
        imagedestroy($sourceimage);
        $sourceimage = $resizedimage;
    }

    // Binary search for optimal quality to hit target size.
    $minquality = max(40, min(85, (int) $minquality));
    $maxquality = 85;
    $bestquality = 70;
    $bestdata = null;
    $bestsize = PHP_INT_MAX;

    // Try to find quality that gets us close to target size.
    for ($quality = $maxquality; $quality >= $minquality; $quality -= 5) {
        ob_start();
        imagejpeg($sourceimage, null, $quality);
        $compressed = ob_get_clean();
        $size = strlen($compressed);

        if ($size <= $targetsize) {
            // We found a quality that meets our target.
            imagedestroy($sourceimage);
            return $compressed;
        }

        // Track the closest match.
        if ($size < $bestsize && $size > $targetsize * 0.8) {
            $bestsize = $size;
            $bestquality = $quality;
            $bestdata = $compressed;
        }
    }

    // If we couldn't hit target, use the best we found.
    if ($bestdata !== null) {
        imagedestroy($sourceimage);
        return $bestdata;
    }

    // Fallback: stay at the caller's quality floor when even that is over the target.
    ob_start();
    imagejpeg($sourceimage, null, $minquality);
    $compressed = ob_get_clean();
    imagedestroy($sourceimage);
    return $compressed;
}

/**
 * Review-page payload after the warning threshold finishes an attempt.
 *
 * @param int $attemptid Attempt id
 * @return array JSON payload with redirect url
 */
function quizproctoring_autosubmit_redirect_payload($attemptid) {
    $attemptobj = quiz_attempt::create($attemptid);
    return [
        'status' => 'true',
        'redirect' => true,
        'msg' => get_string('autosubmit', 'quizaccess_quizproctoring'),
        'url' => $attemptobj->review_url()->out(false),
    ];
}

/**
 * Finish an in-progress attempt because the warning threshold was reached.
 *
 * @param int $userid User id
 * @param int $quizid Quiz id
 * @param int $attemptid Attempt id
 * @return array JSON payload with redirect url
 */
function quizproctoring_autosubmit_attempt($userid, $quizid, $attemptid) {
    global $DB;

    $attemptobj = quiz_attempt::create($attemptid);
    // Record the real reason before finish fires attempt_submitted, which
    // ...would otherwise close the session as an ordinary submit. The first end wins.
    quizaccess_quizproctoring_close_attempt_session($attemptid, 'terminated');
    if ($attemptobj->get_state() === quiz_attempt::IN_PROGRESS) {
        $attemptobj->process_finish(time(), false);
    }
    $autosubmitdata = quizaccess_quizproctoring_get_main_proctor($userid, $quizid, $attemptid);
    if ($autosubmitdata && empty($autosubmitdata->isautosubmit)) {
        $autosubmitdata->isautosubmit = 1;
        $DB->update_record('quizaccess_quizproctoring_ma', $autosubmitdata);
    }
    return quizproctoring_autosubmit_redirect_payload($attemptid);
}

/**
 * Store a proctoring image and send the auto-submit redirect when the threshold is hit.
 *
 * quizproctoring_storeimage() throws quizproctoring_autosubmit_exception once the
 * counted warnings reach the threshold. Callers that only echo a success flag
 * would otherwise hide that redirect from the attempt page.
 *
 * @param string $data User image in base64 format
 * @param int $cmid Course module id
 * @param int $attemptid Attempt id
 * @param int $quizid Quiz id
 * @param boolean $mainimage Main image flag
 * @param string $status Status string
 * @param string $response Response string
 * @param boolean $storeallimg Store all images flag
 * @return void
 */
function quizproctoring_ajax_storeimage(
    $data,
    $cmid,
    $attemptid,
    $quizid,
    $mainimage,
    $status = '',
    $response = '',
    $storeallimg = false
) {
    try {
        $wait = quizproctoring_storeimage(
            $data,
            $cmid,
            $attemptid,
            $quizid,
            $mainimage,
            $status,
            $response,
            $storeallimg
        );
        // The picture was inside the configured interval. Tell the browser how
        // ...long is left so it waits out that remainder instead of another full gap.
        if (is_int($wait) && $wait > 0) {
            throw new \quizaccess_quizproctoring\ajax_result([
                'success' => 1,
                'intervalwait' => $wait,
            ]);
        }
    } catch (quizproctoring_autosubmit_exception $e) {
        throw new \quizaccess_quizproctoring\ajax_result($e->redirectpayload);
    }
}

/**
 * Seconds between webcam interval captures.
 *
 * The quiz setting wins when it is set. Otherwise the site time-interval
 * setting applies, so a quiz saved without one still follows the plugin.
 *
 * @param stdClass|false|null $settings Quiz proctoring settings
 * @return int Seconds, or 0 when neither source is set
 */
function quizaccess_quizproctoring_capture_interval($settings): int {
    $interval = 0;
    if (!empty($settings) && isset($settings->time_interval)) {
        $interval = (int) $settings->time_interval;
    }
    if ($interval <= 0) {
        $interval = (int) get_config('quizaccess_quizproctoring', 'img_check_time');
    }
    return max(0, $interval);
}

/**
 * How long until the next interval capture of this kind may be stored.
 *
 * Webcam snapshots use the quiz time interval. Stills that show the quiz is
 * still on screen use the site screen-capture interval. Warnings are not
 * interval captures and always return 0.
 *
 * @param int $quizid Quiz id
 * @param int $attemptid Attempt id
 * @param string $status Image status about to be stored
 * @param stdClass|false|null $settings Quiz proctoring settings
 * @return int Seconds to wait, or 0 when the capture should be stored now
 */
function quizaccess_quizproctoring_interval_capture_wait(
    int $quizid,
    int $attemptid,
    string $status,
    $settings
): int {
    global $DB, $USER;

    $screenok = $status === QUIZACCESS_QUIZPROCTORING_SCREENOK;
    if ($screenok) {
        $interval = (int) get_config('quizaccess_quizproctoring', 'screenok_interval');
    } else if (
        $status === '' ||
        $status === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING ||
        $status === QUIZACCESS_QUIZPROCTORING_NOTPROCTORED
    ) {
        $interval = quizaccess_quizproctoring_capture_interval($settings);
    } else {
        return 0;
    }
    if ($interval <= 0 || $attemptid <= 0) {
        return 0;
    }

    if ($screenok) {
        $last = $DB->get_field_sql(
            "SELECT MAX(timecreated)
               FROM {quizaccess_quizproctoring_da}
              WHERE userid = :userid AND quizid = :quizid AND attemptid = :attemptid
                AND deleted = 0 AND status = :status",
            [
                'userid' => $USER->id,
                'quizid' => $quizid,
                'attemptid' => $attemptid,
                'status' => QUIZACCESS_QUIZPROCTORING_SCREENOK,
            ]
        );
    } else {
        $last = $DB->get_field_sql(
            "SELECT MAX(timecreated)
               FROM {quizaccess_quizproctoring_da}
              WHERE userid = :userid AND quizid = :quizid AND attemptid = :attemptid
                AND deleted = 0 AND image_status <> 'M'
                AND (status = '' OR status IS NULL OR status = :pending OR status = :notproctored)",
            [
                'userid' => $USER->id,
                'quizid' => $quizid,
                'attemptid' => $attemptid,
                'pending' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
                'notproctored' => QUIZACCESS_QUIZPROCTORING_NOTPROCTORED,
            ]
        );
    }
    if (!$last) {
        // The first on-screen still waits out one full interval from the
        // ...start of the attempt, the same gap as every still after it.
        if ($screenok) {
            $started = (int) $DB->get_field('quiz_attempts', 'timestart', ['id' => $attemptid]);
            if ($started > 0) {
                $elapsed = time() - $started;
                if ($elapsed < $interval) {
                    return $interval - $elapsed;
                }
            }
        }
        return 0;
    }
    $elapsed = time() - (int) $last;
    if ($elapsed >= $interval) {
        return 0;
    }
    return $interval - $elapsed;
}

/**
 * Proctoring images store.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @param string $data User image in base64 format
 * @param int $cmid Course module id
 * @param int $attemptid Attempt id
 * @param int $quizid Quiz id
 * @param boolean $mainimage Main image flag
 * @param string $status Status string
 * @param string $response Response string
 * @param boolean $storeallimg Store all images flag
 * @return int|null Seconds until another interval capture may be stored, otherwise null
 */
function quizproctoring_storeimage(
    $data,
    $cmid,
    $attemptid,
    $quizid,
    $mainimage,
    $status = '',
    $response = '',
    $storeallimg = false
) {
    global $CFG, $USER, $DB, $COURSE;
    $quizaccessquizproctoring = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
    );

    // Webcam interval shots and "quiz still on screen" stills follow their
    // ...configured interval. Warning images are stored immediately.
    if (!$mainimage) {
        $wait = quizaccess_quizproctoring_interval_capture_wait(
            (int) $quizid,
            (int) $attemptid,
            (string) $status,
            $quizaccessquizproctoring
        );
        if ($wait > 0) {
            return $wait;
        }
    }

    // When the client signals camera/microphone being manually disabled
    // (and no image was sent), store configured fallback icon as evidence.
    if (
        empty($data) &&
        (
            $status === QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED ||
            $status === QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED ||
            $status === 'nocameradetectedm'
        )
    ) {
        $pixfile = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/' .
            ($status === QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED ? 'cameradisabled.png' : 'nocamera.png');
        if (file_exists($pixfile)) {
            $pixbytes = file_get_contents($pixfile);
            if ($pixbytes !== false) {
                $data = 'data:image/png;base64,' . base64_encode($pixbytes);
            }
        }
    } else if (empty($data) && $status === QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED) {
        $pixfile = $CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/pix/microphonedisabled.png';
        if (file_exists($pixfile)) {
            $pixbytes = file_get_contents($pixfile);
            if ($pixbytes !== false) {
                $data = 'data:image/png;base64,' . base64_encode($pixbytes);
            }
        }
    }
    // We are all good, store the image. A Verify later frame keeps its upload
    // ...sequence in the name, so a later verdict can find this exact picture.
    if (
        $data &&
        $status === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING &&
        ctype_digit((string) $response) &&
        (int) $response > 0
    ) {
        $imagename = 'p' . (int) $attemptid . '_' . (int) $response . '.jpg';
        if (strlen($imagename) >= QUIZACCESS_QUIZPROCTORING_IMAGE_NAME_MAX) {
            $imagename = $USER->id . "_" . $attemptid . "_" . $quizid . "_" . time() . '_image.jpg';
        }
    } else if ($data) {
        $imagename = $USER->id . "_" . $attemptid . "_" . $quizid . "_" . time() . '_image.jpg';
    } else {
        $imagename = '';
    }
    $record = new stdClass();
    $record->userid = $USER->id;
    $record->quizid = $quizid;
    $record->timecreated = time();
    $record->userimg = $imagename;
    $record->attemptid = $attemptid;
    $record->status = $status;
    $record->image_status = 'A';
    $record->timemodified = time();
    $record->response = $response;
    $id = $DB->insert_record('quizaccess_quizproctoring_da', $record);

    if ($data) {
        $base64string = preg_replace('/^data:image\/\w+;base64,/', '', $data);
        $imagedata = base64_decode($base64string);

        // Webcam frames stay small. A shared-screen still is stored at up to
        // 1280px and about 100KB. 1920px cannot fit in 100KB without turning
        // ...the text into a blur.
        if (quizaccess_quizproctoring_is_screen_still($status)) {
            $compresseddata = quizproctoring_compress_image($imagedata, 100000, 1280, 800, 40);
        } else {
            $compresseddata = quizproctoring_compress_image($imagedata, 17500);
        }
        if ($compresseddata === false) {
            // Fallback to original if compression fails.
            $compresseddata = $imagedata;
        }

        $record->id = $id;
        quizaccess_quizproctoring_store_image_file($record, 'quizaccess_quizproctoring_da', $compresseddata);
    }

    // Notproctored is evidence that analysis was skipped. It is not a warning.
    if (
        !$mainimage && $status != '' &&
        $status !== QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING &&
        $status !== QUIZACCESS_QUIZPROCTORING_NOTPROCTORED
    ) {
        $errorstring = '';
        if (isset($quizaccessquizproctoring->warning_threshold) && $quizaccessquizproctoring->warning_threshold != 0) {
            // Only the alert types the teacher chose to count. An alert outside
            // ...them is still stored and still warns the student, but it never
            // ...ends the attempt.
            $countedstatuses = quizaccess_quizproctoring_counted_statuses($quizaccessquizproctoring);
            $thiscounts = in_array($status, $countedstatuses, true);
            $countedalerts = quizaccess_quizproctoring_count_alerts(
                $quizaccessquizproctoring,
                $USER->id,
                $quizid,
                $attemptid
            );

            if ($thiscounts && $countedalerts >= (int) $quizaccessquizproctoring->warning_threshold) {
                throw new quizproctoring_autosubmit_exception(
                    quizproctoring_autosubmit_attempt($USER->id, $quizid, $attemptid)
                );
            } else {
                // Uncounted alerts (tab switch off, face alerts off, focus) still
                // ...pop up and are still stored, but they must not say how many
                // ...warnings are left: that number did not change.
                $showremaining = $thiscounts;
                if ($status && $showremaining) {
                    $left = $quizaccessquizproctoring->warning_threshold - $countedalerts;
                    if ($COURSE->lang == 'fr' || $COURSE->lang == 'fr_ca') {
                        if ($left == 1) {
                            $left = $left . get_string('avertissement', 'quizaccess_quizproctoring');
                        } else {
                            $left = $left . get_string('avertissements', 'quizaccess_quizproctoring');
                        }
                    } else {
                        if ($left == 1) {
                            $left = $left . get_string('warning', 'quizaccess_quizproctoring');
                        } else {
                            $left = $left . get_string('warnings', 'quizaccess_quizproctoring');
                        }
                    }
                    $errorstring = get_string('warningsleft', 'quizaccess_quizproctoring', $left);
                }

                if ($status) {
                    throw new moodle_exception($status, 'quizaccess_quizproctoring', '', $errorstring);
                    die();
                }
            }
        } else if ($quizaccessquizproctoring->warning_threshold == 0) {
            throw new moodle_exception($status, 'quizaccess_quizproctoring', '', '');
            die();
        }
    }
}

/**
 * Store a realtime violation and return a JSON payload instead of throwing to the client.
 *
 * quizproctoring_storeimage() throws moodle_exception for warnings; realtime AJAX must
 * receive errorcode/error JSON so the attempt page can show alert popups.
 *
 * @param string $data image data URL or empty
 * @param int $cmid course module id
 * @param int $attemptid attempt id
 * @param int $quizid quiz id
 * @param bool $mainimage main image flag
 * @param string $status violation status constant
 * @param string $response API response text
 * @param bool $eyecheckon whether eye check is active (eyesnotopen only)
 * @return array|null response array to json_encode, or null if store finished without alert
 */
function quizproctoring_storeimage_realtime_response(
    $data,
    $cmid,
    $attemptid,
    $quizid,
    $mainimage,
    $status,
    $response = '',
    $eyecheckon = false
) {
    global $USER, $DB;
    try {
        quizproctoring_storeimage($data, $cmid, $attemptid, $quizid, $mainimage, $status, $response);
    } catch (quizproctoring_autosubmit_exception $e) {
        return $e->redirectpayload;
    } catch (moodle_exception $e) {
        $payload = [
            'errorcode' => $status,
            'error' => $e->getMessage(),
        ];
        if ($eyecheckon && $status === QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED) {
            $payload['status'] = 'eyecheckon';
        }
        // Remaining count after this alert was stored, so the browser popup and
        // ...localStorage agree on how many warnings are left.
        $settings = quizaccess_quizproctoring_effective_settings(
            $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
        );
        $threshold = (int) ($settings->warning_threshold ?? 0);
        if ($threshold > 0) {
            $countedstatuses = quizaccess_quizproctoring_counted_statuses($settings);
            $payload['counted'] = in_array($status, $countedstatuses, true);
            $countedalerts = quizaccess_quizproctoring_count_alerts(
                $settings,
                $USER->id,
                $quizid,
                $attemptid
            );
            $payload['left'] = max(0, $threshold - $countedalerts);
        } else {
            $payload['counted'] = false;
            $payload['left'] = 0;
        }
        return $payload;
    }
    return null;
}

/**
 * Schedule an adhoc task to send a warning email to course teachers.
 *
 * This helper creates a task with all required context. It does not send
 * any email itself and returns immediately after queuing the task.
 *
 * @param int $courseid Course id
 * @param int $cmid Course module id
 * @param int $quizid Quiz id
 * @param int $userid User id (student)
 * @param int $attemptid Attempt id
 * @param int $warningcount Total warnings recorded
 */
function quizaccess_quizproctoring_schedule_warning_email(
    $courseid,
    $cmid,
    $quizid,
    $userid,
    $attemptid,
    $warningcount
) {
    global $DB;

    // Only one warning email per user/quiz/attempt. Check and claim before queueing
    // ...so duplicate AJAX calls (e.g. double visibility events) do not queue multiple tasks.
    $mainproctor = $DB->get_record('quizaccess_quizproctoring_ma', [
        'userid' => (int)$userid,
        'quizid' => (int)$quizid,
        'attemptid' => (int)$attemptid,
        'image_status' => 'M',
    ]);
    if ($mainproctor && !empty($mainproctor->warningemailtriggered)) {
        return; // Already triggered for this attempt; do not queue again.
    }

    // Claim this attempt so a concurrent request will not queue a second task.
    if ($mainproctor) {
        $mainproctor->warningemailtriggered = 1;
        $DB->update_record('quizaccess_quizproctoring_ma', $mainproctor);
    }

    $task = new \quizaccess_quizproctoring\task\warning_email_task();
    $data = new stdClass();
    $data->courseid = (int)$courseid;
    $data->cmid = (int)$cmid;
    $data->quizid = (int)$quizid;
    $data->userid = (int)$userid;
    $data->attemptid = (int)$attemptid;
    $data->warningcount = (int)$warningcount;
    $task->set_custom_data($data);
    \core\task\manager::queue_adhoc_task($task);
}

/**
 * Trim a device description so it fits the deviceinfo column.
 *
 * @param string $deviceinfo Device information string
 * @return string
 */
function quizaccess_quizproctoring_clean_deviceinfo($deviceinfo) {
    $deviceinfo = trim(preg_replace('/\s+/u', ' ', (string) $deviceinfo));
    if ($deviceinfo === '') {
        return '';
    }
    if (core_text::strlen($deviceinfo) > 255) {
        $deviceinfo = core_text::substr($deviceinfo, 0, 255);
    }
    return $deviceinfo;
}

/**
 * Font Awesome class for a stored device description.
 *
 * Older attempts stored a single word such as "Mobile" or "Mac Desktop".
 * New attempts start with "Type: Phone", "Type: Tablet", "Type: Mac" or "Type: Desktop".
 *
 * @param string $deviceinfo Device information string
 * @return string
 */
function quizaccess_quizproctoring_device_icon_class($deviceinfo) {
    $value = core_text::strtolower(trim((string) $deviceinfo));
    $prefix = $value;
    if (preg_match('/type:\s*([^|]+)/u', $value, $match)) {
        $prefix = trim($match[1]);
    } else if (preg_match('/^([^|]+)/u', $value, $match)) {
        $prefix = trim($match[1]);
    }
    if ($prefix === 'phone' || $prefix === 'mobile') {
        return 'fa-mobile-alt';
    }
    if ($prefix === 'tablet' || $prefix === 'mac ipad' || $prefix === 'ipad') {
        return 'fa-tablet-alt';
    }
    if ($prefix === 'mac' || $prefix === 'mac desktop' || $prefix === 'chrome os' || $prefix === 'chromeos') {
        return 'fa-laptop';
    }
    return 'fa-desktop';
}

/**
 * Proctoring images store.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @param string $data User image in base64 format
 * @param int $cmid Course module id
 * @param int $attemptid Attempt id
 * @param int $quizid Quiz id
 * @param boolean $mainimage Main image flag
 * @param string $status Status string
 * @param string $response Response string
 * @param boolean $storeallimg Store all images flag
 * @param string $deviceinfo Device information string
 */
function quizproctoring_storemainimage(
    $data,
    $cmid,
    $attemptid,
    $quizid,
    $mainimage,
    $status = '',
    $response = '',
    $storeallimg = false,
    $deviceinfo = ''
) {
    global $USER, $DB, $COURSE, $CFG;

    // We are all good, store the image.
    $preservedsession = null;
    $preserveddevice = '';
    if ($mainimage) {
        // Replacing the identity row must keep the session decision. The row is
        // ...deleted and inserted again, and an empty status would read as approved.
        $keepsession = function ($row) use (&$preservedsession, &$preserveddevice) {
            if (!empty($row->deviceinfo) && $preserveddevice === '') {
                $preserveddevice = $row->deviceinfo;
            }
            if ($preservedsession || !$row || empty($row->proctoringstate)) {
                return;
            }
            $preservedsession = $row;
        };
        // One attempt can briefly have a session stub and an identity row.
        // Replace every one of them, and keep the decision from whichever has it.
        foreach (['M', 'I'] as $imagestatus) {
            $rows = $DB->get_records('quizaccess_quizproctoring_ma', [
                'userid' => $USER->id,
                'quizid' => $quizid,
                'attemptid' => $attemptid,
                'image_status' => $imagestatus,
            ]);
            foreach ($rows as $row) {
                $keepsession($row);
                $DB->delete_records('quizaccess_quizproctoring_ma', ['id' => $row->id]);
            }
        }
        $globaleyepref = get_user_preferences('eye_detection_global', null, $USER->id);
        $eyedetectionvalue = ($globaleyepref !== null) ? $globaleyepref : 1;
        set_user_preference('eye_detection', $eyedetectionvalue, $USER->id);
    }
    $imagename = $USER->id . "_" . $attemptid . "_" . $quizid . "_" . time() . '_image.jpg';
    $record = new stdClass();
    $record->userid = $USER->id;
    $record->quizid = $quizid;
    $record->timecreated = time();
    $record->userimg = $imagename;
    $record->attemptid = $attemptid;
    $record->status = $status;
    $record->image_status = 'I';
    $record->timemodified = time();
    $record->response = $response;
    if ($mainimage && isset($eyedetectionvalue)) {
        $record->iseyecheck = $eyedetectionvalue;
        if ((int)$eyedetectionvalue === 0) {
            $record->iseyedisabledbyteacher = 1;
        }
    }
    // Store device information if provided. A replacement of this same attempt
    // ...keeps the device already recorded when the new photo did not send one.
    $deviceinfo = quizaccess_quizproctoring_clean_deviceinfo($deviceinfo);
    if ($deviceinfo !== '') {
        $record->deviceinfo = $deviceinfo;
    } else if ($preserveddevice !== '') {
        $record->deviceinfo = $preserveddevice;
    }
    if (!empty($preservedsession)) {
        $record->proctoringstate = $preservedsession->proctoringstate;
        $record->proctored = $preservedsession->proctored;
        $record->sessionid = $preservedsession->sessionid;
        $record->proctoringreason = $preservedsession->proctoringreason;
        $record->sessionmode = $preservedsession->sessionmode ?? null;
        $record->sessioncredits = $preservedsession->sessioncredits ?? null;
    }
    $id = $DB->insert_record('quizaccess_quizproctoring_ma', $record);

    if ($data) {
        $base64string = preg_replace('/^data:image\/\w+;base64,/', '', $data);
        $imagedata = base64_decode($base64string);

        if ($imagedata !== false) {
            // Compress image to target size (15-20KB).
            $compresseddata = quizproctoring_compress_image($imagedata, 17500);
            if ($compresseddata === false) {
                // Fallback to original if compression fails.
                $compresseddata = $imagedata;
            }

            $record->id = $id;
            quizaccess_quizproctoring_store_image_file($record, 'quizaccess_quizproctoring_ma', $compresseddata);
        }
    }
}

/**
 * Count images awaiting API reprocessing for a quiz.
 *
 * @param int $quizid Quiz id
 * @param int|null $userid Optional user id to limit the count
 * @param int|null $attemptid Optional attempt id to limit the count
 * @return int Number of pending images
 */
function quizaccess_quizproctoring_count_pending_images($quizid, $userid = null, $attemptid = null) {
    global $DB;
    $params = [
        'quizid' => $quizid,
        'status' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
        'deleted' => 0,
        'quizid2' => $quizid,
        'status2' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
        'deleted2' => 0,
    ];
    $extra1 = '';
    $extra2 = '';
    if ($userid !== null) {
        $extra1 .= ' AND userid = :userid';
        $extra2 .= ' AND userid = :userid2';
        $params['userid'] = $userid;
        $params['userid2'] = $userid;
    }
    if ($attemptid !== null) {
        $extra1 .= ' AND attemptid = :attemptid';
        $extra2 .= ' AND attemptid = :attemptid2';
        $params['attemptid'] = $attemptid;
        $params['attemptid2'] = $attemptid;
    }
    return (int) $DB->get_field_sql(
        "SELECT (
            SELECT COUNT(1) FROM {quizaccess_quizproctoring_da}
            WHERE quizid = :quizid AND status = :status AND deleted = :deleted $extra1
        ) + (
            SELECT COUNT(1) FROM {quizaccess_quizproctoring_ma}
            WHERE quizid = :quizid2 AND status = :status2 AND deleted = :deleted2 $extra2
        )",
        $params
    );
}

/**
 * Take a picture out of the pending queue after it could not be analyzed.
 *
 * The reprocess run always starts at the oldest pending picture. Leaving a
 * broken one pending holds every picture captured after it.
 *
 * @param stdClass $record Image record
 * @param string $tablename Database table name for the record
 * @return void
 */
function quizaccess_quizproctoring_mark_reprocess_failed($record, $tablename) {
    global $DB;
    $record->status = QUIZACCESS_QUIZPROCTORING_REPROCESSFAILED;
    $record->timemodified = time();
    $DB->update_record($tablename, $record);
}

/**
 * Reprocess a single pending image record through the face detection API.
 *
 * @param stdClass $record Image record from quizaccess_quizproctoring_da or quizaccess_quizproctoring_ma
 * @param string $tablename Database table name for the record
 * @return array Result with keys status (processed|pending|failed) and recordid
 */
function quizaccess_quizproctoring_reprocess_image($record, $tablename = 'quizaccess_quizproctoring_da') {
    global $DB, $CFG;

    if (!quizaccess_quizproctoring_should_analyse_attempt($record->attemptid)) {
        $record->status = QUIZACCESS_QUIZPROCTORING_NOTPROCTORED;
        $record->timemodified = time();
        $DB->update_record($tablename, $record);
        return ['status' => 'processed', 'recordid' => $record->id, 'result' => QUIZACCESS_QUIZPROCTORING_NOTPROCTORED];
    }

    if (empty($record->userimg)) {
        return ['status' => 'failed', 'recordid' => $record->id];
    }

    $imagedata = quizaccess_quizproctoring_get_image_content($record, $tablename);
    if ($imagedata === null) {
        return ['status' => 'failed', 'recordid' => $record->id];
    }

    $data1 = base64_encode($imagedata);
    $proctoringdata = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $record->quizid])
    );
    $target = '';
    $mainentry = $DB->get_record('quizaccess_quizproctoring_ma', [
        'userid' => $record->userid,
        'quizid' => $record->quizid,
        'image_status' => 'M',
        'attemptid' => $record->attemptid,
        'deleted' => 0,
    ]);
    if ($mainentry && !empty($mainentry->userimg) && $mainentry->id != $record->id) {
        $maindata = quizaccess_quizproctoring_get_image_content($mainentry, 'quizaccess_quizproctoring_ma');
        if ($maindata !== null) {
            $target = base64_encode($maindata);
        }
    }

    if ($target !== '') {
        $apidata = ['primary' => $target, 'target' => $data1, 'type' => 'eyes_detection'];
        $response = \quizaccess_quizproctoring\api::proctor_image_api(
            $apidata,
            $record->userid,
            $record->quizid,
            $record->attemptid,
            QUIZACCESS_QUIZPROCTORING_REPROCESS_API_TIMEOUT
        );
        if ($proctoringdata && $proctoringdata->enableeyecheck == 1) {
            $validate = \quizaccess_quizproctoring\api::validate($response, $data1, $target, true);
        } else {
            $validate = \quizaccess_quizproctoring\api::validate($response, $data1, $target);
        }
    } else {
        $apidata = ['primary' => $data1];
        $response = \quizaccess_quizproctoring\api::proctor_image_api(
            $apidata,
            $record->userid,
            $record->quizid,
            $record->attemptid,
            QUIZACCESS_QUIZPROCTORING_REPROCESS_API_TIMEOUT
        );
        // No identity bytes available (missing main image). Still honour the
        // ...quiz eye-check setting — do not force eyesnotopened on every blink.
        $eyecheckon = $proctoringdata && (int) $proctoringdata->enableeyecheck === 1;
        $validate = \quizaccess_quizproctoring\api::validate($response, $data1, '', $eyecheckon);
    }

    // Verify live compares the identity photo with the profile picture when
    // ...that option is on. Interval frames are compared with that photo instead.
    if (
        $validate === '' &&
        $target === '' &&
        $proctoringdata &&
        quizaccess_quizproctoring_session_mode($proctoringdata) === 'verify_live' &&
        !empty($proctoringdata->enableprofilematch)
    ) {
        $profileimage = quizaccess_quizproctoring_get_user_profile_image_content($record->userid);
        if ($profileimage !== '') {
            $imagecontent = base64_encode($profileimage);
            $profileresponse = \quizaccess_quizproctoring\api::proctor_image_api(
                ['primary' => $data1, 'target' => $imagecontent],
                $record->userid,
                $record->quizid,
                $record->attemptid,
                QUIZACCESS_QUIZPROCTORING_REPROCESS_API_TIMEOUT
            );
            if ($profileresponse === 'Unauthorized') {
                return ['status' => 'failed', 'recordid' => $record->id, 'reason' => 'unauthorized'];
            }
            $profileresp = \quizaccess_quizproctoring\api::validate(
                $profileresponse,
                $data1,
                $imagecontent,
                false
            );
            if ($profileresp === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING) {
                return ['status' => 'pending', 'recordid' => $record->id];
            }
            if (
                in_array($profileresp, [
                    QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED,
                    QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED,
                    QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED,
                    QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED,
                ], true)
            ) {
                $validate = $profileresp;
                $response = $profileresponse;
            }
        }
    }

    if ($response === 'Unauthorized') {
        return ['status' => 'failed', 'recordid' => $record->id, 'reason' => 'unauthorized'];
    }

    if ($validate === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING) {
        return ['status' => 'pending', 'recordid' => $record->id];
    }

    $record->status = $validate;
    $record->response = $response;
    $record->timemodified = time();
    $DB->update_record($tablename, $record);

    return ['status' => 'processed', 'recordid' => $record->id, 'result' => $validate];
}

/**
 * Reprocess pending images for a quiz in batches.
 *
 * Processes up to $limit images per call, stopping early when the time budget is reached.
 *
 * @param int $quizid Quiz id
 * @param int|null $limit Maximum number of images to process in this batch
 * @param int|null $userid Optional user id to limit reprocessing
 * @param int|null $attemptid Optional attempt id to limit reprocessing
 * @return array Summary with processed, pending, failed and timedout counts
 */
function quizaccess_quizproctoring_reprocess_pending_images($quizid, $limit = null, $userid = null, $attemptid = null) {
    global $DB;

    if ($limit === null) {
        $limit = QUIZACCESS_QUIZPROCTORING_REPROCESS_BATCH_SIZE;
    }
    $limit = max(1, (int) $limit);

    $results = ['processed' => 0, 'pending' => 0, 'failed' => 0, 'timedout' => false];
    $starttime = microtime(true);
    $timebudget = QUIZACCESS_QUIZPROCTORING_REPROCESS_TIME_BUDGET;

    $params = [
        'quizid' => $quizid,
        'status' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
    ];
    $select = 'quizid = :quizid AND status = :status AND deleted = 0';
    if ($userid !== null) {
        $select .= ' AND userid = :userid';
        $params['userid'] = $userid;
    }
    if ($attemptid !== null) {
        $select .= ' AND attemptid = :attemptid';
        $params['attemptid'] = $attemptid;
    }

    $processrecords = function (
        array $records,
        string $tablename = 'quizaccess_quizproctoring_da'
    ) use (
        &$results,
        $starttime,
        $timebudget
    ): bool {
        foreach ($records as $record) {
            $done = false;
            $result = null;
            for ($try = 1; $try <= QUIZACCESS_QUIZPROCTORING_REPROCESS_ATTEMPTS; $try++) {
                $remainingtime = $timebudget - (microtime(true) - $starttime);
                if ($remainingtime < QUIZACCESS_QUIZPROCTORING_REPROCESS_MIN_REMAINING) {
                    $results['timedout'] = true;
                    return false;
                }
                $result = quizaccess_quizproctoring_reprocess_image($record, $tablename);
                if (!empty($result['reason']) && $result['reason'] === 'unauthorized') {
                    return false;
                }
                if ($result['status'] === 'processed') {
                    $results['processed']++;
                    $done = true;
                    break;
                }
                // Nothing was stored, so another call cannot succeed.
                if ($result['status'] === 'failed') {
                    break;
                }
            }
            if (!$done && $result) {
                quizaccess_quizproctoring_mark_reprocess_failed($record, $tablename);
                $results['failed']++;
            }
            if ((microtime(true) - $starttime) >= $timebudget) {
                $results['timedout'] = true;
                return false;
            }
        }
        return true;
    };

    $records = $DB->get_records_select(
        'quizaccess_quizproctoring_da',
        $select,
        $params,
        'id ASC',
        '*',
        0,
        $limit
    );
    if (!$processrecords($records)) {
        return $results;
    }

    $remaininglimit = $limit - count($records);
    if ($remaininglimit > 0 && !$results['timedout']) {
        $mainrecords = $DB->get_records_select(
            'quizaccess_quizproctoring_ma',
            $select,
            $params,
            'id ASC',
            '*',
            0,
            $remaininglimit
        );
        $processrecords($mainrecords, 'quizaccess_quizproctoring_ma');
    }

    return $results;
}

/**
 * ProctorLink pricing page URL.
 */
define('QUIZACCESS_QUIZPROCTORING_PRICING_URL', 'https://proctorlink.com/#pricing');

/**
 * ProctorLink dashboard URL shown next to Refresh now.
 * set-endpoints.sh rewrites this host per environment.
 */
define('QUIZACCESS_QUIZPROCTORING_DASHBOARD_URL', 'https://app-dev.proctorlink.com/');

/**
 * Get stored plan display data from plugin config.
 *
 * @return array
 */
function quizaccess_quizproctoring_get_plan_display() {
    $raw = get_config('quizaccess_quizproctoring', 'getplandisplay');
    if (empty($raw)) {
        return [];
    }
    $display = json_decode($raw, true);
    return is_array($display) ? $display : [];
}

/**
 * Build a pricing-page action link from the backend display action key.
 *
 * @param string $action Backend action key (upgrade, renew, purchase, buycredit).
 * @return string HTML link or empty string.
 */
function quizaccess_quizproctoring_plan_action_link($action) {
    $action = strtolower((string)$action);
    $linktext = '';
    switch ($action) {
        case 'upgrade':
            $linktext = get_string('upgradeplan', 'quizaccess_quizproctoring');
            break;
        case 'renew':
            $linktext = get_string('renewplan', 'quizaccess_quizproctoring');
            break;
        case 'purchase':
            $linktext = get_string('purchaseplan', 'quizaccess_quizproctoring');
            break;
        case 'buycredits':
            $linktext = get_string('buycredit', 'quizaccess_quizproctoring');
            break;
        default:
            return '';
    }

    return html_writer::link(
        QUIZACCESS_QUIZPROCTORING_PRICING_URL,
        $linktext,
        ['target' => '_blank', 'rel' => 'noopener noreferrer']
    );
}

/**
 * Build the plan status note shown below the plan summary.
 *
 * @param string $refreshlink Refresh plan HTML link.
 * @param array $display Stored plan display data from API.
 * @return string
 */
function quizaccess_quizproctoring_plan_status_note($refreshlink, array $display = []) {
    if (quizaccess_quizproctoring_is_credit_plan($display)) {
        $notestring = 'creditbalanceupdatenote';
    } else if (!empty($display['showSessionData'])) {
        $notestring = 'sessionsremainingupdatenote';
    } else {
        $notestring = 'updatenote';
    }
    $html = '<div class="plan-info-note">' . get_string($notestring, 'quizaccess_quizproctoring') .
        ' <span class="plan-separator">|</span> <span class="plan-refresh-link">' . $refreshlink . '</span>';
    if (is_siteadmin()) {
        $dashboardlink = html_writer::link(
            QUIZACCESS_QUIZPROCTORING_DASHBOARD_URL,
            get_string('dashboard', 'quizaccess_quizproctoring'),
            [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
            ]
        );
        $html .= ' <span class="plan-separator">|</span> <span class="plan-dashboard-link">' .
            $dashboardlink . '</span>';
    }
    return $html . '</div>';
}

/**
 * Map API activePlan label to the current Moodle language string.
 *
 * Backend returns English names: Starter, Advanced, Credit-Based, Free.
 *
 * @param string|null $activeplan Plan label from API display.activePlan.
 * @return string Localized plan name.
 */
function quizaccess_quizproctoring_localize_active_plan_name($activeplan) {
    if ($activeplan === null || $activeplan === '') {
        return '';
    }

    $normalized = strtolower(preg_replace('/[\s\-_]+/', '', (string)$activeplan));
    $stringkeys = [
        'starter' => 'planstarter',
        'advanced' => 'planadvanced',
        'standard' => 'planadvanced',
        'free' => 'planfree',
        'credit' => 'creditbaseplan',
        'creditbased' => 'creditbaseplan',
    ];

    if (isset($stringkeys[$normalized])) {
        return get_string($stringkeys[$normalized], 'quizaccess_quizproctoring');
    }

    $basename = strtolower(preg_replace('/[\s\-_]*(india|global)$/i', '', (string)$activeplan));
    $basename = preg_replace('/[\s\-_]+/', '', $basename);
    if (isset($stringkeys[$basename])) {
        return get_string($stringkeys[$basename], 'quizaccess_quizproctoring');
    }

    return (string)$activeplan;
}

/**
 * Whether the stored plan is credit-based.
 *
 * @param array $display Stored display data.
 * @return bool
 */
function quizaccess_quizproctoring_is_credit_plan(array $display) {
    $plantype = strtolower((string) ($display['planType'] ?? ''));
    if ($plantype === 'credit' || $plantype === 'creditbased') {
        return true;
    }
    $planname = strtolower(trim((string) get_config('quizaccess_quizproctoring', 'getplanname')));
    $normalized = preg_replace('/[\s\-_]+/', '', $planname);
    return $normalized === 'credit'
        || $normalized === 'creditbaseplan'
        || $normalized === 'creditbased'
        || $normalized === 'creditplan'
        || strpos($normalized, 'credit') === 0;
}

/**
 * Whether remaining credits (including unused overdraft) cannot cover Monitor.
 *
 * Applies to credit plans and subscription plans that meter credits. Session-only
 * plans without credit metering are not treated as exhausted here. An open
 * overdraft limit keeps Enable proctoring available until that limit is used up.
 *
 * @return bool
 */
function quizaccess_quizproctoring_credits_exhausted() {
    $display = quizaccess_quizproctoring_get_plan_display();
    if (!is_array($display)) {
        $display = [];
    }
    $usescredits = quizaccess_quizproctoring_is_credit_plan($display)
        || (int) get_config('quizaccess_quizproctoring', 'getplansubscriptioncredits');
    if (!$usescredits) {
        return false;
    }
    $cost = quizaccess_quizproctoring_mode_credit_cost('monitor');
    // Spendable includes leftover overdraft when the main credit balance is 0.
    return quizaccess_quizproctoring_plan_spendable_credits($display) < $cost;
}

/**
 * Whether this attempt's images should be sent to /validate.
 *
 * No stored decision (older plugin, or /create-session failed) means analyse,
 * which is what the plugin did before sessions existed. A paused session does not.
 *
 * @param int $attemptid quiz_attempts.id
 * @return bool
 */
function quizaccess_quizproctoring_should_analyse_attempt($attemptid) {
    global $DB;

    $attemptid = (int) $attemptid;
    if ($attemptid <= 0) {
        return true;
    }

    $decision = $DB->get_record_sql(
        "SELECT proctoringstate, proctored
           FROM {quizaccess_quizproctoring_ma}
          WHERE attemptid = :attemptid AND deleted = 0
            AND proctoringstate IS NOT NULL AND proctoringstate <> ''
          ORDER BY timemodified DESC, id DESC",
        ['attemptid' => $attemptid],
        IGNORE_MULTIPLE
    );
    if (!$decision) {
        return true;
    }
    if ($decision->proctoringstate === 'paused' || (int) $decision->proctored === 0) {
        return false;
    }
    return true;
}

/**
 * Whether /create-session has already stored a decision for this attempt.
 *
 * @param int $attemptid quiz_attempts.id
 * @return bool
 */
function quizaccess_quizproctoring_attempt_has_session_decision($attemptid) {
    global $DB;

    return $DB->record_exists_select(
        'quizaccess_quizproctoring_ma',
        "attemptid = :attemptid AND deleted = 0 AND proctoringstate IS NOT NULL AND proctoringstate <> ''",
        ['attemptid' => (int) $attemptid]
    );
}

/**
 * Open the dashboard session for an attempt and store the decision.
 *
 * Safe to call again: a second /create-session returns the same session and
 * does not charge. A failed call stores nothing, so a later page can retry,
 * and until then images are still analysed.
 *
 * @param int $attemptid quiz_attempts.id
 * @param int $quizid quiz.id
 * @param int $userid Student user id
 * @param int $cmid Course module id
 * @param bool $onlyifmissing Skip the call when a decision is already stored
 * @return void
 */
function quizaccess_quizproctoring_open_attempt_session(
    $attemptid,
    $quizid,
    $userid,
    $cmid,
    $onlyifmissing = false
) {
    global $DB;

    $attemptid = (int) $attemptid;
    $quizid = (int) $quizid;
    if ($attemptid <= 0 || $quizid <= 0) {
        return;
    }
    if (!$DB->record_exists('quizaccess_quizproctoring', ['quizid' => $quizid, 'enableproctoring' => 1])) {
        return;
    }
    if ($onlyifmissing && quizaccess_quizproctoring_attempt_has_session_decision($attemptid)) {
        return;
    }

    $preview = (bool) $DB->get_field('quiz_attempts', 'preview', ['id' => $attemptid]);
    $settings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
    );
    $sessionmode = quizaccess_quizproctoring_session_mode($settings);
    try {
        $decision = \quizaccess_quizproctoring\api::create_session(
            $attemptid,
            $quizid,
            $userid,
            $cmid,
            $preview,
            $sessionmode,
            !empty($settings->enableteacherproctor) ? 1 : 0,
            !empty($settings->enableprofilematch) ? 1 : 0
        );
    } catch (\Throwable $e) {
        return;
    }
    if (!is_array($decision) || empty($decision['state'])) {
        return;
    }
    quizaccess_quizproctoring_save_session_decision($userid, $quizid, $attemptid, $decision);
}

/**
 * Close the dashboard session. Never blocks submit and never retries.
 *
 * @param int $attemptid quiz_attempts.id
 * @param string $reason submitted, abandoned, deleted, terminated or explicit
 * @return void
 */
function quizaccess_quizproctoring_close_attempt_session($attemptid, $reason) {
    global $DB;

    $attemptid = (int) $attemptid;
    if ($attemptid <= 0) {
        return;
    }
    try {
        // Always send a count. Dashboard seals proctoring_sessions only when
        // ...frames is present; omitting it left status active and framesClaimed
        // ...null. Zero means the browser never reported uploads, not "unknown".
        $frames = $DB->get_field_sql(
            "SELECT uploadedframes
               FROM {quizaccess_quizproctoring_ma}
              WHERE attemptid = :attemptid AND deleted = 0 AND uploadedframes IS NOT NULL
           ORDER BY id DESC",
            ['attemptid' => $attemptid],
            IGNORE_MULTIPLE
        );
        \quizaccess_quizproctoring\api::end_session(
            $attemptid,
            $reason,
            $frames === false ? 0 : (int) $frames
        );
    } catch (\Throwable $e) {
        return;
    }
}

/**
 * Write the /create-session answer onto the attempt's main proctor row.
 *
 * @param int $userid Student user id
 * @param int $quizid quiz.id
 * @param int $attemptid quiz_attempts.id
 * @param array $decision Decoded create-session body
 * @return void
 */
function quizaccess_quizproctoring_save_session_decision($userid, $quizid, $attemptid, array $decision) {
    global $DB;

    $userid = (int) $userid;
    $quizid = (int) $quizid;
    $attemptid = (int) $attemptid;
    $fields = new stdClass();
    $fields->proctoringstate = clean_param($decision['state'], PARAM_ALPHANUMEXT);
    $fields->proctored = !empty($decision['proctored']) ? 1 : 0;
    $fields->sessionid = clean_param($decision['sessionId'] ?? '', PARAM_ALPHANUMEXT);
    $fields->proctoringreason = clean_param($decision['reason'] ?? '', PARAM_ALPHANUMEXT);
    $fields->sessionmode = quizaccess_quizproctoring_clean_session_mode($decision['mode'] ?? null);
    $fields->sessioncredits = array_key_exists('credits', $decision) ? (int) $decision['credits'] : null;
    // The upload ticket, when ProctorLink issued one. Verify later uses it to
    // ...send frames to S3 and also stores a copy here. Monitor and Verify live
    // ...do not upload. Missing fields leave the attempt running.
    $fields->uploadsessionid = clean_param($decision['uploadSessionId'] ?? '', PARAM_ALPHANUMEXT);
    $fields->uploadtoken = isset($decision['uploadToken']) && is_string($decision['uploadToken'])
        ? $decision['uploadToken'] : null;
    $fields->uploadexpires = !empty($decision['uploadExpiresAt'])
        ? (int) strtotime($decision['uploadExpiresAt']) : null;
    $fields->timemodified = time();

    // Attach to the identity row the reports already show. Preflight stores it
    // ...with attemptid 0, sometimes still as I, until the attempt page binds it.
    $lookups = [
        ['attemptid' => $attemptid, 'image_status' => 'M'],
        ['attemptid' => 0, 'image_status' => 'M'],
        ['attemptid' => $attemptid, 'image_status' => 'I'],
        ['attemptid' => 0, 'image_status' => 'I'],
    ];
    $main = false;
    foreach ($lookups as $lookup) {
        $candidate = $DB->get_record('quizaccess_quizproctoring_ma', [
            'userid' => $userid,
            'quizid' => $quizid,
            'attemptid' => $lookup['attemptid'],
            'image_status' => $lookup['image_status'],
            'deleted' => 0,
        ]);
        if (!$candidate) {
            continue;
        }
        // An empty row is only a placeholder. Keep looking for the photo.
        if ($main && empty($candidate->userimg)) {
            continue;
        }
        $main = $candidate;
        if (!empty($main->userimg)) {
            break;
        }
    }
    $photo = quizaccess_quizproctoring_unbound_identity($userid, $quizid);
    if ($photo && (!$main || empty($main->userimg))) {
        if ($main && (int) $main->id !== (int) $photo->id && empty($main->userimg)) {
            $DB->delete_records('quizaccess_quizproctoring_ma', ['id' => $main->id]);
        }
        $main = $photo;
    }
    $charged = quizaccess_quizproctoring_subscription_session_charge($quizid, $main, $decision);
    if (is_array($charged)) {
        $fields->sessionmode = $charged['sessionmode'];
        $fields->sessioncredits = $charged['sessioncredits'];
        if (array_key_exists('proctoringstate', $charged)) {
            $fields->proctoringstate = $charged['proctoringstate'];
            $fields->proctored = !empty($charged['proctored']) ? 1 : 0;
            $fields->proctoringreason = clean_param($charged['proctoringreason'] ?? '', PARAM_ALPHANUMEXT);
        }
    }
    if ($main) {
        $oldattemptid = (int) ($main->attemptid ?? 0);
        $fields->id = $main->id;
        $fields->attemptid = $attemptid;
        if ($main->image_status !== 'M') {
            $fields->image_status = 'M';
        }
        $DB->update_record('quizaccess_quizproctoring_ma', $fields);
        if (!empty($main->userimg)) {
            $moved = clone $main;
            $moved->attemptid = $attemptid;
            quizaccess_quizproctoring_s3_rebind_image_attempt(
                $moved,
                'quizaccess_quizproctoring_ma',
                $oldattemptid,
                $attemptid
            );
        }
        return;
    }

    $record = new stdClass();
    $record->userid = $userid;
    $record->quizid = $quizid;
    $record->attemptid = $attemptid;
    $record->user_identity = 0;
    $record->image_status = 'M';
    $record->timecreated = time();
    $record->timemodified = $fields->timemodified;
    $record->deleted = 0;
    $record->status = '';
    $record->isautosubmit = 0;
    $record->issubmitbyteacher = 0;
    $record->iseyedisabledbyteacher = 0;
    $record->warningemailtriggered = 0;
    $record->proctoringstate = $fields->proctoringstate;
    $record->proctored = $fields->proctored;
    $record->sessionid = $fields->sessionid;
    $record->proctoringreason = $fields->proctoringreason;
    $record->sessionmode = $fields->sessionmode;
    $record->sessioncredits = $fields->sessioncredits;
    $record->uploadsessionid = $fields->uploadsessionid;
    $record->uploadtoken = $fields->uploadtoken;
    $record->uploadexpires = $fields->uploadexpires;
    $DB->insert_record('quizaccess_quizproctoring_ma', $record);
}

/**
 * Billing mode saved on the quiz. Screen sharing only is monitor, because
 * that attempt uses neither live proctoring nor profile picture match.
 *
 * @param stdClass|false|null $settings Effective quiz proctoring settings
 * @return string monitor, verify_later or verify_live
 */
function quizaccess_quizproctoring_session_mode($settings) {
    if (empty($settings) || !empty($settings->screenshareonly)) {
        return 'monitor';
    }
    $mode = $settings->proctoringmode ?? '';
    if (in_array($mode, ['monitor', 'verify_later', 'verify_live'], true)) {
        return $mode;
    }
    return 'monitor';
}

/**
 * Whether this quiz shows and calculates a proctor score.
 *
 * Plain Monitor does not score. session_mode() bills screen-sharing-only as
 * Monitor, but the stored proctoring mode still decides scoring: Verify later
 * and Verify live keep the report column and findings from tab switches and
 * screen captures.
 *
 * @param stdClass|false|null $settings Quiz proctoring settings
 * @return bool
 */
function quizaccess_quizproctoring_shows_proctor_score($settings) {
    if (empty($settings) || empty($settings->enableproctoring)) {
        return false;
    }
    // Read proctoringmode directly. session_mode() forces monitor when
    // ...screenshareonly is on (billing), which would hide the score column.
    $mode = $settings->proctoringmode ?? '';
    if (!in_array($mode, ['monitor', 'verify_later', 'verify_live'], true)) {
        $mode = 'monitor';
    }
    return $mode !== 'monitor';
}

/**
 * Keep a charged mode from the dashboard, or null when nothing was charged.
 *
 * @param mixed $mode Response mode
 * @return string|null
 */
function quizaccess_quizproctoring_clean_session_mode($mode) {
    if ($mode === null || $mode === '') {
        return null;
    }
    $mode = clean_param($mode, PARAM_ALPHANUMEXT);
    return $mode === '' ? null : $mode;
}

/**
 * Credits a session costs for its mode.
 *
 * Same table the credit model uses: monitor 1, verify later 3, verify live 5.
 *
 * @param string $mode monitor, verify_later or verify_live
 * @return int
 */
function quizaccess_quizproctoring_mode_credit_cost($mode) {
    switch ($mode) {
        case 'verify_live':
            return 5;
        case 'verify_later':
            return 3;
        default:
            return 1;
    }
}

/**
 * Remaining credits reported by /create-session, when present.
 *
 * @param array $decision Decoded create-session body
 * @return int|null
 */
function quizaccess_quizproctoring_decision_remaining_credits(array $decision): ?int {
    foreach (['remainingCredits', 'creditsRemaining', 'creditBalance'] as $key) {
        if (array_key_exists($key, $decision) && $decision[$key] !== null && $decision[$key] !== '') {
            return (int) $decision[$key];
        }
    }
    if (!empty($decision['display']) && is_array($decision['display'])) {
        foreach (['remainingCredits', 'creditsRemaining', 'creditBalance'] as $key) {
            if (
                array_key_exists($key, $decision['display']) &&
                $decision['display'][$key] !== null &&
                $decision['display'][$key] !== ''
            ) {
                return (int) $decision['display'][$key];
            }
        }
    }
    return null;
}

/**
 * Persist Credits Remaining (and overdraft) used by quiz settings and freeze.
 *
 * @param int $next Remaining credits after this attempt (may be negative in overdraft)
 * @param array $display Stored display data to update
 * @return void
 */
function quizaccess_quizproctoring_store_attempt_credit_balance(int $next, array $display): void {
    set_config('getplancredits', $next, 'quizaccess_quizproctoring');
    $display['remainingCredits'] = $next;
    $display['creditsRemaining'] = $next;
    $display['creditBalance'] = $next;

    [$limit, $used] = quizaccess_quizproctoring_get_plan_overdraft($display);
    if ($next < 0) {
        $used = abs($next);
        $display['overdraft'] = $used;
        set_config('getplanoverdraftused', $used, 'quizaccess_quizproctoring');
    } else if ($next > 0) {
        $used = 0;
        $display['overdraft'] = null;
        set_config('getplanoverdraftused', 0, 'quizaccess_quizproctoring');
    }
    if ($limit > 0) {
        $display['overdraftLimit'] = $limit;
        set_config('getplanoverdraftlimit', $limit, 'quizaccess_quizproctoring');
    }

    set_config('getplandisplay', json_encode($display), 'quizaccess_quizproctoring');

    // Keep Enable-proctoring freeze in sync without waiting for cron.
    $hascreditroom = $next > 0 || ($limit > 0 && $used < $limit);
    if ($hascreditroom) {
        set_config('getplaninfo', 1, 'quizaccess_quizproctoring');
    } else if (
        quizaccess_quizproctoring_is_credit_plan($display) ||
        (int) get_config('quizaccess_quizproctoring', 'getplansubscriptioncredits')
    ) {
        set_config('getplaninfo', 0, 'quizaccess_quizproctoring');
    }
}

/**
 * Take session credits off the stored balance so Credits Remaining updates now.
 *
 * Credit plans and metered subscriptions both write the new remaining value
 * into plugin config on each attempt. Prefer a remaining balance from
 * /create-session when the dashboard sends one; otherwise deduct locally.
 * A preview is not charged. Metered subscriptions that cannot pay pause
 * analysis for that attempt and do not block it.
 *
 * @param int $quizid quiz.id
 * @param stdClass|false $existing Main proctor row, when one already exists
 * @param array $decision Decoded /create-session body
 * @return array|null Fields to write over the decision, or null to keep it
 */
function quizaccess_quizproctoring_subscription_session_charge($quizid, $existing, array $decision) {
    global $DB;

    if (!empty($decision['preview'])) {
        return null;
    }

    $category = strtolower((string) ($decision['planCategory'] ?? ''));
    $display = quizaccess_quizproctoring_get_plan_display();
    if (!is_array($display)) {
        $display = [];
    }

    $meteredsubscription = $category === 'subscription'
        && (int) get_config('quizaccess_quizproctoring', 'getplansubscriptioncredits');
    $creditplan = in_array($category, ['credit', 'creditbased'], true)
        || ($category === '' && quizaccess_quizproctoring_is_credit_plan($display))
        || ($category !== 'subscription' && quizaccess_quizproctoring_is_credit_plan($display));

    // Pure unmetered subscriptions leave Credits Remaining alone.
    if (!$meteredsubscription && !$creditplan) {
        return null;
    }
    // Credit-plan path only when this site already knows a credit balance.
    if ($creditplan && !$meteredsubscription) {
        $useslocalcredits = (int) get_config('quizaccess_quizproctoring', 'getplantotalcredits') > 0
            || array_key_exists('remainingCredits', $display)
            || array_key_exists('creditsRemaining', $display)
            || array_key_exists('creditBalance', $display)
            || get_config('quizaccess_quizproctoring', 'getplancredits') !== false;
        if (!$useslocalcredits && quizaccess_quizproctoring_decision_remaining_credits($decision) === null) {
            return null;
        }
    }

    // A second call for this attempt must not take the cost again.
    if ($existing && !empty($existing->sessionmode)) {
        return [
            'sessionmode' => $existing->sessionmode,
            'sessioncredits' => (int) $existing->sessioncredits,
            'proctoringstate' => $existing->proctoringstate,
            'proctored' => $existing->proctored,
            'proctoringreason' => $existing->proctoringreason,
        ];
    }

    $settings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => (int) $quizid])
    );
    $mode = quizaccess_quizproctoring_session_mode($settings);
    // Create-session "credits" is the amount charged for this session (1/3/5),
    // ...not the remaining balance. Fall back to the quiz mode price when absent.
    $modecost = quizaccess_quizproctoring_mode_credit_cost(
        quizaccess_quizproctoring_clean_session_mode($decision['mode'] ?? null) ?? $mode
    );
    if (array_key_exists('credits', $decision) && $decision['credits'] !== null && $decision['credits'] !== '') {
        $reported = (int) $decision['credits'];
        // Guard: a large "credits" value is remaining balance, not a session cost.
        $cost = ($reported >= 0 && $reported <= 5) ? $reported : $modecost;
    } else {
        $cost = $modecost;
    }

    // Metered subscription: pause when the local balance cannot cover the cost.
    if ($meteredsubscription && quizaccess_quizproctoring_plan_spendable_credits($display) < $cost) {
        return [
            'sessionmode' => $mode,
            'sessioncredits' => 0,
            'proctoringstate' => 'paused',
            'proctored' => 0,
            'proctoringreason' => 'credits_exhausted',
        ];
    }

    if ($cost <= 0) {
        // Nothing charged (e.g. paused before debit). Leave the stored balance.
        return [
            'sessionmode' => $mode,
            'sessioncredits' => 0,
        ];
    }

    // Effective ledger: positive remaining, or -overdraftUsed when main credits are 0.
    // Using plain remaining (often stored as 0 in overdraft) would reset used and
    // ...make Overdraft Credits / Credits Remaining jump upward.
    [$remaining] = quizaccess_quizproctoring_get_plan_credits($display);
    [, $used] = quizaccess_quizproctoring_get_plan_overdraft($display);
    if ($remaining > 0) {
        $effective = $remaining;
    } else if ($remaining < 0) {
        $effective = $remaining;
    } else {
        $effective = -((int) $used);
    }
    $next = $effective - $cost;

    // Optional API remaining may only lower the balance further, never raise it.
    $fromapi = quizaccess_quizproctoring_decision_remaining_credits($decision);
    if ($fromapi !== null && $fromapi < $next) {
        $next = $fromapi;
    }

    quizaccess_quizproctoring_store_attempt_credit_balance($next, $display);

    return [
        'sessionmode' => $mode,
        'sessioncredits' => $cost,
    ];
}

/**
 * Render a credit or session balance. A negative balance is overdraft, not -40/100.
 *
 * @param int $remaining Remaining credits or sessions. Negative means overdraft used.
 * @param int $total Plan total
 * @param string $overdraftstring Lang string for overdraft: sessionoverdraft or creditoverdraft
 * @return string
 */
function quizaccess_quizproctoring_format_balance($remaining, $total, $overdraftstring = 'sessionoverdraft') {
    $remaining = (int) $remaining;
    if ($remaining < 0) {
        if (!get_string_manager()->string_exists($overdraftstring, 'quizaccess_quizproctoring')) {
            $overdraftstring = 'sessionoverdraft';
        }
        return get_string($overdraftstring, 'quizaccess_quizproctoring', abs($remaining));
    }
    return $remaining . '/' . (int) $total;
}

/**
 * Resolve remaining and total credits from display data with config fallback.
 *
 * Newer plan-details payloads use creditsRemaining / creditBalance; older ones
 * used remainingCredits.
 *
 * @param array $display Stored display data.
 * @return array{0:int,1:int} [remaining, total]
 */
function quizaccess_quizproctoring_get_plan_credits(array $display) {
    $remaining = (int) get_config('quizaccess_quizproctoring', 'getplancredits');
    $total = (int) get_config('quizaccess_quizproctoring', 'getplantotalcredits');
    if (
        isset($display['remainingCredits']) ||
        isset($display['creditsRemaining']) ||
        isset($display['creditBalance']) ||
        isset($display['totalCredits'])
    ) {
        $remaining = (int) (
            $display['remainingCredits']
            ?? $display['creditsRemaining']
            ?? $display['creditBalance']
            ?? $remaining
        );
        $total = (int) ($display['totalCredits'] ?? $total);
    }
    return [$remaining, $total];
}

/**
 * Parse overdraft used/limit from a scalar or plan-details object.
 *
 * Newer plan-details payloads send overdraft as
 * {active, used, limit, exhausted}; older ones send a plain used count.
 *
 * @param mixed $overdraft Scalar used count or associative array.
 * @param int $defaultlimit Fallback limit when the payload has none.
 * @return array{0:int,1:int} [limit, used]
 */
function quizaccess_quizproctoring_parse_overdraft_fields($overdraft, int $defaultlimit = 0): array {
    $limit = max(0, $defaultlimit);
    $used = 0;
    if (is_array($overdraft)) {
        if (isset($overdraft['limit'])) {
            $limit = max(0, (int) $overdraft['limit']);
        }
        $used = abs((int) ($overdraft['used'] ?? 0));
    } else if ($overdraft !== null && $overdraft !== '') {
        $used = abs((int) $overdraft);
    }
    return [$limit, $used];
}

/**
 * Overdraft limit and amount already used from plan-details / stored config.
 *
 * @param array $display Stored display data.
 * @return array{0:int,1:int} [limit, used]
 */
function quizaccess_quizproctoring_get_plan_overdraft(array $display): array {
    $limit = (int) (
        $display['overdraftLimit']
        ?? get_config('quizaccess_quizproctoring', 'getplanoverdraftlimit')
        ?? 0
    );
    $used = 0;
    if (array_key_exists('overdraft', $display) && $display['overdraft'] !== null && $display['overdraft'] !== '') {
        [$limit, $used] = quizaccess_quizproctoring_parse_overdraft_fields($display['overdraft'], $limit);
    } else {
        $storedused = get_config('quizaccess_quizproctoring', 'getplanoverdraftused');
        if ($storedused !== false && $storedused !== null && $storedused !== '') {
            $used = abs((int) $storedused);
        } else {
            [$remaining] = quizaccess_quizproctoring_get_plan_credits($display);
            if ($remaining < 0) {
                $used = abs($remaining);
            }
        }
    }
    return [max(0, $limit), max(0, $used)];
}

/**
 * Credits still spendable, including unused overdraft headroom.
 *
 * @param array $display Stored display data.
 * @return int
 */
function quizaccess_quizproctoring_plan_spendable_credits(array $display): int {
    [$remaining] = quizaccess_quizproctoring_get_plan_credits($display);
    [$limit, $used] = quizaccess_quizproctoring_get_plan_overdraft($display);
    if ($remaining > 0) {
        // Positive credits, plus any unused overdraft, are still spendable.
        return $remaining + max(0, $limit - $used);
    }
    if ($limit <= 0) {
        return 0;
    }
    // Credits are 0 or negative: only unused overdraft headroom remains.
    return max(0, $limit - $used);
}

/**
 * Credit balance for the quiz settings plan box as remaining/total.
 *
 * Finished credits stay at 0/total. Overdraft use is shown on a separate
 * "Overdraft Credits" line, not as a negative remaining value.
 *
 * @param array $display Stored display data.
 * @return string
 */
function quizaccess_quizproctoring_format_credit_balance(array $display): string {
    [$remaining, $total] = quizaccess_quizproctoring_get_plan_credits($display);
    if ($remaining < 0) {
        $remaining = 0;
    }
    return ((int) $remaining) . '/' . (int) $total;
}

/**
 * Whether the plan is currently drawing on overdraft.
 *
 * @param array $display Stored display data.
 * @return bool
 */
function quizaccess_quizproctoring_plan_overdraft_in_use(array $display): bool {
    [$remaining] = quizaccess_quizproctoring_get_plan_credits($display);
    [, $used] = quizaccess_quizproctoring_get_plan_overdraft($display);
    return $remaining < 0 || $used > 0;
}

/**
 * Overdraft credits as left/total (remaining headroom over limit).
 *
 * @param array $display Stored display data.
 * @return string e.g. 5/100 when 5 overdraft credits remain of a 100 limit
 */
function quizaccess_quizproctoring_format_overdraft_credits(array $display): string {
    [$limit, $used] = quizaccess_quizproctoring_get_plan_overdraft($display);
    $left = max(0, (int) $limit - (int) $used);
    return $left . '/' . (int) $limit;
}

/**
 * Credits Remaining, or orange Overdraft Credits left/total when overdraft is in use.
 *
 * @param array $display Stored display data.
 * @return string
 */
function quizaccess_quizproctoring_plan_credits_status_html(array $display): string {
    if (quizaccess_quizproctoring_plan_overdraft_in_use($display)) {
        return html_writer::span(
            '<strong class="plan-overdraft-label">' .
                get_string('overdraftcredits', 'quizaccess_quizproctoring') . '</strong> ' .
                quizaccess_quizproctoring_format_overdraft_credits($display),
            'plan-overdraft-credits'
        );
    }
    return '<strong>' . get_string('creditsremaining', 'quizaccess_quizproctoring') . '</strong> ' .
        quizaccess_quizproctoring_format_credit_balance($display);
}

/**
 * Normalize API expiry timestamp to Unix seconds.
 *
 * @param int|string|null $timestamp Expiry timestamp.
 * @return int Unix timestamp or 0 when invalid.
 */
function quizaccess_quizproctoring_normalize_plan_timestamp($timestamp) {
    $timestamp = (int)$timestamp;
    if ($timestamp <= 0) {
        return 0;
    }
    if ($timestamp > 9999999999) {
        $timestamp = (int)($timestamp / 1000);
    }
    return $timestamp;
}

/**
 * Resolve plan expiry timestamp from display data with config fallback.
 *
 * @param array $display Stored display data.
 * @return int Unix timestamp or 0 when unavailable.
 */
function quizaccess_quizproctoring_get_plan_expiry_timestamp(array $display) {
    if (!empty($display['expiryTimestamp'])) {
        return quizaccess_quizproctoring_normalize_plan_timestamp($display['expiryTimestamp']);
    }
    return quizaccess_quizproctoring_normalize_plan_timestamp(
        get_config('quizaccess_quizproctoring', 'getplanexpiry')
    );
}

/**
 * Format plan expiry date for the current user's language and timezone.
 *
 * @param array $display Stored display data.
 * @return string Localized expiry date or empty string.
 */
function quizaccess_quizproctoring_format_plan_expiry_date(array $display) {
    $timestamp = quizaccess_quizproctoring_get_plan_expiry_timestamp($display);
    if ($timestamp > 0) {
        return ltrim(userdate($timestamp, '%d %B %Y'), '0');
    }
    // Plan-details may already send a ready-made date string.
    if (!empty($display['expiryDate']) && is_string($display['expiryDate'])) {
        return $display['expiryDate'];
    }
    return '';
}

/**
 * Build plan status HTML for the quiz settings form.
 *
 * @param string $refreshlink Refresh plan HTML link.
 * @return string
 */
function quizaccess_quizproctoring_build_plan_status_html($refreshlink) {
    $planresponseempty = (int)get_config('quizaccess_quizproctoring', 'getplanresponseempty');
    $planinfo = (int)get_config('quizaccess_quizproctoring', 'getplaninfo');
    $display = quizaccess_quizproctoring_get_plan_display();

    if ($planresponseempty === 1) {
        $box = '<div class="plan-warning-box"><strong>' .
            get_string('noplanresponse', 'quizaccess_quizproctoring') . '</strong>';
        $link = quizaccess_quizproctoring_plan_action_link('purchase');
        if ($link !== '') {
            $box .= '<span class="plan-separator">|</span> ' . $link;
        }
        $box .= '</div>';
        return $box . quizaccess_quizproctoring_plan_status_note($refreshlink);
    }

    if ($planinfo === 1) {
        if (quizaccess_quizproctoring_is_credit_plan($display)) {
            $activeplan = quizaccess_quizproctoring_localize_active_plan_name(
                $display['activePlan'] ?? 'Credit-Based'
            );
            $parts = [
                '<strong>' . get_string('activeplan', 'quizaccess_quizproctoring') . '</strong> ' . s($activeplan),
                quizaccess_quizproctoring_plan_credits_status_html($display),
            ];
            $expirydate = quizaccess_quizproctoring_format_plan_expiry_date($display);
            if ($expirydate !== '') {
                $parts[] = '<strong>' . get_string('expirydate', 'quizaccess_quizproctoring') . '</strong> ' .
                    s($expirydate);
            }
            $line = implode(' <span class="plan-separator">|</span> ', $parts);
            $actionlink = quizaccess_quizproctoring_plan_action_link($display['action'] ?? 'buycredits');
            if ($actionlink !== '') {
                $line .= ' <span class="plan-separator">|</span> ' . $actionlink;
            }
            $html = '<div class="plan-info-box">' . $line . '</div>';
            return $html . quizaccess_quizproctoring_plan_status_note($refreshlink, $display);
        }

        $parts = [];
        $activeplan = quizaccess_quizproctoring_localize_active_plan_name(
            $display['activePlan'] ?? get_config('quizaccess_quizproctoring', 'getplanname')
        );
        if (!empty($activeplan)) {
            $parts[] = '<strong>' . get_string('activeplan', 'quizaccess_quizproctoring') . '</strong> ' .
                s($activeplan);
        }

        if ((int) get_config('quizaccess_quizproctoring', 'getplansubscriptioncredits')) {
            $parts[] = quizaccess_quizproctoring_plan_credits_status_html($display);
        }

        if (!empty($display['showSessionData'])) {
            $remaining = (int)($display['remainingSessions'] ?? 0);
            $total = (int)($display['totalSessions'] ?? 0);
            $parts[] = '<strong>' . get_string('sessionsremaining', 'quizaccess_quizproctoring') . '</strong> ' .
                quizaccess_quizproctoring_format_balance($remaining, $total);
        }

        $expirydate = quizaccess_quizproctoring_format_plan_expiry_date($display);
        if ($expirydate !== '') {
            $parts[] = '<strong>' . get_string('expirydate', 'quizaccess_quizproctoring') . '</strong> ' .
                s($expirydate);
        }

        $line = implode(' <span class="plan-separator">|</span> ', $parts);
        $actionlink = quizaccess_quizproctoring_plan_action_link($display['action'] ?? '');
        if ($actionlink !== '') {
            $line .= ' <span class="plan-separator">|</span> ' . $actionlink;
        }

        $html = '<div class="plan-info-box">' . $line . '</div>';
        return $html . quizaccess_quizproctoring_plan_status_note($refreshlink, $display);
    }

    // Getplaninfo=0 covers real expiry and credit/overdraft exhaustion. Do not
    // ...call an exhausted credit plan "expired" when the date is still valid.
    $expiryts = quizaccess_quizproctoring_get_plan_expiry_timestamp($display);
    $expired = $expiryts > 0 && $expiryts < time();
    $usescredits = quizaccess_quizproctoring_is_credit_plan($display)
        || (int) get_config('quizaccess_quizproctoring', 'getplansubscriptioncredits');
    $creditsexhausted = !$expired && $usescredits && quizaccess_quizproctoring_credits_exhausted();

    if ($creditsexhausted) {
        $warning = get_string('plancreditsexhausted', 'quizaccess_quizproctoring');
        $action = $display['action'] ?? 'buycredits';
    } else {
        $warning = get_string('noactiveplan', 'quizaccess_quizproctoring');
        $action = $display['action'] ?? 'renew';
        if (($display['planType'] ?? '') === 'free') {
            $action = 'upgrade';
        } else if (quizaccess_quizproctoring_is_credit_plan($display)) {
            $action = $display['action'] ?? 'buycredits';
        }
    }

    $box = '<div class="plan-warning-box"><strong>' . $warning . '</strong>';
    $link = quizaccess_quizproctoring_plan_action_link($action);
    if ($link !== '') {
        $box .= '<span class="plan-separator">|</span> ' . $link;
    }
    $box .= '</div>';
    return $box . quizaccess_quizproctoring_plan_status_note($refreshlink, $display);
}

/**
 * Store plan display data returned by the ProctorLink API.
 *
 * @param array $data Decoded API response.
 * @return void
 */
function quizaccess_quizproctoring_store_plan_display(array $data) {
    if (!empty($data['display']) && is_array($data['display'])) {
        set_config('getplandisplay', json_encode($data['display']), 'quizaccess_quizproctoring');
        return;
    }
    unset_config('getplandisplay', 'quizaccess_quizproctoring');
}

/**
 * Get the ProctorLink API signing key from plugin config.
 *
 * @return string|false
 */
function quizaccess_quizproctoring_get_signing_key() {
    return '6d82ba7b889b15cb76f1791b22d80235d539226a343d03e14fcf20d185dcc5f1';
}

/**
 * Store access tokens from the ProctorLink /create API response.
 *
 * @param array $response Decoded JSON response.
 * @return bool True when at least one token was stored.
 */
function quizaccess_quizproctoring_store_create_tokens(array $response) {
    $accesstoken = trim((string) ($response['accesstoken'] ?? $response['accessToken'] ?? ''));
    $accesstokensecret = trim((string) (
        $response['secrettoken']
        ?? $response['secretToken']
        ?? $response['accesstokensecret']
        ?? $response['accessTokenSecret']
        ?? ''
    ));

    $stored = false;
    if ($accesstoken !== '') {
        set_config('accesstoken', $accesstoken, 'quizaccess_quizproctoring');
        $stored = true;
    }
    if ($accesstokensecret !== '') {
        set_config('accesstokensecret', $accesstokensecret, 'quizaccess_quizproctoring');
        $stored = true;
    }
    return $stored;
}

/**
 * Sync ProctorLink plan details from the remote API into plugin config.
 *
 * @return bool True when plan data was fetched and stored successfully.
 */
function quizaccess_quizproctoring_sync_plan_from_api() {
    try {
        $planresponse = \quizaccess_quizproctoring\api::getplaninfo();
        if (empty($planresponse)) {
            set_config('getplanresponseempty', 1, 'quizaccess_quizproctoring');
            set_config('getplaninfo', 0, 'quizaccess_quizproctoring');
            set_config('getplanname', '', 'quizaccess_quizproctoring');
            unset_config('getplandisplay', 'quizaccess_quizproctoring');
            return false;
        }

        $data = json_decode($planresponse, true);
        if (!is_array($data)) {
            return false;
        }

        quizaccess_quizproctoring_store_plan_display($data);

        $plantype = isset($data['plan']['planType']) ? $data['plan']['planType'] : '';
        $planactive = !empty($data['plan']['active']);
        if (!empty($plantype)) {
            set_config('getplanresponseempty', 0, 'quizaccess_quizproctoring');
        } else {
            set_config('getplanresponseempty', 1, 'quizaccess_quizproctoring');
            unset_config('getplandisplay', 'quizaccess_quizproctoring');
        }

        $subscriptioncredits = $plantype === 'subscription'
            && isset($data['plan']['details']['credits'])
            && is_numeric($data['plan']['details']['credits']);
        if ($plantype === 'credit' || $subscriptioncredits) {
            $details = is_array($data['plan']['details'] ?? null) ? $data['plan']['details'] : [];
            $displaydata = is_array($data['display'] ?? null) ? $data['display'] : [];
            $credits = isset($details['credits']) ? (int) $details['credits'] : 0;
            if (isset($details['creditBalance'])) {
                $credits = (int) $details['creditBalance'];
            } else if (isset($details['creditsRemaining'])) {
                $credits = (int) $details['creditsRemaining'];
            }
            $totalcreditsbought = 0;
            if (isset($details['totalCredits'])) {
                $totalcreditsbought = (int) $details['totalCredits'];
            } else if (isset($details['creditHistory']) && is_array($details['creditHistory'])) {
                foreach ($details['creditHistory'] as $history) {
                    if (isset($history['creditsBought'])) {
                        $totalcreditsbought += (int) $history['creditsBought'];
                    }
                }
            }
            // Prefer the dashboard display block (remainingCredits / creditsRemaining / creditBalance).
            if (
                isset($displaydata['remainingCredits']) ||
                isset($displaydata['creditsRemaining']) ||
                isset($displaydata['creditBalance']) ||
                isset($displaydata['totalCredits'])
            ) {
                $credits = (int) (
                    $displaydata['remainingCredits']
                    ?? $displaydata['creditsRemaining']
                    ?? $displaydata['creditBalance']
                    ?? $credits
                );
                $totalcreditsbought = (int) ($displaydata['totalCredits'] ?? $totalcreditsbought);
            }

            $overdraftlimit = (int) (
                $displaydata['overdraftLimit']
                ?? $details['overdraftLimit']
                ?? 0
            );
            $overdraftused = 0;
            if (
                array_key_exists('overdraft', $displaydata) &&
                $displaydata['overdraft'] !== null &&
                $displaydata['overdraft'] !== ''
            ) {
                [$overdraftlimit, $overdraftused] = quizaccess_quizproctoring_parse_overdraft_fields(
                    $displaydata['overdraft'],
                    $overdraftlimit
                );
            } else if (
                array_key_exists('overdraft', $details) &&
                $details['overdraft'] !== null &&
                $details['overdraft'] !== ''
            ) {
                [$overdraftlimit, $overdraftused] = quizaccess_quizproctoring_parse_overdraft_fields(
                    $details['overdraft'],
                    $overdraftlimit
                );
            } else if ($credits < 0) {
                $overdraftused = abs($credits);
            }

            $expiretimestamp = null;
            if (isset($details['current_end'])) {
                $expiretimestamp = (int) $details['current_end'];
            } else if (isset($details['expireDate'])) {
                $expiretimestamp = (int) $details['expireDate'];
            } else if (isset($details['expiryDate']) && is_numeric($details['expiryDate'])) {
                $expiretimestamp = (int) $details['expiryDate'];
            } else if (isset($details['expiryTimestamp'])) {
                $expiretimestamp = (int) $details['expiryTimestamp'];
            } else if (isset($displaydata['expiryTimestamp'])) {
                $expiretimestamp = (int) $displaydata['expiryTimestamp'];
            }
            $expiretimestamp = quizaccess_quizproctoring_normalize_plan_timestamp($expiretimestamp);

            if ($subscriptioncredits) {
                // A plan refresh must not put back credits this site already spent
                // ...while the service still reports the same balance.
                $rawcredits = (int) $details['credits'];
                $seen = get_config('quizaccess_quizproctoring', 'getplancreditsfromapi');
                $local = get_config('quizaccess_quizproctoring', 'getplancredits');
                if ($seen !== false && (int) $seen === $rawcredits && (int) $local < $rawcredits) {
                    $credits = (int) $local;
                }
                set_config('getplancreditsfromapi', $rawcredits, 'quizaccess_quizproctoring');
                set_config('getplansubscriptioncredits', 1, 'quizaccess_quizproctoring');
            } else {
                unset_config('getplansubscriptioncredits', 'quizaccess_quizproctoring');
                unset_config('getplancreditsfromapi', 'quizaccess_quizproctoring');
            }

            set_config('getplancredits', $credits, 'quizaccess_quizproctoring');
            set_config('getplantotalcredits', $totalcreditsbought, 'quizaccess_quizproctoring');
            set_config('getplanexpiry', $expiretimestamp, 'quizaccess_quizproctoring');
            set_config('getplanoverdraftlimit', $overdraftlimit, 'quizaccess_quizproctoring');
            set_config('getplanoverdraftused', $overdraftused, 'quizaccess_quizproctoring');

            // Keep display keys the rest of the plugin already understands.
            if (!empty($data['display']) && is_array($data['display'])) {
                $data['display']['remainingCredits'] = $credits;
                $data['display']['creditsRemaining'] = $credits;
                $data['display']['creditBalance'] = $credits;
                $data['display']['totalCredits'] = $totalcreditsbought;
                $data['display']['overdraftLimit'] = $overdraftlimit;
                $data['display']['overdraft'] = $overdraftused > 0 ? $overdraftused : null;
                if ($expiretimestamp > 0) {
                    $data['display']['expiryTimestamp'] = $expiretimestamp;
                }
                quizaccess_quizproctoring_store_plan_display($data);
            }

            $expired = $expiretimestamp > 0 && $expiretimestamp < time();
            $planname = $displaydata['activePlan'] ?? $data['plan']['planName'] ?? 'credit';
            // Credits at 0 with unused overdraft, or a negative balance still
            // ...inside the overdraft limit, keep the plan active.
            $hascreditroom = $credits > 0 || ($overdraftlimit > 0 && $overdraftused < $overdraftlimit);
            if ($hascreditroom && $planactive && !$expired) {
                set_config('getplaninfo', 1, 'quizaccess_quizproctoring');
                set_config('getplanname', $planname, 'quizaccess_quizproctoring');
            } else {
                set_config('getplaninfo', 0, 'quizaccess_quizproctoring');
                set_config('getplanname', $planname, 'quizaccess_quizproctoring');
            }
            return true;
        }

        $expiretimestamp = null;
        if (isset($data['plan']['details']['current_end'])) {
            $expiretimestamp = (int)$data['plan']['details']['current_end'];
        } else if (isset($data['plan']['details']['expiryDate'])) {
            $expiretimestamp = (int)$data['plan']['details']['expiryDate'];
        } else if (isset($data['plan']['details']['expireDate'])) {
            $expiretimestamp = (int)$data['plan']['details']['expireDate'];
        } else if (isset($data['display']['expiryTimestamp'])) {
            $expiretimestamp = (int)$data['display']['expiryTimestamp'];
        }

        unset_config('getplansubscriptioncredits', 'quizaccess_quizproctoring');
        unset_config('getplancreditsfromapi', 'quizaccess_quizproctoring');
        set_config('getplancredits', 0, 'quizaccess_quizproctoring');
        set_config('getplantotalcredits', 0, 'quizaccess_quizproctoring');

        if ($expiretimestamp !== null) {
            if ($expiretimestamp > 9999999999) {
                $expiretimestamp = (int)($expiretimestamp / 1000);
            }
            $expired = $expiretimestamp < time();
            set_config('getplanexpiry', $expiretimestamp, 'quizaccess_quizproctoring');
            if ($planactive && !$expired) {
                set_config('getplaninfo', 1, 'quizaccess_quizproctoring');
                if (!empty($data['plan']['planName'])) {
                    set_config('getplanname', $data['plan']['planName'], 'quizaccess_quizproctoring');
                }
            } else {
                set_config('getplaninfo', 0, 'quizaccess_quizproctoring');
                set_config('getplanname', $data['plan']['planName'] ?? '', 'quizaccess_quizproctoring');
            }
            return true;
        }

        if ($planactive && !empty($data['plan']['planName'])) {
            set_config('getplanexpiry', 0, 'quizaccess_quizproctoring');
            set_config('getplaninfo', 1, 'quizaccess_quizproctoring');
            set_config('getplanname', $data['plan']['planName'], 'quizaccess_quizproctoring');
            return true;
        }

        set_config('getplanexpiry', 0, 'quizaccess_quizproctoring');
        set_config('getplaninfo', 0, 'quizaccess_quizproctoring');
        set_config('getplanname', '', 'quizaccess_quizproctoring');
        return false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * What each kind of finding costs the score, and how it reads in the report.
 *
 * Three severities and nothing else: minor 3, moderate 10, serious 25. A
 * sustained face mismatch carries 45 because at 25 a lone confirmed
 * impersonation would score 75, which reads as "worth a look" for the one
 * finding that is never worth a look. It is a weight, not an exception: the
 * arithmetic stays uniform.
 *
 * A kind absent from this map is recorded as a finding and scores nothing.
 * Microphone alerts sit there deliberately. They fire on noise, reviewers have
 * told us they are not useful, and a signal nobody trusts must not move a
 * number everybody reads.
 *
 * @return array Kind => [severity, corroborated severity]
 */
function quizaccess_quizproctoring_finding_weights() {
    return [
        // Behaviour: cheap to observe, weak alone, strong when the answer
        // ...trail agrees. These are the ones corroboration was built for.
        'tabswitch' => [3, 25],
        'splitscreen' => [3, 25],
        'pagereload' => [0, 0],
        // Environment.
        'multifaces' => [10, 25],
        'object' => [10, 25],
        'lookaway' => [3, 10],
        'eyesclosed' => [3, 10],
        'facemask' => [3, 10],
        // Identity.
        'facemismatch' => [45, 45],
        'noface' => [10, 25],
        // The attempt was submitted because the warning limit was reached.
        // 50 points is the high-risk line, so this one finding puts the
        // ...attempt there even when the warnings themselves cost less.
        'proctorfailed' => [50, 50],
        // The record itself: we could not see, and the attempt carried on.
        'cameraoff' => [10, 25],
        'screenstopped' => [10, 25],
        // Recorded, never scored.
        'microphoneoff' => [0, 0],
    ];
}

/**
 * Map the statuses stored against images onto finding kinds.
 *
 * Statuses describe a frame; findings describe the attempt. Several statuses
 * collapse onto one kind on purpose: a reviewer deciding what to do does not
 * need to know whether the camera was unplugged or blocked.
 *
 * @return array Status => finding kind
 */
function quizaccess_quizproctoring_finding_kinds() {
    return [
        QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED => 'tabswitch',
        QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED => 'splitscreen',
        QUIZACCESS_QUIZPROCTORING_PAGERELOADED => 'pagereload',
        QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED => 'multifaces',
        QUIZACCESS_QUIZPROCTORING_OBJECTDETECTED => 'object',
        QUIZACCESS_QUIZPROCTORING_LEFTMOVEDETECTED => 'lookaway',
        QUIZACCESS_QUIZPROCTORING_RIGHTMOVEDETECTED => 'lookaway',
        QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED => 'eyesclosed',
        QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED => 'facemask',
        QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED => 'facemismatch',
        QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED => 'noface',
        QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED => 'cameraoff',
        QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED => 'cameraoff',
        QUIZACCESS_QUIZPROCTORING_SCREENSHARESTOPPED => 'screenstopped',
        QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED => 'microphoneoff',
    ];
}

/**
 * How many times one kind of finding can move the score.
 *
 * Three tab switches are worse than one. Thirty are not ten times worse than
 * three, and a scale that says so is one reviewers stop trusting.
 */
define('QUIZACCESS_QUIZPROCTORING_SCORE_KIND_CAP', 3);

/**
 * Captures of the same kind closer together than this are one finding.
 *
 * A candidate who looks away for two minutes produces a capture every interval
 * for two minutes. That is one thing that happened, not eight.
 */
define('QUIZACCESS_QUIZPROCTORING_FINDING_GAP', 90);

/**
 * Marks an interval row copied from a validated ProctorLink frame.
 *
 * The score already has a remote finding for that frame. Building a second
 * finding from the stored picture would count it twice.
 */
define('QUIZACCESS_QUIZPROCTORING_REMOTE_IMAGE', 'proctorlink');

/**
 * Whether a teacher-approved face picture covers this remote mismatch.
 *
 * Verify later stores the verdict as a remote finding and marks the picture
 * with that verdict. Approving the picture skips the local row, and the
 * remote finding has to be skipped with it or recalculate still charges it.
 * An unapproved mismatch in the same window keeps the finding.
 *
 * @param stdClass $finding Remote finding
 * @param array $rows Face-mismatch pictures for the attempt
 * @param int $attemptid Attempt id
 * @return bool
 */
function quizaccess_quizproctoring_approved_face_covers_finding($finding, array $rows, int $attemptid): bool {
    if (($finding->kind ?? '') !== 'facemismatch' || ($finding->source ?? '') !== 'remote') {
        return false;
    }
    $stored = json_decode((string) ($finding->detail ?? ''), true);
    $seq = is_array($stored) ? (int) ($stored['seq'] ?? 0) : 0;
    $start = (int) $finding->timestart;
    $end = (int) ($finding->timeend ?: $start);
    $approved = false;
    $open = false;
    foreach ($rows as $row) {
        $matches = false;
        if ($seq > 0 && quizaccess_quizproctoring_local_frame_seq($row, $attemptid) === $seq) {
            $matches = true;
        }
        if (
            !$matches &&
            $seq > 0 &&
            preg_match('/^r' . $attemptid . '_' . $seq . '\.jpg$/', (string) $row->userimg)
        ) {
            $matches = true;
        }
        $time = (int) $row->timecreated;
        if (!$matches && $time >= ($start - 30) && $time <= ($end + 30)) {
            $matches = true;
        }
        if (!$matches) {
            continue;
        }
        if (!empty($row->teacherapproved)) {
            $approved = true;
        } else {
            $open = true;
        }
    }
    return $approved && !$open;
}

/**
 * Turn an attempt's stored image rows into findings.
 *
 * Runs of the same status collapse into one finding carrying its start, its
 * end and how many captures it covered, so the score no longer depends on how
 * often the quiz happens to capture. A quiz on a 15 second interval and one on
 * a minute produce the same finding for the same behaviour.
 *
 * Rewrites the attempt's findings each time, so a re-score after a model fix
 * or a settings change cannot leave two generations of rows behind.
 *
 * @param stdClass $attempt Row from quiz_attempts
 * @return array The findings written, in time order
 */
function quizaccess_quizproctoring_build_findings($attempt) {
    global $DB;

    $kinds = quizaccess_quizproctoring_finding_kinds();
    $rows = $DB->get_records_select(
        'quizaccess_quizproctoring_da',
        'attemptid = :attemptid AND deleted = 0 AND status IS NOT NULL AND status <> :empty' .
            ' AND (response IS NULL OR ' . $DB->sql_compare_text('response') . ' <> :remote)',
        [
            'attemptid' => $attempt->id,
            'empty' => '',
            'remote' => QUIZACCESS_QUIZPROCTORING_REMOTE_IMAGE,
        ],
        'timecreated ASC',
        'id, userid, quizid, attemptid, status, timecreated, userimg, teacherapproved'
    );

    $open = [];
    $findings = [];
    foreach ($rows as $row) {
        if (!empty($row->teacherapproved) || !isset($kinds[$row->status])) {
            continue;
        }
        $kind = $kinds[$row->status];
        $time = (int) $row->timecreated;

        if (
            isset($open[$kind]) &&
            $time - $open[$kind]->timeend <= QUIZACCESS_QUIZPROCTORING_FINDING_GAP
        ) {
            $open[$kind]->timeend = $time;
            $open[$kind]->occurrences++;
            continue;
        }

        $finding = (object) [
            'quizid' => (int) $row->quizid,
            'userid' => (int) $row->userid,
            'attemptid' => (int) $attempt->id,
            'kind' => $kind,
            'severity' => 0,
            'corroborated' => 0,
            'occurrences' => 1,
            'timestart' => $time,
            'timeend' => $time,
            'detail' => null,
            'timecreated' => time(),
        ];
        $open[$kind] = $finding;
        $findings[] = $finding;
    }

    // Only what the browser saw is rebuilt. Findings pulled from ProctorLink's
    // ...analysis are the other half of the picture and are not ours to discard.
    $DB->delete_records('quizaccess_quizproctoring_fi', [
        'attemptid' => $attempt->id,
        'source' => 'local',
    ]);
    foreach ($findings as $finding) {
        $finding->source = 'local';
        $finding->id = $DB->insert_record('quizaccess_quizproctoring_fi', $finding);
    }

    // Everything already pulled joins them, so the score covers both halves.
    // A teacher-approved face picture drops the remote mismatch it belongs to.
    $facemismatches = $DB->get_records_select(
        'quizaccess_quizproctoring_da',
        'attemptid = :attemptid AND deleted = 0 AND status = :facestatus',
        [
            'attemptid' => $attempt->id,
            'facestatus' => QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED,
        ],
        '',
        'id, status, timecreated, userimg, response, teacherapproved'
    );
    $remote = $DB->get_records('quizaccess_quizproctoring_fi', [
        'attemptid' => $attempt->id,
        'source' => 'remote',
    ], 'timestart ASC');
    foreach ($remote as $finding) {
        if (
            quizaccess_quizproctoring_approved_face_covers_finding(
                $finding,
                $facemismatches,
                (int) $attempt->id
            )
        ) {
            continue;
        }
        $findings[] = $finding;
    }

    usort($findings, function ($a, $b) {
        return ((int) $a->timestart) <=> ((int) $b->timestart);
    });

    return $findings;
}

/**
 * How much of the attempt we actually observed, as a percentage.
 *
 * Expected captures come from the webcam interval and the attempt's length;
 * what arrived comes from stored webcam rows only. Shared-screen stills are
 * not in that cadence, so counting them would inflate coverage. Pending,
 * not-proctored and reprocess-failed rows are also excluded: they are stored,
 * but they are not observed evidence yet. Screen-only attempts have no webcam
 * interval to measure, so they report full coverage. Reported beside the score
 * and never folded into it: a clean score on a third of an attempt is not a
 * clean attempt, and a number that mixes the two cannot be explained to the
 * student it is used against.
 *
 * @param stdClass $attempt Row from quiz_attempts
 * @param stdClass|false $settings Quiz proctoring settings
 * @return int 0 to 100
 */
function quizaccess_quizproctoring_attempt_coverage($attempt, $settings) {
    global $DB;

    $finish = (int) ($attempt->timefinish ?: time());
    $elapsed = max(0, $finish - (int) $attempt->timestart);
    $interval = 0;
    if (is_object($settings) && isset($settings->time_interval)) {
        $interval = (int) $settings->time_interval;
    }
    if ($interval <= 0 || $elapsed <= 0) {
        // Nothing to measure against. Unknown coverage is reported as full
        // ...rather than as a failure: the alternative marks every attempt on a
        // ...site with no interval set as not assessable.
        return 100;
    }
    if (!empty($attempt->quiz) && quizaccess_quizproctoring_screenshare_only_enabled((int) $attempt->quiz)) {
        return 100;
    }

    $expected = (int) floor($elapsed / $interval);
    if ($expected <= 1) {
        return 100;
    }

    $screen = quizaccess_quizproctoring_screen_evidence_sql('cov');
    // Pending / skipped / failed rows are stored, but they are not observed
    // ...webcam evidence yet. Counting them makes verify-later look fully covered
    // ...before any frame has been analysed.
    $received = $DB->count_records_select(
        'quizaccess_quizproctoring_da',
        "attemptid = :attemptid AND deleted = 0 AND userimg IS NOT NULL AND userimg <> :empty
          AND {$screen['sql_not']}
          AND (status IS NULL OR status NOT IN (:covpending, :covnotproctored, :covfailed))",
        [
            'attemptid' => $attempt->id,
            'empty' => '',
            'covpending' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
            'covnotproctored' => QUIZACCESS_QUIZPROCTORING_NOTPROCTORED,
            'covfailed' => QUIZACCESS_QUIZPROCTORING_REPROCESSFAILED,
        ] + $screen['params']
    );

    return (int) max(0, min(100, round($received / $expected * 100)));
}

/**
 * Score one attempt from its findings.
 *
 * 100 minus the weight of each finding, each kind counted at most three times,
 * floored at zero. No curve and no exceptions: a model anybody can check by
 * hand is one we can defend when a student disputes it.
 *
 * Corroboration is applied by whoever built the findings. This only reads the
 * flag, so the arithmetic is the same whichever basis the site runs on.
 *
 * @param array $findings Findings for the attempt
 * @return array score, deducted and the kinds that paid, heaviest first
 */
function quizaccess_quizproctoring_score_from_findings(array $findings) {
    $weights = quizaccess_quizproctoring_finding_weights();
    $counted = [];
    $perkind = [];
    $total = 0;

    foreach ($findings as $finding) {
        $kind = $finding->kind;
        if (!isset($weights[$kind])) {
            continue;
        }
        $counted[$kind] = ($counted[$kind] ?? 0) + 1;
        $weight = empty($finding->corroborated) ? $weights[$kind][0] : $weights[$kind][1];
        // Recorded on the finding itself, so a score can still be explained a
        // ...year later when the weights in the dashboard have moved on. A
        // finding past the per-kind cap keeps this weight so reviewers can see
        // why it cost nothing, rather than looking like a genuinely free kind.
        $finding->severity = $weight;
        if ($counted[$kind] > QUIZACCESS_QUIZPROCTORING_SCORE_KIND_CAP) {
            continue;
        }
        if ($weight <= 0) {
            continue;
        }
        $total += $weight;
        $perkind[$kind] = ($perkind[$kind] ?? 0) + $weight;
    }

    arsort($perkind);

    return [
        'score' => (int) max(0, 100 - $total),
        'deducted' => $total,
        'perkind' => $perkind,
    ];
}

/**
 * The band a score falls in, or that we did not see enough to say.
 *
 * @param int $score 0 to 100
 * @param int $coverage 0 to 100
 * @return string full, clean, review, serious or notassessable
 */
function quizaccess_quizproctoring_score_band($score, $coverage) {
    if ($coverage < 80) {
        return 'notassessable';
    }
    return quizaccess_quizproctoring_score_level($score);
}

/**
 * The risk colour a score uses, whether or not coverage was high enough to store a band.
 *
 * A perfect score is its own level. Low risk starts at 85 and stops at 99.
 *
 * @param int $score 0 to 100
 * @return string full, clean, review or serious
 */
function quizaccess_quizproctoring_score_level($score) {
    if ($score >= 100) {
        return 'full';
    }
    if ($score >= 85) {
        return 'clean';
    }
    if ($score >= 51) {
        return 'review';
    }
    return 'serious';
}

/**
 * SQL for the score range behind one risk colour.
 *
 * @param string $field Score column, already a trusted identifier
 * @param string $level full, clean, review or serious
 * @param string $paramprefix Named-parameter prefix unique within the query
 * @return string
 */
function quizaccess_quizproctoring_score_level_sql(string $field, string $level, string $paramprefix): string {
    if ($level === 'full') {
        return "$field >= :{$paramprefix}full";
    }
    if ($level === 'clean') {
        return "$field >= :{$paramprefix}low AND $field < :{$paramprefix}full";
    }
    if ($level === 'review') {
        return "$field >= :{$paramprefix}mid AND $field <= :{$paramprefix}high";
    }
    return "$field <= :{$paramprefix}high";
}

/**
 * Parameters for quizaccess_quizproctoring_score_level_sql().
 *
 * @param string $level full, clean, review or serious
 * @param string $paramprefix Named-parameter prefix unique within the query
 * @return array
 */
function quizaccess_quizproctoring_score_level_params(string $level, string $paramprefix): array {
    if ($level === 'full') {
        return [$paramprefix . 'full' => 100];
    }
    if ($level === 'clean') {
        return [$paramprefix . 'low' => 85, $paramprefix . 'full' => 100];
    }
    if ($level === 'review') {
        return [$paramprefix . 'mid' => 51, $paramprefix . 'high' => 84];
    }
    return [$paramprefix . 'high' => 50];
}

/**
 * The one line a reviewer reads in the list.
 *
 * Built from the two heaviest kinds, with what actually happened rather than a
 * count of alerts: "Left the quiz 4 times, 6 minutes in total" is a decision a
 * reviewer can make without opening anything. "7 alerts" is not.
 *
 * @param array $findings Findings for the attempt
 * @param array $perkind Weight paid per kind, heaviest first
 * @return string
 */
function quizaccess_quizproctoring_score_summary(array $findings, array $perkind) {
    if (empty($perkind)) {
        return get_string('scorenofindings', 'quizaccess_quizproctoring');
    }

    $bykind = [];
    foreach ($findings as $finding) {
        $bykind[$finding->kind][] = $finding;
    }

    $parts = [];
    foreach (array_slice(array_keys($perkind), 0, 2) as $kind) {
        $group = $bykind[$kind] ?? [];
        $times = count($group);
        $seconds = 0;
        foreach ($group as $finding) {
            $seconds += max(0, (int) $finding->timeend - (int) $finding->timestart);
        }
        $a = (object) [
            'times' => $times,
            'duration' => format_time(max(0, $seconds)),
        ];
        $key = $seconds > 0 ? 'scoreline_' . $kind . '_duration' : 'scoreline_' . $kind;
        if ($kind === 'proctorfailed') {
            foreach ($group as $finding) {
                $stored = json_decode((string) ($finding->detail ?? ''), true);
                if (is_array($stored) && ($stored['reason'] ?? '') === 'teacher') {
                    $key = 'scoreline_proctorfailed_teacher';
                    break;
                }
            }
        }
        if (!get_string_manager()->string_exists($key, 'quizaccess_quizproctoring')) {
            $key = $seconds > 0 ? 'scoreline_generic_duration' : 'scoreline_generic';
            $a->kind = get_string('finding_' . $kind, 'quizaccess_quizproctoring');
        }
        $parts[] = get_string($key, 'quizaccess_quizproctoring', $a);
    }

    // Say when the answer trail agreed. It is the difference between "they
    // ...left the quiz" and "they left the quiz and came back to change an
    // ...answer", and it is the reason the score is what it is.
    foreach ($findings as $finding) {
        if (!empty($finding->corroborated)) {
            $parts[] = get_string('scorecorroborated', 'quizaccess_quizproctoring');
            break;
        }
    }

    return implode('; ', $parts);
}

/**
 * Proctoring settings stored for a quiz.
 *
 * @param int $quizid quiz.id
 * @return stdClass|false
 */
function quizaccess_quizproctoring_get_quiz_settings($quizid) {
    global $DB;
    $quizid = (int) $quizid;
    // Unique key is (quizid, enableproctoring), so a quiz can have both an
    // enabled and a disabled row. Prefer the enabled settings when both exist.
    $settings = $DB->get_record('quizaccess_quizproctoring', [
        'quizid' => $quizid,
        'enableproctoring' => 1,
    ]);
    if ($settings) {
        return $settings;
    }
    return $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid], '*', IGNORE_MULTIPLE);
}

/**
 * Whether a Verify later attempt still has frames waiting on their analysis.
 *
 * Those frames are stored here as soon as they are captured, with no result.
 * Scoring before the response arrives counts an attempt the camera has not
 * been checked for yet.
 *
 * @param int $attemptid Attempt id
 * @param stdClass|false|null $settings Quiz proctoring settings
 * @return bool
 */
function quizaccess_quizproctoring_attempt_awaiting_image_response($attemptid, $settings) {
    global $DB;

    if (quizaccess_quizproctoring_session_mode($settings) !== 'verify_later') {
        return false;
    }

    return $DB->record_exists('quizaccess_quizproctoring_da', [
        'attemptid' => (int) $attemptid,
        'deleted' => 0,
        'status' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
    ]);
}

/**
 * Why this attempt counts as proctor-failed, if it does.
 *
 * Auto-submit from the warning threshold and a live-proctor terminate both
 * use the same score weight. The reason is kept so the journey can say which.
 *
 * @param int $attemptid Attempt id
 * @return string|null autosubmit, teacher, or null when neither applies
 */
function quizaccess_quizproctoring_proctor_failed_reason($attemptid): ?string {
    global $DB;

    $attemptid = (int) $attemptid;
    if ($attemptid <= 0) {
        return null;
    }
    $row = $DB->get_record_select(
        'quizaccess_quizproctoring_ma',
        'attemptid = :attemptid AND deleted = 0 AND (isautosubmit = 1 OR issubmitbyteacher = 1)',
        ['attemptid' => $attemptid],
        'id, isautosubmit, issubmitbyteacher',
        IGNORE_MULTIPLE
    );
    if (!$row) {
        return null;
    }
    // Teacher terminate wins the label when both flags somehow exist.
    if (!empty($row->issubmitbyteacher)) {
        return 'teacher';
    }
    if (!empty($row->isautosubmit)) {
        return 'autosubmit';
    }
    return null;
}

/**
 * Add the proctor-failed finding when the attempt was force-finished.
 *
 * Covers warning-threshold auto-submit and a teacher terminating from live
 * proctoring. Both deduct the same high-risk weight. Rebuilt with every score
 * because local findings are replaced each time.
 *
 * @param stdClass $attempt Row from quiz_attempts
 * @param array $findings Findings already built for the attempt
 * @return array
 */
function quizaccess_quizproctoring_proctor_failed_finding($attempt, array $findings): array {
    global $DB;

    $reason = quizaccess_quizproctoring_proctor_failed_reason((int) $attempt->id);
    if ($reason === null) {
        return $findings;
    }

    $when = (int) ($attempt->timefinish ?: time());
    $finding = (object) [
        'quizid' => (int) $attempt->quiz,
        'userid' => (int) $attempt->userid,
        'attemptid' => (int) $attempt->id,
        'kind' => 'proctorfailed',
        'source' => 'local',
        'severity' => 0,
        'corroborated' => 0,
        'occurrences' => 1,
        'timestart' => $when,
        'timeend' => $when,
        'detail' => json_encode(['reason' => $reason]),
        'timecreated' => time(),
    ];
    $finding->id = $DB->insert_record('quizaccess_quizproctoring_fi', $finding);
    $findings[] = $finding;

    return $findings;
}

/**
 * Build the findings for one finished attempt and store its score.
 *
 * Called from the scheduled task after the attempt ends, and safe to call
 * again: findings and score are both rewritten, so a re-score after a weight
 * change or a reprocessed image lands cleanly.
 *
 * Verify later waits until the stored frames have a response. A score written
 * while they are still pending would be the attempt without its face check.
 * Plain Monitor does not score: that mode records the attempt and does not judge it.
 * Screen sharing only with Verify later or Verify live still scores from tab
 * and screen evidence.
 *
 * @param stdClass $attempt Row from quiz_attempts
 * @return stdClass|null The stored score row, or null when the quiz is not proctored,
 *         its mode does not score, or its Verify later frames are still pending
 */
function quizaccess_quizproctoring_score_attempt($attempt) {
    global $DB;

    $settings = quizaccess_quizproctoring_get_quiz_settings($attempt->quiz);
    if (!quizaccess_quizproctoring_shows_proctor_score($settings)) {
        return null;
    }
    if (quizaccess_quizproctoring_attempt_awaiting_image_response($attempt->id, $settings)) {
        return null;
    }

    // Close tab sessions left open when the attempt finished without a submit
    // path (e.g. abandon that missed the observer). Not done from the journey
    // read API, which must not delete or rewrite rows.
    \quizaccess_quizproctoring\tabsessions::close_open_for_attempt((int) $attempt->id);

    $findings = quizaccess_quizproctoring_build_findings($attempt);
    // Tab-switch findings are stamped at leave. Stretch them to the recorded
    // ...return so a changed answer in the minute after coming back still matches.
    $findings = quizaccess_quizproctoring_align_tabswitch_findings($findings, (int) $attempt->id);

    // The half of the attempt no camera can see. Read only when the site has
    // ...asked for it: an institution whose rules keep assessment data out of
    // ...proctoring gets the evidence basis and nothing from the question engine.
    $basis = quizaccess_quizproctoring_score_basis();
    if ($basis === 'evidenceandquiz') {
        $events = quizaccess_quizproctoring_answer_events($attempt);
        quizaccess_quizproctoring_corroborate($findings, $events);
        foreach ($findings as $finding) {
            if (!empty($finding->id)) {
                $DB->update_record('quizaccess_quizproctoring_fi', $finding);
            }
        }
    }

    $findings = quizaccess_quizproctoring_proctor_failed_finding($attempt, $findings);
    $result = quizaccess_quizproctoring_score_from_findings($findings);
    $coverage = quizaccess_quizproctoring_attempt_coverage($attempt, $settings);

    // The weights the scoring just applied, written back onto the rows they
    // ...came from. A finding beyond the per-kind cap keeps the weight it would
    // ...have carried, which is what lets a reviewer see why it cost nothing.
    foreach ($findings as $finding) {
        if (!empty($finding->id) && (int) $finding->severity > 0) {
            $DB->set_field(
                'quizaccess_quizproctoring_fi',
                'severity',
                (int) $finding->severity,
                ['id' => $finding->id]
            );
        }
    }

    $row = (object) [
        'quizid' => (int) $attempt->quiz,
        'userid' => (int) $attempt->userid,
        'attemptid' => (int) $attempt->id,
        'score' => $result['score'],
        'band' => quizaccess_quizproctoring_score_band($result['score'], $coverage),
        // Recorded on the score, because a 78 from evidence alone and a 78
        // ...with the answer trail behind it are not the same claim.
        'basis' => $basis,
        'coverage' => $coverage,
        'findings' => count($findings),
        'summary' => quizaccess_quizproctoring_score_summary($findings, $result['perkind']),
        'timecalculated' => time(),
    ];

    $existing = $DB->get_record('quizaccess_quizproctoring_sc', ['attemptid' => $attempt->id]);
    if ($existing) {
        $row->id = $existing->id;
        $DB->update_record('quizaccess_quizproctoring_sc', $row);
    } else {
        $row->id = $DB->insert_record('quizaccess_quizproctoring_sc', $row);
    }

    return $row;
}

/**
 * Score every finished attempt that does not have a current score.
 *
 * An attempt is re-scored when its images have changed since the score was
 * written, which is what picks up a Verify later analysis landing after the
 * attempt finished. Verify later is left out of this pass while any stored
 * frame is still pending: the score is written once that response is in.
 * Plain Monitor is left out. Screen sharing only is included: it is billed as
 * Monitor but still scores from tab and screen evidence.
 *
 * @param int $limit Attempts per run
 * @return array scored and skipped counts
 */
function quizaccess_quizproctoring_score_pending($limit = 200) {
    global $DB;

    // Uniqueid reaches the question engine for the quiz basis.
    // Attempts that still have a retired finding are scored again so that
    // ...deduction, which is no longer calculated, drops off.
    $sql = "SELECT qa.id, qa.quiz, qa.userid, qa.timestart, qa.timefinish, qa.state,
                   qa.uniqueid, q.course AS courseid
              FROM {quiz_attempts} qa
              JOIN {quiz} q ON q.id = qa.quiz
              JOIN {quizaccess_quizproctoring} qp ON qp.quizid = qa.quiz
         LEFT JOIN {quizaccess_quizproctoring_sc} sc ON sc.attemptid = qa.id
             WHERE qa.state IN ('finished', 'abandoned')
               AND qa.preview = 0
               AND qp.enableproctoring = 1
               AND qp.proctoringmode IN (:scorelater, :scorelive)
               AND NOT (
                    qp.proctoringmode = :verifylater
                    AND (qp.screenshareonly = 0 OR qp.screenshareonly IS NULL)
                    AND EXISTS (
                        SELECT 1
                          FROM {quizaccess_quizproctoring_da} pend
                         WHERE pend.attemptid = qa.id
                           AND pend.deleted = 0
                           AND pend.status = :pendingstatus
                    )
               )
               AND (
                    sc.id IS NULL
                    OR sc.timecalculated = 0
                    OR sc.timecalculated < (
                        SELECT COALESCE(MAX(da.timemodified), 0)
                          FROM {quizaccess_quizproctoring_da} da
                         WHERE da.attemptid = qa.id AND da.deleted = 0
                    )
                    OR EXISTS (
                        SELECT 1
                          FROM {quizaccess_quizproctoring_fi} ipf
                         WHERE ipf.attemptid = qa.id
                           AND ipf.kind IN (:ipchange, :answerburst)
                    )
                    OR (
                        sc.score > :highrisk
                        AND EXISTS (
                            SELECT 1
                              FROM {quizaccess_quizproctoring_ma} failed
                             WHERE failed.attemptid = qa.id
                               AND failed.deleted = 0
                               AND (failed.isautosubmit = 1 OR failed.issubmitbyteacher = 1)
                        )
                    )
               )
          ORDER BY qa.timefinish ASC";

    $attempts = $DB->get_records_sql($sql, [
        'scorelater' => 'verify_later',
        'scorelive' => 'verify_live',
        'verifylater' => 'verify_later',
        'pendingstatus' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
        'ipchange' => 'ipchange',
        'answerburst' => 'answerburst',
        'highrisk' => 50,
    ], 0, $limit);
    $scored = 0;
    foreach ($attempts as $attempt) {
        if (quizaccess_quizproctoring_score_attempt($attempt)) {
            $scored++;
        }
    }

    return ['scored' => $scored, 'considered' => count($attempts)];
}

/**
 * What the score is allowed to read: evidence alone, or evidence and the quiz.
 *
 * Deliberately called a basis and never a mode. Mode already means Monitor,
 * Verify later or Verify live, and a setting that reuses the word would be
 * misread by everyone who has to maintain this.
 *
 * @return string evidence or evidenceandquiz
 */
function quizaccess_quizproctoring_score_basis() {
    $basis = get_config('quizaccess_quizproctoring', 'score_basis');
    return $basis === 'evidence' ? 'evidence' : 'evidenceandquiz';
}

/**
 * Whether reviewers may Approve face-mismatch images and Recalculate scores.
 *
 * Site setting Score manipulation. Default No.
 *
 * @return bool
 */
function quizaccess_quizproctoring_score_manipulation_enabled() {
    return (int) get_config('quizaccess_quizproctoring', 'score_manipulation') === 1;
}

/** A proctoring signal and an answer this far apart are treated as one finding. */
define('QUIZACCESS_QUIZPROCTORING_CORROBORATION_WINDOW', 60);

/**
 * Every moment the candidate's answers changed, in time order.
 *
 * Read from Moodle's own question engine: one step per state change, with the
 * slot it belongs to. This is the half of the attempt no camera can see, and
 * no tool sitting outside the quiz can read it.
 *
 * Step zero is the question being opened rather than answered, so it is left
 * out: counting it would make every attempt look like it answered everything
 * in the first second.
 *
 * @param stdClass $attempt Row from quiz_attempts, including uniqueid
 * @return array time, slot and sequencenumber per answer, oldest first
 */
function quizaccess_quizproctoring_answer_events($attempt) {
    global $DB;

    if (empty($attempt->uniqueid)) {
        return [];
    }

    // Only completed saves are scored events. A "change" is a complete after
    // ...any earlier response on that question — including an autosave draft.
    // Moodle stores autosave as sequencenumber -1 (not > 0). Leave-flush and
    // ...the ~60s timer both use that. Next/Previous then writes the first
    // ...complete at sequencenumber 1; counting only prior > 0 would miss the
    // ...draft and label it a first answer.
    $sql = "SELECT qas.id, qas.timecreated, qas.sequencenumber, qas.state, qas.userid, qna.slot,
                   (SELECT COUNT(1)
                      FROM {question_attempt_steps} prev
                     WHERE prev.questionattemptid = qna.id
                       AND prev.id < qas.id
                       AND prev.sequencenumber <> 0
                   ) AS priorresponses
              FROM {question_attempts} qna
              JOIN {question_attempt_steps} qas ON qas.questionattemptid = qna.id
             WHERE qna.questionusageid = :usageid
               AND qas.state = :completestate
          ORDER BY qas.timecreated ASC, qas.id ASC";

    $events = [];
    foreach (
        $DB->get_records_sql($sql, [
            'usageid' => $attempt->uniqueid,
            'completestate' => 'complete',
        ]) as $step
    ) {
        $events[] = (object) [
            'time' => (int) $step->timecreated,
            'slot' => (int) $step->slot,
            'sequencenumber' => (int) $step->sequencenumber,
            'userid' => (int) $step->userid,
            'ischanged' => ((int) $step->priorresponses) > 0,
        ];
    }

    return $events;
}

/**
 * Stretch tab-switch findings to the recorded return time.
 *
 * Leave captures stamp the finding when the student left. Corroboration looks
 * for a changed answer within a minute of the finding end — that end must be
 * when they came back, or a change after a longer absence never matches.
 *
 * @param array $findings Findings for the attempt
 * @param int $attemptid Attempt id
 * @return array Same findings, tabswitch timeend aligned when a session matches
 */
function quizaccess_quizproctoring_align_tabswitch_findings(array $findings, $attemptid) {
    global $DB;

    if (empty($findings) || (int) $attemptid <= 0) {
        return $findings;
    }
    if (!$DB->get_manager()->table_exists('quizaccess_quizproctoring_tb')) {
        return $findings;
    }

    $sessions = $DB->get_records_select(
        'quizaccess_quizproctoring_tb',
        'attemptid = :attemptid AND deleted = 0 AND returnedat > 0',
        ['attemptid' => $attemptid],
        'leftat ASC, id ASC'
    );
    if (empty($sessions)) {
        return $findings;
    }

    $used = [];
    foreach ($findings as $finding) {
        if (($finding->kind ?? '') !== 'tabswitch') {
            continue;
        }
        $start = (int) $finding->timestart;
        $bestid = null;
        $bestdiff = null;
        $best = null;
        foreach ($sessions as $sid => $session) {
            if (isset($used[$sid])) {
                continue;
            }
            $diff = abs((int) $session->leftat - $start);
            if ($diff > QUIZACCESS_QUIZPROCTORING_FINDING_GAP) {
                continue;
            }
            if ($bestdiff === null || $diff < $bestdiff) {
                $bestid = $sid;
                $bestdiff = $diff;
                $best = $session;
            }
        }
        if (!$best) {
            continue;
        }
        $returnedat = (int) $best->returnedat;
        if ($returnedat > (int) $finding->timeend) {
            $finding->timeend = $returnedat;
            if (!empty($finding->id)) {
                $DB->set_field(
                    'quizaccess_quizproctoring_fi',
                    'timeend',
                    $returnedat,
                    ['id' => (int) $finding->id]
                );
            }
        }
        $used[$bestid] = true;
    }

    return $findings;
}

/**
 * Mark the findings an answer lines up with.
 *
 * Tab leave / split-screen: any saved answer within a minute of coming back
 * corroborates. Students often select a choice then leave before Moodle has
 * written a "complete" step, so requiring a later "changed" answer misses the
 * real pattern (leave → return → answer). Other finding kinds still need a
 * changed answer, never a first one — otherwise steady answering during the
 * exam would corroborate almost everything.
 *
 * The window for tab/split is measured from the finding end (return time once
 * aligned). Other kinds still allow a match during the finding or after it.
 *
 * @param array $findings Findings for the attempt
 * @param array $events Answer events from the question engine
 * @param int $window Seconds
 * @return int How many findings were corroborated
 */
function quizaccess_quizproctoring_corroborate(array $findings, array $events, $window = null) {
    if (empty($events)) {
        return 0;
    }
    $window = $window ?? QUIZACCESS_QUIZPROCTORING_CORROBORATION_WINDOW;

    $matched = 0;
    foreach ($findings as $finding) {
        $finding->corroborated = 0;
        $kind = (string) ($finding->kind ?? '');
        $leavekind = ($kind === 'tabswitch' || $kind === 'splitscreen');
        $end = (int) ($finding->timeend ?: $finding->timestart);
        // Tab/split: only what happens after return. Other kinds: during or after.
        $from = $leavekind ? $end : (int) $finding->timestart;
        $to = $end + $window;
        foreach ($events as $event) {
            if ($event->time < $from) {
                continue;
            }
            if ($event->time > $to) {
                break;
            }
            if (!$leavekind) {
                // Prefer the journey-style change flag. Fall back to sequencenumber
                // ...for unit tests that pass bare events.
                if (isset($event->ischanged)) {
                    if (empty($event->ischanged)) {
                        continue;
                    }
                } else if ((int) $event->sequencenumber < 2) {
                    continue;
                }
            }
            $finding->corroborated = 1;
            $finding->detail = json_encode([
                'answeredslot' => $event->slot,
                'answeredat' => $event->time,
                'afterseconds' => max(0, $event->time - $end),
                'leavekind' => $leavekind ? 1 : 0,
                'changed' => !empty($event->ischanged) ? 1 : 0,
            ]);
            $matched++;
            break;
        }
    }

    return $matched;
}

/**
 * Finish pending pictures on an attempt the feed has already checked.
 *
 * The feed cursor moves on, so a later cron does not receive that attempt
 * again. A picture left pending then stays pending. Once any frame from the
 * attempt was updated, or a remote finding was stored, the check did happen
 * and the pictures still waiting are clean.
 *
 * @param int $limit Attempts per run
 * @return int Pictures finished
 */
function quizaccess_quizproctoring_finish_leftover_pending_images($limit = 50) {
    global $DB;

    $attempts = $DB->get_records_sql(
        "SELECT qa.id, qa.quiz, qa.userid, qa.timestart, qa.timefinish, qa.state,
                qa.uniqueid, q.course AS courseid
           FROM {quiz_attempts} qa
           JOIN {quiz} q ON q.id = qa.quiz
           JOIN {quizaccess_quizproctoring} qp ON qp.quizid = qa.quiz
          WHERE qa.state IN ('finished', 'abandoned')
            AND qa.preview = 0
            AND qp.proctoringmode = :mode
            AND EXISTS (
                SELECT 1
                  FROM {quizaccess_quizproctoring_da} pend
                 WHERE pend.attemptid = qa.id
                   AND pend.deleted = 0
                   AND pend.status = :pending
            )
       ORDER BY qa.timefinish ASC",
        [
            'mode' => 'verify_later',
            'pending' => QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
        ],
        0,
        $limit
    );

    $finished = 0;
    foreach ($attempts as $attempt) {
        $rows = $DB->get_records('quizaccess_quizproctoring_da', [
            'attemptid' => (int) $attempt->id,
            'deleted' => 0,
        ]);
        $checked = $DB->record_exists('quizaccess_quizproctoring_fi', [
            'attemptid' => (int) $attempt->id,
            'source' => 'remote',
        ]);
        $pending = [];
        foreach ($rows as $row) {
            if ($row->status === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING) {
                $pending[] = (int) $row->id;
                continue;
            }
            if ((string) $row->response === QUIZACCESS_QUIZPROCTORING_REMOTE_IMAGE) {
                $checked = true;
            } else if ((string) $row->status === '' && ctype_digit((string) $row->response) && (int) $row->response > 0) {
                $checked = true;
            }
        }
        if (!$checked || !$pending) {
            continue;
        }
        $now = time();
        foreach ($pending as $id) {
            $DB->set_field('quizaccess_quizproctoring_da', 'status', '', ['id' => $id]);
            $DB->set_field('quizaccess_quizproctoring_da', 'timemodified', $now, ['id' => $id]);
            $finished++;
        }
        quizaccess_quizproctoring_score_attempt($attempt);
    }

    return $finished;
}

/**
 * Bring ProctorLink's analysis back into Moodle, as findings.
 *
 * The verdict arrives as counts and flagged frames. Turning it into findings,
 * rather than storing it as its own kind of record, means the score, the
 * summary line and the report read one shape whether a finding came from the
 * browser during the attempt or from our analysis afterwards. The only
 * difference that survives is `source`, so rebuilding what the browser saw
 * never deletes what we were told.
 *
 * @param int $limit Attempts per run
 * @return array pulled, findings written and whether the cursor moved
 */
function quizaccess_quizproctoring_pull_verdicts($limit = 50) {
    global $DB;

    // Pictures left pending after an earlier pull are not in the feed again.
    // Finish those before asking for newly analysed attempts.
    quizaccess_quizproctoring_finish_leftover_pending_images();

    $cursor = (string) get_config('quizaccess_quizproctoring', 'attempt_feed_cursor');
    $feed = \quizaccess_quizproctoring\api::moodle_attempts($cursor, $limit);
    if (!is_array($feed) || !isset($feed['attempts'])) {
        // Unreachable, unauthorised or nothing useful. The cursor stays where
        // ...it was, so the next run asks for the same window rather than
        // ...skipping attempts we never saw.
        return ['pulled' => 0, 'findings' => 0, 'images' => 0, 'moved' => false];
    }

    $written = 0;
    $images = 0;
    foreach ($feed['attempts'] as $attempt) {
        $attemptid = (int) ($attempt['attemptid'] ?? 0);
        if ($attemptid <= 0) {
            continue;
        }
        $row = $DB->get_record_sql(
            "SELECT qa.id, qa.quiz, qa.userid, qa.timestart, qa.timefinish, qa.state,
                    qa.uniqueid, q.course AS courseid
               FROM {quiz_attempts} qa
               JOIN {quiz} q ON q.id = qa.quiz
              WHERE qa.id = :attemptid",
            ['attemptid' => $attemptid]
        );
        if (!$row) {
            // The attempt was deleted here after we analysed it. Nothing to
            // ...attach a finding to, and the cursor still moves past it.
            continue;
        }
        $written += quizaccess_quizproctoring_store_remote_findings($row, $attempt);
        $images += quizaccess_quizproctoring_store_remote_images($row, $attempt);

        // Verify later is scored from the frames that were waiting. The score
        // ...is written here, once those frames have a response, rather than on
        // ...the earlier pass that only saw them as pending.
        $settings = quizaccess_quizproctoring_get_quiz_settings($row->quiz);
        if (
            $settings &&
            quizaccess_quizproctoring_session_mode($settings) === 'verify_later' &&
            in_array($row->state, ['finished', 'abandoned'], true) &&
            !quizaccess_quizproctoring_attempt_awaiting_image_response($row->id, $settings)
        ) {
            quizaccess_quizproctoring_score_attempt($row);
        }
    }

    $moved = false;
    if (!empty($feed['cursor']) && $feed['cursor'] !== $cursor) {
        set_config('attempt_feed_cursor', $feed['cursor'], 'quizaccess_quizproctoring');
        $moved = true;
    }

    return [
        'pulled' => count($feed['attempts']),
        'findings' => $written,
        'images' => $images,
        'moved' => $moved,
    ];
}

/**
 * What a flagged frame means, in the language the score already speaks.
 *
 * @return array Result key => finding kind
 */
function quizaccess_quizproctoring_remote_kinds() {
    return [
        'impersonation' => 'facemismatch',
        'multiFace' => 'multifaces',
        'noFace' => 'noface',
    ];
}

/**
 * Write one attempt's analysis as findings, replacing anything pulled before.
 *
 * Each flagged frame carries its own timestamp, so remote findings collapse
 * into stretches the same way local ones do: a face missing across six
 * consecutive frames is one finding with a duration, not six alerts. That is
 * what keeps a Verify later attempt comparable with a Monitor one.
 *
 * @param stdClass $attempt Row from quiz_attempts
 * @param array $payload One entry from the feed
 * @return int Findings written
 */
function quizaccess_quizproctoring_store_remote_findings($attempt, array $payload) {
    global $DB;

    $kinds = quizaccess_quizproctoring_remote_kinds();
    $frames = $payload['flaggedFrames'] ?? [];
    usort($frames, function ($a, $b) {
        return ((int) ($a['ts'] ?? 0)) <=> ((int) ($b['ts'] ?? 0));
    });

    $open = [];
    $findings = [];
    foreach ($frames as $frame) {
        $result = is_array($frame['result'] ?? null) ? $frame['result'] : [];
        $time = (int) ($frame['ts'] ?? 0);
        if ($time <= 0) {
            continue;
        }
        foreach ($kinds as $key => $kind) {
            if (empty($result[$key])) {
                continue;
            }
            if (
                isset($open[$kind]) &&
                $time - $open[$kind]->timeend <= QUIZACCESS_QUIZPROCTORING_FINDING_GAP
            ) {
                $open[$kind]->timeend = $time;
                $open[$kind]->occurrences++;
                continue;
            }
            $finding = (object) [
                'quizid' => (int) $attempt->quiz,
                'userid' => (int) $attempt->userid,
                'attemptid' => (int) $attempt->id,
                'kind' => $kind,
                'source' => 'remote',
                'severity' => 0,
                'corroborated' => 0,
                'occurrences' => 1,
                'timestart' => $time,
                'timeend' => $time,
                // The signed link dies quickly. The picture itself is copied
                // ...into Moodle by store_remote_images(); this only remembers
                // ...which frame the finding came from.
                'detail' => json_encode([
                    'seq' => (int) ($frame['seq'] ?? 0),
                    'url' => $frame['url'] ?? null,
                ]),
                'timecreated' => time(),
            ];
            $open[$kind] = $finding;
            $findings[] = $finding;
        }
    }

    // Replace, never append: a re-pull of the same attempt must leave one
    // ...generation of rows behind, not two.
    $DB->delete_records('quizaccess_quizproctoring_fi', [
        'attemptid' => (int) $attempt->id,
        'source' => 'remote',
    ]);
    foreach ($findings as $finding) {
        $DB->insert_record('quizaccess_quizproctoring_fi', $finding);
    }

    // The attempt's score was computed without these. Clearing the timestamp
    // ...is what makes the scoring task pick it up again on its next pass.
    $DB->set_field(
        'quizaccess_quizproctoring_sc',
        'timecalculated',
        0,
        ['attemptid' => (int) $attempt->id]
    );

    return count($findings);
}

/**
 * Status a flagged frame should wear in the images report.
 *
 * One picture, so the most serious result wins when a frame carries more
 * than one. The keys are the same three the findings use.
 *
 * @param array $result Frame result object
 * @return string Stored status, or empty when nothing on the frame maps
 */
function quizaccess_quizproctoring_remote_image_status(array $result) {
    if (!empty($result['impersonation'])) {
        return QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED;
    }
    if (!empty($result['multiFace'])) {
        return QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED;
    }
    if (!empty($result['noFace'])) {
        return QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED;
    }
    return '';
}

/**
 * Download one flagged frame while its signed link is still valid.
 *
 * Clean frames never arrive with a link, and a link that is not https is
 * ignored. The body has to be an image; anything else is dropped.
 *
 * @param string $url Signed URL from the feed
 * @return string|null Image bytes, or null when the download did not land
 */
function quizaccess_quizproctoring_fetch_remote_image($url) {
    if (!is_string($url) || stripos($url, 'https://') !== 0) {
        return null;
    }

    try {
        $curl = new \curl();
        $curl->setopt([
            'CURLOPT_TIMEOUT' => 10,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_FOLLOWLOCATION' => false,
        ]);
        $body = $curl->get($url);
    } catch (Throwable $e) {
        return null;
    }

    if ($body === false || $body === null || $body === '') {
        return null;
    }
    $info = $curl->get_info();
    if ((int) ($info['http_code'] ?? 0) !== 200) {
        return null;
    }
    if (strlen($body) > 5 * 1024 * 1024) {
        return null;
    }
    $jpeg = strncmp($body, "\xFF\xD8\xFF", 3) === 0;
    $png = strncmp($body, "\x89PNG", 4) === 0;
    if (!$jpeg && !$png) {
        return null;
    }
    return $body;
}

/**
 * Sequence number stored on a Verify later frame captured on this site.
 *
 * The upload and the local copy share it, which is how a verdict finds the
 * picture it belongs to. Frames stored before that number was kept return 0.
 *
 * @param stdClass $row Image row
 * @param int $attemptid Attempt id
 * @return int
 */
function quizaccess_quizproctoring_local_frame_seq($row, $attemptid) {
    $name = (string) ($row->userimg ?? '');
    $prefix = 'p' . (int) $attemptid . '_';
    if (strpos($name, $prefix) === 0 && substr($name, -4) === '.jpg') {
        $seq = (int) substr($name, strlen($prefix), -4);
        if ($seq > 0) {
            return $seq;
        }
    }
    if (ctype_digit((string) ($row->response ?? ''))) {
        return (int) $row->response;
    }
    return 0;
}

/**
 * Apply one validated attempt to the frames already stored here.
 *
 * A checked frame that was not flagged becomes a clean image. A flagged
 * frame keeps the picture taken at capture and wears the warning. A frame
 * with no local copy is downloaded, because the signed link is the only
 * copy we have. Once the attempt was checked, every picture still marked
 * pending is finished too. Nothing is changed when the attempt was not
 * actually checked.
 *
 * @param stdClass $attempt Row from quiz_attempts
 * @param array $payload One entry from the feed
 * @return int Flagged pictures newly stored
 */
function quizaccess_quizproctoring_store_remote_images($attempt, array $payload) {
    global $DB;

    $checked = (int) ($payload['framesChecked'] ?? 0);
    if ($checked <= 0 && isset($payload['verdict']['framesChecked'])) {
        $checked = (int) $payload['verdict']['framesChecked'];
    }
    // The feed only lists an attempt after analysis. A result with no flagged
    // ...frames and no count is a clean attempt, and its pictures are still done.
    if ($checked <= 0 && (array_key_exists('flaggedFrames', $payload) || isset($payload['verdict']))) {
        $checked = 1;
    }
    $frames = $payload['flaggedFrames'] ?? [];
    if (!is_array($frames)) {
        $frames = [];
    }

    $rows = $DB->get_records('quizaccess_quizproctoring_da', [
        'attemptid' => (int) $attempt->id,
        'deleted' => 0,
    ]);
    $bylocal = [];
    $byremote = [];
    foreach ($rows as $row) {
        $seq = quizaccess_quizproctoring_local_frame_seq($row, (int) $attempt->id);
        // The sequence may be in the file name or only in the stored response.
        // Either one is enough to pair this picture with the checked frame.
        if ($seq > 0) {
            $bylocal[$seq] = $row;
        } else if ((string) $row->response === QUIZACCESS_QUIZPROCTORING_REMOTE_IMAGE) {
            $byremote[$row->userimg] = $row;
        }
    }

    $flagged = [];
    foreach ($frames as $index => $frame) {
        if (!is_array($frame)) {
            continue;
        }
        $result = is_array($frame['result'] ?? null) ? $frame['result'] : [];
        $status = quizaccess_quizproctoring_remote_image_status($result);
        if ($status === '') {
            continue;
        }
        $seq = isset($frame['seq']) ? (int) $frame['seq'] : (int) $index;
        if ($seq <= 0) {
            continue;
        }
        $flagged[$seq] = $frame;
        $flagged[$seq]['status'] = $status;
    }

    $saved = 0;
    $keptremote = [];
    if ($checked > 0) {
        foreach ($bylocal as $seq => $row) {
            if (isset($flagged[$seq])) {
                $DB->update_record('quizaccess_quizproctoring_da', (object) [
                    'id' => $row->id,
                    'status' => $flagged[$seq]['status'],
                    'response' => QUIZACCESS_QUIZPROCTORING_REMOTE_IMAGE,
                    'timemodified' => time(),
                ]);
                unset($flagged[$seq]);
                $saved++;
                continue;
            }
            if (
                $row->status === QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING ||
                (string) $row->response === QUIZACCESS_QUIZPROCTORING_REMOTE_IMAGE
            ) {
                $DB->set_field('quizaccess_quizproctoring_da', 'status', '', ['id' => $row->id]);
                $DB->set_field(
                    'quizaccess_quizproctoring_da',
                    'response',
                    (string) $seq,
                    ['id' => $row->id]
                );
                $DB->set_field('quizaccess_quizproctoring_da', 'timemodified', time(), ['id' => $row->id]);
            }
        }
        foreach ($rows as $row) {
            if ($row->status !== QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING) {
                continue;
            }
            if (isset($bylocal[quizaccess_quizproctoring_local_frame_seq($row, (int) $attempt->id)])) {
                continue;
            }
            $DB->set_field('quizaccess_quizproctoring_da', 'status', '', ['id' => $row->id]);
            $DB->set_field('quizaccess_quizproctoring_da', 'timemodified', time(), ['id' => $row->id]);
        }
    }

    foreach ($flagged as $seq => $frame) {
        $url = $frame['url'] ?? '';
        $name = 'r' . (int) $attempt->id . '_' . $seq . '.jpg';
        if (strlen($name) >= QUIZACCESS_QUIZPROCTORING_IMAGE_NAME_MAX) {
            $name = 'r' . $seq . '.jpg';
        }
        if (!is_string($url) || $url === '') {
            if (isset($byremote[$name])) {
                $keptremote[$name] = true;
            }
            continue;
        }

        $bytes = quizaccess_quizproctoring_fetch_remote_image($url);
        if ($bytes === null) {
            if (isset($byremote[$name])) {
                $keptremote[$name] = true;
            }
            continue;
        }
        $stored = quizproctoring_compress_image($bytes, 17500);
        if ($stored === false) {
            $stored = $bytes;
        }
        if (isset($byremote[$name])) {
            quizaccess_quizproctoring_delete_record_files($byremote[$name]);
            $DB->set_field('quizaccess_quizproctoring_da', 'deleted', 1, ['id' => $byremote[$name]->id]);
        }

        $time = (int) ($frame['ts'] ?? 0);
        if ($time <= 0) {
            $time = time();
        }
        $record = (object) [
            'userid' => (int) $attempt->userid,
            'quizid' => (int) $attempt->quiz,
            'user_identity' => 0,
            'userimg' => $name,
            'image_status' => 'A',
            'timecreated' => $time,
            'timemodified' => time(),
            'attemptid' => (int) $attempt->id,
            'deleted' => 0,
            'status' => $frame['status'],
            'isautosubmit' => 0,
            'response' => QUIZACCESS_QUIZPROCTORING_REMOTE_IMAGE,
        ];
        $record->id = $DB->insert_record('quizaccess_quizproctoring_da', $record);
        quizaccess_quizproctoring_store_image_file($record, 'quizaccess_quizproctoring_da', $stored);
        $keptremote[$name] = true;
        $saved++;
    }

    foreach ($byremote as $name => $row) {
        if (isset($keptremote[$name]) || strpos((string) $name, 'p') === 0) {
            continue;
        }
        quizaccess_quizproctoring_delete_record_files($row);
        $DB->set_field('quizaccess_quizproctoring_da', 'deleted', 1, ['id' => $row->id]);
    }

    return $saved;
}
