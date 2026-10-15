<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$editId = max(0, (int) ($_GET['edit'] ?? 0));
$editing = $editId > 0 ? namyu_character($editId, true) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } else {
        $action = (string) ($_POST['action'] ?? 'save');
        if ($action === 'delete') {
            if (namyu_delete_character(max(0, (int) ($_POST['character_id'] ?? 0)))) {
                namyu_redirect('/admin/characters?saved=1');
            } else {
                $error = '삭제하지 못했습니다.';
            }
        } else {
            if (($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $image = namyu_store_uploaded_image($_FILES['image'] ?? null);
                if ($image === null) {
                    $error = '이미지는 100MB 이하의 PNG, JPEG, WebP, GIF 파일만 올릴 수 있습니다.';
                } else {
                    $_POST['imagePath'] = $image;
                }
            }
            if ($error === '') {
                $saved = namyu_save_character($_POST, max(0, (int) ($_POST['character_id'] ?? 0)) ?: null, true);
                if ($saved !== null) {
                    namyu_redirect('/admin/characters?saved=1');
                }
                $error = '이름, 프로필 및 필수 항목을 확인해 주세요.';
            }
        }
    }
}
$q = trim((string) ($_GET['q'] ?? ''));
$characters = namyu_characters(true, $q);
$showForm =
    $editId > 0 ||
    isset($_GET['new']) ||
    ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? 'save') !== 'delete');
if ($editId > 0 && $editing === null) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    return;
}
if ($error !== '' && $showForm) {
    $editing = array_replace($editing ?? [], $_POST);
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>캐릭터 관리 · NAMYU KIT</title>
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
                        <p>캐릭터</p>
                        <h1>캐릭터 관리</h1>
                        <span>신청 승인, 반려, 공개 숨김과 프로필 편집을 처리합니다.</span>
                    </div>
                    <a href="/characters" target="_blank" rel="noopener">공개 목록 보기 ↗</a>
                    <nav class="board-local-nav">
                        <a href="/admin/characters">&#47785;&#47197;</a>
                        <a href="/admin/characters?new=1">&#52628;&#44032;</a>
                    </nav>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <?php if($showForm): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2><?= $editing === null ? '캐릭터 등록' : '캐릭터 수정' ?></h2>
                            <p>승인 상태가 공개 목록 노출을 결정합니다.</p>
                        </div>
                    </div>
                    <form method="post" class="settings-form board-detail-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="save" />
                        <input type="hidden" name="character_id" value="<?= (int) ($editing['id'] ?? 0) ?>" />
                        <div class="field-grid">
                            <label>
                                &#49548;&#50976; &#54924;&#50896;
                                <select name="ownerId">
                                    <option value="0">&#48120;&#51648;&#51221;</option>
                                    <?php foreach(namyu_users() as $owner): ?>
                                    <option value="<?= (int) $owner['id'] ?>" <?= (int) ($editing['ownerId'] ?? 0) === (int) $owner['id'] ? ' selected' : '' ?>><?= $escape($owner['displayName']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                이름
                                <input name="name" maxlength="100" required value="<?= $escape($editing['name'] ?? '') ?>" />
                            </label>
                            <label>
                                상태
                                <select name="status">
                                    <option value="pending" <?= ($editing['status'] ?? 'pending') === 'pending' ? ' selected' : '' ?>>대기</option>
                                    <option value="approved" <?= ($editing['status'] ?? '') === 'approved' ? ' selected' : '' ?>>승인</option>
                                    <option value="rejected" <?= ($editing['status'] ?? '') === 'rejected' ? ' selected' : '' ?>>반려</option>
                                    <option value="hidden" <?= ($editing['status'] ?? '') === 'hidden' ? ' selected' : '' ?>>숨김</option>
                                </select>
                            </label>
                            <?php if (namyu_growth_enabled()): ?>
                            <label>
                                성장 단계
                                <input name="growthStage" maxlength="80" value="<?= $escape($editing['growthStage'] ?? '') ?>" />
                            </label>
                            <?php endif; ?>
                            <label class="full">
                                한 줄 소개
                                <input name="summary" maxlength="255" value="<?= $escape($editing['summary'] ?? '') ?>" />
                            </label>
                            <input
                                type="hidden"
                                name="imagePath"
                                value="<?= $escape($editing['imagePath'] ?? '') ?>"
                               
                            />
                            <label class="full">
                                이미지 첨부
                                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" />
                            </label>
                            <label class="full">
                                프로필
                                <textarea name="profile" rows="10" required><?= $escape($editing['profile'] ?? '') ?></textarea>
                            </label>
                        </div>
                        <?php require __DIR__ . "/../character/character-fields-form.php"; ?>
                        <?php require __DIR__ . "/../character/character-stats-form.php"; ?>
                        <?php require __DIR__ . "/../character/character-skills-form.php"; ?>
                        <div class="save-bar">
                            <a href="/admin/characters">새 캐릭터</a>
                            <button type="submit">저장</button>
                        </div>
                    </form>
                </section>
                <form class="board-search-form" method="get">
                    <input name="q" value="<?= $escape($q) ?>" placeholder="캐릭터 검색" />
                    <button type="submit">검색</button>
                </form>
                <?php endif; ?>
                <?php if(!$showForm): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>캐릭터 목록</h2>
                            <p>승인 대기 항목을 확인하고 처리합니다.</p>
                        </div>
                        <span><?= count($characters) ?>명</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($characters as $item): ?>
                        <article>
                            <div>
                                <strong><?= $escape($item['name']) ?></strong>
                                <span><?= $escape($item['status']) ?> · <?= $escape($item['ownerName'] ?? '소유자 없음') ?> · <?= $escape($item['summary']) ?></span>
                            </div>
                            <div>
                                <a href="/admin/characters?edit=<?= (int) $item['id'] ?>">수정</a>
                                <a href="/characters?id=<?= (int) $item['id'] ?>" target="_blank" rel="noopener">보기</a>
                                <form
                                    method="post"
                                    data-confirm="이 캐릭터를 삭제할까요?"
                                    enctype="multipart/form-data"
                                >
                                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="character_id" value="<?= (int) $item['id'] ?>" />
                                    <button type="submit">삭제</button>
                                </form>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
