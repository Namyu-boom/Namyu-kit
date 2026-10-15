<?php
$notificationQuery = namyu_db()->prepare(
    "SELECT id,title,href,is_read,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100",
);
$notificationQuery->execute([(int) $user["id"]]);
$blockedQuery = namyu_db()->prepare(
    'SELECT b.blocked_id,COALESCE((SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ", ") FROM characters c WHERE c.owner_id=b.blocked_id AND c.status="approved"),"공개 캐릭터 없음") AS display_name FROM user_blocks b WHERE b.user_id=?',
);
$blockedQuery->execute([(int) $user["id"]]);
?>
<section class="public-board-form">
    <h2>알림</h2>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= namyu_escape(
        namyu_csrf_token(),
    ) ?>"><button name="action" value="notifications-read">모두 읽음</button></form>
    <div class="notice-list">
        <?php foreach ($notificationQuery->fetchAll() as $notification): ?>
        <a href="<?= namyu_escape(namyu_safe_link($notification["href"])) ?>"><strong><?=
        ($notification["is_read"] ? "" : "● ") .
namyu_escape($notification["title"])
?></strong><time><?= namyu_escape($notification["created_at"]) ?></time></a>
        <?php endforeach; ?>
    </div>
    <h2>캐릭터 차단</h2>
    <p>선택한 캐릭터의 소유 회원과의 연락을 차단합니다.</p>
    <form method="get"><label>캐릭터명<input name="character_name" maxlength="80" value="<?= namyu_escape($_GET['character_name']??'') ?>"></label><button>캐릭터 검색</button></form>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= namyu_escape(
        namyu_csrf_token(),
    ) ?>"><label>캐릭터<select name="target_character" required><?php foreach(namyu_character_search((string)($_GET['character_name']??''),(int)$user['id']) as $candidate): ?><option value="<?= (int)$candidate['id'] ?>"><?= namyu_escape($candidate['name']) ?> · #<?= (int)$candidate['id'] ?></option><?php endforeach; ?></select></label><button name="action" value="block">차단</button></form>
    <?php foreach ($blockedQuery->fetchAll() as $blocked): ?>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= namyu_escape(
        namyu_csrf_token(),
    ) ?>"><input type="hidden" name="target_id" value="<?= (int) $blocked[
    "blocked_id"
] ?>"><span><?= namyu_escape(
    $blocked["display_name"],
) ?></span><button name="action" value="unblock">차단 해제</button></form>
    <?php endforeach; ?>
</section>
