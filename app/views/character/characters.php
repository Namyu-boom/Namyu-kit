<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
$mode = (string) ($_GET["mode"] ?? "");
$id = max(0, (int) ($_GET["id"] ?? 0));
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if ($user === null) {
        namyu_redirect("/login?next=/characters?mode=apply");
    } elseif (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다. 다시 시도해 주세요.";
    } elseif (($_POST['action'] ?? '') === 'skills') {
        if (namyu_save_profile_skills($id, (int) $user['id'], $_POST['skills'] ?? [])) namyu_redirect('/characters?id='.$id.'&saved=1');
        $error = '스킬 선택과 캐릭터 소유 권한을 확인해 주세요.';
    } elseif (($_POST["action"] ?? "") === "relation") {
        if (
            namyu_save_relation(
                $id,
                max(0, (int) ($_POST["target_id"] ?? 0)),
                (string) ($_POST["label"] ?? ""),
                (string) ($_POST["description"] ?? ""),
            )
        ) {
            namyu_redirect("/characters?id=" . $id);
        }
        $error = "관계를 저장할 권한과 대상 캐릭터를 확인해 주세요.";
    } else {
        if (($_FILES["image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $image = namyu_store_uploaded_image($_FILES["image"] ?? null);
            if ($image === null) {
                $error = "이미지는 100MB 이하의 PNG, JPEG, WebP, GIF 파일만 올릴 수 있습니다.";
            } else {
                $_POST["imagePath"] = $image;
            }
        }
        if ($error === "") {
            $saved = namyu_save_character($_POST, null, false);
            if ($saved !== null) {
                namyu_redirect("/characters?applied=1");
            }
            $error = "이름, 프로필 및 필수 항목을 확인해 주세요.";
        }
    }
}
$character = $id > 0 ? namyu_character($id, false) : null;
if ($id > 0 && $character === null && $user) {
    $ownedCharacter = namyu_character($id, true);
    if ($ownedCharacter && (int) $ownedCharacter['ownerId'] === (int) $user['id']) $character = $ownedCharacter;
}
if ($id > 0 && $character === null) {
    http_response_code(404);
}
$q = trim((string) ($_GET["q"] ?? ""));
$characters = $id === 0 && $mode !== "apply" ? namyu_characters(false, $q) : [];
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>캐릭터 · <?= $escape($site["name"] ?? "NAMYU") ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site["name"] ?? "NAMYU") ?>
            </a>
            <nav>
                <a href="/board/notice">공지</a>
                <a href="/characters" aria-current="page">캐릭터</a>
                <a href="/world">세계관</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell public-board-shell">
            <?php if ($mode === "apply"): ?>
            <a class="notice-back" href="/characters">← 목록으로</a>
            <header class="notice-heading">
                <p>캐릭터</p>
                <h1>캐릭터 신청</h1>
                <span>관리자 승인 후 공개 목록에 표시됩니다.</span>
            </header>
            <?php if ($user === null): ?>
            <p>
                <a href="/login?next=/characters?mode=apply">로그인</a>
                후 신청할 수 있습니다.
            </p>
            <?php else: ?>
            <?php if ($error !== ""): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <form method="post" class="public-board-form" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                <label>
                    이름
                    <input name="name" maxlength="100" required />
                </label>
                <label>
                    한 줄 소개
                    <input name="summary" maxlength="255" />
                </label>
                <?php if (namyu_growth_enabled()): ?>
                <label>
                    성장 단계
                    <input name="growthStage" maxlength="80" />
                </label>
                <?php endif; ?>
                <input type="hidden" name="imagePath" />
                <label>
                    이미지 첨부
                    <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" />
                </label>
                <label>
                    프로필
                    <textarea name="profile" rows="14" required></textarea>
                </label>
                <?php require __DIR__ . "/character-fields-form.php"; ?>
                <?php require __DIR__ . "/character-stats-form.php"; ?>
                <?php require __DIR__ . "/character-skills-form.php"; ?>
                <button type="submit">신청하기</button>
            </form>
            <?php endif; ?>
            <?php elseif ($id > 0): ?>
            <?php if ($character === null): ?>
            <h1>캐릭터를 찾을 수 없습니다.</h1>
            <p><a href="/characters">목록으로</a></p>
            <?php else: ?>
            <a class="notice-back" href="/characters">← 목록으로</a>
            <article class="notice-detail">
                <?php
                $characterRoom = namyu_room((int) $character["id"]);
                if ($characterRoom && (int) $characterRoom["enabled"]): ?>
                <a class="notice-back" href="/myroom?character=<?= (int) $character["id"] ?>">
                    &#47560;&#51060;&#47352; &#48169;&#47928;
                </a>
                <?php endif;
                ?>
                <?php if (($character["imagePath"] ?? "") !== ""): ?>
                <img class="board-detail-image" src="<?= $escape($character["imagePath"]) ?>" alt="" />
                <?php endif; ?>
                <header>
                    <?php if (namyu_growth_enabled() && $character["growthStage"] !== ""): ?>
                    <span><?= $escape($character["growthStage"]) ?></span>
                    <?php endif; ?>
                    <h1><?= $escape($character["name"]) ?></h1>
                    <time><?= $escape($character['name']) ?></time>
                </header>
                <p class="board-meta-line"><?= $escape($character["summary"]) ?></p>
                <div><?= nl2br($escape($character["profile"])) ?></div>
                <?php require __DIR__ . "/character-fields-display.php"; ?>
                <?php require __DIR__ . "/relations-history.php"; ?>
                <?php require __DIR__ . "/character-stats-display.php"; ?>
                <h2>스킬</h2>
                <?php if ($character['status'] === 'approved'): ?><p>승인된 프로필과 스킬은 수정할 수 없습니다. 정정은 관리자에게 요청해 주세요.</p><?php endif; ?>
                <?php foreach (namyu_character_skills((int) $character['id']) as $skill): ?>
                <p><?= $escape($skill['name']) ?> · 마력 <?= (int) $skill['manaCost'] ?> / 체력 <?= (int) ($skill['healthCost'] ?? 0) ?> · <?= $escape($skill['formula']) ?></p>
                <?php endforeach; ?>
                <?php if ($user && (int) $character['ownerId'] === (int) $user['id'] && $character['status'] === 'pending'): ?>
                <?php if ($error !== ''): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
                <form method="post" class="public-board-form">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
                    <input type="hidden" name="action" value="skills">
                    <?php $editing = $character; require __DIR__ . '/character-skills-form.php'; ?>
                    <button type="submit">스킬 저장</button>
                </form>
                <?php endif; ?>
            </article>
            <?php endif; ?>
            <?php else: ?>
            <header class="notice-heading">
                <p>캐릭터</p>
                <h1>캐릭터</h1>
                <span>승인된 캐릭터를 확인합니다.</span>
                <a class="board-write-link" href="/characters?mode=apply">캐릭터 신청</a>
            </header>
            <?php if (($_GET["applied"] ?? "") === "1"): ?>
            <p class="board-form-error">신청을 접수했습니다. 승인 후 공개됩니다.</p>
            <?php endif; ?>
            <form class="board-search-form" method="get">
                <input name="q" maxlength="80" value="<?= $escape($q) ?>" placeholder="캐릭터 검색" />
                <button type="submit">검색</button>
            </form>
            <div class="public-gallery-list">
                <?php foreach ($characters as $item): ?>
                <a href="/characters?id=<?= (int) $item["id"] ?>">
                    <?php if (($item["imagePath"] ?? "") !== ""): ?>
                    <img src="<?= $escape($item["imagePath"]) ?>" alt="" />
                    <?php else: ?>
                    <span class="gallery-placeholder">이미지 없음</span>
                    <?php endif; ?>
                    <strong><?= $escape($item["name"]) ?></strong>
                    <small><?= $escape($item["summary"]) ?></small>
                </a>
                <?php endforeach; ?>
                <?php if ($characters === []): ?>
                <p class="notice-empty">공개된 캐릭터가 없습니다.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </main>
    </body>
</html>
