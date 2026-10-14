define(['jquery'], function($) {
    /**
     * @param {object} config Report settings from PHP
     */
    var start = function(config) {
        $('#imagesreporttable').DataTable({
            serverSide: true,
            processing: true,
            pageLength: config.pageLength,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            ajax: {
                url: config.ajaxUrl,
                type: 'POST',
                data: function(d) {
                    d.sesskey = M.cfg.sesskey;
                    d.cmid = config.cmid;
                    d.courseid = config.courseid;
                }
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
