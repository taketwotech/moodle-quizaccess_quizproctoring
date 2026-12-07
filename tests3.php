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
 * AJAX endpoint: put a built-in sample image to S3 and read it back.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

require_login();
require_capability('moodle/site:config', context_system::instance());
require_sesskey();

header('Content-Type: application/json; charset=utf-8');

$bucket = trim(required_param('s3_bucket', PARAM_TEXT));
$region = trim(required_param('s3_region', PARAM_ALPHANUMEXT));
$accesskey = trim(required_param('s3_access_key', PARAM_RAW_TRIMMED));
$secretkey = trim(required_param('s3_secret_key', PARAM_RAW_TRIMMED));

if ($bucket === '' || $region === '' || $accesskey === '' || $secretkey === '') {
    echo json_encode([
        'success' => false,
        'message' => get_string('s3_test_missingfields', 'quizaccess_quizproctoring'),
    ]);
    die;
}

// 1×1 PNG used only for the connection test; never chosen by the admin.
$content = base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    true
);
if ($content === false || $content === '') {
    echo json_encode([
        'success' => false,
        'message' => get_string('s3_test_failed', 'quizaccess_quizproctoring'),
    ]);
    die;
}

$result = quizaccess_quizproctoring_s3_test_upload([
    'bucket' => $bucket,
    'region' => $region,
    'key' => $accesskey,
    'secret' => $secretkey,
], $content, 's3test.png', 'image/png');

echo json_encode($result);
die;
