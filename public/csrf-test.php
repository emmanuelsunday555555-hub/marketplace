<?php
require __DIR__ . '/../app/bootstrap.php';

// Handle a form submission, then redirect (so refreshing never re-submits)
if (is_post()) {
    if (Csrf::verifyRequest()) {
        $note = input_string($_POST, 'note', 100);

        if (($_POST['action'] ?? '') === 'regenerate') {
            Session::regenerate();
            flash_set('success', 'Valid token. Session ID was regenerated.');
        } else {
            flash_set('success', 'Valid token accepted. You typed: ' . $note);
        }
    } else {
        flash_set('error', 'Request REJECTED: invalid or missing security token.');
    }
    redirect('csrf-test.php');
}

$messages = flash_get_all();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Security Test</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; max-width: 480px; margin: auto; }
        .box { border: 1px solid #ccc; border-radius: 8px; padding: 14px; margin: 14px 0; }
        .success { background: #e6f7e9; border-color: #7cc98a; }
        .error { background: #fee; border-color: #f99; }
        input[type=text] { width: 100%; padding: 10px; box-sizing: border-box; margin: 6px 0; }
        button { padding: 10px 14px; margin: 4px 4px 0 0; }
    </style>
</head>
<body>
    <h2>Security Test</h2>
    <p>Session ID starts with: <strong><?php echo e(substr(session_id(), 0, 8)); ?></strong></p>

    <?php foreach ($messages as $m): ?>
        <div class="box <?php echo e($m['type']); ?>"><?php echo e($m['message']); ?></div>
    <?php endforeach; ?>

    <div class="box">
        <strong>Test A: real form (valid token)</strong>
        <form method="post">
            <?php echo Csrf::field(); ?>
            <input type="text" name="note" placeholder="Type anything, try: &lt;b&gt;hi&lt;/b&gt;">
            <button type="submit" name="action" value="submit">Submit</button>
            <button type="submit" name="action" value="regenerate">Submit + regenerate session ID</button>
        </form>
    </div>

    <div class="box">
        <strong>Test B: attacker form (fake token)</strong>
        <form method="post">
            <input type="hidden" name="csrf_token" value="this-is-a-fake-token">
            <button type="submit">Submit with fake token</button>
        </form>
    </div>
</body>
</html>