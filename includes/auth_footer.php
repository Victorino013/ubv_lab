    </section>

    <footer class="auth-footer">
        <span><?= e(APP_INSTITUTION) ?></span>
        <?php if (!APP_IS_SERVERLESS): ?>
            <a href="instalar.php"><i class="bi bi-gear" aria-hidden="true"></i> Instalador</a>
        <?php endif; ?>
    </footer>
</main>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=<?= e(APP_ASSET_VERSION) ?>"></script>
<script src="assets/js/validaciones.js?v=<?= e(APP_ASSET_VERSION) ?>"></script>
</body>
</html>
