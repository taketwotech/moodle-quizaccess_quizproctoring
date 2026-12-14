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
 * API methods to detect camera pictures
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/filelib.php');

use lang_string;
use curl;

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * API exposed, to be used by camera images.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright 2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Provides all the functions for facematch call
 */
class api {
    /** @var API accesstoken */
    private static $accesstoken = null;

    /** @var API accesstokensecret */
    private static $accesstokensecret = null;

    /** @var string|null Cached ProctorLink plugin version for this request */
    private static $proctorlinkversion = null;

    /**
     * Plan and session endpoints. They share one host, so set-endpoints.sh
     * rewrites all three together.
     */
    const URL_PLAN_DETAILS = 'https://app-dev.proctorlink.com/plan-details';
    /** @var string Create-session endpoint */
    const URL_CREATE_SESSION = 'https://app-dev.proctorlink.com/create-session';
    /** @var string End-session endpoint */
    const URL_END_SESSION = 'https://app-dev.proctorlink.com/end-session';
    /** @var string Moodle attempts feed endpoint */
    const URL_MOODLE_ATTEMPTS = 'https://app-dev.proctorlink.com/api/v1/dashboard/moodle/attempts';
    /**
     * Where the browser uploads frames. Same host as the rest, so
     * set-endpoints.sh rewrites it with them; the page is handed this rather
     * than building a URL of its own, so there is one place it can be wrong.
     */
    const URL_INGEST_BASE = 'https://app-dev.proctorlink.com/v1/ingest';

    /** Seconds to wait for a session call. Observers run inside the student request. */
    const SESSION_TIMEOUT = 4;

    /**
     * Seconds to wait for the attempt feed. Longer than a session call because
     * it runs from cron with nobody waiting, and a site catching up after an
     * outage asks for a page of attempts rather than one row.
     */
    const FEED_TIMEOUT = 20;

    /**
     * Initialize Facematch Endpoint
     *
     * @return null
     */
    public static function init() {
        self::$accesstoken = get_config('quizaccess_quizproctoring', 'accesstoken');
        self::$accesstokensecret = get_config('quizaccess_quizproctoring', 'accesstokensecret');
        self::get_proctorlink_version();
    }

    /**
     * Resolve ProctorLink version from session/config without repeated plugin lookups.
     *
     * @return string
     */
    private static function get_proctorlink_version() {
        global $SESSION;

        if (self::$proctorlinkversion !== null) {
            return self::$proctorlinkversion;
        }

        if (!empty($SESSION->proctorlink_version)) {
            self::$proctorlinkversion = $SESSION->proctorlink_version;
            return self::$proctorlinkversion;
        }

        $version = get_config('quizaccess_quizproctoring', 'proctorlink_version');
        if (!empty($version)) {
            self::$proctorlinkversion = $version;
            return self::$proctorlinkversion;
        }

        $plugin = \core_plugin_manager::instance()->get_plugin_info('quizaccess_quizproctoring');
        $version = $plugin->release ?? '';
        if ($version !== '') {
            set_config('proctorlink_version', $version, 'quizaccess_quizproctoring');
        }

        self::$proctorlinkversion = $version;
        return self::$proctorlinkversion;
    }

    /**
     * Get the access token
     *
     * @return string
     */
    public static function get_access_token() {
        return self::$accesstoken;
    }

    /**
     * Get the access token secret
     *
     * @return string
     */
    public static function get_access_token_secret() {
        return self::$accesstokensecret;
    }


