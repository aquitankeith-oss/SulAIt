/* ==========================================================
   SulAIt! - assets/js/app.js
   Phase 3: small helpers used by every page.
   (Server-side PHP validation is the real protection;
    this file only improves convenience.)
   ========================================================== */

(function () {
    'use strict';

    /* 1. SYSTEM CONFIRMATIONS
       Forms/buttons with data-confirm use SulAIt's own dialog instead of
       the browser's native confirmation popup. */
    var confirmDialog = document.getElementById('systemConfirmDialog');
    var confirmMessage = document.getElementById('systemConfirmMessage');
    var confirmAccept = document.getElementById('systemConfirmAccept');
    var confirmCancel = document.getElementById('systemConfirmCancel');
    var pendingConfirm = null;
    var previousFocus = null;

    function askForConfirmation(message) {
        if (!confirmDialog) {
            return Promise.resolve(false);
        }

        previousFocus = document.activeElement;
        confirmMessage.textContent = message;
        confirmDialog.hidden = false;
        document.body.classList.add('system-dialog-open');

        window.requestAnimationFrame(function () {
            confirmDialog.classList.add('is-visible');
            confirmCancel.focus();
        });

        return new Promise(function (resolve) {
            pendingConfirm = resolve;
        });
    }

    function closeConfirmation(confirmed) {
        if (!pendingConfirm) return;

        var resolve = pendingConfirm;
        pendingConfirm = null;
        confirmDialog.classList.remove('is-visible');
        document.body.classList.remove('system-dialog-open');

        window.setTimeout(function () {
            confirmDialog.hidden = true;
            if (previousFocus && typeof previousFocus.focus === 'function') {
                previousFocus.focus();
            }
        }, 160);

        resolve(confirmed);
    }

    if (confirmAccept) {
        confirmAccept.addEventListener('click', function () {
            closeConfirmation(true);
        });
    }
    if (confirmCancel) {
        confirmCancel.addEventListener('click', function () {
            closeConfirmation(false);
        });
    }
    if (confirmDialog) {
        confirmDialog.addEventListener('click', function (event) {
            if (event.target === confirmDialog) closeConfirmation(false);
        });
    }

    /* 2. SYSTEM NOTIFICATIONS
       Also route any existing alert(message) calls into a designed in-app
       notification so no browser-native alert popup is shown. */
    function showSystemAlert(message, type) {
        var container = document.getElementById('systemToastContainer');
        if (!container) return;

        var safeType = ['success', 'danger', 'warning', 'info'].indexOf(type) !== -1 ? type : 'info';
        var titles = { success: 'Success', danger: 'Something went wrong', warning: 'Please note', info: 'Information' };
        var icons = { success: '✓', danger: '!', warning: '!', info: 'i' };
        var toast = document.createElement('div');
        toast.className = 'system-toast system-toast--' + safeType;
        toast.setAttribute('role', safeType === 'danger' ? 'alert' : 'status');
        toast.innerHTML = '<span class="system-toast__icon" aria-hidden="true">' + icons[safeType] + '</span>'
            + '<span class="system-toast__content"><strong></strong><span></span></span>'
            + '<button type="button" class="system-toast__close" aria-label="Dismiss notification">&times;</button>';

        toast.querySelector('.system-toast__content strong').textContent = titles[safeType];
        toast.querySelector('.system-toast__content span').textContent = String(message);
        toast.querySelector('.system-toast__close').addEventListener('click', function () {
            toast.remove();
        });
        container.appendChild(toast);

        window.setTimeout(function () {
            if (toast.parentNode) toast.remove();
        }, 6000);
    }

    window.alert = function (message) {
        showSystemAlert(message, 'info');
    };

    /* 3. CONFIRM FORM SUBMISSION
       A cancelled confirmation stops the request. Confirmed forms are
       submitted once more through requestSubmit(), preserving validation. */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var submitter = event.submitter;
        var message = (submitter && submitter.dataset.confirm) || form.dataset.confirm;

        if (message && form.dataset.confirmed !== 'true') {
            event.preventDefault();
            askForConfirmation(message).then(function (confirmed) {
                if (!confirmed) return;
                form.dataset.confirmed = 'true';
                if (submitter && submitter.form === form) {
                    form.requestSubmit(submitter);
                } else {
                    form.requestSubmit();
                }
            });
            return;
        }

        /* 4. PREVENT DOUBLE SUBMISSION */
        if (form.hasAttribute('data-single-submit')) {
            window.setTimeout(function () {
                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                    button.disabled = true;
                });
            }, 0);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && pendingConfirm) closeConfirmation(false);
    });

    /* Re-enable buttons if the user returns with the browser's Back button */
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            document.querySelectorAll('form[data-single-submit] button[type="submit"]').forEach(function (button) {
                button.disabled = false;
            });
        }
    });

    /* 5. DISMISS SYSTEM ALERTS
       Success, info and warning messages close after 6 seconds.
       Error messages remain until the user dismisses them. */
    document.addEventListener('click', function (event) {
        var closeButton = event.target.closest('[data-system-alert-close]');
        if (closeButton) {
            var alertBox = closeButton.closest('.system-alert');
            if (alertBox) alertBox.remove();
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.system-alert[data-auto-dismiss]').forEach(function (alertBox) {
            if (alertBox.classList.contains('system-alert--danger')) return;
            window.setTimeout(function () {
                if (document.body.contains(alertBox)) alertBox.remove();
            }, 6000);
        });
    });


/* 4. SIGNED-IN SIDEBAR
       Desktop: collapse to an icon rail. Mobile: open as a slide-in drawer. */
    document.addEventListener('DOMContentLoaded', function () {
        var page = document.body;
        var sidebar = document.getElementById('appSidebar');
        var desktopToggle = document.getElementById('sidebarToggle');
        var mobileToggle = document.getElementById('mobileSidebarToggle');
        var backdrop = document.getElementById('sidebarBackdrop');

        if (!sidebar) {
            return;
        }

        function setMobileOpen(open) {
            page.classList.toggle('sidebar-open', open);
            if (mobileToggle) {
                mobileToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                mobileToggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
            }
        }

        if (desktopToggle) {
            desktopToggle.addEventListener('click', function () {
                var collapsed = page.classList.toggle('sidebar-collapsed');
                try {
                    localStorage.setItem('sulaitSidebarCollapsed', collapsed ? 'true' : 'false');
                } catch (error) {
                    // The toggle remains usable for the current page if storage is unavailable.
                }
                desktopToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                desktopToggle.setAttribute('aria-label', collapsed ? 'Expand navigation' : 'Collapse navigation');
            });
        }

        if (mobileToggle) {
            mobileToggle.addEventListener('click', function () {
                setMobileOpen(!page.classList.contains('sidebar-open'));
            });
        }

        if (backdrop) {
            backdrop.addEventListener('click', function () {
                setMobileOpen(false);
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setMobileOpen(false);
            }
        });

        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                setMobileOpen(false);
            });
        });
    });

})();
