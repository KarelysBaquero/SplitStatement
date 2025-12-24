<?php
// Endpoint: api/split.php
// Accepts a multipart/form-data file upload (field: "file" or "pdf"), splits it using PdfSplitter,
// saves results to a per-request temporary directory, and returns JSON with temporary download URLs.

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/PdfSplitter.php';

// Configuration
const TTL_SECONDS = 3600; // 1 hour TTL for generated files
const MAX_UPLOAD_BYTES = 50 * 1024 * 1024; // 50 MB
const TMP_PREFIX = 'trucore_split_';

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

function gc_temp_dirs() {
    $tmp = sys_get_temp_dir();
    $pattern = $tmp . DIRECTORY_SEPARATOR . TMP_PREFIX . '*';
    foreach (glob($pattern, GLOB_ONLYDIR) as $dir) {
        $metaFile = $dir . DIRECTORY_SEPARATOR . 'metadata.json';
        if (!file_exists($metaFile)) continue;
        $meta = json_decode(file_get_contents($metaFile), true);
        if (!is_array($meta) || empty($meta['expires_at'])) { continue; }
        if (time() > (int)$meta['expires_at']) {
            rrmdir($dir);
        }
    }
}

// Run a quick garbage collection of temporary dirs
gc_temp_dirs();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json(405, ['error' => 'Method not allowed, use POST']);
}

if (empty($_FILES) || (!isset($_FILES['file']) && !isset($_FILES['pdf']))) {
    send_json(400, ['error' => 'No file uploaded. Use field name "file" or "pdf".']);
}

$fileKey = isset($_FILES['file']) ? 'file' : 'pdf';
$upload = $_FILES[$fileKey];

if (!isset($upload['error']) || is_array($upload['error'])) {
    send_json(400, ['error' => 'Invalid upload.']);
}

if ($upload['error'] !== UPLOAD_ERR_OK) {
    send_json(400, ['error' => 'Upload error code ' . $upload['error']]);
}

if ($upload['size'] > MAX_UPLOAD_BYTES) {
    send_json(400, ['error' => 'File too large.']);
}

// Basic MIME/type check - ensure it's a PDF
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($upload['tmp_name']);
if ($mime !== 'application/pdf') {
    // extra precaution: check file header
    $fh = fopen($upload['tmp_name'], 'rb');
    $head = fread($fh, 4);
    fclose($fh);
    if ($head !== '%PDF') {
        send_json(400, ['error' => 'Uploaded file is not a valid PDF (mime: ' . $mime . ')']);
    }
}

// Create temp dir for this request
$token = bin2hex(random_bytes(16));
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . TMP_PREFIX . $token;
if (!mkdir($tmpDir, 0700, true)) {
    send_json(500, ['error' => 'Failed to create temporary directory']);
}

$originalName = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', basename($upload['name']));
$destPath = $tmpDir . DIRECTORY_SEPARATOR . $originalName;
if (!move_uploaded_file($upload['tmp_name'], $destPath)) {
    rrmdir($tmpDir);
    send_json(500, ['error' => 'Failed to save uploaded file']);
}

try {
    $splitter = new PdfSplitter($destPath);
    $result = $splitter->splitByPages(); // returns array(totalPageCount => filename)
} catch (Throwable $e) {
    rrmdir($tmpDir);
    send_json(500, ['error' => 'Failed to split PDF: ' . $e->getMessage()]);
}

// Build URLs for download.php
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$downloadBase = $scheme . '://' . $host . $baseDir . '/download.php';

$files = [];
foreach ($result as $group => $path) {
    $basename = basename($path);
    $files[] = [
        'name' => $basename,
        'url' => $downloadBase . '?token=' . $token . '&file=' . urlencode($basename)
    ];
    // Ensure the file is inside tmp dir; PdfSplitter saved it in same dir
}

$expiresAt = time() + TTL_SECONDS;
$metadata = [
    'token' => $token,
    'created_at' => time(),
    'expires_at' => $expiresAt,
    'files' => array_map(function($f){ return $f['name']; }, $files)
];
file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'metadata.json', json_encode($metadata));

send_json(200, [
    'token' => $token,
    'expires_at' => $expiresAt,
    'files' => $files,
    'note' => 'Files are temporary and will be removed automatically after expiry.'
]);
