define([
    'jquery',
    'quizaccess_quizproctoring/modal',
    'quizaccess_quizproctoring/service',
    'core/templates',
    'core/str',
    'core/notification',
], function($, ModalFactory, Service, Templates, Str, Notification) {
    var ModalEvents = ModalFactory.events || {};
    var lightboxReady = null;

    /**
     * Load Lightbox without letting its UMD wrapper register an anonymous AMD module.
     *
     * @param {string} url Script URL
     * @return {Promise}
     */
    var ensureLightbox = function(url) {
        if (window.quizaccessQuizproctoringLightbox) {
            lightboxReady = window.quizaccessQuizproctoringLightbox;
            return lightboxReady;
        }
        if (lightboxReady) {
            return lightboxReady;
        }
        if (typeof lightbox !== 'undefined' && lightbox.init) {
            lightboxReady = Promise.resolve(lightbox);
            window.quizaccessQuizproctoringLightbox = lightboxReady;
            return lightboxReady;
        }
        if (!url) {
            return Promise.resolve(null);
        }
        lightboxReady = fetch(url).then(function(response) {
            return response.text();
        }).then(function(src) {
            window.jQuery = $;
            var loader = new Function('jQuery', 'define', 'exports', 'module', src);
            loader($, undefined, undefined, undefined);
            if (typeof lightbox === 'undefined' || !lightbox.init) {
                return null;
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
            return lightbox;
        }).catch(function() {
            return null;
        });
        window.quizaccessQuizproctoringLightbox = lightboxReady;
        return lightboxReady;
    };

    /**
     * Load the attempt journey and show it.
     *
     * @param {number} cmid Course module id
     * @param {number} attemptid Quiz attempt id
     * @return {Promise}
     */
    var openJourney = function(cmid, attemptid) {
        return Service.call('get_attempt_journey', {
            cmid: cmid,
            attemptid: attemptid,
        }).then(function(data) {
            return Templates.render('quizaccess_quizproctoring/attempt_journey_modal', data).then(function(html) {
                return ModalFactory.create({
                    type: ModalFactory.types.DEFAULT,
                    title: data.title,
                    body: html,
                    large: true,
                });
            });
        }).then(function(modal) {
            var root = modal.getRoot();
            root.on(ModalEvents.shown || 'modal:shown', function() {
                ensureLightbox().then(function() {
                    if (typeof lightbox !== 'undefined' && lightbox.init) {
                        lightbox.init();
                    }
                    return null;
                }).catch(function() {
                    return null;
                });
            });
            root.on(ModalEvents.hidden || 'modal:hidden', function() {
                modal.destroy();
            });
            modal.show();
            return null;
        }).catch(function(error) {
            Notification.exception(error);
            return null;
        });
    };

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
            root.on(ModalEvents.hidden || 'modal:hidden', function() {
                modal.destroy();
            });
            modal.show();
            return null;
        }).catch(function(error) {
            Notification.exception(error);
            return null;
        });
    };

    return {
        /**
         * Bind the attempt number links on the core report table.
         */
        init: function(lightboxUrl) {
            ensureLightbox(lightboxUrl);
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
                );
            });
            $('#attemptoverviewtable').on('click', '.attempt-overview-journey', function(event) {
                event.preventDefault();
                var button = $(this);
                openJourney(
                    parseInt(button.attr('data-cmid'), 10),
                    parseInt(button.attr('data-attemptid'), 10)
                );
            });
            $('#attemptoverviewtable').on('click', '.attempt-delete-images', function(event) {
                event.preventDefault();
                var link = $(this);
                var target = link.attr('href');
                Promise.all([
                    Str.get_string('deleteattemptimages', 'quizaccess_quizproctoring', {
                        attempt: link.attr('data-attempt'),
                        name: link.attr('data-name'),
                    }),
                    Str.get_string('confirmation', 'quizaccess_quizproctoring'),
                    Str.get_string('deleteallimages', 'quizaccess_quizproctoring'),
                    Str.get_string('delete', 'moodle'),
                    Str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    var checkboxHtml = '<div><input type="checkbox" id="deleteattemptimages" />' +
                        '<label class="deleteall" for="deleteattemptimages">' + strings[2] + '</label></div>';
                    Notification.confirm(
                        strings[1],
                        strings[0] + checkboxHtml,
                        strings[3],
                        strings[4],
                        function() {
                            if ($('#deleteattemptimages').is(':checked')) {
                                window.location.href = target;
                            }
                        }
                    );
                    setTimeout(function() {
                        $('.modal-footer').addClass('deletenotifbtn');
                        var deleteButton = $('.modal-footer button[data-action="save"]');
                        deleteButton.prop('disabled', true);
                        $(document).off('change', '#deleteattemptimages').on('change', '#deleteattemptimages', function() {
                            deleteButton.prop('disabled', !$(this).is(':checked'));
                        });
                    }, 300);
                    return null;
                }).catch(function() {
                    return null;
                });
            });
        }
    };
});
