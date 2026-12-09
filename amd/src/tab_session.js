define(['quizaccess_quizproctoring/service'], function(Service) {

    /**
     * Record how long the student is away from the quiz tab, and which question
     * they leave and return on. Answer changes are read later from the attempt.
     *
     * @param {number} cmid Course module id
     * @param {number} attemptid Attempt id
     */
    var init = function(cmid, attemptid) {
        if (!cmid || !attemptid || window.quizaccessQuizproctoringTabSession) {
            return;
        }
        if (!/\/mod\/quiz\/attempt\.php/i.test(window.location.href)) {
            return;
        }
        window.quizaccessQuizproctoringTabSession = true;

        var finishing = false;
        var away = false;
        var chain = Promise.resolve();
        var last = {page: 0, slot: 0, questionlabel: ''};

        /**
         * Question and page currently on screen.
         *
         * @return {{page: number, slot: number, questionlabel: string}}
         */
        var currentQuestion = function() {
            var page = 0;
            try {
                page = parseInt(new URLSearchParams(window.location.search).get('page') || '0', 10) || 0;
            } catch (e) {
                page = 0;
            }
            var slot = 0;
            var label = '';
            var question = null;
            try {
                if (document.activeElement && document.activeElement.closest) {
                    question = document.activeElement.closest('.que');
                }
            } catch (err) {
                question = null;
            }
            if (!question) {
                question = document.querySelector('#responseform .que, .que');
            }
            if (question) {
                var idMatch = (question.id || '').match(/question-\d+-(\d+)/);
                if (idMatch) {
                    slot = parseInt(idMatch[1], 10) || 0;
                }
                var qno = question.querySelector('.qno');
                if (qno && qno.textContent) {
                    label = 'Q' + qno.textContent.trim();
                }
            }
            if (!slot || !label) {
                var currentNav = document.querySelector('.qnbutton.thispage, .qnbutton.current');
                if (currentNav) {
                    var navMatch = (currentNav.textContent || '').match(/(\d+)/);
                    if (!slot && navMatch) {
                        slot = parseInt(navMatch[1], 10) || 0;
                    }
                    if (!label) {
                        label = slot ? ('Q' + slot) : (currentNav.textContent || '').trim();
                    }
                }
            }
            if (!label && slot) {
                label = 'Q' + slot;
            }
            return {page: page, slot: slot, questionlabel: label};
        };

        var remember = function() {
            var ctx = currentQuestion();
            if (ctx.slot || ctx.questionlabel) {
                last = ctx;
            }
        };

        /**
         * Context for this leave or return. Leaving often clears focus.
         *
         * @param {string} action leave or return
         * @return {{page: number, slot: number, questionlabel: string}}
         */
        var contextFor = function(action) {
            var ctx = currentQuestion();
            if (action === 'leave') {
                if (!ctx.slot && last.slot) {
                    ctx.slot = last.slot;
                }
                if (!ctx.questionlabel && last.questionlabel) {
                    ctx.questionlabel = last.questionlabel;
                }
                if (!ctx.slot && !ctx.questionlabel && last.page >= 0) {
                    ctx.page = last.page;
                }
            }
            return ctx;
        };

        var send = function(action) {
            if (action === 'leave' && finishing) {
                return Promise.resolve(null);
            }
            var ctx = contextFor(action);
            return Service.call('record_tab_session', {
                cmid: cmid,
                attemptid: attemptid,
                action: action,
                page: ctx.page,
                slot: ctx.slot,
                label: ctx.questionlabel || ''
            }).catch(function() {
                return null;
            });
        };

        /**
         * Push the current choice to Moodle before the student leaves.
         *
         * Quiz autosave waits ~60s after a change. A normal tab switch happens
         * much sooner, so the selected answer is often not stored yet and a
         * later change cannot corroborate the leave. Flush now; ignore failures.
         *
         * @return {void}
         */
        var flushQuizAutosave = function() {
            try {
                if (window.M && M.mod_quiz && M.mod_quiz.autosave &&
                        typeof M.mod_quiz.autosave.save_changes === 'function') {
                    M.mod_quiz.autosave.save_changes();
                }
            } catch (e) {
                return;
            }
        };

        /**
         * Next/Previous/finish save via processattempt, not autosave.ajax.
         * Cancel any pending or in-flight autosave so it cannot race that POST.
         *
         * @return {void}
         */
        var stopQuizAutosave = function() {
            try {
                if (window.M && M.mod_quiz && M.mod_quiz.autosave &&
                        typeof M.mod_quiz.autosave.stop_autosaving === 'function') {
                    M.mod_quiz.autosave.stop_autosaving();
                }
            } catch (e) {
                return;
            }
        };

        /**
         * Mark navigation so leave is not recorded during the audio-flush delay
         * before processattempt, and stop autosave that would race that submit.
         *
         * @return {void}
         */
        var markNavigating = function() {
            finishing = true;
            stopQuizAutosave();
        };

        remember();
        document.addEventListener('focusin', remember, true);
        document.addEventListener('click', remember, true);
        document.addEventListener('change', remember, true);

        document.addEventListener('visibilitychange', function() {
            if (finishing) {
                return;
            }
            if (document.visibilityState === 'hidden') {
                if (away) {
                    return;
                }
                away = true;
                remember();
                // Save the selected answer now — do not wait for the 60s delay.
                flushQuizAutosave();
                chain = chain.then(function() {
                    return send('leave');
                });
                return;
            }
            if (!away) {
                return;
            }
            away = false;
            remember();
            chain = chain.then(function() {
                return send('return');
            });
        });

        var form = document.getElementById('responseform');
        if (form) {
            form.addEventListener('submit', function() {
                markNavigating();
            }, true);
        }
        document.addEventListener('click', function(e) {
            var target = e.target;
            if (!target || !target.closest) {
                return;
            }
            var link = target.closest('a');
            if (link && link.href &&
                    /summary|processattempt|finishattempt|\/mod\/quiz\/(summary|processattempt)/i.test(link.href)) {
                markNavigating();
                return;
            }
            // audiorecord may stopImmediatePropagation on submit, so catch Next/
            // Previous on click — before the delayed processattempt POST.
            var btn = target.closest('button, input[type="submit"]');
            if (btn && /^(next|previous|back|finishattempt)$/i.test(btn.name || '')) {
                markNavigating();
            }
        }, true);
    };

    return {init: init};
});
