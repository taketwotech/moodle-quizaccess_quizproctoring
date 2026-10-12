define(['core/ajax'], function(Ajax) {
    return {
        /**
         * Call one plugin external function through core/ajax.
         *
         * The session key and the error envelope belong to that service.
         *
         * @param {string} methodname Short name, without the component prefix
         * @param {Object} args Arguments declared by the external function
         * @param {number} [timeout] Request timeout in seconds
         * @return {Promise}
         */
        call: function(methodname, args, timeout) {
            return Ajax.call([{
                methodname: 'quizaccess_quizproctoring_' + methodname,
                args: args || {}
            }], true, true, false, timeout || 0)[0];
        }
    };
});
