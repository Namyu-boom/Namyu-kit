<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect("/admin");
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = "";
$editId = max(0, (int) ($_GET["edit"] ?? 0));
$editing = $editId > 0 ? namyu_world_document($editId, true) : null;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다. 다시 시도해 주세요.";
    } else {
        $action = (string) ($_POST["action"] ?? "save");
        if ($action === "delete") {
            if (namyu_delete_world_document(max(0, (int) ($_POST["document_id"] ?? 0)))) {
                namyu_redirect("/admin/world?saved=1");
            } else {
                $error = "삭제하지 못했습니다.";
            }
        } else {
            $saved = namyu_save_world_document($_POST, max(0, (int) ($_POST["document_id"] ?? 0)) ?: null);
            if ($saved !== null) {
                namyu_redirect("/admin/world?saved=1");
            }
            $error = "입력한 이름과 내용을 확인해 주세요.";
        }
    }
}
$q = trim((string) ($_GET["q"] ?? ""));
$docs = namyu_world_documents(true, $q);
$showForm =
    $editId > 0 ||
    isset($_GET["new"]) ||
    ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "save") !== "delete");
if ($editId > 0 && $editing === null) {
    http_response_code(404);
    require __DIR__ . "/../partials/not-found.php";
    return;
}
if ($error !== "" && $showForm) {
    $editing = array_replace($editing ?? [], $_POST);
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>세계관 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
    <link rel="stylesheet" href="/assets/css/feature/markdown.css?v=20261015-3">
        <script src="/assets/js/feature/markdown-editor.js?v=20261015-3" defer></script>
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
                        <p>세계관</p>
                        <h1>세계관 관리</h1>
                        <span>문서를 만들고 분류, 공개 상태를 관리합니다.</span>
                    </div>
                    <a href="/world" target="_blank" rel="noopener">세계관 보기 ↗</a>
                    <nav class="board-local-nav">
                        <a href="/admin/world">&#47785;&#47197;</a>
                        <a href="/admin/world?new=1">&#52628;&#44032;</a>
                    </nav>
                </header>
                <?php if (($_GET["saved"] ?? "") === "1"): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if ($error !== ""): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <?php if ($showForm): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2><?= $editing === null ? "문서 작성" : "문서 수정" ?></h2>
                            <p>공개 상태인 문서만 방문자에게 보입니다.</p>
                        </div>
                    </div>
                    <form method="post" class="settings-form board-detail-form">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="save" />
                        <input type="hidden" name="document_id" value="<?= (int) ($editing["id"] ?? 0) ?>" />
                        <div class="field-grid">
                            <label>
                                상태
                                <select name="status">
                                    <option value="draft" <?= ($editing["status"] ?? "draft") === "draft"
                                        ? " selected"
                                        : "" ?>>초안</option>
                                    <option value="published" <?= ($editing["status"] ?? "") === "published"
                                        ? " selected"
                                        : "" ?>>공개</option>
                                    <option value="hidden" <?= ($editing["status"] ?? "") === "hidden"
                                        ? " selected"
                                        : "" ?>>숨김</option>
                                </select>
                            </label>
                            <label>
                                분류
                                <input name="category" maxlength="80" value="<?= $escape(
                                    $editing["category"] ?? "",
                                ) ?>" />
                            </label>
                            <label class="full">
                                제목
                                <input name="title" maxlength="160" required value="<?= $escape(
                                    $editing["title"] ?? "",
                                ) ?>" />
                            </label>
                            <label class="full">
                                요약
                                <input name="summary" maxlength="255" value="<?= $escape(
                                    $editing["summary"] ?? "",
                                ) ?>" />
                            </label>
                            <label class="full">
                                내용
                                <textarea data-markdown name="content" rows="14" required><?= $escape(
                                    $editing["content"] ?? "",
                                ) ?></textarea>
                            </label>
                        </div>
                        <div class="save-bar">
                            <a href="/admin/world">새 문서</a>
                            <button type="submit">저장</button>
                        </div>
                    </form>
                </section>
                <form class="board-search-form" method="get">
                    <input name="q" value="<?= $escape($q) ?>" placeholder="문서 검색" />
                    <button type="submit">검색</button>
                </form>
                <?php endif; ?>
                <?php if (!$showForm): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>문서 목록</h2>
                            <p>세계관 문서 CRUD와 분류 관리입니다.</p>
                        </div>
                        <span><?= count($docs) ?>개</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach ($docs as $item): ?>
                        <article>
                            <div>
                                <strong><?= $escape($item["title"]) ?></strong>
                                <span><?= $escape($item["status"]) ?> · <?= $escape(
     $item["category"],
 ) ?> · /world?doc=<?= $escape($item["slug"]) ?></span>
                            </div>
                            <div>
                                <a href="/admin/world?edit=<?= (int) $item["id"] ?>">수정</a>
                                <a href="/world?doc=<?= $escape(
                                    $item["slug"],
                                ) ?>" target="_blank" rel="noopener">보기</a>
                                <form method="post" data-confirm="이 문서를 삭제할까요?">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(
                                        namyu_csrf_token(),
                                    ) ?>" />
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="document_id" value="<?= (int) $item[
                                        "id"
                                    ] ?>" />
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
