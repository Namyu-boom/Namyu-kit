<?php declare(strict_types=1); $escape=static fn(mixed $value):string=>namyu_escape($value); ?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>이용 안내 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/core/content.css" />
    </head>
    <body>
        <main class="content-shell">
            <a href="/home">← 홈으로</a>
            <p class="content-label">이용 안내</p>
            <h1>이용 안내</h1>
            <section>
                <h2>환영합니다</h2>
                <p><?= $escape($site['notice'] ?? '') ?></p>
            </section>
            <section>
                <h2>현재 단계</h2>
                <p>이 페이지는 이후 Wix형 편집기로 구성할 콘텐츠 페이지의 기본 골격입니다.</p>
            </section>
        </main>
    </body>
</html>
