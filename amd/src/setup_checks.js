/**
 * Identity preflight setup checks (camera, microphone, face, lighting).
 *
 * @module     quizaccess_quizproctoring/setup_checks
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['jquery', 'quizaccess_quizproctoring/eye_tracking'], function($, EyeTracking) {
    const CHECK_INTERVAL_MS = 120;
    const FACE_MIN_HEIGHT = 0.12;
    // Saved identity photo is a 320×240 center crop. Landmarks are judged in that crop.
    const PREVIEW_RATIO = 320 / 240;
    const FACE_OVAL = [10, 338, 297, 332, 284, 251, 389, 356, 454, 323, 361, 288,
        397, 365, 379, 378, 400, 377, 152, 148, 176, 149, 150, 136, 172, 58, 132,
        93, 234, 127, 162, 21, 54, 103, 67, 109];
    // Both eyes (corners and lids), forehead, chin, cheeks, mouth corners.
    const FACE_FEATURES = [10, 33, 61, 133, 145, 152, 158, 159, 234, 263, 291, 362, 374, 385, 386, 454];
    const HAND_NEAR_FACE = [3, 4, 6, 7, 8, 10, 11, 12, 14, 15, 16, 18, 19, 20];
    const EYE_EAR_MIN = 0.17;
    const EYE_EAR_RATIO_MIN = 0.62;
    // A blink is ~100–400ms. Closed lids only fail Face Detection after this hold.
    const EYE_CLOSED_HOLD_MS = 2000;
    const EYE_WIDTH_RATIO_MIN = 0.70;
    const EYE_FACE_RATIO_MIN = 0.28;
    const EYE_RANGE_HI_MIN = 40;
    const EYE_RANGE_RATIO_MIN = 0.40;
    const VIS_MIN = 0.5;
    const FACE_GOOD_FRAMES = 2;
    const LIGHT_MIN = 55;
    const LIGHT_MAX = 230;
    // Above quiet room floor, reachable with a normal speaking voice (not a shout).
    const MIC_RMS_MIN = 0.01;
    // A short burst of speech is enough; ambient spikes alone still fail.
    const MIC_GOOD_FRAMES = 3;

    let rafId = null;
    let lastProcessAt = 0;
    // True while a student-clicked picture is being stored. Blocks a second click.
    let captureRequested = false;
    // Checks stay as they were at the click. Later movement must not clear them.
    let checksFrozen = false;
    let stopped = true;
    let videoEl = null;
    let stream = null;
    let audioCtx = null;
    let analyser = null;
    let micData = null;
    let workCanvas = null;
    let workCtx = null;
    let micLatched = false;
    let micGoodStreak = 0;
    let landmarkerReady = false;
    let landmarkerFailed = false;
    let micAcquirePromise = null;
    let micRetryAfter = 0;
    let lastFaceCount = 0;
    let lastFaceBox = null;
    let faceGoodStreak = 0;
    let eyesClosedSince = null;
    // Mic is mandatory only when live proctoring or audio recording is on.
    let requireMic = false;
    // Face check: both eyes and the full face must be in the preview.
    let requireFace = true;

    const CHECK_IDS = ['camera', 'mic', 'face', 'lighting'];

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
     * Take picture stays disabled until the visible checks are green.
     *
     * @return {void}
     */
    function syncTakePictureButton() {
        var button = document.getElementById('takepicture');
        var wrap = document.getElementById('fitem_id_user_takepicture');
        if (wrap) {
            wrap.style.display = '';
        }
        if (!button) {
            return;
        }
        button.style.display = '';
        if (captureRequested) {
            button.disabled = true;
            return;
        }
        var faceGateOk = !requireFace || lastFaceCount === 1;
        button.disabled = !(allChecksOk() && faceGateOk);
    }

    /**
     * @return {void}
     */
    function clearCaptureResult() {
        captureRequested = false;
        checksFrozen = false;
        syncTakePictureButton();
    }

    /**
     * @param {string} id
     * @param {boolean} ok
     * @param {string} [detail]
     */
    function setCheckState(id, ok, detail) {
        if (checksFrozen) {
            return;
        }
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
                return t && t.readyState === 'live' && t.enabled !== false && !t.muted;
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
            micRetryAfter = 0;
            setupMicAnalyser(mediaStream);
            return Promise.resolve(mediaStream);
        }
        // The student turned this microphone off. Asking again stops the camera
        // on several browsers and the preview then says the camera is required.
        if (mediaStream && mediaStream.getAudioTracks && mediaStream.getAudioTracks().some(function(t) {
            return t && t.readyState === 'live' && t.muted;
        })) {
            return Promise.resolve(mediaStream);
        }
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            return Promise.resolve(mediaStream);
        }
        if (micAcquirePromise || Date.now() < micRetryAfter) {
            return micAcquirePromise || Promise.resolve(mediaStream);
        }
        micAcquirePromise = navigator.mediaDevices.getUserMedia({audio: true, video: false})
            .then(function(audioStream) {
                micRetryAfter = 0;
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
            .catch(function(err) {
                var name = err && err.name ? err.name : '';
                micRetryAfter = Date.now() + (name === 'NotAllowedError' || name === 'PermissionDeniedError' ? 15000 : 5000);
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
     * Face height against the 320×240 preview, not the full sensor.
     * A phone portrait frame is much taller than that crop, so a clear face
     * in the preview can be under 12% of the raw frame.
     *
     * @param {{x:number,y:number,w:number,h:number}|null} box
     * @return {boolean}
     */
    function faceTallEnough(box) {
        if (!box || !videoEl) {
            return false;
        }
        var crop = previewCrop(videoEl.videoWidth, videoEl.videoHeight);
        if (!crop || !(crop.sh > 0) || !(crop.vh > 0)) {
            return box.h >= FACE_MIN_HEIGHT;
        }
        return (box.h / (crop.sh / crop.vh)) >= FACE_MIN_HEIGHT;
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
     * @param {number} vw
     * @param {number} vh
     * @return {{vw:number,vh:number,sx:number,sy:number,sw:number,sh:number}|null}
     */
    function previewCrop(vw, vh) {
        if (!vw || !vh) {
            return null;
        }
        var sw;
        var sh;
        var sx;
        var sy;
        if ((vw / vh) > PREVIEW_RATIO) {
            sh = vh;
            sw = vh * PREVIEW_RATIO;
            sx = (vw - sw) / 2;
            sy = 0;
        } else {
            sw = vw;
            sh = vw / PREVIEW_RATIO;
            sx = 0;
            sy = (vh - sh) / 2;
        }
        if (!(sw > 1) || !(sh > 1)) {
            return null;
        }
        return {vw: vw, vh: vh, sx: sx, sy: sy, sw: sw, sh: sh};
    }

    /**
     * @param {Array} landmarks
     * @param {{vw:number,vh:number,sx:number,sy:number,sw:number,sh:number}} crop
     * @return {Array}
     */
    function mapLandmarks(landmarks, crop) {
        var out = new Array(landmarks.length);
        for (var i = 0; i < landmarks.length; i++) {
            var p = landmarks[i];
            if (!p) {
                out[i] = null;
                continue;
            }
            out[i] = {
                x: (p.x * crop.vw - crop.sx) / crop.sw,
                y: (p.y * crop.vh - crop.sy) / crop.sh,
                z: p.z || 0,
                visibility: p.visibility
            };
        }
        return out;
    }

    /**
     * @param {Array} hands
     * @param {{vw:number,vh:number,sx:number,sy:number,sw:number,sh:number}} crop
     * @return {Array}
     */
    function mapHands(hands, crop) {
        var out = [];
        if (!hands) {
            return out;
        }
        for (var h = 0; h < hands.length; h++) {
            if (hands[h] && hands[h].length) {
                out.push(mapLandmarks(hands[h], crop));
            }
        }
        return out;
    }

    /**
     * @param {{x:number,y:number}} a
     * @param {{x:number,y:number}} b
     * @return {number}
     */
    function pointDist(a, b) {
        var dx = a.x - b.x;
        var dy = a.y - b.y;
        return Math.sqrt((dx * dx) + (dy * dy));
    }

    /**
     * @param {{x:number,y:number}} a
     * @param {{x:number,y:number}} b
     * @param {number} vw
     * @param {number} vh
     * @return {number}
     */
    function pointDistPx(a, b, vw, vh) {
        var dx = (a.x - b.x) * vw;
        var dy = (a.y - b.y) * vh;
        return Math.sqrt((dx * dx) + (dy * dy));
    }

    /**
     * @param {{x:number,y:number}} a
     * @param {{x:number,y:number}} b
     * @return {{x:number,y:number}}
     */
    function midpoint(a, b) {
        return {x: (a.x + b.x) / 2, y: (a.y + b.y) / 2};
    }

    /**
     * @param {Array} landmarks
     * @param {number[]} indexes
     * @param {number} margin
     * @return {boolean}
     */
    function pointsInFrame(landmarks, indexes, margin) {
        for (var i = 0; i < indexes.length; i++) {
            var p = landmarks[indexes[i]];
            if (!p || p.x < margin || p.y < margin || p.x > (1 - margin) || p.y > (1 - margin)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param {Array} lm
     * @param {number} vw
     * @param {number} vh
     * @param {number} outer
     * @param {number} inner
     * @param {number} up1
     * @param {number} low1
     * @param {number} up2
     * @param {number} low2
     * @return {number}
     */
    function eyeAspect(lm, vw, vh, outer, inner, up1, low1, up2, low2) {
        var width = pointDistPx(lm[outer], lm[inner], vw, vh);
        if (width < 1) {
            return 0;
        }
        var open = pointDistPx(lm[up1], lm[low1], vw, vh) + pointDistPx(lm[up2], lm[low2], vw, vh);
        return open / (2 * width);
    }

    /**
     * @param {Array} lm
     * @param {number} irisIndex
     * @param {number} outer
     * @param {number} inner
     * @return {boolean}
     */
    function irisInEye(lm, irisIndex, outer, inner) {
        var iris = lm[irisIndex];
        var a = lm[outer];
        var b = lm[inner];
        if (!iris || !a || !b) {
            return false;
        }
        var eye = pointDist(a, b);
        if (!(eye > 0.005)) {
            return false;
        }
        return pointDist(iris, midpoint(a, b)) <= (eye * 0.7);
    }

    /**
     * @param {Array} lm
     * @param {number[]} indexes
     * @return {number}
     */
    function meanVisibility(lm, indexes) {
        var sum = 0;
        var n = 0;
        for (var i = 0; i < indexes.length; i++) {
            var p = lm[indexes[i]];
            if (p && typeof p.visibility === 'number') {
                sum += p.visibility;
                n++;
            }
        }
        return n ? (sum / n) : 0;
    }

    /**
     * MediaPipe often leaves visibility at 0. Use it only when the model filled it in.
     *
     * @param {Array} lm
     * @return {boolean} true when an eye is marked occluded
     */
    function visibilityBlocks(lm) {
        var watched = [33, 133, 145, 159, 263, 362, 374, 386];
        var max = 0;
        var i;
        for (i = 0; i < watched.length; i++) {
            var p = lm[watched[i]];
            if (p && typeof p.visibility === 'number' && p.visibility > max) {
                max = p.visibility;
            }
        }
        if (max < 0.35) {
            return false;
        }
        var left = meanVisibility(lm, [33, 133, 145, 153, 158, 159]);
        var right = meanVisibility(lm, [263, 362, 374, 380, 385, 386]);
        return left < VIS_MIN || right < VIS_MIN;
    }

    /**
     * Lids shut on one or both eyes (a blink, a wink, or eyes held closed).
     *
     * @param {Array} lm raw video landmarks
     * @param {number} vw
     * @param {number} vh
     * @return {boolean}
     */
    function eyesLookClosed(lm, vw, vh) {
        if (!lm || !lm[33] || !lm[263]) {
            return false;
        }
        var leftEar = eyeAspect(lm, vw, vh, 33, 133, 159, 145, 158, 153);
        var rightEar = eyeAspect(lm, vw, vh, 263, 362, 386, 374, 385, 380);
        if (leftEar < EYE_EAR_MIN || rightEar < EYE_EAR_MIN) {
            return true;
        }
        var earHi = Math.max(leftEar, rightEar);
        return Math.min(leftEar, rightEar) < (earHi * EYE_EAR_RATIO_MIN);
    }

    /**
     * Face turned so one eye shrinks, or an eye cropped out of the picture.
     * Closed lids are handled separately so a blink is not treated as hidden.
     *
     * @param {Array} lm raw video landmarks
     * @param {number} vw
     * @param {number} vh
     * @return {boolean}
     */
    function eyesHidden(lm, vw, vh) {
        var leftW = pointDistPx(lm[33], lm[133], vw, vh);
        var rightW = pointDistPx(lm[263], lm[362], vw, vh);
        var widthHi = Math.max(leftW, rightW);
        if (widthHi < 4 || Math.min(leftW, rightW) < (widthHi * EYE_WIDTH_RATIO_MIN)) {
            return true;
        }
        var leftC = midpoint(lm[33], lm[133]);
        var rightC = midpoint(lm[263], lm[362]);
        var eyeDist = pointDist(leftC, rightC);
        var faceW = pointDist(lm[234], lm[454]);
        if (!(faceW > 0.02) || (eyeDist / faceW) < EYE_FACE_RATIO_MIN) {
            return true;
        }
        var leftZ = ((lm[33].z || 0) + (lm[133].z || 0)) / 2;
        var rightZ = ((lm[263].z || 0) + (lm[362].z || 0)) / 2;
        return eyeDist > 0.01 && Math.abs(leftZ - rightZ) > (eyeDist * 0.75);
    }

    /**
     * Fingertip or finger joint on an eye.
     *
     * @param {Array} hands crop-space hand landmarks
     * @param {Array} landmarks crop-space face landmarks
     * @return {boolean}
     */
    function handsHideEyes(hands, landmarks) {
        if (!landmarks || !landmarks[33] || !landmarks[133] || !landmarks[263] || !landmarks[362]) {
            return true;
        }
        var left = midpoint(landmarks[33], landmarks[133]);
        var right = midpoint(landmarks[263], landmarks[362]);
        var eyeDist = pointDist(left, right);
        if (!(eyeDist > 0.01)) {
            return true;
        }
        if (!hands || !hands.length) {
            return false;
        }
        var eyeR2 = Math.pow(eyeDist * 0.42, 2);
        for (var h = 0; h < hands.length; h++) {
            var lm = hands[h];
            if (!lm) {
                continue;
            }
            for (var i = 0; i < HAND_NEAR_FACE.length; i++) {
                var p = lm[HAND_NEAR_FACE[i]];
                if (!p) {
                    continue;
                }
                var dlx = p.x - left.x;
                var dly = p.y - left.y;
                var drx = p.x - right.x;
                var dry = p.y - right.y;
                if (((dlx * dlx) + (dly * dly)) <= eyeR2 || ((drx * drx) + (dry * dry)) <= eyeR2) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Reject a face that is cropped, turned, or missing an eye.
     * null means this frame may be accepted.
     *
     * @param {Array} landmarks raw MediaPipe face landmarks
     * @param {Array} hands raw MediaPipe hand landmark arrays
     * @param {number} vw
     * @param {number} vh
     * @return {string|null}
     */
    function faceVisibilityIssue(landmarks, hands, vw, vh) {
        if (!landmarks || landmarks.length < 468 || !vw || !vh) {
            return 'partial';
        }
        var crop = previewCrop(vw, vh);
        if (!crop) {
            return 'partial';
        }
        var mapped = mapLandmarks(landmarks, crop);
        if (!pointsInFrame(mapped, FACE_OVAL, -0.008) || !pointsInFrame(mapped, FACE_FEATURES, 0.015)) {
            return 'partial';
        }
        var closed = eyesLookClosed(landmarks, vw, vh);
        if (mapped.length > 473) {
            if (!pointsInFrame(mapped, [468, 473], 0.02)) {
                return 'partial';
            }
            // Closed lids hide the iris. Skip that test for a blink.
            if (!closed &&
                    (!irisInEye(mapped, 468, 33, 133) || !irisInEye(mapped, 473, 263, 362))) {
                return 'partial';
            }
        }
        if (eyesHidden(landmarks, vw, vh)) {
            return 'partial';
        }
        if (!closed && visibilityBlocks(landmarks)) {
            return 'partial';
        }
        if (handsHideEyes(mapHands(hands, crop), mapped)) {
            return 'hands';
        }
        return null;
    }

    /**
     * @param {CanvasRenderingContext2D} ctx
     * @param {number} width
     * @param {number} height
     * @param {{x:number,y:number,w:number,h:number}} rect
     * @return {{range:number,r:number,g:number,b:number}|null}
     */
    function patchStats(ctx, width, height, rect) {
        var x = Math.floor(rect.x);
        var y = Math.floor(rect.y);
        var w = Math.floor(rect.w);
        var h = Math.floor(rect.h);
        if (x < 0) {
            w += x;
            x = 0;
        }
        if (y < 0) {
            h += y;
            y = 0;
        }
        if ((x + w) > width) {
            w = width - x;
        }
        if ((y + h) > height) {
            h = height - y;
        }
        if (w < 2 || h < 2) {
            return null;
        }
        var data;
        try {
            data = ctx.getImageData(x, y, w, h).data;
        } catch (e) {
            return null;
        }
        var min = 255;
        var max = 0;
        var sr = 0;
        var sg = 0;
        var sb = 0;
        var n = 0;
        for (var i = 0; i < data.length; i += 4) {
            var luma = (0.299 * data[i]) + (0.587 * data[i + 1]) + (0.114 * data[i + 2]);
            if (luma < min) {
                min = luma;
            }
            if (luma > max) {
                max = luma;
            }
            sr += data[i];
            sg += data[i + 1];
            sb += data[i + 2];
            n++;
        }
        if (!n) {
            return null;
        }
        return {range: max - min, r: sr / n, g: sg / n, b: sb / n};
    }

    /**
     * @param {Array} lm
     * @param {number} outer
     * @param {number} inner
     * @param {number} width
     * @param {number} height
     * @return {{x:number,y:number,w:number,h:number,px:number}|null}
     */
    function eyeSampleBox(lm, outer, inner, width, height) {
        var ax = lm[outer].x * width;
        var ay = lm[outer].y * height;
        var bx = lm[inner].x * width;
        var by = lm[inner].y * height;
        var px = Math.sqrt(((ax - bx) * (ax - bx)) + ((ay - by) * (ay - by)));
        if (px < 4) {
            return null;
        }
        return {
            x: ((ax + bx) / 2) - (px * 0.48),
            y: ((ay + by) / 2) - (px * 0.26),
            w: px * 0.96,
            h: px * 0.52,
            px: px
        };
    }

    /**
     * @param {CanvasRenderingContext2D} ctx
     * @param {number} width
     * @param {number} height
     * @param {{x:number,y:number,w:number,h:number}|null} box
     * @return {{range:number,r:number,g:number,b:number}|null}
     */
    function boxStats(ctx, width, height, box) {
        return box ? patchStats(ctx, width, height, box) : null;
    }

    /**
     * One eye much flatter than the other: something is sitting over it.
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {Array} lm raw landmarks
     * @param {number} width
     * @param {number} height
     * @return {string|null}
     */
    function eyeOcclusion(ctx, lm, width, height) {
        if (!ctx || !lm || lm.length < 468 || !width || !height || !lm[33] || !lm[263]) {
            return null;
        }
        var leftStats = boxStats(ctx, width, height, eyeSampleBox(lm, 33, 133, width, height));
        var rightStats = boxStats(ctx, width, height, eyeSampleBox(lm, 263, 362, width, height));
        if (!leftStats || !rightStats) {
            return (!leftStats && !rightStats) ? null : 'partial';
        }
        var lo = Math.min(leftStats.range, rightStats.range);
        var hi = Math.max(leftStats.range, rightStats.range);
        if (hi >= EYE_RANGE_HI_MIN && lo < (hi * EYE_RANGE_RATIO_MIN)) {
            return 'partial';
        }
        return null;
    }

    /**
     * @param {string} issue
     * @return {string}
     */
    function faceDetailString(issue) {
        if (issue === 'hands') {
            return M.util.get_string('setupcheckfacecovered', 'quizaccess_quizproctoring');
        }
        if (issue === 'multi') {
            return M.util.get_string('setupcheckfacemulti', 'quizaccess_quizproctoring');
        }
        if (issue === 'modelfail') {
            return M.util.get_string('setupcheckmodelfail', 'quizaccess_quizproctoring');
        }
        if (issue === 'loading') {
            return M.util.get_string('setupcheckfacedetail', 'quizaccess_quizproctoring');
        }
        if (issue === 'partial') {
            return M.util.get_string('setupcheckfacepartial', 'quizaccess_quizproctoring');
        }
        return M.util.get_string('setupcheckfacebad', 'quizaccess_quizproctoring');
    }

    /**
     * Immediate face issues for this frame. Closed lids are reported separately.
     *
     * @param {number} now
     * @param {{canvas: HTMLCanvasElement, ctx: CanvasRenderingContext2D}|null} surface
     * @return {{issue: string|null, closed: boolean}}
     */
    function inspectFaceFrame(now, surface) {
        var result = EyeTracking.detectForVideo(videoEl, now);
        var faceCount = result && result.faceLandmarks ? result.faceLandmarks.length : 0;
        lastFaceCount = faceCount;
        var landmarks = faceCount > 0 ? result.faceLandmarks[0] : null;
        lastFaceBox = faceBoxFromLandmarks(landmarks);
        if (faceCount > 1) {
            return {issue: 'multi', closed: false};
        }
        if (faceCount !== 1 || !lastFaceBox || !faceTallEnough(lastFaceBox)) {
            return {issue: 'missing', closed: false};
        }
        var closed = eyesLookClosed(landmarks, videoEl.videoWidth, videoEl.videoHeight);
        var handResult = EyeTracking.detectHandsForVideo(videoEl, now);
        var hands = handResult && handResult.landmarks ? handResult.landmarks : null;
        var issue = faceVisibilityIssue(landmarks, hands, videoEl.videoWidth, videoEl.videoHeight);
        if (!issue && handsCoverFace(hands, lastFaceBox)) {
            issue = 'hands';
        }
        // Closed lids look like occlusion. Skip that test during a blink.
        if (!issue && !closed && surface) {
            issue = eyeOcclusion(surface.ctx, landmarks, surface.canvas.width, surface.canvas.height);
        }
        return {issue: issue, closed: closed};
    }

    /**
     * A blink is ignored. Eyes held shut longer than EYE_CLOSED_HOLD_MS fail.
     *
     * @param {number} now
     * @param {boolean} closed
     * @return {boolean} true when closed lids have been held too long
     */
    function closedEyesHeldTooLong(now, closed) {
        if (!closed) {
            eyesClosedSince = null;
            return false;
        }
        if (eyesClosedSince === null) {
            eyesClosedSince = now;
        }
        return (now - eyesClosedSince) >= EYE_CLOSED_HOLD_MS;
    }

    /**
     * @param {number} now
     * @param {{canvas: HTMLCanvasElement, ctx: CanvasRenderingContext2D}|null} surface
     * @return {boolean}
     */
    function updateFaceCheck(now, surface) {
        lastFaceBox = null;
        if (!requireFace) {
            lastFaceCount = 1;
            return true;
        }
        if (landmarkerFailed) {
            lastFaceCount = 0;
            faceGoodStreak = 0;
            eyesClosedSince = null;
            setCheckState('face', false, faceDetailString('modelfail'));
            return false;
        }
        if (!landmarkerReady) {
            lastFaceCount = 0;
            faceGoodStreak = 0;
            eyesClosedSince = null;
            setCheckState('face', false, faceDetailString('loading'));
            return false;
        }
        var seen = inspectFaceFrame(now, surface);
        if (seen.issue) {
            eyesClosedSince = null;
            faceGoodStreak = 0;
            setCheckState('face', false, faceDetailString(seen.issue));
            return false;
        }
        if (closedEyesHeldTooLong(now, seen.closed)) {
            faceGoodStreak = 0;
            setCheckState('face', false, faceDetailString('partial'));
            return false;
        }
        faceGoodStreak++;
        if (faceGoodStreak < FACE_GOOD_FRAMES) {
            return false;
        }
        setCheckState('face', true, M.util.get_string('setupcheckfaceok', 'quizaccess_quizproctoring'));
        return true;
    }

    /**
     * Average brightness, 0 (black) to 255 (white).
     *
     * @param {ImageData} imageData
     * @return {number}
     */
    function meanLuma(imageData) {
        var data = imageData.data;
        var sum = 0;
        var count = 0;
        for (var i = 0; i < data.length; i += 4) {
            sum += 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];
            count++;
        }
        return count ? (sum / count) : 0;
    }

    /**
     * Microphone row: a live audio track that has heard the student once.
     *
     * @param {MediaStream|null} liveStream
     * @return {void}
     */
    function updateMicCheck(liveStream) {
        if (streamHasLiveAudio(liveStream) && !analyser) {
            setupMicAnalyser(liveStream);
        }
        var micRms = readMicRms();
        updateMicMeter(micRms);
        var hasMicTrack = streamHasLiveAudio(liveStream);
        if (!hasMicTrack) {
            micLatched = false;
            micGoodStreak = 0;
            setCheckState('mic', false, M.util.get_string('setupcheckmicmissing', 'quizaccess_quizproctoring'));
            ensureMicrophone(liveStream);
            return;
        }
        // Permission alone is not enough: the student must produce audible sound.
        if (!micLatched) {
            if (micRms >= MIC_RMS_MIN) {
                micGoodStreak++;
                if (micGoodStreak >= MIC_GOOD_FRAMES) {
                    micLatched = true;
                }
            } else {
                micGoodStreak = 0;
            }
        }
        setCheckState(
            'mic',
            micLatched,
            micLatched ?
                M.util.get_string('setupcheckmicok', 'quizaccess_quizproctoring') :
                M.util.get_string('setupcheckmicspeak', 'quizaccess_quizproctoring')
        );
    }

    /**
     * Lighting row: average brightness of the face (or the whole frame).
     *
     * @param {{canvas: HTMLCanvasElement, ctx: CanvasRenderingContext2D}} surface
     * @param {{x:number,y:number,w:number,h:number}|null} box normalized face box
     * @return {void}
     */
    function updateLightingCheck(surface, box) {
        var width = surface.canvas.width;
        var height = surface.canvas.height;
        var rect = {x: 0, y: 0, w: width, h: height};
        if (box) {
            rect.x = Math.max(0, Math.floor(box.x * width));
            rect.y = Math.max(0, Math.floor(box.y * height));
            rect.w = Math.min(width - rect.x, Math.max(8, Math.floor(box.w * width)));
            rect.h = Math.min(height - rect.y, Math.max(8, Math.floor(box.h * height)));
        }
        var sample = surface.ctx.getImageData(rect.x, rect.y, Math.max(1, rect.w), Math.max(1, rect.h));
        var mean = meanLuma(sample);
        var lightOk = mean >= LIGHT_MIN && mean <= LIGHT_MAX;
        setCheckState(
            'lighting',
            lightOk,
            lightOk ?
                M.util.get_string('setupchecklightok', 'quizaccess_quizproctoring') :
                M.util.get_string('setupchecklightbad', 'quizaccess_quizproctoring')
        );
    }

    /**
     * Camera row: a live video track that is delivering frames.
     *
     * @return {void}
     */
    function updateCameraCheck() {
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
    }

    /**
     * @param {number} now
     */
    function processFrame(now) {
        if (stopped || checksFrozen || !videoEl || videoEl.readyState < 2) {
            return;
        }
        var surface = ensureWorkCanvas(videoEl);
        if (!surface) {
            return;
        }
        if (requireMic) {
            updateMicCheck(activeStream());
        }
        surface.ctx.drawImage(videoEl, 0, 0, surface.canvas.width, surface.canvas.height);
        var box = null;
        if (requireFace) {
            updateFaceCheck(now, surface);
            box = lastFaceBox;
        } else {
            lastFaceCount = 1;
        }
        updateLightingCheck(surface, box);
        updateCameraCheck();
        // The student takes the picture. Nothing is captured from this loop.
        syncTakePictureButton();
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
        $('#fitem_id_user_retake, #retake').hide();
        $('#fitem_id_user_takepicture, #takepicture').show();
        $('#takepicture').prop('disabled', true);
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
        activeCheckIds().forEach(function(id) {
            setCheckState(id, false, '');
        });
        syncTakePictureButton();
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
         */
        start: function(options) {
            this.stop();
            videoEl = options && options.video;
            stream = options && options.stream;
            requireMic = !!(options && options.requireMic);
            requireFace = !(options && options.requireFace === false);
            if (!videoEl) {
                return;
            }
            stopped = false;
            captureRequested = false;
            checksFrozen = false;
            micLatched = false;
            micGoodStreak = 0;
            landmarkerReady = !requireFace;
            landmarkerFailed = false;
            lastFaceCount = requireFace ? 0 : 1;
            lastFaceBox = null;
            faceGoodStreak = 0;
            eyesClosedSince = null;
            lastProcessAt = 0;
            prepareUi();
            if (requireMic) {
                ensureMicrophone(stream);
            } else {
                teardownMicAnalyser();
            }
            rafId = window.requestAnimationFrame(tick);
            // MediaPipe face model only for monitor / verify later.
            // The hand model is only the covered-face test. Waiting for it
            // left Face Detection on the loading line while a clear face
            // was already in the camera, especially on a phone.
            if (!requireFace) {
                return;
            }
            EyeTracking.ensureHandLandmarker();
            EyeTracking.ensureLandmarker().then(function(instance) {
                if (stopped) {
                    return null;
                }
                if (instance) {
                    landmarkerReady = true;
                    landmarkerFailed = false;
                } else {
                    landmarkerFailed = true;
                    setCheckState('face', false,
                        M.util.get_string('setupcheckmodelfail', 'quizaccess_quizproctoring'));
                }
                return instance;
            }).catch(function() {
                landmarkerFailed = true;
                setCheckState('face', false,
                    M.util.get_string('setupcheckmodelfail', 'quizaccess_quizproctoring'));
                return null;
            });
        },

        /**
         * Student clicked Take picture. Ignore further clicks until this finishes.
         *
         * @return {void}
         */
        beginCapture: function() {
            // The click already required every check to be green. Hold that
            // result: a move while the picture uploads must not clear a tick.
            checksFrozen = true;
            captureRequested = true;
            syncTakePictureButton();
        },

        /**
         * True when the visible checks are green and a click may store a picture.
         *
         * Does not run another face pass. The button is only enabled while the
         * checks are green, and a fresh pass at click time was clearing Face
         * Detection when the student moved as they pressed it.
         *
         * @return {boolean}
         */
        readyToCapture: function() {
            if (captureRequested || checksFrozen) {
                return false;
            }
            return allChecksOk() && (!requireFace || lastFaceCount === 1);
        },

        /**
         * Allow another click after a failed store or a retake.
         *
         * @return {void}
         */
        clearCaptureResult: clearCaptureResult,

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
            captureRequested = false;
            // Leave the freeze in place. Retake and the next start clear it.
            // Clearing it here let a late face result uncheck a good picture.
            landmarkerReady = false;
            landmarkerFailed = false;
            micAcquirePromise = null;
            micRetryAfter = 0;
            lastFaceBox = null;
            faceGoodStreak = 0;
            eyesClosedSince = null;
            requireMic = false;
            requireFace = true;
        },
    };
});
