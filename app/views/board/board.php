<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$board = namyu_board_by_slug($boardSlug ?? "");
if ($board === null) {
    http_response_code(404);
    require __DIR__ . "/../partials/not-found.php";
    exit();
}
$user = namyu_current_user();
$canRead = namyu_can_read_board($board, $user);
$canWrite = namyu_can_write_board($board, $user);
$mode = (string) ($_GET["mode"] ?? "");
$error = "";
$editing = null;
if (!$canRead) {
    http_response_code(403);
}
$postId = max(0, (int) ($_GET["id"] ?? 0));
$post = $canRead && $postId > 0 ? namyu_board_post((int) $board["id"], $postId, false) : null;
if ($canRead && $postId > 0 && $post === null) {
    http_response_code(404);
}
if ($post !== null) {
    namyu_increment_post_views((int) $board["id"], (int) $post["id"]);
}
$editId = max(0, (int) ($_GET["edit"] ?? 0));
if ($editId > 0) {
    $editing = namyu_board_post((int) $board["id"], $editId, true);
    if ($editing !== null && !namyu_can_manage_post($editing, $user)) {
        $editing = null;
        http_response_code(403);
    }
}
if ($_SERVER["REQUEST_METHOD"] === "POST" && $canRead) {
    if (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다. 다시 시도해 주세요.";
    } else {
        $action = (string) ($_POST["action"] ?? "");
        if ($action === "unlock") {
            if (
                $post !== null &&
                !empty($post["passwordHash"]) &&
                password_verify((string) ($_POST["post_password"] ?? ""), (string) $post["passwordHash"])
            ) {
                $_SESSION["board_unlocked"][(int) $post["id"]] = true;
            } else {
                $error = "비밀번호가 올바르지 않습니다.";
            }
        } elseif ($action === "save-post") {
            $target = max(0, (int) ($_POST["post_id"] ?? 0));
            $existing = $target > 0 ? namyu_board_post((int) $board["id"], $target, true) : null;
            if ($existing === null && !$canWrite) {
                $error = "글쓰기 권한이 없습니다.";
            } elseif ($existing !== null && !namyu_can_manage_post($existing, $user)) {
                $error = "수정 권한이 없습니다.";
            } else {
                if (($_FILES["thumbnail"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $thumbnailUrl = null;
                    $thumbnail = namyu_store_uploaded_image(
                        $_FILES["thumbnail"] ?? null,
                        104857600,
                        $thumbnailUrl,
                    );
                    if ($thumbnail === null) {
                        $error = "대표 이미지는 100MB 이하의 PNG, JPEG, WebP, GIF만 올릴 수 있습니다.";
                    } else {
                        $_POST["thumbnailPath"] = $thumbnailUrl ?? $thumbnail;
                    }
                }
                if ($error === "") {
                    $_POST["status"] = "published";
                    $saved = namyu_save_board_post((int) $board["id"], $_POST, $target ?: null);
                    if ($saved !== null) {
                        if (
                            !isset($_FILES["attachments"]) ||
                            namyu_store_post_attachments($saved, $_FILES["attachments"])
                        ) {
                            namyu_redirect("/board/" . $board["slug"] . "?id=" . $saved);
                        }
                        $error =
                            "게시글은 저장했지만 첨부파일을 저장하지 못했습니다. PDF·TXT·CSV·ZIP, 최대 10개·합계 100MB를 확인해 주세요.";
                    }
                    if ($error === "") {
                        $error = "제목과 내용을 입력해 주세요.";
                    }
                }
            }
        } elseif ($action === "delete-post") {
            $target = max(0, (int) ($_POST["post_id"] ?? 0));
            $existing = $target > 0 ? namyu_board_post((int) $board["id"], $target, true) : null;
            if (
                $existing !== null &&
                namyu_can_manage_post($existing, $user) &&
                namyu_delete_board_post((int) $board["id"], $target)
            ) {
                namyu_redirect("/board/" . $board["slug"]);
            }
            $error = "삭제 권한이 없습니다.";
        } elseif (in_array($action, ['comment','edit-comment','delete-comment'], true) && $post !== null && !empty($post['passwordHash']) && !namyu_can_manage_post($post, $user) && empty($_SESSION['board_unlocked'][(int) $post['id']])) {
            $error = '글 비밀번호를 확인한 뒤 댓글을 작성하거나 수정해 주세요.';
        } elseif (
            $action === "comment" &&
            $post !== null &&
            $user !== null &&
            namyu_permission_allowed((string) ($board["commentPermission"] ?? "member"), $user)
        ) {
            if (
                namyu_save_post_comment(
                    $postId,
                    (int) $user["id"],
                    (string) ($_POST["content"] ?? ""),
                    max(0, (int) ($_POST["parent_id"] ?? 0)),
                ) !== null
            ) {
                namyu_redirect("/board/" . $board["slug"] . "?id=" . $postId . "#comments");
            }
            $error = "댓글 내용을 입력해 주세요.";
        } elseif (in_array($action, ["edit-comment", "delete-comment"], true) && $postId > 0) {
            $comment = namyu_post_comment($postId, max(0, (int) ($_POST["comment_id"] ?? 0)), true);
            if ($comment === null || !namyu_can_manage_comment($comment, $user)) {
                $error = "댓글을 수정하거나 삭제할 권한이 없습니다.";
            } elseif ($action === "edit-comment") {
                if (
                    namyu_update_post_comment(
                        $postId,
                        (int) $comment["id"],
                        (string) ($_POST["content"] ?? ""),
                    )
                ) {
                    namyu_redirect("/board/" . $board["slug"] . "?id=" . $postId . "#comments");
                }
                $error = "댓글 내용을 입력해 주세요.";
            } elseif (namyu_hide_post_comment((int) $comment["id"])) {
                namyu_redirect("/board/" . $board["slug"] . "?id=" . $postId . "#comments");
            } else {
                $error = "댓글을 삭제하지 못했습니다.";
            }
        } elseif ($action === "report" && $user !== null) {
            if (
                namyu_report_content(
                    (int) $user["id"],
                    (string) ($_POST["target_type"] ?? ""),
                    max(0, (int) ($_POST["target_id"] ?? 0)),
                    (string) ($_POST["reason"] ?? ""),
                )
            ) {
                namyu_redirect("/board/" . $board["slug"] . "?id=" . $postId);
            }
            $error = "신고 내용을 확인해 주세요.";
        }
    }
}
$postLocked =
    $post !== null &&
    !empty($post["passwordHash"]) &&
    !namyu_can_manage_post($post, $user) &&
    empty($_SESSION["board_unlocked"][(int) $post["id"]]);
$query = mb_substr(trim((string) ($_GET["q"] ?? "")), 0, 80);
$category = mb_substr(trim((string) ($_GET["category"] ?? "")), 0, 60);
$tag = mb_substr(trim((string) ($_GET["tag"] ?? "")), 0, 60);
$page = max(1, (int) ($_GET["page"] ?? 1));
$perPage = (int) $board["postsPerPage"];
$total = $canRead ? namyu_public_board_post_count((int) $board["id"], $query, $category, $tag) : 0;
$totalPages = max(1, (int) ceil($total / max(1, $perPage)));
$page = min($page, $totalPages);
$posts =
    $canRead && $postId === 0 && $mode !== "write" && $editing === null
        ? namyu_public_board_posts(
            (int) $board["id"],
            $perPage,
            ($page - 1) * $perPage,
            $query,
            $category,
            $tag,
        )
        : [];
$categories = $canRead ? namyu_board_categories((int) $board["id"]) : [];
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title><?= $escape($board["name"]) ?> · <?= $escape($site["name"] ?? "NAMYU") ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <style nonce="<?= $escape($styleNonce) ?>">
            .public-gallery-list img{aspect-ratio:<?= (int) $board["thumbnailWidth"] ?>/<?= (int) $board[
    "thumbnailHeight"
] ?>;object-fit:<?= $escape($board["thumbnailFit"]) ?>}
        </style>
    <link rel="stylesheet" href="/assets/css/feature/markdown.css?v=20261015-3">
        <script src="/assets/js/feature/markdown-editor.js?v=20261015-3" defer></script>
    </head>
    <body>
        <a class="skip-link" href="#board-content">본문으로 건너뛰기</a>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site["name"] ?? "NAMYU") ?>
            </a>
            <nav>
                <a href="/guide">안내</a>
                <a href="/board/notice">공지</a>
                <a href="/characters">캐릭터</a>
                <a href="/world">세계관</a>
                <a href="/explore">탐색</a>
            </nav>
            <a href="/admin">관리</a>
        </header>
        <main id="board-content" class="notice-shell public-board-shell">
            <?php if (!$canRead): ?>
            <h1>접근할 수 없습니다.</h1>
            <p>이 게시판을 읽을 권한이 없습니다.</p>
            <?php elseif ($mode === "write" || $editing !== null): ?>
            <?php if (!$canWrite && $editing === null): ?>
            <h1>글쓰기 권한이 없습니다.</h1>
            <p>
                <a href="/login">로그인</a>
                후 다시 시도해 주세요.
            </p>
            <?php else: ?>
            <a class="notice-back" href="/board/<?= $escape($board["slug"]) ?>">← 목록으로</a>
            <?php if ($error !== ""): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="public-board-form">
                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                <input type="hidden" name="action" value="save-post" />
                <input type="hidden" name="post_id" value="<?= (int) ($editing["id"] ?? 0) ?>" />
                <input type="hidden" name="thumbnailPath" value="<?= $escape(
                    $editing["thumbnailPath"] ?? "",
                ) ?>" />
                <label>
                    제목
                    <input name="title" maxlength="200" required value="<?= $escape(
                        $editing["title"] ?? "",
                    ) ?>" />
                </label>
                <label>
                    분류
                    <input name="category" maxlength="60" value="<?= $escape(
                        $editing["category"] ?? "",
                    ) ?>" />
                </label>
                <label>
                    태그
                    <input name="tags" maxlength="255" placeholder="쉼표로 구분" value="<?= $escape(
                        $editing["tags"] ?? "",
                    ) ?>" />
                </label>
                <label>
                    내용
                    <textarea data-markdown name="content" maxlength="50000" rows="14" required><?= $escape(
                        $editing["content"] ?? "",
                    ) ?></textarea>
                </label>
                <label>
                    대표 이미지 (선택)
                    <input type="file" name="thumbnail" accept="image/png,image/jpeg,image/webp,image/gif" />
                </label>
                <?php if (($editing["thumbnailPath"] ?? "") !== ""): ?>
                <img class="board-detail-image" src="<?= $escape(
                    $editing["thumbnailPath"],
                ) ?>" alt="현재 대표 이미지" />
                <?php endif; ?>
                <label>
                    비밀번호 (선택)
                    <input type="password" name="postPassword" maxlength="72" autocomplete="new-password" placeholder="<?= !empty(
                        $editing["passwordHash"]
                    )
                        ? "변경하려면 입력"
                        : "설정하려면 입력" ?>" />
                </label>
                <?php if (!empty($editing["passwordHash"])): ?>
                <label>
                    <input type="checkbox" name="clearPassword" value="1" />
                    비밀번호 해제
                </label>
                <?php endif; ?>
                <label>첨부파일<input type="file" name="attachments[]" accept=".pdf,.txt,.csv,.zip" multiple><small>PDF·TXT·CSV·ZIP · 최대 10개, 합계 100MB</small></label>
                <button type="submit">저장</button>
            </form>
            <?php endif; ?>
            <?php elseif ($postId > 0): ?>
            <?php if ($post === null): ?>
            <h1>게시글을 찾을 수 없습니다.</h1>
            <p><a href="/board/<?= $escape($board["slug"]) ?>">목록으로 돌아가기</a></p>
            <?php else: ?>
            <a class="notice-back" href="/board/<?= $escape($board["slug"]) ?>">← 목록으로</a>
            <article class="notice-detail">
                <header>
                    <?php if ((int) $post["isNotice"] === 1): ?>
                    <span>공지</span>
                    <?php endif; ?>
                    <h1><?= $escape($post["title"]) ?></h1>
                    <time><?= $escape($post["authorName"] ?? "작성자 없음") ?> · <?= $escape(
     substr((string) $post["createdAt"], 0, 10),
 ) ?> · 조회 <?= (int) $post["viewCount"] + 1 ?></time>
                </header>
                <?php if (($post["category"] ?? "") !== "" || ($post["tags"] ?? "") !== ""): ?>
                <p class="board-meta-line">
                    <?= $escape($post["category"] ?? "") ?>
                    <?php foreach (
                        array_filter(array_map("trim", explode(",", (string) ($post["tags"] ?? ""))))
                        as $tagName
                    ): ?>
                    <a class="board-tag" href="/board/<?= $escape($board["slug"]) ?>?tag=<?= $escape(
    rawurlencode($tagName),
) ?>">#<?= $escape($tagName) ?></a>
                    <?php endforeach; ?>
                </p>
                <?php endif; ?>
                <?php if (($post["thumbnailPath"] ?? "") !== ""): ?>
                <img class="board-detail-image" src="<?= $escape($post["thumbnailPath"]) ?>" alt="" />
                <?php endif; ?>
                <?php if ($postLocked): ?>
                <div class="board-locked">
                    <p>비밀번호로 보호된 글입니다.</p>
                    <?php if ($error !== ""): ?><p class="board-form-error"><?= $escape(
    $error,
) ?></p><?php endif; ?>
                    <form method="post" class="board-search-form">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="unlock" />
                        <input type="password" name="post_password" placeholder="비밀번호" required />
                        <button type="submit">확인</button>
                    </form>
                </div>
                <?php else: ?>
                <div><?= namyu_markdown($post["content"]) ?></div>
                <?php foreach (
                    namyu_post_attachments((int) $post["id"])
                    as $attachment
                ): ?><p><a href="/download?id=<?= (int) $attachment["id"] ?>"><?= $escape(
    $attachment["filename"],
) ?></a> · <?= number_format($attachment["byteSize"] / 1024, 1) ?> KB</p><?php endforeach; ?>
                <footer class="board-post-actions">
                    <?php if (namyu_can_manage_post($post, $user)): ?>
                    <a href="/board/<?= $escape($board["slug"]) ?>?edit=<?= (int) $post["id"] ?>">수정</a>
                    <form method="post" data-confirm="이 게시글을 삭제할까요?" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="delete-post" />
                        <input type="hidden" name="post_id" value="<?= (int) $post["id"] ?>" />
                        <button type="submit">삭제</button>
                    </form>
                    <?php endif; ?>
                    <?php if ($user !== null): ?>
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="report" />
                        <input type="hidden" name="target_type" value="post" />
                        <input type="hidden" name="target_id" value="<?= (int) $post["id"] ?>" />
                        <input name="reason" maxlength="255" placeholder="신고 사유" />
                        <button type="submit">신고</button>
                    </form>
                    <?php endif; ?>
                </footer>
                <section id="comments">
                    <h2>댓글</h2>
                    <?php
                    $comments = namyu_post_comments((int) $post["id"]);
                    foreach ($comments as $comment): ?>
                    <article class="board-comment<?= (int) ($comment["parentId"] ?? 0) > 0
                        ? " is-reply"
                        : "" ?>">
                        <strong><?= $escape($comment["authorName"] ?? "알 수 없음") ?></strong>
                        <time><?= $escape(substr((string) $comment["createdAt"], 0, 16)) . (($comment["updatedAt"] ?? "") !== ($comment["createdAt"] ?? "") ? " · 수정됨" : "") ?></time>
                        <p><?= nl2br($escape($comment["content"])) ?></p>
                        <?php if ($user !== null): ?>
                        <div class="board-comment-actions">
                            <?php if (namyu_can_manage_comment($comment, $user)): ?>
                            <details>
                                <summary>수정</summary>
                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(
                                        namyu_csrf_token(),
                                    ) ?>" />
                                    <input type="hidden" name="action" value="edit-comment" />
                                    <input type="hidden" name="comment_id" value="<?= (int) $comment[
                                        "id"
                                    ] ?>" />
                                    <textarea name="content" rows="3" required><?= $escape(
                                        $comment["content"],
                                    ) ?></textarea>
                                    <button type="submit">저장</button>
                                </form>
                            </details>
                            <form method="post" data-confirm="댓글을 삭제할까요?" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= $escape(
                                    namyu_csrf_token(),
                                ) ?>" />
                                <input type="hidden" name="action" value="delete-comment" />
                                <input type="hidden" name="comment_id" value="<?= (int) $comment["id"] ?>" />
                                <button type="submit">삭제</button>
                            </form>
                            <?php endif; ?>
                            <?php if (
                                $user !== null &&
                                namyu_permission_allowed(
                                    (string) ($board["commentPermission"] ?? "member"),
                                    $user,
                                )
                            ): ?>
                            <details>
                                <summary>답글</summary>
                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(
                                        namyu_csrf_token(),
                                    ) ?>" />
                                    <input type="hidden" name="action" value="comment" />
                                    <input type="hidden" name="parent_id" value="<?= (int) $comment[
                                        "id"
                                    ] ?>" />
                                    <textarea name="content" rows="3" required></textarea>
                                    <button type="submit">답글 등록</button>
                                </form>
                            </details>
                            <?php endif; ?>
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= $escape(
                                    namyu_csrf_token(),
                                ) ?>" />
                                <input type="hidden" name="action" value="report" />
                                <input type="hidden" name="target_type" value="comment" />
                                <input type="hidden" name="target_id" value="<?= (int) $comment["id"] ?>" />
                                <input name="reason" maxlength="255" placeholder="신고 사유" />
                                <button type="submit">신고</button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </article>
                    <?php endforeach;
                    ?>
                    <?php if (
                        $user !== null &&
                        namyu_permission_allowed((string) ($board["commentPermission"] ?? "member"), $user)
                    ): ?>
                    <form method="post" class="public-board-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="comment" />
                        <label>
                            댓글
                            <textarea name="content" rows="4" required></textarea>
                        </label>
                        <button type="submit">댓글 작성</button>
                    </form>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </article>
            <?php endif; ?>
            <?php else: ?>
            <header class="notice-heading">
                <p><?= $board["displayType"] === "gallery" ? "GALLERY" : "BOARD" ?></p>
                <h1><?= $escape($board["name"]) ?></h1>
                <span><?= $escape($board["description"]) ?></span>
                <?php if ($canWrite): ?>
                <a class="board-write-link" href="/board/<?= $escape($board["slug"]) ?>?mode=write">글쓰기</a>
                <?php endif; ?>
            </header>
            <form class="board-search-form" method="get">
                <input name="q" maxlength="80" placeholder="검색어" value="<?= $escape($query) ?>" />
                <select name="category">
                    <option value="">전체 분류</option>
                    <?php foreach ($categories as $item): ?>
                    <option value="<?= $escape($item) ?>" <?= $category === $item
    ? " selected"
    : "" ?>><?= $escape($item) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">검색</button>
            </form>
            <?php if ($tag !== ""): ?>
            <p class="board-tag-active">태그 <strong>#<?= $escape(
                $tag,
            ) ?></strong> 필터 중 · <a href="/board/<?= $escape($board["slug"]) ?>">전체 보기</a></p>
            <?php endif; ?>
            <?php if ($posts === []): ?>
            <p class="notice-empty">등록된 게시글이 없습니다.</p>
            <?php elseif ($board["displayType"] === "gallery"): ?>
            <div class="public-gallery-list">
                <?php foreach ($posts as $item): ?>
                <a href="/board/<?= $escape($board["slug"]) ?>?id=<?= (int) $item["id"] ?>">
                    <?php if (($item["thumbnailPath"] ?? "") !== ""): ?>
                    <img src="<?= $escape($item["thumbnailPath"]) ?>" alt="" />
                    <?php else: ?>
                    <span class="gallery-placeholder">이미지 없음</span>
                    <?php endif; ?>
                    <strong><?= $escape($item["title"]) ?></strong>
                    <small><?=
                    $escape($item["category"] !== "" ? $item["category"] . " · " : "") .
                    $escape($item["authorName"] ?? "작성자 없음")
                    ?> · <?= $escape(substr((string) $item["createdAt"], 0, 10)) ?></small>
                </a>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="notice-list">
                <?php foreach ($posts as $item): ?>
                <a href="/board/<?= $escape($board["slug"]) ?>?id=<?= (int) $item["id"] ?>">
                    <?php if ((int) $item["isNotice"] === 1): ?>
                    <b>공지</b>
                    <?php endif; ?>
                    <strong><?=
                    (!empty($item["locked"]) ? "[비밀] " : "") .
                    $escape(($item["category"] !== "" ? "[" . $item["category"] . "] " : "") . $item["title"])
                    ?></strong>
                    <time><?= $escape(substr((string) $item["createdAt"], 0, 10)) ?></time>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($board["slug"] === "notice"):
                $legacyNotices = namyu_notices();
                if ($legacyNotices !== []): ?>
            <section>
                <h2>&#51060;&#51204; &#44277;&#51648;</h2>
                <div class="notice-list">
                    <?php foreach ($legacyNotices as $legacy): ?>
                    <a href="/board/notice?legacy=<?= (int) $legacy["id"] ?>"><strong><?= $escape(
    $legacy["title"],
) ?></strong></a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif;
            endif; ?>
            <?php if ($totalPages > 1): ?>
            <nav class="board-pagination">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="/board/<?= $escape($board["slug"]) ?>?<?= $escape(
    http_build_query(
        array_filter(
            ["q" => $query, "category" => $category, "tag" => $tag, "page" => $i],
            static fn($v) => $v !== "" && $v !== 1,
        ),
    ),
) ?>" <?= $i === $page ? ' aria-current="page"' : "" ?>><?= $i ?></a>
                <?php endfor; ?>
            </nav>
            <?php endif; ?>
            <?php endif; ?>
        </main>
    </body>
</html>
