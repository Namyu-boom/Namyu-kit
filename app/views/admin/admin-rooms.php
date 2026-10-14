<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $v): string => namyu_escape($v);
$id = max(0, (int) ($_GET['character'] ?? 0));
$character = $id ? namyu_character($id, true) : null;
$error = '';
if ($id && !$character) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } elseif (namyu_assign_room($id, (string) ($_POST['name'] ?? ''), isset($_POST['enabled']))) {
        namyu_redirect('/admin/rooms?character=' . $id . '&saved=1');
    } else {
        $error = '방 이름을 확인해 주세요.';
    }
}
$room = $id ? namyu_room($id) : null;
$characters = $id ? [] : namyu_characters(true);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>마이룸 관리</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside><nav></nav></aside>
            <main>
                <header>
                    <h1>캐릭터별 마이룸</h1>
                    <a href="/admin/rooms">목록</a>
                </header>
                <?php if($error): ?>
                <p class="admin-alert error"><?= $escape($error) ?></p>
                <?php endif; ?>
                <?php if(isset($_GET['saved'])): ?>
                <p class="admin-alert success">저장했습니다.</p>
                <?php endif; ?>
                <?php if($character): ?>
                <form method="post" class="settings-form">
                    <h2><?= $escape($character['name']) ?></h2>
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <label>
                        방 이름
                        <input name="name" maxlength="100" required value="<?= $escape($room['name'] ?? $character['name'] . '의 방') ?>" />
                    </label>
                    <label>
                        <input name="enabled" type="checkbox" value="1" <?= !$room || (int) $room['enabled'] ? ' checked' : '' ?> />
                        마이룸 사용
                    </label>
                    <button>부여·설정 저장</button>
                    <?php if($room): ?>
                    <a href="/myroom?character=<?= $id ?>">마이룸 보기</a>
                    <?php endif; ?>
                </form>
                <?php else: ?>
                <section class="board-detail-section">
                    <div class="board-post-list">
                        <?php foreach($characters as $row): $assigned=namyu_room((int)$row['id']); ?>
                        <article>
                            <div>
                                <strong><?= $escape($row['name']) ?></strong>
                                <span><?= $assigned ? ((int) $assigned['enabled'] ? '마이룸 사용 중' : '사용 중지') : '미부여' ?></span>
                            </div>
                            <a href="/admin/rooms?character=<?= (int) $row['id'] ?>">방 부여·설정</a>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
