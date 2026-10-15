<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } else {
        $id = max(0, (int) ($_POST['user_id'] ?? 0));
        $action = (string) ($_POST['action'] ?? '');
        $targetUser = $id > 0 ? namyu_user($id) : null;
        $isOwnerOp = namyu_is_owner();

        if ($action === 'update') {
            if ($targetUser && (($targetUser['role'] === 'owner') || (($_POST['role'] ?? '') === 'owner')) && !$isOwnerOp) {
                $error = '총괄 관리자 정보 및 권한은 총괄 관리자만 변경할 수 있습니다.';
            } elseif (namyu_update_user($id, $_POST, true)) {
                namyu_redirect('/admin/members?saved=1');
            } else {
                $error = '회원 정보를 저장하지 못했습니다.';
            }
        } elseif ($action === 'password') {
            if ($targetUser && ($targetUser['role'] === 'owner') && !$isOwnerOp) {
                $error = '총괄 관리자의 비밀번호는 총괄 관리자만 변경할 수 있습니다.';
            } elseif (namyu_change_password($id, '', (string) ($_POST['password'] ?? ''), true)) {
                namyu_redirect('/admin/members?saved=1');
            } else {
                $error = '비밀번호는 8자 이상, 72바이트 이하로 입력해 주세요.';
            }
        } else {
            $error = '요청을 처리하지 못했습니다.';
        }
    }
}
$isOwnerOp = namyu_is_owner();
$q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
$users = array_values(
    array_filter(namyu_users(), static function (array $user) use ($q): bool {
        return $q === '' ||
            str_contains(mb_strtolower((string) $user['username']), $q) ||
            str_contains(mb_strtolower((string) $user['email']), $q) ||
            str_contains(mb_strtolower((string) $user['displayName']), $q);
    }),
);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>회원 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
    </head>
    <body class="admin-page board-admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav></nav>
            </aside>
            <main>
                <header>
                    <div>
                        <p>회원</p>
                        <h1>회원 관리</h1>
                        <span>회원 검색, 활성화, 권한 변경을 처리합니다.</span>
                    </div>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <form class="board-search-form" method="get">
                    <input name="q" value="<?= $escape($q) ?>" placeholder="아이디, 이메일, 표시 이름 검색" />
                    <button type="submit">검색</button>
                </form>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>회원 목록</h2>
                            <p>소유자 권한은 신중하게 변경해 주세요.</p>
                        </div>
                        <span><?= count($users) ?>명</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($users as $member): ?>
                        <article>
                            <div>
                                <strong><?= $escape($member['displayName']) ?></strong>
                                <span><?= $escape($member['username']) ?> · <?= $escape($member['email']) ?> · <?= $escape($member['role']) ?></span>
                            </div>
                            <?php if ($member['role'] === 'owner' && !$isOwnerOp): ?>
                            <div style="font-size:0.875rem;color:var(--muted);padding:8px 0;">총괄 관리자 계정 (총괄 관리자만 수정 가능)</div>
                            <?php else: ?>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                <input type="hidden" name="action" value="update" />
                                <input type="hidden" name="user_id" value="<?= (int) $member['id'] ?>" />
                                <input name="displayName" maxlength="100" value="<?= $escape($member['displayName']) ?>" />
                                <input type="email" name="email" value="<?= $escape($member['email']) ?>" />
                                <select name="role">
                                    <option value="member" <?= $member['role'] === 'member' ? ' selected' : '' ?>>회원</option>
                                    <option value="admin" <?= $member['role'] === 'admin' ? ' selected' : '' ?>>관리자</option>
                                    <?php if ($isOwnerOp): ?>
                                    <option value="owner" <?= $member['role'] === 'owner' ? ' selected' : '' ?>>소유자</option>
                                    <?php endif; ?>
                                </select>
                                <select name="active">
                                    <option value="1" <?= (int) $member['active'] === 1 ? ' selected' : '' ?>>활성</option>
                                    <option value="0" <?= (int) $member['active'] === 0 ? ' selected' : '' ?>>정지</option>
                                </select>
                                <button type="submit">저장</button>
                            </form>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                <input type="hidden" name="action" value="password" />
                                <input type="hidden" name="user_id" value="<?= (int) $member['id'] ?>" />
                                <input type="password" name="password" minlength="8" placeholder="새 비밀번호" />
                                <button type="submit">비밀번호 변경</button>
                            </form>
                            <?php endif; ?>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            </main>
        </div>
    </body>
</html>
