define(['jquery', 'quizaccess_quizproctoring/report', 'quizaccess_quizproctoring/service'], function($, Report, Service) {
    var table = null;

    /**
     * Load DataTables onto Moodle's jQuery when it is not already there.
     *
     * @param {function} done Called once the plugin is attached
     */
    var ensureDataTable = function(done) {
        if ($.fn.DataTable) {
            done();
            return;
        }
        fetch('https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js')
            .then(function(response) {
                return response.text();
            })
            .then(function(src) {
                var loader = new Function('jQuery', 'define', 'exports', 'module', src);
                loader($, undefined, undefined, undefined);
                done();
                return null;
            })
            .catch(function() {
                return null;
            });
    };

    /**
     * Map DataTables request → Moodle external API → DataTables callback.
     *
     * @param {object} config
     * @param {object} data
     * @param {function} callback
     */
    var fetchPage = function(config, data, callback) {
        var order = data.order && data.order[0] ? data.order[0] : {column: 0, dir: 'asc'};
        Service.call('get_proctoring_report', {
            cmid: config.cmid,
            quizid: config.quizid,
            courseid: config.courseid,
            draw: data.draw,
            start: data.start,
            length: data.length,
            search: data.search && data.search.value ? data.search.value : '',
            ordercolumn: order.column,
            orderdir: order.dir,
            proctoringimageshow: config.proctoringimageshow,
            enableaudio: config.enableaudio,
            enablescreenshare: config.enablescreenshare ? 1 : 0,
            groupid: $('#groupid').length ? Number($('#groupid').val()) : 0,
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
        if ($.fn.dataTable && $.fn.dataTable.isDataTable('#proctoringreporttable')) {
            table = $('#proctoringreporttable').DataTable();
            return;
        }
        var columns = [
            {data: 'fullname', orderable: true},
            {data: 'username', orderable: true},
            {data: 'email', orderable: true},
            {data: 'lastattempt', orderable: true},
            {data: 'totalimages', orderable: true},
        ];
        if (config.enablescreenshare) {
            columns.push({data: 'totalscreens', orderable: true});
        }
        columns.push({data: 'warnings', orderable: true});
        if (config.proctoringimageshow) {
            columns.push({data: 'review', orderable: false});
        }
        columns.push({data: 'actions', orderable: false});
        if (config.enableaudio) {
            columns.push({data: 'actionas', orderable: false});
        }
        table = $('#proctoringreporttable').DataTable({
            serverSide: true,
            processing: true,
            pageLength: config.pageLength,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            ajax: function(data, callback) {
                fetchPage(config, data, callback);
            },
            columns: columns,
            order: [[0, 'asc']],
            responsive: true,
            language: config.language,
        });
        $('#groupid').on('change', function() {
            table.ajax.reload();
        });
    };

    /**
     * @return {number|string}
     */
    var selectedGroup = function() {
        return $('#groupid').length ? $('#groupid').val() : 0;
    };

    /**
     * @param {jQuery} button
     * @param {string} url
     * @param {object} data
     * @param {string} busy
     * @param {string} idle
     * @param {object} strings
     */
    var downloadReport = function(button, url, data, busy, idle, strings) {
        button.prop('disabled', true).text(busy);
        $.ajax({
            url: url,
            method: 'GET',
            data: Object.assign({sesskey: M.cfg.sesskey}, data),
            success: function(response) {
                try {
                    var parsed = typeof response === 'string' ? JSON.parse(response) : response;
                    if (parsed.url) {
                        window.location.href = parsed.url;
                    } else {
                        window.alert(strings.error);
                    }
                } catch (e) {
                    window.alert(strings.unexpected);
                }
            },
            error: function() {
                window.alert(strings.ajaxerror);
            },
            complete: function() {
                button.prop('disabled', false).text(idle);
            }
        });
    };

    return {
        /**
         * @param {object} config Report settings from PHP
         */
        init: function(config) {
            ensureDataTable(function() {
                start(config);
            });
            $('#exportpdf').on('click', function() {
                downloadReport($(this), config.exportPdfUrl, {
                    cmid: config.cmid,
                    quizid: config.quizid,
                    course: config.course,
                    quizname: config.quizname,
                    quizopen: config.quizopen,
                    groupid: selectedGroup(),
                }, config.strings.generatingPdf, config.strings.exportPdf, config.strings);
            });
            $('#exportcsv').on('click', function() {
                downloadReport($(this), config.exportCsvUrl, {
                    cmid: config.cmid,
                    quizid: config.quizid,
                    groupid: selectedGroup(),
                }, config.strings.generatingCsv, config.strings.exportCsv, config.strings);
            });
            $('#reprocessimages').on('click', function() {
                var button = $(this);
                Report.reprocessPendingImages({
                    cmid: config.cmid,
                    quizid: config.quizid,
                    button: button,
                    onComplete: function(message, totals, data) {
                        if (data.remaining > 0) {
                            $('#reprocessimages').text(config.strings.reprocess + ' (' + data.remaining + ')');
                        } else {
                            $('#reprocessimages').hide();
                            $('.report-pending-images-note').hide();
                        }
                        if (table) {
                            table.ajax.reload(null, false);
                        }
                    }
                });
            });
        }
    };
});
