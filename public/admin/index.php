<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';

AdminAuth::requireLogin();
$admin = AdminAuth::admin();

$pdo = Database::getConnection();

// Fixed queries with no user input
$totalCustomers    = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status <> 'deleted'")->fetchColumn();
$verifiedCustomers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status <> 'deleted' AND email_verified_at IS NOT NULL")->fetchColumn();

$activity = AuditLog::recent(10);

$pageTitle = 'Dashboard';
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <h1>Dashboard</h1>
        <p class="subtitle">
            Signed in as <?php echo e($admin['full_name']); ?>
            (<?php echo e(ucwords(str_replace('_', ' ', $admin['role']))); ?>)
        </p>

        <div class="stat-grid">
            <div class="stat">
                <div class="stat-label">Customers</div>
                <div class="stat-value"><?php echo e((string) $totalCustomers); ?></div>
            </div>
            <div class="stat">
                <div class="stat-label">Verified customers</div>
                <div class="stat-value"><?php echo e((string) $verifiedCustomers); ?></div>
            </div>
            <div class="stat">
                <div class="stat-label">Products</div>
                <div class="stat-value">&mdash;</div>
            </div>
            <div class="stat">
                <div class="stat-label">Revenue</div>
                <div class="stat-value">&mdash;</div>
            </div>
        </div>

        <h2>Recent admin activity</h2>

        <?php if (!$activity): ?>
            <div class="empty-state">No activity recorded yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th><th>IP</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activity as $row): ?>
                            <tr>
                                <td><?php echo e(date('j M Y, g:i A', strtotime((string) $row['created_at']))); ?></td>
                                <td><?php echo e((string) ($row['full_name'] ?? 'Unknown')); ?></td>
                                <td><?php echo e($row['action']); ?></td>
                                <td><?php echo e((string) $row['description']); ?></td>
                                <td><?php echo e($row['ip_address']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>