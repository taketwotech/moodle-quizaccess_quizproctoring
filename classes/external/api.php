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

namespace quizaccess_quizproctoring\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Browser services for quiz proctoring.
 *
 * Called from JS through Moodle core/ajax (Service.call). Implementations live
 * in classes/service/; parameter types, sesskey and the error envelope come
 * from the external API.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api extends \external_api {
    /**
     * Load a service implementation from classes/service (Moodle API layer).
     *
     * @param string $name Service file stem, e.g. store_image
     */
    protected static function load_service(string $name): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/classes/service/' . $name . '.php');
    }

    /**
     * Response keys shared by the attempt-page calls.
     *
     * @return \external_single_structure
     */
    protected static function attempt_response(): \external_single_structure {
        return new \external_single_structure([
            'success' => new \external_value(PARAM_RAW, 'Success flag', VALUE_OPTIONAL),
            'status' => new \external_value(PARAM_RAW, 'Status', VALUE_OPTIONAL),
            'errorcode' => new \external_value(PARAM_RAW, 'Error code', VALUE_OPTIONAL),
            'error' => new \external_value(PARAM_RAW, 'Error message', VALUE_OPTIONAL),
            'message' => new \external_value(PARAM_RAW, 'Message', VALUE_OPTIONAL),
            'msg' => new \external_value(PARAM_RAW, 'Message', VALUE_OPTIONAL),
            'redirect' => new \external_value(PARAM_RAW, 'Redirect flag', VALUE_OPTIONAL),
            'url' => new \external_value(PARAM_RAW, 'Redirect URL', VALUE_OPTIONAL),
            'counted' => new \external_value(PARAM_BOOL, 'Counts toward the warning threshold', VALUE_OPTIONAL),
            'left' => new \external_value(PARAM_INT, 'Warnings still remaining', VALUE_OPTIONAL),
            'iseyecheck' => new \external_value(PARAM_INT, 'Eye-check state', VALUE_OPTIONAL),
            'eyeoffdisable' => new \external_value(PARAM_INT, 'Stored eye-check flag', VALUE_OPTIONAL),
            'intervalwait' => new \external_value(PARAM_INT, 'Seconds until the next interval capture', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Parameters for store_image.
     *
     * @return \external_function_parameters
     */
    public static function store_image_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'imgBase64' => new \external_value(PARAM_RAW, 'Image data URL', VALUE_DEFAULT, ''),
            'mainimage' => new \external_value(PARAM_BOOL, 'Identity photo', VALUE_DEFAULT, false),
            'tab' => new \external_value(PARAM_BOOL, 'Tab-switch capture', VALUE_DEFAULT, false),
            'screenimg' => new \external_value(PARAM_RAW, 'Shared-screen still', VALUE_DEFAULT, ''),
            'screenevent' => new \external_value(PARAM_ALPHA, 'Screen-sharing event', VALUE_DEFAULT, ''),
            'deviceinfo' => new \external_value(PARAM_TEXT, 'Device description', VALUE_DEFAULT, ''),
            'uploadedframes' => new \external_value(PARAM_INT, 'Uploaded frame count', VALUE_DEFAULT, -1),
            'splitscreen' => new \external_value(PARAM_BOOL, 'Split-screen capture', VALUE_DEFAULT, false),
            'devicesync' => new \external_value(PARAM_BOOL, 'Device description only', VALUE_DEFAULT, false),
            'framesync' => new \external_value(PARAM_BOOL, 'Uploaded-frame count only', VALUE_DEFAULT, false),
            'frameseq' => new \external_value(PARAM_INT, 'Verify later frame number', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Store a webcam, screen or identity capture.
     *
     * @param int $cmid Course module id
     * @param int $attemptid Attempt id
     * @param string $imgbase64 Image data URL
     * @param bool $mainimage Identity photo
     * @param bool $tab Tab-switch capture
     * @param string $screenimg Shared-screen still
     * @param string $screenevent Screen-sharing event
     * @param string $deviceinfo Device description
     * @param int $uploadedframes Uploaded frame count
     * @param bool $splitscreen Split-screen capture
     * @param bool $devicesync Device description only
     * @param bool $framesync Uploaded-frame count only, with no image
     * @param int $frameseq Verify later frame number, matching the upload
     * @return array
     */
    public static function store_image(
        $cmid,
        $attemptid,
        $imgbase64 = '',
        $mainimage = false,
        $tab = false,
        $screenimg = '',
        $screenevent = '',
        $deviceinfo = '',
        $uploadedframes = -1,
        $splitscreen = false,
        $devicesync = false,
        $framesync = false,
        $frameseq = 0
    ): array {
        $params = self::validate_parameters(self::store_image_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'imgBase64' => $imgbase64,
            'mainimage' => $mainimage,
            'tab' => $tab,
            'screenimg' => $screenimg,
            'screenevent' => $screenevent,
            'deviceinfo' => $deviceinfo,
            'uploadedframes' => $uploadedframes,
            'splitscreen' => $splitscreen,
            'devicesync' => $devicesync,
            'framesync' => $framesync,
            'frameseq' => $frameseq,
        ]);
        self::load_service('store_image');
        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        return quizaccess_quizproctoring_service_store_image(
            $params['imgBase64'],
            $params['cmid'],
            $params['attemptid'],
            $params['mainimage'],
            $params['tab'],
            $params['screenimg'],
            $params['screenevent'],
            $params['deviceinfo'],
            $params['uploadedframes'],
            $params['splitscreen'],
            $params['devicesync'],
            $params['framesync'],
            $params['frameseq']
        );
    }

    /**
     * Return description for store_image.
     *
     * @return \external_single_structure
     */
    public static function store_image_returns(): \external_single_structure {
        return self::attempt_response();
    }

    /**
     * Parameters for realtime_detection.
     *
     * @return \external_function_parameters
     */
    public static function realtime_detection_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'validate' => new \external_value(PARAM_ALPHANUMEXT, 'Detection name'),
            'imgBase64' => new \external_value(PARAM_RAW, 'Image data URL', VALUE_DEFAULT, ''),
            'mainimage' => new \external_value(PARAM_BOOL, 'Identity photo', VALUE_DEFAULT, false),
            'teachersub' => new \external_value(
                PARAM_INT,
                'Unused. A teacher disable is taken from the caller',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Record a live detection.
     *
     * @param int $cmid Course module id
     * @param int $attemptid Attempt id
     * @param string $validate Detection name
     * @param string $imgbase64 Image data URL
     * @param bool $mainimage Identity photo
     * @param int $teachersub Unused. Kept so existing clients still validate
     * @return array
     */
    public static function realtime_detection(
        $cmid,
        $attemptid,
        $validate,
        $imgbase64 = '',
        $mainimage = false,
        $teachersub = 0
    ): array {
        $params = self::validate_parameters(self::realtime_detection_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'validate' => $validate,
            'imgBase64' => $imgbase64,
            'mainimage' => $mainimage,
            'teachersub' => $teachersub,
        ]);
        self::load_service('realtime');
        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        return quizaccess_quizproctoring_service_realtime(
            $params['imgBase64'],
            $params['cmid'],
            $params['attemptid'],
            $params['mainimage'],
            $params['validate']
        );
    }

    /**
     * Return description for realtime_detection.
     *
     * @return \external_single_structure
     */
    public static function realtime_detection_returns(): \external_single_structure {
        return self::attempt_response();
    }

    /**
     * Parameters for send_alert.
     *
     * @return \external_function_parameters
     */
    public static function send_alert_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'eyeoff' => new \external_value(PARAM_BOOL, 'Read the eye-check flag', VALUE_DEFAULT, false),
            'quizid' => new \external_value(PARAM_INT, 'Quiz id', VALUE_DEFAULT, 0),
            'userid' => new \external_value(PARAM_INT, 'Student user id', VALUE_DEFAULT, 0),
            'alertmessage' => new \external_value(PARAM_TEXT, 'Alert text', VALUE_DEFAULT, ''),
            'quizsubmit' => new \external_value(PARAM_BOOL, 'Finish the attempt', VALUE_DEFAULT, false),
            'teacherid' => new \external_value(PARAM_INT, 'Teacher user id', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Store a teacher alert, finish an attempt, or read the eye-check flag.
     *
     * @param int $attemptid Attempt id
     * @param bool $eyeoff Read the eye-check flag
     * @param int $quizid Quiz id
     * @param int $userid Student user id
     * @param string $alertmessage Alert text
     * @param bool $quizsubmit Finish the attempt
     * @param int $teacherid Teacher user id
     * @return array
     */
    public static function send_alert(
        $attemptid,
        $eyeoff = false,
        $quizid = 0,
        $userid = 0,
        $alertmessage = '',
        $quizsubmit = false,
        $teacherid = 0
    ): array {
        $params = self::validate_parameters(self::send_alert_parameters(), [
            'attemptid' => $attemptid,
            'eyeoff' => $eyeoff,
            'quizid' => $quizid,
            'userid' => $userid,
            'alertmessage' => $alertmessage,
            'quizsubmit' => $quizsubmit,
            'teacherid' => $teacherid,
        ]);
        self::load_service('send_alert');
        return quizaccess_quizproctoring_service_send_alert(
            $params['attemptid'],
            $params['eyeoff'],
            $params['quizid'],
            $params['userid'],
            $params['alertmessage'],
            $params['quizsubmit'],
            $params['teacherid']
        );
    }

    /**
     * Return description for send_alert.
     *
     * @return \external_single_structure
     */
    public static function send_alert_returns(): \external_single_structure {
        return self::attempt_response();
    }

    /**
     * Parameters for set_eye_tracking.
     *
     * @return \external_function_parameters
     */
    public static function set_eye_tracking_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'userid' => new \external_value(PARAM_INT, 'Student user id'),
            'action' => new \external_value(PARAM_ALPHA, 'enable, disable or getpreference'),
            'setglobal' => new \external_value(PARAM_INT, 'Apply to every quiz', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Read or change eye tracking for an attempt.
     *
     * @param int $cmid Course module id
     * @param int $attemptid Attempt id
     * @param int $userid Student user id
     * @param string $action enable, disable or getpreference
     * @param int $setglobal Apply to every quiz
     * @return array
     */
    public static function set_eye_tracking($cmid, $attemptid, $userid, $action, $setglobal = 0): array {
        $params = self::validate_parameters(self::set_eye_tracking_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'userid' => $userid,
            'action' => $action,
            'setglobal' => $setglobal,
        ]);
        self::load_service('eye_tracking');
        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        return quizaccess_quizproctoring_service_eye_tracking(
            $params['cmid'],
            $params['attemptid'],
            $params['userid'],
            $params['action'],
            $params['setglobal']
        );
    }

    /**
     * Return description for set_eye_tracking.
     *
     * @return \external_single_structure
     */
    public static function set_eye_tracking_returns(): \external_single_structure {
        return new \external_single_structure([
            'success' => new \external_value(PARAM_BOOL, 'Whether the call succeeded'),
            'globalpreference' => new \external_value(
                PARAM_INT,
                'Global eye-tracking preference',
                VALUE_OPTIONAL,
                null,
                NULL_ALLOWED
            ),
            'error' => new \external_value(PARAM_TEXT, 'Error message', VALUE_OPTIONAL),
            'iseyecheck' => new \external_value(PARAM_INT, 'Eye-check state', VALUE_OPTIONAL),
            'action' => new \external_value(PARAM_ALPHA, 'Action applied', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Parameters for queue_warning_email.
     *
     * @return \external_function_parameters
     */
    public static function queue_warning_email_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'quizid' => new \external_value(PARAM_INT, 'Quiz id'),
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'warningemailcount' => new \external_value(PARAM_INT, 'Warnings counted in the browser'),
        ]);
    }

    /**
     * Queue the warning-threshold email.
     *
     * @param int $cmid Course module id
     * @param int $quizid Quiz id
     * @param int $attemptid Attempt id
     * @param int $warningemailcount Warnings counted in the browser
     * @return array
     */
    public static function queue_warning_email($cmid, $quizid, $attemptid, $warningemailcount): array {
        $params = self::validate_parameters(self::queue_warning_email_parameters(), [
            'cmid' => $cmid,
            'quizid' => $quizid,
            'attemptid' => $attemptid,
            'warningemailcount' => $warningemailcount,
        ]);
        self::load_service('warning_email');
        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        return quizaccess_quizproctoring_service_warning_email(
            $params['cmid'],
            $params['quizid'],
            $params['attemptid'],
            $params['warningemailcount']
        );
    }

    /**
     * Return description for queue_warning_email.
     *
     * @return \external_single_structure
     */
    public static function queue_warning_email_returns(): \external_single_structure {
        return new \external_single_structure([
            'status' => new \external_value(PARAM_ALPHA, 'queued, ignored or noaction'),
        ]);
    }

    /**
     * Parameters for reprocess_images.
     *
     * @return \external_function_parameters
     */
    public static function reprocess_images_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'quizid' => new \external_value(PARAM_INT, 'Quiz id'),
            'userid' => new \external_value(PARAM_INT, 'Limit to one student', VALUE_DEFAULT, 0),
            'attemptid' => new \external_value(PARAM_INT, 'Limit to one attempt', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Reprocess one batch of pending images.
     *
     * @param int $cmid Course module id
     * @param int $quizid Quiz id
     * @param int $userid Limit to one student
     * @param int $attemptid Limit to one attempt
     * @return array
     */
    public static function reprocess_images($cmid, $quizid, $userid = 0, $attemptid = 0): array {
        $params = self::validate_parameters(self::reprocess_images_parameters(), [
            'cmid' => $cmid,
            'quizid' => $quizid,
            'userid' => $userid,
            'attemptid' => $attemptid,
        ]);
        self::load_service('reprocess');
        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        return quizaccess_quizproctoring_service_reprocess(
            $params['cmid'],
            $params['quizid'],
            $params['userid'],
            $params['attemptid']
        );
    }

    /**
     * Return description for reprocess_images.
     *
     * @return \external_single_structure
     */
    public static function reprocess_images_returns(): \external_single_structure {
        return new \external_single_structure([
            'success' => new \external_value(PARAM_BOOL, 'Whether the batch ran'),
            'locked' => new \external_value(PARAM_BOOL, 'Another batch holds the lock', VALUE_OPTIONAL),
            'remaining' => new \external_value(PARAM_INT, 'Images still pending', VALUE_OPTIONAL),
            'processed' => new \external_value(PARAM_INT, 'Images processed', VALUE_OPTIONAL),
            'pending' => new \external_value(PARAM_INT, 'Images left pending in this batch', VALUE_OPTIONAL),
            'failed' => new \external_value(PARAM_INT, 'Images that failed', VALUE_OPTIONAL),
            'hasmore' => new \external_value(PARAM_BOOL, 'Further batches remain', VALUE_OPTIONAL),
            'timedout' => new \external_value(PARAM_BOOL, 'The time budget was reached', VALUE_OPTIONAL),
            'batchcomplete' => new \external_value(PARAM_BOOL, 'This batch finished', VALUE_OPTIONAL),
            'batchcount' => new \external_value(PARAM_INT, 'Images considered', VALUE_OPTIONAL),
            'batchsize' => new \external_value(PARAM_INT, 'Batch size', VALUE_OPTIONAL),
            'message' => new \external_value(PARAM_RAW, 'Result message', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Parameters for get_attempt_images.
     *
     * @return \external_function_parameters
     */
    public static function get_attempt_images_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'userid' => new \external_value(PARAM_INT, 'Student user id'),
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'quizid' => new \external_value(PARAM_INT, 'Quiz id'),
            'all' => new \external_value(PARAM_BOOL, 'Include images that are not warnings'),
            'page' => new \external_value(PARAM_INT, 'Page number'),
            'perpage' => new \external_value(PARAM_INT, 'Page size'),
            'evidencetype' => new \external_value(
                PARAM_ALPHA,
                'webcam, screen, or all',
                VALUE_DEFAULT,
                'all'
            ),
        ]);
    }

    /**
     * List captured images for one attempt.
     *
     * @param int $userid Student user id
     * @param int $attemptid Attempt id
     * @param int $quizid Quiz id
     * @param bool $all Include images that are not warnings
     * @param int $page Page number
     * @param int $perpage Page size
     * @param string $evidencetype webcam, screen, or all
     * @return array
     */
    public static function get_attempt_images(
        $userid,
        $attemptid,
        $quizid,
        $all,
        $page,
        $perpage,
        $evidencetype = 'all'
    ): array {
        $params = self::validate_parameters(self::get_attempt_images_parameters(), [
            'userid' => $userid,
            'attemptid' => $attemptid,
            'quizid' => $quizid,
            'all' => $all,
            'page' => $page,
            'perpage' => $perpage,
            'evidencetype' => $evidencetype,
        ]);
        self::load_service('attempt_images');
        [, , $context] = quizaccess_quizproctoring_require_quiz_context($params['quizid']);
        self::validate_context($context);
        return quizaccess_quizproctoring_service_attempt_images(
            $params['userid'],
            $params['attemptid'],
            $params['quizid'],
            $params['all'],
            $params['page'],
            $params['perpage'],
            $params['evidencetype']
        );
    }

    /**
     * Return description for get_attempt_images.
     *
     * @return \external_single_structure
     */
    public static function get_attempt_images_returns(): \external_single_structure {
        return new \external_single_structure([
            'images' => new \external_multiple_structure(
                new \external_single_structure([
                    'title' => new \external_value(PARAM_RAW, 'Image title'),
                    'img' => new \external_value(PARAM_RAW, 'Image data URL'),
                    'imagestatus' => new \external_value(PARAM_TEXT, 'Display status'),
                    'timecreated' => new \external_value(PARAM_TEXT, 'Capture time'),
                    'totalpage' => new \external_value(PARAM_INT, 'Page count'),
                    'total' => new \external_value(PARAM_INT, 'Image count'),
                ])
            ),
            'hasfocus' => new \external_value(PARAM_BOOL, 'Attempt has a focus image'),
            'haspending' => new \external_value(PARAM_BOOL, 'Attempt has a pending image'),
            'hasteacherapproved' => new \external_value(PARAM_BOOL, 'Attempt has an approved image'),
            'pendingcount' => new \external_value(PARAM_INT, 'Pending images'),
            'allowreprocess' => new \external_value(PARAM_BOOL, 'Reprocess is available'),
            'totalRecords' => new \external_value(PARAM_INT, 'Rows including the identity photo'),
            'totalPages' => new \external_value(PARAM_INT, 'Page count'),
            'currentPage' => new \external_value(PARAM_INT, 'Current page'),
            'evidencetype' => new \external_value(PARAM_ALPHA, 'Active evidence filter'),
            'webcamtotal' => new \external_value(PARAM_INT, 'Webcam image count for this filter'),
            'screentotal' => new \external_value(PARAM_INT, 'Screen capture count for this filter'),
        ]);
    }

    /**
     * Parameters for get_attempt_audio.
     *
     * @return \external_function_parameters
     */
    public static function get_attempt_audio_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'page' => new \external_value(PARAM_INT, 'Page number', VALUE_DEFAULT, 1),
            'perpage' => new \external_value(PARAM_INT, 'Page size', VALUE_DEFAULT, 20),
        ]);
    }

    /**
     * List audio recordings for one attempt.
     *
     * @param int $attemptid Attempt id
     * @param int $page Page number
     * @param int $perpage Page size
     * @return array
     */
    public static function get_attempt_audio($attemptid, $page = 1, $perpage = 20): array {
        $params = self::validate_parameters(self::get_attempt_audio_parameters(), [
            'attemptid' => $attemptid,
            'page' => $page,
            'perpage' => $perpage,
        ]);
        self::load_service('attempt_audio');
        return quizaccess_quizproctoring_service_attempt_audio(
            $params['attemptid'],
            $params['page'],
            $params['perpage']
        );
    }

    /**
     * Return description for get_attempt_audio.
     *
     * @return \external_single_structure
     */
    public static function get_attempt_audio_returns(): \external_single_structure {
        return new \external_single_structure([
            'audios' => new \external_multiple_structure(
                new \external_single_structure([
                    'audiofile' => new \external_value(PARAM_RAW, 'Audio file URL'),
                    'timecreated' => new \external_value(PARAM_TEXT, 'Capture time'),
                ])
            ),
            'currentPage' => new \external_value(PARAM_INT, 'Current page'),
            'totalPages' => new \external_value(PARAM_INT, 'Page count'),
            'total' => new \external_value(PARAM_INT, 'Audio recording count'),
        ]);
    }

    /**
     * Parameters for get_identity.
     *
     * @return \external_function_parameters
     */
    public static function get_identity_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'userid' => new \external_value(PARAM_INT, 'Student user id'),
            'attemptid' => new \external_value(PARAM_INT, 'Attempt id'),
            'quizid' => new \external_value(PARAM_INT, 'Quiz id'),
        ]);
    }

    /**
     * Return the identity document URL for an attempt.
     *
     * @param int $userid Student user id
     * @param int $attemptid Attempt id
     * @param int $quizid Quiz id
     * @return array
     */
    public static function get_identity($userid, $attemptid, $quizid): array {
        $params = self::validate_parameters(self::get_identity_parameters(), [
            'userid' => $userid,
            'attemptid' => $attemptid,
            'quizid' => $quizid,
        ]);
        self::load_service('identity');
        [, , $context] = quizaccess_quizproctoring_require_report_access($params['quizid']);
        self::validate_context($context);
        return quizaccess_quizproctoring_service_identity(
            $params['userid'],
            $params['attemptid'],
            $params['quizid']
        );
    }

    /**
     * Return description for get_identity.
     *
     * @return \external_single_structure
     */
    public static function get_identity_returns(): \external_single_structure {
        return new \external_single_structure([
            'success' => new \external_value(PARAM_BOOL, 'Whether a document was found'),
            'url' => new \external_value(PARAM_RAW, 'Document URL', VALUE_OPTIONAL),
            'message' => new \external_value(PARAM_TEXT, 'Message when no document exists', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Shared DataTables response shape (rows JSON-encoded for mixed cell HTML).
     *
     * @return \external_single_structure
     */
    protected static function datatable_response(): \external_single_structure {
        return new \external_single_structure([
            'draw' => new \external_value(PARAM_INT, 'DataTables draw counter'),
            'recordsTotal' => new \external_value(PARAM_INT, 'Total rows'),
            'recordsFiltered' => new \external_value(PARAM_INT, 'Filtered rows'),
            'data' => new \external_value(PARAM_RAW, 'JSON-encoded row data'),
        ]);
    }

    /**
     * Encode service DataTables payload for the external return type.
     *
     * @param array $payload Service result
     * @return array
     */
    protected static function encode_datatable_payload(array $payload): array {
        return [
            'draw' => (int) ($payload['draw'] ?? 1),
            'recordsTotal' => (int) ($payload['recordsTotal'] ?? 0),
            'recordsFiltered' => (int) ($payload['recordsFiltered'] ?? 0),
            'data' => json_encode($payload['data'] ?? [], JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * Parameters for get_proctoring_report.
     *
     * @return \external_function_parameters
     */
    public static function get_proctoring_report_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'quizid' => new \external_value(PARAM_INT, 'Quiz id'),
            'courseid' => new \external_value(PARAM_INT, 'Course id'),
            'draw' => new \external_value(PARAM_INT, 'DataTables draw', VALUE_DEFAULT, 1),
            'start' => new \external_value(PARAM_INT, 'Offset', VALUE_DEFAULT, 0),
            'length' => new \external_value(PARAM_INT, 'Page size', VALUE_DEFAULT, 10),
            'search' => new \external_value(PARAM_TEXT, 'Search text', VALUE_DEFAULT, ''),
            'ordercolumn' => new \external_value(PARAM_INT, 'Order column index', VALUE_DEFAULT, 0),
            'orderdir' => new \external_value(PARAM_ALPHA, 'asc or desc', VALUE_DEFAULT, 'asc'),
            'proctoringimageshow' => new \external_value(PARAM_INT, 'Show review column', VALUE_DEFAULT, 1),
            'enableaudio' => new \external_value(PARAM_INT, 'Show audio column', VALUE_DEFAULT, 0),
            'enablescreenshare' => new \external_value(PARAM_INT, 'Show screen column', VALUE_DEFAULT, 0),
            'groupid' => new \external_value(PARAM_INT, 'Group filter', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Proctoring report DataTables page.
     *
     * @param int $cmid
     * @param int $quizid
     * @param int $courseid
     * @param int $draw
     * @param int $start
     * @param int $length
     * @param string $search
     * @param int $ordercolumn
     * @param string $orderdir
     * @param int $proctoringimageshow
     * @param int $enableaudio
     * @param int $enablescreenshare
     * @param int $groupid
     * @return array
     */
    public static function get_proctoring_report(
        $cmid,
        $quizid,
        $courseid,
        $draw = 1,
        $start = 0,
        $length = 10,
        $search = '',
        $ordercolumn = 0,
        $orderdir = 'asc',
        $proctoringimageshow = 1,
        $enableaudio = 0,
        $enablescreenshare = 0,
        $groupid = 0
    ): array {
        $params = self::validate_parameters(self::get_proctoring_report_parameters(), [
            'cmid' => $cmid,
            'quizid' => $quizid,
            'courseid' => $courseid,
            'draw' => $draw,
            'start' => $start,
            'length' => $length,
            'search' => $search,
            'ordercolumn' => $ordercolumn,
            'orderdir' => $orderdir,
            'proctoringimageshow' => $proctoringimageshow,
            'enableaudio' => $enableaudio,
            'enablescreenshare' => $enablescreenshare,
            'groupid' => $groupid,
        ]);
        self::load_service('proctoring_report');
        self::validate_context(\context_module::instance($params['cmid']));
        return self::encode_datatable_payload(quizaccess_quizproctoring_service_proctoring_report(
            $params['cmid'],
            $params['quizid'],
            $params['courseid'],
            $params['draw'],
            $params['start'],
            $params['length'],
            $params['search'],
            $params['ordercolumn'],
            $params['orderdir'],
            $params['proctoringimageshow'],
            $params['enableaudio'],
            $params['enablescreenshare'],
            $params['groupid']
        ));
    }

    /**
     * Return structure for get_proctoring_report.
     *
     * @return \external_single_structure
     */
    public static function get_proctoring_report_returns(): \external_single_structure {
        return self::datatable_response();
    }

    /**
     * Parameters for get_images_report.
     *
     * @return \external_function_parameters
     */
    public static function get_images_report_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'courseid' => new \external_value(PARAM_INT, 'Course id'),
            'draw' => new \external_value(PARAM_INT, 'DataTables draw', VALUE_DEFAULT, 1),
            'start' => new \external_value(PARAM_INT, 'Offset', VALUE_DEFAULT, 0),
            'length' => new \external_value(PARAM_INT, 'Page size', VALUE_DEFAULT, 10),
            'search' => new \external_value(PARAM_TEXT, 'Search text', VALUE_DEFAULT, ''),
            'ordercolumn' => new \external_value(PARAM_INT, 'Order column index', VALUE_DEFAULT, 0),
            'orderdir' => new \external_value(PARAM_ALPHA, 'asc or desc', VALUE_DEFAULT, 'asc'),
            'report' => new \external_value(PARAM_ALPHA, 'legacy or enhanced', VALUE_DEFAULT, 'enhanced'),
        ]);
    }

    /**
     * Course images report DataTables page.
     *
     * @param int $cmid
     * @param int $courseid
     * @param int $draw
     * @param int $start
     * @param int $length
     * @param string $search
     * @param int $ordercolumn
     * @param string $orderdir
     * @param string $report
     * @return array
     */
    public static function get_images_report(
        $cmid,
        $courseid,
        $draw = 1,
        $start = 0,
        $length = 10,
        $search = '',
        $ordercolumn = 0,
        $orderdir = 'asc',
        $report = 'enhanced'
    ): array {
        $params = self::validate_parameters(self::get_images_report_parameters(), [
            'cmid' => $cmid,
            'courseid' => $courseid,
            'draw' => $draw,
            'start' => $start,
            'length' => $length,
            'search' => $search,
            'ordercolumn' => $ordercolumn,
            'orderdir' => $orderdir,
            'report' => $report,
        ]);
        self::load_service('images_report');
        self::validate_context(\context_module::instance($params['cmid']));
        return self::encode_datatable_payload(quizaccess_quizproctoring_service_images_report(
            $params['cmid'],
            $params['courseid'],
            $params['draw'],
            $params['start'],
            $params['length'],
            $params['search'],
            $params['ordercolumn'],
            $params['orderdir'],
            $params['report']
        ));
    }

    /**
     * Return structure for get_images_report.
     *
     * @return \external_single_structure
     */
    public static function get_images_report_returns(): \external_single_structure {
        return self::datatable_response();
    }

    /**
     * Parameters for get_review_attempts.
     *
     * @return \external_function_parameters
     */
    public static function get_review_attempts_parameters(): \external_function_parameters {
        return new \external_function_parameters([
            'userid' => new \external_value(PARAM_INT, 'Student user id'),
            'quizid' => new \external_value(PARAM_INT, 'Quiz id'),
            'cmid' => new \external_value(PARAM_INT, 'Course module id'),
            'draw' => new \external_value(PARAM_INT, 'DataTables draw', VALUE_DEFAULT, 1),
            'start' => new \external_value(PARAM_INT, 'Offset', VALUE_DEFAULT, 0),
            'length' => new \external_value(PARAM_INT, 'Page size', VALUE_DEFAULT, 10),
            'search' => new \external_value(PARAM_TEXT, 'Search text', VALUE_DEFAULT, ''),
            'ordercolumn' => new \external_value(PARAM_INT, 'Order column index', VALUE_DEFAULT, 0),
            'orderdir' => new \external_value(PARAM_ALPHA, 'asc or desc', VALUE_DEFAULT, 'desc'),
            'enableteacherproctor' => new \external_value(PARAM_INT, 'Teacher columns', VALUE_DEFAULT, 0),
            'enableeyecheckreal' => new \external_value(PARAM_INT, 'Eye-check columns', VALUE_DEFAULT, 0),
            'enableaudio' => new \external_value(PARAM_INT, 'Audio column', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Review attempts DataTables page.
     *
     * @param int $userid
     * @param int $quizid
     * @param int $cmid
     * @param int $draw
     * @param int $start
     * @param int $length
     * @param string $search
     * @param int $ordercolumn
     * @param string $orderdir
     * @param int $enableteacherproctor
     * @param int $enableeyecheckreal
     * @param int $enableaudio
     * @return array
     */
    public static function get_review_attempts(
        $userid,
        $quizid,
        $cmid,
        $draw = 1,
        $start = 0,
        $length = 10,
        $search = '',
        $ordercolumn = 0,
        $orderdir = 'desc',
        $enableteacherproctor = 0,
        $enableeyecheckreal = 0,
        $enableaudio = 0
    ): array {
        $params = self::validate_parameters(self::get_review_attempts_parameters(), [
            'userid' => $userid,
            'quizid' => $quizid,
            'cmid' => $cmid,
            'draw' => $draw,
            'start' => $start,
            'length' => $length,
            'search' => $search,
            'ordercolumn' => $ordercolumn,
            'orderdir' => $orderdir,
            'enableteacherproctor' => $enableteacherproctor,
            'enableeyecheckreal' => $enableeyecheckreal,
            'enableaudio' => $enableaudio,
        ]);
        self::load_service('review_attempts');
        self::validate_context(\context_module::instance($params['cmid']));
        return self::encode_datatable_payload(quizaccess_quizproctoring_service_review_attempts(
            $params['userid'],
            $params['quizid'],
            $params['cmid'],
            $params['draw'],
            $params['start'],
            $params['length'],
            $params['search'],
            $params['ordercolumn'],
            $params['orderdir'],
            $params['enableteacherproctor'],
            $params['enableeyecheckreal'],
            $params['enableaudio']
        ));
    }

    /**
     * Return structure for get_review_attempts.
     *
     * @return \external_single_structure
     */
    public static function get_review_attempts_returns(): \external_single_structure {
        return self::datatable_response();
    }
}
