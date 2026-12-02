<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/Security.php';
require_once __DIR__ . '/includes/GeminiClient.php';
Security::startSession();
header('X-Content-Type-Options: nosniff');
Security::requireCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

$input = json_decode((string) file_get_contents('php://input'), true);
$uploadId = is_array($input) ? (string) ($input['upload_id'] ?? '') : '';
if (!preg_match('/^[a-f0-9]{48}$/', $uploadId) || empty($_SESSION['uploads'][$uploadId])) {
    Security::json(['error' => 'The uploaded recording is no longer available. Please select it again.'], 400);
}
$upload = $_SESSION['uploads'][$uploadId];
unset($_SESSION['uploads'][$uploadId]);

$response = null;
$status = 500;
try {
    $audioLanguage = (string) ($input['audio_language'] ?? 'auto');
    $summaryLanguage = (string) ($input['summary_language'] ?? 'Chinese');
    if (!in_array($audioLanguage, ['auto', 'Chinese', 'English', 'Malay'], true)
        || !in_array($summaryLanguage, ['Chinese', 'English', 'Malay'], true)) {
        throw new RuntimeException('Select a supported audio and summary language.');
    }
    if (!is_file($upload['path'])) {
        throw new RuntimeException('The temporary recording is no longer available. Please upload it again.');
    }
    $geminiKey = app_config('GEMINI_API_KEY');
    if ($geminiKey === '') {
        $status = 400;
        throw new RuntimeException('Gemini API key is not configured. Open Settings and save your key before processing.');
    }
    $client = new GeminiClient(
        $geminiKey,
        app_config('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1'),
        app_config('GEMINI_MODEL', 'gemini-3.5-flash-lite')
    );
    $result = $client->transcribeAndSummarise(
        $upload['path'],
        $upload['mime_type'],
        $audioLanguage,
        $summaryLanguage
    );
    $duration = max(0, (int) ($input['duration'] ?? 0));
    $result['meta'] = [
        'filename' => $upload['original_name'],
        'file_size' => number_format($upload['size'] / 1024 / 1024, 2) . ' MB',
        'duration' => $duration > 0 ? gmdate($duration >= 3600 ? 'H:i:s' : 'i:s', $duration) : 'Not available',
        'language' => $summaryLanguage,
        'processed_at' => date('Y-m-d H:i:s T'),
    ];
    $reportId = bin2hex(random_bytes(24));
    $_SESSION['reports'][$reportId] = $result;
    $response = ['result' => $result, 'report_id' => $reportId];
    $status = 200;
} catch (Throwable $error) {
    error_log('[AI Voice Summarizer] ' . $error->getMessage());
    $response = ['error' => $error->getMessage()];
} finally {
    if (isset($upload['path']) && is_file($upload['path'])) {
        if (!unlink($upload['path'])) {
            error_log('[AI Voice Summarizer] Could not remove temporary recording: ' . basename($upload['path']));
        }
    }
}
Security::json($response ?? ['error' => 'Processing failed.'], $status);
