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
 * Admin settings helper to test S3 credentials with a sample image upload.
 *
 * @module     quizaccess_quizproctoring/s3_test
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    /**
     * Read a credential field value from the admin form.
     *
     * @param {string} id Field element id
     * @return {string}
     */
    function fieldValue(id) {
        var el = document.getElementById(id);
        return el ? String(el.value || '').trim() : '';
    }

    /**
     * Show a status message in the result area.
     *
     * @param {HTMLElement} resultEl Result container
     * @param {string} message Message text
     * @param {boolean} success Whether the test succeeded
     */
    function setResult(resultEl, message, success) {
        resultEl.textContent = message;
        resultEl.className = 'mt-2 alert ' + (success ? 'alert-success' : 'alert-danger');
    }

    /**
     * Initialise the S3 test upload control.
     *
     * @param {Object} config Init payload from PHP
     */
    function init(config) {
        var fileInput = document.getElementById(config.fileId);
        var button = document.getElementById(config.buttonId);
        var resultEl = document.getElementById(config.resultId);
        var preview = document.getElementById(config.previewId);
        if (!fileInput || !button || !resultEl || !preview) {
            return;
        }

        button.addEventListener('click', function(event) {
            event.preventDefault();
            event.stopPropagation();

            var file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
            if (!file) {
                preview.style.display = 'none';
                setResult(resultEl, config.strings.choose, false);
                return;
            }

            var bucket = fieldValue(config.fieldIds.bucket);
            var region = fieldValue(config.fieldIds.region);
            var accessKey = fieldValue(config.fieldIds.accessKey);
            var secretKey = fieldValue(config.fieldIds.secretKey);
            if (!bucket || !region || !accessKey || !secretKey) {
                preview.style.display = 'none';
                setResult(resultEl, config.strings.missing, false);
                return;
            }

            var formData = new FormData();
            formData.append('sesskey', config.sesskey);
            formData.append('s3_bucket', bucket);
            formData.append('s3_region', region);
            formData.append('s3_access_key', accessKey);
            formData.append('s3_secret_key', secretKey);
            formData.append('testimage', file);

            button.disabled = true;
            preview.style.display = 'none';
            setResult(resultEl, config.strings.testing, true);
            resultEl.className = 'mt-2 alert alert-info';

            fetch(config.url, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            }).then(function(response) {
                return response.json().then(function(data) {
                    return {ok: response.ok, data: data};
                }).catch(function() {
                    return {ok: false, data: null};
                });
            }).then(function(result) {
                button.disabled = false;
                if (!result.data) {
                    setResult(resultEl, config.strings.failed, false);
                    return;
                }
                if (result.data.success) {
                    setResult(resultEl, result.data.message || '', true);
                    if (result.data.preview) {
                        preview.src = result.data.preview;
                        preview.style.display = 'block';
                    }
                } else {
                    setResult(resultEl, result.data.message || config.strings.failed, false);
                }
            }).catch(function() {
                button.disabled = false;
                setResult(resultEl, config.strings.failed, false);
            });
        });
    }

    return {
        init: init
    };
});
