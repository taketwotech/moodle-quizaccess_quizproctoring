define([], function() {
    return {
        init: function() {
            var share = document.getElementById('id_enablescreenshare');
            var only = document.getElementById('id_screenshareonly');
            if (!share || !only) {
                return;
            }
            var face = document.getElementById('id_warn_on_facetrack');
            var clearFaceCount = function() {
                if (!face || !face.checked) {
                    return;
                }
                face.checked = false;
                face.dispatchEvent(new Event('change', {bubbles: true}));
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
                }
            });
            if (only.value === '1') {
                clearFaceCount();
            }
        }
    };
});