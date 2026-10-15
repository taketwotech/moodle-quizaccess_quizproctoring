define(['jquery'], function($) {
    /**
     * Load a script onto Moodle's jQuery without letting it register as an AMD module.
     *
     * @param {string} url Script URL
     * @param {function} onload Called after the script runs
     */
    var loadScript = function(url, onload) {
        fetch(url).then(function(response) {
            return response.text();
        }).then(function(src) {
            var loader = new Function('jQuery', 'define', 'exports', 'module', src);
            loader($, undefined, undefined, undefined);
            onload();
            return null;
        }).catch(function() {
            return null;
        });
    };

    /**
     * @param {object} config Report settings from PHP
     */
    var start = function(config) {
        if ($.fn.dataTable && $.fn.dataTable.isDataTable('#attemptsreporttable')) {
            window.attemptsReportTable = $('#attemptsreporttable').DataTable();
            return;
        }
        window.attemptsReportTable = $('#attemptsreporttable').DataTable({
            serverSide: true,
            processing: true,
            ajax: {
                url: config.ajaxUrl,
                type: 'POST',
                data: {
                    sesskey: M.cfg.sesskey,
                    userid: config.userid,
                    quizid: config.quizid,
                    cmid: config.cmid,
                    enableteacherproctor: config.enableteacherproctor,
                    enableeyecheckreal: config.enableeyecheckreal,
                    enableaudio: config.enableaudio,
                }
            },
            pageLength: config.pageLength,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            columns: config.columns.map(function(orderable) {
                return {orderable: orderable};
            }),
            order: [[0, 'desc']],
            language: config.language,
        });
    };

    return {
        /**
         * @param {object} config Report settings from PHP
         */
        init: function(config) {
            window.jQuery = $;
            loadScript(config.lightboxUrl, function() {
                if (typeof lightbox === 'undefined' || !lightbox.init) {
                    return;
                }
                var originalInit = lightbox.init.bind(lightbox);
                var started = false;
                lightbox.init = function() {
                    if (started) {
                        return;
                    }
                    started = true;
                    originalInit();
                };
                lightbox.init();
            });
            if ($.fn.DataTable) {
                start(config);
            } else {
                loadScript('https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js', function() {
                    start(config);
                });
            }
        }
    };
});
