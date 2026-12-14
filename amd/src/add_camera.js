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
 * Camera and live proctoring helpers for quiz attempts.
 *
 * @module     quizaccess_quizproctoring/add_camera
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
try {
    if (window.self === window.top) {
        window.addEventListener('beforeunload', function(event) {
            if (window.__proctorlinkAllowUnload) {
                return;
            }
            event.stopImmediatePropagation();
            event.returnValue = '';
        });
    } else if (window.name === 'proctorlink-quiz-in-if') {
        document.documentElement.classList.add('proctorlink-quiz-iframe');
        var freezeStyle = document.getElementById('proctorlink-iframe-layout-freeze');
        if (!freezeStyle) {
            freezeStyle = document.createElement('style');
            freezeStyle.id = 'proctorlink-iframe-layout-freeze';
            freezeStyle.textContent =
                'html.proctorlink-quiz-iframe{' +
                'scrollbar-gutter:stable;}' +
                'html.proctorlink-quiz-iframe body{' +
                'scrollbar-gutter:stable;}' +
                'html.proctorlink-quiz-iframe #page.drawers{' +
                'transition:none!important;' +
                'scrollbar-gutter:stable;}' +
                'html.proctorlink-quiz-iframe .que [draggable="true"],' +
                'html.proctorlink-quiz-iframe .que .draghome,' +
                'html.proctorlink-quiz-iframe .que .dropzone,' +
                'html.proctorlink-quiz-iframe .que .droparea,' +
                'html.proctorlink-quiz-iframe .qtype_ordering,' +
                'html.proctorlink-quiz-iframe .qtype_ordering li{' +
                'touch-action:auto;' +
                '-webkit-user-drag:auto;}';
            (document.head || document.documentElement).appendChild(freezeStyle);
        }
        var markIframeBody = function() {
            if (document.body) {
                document.body.classList.add('proctorlink-quiz-iframe');
                var page = document.getElementById('page');
                if (page) {
                    page.style.setProperty('transition', 'none', 'important');
                }
            }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', markIframeBody);
        } else {
            markIframeBody();
        }
        var disableQuizFormLeavePrompt = function() {
            window.onbeforeunload = null;
            if (typeof require === 'undefined') {
                return;
            }
            try {
                require(['core_form/changechecker'], function(FormChangeChecker) {
                    if (FormChangeChecker.disableAllChecks) {
                        FormChangeChecker.disableAllChecks();
                    }
                    if (FormChangeChecker.resetAllFormDirtyStates) {
                        FormChangeChecker.resetAllFormDirtyStates();
                    }
                });
            } catch (ignoreRequire) {
                // Ignore.
            }
        };
        disableQuizFormLeavePrompt();
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', disableQuizFormLeavePrompt);
        }
        window.addEventListener('load', disableQuizFormLeavePrompt);
    }
} catch (e) {
    // Ignore.
}

/**
 * Moodle JS-security Start attempt uses openpopup({windowname: 'quizpopup'}),
 * but core openpopup() reads args.name and defaults to _blank. Reuse one
 * named window so a second Start attempt does not spawn another quiz tab
 * (closing a duplicate tab also drops the teacher's live video).
 */
(function() {
    if (window.__proctorlinkQuizPopupPatched) {
        return;
    }
    window.__proctorlinkQuizPopupPatched = true;

    var quizPopupName = 'quizpopup';
    var launchLockUntil = 0;

    /**
     * @param {string} url
     * @return {boolean}
     */
    function isQuizAttemptPopupUrl(url) {
        if (!url) {
            return false;
        }
        return /\/mod\/quiz\/(?:startattempt|attempt|summary)\.php/i.test(String(url));
    }

    /**
     * @return {boolean}
     */
    function isSecureQuizPopup() {
        try {
            return Boolean(window.opener && !window.opener.closed && window.opener !== window);
        } catch (e) {
            return false;
        }
    }

    /**
     * @return {Window|null}
     */
    function getExistingQuizPopup() {
        try {
            var win = window.__proctorlinkQuizPopupWin;
            if (win && !win.closed && win !== window) {
                return win;
            }
        } catch (e) {
            // Ignore.
        }
        try {
            if (window.opener && !window.opener.closed) {
                var fromOpener = window.opener.__proctorlinkQuizPopupWin;
                if (fromOpener && fromOpener !== window && !fromOpener.closed) {
                    return fromOpener;
                }
            }
        } catch (e2) {
            // Ignore.
        }
        return null;
    }

    /**
     * @param {Window} win
     * @return {void}
     */
    function rememberQuizPopup(win) {
        if (!win || win === window) {
            return;
        }
        try {
            if (win.closed) {
                return;
            }
        } catch (e) {
            return;
        }
        window.__proctorlinkQuizPopupWin = win;
        try {
            if (window.opener && !window.opener.closed) {
                window.opener.__proctorlinkQuizPopupWin = win;
            }
        } catch (e2) {
            // Ignore.
        }
    }

    /**
     * @param {Window} win
     * @return {void}
     */
    function focusQuizPopup(win) {
        if (!win) {
            return;
        }
        try {
            win.focus();
        } catch (e) {
            // Ignore.
        }
    }

    /**
     * @return {void}
     */
    function registerThisAsQuizPopup() {
        if (!isSecureQuizPopup()) {
            return;
        }
        try {
            if (!window.name || window.name === '_blank') {
                window.name = quizPopupName;
            }
        } catch (e) {
            // Ignore.
        }
        try {
            if (window.opener && !window.opener.closed) {
                window.opener.__proctorlinkQuizPopupWin = window;
            }
        } catch (e2) {
            // Ignore.
        }
    }

    var originalOpen = window.open;
    if (typeof originalOpen === 'function') {
        window.open = function(url, name, specs) {
            var urlStr = url ? String(url) : '';
            if (isQuizAttemptPopupUrl(urlStr)) {
                try {
                    if (typeof window.__proctorlinkReleaseCamera === 'function') {
                        window.__proctorlinkReleaseCamera();
                    }
                } catch (releaseErr) {
                    // Ignore.
                }
                var existing = getExistingQuizPopup();
                if (existing) {
                    focusQuizPopup(existing);
                    return existing;
                }
                name = quizPopupName;
            }
            var win = originalOpen.call(this, url, name, specs);
            if (isQuizAttemptPopupUrl(urlStr) && win) {
                rememberQuizPopup(win);
                launchLockUntil = 0;
            }
            return win;
        };
    }

    /**
     * @return {boolean}
     */
    function patchOpenPopup() {
        if (typeof window.openpopup !== 'function' || window.openpopup.__proctorlinkPatched) {
            return typeof window.openpopup === 'function' && window.openpopup.__proctorlinkPatched;
        }
        var originalPopup = window.openpopup;
        var wrappedPopup = function(event, args) {
            var popupUrl = args && args.url ? String(args.url) : '';
            if (isQuizAttemptPopupUrl(popupUrl)) {
                var existingPopup = getExistingQuizPopup();
                if (existingPopup) {
                    if (event) {
                        if (event.preventDefault) {
                            event.preventDefault();
                        }
                        if (event.halt) {
                            event.halt();
                        }
                    }
                    focusQuizPopup(existingPopup);
                    return false;
                }
                if (args) {
                    args.name = quizPopupName;
                    args.windowname = quizPopupName;
                }
            }
            return originalPopup.call(this, event, args);
        };
        wrappedPopup.__proctorlinkPatched = true;
        window.openpopup = wrappedPopup;
        return true;
    }

    if (!patchOpenPopup()) {
        document.addEventListener('DOMContentLoaded', patchOpenPopup);
        var tries = 0;
        var timer = window.setInterval(function() {
            tries += 1;
            if (patchOpenPopup() || tries > 40) {
                window.clearInterval(timer);
            }
        }, 50);
    }

    document.addEventListener('click', function(e) {
        var target = e.target;
        if (!target || !target.closest) {
            return;
        }
        var startInPopup = target.closest('#id_submitbutton');
        var attemptQuizBtn = target.closest('.quizstartbuttondiv [type=submit]');
        if (!startInPopup && !attemptQuizBtn) {
            return;
        }
        if (attemptQuizBtn && !startInPopup) {
            var existingFromView = getExistingQuizPopup();
            if (existingFromView) {
                e.preventDefault();
                e.stopImmediatePropagation();
                focusQuizPopup(existingFromView);
            }
            return;
        }
        var form = startInPopup.form || startInPopup.closest('form');
        var action = '';
        if (form) {
            action = form.getAttribute('action') || form.action || '';
        }
        if (!isQuizAttemptPopupUrl(action)) {
            return;
        }
        if (isSecureQuizPopup()) {
            e.stopImmediatePropagation();
            return;
        }
        var existingSubmit = getExistingQuizPopup();
        if (existingSubmit || Date.now() < launchLockUntil) {
            e.preventDefault();
            e.stopImmediatePropagation();
            focusQuizPopup(existingSubmit);
            return;
        }
        launchLockUntil = Date.now() + 2500;
    }, true);

    registerThisAsQuizPopup();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', registerThisAsQuizPopup);
    }
    window.addEventListener('load', registerThisAsQuizPopup);
})();

(function() {
    var left = null;
    var top = null;
    try {
        var saved = localStorage.getItem('videoPosition');
        if (saved) {
            var parsed = JSON.parse(saved);
            left = parsed.left;
            top = parsed.top;
        }
    } catch (e) {
        // Ignore.
    }
    if ((left === null || top === null) && typeof document !== 'undefined') {
        var match = document.cookie.match(/(?:^|; )quizproctoring_videopos=([^;]*)/);
        if (match) {
            var parts = decodeURIComponent(match[1]).split(',');
            left = parseInt(parts[0], 10);
            top = parseInt(parts[1], 10);
        }
    }
    if (left === null || top === null || isNaN(left) || isNaN(top)) {
        return;
    }
    var styleEl = document.getElementById('quizproctoring-video-pos-style');
    if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = 'quizproctoring-video-pos-style';
        (document.head || document.documentElement).appendChild(styleEl);
    }
    styleEl.textContent = '#page-mod-quiz-attempt .proctorlink-video-wrap,' +
        '#page-mod-quiz-attempt video.quizaccess_quizproctoring-video,' +
        '#page-mod-quiz-attempt .quizaccess_quizproctoring-video,' +
        'body.proctorlink-attempt-shell .proctorlink-video-wrap,' +
        'body.proctorlink-attempt-shell video.quizaccess_quizproctoring-video,' +
        'body.proctorlink-attempt-shell .quizaccess_quizproctoring-video{' +
        'position:fixed !important;' +
        'left:' + left + 'px !important;' +
        'top:' + top + 'px !important;' +
        'bottom:auto !important;' +
        'right:auto !important;}';
})();

(function() {
    var IFRAME_ID = 'proctorlink-quiz-in-if';
    var OVERLAY_ID = 'proctorlink-quiz-loading';

    /**
     * Restore Moodle page chrome hidden by the attempt shell.
     *
     * @return {void}
     */
    function restoreProctorlinkPageChrome() {
        document.querySelectorAll('[data-proctorlink-hidden]').forEach(function(el) {
            el.style.display = '';
            delete el.dataset.proctorlinkHidden;
        });
        document.body.classList.remove('proctorlink-attempt-shell');
        document.body.classList.remove('proctorlink-shell-preparing');
        document.body.classList.remove('proctorlink-on-summary');
        document.body.classList.remove('proctorlink-on-view');
    }

    /**
     * Clear stale shell spinner left by bfcache / SEB exit.
     *
     * @return {void}
     */
    function clearProctorlinkStaleUi() {
        var overlay = document.getElementById(OVERLAY_ID);
        var iframe = document.getElementById(IFRAME_ID);
        if (overlay) {
            overlay.classList.remove('is-visible');
        }
        if (!iframe && document.body.classList.contains('proctorlink-attempt-shell')) {
            restoreProctorlinkPageChrome();
            if (overlay && overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
        }
    }

    /**
     * Drop a screen-share gate that came back with a bfcache restore.
     *
     * Pressing Back out of a running attempt restores the previous page with its
     * DOM intact, gate modal and all, so the share prompt reappears over the
     * Start Attempt page attached to a stream that died with the navigation.
     * Scripts do not re-run on a bfcache restore, so nothing else would ever
     * take it down. Guarded on the gate class being present, so a restored page
     * that was not gating is left alone.
     *
     * @return {void}
     */
    function clearProctorlinkStaleScreenShareGate() {
        document.body.classList.remove('proctorlink-screenshare-gating');
        var container = document.querySelector('.student-iframe-container');
        if (!container || !container.classList.contains('proctorlink-screenshare-gate')) {
            return;
        }
        container.classList.remove('proctorlink-screenshare-gate');
        container.style.removeProperty('pointer-events');
        container.style.setProperty('display', 'none', 'important');
    }

    window.addEventListener('pageshow', function(event) {
        if (event && event.persisted) {
            clearProctorlinkStaleUi();
            clearProctorlinkStaleScreenShareGate();
        }
    });
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', clearProctorlinkStaleUi);
    } else {
        clearProctorlinkStaleUi();
    }
})();

/**
 * Which alert types count towards the warning threshold, from the quiz settings.
 *
 * File scope rather than module scope because the warning helpers below the
 * module read it too. Both true until init() says otherwise, which is how a
 * quiz saved before the setting existed behaves.
 */
var proctorlinkWarningCounts = {tabswitch: true, facetrack: true};

define([
    'jquery',
    'core/str',
    'quizaccess_quizproctoring/modal',
    'quizaccess_quizproctoring/eye_tracking',
    'quizaccess_quizproctoring/setup_checks',
    'quizaccess_quizproctoring/service'
],
function($, str, ModalFactory, EyeTracking, SetupChecks, Service) {
    var ModalEvents = ModalFactory.events;

    // jQuery serialises object data before prefilters run, so append the key
    // to that query string. Write endpoints reject a request without it.
    $.ajaxPrefilter(function(options) {
        if (!options.url || options.url.indexOf('/mod/quiz/accessrule/quizproctoring/') === -1) {
            return;
        }
        var key = 'sesskey=' + encodeURIComponent(M.cfg.sesskey);
        if (typeof options.data === 'string') {
            if (options.data.indexOf('sesskey=') === -1) {
                options.data += (options.data.length ? '&' : '') + key;
            }
        } else if (options.data && typeof options.data === 'object') {
            if (!options.data.sesskey) {
                options.data.sesskey = M.cfg.sesskey;
            }
        } else if (!options.data) {
            options.data = key;
        }
    });
    applyStoredVideoPositionStyle();

    $('.quizstartbuttondiv [type=submit]').prop("disabled", true);
    var Camera = function(cmid, mainimage = false, attemptid = null, quizid) {
        var docElement = $(document);
        this.video = document.getElementById(this.videoid);
        this.canvas = document.getElementById(this.canvasid);
        this.cmid = cmid;
        this.quizid = quizid;
        this.mainimage = mainimage;
        this.attemptid = attemptid;
        if (mainimage) {
            hideStartAttemptUntilReady();
        } else {
            $("#id_submitbutton").prop("disabled", true);
        }
        docElement.off('popup.quizproctoring').on('popup.quizproctoring', this.showpopup.bind(this));
    };

    $('#id_consentcheckbox').on('change', function() {
        // There is no identity photo to wait for without the webcam. Set here
        // rather than once, because cancelling the dialogue resets it to 0.
        if (screenShareOnly) {
            $('#userimageset').val(1);
        }
        if (!$(this).is(':checked')) {
            $("#id_submitbutton").prop("disabled", true).removeClass('qp-setup-ready');
        } else if ($(this).is(':checked') && $('#userimageset').val() == 0) {
            $("#id_submitbutton").prop("disabled", true).removeClass('qp-setup-ready');
        } else if ($(this).is(':checked') && $('#userimageset').val() == 1) {
            enableStartAttemptIfReady();
        }
    });

    /** @type Tag element contain video. */
    Camera.prototype.video = false;
    /** @type String video elemend id. */
    Camera.prototype.videoid = 'video';
    /** @type Tag element contain canvas. */
    Camera.prototype.canvas = false;
    /** @type String video elemend id. */
    Camera.prototype.canvasid = 'canvas';
    /** @type int width of canvas object. */
    Camera.prototype.width = 320;
    /** @type int width of canvas object. */
    Camera.prototype.height = 240;
    /** @type String element contain takepicture button. */
    Camera.prototype.takepictureid = 'takepicture';
    /** @type String element contain retake button. */
    Camera.prototype.retakeid = 'retake';
    /** @type int course module id. */
    Camera.prototype.cmid = false;
    /** @type bool whether a main image or compare against an image. */
    Camera.prototype.mainimage = false;
     /** @type int attempt id. */
    Camera.prototype.attemptid = false;
     /** @type int quiz id. */
    Camera.prototype.quizid = false;

    Camera.prototype.startcamera = function(existingStream) {
        if (quizTerminationInProgress) {
            return Promise.resolve(null);
        }
        this.video = document.getElementById(this.videoid);
        this.canvas = document.getElementById(this.canvasid);
        const takePictureButton = $('#' + this.takepictureid);
        takePictureButton.prop('disabled', true);
        const cameraInstance = this;
        // Ask for the mic during identity capture too so iOS/Android can grant it
        // on the Start tap; the attempt page cannot show that prompt later.
        const wantAudio = ASK_AUDIO;
        // Identity setup checks need a live mic; keep audio on the stream when possible.
        const requireAudio = wantAudio && USE_AUDIO && !cameraInstance.mainimage;
        // Never treat camera+mic as an all-or-nothing open for identity setup.
        // A missing mic must not stop the camera — setup checks gate the mic alone.
        const strictAudio = false;
        beginMediaAcquire(cameraInstance.cmid, cameraInstance.attemptid, cameraInstance.mainimage, requireAudio);
        const mediaPromise = existingStream ?
            ensureStreamIsFrontCamera(existingStream, wantAudio) :
            preparePopupCameraAccess().then(function() {
                return requestPreferredUserMediaWithRetry(wantAudio, strictAudio);
            });
        return mediaPromise
            .then(function(stream) {
                endMediaAcquire();
                if (cameraInstance.preflightCancelled) {
                    try {
                        stream.getTracks().forEach(function(track) {
                            track.stop();
                        });
                    } catch (e) {
                        // Ignore.
                    }
                    return null;
                }
                const videoElement = document.getElementById(cameraInstance.videoid) ||
                    document.getElementById('video');
                cameraInstance.video = videoElement;
                cameraInstance.canvas = document.getElementById(cameraInstance.canvasid) ||
                    document.getElementById('canvas');
                if (videoElement) {
                    attachStreamToVideoElement(videoElement, stream);
                    localMediaStream = stream;
                    startFrontCameraGuard();
                    if (mediaStreamHasLiveAudio(stream)) {
                        mobileAudioPermissionSettled = true;
                        clearMediaDisabledAlertState();
                    } else if (wantAudio) {
                        markMicrophoneSettleGrace(getMicrophoneSettleGraceMs());
                        enableAudioTracks(stream);
                    }
                    if (videoElement.classList &&
                            videoElement.classList.contains('quizaccess_quizproctoring-video') &&
                            !isPreflightCaptureVideo(videoElement)) {
                        applyAttemptVideoVisibility(
                            videoElement,
                            attemptMediaResume ? attemptMediaResume.enableStudentVideo : 1
                        );
                    } else {
                        $(videoElement).show();
                    }

                    videoElement.addEventListener('contextmenu', function(e) {
                        e.preventDefault();
                    });

                    if (cameraInstance.mainimage) {
                        bindPreflightCameraLostHandlers(cameraInstance, stream, takePictureButton);
                    } else {
                        bindAttemptCameraLostHandlers(cameraInstance, stream, takePictureButton);
                    }

                    // Mic settle flag when live proctoring or audio recording requires it.
                    if (ASK_AUDIO) {
                        const audioTrack = stream.getAudioTracks()[0];
                        if (audioTrack) {
                            mobileAudioPermissionSettled = true;
                        }
                    }
                    if (cameraInstance.attemptid &&
                            videoElement.classList.contains('quizaccess_quizproctoring-video') &&
                            !isPreflightCaptureVideo(videoElement)) {
                        bindVideoDrag(videoElement);
                    }
                    if (cameraInstance.mainimage) {
                        takePictureButton.hide().prop('disabled', true);
                        $('#' + cameraInstance.retakeid).hide();
                        startIdentitySetupChecks(cameraInstance, videoElement, stream);
                    } else {
                        takePictureButton.prop('disabled', false);
                    }
                } else {
                    localMediaStream = stream;
                    var attachTries = 0;
                    var attachTick = function() {
                        var el = document.getElementById(cameraInstance.videoid) ||
                            document.getElementById('video');
                        if (el) {
                            cameraInstance.video = el;
                            cameraInstance.canvas = document.getElementById(cameraInstance.canvasid) ||
                                document.getElementById('canvas');
                            attachStreamToVideoElement(el, stream);
                            $(el).show();
                            if (cameraInstance.mainimage) {
                                bindPreflightCameraLostHandlers(cameraInstance, stream, takePictureButton);
                                takePictureButton.hide().prop('disabled', true);
                                $('#' + cameraInstance.retakeid).hide();
                                startIdentitySetupChecks(cameraInstance, el, stream);
                            } else {
                                bindAttemptCameraLostHandlers(cameraInstance, stream, takePictureButton);
                                takePictureButton.prop('disabled', false);
                            }
                            return;
                        }
                        attachTries += 1;
                        if (attachTries < 30) {
                            window.setTimeout(attachTick, 100);
                        } else {
                            try {
                                stream.getTracks().forEach(function(track) {
                                    track.stop();
                                });
                            } catch (e) {
                                // Ignore.
                            }
                            takePictureButton.prop('disabled', true);
                            if (cameraInstance.mainimage) {
                                handlePreflightCameraLost(cameraInstance);
                            }
                        }
                    };
                    attachTick();
                }
                return videoElement;
            })
            .catch(function() {
                endMediaAcquire();
                takePictureButton.prop('disabled', true);
                if (cameraInstance.mainimage) {
                    // Mic failures must not look like a camera failure. Only show
                    // the camera-required overlay when video is actually missing.
                    if (!mediaStreamHasLiveVideo(localMediaStream)) {
                        handlePreflightCameraLost(cameraInstance);
                    }
                    return;
                }
                if (!shouldDeferMediaDisabledAlert()) {
                    reportMissingMediaIfNeeded(
                        cameraInstance.cmid,
                        cameraInstance.attemptid,
                        cameraInstance.mainimage
                    );
                }
            });
    };

    /**
     * Keep Start attempt hidden until a single-face identity photo is stored.
     *
     * @return {void}
     */
    function hideStartAttemptUntilReady() {
        $('#userimageset').val(0);
        $('#id_submitbutton')
            .prop('disabled', true)
            .removeClass('qp-setup-ready')
            .addClass('qp-setup-start-hidden')
            .hide();
    }

    /** @type {number|null} */
    var preflightMediaWatchId = null;
    /** @type {boolean} */
    var preflightCameraLostWarned = false;
    /** @type {Promise|null} */
    var preflightVideoRestorePromise = null;
    /** @type {boolean} */
    var preflightVideoRestoreFailed = false;
    /** @type {number} */
    var preflightVideoRestoreAt = 0;

    /**
     * Stop polling for a lost camera during identity preflight.
     *
     * @return {void}
     */
    function stopPreflightMediaWatch() {
        if (preflightMediaWatchId) {
            window.clearInterval(preflightMediaWatchId);
            preflightMediaWatchId = null;
        }
        preflightCameraLostWarned = false;
    }

    /**
     * True when identity capture already froze a still the student can keep.
     *
     * @param {Camera} cameraInstance
     * @return {boolean}
     */
    function preflightHasAcceptedStill(cameraInstance) {
        var imageset = $('#userimageset').val();
        if (imageset !== '1' && imageset !== 1) {
            return false;
        }
        var canvas = document.getElementById(cameraInstance && cameraInstance.canvasid ?
            cameraInstance.canvasid : 'canvas');
        if (!canvas) {
            return false;
        }
        return !canvas.classList.contains('hidden') && $(canvas).is(':visible');
    }

    /**
     * Show "Camera is required" over the identity video preview (no popup).
     *
     * @return {void}
     */
    function showPreflightCameraRequiredOverlay() {
        var overlay = document.getElementById('qp-preflight-camera-required');
        if (overlay) {
            overlay.style.display = 'flex';
        }
        $('#qp-setup-checks').addClass('qp-setup-checks-visible').show();
    }

    /**
     * Hide the identity video camera-required overlay.
     *
     * @return {void}
     */
    function hidePreflightCameraRequiredOverlay() {
        var overlay = document.getElementById('qp-preflight-camera-required');
        if (overlay) {
            overlay.style.display = 'none';
        }
    }

    /**
     * Some browsers end the camera when the student turns only the microphone off.
     * Open the camera again without the microphone so the checklist can report the mic.
     *
     * @param {Camera} cameraInstance
     * @return {void}
     */
    function restorePreflightCameraAfterMicLoss(cameraInstance) {
        if (!cameraInstance || !cameraInstance.mainimage || cameraInstance.preflightCancelled) {
            return;
        }
        if (mediaStreamHasLiveVideo(localMediaStream)) {
            hidePreflightCameraRequiredOverlay();
            preflightCameraLostWarned = false;
            preflightVideoRestoreFailed = false;
            return;
        }
        if (preflightVideoRestorePromise || preflightVideoRestoreFailed) {
            return;
        }
        if (Date.now() - preflightVideoRestoreAt < 4000) {
            return;
        }
        var previous = localMediaStream;
        preflightVideoRestoreAt = Date.now();
        if (previous) {
            stopMediaStream(previous);
            if (localMediaStream === previous) {
                localMediaStream = null;
            }
        }
        preflightVideoRestorePromise = waitMs(350).then(function() {
            return requestPreferredUserMedia(false, false);
        }).then(function(stream) {
            preflightVideoRestorePromise = null;
            if (cameraInstance.preflightCancelled || !stream || !mediaStreamHasLiveVideo(stream)) {
                if (stream) {
                    stopMediaStream(stream);
                }
                preflightVideoRestoreFailed = true;
                handlePreflightCameraLost(cameraInstance);
                return null;
            }
            if (previous && previous !== stream) {
                stopMediaStream(previous);
            }
            localMediaStream = stream;
            preflightVideoRestoreFailed = false;
            var videoEl = document.getElementById(cameraInstance.videoid) || document.getElementById('video');
            if (videoEl) {
                cameraInstance.video = videoEl;
                attachStreamToVideoElement(videoEl, stream);
                bindPreflightCameraLostHandlers(cameraInstance, stream, $('#' + cameraInstance.takepictureid));
                startIdentitySetupChecks(cameraInstance, videoEl, stream);
            }
            hidePreflightCameraRequiredOverlay();
            preflightCameraLostWarned = false;
            return stream;
        }).catch(function() {
            preflightVideoRestorePromise = null;
            preflightVideoRestoreFailed = true;
            handlePreflightCameraLost(cameraInstance);
            return null;
        });
    }

    /**
     * Microphone loss must not be reported as a missing camera.
     *
     * @param {Camera} cameraInstance
     * @return {void}
     */
    function handlePreflightVideoGone(cameraInstance) {
        if (ASK_AUDIO && !mediaStreamHasLiveAudio(localMediaStream)) {
            restorePreflightCameraAfterMicLoss(cameraInstance);
            return;
        }
        handlePreflightCameraLost(cameraInstance);
    }

    /**
     * Camera dropped during identity preflight: show in-place message, keep checks live.
     * Microphone status stays in the setup checklist (no realtime popup).
     *
     * @param {Camera} cameraInstance
     * @return {void}
     */
    function handlePreflightCameraLost(cameraInstance) {
        if (!cameraInstance || !cameraInstance.mainimage || cameraInstance.preflightCancelled) {
            return;
        }
        if (preflightHasAcceptedStill(cameraInstance)) {
            return;
        }
        hideStartAttemptUntilReady();
        $('#fitem_id_user_retake, #retake').hide();
        $('#' + (cameraInstance.takepictureid || 'takepicture')).prop('disabled', true);
        showPreflightCameraRequiredOverlay();
        preflightCameraLostWarned = true;
        clearMediaDisabledAlertState();
    }

    /**
     * Watch for OS/browser camera stop while the identity dialogue is open.
     *
     * @param {Camera} cameraInstance
     * @return {void}
     */
    function startPreflightMediaWatch(cameraInstance) {
        stopPreflightMediaWatch();
        if (!cameraInstance || !cameraInstance.mainimage) {
            return;
        }
        preflightMediaWatchId = window.setInterval(function() {
            if (!cameraInstance || cameraInstance.preflightCancelled) {
                stopPreflightMediaWatch();
                return;
            }
            if (preflightHasAcceptedStill(cameraInstance)) {
                hidePreflightCameraRequiredOverlay();
                return;
            }
            if (mediaAcquireInProgress) {
                return;
            }
            if (mediaStreamHasLiveVideo(localMediaStream)) {
                preflightVideoRestoreFailed = false;
                if (preflightCameraLostWarned) {
                    preflightCameraLostWarned = false;
                    hidePreflightCameraRequiredOverlay();
                    var videoEl = document.getElementById(cameraInstance.videoid) ||
                        document.getElementById('video');
                    if (videoEl && localMediaStream) {
                        startIdentitySetupChecks(cameraInstance, videoEl, localMediaStream);
                    }
                }
                return;
            }
            handlePreflightVideoGone(cameraInstance);
        }, 1000);
    }

    /**
     * Bind video-track loss handlers for the identity preflight stream.
     *
     * @param {Camera} cameraInstance
     * @param {MediaStream} stream
     * @param {jQuery} takePictureButton
     * @return {void}
     */
    function bindPreflightCameraLostHandlers(cameraInstance, stream, takePictureButton) {
        if (!cameraInstance || !cameraInstance.mainimage || !stream ||
                typeof stream.getVideoTracks !== 'function') {
            return;
        }
        var videoTrack = stream.getVideoTracks()[0];
        if (!videoTrack) {
            return;
        }
        var notify = function() {
            if (quizTerminationInProgress || shouldSuppressMediaAlerts()) {
                return;
            }
            if (takePictureButton && takePictureButton.prop) {
                takePictureButton.prop('disabled', true);
            }
            handlePreflightVideoGone(cameraInstance);
        };
        videoTrack.onended = notify;
        // Some browsers mute the track when the OS camera is toggled off.
        videoTrack.onmute = function() {
            window.setTimeout(function() {
                if (!mediaStreamHasLiveVideo(localMediaStream) ||
                        (videoTrack.readyState !== 'live') || videoTrack.muted) {
                    notify();
                }
            }, 400);
        };
        startPreflightMediaWatch(cameraInstance);
    }

    /**
     * Show Start attempt after a successful single-face identity capture.
     *
     * @return {void}
     */
    function enableStartAttemptIfReady() {
        $('#userimageset').val(1);
        if ($('#id_consentcheckbox').length && !$('#id_consentcheckbox').is(':checked')) {
            $('#id_submitbutton')
                .prop('disabled', true)
                .removeClass('qp-setup-ready')
                .removeClass('qp-setup-start-hidden')
                .show();
            return;
        }
        if (screenShareRequired && !screenShareGranted) {
            $('#id_submitbutton')
                .prop('disabled', true)
                .removeClass('qp-setup-ready')
                .removeClass('qp-setup-start-hidden')
                .show();
            return;
        }
        $('#id_submitbutton')
            .prop('disabled', false)
            .removeClass('qp-setup-start-hidden')
            .addClass('qp-setup-ready')
            .show();
    }

    /**
     * Start identity setup checks. The student clicks Take picture; nothing is stored
     * until that click, and only after the visible checks are green.
     *
     * @param {Camera} cameraInstance
     * @param {HTMLVideoElement} videoElement
     * @param {MediaStream} stream
     * @return {void}
     */
    function startIdentitySetupChecks(cameraInstance, videoElement, stream) {
        if (!cameraInstance || !cameraInstance.mainimage || !videoElement) {
            return;
        }
        hideStartAttemptUntilReady();
        $('#fitem_id_user_retake, #retake').hide();
        $('#fitem_id_user_takepicture, #' + (cameraInstance.takepictureid || 'takepicture'))
            .show()
            .prop('disabled', true);
        if (mediaStreamHasLiveVideo(stream || localMediaStream)) {
            hidePreflightCameraRequiredOverlay();
            preflightCameraLostWarned = false;
        } else {
            showPreflightCameraRequiredOverlay();
        }
        // Face Detection stays in the checklist for every mode. Verify live
        // still sends the picture to the validate API after the student clicks.
        SetupChecks.start({
            video: videoElement,
            stream: stream,
            // Mic check is mandatory for live proctoring or audio recording only.
            requireMic: ASK_AUDIO,
            requireFace: true,
        });
    }

    /**
     * Show the captured identity still and stop the live preview.
     *
     * @param {Camera} cameraInstance
     * @return {void}
     */
    function showPreflightFrozenStill(cameraInstance) {
        var videoEl = document.getElementById(cameraInstance.videoid);
        if (videoEl && typeof videoEl.pause === 'function') {
            try {
                videoEl.pause();
            } catch (e) {
                // Ignore.
            }
        }
        // Hide live video; frozen still fills the 320×240 frame.
        $('#' + cameraInstance.videoid).hide();
        $('#' + cameraInstance.canvasid).removeClass('hidden').css({
            display: 'block',
            width: '100%',
            height: '100%'
        }).show();
    }

    /**
     * Store the identity picture the student just clicked for.
     *
     * @return {void}
     */
    Camera.prototype.takepicture = function() {
        const cameraInstance = this;
        this.video = document.getElementById(this.videoid) || this.video;
        this.canvas = document.getElementById(this.canvasid) || this.canvas;
        const video = this.video;
        const canvas = this.canvas;
        if (!video || !canvas) {
            return;
        }

        // 320×240 center-crop so the stored identity matches the preview frame.
        const outputWidth = 320;
        const outputHeight = 240;
        const targetRatio = outputWidth / outputHeight;

        const vw = video.videoWidth || video.clientWidth;
        const vh = video.videoHeight || video.clientHeight;
        const videoRatio = vw / vh;

        let sx = 0;
        let sy = 0;
        let sw = vw;
        let sh = vh;

        if (videoRatio > targetRatio) {
            sh = vh;
            sw = vh * targetRatio;
            sx = (vw - sw) / 2;
        } else {
            sw = vw;
            sh = vw / targetRatio;
            sy = (vh - sh) / 2;
        }

        canvas.width = outputWidth;
        canvas.height = outputHeight;

        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, sx, sy, sw, sh, 0, 0, outputWidth, outputHeight);

        // JPEG for Moodle store and for the S3 identity/reference upload.
        const data = this.mainimage
            ? canvas.toDataURL('image/jpeg', 0.92)
            : canvas.toDataURL('image/png');

        // Lock the checks and the still at this frame. Movement while the
        // picture uploads must not clear a check that was already green.
        $("#id_submitbutton").prop("disabled", true).removeClass('qp-setup-ready');
        if (typeof SetupChecks.beginCapture === 'function') {
            SetupChecks.beginCapture();
        }
        showPreflightFrozenStill(cameraInstance);
        $('#' + this.takepictureid).prop('disabled', true);

        let requestData = {
            imgBase64: data,
            cmid: this.cmid,
            attemptid: this.attemptid ? this.attemptid : 0,
            mainimage: this.mainimage
        };

        const showAcceptedStill = () => {
            showPreflightFrozenStill(cameraInstance);
            $('#' + cameraInstance.takepictureid).hide();
            $('#fitem_id_user_takepicture').hide();
            hidePreflightCameraRequiredOverlay();
            $('#qp-setup-checks').addClass('qp-setup-checks-visible').show();
            $('#fitem_id_user_retake').show();
            $('#' + cameraInstance.retakeid).show().prop('disabled', false);
        };

        const sendCapture = function() {
            Service.call('store_image', requestData).then(function(response) {
                $('#' + cameraInstance.takepictureid).prop('disabled', false);
                if (response && response.errorcode) {
                    $('#userimageset').val(0);
                    showPluginErrorPopup(response);
                    revertPreflightCapture(cameraInstance);
                } else if (response && (response.status === true || response.status === 'true')) {
                    showAcceptedStill();
                    if (cameraInstance.mainimage) {
                        // Hold until Start attempt → create-session issues the
                        // ingest ticket; then flush as S3 kind=identity reference.
                        holdIdentityFrameForUpload(data, cameraInstance.cmid);
                        flushHeldIdentityReference();
                        stopPreflightMediaWatch();
                    }
                    enableStartAttemptIfReady();
                    if (cameraInstance.mainimage) {
                        SetupChecks.stop();
                    }
                } else if (requestData.mainimage) {
                    const unavailablemsg = (response && response.message) ? response.message :
                        M.util.get_string('verificationunavailable', 'quizaccess_quizproctoring');
                    $(document).trigger('popup', unavailablemsg);
                    revertPreflightCapture(cameraInstance);
                } else {
                    showAcceptedStill();
                }
                return null;
            }).catch(function() {
                $('#' + cameraInstance.takepictureid).prop('disabled', false);
                if (requestData.mainimage) {
                    $(document).trigger('popup',
                        M.util.get_string('verificationunavailable', 'quizaccess_quizproctoring'));
                    revertPreflightCapture(cameraInstance);
                }
            });
        };

        if (this.mainimage) {
            detectDeviceInfoDetailed().then(function(info) {
                requestData.deviceinfo = info;
                sendCapture();
            });
        } else {
            sendCapture();
        }
    };

    /**
     * Ask the phone OS to keep the screen (and camera) awake during the attempt.
     *
     * @return {void}
     */
    function requestAttemptWakeLock() {
        if (typeof ismobiledevice !== 'function' || !ismobiledevice()) {
            return;
        }
        if (!navigator.wakeLock || typeof navigator.wakeLock.request !== 'function') {
            return;
        }
        if (attemptWakeLock || quizTerminationInProgress || document.visibilityState !== 'visible') {
            return;
        }
        navigator.wakeLock.request('screen').then(function(lock) {
            attemptWakeLock = lock;
            if (lock && typeof lock.addEventListener === 'function') {
                lock.addEventListener('release', function() {
                    attemptWakeLock = null;
                });
            }
        }).catch(function() {
            attemptWakeLock = null;
        });
    }

    /**
     * @return {void}
     */
    function releaseAttemptWakeLock() {
        if (!attemptWakeLock) {
            return;
        }
        try {
            attemptWakeLock.release();
        } catch (e) {
            // Ignore.
        }
        attemptWakeLock = null;
    }

    /**
     * Phone tracks often stay "live" but muted in the background. Capture can
     * still read the last decoded frame when the video element has dimensions.
     *
     * @param {MediaStream|null} stream
     * @return {boolean}
     */
    function mediaStreamHasCaptureableVideo(stream) {
        return !!(stream && typeof stream.getVideoTracks === 'function' &&
            stream.getVideoTracks().some(function(track) {
                return track && track.readyState === 'live' && track.enabled !== false;
            }));
    }

    /**
     * Nudge muted/frozen phone camera tracks so interval snaps can continue.
     *
     * @return {void}
     */
    function revivePhoneMediaForCapture() {
        if (typeof ismobiledevice !== 'function' || !ismobiledevice() || !localMediaStream) {
            return;
        }
        try {
            unstickIosMediaStream(localMediaStream);
        } catch (e) {
            // Ignore.
        }
        try {
            if (localMediaStream.getTracks) {
                localMediaStream.getTracks().forEach(function(track) {
                    if (!track || track.readyState !== 'live') {
                        return;
                    }
                    try {
                        track.enabled = true;
                    } catch (err) {
                        // Ignore.
                    }
                });
            }
        } catch (e2) {
            // Ignore.
        }
        ensureAttemptVideoPlaying();
    }

    /**
     * Only for live (teacher-room) phones where the parent page has no local
     * camera. Must not block Monitor / Verify later local interval snaps —
     * those set liveProctoringParentActive too, which previously skipped every
     * Android tick when the track was briefly muted.
     *
     * @param {Camera} camera
     * @return {boolean}
     */
    function skipPhoneLiveProctorImage(camera) {
        var liveMode = attemptMediaResume && attemptMediaResume.mode === 'live';
        if (!(liveMode && liveProctoringParentActive && typeof ismobiledevice === 'function' &&
                ismobiledevice() && document.body.classList.contains('quizproctoring-phone'))) {
            return false;
        }
        revivePhoneMediaForCapture();
        if (mediaStreamHasLiveVideo(localMediaStream) ||
                mediaStreamHasCaptureableVideo(localMediaStream)) {
            return false;
        }
        if (mediaAcquireInProgress || mobileAudioAcquireInFlight ||
                Date.now() < microphoneSettleGraceUntil) {
            return true;
        }
        if (!USE_AUDIO || mobileAudioPermissionSettled) {
            reportMissingMediaIfNeeded(camera.cmid, camera.attemptid, camera.mainimage, {
                assumeVideo: true
            });
        }
        return true;
    }

    /**
     * Draw a video element or ImageBitmap onto the proctor canvas.
     *
     * @param {HTMLCanvasElement} canvas
     * @param {CanvasImageSource} source
     * @param {number} srcW
     * @param {number} srcH
     * @return {string}
     */
    function drawProctorFrameToDataUrl(canvas, source, srcW, srcH) {
        if (!canvas || !source || !srcW || !srcH) {
            return '';
        }
        const outputWidth = 280;
        const outputHeight = 240;
        const targetRatio = outputWidth / outputHeight;
        const videoRatio = srcW / srcH;
        let sx = 0;
        let sy = 0;
        let sw = srcW;
        let sh = srcH;
        if (videoRatio > targetRatio) {
            sh = srcH;
            sw = srcH * targetRatio;
            sx = (srcW - sw) / 2;
        } else {
            sw = srcW;
            sh = srcW / targetRatio;
            sy = (srcH - sh) / 2;
        }
        canvas.width = outputWidth;
        canvas.height = outputHeight;
        try {
            const ctx = canvas.getContext('2d');
            ctx.drawImage(source, sx, sy, sw, sh, 0, 0, outputWidth, outputHeight);
            return canvas.toDataURL('image/png');
        } catch (e) {
            return '';
        }
    }

    /**
     * @param {Camera} camera
     * @return {string}
     */
    function cropVideoFrameToDataUrl(camera) {
        const video = document.getElementById(camera.videoid) ||
            (typeof getAttemptVideoElement === 'function' ? getAttemptVideoElement() : null) ||
            camera.video;
        const canvas = document.getElementById(camera.canvasid) || camera.canvas;
        camera.video = video;
        camera.canvas = canvas;
        if (!video || !canvas) {
            return '';
        }
        const vw = video.videoWidth || video.clientWidth;
        const vh = video.videoHeight || video.clientHeight;
        if (!vw || !vh) {
            return '';
        }
        return drawProctorFrameToDataUrl(canvas, video, vw, vh);
    }

    /**
     * Android Chrome often leaves videoWidth at 0 while the track is still live.
     * ImageCapture.grabFrame reads the track directly and does not need a painted
     * <video> element.
     *
     * @param {Camera} camera
     * @param {function(string):void} done
     * @return {void}
     */
    function captureProctorFrameDataUrl(camera, done) {
        var dataUrl = cropVideoFrameToDataUrl(camera);
        if (dataUrl) {
            done(dataUrl);
            return;
        }
        if (!localMediaStream || typeof ImageCapture === 'undefined') {
            done('');
            return;
        }
        var track = null;
        try {
            track = localMediaStream.getVideoTracks().find(function(t) {
                return t && t.readyState === 'live' && t.enabled !== false;
            }) || null;
        } catch (e) {
            track = null;
        }
        if (!track) {
            done('');
            return;
        }
        var canvas = document.getElementById(camera.canvasid) || camera.canvas;
        if (!canvas) {
            done('');
            return;
        }
        try {
            var imageCapture = new ImageCapture(track);
            imageCapture.grabFrame().then(function(bitmap) {
                var url = drawProctorFrameToDataUrl(
                    canvas, bitmap, bitmap.width, bitmap.height
                );
                try {
                    if (bitmap && typeof bitmap.close === 'function') {
                        bitmap.close();
                    }
                } catch (closeErr) {
                    // Ignore.
                }
                done(url || '');
            }).catch(function() {
                done('');
            });
        } catch (err) {
            done('');
        }
    }

    /**
     * @param {Object} requestData
     * @return {void}
     */
    function postProctoringImageRequest(requestData) {
        proctorCaptureInFlight = true;
        Service.call('store_image', requestData).then(function(response) {
            noteWebcamIntervalResponse(response, requestData.attemptid);
            response = parseProctoringAjaxResponse(response);
            if (response && response.errorcode) {
                handleRealtimeWarningResponse(response, response.error || '', requestData.cmid, requestData.attemptid);
            } else if (response && response.redirect && response.url) {
                redirectAfterProctorAutoSubmit(
                    response.url, response.msg, requestData.attemptid
                );
            }
            return null;
        }).catch(function(xhr) {
            var payload = parseProctoringAjaxResponse(xhr && (xhr.responseJSON || xhr));
            if (payload && (payload.intervalwait || payload.errorcode)) {
                noteWebcamIntervalResponse(payload, requestData.attemptid);
            } else {
                retryWebcamIntervalAfterMiss(requestData.attemptid);
            }
            handleRealtimeWarningXhrError(xhr, '', requestData.cmid, requestData.attemptid);
        }).always(function() {
            proctorCaptureInFlight = false;
        });
    }


    // --- Uploading frames to ProctorLink ------------------------------------
    //
    // Verify later sends each frame as it is taken: presign, the bytes
    // straight to storage, then commit. The same frame is stored here too.
    // Monitor stores its frames here and does not upload. Verify live keeps
    // its own path.
    //
    // A drip rather than one batch at submit. A candidate who closes the
    // laptop at the end cannot take the whole attempt with them, the submit
    // button never waits on an upload, and a room finishing together does not
    // put every frame on the wire in the same minute.
    //
    // No ticket is not a failed attempt. The upload is skipped and the exam
    // continues. The Moodle copy is still stored.

    /** Where to upload, and the ticket to upload with. Empty when not issued. */
    var uploadBase = '';
    var uploadSessionId = '';
    var uploadToken = '';
    /** Verify later. The frame is also stored on this server. */
    var directFrameUpload = false;
    /** Attempt the count is reported against. */
    var uploadCmid = 0;
    var uploadAttemptId = 0;
    /**
     * Main/identity photo held across Start attempt until /create-session
     * issues an upload ticket. Uploaded as kind=identity → S3 reference.jpg
     * for impersonation matching.
     */
    var IDENTITY_HOLD_KEY = 'quizproctoring_identity_ref';
    var identityUploadInFlight = false;

    /** Frames waiting to go, oldest first. */
    var uploadQueue = [];
    var uploadSeq = 0;
    var uploadDraining = false;
    var uploadRetryTimer = null;
    var uploadSent = 0;

    /**
     * Frames held while the network is away.
     *
     * At roughly 17 KB a frame this is about a megabyte, which is a quarter of
     * an hour of a one-a-minute attempt. Past that the oldest go: a long
     * outage should cost the start of the gap, not the student's memory.
     */
    var UPLOAD_MAX_QUEUE = 60;

    /** Backoff between drain attempts, in ms. The last value repeats. */
    var UPLOAD_RETRY_GAPS = [2000, 5000, 15000, 30000];
    var uploadFailures = 0;

    /**
     * Point the uploader at a session. Called once, from init.
     *
     * @param {string} base Ingest base URL
     * @param {string} sessionid ProctorLink session for this attempt
     * @param {string} token Ticket scoped to that session
     * @return {void}
     */
    function configureFrameUpload(base, sessionid, token) {
        uploadBase = base || '';
        uploadSessionId = sessionid || '';
        uploadToken = token || '';
        if (frameUploadEnabled()) {
            flushHeldIdentityReference();
        }
    }

    /**
     * Convert a canvas data URL to JPEG for ProctorLink reference storage.
     *
     * @param {string} dataurl
     * @return {string}
     */
    function dataUrlAsJpeg(dataurl) {
        if (!dataurl) {
            return '';
        }
        if (/^data:image\/jpeg/i.test(dataurl) || /^data:image\/jpg/i.test(dataurl)) {
            return dataurl;
        }
        try {
            // Synchronous path via canvas when the source is already a data URL
            // we just drew — rebuild from an Image only if needed.
            var canvas = document.createElement('canvas');
            var probe = new Image();
            // For data URLs created in this same document, draw via temporary img
            // is async; prefer re-encoding through an offscreen canvas when possible.
            // Fallback: return original and let content-type follow the blob.
            probe.src = dataurl;
            // If already decoded in cache (same-origin data URL), width is available
            // synchronously in most browsers after setting src.
            if (!probe.width || !probe.height) {
                return dataurl;
            }
            canvas.width = probe.width;
            canvas.height = probe.height;
            canvas.getContext('2d').drawImage(probe, 0, 0);
            return canvas.toDataURL('image/jpeg', 0.92);
        } catch (e) {
            return dataurl;
        }
    }

    /**
     * Keep the setup main image until Start attempt creates the upload session.
     * Uses sessionStorage and localStorage so a quiz popup/iframe can read it.
     *
     * @param {string} dataurl Captured identity photo
     * @param {number} cmid Course module id
     * @return {void}
     */
    function holdIdentityFrameForUpload(dataurl, cmid) {
        if (!dataurl) {
            return;
        }
        var payload = JSON.stringify({
            dataurl: dataurl,
            cmid: cmid || 0,
            at: Date.now()
        });
        window.__proctorlinkHeldIdentity = dataurl;
        try {
            window.sessionStorage.setItem(IDENTITY_HOLD_KEY, payload);
        } catch (e) {
            // Ignore.
        }
        try {
            // Shared across popup/opener on the same origin.
            window.localStorage.setItem(IDENTITY_HOLD_KEY, payload);
        } catch (e2) {
            // Ignore.
        }
    }

    /**
     * @return {string} Held identity data URL, or empty
     */
    function readHeldIdentityFrame() {
        var sources = [];
        try {
            sources.push(window.sessionStorage.getItem(IDENTITY_HOLD_KEY));
        } catch (e) {
            // Ignore.
        }
        try {
            sources.push(window.localStorage.getItem(IDENTITY_HOLD_KEY));
        } catch (e2) {
            // Ignore.
        }
        for (var i = 0; i < sources.length; i++) {
            if (!sources[i]) {
                continue;
            }
            try {
                var parsed = JSON.parse(sources[i]);
                if (parsed && parsed.dataurl) {
                    // Drop holds older than 2 hours.
                    if (parsed.at && (Date.now() - Number(parsed.at)) > 2 * 60 * 60 * 1000) {
                        continue;
                    }
                    return parsed.dataurl;
                }
            } catch (e3) {
                // Ignore.
            }
        }
        return window.__proctorlinkHeldIdentity || '';
    }

    /**
     * @return {void}
     */
    function clearHeldIdentityFrame() {
        try {
            window.sessionStorage.removeItem(IDENTITY_HOLD_KEY);
        } catch (e) {
            // Ignore.
        }
        try {
            window.localStorage.removeItem(IDENTITY_HOLD_KEY);
        } catch (e2) {
            // Ignore.
        }
        window.__proctorlinkHeldIdentity = null;
    }

    /**
     * Upload the held main image as the ProctorLink reference (S3 identity).
     *
     * Runs after Start attempt when the ingest ticket exists. Impersonation
     * matching uses this reference against later exam frames.
     *
     * @return {void}
     */
    function flushHeldIdentityReference() {
        if (!directFrameUpload || !frameUploadEnabled() || identityUploadInFlight) {
            return;
        }
        var dataurl = readHeldIdentityFrame();
        if (!dataurl) {
            return;
        }
        identityUploadInFlight = true;
        var jpegUrl = dataUrlAsJpeg(dataurl);
        uploadOneFrame({
            seq: -1,
            ts: Math.floor(Date.now() / 1000),
            dataurl: jpegUrl || dataurl,
            kind: 'identity'
        }).then(function() {
            clearHeldIdentityFrame();
            return null;
        }).catch(function() {
            // Keep the hold and retry on the next ticket/configure call.
            return null;
        }).then(function() {
            identityUploadInFlight = false;
            return null;
        });
    }

    /**
     * Take the ticket the quiz iframe published, once it exists.
     *
     * The attempt shell starts on the quiz view page, before /create-session
     * has run. The iframe renders with the ticket and copies it up. That copy
     * can land after the shell has already opened the camera.
     *
     * @return {boolean} True when a ticket is now in use
     */
    function adoptHeldFrameUploadTicket() {
        var held = window.__proctorlinkFrameUpload;
        if (!held || !held.token) {
            return false;
        }
        if (!directFrameUpload && !held.direct) {
            return false;
        }
        if (frameUploadEnabled() && uploadToken === held.token) {
            return true;
        }
        directFrameUpload = true;
        if (held.cmid) {
            uploadCmid = held.cmid;
        }
        if (held.attemptid) {
            uploadAttemptId = held.attemptid;
        }
        configureFrameUpload(held.base, held.sessionid, held.token);
        bindUploadedFrameSeal();
        flushHeldIdentityReference();
        return frameUploadEnabled();
    }

    /**
     * Whether this attempt uploads at all.
     *
     * @return {boolean}
     */
    function frameUploadEnabled() {
        return Boolean(uploadBase && uploadSessionId && uploadToken);
    }

    /**
     * Turn a data URL into bytes, for the PUT.
     *
     * @param {string} dataurl
     * @return {Blob|null}
     */
    function dataUrlToBlob(dataurl) {
        var parts = /^data:([^;]+);base64,(.*)$/.exec(dataurl || '');
        if (!parts) {
            return null;
        }
        try {
            var binary = window.atob(parts[2]);
            var bytes = new Uint8Array(binary.length);
            for (var i = 0; i < binary.length; i++) {
                bytes[i] = binary.charCodeAt(i);
            }
            return new Blob([bytes], {type: parts[1]});
        } catch (e) {
            return null;
        }
    }

    /**
     * Queue a captured frame and start the drain.
     *
     * Never throws and never blocks the capture it was called from: a frame
     * that cannot be queued is one frame, and the attempt carries on.
     *
     * @param {string} dataurl The frame, as captured
     * @return {number} Sequence number sent to ProctorLink, or 0 when not queued
     */
    function queueFrameForUpload(dataurl) {
        if (!frameUploadEnabled() || !dataurl) {
            return 0;
        }
        if (uploadQueue.length >= UPLOAD_MAX_QUEUE) {
            uploadQueue.shift();
        }
        uploadSeq++;
        uploadQueue.push({
            seq: uploadSeq,
            ts: Math.floor(Date.now() / 1000),
            dataurl: dataurl
        });
        drainUploadQueue();
        return uploadSeq;
    }

    /**
     * One frame: ask for a URL, post the bytes there, say it landed.
     *
     * @param {Object} item Queued frame
     * @return {Promise} Resolves when committed, rejects to be retried
     */
    function uploadOneFrame(item) {
        var blob = dataUrlToBlob(item.dataurl);
        if (!blob) {
            // Unreadable rather than unsent. Retrying cannot fix it, so it is
            // dropped here instead of blocking everything behind it.
            return Promise.resolve();
        }
        var headers = {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer ' + uploadToken
        };
        var isIdentity = item.kind === 'identity';
        return window.fetch(uploadBase + '/frames/presign', {
            method: 'POST',
            headers: headers,
            body: JSON.stringify({
                sessionId: uploadSessionId,
                seq: item.seq,
                ts: item.ts,
                contentType: blob.type || 'image/jpeg',
                kind: isIdentity ? 'identity' : 'frame'
            })
        }).then(function(response) {
            if (!response.ok) {
                throw new Error('presign ' + response.status);
            }
            return response.json();
        }).then(function(ticket) {
            // The URL is a presigned PutObject. It is signed for the host
            // header only, so an Authorization header or a POST makes the
            // browser preflight fail and the frame never commits.
            return window.fetch(ticket.uploadUrl, {
                method: 'PUT',
                body: blob
            }).then(function(put) {
                if (!put.ok) {
                    throw new Error('put ' + put.status);
                }
                return ticket.key;
            });
        }).then(function(key) {
            return window.fetch(uploadBase + '/frames/commit', {
                method: 'POST',
                headers: headers,
                body: JSON.stringify({
                    sessionId: uploadSessionId,
                    seq: item.seq,
                    key: key,
                    kind: isIdentity ? 'identity' : 'frame'
                })
            }).then(function(response) {
                if (!response.ok) {
                    throw new Error('commit ' + response.status);
                }
                // Identity is the reference photo, not an exam keyframe count.
                if (!isIdentity) {
                    uploadSent++;
                    reportUploadedFrames(false);
                }
            });
        });
    }

    /**
     * Send what is queued, one at a time, oldest first.
     *
     * Serial on purpose: the frames of one attempt are small and arrive a
     * minute apart, so there is nothing to gain from parallelism, and a queue
     * that drains in order is one whose failures are easy to reason about.
     *
     * @return {void}
     */
    function drainUploadQueue() {
        if (!frameUploadEnabled()) {
            adoptHeldFrameUploadTicket();
        }
        if (uploadDraining || !uploadQueue.length || !frameUploadEnabled()) {
            return;
        }
        uploadDraining = true;

        var item = uploadQueue[0];
        uploadOneFrame(item).then(function() {
            uploadQueue.shift();
            uploadFailures = 0;
            uploadDraining = false;
            drainUploadQueue();
        }).catch(function() {
            // Left at the head of the queue. The network is the usual reason,
            // and the next attempt is further away each time so a site that is
            // down is not hammered by every student in the exam.
            uploadDraining = false;
            var gap = UPLOAD_RETRY_GAPS[Math.min(uploadFailures, UPLOAD_RETRY_GAPS.length - 1)];
            uploadFailures++;
            if (uploadRetryTimer) {
                window.clearTimeout(uploadRetryTimer);
            }
            uploadRetryTimer = window.setTimeout(function() {
                uploadRetryTimer = null;
                drainUploadQueue();
            }, gap);
        });
    }

    /**
     * Tell Moodle how many frames this browser has committed.
     *
     * The body is a count. The image stays on the storage request. Synchronous
     * on submit so /end-session, which runs in that same page load, reads the
     * number the browser believes it uploaded.
     *
     * @param {boolean|string} sync True waits. 'keepalive' does not hold the page.
     * @return {void}
     */
    function reportUploadedFrames(sync) {
        if (!directFrameUpload || !uploadAttemptId) {
            return;
        }
        var args = {
            cmid: uploadCmid,
            attemptid: uploadAttemptId,
            framesync: 1,
            // Always store a number (0 if none sent) so /end-session can seal.
            uploadedframes: frameUploadEnabled() ? uploadSent : 0
        };
        if (sync === 'keepalive') {
            postFrameCountKeepalive(args);
            return;
        }
        if (sync) {
            postFrameCountNow(args);
            return;
        }
        Service.call('store_image', args).then(function(response) {
            response = parseProctoringAjaxResponse(response);
            if (response && response.redirect && response.url) {
                redirectAfterProctorAutoSubmit(response.url, response.msg, uploadAttemptId);
            }
            return null;
        }).catch(function() {
            return null;
        });
    }

    /**
     * Write the frame count before the attempt form is allowed to finish.
     *
     * @param {Object} args store_image arguments
     * @return {void}
     */
    function postFrameCountNow(args) {
        try {
            if (typeof M === 'undefined' || !M.cfg || !M.cfg.wwwroot || !M.cfg.sesskey) {
                return;
            }
            var url = M.cfg.wwwroot + '/lib/ajax/service.php?sesskey=' +
                encodeURIComponent(M.cfg.sesskey);
            var body = JSON.stringify([{
                index: 0,
                methodname: 'quizaccess_quizproctoring_store_image',
                args: args
            }]);
            var xhr = new XMLHttpRequest();
            xhr.open('POST', url, false);
            xhr.setRequestHeader('Content-Type', 'application/json');
            xhr.send(body);
        } catch (e) {
            // The attempt still submits. A missing count is left unset.
        }
    }

    /**
     * Same write, without holding the page. Used when the tab is closing.
     *
     * @param {Object} args store_image arguments
     * @return {void}
     */
    function postFrameCountKeepalive(args) {
        try {
            if (typeof M === 'undefined' || !M.cfg || !M.cfg.wwwroot || !M.cfg.sesskey || !window.fetch) {
                return;
            }
            window.fetch(
                M.cfg.wwwroot + '/lib/ajax/service.php?sesskey=' + encodeURIComponent(M.cfg.sesskey),
                {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify([{
                        index: 0,
                        methodname: 'quizaccess_quizproctoring_store_image',
                        args: args
                    }]),
                    credentials: 'same-origin',
                    keepalive: true
                }
            );
        } catch (e) {
            // Closing the page is not a reason to block it.
        }
    }

    /**
     * Save the count when the summary page actually finishes the attempt.
     *
     * @return {void}
     */
    function bindUploadedFrameSeal() {
        if (window.__proctorlinkFrameCountSeal) {
            return;
        }
        window.__proctorlinkFrameCountSeal = true;
        document.addEventListener('submit', function(event) {
            var form = event.target;
            if (!form || !isSummaryFinishAttemptForm(form)) {
                return;
            }
            reportUploadedFrames(true);
        }, true);
        window.addEventListener('pagehide', function() {
            reportUploadedFrames('keepalive');
        });
    }

    Camera.prototype.proctoringimage = function() {
        if (quizTerminationInProgress || shouldSuppressMediaAlerts() || mediaAcquireInProgress) {
            return;
        }
        var onPhone = typeof ismobiledevice === 'function' && ismobiledevice();
        if (onPhone) {
            revivePhoneMediaForCapture();
        }
        if (skipPhoneLiveProctorImage(this)) {
            return;
        }
        // Phones often mute tracks while backgrounded; keep interval capture going
        // when the track is still live/enabled. Do not block phone webcam snaps on
        // a muted mic — audio alerts run separately.
        var hasLiveVideo = mediaStreamHasLiveVideo(localMediaStream);
        var hasCaptureableVideo = hasLiveVideo ||
            (onPhone && mediaStreamHasCaptureableVideo(localMediaStream));
        if (!hasCaptureableVideo) {
            handleAttemptMediaLost(this.cmid, this.attemptid, this.mainimage);
            return;
        }
        if (ASK_AUDIO && !onPhone && !mediaStreamHasLiveAudio(localMediaStream)) {
            handleAttemptMediaLost(this.cmid, this.attemptid, this.mainimage);
            return;
        }
        if (proctorCaptureInFlight || proctorCapturePending || shouldSkipProctorIntervalCapture()) {
            return;
        }
        ensureAttemptVideoPlaying();
        this.video = document.getElementById(this.videoid) || getAttemptVideoElement() || this.video;
        this.canvas = document.getElementById(this.canvasid) || this.canvas;
        var camera = this;
        var requestData = {
            cmid: this.cmid,
            attemptid: this.attemptid,
            mainimage: this.mainimage
        };
        proctorCapturePending = true;
        captureProctorFrameDataUrl(camera, function(imgBase64) {
            proctorCapturePending = false;
            if (!imgBase64 || quizTerminationInProgress || shouldSuppressMediaAlerts()) {
                return;
            }
            if (proctorCaptureInFlight || shouldSkipProctorIntervalCapture()) {
                return;
            }
            requestData.imgBase64 = imgBase64;
            markProctorImageCaptured();
            if (directFrameUpload) {
                var frameseq = queueFrameForUpload(requestData.imgBase64);
                if (frameseq) {
                    requestData.frameseq = frameseq;
                }
                reportUploadedFrames(false);
            }
            postProctoringImageRequest(requestData);
        });
    };

    Camera.prototype.resetcamera = function() {
        this.canvas = document.getElementById(this.canvasid) || this.canvas;
        this.video = document.getElementById(this.videoid) || this.video;
        if (this.canvas) {
            var context = this.canvas.getContext('2d');
            context.clearRect(0, 0, this.canvas.width, this.canvas.height);
        }
        $('#' + this.canvasid).addClass('hidden').hide();
        $('#' + this.retakeid).hide();
        $('#fitem_id_user_retake').hide();
        $('#' + this.videoid).show();
        $('#' + this.takepictureid).hide();
        if (typeof SetupChecks.clearCaptureResult === 'function') {
            SetupChecks.clearCaptureResult();
        }
        $('#userimageset').val(0);
        $("#id_submitbutton").prop("disabled", true).removeClass('qp-setup-ready');
        var videoEl = document.getElementById(this.videoid) || this.video;
        if (videoEl && typeof videoEl.play === 'function' && localMediaStream) {
            if (videoEl.srcObject !== localMediaStream) {
                attachStreamToVideoElement(videoEl, localMediaStream);
            }
            var playPromise = videoEl.play();
            if (playPromise && typeof playPromise.catch === 'function') {
                playPromise.catch(function() {
                    // Ignore autoplay rejection.
                });
            }
        }
        if (this.mainimage && localMediaStream) {
            startIdentitySetupChecks(this, videoEl, localMediaStream);
        }
    };

    /**
     * Start the preflight webcam after Moodle inserts the dialogue (#video).
     *
     * @param {Camera} camera Camera instance
     * @return {void}
     */
    function startPreflightCameraWhenReady(camera) {
        // No identity photo without the webcam, so there is nothing to start.
        if (screenShareOnly || !camera || typeof camera.startcamera !== 'function') {
            return;
        }
        if (camera.preflightStartPending || camera.preflightStarted) {
            return;
        }
        camera.preflightCancelled = false;
        camera.preflightStartPending = true;
        var tries = 0;
        var maxTries = 50;
        var tick = function() {
            if (camera.preflightCancelled) {
                camera.preflightStartPending = false;
                camera.preflightStarted = false;
                return;
            }
            var video = document.getElementById(camera.videoid) || document.getElementById('video');
            if (video) {
                camera.video = video;
                camera.canvas = document.getElementById(camera.canvasid) ||
                    document.getElementById('canvas');
                camera.preflightStarted = true;
                camera.preflightStartPending = false;
                whenSecurePopupLayoutReady().then(function() {
                    if (!camera.preflightCancelled) {
                        camera.startcamera();
                    }
                    return null;
                }).catch(function() {
                    return null;
                });
                bindSecurePopupCameraGesture(function() {
                    if (camera.preflightCancelled || mediaStreamHasLiveVideo(localMediaStream)) {
                        return;
                    }
                    camera.startcamera();
                });
                return;
            }
            tries += 1;
            if (tries < maxTries) {
                window.setTimeout(tick, 100);
            } else {
                camera.preflightStartPending = false;
            }
        };
        tick();
    }

    /**
     * Re-enable the quiz start button after a failed preflight check.
     *
     * @return {void}
     */
    function enableQuizStartButton() {
        $('.quizstartbuttondiv [type=submit]').prop('disabled', false);
    }

    /**
     * Revert all preflight capture state when main image server validation fails.
     *
     * @param {Camera} cameraInstance Camera instance
     * @return {void}
     */
    function revertPreflightCapture(cameraInstance) {
        if (cameraInstance && typeof cameraInstance.resetcamera === 'function') {
            cameraInstance.resetcamera();
        }
        $('#id_consentcheckbox').prop('checked', false);
        $('#userimageset').val(0);
        $('#id_submitbutton').prop('disabled', true);
    }

    /**
     * Remove leftover Bootstrap modal backdrop after closing dialogs.
     *
     * @return {void}
     */
    function cleanupModalBackdrop() {
        $('body').removeClass('modal-open');
        document.body.style.paddingRight = '';
        $('.modal-backdrop, .yui3-widget-mask').remove();
    }

    var externalserver = 'https://dev-stream.proctorlink.com';
    var localMediaStream = null;
    var USE_AUDIO = true;
    var ASK_AUDIO = true;
    var mobileAudioPermissionSettled = true;
    var mobileAudioAcquireInFlight = false;
    var userAudioHookStarted = false;
    var audioStartRetryTimer = null;
    var mobileAudioGestureRetryBound = false;
    var quizTerminationInProgress = false;
    var suppressRealtimePopupUntil = 0;
    var microphoneSettleGraceUntil = 0;
    var tabSwitchListenerBound = false;
    let hiddenCloseButton = null;
    var objectDetectionEnabled = false;
    var objectDetectionController = null;
    var objectDetectionControllerPromise = null;
    var onlineWebcamSetupPromise = null;
    var mediaAcquireInProgress = false;
    var mediaAcquireTimeoutId = null;
    var MEDIA_ACQUIRE_TIMEOUT_MS = 12000;

    /**
     * Permission prompts and Android camera hand-off into Moodle's popup
     * need longer than 12s or we fire a false "camera is disabled" warning.
     *
     * @return {number}
     */
    function getMediaAcquireTimeoutMs() {
        try {
            if (window.opener && !window.opener.closed && window.opener !== window) {
                return 45000;
            }
        } catch (e) {
            // Ignore.
        }
        if (typeof ismobiledevice === 'function' && ismobiledevice()) {
            return 30000;
        }
        return MEDIA_ACQUIRE_TIMEOUT_MS;
    }

    /**
     * Stop every local camera/mic track. The opener must release the hardware
     * before the secure-window popup can open the front camera on Android.
     *
     * @return {void}
     */
    function releaseAllLocalMediaTracks() {
        stopFrontCameraGuard();
        if (localMediaStream) {
            try {
                localMediaStream.getTracks().forEach(function(track) {
                    try {
                        track.onended = null;
                    } catch (e2) {
                        // Ignore.
                    }
                    track.stop();
                });
            } catch (e) {
                // Ignore.
            }
            localMediaStream = null;
        }
        document.querySelectorAll('video').forEach(function(videoEl) {
            if (!videoEl.srcObject) {
                return;
            }
            try {
                videoEl.srcObject.getTracks().forEach(function(track) {
                    try {
                        track.onended = null;
                    } catch (e2) {
                        // Ignore.
                    }
                    track.stop();
                });
            } catch (e) {
                // Ignore.
            }
            videoEl.srcObject = null;
        });
    }

    window.__proctorlinkReleaseCamera = releaseAllLocalMediaTracks;

    /**
     * Moodle "Browser security" opens the attempt in a window with an opener.
     *
     * @return {boolean}
     */
    function isQuizSecurityPopup() {
        try {
            return Boolean(window.opener && !window.opener.closed && window.opener !== window);
        } catch (e) {
            return false;
        }
    }

    /**
     * Student preview is desktop-only. Phones keep an off-screen video so
     * frames still decode for capture (display:none stops that on iOS/Android).
     *
     * @param {boolean|number} [enablestudentvideo]
     * @return {boolean}
     */
    function shouldShowStudentVideoPreview(enablestudentvideo) {
        if (!Number(enablestudentvideo)) {
            return false;
        }
        if (typeof ismobiledevice === 'function' && ismobiledevice()) {
            return false;
        }
        return true;
    }

    /**
     * Phones in a popup often cannot complete getUserMedia until the first tap.
     *
     * @return {boolean}
     */
    function shouldDeferMediaDisabledAlert() {
        return isQuizSecurityPopup() && isPhoneCameraDevice();
    }

    /**
     * Ask the quiz view window to drop the camera, then wait so Android can
     * hand the device to this popup.
     *
     * @return {Promise<void>}
     */
    function preparePopupCameraAccess() {
        try {
            if (window.opener && !window.opener.closed &&
                    typeof window.opener.__proctorlinkReleaseCamera === 'function') {
                window.opener.__proctorlinkReleaseCamera();
            }
        } catch (e) {
            // Ignore.
        }
        if (!isQuizSecurityPopup()) {
            return Promise.resolve();
        }
        var wait = 700;
        if (isAndroidPhone() || isPhoneCameraDevice()) {
            wait = 1500;
        }
        return new Promise(function(resolve) {
            window.setTimeout(resolve, wait);
        });
    }

    /**
     * The teacher room only receives a picture after the student publisher
     * calls enableCameraAndMicrophone. If this page opens the camera first,
     * that call fails and the room stays empty.
     *
     * @param {number} [timeoutMs]
     * @return {Promise<void>}
     */
    function waitForPublisherCamera(timeoutMs) {
        var limit = timeoutMs || 4000;
        if (liveIframeImageSeen) {
            return Promise.resolve();
        }
        return new Promise(function(resolve) {
            var start = Date.now();
            var timer = window.setInterval(function() {
                if (liveIframeImageSeen || (Date.now() - start) >= limit) {
                    window.clearInterval(timer);
                    resolve();
                }
            }, 200);
        });
    }

    /**
     * Moodle's fullscreen popup calls resizeTo() while the new window is still
     * 0×0. getUserMedia during that window fails on Android and is not retried.
     *
     * @return {Promise<void>}
     */
    function whenSecurePopupLayoutReady() {
        if (!isQuizSecurityPopup()) {
            return Promise.resolve();
        }
        var usable = function() {
            return window.innerWidth > 80 && window.innerHeight > 80;
        };
        if (usable()) {
            return Promise.resolve();
        }
        return new Promise(function(resolve) {
            var left = 30;
            var timer = window.setInterval(function() {
                left -= 1;
                if (usable() || left <= 0) {
                    window.clearInterval(timer);
                    resolve();
                }
            }, 100);
        });
    }

    /**
     * The fullscreen popup has no user gesture after it opens. A failed
     * getUserMedia must run again from the first tap, still on the front lens.
     *
     * @param {function(): void} startFn
     * @return {void}
     */
    function bindSecurePopupCameraGesture(startFn) {
        if (window.__proctorlinkPopupCamGesture || typeof startFn !== 'function') {
            return;
        }
        if (!isQuizSecurityPopup() || !isPhoneCameraDevice()) {
            return;
        }
        window.__proctorlinkPopupCamGesture = true;
        var retry = function() {
            if (mediaStreamHasLiveVideo(localMediaStream) || mediaAcquireInProgress) {
                return;
            }
            startFn();
        };
        ['touchstart', 'pointerdown', 'click'].forEach(function(evt) {
            document.addEventListener(evt, retry, {capture: true, passive: true});
        });
    }

    /**
     * Release the identity-capture camera when the quiz starts in a popup.
     * Keep it if the form is retargeted into the plugin iframe shell.
     *
     * @return {void}
     */
    function bindOpenerCameraRelease() {
        if (window.__proctorlinkReleaseBound) {
            return;
        }
        window.__proctorlinkReleaseBound = true;
        $(document).on('click.proctorlinkReleaseCam', '#id_submitbutton', function() {
            var form = this.form || $(this).closest('form')[0];
            var target = form ? (form.target || form.getAttribute('target') || '') : '';
            if (target === QUIZ_ATTEMPT_IFRAME_NAME) {
                return;
            }
            releaseAllLocalMediaTracks();
        });
        $(document).on('submit.proctorlinkReleaseCam', 'form', function() {
            var target = this.target || this.getAttribute('target') || '';
            if (target === QUIZ_ATTEMPT_IFRAME_NAME) {
                return;
            }
            if (!$(this).find('#id_submitbutton').length) {
                return;
            }
            releaseAllLocalMediaTracks();
        });
        window.addEventListener('pagehide', function() {
            try {
                if (/\/mod\/quiz\/startattempt\.php/i.test(window.location.pathname || '')) {
                    releaseAllLocalMediaTracks();
                }
            } catch (e) {
                // Ignore.
            }
        });
    }

    bindOpenerCameraRelease();
    bindAttemptPageshowResume();

    var LIVE_STREAM_OWNER_KEY = 'proctorlinkLiveStreamOwner';
    var liveStreamOwnerId = null;
    var liveStreamHeartbeatTimer = null;
    // One browsing context may proctor a given attempt. Pasting the attempt
    // URL into a second tab used to skip camera, screen share, and tab-switch
    // watches (especially while live streaming was already claimed elsewhere).
    var ATTEMPT_PROCTOR_OWNER_KEY = 'proctorlinkAttemptProctorOwner';
    var attemptProctorOwnerId = null;
    var attemptProctorQuizId = null;
    var attemptProctorAttemptId = null;
    var attemptProctorClaimedAt = 0;
    var attemptProctorHeartbeatTimer = null;
    var attemptProctorReclaimTimer = null;
    var attemptProctorLost = false;

    /**
     * @return {Object|null}
     */
    function readLiveStreamOwner() {
        try {
            var raw = localStorage.getItem(LIVE_STREAM_OWNER_KEY);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * @return {Object|null}
     */
    function readAttemptProctorOwner() {
        try {
            var raw = localStorage.getItem(ATTEMPT_PROCTOR_OWNER_KEY);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * True when another tab/window is already publishing this attempt
     * to the teacher. A second publisher replaces the first on the
     * streaming server, so closing either window drops the teacher's feed.
     *
     * @param {number|string} quizid
     * @param {number|string} attemptid
     * @return {boolean}
     */
    function isOtherWindowPublishingLive(quizid, attemptid) {
        var owner = readLiveStreamOwner();
        if (!owner || !owner.id) {
            return false;
        }
        if (liveStreamOwnerId && owner.id === liveStreamOwnerId) {
            return false;
        }
        if (String(owner.quizid) !== String(quizid) ||
                String(owner.attemptid) !== String(attemptid)) {
            return false;
        }
        return (Date.now() - Number(owner.ts || 0)) < 8000;
    }

    /**
     * @param {number|string} quizid
     * @param {number|string} attemptid
     * @return {void}
     */
    function claimLiveStreamOwnership(quizid, attemptid) {
        liveStreamOwnerId = 'w' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
        var write = function() {
            try {
                localStorage.setItem(LIVE_STREAM_OWNER_KEY, JSON.stringify({
                    id: liveStreamOwnerId,
                    quizid: quizid,
                    attemptid: attemptid,
                    ts: Date.now()
                }));
            } catch (e) {
                // Ignore.
            }
        };
        write();
        if (liveStreamHeartbeatTimer) {
            window.clearInterval(liveStreamHeartbeatTimer);
        }
        liveStreamHeartbeatTimer = window.setInterval(write, 2000);
        if (!window.__proctorlinkLiveOwnerPagehide) {
            window.__proctorlinkLiveOwnerPagehide = true;
            window.addEventListener('pagehide', function() {
                var owner = readLiveStreamOwner();
                if (owner && liveStreamOwnerId && owner.id === liveStreamOwnerId) {
                    try {
                        localStorage.removeItem(LIVE_STREAM_OWNER_KEY);
                    } catch (e) {
                        // Ignore.
                    }
                }
                if (liveStreamHeartbeatTimer) {
                    window.clearInterval(liveStreamHeartbeatTimer);
                    liveStreamHeartbeatTimer = null;
                }
            });
        }
    }

    /**
     * Block the quiz UI after another tab took over this attempt.
     *
     * @return {void}
     */
    function showAttemptOpenedElsewhereGate() {
        if (document.getElementById('proctorlink-attempt-elsewhere')) {
            return;
        }
        var title = M.util.get_string('attemptopenedelsewheretitle', 'quizaccess_quizproctoring');
        var body = M.util.get_string('attemptopenedelsewhere', 'quizaccess_quizproctoring');
        var panel = document.createElement('div');
        panel.id = 'proctorlink-attempt-elsewhere';
        panel.className = 'proctorlink-attempt-elsewhere';
        panel.setAttribute('role', 'alertdialog');
        panel.setAttribute('aria-modal', 'true');
        panel.innerHTML = '<div class="proctorlink-attempt-elsewhere-card">' +
            '<h5>' + title + '</h5>' +
            '<p>' + body + '</p>' +
            '</div>';
        document.body.appendChild(panel);
        document.body.classList.add('proctorlink-attempt-elsewhere-active');
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        if (iframe) {
            iframe.style.setProperty('pointer-events', 'none', 'important');
        }
    }

    /**
     * Stop media and lock the page when another tab claims this attempt.
     *
     * @return {void}
     */
    function onAttemptProctorOwnershipLost() {
        if (attemptProctorLost) {
            return;
        }
        attemptProctorLost = true;
        attemptProctorOwnerId = null;
        if (attemptProctorReclaimTimer) {
            window.clearInterval(attemptProctorReclaimTimer);
            attemptProctorReclaimTimer = null;
        }
        if (attemptProctorHeartbeatTimer) {
            window.clearInterval(attemptProctorHeartbeatTimer);
            attemptProctorHeartbeatTimer = null;
        }
        try {
            releaseScreenCapture();
        } catch (e) {
            // Ignore.
        }
        screenShareGranted = false;
        screenShareRequired = false;
        hideScreenShareGate();
        try {
            disconnectLivePublisherNow();
        } catch (e2) {
            // Ignore.
        }
        try {
            stopLiveProctoringMedia();
        } catch (e3) {
            // Ignore.
        }
        attemptMediaResume = null;
        showAttemptOpenedElsewhereGate();
    }

    /**
     * True when this document is inside any iframe (not a top-level tab).
     *
     * The quiz shell iframe shares localStorage with the parent. A claim from
     * that frame steals ownership and the parent tears down the live camera.
     *
     * @return {boolean}
     */
    function isEmbeddedBrowsingContext() {
        try {
            return window.self !== window.top;
        } catch (e) {
            return true;
        }
    }

    /**
     * True when another tab's claim should replace this one.
     *
     * Newest claim wins. Older reclaim/heartbeat stamps must not lock the
     * winning tab (that left every open tab showing "opened elsewhere").
     *
     * @param {Object|null} owner
     * @return {boolean}
     */
    function shouldYieldAttemptProctorOwnership(owner) {
        if (!owner || !owner.id || !attemptProctorOwnerId || owner.id === attemptProctorOwnerId) {
            return false;
        }
        if (String(owner.quizid) !== String(attemptProctorQuizId) ||
                String(owner.attemptid) !== String(attemptProctorAttemptId)) {
            return false;
        }
        var theirAt = Number(owner.claimedAt || 0);
        if (theirAt > attemptProctorClaimedAt) {
            return true;
        }
        if (theirAt < attemptProctorClaimedAt) {
            return false;
        }
        // Same claim time: stable tie-break so exactly one tab remains active.
        return String(owner.id) > String(attemptProctorOwnerId);
    }

    /**
     * Claim exclusive proctoring for this attempt in this browsing context.
     *
     * A second tab that pastes the attempt URL overwrites the claim so it can
     * re-run camera, screen share, and tab-switch watches. The previous tab
     * sees the storage update and locks itself.
     *
     * @param {number|string} quizid
     * @param {number|string} attemptid
     * @return {void}
     */
    function claimAttemptProctorOwnership(quizid, attemptid) {
        // Only a top-level tab/window may own proctoring. The attempt shell
        // iframe must never claim — that was killing the parent video stream.
        if (!quizid || !attemptid || isEmbeddedBrowsingContext()) {
            return;
        }
        attemptProctorLost = false;
        attemptProctorQuizId = quizid;
        attemptProctorAttemptId = attemptid;
        attemptProctorOwnerId = 'w' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
        attemptProctorClaimedAt = Date.now();
        var write = function() {
            if (attemptProctorLost || !attemptProctorOwnerId) {
                return;
            }
            var current = readAttemptProctorOwner();
            // Never stomp a newer claim. Old reclaim loops used to overwrite the
            // winner, and the winner then locked itself on the storage event.
            if (shouldYieldAttemptProctorOwnership(current)) {
                onAttemptProctorOwnershipLost();
                return;
            }
            try {
                localStorage.setItem(ATTEMPT_PROCTOR_OWNER_KEY, JSON.stringify({
                    id: attemptProctorOwnerId,
                    quizid: attemptProctorQuizId,
                    attemptid: attemptProctorAttemptId,
                    claimedAt: attemptProctorClaimedAt,
                    ts: Date.now()
                }));
            } catch (e) {
                // Ignore.
            }
        };
        write();
        // Keep stamping briefly so a lagging old heartbeat cannot stay owner,
        // but stop as soon as a newer claim appears.
        if (attemptProctorReclaimTimer) {
            window.clearInterval(attemptProctorReclaimTimer);
        }
        var reclaimUntil = Date.now() + 3000;
        attemptProctorReclaimTimer = window.setInterval(function() {
            if (attemptProctorLost || !attemptProctorOwnerId || Date.now() > reclaimUntil) {
                window.clearInterval(attemptProctorReclaimTimer);
                attemptProctorReclaimTimer = null;
                return;
            }
            write();
        }, 200);
        if (attemptProctorHeartbeatTimer) {
            window.clearInterval(attemptProctorHeartbeatTimer);
        }
        attemptProctorHeartbeatTimer = window.setInterval(function() {
            if (attemptProctorLost || !attemptProctorOwnerId) {
                return;
            }
            var owner = readAttemptProctorOwner();
            if (shouldYieldAttemptProctorOwnership(owner)) {
                onAttemptProctorOwnershipLost();
                return;
            }
            write();
        }, 2000);
        if (!window.__proctorlinkAttemptOwnerBound) {
            window.__proctorlinkAttemptOwnerBound = true;
            window.addEventListener('storage', function(event) {
                if (event.key !== ATTEMPT_PROCTOR_OWNER_KEY || attemptProctorLost ||
                        !attemptProctorOwnerId) {
                    return;
                }
                var owner = null;
                try {
                    owner = event.newValue ? JSON.parse(event.newValue) : null;
                } catch (e) {
                    return;
                }
                if (shouldYieldAttemptProctorOwnership(owner)) {
                    onAttemptProctorOwnershipLost();
                }
            });
            window.addEventListener('pagehide', function(event) {
                // bfcache / screen-share UI can fire pagehide without leaving
                // the attempt. Clearing the claim here let the shell iframe
                // (or another tab) take over and kill the camera mid-quiz.
                if (event && event.persisted) {
                    return;
                }
                if (attemptProctorLost || !attemptProctorOwnerId) {
                    return;
                }
                if (liveProctoringParentActive &&
                        document.body.classList.contains('proctorlink-attempt-shell')) {
                    return;
                }
                var owner = readAttemptProctorOwner();
                if (owner && owner.id === attemptProctorOwnerId) {
                    try {
                        localStorage.removeItem(ATTEMPT_PROCTOR_OWNER_KEY);
                    } catch (e) {
                        // Ignore.
                    }
                }
                if (attemptProctorReclaimTimer) {
                    window.clearInterval(attemptProctorReclaimTimer);
                    attemptProctorReclaimTimer = null;
                }
                if (attemptProctorHeartbeatTimer) {
                    window.clearInterval(attemptProctorHeartbeatTimer);
                    attemptProctorHeartbeatTimer = null;
                }
            });
        }
    }
    const DETECTION_FRAME_WIDTH = 640;
    const DETECTION_FRAME_HEIGHT = 480;
    var QUIZ_ATTEMPT_IFRAME_NAME = 'proctorlink-quiz-in-if';
    var liveProctoringParentActive = false;
    var quizIframeWatchTimer = null;
    var liveProctorImageInterval = null;
    var liveProctorPollState = null;
    var localProctorImageInterval = null;
    var localProctorImageTimeoutId = null;
    var localProctorCaptureCamera = null;
    var localProctorAllowCapture = null;
    var lastProctorImageAt = 0;
    var proctorVisibleCatchUpId = null;
    var proctorCaptureInFlight = false;
    /** True while ImageCapture.grabFrame (or crop) is resolving for a snap. */
    var proctorCapturePending = false;
    var lastMediaDisabledAlertAt = 0;
    var missingMediaWarningTimer = null;
    var proctorTimeIntervalMs = 300000;
    var quizIframeWatchStarted = false;
    var pendingLiveStartFromPreflight = null;
    var quizAttemptSeenInIframe = false;
    var hardMediaRevivePending = false;
    /** @type {WakeLockSentinel|null} */
    var attemptWakeLock = null;
    var leavingAttemptShell = false;
    var quizIframeLoadingHideTimer = null;
    var quizIframeLoadingShowTimer = null;
    // How many times the start overlay has been extended. /create-session can
    // hold the attempt page for longer than the first wait. Deleting the frame
    // at that point aborts the response, so the student is put back on the
    // photo dialog and the quiz never appears.
    var quizStartLoadWaits = 0;
    var preflightShellWatch = null;
    /** @type {object|null} */
    var attemptMediaResume = null;
    /** @type {Function|null} */
    var liveProctorPollingResume = null;
    /** @type {boolean} */
    var liveStudentIframeReady = false;
    /** @type {boolean} */
    var liveUseParentMedia = false;
    /** @type {boolean} */
    var parentMediaRelayUnsupported = false;
    // True after the teacher room has accepted a video track from this page.
    var parentVideoHandedOff = false;
    var parentMediaRelayTimer = null;
    var parentMediaWaitSince = 0;
    var lastParentRelayPostAt = 0;
    var parentMediaRelayConfirmed = false;
    var parentMediaTrackPostCount = 0;
    var parentMediaFirstPostAt = 0;
    var parentMediaUseWebRtcBridge = false;
    /** @type {RTCPeerConnection|null} */
    var parentRtcPc = null;
    var parentRtcOfferId = 0;
    var parentRtcSenders = {};
    var parentRtcClonedTracks = {};
    var parentRtcPendingIce = [];
    var parentRtcNegotiating = false;
    // Screen-share gate. The stream iframe is display:none for the student in
    // normal operation, so the only way the student can produce the user gesture
    // getDisplayMedia() requires is for us to surface that same iframe as a modal.
    // It has to be the same iframe: the display stream belongs to that document,
    // and a second frame would mean a second LiveKit connection on one identity.
    var screenShareRequired = false;
    var screenShareGranted = false;
    // Screen sharing without the webcam: no identity photo, no camera, no
    // webcam captures. Screen sharing and tab switches still proctor the attempt.
    var screenShareOnly = false;
    // Set on the preflight page when screen sharing is required; invoked from the
    // Attempt/Preview quiz click rather than at init time.
    var openScreenShareGate = null;
    var liveIframeImageSeen = false;
    var lastLiveIframeImageAt = 0;
    var publisherReconnectGraceUntil = 0;
    /** @type {boolean} */
    var attemptPermissionSyncBound = false;
    /** @type {number|null} */
    var androidPermRecoverTimer = null;
    /** @type {string|null} */
    var pausedStudentIframeSrc = null;
    /** @type {Promise<void>|null} */
    var publisherBlankPromise = null;

    /**
     * @return {void}
     */
    function clearMediaAcquireTimeout() {
        if (mediaAcquireTimeoutId) {
            window.clearTimeout(mediaAcquireTimeoutId);
            mediaAcquireTimeoutId = null;
        }
    }

    /**
     * @param {number} cmid
     * @param {number} attemptid
     * @param {boolean} mainimage
     * @param {boolean} requireAudio
     * @return {void}
     */
    function beginMediaAcquire(cmid, attemptid, mainimage, requireAudio) {
        mediaAcquireInProgress = true;
        if (requireAudio) {
            mobileAudioPermissionSettled = false;
            markMicrophoneSettleGrace(getMicrophoneSettleGraceMs());
        }
        clearMediaDisabledAlertState();
        clearMediaAcquireTimeout();
        mediaAcquireTimeoutId = window.setTimeout(function() {
            mediaAcquireTimeoutId = null;
            if (!mediaAcquireInProgress) {
                return;
            }
            mediaAcquireInProgress = false;
            if (quizTerminationInProgress || shouldSuppressMediaAlerts()) {
                return;
            }
            var hasLiveVideo = localMediaStream && localMediaStream.getVideoTracks &&
                localMediaStream.getVideoTracks().some(function(track) {
                    return track.readyState === 'live';
                });
            var hasLiveAudio = localMediaStream && localMediaStream.getAudioTracks &&
                localMediaStream.getAudioTracks().some(function(track) {
                    return track.readyState === 'live';
                });
            if (hasLiveVideo && (!requireAudio || hasLiveAudio)) {
                return;
            }
            if (mainimage) {
                return;
            }
            reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
            scheduleMissingMediaWarnings(cmid, attemptid, mainimage);
        }, getMediaAcquireTimeoutMs());
    }

    /**
     * @return {void}
     */
    function endMediaAcquire() {
        clearMediaAcquireTimeout();
        mediaAcquireInProgress = false;
    }

    /**
     * @param {string} url
     * @param {{replace: boolean}} [options]
     * @return {void}
     */
    function navigateTop(url, options) {
        window.__proctorlinkAllowUnload = true;
        var useReplace = options && options.replace;
        if (!(options && options.replace === false)) {
            try {
                var leaveUrl = new URL(url, window.location.href);
                if (/\/mod\/quiz\/(?:review|view)\.php$/i.test(leaveUrl.pathname || '')) {
                    useReplace = true;
                }
            } catch (e) {
                // Ignore.
            }
        }
        var target = url;
        try {
            if (window.top && window.top !== window.self) {
                window.top.__proctorlinkAllowUnload = true;
                window.top.onbeforeunload = null;
                if (useReplace) {
                    window.top.location.replace(target);
                } else {
                    window.top.location.href = target;
                }
                return;
            }
        } catch (e) {
            // Ignore.
        }
        window.onbeforeunload = null;
        if (useReplace) {
            window.location.replace(target);
        } else {
            window.location.href = target;
        }
    }

    /**
     * @return {boolean}
     */
    function isProctorlinkQuizIframe() {
        try {
            return window.self !== window.top && window.name === QUIZ_ATTEMPT_IFRAME_NAME;
        } catch (e) {
            return window.self !== window.top;
        }
    }

    /**
     * Paths that stay inside the attempt shell iframe (no top-level tear-down).
     *
     * @param {string} pathname Location pathname
     * @return {boolean}
     */
    function isAttemptOrSummaryPath(pathname) {
        return /\/mod\/quiz\/(?:attempt|summary|view)\.php$/i.test(pathname || '');
    }

    /**
     * @param {string} pathname
     * @return {boolean}
     */
    function isSummaryPath(pathname) {
        return /\/mod\/quiz\/summary\.php$/i.test(pathname || '');
    }

    /**
     * @param {string} pathname
     * @return {boolean}
     */
    function isViewPath(pathname) {
        return /\/mod\/quiz\/view\.php$/i.test(pathname || '');
    }

    /**
     * @param {string} pathname
     * @return {boolean}
     */
    function isReviewPath(pathname) {
        return /\/mod\/quiz\/review\.php$/i.test(pathname || '');
    }

    /**
     * Whether media warning popups should be skipped (summary/view teardown).
     *
     * @return {boolean}
     */
    function shouldSuppressMediaAlerts() {
        try {
            if (window.__proctorlinkCameraStopping) {
                return true;
            }
            if (document.body && (
                document.body.classList.contains('proctorlink-on-summary') ||
                document.body.classList.contains('proctorlink-on-view')
            )) {
                return true;
            }
            var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
            if (iframe && iframe.contentWindow) {
                var iframePath = iframe.contentWindow.location.pathname || '';
                if (isSummaryPath(iframePath) || isViewPath(iframePath) || isReviewPath(iframePath)) {
                    return true;
                }
            }
        } catch (e) {
            // Ignore.
        }
        return false;
    }

    /**
     * @param {MediaStream|null} stream
     * @return {boolean}
     */
    function mediaStreamHasLiveVideo(stream) {
        return !!(stream && typeof stream.getVideoTracks === 'function' &&
            stream.getVideoTracks().some(function(track) {
                // OS privacy shutters and browser site controls often leave the
                // track "live" but muted or disabled; that still means no picture.
                return track && track.readyState === 'live' &&
                    track.enabled !== false && !track.muted;
            }));
    }

    /**
     * @param {MediaStream|null} stream
     * @return {boolean}
     */
    function mediaStreamHasLiveAudio(stream) {
        return !!(stream && typeof stream.getAudioTracks === 'function' &&
            stream.getAudioTracks().some(function(track) {
                return track && track.readyState === 'live' &&
                    track.enabled !== false && !track.muted;
            }));
    }

    /**
     * Start camera/mic-off warnings for an in-progress attempt.
     *
     * Arms the interval debounce and keeps polling at the quiz time interval
     * until the device comes back.
     *
     * @param {number} cmid
     * @param {number} attemptid
     * @param {boolean} mainimage
     * @return {void}
     */
    function handleAttemptMediaLost(cmid, attemptid, mainimage) {
        if (quizTerminationInProgress || shouldSuppressMediaAlerts() || mainimage) {
            return;
        }
        reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
        scheduleMissingMediaWarnings(cmid, attemptid, mainimage);
    }

    /**
     * Bind ended/mute handlers for attempt webcam (and mic when required).
     *
     * @param {Camera} cameraInstance
     * @param {MediaStream} stream
     * @param {jQuery} [takePictureButton]
     * @return {void}
     */
    function bindAttemptCameraLostHandlers(cameraInstance, stream, takePictureButton) {
        if (!cameraInstance || cameraInstance.mainimage || !stream ||
                typeof stream.getVideoTracks !== 'function') {
            return;
        }
        var notify = function() {
            if (quizTerminationInProgress || shouldSuppressMediaAlerts()) {
                return;
            }
            if (takePictureButton && takePictureButton.prop) {
                takePictureButton.prop('disabled', true);
            }
            handleAttemptMediaLost(
                cameraInstance.cmid,
                cameraInstance.attemptid,
                cameraInstance.mainimage
            );
        };
        var videoTrack = stream.getVideoTracks()[0];
        if (videoTrack) {
            videoTrack.onended = notify;
            // Some browsers mute the track when the OS camera is toggled off
            // instead of ending it.
            videoTrack.onmute = function() {
                window.setTimeout(function() {
                    if (!mediaStreamHasLiveVideo(localMediaStream) ||
                            videoTrack.readyState !== 'live' || videoTrack.muted ||
                            videoTrack.enabled === false) {
                        notify();
                    }
                }, 400);
            };
        }
        if (ASK_AUDIO) {
            var audioTrack = stream.getAudioTracks()[0];
            if (audioTrack) {
                audioTrack.onended = notify;
                audioTrack.onmute = function() {
                    window.setTimeout(function() {
                        if (!mediaStreamHasLiveAudio(localMediaStream) ||
                                audioTrack.readyState !== 'live' || audioTrack.muted ||
                                audioTrack.enabled === false) {
                            notify();
                        }
                    }, 400);
                };
            }
        }
    }

    /**
     * True when a non-ended mic track exists. iOS often attaches tracks before
     * readyState becomes live; a second getUserMedia then re-prompts.
     *
     * @param {MediaStream|null} stream
     * @return {boolean}
     */
    function mediaStreamHasAudioTrack(stream) {
        return !!(stream && typeof stream.getAudioTracks === 'function' &&
            stream.getAudioTracks().some(function(track) {
                return track && track.readyState !== 'ended';
            }));
    }

    /**
     * @param {MediaStream|null} stream
     * @return {void}
     */
    function enableAudioTracks(stream) {
        if (!stream || typeof stream.getAudioTracks !== 'function') {
            return;
        }
        stream.getAudioTracks().forEach(function(track) {
            if (track && track.readyState !== 'ended') {
                track.enabled = true;
            }
        });
    }

    /**
     * @param {number} [ms]
     * @return {void}
     */
    function markMicrophoneSettleGrace(ms) {
        var wait = typeof ms === 'number' ? ms : 4000;
        microphoneSettleGraceUntil = Date.now() + wait;
    }

    /**
     * Wait for an already-granted mic track to become live (iOS delay).
     *
     * @param {MediaStream|null} stream
     * @param {number} [timeoutMs]
     * @return {Promise<MediaStream|null>}
     */
    function waitForLiveAudio(stream, timeoutMs) {
        if (!stream) {
            return Promise.resolve(stream);
        }
        enableAudioTracks(stream);
        if (mediaStreamHasLiveAudio(stream)) {
            return Promise.resolve(stream);
        }
        if (!mediaStreamHasAudioTrack(stream)) {
            return Promise.resolve(stream);
        }
        var timeout = typeof timeoutMs === 'number' ? timeoutMs : 2000;
        return new Promise(function(resolve) {
            var started = Date.now();
            var poll = function() {
                enableAudioTracks(stream);
                if (mediaStreamHasLiveAudio(stream) || Date.now() - started >= timeout) {
                    resolve(stream);
                    return;
                }
                window.setTimeout(poll, 150);
            };
            poll();
        });
    }

    /**
     * Desktop Mac (Safari, Chrome, Firefox). Not iPhone/iPad.
     *
     * @return {boolean}
     */
    function isMacDesktop() {
        var ua = navigator.userAgent || '';
        if (/iPhone|iPad|iPod/i.test(ua)) {
            return false;
        }
        if (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1) {
            return false;
        }
        return /Macintosh|Mac OS X/i.test(ua);
    }

    /**
     * iPhone, iPad and Mac. Each of these asks again when the LiveKit frame
     * opens the camera on its own origin.
     *
     * @return {boolean}
     */
    function isAppleDevice() {
        return isIosPhone() || isMacDesktop();
    }

    /**
     * First Mac/iOS mic grant is slow: OS prompt + AudioContext stay suspended.
     *
     * @return {boolean}
     */
    function needsSlowMicrophoneSettle() {
        return isIosPhone() || isMacDesktop();
    }

    /**
     * @return {number}
     */
    function getMicrophoneLiveWaitMs() {
        return needsSlowMicrophoneSettle() ? 2500 : 800;
    }

    /**
     * @return {number}
     */
    function getMicrophoneSettleGraceMs() {
        return needsSlowMicrophoneSettle() ? 8000 : 4000;
    }

    /**
     * Merge mic tracks onto the camera stream. Clone when addTrack fails
     * (Safari/Firefox Mac often reject a track already owned by another stream).
     *
     * @param {MediaStream} videoStream
     * @param {MediaStream} audioStream
     * @return {MediaStream}
     */
    function addMacAudioTracks(videoStream, audioStream) {
        if (!videoStream || !audioStream) {
            return videoStream;
        }
        audioStream.getAudioTracks().forEach(function(track) {
            if (!track || track.readyState === 'ended') {
                return;
            }
            track.enabled = true;
            var already = videoStream.getAudioTracks().some(function(existing) {
                return existing.id === track.id;
            });
            if (already) {
                return;
            }
            try {
                videoStream.addTrack(track);
            } catch (e) {
                try {
                    if (typeof track.clone === 'function') {
                        videoStream.addTrack(track.clone());
                    }
                } catch (err) {
                    // Ignore.
                }
            }
        });
        return videoStream;
    }

    /**
     * @param {boolean} needAudio
     * @param {boolean} hasAudio
     * @return {boolean}
     */
    function isMissingMediaReportDeferred(needAudio, hasAudio) {
        if (!needAudio || hasAudio) {
            return false;
        }
        // Safari on iOS can take several seconds to mark a granted mic live.
        // After that, a denied camera or microphone warns on the quiz interval.
        return Date.now() < microphoneSettleGraceUntil;
    }

    /**
     * @param {boolean} needAudio
     * @param {boolean} hasVideo
     * @param {boolean} hasAudio
     * @return {{key: string, message: string}}
     */
    function getMissingMediaAlertCopy(needAudio, hasVideo, hasAudio) {
        if (needAudio && hasVideo && !hasAudio) {
            return {
                key: 'nomicrophonedisabled',
                message: M.util.get_string('nomicrophonedisabled', 'quizaccess_quizproctoring', '')
            };
        }
        if (!hasVideo && (!needAudio || hasAudio)) {
            return {
                key: 'nocameradisabled',
                message: getNormalizedCameraDisabledMessage()
            };
        }
        return {
            key: 'nocameradetected',
            message: M.util.get_string('nocameradetectedm', 'quizaccess_quizproctoring', '')
        };
    }

    /**
     * Report camera and/or microphone disabled at the quiz time interval.
     *
     * @param {number} cmid
     * @param {number} attemptid
     * @param {boolean} mainimage
     * @param {{assumeVideo?: boolean}} [options]
     * @return {boolean} true when a device is missing
     */
    function reportMissingMediaIfNeeded(cmid, attemptid, mainimage, options) {
        if (mediaAcquireInProgress || mobileAudioAcquireInFlight) {
            return false;
        }
        var assumeVideo = options && options.assumeVideo;
        var hasVideo = assumeVideo || mediaStreamHasLiveVideo(localMediaStream);
        enableAudioTracks(localMediaStream);
        var hasAudio = mediaStreamHasLiveAudio(localMediaStream);
        var needAudio = ASK_AUDIO;
        if (hasVideo && (!needAudio || hasAudio)) {
            publisherReconnectGraceUntil = 0;
            clearMediaDisabledAlertState();
            postLiveStudentMediaStatus(true, hasAudio);
            return false;
        }
        if (Date.now() < publisherReconnectGraceUntil) {
            return false;
        }
        if (isMissingMediaReportDeferred(needAudio, hasAudio)) {
            return false;
        }
        postLiveStudentMediaStatus(hasVideo, hasAudio);
        var alertCopy = getMissingMediaAlertCopy(needAudio, hasVideo, hasAudio);
        reportMediaDisabledOnce(cmid, attemptid, mainimage, alertCopy.key, alertCopy.message);
        return true;
    }

    /**
     * Hide the attempt webcam when the quiz leaves the question page.
     *
     * @return {void}
     */
    function hideAttemptVideoUi() {
        document.body.classList.remove('quizproctoring-show-video');
        document.body.classList.add('proctorlink-on-summary');
        document.querySelectorAll(
            'video.quizaccess_quizproctoring-video, video#video, .proctorlink-video-wrap'
        ).forEach(function(el) {
            el.style.removeProperty('display');
            el.setAttribute('aria-hidden', 'true');
        });
    }

    /**
     * True when the quiz iframe (or this window) is on attempt.php.
     *
     * An iframe that exists but is still about:blank (shell preparing) or was
     * left behind after a failed reveal must not disable tab-switch and screen
     * watches while the student is answering on the parent attempt page.
     *
     * @return {boolean}
     */
    function isQuizIframeOnAttemptPage() {
        var topIsAttempt = /\/mod\/quiz\/attempt\.php$/i.test(window.location.pathname || '');
        try {
            var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
            if (iframe && iframe.contentWindow) {
                var iframePath = '';
                try {
                    iframePath = iframe.contentWindow.location.pathname || '';
                } catch (e2) {
                    return topIsAttempt ||
                        document.body.classList.contains('proctorlink-attempt-shell');
                }
                if (/\/mod\/quiz\/attempt\.php$/i.test(iframePath)) {
                    return true;
                }
                if (isSummaryPath(iframePath) || isViewPath(iframePath) || isReviewPath(iframePath)) {
                    return false;
                }
                return topIsAttempt ||
                    document.body.classList.contains('proctorlink-attempt-shell') ||
                    document.body.classList.contains('proctorlink-shell-preparing');
            }
        } catch (e) {
            return topIsAttempt;
        }
        return topIsAttempt;
    }

    /**
     * @param {string} pathname
     * @return {void}
     */
    function syncAttemptVideoForIframePath(pathname) {
        if (isSummaryPath(pathname) || isViewPath(pathname) || isReviewPath(pathname)) {
            hideAttemptVideoUi();
            stopParentCameraKeepShell({isView: isViewPath(pathname) || isReviewPath(pathname)});
            return;
        }
        if (!/\/mod\/quiz\/attempt\.php$/i.test(pathname || '')) {
            return;
        }
        resumeParentCameraKeepShell();
    }

    /**
     * Stop and remove parent webcam/mic while keeping the attempt shell
     * (summary / Back → view.php). Flush audio first so the last chunks are saved
     * before tracks are stopped.
     *
     * @param {{isView?: boolean}} [options]
     * @return {Promise}
     */
    function stopParentCameraKeepShell(options) {
        // Unload the publisher before audio flush. Otherwise the teacher
        // still sees the student until this promise finishes.
        disconnectLivePublisherNow();
        hideAttemptVideoUi();
        if (window.__proctorlinkCameraStopping) {
            return window.__proctorlinkCameraStopping;
        }
        document.body.classList.add('proctorlink-on-summary');
        if (options && options.isView) {
            document.body.classList.add('proctorlink-on-view');
        }
        stopFrontCameraGuard();
        try {
            EyeTracking.stop(false);
        } catch (e) {
            // Ignore.
        }
        if (objectDetectionController && typeof objectDetectionController.stop === 'function') {
            try {
                objectDetectionController.stop();
            } catch (e) {
                // Ignore.
            }
        }
        stopLiveIframeProctorImageCapture();
        stopLocalProctorImageCapture();
        // Summary and view are outside the attempt questions. Drop any screen
        // still that was queued, and do not grab another while this page shows.
        pauseScreenStillCapture();
        proctorCaptureInFlight = false;
        lastMediaDisabledAlertAt = 0;
        liveIframeImageSeen = false;
        lastLiveIframeImageAt = 0;
        liveStudentIframeReady = false;
        resetParentMediaHandoff();
        onlineWebcamSetupPromise = null;
        userAudioHookStarted = false;

        var releaseMedia = function() {
            if (localMediaStream) {
                try {
                    localMediaStream.getTracks().forEach(function(track) {
                        try {
                            track.onended = null;
                        } catch (e2) {
                            // Ignore.
                        }
                        track.stop();
                    });
                } catch (e) {
                    // Ignore.
                }
                localMediaStream = null;
            }
            document.querySelectorAll('video.quizaccess_quizproctoring-video, video#video').forEach(function(videoEl) {
                if (videoEl.srcObject) {
                    try {
                        videoEl.srcObject.getTracks().forEach(function(track) {
                            track.stop();
                        });
                    } catch (e) {
                        // Ignore.
                    }
                    videoEl.srcObject = null;
                }
                if (videoEl.parentNode) {
                    videoEl.parentNode.removeChild(videoEl);
                }
            });
            document.querySelectorAll('.proctorlink-video-wrap').forEach(function(wrap) {
                if (!wrap.querySelector('video') && wrap.parentNode) {
                    wrap.parentNode.removeChild(wrap);
                }
            });
            var studentContainer = document.querySelector('.student-iframe-container');
            if (studentContainer) {
                var studentFrame = studentContainer.querySelector('iframe');
                if (studentFrame) {
                    var frameSrc = studentFrame.getAttribute('src') || studentFrame.src || '';
                    if (frameSrc && frameSrc.indexOf('about:blank') === -1) {
                        pausedStudentIframeSrc = frameSrc;
                    }
                    try {
                        studentFrame.src = 'about:blank';
                    } catch (e) {
                        // Ignore.
                    }
                    studentFrame.removeAttribute('src');
                    studentFrame.removeAttribute('allow');
                }
                studentContainer.style.setProperty('display', 'none', 'important');
                if (studentContainer.parentNode) {
                    studentContainer.parentNode.removeChild(studentContainer);
                }
            }
        };

        window.__proctorlinkCameraStopping = Promise.all([
            flushProctorlinkAudioUpload(true).catch(function() {
                return null;
            }),
            // Wait until Firefox has unloaded the publisher. Removing it first
            // skips LiveKit disconnect and the teacher picture lingers.
            disconnectLivePublisherNow()
        ]).then(function() {
            releaseMedia();
            return null;
        }).finally(function() {
            window.__proctorlinkCameraStopping = null;
        });
        return window.__proctorlinkCameraStopping;
    }

    /**
     * Add or reuse a hidden field on a form (uses the form's document so this
     * works when the form lives in the quiz iframe).
     *
     * @param {HTMLFormElement} form
     * @param {string} name
     * @param {string} value
     * @return {HTMLInputElement|null}
     */
    function ensureHiddenFormField(form, name, value) {
        if (!form || !name) {
            return null;
        }
        var existing = form.querySelector('input[name="' + name + '"]');
        if (existing) {
            if (!existing.value || existing.value === '0') {
                existing.value = value;
            }
            return existing;
        }
        var formDoc = form.ownerDocument || document;
        var hidden = formDoc.createElement('input');
        hidden.type = 'hidden';
        hidden.name = name;
        hidden.value = value;
        form.appendChild(hidden);
        return hidden;
    }

    /**
     * Programmatic summary submit must include finishattempt/timeup.
     * Calling form.submit() omits the clicked button, so Moodle treats it as return to attempt.
     *
     * @param {HTMLFormElement} form
     * @return {void}
     */
    function submitSummaryFinishForm(form) {
        if (!form) {
            return;
        }
        ensureHiddenFormField(form, 'finishattempt', '1');
        // Calling requestSubmit() requires a real submitter.
        // A hidden finishattempt input throws TypeError; fall back to the submit button.
        var submitter = form.querySelector('button[type="submit"], input[type="submit"]');
        try {
            if (typeof form.requestSubmit === 'function') {
                if (submitter) {
                    form.requestSubmit(submitter);
                } else {
                    form.requestSubmit();
                }
                return;
            }
        } catch (e) {
            // Fall through to form.submit().
        }
        try {
            HTMLFormElement.prototype.submit.call(form);
        } catch (e2) {
            form.submit();
        }
    }

    /**
     * Flush audio chunks before final quiz submit from the summary page.
     * Shell mode disables audiorecord's automatic form-submit flush.
     *
     * @param {HTMLFormElement} form
     * @return {void}
     */
    function flushAudioThenSubmitSummaryForm(form) {
        if (!form || form.dataset.proctorlinkAudioFlushed === '1') {
            return;
        }
        form.dataset.proctorlinkAudioFlushed = '1';
        hideAttemptVideoUi();
        showOpaqueLeaveCover();
        var finishSubmit = function() {
            submitSummaryFinishForm(form);
        };
        var timedOut = false;
        var timer = window.setTimeout(function() {
            timedOut = true;
            finishSubmit();
        }, 8000);
        flushProctorlinkAudioUpload(true).then(function() {
            if (!timedOut) {
                window.clearTimeout(timer);
                finishSubmit();
            }
            return null;
        }).catch(function() {
            if (!timedOut) {
                window.clearTimeout(timer);
                finishSubmit();
            }
            return null;
        });
    }

    /**
     * Moodle summary "Submit all and finish" form (#frm-finishattempt).
     * Do not key off translated button text, and do not treat the attempt
     * #responseform as a finish form just because it has a hidden timeup field.
     *
     * @param {HTMLFormElement|Element|null} form
     * @return {boolean}
     */
    function isSummaryFinishAttemptForm(form) {
        if (!form || !form.querySelector) {
            return false;
        }
        if (form.id === 'frm-finishattempt') {
            return true;
        }
        return !!form.querySelector('input[name="finishattempt"], button[name="finishattempt"]');
    }

    /**
     * True for the summary finish control. Labels are translated
     * (FR "Tout envoyer et terminer", TR "Tümünü gönder ve bitir"), so match
     * Moodle's .btn-finishattempt / #frm-finishattempt markup instead.
     *
     * @param {Element|null} submit
     * @param {HTMLFormElement|Element|null} form
     * @return {boolean}
     */
    function isSummaryFinishControl(submit, form) {
        if (submit && submit.closest &&
                submit.closest('.btn-finishattempt, #frm-finishattempt')) {
            return true;
        }
        return isSummaryFinishAttemptForm(form);
    }

    /**
     * Restart speech recording after summary/view → attempt.
     *
     * @return {void}
     */
    function restartAttemptAudioRecording() {
        if (!attemptMediaResume || !Number(attemptMediaResume.enableRecordAudio)) {
            return;
        }
        userAudioHookStarted = false;
        startUserAudioRecording(localMediaStream, attemptMediaResume.attemptid);
    }

    /**
     * On iOS, live tracks often stay muted or frozen after iframe Back.
     *
     * @param {MediaStream|null} stream
     * @return {void}
     */
    function unstickIosMediaStream(stream) {
        if (!stream || !stream.getTracks) {
            return;
        }
        stream.getTracks().forEach(function(track) {
            if (!track || track.readyState !== 'live') {
                return;
            }
            try {
                track.enabled = false;
                track.enabled = true;
            } catch (e) {
                // Ignore.
            }
        });
    }

    /**
     * True when the parent camera should be revived (attempt shell / attempt page).
     *
     * @return {boolean}
     */
    function canResumeParentCameraKeepShell() {
        if (document.body.classList.contains('proctorlink-on-summary') ||
                document.body.classList.contains('proctorlink-on-view')) {
            if (!isQuizIframeOnAttemptPage()) {
                return false;
            }
        }
        if (isQuizIframeOnAttemptPage()) {
            return true;
        }
        // Back on iOS can throw while the quiz iframe is restoring from history.
        return document.body.classList.contains('proctorlink-attempt-shell');
    }

    /**
     * Play the existing webcam preview without reconnecting the MediaStream.
     *
     * @return {void}
     */
    function keepLivePreviewPlayingIfNeeded() {
        var videoEl = document.querySelector('video.quizaccess_quizproctoring-video') ||
            document.getElementById('video');
        if (!videoEl || !localMediaStream) {
            return;
        }
        if (videoEl.srcObject !== localMediaStream) {
            attachStreamToVideoElement(videoEl, localMediaStream);
            return;
        }
        if (!videoEl.paused && !videoEl.ended) {
            return;
        }
        var playPromise = videoEl.play();
        if (playPromise && typeof playPromise.catch === 'function') {
            playPromise.catch(function() {
                // Ignore.
            });
        }
    }

    /**
     * Re-open the parent webcam after Return / Continue from summary or view.
     *
     * @return {void}
     */
    function resumeParentCameraKeepShell() {
        if (!canResumeParentCameraKeepShell()) {
            return;
        }

        var beginResume = function() {
            if (!canResumeParentCameraKeepShell()) {
                return;
            }
            resumeParentCameraKeepShellNow();
        };
        if (window.__proctorlinkCameraStopping) {
            Promise.resolve(window.__proctorlinkCameraStopping)
                .catch(function() {
                    return null;
                })
                .then(beginResume)
                .catch(function() {
                    return null;
                });
            return;
        }
        beginResume();
    }

    /**
     * Post init after the publisher document loads. Posting before load is dropped,
     * so the teacher room stays blank while local snapshots continue.
     *
     * @param {HTMLIFrameElement} frame
     * @return {void}
     */
    function bindStudentPublisherLoad(frame) {
        if (!frame || frame.getAttribute('data-proctorlink-pub-load') === '1') {
            return;
        }
        frame.setAttribute('data-proctorlink-pub-load', '1');
        frame.addEventListener('load', function() {
            var src = frame.getAttribute('src') || '';
            if (!src || src.indexOf('about:blank') !== -1) {
                return;
            }
            postStudentIframeInit(frame.contentWindow, liveUseParentMedia && !isAndroidPhone());
        });
    }

    /**
     * Firefox will not unload a throttled cross-origin publisher, so LiveKit
     * stays in the teacher room until the frame is removed and the server
     * times the participant out.
     *
     * @param {HTMLIFrameElement} iframeEl
     * @return {void}
     */
    function wakePublisherFrameForUnload(iframeEl) {
        var container = iframeEl.parentElement;
        iframeEl.style.setProperty('display', 'block', 'important');
        iframeEl.style.setProperty('visibility', 'visible', 'important');
        iframeEl.style.setProperty('opacity', '1', 'important');
        iframeEl.style.setProperty('width', '2px', 'important');
        iframeEl.style.setProperty('height', '2px', 'important');
        if (!container) {
            return;
        }
        container.style.setProperty('display', 'block', 'important');
        container.style.setProperty('visibility', 'visible', 'important');
        container.style.setProperty('opacity', '1', 'important');
        container.style.setProperty('width', '2px', 'important');
        container.style.setProperty('height', '2px', 'important');
        container.style.setProperty('z-index', '1002', 'important');
    }

    /**
     * Leave the teacher room immediately. The student page disconnects when
     * this frame unloads; removing the node first only times the room out.
     *
     * @return {Promise<void>}
     */
    function disconnectLivePublisherNow() {
        var iframeEl = document.querySelector('.student-iframe-container iframe');
        if (!iframeEl) {
            return Promise.resolve();
        }
        var src = iframeEl.getAttribute('src') || '';
        if (!src || src.indexOf('about:blank') !== -1) {
            return publisherBlankPromise || Promise.resolve();
        }
        if (!pausedStudentIframeSrc) {
            pausedStudentIframeSrc = src;
        }
        if (publisherBlankPromise) {
            return publisherBlankPromise;
        }
        publisherBlankPromise = new Promise(function(resolve) {
            var settled = false;
            var finish = function() {
                if (settled) {
                    return;
                }
                settled = true;
                resolve();
            };
            // A hidden frame's about:blank navigation is deferred in Firefox,
            // so the summary page is already up while the teacher still sees video.
            wakePublisherFrameForUnload(iframeEl);
            iframeEl.addEventListener('load', finish, {once: true});
            try {
                iframeEl.src = 'about:blank';
            } catch (e) {
                finish();
                return;
            }
            window.setTimeout(finish, 1200);
        }).then(function() {
            publisherBlankPromise = null;
            return null;
        });
        return publisherBlankPromise;
    }

    /**
     * Restore the teacher publisher iframe after summary/view paused it.
     *
     * @return {void}
     */
    function restorePausedStudentPublisherIframe() {
        if (!pausedStudentIframeSrc) {
            return;
        }
        var url = pausedStudentIframeSrc;
        var container = document.querySelector('.student-iframe-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'student-iframe-container';
            document.body.appendChild(container);
        }
        var frame = container.querySelector('iframe');
        if (!frame) {
            frame = document.createElement('iframe');
            frame.setAttribute('frameborder', '0');
            container.appendChild(frame);
        }
        frame.setAttribute('allow', 'camera; microphone; autoplay; fullscreen');
        bindStudentPublisherLoad(frame);
        pausedStudentIframeSrc = null;
        // Android will not start the camera in an iframe that is display:none.
        // Show the off-screen publisher first, then navigate after the lens
        // released on submit is free. A parent getUserMedia here takes that lens
        // and the teacher picture never starts.
        hideStudentIframeFromStudent();
        var assignSrc = function() {
            if (!frame.isConnected) {
                return;
            }
            var current = frame.getAttribute('src') || '';
            if (current !== url) {
                frame.src = url;
            }
        };
        if (isAndroidPhone()) {
            window.setTimeout(assignSrc, 700);
        } else {
            assignSrc();
        }
    }

    /**
     * Re-attach a still-live parent camera after a hard revive.
     *
     * @param {boolean} hardRevive
     * @return {void}
     */
    function reattachLiveAttemptPreview(hardRevive) {
        var videoEl = document.querySelector('video.quizaccess_quizproctoring-video');
        if (!videoEl && attemptMediaResume) {
            videoEl = appendAttemptVideo(attemptMediaResume.enableStudentVideo);
        }
        if (hardRevive && (isIosPhone() || isPhoneCameraDevice())) {
            unstickIosMediaStream(localMediaStream);
            if (videoEl) {
                try {
                    videoEl.srcObject = null;
                } catch (clearSrcErr) {
                    // Ignore.
                }
            }
        }
        if (videoEl && localMediaStream && videoEl.srcObject !== localMediaStream) {
            attachStreamToVideoElement(videoEl, localMediaStream);
        }
        if (videoEl) {
            applyAttemptVideoVisibility(
                videoEl,
                attemptMediaResume ? attemptMediaResume.enableStudentVideo : 1
            );
        }
        ensureAttemptVideoPlaying();
        restartProctorIntervalCapture(true);
        restartAttemptAudioRecording();
        reviveLiveStudentPublisher(hardRevive);
    }

    /**
     * Restart webcam after summary/view stopped the tracks.
     *
     * @param {Function} [onSettled] called after parent camera setup resolves or fails
     * @return {void}
     */
    function restartAttemptMediaFromResume(onSettled) {
        if (!attemptMediaResume) {
            if (typeof onSettled === 'function') {
                onSettled();
            }
            return;
        }
        // A promise left from the camera opened before summary would resolve
        // against the video element that releaseMedia already removed.
        onlineWebcamSetupPromise = null;
        var args = attemptMediaResume;
        if (args.mode === 'live') {
            appendAttemptVideo(args.enableStudentVideo);
            if (!document.getElementById('canvas')) {
                $('<canvas>').attr({
                    id: 'canvas',
                    width: '280',
                    height: '240',
                    'style': 'display: none;'
                }).appendTo('body');
            }
            bindMobileAudioGestureRetry(
                args.attemptid, args.enableRecordAudio, args.cmid, args.mainimage
            );
            startOnlineProctoringWebcam(
                args.cmid, args.attemptid, args.mainimage, ASK_AUDIO, args.enableRecordAudio
            ).then(function(stream) {
                if (typeof onSettled === 'function') {
                    onSettled();
                }
                if (stream && (mediaStreamHasLiveVideo(stream) || mediaStreamHasLiveAudio(stream) ||
                        stream.getTracks().some(function(track) {
                            return track && track.readyState === 'live';
                        }))) {
                    syncLiveStudentParentMedia(stream, {allowRelay: true});
                }
                if (stream && mediaStreamHasLiveVideo(stream)) {
                    restartProctorIntervalCapture(true);
                }
                return null;
            }).catch(function() {
                if (typeof onSettled === 'function') {
                    onSettled();
                }
                return null;
            });
            return;
        }
        if (typeof onSettled === 'function') {
            onSettled();
        }
        setupLocalMedia(
            args.cmid, args.mainimage, args.verifyduringattempt, args.attemptid,
            args.teacher, args.enableStudentVideo, args.enableRecordAudio,
            args.setinterval, args.quizid, function() {
                restartProctorIntervalCapture(true);
            }
        );
    }

    /**
     * True when the teacher video iframe is already connected.
     *
     * @return {boolean}
     */
    function studentPublisherIsActive() {
        var iframeEl = document.querySelector('.student-iframe-container iframe');
        if (!iframeEl) {
            return false;
        }
        var src = iframeEl.getAttribute('src') || '';
        return Boolean(src) && src.indexOf('about:blank') === -1;
    }

    /**
     * Next and Previous only change the question. Keep the camera that is already
     * live in the security popup so the teacher stream is not reloaded.
     *
     * @return {boolean}
     */
    function attemptCameraAlreadyLiveInPopup() {
        return isQuizSecurityPopup() &&
            !pausedStudentIframeSrc &&
            !document.body.classList.contains('proctorlink-on-summary') &&
            !document.body.classList.contains('proctorlink-on-view') &&
            (mediaStreamHasLiveVideo(localMediaStream) || studentPublisherIsActive());
    }

    /**
     * @return {void}
     */
    function resumeParentCameraKeepShellNow() {
        var hasLive = mediaStreamHasLiveVideo(localMediaStream) ||
            mediaStreamHasLiveAudio(localMediaStream);
        var hardRevive = hardMediaRevivePending;
        var returning = Boolean(pausedStudentIframeSrc) || hardRevive ||
            document.body.classList.contains('proctorlink-on-summary') ||
            document.body.classList.contains('proctorlink-on-view');
        // Submit / Return to attempt must still bring the stream back.
        if (attemptCameraAlreadyLiveInPopup()) {
            document.body.classList.remove('proctorlink-on-summary');
            document.body.classList.remove('proctorlink-on-view');
            revealAttemptVideoAfterReturn();
            keepLivePreviewPlayingIfNeeded();
            return;
        }
        if (!returning && (hasLive || studentPublisherIsActive())) {
            revealAttemptVideoAfterReturn();
            keepLivePreviewPlayingIfNeeded();
            return;
        }
        hardMediaRevivePending = false;
        userAudioHookStarted = false;
        // The publisher reloads after submit. "ready" arrives before the camera
        // and mic are live, especially while a non-English page is still loading.
        liveIframeImageSeen = false;
        lastLiveIframeImageAt = 0;
        publisherReconnectGraceUntil = Date.now() + 30000;
        clearMediaDisabledAlertState();
        document.body.classList.remove('proctorlink-on-view');
        document.body.classList.remove('proctorlink-on-summary');
        if (screenShareGranted && screenStillCaptureAllowed()) {
            startVisibleBaselineCapture();
        }
        if (!pausedStudentIframeSrc && attemptMediaResume && attemptMediaResume.liveIframeUrl) {
            pausedStudentIframeSrc = attemptMediaResume.liveIframeUrl;
        }
        // Android publishes from the student iframe. Opening the camera in this
        // page as well leaves the teacher room with no video.
        if (isAndroidPhone()) {
            liveUseParentMedia = false;
        }
        // Summary removes the publisher. One fresh load republishes the teacher
        // room. Blanking that iframe again drops the video; snapshots do not use it.
        var publisherWasRemoved = !studentPublisherIsActive();
        var deferPublisherForParentCamera = !hasLive && attemptMediaResume &&
            attemptMediaResume.mode === 'live' && !isAndroidPhone() && !ismobiledevice();
        if (!deferPublisherForParentCamera) {
            restorePausedStudentPublisherIframe();
        }
        hideStudentIframeFromStudent();
        revealAttemptVideoAfterReturn();
        if (isAndroidPhone()) {
            // Live teacher-room: iframe owns the lens — do not open a second
            // getUserMedia here. Monitor / Verify later (mode local) must reopen
            // the camera after summary or interval snaps never store again.
            if (attemptMediaResume && attemptMediaResume.mode === 'local') {
                restartAttemptMediaFromResume(null);
                return;
            }
            restartProctorIntervalCapture(true);
            return;
        }
        if (hasLive) {
            reattachLiveAttemptPreview(false);
            revealAttemptVideoAfterReturn();
            return;
        }
        if (hardRevive && !publisherWasRemoved) {
            reviveLiveStudentPublisher(true);
        }
        // Live publisher and the local preview both lose their tracks on summary.
        // Restart whenever the stream is gone.
        if (attemptMediaResume) {
            restartAttemptMediaFromResume(
                deferPublisherForParentCamera ? restorePausedStudentPublisherIframe : null
            );
            return;
        }
        restartProctorIntervalCapture(true);
    }

    /**
     * Summary hides the webcam with display:none. In the browser-security popup
     * the quiz iframe then covers that spot, so the picture stays hidden on return.
     *
     * @return {void}
     */
    function revealAttemptVideoAfterReturn() {
        var enable = attemptMediaResume ? attemptMediaResume.enableStudentVideo : 1;
        var videoEl = getAttemptVideoElement();
        if (!videoEl && attemptMediaResume) {
            videoEl = appendAttemptVideo(enable);
        }
        if (!videoEl) {
            return;
        }
        applyAttemptVideoVisibility(videoEl, enable);
        var showPreview = shouldShowStudentVideoPreview(enable);
        document.querySelectorAll(
            'video.quizaccess_quizproctoring-video, video#video, .proctorlink-video-wrap'
        ).forEach(function(el) {
            el.style.removeProperty('display');
            el.style.setProperty('display', 'block', 'important');
            if (showPreview) {
                el.style.setProperty('visibility', 'visible', 'important');
                el.style.setProperty('opacity', '1', 'important');
                el.removeAttribute('aria-hidden');
            }
        });
        var wrap = videoEl.parentElement &&
            videoEl.parentElement.classList.contains('proctorlink-video-wrap') ?
            videoEl.parentElement : videoEl;
        if (shouldShowStudentVideoPreview(enable)) {
            wrap.classList.remove('quizproctoring-video-offscreen');
            videoEl.classList.remove('quizproctoring-video-offscreen');
            wrap.style.setProperty('z-index', '10000001', 'important');
            videoEl.style.setProperty('z-index', '10000001', 'important');
        }
    }

    /**
     * @param {string} pathname
     * @return {boolean}
     */
    function isTransientQuizPath(pathname) {
        return /\/mod\/quiz\/(?:startattempt|processattempt)\.php$/i.test(pathname || '');
    }

    /**
     * @param {Location|URL|{search: string}} loc Window location
     * @return {number|null}
     */
    function parseAttemptIdFromLocation(loc) {
        try {
            var params = new URLSearchParams(loc.search || '');
            var id = params.get('attempt');
            return id ? parseInt(id, 10) : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * Moodle "Return to attempt" POSTs to bare attempt.php (params in hidden fields),
     * so the address bar often has no ?attempt= even though the page is valid.
     *
     * @return {number|null}
     */
    function parseAttemptIdFromDocument() {
        var el = document.querySelector(
            '#responseform input[name="attempt"], input[name="attempt"]'
        );
        if (!el || !el.value) {
            return null;
        }
        var id = parseInt(el.value, 10);
        return id ? id : null;
    }

    /**
     * @param {Location|URL|{search: string}} loc
     * @param {number|string|null} [fallback]
     * @return {number|null}
     */
    function resolveAttemptId(loc, fallback) {
        var fromUrl = parseAttemptIdFromLocation(loc);
        if (fromUrl) {
            return fromUrl;
        }
        var fromDom = parseAttemptIdFromDocument();
        if (fromDom) {
            return fromDom;
        }
        if (fallback !== null && fallback !== undefined && fallback !== '') {
            var id = parseInt(fallback, 10);
            return id ? id : null;
        }
        return null;
    }

    /**
     * Attempt id from the quiz iframe URL or its response form.
     *
     * Start attempt can land on attempt.php before ?attempt= is visible on the
     * parent, and Verify later must still open the camera from that id.
     *
     * @param {Location|URL|null} loc Iframe location when known
     * @param {HTMLIFrameElement|null} [iframe]
     * @param {number|string|null} [fallback]
     * @return {number|null}
     */
    function resolveAttemptIdFromQuizIframe(loc, iframe, fallback) {
        var fromLoc = loc ? parseAttemptIdFromLocation(loc) : null;
        if (fromLoc) {
            return fromLoc;
        }
        try {
            var frame = iframe || document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
            var doc = frame && frame.contentDocument;
            if (doc) {
                var el = doc.querySelector(
                    '#responseform input[name="attempt"], input[name="attempt"]'
                );
                if (el && el.value) {
                    var fromIframe = parseInt(el.value, 10);
                    if (fromIframe) {
                        return fromIframe;
                    }
                }
                if (!loc && frame.contentWindow && frame.contentWindow.location) {
                    fromLoc = parseAttemptIdFromLocation(frame.contentWindow.location);
                    if (fromLoc) {
                        return fromLoc;
                    }
                }
            }
        } catch (e) {
            // Ignore.
        }
        if (fallback !== null && fallback !== undefined && fallback !== '') {
            var id = parseInt(fallback, 10);
            return id ? id : null;
        }
        return null;
    }

    /**
     * Start the parent attempt camera if Start attempt is still waiting.
     *
     * @param {number|string|null} [attemptIdHint]
     * @param {Location|URL|null} [loc]
     * @param {HTMLIFrameElement|null} [iframe]
     * @return {void}
     */
    function startPendingLiveCameraFromPreflight(attemptIdHint, loc, iframe) {
        if (!pendingLiveStartFromPreflight || liveProctoringParentActive) {
            return;
        }
        var aid = resolveAttemptIdFromQuizIframe(
            loc || null,
            iframe || document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME),
            attemptIdHint
        );
        if (!aid) {
            return;
        }
        var start = pendingLiveStartFromPreflight;
        pendingLiveStartFromPreflight = null;
        start(aid);
    }

    /**
     * @param {Location} loc Window location
     * @return {number|null}
     */
    function parseCmidFromLocation(loc) {
        try {
            var params = new URLSearchParams(loc.search || '');
            var cmid = params.get('cmid');
            return cmid ? parseInt(cmid, 10) : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * @return {number|null}
     */
    function parseCmidFromDocument() {
        var el = document.querySelector('#responseform input[name="cmid"], input[name="cmid"]');
        if (!el || !el.value) {
            return null;
        }
        var id = parseInt(el.value, 10);
        return id ? id : null;
    }

    /**
     * @param {number|string|null} [fallback]
     * @return {number|null}
     */
    function resolveCmid(fallback) {
        var fromUrl = parseCmidFromLocation(window.location);
        if (fromUrl) {
            return fromUrl;
        }
        var fromDom = parseCmidFromDocument();
        if (fromDom) {
            return fromDom;
        }
        if (fallback !== null && fallback !== undefined && fallback !== '') {
            var id = parseInt(fallback, 10);
            return id ? id : null;
        }
        return null;
    }

    /**
     * Build a GET attempt URL with query params (needed for the shell iframe).
     *
     * @param {number} attemptId
     * @param {number|null} cmid
     * @return {string}
     */
    function buildAttemptShellUrl(attemptId, cmid) {
        var url = new URL(M.cfg.wwwroot + '/mod/quiz/attempt.php');
        url.searchParams.set('attempt', String(attemptId));
        if (cmid) {
            url.searchParams.set('cmid', String(cmid));
        }
        try {
            var pageParam = new URLSearchParams(window.location.search || '').get('page');
            if (pageParam === null || pageParam === '') {
                // Use thispage (current page). Do not fall back to #followingpage:
                // that is Moodle's next page and querySelector would pick it if it
                // appears first in the DOM, skipping a question after refresh.
                var pageEl = document.querySelector('input[name="thispage"]');
                if (pageEl && pageEl.value !== '') {
                    pageParam = pageEl.value;
                }
            }
            if (pageParam !== null && pageParam !== '' && Number(pageParam) >= 0) {
                url.searchParams.set('page', String(pageParam));
            }
        } catch (e) {
            // Ignore.
        }
        return url.toString();
    }

    /**
     * @param {Location} loc Iframe location
     * @return {boolean} true when this location was handled as attempt.php without attempt id
     */
    function trySyncParentAttemptIdFromIframe(loc) {
        var path = loc.pathname || '';
        if (!/\/mod\/quiz\/attempt\.php$/i.test(path) || parseAttemptIdFromLocation(loc)) {
            return false;
        }
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        var doc = iframe && iframe.contentDocument;
        var aid = null;
        var cmid = null;
        if (doc) {
            var aEl = doc.querySelector('#responseform input[name="attempt"], input[name="attempt"]');
            var cEl = doc.querySelector('#responseform input[name="cmid"], input[name="cmid"]');
            aid = aEl && aEl.value ? parseInt(aEl.value, 10) : null;
            cmid = cEl && cEl.value ? parseInt(cEl.value, 10) : null;
        }
        if (aid) {
            var built = new URL(buildAttemptShellUrl(aid, cmid));
            var target = built.pathname + built.search;
            if ((window.location.pathname + window.location.search) !== target) {
                window.history.replaceState(window.history.state, document.title, target);
            }
        }
        return true;
    }

    /**
     * @param {Location} loc Iframe location
     * @return {void}
     */
    function syncParentUrlFromIframeLocation(loc) {
        if (!loc || !loc.href || isProctorlinkQuizIframe()) {
            return;
        }
        try {
            var path = loc.pathname || '';
            if (!isAttemptOrSummaryPath(path)) {
                return;
            }
            if (trySyncParentAttemptIdFromIframe(loc)) {
                return;
            }
            if (/\/mod\/quiz\/attempt\.php$/i.test(window.location.pathname || '') &&
                    !parseAttemptIdFromLocation(window.location)) {
                return;
            }
            var newUrl = path + (loc.search || '') + (loc.hash || '');
            if (window.location.pathname === path && window.location.search === (loc.search || '')) {
                return;
            }
            window.history.replaceState(window.history.state, document.title, newUrl);
        } catch (e) {
            // Ignore.
        }
    }

    /**
     * @param {Element} link
     * @param {string} href
     * @param {Location} winLocation
     * @return {boolean}
     */
    function isSamePageQuizNavLink(link, href, winLocation) {
        if (!link || !href || !winLocation) {
            return false;
        }
        if (href.charAt(0) === '#') {
            return true;
        }
        if (link.classList && link.classList.contains('thispage')) {
            return true;
        }
        if (href.indexOf('#question-') === -1) {
            return false;
        }
        try {
            var dest = new URL(href, winLocation.href);
            return dest.pathname === winLocation.pathname && dest.search === winLocation.search;
        } catch (e) {
            return false;
        }
    }

    /**
     * Compare attempt URLs ignoring cache-bust params.
     *
     * @param {string} a
     * @param {string} b
     * @return {boolean}
     */
    function sameAttemptShellUrl(a, b) {
        if (!a || !b || a === 'about:blank' || b === 'about:blank') {
            return false;
        }
        try {
            var ua = new URL(a, window.location.href);
            var ub = new URL(b, window.location.href);
            ua.searchParams.delete('_pls');
            ub.searchParams.delete('_pls');
            return ua.pathname === ub.pathname && ua.search === ub.search;
        } catch (e) {
            return false;
        }
    }

    /**
     * Load a URL into the quiz iframe without bouncing through about:blank
     * (about:blank aborts in-flight Moodle AMD/jQuery and causes RequireJS scripterror).
     *
     * @param {HTMLIFrameElement} iframe
     * @param {string} url
     * @param {{force: boolean}} [options]
     * @return {boolean} true when src was changed
     */
    function forceQuizIframeToUrl(iframe, url, options) {
        if (!iframe || !url) {
            return false;
        }
        var currentSrc = iframe.getAttribute('src') || '';
        if (!(options && options.force) && currentSrc && currentSrc !== 'about:blank' &&
                sameAttemptShellUrl(currentSrc, url)) {
            return false;
        }
        iframe.src = url;
        return true;
    }

    /**
     * @return {HTMLIFrameElement}
     */
    function ensureQuizAttemptIframe() {
        var iframe = document.querySelector('iframe[name="' + QUIZ_ATTEMPT_IFRAME_NAME + '"]');
        if (iframe) {
            return iframe;
        }
        // The previous frame is gone, so a watcher bound to it cannot see this one.
        quizIframeWatchStarted = false;
        if (quizIframeWatchTimer) {
            clearInterval(quizIframeWatchTimer);
            quizIframeWatchTimer = null;
        }
        iframe = document.createElement('iframe');
        iframe.name = QUIZ_ATTEMPT_IFRAME_NAME;
        iframe.id = QUIZ_ATTEMPT_IFRAME_NAME;
        iframe.className = 'proctorlink-quiz-attempt-iframe';
        iframe.setAttribute('allow', 'camera; microphone; autoplay; fullscreen');
        iframe.setAttribute('title', 'Quiz attempt');
        iframe.style.cssText = 'position:fixed;left:-9999px;top:0;width:1px;height:1px;border:0;opacity:0;';
        document.body.appendChild(iframe);
        return iframe;
    }

    /**
     * Hide Moodle chrome once the attempt iframe is ready to cover the viewport.
     *
     * @return {void}
     */
    function hideAttemptPageChrome() {
        ['page', 'page-header', 'page-navbar', 'page-footer', 'nav-drawer',
            'theme_boost-drawers-blocks', 'theme_boost-drawers-courseindex',
            'theme_boost-drawers-primary'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) {
                el.style.display = 'none';
                el.dataset.proctorlinkHidden = '1';
            }
        });
        document.querySelectorAll(
            '.navbar.fixed-top, .drawer, .drawer-toggler, [data-region="fixed-drawer"]'
        ).forEach(function(el) {
            el.style.display = 'none';
            el.dataset.proctorlinkHidden = '1';
        });
    }

    /**
     * Disable Boost #page.drawers margin animation on the parent shell only.
     * Do not force overflow-y:scroll on the parent (conflicts with shell overflow:hidden).
     *
     * @return {void}
     */
    function freezeParentShellDrawerTransition() {
        var page = document.getElementById('page');
        if (page) {
            page.style.setProperty('transition', 'none', 'important');
        }
    }

    /**
     * Disable Boost #page.drawers margin animation and keep scrollbar space stable
     * inside the quiz iframe (prevents left/right slide glitches).
     *
     * @param {Document} [doc]
     * @return {void}
     */
    function freezeQuizPageDrawerTransition(doc) {
        var root = doc || document;
        if (root === document && !isProctorlinkQuizIframe()) {
            freezeParentShellDrawerTransition();
            return;
        }
        var html = root.documentElement;
        if (html) {
            html.classList.add('proctorlink-quiz-iframe');
            html.style.setProperty('scrollbar-gutter', 'stable');
        }
        if (root.body) {
            root.body.classList.add('proctorlink-quiz-iframe');
            root.body.style.setProperty('scrollbar-gutter', 'stable');
        }
        var page = root.getElementById('page');
        if (page) {
            page.style.setProperty('transition', 'none', 'important');
        }
    }

    /**
     * Size the quiz iframe to the visual viewport so it matches top-level pages
     * (summary / parent attempt) and does not sit ~scrollbar-width narrower.
     *
     * @param {HTMLIFrameElement} [iframe]
     * @return {void}
     */
    function sizeQuizAttemptIframeToViewport(iframe) {
        var el = iframe || document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        if (!el) {
            return;
        }
        var w = window.innerWidth || document.documentElement.clientWidth;
        var h = window.innerHeight || document.documentElement.clientHeight;
        el.style.cssText = 'position:fixed;top:0;left:0;width:' + w +
            'px;height:' + h + 'px;border:0;z-index:1000;background:#fff;';
    }

    /**
     * @return {void}
     */
    function activateAttemptShell() {
        var firstActivate = !document.body.classList.contains('proctorlink-attempt-shell');
        freezeQuizPageDrawerTransition(document);
        document.body.classList.remove('proctorlink-shell-preparing');
        document.body.classList.add('proctorlink-attempt-shell');
        var quizIframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        if (quizIframe) {
            sizeQuizAttemptIframeToViewport(quizIframe);
            try {
                freezeQuizPageDrawerTransition(quizIframe.contentDocument);
            } catch (e) {
                // Ignore.
            }
        }
        hideAttemptPageChrome();
        syncQuizLockForScreenShare();
        $('.mod_quiz_preflight_popup').hide();
        if (firstActivate) {
            $('.modal-backdrop, .yui3-widget-mask').remove();
            $('body').removeClass('modal-open');
            document.body.style.paddingRight = '';
            $('.modal.show').removeClass('show').css('display', 'none');
            cleanupModalBackdrop();
            if (!window.__proctorlinkShellResizeBound) {
                window.__proctorlinkShellResizeBound = true;
                window.addEventListener('resize', function() {
                    if (document.body.classList.contains('proctorlink-attempt-shell')) {
                        sizeQuizAttemptIframeToViewport();
                    }
                });
            }
        }
        hideQuizIframeLoading();
    }

    /**
     * True when the quiz iframe has finished loading an attempt page.
     *
     * @param {HTMLIFrameElement} iframe
     * @return {boolean}
     */
    function isQuizIframeAttemptReady(iframe) {
        try {
            var doc = iframe && iframe.contentDocument;
            var path = iframe.contentWindow.location.pathname || '';
            return Boolean(
                doc &&
                /\/mod\/quiz\/attempt\.php$/i.test(path) &&
                doc.getElementById('responseform')
            );
        } catch (e) {
            return false;
        }
    }

    /**
     * Undo a failed shell reveal so the already-rendered parent attempt stays usable.
     *
     * @return {void}
     */
    function abortAttemptShellReveal() {
        document.body.classList.remove('proctorlink-shell-preparing');
        document.body.classList.remove('proctorlink-attempt-shell');
        hideQuizIframeLoading();
        document.querySelectorAll('[data-proctorlink-hidden]').forEach(function(el) {
            el.style.display = '';
            delete el.dataset.proctorlinkHidden;
        });
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        if (iframe) {
            iframe.style.cssText =
                'position:fixed;left:-9999px;top:0;width:1px;height:1px;border:0;opacity:0;';
        }
    }

    /**
     * Parent already rendered the attempt (e.g. Return to attempt POST). Keep it
     * visible until the shell iframe is ready, then swap — never use an opaque
     * cover here (that shows a blank page during the transition).
     *
     * @param {HTMLIFrameElement} iframe
     * @param {string} shellUrl
     * @return {void}
     */
    function prepareAndRevealAttemptShell(iframe, shellUrl) {
        if (!iframe || !shellUrl) {
            return;
        }
        iframe.dataset.proctorlinkSrcSet = '1';
        quizAttemptSeenInIframe = true;

        if (isQuizIframeAttemptReady(iframe)) {
            activateAttemptShell();
            return;
        }

        freezeQuizPageDrawerTransition(document);
        document.body.classList.add('proctorlink-shell-preparing');
        var revealed = false;
        var reveal = function() {
            if (revealed || !isQuizIframeAttemptReady(iframe)) {
                return;
            }
            revealed = true;
            activateAttemptShell();
        };

        iframe.addEventListener('load', reveal);
        forceQuizIframeToUrl(iframe, shellUrl, {force: true});
        window.setTimeout(reveal, 300);
        window.setTimeout(function() {
            if (!revealed) {
                abortAttemptShellReveal();
            }
        }, 8000);
    }

    /**
     * @return {void}
     */
    function removeQuizAttemptIframe() {
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        if (iframe && iframe.parentNode) {
            iframe.parentNode.removeChild(iframe);
        }
    }

    /**
     * Recover from bfcache / SEB exit leaving shell + spinner without a quiz iframe.
     *
     * @return {void}
     */
    function resetStaleProctorlinkShellState() {
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        var overlay = document.getElementById('proctorlink-quiz-loading');
        var loadingVisible = overlay && overlay.classList.contains('is-visible');
        var shellActive = document.body.classList.contains('proctorlink-attempt-shell');
        if (!shellActive && !loadingVisible) {
            return;
        }
        if (!iframe || leavingAttemptShell) {
            stopLiveProctoringMedia();
            leavingAttemptShell = false;
            return;
        }
        if (loadingVisible) {
            try {
                var path = iframe.contentWindow.location.pathname || '';
                if (!/\/mod\/quiz\/attempt\.php$/i.test(path)) {
                    stopLiveProctoringMedia();
                    leavingAttemptShell = false;
                }
            } catch (e) {
                stopLiveProctoringMedia();
                leavingAttemptShell = false;
            }
        }
    }

    /**
     * Loading overlay stayed up but the quiz iframe never reached attempt.php.
     *
     * @return {void}
     */
    /**
     * Path of the quiz frame, or empty when it cannot be read.
     *
     * @param {HTMLIFrameElement} iframe
     * @return {string}
     */
    function quizIframePath(iframe) {
        try {
            return (iframe && iframe.contentWindow && iframe.contentWindow.location.pathname) || '';
        } catch (e) {
            return '';
        }
    }

    /**
     * True while Start attempt's response has not arrived yet.
     *
     * about:blank is the frame before the POST is answered. startattempt.php
     * is the POST itself. A finished copy of that form means the server showed
     * the dialog again, which is not still loading.
     *
     * @param {HTMLIFrameElement} iframe
     * @return {boolean}
     */
    function quizIframeStartPending(iframe) {
        if (!iframe) {
            return false;
        }
        var href = '';
        try {
            href = iframe.contentWindow.location.href || '';
        } catch (e) {
            return true;
        }
        if (!href || href === 'about:blank') {
            return true;
        }
        var path = quizIframePath(iframe);
        if (!isTransientQuizPath(path)) {
            return false;
        }
        try {
            var doc = iframe.contentDocument;
            if (doc && doc.readyState === 'complete' && doc.getElementById('id_submitbutton')) {
                return false;
            }
        } catch (e) {
            return true;
        }
        return true;
    }

    /**
     * Loading overlay stayed up but the quiz frame is not an attempt page yet.
     *
     * Do not remove the frame here. The attempt page is one slow response, and
     * removing the frame cancels it. The student then sees the photo dialog
     * again, and a second click has nothing left watching for the quiz.
     *
     * @return {void}
     */
    function recoverFromStuckQuizLoading() {
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        if (iframe && isQuizIframeAttemptReady(iframe)) {
            quizStartLoadWaits = 0;
            activateAttemptShell();
            // The shell is already showing this question. The cover has been up
            // since Next or Previous, and the address never moved, so the save
            // did not leave the page. Drop the cover instead of leaving it up.
            if (document.body.classList.contains('proctorlink-attempt-shell')) {
                hideQuizIframeLoading();
            }
            // create-session can hold the iframe past the first overlay timeout.
            // Activating the shell here used to skip the preflight camera hand-off.
            startPendingLiveCameraFromPreflight(null, null, iframe);
            return;
        }
        if (iframe && /\/mod\/quiz\/attempt\.php$/i.test(quizIframePath(iframe))) {
            quizStartLoadWaits = 0;
            activateAttemptShell();
            startPendingLiveCameraFromPreflight(null, null, iframe);
            return;
        }
        if (quizIframeStartPending(iframe) && quizStartLoadWaits < 2) {
            quizStartLoadWaits += 1;
            showQuizIframeLoading(true);
            return;
        }
        quizStartLoadWaits = 0;
        hideQuizIframeLoading();
    }

    /**
     * Tear down media/iframe without restoring parent chrome (used while an opaque
     * leave cover is showing so summary/review navigation never flashes attempt UI).
     *
     * @return {void}
     */
    function teardownProctoringForLeaveNavigation() {
        liveProctoringParentActive = false;
        window.proctorlinkLiveAudioParent = false;
        pendingLiveStartFromPreflight = null;
        attemptMediaResume = null;
        liveProctorPollingResume = null;
        pausedStudentIframeSrc = null;
        quizAttemptSeenInIframe = false;
        resetParentMediaHandoff();
        if (quizIframeWatchTimer) {
            clearInterval(quizIframeWatchTimer);
            quizIframeWatchTimer = null;
        }
        quizIframeWatchStarted = false;
        stopLiveIframeProctorImageCapture();
        stopLocalProctorImageCapture();
        proctorCaptureInFlight = false;
        if (localMediaStream) {
            try {
                localMediaStream.getTracks().forEach(function(track) {
                    track.stop();
                });
            } catch (e) {
                // Ignore.
            }
            localMediaStream = null;
        }
        $('.student-iframe-container').remove();
        var videoEl = typeof getAttemptVideoElement === 'function' ? getAttemptVideoElement() : null;
        if (videoEl && videoEl.srcObject) {
            try {
                videoEl.srcObject.getTracks().forEach(function(track) {
                    track.stop();
                });
            } catch (e) {
                // Ignore.
            }
            videoEl.srcObject = null;
        }
        removeQuizAttemptIframe();
    }

    /**
     * @return {void}
     */
    function stopLiveProctoringMedia() {
        teardownProctoringForLeaveNavigation();
        document.querySelectorAll('[data-proctorlink-hidden]').forEach(function(el) {
            el.style.display = '';
            delete el.dataset.proctorlinkHidden;
        });
        document.body.classList.remove('proctorlink-attempt-shell');
        document.body.classList.remove('proctorlink-shell-preparing');
        document.body.classList.remove('proctorlink-on-summary');
        document.body.classList.remove('proctorlink-on-view');
        hideQuizIframeLoading();
        $('#proctorlink-quiz-loading').remove();
    }

    /**
     * Show an opaque white cover so shell teardown cannot flash the parent attempt.
     *
     * @return {void}
     */
    function showOpaqueLeaveCover() {
        if (quizIframeLoadingShowTimer) {
            window.clearTimeout(quizIframeLoadingShowTimer);
            quizIframeLoadingShowTimer = null;
        }
        var overlay = ensureQuizIframeLoadingOverlay();
        overlay.classList.add('is-visible');
        overlay.classList.add('is-leaving');
    }

    /**
     * @param {string} href
     * @return {void}
     */
    function leaveAttemptShellTo(href) {
        if (leavingAttemptShell) {
            return;
        }
        leavingAttemptShell = true;
        window.__proctorlinkAllowUnload = true;
        var dest = null;
        try {
            dest = new URL(href, window.location.href);
        } catch (e) {
            // Ignore.
        }

        var isHttp = !dest || dest.protocol === 'http:' || dest.protocol === 'https:';
        var sameDocument = false;
        if (dest && isHttp) {
            sameDocument = dest.pathname === window.location.pathname &&
                dest.search === window.location.search;
        }
        var replaceHistory = false;
        if (dest && isHttp) {
            replaceHistory = /\/mod\/quiz\/(?:review|view)\.php$/i.test(dest.pathname || '');
        }

        var finishLeave = function() {
            showOpaqueLeaveCover();
            if (!isHttp || sameDocument) {
                teardownProctoringForLeaveNavigation();
                if (!isHttp) {
                    navigateTop(href);
                    return;
                }
                window.onbeforeunload = null;
                window.location.reload();
                return;
            }

            teardownProctoringForLeaveNavigation();
            navigateTop(href, {replace: replaceHistory});
        };

        showOpaqueLeaveCover();
        var leaveStarted = false;
        var runFinishLeaveOnce = function() {
            if (leaveStarted) {
                return;
            }
            leaveStarted = true;
            finishLeave();
        };
        var flushTimeout = window.setTimeout(runFinishLeaveOnce, 8000);
        var pendingStop = window.__proctorlinkCameraStopping;
        var flushChain = Promise.resolve(pendingStop).catch(function() {
            return null;
        }).then(function() {
            return flushProctorlinkAudioUpload(true);
        });
        flushChain.then(function() {
            window.clearTimeout(flushTimeout);
            runFinishLeaveOnce();
            return null;
        }).catch(function() {
            window.clearTimeout(flushTimeout);
            runFinishLeaveOnce();
        });
    }

    /**
     * Fill overlay with Moodle core/loading (theme-overridable) once.
     *
     * @param {HTMLElement} overlay
     * @return {void}
     */
    function fillQuizLoadingOverlayContent(overlay) {
        if (!overlay || overlay.dataset.proctorlinkLoadingFilled === '1') {
            return;
        }
        overlay.dataset.proctorlinkLoadingFilled = '1';
        require(['core/templates'], function(Templates) {
            Templates.render('quizaccess_quizproctoring/quiz_loading', {})
                .then(function(html) {
                    if (overlay.isConnected) {
                        overlay.innerHTML = html;
                    }
                    return null;
                })
                .catch(function() {
                    if (!overlay.isConnected) {
                        return;
                    }
                    overlay.innerHTML =
                        '<div class="proctorlink-quiz-loading-inner d-flex flex-column ' +
                        'align-items-center justify-content-center">' +
                        '<div class="spinner-border text-primary" role="status">' +
                        '<span class="visually-hidden sr-only">Loading</span></div></div>';
                });
        });
    }

    /**
     * Theme-compatible full-page loading overlay (Moodle core/loading inside).
     *
     * @return {HTMLElement}
     */
    function ensureQuizIframeLoadingOverlay() {
        var overlay = document.getElementById('proctorlink-quiz-loading');
        if (overlay) {
            fillQuizLoadingOverlayContent(overlay);
            return overlay;
        }
        overlay = document.createElement('div');
        overlay.id = 'proctorlink-quiz-loading';
        overlay.className = 'proctorlink-quiz-loading';
        overlay.setAttribute('role', 'status');
        overlay.setAttribute('aria-live', 'polite');
        overlay.setAttribute('aria-busy', 'true');
        overlay.innerHTML =
            '<div class="proctorlink-quiz-loading-inner d-flex flex-column ' +
            'align-items-center justify-content-center">' +
            '<div class="spinner-border text-primary" role="status">' +
            '<span class="visually-hidden sr-only">Loading</span></div></div>';
        document.body.appendChild(overlay);
        fillQuizLoadingOverlayContent(overlay);
        return overlay;
    }

    /**
     * Soft loading overlay for in-shell quiz navigations.
     * Use immediate=true for Next/Previous/Back/Finish so processattempt white
     * never flashes; delayed for less critical cases.
     *
     * @param {boolean} [immediate]
     * @return {void}
     */
    function showQuizIframeLoading(immediate) {
        if (quizIframeLoadingShowTimer) {
            window.clearTimeout(quizIframeLoadingShowTimer);
            quizIframeLoadingShowTimer = null;
        }
        var reveal = function() {
            var overlay = ensureQuizIframeLoadingOverlay();
            overlay.classList.remove('is-leaving');
            overlay.classList.add('is-visible');
        };
        if (immediate) {
            reveal();
        } else {
            quizIframeLoadingShowTimer = window.setTimeout(function() {
                quizIframeLoadingShowTimer = null;
                reveal();
            }, 180);
        }
        if (quizIframeLoadingHideTimer) {
            window.clearTimeout(quizIframeLoadingHideTimer);
        }
        quizIframeLoadingHideTimer = window.setTimeout(function() {
            quizIframeLoadingHideTimer = null;
            recoverFromStuckQuizLoading();
        }, 8000);
    }

    /**
     * @return {void}
     */
    function hideQuizIframeLoading() {
        if (quizIframeLoadingShowTimer) {
            window.clearTimeout(quizIframeLoadingShowTimer);
            quizIframeLoadingShowTimer = null;
        }
        if (quizIframeLoadingHideTimer) {
            window.clearTimeout(quizIframeLoadingHideTimer);
            quizIframeLoadingHideTimer = null;
        }
        var overlay = document.getElementById('proctorlink-quiz-loading');
        if (overlay) {
            overlay.classList.remove('is-visible');
            overlay.classList.remove('is-leaving');
        }
    }

    if (!window.__proctorlinkLoadingPageshowBound) {
        window.__proctorlinkLoadingPageshowBound = true;
        window.addEventListener('pageshow', function(event) {
            resetStaleProctorlinkShellState();
            if (!document.body.classList.contains('proctorlink-attempt-shell')) {
                hideQuizIframeLoading();
                $('#proctorlink-quiz-loading').remove();
                return;
            }
            if (event && event.persisted &&
                    /\/mod\/quiz\/attempt\.php$/i.test(window.location.pathname || '') &&
                    resolveAttemptId(window.location)) {
                leavingAttemptShell = false;
                hideQuizIframeLoading();
                var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
                if (iframe) {
                    try {
                        forceQuizIframeToUrl(iframe, buildAttemptShellUrl(
                            resolveAttemptId(window.location),
                            resolveCmid()
                        ), {force: true});
                    } catch (e) {
                        // Ignore.
                    }
                }
            }
        });
    }

    /**
     * True when the click opens a new tab/window (Ctrl/Cmd/Shift/middle-click/_blank)
     * so the current attempt iframe will not navigate.
     *
     * @param {MouseEvent} e
     * @param {Element} [link]
     * @return {boolean}
     */
    function isModifiedNavigationClick(e, link) {
        if (!e) {
            return false;
        }
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
            return true;
        }
        if (e.button === 1 || e.which === 2) {
            return true;
        }
        if (link) {
            var target = (link.getAttribute('target') || '').toLowerCase();
            if (target === '_blank' || target === '_new') {
                return true;
            }
        }
        return false;
    }

    /**
     * Show the quiz iframe loader when a link leaves the current page.
     *
     * @param {MouseEvent} e Click event
     * @param {HTMLAnchorElement} link Clicked link
     * @param {Window} win Quiz iframe window
     * @return {void}
     */
    function handleQuizIframeNavLinkClick(e, link, win) {
        if (isModifiedNavigationClick(e, link)) {
            return;
        }
        var href = link.getAttribute('href') || '';
        if (isSamePageQuizNavLink(link, href, win.location)) {
            return;
        }
        if (!href || href.charAt(0) === '#' ||
                (href.indexOf(':') !== -1 && !/^(https?:|\/|\.\/|\.\.\/)/i.test(href))) {
            return;
        }
        try {
            var linkUrl = new URL(href, win.location.href);
            if (isAttemptOrSummaryPath(linkUrl.pathname)) {
                if (isSummaryPath(linkUrl.pathname) || isViewPath(linkUrl.pathname)) {
                    disconnectLivePublisherNow();
                }
                showQuizIframeLoading(true);
                return;
            }
        } catch (err) {
            // Fall through.
        }
        showQuizIframeLoading(true);
    }

    /**
     * Show the quiz iframe loader for Next, Previous, and other submits.
     *
     * @param {MouseEvent} e Click event
     * @param {HTMLElement} submit Clicked submit control
     * @return {void}
     */
    function handleQuizIframeNavSubmitClick(e, submit) {
        if (isModifiedNavigationClick(e, submit)) {
            return;
        }
        if (submit.closest('.modal, [data-region="modal-container"], .moodle-dialogue')) {
            return;
        }
        var navForm = submit.form || (submit.closest && submit.closest('form'));
        if (navForm) {
            var formTarget = (navForm.getAttribute('target') || '').toLowerCase();
            if (!formTarget || formTarget === '_top' || formTarget === '_parent') {
                navForm.setAttribute('target', '_self');
                navForm.target = '_self';
            }
        }
        // Confirmation must stay visible. Never match translated labels.
        var submitForm = submit.form || (submit.closest && submit.closest('form'));
        if (isSummaryFinishControl(submit, submitForm)) {
            return;
        }
        showQuizIframeLoading(true);
    }

    /**
     * @param {HTMLIFrameElement} iframe
     * @return {void}
     */
    function bindQuizIframeLoadingIndicator(iframe) {
        if (!iframe || iframe.dataset.proctorlinkLoadingBound === '1') {
            return;
        }
        iframe.dataset.proctorlinkLoadingBound = '1';
        ensureQuizIframeLoadingOverlay();

        var bindInside = function() {
            try {
                var win = iframe.contentWindow;
                var doc = iframe.contentDocument;
                if (!win || !doc) {
                    return;
                }
                var path = (win.location && win.location.pathname) || '';
                if (isAttemptOrSummaryPath(path)) {
                    freezeQuizPageDrawerTransition(doc);
                    hideQuizIframeLoading();
                }
                win.addEventListener('beforeunload', function() {
                    var cur = (win.location && win.location.pathname) || '';
                    if (isAttemptOrSummaryPath(cur)) {
                        return;
                    }
                    showQuizIframeLoading();
                });
                win.addEventListener('pageshow', function() {
                    if (/\/mod\/quiz\/attempt\.php$/i.test(
                            (win.location && win.location.pathname) || ''
                    )) {
                        resumeParentCameraKeepShell();
                    }
                });

                doc.addEventListener('click', function(e) {
                    var link = e.target.closest && e.target.closest('a[href]');
                    var submit = e.target.closest && e.target.closest(
                        'button[type="submit"], input[type="submit"], button[name="next"], button[name="previous"]'
                    );
                    if (link) {
                        handleQuizIframeNavLinkClick(e, link, win);
                        return;
                    }
                    if (submit) {
                        handleQuizIframeNavSubmitClick(e, submit);
                    }
                }, true);
                doc.addEventListener('auxclick', function(e) {
                    if (e.button === 1) {
                        e.stopPropagation();
                    }
                }, true);
                doc.addEventListener('submit', function(e) {
                    try {
                        var form = e.target;
                        var action = (form && form.getAttribute('action')) || '';
                        var actionPath = action ? (new URL(action, win.location.href)).pathname : '';
                        var onSummary = isSummaryPath((win.location && win.location.pathname) || path);
                        if (onSummary && isSummaryFinishAttemptForm(form) &&
                                form.dataset.proctorlinkAudioFlushed !== '1') {
                            e.preventDefault();
                            e.stopPropagation();
                            e.stopImmediatePropagation();
                            flushAudioThenSubmitSummaryForm(form);
                            return;
                        }
                        if (/\/mod\/quiz\/(?:attempt|summary|processattempt)\.php$/i.test(actionPath) ||
                                isAttemptOrSummaryPath(path)) {
                            if (isSummaryPath(actionPath)) {
                                disconnectLivePublisherNow();
                            }
                            if (form && form.closest &&
                                    form.closest('.modal, [data-region="modal-container"], .moodle-dialogue')) {
                                showQuizIframeLoading(true);
                                return;
                            }
                            showQuizIframeLoading(true);
                            return;
                        }
                    } catch (err) {
                        // Ignore.
                    }
                    showQuizIframeLoading(true);
                }, true);
            } catch (e) {
                // Ignore.
            }
        };

        iframe.addEventListener('load', bindInside);
        if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete') {
            bindInside();
        }
    }

    /**
     * @param {HTMLIFrameElement} iframe
     * @param {{onAttempt: Function, onLeave: Function}} options
     * @return {void}
     */
    function watchQuizAttemptIframe(iframe, options) {
        if (quizIframeWatchStarted || !iframe) {
            return;
        }
        quizIframeWatchStarted = true;
        bindQuizIframeLoadingIndicator(iframe);
        var lastHref = '';
        var check = function() {
            try {
                var win = iframe.contentWindow;
                if (!win) {
                    return;
                }
                var loc = win.location;
                var href = loc.href;
                if (!href || href === 'about:blank') {
                    return;
                }
                if (href === lastHref) {
                    var overlay = document.getElementById('proctorlink-quiz-loading');
                    var waiting = overlay && overlay.classList.contains('is-visible');
                    var preparing = document.body.classList.contains('proctorlink-shell-preparing');
                    var shellUp = document.body.classList.contains('proctorlink-attempt-shell');
                    // Next and Previous raise the cover before the address moves.
                    // This document is still the question being left. Taking the
                    // cover down here shows that question again, and the real
                    // page only arrives when the save finishes.
                    if (!shellUp && (waiting || preparing) && isQuizIframeAttemptReady(iframe)) {
                        quizStartLoadWaits = 0;
                        activateAttemptShell();
                        hideQuizIframeLoading();
                        startPendingLiveCameraFromPreflight(null, loc, iframe);
                        return;
                    }
                    if (waiting && isTransientQuizPath(loc.pathname || '') &&
                            !quizIframeStartPending(iframe)) {
                        quizStartLoadWaits = 0;
                        hideQuizIframeLoading();
                    }
                    return;
                }
                lastHref = href;
                var path = loc.pathname || '';
                if (isTransientQuizPath(path)) {
                    // The server sent the photo dialog again. Waiting out the
                    // overlay only hides that, because this frame is off-screen.
                    if (!quizIframeStartPending(iframe)) {
                        quizStartLoadWaits = 0;
                        hideQuizIframeLoading();
                        return;
                    }
                    showQuizIframeLoading(true);
                    return;
                }
                if (isSummaryPath(path) || isViewPath(path)) {
                    quizAttemptSeenInIframe = true;
                    syncAttemptVideoForIframePath(path);
                    syncParentUrlFromIframeLocation(loc);
                    hideQuizIframeLoading();
                    return;
                }
                if (isReviewPath(path)) {
                    quizAttemptSeenInIframe = true;
                    showOpaqueLeaveCover();
                    if (typeof options.onLeave === 'function') {
                        options.onLeave(href);
                    }
                    return;
                }
                if (/\/mod\/quiz\/attempt\.php$/i.test(path)) {
                    quizAttemptSeenInIframe = true;
                    syncAttemptVideoForIframePath(path);
                    syncParentUrlFromIframeLocation(loc);
                    if (typeof options.onAttempt === 'function') {
                        options.onAttempt(loc);
                    }
                    hideQuizIframeLoading();
                    return;
                }
                if (quizAttemptSeenInIframe && typeof options.onLeave === 'function') {
                    options.onLeave(href);
                }
            } catch (e) {
                // Ignore.
            }
        };
        if (quizIframeWatchTimer) {
            clearInterval(quizIframeWatchTimer);
        }
        iframe.addEventListener('load', check);
        quizIframeWatchTimer = setInterval(check, 400);
    }

    /**
     * True when the event is inside a quiz question that uses drag/drop or ordering.
     *
     * @param {Event} event
     * @return {boolean}
     */
    function isQuizQuestionInteractionTarget(event) {
        var el = event && event.target;
        if (!el || !el.closest) {
            return false;
        }
        return Boolean(el.closest(
            '.que, .formulation, .ablock, .answer, ' +
            '.draghome, .drag, .drop, .dropzone, .droparea, .dropreplace, ' +
            '.qtype_ddwtos, .qtype_ddimageortext, .qtype_ddmarker, ' +
            '.qtype_ordering, .sortable, .ui-sortable, .ui-draggable, .ui-droppable, ' +
            '[data-drag], [draggable="true"]'
        ));
    }

    /**
     * Block copy/paste and context menu. Do not cancel question drag/drop.
     *
     * @return {void}
     */
    function installQuizInteractionLocks() {
        document.addEventListener('keydown', function(event) {
            if ((event.ctrlKey || event.metaKey) && (event.key === 'c' || event.key === 'v')) {
                event.preventDefault();
            }
            if (event.altKey && (event.code === 'Space' || event.key === ' ' || event.key === 'Spacebar')) {
                event.preventDefault();
                event.stopPropagation();
            }
        });
        document.addEventListener('dragstart', function(event) {
            if (isQuizQuestionInteractionTarget(event)) {
                return;
            }
            event.preventDefault();
        }, true);
        document.addEventListener('drop', function(event) {
            if (isQuizQuestionInteractionTarget(event)) {
                return;
            }
            event.preventDefault();
        }, true);
        document.addEventListener('contextmenu', function(event) {
            if (isQuizQuestionInteractionTarget(event)) {
                return;
            }
            event.preventDefault();
        });
    }

    /**
     * Sync remaining warning count from the server without resetting an in-progress
     * attempt back to the full threshold (e.g. after Back → Continue).
     *
     * @param {number|string} warnings Remaining warnings from PHP
     * @param {number|string|null} attemptid Current attempt id
     * @return {void}
     */
    function syncWarningThresholdFromServer(warnings, attemptid) {
        var serverLeft = Number(warnings);
        if (Number.isNaN(serverLeft)) {
            serverLeft = 0;
        }
        var prevAttempt = null;
        try {
            prevAttempt = JSON.parse(localStorage.getItem('proctorlinkWarningAttemptId'));
        } catch (e) {
            // Ignore.
        }
        var sameAttempt = attemptid && prevAttempt && Number(prevAttempt) === Number(attemptid);
        if (!sameAttempt) {
            localStorage.setItem('warningOriginalThreshold', JSON.stringify(serverLeft));
            localStorage.setItem('warningEmailCount', JSON.stringify(0));
        }
        // The server value is warnings still remaining, after alerts already
        // stored. Keeping a lower local number hid "2 warnings left" once that
        // copy had been cleared.
        localStorage.setItem('warningThreshold', JSON.stringify(serverLeft));
        if (attemptid) {
            localStorage.setItem('proctorlinkWarningAttemptId', JSON.stringify(Number(attemptid)));
        }
    }

    /**
     * True when the preflight form is being cancelled rather than started.
     *
     * @param {HTMLFormElement} form
     * @param {jQuery.Event|Event} [event]
     * @return {boolean}
     */
    function isPreflightCancelSubmit(form, event) {
        var submitter = null;
        if (event) {
            submitter = event.submitter || (event.originalEvent && event.originalEvent.submitter);
        }
        if (submitter && (submitter.id === 'id_cancel' || submitter.name === 'cancel')) {
            return true;
        }
        if (form && form.querySelector) {
            var cancelBtn = form.querySelector('#id_cancel, input[name="cancel"], button[name="cancel"]');
            if (cancelBtn && document.activeElement === cancelBtn) {
                return true;
            }
        }
        return false;
    }

    /**
     * Keep cancel on the parent page; do not send it into the attempt iframe.
     *
     * @param {HTMLFormElement} [form]
     * @return {void}
     */
    function restorePreflightFormTarget(form) {
        var el = form || document.getElementById('mod_quiz_preflight_form');
        if (el && (el.target === QUIZ_ATTEMPT_IFRAME_NAME ||
                el.getAttribute('target') === QUIZ_ATTEMPT_IFRAME_NAME)) {
            el.removeAttribute('target');
            el.target = '';
        }
    }

    /**
     * @param {Array} liveStartArgs
     * @return {void}
     */
    function setupPreflightLiveAttemptShell(liveStartArgs) {
        var iframe = ensureQuizAttemptIframe();

        pendingLiveStartFromPreflight = function(resolvedAttemptId) {
            if (liveProctoringParentActive) {
                return;
            }
            // Keep the identity-capture stream for the attempt. Stopping it and
            // reopening after /create-session (Verify later) left a gap where
            // getUserMedia often failed, so the quiz loaded with no camera.
            var keepStream = mediaStreamHasLiveVideo(localMediaStream);
            if (localMediaStream && !keepStream) {
                try {
                    localMediaStream.getTracks().forEach(function(track) {
                        track.stop();
                    });
                } catch (e) {
                    // Ignore.
                }
                localMediaStream = null;
                onlineWebcamSetupPromise = null;
            }
            $('#video').each(function() {
                if (!$(this).hasClass('quizaccess_quizproctoring-video')) {
                    try {
                        if (this.srcObject && !keepStream) {
                            this.srcObject.getTracks().forEach(function(track) {
                                track.stop();
                            });
                        }
                        this.srcObject = null;
                    } catch (e) {
                        // Ignore.
                    }
                    this.removeAttribute('id');
                    this.id = 'proctorlink-preflight-video';
                    $(this).hide();
                }
            });
            $('#canvas').each(function() {
                if ($(this).closest('.student-iframe-container').length === 0 &&
                        !$(this).parent().is('body')) {
                    this.removeAttribute('id');
                    this.id = 'proctorlink-preflight-canvas';
                    $(this).hide();
                }
            });
            $('#proctorlink-preflight-video, #proctorlink-preflight-canvas').hide();
            var launch = function() {
                if (liveProctoringParentActive) {
                    return;
                }
                var args = liveStartArgs.slice();
                args[1] = false;
                args[2] = true;
                args[3] = resolvedAttemptId;
                // The quiz iframe publishes the ticket after /create-session.
                // The preflight page did not have it yet.
                var held = window.__proctorlinkFrameUpload;
                if (held && held.token) {
                    while (args.length < 25) {
                        args.push(0);
                    }
                    args[25] = held.screenok || args[25] || 0;
                    args[26] = held.base || '';
                    args[27] = held.sessionid || '';
                    args[28] = held.token || '';
                    args[29] = held.direct ? 1 : 0;
                }
                init.apply(null, args);
            };
            var tries = 0;
            var launched = false;
            var waitForTicket = function() {
                if (liveProctoringParentActive && !launched) {
                    return;
                }
                var held = window.__proctorlinkFrameUpload;
                // Open the camera immediately. Verify later still polls for the
                // upload ticket; a missing ticket must not leave the preview dark.
                if (!launched) {
                    launch();
                    launched = true;
                    if (!directFrameUpload || frameUploadEnabled() || (held && held.token)) {
                        if (held && held.token) {
                            adoptHeldFrameUploadTicket();
                        }
                        if (!directFrameUpload || frameUploadEnabled()) {
                            return;
                        }
                    }
                } else if (adoptHeldFrameUploadTicket()) {
                    drainUploadQueue();
                    return;
                }
                if (!directFrameUpload || tries > 150) {
                    return;
                }
                tries += 1;
                window.setTimeout(waitForTicket, tries < 25 ? 200 : 500);
            };
            waitForTicket();
        };

        var retargetPreflightForm = function(form) {
            if (!form) {
                return;
            }
            resetVideoPositionToDefault();
            form.setAttribute('target', QUIZ_ATTEMPT_IFRAME_NAME);
            form.target = QUIZ_ATTEMPT_IFRAME_NAME;
            ensureQuizAttemptIframe();
        };

        $(document).off('click.proctorlinkShell submit.proctorlinkShell');
        $(document).on('click.proctorlinkShell', '#id_submitbutton', function(e) {
            // Sharing is required and has not happened. Posting now loads the
            // quiz behind a prompt the student has not answered, or the prompt
            // appears only after the load is given up.
            if (screenShareRequired && !screenShareGranted) {
                e.preventDefault();
                e.stopPropagation();
                showScreenShareGate();
                syncStartButtonForScreenShare();
                return;
            }
            retargetPreflightForm(this.form || $(this).closest('form')[0]);
            if (ASK_AUDIO && localMediaStream && !mediaStreamHasLiveAudio(localMediaStream) &&
                    !mediaStreamHasAudioTrack(localMediaStream) && !isIosPhone()) {
                ensureMicrophoneOnStream(localMediaStream).then(function(withAudio) {
                    localMediaStream = withAudio || localMediaStream;
                    return null;
                }).catch(function() {
                    return null;
                });
            }
            var frame = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
            if (frame && !quizIframeWatchStarted && preflightShellWatch) {
                watchQuizAttemptIframe(frame, preflightShellWatch);
            }
            quizStartLoadWaits = 0;
            showQuizIframeLoading();
        });

        $(document).on('submit.proctorlinkShell', 'form', function(e) {
            if (isPreflightCancelSubmit(this, e)) {
                restorePreflightFormTarget(this);
                hideQuizIframeLoading();
                return;
            }
            if ($(this).find('#id_submitbutton').length) {
                if (screenShareRequired && !screenShareGranted) {
                    e.preventDefault();
                    showScreenShareGate();
                    syncStartButtonForScreenShare();
                    return;
                }
                retargetPreflightForm(this);
                quizStartLoadWaits = 0;
                showQuizIframeLoading();
            }
        });

        preflightShellWatch = {
            onAttempt: function(loc) {
                quizStartLoadWaits = 0;
                activateAttemptShell();
                iframe.dataset.proctorlinkSrcSet = '1';
                syncParentUrlFromIframeLocation(loc);
                hideQuizIframeLoading();
                startPendingLiveCameraFromPreflight(liveStartArgs[3], loc, iframe);
            },
            onLeave: function(href) {
                leaveAttemptShellTo(href);
            }
        };
        watchQuizAttemptIframe(iframe, preflightShellWatch);
    }

    /**
     * @param {number|string|null} [attemptIdHint] Attempt id from PHP init (POST return may omit ?attempt=)
     * @param {number|string|null} [cmidHint] Course module id from PHP init
     * @return {HTMLIFrameElement|null}
     */
    function setupTopLevelAttemptShell(attemptIdHint, cmidHint) {
        if (isProctorlinkQuizIframe()) {
            return null;
        }
        if (isSummaryPath(window.location.pathname) ||
                isReviewPath(window.location.pathname) ||
                /\/mod\/quiz\/view\.php$/i.test(window.location.pathname || '')) {
            return null;
        }

        var attemptId = resolveAttemptId(window.location, attemptIdHint);
        var cmid = resolveCmid(cmidHint);

        if (/\/mod\/quiz\/attempt\.php$/i.test(window.location.pathname) && !attemptId) {
            window.__proctorlinkAllowUnload = true;
            if (cmid) {
                window.location.replace(M.cfg.wwwroot + '/mod/quiz/view.php?id=' + cmid);
            }
            return null;
        }

        leavingAttemptShell = false;
        resetStaleProctorlinkShellState();
        hideQuizIframeLoading();
        if (quizIframeWatchTimer) {
            clearInterval(quizIframeWatchTimer);
            quizIframeWatchTimer = null;
        }
        quizIframeWatchStarted = false;
        quizAttemptSeenInIframe = false;

        var iframe = ensureQuizAttemptIframe();
        var onAttemptPage = /\/mod\/quiz\/attempt\.php$/i.test(window.location.pathname);
        if (onAttemptPage && attemptId) {
            var shellUrl = buildAttemptShellUrl(attemptId, cmid);
            prepareAndRevealAttemptShell(iframe, shellUrl);
        } else if (document.body.classList.contains('proctorlink-attempt-shell')) {
            activateAttemptShell();
        }
        watchQuizAttemptIframe(iframe, {
            onAttempt: function() {
                activateAttemptShell();
                hideQuizIframeLoading();
            },
            onLeave: function(href) {
                leaveAttemptShellTo(href);
            }
        });
        return iframe;
    }

    var frontCameraGuardTimer = null;

    /**
     * Stop every track on a MediaStream.
     *
     * @param {MediaStream} stream
     * @return {void}
     */
    function stopMediaStream(stream) {
        if (!stream || !stream.getTracks) {
            return;
        }
        try {
            stream.getTracks().forEach(function(track) {
                try {
                    track.onended = null;
                } catch (e2) {
                    // Ignore.
                }
                track.stop();
            });
        } catch (e) {
            // Ignore.
        }
    }

    /**
     * @return {boolean}
     */
    function isAndroidPhone() {
        return /Android/i.test(navigator.userAgent || '');
    }

    /**
     * @return {boolean}
     */
    function isIosPhone() {
        var ua = navigator.userAgent || '';
        return /iPhone|iPad|iPod/i.test(ua) ||
            (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    }

    /**
     * @return {boolean}
     */
    function isPhoneCameraDevice() {
        return isAndroidPhone() || isIosPhone() ||
            (typeof ismobiledevice === 'function' && ismobiledevice());
    }

    /**
     * Drop any video tracks from a mic-only request. Some Android browsers
     * treat {audio: true} as "default camera + mic" and attach the rear lens.
     *
     * @param {MediaStream} stream
     * @return {void}
     */
    function stripVideoTracksFromStream(stream) {
        if (!stream || !stream.getVideoTracks) {
            return;
        }
        stream.getVideoTracks().forEach(function(track) {
            try {
                stream.removeTrack(track);
            } catch (e) {
                // Ignore.
            }
            try {
                track.stop();
            } catch (e2) {
                // Ignore.
            }
        });
    }

    var FRONT_CAMERA_STORAGE_KEY = 'proctorlinkFrontCameraId';

    /**
     * @param {string} label
     * @return {boolean}
     */
    function cameraLabelLooksRear(label) {
        var l = String(label || '').toLowerCase();
        if (!l) {
            return false;
        }
        if (/front|user|selfie/.test(l) && !/back|rear|environment/.test(l)) {
            return false;
        }
        return /facing[\s:_-]*(back|environment)|back camera|rear camera|\brear\b|\bback\b|environment/.test(l);
    }

    /**
     * @param {string} label
     * @return {boolean}
     */
    function cameraLabelLooksFront(label) {
        var l = String(label || '').toLowerCase();
        if (!l || cameraLabelLooksRear(l)) {
            return false;
        }
        return /front|user|face|selfie|facing[\s:_-]*(user|front)/.test(l);
    }

    /**
     * @return {string}
     */
    function getStoredFrontCameraId() {
        try {
            return localStorage.getItem(FRONT_CAMERA_STORAGE_KEY) || '';
        } catch (e) {
            return '';
        }
    }

    /**
     * @param {string} deviceId
     * @return {void}
     */
    function storeFrontCameraId(deviceId) {
        if (!deviceId) {
            return;
        }
        try {
            localStorage.setItem(FRONT_CAMERA_STORAGE_KEY, deviceId);
        } catch (e) {
            // Ignore.
        }
    }

    /**
     * @param {MediaStream} stream
     * @return {{mode: string, deviceId: string, label: string}|null}
     */
    function getPhoneVideoTrackInfo(stream) {
        if (!stream || !stream.getVideoTracks) {
            return null;
        }
        var track = stream.getVideoTracks()[0];
        if (!track) {
            return null;
        }
        var settings = {};
        try {
            settings = track.getSettings() || {};
        } catch (e) {
            settings = {};
        }
        return {
            mode: String(settings.facingMode || '').toLowerCase(),
            deviceId: String(settings.deviceId || ''),
            label: String(track.label || '')
        };
    }

    /**
     * @param {MediaStream} stream
     * @return {boolean}
     */
    function streamIsRearCamera(stream) {
        var info = getPhoneVideoTrackInfo(stream);
        if (!info) {
            return false;
        }
        if (info.mode === 'environment') {
            return true;
        }
        if (info.mode === 'user') {
            return false;
        }
        return cameraLabelLooksRear(info.label);
    }

    /**
     * @param {MediaStream} stream
     * @return {boolean}
     */
    function streamIsFrontCamera(stream) {
        var info = getPhoneVideoTrackInfo(stream);
        if (!info) {
            return false;
        }
        if (info.mode === 'user') {
            return true;
        }
        if (info.mode === 'environment') {
            return false;
        }
        if (cameraLabelLooksFront(info.label)) {
            return true;
        }
        return false;
    }

    /**
     * @param {MediaStream} stream
     * @return {void}
     */
    function rememberFrontCameraFromStream(stream) {
        if (!streamIsFrontCamera(stream)) {
            return;
        }
        var info = getPhoneVideoTrackInfo(stream);
        if (info && info.deviceId) {
            storeFrontCameraId(info.deviceId);
        }
    }

    /**
     * @param {Error|*} err
     * @return {boolean}
     */
    function isFatalGetUserMediaError(err) {
        var name = err && err.name ? err.name : '';
        return name === 'NotAllowedError' || name === 'PermissionDeniedError' ||
            name === 'SecurityError';
    }

    /**
     * @return {Promise<MediaDeviceInfo[]>}
     */
    function listVideoInputDevices() {
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.enumerateDevices !== 'function') {
            return Promise.resolve([]);
        }
        return navigator.mediaDevices.enumerateDevices().then(function(devices) {
            var videos = [];
            (devices || []).forEach(function(device) {
                if (device && device.kind === 'videoinput' && device.deviceId) {
                    videos.push(device);
                }
            });
            return videos;
        }).catch(function() {
            return [];
        });
    }

    /**
     * Labeled front cameras first. Never include a rear-labeled lens.
     * If labels are empty (common Android), skip the current default device —
     * that lens is almost always the back camera.
     *
     * @param {MediaDeviceInfo[]} videos
     * @param {string} currentDeviceId
     * @param {boolean} currentIsRear
     * @return {string[]}
     */
    function frontCandidateDeviceIds(videos, currentDeviceId, currentIsRear) {
        var frontIds = [];
        var otherIds = [];
        (videos || []).forEach(function(device) {
            if (!device || !device.deviceId) {
                return;
            }
            if (cameraLabelLooksFront(device.label)) {
                frontIds.push(device.deviceId);
                return;
            }
            if (cameraLabelLooksRear(device.label)) {
                return;
            }
            otherIds.push(device.deviceId);
        });
        if (frontIds.length) {
            return frontIds;
        }
        if (currentDeviceId && (currentIsRear || otherIds.length > 1)) {
            otherIds = otherIds.filter(function(id) {
                return id !== currentDeviceId;
            });
        }
        // Android enumerates back camera first; the last unlabeled lens is usually front.
        otherIds.reverse();
        return otherIds;
    }

    /**
     * @param {boolean} audio
     * @param {Object|boolean} videoConstraints
     * @return {Promise<MediaStream>}
     */
    function openCameraWithConstraints(audio, videoConstraints) {
        return navigator.mediaDevices.getUserMedia({
            video: videoConstraints,
            audio: Boolean(audio)
        });
    }

    /**
     * @param {string[]} ids
     * @param {boolean} audio
     * @param {number} index
     * @return {Promise<MediaStream>}
     */
    function tryPhoneCameraDeviceIds(ids, audio, index) {
        if (index >= ids.length) {
            return Promise.reject(new Error('Front camera unavailable'));
        }
        return openCameraWithConstraints(audio, {deviceId: {exact: ids[index]}}).then(function(stream) {
            if (!streamIsFrontCamera(stream) || streamIsRearCamera(stream)) {
                stopMediaStream(stream);
                return tryPhoneCameraDeviceIds(ids, audio, index + 1);
            }
            rememberFrontCameraFromStream(stream);
            return stream;
        }).catch(function(err) {
            if (isFatalGetUserMediaError(err)) {
                throw err;
            }
            return tryPhoneCameraDeviceIds(ids, audio, index + 1);
        });
    }

    /**
     * After permission, labels are usually available. Drop a rear/default stream
     * and reopen the front lens by deviceId.
     *
     * @param {MediaStream} stream
     * @param {boolean} audio
     * @return {Promise<MediaStream>}
     */
    function switchPhoneStreamToFrontCamera(stream, audio) {
        if (!stream || !mediaStreamHasLiveVideo(stream)) {
            return Promise.reject(new Error('Front camera unavailable'));
        }
        if (streamIsFrontCamera(stream) && !streamIsRearCamera(stream)) {
            rememberFrontCameraFromStream(stream);
            return Promise.resolve(stream);
        }
        return listVideoInputDevices().then(function(videos) {
            var info = getPhoneVideoTrackInfo(stream) || {deviceId: '', mode: '', label: ''};
            var currentIsRear = streamIsRearCamera(stream);
            var candidates = frontCandidateDeviceIds(videos, info.deviceId, currentIsRear);
            if (info.deviceId && candidates.indexOf(info.deviceId) !== -1 &&
                    !currentIsRear && streamIsFrontCamera(stream)) {
                rememberFrontCameraFromStream(stream);
                return stream;
            }
            if (!candidates.length) {
                if (currentIsRear || videos.length > 1) {
                    stopMediaStream(stream);
                    throw new Error('Front camera unavailable');
                }
                return stream;
            }
            if (info.deviceId && candidates.length === 1 && candidates[0] === info.deviceId &&
                    !currentIsRear) {
                return stream;
            }
            stopMediaStream(stream);
            return tryPhoneCameraDeviceIds(candidates, audio, 0);
        });
    }

    /**
     * Phones: never keep a rear stream. Switch onto a proven or labeled front lens.
     *
     * @param {MediaStream} stream
     * @param {boolean} wantAudio
     * @return {Promise<MediaStream>}
     */
    function ensureStreamIsFrontCamera(stream, wantAudio) {
        if (!stream || !mediaStreamHasLiveVideo(stream) || !isPhoneCameraDevice()) {
            return Promise.resolve(stream);
        }
        return switchPhoneStreamToFrontCamera(stream, Boolean(wantAudio));
    }

    /**
     * Mandatory front camera on phones. Never fall back to the rear lens.
     *
     * @param {boolean} audio
     * @return {Promise<MediaStream>}
     */
    function requestPhoneFrontCamera(audio) {
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            return Promise.reject(new Error('getUserMedia unavailable'));
        }
        var stored = getStoredFrontCameraId();
        var attempts = [];
        attempts.push({facingMode: {exact: 'user'}});
        attempts.push({facingMode: 'user'});
        if (stored) {
            attempts.push({deviceId: {exact: stored}});
        }
        var tryConstraint = function(index) {
            if (index >= attempts.length) {
                return listVideoInputDevices().then(function(videos) {
                    var ids = frontCandidateDeviceIds(videos, '', true);
                    if (!ids.length) {
                        throw new Error('Front camera unavailable');
                    }
                    return tryPhoneCameraDeviceIds(ids, audio, 0);
                });
            }
            return openCameraWithConstraints(audio, attempts[index]).then(function(stream) {
                var askedForUser = Boolean(attempts[index] && attempts[index].facingMode);
                if (askedForUser && !streamIsRearCamera(stream)) {
                    if (streamIsFrontCamera(stream)) {
                        rememberFrontCameraFromStream(stream);
                    }
                    return stream;
                }
                if (streamIsRearCamera(stream)) {
                    stopMediaStream(stream);
                    return tryConstraint(index + 1);
                }
                return switchPhoneStreamToFrontCamera(stream, audio);
            }).catch(function(err) {
                if (isFatalGetUserMediaError(err)) {
                    throw err;
                }
                return tryConstraint(index + 1);
            });
        };
        return tryConstraint(0);
    }

    /**
     * @return {void}
     */
    function stopFrontCameraGuard() {
        if (frontCameraGuardTimer) {
            window.clearInterval(frontCameraGuardTimer);
            frontCameraGuardTimer = null;
        }
    }

    /**
     * Disabled: reopening the camera during the attempt flipped phones to the rear lens.
     *
     * @return {void}
     */
    function startFrontCameraGuard() {
        return;
    }

    /**
     * @param {number} ms
     * @return {Promise<void>}
     */
    function waitMs(ms) {
        return new Promise(function(resolve) {
            window.setTimeout(resolve, ms);
        });
    }

    /**
     * @return {void}
     */
    function markAudioPermissionSettled() {
        mobileAudioPermissionSettled = true;
    }

    /**
     * @param {Error} err
     * @return {Promise<MediaStream>}
     */
    function fallbackToCameraOnlyOrRethrow(err) {
        return requestPreferredUserMedia(false).catch(function() {
            return requestMicrophoneOnly().catch(function() {
                throw err;
            });
        });
    }

    /**
     * @param {MediaStream} stream
     * @param {boolean} strict
     * @return {Promise<MediaStream>}
     */
    function finishOpenedStreamAudio(stream, strict) {
        if (mediaStreamHasLiveAudio(stream)) {
            markAudioPermissionSettled();
            return Promise.resolve(stream);
        }
        if (strict) {
            stopMediaStream(stream);
            throw new Error('Both camera and microphone are required');
        }
        if (isAppleDevice()) {
            // Combined getUserMedia already asked for the mic. A follow-up
            // {audio: true, video: false} shows a second prompt on iPhone and Mac.
            if (mediaStreamHasAudioTrack(stream)) {
                markAudioPermissionSettled();
            }
            return Promise.resolve(stream);
        }
        return ensureMicrophoneOnStream(stream).then(function(withAudio) {
            markAudioPermissionSettled();
            return withAudio;
        });
    }

    /**
     * @param {MediaStream} stream
     * @return {Promise<MediaStream>}
     */
    function settleOpenedStreamAudio(stream) {
        return waitForLiveAudio(stream, getMicrophoneLiveWaitMs()).then(function(ready) {
            return finishOpenedStreamAudio(ready, false);
        });
    }

    /**
     * @param {MediaStream} stream
     * @return {Promise<MediaStream>}
     */
    function settleOpenedStreamAudioStrict(stream) {
        return waitForLiveAudio(stream, getMicrophoneLiveWaitMs()).then(function(ready) {
            return finishOpenedStreamAudio(ready, true);
        });
    }

    /**
     * Open camera preferring the front (user-facing) lens.
     * Phones never use unconstrained {video: true} and never keep a rear stream.
     *
     * @param {boolean} wantAudio whether to include microphone
     * @param {boolean} [strictBoth] when true with wantAudio, never fall back to camera-only
     * @return {Promise<MediaStream>}
     */
    function requestPreferredUserMedia(wantAudio, strictBoth) {
        const audio = Boolean(wantAudio);
        const strict = Boolean(strictBoth);

        const openMedia = function() {
            if (isPhoneCameraDevice()) {
                return requestPhoneFrontCamera(audio);
            }
            const attempts = [
                {video: {facingMode: {ideal: 'user'}}, audio: audio},
                {video: {facingMode: 'user'}, audio: audio},
                {video: {facingMode: {exact: 'user'}}, audio: audio}
            ];
            const tryNext = function(index) {
                if (index >= attempts.length) {
                    return Promise.reject(new Error('getUserMedia failed for all constraints'));
                }
                return navigator.mediaDevices.getUserMedia(attempts[index]).catch(function(err) {
                    var errName = err && err.name ? err.name : '';
                    if (errName === 'NotAllowedError' || errName === 'PermissionDeniedError' ||
                            errName === 'SecurityError') {
                        throw err;
                    }
                    if (errName === 'NotReadableError' || errName === 'AbortError') {
                        throw err;
                    }
                    return tryNext(index + 1);
                });
            };
            return tryNext(0);
        };

        return openMedia().catch(function(err) {
            var errName = err && err.name ? err.name : '';
            if (audio && !strict && !isIosPhone() &&
                    (errName === 'NotAllowedError' || errName === 'PermissionDeniedError')) {
                return fallbackToCameraOnlyOrRethrow(err);
            }
            throw err;
        }).then(function(stream) {
            if (!audio) {
                markAudioPermissionSettled();
                return stream;
            }
            markMicrophoneSettleGrace(getMicrophoneSettleGraceMs());
            enableAudioTracks(stream);
            if (mediaStreamHasLiveAudio(stream)) {
                markAudioPermissionSettled();
                return stream;
            }
            if (strict) {
                return settleOpenedStreamAudioStrict(stream);
            }
            return settleOpenedStreamAudio(stream);
        });
    }

    /**
     * @param {boolean} wantAudio
     * @param {boolean} [strictBoth]
     * @param {number} retriesLeft
     * @param {number} delay
     * @return {Promise<MediaStream>}
     */
    function retryPreferredUserMediaAfterDelay(wantAudio, strictBoth, retriesLeft, delay) {
        return waitMs(delay).then(function() {
            return requestPreferredUserMediaWithRetry(wantAudio, strictBoth, retriesLeft);
        });
    }

    /**
     * Retry getUserMedia after brief delays.
     *
     * @param {boolean} wantAudio
     * @param {boolean} [strictBoth]
     * @param {number} [retriesLeft]
     * @return {Promise<MediaStream>}
     */
    function requestPreferredUserMediaWithRetry(wantAudio, strictBoth, retriesLeft) {
        if (typeof retriesLeft !== 'number') {
            retriesLeft = (isQuizSecurityPopup() || isAndroidPhone()) ? 5 : 3;
        }
        return requestPreferredUserMedia(wantAudio, strictBoth).catch(function(err) {
            if (retriesLeft <= 0) {
                markAudioPermissionSettled();
                throw err;
            }
            var name = err && err.name ? err.name : '';
            var msg = err && err.message ? String(err.message) : '';
            if (name === 'NotAllowedError' || name === 'PermissionDeniedError' ||
                    name === 'SecurityError') {
                markAudioPermissionSettled();
                throw err;
            }
            var retryable = name === 'NotReadableError' || name === 'AbortError' ||
                name === 'NotFoundError' || name === 'OverconstrainedError' ||
                msg.indexOf('failed for all constraints') !== -1 ||
                msg.indexOf('Both camera and microphone') !== -1 ||
                msg.indexOf('Front camera unavailable') !== -1;
            if (!retryable) {
                throw err;
            }
            var delay = (name === 'NotReadableError' || name === 'AbortError') ? 900 : 700;
            return retryPreferredUserMediaAfterDelay(wantAudio, strictBoth, retriesLeft - 1, delay);
        });
    }

    /**
     * Request microphone only (used on mobile live proctoring and as audio fallback).
     *
     * @return {Promise<MediaStream>}
     */
    function requestMicrophoneOnly() {
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            return Promise.reject(new Error('getUserMedia unavailable'));
        }
        return navigator.mediaDevices.getUserMedia({audio: true, video: false});
    }

    /**
     * Add a dedicated mic stream when the camera stream has no live audio (common on phones).
     * Never adopt the mic MediaStream as the camera — Android may attach the rear lens.
     *
     * @param {MediaStream} stream
     * @return {Promise<MediaStream>}
     */
    function ensureMicrophoneOnStream(stream) {
        if (stream && mediaStreamHasLiveAudio(stream)) {
            enableAudioTracks(stream);
            return Promise.resolve(stream);
        }
        if (stream && mediaStreamHasAudioTrack(stream)) {
            return waitForLiveAudio(stream, getMicrophoneLiveWaitMs());
        }
        if (isAppleDevice()) {
            // The combined camera+mic request already included the microphone.
            markMicrophoneSettleGrace(8000);
            return waitForLiveAudio(stream, 2500).then(function(ready) {
                return ready || stream;
            });
        }
        if (!stream) {
            return requestMicrophoneOnly();
        }
        return requestMicrophoneOnly().then(function(audioStream) {
            stripVideoTracksFromStream(audioStream);
            addMacAudioTracks(stream, audioStream);
            return stream;
        }).catch(function() {
            return stream;
        });
    }

    /**
     * Open front camera + mic after a tap. Popup pages on phones have no user
     * gesture when the attempt first loads, so auto getUserMedia is denied.
     *
     * @param {number|string} attemptid
     * @param {boolean|number} enablerecordaudio
     * @param {number} [cmid]
     * @param {boolean} [mainimage]
     * @return {void}
     */
    function acquireAttemptCameraAndMicrophoneFromGesture(attemptid, enablerecordaudio, cmid, mainimage) {
        if (quizTerminationInProgress || mediaAcquireInProgress || mobileAudioAcquireInFlight) {
            return;
        }
        if (onlineWebcamSetupPromise) {
            return;
        }
        mobileAudioAcquireInFlight = true;
        var wantAudio = ASK_AUDIO || Boolean(Number(enablerecordaudio));
        var liveMode = attemptMediaResume && attemptMediaResume.mode === 'live';
        var finish = function() {
            mobileAudioAcquireInFlight = false;
        };
        if (liveMode && document.getElementById('video') && document.getElementById('canvas')) {
            startOnlineProctoringWebcam(
                cmid, attemptid, mainimage, wantAudio, Number(enablerecordaudio)
            ).then(function(stream) {
                var active = stream || localMediaStream;
                if (!active || (!mediaStreamHasLiveVideo(active) && !mediaStreamHasLiveAudio(active))) {
                    reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
                } else {
                    syncLiveStudentParentMedia(active, {allowRelay: true});
                    if (mediaStreamHasLiveVideo(active)) {
                        restartProctorIntervalCapture(true);
                    } else {
                        reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
                    }
                }
                return null;
            }).catch(function() {
                return null;
            }).finally(finish).catch(function() {
                return null;
            });
            return;
        }
        beginMediaAcquire(cmid, attemptid, mainimage, wantAudio);
        preparePopupCameraAccess()
            .then(function() {
                return requestPreferredUserMediaWithRetry(wantAudio, false);
            })
            .then(function(stream) {
                endMediaAcquire();
                localMediaStream = stream;
                if (!document.getElementById('canvas')) {
                    $('<canvas>').attr({
                        id: 'canvas',
                        width: '280',
                        height: '240',
                        'style': 'display: none;'
                    }).appendTo('body');
                }
                var enableStudentVideo = attemptMediaResume ?
                    attemptMediaResume.enableStudentVideo : 1;
                appendAttemptVideo(enableStudentVideo);
                var videoEl = getAttemptVideoElement() || document.getElementById('video');
                if (videoEl) {
                    attachStreamToVideoElement(videoEl, stream);
                    applyAttemptVideoVisibility(
                        videoEl,
                        enableStudentVideo
                    );
                }
                if (Number(enablerecordaudio) && mediaStreamHasLiveAudio(stream)) {
                    userAudioHookStarted = false;
                    startUserAudioRecording(stream, attemptid);
                }
                if (mediaStreamHasLiveVideo(stream) || mediaStreamHasLiveAudio(stream)) {
                    clearMediaDisabledAlertState();
                    syncLiveStudentParentMedia(stream, {allowRelay: true});
                    if (mediaStreamHasLiveVideo(stream)) {
                        restartProctorIntervalCapture(true);
                    } else {
                        reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
                    }
                }
                return stream;
            })
            .catch(function() {
                endMediaAcquire();
                reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
                scheduleMissingMediaWarnings(cmid, attemptid, mainimage);
            })
            .finally(finish)
            .catch(function() {
                return null;
            });
    }

    /**
     * Retry camera and mic on the first tap. iOS/Android popups block getUserMedia
     * until a user gesture; {audio: true} alone must not replace a missing camera.
     *
     * @param {number|string} attemptid
     * @param {boolean|number} enablerecordaudio
     * @param {number} [cmid]
     * @param {boolean} [mainimage]
     * @return {void}
     */
    function bindMobileAudioGestureRetry(attemptid, enablerecordaudio, cmid, mainimage) {
        if (mobileAudioGestureRetryBound) {
            return;
        }
        var needsGesture = (typeof ismobiledevice === 'function' && ismobiledevice()) ||
            isMacDesktop() || isQuizSecurityPopup();
        if (!needsGesture) {
            return;
        }
        mobileAudioGestureRetryBound = true;
        var retry = function() {
            if (quizTerminationInProgress) {
                return;
            }
            if (mediaStreamHasLiveVideo(localMediaStream)) {
                ensureAttemptVideoPlaying();
                tryRelayParentStreamToStudentIframe();
                restartProctorIntervalCapture(true);
                if (!USE_AUDIO || mediaStreamHasLiveAudio(localMediaStream)) {
                    if (USE_AUDIO) {
                        startUserAudioRecording(localMediaStream, attemptid);
                    }
                    return;
                }
                if (mediaStreamHasAudioTrack(localMediaStream) || isIosPhone()) {
                    enableAudioTracks(localMediaStream);
                    waitForLiveAudio(localMediaStream, 2500).then(function(ready) {
                        var stream = ready || localMediaStream;
                        if (USE_AUDIO && mediaStreamHasLiveAudio(stream)) {
                            userAudioHookStarted = false;
                            startUserAudioRecording(stream, attemptid);
                        }
                        return null;
                    }).catch(function() {
                        return null;
                    });
                    return;
                }
                if (mobileAudioAcquireInFlight || !Number(enablerecordaudio)) {
                    return;
                }
                mobileAudioAcquireInFlight = true;
                ensureMicrophoneOnStream(localMediaStream).then(function(withAudio) {
                    localMediaStream = withAudio || localMediaStream;
                    if (mediaStreamHasLiveAudio(localMediaStream)) {
                        userAudioHookStarted = false;
                        startUserAudioRecording(localMediaStream, attemptid);
                    }
                    return null;
                }).catch(function() {
                    return null;
                }).finally(function() {
                    mobileAudioAcquireInFlight = false;
                }).catch(function() {
                    return null;
                });
                return;
            }
            acquireAttemptCameraAndMicrophoneFromGesture(
                attemptid, enablerecordaudio, cmid, mainimage
            );
        };
        ['touchstart', 'pointerdown', 'click'].forEach(function(evt) {
            document.addEventListener(evt, retry, {passive: true});
        });
        var bindIframe = function() {
            try {
                var iframe = document.querySelector('iframe[name="proctorlink-quiz-in-if"]') ||
                    document.getElementById('proctorlink-quiz-in-if');
                if (!iframe || !iframe.contentDocument || iframe.dataset.proctorlinkMicRetry === '1') {
                    return;
                }
                ['touchstart', 'pointerdown', 'click'].forEach(function(evt) {
                    iframe.contentDocument.addEventListener(evt, retry, {passive: true});
                });
                iframe.dataset.proctorlinkMicRetry = '1';
            } catch (e) {
                // Cross-origin or not ready.
            }
        };
        bindIframe();
        window.setInterval(bindIframe, 2000);
    }

    /**
     * Live proctoring on phones uses the external iframe for video; still record mic locally.
     *
     * @param {number|string} attemptid
     * @param {boolean|number} enablerecordaudio
     * @return {Promise<MediaStream|null>}
     */
    function startMobileLiveAudioRecording(attemptid, enablerecordaudio) {
        if (!Number(enablerecordaudio)) {
            mobileAudioPermissionSettled = true;
            return Promise.resolve(null);
        }
        if (isAppleDevice()) {
            // Mic-only getUserMedia re-prompts on iPhone and Mac after camera+mic was granted.
            if (mediaStreamHasLiveAudio(localMediaStream) ||
                    mediaStreamHasAudioTrack(localMediaStream)) {
                enableAudioTracks(localMediaStream);
                mobileAudioPermissionSettled = true;
                startUserAudioRecording(localMediaStream, attemptid);
                return Promise.resolve(localMediaStream);
            }
            markMicrophoneSettleGrace(8000);
            return Promise.resolve(localMediaStream);
        }
        if (mediaStreamHasLiveAudio(localMediaStream)) {
            mobileAudioPermissionSettled = true;
            startUserAudioRecording(localMediaStream, attemptid);
            return Promise.resolve(localMediaStream);
        }
        if (mediaStreamHasLiveVideo(localMediaStream)) {
            return ensureMicrophoneOnStream(localMediaStream).then(function(withAudio) {
                localMediaStream = withAudio || localMediaStream;
                mobileAudioPermissionSettled = true;
                if (mediaStreamHasLiveAudio(localMediaStream)) {
                    userAudioHookStarted = false;
                    startUserAudioRecording(localMediaStream, attemptid);
                }
                return localMediaStream;
            });
        }
        if (mobileAudioAcquireInFlight) {
            return Promise.resolve(null);
        }
        mobileAudioAcquireInFlight = true;
        mobileAudioPermissionSettled = false;
        return requestMicrophoneOnly().then(function(stream) {
            stripVideoTracksFromStream(stream);
            userAudioHookStarted = false;
            if (mediaStreamHasLiveVideo(localMediaStream)) {
                addMacAudioTracks(localMediaStream, stream);
                stream = localMediaStream;
            } else {
                localMediaStream = stream;
            }
            mobileAudioPermissionSettled = true;
            startUserAudioRecording(stream, attemptid);
            if (mediaStreamHasLiveAudio(stream)) {
                clearMediaDisabledAlertState();
            }
            return stream;
        }).catch(function() {
            mobileAudioPermissionSettled = true;
            return null;
        }).finally(function() {
            mobileAudioAcquireInFlight = false;
        });
    }

    /**
     * Capture a cropped video frame as a PNG data URL for realtime alerts.
     *
     * @param {HTMLVideoElement} video
     * @param {HTMLCanvasElement} canvas
     * @return {string|null}
     */
    function captureVideoFrameDataUrl(video, canvas) {
        if (!video || !canvas || video.readyState < 2) {
            return null;
        }
        const outputWidth = DETECTION_FRAME_WIDTH;
        const outputHeight = DETECTION_FRAME_HEIGHT;
        const targetRatio = outputWidth / outputHeight;
        const vw = video.videoWidth || video.clientWidth;
        const vh = video.videoHeight || video.clientHeight;
        if (!vw || !vh) {
            return null;
        }
        const videoRatio = vw / vh;
        let sx = 0;
        let sy = 0;
        let sw = vw;
        let sh = vh;
        if (videoRatio > targetRatio) {
            sh = vh;
            sw = vh * targetRatio;
            sx = (vw - sw) / 2;
        } else {
            sw = vw;
            sh = vw / targetRatio;
            sy = (vh - sh) / 2;
        }
        canvas.width = outputWidth;
        canvas.height = outputHeight;
        canvas.getContext('2d').drawImage(video, sx, sy, sw, sh, 0, 0, outputWidth, outputHeight);
        return canvas.toDataURL('image/png');
    }

    /**
     * Attach a MediaStream to a video element.
     *
     * @param {HTMLVideoElement} videoEl
     * @param {MediaStream} stream
     * @return {void}
     */
    function attachStreamToVideoElement(videoEl, stream) {
        if (!videoEl || !stream) {
            return;
        }
        configureLivePreviewVideo(videoEl);
        if (videoEl.classList && videoEl.classList.contains('quizaccess_quizproctoring-video') &&
                !isPreflightCaptureVideo(videoEl)) {
            ensureAttemptVideoWrap(videoEl);
        } else {
            unwrapAttemptVideoIfNeeded(videoEl);
        }
        videoEl.srcObject = stream;
        var playVideo = function() {
            var playPromise = videoEl.play();
            if (playPromise && typeof playPromise.catch === 'function') {
                playPromise.catch(function() {
                    // Ignore.
                });
            }
        };
        if (videoEl.readyState >= 2) {
            playVideo();
        } else {
            videoEl.onloadedmetadata = function() {
                videoEl.onloadedmetadata = null;
                playVideo();
            };
            playVideo();
        }
    }

    /**
     * Configure a live webcam <video> so Safari does not treat it as a player.
     *
     * @param {HTMLVideoElement} videoEl
     * @return {void}
     */
    function configureLivePreviewVideo(videoEl) {
        if (!videoEl) {
            return;
        }
        videoEl.muted = true;
        videoEl.defaultMuted = true;
        videoEl.controls = false;
        videoEl.playsInline = true;
        videoEl.disablePictureInPicture = true;
        if ('disableRemotePlayback' in videoEl) {
            videoEl.disableRemotePlayback = true;
        }
        videoEl.setAttribute('muted', 'true');
        videoEl.setAttribute('playsinline', 'true');
        videoEl.setAttribute('webkit-playsinline', 'true');
        videoEl.setAttribute('autoplay', 'autoplay');
        videoEl.setAttribute('controlslist', 'nodownload nofullscreen noremoteplayback noplaybackrate');
        videoEl.setAttribute('disablepictureinpicture', '');
        videoEl.removeAttribute('controls');
        if (videoEl.controlsList && typeof videoEl.controlsList.add === 'function') {
            try {
                videoEl.controlsList.add('nodownload');
                videoEl.controlsList.add('nofullscreen');
                videoEl.controlsList.add('noremoteplayback');
            } catch (e) {
                // Ignore.
            }
        }
        keepLivePreviewPlaying(videoEl);
        blockLivePreviewFullscreen(videoEl);
    }

    /**
     * Safari hover/click can pause the live preview. Resume without showing controls.
     *
     * @param {HTMLVideoElement} videoEl
     * @return {void}
     */
    function keepLivePreviewPlaying(videoEl) {
        if (!videoEl || videoEl.dataset.proctorlinkKeepPlaying === '1') {
            return;
        }
        videoEl.dataset.proctorlinkKeepPlaying = '1';
        var resumeIfLive = function() {
            if (quizTerminationInProgress || shouldSuppressMediaAlerts()) {
                return;
            }
            var stream = videoEl.srcObject;
            if (!stream || typeof stream.getTracks !== 'function') {
                return;
            }
            var live = stream.getTracks().some(function(track) {
                return track.readyState === 'live';
            });
            if (!live || (!videoEl.paused && !videoEl.ended)) {
                return;
            }
            var playPromise = videoEl.play();
            if (playPromise && typeof playPromise.catch === 'function') {
                playPromise.catch(function() {
                    // Ignore.
                });
            }
        };
        videoEl.addEventListener('pause', resumeIfLive, true);
        ['pointerdown', 'mousedown', 'touchstart', 'click'].forEach(function(type) {
            videoEl.addEventListener(type, function(event) {
                event.preventDefault();
                resumeIfLive();
            }, true);
        });
    }

    /**
     * Firefox Mac treats the webcam as a player (double-click / Full Screen).
     * Keep the preview at the fixed size and exit fullscreen if it is requested.
     *
     * @param {HTMLVideoElement} videoEl
     * @return {void}
     */
    function blockLivePreviewFullscreen(videoEl) {
        if (!videoEl) {
            return;
        }
        var wrap = videoEl.parentElement && videoEl.parentElement.classList.contains('proctorlink-video-wrap') ?
            videoEl.parentElement : videoEl;
        if (wrap.dataset.proctorlinkNoFullscreen === '1') {
            return;
        }
        wrap.dataset.proctorlinkNoFullscreen = '1';
        var exitFullscreen = function() {
            var fs = document.fullscreenElement || document.mozFullScreenElement ||
                document.webkitFullscreenElement;
            if (fs !== videoEl && fs !== wrap && !(wrap.contains && wrap.contains(fs))) {
                return;
            }
            var exit = document.exitFullscreen || document.mozCancelFullScreen ||
                document.webkitExitFullscreen;
            if (exit) {
                try {
                    exit.call(document);
                } catch (e) {
                    // Ignore.
                }
            }
        };
        document.addEventListener('fullscreenchange', exitFullscreen);
        document.addEventListener('mozfullscreenchange', exitFullscreen);
        document.addEventListener('webkitfullscreenchange', exitFullscreen);
        var block = function(event) {
            if (event.cancelable) {
                event.preventDefault();
            }
            event.stopPropagation();
            exitFullscreen();
        };
        wrap.addEventListener('dblclick', block, true);
        videoEl.addEventListener('dblclick', block, true);
        wrap.addEventListener('webkitbeginfullscreen', block, true);
        videoEl.addEventListener('webkitbeginfullscreen', block, true);
    }

    /**
     * True when this <video> belongs to the preflight take-picture dialogue.
     *
     * @param {HTMLElement} videoEl
     * @return {boolean}
     */
    function isPreflightCaptureVideo(videoEl) {
        if (!videoEl || !videoEl.closest) {
            return false;
        }
        return Boolean(videoEl.closest('.mod_quiz_preflight_popup, .moodle-dialogue, .videohtml'));
    }

    /**
     * Undo overlay wrapping if the capture dialogue video was moved to the corner.
     *
     * @param {HTMLVideoElement} videoEl
     * @return {void}
     */
    function unwrapAttemptVideoIfNeeded(videoEl) {
        if (!videoEl || !videoEl.parentElement) {
            return;
        }
        var parent = videoEl.parentElement;
        if (!parent.classList.contains('proctorlink-video-wrap')) {
            return;
        }
        if (parent.parentNode) {
            parent.parentNode.insertBefore(videoEl, parent);
        }
        parent.remove();
    }

    /**
     * Put the webcam inside a wrapper so hover never hits the <video> (Safari pause glyph).
     *
     * @param {HTMLVideoElement} videoEl
     * @return {HTMLElement|null}
     */
    function ensureAttemptVideoWrap(videoEl) {
        if (!videoEl) {
            return null;
        }
        if (isPreflightCaptureVideo(videoEl) ||
                !(videoEl.classList && videoEl.classList.contains('quizaccess_quizproctoring-video'))) {
            unwrapAttemptVideoIfNeeded(videoEl);
            return videoEl;
        }
        if (videoEl.parentElement && videoEl.parentElement.classList.contains('proctorlink-video-wrap')) {
            blockLivePreviewFullscreen(videoEl);
            return videoEl.parentElement;
        }
        var wrap = document.createElement('div');
        wrap.className = 'proctorlink-video-wrap';
        if (videoEl.parentNode) {
            videoEl.parentNode.insertBefore(wrap, videoEl);
        } else {
            document.body.appendChild(wrap);
        }
        wrap.appendChild(videoEl);
        blockLivePreviewFullscreen(videoEl);
        return wrap;
    }

    /**
     * Check whether the live student iframe has committed its external origin.
     * Posting while it is still at about:blank logs origin mismatch warnings.
     *
     * @param {HTMLIFrameElement|null} iframeEl
     * @return {boolean}
     */
    function canPostToLiveStudentIframe(iframeEl) {
        if (!iframeEl || !iframeEl.contentWindow) {
            return false;
        }
        var src = iframeEl.getAttribute('src') || '';
        if (!src || src.indexOf('about:blank') !== -1) {
            return false;
        }
        try {
            var frameLoc = iframeEl.contentWindow.location;
            if (frameLoc) {
                var href = String(frameLoc.href || '');
                if (!href || href === 'about:blank' || frameLoc.origin === 'null') {
                    return false;
                }
                if (externalserver.indexOf(frameLoc.origin) !== 0) {
                    return false;
                }
            }
        } catch (e) {
            // Cross-origin frame has committed and rejects same-origin inspection.
        }
        return true;
    }

    /**
     * Tell the live student iframe that parent track relay is unavailable.
     *
     * @param {HTMLIFrameElement|null} iframeEl
     * @return {void}
     */
    function notifyParentMediaUnavailable(iframeEl) {
        if (!canPostToLiveStudentIframe(iframeEl)) {
            return;
        }
        try {
            iframeEl.contentWindow.postMessage({
                type: 'parent-media-unavailable',
                timestamp: Date.now()
            }, externalserver);
        } catch (notifyErr) {
            // Ignore.
        }
    }

    /**
     * Relay parent tracks when supported, or sync availability status to the iframe.
     *
     * @param {MediaStream|null} stream
     * @param {{resetHandoff?: boolean, allowRelay?: boolean}} [options]
     * @return {void}
     */
    function syncLiveStudentParentMedia(stream, options) {
        if (options && options.resetHandoff) {
            resetParentMediaHandoff();
        }
        if (options && options.allowRelay && !parentMediaRelayUnsupported && !isAndroidPhone()) {
            liveUseParentMedia = true;
        }
        if (liveUseParentMedia && !parentMediaRelayUnsupported) {
            scheduleParentStreamRelay();
        }
        if (liveUseParentMedia && !stream && !mediaAcquireInProgress && !mobileAudioAcquireInFlight) {
            postLiveStudentMediaStatus(false, false);
        }
        if (!liveUseParentMedia && stream) {
            postLiveStudentMediaStatus(
                mediaStreamHasLiveVideo(stream),
                mediaStreamHasLiveAudio(stream)
            );
        }
    }

    /**
     * Ask the live student iframe to prefer the parent MediaStream (desktop live).
     *
     * @param {Window} iframeWindow
     * @param {boolean} useParentMedia
     * @return {void}
     */
    function postStudentIframeInit(iframeWindow, useParentMedia) {
        if (!iframeWindow) {
            return;
        }
        var iframeEl = document.querySelector('.student-iframe-container iframe');
        if (iframeEl && iframeEl.contentWindow === iframeWindow && !canPostToLiveStudentIframe(iframeEl)) {
            return;
        }
        try {
            iframeWindow.postMessage({
                type: 'init',
                timestamp: Date.now(),
                lang: $('html').attr('lang') || 'en',
                useParentMedia: Boolean(useParentMedia) && !parentMediaRelayUnsupported,
            }, externalserver);
        } catch (e) {
            // Ignore.
        }
    }

    /**
     * iPhone, iPad and Safari on Mac. Those browsers will not structured-clone
     * a MediaStreamTrack; the track has to be transferred or the post fails.
     *
     * @return {boolean}
     */
    function isWebKitBrowser() {
        var ua = navigator.userAgent || '';
        if (isIosPhone()) {
            return true;
        }
        if (/Firefox|FxiOS|Chrome|CriOS|Edg|OPR|Opera/i.test(ua)) {
            return false;
        }
        return /Safari/i.test(ua);
    }

    /**
     * Hand cloned camera and microphone tracks to the live student frame.
     * WebKit throws DataCloneError unless the clones are in the transfer list,
     * and that error was leaving the teacher room with no picture. Firefox
     * ends a track placed in the transfer list, so it still clones first.
     *
     * @param {Window} targetWindow
     * @param {MediaStreamTrack[]} clones
     * @return {boolean} true if the browser accepted the tracks
     */
    function postParentMediaTracks(targetWindow, clones) {
        var payload = {
            type: 'parent-media-stream',
            timestamp: Date.now(),
            tracks: clones,
        };
        if (isWebKitBrowser()) {
            try {
                targetWindow.postMessage(payload, externalserver, clones);
                return true;
            } catch (transferErr) {
                console.warn('[QuizProctoring] Transferring tracks failed in WebKit, trying structured clone:', transferErr);
            }
        }
        try {
            targetWindow.postMessage(payload, externalserver);
            return true;
        } catch (cloneErr) {
            try {
                targetWindow.postMessage(payload, externalserver, clones);
                return true;
            } catch (err) {
                console.warn('[QuizProctoring] Parent track relay unsupported in this browser, falling back to iframe capture:', err);
                return false;
            }
        }
    }

    /**
     * Notify the live student publisher about current camera/mic availability.
     *
     * @param {boolean} hasVideo
     * @param {boolean} hasAudio
     * @return {void}
     */
    function postLiveStudentMediaStatus(hasVideo, hasAudio) {
        var iframeEl = document.querySelector('.student-iframe-container iframe');
        if (!canPostToLiveStudentIframe(iframeEl)) {
            return;
        }
        try {
            iframeEl.contentWindow.postMessage({
                type: 'media-status',
                video: Boolean(hasVideo),
                audio: Boolean(hasAudio),
                timestamp: Date.now()
            }, externalserver);
        } catch (e) {
            // Ignore.
        }
    }

    /**
     * Tear down the local WebRTC track-relay bridge.
     *
     * @return {void}
     */
    function closeParentWebRtcBridge() {
        if (parentRtcPc) {
            try {
                parentRtcPc.onicecandidate = null;
                parentRtcPc.onconnectionstatechange = null;
                parentRtcPc.close();
            } catch (e) {
                // Ignore.
            }
            parentRtcPc = null;
        }
        Object.keys(parentRtcClonedTracks).forEach(function(kind) {
            var track = parentRtcClonedTracks[kind];
            if (track) {
                try {
                    track.stop();
                } catch (stopErr) {
                    // Ignore.
                }
            }
        });
        parentRtcSenders = {};
        parentRtcClonedTracks = {};
        parentRtcPendingIce = [];
        parentRtcNegotiating = false;
    }

    /**
     * Drop the handoff so the next live camera can be sent again.
     *
     * @return {void}
     */
    function resetParentMediaHandoff() {
        parentVideoHandedOff = false;
        parentMediaWaitSince = 0;
        lastParentRelayPostAt = 0;
        parentMediaTrackPostCount = 0;
        parentMediaFirstPostAt = 0;
        parentMediaRelayConfirmed = false;
        closeParentWebRtcBridge();
        if (parentMediaRelayTimer) {
            window.clearInterval(parentMediaRelayTimer);
            parentMediaRelayTimer = null;
        }
    }

    /**
     * Relay live parent tracks over a local WebRTC loopback connection when
     * Safari blocks cross-process MediaStreamTrack transfer via postMessage.
     *
     * @param {HTMLIFrameElement} iframeEl
     * @param {MediaStreamTrack[]} liveTracks
     * @return {boolean}
     */
    function ensureParentWebRtcBridge(iframeEl, liveTracks) {
        if (typeof window.RTCPeerConnection !== 'function' ||
                !canPostToLiveStudentIframe(iframeEl)) {
            return false;
        }
        var isNewPc = !parentRtcPc || parentRtcPc.connectionState === 'closed' ||
            parentRtcPc.connectionState === 'failed';
        if (isNewPc) {
            closeParentWebRtcBridge();
            try {
                parentRtcPc = new window.RTCPeerConnection({iceServers: []});
            } catch (pcErr) {
                return false;
            }
            parentRtcPc.onicecandidate = function(ev) {
                if (!ev.candidate || !canPostToLiveStudentIframe(iframeEl)) {
                    return;
                }
                var cand = ev.candidate.toJSON ? ev.candidate.toJSON() : {
                    candidate: ev.candidate.candidate,
                    sdpMid: ev.candidate.sdpMid,
                    sdpMLineIndex: ev.candidate.sdpMLineIndex
                };
                try {
                    iframeEl.contentWindow.postMessage({
                        type: 'parent-rtc-ice',
                        offerId: parentRtcOfferId,
                        candidate: cand
                    }, externalserver);
                } catch (icePostErr) {
                    // Ignore.
                }
            };
            parentRtcPc.onconnectionstatechange = function() {
                if (parentRtcPc && (parentRtcPc.connectionState === 'failed' ||
                        parentRtcPc.connectionState === 'closed')) {
                    closeParentWebRtcBridge();
                }
            };
        }

        var needOffer = isNewPc;
        ['video', 'audio'].forEach(function(kind) {
            var sourceTrack = liveTracks.find(function(t) {
                return t && t.kind === kind && t.readyState === 'live';
            });
            if (!sourceTrack) {
                return;
            }
            var clone = null;
            try {
                clone = sourceTrack.clone();
            } catch (cloneErr) {
                return;
            }
            var prevClone = parentRtcClonedTracks[kind];
            if (parentRtcSenders[kind] && typeof parentRtcSenders[kind].replaceTrack === 'function') {
                parentRtcClonedTracks[kind] = clone;
                parentRtcSenders[kind].replaceTrack(clone).catch(function() {
                    return null;
                });
                if (prevClone && prevClone !== clone) {
                    try {
                        prevClone.stop();
                    } catch (stopPrevErr) {
                        // Ignore.
                    }
                }
            } else {
                parentRtcClonedTracks[kind] = clone;
                try {
                    parentRtcSenders[kind] = parentRtcPc.addTrack(clone, new MediaStream([clone]));
                    needOffer = true;
                } catch (addErr) {
                    try {
                        clone.stop();
                    } catch (stopErr) {
                        // Ignore.
                    }
                }
            }
        });

        if (needOffer && !parentRtcNegotiating && parentRtcPc) {
            parentRtcNegotiating = true;
            parentRtcOfferId += 1;
            var myOfferId = parentRtcOfferId;
            var activePc = parentRtcPc;
            activePc.createOffer().then(function(offer) {
                return activePc.setLocalDescription(offer);
            }).then(function() {
                if (!canPostToLiveStudentIframe(iframeEl) || !activePc.localDescription) {
                    return null;
                }
                iframeEl.contentWindow.postMessage({
                    type: 'parent-rtc-offer',
                    offerId: myOfferId,
                    reset: isNewPc,
                    sdp: activePc.localDescription.sdp
                }, externalserver);
                return null;
            }).catch(function(err) {
                console.warn('[QuizProctoring] Parent WebRTC bridge offer failed:', err);
                return null;
            }).finally(function() {
                parentRtcNegotiating = false;
            });
        }
        return true;
    }

    /**
     * Relay cloned parent webcam/mic tracks to the live student iframe.
     *
     * @return {void}
     */
    function tryRelayParentStreamToStudentIframe() {
        if (!liveUseParentMedia || !liveStudentIframeReady || !localMediaStream ||
                parentVideoHandedOff) {
            return;
        }
        var iframeEl = document.querySelector('.student-iframe-container iframe');
        if (!canPostToLiveStudentIframe(iframeEl)) {
            return;
        }
        var now = Date.now();
        if (lastParentRelayPostAt && (now - lastParentRelayPostAt) < 350) {
            return;
        }
        if (!parentMediaWaitSince) {
            parentMediaWaitSince = now;
        }
        // A muted video track has no frames. Sending it paints a blank tile
        // for the teacher. Wait briefly for the local preview to start, then
        // send anyway so a slow camera is not dropped entirely.
        var allowMutedVideo = (now - parentMediaWaitSince) > 3000;
        var liveTracks = localMediaStream.getTracks().filter(function(track) {
            if (!track || track.readyState !== 'live' || track.enabled === false) {
                return false;
            }
            if (track.kind === 'video' && track.muted && !allowMutedVideo) {
                return false;
            }
            return track.kind === 'video' || track.kind === 'audio';
        });
        var hasVideo = liveTracks.some(function(track) {
            return track.kind === 'video';
        });
        var hasAudio = liveTracks.some(function(track) {
            return track.kind === 'audio';
        });
        if (!hasVideo && !hasAudio) {
            postLiveStudentMediaStatus(false, false);
            return;
        }
        if (isWebKitBrowser() && !parentMediaRelayConfirmed &&
                (parentMediaUseWebRtcBridge ||
                    (parentMediaTrackPostCount >= 1 && parentMediaFirstPostAt &&
                        (now - parentMediaFirstPostAt) >= 900))) {
            parentMediaUseWebRtcBridge = true;
            if (ensureParentWebRtcBridge(iframeEl, liveTracks)) {
                lastParentRelayPostAt = Date.now();
                postLiveStudentMediaStatus(hasVideo, hasAudio);
                return;
            }
        }
        var clones = [];
        try {
            clones = liveTracks.map(function(track) {
                return track.clone();
            });
        } catch (cloneErr) {
            clones = [];
        }
        if (!clones.length) {
            return;
        }
        var posted = false;
        try {
            posted = postParentMediaTracks(iframeEl.contentWindow, clones);
        } catch (e) {
            posted = false;
        }
        if (posted) {
            lastParentRelayPostAt = Date.now();
            parentMediaTrackPostCount += 1;
            if (!parentMediaFirstPostAt) {
                parentMediaFirstPostAt = lastParentRelayPostAt;
            }
            postLiveStudentMediaStatus(hasVideo, hasAudio);
            return;
        }
        clones.forEach(function(track) {
            try {
                track.stop();
            } catch (stopErr) {
                // Ignore.
            }
        });
        parentMediaRelayUnsupported = true;
        liveUseParentMedia = false;
        resetParentMediaHandoff();
        notifyParentMediaUnavailable(iframeEl);
    }

    /**
     * Resolve the live student publisher URL.
     *
     * @param {HTMLIFrameElement|null} iframeEl
     * @return {string}
     */
    function getLiveStudentPublisherUrl(iframeEl) {
        var url = '';
        if (attemptMediaResume && attemptMediaResume.liveIframeUrl) {
            url = attemptMediaResume.liveIframeUrl;
        } else if (iframeEl) {
            url = iframeEl.getAttribute('src') || iframeEl.src || '';
        }
        if (!url && pausedStudentIframeSrc) {
            url = pausedStudentIframeSrc;
        }
        if (url === 'about:blank' && attemptMediaResume && attemptMediaResume.liveIframeUrl) {
            url = attemptMediaResume.liveIframeUrl;
        }
        return url;
    }

    /**
     * True when the publisher iframe must be reloaded (dead stream on a phone).
     *
     * @param {boolean} reloadIframe
     * @param {HTMLIFrameElement|null} iframeEl
     * @param {string} url
     * @return {boolean}
     */
    function shouldReloadLiveStudentPublisher(reloadIframe, iframeEl, url) {
        return Boolean(reloadIframe) &&
            (isIosPhone() || isPhoneCameraDevice()) &&
            Boolean(iframeEl) && Boolean(url) && url !== 'about:blank';
    }

    /**
     * Bounce the cross-origin publisher iframe so WebRTC can reconnect.
     *
     * @param {HTMLIFrameElement} iframeEl
     * @param {string} url
     * @return {void}
     */
    function reloadLiveStudentPublisherIframe(iframeEl, url) {
        liveStudentIframeReady = false;
        resetParentMediaHandoff();
        iframeEl.setAttribute('allow', 'camera; microphone; autoplay; fullscreen');
        bindStudentPublisherLoad(iframeEl);
        var restorePublisher = function() {
            try {
                iframeEl.src = url;
            } catch (e) {
                iframeEl.setAttribute('src', url);
            }
            pausedStudentIframeSrc = null;
            scheduleParentStreamRelay();
        };
        try {
            iframeEl.src = 'about:blank';
        } catch (blankErr) {
            restorePublisher();
            return;
        }
        window.setTimeout(restorePublisher, 50);
    }

    /**
     * Re-publish the parent camera after a dead stream (bfcache or summary return).
     * Question Next/Previous must not reload this iframe.
     *
     * @param {boolean} [reloadIframe]
     * @return {void}
     */
    function reviveLiveStudentPublisher(reloadIframe) {
        var iframeEl = document.querySelector('.student-iframe-container iframe');
        var url = getLiveStudentPublisherUrl(iframeEl);
        if ((!url || url === 'about:blank') && !iframeEl) {
            return;
        }
        hideStudentIframeFromStudent();
        if (shouldReloadLiveStudentPublisher(reloadIframe, iframeEl, url)) {
            reloadLiveStudentPublisherIframe(iframeEl, url);
            return;
        }
        if (iframeEl) {
            try {
                postStudentIframeInit(iframeEl.contentWindow, liveUseParentMedia);
            } catch (e2) {
                // Ignore.
            }
        }
        scheduleParentStreamRelay();
    }

    /**
     * Keep the ProctorLink student iframe running but not visible on phones.
     * display:none stops WebRTC from publishing the live stream.
     *
     * @return {void}
     */
    function hideStudentIframeFromStudent() {
        var container = document.querySelector('.student-iframe-container');
        if (!container) {
            return;
        }
        if (document.body.classList.contains('proctorlink-screenshare-gating')) {
            return;
        }
        container.classList.add('quizproctoring-video-offscreen');
        container.setAttribute('aria-hidden', 'true');
        container.style.setProperty('display', 'block', 'important');
        container.style.setProperty('visibility', 'visible', 'important');
        container.style.setProperty('width', '240px', 'important');
        container.style.setProperty('height', '180px', 'important');
        container.style.setProperty('opacity', '0.01', 'important');
        container.style.setProperty('pointer-events', 'none', 'important');
        // Above the quiz iframe. Firefox will not send video from a publisher
        // that the JavaScript-security shell covers.
        container.style.setProperty('z-index', '1002', 'important');
    }

    // --- Local screen capture -------------------------------------------------
    // The screen is shared in this document and never published anywhere.
    // Stills are not taken on the summary page or while the student is outside
    // the quiz. getDisplayMedia() is called straight from the student's click
    // on the panel below, which is what satisfies the transient user activation
    // requirement.

    var screenCaptureStream = null;
    var screenCaptureTrack = null;
    var screenCaptureVideo = null;
    var screenStillLastTime = -1;
    var screenSharePanel = null;
    var awayCaptureTimer = null;
    var baselineTimer = null;

    /**
     * Decide whether a captured track really is the whole screen.
     *
     * displaySurface has three states, not two. Chrome reports the spec value
     * "monitor"; Firefox either reports "screen" for the same thing or omits the
     * field entirely depending on version. Treating a missing value as
     * acceptable is what let a student share a single window and go looking for
     * answers, and rejecting "screen" is what stopped Firefox students from
     * starting at all.
     *
     * When the field is missing the surface is inferred from shape: a whole
     * screen carries the monitor's aspect ratio, and a window or tab does not,
     * because title bars, taskbars and browser chrome eat into it.
     *
     * @param {MediaStreamTrack} track The captured display track
     * @return {Object} verdict of 'ok', 'bad' or 'unknown', plus the raw surface
     */
    function classifyScreenSurface(track) {
        var settings = (track && typeof track.getSettings === 'function') ?
            track.getSettings() : null;
        if (!settings) {
            return {verdict: 'unknown'};
        }
        var surface = settings.displaySurface;
        if (surface) {
            return {
                verdict: (surface === 'monitor' || surface === 'screen') ? 'ok' : 'bad',
                surface: surface
            };
        }
        var width = settings.width;
        var height = settings.height;
        var screenwidth = window.screen && window.screen.width;
        var screenheight = window.screen && window.screen.height;
        if (!width || !height || !screenwidth || !screenheight) {
            return {verdict: 'unknown'};
        }
        var drift = Math.abs((width / height) - (screenwidth / screenheight)) /
            (screenwidth / screenheight);
        return {verdict: drift <= 0.02 ? 'ok' : 'bad'};
    }

    /**
     * Release the captured screen without treating it as the student stopping.
     *
     * @return {void}
     */
    function releaseScreenCapture() {
        if (screenCaptureTrack) {
            screenCaptureTrack.onended = null;
        }
        if (screenCaptureStream) {
            // Stop every track, not just the video one we hold, so nothing is
            // left running and the browser drops its "sharing" indicator.
            screenCaptureStream.getTracks().forEach(function(track) {
                try {
                    track.stop();
                } catch (e) {
                    // Already gone.
                }
            });
        }
        screenCaptureTrack = null;
        screenCaptureStream = null;
        if (screenCaptureVideo) {
            screenCaptureVideo.srcObject = null;
            screenCaptureVideo = null;
        }
        screenStillLastTime = -1;
    }

    /**
     * Ask for the screen and keep the track for evidence capture.
     *
     * Must be called from a real click. Resolves to true once a whole screen is
     * being captured.
     *
     * @return {Promise} Promise resolving to whether capture started
     */
    function startLocalScreenCapture() {
        // Phones and tablets are never asked. Resolving false without opening
        // the browser picker keeps getDisplayMedia() from running at all.
        if (!screenShareAppliesHere()) {
            screenSharePickerOpen = false;
            return Promise.resolve(false);
        }
        // The picker is a browser dialogue, so the page loses focus while it is
        // open. Split-screen watching has to know that, or choosing a screen to
        // share is itself recorded as working in another window.
        screenSharePickerOpen = true;
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getDisplayMedia !== 'function') {
            screenSharePickerOpen = false;
            setScreenSharePanelError(
                M.util.get_string('screensharenotsupported', 'quizaccess_quizproctoring')
            );
            return Promise.resolve(false);
        }
        return navigator.mediaDevices.getDisplayMedia({
            // A hint only. Browsers deliberately refuse to let a page require a
            // whole screen, so the requirement is enforced below on what the
            // student actually picked.
            video: {displaySurface: 'monitor'},
            audio: false
        }).then(function(stream) {
            var track = stream.getVideoTracks()[0];
            var checked = classifyScreenSurface(track);
            if (checked.verdict === 'bad') {
                stream.getTracks().forEach(function(t) {
                    t.stop();
                });
                setScreenSharePanelError(
                    checked.surface === 'browser' ?
                        M.util.get_string('screensharetabrejected', 'quizaccess_quizproctoring') :
                        M.util.get_string('screensharewindowrejected', 'quizaccess_quizproctoring')
                );
                return false;
            }

            releaseScreenCapture();
            screenCaptureStream = stream;
            screenCaptureTrack = track;

            // Detached on purpose: it exists only as a drawing source for the
            // fallback still path, and nothing should render it to the student.
            var video = document.createElement('video');
            video.autoplay = true;
            video.muted = true;
            video.setAttribute('playsinline', 'true');
            video.srcObject = stream;
            var playing = video.play();
            if (playing && typeof playing.catch === 'function') {
                playing.catch(function() {
                    // Autoplay refusal does not stop ImageCapture from working.
                });
            }
            screenCaptureVideo = video;
            screenStillLastTime = -1;

            // The browser's own "Stop sharing" bar ends the track without going
            // through any of our UI, so this is the only reliable signal.
            track.onended = function() {
                releaseScreenCapture();
                screenShareGranted = false;
                stopVisibleBaselineCapture();
                stopAwayScreenCapture();
                stopScreenOkSchedule();
                if (screenShareRequired) {
                    showScreenShareGate();
                    syncStartButtonForScreenShare();
                }
            };

            screenShareGranted = true;
            hideScreenShareGate();
            syncStartButtonForScreenShare();
            startVisibleBaselineCapture();
            return true;
        }).catch(function(error) {
            // Dismissing the picker, including with Escape, throws NotAllowedError.
            // Sharing is still required, so the prompt has to come back.
            var name = error && error.name;
            if (name !== 'NotAllowedError' && name !== 'AbortError') {
                setScreenSharePanelError(
                    M.util.get_string('screensharefailed', 'quizaccess_quizproctoring')
                );
            }
            if (screenShareRequired && !screenShareGranted) {
                showScreenShareGate();
            }
            return false;
        }).finally(function() {
            // Focus comes back a moment after the dialogue closes, so the grace
            // outlives the picker itself.
            window.setTimeout(function() {
                screenSharePickerOpen = false;
            }, 1500);
        });
    }

    /**
     * Escape must not dismiss a required share prompt.
     *
     * The browser picker and the modal both close on Escape. Either one would
     * leave the attempt running with no screen shared.
     *
     * @return {void}
     */
    function bindScreenShareEscapeLock() {
        if (window.__proctorlinkScreenShareEscapeLock) {
            return;
        }
        window.__proctorlinkScreenShareEscapeLock = true;
        document.addEventListener('keydown', function(event) {
            if (event.key !== 'Escape' || !screenShareRequired || screenShareGranted) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            showScreenShareGate();
        }, true);
    }

    /**
     * Screen sharing is desktop only.
     *
     * Phones and tablets can still start and finish the attempt. Nothing on
     * those devices opens the share dialogue or calls getDisplayMedia().
     *
     * @return {boolean}
     */
    function screenShareAppliesHere() {
        if (typeof ismobiledevice === 'function' && ismobiledevice()) {
            return false;
        }
        // Safe Exam Browser does not support screen sharing. The quiz setting
        // is already forced off in PHP; this also covers a cached screenshare
        // flag if the student is actually inside SEB.
        if (/\bSEB\//i.test(navigator.userAgent || '')) {
            return false;
        }
        // iPadOS reports itself as a Mac. A touch screen is what separates it
        // from a desktop, and it cannot share a screen either.
        return !(navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    }

    /**
     * Open the share prompt on the attempt page when this device can share.
     *
     * Phones and iPads never see it. A desktop is asked even when live
     * proctoring is on, and even inside the browser-security popup. That popup
     * replaces the quiz page, so a share started before it opens cannot be
     * kept. This window is the one that has to ask.
     *
     * @param {number|string} enabled enablescreenshare from the quiz settings
     * @return {void}
     */
    function requestAttemptScreenShare(enabled) {
        if (!Number(enabled) || isProctorlinkQuizIframe() || !screenShareAppliesHere()) {
            return;
        }
        screenShareRequired = true;
        if (screenShareGranted) {
            return;
        }
        var open = function() {
            if (!screenShareGranted) {
                showScreenShareGate();
            }
        };
        if (document.readyState === 'complete') {
            open();
        } else {
            $(window).one('load', open);
        }
    }

    /**
     * Block quiz clicks until the whole screen is shared (attempt page too).
     *
     * @return {void}
     */
    function syncQuizLockForScreenShare() {
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        var lock = Boolean(screenShareRequired && !screenShareGranted) || attemptProctorLost;
        if (iframe) {
            if (lock) {
                iframe.style.setProperty('pointer-events', 'none', 'important');
            } else if (!document.body.classList.contains('proctorlink-shell-preparing')) {
                iframe.style.removeProperty('pointer-events');
            }
        }
        if (lock) {
            document.body.classList.add('proctorlink-screenshare-quiz-locked');
        } else {
            document.body.classList.remove('proctorlink-screenshare-quiz-locked');
        }
    }

    /**
     * Reveal the share prompt as a centred modal over the quiz.
     *
     * @return {void}
     */
    function showScreenShareGate() {
        if (attemptProctorLost) {
            return;
        }
        if (!screenShareAppliesHere()) {
            screenShareRequired = false;
            syncQuizLockForScreenShare();
            return;
        }
        buildScreenSharePanel();
        bindScreenShareEscapeLock();
        if (!screenSharePanel) {
            return;
        }
        document.body.classList.add('proctorlink-screenshare-gating');
        syncQuizLockForScreenShare();
        // showModal() puts the panel in the browser's top layer, which sits
        // above every z-index on the page. Raising a number cannot work here:
        // Moodle's dialogue picks its own z-index by scanning [role=dialog] and
        // taking the highest it finds plus one, so the identity capture popup
        // climbs above whatever this panel claims. The top layer is outside that
        // contest entirely.
        if (typeof screenSharePanel.showModal === 'function') {
            if (!screenSharePanel.open) {
                screenSharePanel.showModal();
            }
            return;
        }
        document.body.classList.add('proctorlink-screenshare-fallback');
        screenSharePanel.style.display = 'block';
    }

    /**
     * Put the share prompt away.
     *
     * @return {void}
     */
    function hideScreenShareGate() {
        document.body.classList.remove('proctorlink-screenshare-gating');
        document.body.classList.remove('proctorlink-screenshare-fallback');
        syncQuizLockForScreenShare();
        if (!screenSharePanel) {
            return;
        }
        if (typeof screenSharePanel.showModal === 'function') {
            if (screenSharePanel.open) {
                screenSharePanel.close();
            }
            return;
        }
        screenSharePanel.style.display = 'none';
    }

    /**
     * Show a message inside the share prompt without closing it.
     *
     * @param {string} message Text to show
     * @return {void}
     */
    function setScreenSharePanelError(message) {
        buildScreenSharePanel();
        if (!screenSharePanel) {
            return;
        }
        var slot = screenSharePanel.querySelector('.proctorlink-screenshare-error');
        if (slot) {
            slot.textContent = message || '';
        }
    }

    /**
     * Build the share prompt once.
     *
     * The button calls getDisplayMedia() directly from its own click handler.
     * That is deliberate: the permission needs transient user activation, and
     * activation does not survive being relayed through anything else.
     *
     * @return {void}
     */
    function buildScreenSharePanel() {
        if (screenSharePanel && screenSharePanel.parentNode) {
            return;
        }
        // A real <dialog>, opened with showModal(), so the prompt renders in the
        // top layer above the identity capture popup. No explicit role=dialog:
        // the element already carries that role implicitly, and setting the
        // attribute is what let Moodle's dialogue find this panel and deliberately
        // outrank it.
        var panel = document.createElement('dialog');
        panel.className = 'proctorlink-screenshare-panel';
        // Deliberately no inline display here. A closed <dialog> is already
        // hidden by the user agent stylesheet, and an inline display:none would
        // override dialog[open] and leave showModal() showing nothing.
        // Escape closes a native dialog by default, which would let a student
        // dismiss the gate and continue without sharing. Cancel is not reliable
        // in every browser, so a close while sharing is still required opens
        // the prompt again.
        panel.addEventListener('cancel', function(event) {
            event.preventDefault();
        });
        panel.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
            }
        });
        panel.addEventListener('close', function() {
            if (!screenShareRequired || screenShareGranted) {
                return;
            }
            window.setTimeout(function() {
                if (screenShareRequired && !screenShareGranted) {
                    showScreenShareGate();
                }
            }, 0);
        });

        var title = document.createElement('h5');
        title.textContent = M.util.get_string('screenshareprompt', 'quizaccess_quizproctoring');

        var body = document.createElement('p');
        body.textContent = M.util.get_string('screensharepromptbody', 'quizaccess_quizproctoring');

        var error = document.createElement('p');
        error.className = 'proctorlink-screenshare-error';

        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-primary';
        button.textContent = M.util.get_string('screensharebutton', 'quizaccess_quizproctoring');
        button.addEventListener('click', function() {
            setScreenSharePanelError('');
            button.disabled = true;
            startLocalScreenCapture().then(function() {
                button.disabled = false;
            }, function() {
                button.disabled = false;
            });
        });

        panel.appendChild(title);
        panel.appendChild(body);
        panel.appendChild(error);
        panel.appendChild(button);
        document.body.appendChild(panel);
        screenSharePanel = panel;
    }

    /**
     * True while the shared screen may be photographed.
     *
     * The student is on the quiz questions. The summary page and anywhere
     * outside the attempt are not. A hidden tab still counts: that is the
     * moment the attempt screenshot is taken.
     *
     * @return {boolean}
     */
    function screenShotDuringAttempt() {
        if (shouldSuppressMediaAlerts()) {
            return false;
        }
        return isQuizIframeOnAttemptPage();
    }

    /**
     * Screen stills of the exam page itself are only hashed while it is showing.
     *
     * @return {boolean}
     */
    function screenStillCaptureAllowed() {
        if (document.visibilityState === 'hidden' || shouldSuppressMediaAlerts()) {
            return false;
        }
        return isQuizIframeOnAttemptPage();
    }

    /**
     * Stop every screen-still timer. The away still already taken is kept for
     * the tab-switch record.
     *
     * @return {void}
     */
    function pauseScreenStillCapture() {
        stopAwayScreenCapture();
        stopVisibleBaselineCapture();
        stopScreenOkSchedule();
    }

    /**
     * Grab a still of the captured screen as it looks right now.
     *
     * Reads the live track through ImageCapture, which pulls from the capture
     * pipeline directly. Drawing the <video> element instead produces a report
     * full of the exam page: the element is detached and the tab is hidden at
     * exactly the moment these captures are wanted, so the browser stops
     * advancing it and every draw returns the last frame from before the student
     * switched away. The element is kept only as a fallback for browsers with no
     * ImageCapture, and there only when currentTime proves the frame moved on.
     *
     * @param {number} maxWidth Downscale target, 0 for native size
     * @param {number} quality JPEG quality
     * @return {Promise} Promise resolving to a data URI or null
     */
    function grabLocalScreenStill(maxWidth, quality) {
        var draw = function(source, width, height) {
            if (!width || !height) {
                return null;
            }
            var scale = (maxWidth > 0 && width > maxWidth) ? (maxWidth / width) : 1;
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(width * scale);
            canvas.height = Math.round(height * scale);
            var ctx = canvas.getContext('2d');
            if (!ctx) {
                return null;
            }
            ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
            // JPEG, not PNG: a full desktop as PNG is several megabytes and this
            // rides on a form post.
            return canvas.toDataURL('image/jpeg', quality || 0.82);
        };

        var fallback = function() {
            var video = screenCaptureVideo;
            if (!video || !video.videoWidth) {
                return null;
            }
            // Hidden tabs freeze the <video> element on the last exam frame, so
            // a repeated draw is useless. While the page stays visible (focus
            // lost beside the quiz) the element keeps playing; even an unchanged
            // desktop is worth storing for the not-in-focus warning.
            if (document.visibilityState !== 'visible' &&
                    video.currentTime === screenStillLastTime) {
                return null;
            }
            screenStillLastTime = video.currentTime;
            return draw(video, video.videoWidth, video.videoHeight);
        };

        var track = screenCaptureTrack;
        if (!track || track.readyState !== 'live') {
            return Promise.resolve(null);
        }
        if (typeof window.ImageCapture !== 'function') {
            return Promise.resolve(fallback());
        }
        return new Promise(function(resolve) {
            var grabber;
            try {
                grabber = new window.ImageCapture(track);
            } catch (e) {
                resolve(fallback());
                return;
            }
            grabber.grabFrame().then(function(bitmap) {
                var out = draw(bitmap, bitmap.width, bitmap.height);
                if (typeof bitmap.close === 'function') {
                    bitmap.close();
                }
                resolve(out || fallback());
            }).catch(function() {
                resolve(fallback());
            });
        });
    }

    /**
     * Get a still of the shared screen.
     *
     * Kept as a promise with the same shape the capture scheduler already
     * expects, so the away-capture timing, the exam-page baseline check and the
     * tab-switch record are all unchanged by the move off the streaming service.
     * Resolves to null rather than rejecting: a missing screenshot must never
     * stop the record from being written.
     *
     * @param {number} timeoutMs Give up after this long
     * @param {Object} [opts] Optional maxWidth and quality for the capture
     * @return {Promise} Promise resolving to a data URI or null
     */
    function requestScreenStill(timeoutMs, opts) {
        // Stills are taken during the attempt only. The summary page and any
        // page that is not the quiz questions are not photographed.
        if (!screenShotDuringAttempt() || !screenShareGranted || !screenCaptureTrack) {
            return Promise.resolve(null);
        }
        var maxwidth = (opts && opts.maxWidth) || 0;
        var quality = (opts && opts.quality) || 0.82;
        return new Promise(function(resolve) {
            var done = false;
            var finish = function(value) {
                if (!done) {
                    done = true;
                    resolve(value);
                }
            };
            // A throttled hidden tab can leave grabFrame() pending, and the
            // scheduler must not stall waiting on it.
            window.setTimeout(function() {
                finish(null);
            }, timeoutMs || 1200);
            grabLocalScreenStill(maxwidth, quality).then(finish, function() {
                finish(null);
            });
        });
    }

    /**
     * Record a screen-sharing lifecycle event against the attempt.
     *
     * @param {string} eventname One of the screen statuses
     * @param {int} cmid Course module id
     * @param {int} attemptid Attempt id
     * @param {boolean} mainimage Main image flag
     * @param {string} [screenimg] Optional still of the shared screen
     * @return {void}
     */
    function recordScreenEvent(eventname, cmid, attemptid, mainimage, screenimg) {
        if (!screenShotDuringAttempt() || !cmid || !attemptid) {
            return;
        }
        Service.call('store_image', {
            cmid: cmid,
            attemptid: attemptid,
            mainimage: mainimage,
            screenevent: eventname,
            screenimg: screenimg || ''
        }).then(function(response) {
            if (eventname !== 'screenok') {
                return null;
            }
            response = parseProctoringAjaxResponse(response);
            if (response && Number(response.intervalwait) > 0) {
                alignScreenOkClock(Number(response.intervalwait), attemptid);
                return null;
            }
            writeProctorStamp('screenok', attemptid, lastScreenOkAt || Date.now());
            return null;
        }).catch(function() {
            if (eventname === 'screenok') {
                lastScreenOkAt = readProctorStamp('screenok', attemptid) || 0;
                armScreenOkCapture(5000);
            }
            return null;
        });
    }

    /**
     * Gaps between successive captures while the candidate is away, in ms.
     *
     * Front-loaded on purpose. Whatever they switched to is on screen straight
     * away, so the first seconds are worth the most; the last value repeats for
     * the rest of the absence. The first capture is taken at the moment of the
     * switch, before this schedule starts.
     */
    var AWAY_CAPTURE_GAPS = [5000, 10000, 15000, 20000, 30000];
    /**
     * Ceiling on stills per absence. At the schedule above this covers roughly
     * eight minutes away, which is long past the point the attempt is in doubt,
     * and it stops a candidate who walks off for an hour from filling the
     * attempt with images the reviewer has to page through.
     */
    var AWAY_CAPTURE_MAX = 20;
    /** Ceiling on capture attempts per absence, stored or discarded. */
    var AWAY_CAPTURE_ATTEMPTS_MAX = 40;
    /** Keep stills near the monitor size so report text stays readable. */
    var AWAY_CAPTURE_WIDTH = 1920;
    /** Grace before the first away still, so the window switch has landed. */
    var AWAY_FIRST_CAPTURE_DELAY = 700;
    /**
     * How alike a still may be to the exam page before it is thrown away.
     *
     * Compared as a fraction of differing bits in a 16x16 average hash. Well
     * under a tenth means "this is the same screen": a page that merely scrolled
     * or blinked a cursor lands here, while a different application does not.
     */
    var AWAY_BASELINE_MATCH = 0.08;
    /** How often the exam-page reference is refreshed while the tab is visible. */
    var AWAY_BASELINE_REFRESH = 20000;
    /**
     * How often a still of the shared screen is kept while the quiz is showing,
     * in ms. Set from the site setting; zero turns it off.
     */
    var SCREEN_OK_INTERVAL = 0;
    var lastScreenOkAt = 0;
    var screenOkTimer = null;
    var screenOkGrabInFlight = false;
    /** The attempt these stills belong to, set when capture starts. */
    var screenOkContext = {cmid: null, attemptid: null, mainimage: false};

    var awayCaptureTimer = null;
    var awayCaptureSession = null;
    var pendingSwitchStill = null;
    var visibleScreenHash = null;
    var baselineTimer = null;

    /**
     * Keep a current fingerprint of the exam page while the candidate is on it.
     *
     * Only the hash is kept; the image is thrown away immediately. This is the
     * reference an away still is measured against, and it has to be built while
     * the tab is visible, because once the tab is hidden the screen may already
     * be showing something else. Refreshed on a slow timer so that scrolling and
     * answering questions do not drift it out of date.
     *
     * @return {void}
     */
    /**
     * Ms until the next on-screen still.
     *
     * The first still waits out a full interval. That start is remembered so a
     * question-page reload does not take the still straight away.
     *
     * @return {number}
     */
    function screenOkRemainingMs() {
        if (!SCREEN_OK_INTERVAL || !screenOkContext.attemptid) {
            return SCREEN_OK_INTERVAL;
        }
        var stored = readProctorStamp('screenok', screenOkContext.attemptid);
        if (stored > lastScreenOkAt) {
            lastScreenOkAt = stored;
        }
        if (!lastScreenOkAt) {
            lastScreenOkAt = Date.now();
            writeProctorStamp('screenok', screenOkContext.attemptid, lastScreenOkAt);
        }
        return Math.max(0, SCREEN_OK_INTERVAL - (Date.now() - lastScreenOkAt));
    }

    /**
     * Keep one still of the shared screen at the configured interval.
     *
     * Green evidence: it records that the exam page was showing, which is what
     * a reviewer needs to believe the stretches between alerts. Off entirely
     * when the site sets the interval to zero.
     *
     * @param {string} img Data URL of the still already taken for the baseline
     * @return {void}
     */
    function maybeStoreScreenOk(img) {
        if (!img || !SCREEN_OK_INTERVAL || !screenOkContext.attemptid || !screenStillCaptureAllowed()) {
            armScreenOkCapture(1000);
            return;
        }
        var remaining = screenOkRemainingMs();
        if (remaining > 0) {
            armScreenOkCapture(remaining);
            return;
        }
        lastScreenOkAt = Date.now();
        recordScreenEvent(
            'screenok',
            screenOkContext.cmid,
            screenOkContext.attemptid,
            screenOkContext.mainimage,
            img
        );
        armScreenOkCapture(SCREEN_OK_INTERVAL);
    }

    /**
     * Queue the next on-screen quiz still.
     *
     * @param {number} delayms
     * @return {void}
     */
    function armScreenOkCapture(delayms) {
        if (screenOkTimer) {
            window.clearTimeout(screenOkTimer);
            screenOkTimer = null;
        }
        if (!SCREEN_OK_INTERVAL) {
            return;
        }
        screenOkTimer = window.setTimeout(runScreenOkCapture, Math.max(0, delayms));
    }

    /**
     * Take the on-screen still when its interval has elapsed.
     *
     * A missed moment (hidden tab, grab still in flight) retries shortly. It
     * does not wait out another full interval.
     *
     * @return {void}
     */
    function runScreenOkCapture() {
        screenOkTimer = null;
        if (!SCREEN_OK_INTERVAL || !screenOkContext.attemptid || quizTerminationInProgress) {
            return;
        }
        var remaining = screenOkRemainingMs();
        if (remaining > 0) {
            armScreenOkCapture(remaining);
            return;
        }
        if (screenOkGrabInFlight || !screenShareGranted ||
                !screenStillCaptureAllowed() || !screenShotDuringAttempt()) {
            armScreenOkCapture(1000);
            return;
        }
        screenOkGrabInFlight = true;
        requestScreenStill(2500, {maxWidth: AWAY_CAPTURE_WIDTH, quality: 0.82})
            .then(function(img) {
                screenOkGrabInFlight = false;
                if (!img) {
                    armScreenOkCapture(1000);
                    return null;
                }
                maybeStoreScreenOk(img);
                return null;
            }, function() {
                screenOkGrabInFlight = false;
                armScreenOkCapture(1000);
            });
    }

    /**
     * Start or realign the on-screen still schedule for this attempt.
     *
     * @param {boolean} [dueNow] Capture soon when the interval has already elapsed
     * @return {void}
     */
    function startScreenOkSchedule(dueNow) {
        if (!SCREEN_OK_INTERVAL || !screenOkContext.attemptid) {
            return;
        }
        if (screenOkGrabInFlight) {
            return;
        }
        var remaining = screenOkRemainingMs();
        if (remaining === 0) {
            armScreenOkCapture(dueNow ? 800 : 200);
            return;
        }
        if (!screenOkTimer || dueNow) {
            armScreenOkCapture(remaining);
        }
    }

    /**
     * @param {number} waitseconds Seconds the server still wants us to wait
     * @param {number} attemptid Attempt id
     * @return {void}
     */
    function alignScreenOkClock(waitseconds, attemptid) {
        var waitms = Math.max(1000, Number(waitseconds) * 1000);
        var at = Date.now() - Math.max(0, SCREEN_OK_INTERVAL - waitms);
        lastScreenOkAt = at;
        writeProctorStamp('screenok', attemptid, at);
        armScreenOkCapture(waitms);
    }

    /**
     * @return {void}
     */
    function stopScreenOkSchedule() {
        if (screenOkTimer) {
            window.clearTimeout(screenOkTimer);
            screenOkTimer = null;
        }
    }

    /**
     * Keep the exam-page fingerprint fresh while the quiz is showing, and keep
     * the periodic still that goes with it.
     *
     * @return {void}
     */
    function startVisibleBaselineCapture() {
        startScreenOkSchedule(false);
        if (baselineTimer) {
            return;
        }
        var tick = function() {
            if (!screenShareGranted || !screenShotDuringAttempt() ||
                    document.visibilityState !== 'visible') {
                return;
            }
            requestScreenStill(2500, {maxWidth: AWAY_CAPTURE_WIDTH, quality: 0.82})
                .then(function(img) {
                    return hashScreenStill(img).then(function(hash) {
                        // Only trust a reference taken while still on the exam
                        // page.
                        if (hash && document.visibilityState === 'visible') {
                            visibleScreenHash = hash;
                        }
                    });
                })
                .catch(function() {});
        };
        tick();
        baselineTimer = window.setInterval(tick, AWAY_BASELINE_REFRESH);
    }

    /**
     * Stop refreshing the exam-page reference.
     *
     * @return {void}
     */
    function stopVisibleBaselineCapture() {
        if (baselineTimer) {
            window.clearInterval(baselineTimer);
            baselineTimer = null;
        }
    }

    /**
     * Reduce a still to a 16x16 average hash.
     *
     * Coarse on purpose. The question is only "is this the same screen as the
     * exam page", so detail is noise; a scrolled page or a blinking cursor has
     * to read as the same image or the guard is useless.
     *
     * @param {string} dataurl Image data URI
     * @return {Promise} Promise resolving to an array of bits, or null
     */
    function hashScreenStill(dataurl) {
        return new Promise(function(resolve) {
            if (!dataurl) {
                resolve(null);
                return;
            }
            var img = new Image();
            img.onload = function() {
                try {
                    var size = 16;
                    var canvas = document.createElement('canvas');
                    canvas.width = size;
                    canvas.height = size;
                    var ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, size, size);
                    var px = ctx.getImageData(0, 0, size, size).data;
                    var greys = [];
                    var total = 0;
                    for (var i = 0; i < px.length; i += 4) {
                        var grey = px[i] * 0.299 + px[i + 1] * 0.587 + px[i + 2] * 0.114;
                        greys.push(grey);
                        total += grey;
                    }
                    var mean = total / greys.length;
                    resolve(greys.map(function(g) {
                        return g >= mean ? 1 : 0;
                    }));
                } catch (e) {
                    resolve(null);
                }
            };
            img.onerror = function() {
                resolve(null);
            };
            img.src = dataurl;
        });
    }

    /**
     * True when a still is effectively the exam page the candidate left behind.
     *
     * @param {Array} hash Hash of the still under test
     * @param {Array} baseline Hash of the exam page for this absence
     * @return {boolean} Whether the two are the same screen
     */
    function matchesAwayBaseline(hash, baseline) {
        if (!hash || !baseline || hash.length !== baseline.length) {
            return false;
        }
        var diff = 0;
        for (var i = 0; i < hash.length; i++) {
            if (hash[i] !== baseline[i]) {
                diff++;
            }
        }
        return (diff / hash.length) <= AWAY_BASELINE_MATCH;
    }

    /**
     * Start capturing the shared screen while the candidate is on another tab or
     * application.
     *
     * The still that matters most is the one taken as the tab goes hidden: by
     * the time they come back the screen shows the quiz again, which is why a
     * single capture on return was never evidence of anything. That first
     * capture is also held for the tab-switch record itself, so the violation
     * row shows what they switched to.
     *
     * Timers in a hidden tab are throttled, and heavily so after five minutes,
     * meaning the schedule is a request rather than a guarantee. Each capture
     * reschedules the next one from its own completion instead of running on a
     * fixed interval, so late is late rather than a burst of catch-up posts.
     *
     * @param {int} cmid Course module id
     * @param {int} attemptid Attempt id
     * @param {boolean} mainimage Main image flag
     * @return {void}
     */
    function startAwayScreenCapture(cmid, attemptid, mainimage) {
        if (!screenShotDuringAttempt() || !screenShareGranted || !cmid || !attemptid) {
            return;
        }
        stopAwayScreenCapture();
        pendingSwitchStill = null;
        // Each absence owns a session object. A capture that is still in flight
        // when the candidate returns will resolve after the next absence has
        // begun, and comparing identity is what stops that stale chain from
        // queueing a second timer alongside the live one and doubling the rate.
        var session = {
            cmid: cmid,
            attemptid: attemptid,
            mainimage: mainimage,
            count: 0,
            baseline: null
        };
        awayCaptureSession = session;
        // The reference for "this is still the exam page" is the fingerprint
        // taken while the tab was last visible. It cannot be taken now: on a
        // quick switch the screen already shows the other application by the
        // time this runs, and a reference built from that would discard the very
        // evidence it exists to protect.
        session.baseline = visibleScreenHash;

        // Let the switch land before looking, but barely. Firing the instant
        // visibilitychange arrives catches the screen mid-transition with the
        // exam page still painted; waiting two seconds, as this used to, meant
        // a candidate who glanced at another window and came straight back left
        // a tab-switch row with no picture beside it. The baseline comparison
        // below is what protects against a mid-transition frame, so the wait
        // only has to cover the compositor, not the candidate.
        awayCaptureTimer = window.setTimeout(function() {
            awayCaptureTimer = null;
            if (awayCaptureSession !== session ||
                    document.visibilityState === 'visible' ||
                    !screenShareGranted) {
                return;
            }
            captureAwayStill(session, true);
        }, AWAY_FIRST_CAPTURE_DELAY);
    }

    /**
     * Take one away still and queue the next.
     *
     * @param {Object} session The absence this capture belongs to
     * @param {boolean} first True for the capture taken at the moment of switch
     * @return {void}
     */
    function captureAwayStill(session, first) {
        // A longer timeout than the foreground path uses: the iframe doing the
        // drawing sits in this same hidden tab, so it is throttled too.
        requestScreenStill(4000, {maxWidth: AWAY_CAPTURE_WIDTH, quality: 0.82})
            .then(function(img) {
                if (!img || awayCaptureSession !== session) {
                    return null;
                }
                return hashScreenStill(img).then(function(hash) {
                    // Still showing the exam page: the switch has not landed
                    // yet, or whatever they opened does not cover the quiz, or
                    // they are working on a second monitor. The first one is
                    // kept, because a tab switch with no picture reads as a
                    // broken capture and because an unchanged screen is itself
                    // worth seeing. The rest are dropped, so an absence spent
                    // on another monitor does not fill the report.
                    if (matchesAwayBaseline(hash, session.baseline)) {
                        if (!session.sameStored) {
                            session.sameStored = true;
                            if (!pendingSwitchStill) {
                                pendingSwitchStill = img;
                            }
                            recordScreenEvent(
                                'screensame',
                                session.cmid,
                                session.attemptid,
                                session.mainimage,
                                img
                            );
                        }
                        return null;
                    }
                    return img;
                });
            })
            .then(function(img) {
                if (!img || awayCaptureSession !== session) {
                    return;
                }
                session.count += 1;
                if (first || !pendingSwitchStill) {
                    // Held for the tab-switch record written on return, so that
                    // row shows what the candidate switched to.
                    pendingSwitchStill = img;
                }
                // Recorded now as well, so the evidence survives a candidate who
                // never comes back and lets the attempt time out.
                recordScreenEvent(
                    'awayscreenshot',
                    session.cmid,
                    session.attemptid,
                    session.mainimage,
                    img
                );
            })
            .then(function() {
                scheduleNextAwayCapture(session);
            }, function() {
                scheduleNextAwayCapture(session);
            });
    }

    /**
     * Queue the next away capture, spacing it by the schedule.
     *
     * @param {Object} session The absence this capture belongs to
     * @return {void}
     */
    function scheduleNextAwayCapture(session) {
        session.attempts = (session.attempts || 0) + 1;
        // Attempts are bounded as well as stored stills. A candidate whose other
        // window does not cover the quiz produces a still that matches the exam
        // page every time, and without this the loop would keep asking for the
        // whole absence and never store a thing.
        if (awayCaptureSession !== session ||
                document.visibilityState === 'visible' ||
                session.count >= AWAY_CAPTURE_MAX ||
                session.attempts >= AWAY_CAPTURE_ATTEMPTS_MAX) {
            return;
        }
        var idx = Math.min(
            Math.max(session.count - 1, 0),
            AWAY_CAPTURE_GAPS.length - 1
        );
        awayCaptureTimer = window.setTimeout(function() {
            awayCaptureTimer = null;
            if (awayCaptureSession !== session ||
                    document.visibilityState === 'visible' ||
                    !screenShareGranted) {
                return;
            }
            captureAwayStill(session, false);
        }, AWAY_CAPTURE_GAPS[idx]);
    }

    /**
     * Stop the away capture loop. The still it captured is left in place for the
     * tab-switch record that follows.
     *
     * @return {void}
     */
    function stopAwayScreenCapture() {
        if (awayCaptureTimer) {
            window.clearTimeout(awayCaptureTimer);
            awayCaptureTimer = null;
        }
        awayCaptureSession = null;
    }

    /**
     * Enable or disable Start according to whether the screen has been shared.
     *
     * @return {void}
     */
    function syncStartButtonForScreenShare() {
        if (!screenShareRequired) {
            return;
        }
        // Only "Start attempt" inside the preflight form is gated. The
        // Attempt/Preview quiz button on view.php must stay clickable, because
        // clicking it is what opens the gate in the first place.
        if (screenShareOnly) {
            // No identity photo in this mode; consent and the share are all.
            $('#userimageset').val(1);
        }
        // Sharing must not start the attempt on the student's behalf before
        // they have ticked the consent box.
        var consent = $('#id_consentcheckbox');
        if (!screenShareGranted) {
            $('#id_submitbutton').prop('disabled', true);
        } else if (($('#userimageset').length === 0 || $('#userimageset').val() == 1) &&
                (consent.length === 0 || consent.is(':checked'))) {
            $('#id_submitbutton').prop('disabled', false);
        }
    }

    /**

    /**
     * Relay now and again shortly after — mobile iframes often miss the first postMessage.
     *
     * @return {void}
     */
    function scheduleParentStreamRelay() {
        tryRelayParentStreamToStudentIframe();
        if (parentMediaRelayTimer) {
            return;
        }
        var tries = 0;
        parentMediaRelayTimer = window.setInterval(function() {
            tries += 1;
            tryRelayParentStreamToStudentIframe();
            if (parentVideoHandedOff || tries >= 20) {
                window.clearInterval(parentMediaRelayTimer);
                parentMediaRelayTimer = null;
            }
        }, 1000);
    }

    /**
     * Remember the last accepted capture across question-page loads.
     *
     * @param {string} kind image or screenok
     * @param {number} attemptid Attempt id
     * @return {string}
     */
    function proctorStampKey(kind, attemptid) {
        return 'proctorlink-' + kind + '-' + (attemptid || 0);
    }

    /**
     * @param {string} kind image or screenok
     * @param {number} attemptid Attempt id
     * @return {number}
     */
    function readProctorStamp(kind, attemptid) {
        if (!attemptid) {
            return 0;
        }
        try {
            var stored = Number(sessionStorage.getItem(proctorStampKey(kind, attemptid)));
            return stored > 0 ? stored : 0;
        } catch (e) {
            return 0;
        }
    }

    /**
     * @param {string} kind image or screenok
     * @param {number} attemptid Attempt id
     * @param {number} at Timestamp in ms
     * @return {void}
     */
    function writeProctorStamp(kind, attemptid, at) {
        if (!attemptid || !at) {
            return;
        }
        try {
            sessionStorage.setItem(proctorStampKey(kind, attemptid), String(at));
        } catch (e) {
            // Private mode can refuse storage. The in-memory clock still applies.
        }
    }

    /**
     * Pull the webcam clock back to the server's last stored capture.
     *
     * @param {number} waitseconds Seconds the server still wants us to wait
     * @param {number} attemptid Attempt id
     * @return {void}
     */
    function alignProctorClockToServer(waitseconds, attemptid) {
        var waitms = Math.max(1000, Number(waitseconds) * 1000);
        var at = Date.now() - Math.max(0, proctorTimeIntervalMs - waitms);
        lastProctorImageAt = at;
        writeProctorStamp('image', attemptid, at);
        if (localProctorCaptureCamera) {
            armLocalProctorCapture(waitms);
        }
        if (liveProctorPollState) {
            armLiveProctorPoll(waitms);
        }
    }

    /**
     * @param {*} response store_image payload
     * @param {number} attemptid Attempt id
     * @return {void}
     */
    function noteWebcamIntervalResponse(response, attemptid) {
        response = parseProctoringAjaxResponse(response);
        if (response && Number(response.intervalwait) > 0) {
            alignProctorClockToServer(Number(response.intervalwait), attemptid);
            return;
        }
        if (lastProctorImageAt) {
            writeProctorStamp('image', attemptid, lastProctorImageAt);
        }
    }

    /**
     * The picture never landed. Line the clock up with the last one that did.
     *
     * @param {number} attemptid Attempt id
     * @return {void}
     */
    function retryWebcamIntervalAfterMiss(attemptid) {
        lastProctorImageAt = readProctorStamp('image', attemptid) || 0;
        if (localProctorCaptureCamera) {
            armLocalProctorCapture(5000);
        }
        if (liveProctorPollState) {
            armLiveProctorPoll(5000);
        }
    }

    /**
     * @param {number} [setinterval] seconds
     * @return {number}
     */
    function getProctorIntervalMs(setinterval) {
        var intervalms = Number(setinterval) * 1000;
        if (!intervalms || intervalms < 1000) {
            intervalms = proctorTimeIntervalMs || 15000;
        }
        return intervalms;
    }

    /**
     * Remaining ms before the next interval snapshot is allowed.
     *
     * @param {number} intervalms
     * @return {number}
     */
    function msUntilNextProctorCapture(intervalms) {
        if (!lastProctorImageAt) {
            return 0;
        }
        return Math.max(0, intervalms - (Date.now() - lastProctorImageAt));
    }

    /**
     * Skip a snapshot if one was already taken inside the quiz interval.
     *
     * @return {boolean}
     */
    function shouldSkipProctorIntervalCapture() {
        return msUntilNextProctorCapture(proctorTimeIntervalMs) > 0;
    }

    /**
     * @return {void}
     */
    function markProctorImageCaptured() {
        lastProctorImageAt = Date.now();
    }

    /**
     * @return {void}
     */
    function stopLocalProctorImageCapture() {
        if (localProctorImageTimeoutId) {
            window.clearTimeout(localProctorImageTimeoutId);
            localProctorImageTimeoutId = null;
        }
        if (localProctorImageInterval) {
            clearInterval(localProctorImageInterval);
            localProctorImageInterval = null;
        }
        localProctorCaptureCamera = null;
        localProctorAllowCapture = null;
    }

    /**
     * @return {void}
     */
    function stopLiveIframeProctorImageCapture() {
        if (liveProctorImageInterval) {
            window.clearTimeout(liveProctorImageInterval);
            window.clearInterval(liveProctorImageInterval);
            liveProctorImageInterval = null;
        }
        liveProctorPollState = null;
    }

    /**
     * Queue the next webcam interval snapshot.
     *
     * @param {number} delayms
     * @return {void}
     */
    function armLocalProctorCapture(delayms) {
        if (localProctorImageTimeoutId) {
            window.clearTimeout(localProctorImageTimeoutId);
            localProctorImageTimeoutId = null;
        }
        if (!localProctorCaptureCamera) {
            return;
        }
        localProctorImageTimeoutId = window.setTimeout(
            runLocalProctorCapture,
            Math.max(0, delayms)
        );
    }

    /**
     * Take one webcam snapshot when it is due, then wait exactly one interval.
     *
     * A tick that cannot take a picture (hidden tab, camera not ready, request
     * still in flight) retries in a second. The old fixed interval treated that
     * miss as a full extra gap.
     *
     * @return {void}
     */
    function runLocalProctorCapture() {
        localProctorImageTimeoutId = null;
        var camera = localProctorCaptureCamera;
        if (!camera || quizTerminationInProgress) {
            return;
        }
        var intervalms = proctorTimeIntervalMs;
        var remaining = msUntilNextProctorCapture(intervalms);
        if (remaining > 0) {
            armLocalProctorCapture(remaining);
            return;
        }
        if (shouldSuppressMediaAlerts() || mediaAcquireInProgress || proctorCaptureInFlight ||
                proctorCapturePending ||
                (localProctorAllowCapture && !localProctorAllowCapture())) {
            armLocalProctorCapture(1000);
            return;
        }
        if (typeof ismobiledevice === 'function' && ismobiledevice()) {
            revivePhoneMediaForCapture();
        }
        var before = lastProctorImageAt;
        camera.proctoringimage();
        // Async ImageCapture leaves lastProctorImageAt unchanged until grabFrame
        // resolves; treat pending as an in-flight snap and poll briefly.
        if (proctorCapturePending) {
            armLocalProctorCapture(400);
            return;
        }
        if (lastProctorImageAt === before) {
            // Keep retrying on phones so a muted/frozen tick does not skip the interval.
            armLocalProctorCapture(
                (typeof ismobiledevice === 'function' && ismobiledevice()) ? 500 : 1000
            );
            return;
        }
        armLocalProctorCapture(intervalms);
    }

    /**
     * Schedule periodic proctoring snapshots from the local #video stream.
     *
     * @param {Camera} camera
     * @param {number} setinterval seconds between captures
     * @param {Function} [allowCapture] return false to skip a tick
     * @param {boolean} [immediate] capture sooner after resume
     * @return {void}
     */
    function scheduleLocalProctorImageCapture(camera, setinterval, allowCapture, immediate) {
        if (!camera || typeof camera.proctoringimage !== 'function') {
            return;
        }
        stopLocalProctorImageCapture();
        stopLiveIframeProctorImageCapture();
        var intervalms = getProctorIntervalMs(setinterval);
        proctorTimeIntervalMs = intervalms;
        localProctorCaptureCamera = camera;
        localProctorAllowCapture = allowCapture || null;
        if (camera.attemptid) {
            var stored = readProctorStamp('image', camera.attemptid);
            if (stored > lastProctorImageAt) {
                lastProctorImageAt = stored;
            }
        }
        var delayms = msUntilNextProctorCapture(intervalms);
        if (!lastProctorImageAt) {
            delayms = immediate ? 400 : 800;
        } else if (delayms < 200) {
            delayms = 200;
        }
        armLocalProctorCapture(delayms);
    }

    /**
     * @return {Window|null}
     */
    function getActiveStudentIframeWindow() {
        var el = document.querySelector('.student-iframe-container iframe');
        try {
            return (el && el.contentWindow) ? el.contentWindow : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * After a tab returns, take any overdue interval snapshot.
     *
     * Background tabs throttle timers, so gaps can open even though captures
     * are allowed while hidden. One immediate tick fills the overdue slot.
     *
     * @return {void}
     */
    function scheduleProctorCatchUpOnVisible() {
        if (proctorVisibleCatchUpId) {
            window.clearTimeout(proctorVisibleCatchUpId);
        }
        proctorVisibleCatchUpId = window.setTimeout(function() {
            proctorVisibleCatchUpId = null;
            if (document.visibilityState !== 'visible' ||
                    shouldSuppressMediaAlerts() ||
                    quizTerminationInProgress) {
                return;
            }
            if (typeof ismobiledevice === 'function' && ismobiledevice()) {
                revivePhoneMediaForCapture();
                requestAttemptWakeLock();
            }
            restartProctorIntervalCapture(true);
        }, 400);
    }

    /**
     * Restart timed snapshots after summary / Return to attempt / bfcache.
     *
     * @param {boolean} [immediate]
     * @return {void}
     */
    function restartProctorIntervalCapture(immediate) {
        if (shouldSuppressMediaAlerts() || quizTerminationInProgress) {
            return;
        }
        if (typeof liveProctorPollingResume === 'function') {
            liveProctorPollingResume(Boolean(immediate));
            return;
        }
        var args = attemptMediaResume;
        if (!args || !args.camera) {
            return;
        }
        // Keep snapping on the quiz interval while the tab is in the background.
        // Skipping here left empty minutes (e.g. 18:51) with only away-screens.
        scheduleLocalProctorImageCapture(args.camera, args.setinterval, null, Boolean(immediate));
    }

    /**
     * Mobile Safari/Chrome restore attempt.php from bfcache with dead tracks.
     *
     * @return {void}
     */
    function bindAttemptPageshowResume() {
        if (window.__proctorlinkAttemptPageshowBound) {
            return;
        }
        window.__proctorlinkAttemptPageshowBound = true;
        window.addEventListener('pageshow', function(event) {
            try {
                if (isProctorlinkQuizIframe()) {
                    return;
                }
                if (!/\/mod\/quiz\/attempt\.php$/i.test(window.location.pathname || '')) {
                    return;
                }
            } catch (e) {
                return;
            }
            var fromBfcache = event && event.persisted;
            if (!fromBfcache && (!(isIosPhone() || isPhoneCameraDevice()) || !quizAttemptSeenInIframe)) {
                return;
            }
            if (fromBfcache) {
                onlineWebcamSetupPromise = null;
                liveStudentIframeReady = false;
                resetParentMediaHandoff();
                hardMediaRevivePending = true;
            }
            if (localMediaStream &&
                    !mediaStreamHasLiveVideo(localMediaStream) &&
                    !mediaStreamHasLiveAudio(localMediaStream)) {
                localMediaStream = null;
            }
            if (attemptMediaResume) {
                resumeParentCameraKeepShellNow();
            }
        });
    }

    /**
     * Handle a proctoring snapshot posted from the live student iframe (mobile live).
     *
     * @param {Camera} camera
     * @param {string} imageData base64 PNG from iframe
     * @return {void}
     */
    function uploadLiveIframeProctoringImage(camera, imageData) {
        if (!camera || !camera.canvas || !imageData ||
                proctorCaptureInFlight || quizTerminationInProgress ||
                shouldSuppressMediaAlerts()) {
            return;
        }
        if (shouldSkipProctorIntervalCapture()) {
            return;
        }
        var context = camera.canvas.getContext('2d');
        var img = new Image();
        img.onload = function() {
            const canvas = camera.canvas;
            const outputWidth = 280;
            const outputHeight = 240;
            const targetRatio = outputWidth / outputHeight;
            const iw = img.naturalWidth;
            const ih = img.naturalHeight;
            const imgRatio = iw / ih;
            let sx = 0;
            let sy = 0;
            let sw = iw;
            let sh = ih;
            if (imgRatio > targetRatio) {
                sh = ih;
                sw = ih * targetRatio;
                sx = (iw - sw) / 2;
            } else {
                sw = iw;
                sh = iw / targetRatio;
                sy = (ih - sh) / 2;
            }
            canvas.width = outputWidth;
            canvas.height = outputHeight;
            context.drawImage(img, sx, sy, sw, sh, 0, 0, outputWidth, outputHeight);
            var payload = canvas.toDataURL('image/png');
            if (!payload) {
                return;
            }
            if (shouldSkipProctorIntervalCapture()) {
                return;
            }
            markProctorImageCaptured();
            proctorCaptureInFlight = true;
            Service.call('store_image', {
                    imgBase64: payload,
                    cmid: camera.cmid,
                    attemptid: camera.attemptid,
                    mainimage: camera.mainimage
                }).then(function(response) {
                    noteWebcamIntervalResponse(response, camera.attemptid);
                    response = parseProctoringAjaxResponse(response);
                    if (shouldSuppressMediaAlerts()) {
                        return;
                    }
                    if (response && response.errorcode) {
                        if (response.errorcode === 'domainblocked') {
                            showPluginErrorPopup(response);
                            return;
                        }
                        if (response.left !== undefined && response.left !== null && response.left !== '') {
                            localStorage.setItem(
                                'warningThreshold',
                                JSON.stringify(Math.max(0, Number(response.left) || 0))
                            );
                        } else if (warningCountsTowardThreshold(response)) {
                            var warningsl = JSON.parse(localStorage.getItem('warningThreshold')) || 0;
                            var leftwarnings = Math.max(warningsl - 1, 0);
                            localStorage.setItem('warningThreshold', JSON.stringify(leftwarnings));
                        }
                        trackWarningAndMaybeQueueEmail(camera.cmid, camera.attemptid);
                        $(document).trigger('popup', response.error);
                    } else if (response && response.redirect && response.url) {
                        redirectAfterProctorAutoSubmit(
                            response.url, response.msg, camera.attemptid, camera.quizid
                        );
                    }
                    return null;
                }).catch(function() {
                    retryWebcamIntervalAfterMiss(camera.attemptid);
                }).always(function() {
                    proctorCaptureInFlight = false;
                });
        };
        img.src = imageData;
    }

    Camera.prototype.retake = function() {
        $('#userimageset').val(0);
        clearHeldIdentityFrame();
        $('#' + this.takepictureid).hide();
        $('#fitem_id_user_takepicture').hide();
        $('#' + this.canvasid).addClass('hidden').hide();
        $('#' + this.retakeid).hide();
        $('#fitem_id_user_retake').hide();
        if (typeof SetupChecks.clearCaptureResult === 'function') {
            SetupChecks.clearCaptureResult();
        }
        $("#id_submitbutton").prop("disabled", true).removeClass('qp-setup-ready');
        hideStartAttemptUntilReady();
        preflightCameraLostWarned = false;
        var videoEl = document.getElementById(this.videoid) || this.video;
        if (videoEl) {
            $('#' + this.videoid).show();
            if (localMediaStream && !videoEl.srcObject) {
                videoEl.srcObject = localMediaStream;
            }
            if (typeof videoEl.play === 'function') {
                var playPromise = videoEl.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch(function() {
                        // Ignore autoplay rejection; stream still updates frames.
                    });
                }
            }
        }
        if (this.mainimage && localMediaStream) {
            bindPreflightCameraLostHandlers(this, localMediaStream, $('#' + this.takepictureid));
            startIdentitySetupChecks(this, videoEl, localMediaStream);
        }
    };
    Camera.prototype.showpopup = function(event, message) {
        const cameraInstance = this;
        if (shouldSuppressMediaAlerts()) {
            return null;
        }
        if (this.activeModal) {
            this.activeModal.destroy();
            this.activeModal = null;
            cleanupModalBackdrop();
        }
        var text = message;
        if (text === null || text === undefined || text === '') {
            return null;
        }
        if (typeof text !== 'string') {
            text = String(text);
        }
        $('.modal-backdrop').remove();
        $('body').removeClass('modal-open');
        return ModalFactory.create({
            body: text,
        }).then((modal) => {
            this.activeModal = modal;
            modal.getRoot().on(ModalEvents.hidden, function() {
                modal.destroy();
                cameraInstance.activeModal = null;
                cleanupModalBackdrop();
            });
            modal.show();
            try {
                var root = modal.getRoot();
                if (root && root.length) {
                    root.css('z-index', 20000);
                    root.find('.modal').css('z-index', 20001);
                }
            } catch (e) {
                // Ignore.
            }
            return null;
        }).catch(() => {
            showCustomModal(text);
            return null;
        });
    };

    Camera.prototype.stopcamera = function() {
        stopFrontCameraGuard();
        SetupChecks.stop();
        EyeTracking.stop(false);
        // The preflight dialogue can be cancelled and reopened without a page
        // load, and startPreflightCameraWhenReady() refuses to run a second time
        // while these are set. Leaving them set after the tracks have been
        // stopped meant the reopened dialogue showed a <video> with no stream
        // behind it, which reads as a black box and left the student unable to
        // capture their image or continue.
        this.preflightStarted = false;
        this.preflightStartPending = false;
        if (localMediaStream) {
            localMediaStream.getTracks().forEach(function(track) {
                try {
                    track.onended = null;
                } catch (e) {
                    // Ignore.
                }
                track.stop();
            });
            localMediaStream = null;
        }
    };

    /**
     * Close identity capture without leaving a black video or loading overlay.
     *
     * @param {Camera} camera
     * @return {void}
     */
    function teardownPreflightCapture(camera) {
        if (camera) {
            camera.preflightCancelled = true;
            camera.preflightStarted = false;
            camera.preflightStartPending = false;
            if (typeof camera.stopcamera === 'function') {
                camera.stopcamera();
            }
        }
        ['video', 'proctorlink-preflight-video', 'canvas', 'proctorlink-preflight-canvas'].forEach(function(id) {
            var el = document.getElementById(id);
            if (!el) {
                return;
            }
            if (el.tagName === 'VIDEO') {
                try {
                    el.srcObject = null;
                    el.removeAttribute('src');
                    el.load();
                } catch (e) {
                    // Ignore.
                }
            }
            el.style.display = 'none';
        });
        stopPreflightMediaWatch();
        hidePreflightCameraRequiredOverlay();
        SetupChecks.stop();
        $('#takepicture').hide();
        $('#retake').hide();
        $('#qp-setup-checks').removeClass('qp-setup-checks-visible').hide();
        $('#userimageset').val(0);
        $('#id_submitbutton').prop('disabled', true).removeClass('qp-setup-ready');
        enableQuizStartButton();
        hideQuizIframeLoading();
        var loading = document.getElementById('proctorlink-quiz-loading');
        if (loading && loading.parentNode &&
                !document.body.classList.contains('proctorlink-attempt-shell')) {
            loading.parentNode.removeChild(loading);
        }
        cleanupModalBackdrop();
        resetVideoPositionToDefault();
        restorePreflightFormTarget();
    }

    /**
     * @param {Camera} camera
     * @return {void}
     */
    function bindPreflightCameraControls(camera) {
        $('.quizstartbuttondiv [type=submit]').off('click.proctorlinkPreflight')
            .on('click.proctorlinkPreflight', function() {
                resetVideoPositionToDefault();
                startPreflightCameraWhenReady(camera);
                // Ask for the screen only once the student has committed to
                // starting, so nothing appears on the quiz view page itself.
                if (openScreenShareGate) {
                    openScreenShareGate();
                }
            });
        $('#' + camera.takepictureid).on('click', function(e) {
            e.preventDefault();
            if ($(this).prop('disabled')) {
                return;
            }
            if (typeof SetupChecks.readyToCapture === 'function' && !SetupChecks.readyToCapture()) {
                return;
            }
            camera.takepicture();
        });
        $('#' + camera.retakeid).on('click', function(e) {
            e.preventDefault();
            camera.retake();
        });
        $(document).off('click.proctorlinkPreflightCancel')
            .on('click.proctorlinkPreflightCancel',
                '#id_cancel, .mod_quiz_preflight_popup .closebutton', function() {
                    teardownPreflightCapture(camera);
                });
        // Moodle's YUI Cancel handler halt()s the event; run first in capture.
        if (!window.__proctorlinkPreflightCancelCapture) {
            window.__proctorlinkPreflightCancelCapture = true;
            document.addEventListener('click', function(event) {
                var target = event.target;
                if (!target || !target.closest) {
                    return;
                }
                if (target.closest('#id_cancel, .mod_quiz_preflight_popup .closebutton')) {
                    teardownPreflightCapture(camera);
                }
            }, true);
        }
        $(document).on('click', '.filemanager', function(e) {
            e.preventDefault();
            hiddenCloseButton = $(this).closest('.moodle-dialogue-base').find('.closebutton');
            hiddenCloseButton.hide();
        });
        $(document).on('click', '.closebutton', function() {
            if (hiddenCloseButton) {
                hiddenCloseButton.show();
                hiddenCloseButton = null;
            }
        });
        document.addEventListener('keydown', function(event) {
            if (event.key !== 'Escape') {
                return;
            }
            if (screenShareRequired && !screenShareGranted) {
                event.preventDefault();
                showScreenShareGate();
                return;
            }
            var popup = document.querySelector('.mod_quiz_preflight_popup');
            var popupOpen = popup && !popup.classList.contains('yui3-widget-hidden');
            var startAttemptForm = /\/mod\/quiz\/startattempt\.php/i.test(window.location.pathname || '') &&
                document.getElementById('id_cancel');
            if (popupOpen || startAttemptForm) {
                teardownPreflightCapture(camera);
            }
        });
    }

    /**
     * @param {Object} args
     * @return {void}
     */
    function initPreflightSession(args) {
        if (window.__proctorlinkPreflightInit) {
            return;
        }
        window.__proctorlinkPreflightInit = true;
        localStorage.removeItem('eyecheckoff');
        if (document.readyState === 'complete') {
            $('.quizstartbuttondiv [type=submit]').prop("disabled", false);
        } else {
            $(window).on('load', function() {
                $('.quizstartbuttondiv [type=submit]').prop("disabled", false);
            });
        }
        var camera = new Camera(args.cmid, args.mainimage, args.attemptid, args.quizid);
        if (args.securewindow !== 'securewindow') {
            setupPreflightLiveAttemptShell([
                args.cmid, false, true, args.attemptid, args.teacher, args.quizid,
                args.enableeyecheckreal, args.studenthexstring, args.onlinestudent,
                args.securewindow, args.userfullname, args.enablestudentvideo,
                args.enablerecordaudio, args.enableobjectdetect, args.setinterval,
                args.warnings, args.userid, args.usergroup, args.detectionval,
                args.warningEmailThreshold, args.storeallimages,
                // Screen sharing stays 0 as before: this window already holds
                // the share. Screen-sharing-only must carry through, or the
                // attempt would start the webcam.
                0, screenShareOnly ? 1 : 0,
                // Carried through too, or the attempt shell would fall back to
                // counting every alert and the countdown would disagree with
                // what the server actually counts.
                proctorlinkWarningCounts.tabswitch ? 1 : 0,
                proctorlinkWarningCounts.facetrack ? 1 : 0,
                // The attempt shell calls init() again. Without these it would
                // forget the upload ticket and post frames to Moodle instead.
                SCREEN_OK_INTERVAL / 1000,
                uploadBase,
                uploadSessionId,
                uploadToken,
                directFrameUpload ? 1 : 0
            ]);
        }
        // Screen sharing gates Start until the student has shared. Only mark it
        // as gated here: the prompt itself is not opened until they click Attempt
        // or Preview quiz, because init() runs while the preflight form is
        // rendered into view.php and opening it here would put a share prompt on
        // the quiz view page before the student had asked to start anything.
        // With browser security set to the full screen pop-up, starting the
        // attempt replaces this document, and a MediaStream cannot outlive the
        // document that owns it. Asking here would therefore be asking twice:
        // once for a share that is about to be discarded, then again on the
        // attempt page. The attempt page asks for desktop, including when live
        // proctoring is on. Phones and iPads are the only devices that never
        // share, and Start stays available for them.
        if (Number(args.enablescreenshare) && args.securewindow !== 'securewindow' &&
                screenShareAppliesHere()) {
            screenShareRequired = true;
            syncStartButtonForScreenShare();
            openScreenShareGate = function() {
                // Already sharing. Happens when the student shares, cancels the
                // preflight dialogue, then presses Attempt quiz again: the share
                // survives the dialogue closing, so there is nothing left to ask
                // for and re-opening the prompt would just cover the quiz.
                if (screenShareGranted) {
                    hideScreenShareGate();
                    syncStartButtonForScreenShare();
                    return;
                }
                showScreenShareGate();
                syncStartButtonForScreenShare();
            };
        }
        bindPreflightCameraControls(camera);
        if (args.securewindow === 'securewindow' &&
                window.location.href.includes('startattempt.php')) {
            startPreflightCameraWhenReady(camera);
        }
    }

    /**
     * @param {Object} args
     * @param {boolean} useParentLiveStream
     * @return {void}
     */
    function configureLiveAttemptResume(args, useParentLiveStream) {
        attemptMediaResume = {
            mode: 'live',
            cmid: args.cmid,
            attemptid: args.attemptid,
            mainimage: args.mainimage,
            requireAudio: ASK_AUDIO,
            enableRecordAudio: Number(args.enablerecordaudio),
            enableStudentVideo: args.enablestudentvideo,
            storeallimages: Number(args.storeallimages),
            setinterval: args.setinterval
        };
        if (ismobiledevice()) {
            document.body.classList.add('quizproctoring-phone');
            hideStudentIframeFromStudent();
            applyAttemptVideoVisibility(
                getAttemptVideoElement() || document.getElementById('video'),
                0
            );
            if (!useParentLiveStream && Number(args.enablerecordaudio)) {
                startMobileLiveAudioRecording(args.attemptid, args.enablerecordaudio);
            }
            return;
        }
        document.body.classList.remove('quizproctoring-phone');
    }

    /**
     * @param {Object} state
     * @return {void}
     */
    function handleTeacherTerminateQuiz(state) {
        if (quizTerminationInProgress) {
            return;
        }
        quizTerminationInProgress = true;
        releaseAttemptWakeLock();
        window.onbeforeunload = null;
        if (state.attemptid) {
            syncProctorlinkAttemptAudioOwner(state.attemptid);
        }
        var teacherSubmitStarted = false;
        var submitTeacherTerminatedQuiz = function() {
            if (teacherSubmitStarted) {
                return;
            }
            teacherSubmitStarted = true;
            window.clearTimeout(flushTimer);
            stopAttemptMediaTracks();
            Service.call('send_alert', {
                quizid: state.quizid,
                userid: state.userid,
                attemptid: state.attemptid,
                quizsubmit: 1
            }).then(function(response) {
                if (response && response.errorcode) {
                    quizTerminationInProgress = false;
                    $(document).trigger('popup', response.error);
                } else if (response && response.success) {
                    $(document).trigger('popup', response.msg);
                    setTimeout(function() {
                        navigateTop(response.url);
                    }, 3000);
                } else {
                    quizTerminationInProgress = false;
                }
                return null;
            }).catch(function() {
                quizTerminationInProgress = false;
            });
        };
        var flushTimer = window.setTimeout(submitTeacherTerminatedQuiz, 8000);
        flushProctorlinkAudioUpload(false, getProctorlinkAudioFlushMeta(state.attemptid, state.quizid))
            .then(function() {
                submitTeacherTerminatedQuiz();
                return null;
            }).catch(function() {
                submitTeacherTerminatedQuiz();
            });
    }

    /**
     * @param {Object} state
     * @return {void}
     */
    function onLiveStudentIframeReady(state) {
        state.iframeReady = true;
        liveStudentIframeReady = true;
        if (parentMediaRelayUnsupported) {
            notifyParentMediaUnavailable(document.querySelector('.student-iframe-container iframe'));
        }
        syncLiveStudentParentMedia(localMediaStream);
        if (Number(state.enablerecordaudio) &&
                !mediaStreamHasLiveAudio(localMediaStream) &&
                !state.useParentLiveStream) {
            startMobileLiveAudioRecording(state.attemptid, state.enablerecordaudio);
        }
    }

    /**
     * @param {Object} state
     * @param {string} imageData
     * @return {void}
     */
    function onLiveStudentIframeImage(state, imageData) {
        if (state.useParentLiveStream) {
            return;
        }
        state.responseReceived = true;
        state.iframeMissCount = 0;
        liveIframeImageSeen = true;
        lastLiveIframeImageAt = Date.now();
        publisherReconnectGraceUntil = 0;
        clearMediaDisabledAlertState();
        // Keep phone interval captures while the tab is backgrounded (same as
        // Monitor / Verify later). Skipping here left empty slots on mobile.
        uploadLiveIframeProctoringImage(state.camera, imageData);
    }

    /**
     * @param {MessageEvent} event
     * @param {Object} state
     * @return {void}
     */
    function handleLiveStudentIframeMessage(event, state) {
        if (event.origin !== externalserver || !event.data) {
            return;
        }
        var data = event.data;
        if (data.type === 'camera_ready' || data.type === 'video_ready') {
            parentVideoHandedOff = true;
            liveIframeImageSeen = true;
            lastLiveIframeImageAt = Date.now();
            publisherReconnectGraceUntil = 0;
            clearMediaDisabledAlertState();
            return;
        }
        if (data.type === 'audio_ready') {
            return;
        }
        if (data.type === 'parent-media-ack') {
            parentMediaRelayConfirmed = true;
            parentMediaUseWebRtcBridge = false;
            return;
        }
        if (data.type === 'media-permission-changed') {
            if (data.state === 'denied' || data.state === 'prompt') {
                liveIframeImageSeen = false;
                publisherReconnectGraceUntil = 0;
                handleAttemptMediaLost(state.cmid, state.attemptid, state.mainimage);
            } else if (data.state === 'granted') {
                clearMediaDisabledAlertState();
                if (!liveUseParentMedia && isAndroidPhone()) {
                    scheduleAndroidIframeRecovery();
                } else if (!mediaAcquireInProgress &&
                        (!mediaStreamHasLiveVideo(localMediaStream) ||
                            (ASK_AUDIO && !mediaStreamHasLiveAudio(localMediaStream)))) {
                    restartAttemptMediaFromResume();
                }
            }
            return;
        }
        if (data.type === 'parent-media-relay-failed') {
            if (isWebKitBrowser() && !parentMediaRelayConfirmed) {
                parentMediaUseWebRtcBridge = true;
                lastParentRelayPostAt = 0;
                scheduleParentStreamRelay();
            }
            return;
        }
        if (data.type === 'parent-rtc-answer') {
            if (parentRtcPc && data.offerId === parentRtcOfferId && data.sdp) {
                var pcForAnswer = parentRtcPc;
                pcForAnswer.setRemoteDescription({type: 'answer', sdp: data.sdp}).then(function() {
                    var queued = parentRtcPendingIce.splice(0);
                    return Promise.all(queued.map(function(cand) {
                        return pcForAnswer.addIceCandidate(cand).catch(function() {
                            return null;
                        });
                    }));
                }).catch(function() {
                    return null;
                });
            }
            return;
        }
        if (data.type === 'parent-rtc-ice') {
            if (parentRtcPc && data.offerId === parentRtcOfferId && data.candidate) {
                if (parentRtcPc.remoteDescription) {
                    parentRtcPc.addIceCandidate(data.candidate).catch(function() {
                        return null;
                    });
                } else {
                    parentRtcPendingIce.push(data.candidate);
                }
            }
            return;
        }
        if (data.type === 'ready' || data.type === 'need-parent-media') {
            if (data.type === 'ready') {
                onLiveStudentIframeReady(state);
            } else if (parentMediaRelayUnsupported) {
                notifyParentMediaUnavailable(document.querySelector('.student-iframe-container iframe'));
                syncLiveStudentParentMedia(localMediaStream);
            } else {
                parentVideoHandedOff = false;
                lastParentRelayPostAt = 0;
                scheduleParentStreamRelay();
            }
            return;
        }
        if (data.type === 'proctoring_image') {
            onLiveStudentIframeImage(state, data.imageData);
            return;
        }
        if (data.type === 'proctoring-alert') {
            Service.call('send_alert', {
                quizid: state.quizid,
                userid: state.userid,
                attemptid: state.attemptid,
                alertmessage: data.text,
                teacherid: data.teacherid
            }).then(function(response) {
                if (response && response.errorcode) {
                    $(document).trigger('popup', response.error);
                } else if (response && response.success) {
                    $(document).trigger('popup', data.text);
                }
                return null;
            }).catch(function() {
                return null;
            });
            return;
        }
        if (data.type === 'disable-eye-tracking') {
            EyeTracking.applyRemoteDisable(true);
            Service.call('realtime_detection', {
                cmid: state.camera.cmid,
                attemptid: state.attemptid,
                validate: 'eyecheckoff'
            }).catch(function() {
                return null;
            });
            return;
        }
        if (data.type === 'enable-eye-tracking') {
            Service.call('set_eye_tracking', {
                cmid: state.camera.cmid,
                attemptid: state.attemptid,
                userid: state.userid,
                action: 'enable',
            }).then(function(response) {
                if (response && response.success && response.iseyecheck) {
                    $(document).trigger('eye-tracking-enabled');
                }
                return null;
            }).catch(function() {
                return null;
            });
            return;
        }
        if (data.type === 'terminate-quiz') {
            handleTeacherTerminateQuiz(state);
        }
    }

    /**
     * Ask the live student frame for one interval snapshot.
     *
     * @param {Object} state
     * @return {string} sent, wait or retry
     */
    function pollLiveStudentIframe(state) {
        if (shouldSuppressMediaAlerts() || quizTerminationInProgress) {
            return 'retry';
        }
        var pollWin = getActiveStudentIframeWindow();
        if (state.iframeReady && (!USE_AUDIO || mobileAudioPermissionSettled)) {
            // "ready" is sent before the camera starts. Do not treat that as a
            // live stream, or a slow non-English reload looks like a disabled device.
            var assumeVideo = liveIframeImageSeen &&
                ((Date.now() - lastLiveIframeImageAt) < (proctorTimeIntervalMs * 2));
            reportMissingMediaIfNeeded(state.cmid, state.attemptid, state.mainimage, {
                assumeVideo: assumeVideo
            });
        }
        if (state.iframeReady && pollWin) {
            if (!state.responseReceived) {
                state.iframeMissCount += 1;
                if (state.iframeMissCount >= 5) {
                    state.iframeMissCount = 0;
                    try {
                        postStudentIframeInit(pollWin, liveUseParentMedia);
                    } catch (e) {
                        state.iframeReady = false;
                        liveStudentIframeReady = false;
                    }
                }
            } else {
                state.iframeMissCount = 0;
            }
            if (proctorCaptureInFlight || shouldSkipProctorIntervalCapture()) {
                return 'wait';
            }
            state.responseReceived = false;
            var pollEl = document.querySelector('.student-iframe-container iframe');
            if (!canPostToLiveStudentIframe(pollEl)) {
                return;
            }
            try {
                pollWin.postMessage({
                    type: 'get_proctoring_image',
                    timestamp: Date.now()
                }, externalserver);
            } catch (error) {
                state.iframeReady = false;
                liveStudentIframeReady = false;
                return 'retry';
            }
            return 'sent';
        }
        if (pollWin) {
            postStudentIframeInit(pollWin, liveUseParentMedia);
            return 'retry';
        }
        state.iframeReady = false;
        liveStudentIframeReady = false;
        return 'retry';
    }

    /**
     * Queue the next live-frame snapshot on the quiz interval.
     *
     * @param {number} delayms
     * @return {void}
     */
    function armLiveProctorPoll(delayms) {
        if (liveProctorImageInterval) {
            window.clearTimeout(liveProctorImageInterval);
            liveProctorImageInterval = null;
        }
        if (!liveProctorPollState) {
            return;
        }
        liveProctorImageInterval = window.setTimeout(function() {
            liveProctorImageInterval = null;
            var state = liveProctorPollState;
            if (!state || quizTerminationInProgress) {
                return;
            }
            var intervalms = getProctorIntervalMs(state.setinterval);
            proctorTimeIntervalMs = intervalms;
            var remaining = msUntilNextProctorCapture(intervalms);
            if (remaining > 0) {
                armLiveProctorPoll(remaining);
                return;
            }
            var result = pollLiveStudentIframe(state);
            if (result === 'sent') {
                var sentClock = lastProctorImageAt;
                var pollState = state;
                armLiveProctorPoll(intervalms);
                // The frame comes back on a later message. If it never does, the
                // clock did not move and waiting the whole interval would skip one.
                window.setTimeout(function() {
                    if (liveProctorPollState !== pollState || lastProctorImageAt !== sentClock) {
                        return;
                    }
                    armLiveProctorPoll(1000);
                }, 8000);
                return;
            }
            if (result === 'wait') {
                armLiveProctorPoll(Math.max(1000, msUntilNextProctorCapture(intervalms)));
                return;
            }
            armLiveProctorPoll(1000);
        }, Math.max(0, delayms));
    }

    /**
     * @param {Object} state
     * @param {boolean} [immediate]
     * @return {void}
     */
    function startLiveStudentIframePolling(state, immediate) {
        if (shouldSuppressMediaAlerts() || quizTerminationInProgress) {
            return;
        }
        if (!liveStudentIframeReady) {
            state.iframeReady = false;
        }
        var iframeWin = getActiveStudentIframeWindow();
        var preferLocal = mediaStreamHasLiveVideo(localMediaStream);
        if (preferLocal) {
            if (state.camera) {
                scheduleLocalProctorImageCapture(
                    state.camera, state.setinterval, null, Boolean(immediate)
                );
            }
            tryRelayParentStreamToStudentIframe();
            if (iframeWin && !state.iframeReady) {
                postStudentIframeInit(iframeWin, true);
            }
            return;
        }
        stopLocalProctorImageCapture();
        stopLiveIframeProctorImageCapture();
        liveProctorPollState = state;
        var intervalms = getProctorIntervalMs(state.setinterval);
        proctorTimeIntervalMs = intervalms;
        if (state.attemptid) {
            var stored = readProctorStamp('image', state.attemptid);
            if (stored > lastProctorImageAt) {
                lastProctorImageAt = stored;
            }
        }
        var delayms = msUntilNextProctorCapture(intervalms);
        if (!lastProctorImageAt) {
            delayms = immediate ? 400 : 800;
        } else if (delayms < 200) {
            delayms = 200;
        }
        armLiveProctorPoll(delayms);
    }

    /**
     * Tell the embedded LiveKit iframe to re-check browser site permissions.
     *
     * @return {void}
     */
    function postStudentPermissionSync() {
        var iframeEl = document.querySelector('.student-iframe-container iframe');
        if (!canPostToLiveStudentIframe(iframeEl)) {
            return;
        }
        try {
            iframeEl.contentWindow.postMessage({
                type: 'media-permission-sync',
                timestamp: Date.now()
            }, externalserver);
        } catch (syncErr) {
            // Ignore.
        }
    }

    /**
     * On Android, bounce only the LiveKit iframe if granted permissions stay stuck.
     *
     * @return {void}
     */
    function scheduleAndroidIframeRecovery() {
        if (androidPermRecoverTimer) {
            window.clearTimeout(androidPermRecoverTimer);
            androidPermRecoverTimer = null;
        }
        if (!isAndroidPhone() || quizTerminationInProgress || shouldSuppressMediaAlerts()) {
            return;
        }
        liveIframeImageSeen = false;
        publisherReconnectGraceUntil = Date.now() + 8000;
        postStudentPermissionSync();
        androidPermRecoverTimer = window.setTimeout(function() {
            androidPermRecoverTimer = null;
            if (quizTerminationInProgress || shouldSuppressMediaAlerts() || liveIframeImageSeen) {
                return;
            }
            reviveLiveStudentPublisher(true);
        }, 2800);
    }

    /**
     * Watch Permissions API + focus/visibility on attempt pages so toggling
     * camera/microphone settings on mobile auto-recovers cleanly.
     *
     * @param {Object} args
     * @return {void}
     */
    function bindAttemptPermissionSync(args) {
        if (attemptPermissionSyncBound) {
            return;
        }
        attemptPermissionSyncBound = true;
        var prevStates = {};
        var checkAndSync = function() {
            if (quizTerminationInProgress || shouldSuppressMediaAlerts() ||
                    document.visibilityState === 'hidden') {
                return;
            }
            if (!navigator.permissions || typeof navigator.permissions.query !== 'function') {
                if (!liveUseParentMedia && isAndroidPhone()) {
                    postStudentPermissionSync();
                }
                return;
            }
            var permNames = ASK_AUDIO ? ['camera', 'microphone'] : ['camera'];
            Promise.all(permNames.map(function(name) {
                return navigator.permissions.query({name: name}).then(function(st) {
                    return {name: name, state: st.state};
                }).catch(function() {
                    return {name: name, state: 'unsupported'};
                });
            })).then(function(results) {
                if (quizTerminationInProgress || shouldSuppressMediaAlerts()) {
                    return;
                }
                var anyDenied = false;
                var transitionedToGranted = false;
                results.forEach(function(item) {
                    var prev = prevStates[item.name];
                    prevStates[item.name] = item.state;
                    if (item.state === 'denied' || (item.state === 'prompt' && prev === 'granted')) {
                        anyDenied = true;
                    }
                    if (item.state === 'granted' && prev && prev !== 'granted') {
                        transitionedToGranted = true;
                    }
                });
                if (anyDenied) {
                    liveIframeImageSeen = false;
                    publisherReconnectGraceUntil = 0;
                    if (!liveUseParentMedia && isAndroidPhone()) {
                        postStudentPermissionSync();
                    }
                    handleAttemptMediaLost(args.cmid, args.attemptid, args.mainimage);
                    return;
                }
                var allGranted = results.every(function(item) {
                    return item.state === 'granted' || item.state === 'unsupported';
                });
                if (!allGranted) {
                    return;
                }
                if (transitionedToGranted) {
                    clearMediaDisabledAlertState();
                }
                if (!liveUseParentMedia && isAndroidPhone()) {
                    if (transitionedToGranted) {
                        scheduleAndroidIframeRecovery();
                    } else {
                        postStudentPermissionSync();
                    }
                } else if (!mediaAcquireInProgress &&
                        (!mediaStreamHasLiveVideo(localMediaStream) ||
                            (ASK_AUDIO && !mediaStreamHasLiveAudio(localMediaStream)))) {
                    restartAttemptMediaFromResume();
                }
            }).catch(function() {
                return null;
            });
        };

        if (navigator.permissions && typeof navigator.permissions.query === 'function') {
            (ASK_AUDIO ? ['camera', 'microphone'] : ['camera']).forEach(function(name) {
                navigator.permissions.query({name: name}).then(function(status) {
                    prevStates[name] = status.state;
                    var onChange = function() {
                        checkAndSync();
                    };
                    if (typeof status.addEventListener === 'function') {
                        status.addEventListener('change', onChange);
                    } else {
                        status.onchange = onChange;
                    }
                    return null;
                }).catch(function() {
                    return null;
                });
            });
        }
        window.addEventListener('focus', checkAndSync);
        window.addEventListener('pageshow', checkAndSync);
        document.addEventListener('visibilitychange', checkAndSync);
    }

    /**
     * @param {Object} args
     * @return {Camera}
     */
    function startOnlineStudentLiveSession(args) {
        claimLiveStreamOwnership(args.quizid, args.attemptid);
        setupTopLevelAttemptShell(args.attemptid, args.cmid);
        liveProctoringParentActive = true;
        window.proctorlinkLiveAudioParent = true;
        if (!getStoredVideoPosition()) {
            resetVideoPositionToDefault();
        }
        var iframeContainer = $("<div>").addClass("student-iframe-container");
        var baseUrl = `${externalserver}/student`;
        var params = new URLSearchParams({
            id: args.studenthexstring,
            name: args.userfullname,
            examId: args.quizid,
            attemptid: args.attemptid,
            room: args.room,
            parentOrigin: window.location.origin
        });
        var useParentLiveStream = !ismobiledevice() || isIosPhone() ||
            mediaStreamHasLiveVideo(localMediaStream);
        // iPhone, iPad and Mac prompt again for the LiveKit origin. This page
        // is the only getUserMedia. The frame publishes clones of that stream.
        if (isAppleDevice()) {
            useParentLiveStream = true;
        }
        liveUseParentMedia = useParentLiveStream && !isAndroidPhone();
        if (liveUseParentMedia) {
            params.set('useParentMedia', '1');
        }
        var iframeUrl = `${baseUrl}?${params.toString()}`;
        var iframe = $("<iframe>")
            .attr({
                'frameborder': '0',
                'allow': 'camera; microphone; autoplay; fullscreen',
            })
            .on('load', function() {
                if (!iframe.attr('src')) {
                    return;
                }
                postStudentIframeInit(iframe[0].contentWindow, liveUseParentMedia);
            });
        iframeContainer.append(iframe);
        $('body').append(iframeContainer);
        // Off-screen but display:block before navigation, or phones never
        // start the publisher. Phones set src now. Apple still does not open
        // the camera in that frame: useParentMedia tells it to wait for the
        // tracks this page already allowed.
        hideStudentIframeFromStudent();
        if (ismobiledevice()) {
            iframe.attr('src', iframeUrl);
        }
        appendAttemptVideo(args.enablestudentvideo);
        $('<canvas>').attr({
            id: 'canvas',
            width: '280',
            height: '240',
            'style': 'display: none;'
        }).appendTo('body');
        configureLiveAttemptResume(args, useParentLiveStream);
        if (attemptMediaResume) {
            attemptMediaResume.liveIframeUrl = iframeUrl;
        }
        bindTabSwitchListener(args.cmid, args.attemptid, args.mainimage);
        bindAttemptPermissionSync(args);
        var camera = new Camera(args.cmid, args.mainimage, args.attemptid, args.quizid);
        if (attemptMediaResume) {
            attemptMediaResume.camera = camera;
        }
        if (useParentLiveStream) {
            // Desktop and Apple keep one camera in this page. LiveKit publishes
            // clones of it. Other phones leave the lens to the publisher.
            var desktopCamera = !ismobiledevice();
            whenSecurePopupLayoutReady().then(function() {
                if (desktopCamera || liveUseParentMedia) {
                    return null;
                }
                return waitForPublisherCamera(4000);
            }).then(function() {
                if (!desktopCamera && !liveUseParentMedia && liveIframeImageSeen) {
                    // The student frame already published. Opening the camera
                    // here takes that lens and the teacher room goes blank.
                    liveUseParentMedia = false;
                    if (typeof liveProctorPollingResume === 'function') {
                        liveProctorPollingResume(true);
                    }
                    return null;
                }
                return startOnlineProctoringWebcam(
                    args.cmid, args.attemptid, args.mainimage, ASK_AUDIO, Number(args.enablerecordaudio)
                );
            }).then(function(stream) {
                if (!iframe.attr('src')) {
                    iframe.attr('src', iframeUrl);
                }
                window.setTimeout(function() {
                    if (typeof liveProctorPollingResume === 'function') {
                        liveProctorPollingResume();
                    } else if (camera) {
                        scheduleLocalProctorImageCapture(camera, args.setinterval, null);
                    }
                }, 0);
                if (!stream || !camera) {
                    return null;
                }
                camera.video = document.getElementById('video');
                camera.canvas = document.getElementById('canvas');
                if (camera.video && localMediaStream) {
                    attachStreamToVideoElement(camera.video, localMediaStream);
                    applyAttemptVideoVisibility(camera.video, args.enablestudentvideo);
                }
                scheduleParentStreamRelay();
                return null;
            }).catch(function() {
                return null;
            });
        }
        bindMobileAudioGestureRetry(
            args.attemptid, args.enablerecordaudio, args.cmid, args.mainimage
        );
        var state = {
            iframeReady: false,
            responseReceived: true,
            iframeMissCount: 0,
            useParentLiveStream: useParentLiveStream,
            camera: camera,
            cmid: args.cmid,
            attemptid: args.attemptid,
            mainimage: args.mainimage,
            setinterval: args.setinterval,
            quizid: args.quizid,
            userid: args.userid,
            enablerecordaudio: args.enablerecordaudio
        };
        window.addEventListener('message', function(event) {
            handleLiveStudentIframeMessage(event, state);
        });
        liveProctorPollingResume = function(immediate) {
            startLiveStudentIframePolling(state, immediate);
        };
        liveProctorPollingResume();
        return camera;
    }

    var init = function(cmid, mainimage, verifyduringattempt = true, attemptid = null,
        teacher, quizid, enableeyecheckreal, studenthexstring,
        onlinestudent = 0, securewindow = null, userfullname,
        enablestudentvideo = 1, enablerecordaudio = 0, enableobjectdetect = 1, setinterval = 300,
        warnings = 0, userid = null, usergroup = '', detectionval = null, warningEmailThreshold = 0,
        storeallimages = 0, enablescreenshare = 0, screenshareonly = 0,
        warnontabswitch = 1, warnonfacetrack = 1, screenokinterval = 0,
        uploadbase = '', uploadsessionid = '', uploadtoken = '', directframes = 0) {
        screenShareOnly = Boolean(Number(screenshareonly));
        directFrameUpload = Boolean(Number(directframes));
        uploadCmid = cmid || 0;
        uploadAttemptId = attemptid || 0;
        // Empty unless Monitor or Verify later was issued a ticket. Verify
        // live leaves the uploader switched off.
        configureFrameUpload(uploadbase, uploadsessionid, uploadtoken);
        if (!frameUploadEnabled() && window.__proctorlinkFrameUpload &&
                window.__proctorlinkFrameUpload.token) {
            var heldTicket = window.__proctorlinkFrameUpload;
            if (heldTicket.direct) {
                directFrameUpload = true;
            }
            if (!uploadAttemptId && heldTicket.attemptid) {
                uploadAttemptId = heldTicket.attemptid;
            }
            configureFrameUpload(heldTicket.base, heldTicket.sessionid, heldTicket.token);
        }
        if (directFrameUpload) {
            bindUploadedFrameSeal();
        }
        // Seconds from the site setting, held in ms because every other timer
        // here is in ms. Zero means the site does not keep these stills.
        SCREEN_OK_INTERVAL = Math.max(0, Number(screenokinterval) || 0) * 1000;
        // The attempt shell captures in the parent window. The quiz iframe is
        // the page that was rendered with the ticket, so it hands that ticket up.
        if (uploadToken && window.parent && window.parent !== window) {
            try {
                window.parent.__proctorlinkFrameUpload = {
                    base: uploadBase,
                    sessionid: uploadSessionId,
                    token: uploadToken,
                    direct: directFrameUpload ? 1 : 0,
                    cmid: uploadCmid,
                    attemptid: uploadAttemptId,
                    screenok: SCREEN_OK_INTERVAL / 1000
                };
            } catch (e) {
                // A cross-origin parent cannot take the ticket.
            }
        }
        // The server decides the auto-submit; these only keep the countdown the
        // student sees honest about which alerts are actually being counted.
        proctorlinkWarningCounts.tabswitch = Boolean(Number(warnontabswitch));
        proctorlinkWarningCounts.facetrack = Boolean(Number(warnonfacetrack));
        // Mic is mandatory when live proctoring OR audio recording is enabled.
        // Recording itself still follows enablerecordaudio only (USE_AUDIO).
        ASK_AUDIO = Boolean(Number(enablerecordaudio) || Number(onlinestudent));
        USE_AUDIO = Boolean(Number(enablerecordaudio));
        if (screenShareOnly) {
            // Neither the camera nor the microphone is ever requested in this mode.
            ASK_AUDIO = false;
            USE_AUDIO = false;
        }
        mobileAudioPermissionSettled = !ASK_AUDIO;
        if (ASK_AUDIO) {
            markMicrophoneSettleGrace(8000);
        }
        var intervalSeconds = Number(setinterval);
        if (!intervalSeconds || intervalSeconds < 1) {
            intervalSeconds = 300;
        }
        proctorTimeIntervalMs = intervalSeconds * 1000;
        if (attemptid) {
            var storedImageAt = readProctorStamp('image', attemptid);
            if (storedImageAt > lastProctorImageAt) {
                lastProctorImageAt = storedImageAt;
            }
        }
        if (!verifyduringattempt) {
            initPreflightSession({
                cmid: cmid,
                mainimage: mainimage,
                attemptid: attemptid,
                quizid: quizid,
                teacher: teacher,
                enableeyecheckreal: enableeyecheckreal,
                studenthexstring: studenthexstring,
                onlinestudent: onlinestudent,
                securewindow: securewindow,
                userfullname: userfullname,
                enablestudentvideo: enablestudentvideo,
                enablerecordaudio: enablerecordaudio,
                enableobjectdetect: enableobjectdetect,
                setinterval: setinterval,
                warnings: warnings,
                userid: userid,
                usergroup: usergroup,
                detectionval: detectionval,
                warningEmailThreshold: warningEmailThreshold,
                storeallimages: storeallimages,
                enablescreenshare: enablescreenshare
            });
            return;
        }
        // Any embedded Moodle frame (named shell iframe or otherwise) must not
        // start camera / live publish. Parent shell owns the stream. Claiming
        // ownership from an iframe was wiping the parent video after Start.
        if (isEmbeddedBrowsingContext()) {
                installQuizInteractionLocks();
                window.onbeforeunload = null;
                require(['core_form/changechecker'], function(FormChangeChecker) {
                    if (FormChangeChecker.disableAllChecks) {
                        FormChangeChecker.disableAllChecks();
                    }
                    if (FormChangeChecker.resetAllFormDirtyStates) {
                        FormChangeChecker.resetAllFormDirtyStates();
                    }
                });
                return;
            }
            resetStaleProctorlinkShellState();
            if (liveProctoringParentActive) {
                return;
            }
            localStorage.setItem('quizid', JSON.stringify(quizid));
            if (attemptid) {
                syncProctorlinkAttemptAudioOwner(attemptid);
                // The identity photo is taken once. Later attempts skip that
                // step, so the device has to be written onto each attempt.
                reportAttemptDevice(cmid, attemptid);
            }
            syncWarningThresholdFromServer(warnings, attemptid);
            localStorage.setItem('warningEmailThreshold', JSON.stringify(warningEmailThreshold));
            objectDetectionEnabled = Number(enableobjectdetect) === 1;
            if (objectDetectionEnabled) {
                scheduleObjectDetectionPreload();
            }
            EyeTracking.configure({
                onTiltAlert: function(cmid, attemptid, mainimage, imageData) {
                    realtimeDetection(cmid, attemptid, mainimage, 'eyesnotopen', imageData);
                },
                captureFrame: captureVideoFrameDataUrl,
                isTerminationInProgress: function() {
                    return quizTerminationInProgress;
                },
                shouldSkipFrame: function() {
                    return shouldSuppressMediaAlerts() ||
                        (ismobiledevice() && document.visibilityState === 'hidden');
                },
            });
            EyeTracking.initFromQuizSettings(enableeyecheckreal, detectionval);
            EyeTracking.bindDocumentEvents();
            if (EyeTracking.isEnabled()) {
                EyeTracking.schedulePreload();
            }
            installQuizInteractionLocks();
            var room = `${studenthexstring}_${quizid}`;
            if (usergroup != '') {
                room = `${studenthexstring}_${quizid}_${usergroup}`;
            }

            // One tab owns proctoring. Pasting the attempt URL into another tab
            // claims ownership here and locks the previous tab so camera, screen
            // share, and tab-switch cannot be skipped by closing the first tab.
            if (attemptid) {
                claimAttemptProctorOwnership(quizid, attemptid);
            }
            // Live proctoring streams the webcam, so it never runs without one.
            // Always start (or take over) in this window. Skipping when another
            // tab held the live stream left a naked quiz page with no watches.
            var liveStudent = Number(onlinestudent) && !screenShareOnly;
            if (liveStudent) {
                if (isOtherWindowPublishingLive(quizid, attemptid)) {
                    // Take over the publisher slot; the other tab loses ownership
                    // via claimAttemptProctorOwnership and tears itself down.
                    liveStreamOwnerId = null;
                }
                startOnlineStudentLiveSession({
                    cmid: cmid,
                    mainimage: mainimage,
                    attemptid: attemptid,
                    quizid: quizid,
                    studenthexstring: studenthexstring,
                    userfullname: userfullname,
                    room: room,
                    enablestudentvideo: enablestudentvideo,
                    enablerecordaudio: enablerecordaudio,
                    setinterval: setinterval,
                    storeallimages: storeallimages,
                    userid: userid
                });
                // The webcam session does not ask for the screen. Desktop still
                // has to, including inside the browser-security popup.
                requestAttemptScreenShare(enablescreenshare);
            } else {
                setupTopLevelAttemptShell(attemptid, cmid);

                // Live proctoring is off, so nothing else creates a stream
                // iframe. Without this a refresh mid-attempt would leave a
                // screen-sharing quiz with no frame to re-share from.
                requestAttemptScreenShare(enablescreenshare);

                liveProctoringParentActive = true;
                window.proctorlinkLiveAudioParent = Boolean(Number(enablerecordaudio));
                if (!getStoredVideoPosition()) {
                    resetVideoPositionToDefault();
                }
                if (screenShareOnly) {
                    // No webcam: no camera, no interval captures, and no resume
                    // state (left null, so nothing can restart the camera later).
                    // Tab switches still warn. The Camera object is only here so
                    // those warnings have somewhere to appear. The screen is not
                    // captured on the summary page or while the student is
                    // outside the quiz.
                    attemptMediaResume = null;
                    new Camera(cmid, mainimage, attemptid, quizid);
                    bindTabSwitchListener(cmid, attemptid, mainimage);
                    return;
                }
                attemptMediaResume = {
                    mode: 'local',
                    cmid: cmid,
                    attemptid: attemptid,
                    mainimage: mainimage,
                    requireAudio: ASK_AUDIO,
                    enableRecordAudio: enablerecordaudio,
                    enableStudentVideo: enablestudentvideo,
                    teacher: teacher,
                    setinterval: setinterval,
                    quizid: quizid,
                    verifyduringattempt: verifyduringattempt,
                    storeallimages: Number(storeallimages)
                };
                setupLocalMedia(cmid, mainimage, verifyduringattempt, attemptid,
                    teacher, enablestudentvideo, enablerecordaudio, setinterval,
                    quizid);
                bindMobileAudioGestureRetry(
                    attemptid, enablerecordaudio, cmid, mainimage
                );
            }
        registerVideoPositionSave();
    };

    /**
     * Reattach a camera and microphone that are already open.
     *
     * @param {int} cmid - cmid
     * @param {boolean} mainimage - boolean value
     * @param {boolean} verifyduringattempt - boolean value
     * @param {int} attemptid - Attempt Id
     * @param {boolean} enablestudentvideo - boolean value
     * @param {boolean} enablerecordaudio - boolean value
     * @param {bigint} setinterval - int value
     * @param {int} quizid - int value
     * @return {boolean} true when the existing stream was reused
     */
    function reuseExistingLocalMedia(cmid, mainimage, verifyduringattempt, attemptid,
            enablestudentvideo, enablerecordaudio, setinterval, quizid) {
        if (localMediaStream &&
                !mediaStreamHasLiveVideo(localMediaStream) &&
                !mediaStreamHasLiveAudio(localMediaStream)) {
            localMediaStream = null;
        }
        if (localMediaStream === null) {
            return false;
        }
        if (verifyduringattempt) {
            var existingVideo = document.querySelector('video.quizaccess_quizproctoring-video');
            if (!existingVideo) {
                $('<canvas>').attr({id: 'canvas', width: '280',
                    height: '240', 'style': 'display: none;'}).appendTo('body');
                appendAttemptVideo(enablestudentvideo);
                var attemptVideo = getAttemptVideoElement();
                if (attemptVideo) {
                    attachStreamToVideoElement(attemptVideo, localMediaStream);
                }
            } else if (mediaStreamHasLiveVideo(localMediaStream) &&
                    existingVideo.srcObject !== localMediaStream) {
                attachStreamToVideoElement(existingVideo, localMediaStream);
                applyAttemptVideoVisibility(existingVideo, enablestudentvideo);
            }
            if (Number(enablerecordaudio)) {
                attachMicAndStartRecording(localMediaStream, attemptid);
            }
            bindMobileAudioGestureRetry(attemptid, enablerecordaudio, cmid, mainimage);
            var resumeCamera = new Camera(cmid, mainimage, attemptid, quizid);
            resumeCamera.startcamera(localMediaStream);
            if (attemptMediaResume) {
                attemptMediaResume.camera = resumeCamera;
            }
            scheduleLocalProctorImageCapture(resumeCamera, setinterval, null, true);
        }
        return true;
    }

    /**
     * Setup Local Media
     *
     * @param {int} cmid - cmid
     * @param {boolean} mainimage - boolean value
     * @param {boolean} verifyduringattempt - boolean value
     * @param {int} attemptid - Attempt Id
     * @param {boolean} teacher - boolean value
     * @param {boolean} enablestudentvideo - boolean value
     * @param {boolean} enablerecordaudio - boolean value
     * @param {bigint} setinterval - int value
     * @param {int} quizid - int value
     * @param {function} callback - The callback function to execute after setting up the media stream.
     * @return {void}
     */
    function setupLocalMedia(cmid, mainimage, verifyduringattempt, attemptid,
        teacher, enablestudentvideo, enablerecordaudio,
        setinterval, quizid, callback) {
        require(['core/ajax'], function() {
            if (quizTerminationInProgress ||
                    (shouldSuppressMediaAlerts() && !isQuizIframeOnAttemptPage())) {
                if (callback) {
                    callback();
                }
                return;
            }
            if (reuseExistingLocalMedia(cmid, mainimage, verifyduringattempt, attemptid,
                    enablestudentvideo, enablerecordaudio, setinterval, quizid)) {
                if (callback) {
                    callback();
                }
                return;
            }
            var teacherroom = getTeacherroom();
            if (teacherroom !== 'teacher') {
                navigator.getUserMedia = (
                    navigator.getUserMedia ||
                    navigator.webkitGetUserMedia ||
                    navigator.mozGetUserMedia ||
                    navigator.msGetUserMedia
                );
                bindMobileAudioGestureRetry(attemptid, enablerecordaudio, cmid, mainimage);
                beginMediaAcquire(cmid, attemptid, mainimage, USE_AUDIO);
                void whenSecurePopupLayoutReady()
                .then(function() {
                    return preparePopupCameraAccess();
                })
                .then(function() {
                    return requestPreferredUserMediaWithRetry(ASK_AUDIO, false);
                })
                .then(function(stream) {
                    endMediaAcquire();
                    if (quizTerminationInProgress ||
                            (shouldSuppressMediaAlerts() && !isQuizIframeOnAttemptPage())) {
                        if (stream && stream.getTracks) {
                            stream.getTracks().forEach(function(track) {
                                try {
                                    track.stop();
                                } catch (e) {
                                    // Ignore.
                                }
                            });
                        }
                        return null;
                    }
                    localMediaStream = stream;
                    if (verifyduringattempt) {
                        $('<canvas>').attr({id: 'canvas', width: '280',
                            height: '240', 'style': 'display: none;'}).appendTo('body');
                        appendAttemptVideo(enablestudentvideo);
                        if (Number(enablerecordaudio)) {
                            mobileAudioPermissionSettled = false;
                            markMicrophoneSettleGrace(getMicrophoneSettleGraceMs());
                            settleLocalStreamMicrophone(stream, attemptid);
                            bindMobileAudioGestureRetry(
                                attemptid, enablerecordaudio, cmid, mainimage
                            );
                        }
                    }
                    // Keep the quiz-interval webcam stills running on phones too
                    // (Monitor and local capture). Pausing while the page was
                    // hidden left Monitor attempts with no fixed-interval images.
                    bindTabSwitchListener(cmid, attemptid, mainimage);

                    var camera = new Camera(cmid, mainimage, attemptid, quizid);
                    camera.startcamera(stream);
                    if (attemptMediaResume) {
                        attemptMediaResume.camera = camera;
                    }
                    if (objectDetectionEnabled) {
                        const videoEl = document.getElementById('video');
                        const canvasEl = document.getElementById('canvas');
                        startObjectDetectionOnElements(cmid, attemptid, mainimage, videoEl, canvasEl);
                    }
                    if (EyeTracking.isActive()) {
                        const videoEl = document.getElementById('video');
                        const canvasEl = document.getElementById('canvas');
                        if (videoEl && canvasEl) {
                            EyeTracking.start(cmid, attemptid, mainimage, videoEl, canvasEl);
                        }
                    }

                    scheduleLocalProctorImageCapture(camera, setinterval, null);
                    requestAttemptWakeLock();

                    return stream;
                })
                .catch(function() {
                    endMediaAcquire();
                    if (verifyduringattempt && !shouldSuppressMediaAlerts()) {
                        bindTabSwitchListener(cmid, attemptid, mainimage);
                        var camera = new Camera(cmid, mainimage, attemptid, quizid);
                        scheduleLocalProctorImageCapture(camera, setinterval, null);
                        requestAttemptWakeLock();
                        bindMobileAudioGestureRetry(
                            attemptid, enablerecordaudio, cmid, mainimage
                        );
                        if (!shouldDeferMediaDisabledAlert()) {
                            reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
                        }
                        scheduleMissingMediaWarnings(cmid, attemptid, mainimage);
                    }
                })
                .finally(function() {
                    if (callback) {
                        callback();
                    }
                });
            } else {
                localMediaStream = createDummyMediaStream();
                if (callback) {
                    callback();
                }
            }
        });
    }

    /**
     * Checks if the current device is a mobile device.
     *
     * @returns {boolean} True if the device is a mobile device, false otherwise.
     */
    function ismobiledevice() {
        return /Mobi|Android|iPhone|iPad|iPod|Opera Mini|IEMobile|WPDesktop/i.test(navigator.userAgent);
    }

    /**
     * Keep the first numeric segments of a version and drop trailing zeros.
     *
     * @param {string} version Raw version
     * @returns {string}
     */
    function shortVersion(version) {
        if (!version) {
            return '';
        }
        var parts = String(version).split('.');
        var kept = [];
        var i;
        for (i = 0; i < parts.length && kept.length < 3; i++) {
            if (!/^\d+$/.test(parts[i])) {
                break;
            }
            kept.push(parts[i]);
        }
        while (kept.length > 1 && kept[kept.length - 1] === '0') {
            kept.pop();
        }
        return kept.join('.');
    }

    /**
     * @param {string} name Browser brand from the user agent or client hints
     * @returns {string}
     */
    function tidyBrowserName(name) {
        var key = String(name || '').toLowerCase();
        var names = {
            'google chrome': 'Chrome',
            'microsoft edge': 'Edge',
            'chrome': 'Chrome',
            'edge': 'Edge',
            'firefox': 'Firefox',
            'safari': 'Safari',
            'opera': 'Opera',
            'samsung internet': 'Samsung Internet'
        };
        return names[key] || name;
    }

    /**
     * Browser name and version.
     *
     * @param {string} ua User agent
     * @param {Object|null} hints High-entropy client hints, when the browser provides them
     * @returns {string}
     */
    function browserLabel(ua, hints) {
        var name = '';
        var version = '';
        var brands = hints && hints.fullVersionList;
        if (brands && brands.length) {
            brands.forEach(function(brand) {
                var label = String(brand && brand.brand || '');
                var key = label.toLowerCase();
                if (!label || key === 'chromium' || key.indexOf('not') === 0) {
                    return;
                }
                name = label;
                version = brand.version || version;
            });
        }
        if (!name) {
            var matchers = [
                [/Edg(?:e|A|iOS)?\/([\d.]+)/, 'Edge'],
                [/OPR\/([\d.]+)/, 'Opera'],
                [/SamsungBrowser\/([\d.]+)/, 'Samsung Internet'],
                [/CriOS\/([\d.]+)/, 'Chrome'],
                [/FxiOS\/([\d.]+)/, 'Firefox'],
                [/Firefox\/([\d.]+)/, 'Firefox'],
                [/Chrome\/([\d.]+)/, 'Chrome'],
                [/Version\/([\d.]+).*Safari/, 'Safari']
            ];
            matchers.some(function(matcher) {
                var found = ua.match(matcher[0]);
                if (!found) {
                    return false;
                }
                name = matcher[1];
                version = found[1];
                return true;
            });
        }
        if (!name && /Safari/i.test(ua)) {
            name = 'Safari';
        }
        name = tidyBrowserName(name || 'Unknown browser');
        version = shortVersion(version);
        return version ? (name + ' ' + version) : name;
    }

    /**
     * Safe Exam Browser or LockDown Browser, when the user agent says so.
     *
     * @param {string} ua User agent
     * @returns {string}
     */
    function lockedBrowserLabel(ua) {
        var seb = ua.match(/\bSEB\/([\d.]+)/i);
        if (seb) {
            var sebversion = shortVersion(seb[1]);
            return sebversion ? ('Safe Exam Browser ' + sebversion) : 'Safe Exam Browser';
        }
        if (/LockDown Browser/i.test(ua)) {
            return 'LockDown Browser';
        }
        return '';
    }

    /**
     * Marketing name for a few common Samsung model codes. Other codes stay as-is.
     *
     * @param {string} model Raw model
     * @returns {string}
     */
    function tidyModel(model) {
        model = String(model || '').replace(/\s+/g, ' ').trim();
        if (!model || model.length < 2 || /^(mobile|linux|wv|k)$/i.test(model)) {
            return '';
        }
        var samsung = {
            'SM-S931': 'Galaxy S25',
            'SM-S936': 'Galaxy S25+',
            'SM-S938': 'Galaxy S25 Ultra',
            'SM-S921': 'Galaxy S24',
            'SM-S926': 'Galaxy S24+',
            'SM-S928': 'Galaxy S24 Ultra',
            'SM-S911': 'Galaxy S23',
            'SM-S916': 'Galaxy S23+',
            'SM-S918': 'Galaxy S23 Ultra',
            'SM-S901': 'Galaxy S22',
            'SM-S906': 'Galaxy S22+',
            'SM-S908': 'Galaxy S22 Ultra',
            'SM-G991': 'Galaxy S21',
            'SM-G996': 'Galaxy S21+',
            'SM-G998': 'Galaxy S21 Ultra',
            'SM-A155': 'Galaxy A15',
            'SM-A156': 'Galaxy A15',
            'SM-A356': 'Galaxy A35',
            'SM-A546': 'Galaxy A54',
            'SM-A556': 'Galaxy A55',
            'SM-F741': 'Galaxy Z Flip6',
            'SM-F956': 'Galaxy Z Fold6',
            'SM-F731': 'Galaxy Z Flip5',
            'SM-F946': 'Galaxy Z Fold5'
        };
        var code = model.toUpperCase().match(/SM-[A-Z]\d{3}/);
        if (code && samsung[code[0]]) {
            return 'Samsung ' + samsung[code[0]];
        }
        if (/^sm-|gt-|sch-/i.test(model) && !/samsung/i.test(model)) {
            return 'Samsung ' + model;
        }
        if (/^pixel\b/i.test(model) && !/google/i.test(model)) {
            return 'Google ' + model;
        }
        if (/^(redmi|poco)\b/i.test(model) && !/xiaomi/i.test(model)) {
            return 'Xiaomi ' + model;
        }
        return model;
    }

    /**
     * Android model buried in the user agent.
     *
     * @param {string} ua User agent
     * @returns {string}
     */
    function androidModel(ua) {
        var match = ua.match(/Android [\d.]+;\s*([^;)]+?)(?:\s+Build\/|[;)])/i);
        if (!match) {
            return '';
        }
        return tidyModel(match[1]);
    }

    /**
     * @param {string} ua User agent
     * @returns {string}
     */
    function iosVersion(ua) {
        var match = ua.match(/(?:iPhone|iPad|CPU) OS ([\d_]+)/i);
        return match ? shortVersion(match[1].replace(/_/g, '.')) : '';
    }

    /**
     * @param {string} ua User agent
     * @param {Object|null} hints Client hints
     * @returns {string}
     */
    function windowsLabel(ua, hints) {
        var version = hints && hints.platformVersion;
        if (version) {
            var pieces = String(version).split('.');
            var major = parseInt(pieces[0], 10);
            var minor = parseInt(pieces[1], 10);
            if (major >= 13) {
                return 'Windows 11';
            }
            if (major >= 1) {
                return 'Windows 10';
            }
            if (major === 0 && minor >= 3) {
                return 'Windows 8.1';
            }
            if (major === 0 && minor === 2) {
                return 'Windows 8';
            }
            if (major === 0 && minor === 1) {
                return 'Windows 7';
            }
        }
        var nt = ua.match(/Windows NT ([\d.]+)/);
        if (nt) {
            var names = {
                '6.1': 'Windows 7',
                '6.2': 'Windows 8',
                '6.3': 'Windows 8.1'
            };
            // NT 10.0 is both Windows 10 and 11. The real name needs client hints.
            return names[nt[1]] || 'Windows';
        }
        return 'Windows';
    }

    /**
     * @param {string} ua User agent
     * @param {Object|null} hints Client hints
     * @returns {string}
     */
    function macLabel(ua, hints) {
        var version = hints && hints.platformVersion ? shortVersion(hints.platformVersion) : '';
        if (!version) {
            var match = ua.match(/Mac OS X ([\d_]+)/i);
            if (match) {
                version = shortVersion(match[1].replace(/_/g, '.'));
                // Current Safari and Chrome freeze this value, so it is not the real macOS.
                if (version === '10.15.7' || version === '10.15.6') {
                    version = '';
                }
            }
        }
        return version ? ('macOS ' + version) : 'macOS';
    }

    /**
     * @param {Array<string>} parts Labelled pieces
     * @returns {string}
     */
    function joinDeviceInfo(parts) {
        var text = parts.filter(function(part) {
            return !!part;
        }).join(' | ');
        if (text.length > 255) {
            text = text.substring(0, 255);
        }
        return text || 'Unknown';
    }

    /**
     * Full device description: type, model, system and browser.
     *
     * A phone or tablet includes the model the browser is willing to reveal.
     * Apple does not expose iPhone or MacBook model numbers to a web page.
     *
     * @param {Object|null} [hints] High-entropy user-agent client hints
     * @returns {string}
     */
    function detectDeviceInfo(hints) {
        var ua = navigator.userAgent || '';
        hints = hints || null;
        if (!ua && !hints) {
            return 'Unknown';
        }

        var browser = 'Browser: ' + browserLabel(ua, hints);
        var locked = lockedBrowserLabel(ua);
        if (locked) {
            locked = 'App: ' + locked;
        }

        var platform = hints && hints.platform ? String(hints.platform) : '';
        var touchMac = (navigator.platform === 'MacIntel' || platform === 'macOS') &&
            navigator.maxTouchPoints > 1;

        if ((/iPhone|iPod/i.test(ua) || platform === 'iOS') && !/iPad/i.test(ua) && !touchMac) {
            var iphonemodel = /iPod/i.test(ua) ? 'iPod' : 'iPhone';
            var ios = iosVersion(ua);
            return joinDeviceInfo([
                'Type: Phone',
                'Model: ' + iphonemodel,
                ios ? ('System: iOS ' + ios) : 'System: iOS',
                browser,
                locked
            ]);
        }

        if (/iPad/i.test(ua) || touchMac) {
            var ipados = iosVersion(ua);
            return joinDeviceInfo([
                'Type: Tablet',
                'Model: iPad',
                ipados ? ('System: iPadOS ' + ipados) : 'System: iPadOS',
                browser,
                locked
            ]);
        }

        if (/Android/i.test(ua) || platform === 'Android') {
            var model = tidyModel(hints && hints.model) || androidModel(ua);
            var androidversion = '';
            if (hints && hints.platformVersion) {
                androidversion = shortVersion(hints.platformVersion);
            }
            if (!androidversion) {
                var androidmatch = ua.match(/Android ([\d.]+)/i);
                androidversion = androidmatch ? shortVersion(androidmatch[1]) : '';
            }
            var kind = /Mobile/i.test(ua) ? 'Phone' : 'Tablet';
            return joinDeviceInfo([
                'Type: ' + kind,
                model ? ('Model: ' + model) : '',
                androidversion ? ('System: Android ' + androidversion) : 'System: Android',
                browser,
                locked
            ]);
        }

        if (/blackberry|windows phone|opera mini/i.test(ua)) {
            return joinDeviceInfo([
                'Type: Phone',
                browser,
                locked
            ]);
        }

        if (/Macintosh|Mac OS X|Mac_PowerPC/i.test(ua) || platform === 'macOS') {
            return joinDeviceInfo([
                'Type: Mac',
                'System: ' + macLabel(ua, hints),
                browser,
                locked
            ]);
        }

        if (/Windows|Win32|Win64|WOW64/i.test(ua) || platform === 'Windows') {
            return joinDeviceInfo([
                'Type: Desktop',
                'System: ' + windowsLabel(ua, hints),
                browser,
                locked
            ]);
        }

        if (/CrOS/i.test(ua) || platform === 'Chrome OS') {
            var cros = ua.match(/CrOS\s+\S+\s+([\d.]+)/i);
            var crosversion = cros ? shortVersion(cros[1]) : '';
            return joinDeviceInfo([
                'Type: Desktop',
                crosversion ? ('System: ChromeOS ' + crosversion) : 'System: ChromeOS',
                browser,
                locked
            ]);
        }

        if (/Linux/i.test(ua) || platform === 'Linux') {
            return joinDeviceInfo([
                'Type: Desktop',
                'System: Linux',
                browser,
                locked
            ]);
        }

        return joinDeviceInfo([
            'Type: Desktop',
            browser,
            locked
        ]);
    }

    /**
     * Same description as detectDeviceInfo, after asking Chromium for the real
     * model, Windows/macOS version and browser version. Other browsers resolve
     * immediately with the user-agent result.
     *
     * @returns {Promise<string>}
     */
    function detectDeviceInfoDetailed() {
        var fallback = detectDeviceInfo(null);
        var api = navigator.userAgentData;
        if (!api || typeof api.getHighEntropyValues !== 'function') {
            return Promise.resolve(fallback);
        }
        return new Promise(function(resolve) {
            var done = false;
            var finish = function(value) {
                if (done) {
                    return;
                }
                done = true;
                resolve(value || fallback);
            };
            var timer = setTimeout(function() {
                finish(fallback);
            }, 1200);
            api.getHighEntropyValues([
                'model',
                'platform',
                'platformVersion',
                'fullVersionList'
            ]).then(function(hints) {
                clearTimeout(timer);
                finish(detectDeviceInfo(hints));
            }).catch(function() {
                clearTimeout(timer);
                finish(fallback);
            });
        });
    }

    /**
     * Keep audiorecord IndexedDB owner key aligned with the live attempt.
     *
     * @param {number|string} attemptid
     * @return {void}
     */
    function syncProctorlinkAttemptAudioOwner(attemptid) {
        if (!attemptid) {
            return;
        }
        try {
            localStorage.setItem('proctorlink_attemptid', String(attemptid));
        } catch (e) {
            // Ignore.
        }
        var input = document.querySelector('input[name="attempt"][data-proctorlink-audio-owner="1"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'attempt';
            input.setAttribute('data-proctorlink-audio-owner', '1');
            document.body.appendChild(input);
        }
        input.value = String(attemptid);
    }

    /**
     * Attempt/quiz ids for a final audio flush (IndexedDB owner + upload_audio.php).
     *
     * @param {number|string} [attemptid]
     * @param {number|string} [quizid]
     * @return {{attemptid?: string, quizid?: string}}
     */
    function getProctorlinkAudioFlushMeta(attemptid, quizid) {
        var meta = {};
        if (attemptid) {
            meta.attemptid = String(attemptid);
        }
        var resolvedQuizId = quizid;
        if (!resolvedQuizId) {
            try {
                if (window.__proctorlinkQuizId) {
                    resolvedQuizId = window.__proctorlinkQuizId;
                }
            } catch (e) {
                // Ignore.
            }
        }
        if (!resolvedQuizId) {
            try {
                resolvedQuizId = JSON.parse(localStorage.getItem('quizid'));
            } catch (e2) {
                var raw = localStorage.getItem('quizid');
                if (raw) {
                    resolvedQuizId = String(raw).replace(/^"|"$/g, '');
                }
            }
        }
        if (resolvedQuizId) {
            meta.quizid = String(resolvedQuizId);
        }
        return meta;
    }

    /**
     * @param {boolean} [keepalive]
     * @param {{attemptid?: string|number, quizid?: string|number}|null} [meta]
     * @return {Promise}
     */
    function flushProctorlinkAudioUpload(keepalive, meta) {
        var flushFn = null;
        try {
            if (typeof window.proctorlinkFlushAudioUpload === 'function') {
                flushFn = window.proctorlinkFlushAudioUpload;
            } else if (window.parent && window.parent !== window &&
                    typeof window.parent.proctorlinkFlushAudioUpload === 'function') {
                flushFn = window.parent.proctorlinkFlushAudioUpload.bind(window.parent);
            }
        } catch (e) {
            flushFn = typeof window.proctorlinkFlushAudioUpload === 'function'
                ? window.proctorlinkFlushAudioUpload : null;
        }
        if (typeof flushFn === 'function') {
            try {
                var result = flushFn(!!keepalive, meta || null);
                if (result && typeof result.then === 'function') {
                    return result.catch(function() {
                        return null;
                    });
                }
            } catch (e) {
                // Ignore.
            }
        }
        return Promise.resolve(null);
    }

    /**
     * Proctor-failed auto-submit already finished the attempt server-side.
     * Flush leftover audio (critical on Mac/Safari) before leaving for review.
     *
     * @param {string} url review URL
     * @param {string} [msg] autosubmit message
     * @param {number|string} [attemptid]
     * @param {number|string} [quizid]
     * @return {void}
     */
    function redirectAfterProctorAutoSubmit(url, msg, attemptid, quizid) {
        if (!url || window.__proctorlinkAutoSubmitRedirect) {
            return;
        }
        window.__proctorlinkAutoSubmitRedirect = true;
        quizTerminationInProgress = true;
        releaseAttemptWakeLock();
        window.onbeforeunload = null;
        window.__proctorlinkAllowUnload = true;
        if (attemptid) {
            syncProctorlinkAttemptAudioOwner(attemptid);
        }
        if (msg) {
            $(document).trigger('popup', msg);
        }

        var navigated = false;
        var flushDone = false;
        var minWaitDone = false;
        var go = function() {
            if (navigated || !flushDone || !minWaitDone) {
                return;
            }
            navigated = true;
            stopAttemptMediaTracks();
            navigateTop(url);
        };

        window.setTimeout(function() {
            minWaitDone = true;
            go();
        }, 3000);

        var flushTimer = window.setTimeout(function() {
            flushDone = true;
            go();
        }, 8000);

        // Wait for the POST (no keepalive) so Mac/Safari does not drop FormData.
        flushProctorlinkAudioUpload(false, getProctorlinkAudioFlushMeta(attemptid, quizid))
            .then(function() {
                window.clearTimeout(flushTimer);
                flushDone = true;
                go();
                return null;
            })
            .catch(function() {
                window.clearTimeout(flushTimer);
                flushDone = true;
                go();
            });
    }

    /**
     * Stop camera/mic after a final audio flush so no new clips start.
     *
     * @return {void}
     */
    function stopAttemptMediaTracks() {
        try {
            EyeTracking.stop(false);
        } catch (e) {
            // Ignore.
        }
        releaseAttemptWakeLock();
        stopLocalProctorImageCapture();
        stopLiveIframeProctorImageCapture();
        if (localMediaStream) {
            try {
                localMediaStream.getTracks().forEach(function(track) {
                    try {
                        track.onended = null;
                    } catch (e2) {
                        // Ignore.
                    }
                    track.stop();
                });
            } catch (e) {
                // Ignore.
            }
            localMediaStream = null;
        }
        if (audioStartRetryTimer) {
            window.clearInterval(audioStartRetryTimer);
            audioStartRetryTimer = null;
        }
        userAudioHookStarted = false;
    }

    /**
     * @param {MediaStream} stream
     * @param {number|string} [attemptid]
     * @return {void}
     */
    function startUserAudioRecording(stream, attemptid) {
        if (attemptid) {
            syncProctorlinkAttemptAudioOwner(attemptid);
        }
        var begin = function(audioSource) {
            if (!audioSource || typeof audioSource.getAudioTracks !== 'function') {
                return;
            }
            audioSource.getAudioTracks().forEach(function(track) {
                if (track) {
                    track.enabled = true;
                }
            });
            var tryStart = function(triesLeft) {
                if (userAudioHookStarted) {
                    return;
                }
                if (typeof window.useraudiorecord === 'function') {
                    var started = window.useraudiorecord(audioSource, attemptid);
                    if (started !== false) {
                        userAudioHookStarted = true;
                        if (liveProctoringParentActive) {
                            window.proctorlinkLiveAudioParent = true;
                        }
                    }
                    return;
                }
                if (triesLeft > 0) {
                    window.setTimeout(function() {
                        tryStart(triesLeft - 1);
                    }, 200);
                }
            };
            tryStart(15);
        };
        if (mediaStreamHasLiveAudio(stream)) {
            begin(stream);
            scheduleAudioRecordingRetry(attemptid);
            return;
        }
        ensureMicrophoneOnStream(stream || localMediaStream).then(function(withAudio) {
            localMediaStream = withAudio || stream || localMediaStream;
            if (mediaStreamHasLiveAudio(localMediaStream)) {
                userAudioHookStarted = false;
                begin(localMediaStream);
            }
            scheduleAudioRecordingRetry(attemptid);
            return null;
        }).catch(function() {
            scheduleAudioRecordingRetry(attemptid);
            return null;
        });
    }

    /**
     * First Mac attempt often grants camera before the mic is live, then marks
     * the recorder as started even when monitoring was skipped.
     *
     * @param {number|string} [attemptid]
     * @return {void}
     */
    function scheduleAudioRecordingRetry(attemptid) {
        if (!USE_AUDIO || audioStartRetryTimer || !isMacDesktop()) {
            return;
        }
        var tries = 0;
        audioStartRetryTimer = window.setInterval(function() {
            tries += 1;
            if (quizTerminationInProgress || tries > 20) {
                window.clearInterval(audioStartRetryTimer);
                audioStartRetryTimer = null;
                return;
            }
            if (typeof window.proctorlinkUnlockAudio === 'function') {
                window.proctorlinkUnlockAudio();
            }
            if (userAudioHookStarted &&
                    typeof window.proctorlinkAudioMonitorActive === 'function' &&
                    window.proctorlinkAudioMonitorActive()) {
                window.clearInterval(audioStartRetryTimer);
                audioStartRetryTimer = null;
                return;
            }
            if (userAudioHookStarted &&
                    typeof window.proctorlinkAudioMonitorActive === 'function' &&
                    !window.proctorlinkAudioMonitorActive()) {
                userAudioHookStarted = false;
            }
            if (localMediaStream) {
                startUserAudioRecording(localMediaStream, attemptid);
            }
        }, 500);
    }

    /**
     * @param {MediaStream} stream
     * @param {number|string} attemptid
     * @return {Promise<MediaStream|null>}
     */
    function attachMicAndStartRecording(stream, attemptid) {
        return ensureMicrophoneOnStream(stream).then(function(withAudio) {
            localMediaStream = withAudio || stream || localMediaStream;
            startUserAudioRecording(localMediaStream, attemptid);
            return localMediaStream;
        }).catch(function() {
            return null;
        });
    }

    /**
     * @param {MediaStream} stream
     * @param {number|string} attemptid
     * @return {Promise<MediaStream|null>}
     */
    function settleLocalStreamMicrophone(stream, attemptid) {
        return ensureMicrophoneOnStream(stream).then(function(withAudio) {
            localMediaStream = withAudio || stream;
            if (mediaStreamHasLiveAudio(localMediaStream) ||
                    mediaStreamHasAudioTrack(localMediaStream)) {
                markAudioPermissionSettled();
                if (mediaStreamHasLiveAudio(localMediaStream)) {
                    startUserAudioRecording(localMediaStream, attemptid);
                    clearMediaDisabledAlertState();
                }
            } else if (!isIosPhone()) {
                markAudioPermissionSettled();
            }
            return localMediaStream;
        }).catch(function() {
            return null;
        });
    }

    /**
     * Track warnings for email threshold and, when needed, schedule
     * an adhoc email task via AJAX without affecting quiz flow.
     *
     * @param {int} cmid - course module id
     * @param {int} attemptid - quiz attempt id
     * @return {void}
     */
    function trackWarningAndMaybeQueueEmail(cmid, attemptid) {
        var original = JSON.parse(localStorage.getItem('warningOriginalThreshold')) || 0;
        if (original !== 0) {
            return;
        }

        var warningEmailThreshold = JSON.parse(localStorage.getItem('warningEmailThreshold')) || 0;
        if (warningEmailThreshold <= 0) {
            return;
        }

        var emailCount = JSON.parse(localStorage.getItem('warningEmailCount')) || 0;
        emailCount += 1;
        localStorage.setItem('warningEmailCount', JSON.stringify(emailCount));

        if (emailCount !== warningEmailThreshold) {
            return;
        }

        var quizid = JSON.parse(localStorage.getItem('quizid')) || null;
        if (!quizid) {
            return;
        }

        Service.call('queue_warning_email', {
            cmid: cmid,
            quizid: quizid,
            attemptid: attemptid,
            warningemailcount: emailCount
        }).catch(function() {
            return null;
        });
    }

    /**
     * Repeat a camera or microphone warning for as long as the device stays off.
     * Each popup waits for the quiz time interval.
     *
     * @param {number} cmid
     * @param {number} attemptid
     * @param {boolean} mainimage
     * @return {void}
     */
    function scheduleMissingMediaWarnings(cmid, attemptid, mainimage) {
        if (missingMediaWarningTimer || mainimage) {
            return;
        }
        missingMediaWarningTimer = window.setInterval(function() {
            if (quizTerminationInProgress || shouldSuppressMediaAlerts()) {
                window.clearInterval(missingMediaWarningTimer);
                missingMediaWarningTimer = null;
                return;
            }
            var hasVideo = mediaStreamHasLiveVideo(localMediaStream);
            var hasAudio = mediaStreamHasLiveAudio(localMediaStream);
            if (hasVideo && (!ASK_AUDIO || hasAudio)) {
                window.clearInterval(missingMediaWarningTimer);
                missingMediaWarningTimer = null;
                return;
            }
            reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
        }, getProctorIntervalMs());
    }

    /**
     * Report a camera/microphone disabled warning on the quiz time interval.
     * First detection only starts the timer; the popup (with warnings left) fires later.
     *
     * @param {number} cmid
     * @param {number} attemptid
     * @param {boolean} mainimage
     * @param {string} validatekey
     * @param {string} popupmessage
     * @return {void}
     */
    function reportMediaDisabledOnce(cmid, attemptid, mainimage, validatekey, popupmessage) {
        if (quizTerminationInProgress || shouldSuppressMediaAlerts() || mediaAcquireInProgress) {
            return;
        }
        var now = Date.now();

        // Identity preflight: no realtime camera/mic popups — camera loss uses the
        // video overlay; mic status stays in the setup checks checklist.
        if (mainimage) {
            return;
        }

        if (!lastMediaDisabledAlertAt) {
            lastMediaDisabledAlertAt = now;
            return;
        }
        if ((now - lastMediaDisabledAlertAt) < proctorTimeIntervalMs) {
            return;
        }
        lastMediaDisabledAlertAt = now;

        if (!attemptid) {
            if (popupmessage) {
                $(document).trigger('popup', popupmessage);
            }
            return;
        }

        suppressRealtimePopupUntil = 0;
        Service.call('realtime_detection', {
            cmid: cmid,
            attemptid: attemptid,
            mainimage: mainimage,
            validate: validatekey,
        }).then(function(response) {
            handleRealtimeWarningResponse(
                parseProctoringAjaxResponse(response),
                popupmessage,
                cmid,
                attemptid
            );
            return null;
        }).catch(function(xhr) {
            handleRealtimeWarningXhrError(xhr, popupmessage, cmid, attemptid);
        });
    }

    /**
     * Reset media-disabled alert cooldown.
     *
     * @return {void}
     */
    function clearMediaDisabledAlertState() {
        lastMediaDisabledAlertAt = 0;
    }

    /**
     * Store this browser on the attempt the student is taking now.
     *
     * The identity photo carries it the first time. A later attempt does not
     * take that photo again, so the report would keep showing one device.
     *
     * @param {number} cmid
     * @param {number} attemptid
     * @return {void}
     */
    function reportAttemptDevice(cmid, attemptid) {
        if (!cmid || !attemptid) {
            return;
        }
        detectDeviceInfoDetailed().then(function(info) {
            Service.call('store_image', {
                cmid: cmid,
                attemptid: attemptid,
                mainimage: false,
                devicesync: 1,
                deviceinfo: info
            }).catch(function() {
                return null;
            });
        });
    }

    /**
     * Bind a single tab-switch visibility listener.
     *
     * @param {number} cmid
     * @param {number} attemptid
     * @param {boolean} mainimage
     * @param {Function} [onVisibility]
     * @return {void}
     */
    /**
     * Share of the screen a window must fill to count as maximised.
     *
     * A window tiled to half the screen sits near 0.5, a maximised one above
     * 0.95. The gap is wide, so the exact figure only has to avoid punishing a
     * window that is a little short of the taskbar.
     */
    var SPLITSCREEN_COVERAGE = 0.85;

    /**
     * How long focus must stay away before it counts.
     *
     * Clicking the desktop or a notification moves focus for an instant. Real
     * use of a second window does not come back this quickly.
     */
    var SPLITSCREEN_GRACE_MS = 3000;

    /** One warning per absence, however long they stay in the other window. */
    var SPLITSCREEN_REPEAT_MS = 30000;

    /** How often to remind a student that their window is not maximised. */
    var SPLITSCREEN_NUDGE_MS = 60000;

    /**
     * Extra stills while unfocused used to run on a timer. That left more
     * screen captures than webcam thumbnails for one focus event. One warning
     * now pairs with one shared-screen still.
     */
    var splitScreenEvidenceTimer = null;

    /** True while the browser's own screen-picker dialogue holds focus. */
    var screenSharePickerOpen = false;

    /**
     * Ignore focus changes for this long after the watcher starts.
     *
     * The attempt page opens with camera and screen prompts, and every one of
     * them takes focus off the page. Without a settle period the student is
     * warned for granting the permissions the quiz just asked them for.
     */
    var SPLITSCREEN_SETTLE_MS = 15000;

    var splitScreenWatchStartedAt = 0;

    var splitScreenTimer = null;
    var splitScreenNudgeTimer = null;
    var splitScreenLastReport = 0;
    var splitScreenLastNudge = 0;
    var splitScreenBound = false;

    /**
     * How much of the screen this browser window covers, 0 to 1.
     *
     * @return {number} 1 when the measurement is unavailable, so an unknown
     *   environment is never treated as a violation.
     */
    function windowScreenCoverage() {
        var sw = (window.screen && (window.screen.availWidth || window.screen.width)) || 0;
        var sh = (window.screen && (window.screen.availHeight || window.screen.height)) || 0;
        if (!sw || !sh || !window.outerWidth || !window.outerHeight) {
            return 1;
        }
        return (window.outerWidth * window.outerHeight) / (sw * sh);
    }

    /**
     * @return {boolean} Whether the window fills the screen.
     */
    function isWindowMaximised() {
        if (document.fullscreenElement) {
            return true;
        }
        return windowScreenCoverage() >= SPLITSCREEN_COVERAGE;
    }

    /**
     * The attempt is the full-screen JavaScript security popup.
     *
     * @return {boolean}
     */
    function isJavascriptSecurityPopup() {
        if (window.name === 'quizpopup') {
            return true;
        }
        try {
            return Boolean(window.opener && !window.opener.closed && window.opener !== window);
        } catch (e) {
            return false;
        }
    }

    /**
     * @return {Window|null}
     */
    function quizIframeWindow() {
        var iframe = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
        if (!iframe) {
            return null;
        }
        try {
            return iframe.contentWindow || null;
        } catch (e) {
            return null;
        }
    }

    /**
     * Focus on the outer page or inside the quiz frame.
     *
     * The questions live in the frame, so the outer page stays unfocused the
     * whole time the student is answering. A real absence is both losing focus.
     *
     * @return {boolean}
     */
    function quizSurfaceHasFocus() {
        if (document.hasFocus()) {
            return true;
        }
        var quizWin = quizIframeWindow();
        if (!quizWin) {
            return false;
        }
        try {
            return Boolean(quizWin.document && quizWin.document.hasFocus());
        } catch (e) {
            return false;
        }
    }

    /**
     * @return {boolean} Whether alerts apply to the page currently on screen.
     */
    function splitScreenWatchApplies() {
        if (attemptProctorLost ||
            document.body.classList.contains('proctorlink-on-summary') ||
            document.body.classList.contains('proctorlink-on-view') ||
            quizTerminationInProgress ||
            shouldSuppressMediaAlerts()) {
            return false;
        }
        // Permission dialogues, the share picker and our own share gate all take
        // focus away from the page. None of them is the student working
        // elsewhere, and warning them for answering the quiz's own prompts is
        // the fastest way to lose their trust in the warnings that matter.
        if (screenSharePickerOpen || mediaAcquireInProgress) {
            return false;
        }
        if (screenSharePanel && screenSharePanel.open) {
            return false;
        }
        if (screenShareRequired && !screenShareGranted) {
            return false;
        }
        return splitScreenWatchStartedAt > 0 &&
            (Date.now() - splitScreenWatchStartedAt) > SPLITSCREEN_SETTLE_MS;
    }

    /**
     * Record that another window was used beside the quiz.
     *
     * Shown and stored, and left out of the warning threshold. A focus alert
     * must not bring the attempt closer to being submitted. The warning row
     * keeps the splitscreen thumbnail for the webcam gallery; when screen
     * sharing is on, the shared-screen still is stored as screen evidence.
     *
     * @param {number} cmid Course module id
     * @param {number} attemptid Attempt id
     * @param {boolean} mainimage Main image flag
     * @return {void}
     */
    function reportSplitScreen(cmid, attemptid, mainimage) {
        var now = Date.now();
        if (now - splitScreenLastReport < SPLITSCREEN_REPEAT_MS || !splitScreenWatchApplies()) {
            return;
        }
        splitScreenLastReport = now;

        var message = M.util.get_string('splitscreenwarning', 'quizaccess_quizproctoring');
        $(document).trigger('popup', message);
        trackWarningAndMaybeQueueEmail(cmid, attemptid);

        var stillOpts = {maxWidth: AWAY_CAPTURE_WIDTH, quality: 0.82};
        // Warning row stays image-less so the webcam gallery shows the
        // splitscreen thumbnail. The shared-screen still is stored separately
        // as screen evidence, matching tab-switch / away captures.
        var storeSplitWarning = function() {
            return Service.call('store_image', {
                cmid: cmid,
                attemptid: attemptid,
                mainimage: mainimage,
                splitscreen: true,
                screenimg: ''
            }).then(function(response) {
                if (response && response.redirect && response.url) {
                    redirectAfterProctorAutoSubmit(response.url, response.msg, attemptid);
                }
                return null;
            }).catch(function() {
                return null;
            });
        };
        var storeSplitScreenStill = function(screenimg) {
            if (screenimg) {
                // Same label as the webcam splitscreen thumbnail; lives under
                // Screen captures only (recorded screen status).
                recordScreenEvent('splitscreenscreenshot', cmid, attemptid, mainimage, screenimg);
            }
        };
        storeSplitWarning();
        if (!(screenShareGranted && screenCaptureTrack && screenShotDuringAttempt())) {
            return;
        }
        // Focus just left; ImageCapture can miss the first frame. Retry once.
        requestScreenStill(2500, stillOpts).then(function(img) {
            if (img) {
                storeSplitScreenStill(img);
                return null;
            }
            return new Promise(function(resolve) {
                window.setTimeout(function() {
                    requestScreenStill(3000, stillOpts).then(resolve, function() {
                        resolve('');
                    });
                }, 200);
            }).then(function(retry) {
                storeSplitScreenStill(retry || '');
                return null;
            });
        }, function() {
            return null;
        });
    }

    /**
     * @return {void}
     */
    function stopSplitScreenEvidence() {
        if (splitScreenEvidenceTimer) {
            window.clearInterval(splitScreenEvidenceTimer);
            splitScreenEvidenceTimer = null;
        }
    }

    /**
     * Watch for a second window being used beside the quiz.
     *
     * visibilitychange cannot see this: with two windows side by side the quiz
     * is never hidden, so no tab switch is reported. What does change is focus.
     * Focus leaving while the page stays visible, from a window that does not
     * fill the screen, is the signature of reading in one window and answering
     * in the other.
     *
     * The quiz itself is an iframe, and that frame holds focus. A blur on the
     * outer page never arrives for a click in the other window, so the same
     * listener has to sit on the iframe too.
     *
     * A window that is merely not maximised is only nudged, never recorded:
     * plenty of students work in a windowed browser without cheating. What is
     * recorded is focus leaving a still-visible quiz.
     *
     * @param {number} cmid Course module id
     * @param {number} attemptid Attempt id
     * @param {boolean} mainimage Main image flag
     * @return {void}
     */
    function bindSplitScreenWatch(cmid, attemptid, mainimage) {
        if (splitScreenBound || !cmid || !attemptid || isProctorlinkQuizIframe()) {
            return;
        }
        splitScreenBound = true;
        splitScreenWatchStartedAt = Date.now();

        var clearPending = function() {
            if (splitScreenTimer) {
                window.clearTimeout(splitScreenTimer);
                splitScreenTimer = null;
            }
        };

        // Visibility is what separates the two cases, not window size.
        // Hidden means the quiz was covered or the tab was left, which the
        // visibility listener already records; counting it here as well
        // would charge the student twice for one action. Still visible but
        // no longer focused means they are working in a window that sits
        // beside, or on a second screen next to, the quiz. That holds
        // whether or not this window happens to be maximised, which is why
        // coverage is not consulted here.
        var onBlur = function() {
            if (document.visibilityState !== 'visible' || !splitScreenWatchApplies()) {
                return;
            }
            clearPending();
            splitScreenTimer = window.setTimeout(function() {
                splitScreenTimer = null;
                if (quizSurfaceHasFocus() || document.visibilityState !== 'visible') {
                    return;
                }
                reportSplitScreen(cmid, attemptid, mainimage);
            }, SPLITSCREEN_GRACE_MS);
        };
        var onFocus = function() {
            clearPending();
            stopSplitScreenEvidence();
        };

        window.addEventListener('blur', onBlur);
        window.addEventListener('focus', onFocus);

        // The questions sit in a frame: the browser-security popup, and the
        // attempt shell. Leaving for another window blurs that frame, not
        // this outer page. Clicking into the quiz must not count.
        var attachQuizFrameWatch = function() {
            var quizWin = quizIframeWindow();
            if (!quizWin || quizWin.__proctorlinkSplitBlur) {
                return;
            }
            quizWin.__proctorlinkSplitBlur = true;
            quizWin.addEventListener('blur', onBlur);
            quizWin.addEventListener('focus', onFocus);
        };
        var bindQuizFrame = function(frame) {
            frame.addEventListener('load', attachQuizFrameWatch);
            attachQuizFrameWatch();
        };
        if (isJavascriptSecurityPopup() || document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME)) {
            var quizFrame = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
            if (quizFrame) {
                bindQuizFrame(quizFrame);
            } else {
                var frameWaits = 0;
                var frameWait = window.setInterval(function() {
                    frameWaits += 1;
                    var frame = document.getElementById(QUIZ_ATTEMPT_IFRAME_NAME);
                    if (frame || frameWaits > 20) {
                        window.clearInterval(frameWait);
                    }
                    if (frame) {
                        bindQuizFrame(frame);
                    }
                }, 250);
            }
        }

        if (splitScreenNudgeTimer) {
            window.clearInterval(splitScreenNudgeTimer);
        }
        splitScreenNudgeTimer = window.setInterval(function() {
            if (document.visibilityState !== 'visible' || isWindowMaximised() ||
                    !splitScreenWatchApplies()) {
                return;
            }
            var now = Date.now();
            if (now - splitScreenLastNudge < SPLITSCREEN_NUDGE_MS) {
                return;
            }
            splitScreenLastNudge = now;
            $(document).trigger(
                'popup', M.util.get_string('splitscreennudge', 'quizaccess_quizproctoring')
            );
        }, 5000);
    }

    /**
     * Setup tab switch listener
     *
     * @param {int} cmid - cmid
     * @param {int} attemptid - Attempt Id
     * @param {boolean} mainimage - boolean value
     * @param {function} onVisibility - visibility callback
     * @return {void}
     */
    function bindTabSwitchListener(cmid, attemptid, mainimage, onVisibility) {
        if (tabSwitchListenerBound) {
            return;
        }
        tabSwitchListenerBound = true;
        // The periodic stills belong to this attempt. Captured here because the
        // baseline timer that produces them has no attempt of its own.
        screenOkContext = {cmid: cmid, attemptid: attemptid, mainimage: mainimage};
        if (screenShareGranted) {
            startScreenOkSchedule(false);
        }
        bindSplitScreenWatch(cmid, attemptid, mainimage);
        document.addEventListener('visibilitychange', function() {
            if (typeof onVisibility === 'function') {
                onVisibility(document.visibilityState);
            }
            if (document.visibilityState === 'visible') {
                resumeParentCameraKeepShell();
                // Stop the away loop but keep the still the first capture
                // already took, so the tab-switch record below can attach it.
                stopAwayScreenCapture();
                visibilitychange(cmid, attemptid, mainimage);
                scheduleProctorCatchUpOnVisible();
                startScreenOkSchedule(true);
                if (screenStillCaptureAllowed()) {
                    startVisibleBaselineCapture();
                } else {
                    stopVisibleBaselineCapture();
                    pendingSwitchStill = null;
                }
            } else if (screenShotDuringAttempt()) {
                stopVisibleBaselineCapture();
                startAwayScreenCapture(cmid, attemptid, mainimage);
            } else {
                pauseScreenStillCapture();
                pendingSwitchStill = null;
            }
        });
    }

    /**
     * Setup visibility change
     *
     * @param {int} cmid - cmid
     * @param {int} attemptid - Attempt Id
     * @param {boolean} mainimage - boolean value
     * @return {void}
     */
    function visibilitychange(cmid, attemptid, mainimage) {
        // Only a switch away from the question page counts. The summary page
        // and any page outside the quiz attempt are not recorded.
        if (attemptProctorLost ||
                !isQuizIframeOnAttemptPage() || shouldSuppressMediaAlerts()) {
            return;
        }

        // Tab switches that are not counted still warn the student and are still
        // recorded; they just leave the remaining-warnings count alone, because
        // they can no longer bring the attempt any closer to being submitted.
        let message = M.util.get_string('tabwarning', 'quizaccess_quizproctoring');
        if (proctorlinkWarningCounts.tabswitch) {
            var warningsl = JSON.parse(localStorage.getItem('warningThreshold')) || 0;
            var leftwarnings = Math.max(warningsl - 1, 0);
            if (leftwarnings === 1) {
                message = M.util.get_string('tabwarningoneleft', 'quizaccess_quizproctoring');
            } else if (leftwarnings > 1) {
                message = M.util.get_string('tabwarningmultiple', 'quizaccess_quizproctoring', leftwarnings);
            }
        }
        trackWarningAndMaybeQueueEmail(cmid, attemptid);
        // Only the still taken while the student was away from the attempt is
        // attached. Capturing now would photograph the exam page they just
        // came back to.
        var switchstill = pendingSwitchStill;
        pendingSwitchStill = null;
        Service.call('store_image', {
            cmid: cmid,
            attemptid: attemptid,
            mainimage: mainimage,
            tab: true,
            screenimg: switchstill || ''
        }).then(function(response) {
            response = parseProctoringAjaxResponse(response);
            if (applyTabSwitchServerResponse(response, attemptid)) {
                return null;
            }
            // Only sync remaining count when this tab switch spends a warning.
            if (proctorlinkWarningCounts.tabswitch &&
                    response && response.left !== undefined && response.left !== null && response.left !== '') {
                localStorage.setItem('warningThreshold', JSON.stringify(Number(response.left)));
            }
            // When tab switches are not counted, keep the plain warning text.
            var text = proctorlinkWarningCounts.tabswitch && response && response.error
                ? response.error
                : message;
            if (text) {
                $(document).trigger('popup', text);
            }
            return null;
        }).catch(function(xhr) {
            var payload = xhr && (xhr.responseJSON || xhr);
            payload = parseProctoringAjaxResponse(payload);
            if (applyTabSwitchServerResponse(payload, attemptid)) {
                return;
            }
            if (payload && payload.error && proctorlinkWarningCounts.tabswitch) {
                $(document).trigger('popup', payload.error);
                return;
            }
            $(document).trigger('popup', message);
        });
    }

    /**
     * Leave the attempt when a counted tab switch has used up the threshold.
     *
     * @param {Object|string|null} response AJAX payload
     * @param {number} attemptid Attempt id
     * @return {boolean} True when the review redirect was started
     */
    function applyTabSwitchServerResponse(response, attemptid) {
        response = parseProctoringAjaxResponse(response);
        if (response && response.redirect && response.url) {
            redirectAfterProctorAutoSubmit(response.url, response.msg, attemptid);
            return true;
        }
        return false;
    }

    /**
     * Create Dummy Media Stream
     *
     * @return {string} dummyStream
     */
     function createDummyMediaStream() {
        const audioContext = new AudioContext();
        const dummyAudio = audioContext.createMediaStreamDestination();
        const dummyVideo = document.createElement('canvas').captureStream(0);

        const dummyStream = new MediaStream();
        dummyStream.addTrack(dummyAudio.stream.getAudioTracks()[0]);
        dummyStream.addTrack(dummyVideo.getVideoTracks()[0]);
        return dummyStream;
    }

    /**
     * Get Teacher room
     *
     * @return {string} teacher
     */
    function getTeacherroom() {
        var urlParams = new URLSearchParams(window.location.search);
        var teacher = urlParams.get('teacher');
        return teacher;
    }

/**
 * Read saved webcam coordinates from localStorage or cookie.
 *
 * @return {{left: number, top: number}|null}
 */
function getStoredVideoPosition() {
    let savedPosition = localStorage.getItem('videoPosition');
    if (!savedPosition) {
        const match = document.cookie.match(/(?:^|; )quizproctoring_videopos=([^;]*)/);
        if (match) {
            const parts = decodeURIComponent(match[1]).split(',');
            const left = Number(parts[0]);
            const top = Number(parts[1]);
            if (!Number.isNaN(left) && !Number.isNaN(top)) {
                return {left: left, top: top};
            }
        }
        return null;
    }
    try {
        const {left, top} = JSON.parse(savedPosition);
        if (Number.isNaN(Number(left)) || Number.isNaN(Number(top))) {
            return null;
        }
        return {left: Number(left), top: Number(top)};
    } catch (e) {
        return null;
    }
}

/**
 * Inject CSS so the webcam keeps the dragged position across page loads.
 *
 * @param {number|null} left left offset
 * @param {number|null} top top offset
 * @return {void}
 */
function applyStoredVideoPositionStyle(left, top) {
    let posLeft = left;
    let posTop = top;
    if (posLeft === undefined || posTop === undefined || posLeft === null || posTop === null) {
        const stored = getStoredVideoPosition();
        if (!stored) {
            return;
        }
        posLeft = stored.left;
        posTop = stored.top;
    }
    let styleEl = document.getElementById('quizproctoring-video-pos-style');
    if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = 'quizproctoring-video-pos-style';
        (document.head || document.documentElement).appendChild(styleEl);
    }
    styleEl.textContent = '#page-mod-quiz-attempt .proctorlink-video-wrap,' +
        '#page-mod-quiz-attempt video.quizaccess_quizproctoring-video,' +
        '#page-mod-quiz-attempt .quizaccess_quizproctoring-video,' +
        'body.proctorlink-attempt-shell .proctorlink-video-wrap,' +
        'body.proctorlink-attempt-shell video.quizaccess_quizproctoring-video,' +
        'body.proctorlink-attempt-shell .quizaccess_quizproctoring-video {' +
        'position:fixed !important;' +
        'left:' + posLeft + 'px !important;' +
        'top:' + posTop + 'px !important;' +
        'bottom:auto !important;' +
        'right:auto !important;' +
        '}';
}

/**
 * @return {void}
 */
function resetVideoPositionToDefault() {
    localStorage.removeItem('videoPosition');
    document.cookie = 'quizproctoring_videopos=; path=/; Max-Age=0; SameSite=Lax';
    var styleEl = document.getElementById('quizproctoring-video-pos-style');
    if (styleEl && styleEl.parentNode) {
        styleEl.parentNode.removeChild(styleEl);
    }
    var videoEl = document.querySelector('video.quizaccess_quizproctoring-video');
    var wrap = videoEl && videoEl.parentElement &&
        videoEl.parentElement.classList.contains('proctorlink-video-wrap') ?
        videoEl.parentElement : videoEl;
    if (wrap) {
        wrap.classList.remove('video-drag-positioned');
        wrap.style.removeProperty('left');
        wrap.style.removeProperty('top');
        wrap.style.removeProperty('bottom');
        wrap.style.removeProperty('right');
    }
    if (videoEl && wrap !== videoEl) {
        videoEl.classList.remove('video-drag-positioned');
        videoEl.style.removeProperty('left');
        videoEl.style.removeProperty('top');
        videoEl.style.removeProperty('bottom');
        videoEl.style.removeProperty('right');
    }
}

/**
 * Get the proctoring webcam element on the attempt page.
 *
 * @return {HTMLElement|null}
 */
function getAttemptVideoElement() {
    return document.querySelector('video.quizaccess_quizproctoring-video');
}

/**
 * Show the live preview, or keep a paintable off-screen video for capture.
 * Never use display:none on phones — iOS/Android stop decoding frames.
 *
 * @param {HTMLElement} videoEl
 * @param {boolean|number} enablestudentvideo
 * @return {void}
 */
function applyAttemptVideoVisibility(videoEl, enablestudentvideo) {
    if (!videoEl) {
        return;
    }
    var wrap = videoEl.parentElement &&
        videoEl.parentElement.classList.contains('proctorlink-video-wrap') ?
        videoEl.parentElement : videoEl;
    var show = typeof shouldShowStudentVideoPreview === 'function' ?
        shouldShowStudentVideoPreview(enablestudentvideo) : Number(enablestudentvideo);
    if (show) {
        document.body.classList.add('quizproctoring-show-video');
        document.body.classList.remove('quizproctoring-phone');
        if (wrap && wrap.classList) {
            wrap.classList.remove('quizproctoring-video-offscreen');
        }
        videoEl.classList.remove('quizproctoring-video-offscreen');
        wrap.removeAttribute('aria-hidden');
        videoEl.removeAttribute('aria-hidden');
        wrap.style.setProperty('display', 'block', 'important');
        wrap.style.setProperty('visibility', 'visible', 'important');
        wrap.style.setProperty('opacity', '1', 'important');
        wrap.style.setProperty('z-index', '9999999', 'important');
        videoEl.style.setProperty('display', 'block', 'important');
        videoEl.style.setProperty('visibility', 'visible', 'important');
        videoEl.style.setProperty('opacity', '1', 'important');
        return;
    }
    document.body.classList.remove('quizproctoring-show-video');
    if (typeof ismobiledevice === 'function' && ismobiledevice()) {
        document.body.classList.add('quizproctoring-phone');
    }
    if (wrap && wrap.classList) {
        wrap.classList.add('quizproctoring-video-offscreen');
    }
    wrap.setAttribute('aria-hidden', 'true');
    videoEl.setAttribute('aria-hidden', 'true');
    wrap.style.setProperty('display', 'block', 'important');
    wrap.style.setProperty('visibility', 'visible', 'important');
    wrap.style.setProperty('opacity', '0.01', 'important');
    // Above the quiz iframe (z-index 1000). iOS Safari will not decode a video
    // that the iframe covers, so interval snapshots never upload.
    wrap.style.setProperty('z-index', '1001', 'important');
    videoEl.style.setProperty('display', 'block', 'important');
    videoEl.style.setProperty('visibility', 'visible', 'important');
    videoEl.style.setProperty('opacity', '1', 'important');
}

/**
 * Re-attach/play the attempt video. Phones often get a live stream but a black
 * preview until play() runs from a tap.
 *
 * @return {void}
 */
function ensureAttemptVideoPlaying() {
    var videoEl = typeof getAttemptVideoElement === 'function' ?
        getAttemptVideoElement() : document.querySelector('video.quizaccess_quizproctoring-video');
    if (!videoEl) {
        videoEl = document.getElementById('video');
    }
    var hasLive = typeof mediaStreamHasLiveVideo === 'function' &&
        mediaStreamHasLiveVideo(localMediaStream);
    var hasCaptureable = typeof ismobiledevice === 'function' && ismobiledevice() &&
        typeof mediaStreamHasCaptureableVideo === 'function' &&
        mediaStreamHasCaptureableVideo(localMediaStream);
    if (!videoEl || !localMediaStream || (!hasLive && !hasCaptureable)) {
        return;
    }
    if (!document.getElementById('canvas')) {
        $('<canvas>').attr({
            id: 'canvas',
            width: '280',
            height: '240',
            'style': 'display: none;'
        }).appendTo('body');
    }
    if (videoEl.srcObject !== localMediaStream) {
        attachStreamToVideoElement(videoEl, localMediaStream);
    } else {
        var playPromise = videoEl.play();
        if (playPromise && typeof playPromise.catch === 'function') {
            playPromise.catch(function() {
                // Ignore.
            });
        }
    }
    applyAttemptVideoVisibility(
        videoEl,
        attemptMediaResume ? attemptMediaResume.enableStudentVideo : 1
    );
}

/**
 * Create the attempt webcam element and restore its saved position.
 *
 * @param {boolean} enablestudentvideo show video preview
 * @return {HTMLElement|null}
 */
function appendAttemptVideo(enablestudentvideo) {
    let videoEl = getAttemptVideoElement();
    if (!videoEl) {
        $('<video>').attr({
            'id': 'video',
            'class': 'quizaccess_quizproctoring-video',
            'width': '180',
            'height': '135',
            'autoplay': 'autoplay',
            'playsinline': 'true',
            'muted': 'true'
        }).appendTo('body');
        videoEl = getAttemptVideoElement();
    }
    if (videoEl) {
        configureLivePreviewVideo(videoEl);
        ensureAttemptVideoWrap(videoEl);
    }
    var wrap = videoEl && videoEl.parentElement &&
        videoEl.parentElement.classList.contains('proctorlink-video-wrap') ?
        videoEl.parentElement : videoEl;
    applyAttemptVideoVisibility(videoEl, enablestudentvideo);
    bindVideoDrag(wrap || videoEl);
    return videoEl;
}

/**
 * Apply a dragged/fixed position to the webcam element.
 * Clears bottom/right anchors so the element does not stretch across the page.
 *
 * @param {HTMLElement} element video element
 * @param {number} left left offset in pixels
 * @param {number} top top offset in pixels
 * @param {boolean} [persistStyleSheet] also update the shared position stylesheet
 * @return {void}
 */
function applyDraggedVideoPosition(element, left, top, persistStyleSheet) {
    if (persistStyleSheet !== false) {
        applyStoredVideoPositionStyle(left, top);
    }
    if (!element) {
        return;
    }
    element.style.setProperty('position', 'fixed', 'important');
    element.style.setProperty('left', left + 'px', 'important');
    element.style.setProperty('top', top + 'px', 'important');
    element.style.setProperty('bottom', 'auto', 'important');
    element.style.setProperty('right', 'auto', 'important');
    element.style.setProperty('z-index', '9999999', 'important');
    if (element.tagName !== 'VIDEO') {
        element.style.setProperty('pointer-events', 'auto', 'important');
    }
    element.style.setProperty('cursor', 'grab', 'important');
    element.classList.add('video-drag-positioned');
}

/**
 * Restore saved webcam position from localStorage or cookie.
 *
 * @param {HTMLElement} element video element
 * @return {void}
 */
function restoreVideoPosition(element) {
    const stored = getStoredVideoPosition();
    if (!stored) {
        return;
    }
    applyDraggedVideoPosition(element, stored.left, stored.top);
}

/**
 * Save the current dragged webcam position.
 *
 * @param {number} [left] left offset
 * @param {number} [top] top offset
 * @return {void}
 */
function persistVideoPosition(left, top) {
    let posLeft = left;
    let posTop = top;
    if (posLeft === undefined || posTop === undefined) {
        const wrap = document.querySelector('.proctorlink-video-wrap') || getAttemptVideoElement();
        if (!wrap) {
            return;
        }
        posLeft = parseInt(wrap.style.left, 10);
        posTop = parseInt(wrap.style.top, 10);
    }
    if (Number.isNaN(posLeft) || Number.isNaN(posTop)) {
        return;
    }
    localStorage.setItem('videoPosition', JSON.stringify({left: posLeft, top: posTop}));
    document.cookie = 'quizproctoring_videopos=' + encodeURIComponent(posLeft + ',' + posTop) +
        '; path=/; SameSite=Lax';
    applyStoredVideoPositionStyle(posLeft, posTop);
}

/**
 * Save position when navigating between quiz pages.
 *
 * @return {void}
 */
function registerVideoPositionSave() {
    const save = function() {
        persistVideoPosition();
    };
    window.addEventListener('pagehide', save);
    $(document).on('click', '#responseform input[type="submit"], #responseform button[type="submit"]', save);
    const form = document.getElementById('responseform');
    if (form) {
        form.addEventListener('submit', save);
    }
}

/**
 * Restore position and bind drag handlers once.
 *
 * @param {HTMLElement} element video element
 * @return {void}
 */
function bindVideoDrag(element) {
    if (!element) {
        return;
    }
    if (element.tagName === 'VIDEO' && isPreflightCaptureVideo(element)) {
        unwrapAttemptVideoIfNeeded(element);
        return;
    }
    var dragEl = element;
    if (element.tagName === 'VIDEO') {
        configureLivePreviewVideo(element);
        dragEl = ensureAttemptVideoWrap(element) || element;
    }
    restoreVideoPosition(dragEl);
    if (dragEl.dataset.quizproctoringDraggable === '1') {
        return;
    }
    dragEl.dataset.quizproctoringDraggable = '1';
    makeDraggable(dragEl);
}

/**
 * DraggableVideoPosition
 *
 * @param {HTMLElement} element video element
 * @return {void}
 */
function makeDraggable(element) {
    let offsetX = 0;
    let offsetY = 0;
    let dragWidth = 0;
    let dragHeight = 0;
    let isDragging = false;
    let rafId = 0;
    let pendingX = 0;
    let pendingY = 0;
    let lastLeft = 0;
    let lastTop = 0;
    let originLeft = 0;
    let originTop = 0;
    let activePointerId = null;
    const usePointer = typeof window.PointerEvent === 'function';

    element.style.setProperty('cursor', 'grab', 'important');
    element.style.setProperty('z-index', '9999999', 'important');
    element.style.setProperty('pointer-events', 'auto', 'important');
    element.style.setProperty('touch-action', 'none', 'important');
    element.style.setProperty('user-select', 'none', 'important');
    element.style.setProperty('-webkit-user-select', 'none', 'important');
    element.style.setProperty('-webkit-user-drag', 'none');
    element.setAttribute('draggable', 'false');

    /**
     * @param {boolean} on Whether a drag is active
     * @return {void}
     */
    function setDraggingUi(on) {
        if (on) {
            document.body.classList.add('proctorlink-video-is-dragging');
        } else {
            document.body.classList.remove('proctorlink-video-is-dragging');
        }
    }

    /**
     * @return {void}
     */
    function releasePointer() {
        if (activePointerId === null) {
            return;
        }
        try {
            if (element.releasePointerCapture &&
                    (!element.hasPointerCapture || element.hasPointerCapture(activePointerId))) {
                element.releasePointerCapture(activePointerId);
            }
        } catch (e) {
            // Ignore.
        }
        activePointerId = null;
    }

    /**
     * @param {number} clientX
     * @param {number} clientY
     * @return {void}
     */
    function queueMove(clientX, clientY) {
        pendingX = clientX;
        pendingY = clientY;
        if (rafId) {
            return;
        }
        rafId = window.requestAnimationFrame(function() {
            rafId = 0;
            moveElement(pendingX, pendingY);
        });
    }

    /**
     * @param {number} clientX
     * @param {number} clientY
     * @return {void}
     */
    function moveElement(clientX, clientY) {
        let newLeft = clientX - offsetX;
        let newTop = clientY - offsetY;
        const maxLeft = Math.max(0, window.innerWidth - dragWidth);
        const maxTop = Math.max(0, window.innerHeight - dragHeight);
        newLeft = Math.max(0, Math.min(newLeft, maxLeft));
        newTop = Math.max(0, Math.min(newTop, maxTop));
        if (newLeft === lastLeft && newTop === lastTop) {
            return;
        }
        lastLeft = newLeft;
        lastTop = newTop;
        element.style.setProperty(
            'transform',
            'translate3d(' + (newLeft - originLeft) + 'px, ' + (newTop - originTop) + 'px, 0)',
            'important'
        );
    }

    /**
     * @param {number} clientX
     * @param {number} clientY
     * @param {number|null} [pointerId]
     * @return {void}
     */
    function beginDrag(clientX, clientY, pointerId) {
        if (isDragging) {
            return;
        }
        const rect = element.getBoundingClientRect();
        isDragging = true;
        offsetX = clientX - rect.left;
        offsetY = clientY - rect.top;
        dragWidth = rect.width;
        dragHeight = rect.height;
        lastLeft = rect.left;
        lastTop = rect.top;
        originLeft = rect.left;
        originTop = rect.top;
        element.classList.add('video-dragging');
        element.style.setProperty('cursor', 'grabbing', 'important');
        element.style.setProperty('z-index', '9999999', 'important');
        element.style.setProperty('will-change', 'transform', 'important');
        element.style.setProperty('transform', 'translate3d(0, 0, 0)', 'important');
        setDraggingUi(true);
        if (pointerId !== undefined && pointerId !== null && element.setPointerCapture) {
            try {
                element.setPointerCapture(pointerId);
                activePointerId = pointerId;
            } catch (e) {
                activePointerId = pointerId;
            }
        }
    }

    /**
     * End drag and persist position once.
     *
     * Moodle secure-window halt()s mouseup at body, so release must not rely
     * on a bubbling document mouseup listener.
     *
     * @return {void}
     */
    function endDrag() {
        if (!isDragging) {
            return;
        }
        isDragging = false;
        if (rafId) {
            window.cancelAnimationFrame(rafId);
            rafId = 0;
            moveElement(pendingX, pendingY);
        }
        releasePointer();
        element.classList.remove('video-dragging');
        element.style.setProperty('cursor', 'grab', 'important');
        element.style.removeProperty('will-change');
        element.style.removeProperty('transform');
        setDraggingUi(false);
        applyDraggedVideoPosition(element, lastLeft, lastTop, false);
        persistVideoPosition(lastLeft, lastTop);
    }

    /**
     * @param {PointerEvent} e
     * @return {boolean}
     */
    function isActivePointer(e) {
        return activePointerId === null || e.pointerId === activePointerId;
    }

    element.addEventListener('dragstart', function(e) {
        e.preventDefault();
        e.stopPropagation();
    });

    if (usePointer) {
        element.addEventListener('pointerdown', function(e) {
            if (e.isPrimary === false) {
                return;
            }
            if (e.pointerType === 'mouse' && e.button !== 0) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            beginDrag(e.clientX, e.clientY, e.pointerId);
        });
        element.addEventListener('pointermove', function(e) {
            if (!isDragging || !isActivePointer(e)) {
                return;
            }
            e.preventDefault();
            queueMove(e.clientX, e.clientY);
        });
        const stopPointer = function(e) {
            if (!isActivePointer(e)) {
                return;
            }
            endDrag();
        };
        element.addEventListener('pointerup', stopPointer);
        element.addEventListener('pointercancel', stopPointer);
        element.addEventListener('lostpointercapture', function() {
            endDrag();
        });
        window.addEventListener('pointerup', stopPointer, true);
        window.addEventListener('pointercancel', stopPointer, true);
    } else {
        element.addEventListener('mousedown', function(e) {
            if (e.button !== 0) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            beginDrag(e.clientX, e.clientY);
        });
        window.addEventListener('mousemove', function(e) {
            if (!isDragging) {
                return;
            }
            e.preventDefault();
            queueMove(e.clientX, e.clientY);
        }, true);
        window.addEventListener('mouseup', function() {
            endDrag();
        }, true);
        element.addEventListener('touchstart', function(e) {
            if (!e.touches || !e.touches.length) {
                return;
            }
            const touch = e.touches[0];
            beginDrag(touch.clientX, touch.clientY);
        }, {passive: true});
        window.addEventListener('touchmove', function(e) {
            if (!isDragging || !e.touches || !e.touches.length) {
                return;
            }
            e.preventDefault();
            const touch = e.touches[0];
            queueMove(touch.clientX, touch.clientY);
        }, {passive: false, capture: true});
        window.addEventListener('touchend', function() {
            endDrag();
        }, true);
        window.addEventListener('touchcancel', function() {
            endDrag();
        }, true);
    }

    window.addEventListener('blur', endDrag);
    document.addEventListener('visibilitychange', function() {
        if (document.hidden) {
            endDrag();
        }
    });
}

/**
 * Report that local camera/microphone tracks are unavailable during an attempt.
 *
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {boolean} mainimage main image mode
 * @return {void}
 */
function reportOnlineProctoringMediaDisabled(cmid, attemptid, mainimage) {
    reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
    scheduleMissingMediaWarnings(cmid, attemptid, mainimage);
}

/**
 * Bind ended handlers for live-proctoring local media tracks.
 * Reacquires the stream first — the external iframe often steals the device briefly.
 *
 * @param {MediaStream} stream media stream
 * @param {HTMLVideoElement} vElement video element
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {boolean} mainimage main image mode
 * @param {boolean} requireaudiopermission whether local mic was required
 * @param {boolean} enablerecordaudio enable audio recording
 * @param {object} state reacquire attempt state
 * @return {void}
 */
function bindOnlineProctoringTrackHandlers(stream, vElement, cmid, attemptid, mainimage,
    requireaudiopermission, enablerecordaudio, state) {
    const videoTrack = stream.getVideoTracks()[0];
    if (videoTrack) {
        videoTrack.onended = function() {
            if (shouldSuppressMediaAlerts()) {
                return;
            }
            postLiveStudentMediaStatus(false, mediaStreamHasLiveAudio(localMediaStream));
            void reacquireOnlineProctoringWebcam(
                cmid, attemptid, mainimage, requireaudiopermission, enablerecordaudio, state, vElement
            );
        };
        videoTrack.onunmute = function() {
            if (shouldSuppressMediaAlerts()) {
                return;
            }
            if ((requireaudiopermission || ASK_AUDIO) && localMediaStream) {
                var currentAudio = localMediaStream.getAudioTracks()[0];
                if (!currentAudio || currentAudio.readyState !== 'live') {
                    void reacquireOnlineProctoringWebcam(
                        cmid, attemptid, mainimage, true, enablerecordaudio, state, vElement
                    );
                    return;
                }
            }
            postLiveStudentMediaStatus(
                mediaStreamHasLiveVideo(localMediaStream),
                mediaStreamHasLiveAudio(localMediaStream)
            );
            if (!parentVideoHandedOff) {
                lastParentRelayPostAt = 0;
                scheduleParentStreamRelay();
            }
        };
        videoTrack.onmute = function() {
            window.setTimeout(function() {
                if (shouldSuppressMediaAlerts()) {
                    return;
                }
                if (!mediaStreamHasLiveVideo(localMediaStream) ||
                        videoTrack.readyState !== 'live' || videoTrack.muted ||
                        videoTrack.enabled === false) {
                    postLiveStudentMediaStatus(false, mediaStreamHasLiveAudio(localMediaStream));
                    handleAttemptMediaLost(cmid, attemptid, mainimage);
                }
            }, 400);
        };
    }

    if (requireaudiopermission || ASK_AUDIO) {
        const audioTrack = stream.getAudioTracks()[0];
        if (audioTrack) {
            audioTrack.onended = function() {
                if (shouldSuppressMediaAlerts()) {
                    return;
                }
                postLiveStudentMediaStatus(mediaStreamHasLiveVideo(localMediaStream), false);
                const hasLiveVideo = stream.getVideoTracks().some(function(track) {
                    return track.readyState === 'live' && track.enabled !== false && !track.muted;
                });
                if (!hasLiveVideo) {
                    return;
                }
                void reacquireOnlineProctoringWebcam(
                    cmid, attemptid, mainimage, requireaudiopermission, enablerecordaudio, state, vElement
                );
            };
            audioTrack.onunmute = function() {
                if (shouldSuppressMediaAlerts()) {
                    return;
                }
                postLiveStudentMediaStatus(
                    mediaStreamHasLiveVideo(localMediaStream),
                    mediaStreamHasLiveAudio(localMediaStream)
                );
                if (!parentVideoHandedOff) {
                    scheduleParentStreamRelay();
                }
            };
            audioTrack.onmute = function() {
                window.setTimeout(function() {
                    if (shouldSuppressMediaAlerts() || !ASK_AUDIO) {
                        return;
                    }
                    if (!mediaStreamHasLiveAudio(localMediaStream) ||
                            audioTrack.readyState !== 'live' || audioTrack.muted ||
                            audioTrack.enabled === false) {
                        postLiveStudentMediaStatus(mediaStreamHasLiveVideo(localMediaStream), false);
                        handleAttemptMediaLost(cmid, attemptid, mainimage);
                    }
                }, 400);
            };
        } else {
            mobileAudioPermissionSettled = true;
        }
    }
}

/**
 * Silently reopen local camera after the live-proctoring iframe releases/steals it.
 *
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {boolean} mainimage main image mode
 * @param {boolean} requireaudiopermission whether local mic was required
 * @param {boolean} enablerecordaudio enable audio recording
 * @param {object} state reacquire attempt state
 * @param {HTMLVideoElement} vElement video element
 * @return {Promise<MediaStream|null>}
 */
function reacquireOnlineProctoringWebcam(cmid, attemptid, mainimage, requireaudiopermission,
    enablerecordaudio, state, vElement) {
    if (quizTerminationInProgress || state.reacquiring || shouldSuppressMediaAlerts() ||
            mediaAcquireInProgress) {
        return Promise.resolve(null);
    }
    if (state.reacquireAttempts >= 3) {
        reportOnlineProctoringMediaDisabled(cmid, attemptid, mainimage, requireaudiopermission);
        return Promise.resolve(null);
    }

    state.reacquiring = true;
    state.reacquireAttempts += 1;
    beginMediaAcquire(cmid, attemptid, mainimage, requireaudiopermission);

    return new Promise(function(resolve) {
        setTimeout(resolve, 800 * state.reacquireAttempts);
    }).then(function() {
        if (quizTerminationInProgress) {
            state.reacquiring = false;
            endMediaAcquire();
            return null;
        }
        return requestPreferredUserMediaWithRetry(requireaudiopermission, false, 2);
    }).then(function(stream) {
        state.reacquiring = false;
        endMediaAcquire();
        if (!stream) {
            return null;
        }
        localMediaStream = stream;
        if (vElement) {
            attachStreamToVideoElement(vElement, stream);
        }
        startFrontCameraGuard();
        bindOnlineProctoringTrackHandlers(
            stream, vElement, cmid, attemptid, mainimage, requireaudiopermission, enablerecordaudio, state
        );
        if (Number(enablerecordaudio)) {
            userAudioHookStarted = false;
            startUserAudioRecording(stream, attemptid);
        }
        syncLiveStudentParentMedia(stream, {resetHandoff: true});
        state.reacquireAttempts = 0;
        if (mediaStreamHasLiveAudio(stream)) {
            mobileAudioPermissionSettled = true;
            clearMediaDisabledAlertState();
        }
        return stream;
    }).catch(function() {
        state.reacquiring = false;
        endMediaAcquire();
        if (state.reacquireAttempts < 3) {
            return reacquireOnlineProctoringWebcam(
                cmid, attemptid, mainimage, requireaudiopermission, enablerecordaudio, state, vElement
            );
        }
        reportOnlineProctoringMediaDisabled(cmid, attemptid, mainimage, requireaudiopermission);
        return null;
    });
}

/**
 * Start webcam + realtime object detection for online proctoring (no iframe ready wait).
 *
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {boolean} mainimage main image mode
 * @param {boolean} requireaudiopermission require microphone permission
 * @param {boolean} enablerecordaudio enable audio recording
 * @return {Promise<MediaStream|null>}
 */
function startOnlineProctoringWebcam(cmid, attemptid, mainimage, requireaudiopermission, enablerecordaudio) {
    if (onlineWebcamSetupPromise) {
        return onlineWebcamSetupPromise;
    }

    const vElement = document.getElementById('video');
    const cElement = document.getElementById('canvas');
    if (!vElement || !cElement) {
        return Promise.resolve(null);
    }

    const wantBoth = Boolean(requireaudiopermission);
    var applyLiveStream = function(stream) {
        endMediaAcquire();
        localMediaStream = stream;
        attachStreamToVideoElement(vElement, stream);
        startFrontCameraGuard();
        applyAttemptVideoVisibility(
            vElement,
            attemptMediaResume ? attemptMediaResume.enableStudentVideo : 1
        );
        bindVideoDrag(vElement);

        const state = {
            reacquiring: false,
            reacquireAttempts: 0,
        };

        bindOnlineProctoringTrackHandlers(
            stream, vElement, cmid, attemptid, mainimage, requireaudiopermission, enablerecordaudio, state
        );

        if (Number(enablerecordaudio)) {
            startUserAudioRecording(stream, attemptid);
        }
        enableAudioTracks(stream);
        if (mediaStreamHasLiveAudio(stream) || mediaStreamHasAudioTrack(stream)) {
            mobileAudioPermissionSettled = true;
            if (mediaStreamHasLiveAudio(stream)) {
                clearMediaDisabledAlertState();
            } else {
                markMicrophoneSettleGrace(getMicrophoneSettleGraceMs());
            }
        } else if (!wantBoth) {
            mobileAudioPermissionSettled = true;
        } else {
            markMicrophoneSettleGrace(getMicrophoneSettleGraceMs());
        }
        if (EyeTracking.isActive()) {
            EyeTracking.start(cmid, attemptid, mainimage, vElement, cElement);
        }
        hideStudentIframeFromStudent();
        if (objectDetectionEnabled) {
            startObjectDetectionOnElements(cmid, attemptid, mainimage, vElement, cElement);
        }
        tryRelayParentStreamToStudentIframe();
        if (attemptMediaResume && attemptMediaResume.liveIframeUrl) {
            var liveIframe = document.querySelector('.student-iframe-container iframe');
            var currentSrc = liveIframe ? (liveIframe.getAttribute('src') || '') : '';
            if (liveIframe && (!currentSrc || currentSrc === 'about:blank')) {
                liveIframe.setAttribute('src', attemptMediaResume.liveIframeUrl);
            }
        }
        syncLiveStudentParentMedia(stream);
        return stream;
    };

    if (mediaStreamHasLiveVideo(localMediaStream)) {
        onlineWebcamSetupPromise = Promise.resolve(localMediaStream).then(applyLiveStream);
        return onlineWebcamSetupPromise;
    }

    beginMediaAcquire(cmid, attemptid, mainimage, wantBoth);
    onlineWebcamSetupPromise = preparePopupCameraAccess()
        .then(function() {
            return requestPreferredUserMediaWithRetry(wantBoth, false);
        })
        .then(applyLiveStream)
        .catch(function() {
            onlineWebcamSetupPromise = null;
            endMediaAcquire();
            hideStudentIframeFromStudent();
            if (!shouldDeferMediaDisabledAlert()) {
                reportMissingMediaIfNeeded(cmid, attemptid, mainimage);
            }
            scheduleMissingMediaWarnings(cmid, attemptid, mainimage);
            return null;
        });

    return onlineWebcamSetupPromise;
}

/**
 * Load the object detection helper script once.
 *
 * @return {Promise<Object>} Object detection library namespace
 */
function loadObjectDetectionLibrary() {
    if (window.quizproctoringObjectDetection &&
        typeof window.quizproctoringObjectDetection.create === 'function') {
        return Promise.resolve(window.quizproctoringObjectDetection);
    }
    if (window.__quizproctoringObjectDetectionLoadPromise) {
        return window.__quizproctoringObjectDetectionLoadPromise;
    }

    window.__quizproctoringObjectDetectionLoadPromise = new Promise(function(resolve, reject) {
        require(['quizaccess_quizproctoring/object_detection'], function(library) {
            window.quizproctoringObjectDetection = library;
            resolve(library);
        }, reject);
    }).catch(function(error) {
        window.__quizproctoringObjectDetectionLoadPromise = null;
        throw error;
    });

    return window.__quizproctoringObjectDetectionLoadPromise;
}

/**
 * Get or create the shared object detection controller.
 *
 * @return {Promise<Object|null>} Controller instance or null on failure
 */
function getObjectDetectionController() {
    if (objectDetectionController) {
        objectDetectionController.setEnabled(objectDetectionEnabled);
        return Promise.resolve(objectDetectionController);
    }
    if (objectDetectionControllerPromise) {
        return objectDetectionControllerPromise;
    }

    objectDetectionControllerPromise = loadObjectDetectionLibrary()
        .then((library) => {
            objectDetectionController = library.create({
                realtimeDetection: realtimeDetection,
                isMobileDevice: ismobiledevice,
                isQuizTerminating: function() {
                    return quizTerminationInProgress;
                }
            });
            objectDetectionController.setEnabled(objectDetectionEnabled);
            return objectDetectionController;
        })
        .catch(() => {
            objectDetectionControllerPromise = null;
            return null;
        });

    return objectDetectionControllerPromise;
}

/**
 * Preload object detection assets when enabled.
 *
 * @return {Promise<Object|null>}
 */
function scheduleObjectDetectionPreload() {
    return getObjectDetectionController().then((controller) => {
        if (controller) {
            controller.schedulePreload();
        }
        return controller;
    }).catch(() => null);
}

/**
 * Start object detection against the provided video/canvas elements.
 *
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {boolean} mainimage main image mode
 * @param {HTMLVideoElement|null} videoEl video element
 * @param {HTMLCanvasElement|null} canvasEl canvas element
 * @return {Promise<Object|null>}
 */
function startObjectDetectionOnElements(cmid, attemptid, mainimage, videoEl, canvasEl) {
    if (!videoEl || !canvasEl) {
        return Promise.resolve(null);
    }
    return getObjectDetectionController().then((controller) => {
        if (controller) {
            controller.start(cmid, attemptid, mainimage, videoEl, canvasEl);
        }
        return controller;
    }).catch(() => null);
}

/**
 * Track eye-focus warnings for auto-disable (5 warnings within 30 seconds).
 *
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {string} face validation type
 * @param {Object} response AJAX response
 * @return {void}
 */
function maybeRecordEyeFocusWarning(cmid, attemptid, face, response) {
    if (face !== 'eyesnotopen' || !EyeTracking.isEnabled()) {
        return;
    }
    if (!response || response.status === 'eyecheckoff') {
        return;
    }
    if (response.errorcode || response.status === 'eyecheckon') {
        EyeTracking.recordFocusWarning(cmid, attemptid);
    }
}

/**
 * Parse AJAX JSON (jQuery may leave string responses unparsed).
 *
 * @param {*} response raw AJAX response
 * @return {Object|null}
 */
function parseProctoringAjaxResponse(response) {
    if (!response) {
        return null;
    }
    if (typeof response === 'object') {
        return response;
    }
    if (typeof response === 'string' && response.length) {
        try {
            return JSON.parse(response);
        } catch (e) {
            return null;
        }
    }
    return null;
}

/**
 * Handle realtime_detection API JSON (violations, redirects, eye state).
 *
 * @param {Object|null} response parsed response
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {string} face validate key
 * @return {void}
 */
function handleRealtimeDetectionResponse(response, cmid, attemptid, face) {
    if (!response) {
        return;
    }
    if (response.status === 'eyecheckoff') {
        $(document).trigger('eye-tracking-disabled');
        return;
    }
    if (response.status === 'eyecheckon') {
        if (response.errorcode) {
            handleRealtimeWarningResponse(response, response.error || '', cmid, attemptid);
            maybeRecordEyeFocusWarning(cmid, attemptid, face, response);
        } else {
            $(document).trigger('eye-tracking-enabled');
        }
        return;
    }
    if (response.errorcode) {
        handleRealtimeWarningResponse(response, response.error || '', cmid, attemptid);
        maybeRecordEyeFocusWarning(cmid, attemptid, face, response);
        return;
    }
    if (response.redirect && response.url) {
        redirectAfterProctorAutoSubmit(response.url, response.msg, attemptid);
    }
}

/**
 * Send a realtime proctoring detection payload to the server.
 *
 * @param {number} cmid course module id
 * @param {number} attemptid attempt id
 * @param {boolean} mainimage main image mode
 * @param {string} face validation type
 * @param {string} data image data URL
 * @return {void}
 */
function realtimeDetection(cmid, attemptid, mainimage, face, data) {
    if (quizTerminationInProgress || shouldSuppressMediaAlerts()) {
        return;
    }
    var requestData = {
        cmid: cmid,
        attemptid: attemptid,
        mainimage: mainimage,
        validate: face,
        imgBase64: data,
    };
    Service.call('realtime_detection', requestData).then(function(response) {
        handleRealtimeDetectionResponse(
            parseProctoringAjaxResponse(response),
            cmid,
            attemptid,
            face
        );
        return null;
    }).catch(function(xhr) {
        handleRealtimeWarningXhrError(xhr, '', cmid, attemptid);
    });
}
/**
 * Setup show Custom Modal
 *
 * @param {Longtext} message - string value
 * @return {void}
 */
function showCustomModal(message) {
    $('.custom-modal').remove();
    const modalHtml = `
        <div class="custom-modal show" role="dialog" aria-modal="true" tabindex="-1">
            <div class="custom-modal-dialog modal-dialog-scrollable">
                <div class="custom-modal-content">
                    <div class="custom-modal-header">
                        <h5 class="custom-modal-title"></h5>
                        <button type="button" class="custom-close-btn" aria-label="Close">&times;</button>
                    </div>
                    <div class="custom-modal-body">
                        ${message}
                    </div>
                </div>
            </div>
        </div>
    `;
    $('body').append(modalHtml);
    $('.custom-modal').fadeIn();
    $('.custom-close-btn').click(function() {
        closeCustomModal();
    });
    $(document).on('click.custommodal', function(e) {
        const $modalContent = $('.custom-modal-content');
        if (!$modalContent.is(e.target) && $modalContent.has(e.target).length === 0) {
            closeCustomModal();
        }
    });
    $(document).on('keydown.custommodal', function(e) {
        if (e.key === 'Escape') {
            closeCustomModal();
        }
    });
}

/**
 * Setup close Custom Modal
 *
 * @return {void}
 */
function closeCustomModal() {
    $('.custom-modal').fadeOut(function() {
        $(this).remove();
    });
    $(document).off('click.custommodal');
    $(document).off('keydown.custommodal');
}

/**
 * Show plugin error popup from AJAX response.
 *
 * @param {Object} response - AJAX response object
 * @return {void}
 */
function showPluginErrorPopup(response) {
    $(document).trigger('popup', response.error);
}

/**
 * Handle realtime warning JSON response and keep warning counter in sync.
 *
 * @param {Object} response - AJAX response object
 * @param {string} fallbackmessage - fallback warning text
 * @param {number} cmid - course module id
 * @param {number} attemptid - attempt id
 * @return {void}
 */
function handleRealtimeWarningResponse(response, fallbackmessage, cmid, attemptid) {
    if (shouldSuppressMediaAlerts()) {
        return;
    }
    if (response && response.redirect && response.url) {
        redirectAfterProctorAutoSubmit(response.url, response.msg, attemptid);
        return;
    }
    if (!response || (!response.errorcode && !response.error)) {
        if (quizTerminationInProgress) {
            return;
        }
        if (fallbackmessage) {
            $(document).trigger('popup', fallbackmessage);
        }
        return;
    }
    if (quizTerminationInProgress) {
        return;
    }
    if (Date.now() < suppressRealtimePopupUntil) {
        suppressRealtimePopupUntil = 0;
        return;
    }
    if (response.errorcode === 'domainblocked') {
        $(document).trigger('popup', response.error);
        return;
    }
    $(document).trigger('popup', response.error || fallbackmessage);
    // Prefer the server remaining count so the popup text and localStorage stay
    // aligned (local-only decrement drifted when some alerts were not counted).
    if (response && response.left !== undefined && response.left !== null && response.left !== '') {
        localStorage.setItem('warningThreshold', JSON.stringify(Math.max(0, Number(response.left) || 0)));
    } else if (warningCountsTowardThreshold(response)) {
        decrementWarningCounter();
    }
    trackWarningAndMaybeQueueEmail(cmid, attemptid);
}

/**
 * Handle realtime warning XHR error responses (moodle_exception JSON payloads).
 *
 * @param {Object} xhr - jQuery XHR object
 * @param {string} fallbackmessage - fallback warning text
 * @param {number} cmid - course module id
 * @param {number} attemptid - attempt id
 * @return {void}
 */
function handleRealtimeWarningXhrError(xhr, fallbackmessage, cmid, attemptid) {
    let payload = null;
    if (xhr && xhr.errorcode && !xhr.responseJSON) {
        payload = {errorcode: xhr.errorcode, error: xhr.message || xhr.error};
    } else if (xhr && xhr.responseJSON) {
        payload = xhr.responseJSON;
    } else if (xhr && xhr.responseText) {
        try {
            payload = JSON.parse(xhr.responseText);
        } catch (e) {
            payload = null;
        }
    }
    if (payload && (payload.errorcode || payload.error)) {
        handleRealtimeWarningResponse(payload, fallbackmessage, cmid, attemptid);
        return;
    }
    if (fallbackmessage) {
        $(document).trigger('popup', fallbackmessage);
    }
}

/**
 * Whether this warning spends one of the remaining warnings.
 *
 * Prefer the server counted flag. Monitor mode does not spend warnings on
 * camera or microphone alerts; Verify later / Verify live still do.
 *
 * @param {Object} response AJAX payload
 * @return {boolean}
 */
function warningCountsTowardThreshold(response) {
    if (!response || response.counted === false) {
        return false;
    }
    if (response.counted === true) {
        return true;
    }
    // Legacy payloads without counted: only face-track can spend a warning.
    // Device alerts without an explicit flag must not decrement (Monitor).
    return !!proctorlinkWarningCounts.facetrack;
}

/**
 * Decrease locally tracked warning threshold count by one.
 *
 * @return {void}
 */
function decrementWarningCounter() {
    const warningsl = JSON.parse(localStorage.getItem('warningThreshold')) || 0;
    const leftwarnings = Math.max(warningsl - 1, 0);
    localStorage.setItem('warningThreshold', JSON.stringify(leftwarnings));
}

/**
 * Normalize legacy cached camera disabled message formatting.
 *
 * @return {string} Camera disabled warning message.
 */
function getNormalizedCameraDisabledMessage() {
    const key = 'nocameradisabled';
    const component = 'quizaccess_quizproctoring';
    const message = M.util.get_string(key, component, '');
    if (message === 'Camera is disabled.Please enable to continue.') {
        return 'Camera is disabled. Please enable to continue.';
    }
    return message;
}

    // Must be the last statement in the module. Everything above it, including
    // the split-screen constants and state, is assigned when the factory runs;
    // a return placed earlier leaves every var below it undefined, which is
    // what silently disabled the focus watch.
    return {
        init: init
    };
});
