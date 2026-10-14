<?php
declare(strict_types=1);

/** @var array<string, mixed> $site */
/** @var string $styleNonce */

$escape = static fn(mixed $value): string => namyu_escape($value);
$theme = is_array($site['theme'] ?? null) ? $site['theme'] : [];
$color = static fn(mixed $value, string $fallback): string => namyu_color($value, $fallback);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="theme-color" content="<?= $escape($color($theme['background'] ?? null, '#0d0f14')) ?>" />
        <meta name="description" content="<?= $escape($site['description'] ?? '') ?>" />
        <title><?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/feature/intro.css" />
        <style nonce="<?= $escape($styleNonce) ?>">
            
        :root {
            --color-background: <?= $escape($color($theme['background'] ?? null, '#0d0f14')) ?>;
            --color-surface: <?= $escape($color($theme['surface'] ?? null, '#171a22')) ?>;
            --color-text: <?= $escape($color($theme['text'] ?? null, '#f3f0e8')) ?>;
            --color-muted: <?= $escape($color($theme['muted'] ?? null, '#aaa79f')) ?>;
            --color-primary: <?= $escape($color($theme['primary'] ?? null, '#8fbfa5')) ?>;
            --color-primary-text: <?= $escape($color($theme['primaryText'] ?? null, '#0b1711')) ?>;
            --color-border: <?= $escape($color($theme['border'] ?? null, '#31353f')) ?>;
        }
    
        </style>
    </head>
    <body>
        <a class="skip-link" href="#intro-content">본문으로 건너뛰기</a>

        <main class="intro" id="intro-content">
            <div class="intro__atmosphere" aria-hidden="true">
                <span class="intro__orb intro__orb--one"></span>
                <span class="intro__orb intro__orb--two"></span>
                <span class="intro__grid"></span>
            </div>

            <section class="intro-card" aria-labelledby="site-title">
                <div class="intro-card__mark" aria-hidden="true">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>

                <p class="intro-card__eyebrow"><?= $escape($site['eyebrow'] ?? '') ?></p>
                <h1 class="intro-card__title" id="site-title"><?= $escape($site['name'] ?? 'NAMYU') ?></h1>
                <p class="intro-card__description"><?= $escape($site['description'] ?? '') ?></p>

                <div class="intro-card__actions">
                    <a class="button button--primary" href="<?= $escape($site['actions']['enter']['href'] ?? '/home') ?>">
                        <?= $escape($site['actions']['enter']['label'] ?? '입장하기') ?>
                        <span aria-hidden="true">→</span>
                    </a>
                    <a class="button button--quiet" href="<?= $escape($site['actions']['guide']['href'] ?? '/guide') ?>"><?= $escape($site['actions']['guide']['label'] ?? '이용 안내') ?></a>
                </div>

                <p class="intro-card__notice"><?= $escape($site['notice'] ?? '') ?></p>
            </section>
        </main>
    </body>
</html>
