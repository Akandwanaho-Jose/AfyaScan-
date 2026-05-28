<?php
/**
 * Common Footer Template
 * AfyaScan AI
 * Included at the bottom of every page
 */
?>
    </main>

    <footer class="main-footer">
        <div class="container">
            <div class="footer-compact footer-compact--minimal">
                <div class="footer-compact__brand">
                    <div class="footer-compact__title">AfyaScan AI</div>
                    <p class="mb-0">Patient registration, specimen tracking, microscopy review, and AI-assisted screening.</p>
                </div>

                <div class="footer-pill-group">
                    <span class="footer-pill">MRRH + MUST</span>
                    <span class="footer-pill">Screening Workflow</span>
                    <?php if (isLoggedIn()): ?>
                    <span class="footer-pill"><?= htmlspecialchars(getRoleName(getCurrentUserRole())); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="footer-bottom">
                <div class="footer-copyright">
                    <p>&copy; <?php echo date('Y'); ?> Mbarara Regional Referral Hospital.</p>
                </div>

                <div class="footer-bottom__links">
                    <a href="/AI_TB/modules/dashboard/index.php">Dashboard</a>
                    <a href="/AI_TB/modules/labelling/gallery.php">Reviewed Image Set</a>
                    <?php if (isLoggedIn()): ?>
                    <a href="/AI_TB/modules/authentication/logout.php">Logout</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </footer>

    <script src="/AI_TB/assets/js/main.js"></script>
    <script src="/AI_TB/assets/js/validation.js"></script>

    <?php if (isset($extraJS)): ?>
        <?php foreach ($extraJS as $jsFile): ?>
            <script src="<?php echo htmlspecialchars($jsFile); ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>

    <script>
    window.addEventListener('scroll', function() {
        const scrollTop = document.documentElement.scrollTop || document.body.scrollTop;
        const scrollTopBtn = document.getElementById('scrollTopBtn');

        if (scrollTopBtn) {
            scrollTopBtn.style.display = scrollTop > 300 ? 'inline-flex' : 'none';
        }
    });

    function scrollToTop() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    }
    </script>

    <button id="scrollTopBtn" onclick="scrollToTop()" style="display: none; position: fixed; bottom: 20px; right: 20px; border: none; font-size: 20px; cursor: pointer; z-index: 1000;">
        <i class="fas fa-arrow-up"></i>
    </button>
    </div>
</body>
</html>
<?php
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
