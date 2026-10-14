<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$profile = namyu_user_public_profile((int) ($memberId ?? 0));
if ($profile === null) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    exit();
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title><?= $escape($profile['displayName']) ?> · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261014-21" />
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/characters">캐릭터</a>
                <a href="/board/notice">게시판</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <header class="notice-heading">
                <p>회원</p>
                <h1><?= $escape($profile['displayName']) ?></h1>
                <span>@<?= $escape($profile['username']) ?> · 가입 <?= $escape(substr((string) $profile['createdAt'], 0, 10)) ?></span>
            </header>
            <section>
                <h2>캐릭터</h2>
                <div class="public-gallery-list">
                    <?php foreach($profile['characters'] as $character): ?>
                    <a href="/characters?id=<?= (int) $character['id'] ?>">
                        <?php if(($character['imagePath']??'')!==''): ?>
                        <img src="<?= $escape($character['imagePath']) ?>" alt="" />
                        <?php else: ?>
                        <span class="gallery-placeholder">캐릭터</span>
                        <?php endif; ?>
                        <strong><?= $escape($character['name']) ?></strong>
                        <small><?= $escape($character['summary']) ?></small>
                    </a>
                    <?php endforeach; ?>
                    <?php if($profile['characters']===[]): ?>
                    <p class="notice-empty">공개된 캐릭터가 없습니다.</p>
                    <?php endif; ?>
                </div>
            </section>
            <section>
                <h2>최근 글</h2>
                <div class="notice-list">
                    <?php foreach($profile['posts'] as $post): ?>
                    <a href="#">
                        <strong><?= $escape($post['title']) ?></strong>
                        <time><?= $escape(substr((string) $post['createdAt'], 0, 10)) ?></time>
                    </a>
                    <?php endforeach; ?>
                    <?php if($profile['posts']===[]): ?>
                    <p class="notice-empty">공개된 글이 없습니다.</p>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </body>
</html>
