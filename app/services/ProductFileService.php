<?php
// Product files: the actual downloadable content customers pay for.
// Files live in storage/products (outside the public folder) under random names with no extension.

class ProductFileService
{
    public const MAX_BYTES               = 36700160; // 35 MB per file (PHP's own limit must be at least this)
    public const MAX_FILES_PER_PRODUCT   = 20;
    public const MAX_UPLOADS_PER_REQUEST = 10;

    // Executables and server scripts. Refused as file names AND inside ZIP archives.
    private const BLOCKED = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar',
        'exe', 'dll', 'com', 'bat', 'cmd', 'scr', 'msi', 'msp', 'sh', 'bash', 'ps1', 'psm1',
        'vbs', 'vbe', 'wsf', 'wsh', 'jar', 'apk', 'lnk', 'hta', 'reg', 'cgi', 'pl', 'py', 'rb',
        'asp', 'aspx', 'jsp', 'htaccess',
    ];

    // Allowed extension => the real content types that are acceptable for it.
    // To allow another format later, add one line here.
    private static function types(): array
    {
        $ole = [
            'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint',
            'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage',
        ];
        $zip = ['application/zip', 'application/x-zip-compressed'];

        return [
            'pdf'  => ['application/pdf'],
            'txt'  => ['text/plain'],
            'csv'  => ['text/plain', 'text/csv', 'application/csv'],
            'rtf'  => ['text/rtf', 'application/rtf', 'text/plain'],
            'doc'  => $ole,
            'xls'  => $ole,
            'ppt'  => $ole,
            'docx' => array_merge(['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $zip),
            'xlsx' => array_merge(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], $zip),
            'pptx' => array_merge(['application/vnd.openxmlformats-officedocument.presentationml.presentation'], $zip),
            'odt'  => array_merge(['application/vnd.oasis.opendocument.text'], $zip),
            'ods'  => array_merge(['application/vnd.oasis.opendocument.spreadsheet'], $zip),
            'epub' => array_merge(['application/epub+zip'], $zip),
            'zip'  => $zip,
        ];
    }

    // Formats that are really ZIP archives inside
    private static function zipBased(): array
    {
        return ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'epub', 'zip'];
    }

    public static function allowedExtensions(): array
    {
        return array_keys(self::types());
    }

    // Turns PHP's awkward multi-file $_FILES layout into a simple list (skipping empty slots)
    public static function normalizeUploads($files): array
    {
        $list = [];

        if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
            return $list;
        }

        foreach ($files['name'] as $i => $name) {
            $error = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;

            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $list[] = [
                'name'     => is_string($name) ? $name : '',
                'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
                'error'    => (int) $error,
                'size'     => (int) ($files['size'][$i] ?? 0),
            ];
        }

        return $list;
    }

    // Checks one uploaded file and stores it. Returns ['ok' => bool, 'error' => string|null, 'file' => array|null]
    public static function add(int $productId, array $upload): array
    {
        $code = $upload['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return self::fail('The file is larger than the server allows.');
        }
        if ($code !== UPLOAD_ERR_OK) {
            return self::fail('The file could not be uploaded. Please try again.');
        }

        $tmp = (string) ($upload['tmp_name'] ?? '');

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return self::fail('The file could not be uploaded. Please try again.');
        }

        $size = filesize($tmp);

        if ($size === false || $size < 1) {
            return self::fail('The file is empty.');
        }
        if ($size > self::MAX_BYTES) {
            return self::fail('The file is too large. The maximum is ' . self::formatSize(self::MAX_BYTES) . '.');
        }

        // 1. The NAME: allowed extension, and no dangerous extension hiding anywhere in it
        $name = self::cleanName((string) ($upload['name'] ?? ''));
        if ($name === '') {
            return self::fail('The file name is not valid.');
        }

        $parts = explode('.', strtolower($name));
        if (count($parts) < 2) {
            return self::fail('The file name must end with an extension such as .pdf.');
        }

        foreach (array_slice($parts, 1) as $segment) {
            if (in_array($segment, self::BLOCKED, true)) {
                return self::fail('This file name contains ".' . $segment . '", which is not allowed for security reasons. Please rename the file.');
            }
        }

        $extension = end($parts);
        $types     = self::types();

        if (!isset($types[$extension])) {
            return self::fail('".' . $extension . '" files are not allowed. Allowed formats: ' . strtoupper(implode(', ', array_keys($types))) . '.');
        }

        // 2. The CONTENTS: what the file really is, whatever its name says
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);

        if (!in_array($mime, $types[$extension], true)) {
            return self::fail('The contents of this file (' . $mime . ') do not match its ".' . $extension . '" name.');
        }

        if (in_array($extension, self::zipBased(), true)) {
            $zipProblem = self::checkZip($tmp, $extension === 'zip');
            if ($zipProblem !== null) {
                return self::fail($zipProblem);
            }
        }

        // 3. Store it under a random name, outside the public folder
        $directory = STORAGE_PATH . '/products';

        if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
            return self::fail('The storage folder could not be created.');
        }

        $storedName  = bin2hex(random_bytes(20)); // 40 characters, no extension
        $destination = $directory . '/' . $storedName;

        if (!move_uploaded_file($tmp, $destination)) {
            return self::fail('The file could not be saved. Please try again.');
        }
        @chmod($destination, 0640);

        try {
            $pdo = Database::getConnection();

            $next = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_files WHERE product_id = :product_id');
            $next->execute([':product_id' => $productId]);

            $stmt = $pdo->prepare(
                'INSERT INTO product_files (product_id, original_name, stored_name, extension, mime_type, file_size, sha256, sort_order)
                 VALUES (:product_id, :original_name, :stored_name, :extension, :mime_type, :file_size, :sha256, :sort_order)'
            );
            $stmt->execute([
                ':product_id'    => $productId,
                ':original_name' => $name,
                ':stored_name'   => $storedName,
                ':extension'     => $extension,
                ':mime_type'     => mb_substr($mime, 0, 100, 'UTF-8'),
                ':file_size'     => $size,
                ':sha256'        => hash_file('sha256', $destination),
                ':sort_order'    => (int) $next->fetchColumn(),
            ]);

            return ['ok' => true, 'error' => null, 'file' => ['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'size' => $size]];
        } catch (Throwable $e) {
            @unlink($destination); // never leave a file on disk that the database does not know about
            error_log('Saving product file failed: ' . $e->getMessage());
            return self::fail('The file could not be saved. Please try again.');
        }
    }

    // Makes a safe display name: no folders, no odd characters, sensible length
    private static function cleanName(string $name): string
    {
        $name = str_replace(['\\', '/'], '_', $name);
        $name = preg_replace('/[^\P{C}]/u', '', $name) ?? '';                  // remove control characters
        $name = preg_replace('/[^\p{L}\p{N} ._()\[\]-]/u', '_', $name) ?? '';  // keep letters, numbers and . _ - ( ) [ ]
        $name = trim($name, " .");

        if (mb_strlen($name, 'UTF-8') > 150) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $base      = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 140 - strlen($extension), 'UTF-8');
            $name      = $base . '.' . $extension;
        }

        return $name;
    }

    // Checks that an archive is real. For plain .zip files it also scans every entry name.
    // Returns an error message, or null when all is well.
    private static function checkZip(string $path, bool $scanEntries): ?string
    {
        if (!class_exists('ZipArchive')) {
            return $scanEntries ? 'ZIP support is not enabled on this server (php_zip).' : null;
        }

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            return 'This file is not a valid archive.';
        }

        if (!$scanEntries) {
            $zip->close();
            return null;
        }

        if ($zip->numFiles > 5000) {
            $zip->close();
            return 'This ZIP contains too many files (maximum 5,000).';
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = str_replace('\\', '/', (string) $zip->getNameIndex($i));

            // "../" tricks can overwrite files when a customer unzips carelessly
            if ($entry[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $entry)) {
                $zip->close();
                return 'This ZIP contains unsafe file paths.';
            }

            $base = basename($entry);

            foreach (array_slice(explode('.', strtolower($base)), 1) as $segment) {
                if (in_array($segment, self::BLOCKED, true)) {
                    $zip->close();
                    return 'This ZIP contains a file type that is not allowed (' . $base . ').';
                }
            }
        }

        $zip->close();
        return null;
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'file' => null];
    }

    // ---------- Reading ----------

    public static function listForProduct(int $productId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT id, original_name, extension, mime_type, file_size, created_at
             FROM product_files WHERE product_id = :product_id ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute([':product_id' => $productId]);

        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT id, product_id, original_name, stored_name, extension, mime_type, file_size
             FROM product_files WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function count(int $productId): int
    {
        $stmt = Database::getConnection()->prepare('SELECT COUNT(*) FROM product_files WHERE product_id = :product_id');
        $stmt->execute([':product_id' => $productId]);

        return (int) $stmt->fetchColumn();
    }

    // For lists: [product_id => number of files]
    public static function countsFor(array $productIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $productIds)));

        if (!$ids) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt         = Database::getConnection()->prepare(
            "SELECT product_id, COUNT(*) AS total FROM product_files WHERE product_id IN ($placeholders) GROUP BY product_id"
        );
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['product_id']] = (int) $row['total'];
        }

        return $map;
    }

    // Where the file really is on disk (null if the stored name looks wrong)
    public static function pathFor(array $file): ?string
    {
        $stored = (string) ($file['stored_name'] ?? '');

        if (!preg_match('/^[a-f0-9]{40}$/', $stored)) {
            return null;
        }
        return STORAGE_PATH . '/products/' . $stored;
    }

    // ---------- Deleting ----------

    public static function delete(array $file): void
    {
        $stmt = Database::getConnection()->prepare('DELETE FROM product_files WHERE id = :id');
        $stmt->execute([':id' => $file['id']]);

        self::removeFromDisk([$file]);
    }

    // Removes files from disk only (the database rows are already gone, e.g. after deleting a product).
    // Each item needs a 'stored_name'.
    public static function removeFromDisk(array $files): void
    {
        foreach ($files as $file) {
            $path = self::pathFor($file);

            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
    }

    // Every stored file of a product (used before deleting the product itself)
    public static function storedFilesOf(int $productId): array
    {
        $stmt = Database::getConnection()->prepare('SELECT id, stored_name FROM product_files WHERE product_id = :product_id');
        $stmt->execute([':product_id' => $productId]);

        return $stmt->fetchAll();
    }

    public static function formatSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0) . ' KB';
        }
        return $bytes . ' B';
    }
}