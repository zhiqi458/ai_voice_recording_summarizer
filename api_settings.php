<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/Security.php';
require_once __DIR__ . '/includes/GeminiClient.php';
Security::startSession();
header('X-Content-Type-Options: nosniff');

function settingsValues(): array
{
    return [
        'gemini_endpoint' => app_config('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1'),
        'gemini_model' => app_config('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'agnes_endpoint' => app_config('AGNES_ENDPOINT', 'https://apihub.agnes-ai.com/v1'),
        'agnes_model' => app_config('AGNES_MODEL', 'agnes-3.0-flash'),
        'gemini_key_set' => app_config('GEMINI_API_KEY') !== '',
        'agnes_key_set' => app_config('AGNES_API_KEY') !== '',
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    Security::json(['settings' => settingsValues(), 'csrf_token' => Security::csrfToken()]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Security::json(['error' => 'Method not allowed.'], 405);
}
Security::requireCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
$data = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($data)) {
    Security::json(['error' => 'Invalid settings request.'], 400);
}

try {
    $action = (string) ($data['action'] ?? '');
    $configs = [
        'gemini_endpoint' => (string) ($data['gemini_endpoint'] ?? app_config('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1')),
        'gemini_model' => (string) ($data['gemini_model'] ?? app_config('GEMINI_MODEL', 'gemini-3.5-flash-lite')),
        'gemini_key' => (string) ($data['gemini_key'] ?? app_config('GEMINI_API_KEY')),
        'agnes_endpoint' => (string) ($data['agnes_endpoint'] ?? app_config('AGNES_ENDPOINT', 'https://apihub.agnes-ai.com/v1')),
        'agnes_model' => (string) ($data['agnes_model'] ?? app_config('AGNES_MODEL', 'agnes-3.0-flash')),
        'agnes_key' => (string) ($data['agnes_key'] ?? app_config('AGNES_API_KEY')),
    ];
    foreach ($configs as $value) {
        if (strpbrk($value, "\r\n\0") !== false) {
            throw new RuntimeException('Settings values cannot contain line breaks.');
        }
    }
    foreach (['gemini_endpoint', 'agnes_endpoint'] as $name) {
        if (!filter_var($configs[$name], FILTER_VALIDATE_URL) || !in_array(parse_url($configs[$name], PHP_URL_SCHEME), ['https', 'http'], true)) {
            throw new RuntimeException('Enter a valid HTTP or HTTPS API endpoint.');
        }
    }
    foreach (['gemini_model', 'agnes_model'] as $name) {
        if (!preg_match('/^[A-Za-z0-9._:-]{1,120}$/', $configs[$name])) {
            throw new RuntimeException('Enter a valid model name.');
        }
    }
    if ($action === 'test_gemini') {
        $client = new GeminiClient($configs['gemini_key'], $configs['gemini_endpoint'], $configs['gemini_model']);
        Security::json(['message' => 'Gemini connection successful: ' . $client->testConnection()]);
    }
    if ($action === 'test_agnes') {
        if ($configs['agnes_key'] === '') {
            throw new RuntimeException('Add an Agnes AI API key before testing the connection.');
        }
        $curl = curl_init(rtrim($configs['agnes_endpoint'], '/') . '/chat/completions');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $configs['agnes_key'], 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'model' => $configs['agnes_model'],
                'messages' => [['role' => 'user', 'content' => 'Reply with READY.']],
                'max_tokens' => 8,
            ], JSON_THROW_ON_ERROR),
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException($body === false ? 'Could not connect to Agnes AI: ' . $error : 'Agnes AI returned HTTP ' . $status . '.');
        }
        Security::json(['message' => 'Agnes AI connection successful.']);
    }
    if ($action !== 'save') {
        throw new RuntimeException('Unknown settings action.');
    }
    $env = [
        'APP_URL' => app_config('APP_URL', ''),
        'GEMINI_API_KEY' => $configs['gemini_key'],
        'GEMINI_MODEL' => $configs['gemini_model'],
        'GEMINI_ENDPOINT' => $configs['gemini_endpoint'],
        'AGNES_API_KEY' => $configs['agnes_key'],
        'AGNES_MODEL' => $configs['agnes_model'],
        'AGNES_ENDPOINT' => $configs['agnes_endpoint'],
    ];
    $contents = '';
    foreach ($env as $name => $value) {
        $contents .= $name . '="' . addcslashes($value, "\\\"") . '"' . PHP_EOL;
    }
    $path = APP_ROOT . DIRECTORY_SEPARATOR . '.env';
    if (file_put_contents($path, $contents, LOCK_EX) === false) {
        throw new RuntimeException('Could not write .env. Check server directory permissions.');
    }
    if (!chmod($path, 0600)) {
        throw new RuntimeException('Could not restrict .env file permissions. Check server configuration.');
    }
    foreach ($env as $name => $value) {
        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
    }
    Security::json(['message' => 'AI settings saved securely on the server.', 'settings' => settingsValues()]);
} catch (Throwable $error) {
    error_log('[AI Voice Summarizer settings] ' . $error->getMessage());
    Security::json(['error' => $error->getMessage()], 400);
}
