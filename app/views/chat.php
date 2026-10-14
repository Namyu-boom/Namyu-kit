<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
if ($user === null) {
    namyu_redirect('/login?next=/chat');
}
$error = '';
$roomId = max(0, (int) ($_GET['room'] ?? 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !namyu_verify_csrf()) {
    $error = '요청이 만료되었습니다.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'room') {
        $new = namyu_create_chat_room($_POST, (int) $user['id']);
        if ($new !== null) {
            namyu_redirect('/chat?room=' . $new);
        }
        $error = '방 이름을 입력해 주세요.';
    } elseif ($action === 'message' && $roomId > 0 && namyu_chat_room($roomId, (int) $user['id']) !== null) {
        if (namyu_send_chat_message($roomId, (int) $user['id'], (string) ($_POST['body'] ?? '')) !== null) {
            namyu_redirect('/chat?room=' . $roomId);
        }
        $error = '메시지를 입력해 주세요.';
    } elseif ($action === 'report') {
        if (
            namyu_report_chat_message(
                max(0, (int) ($_POST['message_id'] ?? 0)),
                (int) $user['id'],
                (string) ($_POST['reason'] ?? ''),
            )
        ) {
            namyu_redirect('/chat?room=' . $roomId);
        }
        $error = '신고할 메시지와 사유를 확인해 주세요.';
    }
}
$rooms = namyu_chat_rooms((int) $user['id']);
$room = $roomId > 0 ? namyu_chat_room($roomId, (int) $user['id']) : null;
$messages = $room !== null ? namyu_chat_messages((int) $room['id']) : [];
if ($roomId > 0 && $room === null) {
    http_response_code(403);
    $error = '채팅방에 접근할 수 없습니다.';
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>채팅 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/base.css?v=20261014-13" />
        <link rel="stylesheet" href="/assets/css/published-page.css?v=20261014-13" />
        <script src="/assets/js/community-chat.js" defer></script>
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/chat" aria-current="page">채팅</a>
                <a href="/mypage">마이페이지</a>
            </nav>
            <a href="/login">계정</a>
        </header>
        <main class="notice-shell">
            <header class="notice-heading">
                <p>채팅</p>
                <h1>채팅</h1>
                <span>참여 중인 채팅방만 볼 수 있습니다.</span>
            </header>
            <?php if($error!==''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <section class="public-board-form">
                <h2>새 채팅방</h2>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="room" />
                    <label>
                        방 이름
                        <input name="title" maxlength="160" required />
                    </label>
                    <label>
                        초대 회원 ID
                        <input name="memberIds" placeholder="예: 2,3" />
                    </label>
                    <button type="submit">만들기</button>
                </form>
            </section>
            <div class="notice-list">
                <?php foreach($rooms as $item): ?>
                <a href="/chat?room=<?= (int) $item['id'] ?>">
                    <strong><?= $escape($item['title']) ?></strong>
                    <time><?= $escape(mb_substr((string) ($item['lastMessage'] ?? ''), 0, 40)) ?></time>
                </a>
                <?php endforeach; ?>
            </div>
            <?php if($room!==null): ?>
            <article class="notice-detail">
                <header>
                    <span><?= $escape($room['roomType']) ?></span>
                    <h1><?= $escape($room['title']) ?></h1>
                </header>
                <p data-chat-status role="status">최근 메시지 200개를 표시합니다.</p>
                <div
                    class="chat-message-list"
                    data-chat-messages
                    data-room="<?= (int) $roomId ?>"
                    data-csrf="<?= $escape(namyu_csrf_token()) ?>"
                >
                    <?php foreach($messages as $message): ?>
                    <article class="chat-message">
                        <p>
                            <strong><?= $escape($message['authorName'] ?? '알 수 없음') ?></strong>
                            <?= nl2br($escape($message['body'])) ?>
                        </p>
                        <details>
                            <summary>메시지 신고</summary>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                <input type="hidden" name="action" value="report" />
                                <input type="hidden" name="message_id" value="<?= (int) $message['id'] ?>" />
                                <input name="reason" maxlength="255" placeholder="신고 사유" />
                                <button type="submit">신고</button>
                            </form>
                        </details>
                    </article>
                    <?php endforeach; ?>
                </div>
                <form method="post" class="public-board-form">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="message" />
                    <label>
                        메시지
                        <textarea name="body" rows="4" maxlength="5000" required></textarea>
                    </label>
                    <button type="submit">전송</button>
                </form>
            </article>
            <?php endif; ?>
        </main>
    </body>
</html>
