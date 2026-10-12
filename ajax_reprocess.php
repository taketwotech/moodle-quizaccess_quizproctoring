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
 * Reprocess one batch of pending images.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (!defined('AJAX_SCRIPT')) {
    define('AJAX_SCRIPT', true);
}
if (!defined('MOODLE_INTERNAL')) {
    require_once(__DIR__ . '/../../../../config.php');
}
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * @param int $cmid Course module id
 * @param int $quizid Quiz id
 * @param int $userid Limit to one student
 * @param int $attemptid Limit to one attempt
 * @return array
 */
function quizaccess_quizproctoring_service_reprocess($cmid, $quizid, $userid, $attemptid) {
    global $DB;
    $context = context_module::instance($cmid);
    \external_api::validate_context($context);
    require_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context);

    $proctorsettings = quizaccess_quizproctoring_effective_settings(
        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quizid])
    );
    if (quizaccess_quizproctoring_session_mode($proctorsettings) !== 'verify_live') {
        return [
            'success' => false,
            'remaining' => 0,
        ];
    }

    \core_php_time_limit::raise(QUIZACCESS_QUIZPROCTORING_REPROCESS_TIME_BUDGET + 15);
    $userfilter = $userid > 0 ? $userid : null;
    $attemptfilter = $attemptid > 0 ? $attemptid : null;
    $lockfactory = \core\lock\lock_config::get_lock_factory('quizaccess_quizproctoring_reprocess');
    $lockkey = $quizid . '_' . ($userfilter ?? 0) . '_' . ($attemptfilter ?? 0);
    $lock = $lockfactory->get_lock($lockkey, 0);
    if (!$lock) {
        return [
            'success' => false,
            'locked' => true,
        ];
    }

    try {
        $results = quizaccess_quizproctoring_reprocess_pending_images($quizid, null, $userfilter, $attemptfilter);
        $remaining = quizaccess_quizproctoring_count_pending_images($quizid, $userfilter, $attemptfilter);
        $hasmore = $remaining > 0;
        $batchcount = $results['processed'] + $results['pending'] + $results['failed'];
        $message = get_string('reprocessresult', 'quizaccess_quizproctoring', (object) [
            'processed' => $results['processed'],
            'pending' => $results['pending'],
            'failed' => $results['failed'],
            'remaining' => $remaining,
        ]);
        if ($results['processed'] === 0 && $remaining > 0 && empty($results['timedout'])) {
            $message .= ' ' . get_string('reprocessapinotavailable', 'quizaccess_quizproctoring');
        }
        return [
            'success' => true,
            'processed' => $results['processed'],
            'pending' => $results['pending'],
            'failed' => $results['failed'],
            'remaining' => $remaining,
            'hasmore' => $hasmore,
            'timedout' => !empty($results['timedout']),
            'batchcomplete' => true,
            'batchcount' => $batchcount,
            'batchsize' => QUIZACCESS_QUIZPROCTORING_REPROCESS_BATCH_SIZE,
            'message' => $message,
        ];
    } finally {
        $lock->release();
    }
}

if (!defined('QUIZACCESS_QUIZPROCTORING_AS_LIBRARY')) {
    require_login();
    require_sesskey();
    echo json_encode(quizaccess_quizproctoring_service_reprocess(
        required_param('cmid', PARAM_INT),
        required_param('quizid', PARAM_INT),
        optional_param('userid', 0, PARAM_INT),
        optional_param('attemptid', 0, PARAM_INT)
    ));
}
