<?php
/**
 * Shared bottom part of every logged-in page. Closes what header.php opened.
 */
?>
        </main>

        <footer class="app-footer">
            &copy; <?= date('Y') ?> <?= e(APP_NAME) ?> &middot; Faculty of Computing
        </footer>
    </div><!-- /.app-main -->
</div><!-- /.app -->
<script src="<?= e(asset('assets/js/script.js')) ?>"></script>
</body>
</html>
