<?php
/**
 * SulAIt! - includes/footer.php
 *
 * RESPONSIBILITY: closes <main> and the layout opened by includes/header.php,
 * prints the page footer, and loads Bootstrap's JavaScript and assets/js/app.js.
 */
$footerIsApp = $headerIsApp ?? (current_user() !== null);
?>
        </main>

<?php if ($footerIsApp): ?>
        <footer class="app-footer">
            <div class="d-flex flex-wrap justify-content-between gap-2" style="max-width:1280px;margin:0 auto">
                <span>&copy; <?= e(date('Y')) ?> <strong><?= e(APP_NAME) ?></strong> &mdash; Buy smarter. Waste less.</span>
                <span class="d-none d-md-inline"><?= e(APP_TAGLINE) ?></span>
            </div>
        </footer>
    </div><!-- /.app-main -->
</div><!-- /.app-shell -->
<?php else: ?>
        <p class="auth-footer-note mb-0">&copy; <?= e(date('Y')) ?> <?= e(APP_NAME) ?> &mdash; <?= e(APP_TAGLINE) ?></p>
    </div><!-- /.auth-content -->
</div><!-- /.auth-shell -->
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
