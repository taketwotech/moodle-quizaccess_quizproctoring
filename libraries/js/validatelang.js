document.addEventListener('DOMContentLoaded', function() {
    require(['jquery'], function($) {
        const iframe = document.querySelector('.teacher-iframe-container iframe');

        if (!iframe) {
            return;
        }

        iframe.addEventListener('load', function() {
            setTimeout(() => {
                const lang = document.documentElement.getAttribute('lang') || 'en';

                iframe.contentWindow.postMessage({
                    type: 'init',
                    lang: lang
                }, '*');
            }, 2000);
        });

        window.addEventListener('message', function(event) {
            const data = event.data;

            if (data && data.type === 'proctoring-eye-status') {
                require(['quizaccess_quizproctoring/service'], function(Service) {
                    Service.call('send_alert', {
                        eyeoff: true,
                        attemptid: data.attemptid
                    }).then(function(response) {
                        if (response) {
                            iframe.contentWindow.postMessage({
                                type: 'proctoring-eye-status-response',
                                eyeoffstatus: response.eyeoffdisable,
                                attemptid: data.attemptid
                            }, '*');
                        }
                        return null;
                    }).catch(function() {
                        return null;
                    });
                });
            }
        });
    });
});
