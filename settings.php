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
 * Settings file for quizaccess proctoring
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

require_once(__DIR__ . '/lib.php');

if ($hassiteconfig && !empty($USER->id)) {
    $settings = new admin_settingpage(
        'modsettingsquizcatproctoring',
        get_string('pluginname', 'quizaccess_quizproctoring'),
        'moodle/site:config'
    );

    // Connection and site-wide infrastructure.
    $settings->add(new admin_setting_heading(
        'quizaccess_quizproctoring/heading_general',
        get_string('settingsheading_general', 'quizaccess_quizproctoring'),
        ''
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'quizaccess_quizproctoring/accesstoken',
        get_string('accesstoken', 'quizaccess_quizproctoring'),
        get_string('accesstoken_help', 'quizaccess_quizproctoring'),
        ''
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'quizaccess_quizproctoring/accesstokensecret',
        get_string('accesstokensecret', 'quizaccess_quizproctoring'),
        get_string('accesstokensecret_help', 'quizaccess_quizproctoring'),
        ''
    ));

    // What the proctor score is allowed to read. Called a basis, never a mode:
    // mode already means Monitor, Verify later or Verify live.
    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/score_basis',
        get_string('scorebasis', 'quizaccess_quizproctoring'),
        get_string('scorebasis_help', 'quizaccess_quizproctoring'),
        'evidenceandquiz',
        [
            'evidenceandquiz' => get_string('scorebasis_evidenceandquiz', 'quizaccess_quizproctoring'),
            'evidence' => get_string('scorebasis_evidence', 'quizaccess_quizproctoring'),
        ]
    ));

    // How often a still of the shared screen is kept while the candidate is on
    // the attempt page. These are the green rows in the report: they are what
    // lets a reviewer see that the quiz was on screen the whole time, rather
    // than inferring it from the absence of alerts.
    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/screenok_interval',
        get_string('screenokinterval', 'quizaccess_quizproctoring'),
        get_string('screenokinterval_help', 'quizaccess_quizproctoring'),
        300,
        [
            0 => get_string('screenokoff', 'quizaccess_quizproctoring'),
            120 => get_string('twominutes', 'quizaccess_quizproctoring'),
            300 => get_string('fiveminutes', 'quizaccess_quizproctoring'),
            600 => get_string('tenminutes', 'quizaccess_quizproctoring'),
        ]
    ));

    // Where new captures are written. Reading still searches File API, S3 and
    // the legacy site data directory so older images stay visible.
    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/image_storage',
        get_string('imagestorage', 'quizaccess_quizproctoring'),
        get_string('imagestorage_help', 'quizaccess_quizproctoring'),
        'files',
        [
            'files' => get_string('imagestorage_files', 'quizaccess_quizproctoring'),
            's3' => get_string('imagestorage_s3', 'quizaccess_quizproctoring'),
        ]
    ));

    // S3 credentials: only when Proctoring image storage is S3. Defaults come
    // from environment when the setting has never been saved.
    $settings->add(new admin_setting_configtext(
        'quizaccess_quizproctoring/s3_bucket',
        get_string('s3_bucket', 'quizaccess_quizproctoring'),
        get_string('s3_bucket_help', 'quizaccess_quizproctoring'),
        getenv('PROCTORLINK_S3_BUCKET') !== false ? (string) getenv('PROCTORLINK_S3_BUCKET') : '',
        PARAM_TEXT
    ));
    $settings->hide_if(
        'quizaccess_quizproctoring/s3_bucket',
        'quizaccess_quizproctoring/image_storage',
        'neq',
        's3'
    );

    $s3regions = quizaccess_quizproctoring_s3_regions();
    $defaultregion = getenv('AWS_REGION') !== false ? trim((string) getenv('AWS_REGION')) : '';
    $savedregion = trim((string) get_config('quizaccess_quizproctoring', 's3_region'));
    foreach ([$defaultregion, $savedregion] as $extraregion) {
        if ($extraregion !== '' && !isset($s3regions[$extraregion])) {
            $s3regions[$extraregion] = $extraregion;
        }
    }
    $s3regionchoices = ['' => get_string('choosedots')] + $s3regions;
    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/s3_region',
        get_string('s3_region', 'quizaccess_quizproctoring'),
        get_string('s3_region_help', 'quizaccess_quizproctoring'),
        $defaultregion,
        $s3regionchoices
    ));
    $settings->hide_if(
        'quizaccess_quizproctoring/s3_region',
        'quizaccess_quizproctoring/image_storage',
        'neq',
        's3'
    );

    $settings->add(new admin_setting_configpasswordunmask(
        'quizaccess_quizproctoring/s3_access_key',
        get_string('s3_access_key', 'quizaccess_quizproctoring'),
        get_string('s3_access_key_help', 'quizaccess_quizproctoring'),
        getenv('AWS_ACCESS_KEY_ID') !== false ? (string) getenv('AWS_ACCESS_KEY_ID') : ''
    ));
    $settings->hide_if(
        'quizaccess_quizproctoring/s3_access_key',
        'quizaccess_quizproctoring/image_storage',
        'neq',
        's3'
    );

    $settings->add(new admin_setting_configpasswordunmask(
        'quizaccess_quizproctoring/s3_secret_key',
        get_string('s3_secret_key', 'quizaccess_quizproctoring'),
        get_string('s3_secret_key_help', 'quizaccess_quizproctoring'),
        getenv('AWS_SECRET_ACCESS_KEY') !== false ? (string) getenv('AWS_SECRET_ACCESS_KEY') : ''
    ));
    $settings->hide_if(
        'quizaccess_quizproctoring/s3_secret_key',
        'quizaccess_quizproctoring/image_storage',
        'neq',
        's3'
    );

    $settings->add(new \quizaccess_quizproctoring\admin\setting_s3_test(
        'quizaccess_quizproctoring/s3_test',
        get_string('s3_test', 'quizaccess_quizproctoring'),
        get_string('s3_test_help', 'quizaccess_quizproctoring')
    ));
    $settings->hide_if(
        'quizaccess_quizproctoring/s3_test',
        'quizaccess_quizproctoring/image_storage',
        'neq',
        's3'
    );

    // Defaults that apply to every proctored quiz (not editable per quiz).
    $settings->add(new admin_setting_heading(
        'quizaccess_quizproctoring/heading_defaultquiz',
        get_string('settingsheading_defaultquiz', 'quizaccess_quizproctoring'),
        ''
    ));

    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/img_check_time',
        get_string('proctoringtimeinterval', 'quizaccess_quizproctoring'),
        get_string('help_timeinterval', 'quizaccess_quizproctoring'),
        15,
        [
            15 => get_string('fiftenseconds', 'quizaccess_quizproctoring'),
            30 => get_string('thirtyseconds', 'quizaccess_quizproctoring'),
            60 => get_string('oneminute', 'quizaccess_quizproctoring'),
            300 => get_string('fiveminutes', 'quizaccess_quizproctoring'),
        ]
    ));

    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_quizproctoring/enableuploadidentity',
        get_string('enableuploadidentity', 'quizaccess_quizproctoring'),
        get_string('enableuploadidentity_help', 'quizaccess_quizproctoring'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_quizproctoring/enablestudentvideo',
        get_string('enablestudentvideo', 'quizaccess_quizproctoring'),
        get_string('enablestudentvideo_help', 'quizaccess_quizproctoring'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_quizproctoring/storeallimages',
        get_string('storeallimages', 'quizaccess_quizproctoring'),
        get_string('storeallimages_help', 'quizaccess_quizproctoring'),
        1
    ));

    // Rows per page on proctoring reports (attempt report and DataTables reports).
    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/reporting_pagination',
        get_string('reportingpagination', 'quizaccess_quizproctoring'),
        get_string('reportingpagination_help', 'quizaccess_quizproctoring'),
        10,
        [
            10 => '10',
            25 => '25',
            50 => '50',
            100 => '100',
        ]
    ));

    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/score_manipulation',
        get_string('scoremanipulation', 'quizaccess_quizproctoring'),
        get_string('scoremanipulation_help', 'quizaccess_quizproctoring'),
        0,
        [
            0 => get_string('no'),
            1 => get_string('yes'),
        ]
    ));

    $emailthresholds = [
        0 => get_string('disabled', 'quizaccess_quizproctoring'),
    ];
    for ($i = 5; $i <= 30; $i += 5) {
        $emailthresholds[$i] = $i;
    }
    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/warning_email_threshold',
        get_string('warning_email_threshold', 'quizaccess_quizproctoring'),
        get_string('warning_email_threshold_help', 'quizaccess_quizproctoring'),
        0,
        $emailthresholds
    ));

    global $DB;
    $rolechoices = [];
    $roleids = array_values(array_unique(array_map('intval', get_roles_for_contextlevels(CONTEXT_COURSE))));
    $roles = [];
    if ($roleids) {
        [$insql, $inparams] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED);
        $roles = $DB->get_records_select('role', "id $insql", $inparams, 'sortorder');
    }
    $defaultroleid = 0;
    foreach ($roles as $role) {
        $rolechoices[$role->id] = role_get_name($role);
        if ($defaultroleid === 0) {
            $defaultroleid = $role->id;
        }
    }
    $settings->add(new admin_setting_configselect(
        'quizaccess_quizproctoring/warning_email_trigger_role',
        get_string('warning_email_trigger_role', 'quizaccess_quizproctoring'),
        get_string('warning_email_trigger_role_help', 'quizaccess_quizproctoring'),
        $defaultroleid,
        $rolechoices
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_quizproctoring/proctoringvideo_link',
        get_string('proctoring_videolink', 'quizaccess_quizproctoring'),
        get_string('proctoringlink_help', 'quizaccess_quizproctoring'),
        '',
        PARAM_URL
    ));
}
