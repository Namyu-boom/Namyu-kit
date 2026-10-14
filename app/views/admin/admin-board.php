<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$board = namyu_board($boardAdminId ?? 0);
if ($board === null) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    exit();
}
$error = '';
$editPostId = max(0, (int) ($_GET['edit'] ?? 0));
$editingPost = $editPostId > 0 ? namyu_board_post((int) $board['id'], $editPostId, true) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } else {
        $action = (string) ($_POST['action'] ?? 'settings');
        if ($action === 'settings') {
            if (namyu_update_board((int) $board['id'], $_POST)) {
                namyu_redirect('/admin/boards/' . (int) $board['id'] . '?saved=1');
            } else {
                $error = '게시판 설정을 저장하지 못했습니다.';
            }
        } elseif ($action === 'save-post') {
            if (($_FILES['thumbnail']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $thumbnailUrl = null;
                $thumbnail = namyu_store_uploaded_image($_FILES['thumbnail'] ?? null, 104857600, $thumbnailUrl);
                if ($thumbnail === null) {
                    $error = '대표 이미지는 100MB 이하의 PNG, JPEG, WebP, GIF 파일만 올릴 수 있습니다.';
                } else {
                    $_POST['thumbnailPath'] = $thumbnailUrl ?? $thumbnail;
                }
            }
            if ($error === '') {
                $saved = namyu_save_board_post(
                    (int) $board['id'],
                    $_POST,
                    max(0, (int) ($_POST['post_id'] ?? 0)) ?: null,
                );
                if ($saved !== null) {
                    namyu_redirect('/admin/boards/' . (int) $board['id'] . '?post_saved=1');
                } else {
                    $error = '제목과 내용을 입력해 주세요.';
                }
            }
        } elseif ($action === 'delete-post') {
            if (namyu_delete_board_post((int) $board['id'], max(0, (int) ($_POST['post_id'] ?? 0)))) {
                namyu_redirect('/admin/boards/' . (int) $board['id'] . '?post_deleted=1');
            } else {
                $error = '게시글을 삭제하지 못했습니다.';
            }
        } elseif ($action === 'delete-board') {
            if (namyu_delete_board((int) $board['id'])) {
                namyu_redirect('/admin/boards?deleted=1');
            } else {
                $error = '기본 공지 게시판은 삭제할 수 없습니다.';
            }
        }
    }
}
$mode = (string) ($_GET['mode'] ?? 'posts');
if ($editPostId > 0) {
    $mode = 'write';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '') {
    $mode = ($_POST['action'] ?? '') === 'save-post' ? 'write' : 'settings';
}
$board = namyu_board((int) $board['id']) ?? $board;
$posts = namyu_board_posts((int) $board['id']);
if ($editPostId > 0 && $editingPost === null) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    return;
}
if ($error !== '' && $mode === 'write') {
    $editingPost = array_replace($editingPost ?? [], $_POST);
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title><?= $escape($board['name']) ?> 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css?v=20261012-2" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css?v=20261012-1" />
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
                        <a class="back-link" href="/admin/boards">← 게시판 목록</a>
                        <h1><?= $escape($board['name']) ?></h1>
                        <span>/board/<?= $escape($board['slug']) ?> · 게시판별 관리</span>
                    </div>
                    <a href="/board/<?= $escape($board['slug']) ?>" target="_blank" rel="noopener">게시판 보기 ↗</a>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">게시판 설정을 저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <nav class="board-local-nav">
                    <a href="/admin/boards/<?= (int) $board['id'] ?>?mode=settings">기본 설정</a>
                    <a href="/admin/boards/<?= (int) $board['id'] ?>?mode=write">게시글 작성</a>
                    <a href="/admin/boards/<?= (int) $board['id'] ?>">
                        게시글 관리
                        <span><?= count($posts) ?></span>
                    </a>
                    <?php if($board['slug']==='notice'): ?>
                    <a href="/admin/notices">공지 작성 ↗</a>
                    <?php endif; ?>
                </nav>
                <?php if($mode==='settings'): ?>
                <section id="settings" class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>기본 설정</h2>
                            <p>이 게시판에만 적용되는 표시 방식과 권한을 설정합니다.</p>
                        </div>
                        <span><?= $board['displayType'] === 'gallery' ? '이미지 게시판' : '일반 게시판' ?></span>
                    </div>
                    <form method="post" class="settings-form board-detail-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="settings" />
                        <input type="hidden" name="id" value="<?= (int) $board['id'] ?>" />
                        <div class="field-grid">
                            <label>
                                게시판 이름
                                <input name="name" maxlength="100" required value="<?= $escape($board['name']) ?>" />
                            </label>
                            <label>
                                게시판 유형
                                <select name="displayType">
                                    <option value="list" <?= $board['displayType'] === 'list' ? ' selected' : '' ?>>일반 게시판</option>
                                    <option value="gallery" <?= $board['displayType'] === 'gallery' ? ' selected' : '' ?>>이미지 게시판</option>
                                </select>
                            </label>
                            <label class="full">
                                설명
                                <input name="description" maxlength="255" value="<?= $escape($board['description']) ?>" />
                            </label>
                            <label>
                                읽기 권한
                                <select name="readPermission">
                                    <option value="all" <?= ($board['readPermission'] ?? 'all') === 'all' ? ' selected' : '' ?>>전체 공개</option>
                                    <option value="member" <?= ($board['readPermission'] ?? '') === 'member' ? ' selected' : '' ?>>회원만</option>
                                    <option value="admin" <?= ($board['readPermission'] ?? '') === 'admin' ? ' selected' : '' ?>>관리자만</option>
                                </select>
                            </label>
                            <label>
                                쓰기 권한
                                <select name="writePermission">
                                    <option value="member" <?= ($board['writePermission'] ?? 'member') === 'member' ? ' selected' : '' ?>>회원 이상</option>
                                    <option value="admin" <?= ($board['writePermission'] ?? '') === 'admin' ? ' selected' : '' ?>>관리자만</option>
                                </select>
                            </label>
                            <label>
                                댓글 권한
                                <select name="commentPermission">
                                    <option value="member" <?= ($board['commentPermission'] ?? 'member') === 'member' ? ' selected' : '' ?>>회원 이상</option>
                                    <option value="admin" <?= ($board['commentPermission'] ?? '') === 'admin' ? ' selected' : '' ?>>관리자만</option>
                                </select>
                            </label>
                            <label>
                                목록 수
                                <input type="number" name="postsPerPage" min="5" max="100" value="<?= (int) $board['postsPerPage'] ?>" />
                            </label>
                            <label>
                                썸네일 너비
                                <input
                                    type="number"
                                    name="thumbnailWidth"
                                    min="80"
                                    max="1920"
                                    value="<?= (int) $board['thumbnailWidth'] ?>"
                                />
                            </label>
                            <label>
                                썸네일 높이
                                <input
                                    type="number"
                                    name="thumbnailHeight"
                                    min="80"
                                    max="1920"
                                    value="<?= (int) $board['thumbnailHeight'] ?>"
                                />
                            </label>
                            <label>
                                이미지 맞춤
                                <select name="thumbnailFit">
                                    <option value="cover" <?= $board['thumbnailFit'] === 'cover' ? ' selected' : '' ?>>영역 채우기</option>
                                    <option value="contain" <?= $board['thumbnailFit'] === 'contain' ? ' selected' : '' ?>>전체 보이기</option>
                                </select>
                            </label>
                        </div>
                        <div class="save-bar">
                            <span>현재 게시판에만 적용됩니다.</span>
                            <button type="submit">설정 저장</button>
                        </div>
                    </form>
                    <?php if($board['slug']!=='notice'): ?>
                    <form
                        method="post"
                        class="danger-form"
                        data-confirm="게시판과 게시글을 모두 삭제할까요?"
                        enctype="multipart/form-data"
                    >
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="delete-board" />
                        <button type="submit">게시판 삭제</button>
                    </form>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
                <?php if($mode==='write'): ?>
                <section id="post-form" class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2><?= $editingPost === null ? '게시글 작성' : '게시글 수정' ?></h2>
                            <p>일반 텍스트로 저장되며 공개 화면에서는 HTML을 실행하지 않습니다.</p>
                        </div>
                        <span><?= $editingPost === null ? '새 글' : '#' . (int) $editingPost['id'] ?></span>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="settings-form board-detail-form">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="save-post" />
                        <input type="hidden" name="post_id" value="<?= (int) ($editingPost['id'] ?? 0) ?>" />
                        <input type="hidden" name="thumbnailPath" value="<?= $escape($editingPost['thumbnailPath'] ?? '') ?>" />
                        <label>
                            제목
                            <input name="title" maxlength="200" required value="<?= $escape($editingPost['title'] ?? '') ?>" />
                        </label>
                        <label>
                            내용
                            <textarea name="content" maxlength="50000" rows="12" required><?= $escape($editingPost['content'] ?? '') ?></textarea>
                        </label>
                        <div class="field-grid">
                            <label>
                                상태
                                <select name="status">
                                    <option value="published" <?= ($editingPost['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>공개</option>
                                    <option value="draft" <?= ($editingPost['status'] ?? '') === 'draft' ? ' selected' : '' ?>>초안</option>
                                    <option value="hidden" <?= ($editingPost['status'] ?? '') === 'hidden' ? ' selected' : '' ?>>숨김</option>
                                </select>
                            </label>
                            <label>
                                분류
                                <input name="category" maxlength="60" value="<?= $escape($editingPost['category'] ?? '') ?>" />
                            </label>
                            <label>
                                태그
                                <input name="tags" maxlength="255" placeholder="쉼표로 구분" value="<?= $escape($editingPost['tags'] ?? '') ?>" />
                            </label>
                            <label>
                                대표 이미지 (선택)
                                <input
                                    type="file"
                                    name="thumbnail"
                                    accept="image/png,image/jpeg,image/webp,image/gif"
                                />
                            </label>
                            <label>
                                <input type="checkbox" name="isNotice" value="1" <?= (int) ($editingPost['isNotice'] ?? 0) === 1 ? ' checked' : '' ?> />
                                목록 위에 공지로 고정
                            </label>
                        </div>
                        <?php if(($editingPost['thumbnailPath']??'')!==''): ?>
                        <img class="board-detail-image" src="<?= $escape($editingPost['thumbnailPath']) ?>" alt="현재 대표 이미지" />
                        <?php endif; ?>
                        <div class="save-bar">
                            <a href="/admin/boards/<?= (int) $board['id'] ?>">새 글 작성</a>
                            <button type="submit">저장</button>
                        </div>
                    </form>
                </section>
                <?php endif; ?>
                <?php if($mode==='posts'): ?>
                <section id="posts" class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>게시글 관리</h2>
                            <p>이 게시판에 등록된 글을 확인합니다.</p>
                        </div>
                        <span><?= count($posts) ?>개</span>
                    </div>
                    <?php if($posts===[]): ?>
                    <div class="empty-posts">등록된 게시글이 없습니다.</div>
                    <?php else: ?>
                    <div class="board-post-list">
                        <?php foreach($posts as $post): ?>
                        <article>
                            <div>
                                <?php if((int)$post['isNotice']===1): ?>
                                <small>공지</small>
                                <?php endif; ?>
                                <strong><?= $escape($post['title']) ?></strong>
                                <span><?= $escape($post['authorName'] ?? '작성자 없음') ?> · <?= $escape(substr((string) $post['createdAt'], 0, 10)) ?></span>
                            </div>
                            <div>
                                <span><?= $escape($post['status']) ?></span>
                                <span>조회 <?= (int) $post['viewCount'] ?></span>
                                <a href="/admin/boards/<?= (int) $board['id'] ?>?edit=<?= (int) $post['id'] ?>#post-form">수정</a>
                                <form
                                    method="post"
                                    data-confirm="이 게시글을 삭제할까요?"
                                    enctype="multipart/form-data"
                                >
                                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                    <input type="hidden" name="action" value="delete-post" />
                                    <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>" />
                                    <button type="submit">삭제</button>
                                </form>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
