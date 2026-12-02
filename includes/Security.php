<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

final class Security
{
    public static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_set_cookie_params([
                'httponly' => true,
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'samesite' => 'Strict',
            ]);
            session_start();
        }
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function csrfToken(): string
    {
        self::startSession();
        return (string) $_SESSION['csrf_token'];
    }

    public static function requireCsrf(?string $token): void
    {
        self::startSession();
        if (!$token || !hash_equals((string) $_SESSION['csrf_token'], $token)) {
            self::json(['error' => 'Your session expired. Refresh the page and try again.'], 403);
        }
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function validateUpload(array $file): array
    {
        if (!isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('Invalid upload request.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => 'The file exceeds the server upload limit.',
                UPLOAD_ERR_FORM_SIZE => 'The file exceeds the allowed size.',
                UPLOAD_ERR_PARTIAL => 'The file upload was incomplete.',
                UPLOAD_ERR_NO_FILE => 'Choose an audio or video file first.',
                UPLOAD_ERR_NO_TMP_DIR => 'The server upload directory is unavailable.',
                UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded file.',
                UPLOAD_ERR_EXTENSION => 'The server rejected this upload.',
            ];
            throw new RuntimeException($messages[$file['error']] ?? 'The file upload failed.');
        }
        if (!is_uploaded_file($file['tmp_name']) || $file['size'] < 1 || $file['size'] > MAX_UPLOAD_BYTES) {
            throw new RuntimeException('The recording must be no larger than 250 MB.');
        }

        $original = basename((string) $file['name']);
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!in_array($extension, ALLOWED_EXTENSIONS, true)) {
            throw new RuntimeException('This file format is not supported.');
        }
        if (!class_exists('finfo')) {
            throw new RuntimeException('The PHP Fileinfo extension is required.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $allowedMimes = [
            'mp3' => ['audio/mpeg', 'audio/mp3'],
            'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave'],
            'm4a' => ['audio/mp4', 'audio/x-m4a', 'video/mp4'],
            'aac' => ['audio/aac', 'audio/x-aac'],
            'flac' => ['audio/flac', 'audio/x-flac'],
            'ogg' => ['audio/ogg', 'application/ogg'],
            'wma' => ['audio/x-ms-wma', 'video/x-ms-asf'],
            'mp4' => ['video/mp4', 'application/mp4'],
            'wmv' => ['video/x-ms-wmv', 'video/x-ms-asf'],
        ];
        if (!is_string($mime) || !in_array($mime, $allowedMimes[$extension], true)) {
            throw new RuntimeException('The file contents do not match a supported audio or video format.');
        }
        return [
            'original_name' => $original,
            'extension' => $extension,
            'mime_type' => self::mimeType($extension),
            'size' => (int) $file['size'],
        ];
    }

    public static function mimeType(string $extension): string
    {
        return [
            'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4',
            'aac' => 'audio/aac', 'flac' => 'audio/flac', 'ogg' => 'audio/ogg',
            'wma' => 'audio/x-ms-wma', 'mp4' => 'video/mp4', 'wmv' => 'video/x-ms-wmv',
        ][$extension] ?? 'application/octet-stream';
    }

    public static function ensureStorage(): void
    {
        foreach ([TEMP_DIR, LOG_DIR] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('The server storage directory could not be created.');
            }
        }
    }
}