    /**
     * Validate the image captured
     *
     * @param Longtext $imagedata data
     * @param int $userid user id
     * @param int $quizid quiz id
     * @param int $attemptid attempt id
     * @param int|null $timeout Optional curl timeout in seconds
     * @return string|false
     */
    public static function proctor_image_api($imagedata, $userid, $quizid, $attemptid, $timeout = null) {
        global $SESSION;
        self::init();
        $curl = new \curl();
        $url = 'https://proctor-automation-dev.taketwotechnologies.com/validate';
        $accesstoken = self::$accesstoken;
        $accesstokensecret = self::$accesstokensecret;
        $domain = self::domain();
        $header = [
            'Content-Type: application/json',
            'access-token: ' . $accesstoken,
            'secret-token: ' . $accesstokensecret,
            'domain: ' . $domain,
            'user_id: ' . $userid,
            'quiz_id: ' . $quizid,
            'attempt_id: ' . $attemptid,
            'proctorlink_version: ' . self::get_proctorlink_version(),
        ];

        if ($timeout === null) {
            $timeout = 30;
        }
        $timeout = max(1, (int) $timeout);
        $curl->setopt([
            'CURLOPT_TIMEOUT' => $timeout,
            'CURLOPT_CONNECTTIMEOUT' => min(10, $timeout),
        ]);
        $curl->setHeader($header);
        $result = $curl->post($url, json_encode($imagedata));
        if ($result === false) {
            return false;
        }
        return $result;
    }

    /**
     * Determine whether an API response indicates a transport or server failure.
     *
     * @param mixed $response Raw API response
     * @return bool True when the response should be treated as an API failure
     */
    public static function is_api_failure($response) {
        if ($response === false || $response === '' || $response === null) {
            return true;
        }
        if (!is_string($response)) {
            return true;
        }
        $result = json_decode($response, true);
        if ($result === null && json_last_error() !== JSON_ERROR_NONE) {
            return true;
        }
        if (is_array($result) && (isset($result['error']) || isset($result['Error']))) {
            return true;
        }
        return false;
    }

    /**
     * Determine whether the API response says the current domain is blocked.
     *
     * @param mixed $response Raw API response
     * @return bool True when ProctorLink blocked this domain.
     */
    public static function is_domain_blocked_response($response) {
        if (!is_string($response) || $response === '') {
            return false;
        }
        $result = json_decode($response, true);
        return is_array($result) && isset($result['code']) && $result['code'] === 'DOMAIN_BLOCKED';
    }

    /**
     * Get the token is activated or not
     *
     * @return string
     */
    public static function getuserinfo() {
        self::init();
        $curl = new \curl();
        $url = 'https://app-dev.proctorlink.com/getuserinfo';
        $accesstoken = self::$accesstoken;
        $accesstokensecret = self::$accesstokensecret;
        $header = [
            'Content-Type: application/json',
            'access-token: ' . $accesstoken,
            'secret-token: ' . $accesstokensecret,
        ];
        $curl->setHeader($header);
        $response = $curl->post($url);
        if ($response === false) {
            echo 'Curl error: ' . $curl->error();
            return null;
        }
        return $response;
    }

    /**
     * Get the plan details
     *
     * @return string
     */
    public static function getplaninfo() {
        global $CFG;

        self::init();
        $admin = get_admin();
        $postdata = json_encode([
            'email' => $admin->email,
            'domain' => $CFG->wwwroot,
        ]);
        if ($postdata === false) {
            return null;
        }

        $key = quizaccess_quizproctoring_get_signing_key();
        if (empty($key)) {
            return null;
        }

        $timestamp = time();
        $bodyhash = hash('sha256', $postdata);
        $canonical = $timestamp
            . "\nPOST\n/plan-details\n"
            . $bodyhash;
        $signature = hash_hmac(
            'sha256',
            $canonical,
            $key
        );

        $curl = new \curl();
        $url = self::URL_PLAN_DETAILS;
        $headers = [
            'Content-Type: application/json',
            'x-proctorlink-timestamp: ' . $timestamp,
            'x-proctorlink-signature: ' . $signature,
        ];
        $curl->setHeader($headers);
        $response = $curl->post($url, $postdata);

        if ($response === false) {
            return null;
        }
        return $response;
    }

