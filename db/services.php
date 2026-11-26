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
 * External functions called from the browser through core/ajax.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_quizproctoring_store_image' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'store_image',
        'description' => 'Store a webcam, screen or identity capture.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_quizproctoring_realtime_detection' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'realtime_detection',
        'description' => 'Record a live proctoring detection.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_quizproctoring_send_alert' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'send_alert',
        'description' => 'Store a teacher alert, finish an attempt, or read the eye-check flag.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_quizproctoring_set_eye_tracking' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'set_eye_tracking',
        'description' => 'Read or change eye tracking for an attempt.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_queue_warning_email' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'queue_warning_email',
        'description' => 'Queue the warning-threshold email.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_quizproctoring_reprocess_images' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'reprocess_images',
        'description' => 'Reprocess one batch of pending images.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_get_attempt_images' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'get_attempt_images',
        'description' => 'List captured images for one attempt.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_get_attempt_audio' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'get_attempt_audio',
        'description' => 'List audio recordings for one attempt.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_get_identity' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'get_identity',
        'description' => 'Return the identity document URL for an attempt.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_get_proctoring_report' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'get_proctoring_report',
        'description' => 'DataTables page for the proctoring users report.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_get_images_report' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'get_images_report',
        'description' => 'DataTables page for the course images report.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_get_review_attempts' => [
        'classname' => 'quizaccess_quizproctoring\external\api',
        'methodname' => 'get_review_attempts',
        'description' => 'DataTables page for one student review attempts list.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_record_tab_session' => [
        'classname' => 'quizaccess_quizproctoring\external\record_tab_session',
        'methodname' => 'execute',
        'description' => 'Record when the student leaves the quiz tab or comes back, with the question they were on.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'quizaccess_quizproctoring_get_attempt_journey' => [
        'classname' => 'quizaccess_quizproctoring\external\get_attempt_journey',
        'methodname' => 'execute',
        'description' => 'Journey for one attempt: the start, then each warning with its question and image.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_approve_journey_image' => [
        'classname' => 'quizaccess_quizproctoring\external\approve_journey_image',
        'methodname' => 'execute',
        'description' => 'Approve one impersonation image in the attempt journey.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_recalculate_attempt_score' => [
        'classname' => 'quizaccess_quizproctoring\external\recalculate_attempt_score',
        'methodname' => 'execute',
        'description' => 'Recalculate the proctor score after a teacher approved an image.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
    'quizaccess_quizproctoring_get_attempt_summary' => [
        'classname' => 'quizaccess_quizproctoring\external\get_attempt_summary',
        'methodname' => 'execute',
        'description' => 'Attempt summary and device information for the attempt report.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'quizaccess/quizproctoring:quizproctoringoverallreport',
    ],
];
