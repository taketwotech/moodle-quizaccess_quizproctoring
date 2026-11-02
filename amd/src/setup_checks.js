/**
 * Identity preflight setup checks (face, lighting, sharpness, steadiness, mic).
 *
 * @module     quizaccess_quizproctoring/setup_checks
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['jquery', 'quizaccess_quizproctoring/eye_tracking'], function($, EyeTracking) {
    const CHECK_INTERVAL_MS = 120;
    const PASS_HOLD_MS = 600;
    const FACE_MIN_HEIGHT = 0.12;
    const LIGHT_MIN = 55;
    const LIGHT_MAX = 230;
    const SHARP_MIN = 12;
    const STEADY_MAX_JITTER = 0.03;
    const STEADY_SAMPLES = 12;
    const MIC_RMS_MIN = 0.004;

    let rafId = null;
    let lastProcessAt = 0;
    let allPassSince = null;
    let captureRequested = false;
    let stopped = true;
    let videoEl = null;
    let stream = null;
    let onReadyCapture = null;
    let audioCtx = null;
    let analyser = null;
    let micData = null;
    let noseHistory = [];
    let workCanvas = null;
    let workCtx = null;
    let micLatched = false;
    let landmarkerReady = false;
    let landmarkerFailed = false;
    let micAcquirePromise = null;
    let lastFaceCount = 0;
    let previewStatusMode = '';
    // Mic is mandatory only when live proctoring or audio recording is on.
    let requireMic = false;
    // Face via MediaPipe is for monitor / verify-later only. Verify live uses
    // the server validate API for face acceptance after capture.
    let requireFace = true;

    const CHECK_IDS = ['camera', 'mic', 'face', 'lighting', 'sharp', 'steady'];

    /**
     * @return {string[]}
     */
    function activeCheckIds() {
        return CHECK_IDS.filter(function(id) {
            if (id === 'mic' && !requireMic) {
                return false;
            }
            if (id === 'face' && !requireFace) {
                return false;
            }
            return true;
        });
    }

    /**
     * @param {string} mode wait|ok|capturing
     * @return {void}
     */
    function setPreviewStatus(mode) {
        if (mode === previewStatusMode) {
            return;
        }
        previewStatusMode = mode;
        var bar = document.getElementById('qp-preflight-preview-status');
        var text = document.getElementById('qp-preflight-preview-status-text');
        var icon = bar ? bar.querySelector('.qp-preflight-preview-status-icon') : null;
        if (!bar || !text) {
            return;
        }
        var ok = mode === 'ok' || mode === 'capturing';
        bar.classList.toggle('qp-preflight-preview-status-ok', ok);
        bar.classList.toggle('qp-preflight-preview-status-wait', !ok);
        if (icon) {
            icon.innerHTML = ok ? '\u2713' : '\u25CB';
        }
        if (mode === 'ok') {
            text.textContent = M.util.get_string('setupcheckstatusok', 'quizaccess_quizproctoring');
        } else if (mode === 'capturing') {
            text.textContent = M.util.get_string('setupcheckstatuscapturing', 'quizaccess_quizproctoring');
        } else {
            text.textContent = M.util.get_string('setupcheckstatuswait', 'quizaccess_quizproctoring');
        }
    }

    /**
     * Reset the Initial Image Capture row (waiting state).
     *
     * @return {void}
     */
    function clearCaptureResult() {
        var row = document.getElementById('qp-setup-check-capture');
        if (row) {
            row.classList.remove('qp-setup-check-ok');
            row.classList.add('qp-setup-check-bad');
            row.setAttribute('data-ok', '0');
            var icon = row.querySelector('.qp-setup-check-icon');
            if (icon) {
                icon.textContent = '\u25CB';
            }
            var detailEl = row.querySelector('.qp-setup-check-detail');
            if (detailEl) {
                detailEl.textContent = M.util.get_string('setupcheckcapturedetail', 'quizaccess_quizproctoring');
            }
        }
        var thumb = document.getElementById('qp-setup-capture-thumb');
        if (thumb) {
            thumb.removeAttribute('src');
            thumb.style.display = 'none';
        }
    }

    /**
     * Mark capture complete and show the square thumbnail.
     *
     * @param {string} dataUrl JPEG/PNG data URL
     * @return {void}
     */
    function markCaptureComplete(dataUrl) {
        var row = document.getElementById('qp-setup-check-capture');
        if (row) {
            row.classList.add('qp-setup-check-ok');
            row.classList.remove('qp-setup-check-bad');
            row.setAttribute('data-ok', '1');
            var icon = row.querySelector('.qp-setup-check-icon');
            if (icon) {
                icon.textContent = '\u2713';
            }
            var detailEl = row.querySelector('.qp-setup-check-detail');
            if (detailEl) {
                detailEl.textContent = M.util.get_string('setupcheckcaptureok', 'quizaccess_quizproctoring');
            }
        }
        var thumb = document.getElementById('qp-setup-capture-thumb');
        if (thumb && dataUrl) {
            thumb.src = dataUrl;
            thumb.style.display = 'block';
        }
        setPreviewStatus('ok');
    }

    /**
     * @param {string} id
     * @param {boolean} ok
     * @param {string} [detail]
     */
    function setCheckState(id, ok, detail) {
        var row = document.getElementById('qp-setup-check-' + id);
        if (!row) {
            return;
        }
        row.classList.toggle('qp-setup-check-ok', ok);
        row.classList.toggle('qp-setup-check-bad', !ok);
        row.setAttribute('data-ok', ok ? '1' : '0');
        var icon = row.querySelector('.qp-setup-check-icon');
        if (icon) {
            icon.textContent = ok ? '\u2713' : '\u25CB';
        }
        if (detail) {
            var detailEl = row.querySelector('.qp-setup-check-detail');
            if (detailEl) {
                detailEl.textContent = detail;
            }
        }
    }

    /**
     * @return {boolean}
     */
    function allChecksOk() {
        var ids = activeCheckIds();
        for (var i = 0; i < ids.length; i++) {
            var row = document.getElementById('qp-setup-check-' + ids[i]);
            if (!row || row.getAttribute('data-ok') !== '1') {
                return false;
            }
        }
        return true;
    }

    /**
     * Prefer the live stream currently attached to the video element.
     *
     * @return {MediaStream|null}
     */
    function activeStream() {
        if (videoEl && videoEl.srcObject && typeof videoEl.srcObject.getAudioTracks === 'function') {
            stream = videoEl.srcObject;
        }
        return stream;
    }

    /**
     * @param {MediaStream} mediaStream
     * @return {boolean}
     */
    function streamHasLiveAudio(mediaStream) {
        return !!(mediaStream && mediaStream.getAudioTracks &&
            mediaStream.getAudioTracks().some(function(t) {
                return t && t.readyState === 'live' && t.enabled !== false;
            }));
    }

    /**
     * @param {MediaStream} mediaStream
     */
    function setupMicAnalyser(mediaStream) {
        teardownMicAnalyser();
        if (!streamHasLiveAudio(mediaStream)) {
            return;
        }
        try {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) {
                return;
            }
            audioCtx = new Ctx();
            var source = audioCtx.createMediaStreamSource(mediaStream);
            analyser = audioCtx.createAnalyser();
            analyser.fftSize = 512;
            source.connect(analyser);
            micData = new Uint8Array(analyser.frequencyBinCount);
            if (audioCtx.state === 'suspended') {
                audioCtx.resume().catch(function() {
                    return null;
                });
            }
        } catch (e) {
            analyser = null;
            micData = null;
        }
    }

    /**
     * Request a mic track when the camera stream has video only.
     *
     * @param {MediaStream} mediaStream
     * @return {Promise}
     */
    function ensureMicrophone(mediaStream) {
        if (streamHasLiveAudio(mediaStream)) {
            setupMicAnalyser(mediaStream);
            return Promise.resolve(mediaStream);
        }
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            return Promise.resolve(mediaStream);
        }
        if (micAcquirePromise) {
            return micAcquirePromise;
        }
        micAcquirePromise = navigator.mediaDevices.getUserMedia({audio: true, video: false})
            .then(function(audioStream) {
                var target = activeStream() || mediaStream;
                if (target && audioStream) {
                    audioStream.getAudioTracks().forEach(function(track) {
                        try {
                            target.addTrack(track);
                        } catch (e) {
                            // Ignore duplicate-track errors.
                        }
                    });
                    stream = target;
                    setupMicAnalyser(target);
                } else if (audioStream) {
                    stream = audioStream;
                    setupMicAnalyser(audioStream);
                }
                return stream || mediaStream;
            })
            .catch(function() {
                return mediaStream;
            })
            .then(function(result) {
                micAcquirePromise = null;
                return result;
            });
        return micAcquirePromise;
    }

    /**
     */
    function teardownMicAnalyser() {
        if (audioCtx) {
            try {
                audioCtx.close();
            } catch (e) {
                // Ignore.
            }
        }
        audioCtx = null;
        analyser = null;
        micData = null;
    }

    /**
     * @return {number} 0..1-ish RMS
     */
    function readMicRms() {
        if (!analyser || !micData) {
            return 0;
        }
        analyser.getByteTimeDomainData(micData);
        var sum = 0;
        for (var i = 0; i < micData.length; i++) {
            var v = (micData[i] - 128) / 128;
            sum += v * v;
        }
        return Math.sqrt(sum / micData.length);
    }

    /**
     * @param {number} level 0..1
     */
    function updateMicMeter(level) {
        var meter = document.getElementById('qp-setup-mic-meter');
        if (!meter) {
            return;
        }
        var pct = Math.max(0, Math.min(100, Math.round(level * 400)));
        meter.style.width = pct + '%';
    }

    /**
     * @param {HTMLVideoElement} video
     * @return {{canvas: HTMLCanvasElement, ctx: CanvasRenderingContext2D}|null}
     */
    function ensureWorkCanvas(video) {
        if (!video || !video.videoWidth) {
            return null;
        }
        if (!workCanvas) {
            workCanvas = document.createElement('canvas');
            workCtx = workCanvas.getContext('2d', {willReadFrequently: true});
        }
        if (workCanvas.width !== video.videoWidth || workCanvas.height !== video.videoHeight) {
            workCanvas.width = video.videoWidth;
            workCanvas.height = video.videoHeight;
        }
        return {canvas: workCanvas, ctx: workCtx};
    }

    /**
     * Face bounding box from MediaPipe landmarks (normalized 0..1).
     *
     * @param {Array} landmarks
     * @return {{x:number,y:number,w:number,h:number}|null}
     */
    function faceBoxFromLandmarks(landmarks) {
        if (!landmarks || !landmarks.length) {
            return null;
        }
        var minX = 1;
        var minY = 1;
        var maxX = 0;
        var maxY = 0;
        for (var i = 0; i < landmarks.length; i++) {
            var p = landmarks[i];
            if (p.x < minX) {
                minX = p.x;
            }
            if (p.y < minY) {
                minY = p.y;
            }
            if (p.x > maxX) {
                maxX = p.x;
            }
            if (p.y > maxY) {
                maxY = p.y;
            }
        }
        return {x: minX, y: minY, w: maxX - minX, h: maxY - minY};
    }

    /**
     * True when hand landmarks overlap the face box (hands covering face).
     *
     * @param {Array} hands MediaPipe handLandmark arrays
     * @param {{x:number,y:number,w:number,h:number}} faceBox normalized face box
     * @return {boolean}
     */
    function handsCoverFace(hands, faceBox) {
        if (!hands || !hands.length || !faceBox) {
            return false;
        }
        // Slight padding so a hand on the cheek/jaw still counts.
        var padX = Math.max(0.04, faceBox.w * 0.12);
        var padY = Math.max(0.04, faceBox.h * 0.12);
        var x0 = faceBox.x - padX;
        var y0 = faceBox.y - padY;
        var x1 = faceBox.x + faceBox.w + padX;
        var y1 = faceBox.y + faceBox.h + padY;
        // Wrist + fingertips — enough hits means the hand is on the face.
        var keyPoints = [0, 4, 8, 12, 16, 20];
        for (var h = 0; h < hands.length; h++) {
            var lm = hands[h];
            if (!lm || !lm.length) {
                continue;
            }
            var hits = 0;
            for (var i = 0; i < keyPoints.length; i++) {
                var p = lm[keyPoints[i]];
                if (p && p.x >= x0 && p.x <= x1 && p.y >= y0 && p.y <= y1) {
                    hits++;
                }
            }
            if (hits >= 2) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param {ImageData} imageData
     * @return {{mean:number, sharp:number}}
     */
    function lumaAndSharpness(imageData) {
        var data = imageData.data;
        var w = imageData.width;
        var h = imageData.height;
        var gray = new Float32Array(w * h);
        var sum = 0;
        for (var i = 0, g = 0; i < data.length; i += 4, g++) {
            var y = 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];
            gray[g] = y;
            sum += y;
        }
        var mean = sum / gray.length;
        var lapSum = 0;
        var lapCount = 0;
        for (var row = 1; row < h - 1; row++) {
            for (var col = 1; col < w - 1; col++) {
                var idx = row * w + col;
                var lap = gray[idx - w] + gray[idx + w] + gray[idx - 1] + gray[idx + 1] - 4 * gray[idx];
                lapSum += lap * lap;
                lapCount++;
            }
        }
        return {mean: mean, sharp: lapCount ? (lapSum / lapCount) : 0};
    }

    /**
     * @param {number} nx
     * @param {number} ny
     * @return {number} jitter
     */
    function pushNoseSample(nx, ny) {
        noseHistory.push({x: nx, y: ny});
        if (noseHistory.length > STEADY_SAMPLES) {
            noseHistory.shift();
        }
        if (noseHistory.length < 6) {
            return 1;
        }
        var mx = 0;
        var my = 0;
        for (var i = 0; i < noseHistory.length; i++) {
            mx += noseHistory[i].x;
            my += noseHistory[i].y;
        }
        mx /= noseHistory.length;
        my /= noseHistory.length;
        var varSum = 0;
        for (var j = 0; j < noseHistory.length; j++) {
            var dx = noseHistory[j].x - mx;
            var dy = noseHistory[j].y - my;
            varSum += dx * dx + dy * dy;
        }
        return Math.sqrt(varSum / noseHistory.length);
    }

    /**
     * @param {number} now
     */
    function processFrame(now) {
        if (stopped || !videoEl || videoEl.readyState < 2) {
            return;
        }
        var surface = ensureWorkCanvas(videoEl);
        if (!surface) {
            return;
        }

        var liveStream = activeStream();
        if (requireMic) {
            if (streamHasLiveAudio(liveStream) && !analyser) {
                setupMicAnalyser(liveStream);
            }
            var micRms = readMicRms();
            updateMicMeter(micRms);
            var hasMicTrack = streamHasLiveAudio(liveStream);
            if (hasMicTrack && micRms >= MIC_RMS_MIN) {
                micLatched = true;
            }
            var micOk = hasMicTrack && micLatched;
            if (!hasMicTrack) {
                setCheckState('mic', false, M.util.get_string('setupcheckmicmissing', 'quizaccess_quizproctoring'));
                ensureMicrophone(liveStream);
            } else {
                setCheckState(
                    'mic',
                    micOk,
                    micOk ?
                        M.util.get_string('setupcheckmicok', 'quizaccess_quizproctoring') :
                        M.util.get_string('setupcheckmicspeak', 'quizaccess_quizproctoring')
                );
            }
        }

        var landmarks = null;
        var box = null;
        var faceOk = !requireFace;
        lastFaceCount = requireFace ? lastFaceCount : 1;
        if (requireFace) {
            if (landmarkerFailed) {
                setCheckState('face', false, M.util.get_string('setupcheckmodelfail', 'quizaccess_quizproctoring'));
            } else if (!landmarkerReady) {
                setCheckState('face', false, M.util.get_string('setupcheckfacedetail', 'quizaccess_quizproctoring'));
            } else {
                var result = EyeTracking.detectForVideo(videoEl, now);
                var faceCount = result && result.faceLandmarks ? result.faceLandmarks.length : 0;
                lastFaceCount = faceCount;
                landmarks = faceCount > 0 ? result.faceLandmarks[0] : null;
                box = faceBoxFromLandmarks(landmarks);
                // Main-image capture requires exactly one face — never auto-capture
                // while a second person is in frame.
                if (faceCount > 1) {
                    faceOk = false;
                    setCheckState(
                        'face',
                        false,
                        M.util.get_string('setupcheckfacemulti', 'quizaccess_quizproctoring')
                    );
                } else if (faceCount === 1 && box) {
                    faceOk = box.h >= FACE_MIN_HEIGHT &&
                        box.x >= -0.05 &&
                        box.y >= -0.05 &&
                        (box.x + box.w) <= 1.05 &&
                        (box.y + box.h) <= 1.05;
                    if (faceOk) {
                        var handResult = EyeTracking.detectHandsForVideo(videoEl, now);
                        var hands = handResult && handResult.landmarks ? handResult.landmarks : null;
                        if (handsCoverFace(hands, box)) {
                            faceOk = false;
                            setCheckState(
                                'face',
                                false,
                                M.util.get_string('setupcheckfacecovered', 'quizaccess_quizproctoring')
                            );
                        } else {
                            setCheckState(
                                'face',
                                true,
                                M.util.get_string('setupcheckfaceok', 'quizaccess_quizproctoring')
                            );
                        }
                    } else {
                        setCheckState(
                            'face',
                            false,
                            M.util.get_string('setupcheckfacebad', 'quizaccess_quizproctoring')
                        );
                    }
                } else {
                    faceOk = false;
                    setCheckState(
                        'face',
                        false,
                        M.util.get_string('setupcheckfacebad', 'quizaccess_quizproctoring')
                    );
                }
            }
        }

        surface.ctx.drawImage(videoEl, 0, 0, surface.canvas.width, surface.canvas.height);
        var sx = 0;
        var sy = 0;
        var sw = surface.canvas.width;
        var sh = surface.canvas.height;
        if (box) {
            sx = Math.max(0, Math.floor(box.x * sw));
            sy = Math.max(0, Math.floor(box.y * sh));
            sw = Math.max(8, Math.floor(box.w * surface.canvas.width));
            sh = Math.max(8, Math.floor(box.h * surface.canvas.height));
            if (sx + sw > surface.canvas.width) {
                sw = surface.canvas.width - sx;
            }
            if (sy + sh > surface.canvas.height) {
                sh = surface.canvas.height - sy;
            }
        }
        var sample = surface.ctx.getImageData(sx, sy, Math.max(1, sw), Math.max(1, sh));
        var metrics = lumaAndSharpness(sample);
        var lightOk = metrics.mean >= LIGHT_MIN && metrics.mean <= LIGHT_MAX;
        var sharpOk = metrics.sharp >= SHARP_MIN;
        setCheckState(
            'lighting',
            lightOk,
            lightOk ?
                M.util.get_string('setupchecklightok', 'quizaccess_quizproctoring') :
                M.util.get_string('setupchecklightbad', 'quizaccess_quizproctoring')
        );
        setCheckState(
            'sharp',
            sharpOk,
            sharpOk ?
                M.util.get_string('setupchecksharpok', 'quizaccess_quizproctoring') :
                M.util.get_string('setupchecksharpbad', 'quizaccess_quizproctoring')
        );

        var jitter = 1;
        if (requireFace) {
            if (landmarks && landmarks[1]) {
                jitter = pushNoseSample(landmarks[1].x, landmarks[1].y);
            } else {
                noseHistory = [];
            }
            var steadyOk = faceOk && jitter <= STEADY_MAX_JITTER;
            if (!landmarkerReady && !landmarkerFailed) {
                setCheckState('steady', false, M.util.get_string('setupchecksteadydetail', 'quizaccess_quizproctoring'));
            } else {
                setCheckState(
                    'steady',
                    steadyOk,
                    steadyOk ?
                        M.util.get_string('setupchecksteadyok', 'quizaccess_quizproctoring') :
                        M.util.get_string('setupchecksteadybad', 'quizaccess_quizproctoring')
                );
            }
        } else {
            // Verify live: no MediaPipe face gate. Use full-frame brightness
            // drift as a simple steadiness signal; face acceptance is the
            // validate API response after capture.
            var cx = metrics.mean / 255;
            jitter = pushNoseSample(cx, metrics.sharp / 100);
            var steadyOkNoFace = jitter <= STEADY_MAX_JITTER && noseHistory.length >= Math.min(6, STEADY_SAMPLES);
            setCheckState(
                'steady',
                steadyOkNoFace,
                steadyOkNoFace ?
                    M.util.get_string('setupchecksteadyok', 'quizaccess_quizproctoring') :
                    M.util.get_string('setupchecksteadybad', 'quizaccess_quizproctoring')
            );
        }

        // Camera access: live video track with real frames.
        var cameraOk = !!(videoEl && videoEl.videoWidth > 0 && videoEl.videoHeight > 0);
        if (stream && stream.getVideoTracks) {
            cameraOk = cameraOk && stream.getVideoTracks().some(function(t) {
                return t && t.readyState === 'live' && t.enabled !== false;
            });
        }
        setCheckState(
            'camera',
            cameraOk,
            cameraOk ?
                M.util.get_string('setupcheckcameraok', 'quizaccess_quizproctoring') :
                M.util.get_string('setupcheckcameradetail', 'quizaccess_quizproctoring')
        );

        // Capture when every active check is green (no 3-2-1 countdown).
        // Face count is enforced only when the client-side face model is in use.
        var faceGateOk = !requireFace || lastFaceCount === 1;
        if (allChecksOk() && faceGateOk) {
            if (!allPassSince) {
                allPassSince = now;
            }
            setPreviewStatus(captureRequested ? 'capturing' : 'ok');
            if (!captureRequested &&
                    (now - allPassSince) >= PASS_HOLD_MS &&
                    typeof onReadyCapture === 'function') {
                captureRequested = true;
                setPreviewStatus('capturing');
                onReadyCapture({faceCount: lastFaceCount});
            }
        } else {
            allPassSince = null;
            if (!captureRequested) {
                setPreviewStatus('wait');
            }
        }
    }

    /**
     */
    function tick() {
        if (stopped) {
            return;
        }
        var now = performance.now();
        if ((now - lastProcessAt) >= CHECK_INTERVAL_MS) {
            lastProcessAt = now;
            try {
                processFrame(now);
            } catch (e) {
                // Keep the loop alive if a frame fails.
            }
        }
        rafId = window.requestAnimationFrame(tick);
    }

    /**
     * Hide take/retake controls; show checklist.
     */
    function prepareUi() {
        $('#fitem_id_user_takepicture, #takepicture').hide();
        $('#fitem_id_user_retake, #retake').hide();
        $('#qp-setup-checks').addClass('qp-setup-checks-visible').show();
        var micRow = document.getElementById('qp-setup-check-mic');
        if (micRow) {
            micRow.style.display = requireMic ? '' : 'none';
        }
        var faceRow = document.getElementById('qp-setup-check-face');
        if (faceRow) {
            faceRow.style.display = requireFace ? '' : 'none';
        }
        clearCaptureResult();
        previewStatusMode = '';
        setPreviewStatus('wait');
        activeCheckIds().forEach(function(id) {
            setCheckState(id, false, '');
        });
    }

    return {
        /**
         * Start checks on the identity video.
         *
         * @param {Object} options
         * @param {HTMLVideoElement} options.video
         * @param {MediaStream} options.stream
         * @param {boolean} [options.requireMic] mic required when live or record-audio
         * @param {boolean} [options.requireFace] MediaPipe face gate (monitor / verify later)
         * @param {Function} options.onReadyCapture called once when all checks hold
         */
        start: function(options) {
            this.stop();
            videoEl = options && options.video;
            stream = options && options.stream;
            onReadyCapture = options && options.onReadyCapture;
            requireMic = !!(options && options.requireMic);
            requireFace = !(options && options.requireFace === false);
            if (!videoEl) {
                return;
            }
            stopped = false;
            captureRequested = false;
            allPassSince = null;
            noseHistory = [];
            micLatched = false;
            landmarkerReady = !requireFace;
            landmarkerFailed = false;
            lastFaceCount = requireFace ? 0 : 1;
            lastProcessAt = 0;
            prepareUi();
            if (requireMic) {
                ensureMicrophone(stream);
            } else {
                teardownMicAnalyser();
            }
            rafId = window.requestAnimationFrame(tick);
            // MediaPipe face model only for monitor / verify later.
            if (!requireFace) {
                return;
            }
            Promise.all([
                EyeTracking.ensureLandmarker(),
                EyeTracking.ensureHandLandmarker(),
            ]).then(function(instances) {
                if (stopped) {
                    return null;
                }
                if (instances && instances[0]) {
                    landmarkerReady = true;
                    landmarkerFailed = false;
                } else {
                    landmarkerFailed = true;
                    setCheckState('face', false,
                        M.util.get_string('setupcheckmodelfail', 'quizaccess_quizproctoring'));
                }
                return instances;
            }).catch(function() {
                landmarkerFailed = true;
                setCheckState('face', false,
                    M.util.get_string('setupcheckmodelfail', 'quizaccess_quizproctoring'));
                return null;
            });
        },

        /**
         * Allow another auto-capture if the previous store failed.
         */
        resetCaptureGate: function() {
            captureRequested = false;
            allPassSince = null;
            clearCaptureResult();
            previewStatusMode = '';
            setPreviewStatus('wait');
        },

        /**
         * @param {string} dataUrl
         * @return {void}
         */
        markCaptureComplete: markCaptureComplete,

        /**
         * @return {void}
         */
        clearCaptureResult: clearCaptureResult,

        /**
         * @return {number} faces seen on the last processed frame
         */
        getLastFaceCount: function() {
            return lastFaceCount;
        },

        /**
         * Stop the check loop.
         */
        stop: function() {
            stopped = true;
            if (rafId) {
                window.cancelAnimationFrame(rafId);
                rafId = null;
            }
            teardownMicAnalyser();
            videoEl = null;
            stream = null;
            onReadyCapture = null;
            noseHistory = [];
            allPassSince = null;
            captureRequested = false;
            previewStatusMode = '';
            landmarkerReady = false;
            landmarkerFailed = false;
            micAcquirePromise = null;
            requireMic = false;
            requireFace = true;
        },
    };
});
