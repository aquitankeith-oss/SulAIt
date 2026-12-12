<?php
/**
 * SulAIt! - includes/footer.php
 *
 * RESPONSIBILITY: closes <main>, prints the page footer, and loads
 * Bootstrap's JavaScript and our own assets/js/app.js?v=20261211-sidebar.
 * Opened by includes/header.php.
 */
?>
</main>

<footer class="footer-sulait mt-auto">
    <div class="container text-center small text-muted">
        &copy; <?= e(date('Y')) ?> <?= e(APP_NAME) ?> &mdash; <?= e(APP_TAGLINE) ?>
    </div>
</footer>

<!-- Shared in-app notifications and confirmation dialog -->
<div class="system-toast-container" id="systemToastContainer" aria-live="polite" aria-relevant="additions"></div>
<div class="system-confirm-backdrop" id="systemConfirmDialog" hidden>
    <section class="system-confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="systemConfirmTitle" aria-describedby="systemConfirmMessage">
        <span class="system-confirm-icon" aria-hidden="true">?</span>
        <h2 id="systemConfirmTitle">Please confirm</h2>
        <p id="systemConfirmMessage">Are you sure you want to continue?</p>
        <div class="system-confirm-actions">
            <button type="button" class="system-confirm-cancel" id="systemConfirmCancel">Cancel</button>
            <button type="button" class="system-confirm-accept" id="systemConfirmAccept">Continue</button>
        </div>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js?v=20261211-sidebar-state')) ?>"></script>
</body>
</html>