    /**
     * Open a billed session for an attempt.
     *
     * Authorised by the site access and secret keys, not the plan-details HMAC.
     * Any failure returns null. The attempt must still start, and with no stored
     * decision the plugin keeps analysing images as it does today.
     *
     * @param int $attemptid quiz_attempts.id
     * @param int $quizid quiz.id
     * @param int $userid Student user id
     * @param int $cmid Course module id
     * @param bool $preview Teacher preview. Recorded and proctored, never charged.
     * @param string $mode monitor, verify_later or verify_live
     * @param int $liveproctoring 1 when Live proctoring is on
     * @param int $webcam 1 when profile picture match is on
     * @return array|null Decoded 200 body, or null when the call did not succeed
     */
    public static function create_session(
        $attemptid,
        $quizid,
        $userid,
        $cmid,
        $preview = false,
        $mode = 'monitor',
        $liveproctoring = 0,
        $webcam = 0
    ) {
        global $CFG;

        self::init();
        if (empty(self::$accesstoken) || empty(self::$accesstokensecret)) {
            return null;
        }

        if (!in_array($mode, ['monitor', 'verify_later', 'verify_live'], true)) {
            $mode = 'monitor';
        }

        $payload = [
            'domain' => $CFG->wwwroot,
            'attemptid' => (int) $attemptid,
            'preview' => (bool) $preview,
            'mode' => $mode,
            'liveproctoring' => !empty($liveproctoring) ? 1 : 0,
            'webcam' => !empty($webcam) ? 1 : 0,
        ];
        if (!empty($quizid)) {
            $payload['quizid'] = (int) $quizid;
        }
        if (!empty($userid)) {
            $payload['userid'] = (int) $userid;
        }
        if (!empty($cmid)) {
            $payload['cmid'] = (int) $cmid;
        }

        $decoded = self::post_session(self::URL_CREATE_SESSION, $payload);
        if (!is_array($decoded) || empty($decoded['state'])) {
            return null;
        }
        return $decoded;
    }

    /**
     * Close an attempt session. Failures are ignored by the caller.
     *
     * A missing session is not an error: the service answers ended: false.
     * Calling again is safe and does not charge.
     *
     * @param int $attemptid quiz_attempts.id
     * @param string $reason submitted, abandoned, deleted, terminated or explicit
     * @param int|null $frames Uploaded frame count to seal, or null to leave unset
     * @return void
     */
    public static function end_session($attemptid, $reason, $frames = null) {
        global $CFG;

        self::init();
        if (empty(self::$accesstoken) || empty(self::$accesstokensecret) || empty($attemptid)) {
            return;
        }

        $allowed = ['submitted', 'abandoned', 'deleted', 'terminated', 'explicit'];
        if (!in_array($reason, $allowed, true)) {
            $reason = 'explicit';
        }

        $payload = [
            'domain' => $CFG->wwwroot,
            'attemptid' => (int) $attemptid,
            'reason' => $reason,
        ];
        // Always include frames when the caller passed a count (including 0).
        // Dashboard recordClaimedFrames needs this field to seal the session.
        if ($frames !== null) {
            $payload['frames'] = (int) $frames;
        }

        self::post_session(self::URL_END_SESSION, $payload);
    }

    /**
     * POST a session endpoint with the site keys and a short timeout.
     *
     * @param string $url Endpoint URL
     * @param array $payload JSON body
     * @return array|null Decoded object on HTTP 200, otherwise null
     */
    private static function post_session($url, array $payload) {
        $postdata = json_encode($payload);
        if ($postdata === false) {
            return null;
        }

        try {
            $curl = new \curl();
            $curl->setHeader([
                'Content-Type: application/json',
                'access-token: ' . self::$accesstoken,
                'secret-token: ' . self::$accesstokensecret,
            ]);
            $curl->setopt([
                'CURLOPT_TIMEOUT' => self::SESSION_TIMEOUT,
                'CURLOPT_CONNECTTIMEOUT' => self::SESSION_TIMEOUT,
            ]);
            $response = $curl->post($url, $postdata);
        } catch (\Throwable $e) {
            return null;
        }

        if ($response === false || $response === '' || $response === null) {
            return null;
        }
        $info = $curl->get_info();
        $httpcode = (int) ($info['http_code'] ?? 0);
        if ($httpcode !== 200) {
            return null;
        }
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : null;
    }


