<?php
require __DIR__ . '/../app/bootstrap.php';

// Demo of a slow "payment-like" request, to test the double-tap lock
if (is_post()) {
    Csrf::requireValid();
    usleep(1500000); // pretend the server needs 1.5 seconds

    Session::set('demo_count', (int) Session::get('demo_count', 0) + 1);
    flash_set('success', 'Request processed. Total processed so far: ' . Session::get('demo_count'));
    redirect('ui-demo.php');
}

$pageTitle = 'UI Demo';
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="section">
    <div class="container">
        <h2>Buttons</h2>
        <p>
            <a class="btn btn-primary" href="#">Primary</a>
            <a class="btn btn-outline" href="#">Outline</a>
            <a class="btn btn-ghost" href="#">Ghost</a>
        </p>

        <h2>Messages</h2>
        <div class="alert alert-success">Success message</div>
        <div class="alert alert-error">Error message</div>
        <div class="alert alert-info">Info message</div>
        <div class="alert alert-warning">Warning message</div>

        <h2>Loading animations</h2>
        <p><span class="spinner"></span></p>
        <div class="grid grid-3">
            <div class="card">
                <div class="skeleton skeleton-img"></div>
                <div class="skeleton skeleton-line"></div>
                <div class="skeleton skeleton-line short"></div>
            </div>
            <div class="card">
                <div class="skeleton skeleton-img"></div>
                <div class="skeleton skeleton-line"></div>
                <div class="skeleton skeleton-line short"></div>
            </div>
            <div class="card">
                <div class="skeleton skeleton-img"></div>
                <div class="skeleton skeleton-line"></div>
                <div class="skeleton skeleton-line short"></div>
            </div>
        </div>

        <h2 style="margin-top:28px;">Form field</h2>
        <div class="field">
            <label for="demo-email">Email address</label>
            <input type="email" id="demo-email" placeholder="you@example.com">
            <div class="help">This is how helper text looks.</div>
        </div>

        <h2>Double-tap test</h2>
        <p class="muted">Tap the button several times quickly. The counter must go up by exactly 1.</p>
        <p>Processed so far: <strong><?php echo e((string) Session::get('demo_count', 0)); ?></strong></p>
        <form method="post" data-loading>
            <?php echo Csrf::field(); ?>
            <button class="btn btn-primary" type="submit">Process payment (demo)</button>
        </form>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>