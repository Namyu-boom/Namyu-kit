<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
if ($user === null) {
    namyu_redirect("/login?next=/mypage");
}
$error = "";
$success = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다. 다시 시도해 주세요.";
    } elseif (($_POST["action"] ?? "") === "notifications-read") {
        namyu_db()
            ->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")
            ->execute([(int) $user["id"]]);
        $success = "알림을 읽음으로 표시했습니다.";
    } elseif (in_array($_POST["action"] ?? "", ["block", "unblock"], true)) {
        $target = max(0, (int) ($_POST["target_id"] ?? 0));
        if (($_POST['action']??'')==='block') {
            $targetCharacter=namyu_character((int)($_POST['target_character']??0));
            $target=(int)($targetCharacter['ownerId']??0);
        }
        if ($target > 0 && $target !== (int) $user["id"] && namyu_user($target) !== null) {
            if ($_POST["action"] === "block") {
                namyu_db()
                    ->prepare("INSERT IGNORE INTO user_blocks(user_id,blocked_id) VALUES (?,?)")
                    ->execute([(int) $user["id"], $target]);
            } else {
                namyu_db()
                    ->prepare("DELETE FROM user_blocks WHERE user_id=? AND blocked_id=?")
                    ->execute([(int) $user["id"], $target]);
            }
            $success = "차단 설정을 저장했습니다.";
        } else {
            $error = "대상 회원을 확인해 주세요.";
        }
    } elseif (($_POST["action"] ?? "") === "profile") {
        if (namyu_update_user((int) $user["id"], $_POST, false)) {
            $success = "회원 정보를 저장했습니다.";
            $user = namyu_current_user();
        } else {
            $error = "회원 정보를 저장하지 못했습니다.";
        }
    } elseif (($_POST["action"] ?? "") === "password") {
        if ((string) ($_POST["next_password"] ?? "") !== (string) ($_POST["next_password_confirm"] ?? "")) {
            $error = "새 비밀번호 확인이 일치하지 않습니다.";
        } elseif (
            namyu_change_password(
                (int) $user["id"],
                (string) ($_POST["current_password"] ?? ""),
                (string) ($_POST["next_password"] ?? ""),
                false,
            )
        ) {
            $success = "비밀번호를 변경했습니다.";
        } else {
            $error = "현재 비밀번호와 새 비밀번호를 확인해 주세요.";
        }
    } elseif (($_POST["action"] ?? "") === "withdraw") {
        if ((string) ($_POST["confirmation"] ?? "") !== "회원 탈퇴") {
            $error = "확인 문구를 정확히 입력해 주세요.";
        } elseif (namyu_withdraw_user((int) $user["id"], (string) ($_POST["current_password"] ?? ""))) {
            namyu_logout_user();
            namyu_redirect("/home?withdrawn=1");
        } else {
            $error = "현재 비밀번호를 확인해 주세요. 마지막 소유자 계정은 탈퇴할 수 없습니다.";
        }
    }
}
$stmt = namyu_db()->prepare(
    "SELECT p.id,p.title,p.created_at AS createdAt,b.slug,b.name AS boardName FROM posts p JOIN boards b ON b.id=p.board_id WHERE p.author_id=? ORDER BY p.id DESC LIMIT 20",
);
$stmt->execute([(int) $user["id"]]);
$myPosts = $stmt->fetchAll() ?: [];
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>마이페이지 · <?= $escape($site["name"] ?? "NAMYU") ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site["name"] ?? "NAMYU") ?>
            </a>
            <nav>
                <a href="/board/notice">공지</a>
                <a href="/characters">캐릭터</a>
                <a href="/mypage" aria-current="page">마이페이지</a>
            </nav>
            <a href="/login">계정</a>
        </header>
        <main class="feature-shell">
            <p class="feature-label">마이페이지</p>
            <h1><?= $escape($user["displayName"]) ?></h1>
            <p><?= $escape($user["username"]) ?> · <?= $escape($user["email"]) ?> · <?= $escape(
     $user["role"],
 ) ?></p>
            <?php if ($success !== ""): ?>
            <div class="admin-alert success"><?= $escape($success) ?></div>
            <?php endif; ?>
            <?php if ($error !== ""): ?>
            <div class="admin-alert error"><?= $escape($error) ?></div>
            <?php endif; ?>
            <div class="notice-admin-grid">
                <section>
                    <h2>내 정보</h2>
                    <form class="settings-form" method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="profile" />
                        <label>
                            표시 이름
                            <input name="displayName" maxlength="100" required value="<?= $escape(
                                $user["displayName"],
                            ) ?>" />
                        </label>
                        <label>
                            이메일
                            <input type="email" name="email" required value="<?= $escape(
                                $user["email"],
                            ) ?>" />
                        </label>
                        <button type="submit">저장</button>
                    </form>
                </section>
                <section>
                    <h2>비밀번호 변경</h2>
                    <form class="settings-form" method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="password" />
                        <label>
                            현재 비밀번호
                            <input type="password" name="current_password" required />
                        </label>
                        <label>
                            새 비밀번호
                            <input type="password" name="next_password" minlength="8" required />
                        </label>
                        <label>
                            새 비밀번호 확인
                            <input type="password" name="next_password_confirm" minlength="8" required />
                        </label>
                        <button type="submit">변경</button>
                    </form>
                </section>
            </div>
            <section>
                <h2>내가 쓴 글</h2>
                <div class="notice-list">
                    <?php foreach ($myPosts as $post): ?>
                    <a href="/board/<?= $escape($post["slug"]) ?>?id=<?= (int) $post["id"] ?>">
                        <strong><?= $escape($post["title"]) ?></strong>
                        <time><?= $escape($post["boardName"]) ?> · <?= $escape(
     substr((string) $post["createdAt"], 0, 10),
 ) ?></time>
                    </a>
                    <?php endforeach; ?>
                    <?php if ($myPosts === []): ?>
                    <p class="notice-empty">작성한 글이 없습니다.</p>
                    <?php endif; ?>
                </div>
            </section>
            <?php require __DIR__ . "/../character/my-characters.php"; ?>
            <?php require __DIR__ . "/notifications.php"; ?>
        </main>
    </body>
</html>
