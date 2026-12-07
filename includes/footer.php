        </main>

        <footer class="app-footer no-print">
            <span><?= e(app_config()['institute_name']) ?></span>
            <span>PHP + MySQL PDO &middot; Currency: <?= e(app_config()['currency_symbol']) ?></span>
        </footer>
    </div>
</div>
<script>
window.IMS_CURRENCY = <?= json_encode(app_config()['currency_symbol'] ?? '₹') ?>;
</script>
<script src="assets/js/app.js"></script>
</body>
</html>
