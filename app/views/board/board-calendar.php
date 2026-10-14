<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$board = namyu_board_by_slug($boardSlug ?? '');
if ($board === null) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    exit();
}
$user = namyu_current_user();
if (!namyu_can_read_board($board, $user)) {
    http_response_code(403);
    echo '<h1>접근 권한이 없습니다.</h1>';
    exit();
}
$month = (string) ($_GET['month'] ?? date('Y-m'));
if (preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/', $month) !== 1) {
    $month = date('Y-m');
}
$first = new DateTimeImmutable($month . '-01');
$gridStart = $first->modify('sunday this week');
$previous = $first->modify('-1 month')->format('Y-m');
$next = $first->modify('+1 month')->format('Y-m');
$postsByDate = [];
foreach (namyu_public_board_calendar_posts((int) $board['id'], $month, (int) $board['postsPerPage']) as $post) {
    $postsByDate[substr((string) $post['createdAt'], 0, 10)][] = $post;
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title><?= $escape($board['name']) ?> · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261014-21" />
    </head>
    <body>
        <a class="skip-link" href="#board-content">본문으로 건너뛰기</a>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/guide">안내</a>
                <a href="/board/notice">공지</a>
                <a href="/characters">캐릭터</a>
                <a href="/world">세계관</a>
            </nav>
            <a href="/mypage">계정</a>
        </header>
        <main id="board-content" class="calendar-board-shell">
            <header class="calendar-board-heading">
                <div>
                    <p>달력 게시판</p>
                    <h1><?= $escape($board['name']) ?></h1>
                    <span><?= $escape($board['description']) ?></span>
                </div>
                <?php if(namyu_can_write_board($board,$user)): ?>
                <a class="board-write-link" href="/board/<?= $escape($board['slug']) ?>?mode=write">글쓰기</a>
                <?php endif; ?>
            </header>
            <nav class="calendar-toolbar" aria-label="캘린더 이동">
                <a href="?month=<?= $escape($previous) ?>" aria-label="이전 달">‹</a>
                <a class="today" href="?month=<?= date('Y-m') ?>">오늘</a>
                <strong><?= $escape($first->format('Y년 n월')) ?></strong>
                <a href="?month=<?= $escape($next) ?>" aria-label="다음 달">›</a>
            </nav>
            <section class="calendar-grid" aria-label="<?= $escape($first->format('Y년 n월')) ?> 게시글">
                <div class="calendar-weekdays">
                    <span>일</span>
                    <span>월</span>
                    <span>화</span>
                    <span>수</span>
                    <span>목</span>
                    <span>금</span>
                    <span>토</span>
                </div>
                <div class="calendar-days">
                    <?php for($index=0;$index<42;$index++): $day=$gridStart->modify('+'.$index.' days');$date=$day->format('Y-m-d');$inMonth=$day->format('Y-m')===$month;$items=$postsByDate[$date]??[]; ?>
                    <article class="calendar-day<?= $inMonth ? '' : ' is-outside' ?><?= $date === date('Y-m-d') ? ' is-today' : '' ?>">
                        <time datetime="<?= $escape($date) ?>"><?= $day->format('j') ?></time>
                        <?php foreach($items as $item): ?>
                        <a
                            class="calendar-post"
                            href="/board/<?= $escape($board['slug']) ?>?id=<?= (int) $item['id'] ?>"
                            title="<?= $escape($item['title']) ?>"
                        >
                            <?= $escape($item['title']) ?>
                        </a>
                        <?php endforeach; ?>
                        <?php if($items===[]&&$inMonth&&namyu_can_write_board($board,$user)): ?>
                        <a class="calendar-write" href="/board/<?= $escape($board['slug']) ?>?mode=write">+</a>
                        <?php endif; ?>
                    </article>
                    <?php endfor; ?>
                </div>
            </section>
        </main>
    </body>
</html>
