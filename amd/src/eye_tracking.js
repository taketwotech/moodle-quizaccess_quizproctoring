/**
 * Real-time head-tilt eye tracking (MediaPipe Face Landmarker).
 *
 * @module     quizaccess_quizproctoring/eye_tracking
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery', 'quizaccess_quizproctoring/service'], function($, Service) {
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

    const EYE_TRACKING_WARNING_GAP_MS = 3000;
    const HEAD_TILT_HOLD_MS = 2000;
    const HEAD_TILT_THRESHOLD = 0.30;
    const EYE_CLOSED_HOLD_MS = 2000;
    const EYE_EAR_MIN = 0.17;
    const EYE_EAR_RATIO_MIN = 0.62;
    const EYE_TRACKING_CALIBRATION_SAMPLES = 15;
    const EYE_TRACKING_PROCESS_INTERVAL_MS = 100;
    const EYE_FOCUS_WARN_WINDOW_MS = 30000;
    const EYE_FOCUS_WARN_MAX_COUNT = 5;
    const MEDIAPIPE_VISION_VERSION = '0.10.14';

    let enabled = false;
    let active = false;
    let landmarker = null;
    let landmarkerMaxFaces = 0;
    let modelPromise = null;
    let handLandmarker = null;
    let handModelPromise = null;
    let rafId = null;
    let runtime = null;
    let inFlight = false;
    let lastAlertAt = 0;
    let lastProcessAt = 0;
    let baselineOffset = null;
    let calibrationSamples = [];
    let tiltDirection = null;
    let tiltStartedAt = null;
    let eyesClosedStartedAt = null;
    let focusWarningTimestamps = [];
    let autoDisableRequested = false;
    let teacherPollId = null;
    const TEACHER_STATE_POLL_MS = 5000;

    let config = {
        onTiltAlert: null,
        captureFrame: null,
        isTerminationInProgress: function() {
            return false;
        },
        shouldSkipFrame: function() {
            return false;
        },
    };

    /**
     * Clear rolling focus-warning counters (new attempt or teacher re-enable).
     */
    function resetFocusWarningCounters() {
        focusWarningTimestamps = [];
        autoDisableRequested = false;
    }

    /**
     * Stop polling Moodle for teacher eye on/off changes.
     */
    function stopTeacherStatePoll() {
        if (teacherPollId) {
            clearInterval(teacherPollId);
            teacherPollId = null;
        }
    }

    /**
     * Poll attempt eye state so review-page teacher toggles reach the student (every 5s).
     */
    function startTeacherStatePoll() {
        stopTeacherStatePoll();
        if (!enabled) {
            return;
        }
        teacherPollId = setInterval(function() {
            if (!runtime || !enabled) {
                return;
            }
            Service.call('realtime_detection', {
                    cmid: runtime.cmid,
                    attemptid: runtime.attemptid,
                    mainimage: false,
                    validate: 'eyecheckstatus',
                }).then(function(response) {
                    if (!response) {
                        return;
                    }
                    if (response.iseyecheck === 0 && active) {
                        deactivateEyeTrackingLocally(false);
                    } else if (response.iseyecheck === 1 && !active && enabled) {
                        resetFocusWarningCounters();
                        active = true;
                        $(document).trigger('eye-tracking-enabled');
                    }
                    return null;
                }).catch(function() {
                    return null;
                });
        }, TEACHER_STATE_POLL_MS);
    }

    /**
     * Immediately stop client eye tracking (teacher off or proctorlink message).
     *
     * @param {boolean} markautodisable treat as permanent auto-off for this session
     */
    /**
     * Stop RAF loop; optionally keep runtime for teacher re-enable.
     *
     * @param {boolean} preserveRuntime keep video/cmid context
     */
    function stopTrackingLoop(preserveRuntime) {
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
        if (!preserveRuntime) {
            runtime = null;
            stopTeacherStatePoll();
        }
        resetTiltState();
    }

    /**
     * Disable eye tracking locally and notify the UI.
     *
     * @param {boolean} markautodisable Whether to block restart until teacher re-enables
     * @return {void}
     */
    function deactivateEyeTrackingLocally(markautodisable) {
        active = false;
        if (markautodisable) {
            autoDisableRequested = true;
        }
        stopTrackingLoop(true);
        $(document).trigger('eye-tracking-disabled');
    }

    /**
     * Turn off eye tracking on the server after too many focus warnings.
     *
     * @param {number} cmid course module id
     * @param {number} attemptid attempt id
     */
    function requestAutoDisable(cmid, attemptid) {
        if (autoDisableRequested) {
            return;
        }
        autoDisableRequested = true;
        active = false;
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
        resetTiltState();

        Service.call('realtime_detection', {
            cmid: cmid,
            attemptid: attemptid,
            mainimage: false,
            validate: 'eyecheckoff',
        }).then(function(response) {
                if (response && response.status === 'eyecheckoff') {
                    $(document).trigger('eye-tracking-disabled');
                } else {
                    autoDisableRequested = false;
                }
                return null;
            }).catch(function() {
                $(document).trigger('eye-tracking-disabled');
            });
    }

    /**
     * Reset per-session head-tilt tracking state (baseline, hold timer).
     */
    function resetTiltState() {
        baselineOffset = null;
        calibrationSamples = [];
        tiltDirection = null;
        tiltStartedAt = null;
        eyesClosedStartedAt = null;
    }

    /**
     * @param {{x: number, y: number}|null} a
     * @param {{x: number, y: number}|null} b
     * @return {number}
     */
    function pointDistNorm(a, b) {
        if (!a || !b) {
            return 0;
        }
        return Math.hypot(a.x - b.x, a.y - b.y);
    }

    /**
     * Eye aspect ratio from lid landmarks. Lower means the lids are closer.
     *
     * @param {Array} lm face landmarks
     * @param {number} outer
     * @param {number} inner
     * @param {number} up1
     * @param {number} low1
     * @param {number} up2
     * @param {number} low2
     * @return {number}
     */
    function eyeAspectRatio(lm, outer, inner, up1, low1, up2, low2) {
        var width = pointDistNorm(lm[outer], lm[inner]);
        if (width < 0.001) {
            return 0;
        }
        var open = pointDistNorm(lm[up1], lm[low1]) + pointDistNorm(lm[up2], lm[low2]);
        return open / (2 * width);
    }

    /**
     * True when one or both eyelids look shut on this frame (includes a blink).
     *
     * @param {Array} landmarks face landmarks
     * @return {boolean}
     */
    function eyesLookClosed(landmarks) {
        if (!landmarks || landmarks.length < 387) {
            return false;
        }
        var leftEar = eyeAspectRatio(landmarks, 33, 133, 159, 145, 158, 153);
        var rightEar = eyeAspectRatio(landmarks, 263, 362, 386, 374, 385, 380);
        if (leftEar < EYE_EAR_MIN || rightEar < EYE_EAR_MIN) {
            return true;
        }
        var earHi = Math.max(leftEar, rightEar);
        return Math.min(leftEar, rightEar) < (earHi * EYE_EAR_RATIO_MIN);
    }

    /**
     * Capture a frame and raise the eyes-not-focused alert, honouring the gap.
     *
     * @param {number} now current timestamp (ms)
     * @param {Object} ctx runtime context
     * @return {boolean} true when an alert was sent
     */
    function fireEyesNotOpenAlert(now, ctx) {
        if ((now - lastAlertAt) < EYE_TRACKING_WARNING_GAP_MS) {
            return false;
        }
        if (typeof config.captureFrame !== 'function' || typeof config.onTiltAlert !== 'function') {
            return false;
        }
        const imageData = config.captureFrame(ctx.videoEl, ctx.canvasEl);
        if (!imageData) {
            return false;
        }
        lastAlertAt = now;
        tiltDirection = null;
        tiltStartedAt = null;
        config.onTiltAlert(ctx.cmid, ctx.attemptid, ctx.mainimage, imageData);
        return true;
    }

    /**
     * Estimate normalized horizontal head yaw from face landmarks (nose vs eye line).
     *
     * @param {Array<{x: number, y: number}>} landmarks face landmark list
     * @return {number|null} offset ratio or null when unreliable
     */
    function estimateHeadYawOffset(landmarks) {
        if (!landmarks || landmarks.length < 264) {
            return null;
        }
        const leftOuter = landmarks[33];
        const leftInner = landmarks[133];
        const rightOuter = landmarks[263];
        const rightInner = landmarks[362];
        const nose = landmarks[1];
        if (!leftOuter || !leftInner || !rightOuter || !rightInner || !nose) {
            return null;
        }
        const leftX = (leftOuter.x + leftInner.x) / 2;
        const rightX = (rightOuter.x + rightInner.x) / 2;
        const leftY = (leftOuter.y + leftInner.y) / 2;
        const rightY = (rightOuter.y + rightInner.y) / 2;
        const eyeMidX = (leftX + rightX) / 2;
        const eyeDistance = Math.hypot(rightX - leftX, rightY - leftY);
        if (eyeDistance < 0.02) {
            return null;
        }
        return (nose.x - eyeMidX) / eyeDistance;
    }

    /**
     * Update tilt hold state and fire alert after sustained left/right turn.
     *
     * @param {number} deviation offset minus personal baseline
     * @param {number} now current timestamp (ms)
     * @param {Object} ctx runtime context
     */
    function processHeadTiltDeviation(deviation, now, ctx) {
        let direction = null;
        if (deviation > HEAD_TILT_THRESHOLD) {
            direction = 'right';
        } else if (deviation < -HEAD_TILT_THRESHOLD) {
            direction = 'left';
        }

        if (!direction) {
            tiltDirection = null;
            tiltStartedAt = null;
            return;
        }

        if (tiltDirection !== direction) {
            tiltDirection = direction;
            tiltStartedAt = now;
            return;
        }

        if (!tiltStartedAt || (now - tiltStartedAt) < HEAD_TILT_HOLD_MS) {
            return;
        }
        fireEyesNotOpenAlert(now, ctx);
    }

    /**
     * Process one video frame for head-tilt eye tracking.
     *
     * @param {Object} ctx runtime context
     * @param {number} timestamp monotonic video timestamp for MediaPipe
     */
    function processFrame(ctx, timestamp) {
        if (!active || !landmarker || inFlight) {
            return;
        }
        if (ctx.videoEl.readyState < 2) {
            return;
        }

        inFlight = true;
        try {
            const results = landmarker.detectForVideo(ctx.videoEl, timestamp);
            const landmarks = results.faceLandmarks && results.faceLandmarks[0];
            if (!landmarks) {
                tiltDirection = null;
                tiltStartedAt = null;
                eyesClosedStartedAt = null;
                return;
            }

            const now = Date.now();
            if (eyesLookClosed(landmarks)) {
                tiltDirection = null;
                tiltStartedAt = null;
                if (!eyesClosedStartedAt) {
                    eyesClosedStartedAt = now;
                }
                if ((now - eyesClosedStartedAt) >= EYE_CLOSED_HOLD_MS) {
                    fireEyesNotOpenAlert(now, ctx);
                }
                return;
            }
            eyesClosedStartedAt = null;

            const offset = estimateHeadYawOffset(landmarks);
            if (offset === null) {
                return;
            }
            if (baselineOffset === null) {
                calibrationSamples.push(offset);
                if (calibrationSamples.length < EYE_TRACKING_CALIBRATION_SAMPLES) {
                    return;
                }
                baselineOffset = calibrationSamples.reduce(function(sum, value) {
                    return sum + value;
                }, 0) / calibrationSamples.length;
                calibrationSamples = [];
            }

            processHeadTiltDeviation(offset - baselineOffset, now, ctx);
        } catch (error) {
            // eslint-disable-next-line no-console
            console.error('[QuizProctoring][EyeTracking] Frame processing failed:', error);
        } finally {
            inFlight = false;
        }
    }

    /**
     * Load MediaPipe tasks-vision ESM without RequireJS interception.
     *
     * @param {string} moduleurl jsDelivr ESM URL
     * @return {Promise<Object>}
     */
    function loadMediapipeModule(moduleurl) {
        if (window.__quizproctoringMediapipeTasksVision) {
            return Promise.resolve(window.__quizproctoringMediapipeTasksVision);
        }
        if (window.__quizproctoringMediapipeTasksVisionPromise) {
            return window.__quizproctoringMediapipeTasksVisionPromise;
        }

        const uid = 'qpmp_' + Date.now() + '_' + Math.floor(Math.random() * 1000000);
        const eventname = 'quizproctoring-mediapipe-ready-' + uid;
        const script = document.createElement('script');
        script.type = 'module';
        script.textContent =
            'import * as mediapipe from "' + moduleurl + '";' +
            'window.__quizproctoringMediapipeTasksVision = mediapipe;' +
            'window.dispatchEvent(new CustomEvent("' + eventname + '"));';

        window.__quizproctoringMediapipeTasksVisionPromise = new Promise(function(resolve, reject) {
            const onready = function() {
                window.removeEventListener(eventname, onready);
                if (script.parentNode) {
                    script.parentNode.removeChild(script);
                }
                if (window.__quizproctoringMediapipeTasksVision) {
                    resolve(window.__quizproctoringMediapipeTasksVision);
                } else {
                    reject(new Error('MediaPipe ESM loaded but exports were unavailable'));
                }
            };

            window.addEventListener(eventname, onready, {once: true});
            script.onerror = function() {
                window.removeEventListener(eventname, onready);
                if (script.parentNode) {
                    script.parentNode.removeChild(script);
                }
                reject(new Error('Failed to load MediaPipe ESM module'));
            };
            document.head.appendChild(script);
        });

        return window.__quizproctoringMediapipeTasksVisionPromise;
    }

    // Phone WebGL delegates often never resolve, so the face check stays on
    // "Centre your face" forever. Give GPU a short chance, then use CPU.
    const GPU_CREATE_TIMEOUT_MS = 6000;

    /**
     * @param {Promise} promise
     * @param {number} ms
     * @return {Promise}
     */
    function withTimeout(promise, ms) {
        return new Promise(function(resolve, reject) {
            var done = false;
            var timer = setTimeout(function() {
                if (!done) {
                    done = true;
                    reject(new Error('timeout'));
                }
            }, ms);
            promise.then(function(value) {
                if (!done) {
                    done = true;
                    clearTimeout(timer);
                    resolve(value);
                }
            }, function(error) {
                if (!done) {
                    done = true;
                    clearTimeout(timer);
                    reject(error);
                }
            });
        });
    }

    /**
     * Phones and tablets. Their WebGL face delegate commonly hangs.
     *
     * @return {boolean}
     */
    function mobileDevice() {
        var ua = navigator.userAgent || '';
        return /Android|iPhone|iPad|iPod|Mobile/i.test(ua) ||
            (navigator.maxTouchPoints > 1 && /Macintosh/i.test(ua));
    }

    /**
     * GPU first on desktop. CPU immediately on a phone, and after a hung GPU.
     *
     * @param {Function} create createFromOptions
     * @param {Object} options landmarker options without baseOptions
     * @param {string} modelUrl
     * @return {Promise<Object>}
     */
    function createWithDelegate(create, options, modelUrl) {
        var cpu = function() {
            return create(Object.assign({}, options, {
                baseOptions: {modelAssetPath: modelUrl, delegate: 'CPU'},
            }));
        };
        if (mobileDevice()) {
            return cpu();
        }
        return withTimeout(create(Object.assign({}, options, {
            baseOptions: {modelAssetPath: modelUrl, delegate: 'GPU'},
        })), GPU_CREATE_TIMEOUT_MS).catch(cpu);
    }

    /**
     * Create Face Landmarker with GPU, then CPU if GPU fails.
     *
     * @param {Object} FaceLandmarkerClass MediaPipe class
     * @param {Object} vision FilesetResolver result
     * @param {string} modelUrl model asset URL
     * @return {Promise<Object>}
     */
    function createLandmarker(FaceLandmarkerClass, vision, modelUrl) {
        // Allow up to 3 faces so identity setup can reject multi-person frames.
        // Eye tracking still uses the first face only.
        const options = {
            runningMode: 'VIDEO',
            numFaces: 3,
            outputFaceBlendshapes: false,
            outputFacialTransformationMatrixes: false,
        };
        return createWithDelegate(function(opts) {
            return FaceLandmarkerClass.createFromOptions(vision, opts);
        }, options, modelUrl);
    }

    /**
     * Preload MediaPipe Face Landmarker.
     *
     * @param {boolean} [force] load even when eye-tracking is disabled (identity setup checks)
     * @return {Promise<Object|null>}
     */
    function preloadModel(force) {
        if (!force && !enabled) {
            return Promise.resolve(null);
        }
        // Identity setup needs multi-face detection. Recreate if an older
        // single-face instance was already loaded for eye tracking only.
        if (force && landmarker && landmarkerMaxFaces < 3) {
            try {
                if (typeof landmarker.close === 'function') {
                    landmarker.close();
                }
            } catch (e) {
                // Ignore.
            }
            landmarker = null;
            landmarkerMaxFaces = 0;
            modelPromise = null;
        }
        if (landmarker) {
            return Promise.resolve(landmarker);
        }
        if (modelPromise) {
            return modelPromise;
        }

        const wasmBase = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@' +
            MEDIAPIPE_VISION_VERSION + '/wasm';
        const moduleUrl = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@' +
            MEDIAPIPE_VISION_VERSION + '/+esm';
        const modelUrl = 'https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/' +
            'face_landmarker.task';

        let FaceLandmarkerClass = null;
        modelPromise = loadMediapipeModule(moduleUrl)
            .then(function(mediapipe) {
                const FilesetResolver = mediapipe.FilesetResolver;
                FaceLandmarkerClass = mediapipe.FaceLandmarker;
                if (!FilesetResolver || !FaceLandmarkerClass) {
                    throw new Error('MediaPipe Face Landmarker library missing');
                }
                return FilesetResolver.forVisionTasks(wasmBase);
            })
            .then(function(vision) {
                return createLandmarker(FaceLandmarkerClass, vision, modelUrl);
            })
            .then(function(instance) {
                landmarker = instance;
                landmarkerMaxFaces = 3;
                // eslint-disable-next-line no-console
                console.info('[QuizProctoring][EyeTracking] Face Landmarker ready');
                return instance;
            })
            .catch(function(error) {
                modelPromise = null;
                landmarkerMaxFaces = 0;
                // eslint-disable-next-line no-console
                console.error('[QuizProctoring][EyeTracking] Model preload failed:', error);
                return null;
            });

        return modelPromise;
    }

    /**
     * Preload MediaPipe Hand Landmarker (identity setup: reject hands-on-face).
     *
     * @return {Promise<Object|null>}
     */
    function preloadHandModel() {
        if (handLandmarker) {
            return Promise.resolve(handLandmarker);
        }
        if (handModelPromise) {
            return handModelPromise;
        }

        const wasmBase = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@' +
            MEDIAPIPE_VISION_VERSION + '/wasm';
        const moduleUrl = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@' +
            MEDIAPIPE_VISION_VERSION + '/+esm';
        const modelUrl = 'https://storage.googleapis.com/mediapipe-models/hand_landmarker/' +
            'hand_landmarker/float16/1/hand_landmarker.task';

        handModelPromise = loadMediapipeModule(moduleUrl)
            .then(function(mediapipe) {
                const FilesetResolver = mediapipe.FilesetResolver;
                const HandLandmarkerClass = mediapipe.HandLandmarker;
                if (!FilesetResolver || !HandLandmarkerClass) {
                    throw new Error('MediaPipe Hand Landmarker library missing');
                }
                return FilesetResolver.forVisionTasks(wasmBase).then(function(vision) {
                    var options = {
                        runningMode: 'VIDEO',
                        numHands: 2,
                        minHandDetectionConfidence: 0.5,
                        minHandPresenceConfidence: 0.5,
                        minTrackingConfidence: 0.5,
                    };
                    return createWithDelegate(function(opts) {
                        return HandLandmarkerClass.createFromOptions(vision, opts);
                    }, options, modelUrl);
                });
            })
            .then(function(instance) {
                handLandmarker = instance;
                return instance;
            })
            .catch(function() {
                handModelPromise = null;
                return null;
            });

        return handModelPromise;
    }

    /**
     * @alias module:quizaccess_quizproctoring/eye_tracking
     */
    return {
        /**
         * Inject callbacks from the camera/proctoring module.
         *
         * @param {Object} options configuration
         */
        configure: function(options) {
            config = Object.assign({}, config, options);
        },

        /**
         * Apply quiz eye-tracking settings.
         *
         * @param {number} enableeyecheckreal quiz setting (0/1)
         * @param {number|null|string} detectionval per-attempt eye check flag
         */
        initFromQuizSettings: function(enableeyecheckreal, detectionval) {
            enabled = Number(enableeyecheckreal) === 1;
            active = enabled &&
                (detectionval === null || detectionval === '' || Number(detectionval) !== 0);
        },

        /**
         * @return {boolean} whether eye tracking is enabled for this quiz
         */
        isEnabled: function() {
            return enabled;
        },

        /**
         * @return {boolean} whether tracking is currently active
         */
        isActive: function() {
            return active;
        },

        /**
         * Enable or disable tracking without losing runtime (teacher toggle).
         *
         * @param {boolean} isactive active state
         */
        setActive: function(isactive) {
            active = Boolean(isactive);
        },

        /**
         * @return {Object|null} last runtime context (for teacher re-enable)
         */
        getRuntime: function() {
            return runtime;
        },

        /**
         * Preload model after page load.
         */
        schedulePreload: function() {
            const start = function() {
                preloadModel();
            };
            if (document.readyState === 'complete') {
                start();
            } else {
                window.addEventListener('load', start, {once: true});
            }
        },

        /**
         * Ensure Face Landmarker is loaded (shared with identity setup checks).
         * Always loads — setup checks must work even when eye tracking is off.
         *
         * @return {Promise} Resolves with the landmarker instance or null
         */
        ensureLandmarker: function() {
            return preloadModel(true);
        },

        /**
         * Run Face Landmarker on a video frame.
         *
         * @param {HTMLVideoElement} videoEl video element
         * @param {number} timestampMs performance.now() timestamp
         * @return {Object|null} MediaPipe result or null
         */
        detectForVideo: function(videoEl, timestampMs) {
            if (!landmarker || !videoEl || videoEl.readyState < 2) {
                return null;
            }
            try {
                return landmarker.detectForVideo(videoEl, timestampMs);
            } catch (e) {
                return null;
            }
        },

        /**
         * Ensure Hand Landmarker is loaded (identity setup covered-face check).
         *
         * @return {Promise} Resolves with the hand landmarker or null
         */
        ensureHandLandmarker: function() {
            return preloadHandModel();
        },

        /**
         * Run Hand Landmarker on a video frame.
         *
         * @param {HTMLVideoElement} videoEl video element
         * @param {number} timestampMs performance.now() timestamp
         * @return {Object|null} MediaPipe hand result or null
         */
        detectHandsForVideo: function(videoEl, timestampMs) {
            if (!handLandmarker || !videoEl || videoEl.readyState < 2) {
                return null;
            }
            try {
                return handLandmarker.detectForVideo(videoEl, timestampMs);
            } catch (e) {
                return null;
            }
        },

        /**
         * Bind eye-tracking disabled/enabled document events.
         */
        bindDocumentEvents: function() {
            const api = this;
            $(document).off('eye-tracking-disabled.quizproctoring')
                .on('eye-tracking-disabled.quizproctoring', function() {
                    active = false;
                    stopTrackingLoop(true);
                });
            $(document).off('eye-tracking-enabled.quizproctoring')
                .on('eye-tracking-enabled.quizproctoring', function() {
                    if (!enabled) {
                        return;
                    }
                    resetFocusWarningCounters();
                    active = true;
                    const ctx = runtime;
                    if (ctx) {
                        api.start(ctx.cmid, ctx.attemptid, ctx.mainimage, ctx.videoEl, ctx.canvasEl);
                    }
                });
        },

        /**
         * Start continuous head-tilt tracking on a webcam stream.
         *
         * @param {number} cmid course module id
         * @param {number} attemptid attempt id
         * @param {boolean} mainimage main image mode
         * @param {HTMLVideoElement} videoEl video element
         * @param {HTMLCanvasElement} canvasEl canvas element
         */
        start: function(cmid, attemptid, mainimage, videoEl, canvasEl) {
            if (!active || !attemptid || mainimage || !videoEl || !canvasEl) {
                return;
            }
            stopTrackingLoop(false);
            resetFocusWarningCounters();
            lastProcessAt = 0;
            runtime = {
                cmid: cmid,
                attemptid: attemptid,
                mainimage: mainimage,
                videoEl: videoEl,
                canvasEl: canvasEl,
            };

            const tick = function() {
                if (!active || config.isTerminationInProgress() || !runtime) {
                    stopTrackingLoop(false);
                    return;
                }
                if (config.shouldSkipFrame()) {
                    rafId = requestAnimationFrame(tick);
                    return;
                }

                const now = performance.now();
                if ((now - lastProcessAt) >= EYE_TRACKING_PROCESS_INTERVAL_MS && landmarker) {
                    lastProcessAt = now;
                    processFrame(runtime, now);
                }
                rafId = requestAnimationFrame(tick);
            };

            preloadModel().then(function(instance) {
                if (instance && runtime) {
                    rafId = requestAnimationFrame(tick);
                    startTeacherStatePoll();
                }
                return instance;
            }).catch(function() {
                return null;
            });
        },

        /**
         * Stop tracking immediately when teacher disables eye check (live proctoring).
         *
         * @param {boolean} markautodisable block restart until teacher re-enables
         */
        applyRemoteDisable: function(markautodisable) {
            deactivateEyeTrackingLocally(markautodisable);
        },

        /**
         * Record a successful "eyes not focused" warning (rolling 30 s window).
         *
         * @param {number} cmid course module id
         * @param {number} attemptid attempt id
         */
        recordFocusWarning: function(cmid, attemptid) {
            if (!enabled || autoDisableRequested) {
                return;
            }

            const now = Date.now();
            focusWarningTimestamps = focusWarningTimestamps.filter(function(timestamp) {
                return (now - timestamp) <= EYE_FOCUS_WARN_WINDOW_MS;
            });
            focusWarningTimestamps.push(now);

            if (focusWarningTimestamps.length >= EYE_FOCUS_WARN_MAX_COUNT) {
                requestAutoDisable(cmid, attemptid);
            }
        },

        /**
         * Stop the tracking loop.
         *
         * @param {boolean} preserveRuntime keep context for teacher re-enable
         */
        stop: function(preserveRuntime) {
            stopTrackingLoop(preserveRuntime);
        },
    };
});
