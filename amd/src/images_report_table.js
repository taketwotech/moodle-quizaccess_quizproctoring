define(['jquery', 'quizaccess_quizproctoring/service'], function($, Service) {
    /**
     * @param {object} config
     * @param {object} data
     * @param {function} callback
     */
    var fetchPage = function(config, data, callback) {
        var order = data.order && data.order[0] ? data.order[0] : {column: 0, dir: 'asc'};
        Service.call('get_images_report', {
            cmid: config.cmid,
            courseid: config.courseid,
            draw: data.draw,
            start: data.start,
            length: data.length,
            search: data.search && data.search.value ? data.search.value : '',
            ordercolumn: order.column,
            orderdir: order.dir,
            report: config.report || 'enhanced',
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
        $('#imagesreporttable').DataTable({
            serverSide: true,
            processing: true,
            pageLength: config.pageLength,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            ajax: function(data, callback) {
                fetchPage(config, data, callback);
            },
            columns: [
                {data: 0, orderable: true},
                {data: 1, orderable: true},
                {data: 2, orderable: true},
                {data: 3, orderable: false},
                {data: 4, orderable: false},
            ],
            order: [[0, 'asc']],
            language: config.language,
        });
    };

    return {
        /**
         * @param {object} config Report settings from PHP
         */
        init: function(config) {
            if ($.fn.DataTable) {
                start(config);
                return;
            }
            fetch('https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js')
                .then(function(response) {
                    return response.text();
                })
                .then(function(src) {
                    var loader = new Function('jQuery', 'define', 'exports', 'module', src);
                    loader($, undefined, undefined, undefined);
                    start(config);
                    return null;
                })
                .catch(function() {
                    return null;
                });
        }
    };
});
