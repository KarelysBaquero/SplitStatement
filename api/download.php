<?php
// Endpoint: api/download.php
// Usage: /api/download.php?token=...&file=...  - serves the temporary PDF file if token valid and not expired

require_once __DIR__ . '/../vendor/autoload.php';

function send_json($code, $data) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function rrmdir($dir) {
    if (!is_dir($dir)) return;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) rmdir($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($dir);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json(405, ['error' => 'Method not allowed, use GET']);
}

$token = $_GET['token'] ?? '';
$file = $_GET['file'] ?? '';

if (!preg_match('/^[0-9a-f]{32}$/', $token) || empty($file)) {
    send_json(400, ['error' => 'Invalid request']);
}

$token = basename($token); // safety
$file = basename($file);
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'trucore_split_' . $token;
$metaFile = $tmpDir . DIRECTORY_SEPARATOR . 'metadata.json';
if (!is_dir($tmpDir) || !file_exists($metaFile)) {
    send_json(404, ['error' => 'Not found']);
}

$meta = json_decode(file_get_contents($metaFile), true);
if (!is_array($meta) || empty($meta['expires_at'])) {
    // malformed metadata — remove
    rrmdir($tmpDir);
    send_json(404, ['error' => 'Not found']);
}

if (time() > (int)$meta['expires_at']) {
    // expired — cleanup
    rrmdir($tmpDir);
    send_json(410, ['error' => 'Expired']);
}

if (!in_array($file, $meta['files'])) {
    send_json(404, ['error' => 'File not found']);
}

$path = $tmpDir . DIRECTORY_SEPARATOR . $file;
if (!file_exists($path)) {
    send_json(404, ['error' => 'File not found']);
}

// Serve file
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . $file . '"');
// No caching for security
header('Cache-Control: no-store');
readfile($path);
exit;
