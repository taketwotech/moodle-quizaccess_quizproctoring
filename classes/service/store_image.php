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
 * Store a webcam, screen or identity capture (Moodle external API backend).
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Store a proctoring capture and return the browser payload.
 *
 * @param string $img Image data URL
 * @param int $cmid Course module id
 * @param int $attemptid Attempt id
 * @param bool $mainimage Identity photo when true
 * @param bool $tab Tab-switch capture
 * @param string $screenimg Shared-screen still
 * @param string $screenevent Screen-sharing lifecycle event
 * @param string $deviceinfo Device description
 * @param int $uploadedframes Frames the browser has uploaded
 * @param bool $splitscreen Split-screen capture
 * @param bool $devicesync Device description only
 * @param bool $framesync Uploaded-frame count only, with no image
 * @param int $frameseq Verify later frame number, matching the upload
 * @return array
 */
function quizaccess_quizproctoring_service_store_image(
    $img,
    $cmid,
    $attemptid,
    $mainimage,
    $tab,
    $screenimg,
    $screenevent,
    $deviceinfo,
    $uploadedframes,
    $splitscreen,
    $devicesync,
    $framesync = false,
    $frameseq = 0
) {
    global $SESSION, $USER, $DB, $PAGE;

    try {
        // A new attempt has no id yet. The previous ajax.php cast this with PARAM_INT,
        // ...which stores 0. Null leaves the photo unbound, and the report then shows
        // ...an empty main row.
        $attemptid = (int) $attemptid;
        // A still of the shared screen, attached to a tab switch or an away capture.
        // A screen-sharing lifecycle event with no image of its own.
        // What the browser believes it has uploaded to ProctorLink so far. Stored as
        // ...it arrives so a report can say "57 of 60 frames" instead of scoring an
        // ...attempt on whatever happened to reach us.
        // Another window was used beside the quiz. Sent with a still of the shared
        // ...screen when screen sharing is on, and on its own when it is not.

        $domainblockedresponse = function () use ($mainimage, $attemptid, $img, $cmid) {
            global $DB;

            // During a running exam attempt, do not surface the restricted-access alert.
            if (!$mainimage && !empty($attemptid)) {
                $attemptstate = $DB->get_field('quiz_attempts', 'state', ['id' => $attemptid]);
                if ($attemptstate === 'inprogress') {
                    // Still store the capture quietly when "Store all images" is enabled.
                    if (!empty($img) && (int) get_config('quizaccess_quizproctoring', 'storeallimages')) {
                        $cm = get_coursemodule_from_id('quiz', $cmid);
                        if ($cm) {
                            quizproctoring_ajax_storeimage(
                                $img,
                                $cmid,
                                $attemptid,
                                $cm->instance,
                                $mainimage,
                                '',
                                '',
                                true
                            );
                        }
                    }
                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                }
            }

            throw new \quizaccess_quizproctoring\ajax_result([
                'errorcode' => 'domainblocked',
                'error' => get_string('proctoringaccessrestricted', 'quizaccess_quizproctoring'),
            ]);
        };

        // Version 5.3.3 ran as AJAX_SCRIPT, so a face warning came back as JSON and the
        // ...picture button showed that text. Throwing here makes the webservice reject
        // ...the call, and the button then shows the network message for every failure.
        $identityalert = function (string $stringid): void {
            throw new \quizaccess_quizproctoring\ajax_result([
                'errorcode' => $stringid,
                'error' => get_string($stringid, 'quizaccess_quizproctoring', ''),
            ]);
        };

        if (!$cm = get_coursemodule_from_id('quiz', $cmid)) {
            throw new moodle_exception('invalidcoursemodule');
        }
        $context = context_module::instance($cm->id);
        $PAGE->set_context($context);

        // Rows are stored against the logged-in user. Without this, that user can still
        // ...attach those rows to an attempt that belongs to someone else.
        if (
            !empty($attemptid) && !$DB->record_exists('quiz_attempts', [
                'id' => $attemptid,
                'userid' => $USER->id,
                'quiz' => $cm->instance,
            ])
        ) {
            throw new moodle_exception('invalidattemptid', 'quiz');
        }

        // Attempt-time captures only while the quiz is in progress (working mode).
        if (!$mainimage) {
            $attemptstate = $DB->get_field('quiz_attempts', 'state', [
                'id' => $attemptid,
                'userid' => $USER->id,
                'quiz' => $cm->instance,
            ]);
            if ($attemptstate !== 'inprogress') {
                $finishedentry = quizaccess_quizproctoring_get_main_proctor($USER->id, $cm->instance, $attemptid);
                if ($finishedentry && !empty($finishedentry->isautosubmit)) {
                    throw new \quizaccess_quizproctoring\ajax_result(quizproctoring_autosubmit_redirect_payload($attemptid));
                }
                throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
            }
        }

        // The identity photo carries the device once. Each later attempt still needs
        // ...its own copy, because that photo is not taken again.
        if ($devicesync) {
            $deviceinfo = quizaccess_quizproctoring_clean_deviceinfo($deviceinfo);
            if ($deviceinfo !== '' && !empty($attemptid)) {
                $mainrow = quizaccess_quizproctoring_get_main_proctor($USER->id, $cm->instance, $attemptid);
                if (!$mainrow) {
                    $mainrow = $DB->get_record('quizaccess_quizproctoring_ma', [
                        'userid' => $USER->id,
                        'quizid' => $cm->instance,
                        'attemptid' => $attemptid,
                        'deleted' => 0,
                    ], '*', IGNORE_MULTIPLE);
                }
                if ($mainrow && (string) $mainrow->deviceinfo !== $deviceinfo) {
                    $mainrow->deviceinfo = $deviceinfo;
                    $mainrow->timemodified = time();
                    $DB->update_record('quizaccess_quizproctoring_ma', $mainrow);
                }
            }
            throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
        }

        // Screen-sharing-only quizzes never use the webcam, so only tab switches and
        // ...away captures are recorded. Anything else can only come from a browser still
        // ...running a cached copy of the old script, and would store a no-camera warning.
        if (
            !$framesync &&
            !$tab && !$splitscreen && $screenevent === '' &&
            quizaccess_quizproctoring_screenshare_only_enabled($cm->instance)
        ) {
            throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
        }

        $mainentry = quizaccess_quizproctoring_get_main_proctor($USER->id, $cm->instance, $attemptid);
        if ($uploadedframes >= 0 && $mainentry && (int) ($mainentry->uploadedframes ?? -1) !== $uploadedframes) {
            $DB->set_field('quizaccess_quizproctoring_ma', 'uploadedframes', $uploadedframes, ['id' => $mainentry->id]);
        }
        if ($mainentry && !empty($mainentry->isautosubmit)) {
            throw new \quizaccess_quizproctoring\ajax_result(
                quizproctoring_autosubmit_attempt($USER->id, $cm->instance, $attemptid)
            );
        }
        // A count, or a heartbeat, with no image. The seal at submit reads the number
        // ...the browser uploaded. The picture itself arrives on its own store_image call.
        if ($framesync) {
            throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
        }
        if (!$mainentry || empty($mainentry->isautosubmit)) {
            if (!$img && !$tab && $screenevent !== '') {
                try {
                    // Only away captures are recorded. Lifecycle events stay unstored.
                    // The client posts these only while the student is on the attempt.
                    if (in_array($screenevent, QUIZACCESS_QUIZPROCTORING_RECORDED_SCREEN_STATUSES, true)) {
                        $eventimage = '';
                        if ($screenimg !== '' && preg_match('#^data:image/(png|jpeg|jpg);base64,#i', $screenimg)) {
                            $eventimage = $screenimg;
                        }
                        quizproctoring_ajax_storeimage(
                            $eventimage,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            $screenevent,
                            ''
                        );
                    }
                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                } catch (moodle_exception $e) {
                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                }
            }

            // A split-screen report also arrives without an image and without the tab
            // ...flag, so it has to be excluded here or it would be filed as a missing
            // ...camera and never reach its own branch below.
            if (!$img && !$tab && !$splitscreen) {
                try {
                    quizproctoring_ajax_storeimage(
                        $img,
                        $cmid,
                        $attemptid,
                        $cm->instance,
                        $mainimage,
                        QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED,
                        ''
                    );
                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                } catch (moodle_exception $e) {
                    throw new \quizaccess_quizproctoring\ajax_result([
                        'errorcode' => QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if (!$img && $splitscreen) {
                try {
                    // A still of the whole screen is the evidence here: it shows what
                    // ...was open beside the quiz. Only present when screen sharing is on,
                    // ...and the record is written either way.
                    $splitimage = '';
                    if ($screenimg !== '' && preg_match('#^data:image/(png|jpeg|jpg);base64,#i', $screenimg)) {
                        $splitimage = $screenimg;
                    }
                    quizproctoring_ajax_storeimage(
                        $splitimage,
                        $cmid,
                        $attemptid,
                        $cm->instance,
                        $mainimage,
                        QUIZACCESS_QUIZPROCTORING_SPLITSCREENDETECTED,
                        ''
                    );
                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                } catch (quizproctoring_autosubmit_exception $e) {
                    throw new \quizaccess_quizproctoring\ajax_result($e->redirectpayload);
                } catch (moodle_exception $e) {
                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                }
            }

            if (!$img && $tab) {
                try {
                    // The still taken while the student was away from the attempt.
                    // Summary and off-quiz pages never send one.
                    $tabimage = '';
                    if ($screenimg !== '' && preg_match('#^data:image/(png|jpeg|jpg);base64,#i', $screenimg)) {
                        $tabimage = $screenimg;
                    }
                    quizproctoring_ajax_storeimage(
                        $tabimage,
                        $cmid,
                        $attemptid,
                        $cm->instance,
                        $mainimage,
                        QUIZACCESS_QUIZPROCTORING_MINIMIZEDETECTED,
                        ''
                    );
                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                } catch (quizproctoring_autosubmit_exception $e) {
                    throw new \quizaccess_quizproctoring\ajax_result($e->redirectpayload);
                } catch (moodle_exception $e) {
                    // The sentence already includes how many warnings are left. The
                    // ...page was showing only "do not leave the tab" because this
                    // ...response used to drop that sentence.
                    $settings = quizaccess_quizproctoring_effective_settings(
                        $DB->get_record('quizaccess_quizproctoring', ['quizid' => $cm->instance])
                    );
                    $payload = [
                        'success' => 1,
                        'error' => $e->getMessage(),
                    ];
                    if (!empty($settings->warning_threshold)) {
                        $payload['left'] = max(0, (int) $settings->warning_threshold - quizaccess_quizproctoring_count_alerts(
                            $settings,
                            $USER->id,
                            $cm->instance,
                            $attemptid
                        ));
                    }
                    throw new \quizaccess_quizproctoring\ajax_result($payload);
                }
            }

            $proctoringdata = quizaccess_quizproctoring_effective_settings(
                $DB->get_record('quizaccess_quizproctoring', ['quizid' => $cm->instance])
            );
            $data = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $img));
            $target = '';
            $profileimage = '';
            if (!$mainimage) {
                // If it is not main image, get the main image data and compare.
                if ($mainentry && !empty($mainentry->userimg)) {
                    // Searches the File API first and the legacy directory second, so
                    // ...an attempt that started before the site moved its storage still
                    // ...has an identity photo to match against.
                    $target = quizaccess_quizproctoring_get_image_data_url(
                        $mainentry,
                        'quizaccess_quizproctoring_ma'
                    );
                }
            }

            if ($target === '' && !empty($proctoringdata->enableprofilematch)) {
                $profileimage = quizaccess_quizproctoring_get_user_profile_image_content($USER->id);
            }

            // Validate image. A paused session is stored, not analysed, and never
            // ...shown to the student as a warning or as a clean result.
            // Verify later sends the webcam frame to S3 and keeps a copy here marked
            // ...pending, so the report can tell it is still waiting to be checked.
            // Monitor keeps every frame on this site with no status. Neither sends
            // ...it for analysis. The identity photo is still stored. Verify live
            // ...falls through and keeps the live check.
            $analyse = quizaccess_quizproctoring_should_analyse_attempt($attemptid);
            $mode = quizaccess_quizproctoring_session_mode($proctoringdata);
            if (!$mainimage && $mode === 'verify_later') {
                if ($img !== '') {
                    quizproctoring_ajax_storeimage(
                        $img,
                        $cmid,
                        $attemptid,
                        $cm->instance,
                        false,
                        QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
                        (int) $frameseq > 0 ? (string) (int) $frameseq : ''
                    );
                }
                throw new \quizaccess_quizproctoring\ajax_result(['status' => 'true']);
            }
            if (!$mainimage && $mode === 'monitor') {
                if ($img !== '') {
                    quizproctoring_ajax_storeimage(
                        $img,
                        $cmid,
                        $attemptid,
                        $cm->instance,
                        false,
                        '',
                        ''
                    );
                }
                throw new \quizaccess_quizproctoring\ajax_result(['status' => 'true']);
            }
            if ($analyse && ($mode === 'monitor' || $mode === 'verify_later')) {
                if ($mainimage) {
                    quizproctoring_storemainimage(
                        $img,
                        $cmid,
                        $attemptid,
                        $cm->instance,
                        $mainimage,
                        '',
                        '',
                        false,
                        $deviceinfo
                    );
                    if (empty($SESSION->proctoringcheckedquizzes) || !is_array($SESSION->proctoringcheckedquizzes)) {
                        $SESSION->proctoringcheckedquizzes = [];
                    }
                    $SESSION->proctoringcheckedquizzes[$cm->instance] = true;
                }
                throw new \quizaccess_quizproctoring\ajax_result(['status' => 'true']);
            }
            if (!$analyse) {
                $validate = QUIZACCESS_QUIZPROCTORING_NOTPROCTORED;
                $response = '';
            } else if ($target !== '') {
                $data = preg_replace('#^data:image/\w+;base64,#i', '', $img);
                $tdata = preg_replace('#^data:image/\w+;base64,#i', '', $target);
                $imagedata = ["primary" => $tdata, "target" => $data, "type" => "eyes_detection"];
                $response = \quizaccess_quizproctoring\api::proctor_image_api(
                    $imagedata,
                    $USER->id,
                    $cm->instance,
                    $attemptid
                );
                if (\quizaccess_quizproctoring\api::is_domain_blocked_response($response)) {
                    $domainblockedresponse();
                }
                if ($response == 'Unauthorized') {
                    $identityalert('tokenerror');
                } else {
                    if ($proctoringdata->enableeyecheck == 1) {
                        $validate = \quizaccess_quizproctoring\api::validate($response, $data, $tdata, true);
                    } else {
                        $validate = \quizaccess_quizproctoring\api::validate($response, $data, $tdata);
                    }
                }
            } else {
                $data1 = preg_replace('#^data:image/\w+;base64,#i', '', $img);
                $imagedata = ["primary" => $data1];
                $response = \quizaccess_quizproctoring\api::proctor_image_api(
                    $imagedata,
                    $USER->id,
                    $cm->instance,
                    $attemptid
                );
                if (\quizaccess_quizproctoring\api::is_domain_blocked_response($response)) {
                    $domainblockedresponse();
                }
                if ($response == 'Unauthorized') {
                    $identityalert('tokenerror');
                } else {
                    $validate = \quizaccess_quizproctoring\api::validate($response, $data1, '', true);
                    if ($validate == '' && $proctoringdata->enableprofilematch == 1) {
                        if ($profileimage) {
                            $imagecontent = base64_encode(preg_replace('#^data:image/\w+;base64,#i', '', $profileimage));
                            $profiledata = ["primary" => $data1, "target" => $imagecontent];
                            $matchprofile = \quizaccess_quizproctoring\api::proctor_image_api(
                                $profiledata,
                                $USER->id,
                                $cm->instance,
                                $attemptid
                            );
                            if (\quizaccess_quizproctoring\api::is_domain_blocked_response($matchprofile)) {
                                $domainblockedresponse();
                            }
                            $response = $matchprofile;
                            $profileresp = \quizaccess_quizproctoring\api::validate($matchprofile, $data1, $imagecontent, false);
                            if ($profileresp == QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING) {
                                $validate = QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING;
                            } else if (
                                $profileresp == QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED ||
                                $profileresp == QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED ||
                                $profileresp == QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED ||
                                $profileresp == QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED
                            ) {
                                $identityalert('notmatchedprofile');
                            }
                        } else {
                            if (!$mainimage && !empty($attemptid)) {
                                $attemptstate = $DB->get_field('quiz_attempts', 'state', ['id' => $attemptid]);
                                if ($attemptstate === 'inprogress') {
                                    throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
                                }
                            }
                            $identityalert('profilemandatory');
                        }
                    }
                }
            }

            $mainimagefailed = false;
            switch ($validate) {
                case QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING:
                    if ($mainimage) {
                        $mainimagefailed = true;
                    } else {
                        quizproctoring_ajax_storeimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_PENDINGPROCESSING,
                            $response
                        );
                    }
                    break;
                case QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED:
                    if (!$mainimage) {
                        quizproctoring_ajax_storeimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED,
                            $response
                        );
                    } else {
                        $identityalert(QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED);
                    }
                    break;
                case QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED:
                    if (!$mainimage) {
                        quizproctoring_ajax_storeimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED,
                            $response
                        );
                    } else {
                        $identityalert(QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED);
                    }
                    break;
                case QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED:
                    if (!$mainimage) {
                        quizproctoring_ajax_storeimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED,
                            $response
                        );
                    } else {
                        $identityalert(QUIZACCESS_QUIZPROCTORING_FACESNOTMATCHED);
                    }
                    break;
                case QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED:
                    if (!$mainimage) {
                        quizproctoring_ajax_storeimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED,
                            $response
                        );
                    } else {
                        $identityalert(QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED);
                    }
                    break;
                case QUIZACCESS_QUIZPROCTORING_NOTPROCTORED:
                    if ($mainimage) {
                        quizproctoring_storemainimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_NOTPROCTORED,
                            '',
                            false,
                            $deviceinfo
                        );
                    } else {
                        quizproctoring_ajax_storeimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_NOTPROCTORED,
                            ''
                        );
                    }
                    break;
                case QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED:
                    if (!$mainimage) {
                        quizproctoring_ajax_storeimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED,
                            $response
                        );
                    } else {
                        $identityalert(QUIZACCESS_QUIZPROCTORING_FACEMASKDETECTED);
                    }
                    break;
                default:
                    // Store only if main image.
                    if ($mainimage) {
                        quizproctoring_storemainimage(
                            $img,
                            $cmid,
                            $attemptid,
                            $cm->instance,
                            $mainimage,
                            '',
                            $response,
                            false,
                            $deviceinfo
                        );
                    }
                    break;
            }
            if (
                (int) get_config('quizaccess_quizproctoring', 'storeallimages')
                && !$mainimage && $validate === ''
            ) {
                quizproctoring_ajax_storeimage(
                    $img,
                    $cmid,
                    $attemptid,
                    $cm->instance,
                    $mainimage,
                    '',
                    $response,
                    true
                );
            }
            if ($mainimagefailed) {
                throw new \quizaccess_quizproctoring\ajax_result([
                    'status' => false,
                    'message' => get_string('verificationunavailable', 'quizaccess_quizproctoring'),
                ]);
            } else {
                if ($mainimage) {
                    if (empty($SESSION->proctoringcheckedquizzes) || !is_array($SESSION->proctoringcheckedquizzes)) {
                        $SESSION->proctoringcheckedquizzes = [];
                    }
                    $SESSION->proctoringcheckedquizzes[$cm->instance] = true;
                }
                throw new \quizaccess_quizproctoring\ajax_result(['status' => 'true']);
            }
        }
    } catch (\quizaccess_quizproctoring\ajax_result $result) {
        return $result->payload;
    }
    return ['success' => 1];
}
