<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/VerificationService.php';

$token  = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$status = VerificationService::verify($token);

if ($status === 'expired' || $status === 'invalid') {
    http_response_code(400);
}

// Icons are fixed HTML entities written by us (safe); all other text is escaped when printed
$views = [
    'success' => [
        'icon'   => '&#9989;',
        'title'  => 'Email verified',
        'text'   => 'Your email address is confirmed and your account is now verified.',
        'button' => ['Go to homepage', ''],
    ],
    'already' => [
        'icon'   => '&#8505;&#65039;',
        'title'  => 'Already verified',
        'text'   => 'This email address was already verified. You are all set.',
        'button' => ['Go to homepage', ''],
    ],
    'expired' => [
        'icon'   => '&#9200;',
        'title'  => 'Link expired',
        'text'   => 'This verification link has expired. Request a new one and try again.',
        'button' => ['Request a new link', 'verify-notice.php'],
    ],
    'invalid' => [
        'icon'   => '&#9888;&#65039;',
        'title'  => 'Link not valid',
        'text'   => 'This link is invalid or has been replaced by a newer one. Please use the most recent email we sent you, or request a new link.',
        'button' => ['Request a new link', 'verify-notice.php'],
    ],
];

$view      = $views[$status];
$pageTitle = $view['title'];
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card text-center">
            <div class="status-icon"><?php echo $view['icon']; ?></div>
            <h1><?php echo e($view['title']); ?></h1>
            <p><?php echo e($view['text']); ?></p>
            <a class="btn btn-primary btn-block" href="<?php echo e(url($view['button'][1])); ?>"><?php echo e($view['button'][0]); ?></a>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>