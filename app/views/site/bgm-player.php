<?php
declare(strict_types=1);
$video = namyu_youtube_id((string) ($site['bgmUrl'] ?? ''));
$target = namyu_local_path(is_string($_GET['page'] ?? null) ? $_GET['page'] : '/home');
if (preg_match('~^/(?:bgm-player|api|download|media|code-frame|install)(?:[/?#]|$)~', $target)) $target = '/home';
if ($video === null) namyu_redirect($target);
// Release the session lock before the content frame requests its page.
session_write_close();
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= namyu_escape($site['name'] ?? 'NAMYU') ?></title>
    <link rel="stylesheet" href="/assets/css/core/bgm.css">
    <script src="/assets/js/common/bgm.js" defer></script>
</head>
<body class="bgm-shell">
    <iframe id="bgm-content" title="사이트 본문" src="<?= namyu_escape($target) ?>"></iframe>
    <aside class="bgm-panel" aria-label="배경 음악">
        <p>배경 음악 · 영상에서 재생/음량 조절</p>
        <iframe id="bgm-video" title="YouTube 배경 음악" width="320" height="200"
            src="https://www.youtube-nocookie.com/embed/<?= namyu_escape($video) ?>?autoplay=1&amp;loop=1&amp;playlist=<?= namyu_escape($video) ?>"
            allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
        <button type="button" id="bgm-stop">BGM 끄기</button>
        <span id="bgm-status" role="status">자동 재생되지 않으면 영상의 재생 버튼을 눌러 주세요.</span>
    </aside>
</body>
</html>
