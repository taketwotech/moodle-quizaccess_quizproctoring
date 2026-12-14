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
 * AJAX call to save image file in real time and make it part of moodle file.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

/**
 * Record a live detection and return the browser payload.
 *
 * @param string $img Image data URL
 * @param int $cmid Course module id
 * @param int $attemptid Attempt id
 * @param bool $mainimage Identity photo when true
 * @param string $validate Detection name
 * @return array
 */
function quizaccess_quizproctoring_service_realtime(
    $img,
    $cmid,
    $attemptid,
    $mainimage,
    $validate
) {
    global $USER, $DB, $PAGE;

    try {
        $context = context_module::instance($cmid);
        $PAGE->set_context($context);

        if (!$cm = get_coursemodule_from_id('quiz', $cmid)) {
            throw new moodle_exception('invalidcoursemodule');
        }
        if (
            empty($attemptid) ||
            !$DB->record_exists('quiz_attempts', [
                'id' => $attemptid,
                'userid' => $USER->id,
                'quiz' => $cm->instance,
            ])
        ) {
            throw new moodle_exception('invalidattemptid', 'quiz');
        }

        // A screen-sharing-only attempt has no webcam and no microphone, so an alert
        // ...about either can only come from a browser running a cached copy of the older
        // ...script. Stored, they turned up as camera and microphone warnings in reports
        // ...for a quiz that never used them.
        $realtimecm = get_coursemodule_from_id('quiz', $cmid);
        if (
            $realtimecm &&
            in_array($validate, quizaccess_quizproctoring_webcam_statuses(), true) &&
            quizaccess_quizproctoring_screenshare_only_enabled($realtimecm->instance)
        ) {
            throw new \quizaccess_quizproctoring\ajax_result(['status' => 'ignored']);
        }

        // Face checks run live only in Verify live. Monitor records tab and focus.
        // Verify later stores frames and checks them after the exam.
        if (
            $realtimecm &&
            in_array($validate, ['noface', 'multiface', 'eyesnotopen', 'objectsdetected'], true)
        ) {
            $realtimesettings = quizaccess_quizproctoring_effective_settings(
                $DB->get_record('quizaccess_quizproctoring', ['quizid' => $realtimecm->instance])
            );
            if (quizaccess_quizproctoring_session_mode($realtimesettings) !== 'verify_live') {
                throw new \quizaccess_quizproctoring\ajax_result(['status' => 'ignored']);
            }
        }

        if ($validate === 'eyecheckoff') {
            set_user_preference('eye_detection', 0, $USER->id);
            // This call belongs to the attempt owner. Record a teacher disable only
            // ...when that caller can view the proctoring report.
            if (has_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context)) {
                $DB->execute(
                    "UPDATE {quizaccess_quizproctoring_ma}
                              SET iseyecheck = 0,
                                  iseyedisabledbyteacher = 1
                              WHERE attemptid = ? AND userid = ?",
                    [$attemptid, $USER->id]
                );
            } else {
                $DB->execute(
                    "UPDATE {quizaccess_quizproctoring_ma}
                              SET iseyecheck = 0
                              WHERE attemptid = ? AND userid = ?",
                    [$attemptid, $USER->id]
                );
            }
            throw new \quizaccess_quizproctoring\ajax_result(['status' => 'eyecheckoff']);
        }

        if (!$mainimage) {
            $attemptstate = $DB->get_field('quiz_attempts', 'state', [
                'id' => $attemptid,
                'userid' => $USER->id,
                'quiz' => $cm->instance,
            ]);
            if ($attemptstate !== 'inprogress') {
                throw new \quizaccess_quizproctoring\ajax_result(['success' => 1]);
            }
        }

        $mainentry = quizaccess_quizproctoring_get_main_proctor($USER->id, $cm->instance, $attemptid);
        $context = context_module::instance($cm->id);
        $PAGE->set_context($context);

        if ($validate === 'eyecheckstatus') {
            $iseyecheck = ($mainentry && $mainentry->iseyecheck) ? 1 : 0;
            throw new \quizaccess_quizproctoring\ajax_result([
                'status' => $iseyecheck ? 'eyecheckon' : 'eyecheckoff',
                'iseyecheck' => $iseyecheck,
            ]);
        }

        if ($mainentry && !$mainentry->iseyecheck && ($validate === 'eyesnotopen')) {
            throw new \quizaccess_quizproctoring\ajax_result(['status' => 'eyecheckoff']);
        }

        $eyecheckon = false;
        if ($mainentry && $mainentry->iseyecheck == 1 && $validate === 'eyesnotopen') {
            set_user_preference('eye_detection', 1, $USER->id);
            $eyecheckon = true;
        }

        // Emit JSON for a realtime store attempt (handles moodle_exception as alert payload).
        $emitrealtimeviolation = function (
            string $status,
            bool $useeyecheckon = false
        ) use (
            $img,
            $cmid,
            $attemptid,
            $cm,
            $mainimage,
            $eyecheckon
        ): void {
            $json = quizproctoring_storeimage_realtime_response(
                $img,
                $cmid,
                $attemptid,
                $cm->instance,
                $mainimage,
                $status,
                '',
                $useeyecheckon ? $eyecheckon : false
            );
            if ($json !== null) {
                throw new \quizaccess_quizproctoring\ajax_result($json);
            }
        };

        if ($mainentry && !$mainentry->isautosubmit) {
            switch ($validate) {
                case 'noface':
                    if (!$mainimage) {
                        $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED);
                    } else {
                        throw new moodle_exception(
                            QUIZACCESS_QUIZPROCTORING_NOFACEDETECTED,
                            'quizaccess_quizproctoring',
                            '',
                            ''
                        );
                    }
                    break;
                case 'multiface':
                    if (!$mainimage) {
                        $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED);
                    } else {
                        throw new moodle_exception(
                            QUIZACCESS_QUIZPROCTORING_MULTIFACESDETECTED,
                            'quizaccess_quizproctoring',
                            '',
                            ''
                        );
                    }
                    break;
                case 'eyesnotopen':
                    if (!$mainimage) {
                        $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED, true);
                        if ($eyecheckon) {
                            throw new \quizaccess_quizproctoring\ajax_result([
                                'status' => 'eyecheckon',
                                'errorcode' => 1,
                                'error' => get_string('eyesnotopened', 'quizaccess_quizproctoring', ''),
                            ]);
                        }
                    } else {
                        throw new moodle_exception(
                            QUIZACCESS_QUIZPROCTORING_EYESNOTOPENED,
                            'quizaccess_quizproctoring',
                            '',
                            ''
                        );
                    }
                    break;
                case 'objectsdetected':
                    if (!$mainimage) {
                        $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_OBJECTDETECTED);
                    } else {
                        throw new moodle_exception(
                            QUIZACCESS_QUIZPROCTORING_OBJECTDETECTED,
                            'quizaccess_quizproctoring',
                            '',
                            ''
                        );
                    }
                    break;
                case 'nocameradetected':
                    if (!$mainimage) {
                        $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED);
                    } else {
                        throw new moodle_exception(
                            QUIZACCESS_QUIZPROCTORING_NOCAMERADETECTED,
                            'quizaccess_quizproctoring',
                            '',
                            ''
                        );
                    }
                    break;
                case 'nocameradisabled':
                    if (!$mainimage) {
                        $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED);
                    } else {
                        throw new moodle_exception(
                            QUIZACCESS_QUIZPROCTORING_NOCAMERADISABLED,
                            'quizaccess_quizproctoring',
                            '',
                            ''
                        );
                    }
                    break;
                case 'nomicrophonedisabled':
                    if (!$mainimage) {
                        $emitrealtimeviolation(QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED);
                    } else {
                        throw new moodle_exception(
                            QUIZACCESS_QUIZPROCTORING_NOMICROPHONEDISABLED,
                            'quizaccess_quizproctoring',
                            '',
                            ''
                        );
                    }
                    break;
            }
        }
    } catch (\quizaccess_quizproctoring\ajax_result $result) {
        return $result->payload;
    }
    return [];
}
