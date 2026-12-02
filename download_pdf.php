<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/Security.php';
require_once __DIR__ . '/includes/PdfReport.php';
Security::startSession();
Security::requireCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
$data = json_decode((string) file_get_contents('php://input'), true);
$id = is_array($data) ? (string) ($data['report_id'] ?? '') : '';
if (!preg_match('/^[a-f0-9]{48}$/', $id) || empty($_SESSION['reports'][$id])) {
    http_response_code(404);
    exit('Report not found. Process the recording again.');
}
header('Content-Type: text/html; charset=utf-8');
header('Content-Disposition: inline; filename="recording-summary.html"');
header('X-Content-Type-Options: nosniff');
echo PdfReport::render($_SESSION['reports'][$id]);
