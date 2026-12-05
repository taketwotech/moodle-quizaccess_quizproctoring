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
 * Admin UI to upload a test picture against the configured S3 bucket.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\admin;

defined('MOODLE_INTERNAL') || die();

/**
 * Non-persistent setting that renders an S3 upload test control.
 */
class setting_s3_test extends \admin_setting {

    /**
     * @param string $name Setting name
     * @param string $visiblename Visible name
     * @param string $description Help text
     */
    public function __construct($name, $visiblename, $description) {
        $this->nosave = true;
        parent::__construct($name, $visiblename, $description, '');
    }

    /**
     * @return bool
     */
    public function get_setting() {
        return true;
    }

    /**
     * @return bool
     */
    public function get_defaultsetting() {
        return true;
    }

    /**
     * @param mixed $data Unused
     * @return string
     */
    public function write_setting($data) {
        return '';
    }

    /**
     * @param string $data Unused
     * @param string $query Search query
     * @return string
     */
    public function output_html($data, $query = '') {
        global $PAGE;

        $testid = $this->get_id();
        $fileid = $testid . '_file';
        $buttonid = $testid . '_button';
        $resultid = $testid . '_result';
        $previewid = $testid . '_preview';

        $PAGE->requires->js_call_amd('quizaccess_quizproctoring/s3_test', 'init', [[
            'fileId' => $fileid,
            'buttonId' => $buttonid,
            'resultId' => $resultid,
            'previewId' => $previewid,
            'url' => (new \moodle_url('/mod/quiz/accessrule/quizproctoring/tests3.php'))->out(false),
            'sesskey' => sesskey(),
            'fieldIds' => [
                'bucket' => 'id_s_quizaccess_quizproctoring_s3_bucket',
                'region' => 'id_s_quizaccess_quizproctoring_s3_region',
                'accessKey' => 'id_s_quizaccess_quizproctoring_s3_access_key',
                'secretKey' => 'id_s_quizaccess_quizproctoring_s3_secret_key',
            ],
            'strings' => [
                'choose' => get_string('s3_test_choose', 'quizaccess_quizproctoring'),
                'missing' => get_string('s3_test_missingfields', 'quizaccess_quizproctoring'),
                'testing' => get_string('s3_test_testing', 'quizaccess_quizproctoring'),
                'failed' => get_string('s3_test_failed', 'quizaccess_quizproctoring'),
            ],
        ]]);

        // Moodle hide_if() finds rows by [name="s_plugin_setting"]. Without a
        // named field the Test S3 upload row stayed visible for other storage modes.
        $element = \html_writer::empty_tag('input', [
            'type' => 'hidden',
            'id' => $testid,
            'name' => $this->get_full_name(),
            'value' => '1',
        ]);
        $element .= \html_writer::start_div('quizaccess-quizproctoring-s3-test');
        $element .= \html_writer::empty_tag('input', [
            'type' => 'file',
            'id' => $fileid,
            'name' => 's3_test_file',
            'accept' => 'image/jpeg,image/png,image/gif,image/webp,.jpg,.jpeg,.png,.gif,.webp',
            'class' => 'form-control-file mb-2',
        ]);
        $element .= \html_writer::tag('button', get_string('s3_test_button', 'quizaccess_quizproctoring'), [
            'type' => 'button',
            'id' => $buttonid,
            'class' => 'btn btn-secondary',
        ]);
        $element .= \html_writer::div('', 'mt-2', ['id' => $resultid]);
        $element .= \html_writer::div(
            \html_writer::empty_tag('img', [
                'id' => $previewid,
                'alt' => get_string('s3_test_preview', 'quizaccess_quizproctoring'),
                'class' => 'img-thumbnail mt-2',
                'style' => 'display:none;max-width:240px;max-height:240px;',
            ]),
            ''
        );
        $element .= \html_writer::end_div();

        return format_admin_setting(
            $this,
            $this->visiblename,
            $element,
            $this->description,
            true,
            '',
            '',
            $query
        );
    }
}
