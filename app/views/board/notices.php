<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$noticeId = max(0, (int) ($_GET['id'] ?? 0));
$notice = $noticeId > 0 ? namyu_notice($noticeId) : null;
if ($noticeId > 0 && $notice === null) {
    http_response_code(404);
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>공지사항 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261014-21" />
    </head>
    <body>
        <a class="skip-link" href="#notice-content">본문으로 건너뛰기</a>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/guide">안내</a>
                <a href="/board/notice" aria-current="page">공지</a>
                <a href="/characters">캐릭터</a>
                <a href="/world">세계관</a>
                <a href="/explore">탐색</a>
            </nav>
            <a href="/admin">관리</a>
        </header>
        <main id="notice-content" class="notice-shell">
            <?php if($noticeId>0): ?>
            <?php if($notice===null): ?>
            <h1>공지를 찾을 수 없습니다.</h1>
            <p><a href="/board/notice">목록으로 돌아가기</a></p>
            <?php else: ?>
            <a class="notice-back" href="/board/notice">← 공지 목록</a>
            <article class="notice-detail">
                <header>
                    <?php if(($notice['pinned']??false)===true): ?>
                    <span>고정</span>
                    <?php endif; ?>
                    <h1><?= $escape($notice['title'] ?? '') ?></h1>
                    <time><?= $escape(substr((string) ($notice['updatedAt'] ?? ($notice['createdAt'] ?? '')), 0, 10)) ?></time>
                </header>
                <div><?= nl2br($escape($notice['content'] ?? '')) ?></div>
            </article>
            <?php endif; ?>
            <?php else: ?>
            <header class="notice-heading">
                <p>공지사항</p>
                <h1>공지사항</h1>
                <span>사이트 운영 안내를 확인해 주세요.</span>
            </header>
            <div class="notice-list">
                <?php $notices=namyu_notices(); if($notices===[]): ?>
                <p class="notice-empty">등록된 공지가 없습니다.</p>
                <?php else: ?>
                <?php foreach($notices as $item): ?>
                <a href="/board/notice?id=<?= (int) ($item['id'] ?? 0) ?>">
                    <?php if(($item['pinned']??false)===true): ?>
                    <b>고정</b>
                    <?php endif; ?>
                    <strong><?= $escape($item['title'] ?? '') ?></strong>
                    <time><?= $escape(substr((string) ($item['createdAt'] ?? ''), 0, 10)) ?></time>
                </a>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </main>
    </body>
</html>
