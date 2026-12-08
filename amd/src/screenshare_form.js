define([], function() {
    return {
        /**
         * @param {number} sebEnabled 1 when the stored quiz already requires SEB
         */
        init: function(sebEnabled) {
            var share = document.getElementById('id_enablescreenshare');
            var only = document.getElementById('id_screenshareonly');
            if (!share || !only) {
                return;
            }
            var seb = document.getElementById('id_seb_requiresafeexambrowser');
            var face = document.getElementById('id_warn_on_facetrack');
            var live = document.getElementById('id_enableteacherproctor');
            var clearFaceCount = function() {
                if (!face || !face.checked) {
                    return;
                }
                face.checked = false;
                face.dispatchEvent(new Event('change', {bubbles: true}));
            };
            var clearLiveProctor = function() {
                if (!live || live.value === '0') {
                    return;
                }
                live.value = '0';
                live.dispatchEvent(new Event('change', {bubbles: true}));
            };
            var sebBlocksShare = function() {
                if (seb) {
                    return String(seb.value) !== '0';
                }
                return Boolean(Number(sebEnabled));
            };
            var applySebBlock = function() {
                if (!sebBlocksShare()) {
                    return;
                }
                if (share.value !== '0') {
                    share.value = '0';
                    share.dispatchEvent(new Event('change', {bubbles: true}));
                }
            };
            share.addEventListener('change', function() {
                if (share.value === '0' && only.value !== '0') {
                    only.value = '0';
                    only.dispatchEvent(new Event('change', {bubbles: true}));
                }
            });
            only.addEventListener('change', function() {
                if (only.value === '1') {
                    clearFaceCount();
                    clearLiveProctor();
                }
            });
            if (only.value === '1') {
                clearFaceCount();
                clearLiveProctor();
            }
            if (seb) {
                seb.addEventListener('change', applySebBlock);
            }
            applySebBlock();
        }
    };
});