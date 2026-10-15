<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$slug = (string) ($_GET["doc"] ?? "");
$q = trim((string) ($_GET["q"] ?? ""));
$category = trim((string) ($_GET["category"] ?? ""));
$doc = $slug !== "" ? namyu_world_document($slug, false) : null;
$docs = $slug === "" ? namyu_world_documents(false, $q, $category) : [];
if ($slug !== "" && $doc === null) {
    http_response_code(404);
}
$categories = array_values(
    array_unique(
        array_filter(
            array_map(
                static fn(array $row): string => (string) $row["category"],
                namyu_world_documents(false),
            ),
        ),
    ),
);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>세계관 · <?= $escape($site["name"] ?? "NAMYU") ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
    <link rel="stylesheet" href="/assets/css/feature/markdown.css?v=20261015-3">
        <script src="/assets/js/feature/markdown-editor.js?v=20261015-3" defer></script>
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site["name"] ?? "NAMYU") ?>
            </a>
            <nav>
                <a href="/characters">캐릭터</a>
                <a href="/world" aria-current="page">세계관</a>
                <a href="/explore">탐색</a>
            </nav>
            <a href="/admin">관리</a>
        </header>
        <main class="notice-shell">
            <?php if ($slug !== ""): ?>
            <?php if ($doc === null): ?>
            <h1>문서를 찾을 수 없습니다.</h1>
            <p><a href="/world">목록으로</a></p>
            <?php else: ?>
            <a class="notice-back" href="/world">← 세계관 목록</a>
            <article class="notice-detail">
                <header>
                    <span><?= $escape($doc["category"] ?: "WORLD") ?></span>
                    <h1><?= $escape($doc["title"]) ?></h1>
                    <time><?= $escape(substr((string) $doc["updatedAt"], 0, 10)) ?></time>
                </header>
                <p class="board-meta-line"><?= $escape($doc["summary"]) ?></p>
                <div><?= namyu_markdown($doc["content"]) ?></div>
            </article>
            <?php endif; ?>
            <?php else: ?>
            <header class="notice-heading">
                <p>세계관</p>
                <h1>세계관</h1>
                <span>공개된 설정 문서를 분류별로 확인합니다.</span>
            </header>
            <form class="board-search-form" method="get">
                <input name="q" value="<?= $escape($q) ?>" placeholder="문서 검색" />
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
            <div class="notice-list">
                <?php foreach ($docs as $item): ?>
                <a href="/world?doc=<?= $escape($item["slug"]) ?>">
                    <strong><?= $escape(
                        ($item["category"] !== "" ? "[" . $item["category"] . "] " : "") . $item["title"],
                    ) ?></strong>
                    <time><?= $escape(substr((string) $item["updatedAt"], 0, 10)) ?></time>
                </a>
                <?php endforeach; ?>
                <?php if ($docs === []): ?>
                <p class="notice-empty">공개된 문서가 없습니다.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </main>
    </body>
</html>
