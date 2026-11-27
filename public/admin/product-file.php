<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/ProductFileService.php';
require BASE_PATH . '/app/services/DownloadService.php';

// 1. Who is asking? Only logged-in admins with the right role.
AdminAuth::requireRole(['super_admin', 'admin']);

// 2. Which file? The database decides, never the browser.
$rawId = $_GET['id'] ?? '';
$id    = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;
$file  = $id > 0 ? ProductFileService::find($id) : null;
$path  = $file ? ProductFileService::pathFor($file) : null;

if (!$file || $path === null) {
    http_response_code(404);
    exit('File not found.');
}

// 3. Record it, then send it
AuditLog::record(AdminAuth::id(), 'product.file_download', 'product', (int) $file['product_id'], 'Downloaded file "' . $file['original_name'] . '"');

DownloadService::send($path, $file['original_name']);