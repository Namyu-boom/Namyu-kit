<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$roomId = max(0, (int) ($_GET['room'] ?? 0));
$rooms = namyu_chat_rooms(null, true);
$room = $roomId > 0 ? namyu_chat_room($roomId, null, true) : null;
$messages = $room !== null ? namyu_chat_messages($roomId, true) : [];
$reports = namyu_chat_reports();
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>채팅 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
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
                        <p>채팅</p>
                        <h1>채팅 관리</h1>
                        <span>관리자는 모든 채팅방과 신고를 열람합니다.</span>
                    </div>
                    <a href="/chat" target="_blank" rel="noopener">채팅 보기 ↗</a>
                    <nav>
                        <a href="/admin/chat">&#47785;&#47197;</a>
                        <a href="/admin/chat?reports=1">&#49888;&#44256;</a>
                    </nav>
                </header>
                <?php if($roomId===0&&!isset($_GET['reports'])): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>채팅방</h2></div>
                        <span><?= count($rooms) ?>개</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($rooms as $item): ?>
                        <article>
                            <div>
                                <strong><?= $escape($item['title']) ?></strong>
                                <span><?= $escape($item['roomType']) ?> · <?= $escape(mb_substr((string) ($item['lastMessage'] ?? ''), 0, 80)) ?></span>
                            </div>
                            <div><a href="/admin/chat?room=<?= (int) $item['id'] ?>">열람</a></div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
                <?php if($room!==null): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2><?= $escape($room['title']) ?></h2></div>
                    </div>
                    <div class="notice-detail">
                        <?php foreach($messages as $message): ?>
                        <p>
                            <strong><?= $escape($message['authorName'] ?? '알 수 없음') ?></strong>
                            <?= nl2br($escape($message['body'])) ?>
                            <small><?= $escape($message['status']) ?></small>
                        </p>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
                <?php if(isset($_GET['reports'])): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>신고</h2></div>
                        <span><?= count($reports) ?>건</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($reports as $report): ?>
                        <article>
                            <div>
                                <strong><?= $escape($report['reason']) ?></strong>
                                <span><?= $escape($report['reporterName'] ?? '알 수 없음') ?> · <?= $escape(mb_substr((string) $report['body'], 0, 80)) ?></span>
                            </div>
                            <div><span><?= $escape($report['status']) ?></span></div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
