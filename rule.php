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
 * Implementaton of the quizaccess_quizproctoring plugin.
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/lib.php');

if (class_exists('\mod_quiz\local\access_rule_base')) {
    class_alias('\mod_quiz\local\access_rule_base', '\quizaccess_quizproctoring_rule_base');
    class_alias('\mod_quiz\form\preflight_check_form', '\quizaccess_quizproctoring_preflight_form');
} else {
    require_once($CFG->dirroot . '/mod/quiz/accessrule/accessrulebase.php');
    class_alias('\quiz_access_rule_base', '\quizaccess_quizproctoring_rule_base');
    class_alias('\mod_quiz_preflight_check_form', '\quizaccess_quizproctoring_preflight_form');
}
/**
 * A rule representing the safe browser check.
 *
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_quizproctoring extends quizaccess_quizproctoring_rule_base {
    /**
     * * Information, such as might be shown on the quiz view page, relating to this restriction.
     * There is no obligation to return anything. If it is not appropriate to tell students
     * about this rule, then just return ''.
     *
     * @param quiz $quizobj quiz object
     * @param int $timenow current time
     * @param bool $canignoretimelimits ignore time limits
     *
     * @return quizaccess_quizproctoring_rule_base|quizaccess_proctoring|null
     */
    public static function make($quizobj, $timenow, $canignoretimelimits) {

        if (!$quizobj->get_quiz()->enableproctoring) {
            return null;
        }
        return new self($quizobj, $timenow);
    }

    /**
     * Get topmost script path.
     *
     * @return string
     */
    public function prevent_access() {
        global $USER;
        $isadmin = is_siteadmin($USER);
        $attemptid = optional_param('attempt', 0, PARAM_INT);

        $isactive = get_config('quizaccess_quizproctoring', 'getuserinfo');
        $accesstoken = get_config('quizaccess_quizproctoring', 'accesstoken');
        $accesstokensecret = get_config('quizaccess_quizproctoring', 'accesstokensecret');
        if ($isactive === '0') {
            if ($isadmin) {
                return false;
            } else {
                if (empty($attemptid)) {
                    return $this->student_configuration_required_message();
                }
            }
        }
        if (empty($accesstoken) || empty($accesstokensecret)) {
            if ($isadmin) {
                return $this->token_configuration_required_message();
            } else {
                return $this->student_configuration_required_message();
            }
        }

        if (!$this->check_proctoring()) {
            return get_string('proctoringerror', 'quizaccess_quizproctoring');
        } else {
            return false;
        }
    }

    /**
     * Non-dismissible notice shown while ProctorLink tokens are missing.
     *
     * @return string
     */
    protected function token_configuration_required_message() {
        return html_writer::span(
            get_string('tokenconfigrequired_desc', 'quizaccess_quizproctoring'),
            'quizproctoring-token-alert text-primary'
        );
    }

    /**
     * Student notice when the site is not configured for proctoring.
     *
     * @return string
     */
    protected function student_configuration_required_message() {
        return html_writer::span(
            get_string('warningstudent', 'quizaccess_quizproctoring'),
            'quizproctoring-student-config-notice text-primary'
        );
    }

    /**
     * Get description
     *
     * @return String
     */
    public function description() {
        global $OUTPUT, $DB, $USER;
        $isadmin = is_siteadmin($USER);
        $id = required_param('id', PARAM_INT);
        $sql = "SELECT cm.* FROM {modules} md JOIN {course_modules} cm ON cm.module = md.id WHERE cm.id = $id";
        $getquiz = $DB->get_record_sql($sql);
        $button = '';
        $notice = '';
        $context = context_module::instance($id);
        // Only live proctoring puts a student in the live room. Screen sharing is
        // captured in the student's own browser and never published, so a
        // screen-sharing-only quiz has an empty room and the button would lead
        // the teacher to a page with nothing on it.
        if (
            $DB->record_exists_select(
                'quizaccess_quizproctoring',
                'quizid = :quizid AND enableteacherproctor = 1',
                ['quizid' => $getquiz->instance]
            )
        ) {
            if (has_capability('quizaccess/quizproctoring:quizproctoringonlinestudent', $context)) {
                $button = $OUTPUT->single_button(
                    new moodle_url('/mod/quiz/accessrule/quizproctoring/room.php', [
                        'cmid' => $id,
                        'room' => $getquiz->instance,
                        'teacher' => 'teacher',
                    ]),
                    get_string('viewstudentonline', 'quizaccess_quizproctoring'),
                    'get'
                );
            }
        }
        if (has_capability('quizaccess/quizproctoring:quizproctoringoverallreport', $context)) {
            $button .= $OUTPUT->single_button(
                new moodle_url('/mod/quiz/accessrule/quizproctoring/proctoringreport.php', [
                    'cmid' => $id,
                    'quizid' => $getquiz->instance,
                ]),
                get_string('viewproctoringreport', 'quizaccess_quizproctoring'),
                'get'
            );
        }
        $isactive = get_config('quizaccess_quizproctoring', 'getuserinfo');
        if ($isactive === '0' && $isadmin) {
            $notice = '<span class="delete-icon">' . get_string('warningexpire', 'quizaccess_quizproctoring') . '</span>';
        }
        $accesstoken = get_config('quizaccess_quizproctoring', 'accesstoken');
        $accesstokensecret = get_config('quizaccess_quizproctoring', 'accesstokensecret');
        $tokensmissing = empty($accesstoken) || empty($accesstokensecret);
        if ($isadmin && $tokensmissing) {
            $notice .= $this->token_configuration_required_message();
        } else if (!$isadmin && ($tokensmissing || $isactive === '0')) {
            $notice .= $this->student_configuration_required_message();
        }
        return get_string('proctoringnotice', 'quizaccess_quizproctoring') . '<br>' . $notice . $button;
    }

    /**
     * Preflight required form
     *
     * @param int $attemptid attempt id
     * @return bool TRUE|FALSE
     *
     */
    public function is_preflight_check_required($attemptid) {
        global $SESSION, $DB, $USER, $SCRIPT;
        $attemptid = $attemptid ? $attemptid : 0;

        // The full-screen popup opens startattempt.php with the consent form in
        // the query string. Moodle only treats a POST as a submitted form, so
        // the same Start attempt page would be shown again. Screen sharing only
        // has no photo request to mark the quiz checked first, which is what
        // lets a webcam quiz skip this second copy.
        $onstartattempt = is_string($SCRIPT) && strpos($SCRIPT, 'startattempt.php') !== false;
        if (
            $onstartattempt
            && !empty($this->quiz->browsersecurity)
            && $this->quiz->browsersecurity === 'securewindow'
            && optional_param('consentcheckbox', 0, PARAM_INT) === 1
            && $DB->get_field('quizaccess_quizproctoring', 'screenshareonly', ['quizid' => $this->quiz->id])
        ) {
            $SESSION->proctoringcheckedquizzes[$this->quiz->id] = true;
            $this->store_screenshareonly_identity($attemptid);
            return false;
        }

        // Only skip a second identity form inside the browser-security popup.
        // With security "none", startattempt.php must still run validate_preflight_check
        // so image_status is promoted from I to M as before.
        if (
            !empty($SESSION->proctoringcheckedquizzes[$this->quiz->id])
            && !empty($this->quiz->browsersecurity)
            && $this->quiz->browsersecurity === 'securewindow'
        ) {
            if ($onstartattempt || $attemptid) {
                return false;
            }
        }

        if (
            $DB->record_exists('quizaccess_quizproctoring_ma', [
                'quizid' => $this->quiz->id,
                'image_status' => 'M',
                'userid' => $USER->id,
                'deleted' => 0,
                'status' => '',
            ])
        ) {
            if ($attemptid) {
                return false;
            } else {
                return true;
            }
        } else {
            return true;
        }
    }

    /**
     * Preflight check form
     *
     * @param quizaccess_quizproctoring_preflight_form $quizform quiz form
     * @param MoodleQuickForm $mform mform
     * @param int $attemptid attempt id
     * @return String
     *
     */
    public function add_preflight_check_form_fields(
        quizaccess_quizproctoring_preflight_form $quizform,
        MoodleQuickForm $mform,
        $attemptid
    ) {
        global $PAGE, $DB, $USER, $COURSE;

        $securewindow = $DB->get_record('quiz', ['id' => $this->quiz->id]);
        $proctoringdata = quizaccess_quizproctoring_effective_settings(
            $DB->get_record('quizaccess_quizproctoring', ['quizid' => $this->quiz->id])
        );
        $studenthexstring = get_config('quizaccess_quizproctoring', 'quizproctoringhexstring');
        $fullname = $USER->id . '-' . $USER->firstname . ' ' . $USER->lastname;
        $warningsleft = isset($proctoringdata->warning_threshold) ? (int)$proctoringdata->warning_threshold : 0;
        // When continuing an in-progress attempt, subtract warnings already stored for it.
        if (!empty($attemptid) && $warningsleft > 0) {
            $warningsleft = max(0, $warningsleft - quizaccess_quizproctoring_count_alerts(
                $proctoringdata,
                $USER->id,
                $this->quiz->id,
                $attemptid
            ));
        }
        $warningemailthreshold = isset($proctoringdata->warning_email_threshold)
            ? (int)$proctoringdata->warning_email_threshold : 0;
        $usergroup = '';
        $courseid = !empty($COURSE->id) ? $COURSE->id : $this->quiz->course;
        $proctoringgrouping = $DB->get_record('groupings', ['name' => 'proctoring', 'courseid' => $courseid]);
        if ($proctoringgrouping) {
            $sql = "SELECT g.name
                    FROM {groups} g
                    JOIN {groupings_groups} gg ON g.id = gg.groupid
                    JOIN {groups_members} gm ON g.id = gm.groupid
                    WHERE gg.groupingid = :groupingid
                    AND gm.userid = :userid";
            $usergroup = $DB->get_field_sql($sql, [
                'groupingid' => $proctoringgrouping->id,
                'userid' => $USER->id,
            ]);
            if ($usergroup === false) {
                $usergroup = '';
            }
        }
        $detectionval = get_user_preferences('eye_detection', null, $USER->id);
        if ($detectionval === null) {
            $detectionval = get_user_preferences('eye_detection_global', null, $USER->id);
        }
        if (!empty($proctoringdata->enablerecordaudio)) {
            $PAGE->requires->js_call_amd('quizaccess_quizproctoring/audiorecord', 'init');
        }
        // The upload ticket, when this attempt was issued one. Monitor and
        // Verify later send frames straight to storage. Verify live gets
        // nothing here and keeps its current path. No ticket still starts.
        [
            $screenokinterval,
            $uploadbase,
            $uploadsessionid,
            $uploadtoken,
            $directframes,
        ] = quizaccess_quizproctoring_frame_upload_params($this->quiz->id, (int) $attemptid);

        $PAGE->requires->js_call_amd(
            'quizaccess_quizproctoring/add_camera',
            'init',
            [
                $this->quiz->cmid,
                true,
                false,
                $attemptid,
                false,
                $this->quiz->id,
                $proctoringdata->enableeyecheckreal,
                $studenthexstring,
                $proctoringdata->enableteacherproctor,
                $securewindow->browsersecurity,
                $fullname,
                $proctoringdata->enablestudentvideo,
                $proctoringdata->enablerecordaudio,
                $proctoringdata->enableobjectdetect,
                $proctoringdata->time_interval,
                $warningsleft,
                $USER->id,
                $usergroup,
                $detectionval,
                $warningemailthreshold,
                (int) $proctoringdata->storeallimages,
                (int) ($proctoringdata->enablescreenshare ?? 0),
                (int) ($proctoringdata->screenshareonly ?? 0),
                (int) ($proctoringdata->warn_on_tabswitch ?? 1),
                quizaccess_quizproctoring_session_mode($proctoringdata) === 'verify_live'
                    ? (int) ($proctoringdata->warn_on_facetrack ?? 1) : 0,
                (int) $screenokinterval,
                $uploadbase,
                $uploadsessionid,
                $uploadtoken,
                $directframes,
                quizaccess_quizproctoring_session_mode($proctoringdata),
            ]
        );
        $PAGE->requires->strings_for_js(
            [
                'nomicrophonedisabled',
                'nocameradisabled',
                'nocameradetected',
                'nocameradetectedm',
                'verificationunavailable',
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
                'screenshareprompt',
                'screensharepromptbody',
                'screensharebutton',
                'screensharetabrejected',
                'screensharewindowrejected',
                'screensharenotsupported',
                'screensharefailed',
                'attemptopenedelsewhere',
                'attemptopenedelsewheretitle',
                'setupcheckmicok',
                'setupcheckmicspeak',
                'setupcheckmicmissing',
                'setupcheckfaceok',
                'setupcheckfacebad',
                'setupcheckfacecovered',
                'setupcheckfacemulti',
                'setupcheckfacedetail',
                'setupcheckcameraok',
                'setupcheckcameradetail',
                'setupcheckstatuswait',
                'setupcheckstatusok',
                'setupcheckstatuscapturing',
                'setupcheckcapturedetail',
                'setupcheckcaptureok',
                'setupchecklightok',
                'setupchecklightbad',
                'setupchecksharpok',
                'setupchecksharpbad',
                'setupchecksteadyok',
                'setupchecksteadybad',
                'setupchecksteadydetail',
                'setupcheckmodelfail',
            ],
            'quizaccess_quizproctoring'
        );
        // Screen sharing only: no webcam, so no lighting notice, no profile
        // match, no identity photo and no video preview.
        $screenshareonly = !empty($proctoringdata->screenshareonly);
        // Phones and tablets cannot share a screen. The attempt still opens,
        // and the notice must not ask for a share that will not be requested.
        $screenshareskipped = $screenshareonly && quizaccess_quizproctoring_is_mobile_device();
        if ($screenshareskipped) {
            $noticename = 'screenshareonlymobilenotice';
        } else if ($screenshareonly) {
            $noticename = 'screenshareonlynotice';
        } else {
            $noticename = 'notice';
        }
        $element = $mform->addElement(
            'static',
            'proctoringmsg',
            '',
            get_string($noticename, 'quizaccess_quizproctoring')
        );
        $element->setAttributes(['class' => 'proctoringmsg']);

        if (!$screenshareonly && $proctoringdata->enableprofilematch == 1) {
            $datauri = null;
            $profileimage = quizaccess_quizproctoring_get_user_profile_image_content($USER->id);
            if ($profileimage !== '') {
                $base64image = base64_encode($profileimage);
                $datauri = 'data:image/jpeg;base64,' . $base64image;
            }
            if ($datauri) {
                $mform->addElement(
                    'html',
                    get_string('showprofileimage', 'quizaccess_quizproctoring') . '
                    <div class="profile-image-wrapper">
                        <img src ="' . $datauri . '" alt = "User Profile Picture" class = "userimage">
                    </div>'
                );
            } else {
                $mform->addElement(
                    'static',
                    'proctoringprofilemsg',
                    '',
                    get_string('showprofileimagemsg', 'quizaccess_quizproctoring')
                );
            }
        }
        if (!$screenshareonly) {
            $mform->addElement(
                'static',
                'proctoringmessage',
                '',
                get_string('reqproctormsg', 'quizaccess_quizproctoring')
            );
        }

        $filemanageroptions = [];
        $filemanageroptions['accepted_types'] = '*';
        $filemanageroptions['maxbytes'] = 0;
        $filemanageroptions['maxfiles'] = 1;
        $filemanageroptions['mainfile'] = true;
        if (!$screenshareonly) {
            $mform->addElement('html', $PAGE->get_renderer('quizaccess_quizproctoring')->render(
                new \quizaccess_quizproctoring\output\page('quizaccess_quizproctoring/preflight_camera', [
                    'setupchecks' => get_string('setupchecks', 'quizaccess_quizproctoring'),
                    'setupchecksubtitle' => get_string('setupchecksubtitle', 'quizaccess_quizproctoring'),
                    'setupcheckstatuswait' => get_string('setupcheckstatuswait', 'quizaccess_quizproctoring'),
                    'setupcheckstatusok' => get_string('setupcheckstatusok', 'quizaccess_quizproctoring'),
                    'setupcheckrequired' => get_string('setupcheckrequired', 'quizaccess_quizproctoring'),
                    'setupcheckcamera' => get_string('setupcheckcamera', 'quizaccess_quizproctoring'),
                    'setupcheckcameradetail' => get_string('setupcheckcameradetail', 'quizaccess_quizproctoring'),
                    'setupcheckmic' => get_string('setupcheckmic', 'quizaccess_quizproctoring'),
                    'setupcheckmicdetail' => get_string('setupcheckmicdetail', 'quizaccess_quizproctoring'),
                    'setupcheckcamerarequired' => get_string('setupcheckcamerarequired', 'quizaccess_quizproctoring'),
                    'setupcheckface' => get_string('setupcheckface', 'quizaccess_quizproctoring'),
                    'setupcheckfacedetail' => get_string('setupcheckfacedetail', 'quizaccess_quizproctoring'),
                    'setupchecklight' => get_string('setupchecklight', 'quizaccess_quizproctoring'),
                    'setupchecklightdetail' => get_string('setupchecklightdetail', 'quizaccess_quizproctoring'),
                    'setupchecksharp' => get_string('setupchecksharp', 'quizaccess_quizproctoring'),
                    'setupchecksharpdetail' => get_string('setupchecksharpdetail', 'quizaccess_quizproctoring'),
                    'setupchecksteady' => get_string('setupchecksteady', 'quizaccess_quizproctoring'),
                    'setupchecksteadydetail' => get_string('setupchecksteadydetail', 'quizaccess_quizproctoring'),
                    'setupcheckcapture' => get_string('setupcheckcapture', 'quizaccess_quizproctoring'),
                    'setupcheckcapturedetail' => get_string('setupcheckcapturedetail', 'quizaccess_quizproctoring'),
                    'retake' => get_string('retake', 'quizaccess_quizproctoring'),
                ])
            ));
        }

        // Add consent checkbox at the top.
        $mform->addElement(
            'advcheckbox',
            'consentcheckbox',
            '',
            get_string(
                $screenshareskipped ? 'confirmationconsentmobile' :
                    ($screenshareonly ? 'confirmationconsentscreenshare' : 'confirmationconcent'),
                'quizaccess_quizproctoring'
            ),
            ['class' => 'consentcheckbox']
        );

        if (!$screenshareonly) {
            $mform->addElement('html', $PAGE->get_renderer('quizaccess_quizproctoring')->render(
                new \quizaccess_quizproctoring\output\page('quizaccess_quizproctoring/preflight_actions', [
                    'takepicture' => get_string('takepicture', 'quizaccess_quizproctoring'),
                ])
            ));
        }
        if (!empty($proctoringdata) && $proctoringdata->enableuploadidentity == 1) {
            $mform->addElement(
                'filemanager',
                'user_identity',
                get_string('uploadidentity', 'quizaccess_quizproctoring'),
                null,
                $filemanageroptions
            );
        }
        $mform->addElement('hidden', 'userimageset', '', ['id' => 'userimageset']);
        $mform->setType('userimageset', PARAM_INT);
        // Nothing to capture in screen-sharing-only mode, so the photo step is
        // already satisfied.
        $mform->setDefault('userimageset', $screenshareonly ? 1 : 0);

        // Video button.
        if ($proctoringdata->proctoringvideo_link) {
            $mform->addElement('html', $PAGE->get_renderer('quizaccess_quizproctoring')->render(
                new \quizaccess_quizproctoring\output\page('quizaccess_quizproctoring/preflight_demovideo', [
                    'url' => $proctoringdata->proctoringvideo_link,
                    'label' => get_string('demovideo', 'quizaccess_quizproctoring'),
                ])
            ));
        }
    }

    /**
     * Valid preflight check
     *
     * @param array $data
     * @param string $files
     * @param string $errors
     * @param int $attemptid
     * @return String
     */
    public function validate_preflight_check($data, $files, $errors, $attemptid) {
        global $USER, $DB, $CFG;
        $useridentity = isset($data['user_identity']) ? $data['user_identity'] : 0;
        $cmid = isset($data['cmid']) ? $data['cmid'] : 0;
        $userimg = isset($data['userimg']) ? $data['userimg'] : null;
        $record = new stdClass();
        $record->user_identity = $useridentity;
        $record->userid = $USER->id;
        $record->quizid = $this->quiz->id;
        $record->userimg = $userimg;
        $attemptid = $attemptid ? $attemptid : 0;
        $record->attemptid = $attemptid;
        $record->image_status = 'I';

        // Screen sharing only takes no identity photo, so the capture that
        // normally writes this row with an empty status never runs. An I row
        // with no status is never accepted by is_preflight_check_required(), so
        // attempt.php sent the student straight back to this form on every
        // Start. Write the row here complete instead, reusing one left by an
        // earlier Start so repeated attempts do not pile up rows.
        if ($DB->get_field('quizaccess_quizproctoring', 'screenshareonly', ['quizid' => $this->quiz->id])) {
            $this->store_screenshareonly_identity($attemptid);
            return $errors;
        }

        // We probably have an entry already in DB.
        $file = file_get_draft_area_info($useridentity);
        if (
            $rc = $DB->get_record('quizaccess_quizproctoring_ma', [
                'userid' => $USER->id,
                'quizid' => $this->quiz->id,
                'attemptid' => $attemptid,
                'image_status' => 'I',
            ])
        ) {
            $context = context_module::instance($cmid);
            $rc->image_status = 'M';
            if ($file['filecount'] > 0) {
                $rc->user_identity = $useridentity;
                $DB->update_record('quizaccess_quizproctoring_ma', $rc);
                file_save_draft_area_files($useridentity, $context->id, 'quizaccess_quizproctoring', 'identity', $rc->id);
            } else {
                $DB->update_record('quizaccess_quizproctoring_ma', $rc);
            }
        } else {
            $photo = quizaccess_quizproctoring_unbound_identity($USER->id, $this->quiz->id);
            if ($photo) {
                $photo->image_status = 'M';
                $photo->attemptid = $attemptid;
                $photo->timemodified = time();
                $DB->update_record('quizaccess_quizproctoring_ma', $photo);
            } else {
                $id = $DB->insert_record('quizaccess_quizproctoring_ma', $record);
                if ($file['filecount'] > 0) {
                    $context = context_module::instance($cmid);
                    file_save_draft_area_files(
                        $useridentity,
                        $context->id,
                        'quizaccess_quizproctoring',
                        'identity',
                        $id
                    );
                }
            }
        }
        return $errors;
    }

    /**
     * Record that a screen-sharing-only attempt may start without a photo.
     *
     * @param int $attemptid Attempt id, or 0 before the attempt exists
     * @return void
     */
    private function store_screenshareonly_identity($attemptid) {
        global $USER, $DB;

        $attemptid = $attemptid ? $attemptid : 0;
        $existing = $DB->get_record('quizaccess_quizproctoring_ma', [
            'userid' => $USER->id,
            'quizid' => $this->quiz->id,
            'attemptid' => $attemptid,
            'deleted' => 0,
        ], '*', IGNORE_MULTIPLE);
        if ($existing) {
            $existing->image_status = 'M';
            $existing->status = '';
            $existing->timemodified = time();
            $DB->update_record('quizaccess_quizproctoring_ma', $existing);
            return;
        }

        $record = new stdClass();
        $record->userid = $USER->id;
        $record->quizid = $this->quiz->id;
        $record->attemptid = $attemptid;
        $record->image_status = 'M';
        $record->status = '';
        $record->timecreated = time();
        $record->timemodified = time();
        $DB->insert_record('quizaccess_quizproctoring_ma', $record);
    }

    /**
     * Notify preflight check
     *
     * @param int $attemptid
     * @return null
     */
    public function notify_preflight_check_passed($attemptid) {
        global $SESSION;
        $SESSION->proctoringcheckedquizzes[$this->quiz->id] = true;
    }

    /**
     * Checks if required SDK and APIs are available
     *
     * @return true, if browser is safe browser else false
     */
    public function check_proctoring() {
        return true;
    }

    /**
     * Build a refresh-plan link for the quiz settings form.
     *
     * @param mod_quiz_mod_form $quizform Quiz settings form.
     * @return string HTML link.
     */
    private static function refresh_plan_link(mod_quiz_mod_form $quizform) {
        global $PAGE;

        $course = $quizform->get_course();
        if ($PAGE->url->compare(new moodle_url('/course/modedit.php'), URL_MATCH_BASE)) {
            $returnurl = $PAGE->url;
        } else {
            $section = optional_param('section', 0, PARAM_INT);
            $returnurl = new moodle_url('/course/modedit.php', [
                'course' => $course->id,
                'add' => 'quiz',
                'section' => $section,
            ]);
            $instance = $quizform->get_instance();
            if (!empty($instance->id)) {
                $cm = get_coursemodule_from_instance('quiz', $instance->id, $course->id, false, IGNORE_MISSING);
                if ($cm) {
                    $returnurl = new moodle_url('/course/modedit.php', ['update' => $cm->id]);
                }
            }
        }

        $refreshurl = new moodle_url('/mod/quiz/accessrule/quizproctoring/refreshplan.php', [
            'sesskey' => sesskey(),
            'courseid' => $course->id,
            'returnurl' => $returnurl->out_as_local_url(false),
        ]);
        return html_writer::link($refreshurl, get_string('refreshplan', 'quizaccess_quizproctoring'));
    }

    /**
     * Add settings form fields
     *
     * @param mod_quiz_mod_form $quizform quizform
     * @param MoodleQuickForm $mform moodle quicl form
     */
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        // Allow to enable the access rule only if the Mobile services are enabled.
        $mform->addElement('selectyesno', 'enableproctoring', get_string('enableproctoring', 'quizaccess_quizproctoring'));
        $mform->addHelpButton('enableproctoring', 'enableproctoring', 'quizaccess_quizproctoring');
        $mform->setDefault('enableproctoring', 0);

        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

        $refreshlink = self::refresh_plan_link($quizform);
        $planstatus = quizaccess_quizproctoring_build_plan_status_html($refreshlink);
        $element = $mform->addElement('static', 'planstatus', '', $planstatus);
        $element->setAttributes(['class' => 'planstatus']);

        $mform->addElement(
            'select',
            'proctoringmode',
            get_string('proctoringmode', 'quizaccess_quizproctoring'),
            [
                'monitor' => get_string('proctoringmode_monitor', 'quizaccess_quizproctoring'),
                'verify_later' => get_string('proctoringmode_verify_later', 'quizaccess_quizproctoring'),
                'verify_live' => get_string('proctoringmode_verify_live', 'quizaccess_quizproctoring'),
            ]
        );
        $mform->addHelpButton('proctoringmode', 'proctoringmode', 'quizaccess_quizproctoring');
        $mform->setDefault('proctoringmode', 'monitor');
        $mform->setType('proctoringmode', PARAM_ALPHANUMEXT);
        $mform->hideIf('proctoringmode', 'enableproctoring', 'eq', '0');

        // Allow admin or teacher to setup proctored quiz.
        $mform->addElement(
            'selectyesno',
            'enableteacherproctor',
            get_string('enableteacherproctor', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('enableteacherproctor', 'enableteacherproctor', 'quizaccess_quizproctoring');
        $mform->setDefault('enableteacherproctor', 0);
        $mform->hideIf('enableteacherproctor', 'enableproctoring', 'eq', '0');
        $mform->hideIf('enableteacherproctor', 'proctoringmode', 'neq', 'verify_live');

        // Screen sharing is independent of live proctoring: either, both or
        // neither can be on. Live proctoring supplies camera and microphone;
        // this supplies the screen.
        $mform->addElement(
            'selectyesno',
            'enablescreenshare',
            get_string('enablescreenshare', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('enablescreenshare', 'enablescreenshare', 'quizaccess_quizproctoring');
        $mform->setDefault('enablescreenshare', 0);
        $mform->hideIf('enablescreenshare', 'enableproctoring', 'eq', '0');

        // Screen sharing without the webcam. Only offered once screen sharing is
        // on, since it is screen sharing that proctors the attempt in this mode.
        $mform->addElement(
            'selectyesno',
            'screenshareonly',
            get_string('screenshareonly', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('screenshareonly', 'screenshareonly', 'quizaccess_quizproctoring');
        $mform->setDefault('screenshareonly', 0);
        $mform->hideIf('screenshareonly', 'enableproctoring', 'eq', '0');
        $mform->hideIf('screenshareonly', 'enablescreenshare', 'eq', '0');

        // Other options hide while "Screen sharing only" is Yes. A form rule
        // cannot also require screen sharing to be on, so turning screen sharing
        // off sets it back to No here; otherwise those options would stay hidden
        // behind a field the teacher can no longer see. A native event, so
        // Moodle's form dependency handling re-evaluates what to show.
        global $PAGE;
        $PAGE->requires->js_call_amd('quizaccess_quizproctoring/screenshare_form', 'init');

        // Allow admin or teacher to capture all images not just warning images.
        $mform->addElement(
            'selectyesno',
            'storeallimages',
            get_string('storeallimages', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('storeallimages', 'storeallimages', 'quizaccess_quizproctoring');
        $mform->setDefault('storeallimages', 0);
        $mform->hideIf('storeallimages', 'enableproctoring', 'eq', '0');

        $mform->addElement(
            'selectyesno',
            'enableuploadidentity',
            get_string('enableuploadidentity', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('enableuploadidentity', 'enableuploadidentity', 'quizaccess_quizproctoring');
        $mform->setDefault('enableuploadidentity', 0);
        $mform->hideIf('enableuploadidentity', 'enableproctoring', 'eq', '0');

        // Allow admin or teacher to setup profile picture match.
        $mform->addElement(
            'selectyesno',
            'enableprofilematch',
            get_string('enableprofilematch', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('enableprofilematch', 'enableprofilematch', 'quizaccess_quizproctoring');
        $mform->setDefault('enableprofilematch', 0);
        $mform->hideIf('enableprofilematch', 'enableproctoring', 'eq', '0');
        $mform->hideIf('enableprofilematch', 'proctoringmode', 'neq', 'verify_live');

        // Allow admin or teacher to setup student video.
        $mform->addElement(
            'selectyesno',
            'enablestudentvideo',
            get_string('enablestudentvideo', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('enablestudentvideo', 'enablestudentvideo', 'quizaccess_quizproctoring');
        $mform->setDefault('enablestudentvideo', 1);
        $mform->hideIf('enablestudentvideo', 'enableproctoring', 'eq', '0');

        // Eye tracking / object detection: kept in DB + runtime code, but off in quiz settings UI.
        $mform->addElement('hidden', 'enableeyecheckreal', 0);
        $mform->setType('enableeyecheckreal', PARAM_INT);

        // Allow admin or teacher to store student audio.
        $mform->addElement(
            'selectyesno',
            'enablerecordaudio',
            get_string('enablerecordaudio', 'quizaccess_quizproctoring')
        );
        $mform->addHelpButton('enablerecordaudio', 'enablerecordaudio', 'quizaccess_quizproctoring');
        $mform->setDefault('enablerecordaudio', 0);
        $mform->hideIf('enablerecordaudio', 'enableproctoring', 'eq', '0');

        $mform->addElement('hidden', 'enableobjectdetect', 0);
        $mform->setType('enableobjectdetect', PARAM_INT);

        // Allow admin or teacher to setup student video.
        $mform->addElement('hidden', 'enableeyecheck', 0);
        $mform->setType('enableeyecheck', PARAM_INT);

        // Time interval set for proctoring image.
        $mform->addElement(
            'select',
            'time_interval',
            get_string('proctoringtimeinterval', 'quizaccess_quizproctoring'),
            [
                "15" => get_string('fiftenseconds', 'quizaccess_quizproctoring'),
                "20" => get_string('twentyseconds', 'quizaccess_quizproctoring'),
                "30" => get_string('thirtyseconds', 'quizaccess_quizproctoring'),
                "60" => get_string('oneminute', 'quizaccess_quizproctoring'),
                "120" => get_string('twominutes', 'quizaccess_quizproctoring'),
                "180" => get_string('threeminutes', 'quizaccess_quizproctoring'),
                "240" => get_string('fourminutes', 'quizaccess_quizproctoring'),
                "300" => get_string('fiveminutes', 'quizaccess_quizproctoring'),
            ]
        );
        $mform->addHelpButton('time_interval', 'proctoringtimeinterval', 'quizaccess_quizproctoring');
        $mform->setDefault('time_interval', get_config('quizaccess_quizproctoring', 'img_check_time'));
        $mform->hideIf('time_interval', 'enableproctoring', 'eq', '0');

        $thresholds = [];
        $thresholds[0] = 'Unlimited';
        $thresholds[2] = 2;
        $thresholds[3] = 3;
        for ($i = 5; $i <= 50; $i += 5) {
            $thresholds[$i] = $i;
        }
        // Allow admin to setup warnings threshold.
        $mform->addElement(
            'select',
            'warning_threshold',
            get_string('warning_threshold', 'quizaccess_quizproctoring'),
            $thresholds
        );
        $mform->addHelpButton('warning_threshold', 'warning_threshold', 'quizaccess_quizproctoring');
        $mform->setDefault('warning_threshold', 0);
        $mform->hideIf('warning_threshold', 'enableproctoring', 'eq', '0');

        // Which alerts count towards that threshold. Only meaningful once a
        // threshold is set: with warnings unlimited nothing ever auto-submits,
        // so there is nothing to choose between. Both default to on, which is
        // how every quiz behaved before this setting existed.
        foreach (['warn_on_tabswitch', 'warn_on_facetrack'] as $countsetting) {
            $mform->addElement(
                'advcheckbox',
                $countsetting,
                get_string($countsetting, 'quizaccess_quizproctoring')
            );
            $mform->addHelpButton($countsetting, $countsetting, 'quizaccess_quizproctoring');
            $mform->setDefault($countsetting, 1);
            $mform->hideIf($countsetting, 'enableproctoring', 'eq', '0');
            $mform->hideIf($countsetting, 'warning_threshold', 'eq', 0);
        }
        $mform->hideIf('warn_on_facetrack', 'proctoringmode', 'neq', 'verify_live');

        // These three follow the site setting. They stay off the quiz form until
        // that setting is 1.
        $showquizextras = (int) get_config('quizaccess_quizproctoring', 'showquizextras') === 1;
        if ($showquizextras) {
            // Optional email trigger threshold when warnings are unlimited.
            $emailthresholds = [];
            $emailthresholds[0] = get_string('disabled', 'quizaccess_quizproctoring');
            for ($i = 5; $i <= 30; $i += 5) {
                $emailthresholds[$i] = $i;
            }
            $mform->addElement(
                'select',
                'warning_email_threshold',
                get_string('warning_email_threshold', 'quizaccess_quizproctoring'),
                $emailthresholds
            );
            $mform->addHelpButton(
                'warning_email_threshold',
                'warning_email_threshold',
                'quizaccess_quizproctoring'
            );
            $mform->setDefault('warning_email_threshold', 0);
            $mform->hideIf('warning_email_threshold', 'enableproctoring', 'eq', '0');
            $mform->hideIf('warning_email_threshold', 'warning_threshold', 'neq', 0);

            $rolechoices = [];
            $course = $quizform->get_course();
            $context = \context_course::instance($course->id);
            $roles = get_assignable_roles($context);
            $defaultroleid = 0;
            foreach ($roles as $roleid => $rolename) {
                $rolechoices[$roleid] = $rolename;
                if ($defaultroleid === 0) {
                    $defaultroleid = $roleid;
                }
            }
            $savedroleid = (int) get_config('quizaccess_quizproctoring', 'warning_email_trigger_role');
            $mform->addElement(
                'select',
                'warning_email_trigger_role',
                get_string('warning_email_trigger_role', 'quizaccess_quizproctoring'),
                $rolechoices
            );
            $mform->addHelpButton(
                'warning_email_trigger_role',
                'warning_email_trigger_role',
                'quizaccess_quizproctoring'
            );
            $mform->setDefault(
                'warning_email_trigger_role',
                ($savedroleid > 0 && isset($rolechoices[$savedroleid])) ? $savedroleid : $defaultroleid
            );
            $mform->hideIf('warning_email_trigger_role', 'enableproctoring', 'eq', '0');
            $mform->hideIf('warning_email_trigger_role', 'warning_threshold', 'neq', 0);

            $mform->addElement(
                'text',
                'proctoringvideo_link',
                get_string('proctoring_videolink', 'quizaccess_quizproctoring')
            );
            $mform->addHelpButton('proctoringvideo_link', 'proctoringlink', 'quizaccess_quizproctoring');
            $mform->setType('proctoringvideo_link', PARAM_URL);
        }

        // Screen sharing only leaves just the three switches that lead to it.
        // Everything else is hidden, and save_settings() turns off the ones
        // that would otherwise still take effect.
        $screenshareonlyhidden = [
            'storeallimages',
            'enableuploadidentity',
            'enableprofilematch',
            'enablestudentvideo',
            'enablerecordaudio',
            'time_interval',
            // Not warning_threshold or warn_on_tabswitch: tab switches still
            // happen without a webcam. Face tracking does not, so that checkbox
            // is hidden and save_settings() stores it as No.
            'warn_on_facetrack',
        ];
        if ($showquizextras) {
            $screenshareonlyhidden[] = 'warning_email_threshold';
            $screenshareonlyhidden[] = 'warning_email_trigger_role';
            $screenshareonlyhidden[] = 'proctoringvideo_link';
        }
        foreach ($screenshareonlyhidden as $name) {
            $mform->hideIf($name, 'screenshareonly', 'eq', '1');
        }
    }

    /**
     * Refuse a warning threshold that counts nothing.
     *
     * A threshold with neither alert type ticked can never be reached, so the
     * attempt would never auto-submit while the form still claims a limit.
     *
     * @param array $errors Errors so far
     * @param array $data Submitted form data
     * @param array $files Submitted files
     * @param mod_quiz_mod_form $quizform The quiz settings form
     * @return array Errors
     */
    public static function validate_settings_form_fields(
        array $errors,
        array $data,
        $files,
        mod_quiz_mod_form $quizform
    ) {
        $threshold = isset($data['warning_threshold']) ? (int) $data['warning_threshold'] : 0;
        // Screen sharing only has no webcam, so face alerts are forced off and
        // cannot be the alert type that satisfies a threshold.
        $screenshareonly = !empty($data['enableproctoring'])
            && !empty($data['enablescreenshare'])
            && !empty($data['screenshareonly']);
        $countface = !$screenshareonly && !empty($data['warn_on_facetrack']);
        if (
            !empty($data['enableproctoring']) && $threshold !== 0 &&
            empty($data['warn_on_tabswitch']) && !$countface
        ) {
            $errors['warn_on_tabswitch'] = get_string(
                'warnalertsnoneselected',
                'quizaccess_quizproctoring'
            );
        }
        return $errors;
    }

    /**
     * Store the email and video fields, or keep the saved values when the
     * site setting hides them.
     *
     * @param stdClass $record Row about to be inserted
     * @param stdClass $quiz Submitted quiz settings
     * @param stdClass|false $existing Previous quiz proctoring row
     * @param bool $showquizextras Site setting is 1
     * @return void
     */
    private static function apply_quiz_extra_settings($record, $quiz, $existing, $showquizextras) {
        if ($showquizextras) {
            $record->warning_email_threshold = isset($quiz->warning_email_threshold) ?
                $quiz->warning_email_threshold : 0;
            $roleid = isset($quiz->warning_email_trigger_role) ? (int) $quiz->warning_email_trigger_role : 0;
            $record->warning_email_trigger_role = $roleid > 0 ? $roleid : self::get_first_trigger_role_id();
            $record->proctoringvideo_link = isset($quiz->proctoringvideo_link) ? $quiz->proctoringvideo_link : '';
            return;
        }
        if ($existing) {
            $record->warning_email_threshold = $existing->warning_email_threshold;
            $record->warning_email_trigger_role = $existing->warning_email_trigger_role;
            $record->proctoringvideo_link = $existing->proctoringvideo_link;
            return;
        }
        $record->warning_email_threshold = 0;
        $record->warning_email_trigger_role = self::get_first_trigger_role_id();
        $record->proctoringvideo_link = '';
    }

    /**
     * Save settings
     *
     * @param stdClass $quiz
     */
    public static function save_settings($quiz) {
        global $DB;
        $existing = $DB->get_record('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
        $showquizextras = (int) get_config('quizaccess_quizproctoring', 'showquizextras') === 1;
        if (empty($quiz->enableproctoring)) {
            $DB->delete_records('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
            $record = new stdClass();
            $record->quizid = $quiz->id;
            $record->enableproctoring = 0;
            $record->proctoringmode = 'monitor';
            $record->enableteacherproctor = 0;
            $record->enableprofilematch = 0;
            $record->enableuploadidentity = 0;
            $record->enablestudentvideo = 1;
            $record->enableeyecheckreal = 0;
            $record->enableeyecheck = 0;
            $record->enablerecordaudio = 0;
            $record->enableobjectdetect = 0;
            $record->enablescreenshare = 0;
            $record->screenshareonly = 0;
            $record->warn_on_tabswitch = 1;
            $record->warn_on_facetrack = 1;
            $record->storeallimages = 0;
            $record->time_interval = 0;
            $record->warning_threshold = isset($quiz->warning_threshold) ? $quiz->warning_threshold : 0;
            self::apply_quiz_extra_settings($record, $quiz, $existing, $showquizextras);
            $DB->insert_record('quizaccess_quizproctoring', $record);
        } else {
            $DB->delete_records('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
            $record = new stdClass();
            $record->quizid = $quiz->id;
            $record->enableproctoring = 1;
            $mode = isset($quiz->proctoringmode) ? $quiz->proctoringmode : 'monitor';
            if (!in_array($mode, ['monitor', 'verify_later', 'verify_live'], true)) {
                $mode = 'monitor';
            }
            $record->proctoringmode = $mode;
            $record->enableteacherproctor = ($mode === 'verify_live' && !empty($quiz->enableteacherproctor)) ? 1 : 0;
            $record->enableprofilematch = ($mode === 'verify_live' && !empty($quiz->enableprofilematch)) ? 1 : 0;
            $record->enableuploadidentity = $quiz->enableuploadidentity;
            $record->enablestudentvideo = $quiz->enablestudentvideo;
            $record->enableeyecheckreal = 0;
            $record->enableeyecheck = 0;
            $record->enablerecordaudio = isset($quiz->enablerecordaudio) ? $quiz->enablerecordaudio : 0;
            $record->enableobjectdetect = 0;
            $record->enablescreenshare = isset($quiz->enablescreenshare)
                ? (int)$quiz->enablescreenshare : 0;
            $record->screenshareonly = ($record->enablescreenshare && !empty($quiz->screenshareonly)) ? 1 : 0;
            // With warnings unlimited the choice is hidden and cannot auto-submit
            // anything, so both are stored on: a teacher who later sets a
            // threshold gets the old behaviour rather than a quiz that counts
            // nothing.
            $unlimited = empty($quiz->warning_threshold);
            $record->warn_on_tabswitch = ($unlimited || !empty($quiz->warn_on_tabswitch)) ? 1 : 0;
            // Screen sharing only has no webcam. The checkbox is hidden, and the
            // stored value is No even when warnings are unlimited (that case
            // otherwise stores both alert types as on).
            if (!empty($record->screenshareonly) || $mode !== 'verify_live') {
                $record->warn_on_facetrack = 0;
            } else {
                $record->warn_on_facetrack = ($unlimited || !empty($quiz->warn_on_facetrack)) ? 1 : 0;
            }
            $record->storeallimages = $quiz->storeallimages;
            $record->time_interval = $quiz->time_interval;
            $record->warning_threshold = isset($quiz->warning_threshold) ? $quiz->warning_threshold : 0;
            self::apply_quiz_extra_settings($record, $quiz, $existing, $showquizextras);
            // The options hidden by screen sharing only are saved as the teacher
            // left them, not zeroed: turning it back off would otherwise lose
            // their choices silently. They are ignored while it is on, by
            // quizaccess_quizproctoring_effective_settings().
            $DB->insert_record('quizaccess_quizproctoring', $record);
        }
    }

    /**
     * Return the first role id (by sortorder) for the email trigger role dropdown.
     * Used when no role is selected (e.g. default or legacy 0).
     *
     * @return int Role id
     */
    public static function get_first_trigger_role_id() {
        global $DB;
        $role = $DB->get_record_sql(
            "SELECT id
               FROM {role}
              WHERE archetype != :guest OR archetype IS NULL
           ORDER BY sortorder ASC",
            ['guest' => 'guest']
        );
        return $role ? (int)$role->id : 0;
    }

    /**
     * Delete settings
     *
     * @param stdClass $quiz
     */
    public static function delete_settings($quiz) {
        global $DB;
        $DB->delete_records('quizaccess_quizproctoring', ['quizid' => $quiz->id]);
    }

    /**
     * Settings sql
     *
     * @param int $quizid
     * @return string
     */
    public static function get_settings_sql($quizid) {
        return [
            'enableproctoring,proctoringmode,enableteacherproctor,storeallimages,enableprofilematch,
            enablestudentvideo,time_interval,enableeyecheck,enableeyecheckreal,
            enableuploadidentity,enablerecordaudio,enableobjectdetect,enablescreenshare,screenshareonly,
            warn_on_tabswitch,warn_on_facetrack,
            warning_threshold,warning_email_threshold,warning_email_trigger_role,
            proctoringvideo_link',
            'LEFT JOIN {quizaccess_quizproctoring} proctorlink ON proctorlink.quizid = quiz.id',
            [],
        ];
    }

    /**
     * Current time attempt finished
     *
     */
    public function current_attempt_finished() {
        global $SESSION;
        // Clear the flag in the session that says that the user has already.
        // Entered the password for this quiz.
        if (!empty($SESSION->proctoringcheckedquizzes[$this->quiz->id])) {
            unset($SESSION->proctoringcheckedquizzes[$this->quiz->id]);
        }
    }
}
