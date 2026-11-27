</main>

<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <h4><?php echo e(APP_NAME); ?></h4>
                <p>Secure checkout, protected downloads and friendly support.</p>
            </div>
            <div>
                <h4>Explore</h4>
                <a href="<?php echo e(url('marketplace.php')); ?>">Marketplace</a>
                <a href="<?php echo e(url('faq.php')); ?>">FAQ</a>
                <a href="<?php echo e(url('support.php')); ?>">Support</a>
                <a href="<?php echo e(url('contact.php')); ?>">Contact us</a>
            </div>
            <div>
                <h4>Legal</h4>
                <a href="<?php echo e(url('terms.php')); ?>">Terms &amp; Conditions</a>
                <a href="<?php echo e(url('privacy.php')); ?>">Privacy Policy</a>
            </div>
        </div>
        <div class="footer-bottom">
            &copy; <?php echo e(date('Y')); ?> <?php echo e(APP_NAME); ?>. All rights reserved.
        </div>
    </div>
</footer>

<script src="<?php echo e(url('assets/js/app.js?v=' . $assetVersion)); ?>" defer></script>
</body>
</html>