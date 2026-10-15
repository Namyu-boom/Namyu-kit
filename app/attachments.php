<?php
declare(strict_types=1);

function namyu_post_attachments(int $post): array
{
    $stmt = namyu_db()->prepare(
        'SELECT id,filename,byte_size AS byteSize FROM post_attachments WHERE post_id=? ORDER BY id',
    );
    $stmt->execute([$post]);
    return $stmt->fetchAll() ?: [];
}
function namyu_store_post_attachments(int $post, array $files): bool
{
    $names = $files['name'] ?? [];
    if (!is_array($names)) {
        return false;
    }
    $allowed = [
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
    ];
    $entries = [];
    $total = 0;
    foreach ($names as $index => $name) {
        $error = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $name = preg_replace('/[\x00-\x1f\x7f\/\\\\]/u', '_', (string) $name);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($error !== UPLOAD_ERR_OK || !isset($allowed[$extension]) || count($entries) >= 10) {
            return false;
        }
        $temporary = (string) ($files['tmp_name'][$index] ?? '');
        if (!is_uploaded_file($temporary)) {
            return false;
        }
        $bytes = filesize($temporary);
        $total += $bytes;
        if ($bytes < 1 || $total > 100 * 1024 * 1024) {
            return false;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporary);
        if (!in_array($mime, $allowed[$extension], true)) {
            return false;
        }
        $entries[] = [
            'temporary' => $temporary,
            'filename' => mb_substr($name, 0, 200),
            'mime' => $mime,
            'bytes' => $bytes,
        ];
    }
    if ($entries === []) {
        return true;
    }
    $directory = namyu_data_path('attachments');
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
        return false;
    }
    $db = namyu_db();
    $db->beginTransaction();
    $stored = [];
    try {
        foreach ($entries as $entry) {
            $storage = bin2hex(random_bytes(16)) . '.bin';
            $target = $directory . '/' . $storage;
            if (!move_uploaded_file($entry['temporary'], $target)) {
                throw new RuntimeException('Attachment move failed');
            }
            $stored[] = $target;
            $db->prepare(
                'INSERT INTO post_attachments(post_id,filename,storage_name,mime_type,byte_size) VALUES (?,?,?,?,?)',
            )->execute([$post, $entry['filename'], $storage, $entry['mime'], $entry['bytes']]);
        }
        $db->commit();
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($stored as $target) {
            unlink($target);
        }
        return false;
    }
}
function namyu_attachment_access(array $attachment): bool
{
    $post = namyu_board_post((int) $attachment['board_id'], (int) $attachment['post_id'], true);
    $board = namyu_board((int) $attachment['board_id']);
    if (!$post || !$board || !namyu_can_read_board($board)) {
        return false;
    }
    $manager = namyu_can_manage_post($post);
    if ($post['status'] !== 'published' && !$manager) {
        return false;
    }
    return empty($post['passwordHash']) || $manager || !empty($_SESSION['board_unlocked'][(int) $post['id']]);
}
function namyu_download_attachment(int $id): never
{
    $stmt = namyu_db()->prepare(
        'SELECT a.*,p.board_id FROM post_attachments a JOIN posts p ON p.id=a.post_id WHERE a.id=?',
    );
    $stmt->execute([$id]);
    $attachment = $stmt->fetch();
    if (!is_array($attachment) || !namyu_attachment_access($attachment)) {
        http_response_code(403);
        exit('첨부파일을 열람할 권한이 없습니다.');
    }
    if (preg_match('/^[a-f0-9]{32}\.bin$/', $attachment['storage_name']) !== 1) {
        http_response_code(404);
        exit();
    }
    $path = namyu_data_path('attachments/' . $attachment['storage_name']);
    if (!is_file($path)) {
        http_response_code(404);
        exit();
    }
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($path));
    header(
        "Content-Disposition: attachment; filename=\"attachment\"; filename*=UTF-8''" .
            rawurlencode($attachment['filename']),
    );
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit();
}