    /**
     * Attempts ProctorLink has finished analysing since the last call.
     *
     * One request serves the whole site. Polling per attempt would make a
     * site's own cron the bottleneck on exam days, which is the shape this
     * exists to avoid.
     *
     * The cursor is opaque: store what comes back and send it again next time.
     * A site that has fallen behind catches up over successive runs rather
     * than in one long request.
     *
     * @param string $cursor Cursor from the previous call, empty to start
     * @param int $limit Attempts per call
     * @return array|null Decoded body, or null when the call did not land
     */
    public static function moodle_attempts($cursor = '', $limit = 50) {
        self::init();
        if (empty(self::$accesstoken) || empty(self::$accesstokensecret)) {
            return null;
        }

        $url = self::URL_MOODLE_ATTEMPTS
            . '?since=' . rawurlencode((string) $cursor)
            . '&limit=' . (int) $limit;

        try {
            $curl = new \curl();
            $curl->setHeader([
                'Content-Type: application/json',
                'access-token: ' . self::$accesstoken,
                'secret-token: ' . self::$accesstokensecret,
            ]);
            $curl->setopt([
                'CURLOPT_TIMEOUT' => self::FEED_TIMEOUT,
                'CURLOPT_CONNECTTIMEOUT' => self::SESSION_TIMEOUT,
            ]);
            $response = $curl->get($url);
        } catch (\Throwable $e) {
            return null;
        }

        if ($response === false || $response === '' || $response === null) {
            return null;
        }
        $info = $curl->get_info();
        if ((int) ($info['http_code'] ?? 0) !== 200) {
            return null;
        }
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : null;
    }


    /**
     * The ingest base the page uploads frames to.
     *
     * @return string
     */
    public static function ingest_base() {
        return self::URL_INGEST_BASE;
    }

    /**
     * Get the Domain Name captured
     *
     * @return string
     */
    public static function domain() {
        global $CFG;
        return $CFG->wwwroot;
    }

    /**
     * Validate the image captured
     *
     * @param Longtext $response data
     * @param Longtext $source data
     * @param Longtext $target data
     * @param bool $eyecheck eye check
     * @return string
     */
    public static function validate($response, $source, $target = '', $eyecheck = false) {
        global $CFG;
        self::init();
        if (self::is_api_failure($response)) {
            return QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING;
        }
        $result = json_decode($response, true);
        if (isset($result['FaceDetails'])) {
            $count = count($result['FaceDetails']);
            if ($count > 1) {
                return QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED;
            } else if ($count === 1) {
                $eyesopen = $result['FaceDetails'][0]['EyesOpen']['Value'];
                if ($eyesopen === false && $eyecheck === true) {
                    return QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED;
                } else if ($target !== '') {
                    $compareresult = self::compare_faces($response);
                    if (!$compareresult || $compareresult < QUIZACCESS_QUIZPROCTORING_FACEMATCHTHRESHOLDT) {
                        return QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED;
                    }
                }
            } else {
                return QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED;
            }
        } else if ($target !== '' && isset($result['FaceMatches'])) {
            $compareresult = self::compare_faces($response);
            if (!$compareresult || $compareresult < QUIZACCESS_QUIZPROCTORING_FACEMATCHTHRESHOLDT) {
                return QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED;
            }
        } else {
            return QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING;
        }
        return '';
    }

    /**
     * Compare faces
     *
     * @param Longtext $response data
     * @return string
     */
    public static function compare_faces($response) {
        $result = json_decode($response, true);
        if (
            isset($result["FaceMatches"]) && isset($result["FaceMatches"][0]["Face"])
            && isset($result["FaceMatches"][0]["Similarity"])
        ) {
            return $result["FaceMatches"][0]["Similarity"];
        }
        return false;
    }
}
