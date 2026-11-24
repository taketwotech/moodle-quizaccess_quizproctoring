define([
    'jquery',
    'quizaccess_quizproctoring/modal',
    'quizaccess_quizproctoring/service',
    'core/templates',
], function($, ModalFactory, Service, Templates) {
    var ModalEvents = ModalFactory.events;

    /**
     * Load the attempt summary from the webservice and show it.
     *
     * @param {number} cmid Course module id
     * @param {number} attemptid Quiz attempt id
     * @return {Promise}
     */
    var openAttempt = function(cmid, attemptid) {
        return Service.call('get_attempt_summary', {
            cmid: cmid,
            attemptid: attemptid,
        }).then(function(data) {
            return Templates.render('quizaccess_quizproctoring/attempt_summary_modal', data).then(function(html) {
                return ModalFactory.create({
                    type: ModalFactory.types.DEFAULT,
                    title: data.title,
                    body: html,
                    large: true,
                });
            });
        }).then(function(modal) {
            var root = modal.getRoot();
            root.on('click', '.attempt-popup-tabs .nav-link', function(event) {
                event.preventDefault();
                var pane = $(this).attr('data-pane');
                root.find('.attempt-popup-tabs .nav-link').removeClass('active');
                $(this).addClass('active');
                root.find('.attempt-popup-pane').addClass('is-hidden');
                root.find('.attempt-popup-pane[data-pane="' + pane + '"]').removeClass('is-hidden');
            });
            root.on(ModalEvents.hidden, function() {
                modal.destroy();
            });
            modal.show();
            return null;
        });
    };

    return {
        /**
         * Bind the attempt number links on the core report table.
         */
        init: function() {
            if (typeof lightbox !== 'undefined' && lightbox.init) {
                lightbox.init();
            }
            $('.attempt-report-filters').on('change', 'select', function() {
                this.form.submit();
            });
            $('.attempt-report-actions').on('click', '.attempt-report-export', function() {
                var link = $(this);
                if (link.hasClass('disabled')) {
                    return false;
                }
                link.addClass('disabled').text(link.attr('data-busy'));
                return undefined;
            });
            $('#attemptoverviewtable').on('click', '.attempt-overview-attempt', function(event) {
                event.preventDefault();
                var link = $(this);
                openAttempt(
                    parseInt(link.attr('data-cmid'), 10),
                    parseInt(link.attr('data-attemptid'), 10)
                ).catch(function() {
                    return null;
                });
            });
        }
    };
});
