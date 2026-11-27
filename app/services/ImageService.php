<?php
// Safely handles product thumbnails. Never trusts the uploaded file's name or claimed type.

class ImageService
{
    private const MAX_BYTES  = 2097152;  // 2 MB
    private const MAX_PIXELS = 25000000; // blocks "image bombs" that would exhaust memory
    private const MAX_WIDTH  = 800;

    // $upload is one entry of $_FILES. Returns ['ok' => bool, 'file' => string|null, 'error' => string|null]
    public static function saveThumbnail(array $upload): array
    {
        if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
            return self::fail('Image processing is not enabled on this server (GD / fileinfo).');
        }

        $code = $upload['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return self::fail('The image is too large. The maximum is 2 MB.');
        }
        if ($code !== UPLOAD_ERR_OK) {
            return self::fail('The image could not be uploaded. Please choose it again.');
        }

        $tmp = (string) ($upload['tmp_name'] ?? '');

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return self::fail('The image could not be uploaded. Please choose it again.');
        }
        if (filesize($tmp) === false || filesize($tmp) > self::MAX_BYTES) {
            return self::fail('The image is too large. The maximum is 2 MB.');
        }

        // The REAL type, read from the file's contents
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return self::fail('Only JPG, PNG or WebP images are allowed.');
        }

        $info = @getimagesize($tmp);
        if ($info === false) {
            return self::fail('That file is not a valid image.');
        }

        $width  = (int) $info[0];
        $height = (int) $info[1];

        if ($width < 1 || $height < 1 || ($width * $height) > self::MAX_PIXELS) {
            return self::fail('That image is too large in dimensions. Please use a smaller one.');
        }

        $data   = file_get_contents($tmp);
        $source = $data === false ? false : @imagecreatefromstring($data);

        if ($source === false) {
            return self::fail('That file is not a valid image.');
        }

        // Rebuild the picture from scratch: this destroys anything hidden inside the original
        $newWidth  = min($width, self::MAX_WIDTH);
        $newHeight = max(1, (int) round($height * ($newWidth / $width)));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255)); // white behind transparent areas
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        if (!is_dir(THUMBNAIL_PATH) && !mkdir(THUMBNAIL_PATH, 0755, true)) {
            return self::fail('The upload folder could not be created.');
        }

        // Our own random name, always .jpg
        $fileName = bin2hex(random_bytes(16)) . '.jpg';

        if (!imagejpeg($canvas, THUMBNAIL_PATH . '/' . $fileName, 82)) {
            return self::fail('The image could not be saved. Please try again.');
        }

        return ['ok' => true, 'file' => $fileName, 'error' => null];
    }

    // Deletes a stored thumbnail. The name is checked first so nothing outside the folder can be touched.
    public static function deleteThumbnail(?string $fileName): void
    {
        if ($fileName === null || !self::isValidName($fileName)) {
            return;
        }

        $path = THUMBNAIL_PATH . '/' . $fileName;

        if (is_file($path)) {
            @unlink($path);
        }
    }

    // Public web address of a thumbnail, or null if there is none
    public static function thumbnailUrl(?string $fileName): ?string
    {
        if ($fileName === null || !self::isValidName($fileName)) {
            return null;
        }
        return url('uploads/thumbnails/' . $fileName);
    }

    private static function isValidName(string $fileName): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}\.jpg$/', $fileName);
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'file' => null, 'error' => $message];
    }
}