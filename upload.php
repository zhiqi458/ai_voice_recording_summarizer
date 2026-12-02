<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/Security.php';
Security::startSession();
header('X-Content-Type-Options: nosniff');
Security::requireCsrf($_POST['csrf_token'] ?? null);

try {
    Security::ensureStorage();
    foreach (glob(TEMP_DIR . DIRECTORY_SEPARATOR . '*') ?: [] as $staleFile) {
        if (is_file($staleFile) && filemtime($staleFile) < time() - 3600) {
            unlink($staleFile);
        }
    }
    if (!isset($_FILES['recording'])) {
        throw new RuntimeException('Choose an audio or video file first.');
    }
    $info = Security::validateUpload($_FILES['recording']);
    $id = bin2hex(random_bytes(24));
    $path = TEMP_DIR . DIRECTORY_SEPARATOR . $id . '.' . $info['extension'];
    if (!move_uploaded_file($_FILES['recording']['tmp_name'], $path)) {
        throw new RuntimeException('The server could not store the uploaded recording.');
    }
    $_SESSION['uploads'][$id] = [
        'path' => $path,
        'original_name' => $info['original_name'],
        'mime_type' => $info['mime_type'],
        'size' => $info['size'],
        'created_at' => time(),
    ];
    Security::json([
        'upload_id' => $id,
        'filename' => $info['original_name'],
        'size' => $info['size'],
        'mime_type' => $info['mime_type'],
    ]);
} catch (Throwable $error) {
    Security::json(['error' => $error->getMessage()], 400);
}
