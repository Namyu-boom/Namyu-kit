<?php
declare(strict_types=1);

function namyu_migrate_extensions(): void
{
    $db = namyu_db();
    if ($db->query("SELECT 1 FROM schema_migrations WHERE version='2026-10-15-extensions'")->fetchColumn()) {
        return;
    }
    foreach (
        [
            'CREATE TABLE IF NOT EXISTS page_drafts (page_key VARCHAR(80) PRIMARY KEY,document_json LONGTEXT NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS saved_templates (page_key VARCHAR(80) PRIMARY KEY,label VARCHAR(100) NOT NULL,source_key VARCHAR(80) NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS character_relations (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,character_id BIGINT UNSIGNED NOT NULL,target_id BIGINT UNSIGNED NOT NULL,label VARCHAR(100) NOT NULL,description TEXT NOT NULL,UNIQUE KEY relation_pair(character_id,target_id),FOREIGN KEY(character_id) REFERENCES characters(id) ON DELETE CASCADE,FOREIGN KEY(target_id) REFERENCES characters(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS character_revisions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,character_id BIGINT UNSIGNED NOT NULL,stage VARCHAR(80) NOT NULL,document_json LONGTEXT NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(character_id,id),FOREIGN KEY(character_id) REFERENCES characters(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS user_blocks (user_id BIGINT UNSIGNED NOT NULL,blocked_id BIGINT UNSIGNED NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(user_id,blocked_id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(blocked_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS notifications (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,title VARCHAR(160) NOT NULL,href VARCHAR(255) NOT NULL,is_read TINYINT NOT NULL DEFAULT 0,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(user_id,is_read,id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS password_resets (token_hash CHAR(64) PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,expires_at DATETIME NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(user_id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS post_attachments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,post_id BIGINT UNSIGNED NOT NULL,filename VARCHAR(200) NOT NULL,storage_name VARCHAR(80) NOT NULL UNIQUE,mime_type VARCHAR(100) NOT NULL,byte_size BIGINT UNSIGNED NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        ]
        as $sql
    ) {
        $db->exec($sql);
    }
    $db->prepare('INSERT IGNORE INTO schema_migrations(version) VALUES (?)')->execute([
        '2026-10-15-extensions',
    ]);
}
function namyu_page_draft(string $key): array
{
    $stmt = namyu_db()->prepare('SELECT document_json FROM page_drafts WHERE page_key=?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return is_string($value)
        ? (json_decode($value, true) ?:
            namyu_page_document($key))
        : namyu_page_document($key);
}
function namyu_draft_revision(string $key): string
{
    $stmt = namyu_db()->prepare('SELECT document_json FROM page_drafts WHERE page_key=?');
    $stmt->execute([$key]);
    return hash('sha256', (string) ($stmt->fetchColumn() ?: ''));
}
function namyu_save_draft(string $key, array $document, string $expected, bool $publish = false): ?string
{
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $db->prepare('INSERT IGNORE INTO page_drafts(page_key,document_json) VALUES (?,?)')->execute([
            $key,
            '',
        ]);
        $stmt = $db->prepare('SELECT document_json FROM page_drafts WHERE page_key=? FOR UPDATE');
        $stmt->execute([$key]);
        if (!hash_equals(hash('sha256', (string) $stmt->fetchColumn()), $expected)) {
            $db->rollBack();
            return null;
        }
        $json = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $db->prepare('UPDATE page_drafts SET document_json=? WHERE page_key=?')->execute([$json, $key]);
        if ($publish && !namyu_save_page_document($key, $document)) {
            throw new RuntimeException('Publishing failed');
        }
        $db->commit();
        return hash('sha256', $json);
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_saved_templates(): array
{
    return namyu_db()
        ->query(
            'SELECT page_key AS pageKey,label,source_key AS sourceKey FROM saved_templates ORDER BY created_at,page_key',
        )
        ->fetchAll() ?:
        [];
}
function namyu_template_source(string $key): string
{
    if (!str_starts_with($key, 'saved-')) {
        return $key;
    }
    $stmt = namyu_db()->prepare('SELECT source_key FROM saved_templates WHERE page_key=?');
    $stmt->execute([$key]);
    return (string) ($stmt->fetchColumn() ?: $key);
}
function namyu_copy_template(string $source, string $label): ?string
{
    $meta = namyu_editable_pages()[$source] ?? null;
    $label = mb_substr(trim($label), 0, 100);
    if ($meta === null || $label === '') {
        return null;
    }
    $key = 'saved-' . bin2hex(random_bytes(12));
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $document = namyu_page_document($source);
        $document['pageKey'] = $key;
        $db->prepare('INSERT INTO saved_templates(page_key,label,source_key) VALUES (?,?,?)')->execute([
            $key,
            $label,
            namyu_template_source($source),
        ]);
        $db->prepare('INSERT INTO pages(page_key,document_json) VALUES (?,?)')->execute([
            $key,
            json_encode($document, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
        $db->commit();
        return $key;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_delete_saved_template(string $key): bool
{
    if (!str_starts_with($key, 'saved-')) {
        return false;
    }
    $source = namyu_template_source($key);
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM saved_templates WHERE page_key=?')->execute([$key]);
        foreach (['pages', 'page_drafts', 'page_revisions'] as $table) {
            $db->prepare('DELETE FROM `' . $table . '` WHERE page_key=?')->execute([$key]);
        }
        $db->prepare('UPDATE menu_templates SET source_template_key=? WHERE source_template_key=?')->execute([
            $source,
            $key,
        ]);
        $db->commit();
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}
function namyu_user_blocked(int $a, int $b): bool
{
    $stmt = namyu_db()->prepare(
        'SELECT 1 FROM user_blocks WHERE (user_id=? AND blocked_id=?) OR (user_id=? AND blocked_id=?)',
    );
    $stmt->execute([$a, $b, $b, $a]);
    return (bool) $stmt->fetchColumn();
}
function namyu_notify(int $user, string $title, string $href): void
{
    namyu_db()
        ->prepare('INSERT INTO notifications(user_id,title,href) VALUES (?,?,?)')
        ->execute([$user, mb_substr($title, 0, 160), namyu_safe_link($href)]);
}
function namyu_mark_chat_read(int $room, int $user, int $message): void
{
    namyu_db()
        ->prepare(
            'UPDATE chat_members SET last_read_message_id=GREATEST(last_read_message_id,?) WHERE room_id=? AND user_id=?',
        )
        ->execute([$message, $room, $user]);
}
function namyu_character_history(int $id): array
{
    $stmt = namyu_db()->prepare(
        'SELECT id,stage,document_json AS documentJson,created_at AS createdAt FROM character_revisions WHERE character_id=? ORDER BY id DESC LIMIT 100',
    );
    $stmt->execute([$id]);
    return $stmt->fetchAll() ?: [];
}
function namyu_save_relation(int $source, int $target, string $label, string $description): bool
{
    $user = namyu_current_user();
    $character = namyu_character($source, true);
    $other = namyu_character($target, false);
    if (
        !$user ||
        !$character ||
        !$other ||
        $source === $target ||
        (!namyu_is_admin() && (int) $character['ownerId'] !== (int) $user['id'])
    ) {
        return false;
    }
    if (trim($label) === '') {
        namyu_db()
            ->prepare('DELETE FROM character_relations WHERE character_id=? AND target_id=?')
            ->execute([$source, $target]);
        return true;
    }
    return namyu_db()
        ->prepare(
            'INSERT INTO character_relations(character_id,target_id,label,description) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE label=VALUES(label),description=VALUES(description)',
        )
        ->execute([$source, $target, mb_substr(trim($label), 0, 100), mb_substr($description, 0, 3000)]);
}

function namyu_cleanup_history(int $days = 90): void
{
    $days = max(30, min(3650, $days));
    $db = namyu_db();
    $db->beginTransaction();
    try {
        foreach (['audit_logs', 'login_attempts', 'notifications', 'presence'] as $table) {
            $column = $table === 'presence' ? 'updated_at' : 'created_at';
            $db->exec(
                'DELETE FROM `' .
                    $table .
                    '` WHERE `' .
                    $column .
                    '`<DATE_SUB(NOW(),INTERVAL ' .
                    $days .
                    ' DAY)',
            );
        }
        $db->exec('DELETE FROM remember_tokens WHERE expires_at<NOW()');
        $db->exec('DELETE FROM password_resets WHERE expires_at<NOW()');
        $db->exec(
            'DELETE r FROM page_revisions r JOIN (SELECT page_key,MAX(id) AS keep_id FROM page_revisions GROUP BY page_key) latest ON latest.page_key=r.page_key WHERE r.id<>latest.keep_id AND r.created_at<DATE_SUB(NOW(),INTERVAL ' .
                $days .
                ' DAY)',
        );
        $db->commit();
        foreach (['audit_logs', 'login_attempts', 'notifications', 'chat_messages'] as $table) {
            namyu_trim_excess_records($table, 1000);
        }
        namyu_audit('history.cleanup', 'system', 'retention', (string) $days . ' days');
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
