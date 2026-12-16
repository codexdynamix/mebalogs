<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

const MEBA_ALLOWED_UPLOAD_MIMES = [
    'image/png' => 'png',
    'image/jpeg' => 'jpg',
    'image/jpg' => 'jpg',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
    'application/pdf' => 'pdf',
    'application/dicom' => 'dcm',
    'application/octet-stream' => 'bin',
];

const MEBA_MAX_FILE_BYTES = 15 * 1024 * 1024;

function meba_upload_dir(array $cfg): string
{
    $dir = (string)($cfg['UPLOAD_DIR'] ?? (dirname(__DIR__) . '/storage/uploads'));
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $real = realpath($dir);
    if ($real === false) {
        throw new RuntimeException('Upload storage directory unavailable.');
    }
    return $real;
}

function meba_safe_storage_path(string $baseDir, string $storageName): ?string
{
    if (!preg_match('/^[a-zA-Z0-9._-]{1,160}$/', $storageName)) {
        return null;
    }
    $candidate = $baseDir . DIRECTORY_SEPARATOR . basename($storageName);
    $realParent = realpath(dirname($candidate));
    if ($realParent === false || $realParent !== $baseDir) {
        return null;
    }
    return $candidate;
}

try {
    $cfg = meba_load_config() ?? [];
    $db = meba_get_mysqli($cfg);
} catch (Throwable $e) {
    meba_json(['ok' => false, 'error' => 'Could not connect to clinic database.'], 500);
}

meba_require_auth($db);
$workspaceId = meba_workspace_id($cfg);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $id = (string)($_GET['id'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_-]{1,120}$/', $id)) {
        meba_json(['ok' => false, 'error' => 'Invalid file ID.'], 400);
    }

    $stmt = $db->prepare(
        'SELECT file_name, mime_type, storage_name FROM clinic_files WHERE id = ? AND workspace_id = ? LIMIT 1'
    );
    $stmt->bind_param('ss', $id, $workspaceId);
    $stmt->execute();
    $row = meba_stmt_fetch_one($stmt);
    $stmt->close();

    if (!$row) {
        meba_json(['ok' => false, 'error' => 'File not found.'], 404);
    }

    $uploadDir = meba_upload_dir($cfg);
    $path = meba_safe_storage_path($uploadDir, (string)$row['storage_name']);
    if ($path === null || !is_file($path)) {
        meba_json(['ok' => false, 'error' => 'Stored file missing on disk.'], 404);
    }

    $mime = strtolower((string)$row['mime_type']);
    $safeMime = array_key_exists($mime, MEBA_ALLOWED_UPLOAD_MIMES) ? $mime : 'application/octet-stream';
    $safeName = preg_replace('/["\\\\\r\n]/', '_', (string)$row['file_name']);
    $download = ($_GET['download'] ?? '') === '1';

    header('Content-Type: ' . $safeMime);
    header('Content-Length: ' . (string)filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $safeName . '"');
    readfile($path);
    exit;
}

if ($method === 'POST') {
    meba_require_same_origin_and_csrf();
    $body = meba_read_json_body();
    $files = $body['files'] ?? null;
    if (!is_array($files) || count($files) < 1 || count($files) > 20) {
        meba_json(['ok' => false, 'error' => 'Invalid file upload batch.'], 400);
    }

    $uploadDir = meba_upload_dir($cfg);
    $insertStmt = $db->prepare(
        'INSERT IGNORE INTO clinic_files (id, workspace_id, category, file_name, mime_type, file_size, storage_name)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    $storedCount = 0;
    foreach ($files as $file) {
        if (!is_array($file)) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Invalid file entry.'], 400);
        }
        $id = (string)($file['id'] ?? '');
        $category = (string)($file['category'] ?? '');
        $name = trim((string)($file['name'] ?? ''));
        $mime = strtolower(trim((string)($file['mime'] ?? '')));
        $b64 = (string)($file['dataBase64'] ?? '');

        if (!preg_match('/^[a-zA-Z0-9_-]{1,120}$/', $id)) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Invalid file ID.'], 400);
        }
        if (!in_array($category, ['receipt', 'imaging'], true)) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Invalid file category.'], 400);
        }
        if ($name === '' || meba_str_len($name) > 200) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Invalid file name.'], 400);
        }
        if (!array_key_exists($mime, MEBA_ALLOWED_UPLOAD_MIMES)) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Unsupported file type: ' . $mime], 400);
        }

        $bytes = base64_decode($b64, true);
        if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > MEBA_MAX_FILE_BYTES) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Invalid or oversized file payload (15 MB max).'], 400);
        }

        // Reject embedded PHP/HTML/SVG payloads inside uploaded binary content
        if (preg_match('/<\?php|<\?=|<script|<svg/i', substr($bytes, 0, 4096))) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Unsupported active script or SVG content.'], 400);
        }

        $ext = MEBA_ALLOWED_UPLOAD_MIMES[$mime];
        $storageName = $id . '.' . $ext;
        $targetPath = meba_safe_storage_path($uploadDir, $storageName);
        if ($targetPath === null) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Invalid storage filename.'], 400);
        }

        if (file_put_contents($targetPath, $bytes, LOCK_EX) === false) {
            $insertStmt->close();
            meba_json(['ok' => false, 'error' => 'Could not write uploaded file to disk.'], 500);
        }

        $safeDisplayName = meba_str_sub($name, 0, 255);
        $byteLen = strlen($bytes);
        $insertStmt->bind_param(
            'sssssis',
            $id,
            $workspaceId,
            $category,
            $safeDisplayName,
            $mime,
            $byteLen,
            $storageName
        );
        $insertStmt->execute();
        $storedCount++;
    }
    $insertStmt->close();

    meba_json(['ok' => true, 'count' => $storedCount]);
}

if ($method === 'DELETE') {
    meba_require_same_origin_and_csrf();
    $body = meba_read_json_body();
    $ids = $body['ids'] ?? null;
    if (!is_array($ids) || count($ids) < 1 || count($ids) > 50) {
        meba_json(['ok' => false, 'error' => 'Invalid file delete request.'], 400);
    }

    $uploadDir = meba_upload_dir($cfg);
    $selectStmt = $db->prepare('SELECT storage_name FROM clinic_files WHERE id = ? AND workspace_id = ? LIMIT 1');
    $deleteStmt = $db->prepare('DELETE FROM clinic_files WHERE id = ? AND workspace_id = ?');

    foreach ($ids as $id) {
        $fileId = (string)$id;
        if (!preg_match('/^[a-zA-Z0-9_-]{1,120}$/', $fileId)) {
            continue;
        }
        $selectStmt->bind_param('ss', $fileId, $workspaceId);
        $selectStmt->execute();
        $row = meba_stmt_fetch_one($selectStmt);
        if ($row && !empty($row['storage_name'])) {
            $path = meba_safe_storage_path($uploadDir, (string)$row['storage_name']);
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
        $deleteStmt->bind_param('ss', $fileId, $workspaceId);
        $deleteStmt->execute();
    }
    $selectStmt->close();
    $deleteStmt->close();

    meba_json(['ok' => true]);
}

meba_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
