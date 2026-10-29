define(['jquery', 'quizaccess_quizproctoring/service'], function($, Service) {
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
     * @param {object} config
     * @param {object} data
     * @param {function} callback
     */
    var fetchPage = function(config, data, callback) {
        var order = data.order && data.order[0] ? data.order[0] : {column: 0, dir: 'desc'};
        Service.call('get_review_attempts', {
            userid: config.userid,
            quizid: config.quizid,
            cmid: config.cmid,
            draw: data.draw,
            start: data.start,
            length: data.length,
            search: data.search && data.search.value ? data.search.value : '',
            ordercolumn: order.column,
            orderdir: order.dir,
            enableteacherproctor: config.enableteacherproctor,
            enableeyecheckreal: config.enableeyecheckreal,
            enableaudio: config.enableaudio,
        }).then(function(response) {
            var rows = [];
            try {
                rows = JSON.parse(response.data || '[]');
            } catch (e) {
                rows = [];
            }
            callback({
                draw: response.draw,
                recordsTotal: response.recordsTotal,
                recordsFiltered: response.recordsFiltered,
                data: rows,
            });
            return null;
        }).catch(function() {
            callback({
                draw: data.draw,
                recordsTotal: 0,
                recordsFiltered: 0,
                data: [],
            });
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
            ajax: function(data, callback) {
                fetchPage(config, data, callback);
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
