<?php
declare(strict_types=1);

function escapeHtml(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function createCsrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $submittedToken): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    return is_string($submittedToken)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submittedToken);
}

function jsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function requireMethod(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
}

function requireCsrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
    if (!verifyCsrfToken(is_string($token) ? $token : null)) {
        jsonResponse(['success' => false, 'message' => 'Your session has expired. Refresh the page and try again.'], 419);
    }
}

function formatBytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB'];
    $value = $bytes / 1024;
    $unit = 0;
    while ($value >= 1024 && $unit < count($units) - 1) {
        $value /= 1024;
        $unit++;
    }
    $formatted = rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    return $formatted . ' ' . $units[$unit];
}

function cleanLine(mixed $value): string
{
    $text = is_string($value) ? $value : '';
    $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
}

function cleanMultiline(mixed $value): string
{
    $text = is_string($value) ? $value : '';
    $text = preg_replace('/[^\P{C}\n]+/u', '', str_replace("\r\n", "\n", $text)) ?? '';
    return trim($text);
}

function uploadErrorMessage(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is larger than the server allows (' . ini_get('upload_max_filesize') . '). Increase upload_max_filesize and post_max_size in php.ini, then restart Apache.',
        UPLOAD_ERR_PARTIAL => 'The file was only partly uploaded. Please try again.',
        UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'The server could not store the file. Check the PHP temporary folder and its permissions.',
        default => 'The file could not be uploaded. Please try again.',
    };
}

/** Confirms the file content really matches the declared extension (not just its name). */
function validateFileSignature(string $path, string $extension): bool
{
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        return false;
    }
    $head = (string)fread($handle, 1024);
    fclose($handle);

    switch ($extension) {
        case 'pdf':
            return strpos($head, '%PDF') !== false;
        case 'doc':
            return str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
        case 'docx':
        case 'pptx':
            if (!str_starts_with($head, "PK\x03\x04")) {
                return false;
            }
            if (!class_exists('ZipArchive')) {
                return true;
            }
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                return false;
            }
            $required = $extension === 'docx' ? 'word/document.xml' : 'ppt/presentation.xml';
            $found = $zip->locateName($required) !== false;
            $zip->close();
            return $found;
    }
    return false;
}

function presentResource(array $row): array
{
    $id = (int)$row['id'];
    $extension = (string)$row['file_extension'];
    return [
        'id' => $id,
        'title' => $row['title'],
        'author' => $row['author'],
        'description' => $row['description'] ?? '',
        'level' => $row['educational_level'],
        'class_name' => $row['class_name'],
        'subject' => $row['subject'],
        'type' => $row['resource_type'],
        'extension' => $extension,
        'size' => (int)$row['file_size'],
        'size_label' => formatBytes((int)$row['file_size']),
        'upload_date' => $row['upload_date'],
        'can_preview' => $extension === 'pdf',
        'cover_url' => !empty($row['cover_filename']) ? 'api/cover.php?id=' . $id : null,
        'view_url' => 'api/download.php?id=' . $id . '&mode=view',
        'download_url' => 'api/download.php?id=' . $id . '&mode=download',
    ];
}

/** Adds the cover column to databases created before cover support existed. */
function ensureSchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $hasColumn = $pdo->query("SHOW COLUMNS FROM educational_resources LIKE 'cover_filename'")->fetch();
    if (!$hasColumn) {
        try {
            $pdo->exec('ALTER TABLE educational_resources ADD COLUMN cover_filename VARCHAR(100) NULL AFTER stored_filename');
        } catch (PDOException $exception) {
            error_log('ElimuHub schema update failed: ' . $exception->getMessage());
            throw new RuntimeException('Database update needed: run database/migrations/001_add_cover.sql in phpMyAdmin.');
        }
    }
    $checked = true;
}

/** Saves a validated cover image (resized JPEG when GD is available) and returns its stored file name. */
function storeCoverImage(string $tmpPath, int $imageType, string $directory): string
{
    $base = bin2hex(random_bytes(16));

    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $raw = file_get_contents($tmpPath);
        $image = $raw !== false ? @imagecreatefromstring($raw) : false;
        if ($image !== false) {
            $width = imagesx($image);
            $height = imagesy($image);
            if ($width > 600) {
                $scaled = imagescale($image, 600, (int)round($height * 600 / $width));
                if ($scaled !== false) {
                    imagedestroy($image);
                    $image = $scaled;
                }
            }
            $width = imagesx($image);
            $height = imagesy($image);
            $canvas = imagecreatetruecolor($width, $height);
            imagefilledrectangle($canvas, 0, 0, $width, $height, imagecolorallocate($canvas, 255, 255, 255));
            imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
            $name = $base . '.jpg';
            $saved = imagejpeg($canvas, $directory . '/' . $name, 85);
            imagedestroy($image);
            imagedestroy($canvas);
            if ($saved) {
                return $name;
            }
        }
    }

    $extension = match ($imageType) {
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        default => 'jpg',
    };
    $name = $base . '.' . $extension;
    if (!move_uploaded_file($tmpPath, $directory . '/' . $name)) {
        throw new RuntimeException('The cover image could not be saved on the server.');
    }
    return $name;
}
