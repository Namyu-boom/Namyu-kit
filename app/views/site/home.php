<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$theme = is_array($site['theme'] ?? null) ? $site['theme'] : [];
$color = static fn(mixed $value, string $fallback): string => namyu_color($value, $fallback);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title><?= $escape($site['name'] ?? 'NAMYU') ?> · 홈</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/feature/home.css" />
        <style nonce="<?= $escape($styleNonce) ?>">
            :root{--color-background:<?= $escape($color($theme['background'] ?? null, '#f0e9f5')) ?>;--color-surface:<?= $escape($color($theme['surface'] ?? null, '#ffffff')) ?>;--color-text:<?= $escape($color($theme['text'] ?? null, '#403747')) ?>;--color-muted:<?= $escape($color($theme['muted'] ?? null, '#786d7e')) ?>;--color-primary:<?= $escape($color($theme['primary'] ?? null, '#816d8e')) ?>;--color-primary-text:<?= $escape($color($theme['primaryText'] ?? null, '#ffffff')) ?>;--color-border:<?= $escape($color($theme['border'] ?? null, '#ded3e4')) ?>}
        </style>
    </head>
    <body class="home-page">
        <a class="skip-link" href="#main">본문으로 건너뛰기</a>
        <header class="home-header">
            <a class="home-brand" href="/">
                <span>N</span>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/guide">안내</a>
                <a href="/board/notice">공지</a>
                <a href="/characters">캐릭터</a>
                <a href="/explore">탐색</a>
            </nav>
            <a class="home-login" href="/admin">관리</a>
        </header>
        <main id="main" class="home-shell">
            <section class="home-hero">
                <div>
                    <h1><?= $escape($site['description'] ?? '') ?></h1>
                    <p><?= $escape($site['notice'] ?? '') ?></p>
                    <a class="home-action" href="/guide">이용 안내 보기</a>
                </div>
                <div class="home-orbit" aria-hidden="true">
                    <i>N</i>
                    <b>✦</b>
                    <b>♧</b>
                </div>
            </section>
            <section class="home-shortcuts">
                <a href="/board/notice">
                    <b>📢</b>
                    <span>
                        공지사항
                        <small>중요한 소식을 확인해요</small>
                    </span>
                </a>
                <a href="/explore">
                    <b>🗺️</b>
                    <span>
                        탐색
                        <small>새로운 지역을 조사해요</small>
                    </span>
                </a>
                <a href="/fishing">
                    <b>🎣</b>
                    <span>
                        낚시터
                        <small>오늘의 물고기를 만나봐요</small>
                    </span>
                </a>
                <a href="/chat">
                    <b>💬</b>
                    <span>
                        채팅
                        <small>함께 이야기를 나눠요</small>
                    </span>
                </a>
            </section>
            <section class="home-grid">
                <article>
                    <span class="home-kicker">공지사항</span>
                    <h2>최근 공지</h2>
                    <ul>
                        <li>
                            <a href="#">커뮤니티 이용 규칙 안내</a>
                            <time>10.12</time>
                        </li>
                        <li>
                            <a href="#">탐색 기능 안내</a>
                            <time>10.11</time>
                        </li>
                        <li>
                            <a href="#">캐릭터 신청 안내</a>
                            <time>10.08</time>
                        </li>
                    </ul>
                </article>
                <article>
                    <span class="home-kicker">현재 상태</span>
                    <h2>현재 준비된 기능</h2>
                    <div class="home-tags">
                        <span>페이지 빌더</span>
                        <span>게시판</span>
                        <span>캐릭터</span>
                        <span>탐색</span>
                        <span>낚시</span>
                        <span>채팅</span>
                    </div>
                </article>
            </section>
        </main>
    </body>
</html>
