/* ==========================================================
   SulAIt! - assets/js/app.js
   Phase 3: small helpers used by every page.
   (Server-side PHP validation is the real protection;
    this file only improves convenience.)
   ========================================================== */

(function () {
    'use strict';

    /* 1. CONFIRM DIALOGS
       Add data-confirm="Message?" to a <form> or to its submit button.
       The form is only sent if the user clicks OK. */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var submitter = event.submitter;
        var message = (submitter && submitter.dataset.confirm) || form.dataset.confirm;

        if (message && !window.confirm(message)) {
            event.preventDefault();
            return;
        }

        /* 2. PREVENT DOUBLE SUBMISSION
           Add data-single-submit to a <form>. After the first submit, its
           buttons are disabled so a double-click cannot send it twice. */
        if (form.hasAttribute('data-single-submit')) {
            // setTimeout lets the browser read the button's value first
            window.setTimeout(function () {
                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                    button.disabled = true;
                });
            }, 0);
        }
    });

    /* Re-enable buttons if the user returns with the browser's Back button */
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            document.querySelectorAll('form[data-single-submit] button[type="submit"]').forEach(function (button) {
                button.disabled = false;
            });
        }
    });

    /* 3. AUTO-DISMISS FLASH MESSAGES
       Success, info and warning alerts close after 6 seconds.
       Error (red) alerts stay until the user closes them. */
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.alert[data-auto-dismiss]').forEach(function (alertBox) {
            if (alertBox.classList.contains('alert-danger')) {
                return;
            }
            window.setTimeout(function () {
                if (window.bootstrap && document.body.contains(alertBox)) {
                    window.bootstrap.Alert.getOrCreateInstance(alertBox).close();
                }
            }, 6000);
        });
    });
})();