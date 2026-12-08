define([
    'jquery',
    'quizaccess_quizproctoring/modal',
    'quizaccess_quizproctoring/service',
    'core/templates',
    'core/str',
    'core/notification',
    'quizaccess_quizproctoring/report',
], function($, ModalFactory, Service, Templates, Str, Notification, Report) {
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
     * Pill colour for a proctor score percentage.
     *
     * @param {number} score Score 0-100
     * @return {string}
     */
    var scoreTone = function(score) {
        if (score >= 100) {
            return 'blue';
        }
        if (score >= 85) {
            return 'green';
        }
        if (score >= 51) {
            return 'amber';
        }
        return 'red';
    };

    /**
     * Replace the score pill on the report row for this attempt.
     *
     * @param {number} attemptid Attempt id
     * @param {string} scoreLabel Score text such as "97%"
     */
    var updateReportScore = function(attemptid, scoreLabel) {
        var scoreNum = parseInt(scoreLabel, 10);
        if (isNaN(scoreNum)) {
            return;
        }
        var tone = scoreTone(scoreNum);
        var journeyBtn = $('#attemptoverviewtable .attempt-overview-journey[data-attemptid="' +
            attemptid + '"]');
        if (!journeyBtn.length) {
            return;
        }
        var pill = journeyBtn.find('.attempt-overview-pill, .attempt-overview-unscored');
        var classes = 'attempt-overview-pill attempt-overview-pill-' + tone;
        if (pill.length) {
            pill.attr('class', classes).text(scoreLabel);
            return;
        }
        journeyBtn.html('<span class="' + classes + '">' + scoreLabel + '</span>');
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
            root.on('click', '.attempt-journey-approve', function(event) {
                event.preventDefault();
                var button = $(this);
                var imageid = parseInt(button.attr('data-imageid'), 10);
                var journey = root.find('.attempt-journey');
                var cmid = parseInt(journey.attr('data-cmid'), 10);
                Promise.all([
                    Str.get_string('approveimage', 'quizaccess_quizproctoring'),
                    Str.get_string('approveimageconfirm', 'quizaccess_quizproctoring'),
                    Str.get_string('yes', 'moodle'),
                    Str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    Notification.confirm(strings[0], strings[1], strings[2], strings[3], function() {
                        Service.call('approve_journey_image', {
                            cmid: cmid,
                            imageid: imageid,
                        }).then(function() {
                            var item = button.closest('li');
                            item.addClass('attempt-journey-approved').removeClass('attempt-journey-warning');
                            button.remove();
                            var wrap = root.find('.attempt-journey-approved-wrap');
                            wrap.removeClass('hidden').css('display', '');
                            wrap.find('.attempt-journey-approved-list').append(item);
                            // Approving again after a prior recalculate brings the top button back.
                            journey.attr('data-recalculated', '0');
                            var recalculate = root.find('.attempt-journey-recalculate');
                            recalculate.attr('data-recalculated', '0');
                            recalculate.removeClass('hidden').css('display', '').show();
                            // Hide the approve help once nothing is left to approve.
                            if (!root.find('.attempt-journey-approve').length) {
                                root.find('.attempt-journey-help').addClass('hidden').hide();
                            }
                            return Str.get_string('approvedbyteacher', 'quizaccess_quizproctoring').then(function(approved) {
                                var extra = item.find('.attempt-journey-extra');
                                var note = '(' + approved + ')';
                                if (extra.length && extra.text().indexOf(note) === -1) {
                                    extra.text(extra.text().replace(/\s+$/, '') + ' ' + note);
                                }
                                return null;
                            });
                        }).catch(Notification.exception);
                    });
                    return null;
                }).catch(Notification.exception);
            });
            root.on('click', '.attempt-journey-recalculate', function(event) {
                event.preventDefault();
                var button = $(this);
                if (button.prop('disabled')) {
                    return;
                }
                button.prop('disabled', true);
                var journey = root.find('.attempt-journey');
                var attemptid = parseInt(
                    button.attr('data-attemptid') || journey.attr('data-attemptid'),
                    10
                );
                Service.call('recalculate_attempt_score', {
                    cmid: parseInt(button.attr('data-cmid') || journey.attr('data-cmid'), 10),
                    attemptid: attemptid,
                }).then(function(response) {
                    // Keep the journey open for this student; refresh the score
                    // pill on the report row instead of reloading the page.
                    journey.attr('data-recalculated', '1');
                    button.attr('data-recalculated', '1');
                    button.addClass('hidden').hide();
                    button.prop('disabled', false);
                    if (response && response.hasscore && response.score) {
                        updateReportScore(attemptid, response.score);
                        return Str.get_string(
                            'recalculatescoreupdated',
                            'quizaccess_quizproctoring',
                            response.score
                        ).then(function(msg) {
                            Notification.addNotification({
                                message: msg,
                                type: 'success',
                            });
                            return null;
                        });
                    }
                    return null;
                }).catch(function(error) {
                    button.prop('disabled', false);
                    Notification.exception(error);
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
            $('#reprocessimages').on('click', function() {
                var button = $(this);
                Report.reprocessPendingImages({
                    cmid: parseInt(button.attr('data-cmid'), 10),
                    quizid: parseInt(button.attr('data-quizid'), 10),
                    button: button,
                    onComplete: function() {
                        window.location.reload();
                    }
                });
            });
            $('.attempt-report-actions').on('click', '.attempt-report-export', function(event) {
                event.preventDefault();
                var link = $(this);
                if (link.hasClass('disabled')) {
                    return false;
                }
                var idle = link.text();
                var href = link.attr('href');
                link.addClass('disabled').text(link.attr('data-busy'));
                fetch(href, {credentials: 'same-origin'}).then(function(response) {
                    if (!response.ok) {
                        throw new Error('export failed');
                    }
                    var filename = 'report';
                    var disposition = response.headers.get('Content-Disposition') || '';
                    var named = /filename\*=UTF-8''([^;]+)|filename="?([^";]+)"?/i.exec(disposition);
                    if (named) {
                        filename = decodeURIComponent((named[1] || named[2]).trim());
                    }
                    return response.blob().then(function(blob) {
                        return {blob: blob, filename: filename};
                    });
                }).then(function(file) {
                    var url = window.URL.createObjectURL(file.blob);
                    var download = document.createElement('a');
                    download.href = url;
                    download.download = file.filename;
                    document.body.appendChild(download);
                    download.click();
                    download.remove();
                    window.setTimeout(function() {
                        window.URL.revokeObjectURL(url);
                    }, 1000);
                }).catch(function() {
                    window.location.href = href;
                }).then(function() {
                    link.removeClass('disabled').text(idle);
                });
                return false;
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
