<?php
// Sends a stored file to the browser safely. Used by the admin now and by customers in the next step.
// The CALLER must have checked who is asking BEFORE calling send().

class DownloadService
{
    public static function send(string $path, string $downloadName): void
    {
        if (!is_file($path) || !is_readable($path)) {
            http_response_code(404);
            exit('File not found.');
        }

        $size = filesize($path);

        // Clear anything already queued for output, and free the session so other pages work during a long download
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        @set_time_limit(0);

        $asciiName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $downloadName);

        // Always "download", never "open in the browser": the browser must not try to run or render the file
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
        header('Content-Length: ' . $size);
        header('Content-Transfer-Encoding: binary');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            exit;
        }

        while (!feof($handle) && !connection_aborted()) {
            echo fread($handle, 65536);
            flush();
        }

        fclose($handle);
        exit;
    }
}