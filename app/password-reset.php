<?php
declare(strict_types=1);

function namyu_issue_password_reset(int $user): string
{
    $token = bin2hex(random_bytes(32));
    namyu_db()
        ->prepare('DELETE FROM password_resets WHERE user_id=?')
        ->execute([$user]);
    namyu_db()
        ->prepare(
            'INSERT INTO password_resets(token_hash,user_id,expires_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))',
        )
        ->execute([hash('sha256', $token), $user]);
    return $token;
}
function namyu_complete_password_reset(string $token, string $password): bool
{
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1 || mb_strlen($password) < 8 || strlen($password) > 72) {
        return false;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'SELECT r.user_id FROM password_resets r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.expires_at>NOW() AND u.active=1 FOR UPDATE',
        );
        $stmt->execute([hash('sha256', $token)]);
        $user = $stmt->fetchColumn();
        if (!$user) {
            $db->rollBack();
            return false;
        }
        $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([
            password_hash($password, PASSWORD_DEFAULT),
            $user,
        ]);
        $db->prepare('DELETE FROM password_resets WHERE user_id=?')->execute([$user]);
        $db->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$user]);
        $db->commit();
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}
function namyu_request_password_reset(string $email): void
{
    $identifier = 'reset:' . hash('sha256', strtolower(trim($email)));
    $ip = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
    $db = namyu_db();
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE (identifier=? OR ip_address=?) AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE) AND identifier LIKE "reset:%"',
    );
    $stmt->execute([$identifier, $ip]);
    if ((int) $stmt->fetchColumn() >= 3) {
        return;
    }
    $db->prepare('INSERT INTO login_attempts(identifier,ip_address,success) VALUES (?,?,0)')->execute([
        $identifier,
        $ip,
    ]);
    $base = rtrim((string) (getenv('NAMYU_PUBLIC_URL') ?: namyu_site_config()['publicUrl'] ?? ''), '/');
    if (!filter_var($base, FILTER_VALIDATE_URL) || parse_url($base, PHP_URL_SCHEME) !== 'https') {
        return;
    }
    $stmt = $db->prepare('SELECT id,email FROM users WHERE email=? AND active=1');
    $stmt->execute([trim($email)]);
    $user = $stmt->fetch();
    if (!$user || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
        return;
    }
    $token = namyu_issue_password_reset((int) $user['id']);
    $link = $base . '/reset-password?token=' . rawurlencode($token);
    if (
        !mail(
            $user['email'],
            'NAMYU KIT password reset',
            "비밀번호 재설정 링크입니다. 30분 동안 한 번 사용할 수 있습니다.\n\n" . $link,
            "Content-Type: text/plain; charset=UTF-8\r\n",
        )
    ) {
        error_log('NAMYU password reset mail delivery failed');
    }
}
