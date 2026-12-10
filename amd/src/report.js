define([
    'jquery',
    'quizaccess_quizproctoring/modal',
    'core/templates',
    'core/str',
    'core/notification',
    'quizaccess_quizproctoring/service'
],
function($, ModalFactory, Templates, str, notification, Service) {
    var ModalEvents = ModalFactory.events;
    var reprocessInProgress = false;
    var batchDelayMs = 1000;

    // jQuery serialises object data before prefilters run, so append the key
    // to that query string. Write endpoints reject a request without it.
    $.ajaxPrefilter(function(options) {
        if (!options.url || options.url.indexOf('/mod/quiz/accessrule/quizproctoring/') === -1) {
            return;
        }
        var key = 'sesskey=' + encodeURIComponent(M.cfg.sesskey);
        if (typeof options.data === 'string') {
            if (options.data.indexOf('sesskey=') === -1) {
                options.data += (options.data.length ? '&' : '') + key;
            }
        } else if (options.data && typeof options.data === 'object') {
            if (!options.data.sesskey) {
                options.data.sesskey = M.cfg.sesskey;
            }
        } else if (!options.data) {
            options.data = key;
        }
    });

    /**
     * Plugin script URL. The directory is resolved from the site root, and
     * query values are encoded by the URL API.
     *
     * @param {string} file Script name
     * @param {object} [params] Query parameters
     * @return {string}
     */
    /**
     * Preserve overall-report source (legacy|enhanced) across deletes.
     *
     * @return {string}
     */
    function currentReportKind() {
        try {
            var value = new URLSearchParams(window.location.search).get('report');
            return value === 'legacy' ? 'legacy' : 'enhanced';
        } catch (e) {
            return 'enhanced';
        }
    }

    function pluginUrl(file, params) {
        var base = new URL('mod/quiz/accessrule/quizproctoring/', M.cfg.wwwroot.replace(/\/?$/, '/'));
        var url = new URL(file, base);
        if (params) {
            Object.keys(params).forEach(function(key) {
                if (params[key] !== undefined && params[key] !== null) {
                    url.searchParams.set(key, params[key]);
                }
            });
        }
        return url.href;
    }

    /**
     * @param {number} ms Milliseconds to wait
     * @return {Promise}
     */
    function delay(ms) {
        return new Promise(function(resolve) {
            window.setTimeout(resolve, ms);
        });
    }

    /**
     * Make the lightbox frame match the picture currently in it.
     *
     * The picture is given a size of its own. The white frame is a separate
     * element and stays on the previous image's size unless it is set too, so a
     * screen capture opened after the main photo spills out of the small frame.
     *
     * @return {void}
     */
    function syncLightboxFrame() {
        var image = $('.lightbox .lb-image');
        var outer = $('.lb-outerContainer');
        if (!image.length || !outer.length) {
            return;
        }
        var width = Math.round(image.width());
        var height = Math.round(image.height());
        if (!width || !height) {
            return;
        }
        var borderX = (parseInt(image.css('border-left-width'), 10) || 0) +
            (parseInt(image.css('border-right-width'), 10) || 0);
        var borderY = (parseInt(image.css('border-top-width'), 10) || 0) +
            (parseInt(image.css('border-bottom-width'), 10) || 0);
        var frameWidth = width + borderX;
        var frameHeight = height + borderY;
        outer.css({width: frameWidth, height: frameHeight});
        $('.lb-dataContainer').width(frameWidth);
        $('.lb-prevLink, .lb-nextLink').height(frameHeight);
    }

    /**
     * Fit the open lightbox to this image.
     *
     * @param {string} src Image URL
     * @return {void}
     */
    function fitOpenLightboxImage(src) {
        var image = $('.lightbox .lb-image');
        if (!image.length || !src) {
            return;
        }
        var probe = new Image();
        probe.onload = function() {
            var outer = $('.lb-outerContainer');
            var measured = function(el, property) {
                return parseInt($(el).css(property), 10) || 0;
            };
            var maxWidth = $(window).width() -
                measured(outer, 'padding-left') - measured(outer, 'padding-right') -
                measured(image, 'border-left-width') - measured(image, 'border-right-width') - 20;
            var maxHeight = $(window).height() -
                measured(outer, 'padding-top') - measured(outer, 'padding-bottom') -
                measured(image, 'border-top-width') - measured(image, 'border-bottom-width') - 120;
            var width = probe.width;
            var height = probe.height;
            if (!width || !height) {
                image.css('visibility', '');
                return;
            }
            if (width > maxWidth || height > maxHeight) {
                if ((width / maxWidth) > (height / maxHeight)) {
                    height = parseInt(height / (width / maxWidth), 10);
                    width = maxWidth;
                } else {
                    width = parseInt(width / (height / maxHeight), 10);
                    height = maxHeight;
                }
            }
            image.width(width).height(height).css('visibility', '');
            syncLightboxFrame();
        };
        probe.onerror = function() {
            image.css('visibility', '');
        };
        image.css('visibility', 'hidden').attr('src', src);
        probe.src = src;
    }

    /**
     * Reprocess pending images in sequential batches (wait for each batch to finish).
     *
     * @param {object} options Handler options
     * @return {Promise}
     */
    async function reprocessPendingImages(options) {
        if (reprocessInProgress) {
            const message = await str.get_string('reprocessimages_busy', 'quizaccess_quizproctoring');
            notification.addNotification({
                message: message,
                type: 'warning'
            });
            return message;
        }

        var cmid = options.cmid;
        var quizid = options.quizid;
        var button = options.button ? $(options.button) : null;
        var totals = {processed: 0, pending: 0, failed: 0};
        var apinotavailable = false;
        var lastdata = null;

        reprocessInProgress = true;

        /**
         * Build POST data for one reprocess batch.
         *
         * @return {object}
         */
        function buildBatchRequestData() {
            var requestdata = {
                cmid: cmid,
                quizid: quizid
            };
            if (options.userid) {
                requestdata.userid = options.userid;
            }
            if (options.attemptid) {
                requestdata.attemptid = options.attemptid;
            }
            return requestdata;
        }

        /**
         * Apply a successful batch response and decide whether another batch is needed.
         *
         * @param {object} data Batch response
         * @return {Promise<object|null>} Next batch result, or null when finished
         */
        async function handleBatchSuccess(data) {
            lastdata = data;
            totals.processed += data.processed || 0;
            totals.pending += data.pending || 0;
            totals.failed += data.failed || 0;

            if (options.onProgress) {
                options.onProgress(data, totals);
            }

            if (data.processed === 0 && data.remaining > 0 && !data.timedout) {
                apinotavailable = true;
                return null;
            }

            if (data.hasmore && data.remaining > 0 && data.batchcomplete) {
                const text = await str.get_string(
                    'reprocessimages_processing_remaining',
                    'quizaccess_quizproctoring',
                    data.remaining
                );
                if (button) {
                    button.prop('disabled', true).text(text);
                }
                await delay(batchDelayMs);
                return runBatch(0);
            }

            return null;
        }

        /**
         * Run a single batch request.
         *
         * @param {number} retrycount Retry attempt for the current batch
         * @return {Promise<object>}
         */
        async function runBatch(retrycount) {
            retrycount = retrycount || 0;

            var data;
            try {
                data = await Service.call('reprocess_images', buildBatchRequestData(), 90000);
            } catch (jqXHR) {
                var status = jqXHR && jqXHR.status ? jqXHR.status : 0;
                if (retrycount < 3 && (status === 0 || status === 502 || status === 503 || status === 504 ||
                        !jqXHR.errorcode)) {
                    await delay(3000);
                    return runBatch(retrycount + 1);
                }
                throw jqXHR;
            }

            if (data && data.locked) {
                await delay(2000);
                return runBatch(retrycount);
            }

            if (!data || data.success !== true) {
                throw new Error('reprocess_failed');
            }

            const next = await handleBatchSuccess(data);
            return next || data;
        }

        try {
            if (button) {
                button.prop('disabled', true);
                const text = await str.get_string('reprocessimages_processing', 'quizaccess_quizproctoring');
                button.text(text);
            } else {
                await str.get_string('reprocessimages_processing', 'quizaccess_quizproctoring');
            }

            await runBatch(0);

            var message = await str.get_string('reprocessresult', 'quizaccess_quizproctoring', {
                processed: totals.processed,
                pending: totals.pending,
                failed: totals.failed,
                remaining: lastdata ? lastdata.remaining : 0,
            });

            if (apinotavailable) {
                const extra = await str.get_string('reprocessapinotavailable', 'quizaccess_quizproctoring');
                message = message + ' ' + extra;
            }

            const title = await str.get_string('reprocessimages', 'quizaccess_quizproctoring');
            await notification.alert(title, message);

            if (options.onComplete) {
                options.onComplete(message, totals, lastdata);
            }
            return message;
        } catch (error) {
            const message = await str.get_string('reprocessimages_error', 'quizaccess_quizproctoring');
            const title = await str.get_string('error', 'moodle');
            await notification.alert(title, message);
            return null;
        } finally {
            reprocessInProgress = false;
            if (button) {
                button.prop('disabled', false);
            }
        }
    }

    return {
        reprocessPendingImages: reprocessPendingImages,
        init: function(lightboxUrl) {
            // Same loader as the attempt report. A plain script tag calls define()
            // and on Moodle 5.3 that anonymous module stops both popups.
            if (!window.quizaccessQuizproctoringLightbox && lightboxUrl) {
                window.jQuery = $;
                window.quizaccessQuizproctoringLightbox = fetch(lightboxUrl).then(function(response) {
                    return response.text();
                }).then(function(src) {
                    var loader = new Function('jQuery', 'define', 'exports', 'module', src);
                    loader($, undefined, undefined, undefined);
                    if (typeof lightbox !== 'undefined' && lightbox.init) {
                        var originalInit = lightbox.init.bind(lightbox);
                        var started = false;
                        lightbox.init = function() {
                            if (!started) {
                                started = true;
                                originalInit();
                            }
                        };
                        lightbox.init();
                    }
                    return null;
                }).catch(function() {
                    return null;
                });
            }
            $(document).ready(function() {
                var ready = window.quizaccessQuizproctoringLightbox || Promise.resolve();
                ready.then(function() {
                    if (typeof lightbox !== 'undefined' && lightbox.init) {
                        // eslint-disable-next-line no-undef
                        lightbox.init();
                    }
                    return null;
                }).catch(function() {
                    return null;
                });
            });
            $('#proctoringreporttable').on('click', '.delete-icon', function(event) {
                event.preventDefault();
                var username = $(this).data('username');
                var cmid = $(this).data('cmid');
                var quizid = $(this).data('quizid');
                var userid = $(this).data('userid');
                var newUrl = pluginUrl('proctoringreport.php', {
                    sesskey: M.cfg.sesskey,
                    delete: userid,
                    cmid: cmid,
                    quizid: quizid
                });
                Promise.all([
                    str.get_string('deleteallimagesuser', 'quizaccess_quizproctoring', username),
                    str.get_string('confirmation', 'quizaccess_quizproctoring'),
                    str.get_string('deleteallimages', 'quizaccess_quizproctoring'),
                    str.get_string('delete', 'moodle'),
                    str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    var message = strings[0];
                    var title = strings[1];
                    var checkboxtext = strings[2];
                    var deleteLabel = strings[3];
                    var cancelLabel = strings[4];
                    var checkboxHtml = '<div><input type="checkbox" id="deleteallimages" /><label class="deleteall">'
                    + checkboxtext + '</label></div>';
                    notification.confirm(
                        title,
                        message + checkboxHtml,
                        deleteLabel,
                        cancelLabel,
                        function() {
                            var allImages = $('#deleteallimages').is(':checked');
                            if (allImages) {
                                newUrl += '&all=true';
                                window.location.href = newUrl;
                            }
                        },
                        function() {
                            // Do nothing on 'Cancel'.
                            return;
                        }
                    );
                    setTimeout(function() {
                        $('.modal-footer').addClass('deletenotifbtn');
                        var deleteButton = $('.modal-footer button[data-action="save"]');
                        deleteButton.prop('disabled', true);
                        $(document).off('change', '#deleteallimages').on('change', '#deleteallimages', function() {
                            deleteButton.prop('disabled', !$(this).is(':checked'));
                        });
                    }, 300);
                    return undefined;
                })
                .catch(function() {
                    // Error logging disabled.
                });
            });

            $('#proctoringreporttable').on('click', '.delete-aicon', function(event) {
                event.preventDefault();
                var username = $(this).data('username');
                var cmid = $(this).data('cmid');
                var quizid = $(this).data('quizid');
                var userid = $(this).data('userid');
                var newUrl = pluginUrl('proctoringreport.php', {
                    sesskey: M.cfg.sesskey,
                    deleteaudio: userid,
                    cmid: cmid,
                    quizid: quizid
                });
                Promise.all([
                    str.get_string('deleteallaudiosuser', 'quizaccess_quizproctoring', username),
                    str.get_string('confirmation', 'quizaccess_quizproctoring'),
                    str.get_string('deleteallaudios', 'quizaccess_quizproctoring'),
                    str.get_string('delete', 'moodle'),
                    str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    var message = strings[0];
                    var title = strings[1];
                    var checkboxtext = strings[2];
                    var deleteLabel = strings[3];
                    var cancelLabel = strings[4];
                    var checkboxHtml = '<div><input type="checkbox" id="deleteallaudios" /><label class="deleteall">'
                    + checkboxtext + '</label></div>';
                    notification.confirm(
                        title,
                        message + checkboxHtml,
                        deleteLabel,
                        cancelLabel,
                        function() {
                            var allaudioss = $('#deleteallaudios').is(':checked');
                            if (allaudioss) {
                                newUrl += '&all=true';
                                window.location.href = newUrl;
                            }
                        },
                        function() {
                            // Do nothing on 'Cancel'.
                            return;
                        }
                    );
                    setTimeout(function() {
                        $('.modal-footer').addClass('deletenotifbtn');
                        var deleteButton = $('.modal-footer button[data-action="save"]');
                        deleteButton.prop('disabled', true);
                        $(document).off('change', '#deleteallaudios').on('change', '#deleteallaudios', function() {
                            deleteButton.prop('disabled', !$(this).is(':checked'));
                        });
                    }, 300);
                    return undefined;
                })
                .catch(function() {
                    // Error logging disabled.
                });
            });

            $(document).on('click', '.delete-quiz', function(event) {
                event.preventDefault();
                var quizname = $(this).data('quiz');
                var cmid = $(this).data('cmid');
                var quizid = $(this).data('quizid');
                var newUrl = pluginUrl('imagesreport.php', {
                    sesskey: M.cfg.sesskey,
                    cmid: cmid,
                    delete: quizid,
                    report: currentReportKind()
                });
                Promise.all([
                    str.get_string('deleteallimagesquiz', 'quizaccess_quizproctoring', quizname),
                    str.get_string('confirmation', 'quizaccess_quizproctoring'),
                    str.get_string('deleteallimages', 'quizaccess_quizproctoring'),
                    str.get_string('delete', 'moodle'),
                    str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    var message = strings[0];
                    var title = strings[1];
                    var checkboxtext = strings[2];
                    var deleteLabel = strings[3];
                    var cancelLabel = strings[4];
                    var checkboxHtml = '<div><input type="checkbox" id="deleteallimage" /><label class="deleteall">'
                    + checkboxtext + '</label></div>';
                    notification.confirm(
                        title,
                        message + checkboxHtml,
                        deleteLabel,
                        cancelLabel,
                        function() {
                            var allImages = $('#deleteallimage').is(':checked');
                            if (allImages) {
                                newUrl += '&all=true';
                                window.location.href = newUrl;
                            }
                        },
                        function() {
                            // Do nothing on 'Cancel'.
                            return;
                        }
                    );
                    setTimeout(function() {
                        $('.modal-footer').addClass('deletenotifbtn');
                        var deleteButton = $('.modal-footer button[data-action="save"]');
                        deleteButton.prop('disabled', true);
                        $(document).off('change', '#deleteallimage').on('change', '#deleteallimage', function() {
                            deleteButton.prop('disabled', !$(this).is(':checked'));
                        });
                    }, 300);
                    return undefined;
                })
                .catch(function() {
                    // Error logging disabled.
                });
            });

            $(document).on('click', '.delete-audio-quiz', function(event) {
                event.preventDefault();
                var quizname = $(this).data('quiz');
                var cmid = $(this).data('cmid');
                var quizid = $(this).data('quizid');
                var newUrl = pluginUrl('imagesreport.php', {
                    sesskey: M.cfg.sesskey,
                    cmid: cmid,
                    deleteaudioquiz: quizid,
                    report: currentReportKind()
                });
                Promise.all([
                    str.get_string('deleteallaudiosquiz', 'quizaccess_quizproctoring', quizname),
                    str.get_string('confirmation', 'quizaccess_quizproctoring'),
                    str.get_string('deleteallaudios', 'quizaccess_quizproctoring'),
                    str.get_string('delete', 'moodle'),
                    str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    var message = strings[0];
                    var title = strings[1];
                    var checkboxtext = strings[2];
                    var deleteLabel = strings[3];
                    var cancelLabel = strings[4];
                    var checkboxHtml = '<div><input type="checkbox" id="deleteallaudio" /><label class="deleteall">'
                    + checkboxtext + '</label></div>';
                    notification.confirm(
                        title,
                        message + checkboxHtml,
                        deleteLabel,
                        cancelLabel,
                        function() {
                            var allAudios = $('#deleteallaudio').is(':checked');
                            if (allAudios) {
                                newUrl += '&all=true';
                                window.location.href = newUrl;
                            }
                        },
                        function() {
                            // Do nothing on 'Cancel'.
                            return;
                        }
                    );
                    setTimeout(function() {
                        $('.modal-footer').addClass('deletenotifbtn');
                        var deleteButton = $('.modal-footer button[data-action="save"]');
                        deleteButton.prop('disabled', true);
                        $(document).off('change', '#deleteallaudio').on('change', '#deleteallaudio', function() {
                            deleteButton.prop('disabled', !$(this).is(':checked'));
                        });
                    }, 300);
                    return undefined;
                })
                .catch(function() {
                    // Error logging disabled.
                });
            });

            $('.delcourseaudio').on('click', function(event) {
                event.preventDefault();
                var coursename = $(this).data('course');
                var cmid = $(this).data('cmid');
                var courseid = $(this).data('courseid');
                var newUrl = pluginUrl('imagesreport.php', {
                    sesskey: M.cfg.sesskey,
                    cmid: cmid,
                    deleteaudiocourse: courseid,
                    report: currentReportKind()
                });
                Promise.all([
                    str.get_string('deleteallaudioscourse', 'quizaccess_quizproctoring', coursename),
                    str.get_string('confirmation', 'quizaccess_quizproctoring'),
                    str.get_string('deleteallaudios', 'quizaccess_quizproctoring'),
                    str.get_string('delete', 'moodle'),
                    str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    var message = strings[0];
                    var title = strings[1];
                    var checkboxtext = strings[2];
                    var deleteLabel = strings[3];
                    var cancelLabel = strings[4];
                    var checkboxHtml = '<div><input type="checkbox" id="deleteallaudioc" /><label class="deleteall">'
                    + checkboxtext + '</label></div>';
                    notification.confirm(
                        title,
                        message + checkboxHtml,
                        deleteLabel,
                        cancelLabel,
                        function() {
                            var allAudios = $('#deleteallaudioc').is(':checked');
                            if (allAudios) {
                                newUrl += '&all=true';
                                window.location.href = newUrl;
                            }
                        },
                        function() {
                            // Do nothing on 'Cancel'.
                            return;
                        }
                    );
                    setTimeout(function() {
                        $('.modal-footer').addClass('deletenotifbtn');
                        var deleteButton = $('.modal-footer button[data-action="save"]');
                        deleteButton.prop('disabled', true);
                        $(document).off('change', '#deleteallaudioc').on('change', '#deleteallaudioc', function() {
                            deleteButton.prop('disabled', !$(this).is(':checked'));
                        });
                    }, 300);
                    return undefined;
                })
                .catch(function() {
                    // Error logging disabled.
                });
            });

            $('.delcourse').on('click', function(event) {
                event.preventDefault();
                var coursename = $(this).data('course');
                var cmid = $(this).data('cmid');
                var courseid = $(this).data('courseid');
                var newUrl = pluginUrl('imagesreport.php', {
                    sesskey: M.cfg.sesskey,
                    cmid: cmid,
                    delcourse: courseid,
                    report: currentReportKind()
                });
                Promise.all([
                    str.get_string('deleteallimagescourse', 'quizaccess_quizproctoring', coursename),
                    str.get_string('confirmation', 'quizaccess_quizproctoring'),
                    str.get_string('deleteallimages', 'quizaccess_quizproctoring'),
                    str.get_string('delete', 'moodle'),
                    str.get_string('cancel', 'moodle'),
                ]).then(function(strings) {
                    var message = strings[0];
                    var title = strings[1];
                    var checkboxtext = strings[2];
                    var deleteLabel = strings[3];
                    var cancelLabel = strings[4];
                    var checkboxHtml = '<div><input type="checkbox" id="deleteallimag" /><label class="deleteall">'
                    + checkboxtext + '</label></div>';
                    notification.confirm(
                        title,
                        message + checkboxHtml,
                        deleteLabel,
                        cancelLabel,
                        function() {
                            var allImages = $('#deleteallimag').is(':checked');
                            if (allImages) {
                                newUrl += '&all=true';
                                window.location.href = newUrl;
                            }
                        },
                        function() {
                            // Do nothing on 'Cancel'.
                            return;
                        }
                    );
                    setTimeout(function() {
                        $('.modal-footer').addClass('deletenotifbtn');
                        var deleteButton = $('.modal-footer button[data-action="save"]');
                        deleteButton.prop('disabled', true);
                        $(document).off('change', '#deleteallimag').on('change', '#deleteallimag', function() {
                            deleteButton.prop('disabled', !$(this).is(':checked'));
                        });
                    }, 300);
                    return undefined;
                })
                .catch(function() {
                    // Error logging disabled.
                });
            });

            $('#attemptsreporttable, #attemptoverviewtable').on('click', '.proctoringimage, .proctoringaudio', function(event) {
                event.preventDefault();
                var attemptid = $(this).data('attemptid');
                var quizid = $(this).data('quizid');
                var cmid = $(this).data('cmid');
                var userid = $(this).data('userid');
                // Prefer attr over .data(): formatted dates must stay as strings.
                var startdate = $(this).attr('data-startdate') || $(this).data('startdate') || '';
                var initialEvidence = $(this).hasClass('proctoringaudio') ? 'audio' : $(this).data('evidencetype');
                var all = false;
                var evidencetype = (initialEvidence === 'screen' || initialEvidence === 'webcam' ||
                        initialEvidence === 'audio') ? initialEvidence : 'webcam';
                var modaltitle = M.util.get_string('proctoringimages', 'quizaccess_quizproctoring');
                var storeAllImages = $('#storeallimages').val();
                var screenShareEnabled = $('#enablescreenshare').val() === '1';
                var audioEnabled = $('#enablerecordaudio').val() === '1';
                if (!screenShareEnabled && evidencetype === 'screen') {
                    evidencetype = 'webcam';
                }
                if (!audioEnabled && evidencetype === 'audio') {
                    evidencetype = 'webcam';
                }

                var checkboxLabel;
                str.get_string('viewallimages_checkbox', 'quizaccess_quizproctoring').then(function(label) {
                    checkboxLabel = label;
                    return ModalFactory.create({
                        type: ModalFactory.types.DEFAULT,
                        body: '<div class="image-content"><p>Loading images...</p></div><div class="pagination-controls"></div>',
                        title: modaltitle,
                        large: true,
                    });
                }).then(function(modal) {
                    modal.show();
                    $('.imgcheckbox').prop('checked', false);
                    var webcamLabel = M.util.get_string('usersimages', 'quizaccess_quizproctoring');
                    var screenLabel = M.util.get_string('usersscreens', 'quizaccess_quizproctoring');
                    var audioLabel = M.util.get_string('proctoringaudio', 'quizaccess_quizproctoring');
                    var screenTab = '';
                    if (screenShareEnabled) {
                        screenTab = `
                            <li class="nav-item">
                                <a class="nav-link${evidencetype === 'screen' ? ' active' : ''}" href="#"
                                    data-evidencetype="screen" role="tab">${screenLabel} <span class="evidence-count"></span></a>
                            </li>`;
                    }
                    var audioTab = '';
                    if (audioEnabled) {
                        audioTab = `
                            <li class="nav-item">
                                <a class="nav-link${evidencetype === 'audio' ? ' active' : ''}" href="#"
                                    data-evidencetype="audio" role="tab">${audioLabel} <span class="evidence-count"></span></a>
                            </li>`;
                    }
                    var tabsHtml = `
                        <ul class="nav nav-tabs proctoring-evidence-tabs" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link${evidencetype === 'webcam' ? ' active' : ''}" href="#"
                                    data-evidencetype="webcam" role="tab">${webcamLabel} <span class="evidence-count"></span></a>
                            </li>
                            ${screenTab}
                            ${audioTab}
                        </ul>`;
                    var checkboxContainer = `
                        <div class="checkbox-container" style="display: none;">
                            <input type="checkbox" class="imgcheckbox" id="imgcheckbox-modal">
                            <label for="imgcheckbox-modal" class="image-checkbox">
                                ${checkboxLabel}
                            </label>
                            <button type="button" class="btn btn-warning btn-sm reprocessimages-modal"
                                style="display: none;"></button>
                        </div>
                    `;
                    modal.getBody().prepend(checkboxContainer);
                    if (tabsHtml) {
                        modal.getBody().prepend(tabsHtml);
                    }
                    return modal;
                }).then(function(modal) {
                    var allowReprocess = false;
                    var preferredEvidenceSet = initialEvidence === 'screen' || initialEvidence === 'webcam' ||
                        initialEvidence === 'audio';
                    var audiototal = 0;
                    var webcamtotal = 0;
                    var screentotal = 0;

                    /**
                     * Show or hide modal image controls.
                     *
                     * @param {int} pendingcount Pending image count for the quiz
                     * @return {void}
                     */
                    function updateImageControls(pendingcount) {
                        var container = modal.getBody().find('.checkbox-container');
                        var reprocessButton = container.find('.reprocessimages-modal');
                        // The "view all images" checkbox and reprocess action are for webcam evidence only.
                        var showCheckbox = storeAllImages === '1' && evidencetype === 'webcam';
                        var showReprocess = allowReprocess && pendingcount > 0 && evidencetype === 'webcam';

                        if (showCheckbox) {
                            container.find('.imgcheckbox, .image-checkbox').show();
                        } else {
                            container.find('.imgcheckbox, .image-checkbox').hide();
                        }

                        if (showReprocess) {
                            reprocessButton
                                .text(M.util.get_string('reprocessimages', 'quizaccess_quizproctoring') +
                                    ' (' + pendingcount + ')')
                                .show();
                        } else {
                            reprocessButton.hide();
                        }

                        if (showCheckbox || showReprocess) {
                            container.show();
                        } else {
                            container.hide();
                        }
                    }

                    /**
                     * Update tab active state and counts.
                     *
                     * @param {int} webcamcount Webcam image count
                     * @param {int} screencount Screen capture count
                     * @param {int} [audiocount] Audio recording count
                     */
                    function updateEvidenceTabs(webcamcount, screencount, audiocount) {
                        webcamtotal = webcamcount;
                        screentotal = screencount;
                        if (typeof audiocount === 'number') {
                            audiototal = audiocount;
                        }
                        var tabs = modal.getBody().find('.proctoring-evidence-tabs');
                        tabs.find('[data-evidencetype="webcam"] .evidence-count')
                            .text(webcamtotal > 0 ? '(' + webcamtotal + ')' : '');
                        tabs.find('[data-evidencetype="screen"] .evidence-count')
                            .text(screentotal > 0 ? '(' + screentotal + ')' : '');
                        tabs.find('[data-evidencetype="audio"] .evidence-count')
                            .text(audiototal > 0 ? '(' + audiototal + ')' : '');
                        tabs.find('.nav-link').removeClass('active');
                        tabs.find('[data-evidencetype="' + evidencetype + '"]').addClass('active');
                    }

                    /**
                     * Pause every recording in this popup.
                     */
                    function stopAudios() {
                        modal.getRoot().find('audio').each(function() {
                            try {
                                this.pause();
                                this.currentTime = 0;
                            } catch (e) {
                                // Ignore players that cannot reset.
                            }
                        });
                    }

                    /**
                     * Set the popup title for the active tab.
                     */
                    function updateTitle() {
                        if (evidencetype === 'audio') {
                            modal.setTitle(M.util.get_string('proctoringaudio', 'quizaccess_quizproctoring'));
                        } else if (evidencetype === 'screen') {
                            modal.setTitle(M.util.get_string('usersscreens', 'quizaccess_quizproctoring'));
                        } else {
                            modal.setTitle(all ? M.util.get_string('allimages', 'quizaccess_quizproctoring')
                                : M.util.get_string('proctoringimages', 'quizaccess_quizproctoring'));
                        }
                    }

                    updateImageControls(0);
                    var perpage = 35;
                    var currentPage = 1;
                    var totalPages = 1;

                    /**
                     * Load images via AJAX
                     *
                     * @param {int} page page
                     */
                    /**
                     * Load audio recordings into the third tab.
                     *
                     * @param {int} page page
                     */
                    function loadAudios(page) {
                        stopAudios();
                        Service.call('get_attempt_audio', {
                            attemptid: attemptid,
                            page: page,
                            perpage: 20,
                        }).then(function(response) {
                            if (!response || !Array.isArray(response.audios)) {
                                modal.getBody().find('.image-content').html('<p>Error: Invalid audio.</p>');
                                modal.getBody().find('.pagination-controls').html('');
                                return null;
                            }
                            totalPages = response.totalPages;
                            updateEvidenceTabs(webcamtotal, screentotal, response.total || 0);
                            updateImageControls(0);
                            var audios = response.audios.map(function(audio) {
                                return {
                                    url: audio.audiofile,
                                    time: audio.timecreated
                                };
                            });
                            var data = {
                                attemptdate: startdate,
                                audios: audios,
                                currentPage: response.currentPage,
                                totalPages: response.totalPages,
                                isFirstPage: response.currentPage === 1,
                                isLastPage: response.currentPage === response.totalPages,
                                str: function(key) {
                                    return M.util.get_string(key, 'quizaccess_quizproctoring');
                                }
                            };
                            modal.getBody().find('.image-content').html('');
                            Templates.render('quizaccess_quizproctoring/response_audio_modal', data)
                                .then(function(renderedHtml) {
                                    modal.getBody().find('.image-content').html(renderedHtml);
                                    modal.getBody().find('audio').on('play', function() {
                                        modal.getBody().find('audio').not(this).each(function() {
                                            this.pause();
                                            this.currentTime = 0;
                                        });
                                    });
                                    if (audios.length > 0) {
                                        modal.getBody().find('.pagination-controls')
                                            .html(getPaginationControls(response.currentPage, response.totalPages));
                                    } else {
                                        modal.getBody().find('.pagination-controls').html('');
                                    }
                                });
                            return null;
                        }).catch(function() {
                            modal.getBody().find('.image-content').html('<p>Error loading audios.</p>');
                            return null;
                        });
                    }

                    function loadImages(page) {
                        updateTitle();
                        if (evidencetype === 'audio') {
                            loadAudios(page);
                            return;
                        }
                        // Leaving the audio tab (or refreshing images) must stop playback.
                        stopAudios();
                        // Screen captures are listed in full; the "view all" checkbox
                        // only applies to the webcam tab.
                        var includeAll = evidencetype === 'screen' ? true : !!all;
                        Service.call('get_attempt_images', {
                                attemptid: attemptid,
                                userid: userid,
                                quizid: quizid,
                                all: includeAll,
                                page: page,
                                perpage: perpage,
                                evidencetype: evidencetype,
                            }).then(function(response) {
                                var webcamtotal = response.webcamtotal || 0;
                                var screentotal = response.screentotal || 0;
                                // Screen-share-only attempts have no webcam stills: open
                                // the tab that actually has evidence unless the icon
                                // already named one.
                                if (!preferredEvidenceSet && page === 1 && evidencetype === 'webcam' &&
                                        webcamtotal === 0 && screentotal > 0) {
                                    preferredEvidenceSet = true;
                                    evidencetype = 'screen';
                                    loadImages(1);
                                    return;
                                }
                                preferredEvidenceSet = true;

                                var haspending = !!response.haspending || response.images.some(function(image) {
                                    return image.imagestatus &&
                                        image.imagestatus.toLowerCase() === 'pending';
                                });
                                var hasfocus = !!response.hasfocus || response.images.some(function(image) {
                                    return image.imagestatus &&
                                        image.imagestatus.toLowerCase() === 'focus';
                                });
                                var hasteacherapproved = !!response.hasteacherapproved ||
                                    response.images.some(function(image) {
                                        return image.imagestatus &&
                                            image.imagestatus.toLowerCase() === 'approvedbyteacher';
                                    });
                                var images = response.images.map(function(image) {
                                    return {
                                        url: image.img,
                                        title: image.title,
                                        time: image.timecreated,
                                        cssClass: getCssClass(image.imagestatus)
                                    };
                                });
                                totalPages = response.totalPages;
                                updateEvidenceTabs(webcamtotal, screentotal);

                                var emptyMessage = evidencetype === 'screen'
                                    ? M.util.get_string('noscreencaptures', 'quizaccess_quizproctoring')
                                    : M.util.get_string('noimageswarning', 'quizaccess_quizproctoring');

                                var data = {
                                    attemptdate: startdate,
                                    images: images,
                                    // Focus / "Warning image" color key applies to
                                    // webcam thumbs and matching screen stills.
                                    hasfocus: hasfocus &&
                                        (evidencetype === 'webcam' || evidencetype === 'screen'),
                                    haspending: haspending && evidencetype === 'webcam',
                                    hasteacherapproved: hasteacherapproved && evidencetype === 'webcam' && includeAll,
                                    emptymessage: emptyMessage,
                                    currentPage: response.currentPage,
                                    totalPages: response.totalPages,
                                    isFirstPage: response.currentPage === 1,
                                    isLastPage: response.currentPage === response.totalPages,
                                    str: function(key) {
                                        return M.util.get_string(key, 'quizaccess_quizproctoring');
                                    }
                                };

                                allowReprocess = !!response.allowreprocess;
                                updateImageControls(response.pendingcount || 0);

                                modal.getBody().find('.image-content').html('');
                                Templates.render('quizaccess_quizproctoring/response_modal', data)
                                    .then(function(renderedHtml) {
                                        var ready = window.quizaccessQuizproctoringLightbox || Promise.resolve();
                                        return ready.then(function() {
                                        modal.getBody().find('.image-content').html(renderedHtml);
                                        if (typeof lightbox !== 'undefined' && lightbox.init) {
                                            // eslint-disable-next-line no-undef
                                            lightbox.init();
                                        }
                                        var imagesInThisModal = modal.getBody().find('.image-link');
                                        var totalImages = imagesInThisModal.length;

                                        $('.image-link').on('click', function(event) {
                                            event.preventDefault();
                                            var index = imagesInThisModal.index($(this));
                                            if (index === -1) {
                                                return;
                                            }
                                            $('.lb-caption').each(function() {
                                                if ($(this).next('.lb-num').length === 0) {
                                                    $(this).after('<span class="lb-num"></span>');
                                                }
                                            });
                                            $('.lb-num').text('Image ' + (index + 1) + ' of ' + totalImages);

                                            if (typeof lightbox !== 'undefined' && lightbox.start) {
                                                // eslint-disable-next-line no-undef
                                                lightbox.start($(this));
                                            }
                                            $('.lb-next, .lb-prev').off('click').on('click', function(event) {
                                                event.preventDefault();
                                                event.stopImmediatePropagation();
                                                if ($(this).hasClass('lb-next')) {
                                                    index = (index + 1) % totalImages;
                                                } else if ($(this).hasClass('lb-prev')) {
                                                    index = (index - 1 + totalImages) % totalImages;
                                                }
                                                var link = imagesInThisModal.eq(index);
                                                fitOpenLightboxImage(link.attr('href'));
                                                $('.lb-caption').text(link.attr('data-title') || '');
                                                $('.lb-num').text('Image ' + (index + 1) + ' of ' + totalImages);
                                                // Lightbox sizes the picture on its own and leaves the
                                                // frame behind. Catch that after it finishes.
                                                window.setTimeout(syncLightboxFrame, 50);
                                                window.setTimeout(syncLightboxFrame, 750);
                                            });
                                        });
                                        $('.image-link').on('lightbox:open', function() {
                                            $(this).next('.image-title').hide();
                                        });

                                        $('.imgcheckbox').prop('checked', all);
                                        if (images.length > 0) {
                                            modal.getBody().find('.pagination-controls')
                                            .html(getPaginationControls(response.currentPage, response.totalPages));
                                        } else {
                                            modal.getBody().find('.pagination-controls').html('');
                                        }
                                            return null;
                                        });
                                    });
                            }).catch(function() {
                                modal.getBody().find('.image-content').html('<p>Error loading images.</p>');
                            });
                    }

                    /**
                     * Get css class
                     *
                     * @param {text} status status
                     * @return {string} status class
                     */
                    function getCssClass(status) {
                        switch (status.toLowerCase()) {
                            case 'main image':
                                return 'main-image';
                            case 'warning':
                                return 'warning-image';
                            case 'focus':
                                return 'focus-image';
                            case 'pending':
                                return 'pending-image';
                            case 'failed':
                                return 'failed-image';
                            case 'notproctored':
                                return 'notproctored-image';
                            case 'approvedbyteacher':
                                return 'approved-by-teacher-image';
                            default:
                                return 'green-image';
                        }
                    }

                    /**
                     * Get pagination controls
                     * @param {int} currentPage Current page number
                     * @param {int} totalPages Total number of pages
                     * @return {string} HTML for pagination controls
                     */
                    function getPaginationControls(currentPage, totalPages) {
                        var prevButton = '<button class="prev-page" ' +
                            (currentPage === 1 ? 'disabled' : '') + '>Previous</button>';
                        var nextButton = '<button class="next-page" ' +
                            (currentPage === totalPages ? 'disabled' : '') + '>Next</button>';

                        return '<div>' + prevButton + ' Page ' + currentPage
                            + ' of ' + totalPages + ' ' + nextButton + '</div>';
                    }

                    // Moodle modals fire modal:hidden (not always Bootstrap's hidden.bs.modal).
                    modal.getRoot().on(ModalEvents.hidden, function() {
                        stopAudios();
                        $('.imgcheckbox').prop('checked', false);
                        modal.destroy();
                    });

                    modal.getBody().on('change', '.imgcheckbox', function() {
                        all = $(this).is(':checked'); // Store boolean directly.
                        currentPage = 1;
                        loadImages(currentPage);
                    });

                    modal.getBody().off('click', '.proctoring-evidence-tabs .nav-link')
                        .on('click', '.proctoring-evidence-tabs .nav-link', function(event) {
                            event.preventDefault();
                            var nextType = $(this).data('evidencetype');
                            if (nextType !== 'webcam' && nextType !== 'screen' && nextType !== 'audio') {
                                return;
                            }
                            if (nextType === evidencetype) {
                                return;
                            }
                            stopAudios();
                            evidencetype = nextType;
                            preferredEvidenceSet = true;
                            currentPage = 1;
                            loadImages(currentPage);
                        });

                    modal.getBody().off('click', '.reprocessimages-modal').on('click', '.reprocessimages-modal', function() {
                        var button = $(this);
                        reprocessPendingImages({
                            cmid: cmid,
                            quizid: quizid,
                            userid: userid,
                            attemptid: attemptid,
                            button: button,
                            onProgress: function(data) {
                                updateImageControls(data.remaining || 0);
                            },
                            onComplete: function(message, totals, data) {
                                updateImageControls(data.remaining || 0);
                                loadImages(currentPage);
                                if (button.is(':visible') && (data.remaining || 0) > 0) {
                                    button.text(M.util.get_string('reprocessimages', 'quizaccess_quizproctoring') +
                                        ' (' + (data.remaining || 0) + ')');
                                }
                            }
                        });
                    });

                    modal.getBody().off('click', '.prev-page').on('click', '.prev-page', function() {
                        if (currentPage > 1) {
                            currentPage--;
                            loadImages(currentPage);
                        }
                    });

                    modal.getBody().off('click', '.next-page').on('click', '.next-page', function() {
                        if (currentPage < totalPages) {
                            currentPage++;
                            loadImages(currentPage);
                        }
                    });
                    if (evidencetype === 'audio') {
                        Service.call('get_attempt_images', {
                            attemptid: attemptid,
                            userid: userid,
                            quizid: quizid,
                            all: true,
                            page: 1,
                            perpage: 1,
                            evidencetype: 'webcam',
                        }).then(function(response) {
                            updateEvidenceTabs(response.webcamtotal || 0, response.screentotal || 0);
                            return null;
                        }).catch(function() {
                            return null;
                        });
                    } else {
                        Service.call('get_attempt_audio', {
                            attemptid: attemptid,
                            page: 1,
                            perpage: 1,
                        }).then(function(response) {
                            updateEvidenceTabs(webcamtotal, screentotal, response.total || 0);
                            return null;
                        }).catch(function() {
                            return null;
                        });
                    }
                    loadImages(currentPage);

                    modal.getBody().on('click', '.close', function() {
                        $('.imgcheckbox').prop('checked', false);
                    });

                    let escapePressed = false;
                    $(document).on('keydown', function(event) {
                        if (event.key === "Escape" && !escapePressed) {
                            escapePressed = true;

                            if ($('.lb-container').css('display') === 'block' &&
                                    typeof lightbox !== 'undefined' && lightbox.end) {
                                // eslint-disable-next-line no-undef
                                lightbox.end();
                            }
                            if (typeof modal !== 'undefined' && modal.isVisible()) {
                                modal.hide();
                            }
                            setTimeout(() => {
                                escapePressed = false;
                            }, 50);
                            event.stopPropagation();
                            $('.imgcheckbox').prop('checked', false); // Reset checkbox.
                        }
                    });
                    return undefined;
                }).catch(function() {
                    // Error logging disabled.
                });
            });

            $('#attemptsreporttable, #attemptoverviewtable').on('click', '.proctoridentity', function(event) {
                event.preventDefault();
                Service.call('get_identity', {
                    attemptid: $(this).data('attemptid'),
                    userid: $(this).data('userid'),
                    quizid: $(this).data('quizid')
                }).then(function(response) {
                        var residentity = JSON.parse(JSON.stringify(response));
                        if (residentity.success) {
                            window.open(residentity.url, "_blank");
                        } else {
                            return ModalFactory.create({
                                type: ModalFactory.types.DEFAULT,
                                body: residentity.message,
                            }).then(function(modal) {
                                modal.getRoot().on(ModalEvents.hidden, modal.destroy.bind(modal));
                                modal.show();
                                return null;
                            }).catch(function() {
                                // Error logging disabled.
                            });
                        }
                        return true;
                }).catch(function() {
                    return null;
                });
            });

            // Handle click on device info icon to display device name in modal
            $(document).on('click', '.device-info-icon', function(event) {
                event.preventDefault();
                event.stopPropagation();
                var deviceinfo = $(this).attr('data-deviceinfo') || $(this).data('deviceinfo');
                if (deviceinfo) {
                    // Escape device info to prevent XSS, then show each labelled part on its own line.
                    var escapedDeviceInfo = $('<div>').text(String(deviceinfo)).html();
                    var parts = escapedDeviceInfo.split(/\s+\|\s+/);
                    var inner;
                    if (parts.length > 1) {
                        inner = '<ul class="device-info-list">' + parts.map(function(part) {
                            return '<li>' + part + '</li>';
                        }).join('') + '</ul>';
                    } else {
                        inner = '<p>' + escapedDeviceInfo + '</p>';
                    }
                    return ModalFactory.create({
                        type: ModalFactory.types.DEFAULT,
                        body: '<div class="device-info-content">' + inner + '</div>',
                        title: 'Device Information',
                    }).then(function(modal) {
                        modal.getRoot().on(ModalEvents.hidden, modal.destroy.bind(modal));
                        modal.show();
                        return null;
                    }).catch(function() {
                        // Error logging disabled.
                    });
                }
                return undefined;
            });

            $('#attemptsreporttable, #attemptoverviewtable').on('click', '.generate', function(event) {
                event.preventDefault();

                const attemptid = $(this).data('attemptid');
                const quizid = $(this).data('quizid');
                const userid = $(this).data('userid');
                const url = pluginUrl('userreport.php', {
                    attemptid: attemptid,
                    quizid: quizid,
                    userid: userid,
                    username: $(this).data('username')
                });

                window.open(url, '_blank');
            });

            // Handle alerts modal.
            $(document).on('click', '.alert-icon', function(event) {
                event.preventDefault();
                event.stopPropagation();

                var $icon = $(this);
                var alertsDataJson = $icon.attr('data-alerts');

                if (!alertsDataJson) {
                    return;
                }

                var alertsData;
                try {
                    alertsData = JSON.parse(alertsDataJson);
                } catch (e) {
                    // Show error notification without blocking.
                    str.get_string('error', 'moodle').catch(function() {
                        return 'Error parsing alerts data';
                    }).then(function(errorMsg) {
                        notification.addNotification({
                            message: errorMsg,
                            type: 'error'
                        });
                        return undefined;
                    }).catch(function() {
                        // Error logging disabled.
                    });
                    return;
                }

                /**
                 * Show error notification for alerts loading failure.
                 * @return {Promise} Promise that resolves when notification is shown
                 */
                function showAlertsError() {
                    return str.get_string('error', 'moodle')
                        .then(function(errorMsg) {
                            notification.addNotification({
                                message: errorMsg,
                                type: 'error'
                            });
                            return undefined;
                        })
                        .catch(function() {
                            notification.addNotification({
                                message: 'Error loading alerts',
                                type: 'error'
                            });
                            return undefined;
                        });
                }

                Promise.all([
                    str.get_string('alerts', 'quizaccess_quizproctoring'),
                    str.get_string('close', 'moodle')
                ]).then(function(strings) {
                    var alertTitle = strings[0];
                    var closeLabel = strings[1];

                    /**
                     * Escape HTML to prevent XSS attacks.
                     *
                     * @param {string} text Text to escape
                     * @return {string} Escaped text
                     */
                    function escapeHtml(text) {
                        if (!text) {
                            return '';
                        }
                        return String(text)
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#039;');
                    }

                    /**
                     * Build alert row HTML.
                     *
                     * @param {Object} alert Alert object with message, time, and teacher
                     * @return {string} HTML string for alert row
                     */
                    function buildAlertRow(alert) {
                        var message = escapeHtml(alert.message || '');
                        var time = escapeHtml(alert.time || '');
                        var teacher = escapeHtml(alert.teacher || '');

                        var teacherHtml = '';
                        if (teacher) {
                            teacherHtml = '<div class="alert-teacher">' +
                                '<strong>' + teacher + '</strong>' +
                                '</div>';
                        }

                        return '<div class="alert-row">' +
                            teacherHtml +
                            '<div class="alert-content">' +
                            '<div class="alert-message">' + message + '</div>' +
                            '<div class="alert-time">' + time + '</div>' +
                            '</div>' +
                            '</div>';
                    }

                    /**
                     * Build modal HTML.
                     *
                     * @param {string} title Modal title
                     * @param {Array} alerts Array of alert objects
                     * @return {string} Complete modal HTML
                     */
                    function buildModalHtml(title, alerts) {
                        var bodyContent = '';
                        if (alerts && alerts.length > 0) {
                            alerts.forEach(function(alert) {
                                bodyContent += buildAlertRow(alert);
                            });
                        } else {
                            bodyContent = '<p class="no-alerts">No alerts found</p>';
                        }

                        return '<div id="alertsModal" class="alerts-modal">' +
                            '<div class="alerts-modal-content">' +
                            '<div class="alerts-modal-header">' +
                            '<h4 class="alerts-modal-title">' + escapeHtml(title) + '</h4>' +
                            '<button type="button" class="alerts-close" aria-label="' + escapeHtml(closeLabel) + '">' +
                            '<span aria-hidden="true">&times;</span>' +
                            '</button>' +
                            '</div>' +
                            '<div class="alerts-modal-body">' + bodyContent + '</div>' +
                            '</div>' +
                            '</div>';
                    }

                    /**
                     * Close alerts modal and clean up event listeners.
                     */
                    function closeAlertsModal() {
                        var modalElement = $('#alertsModal');
                        if (modalElement.length > 0) {
                            modalElement.removeClass('show');
                            setTimeout(function() {
                                modalElement.remove();
                                $(document).off('keydown.alertsModal');
                            }, 300);
                        }
                    }

                    // Remove existing modal if any.
                    var existingModal = $('#alertsModal');
                    if (existingModal.length > 0) {
                        existingModal.remove();
                        $(document).off('keydown.alertsModal');
                    }

                    // Build and add modal to body.
                    var modalHtml = buildModalHtml(alertTitle, alertsData);
                    $('body').append(modalHtml);

                    // Show modal with animation.
                    var modal = $('#alertsModal');
                    setTimeout(function() {
                        modal.addClass('show');
                    }, 10);

                    // Close handlers.
                    modal.on('click', '.alerts-close', function() {
                        closeAlertsModal();
                    });

                    // Close on backdrop click.
                    modal.on('click', function(e) {
                        if ($(e.target).is('#alertsModal')) {
                            closeAlertsModal();
                        }
                    });

                    // Close on Escape key.
                    $(document).on('keydown.alertsModal', function(e) {
                        if (e.key === 'Escape' && modal.is(':visible')) {
                            closeAlertsModal();
                        }
                    });

                    return undefined;
                }).catch(function() {
                    // Handle error by showing notification.
                    return showAlertsError();
                });
            });

            $('#attemptsreporttable, #attemptoverviewtable').on('click', '.eyetoggle', function(event) {
                event.preventDefault();
                event.stopPropagation();

                const $checkbox = $(this).find('input[type="checkbox"]');
                const currentState = $checkbox.is(':checked');

                const $toggle = $(this);
                const cmid = $toggle.data('cmid');
                const attemptid = $toggle.data('attemptid');
                const userid = $toggle.data('userid');
                const useremail = $toggle.data('useremail');
                const action = $toggle.data('action');

                setTimeout(function() {
                    $checkbox.prop('checked', currentState);
                }, 0);

                /**
                 * Show error notification for eye toggle operation
                 * @return {Promise} Promise that resolves when notification is shown
                 */
                function showEyeToggleError() {
                    return str.get_string('eyeofferror', 'quizaccess_quizproctoring')
                        .then(function(text) {
                            notification.addNotification({
                                message: text,
                                type: 'error'
                            });
                            return undefined;
                        })
                        .catch(function() {
                            notification.addNotification({
                                message: 'Error occurred',
                                type: 'error'
                            });
                            return undefined;
                        });
                }

                /**
                 * Handle the AJAX toggle action
                 * @param {string} setGlobalValue The value for setglobal parameter
                 */
                function handleToggleAction(setGlobalValue) {
                    Service.call('set_eye_tracking', {
                        cmid: cmid,
                        attemptid: attemptid,
                        userid: userid,
                        action: action,
                        setglobal: setGlobalValue
                    }).then(function(response) {
                            if (response.success) {
                                if (typeof window.attemptsReportTable !== 'undefined' &&
                                    window.attemptsReportTable &&
                                    typeof window.attemptsReportTable.ajax !== 'undefined' &&
                                    typeof window.attemptsReportTable.ajax.reload === 'function') {
                                    window.attemptsReportTable.ajax.reload(null, false);
                                } else {
                                    window.location.reload();
                                }
                            }
                            return null;
                        }).catch(showEyeToggleError);
                }

                /**
                 * Show confirmation dialog with checkbox
                 * @param {boolean} checkboxChecked Whether checkbox should be checked
                 */
                function showConfirmationDialog(checkboxChecked) {
                    const messageKey = action === 'disable' ? 'disableeyetrackingmessage' : 'enableeyetrackingmessage';
                    Promise.all([
                        str.get_string(messageKey, 'quizaccess_quizproctoring', useremail),
                        str.get_string('disableeyetrackingallquizzes', 'quizaccess_quizproctoring'),
                        str.get_string('yes', 'moodle'),
                        str.get_string('cancel', 'moodle')
                    ]).then(function(strings) {
                        const message = strings[0];
                        const checkboxText = strings[1];
                        const confirmLabel = strings[2];
                        const cancelLabel = strings[3];

                        const checkboxHtml = `
                            <div style="margin-top: 15px;">
                                <input type="checkbox" id="eyetrackingglobal" ${checkboxChecked ?
                                    'checked' : ''} />
                                <label for="eyetrackingglobal" style="margin-left: 5px;">
                                    ${checkboxText}
                                </label>
                            </div>
                        `;

                        notification.confirm(
                            '',
                            message + checkboxHtml,
                            confirmLabel,
                            cancelLabel,
                            function() {
                                const setGlobal = $('#eyetrackingglobal').is(':checked') ? 1 : 0;
                                handleToggleAction(setGlobal);
                            },
                            function() {
                                return;
                            }
                        );
                        return undefined;
                    }).catch(function() {
                        notification.addNotification({
                            message: 'Error loading confirmation dialog',
                            type: 'error'
                        });
                        return undefined;
                    });
                }

                // Get global preference to determine if checkbox should be checked.
                Service.call('set_eye_tracking', {
                    cmid: cmid,
                    attemptid: attemptid,
                    userid: userid,
                    action: 'getpreference'
                }).then(function(prefResponse) {
                        const hasGlobalPref = (prefResponse.globalpreference !== null &&
                                             prefResponse.globalpreference !== undefined);
                        const checkboxChecked = hasGlobalPref;
                        showConfirmationDialog(checkboxChecked);
                        return null;
                    }).catch(function() {
                        showConfirmationDialog(false);
                    });
            });
        }
    };
});
