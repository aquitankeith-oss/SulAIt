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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js?v=20261211-sidebar-state')) ?>"></script>
</body>
</html>