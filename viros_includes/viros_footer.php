    <!-- ERP Footer Component -->
    <footer class="erp-footer">
        &copy; <?= date('Y') ?> <a href="https://virosentrepreneurs.com" target="_blank" rel="noopener noreferrer" style="color:inherit;text-decoration:none;"><strong><em>Viros Entrepreneurs IT Solutions Pvt. Ltd.</em></strong></a> All rights reserved.
    </footer>

    </div> <!-- End .erp-main -->
    </div> <!-- End .erp-container -->

    <script src="viros_js/viros_toast.js?v=<?= filemtime(__DIR__ . '/../viros_js/viros_toast.js') ?>"></script>
    <script src="viros_js/viros_dropdown.js?v=<?= filemtime(__DIR__ . '/../viros_js/viros_dropdown.js') ?>"></script>
    <script src="viros_js/viros_table_filters.js?v=<?= filemtime(__DIR__ . '/../viros_js/viros_table_filters.js') ?>"></script>
    <script src="viros_js/viros_dashboard.js?v=<?= filemtime(__DIR__ . '/../viros_js/viros_dashboard.js') ?>"></script>
    <?php if (!empty($extra_js)): ?>
        <?php foreach ((array)$extra_js as $js_file): ?>
            <script src="<?= htmlspecialchars($js_file) ?>?v=<?= file_exists(__DIR__ . '/../' . $js_file) ? filemtime(__DIR__ . '/../' . $js_file) : time() ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
