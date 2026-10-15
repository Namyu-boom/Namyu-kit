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
        $inviteIds = array_slice(array_unique(array_map('intval', (array)($_POST['invite_characters']??[]))),0,30);
        $owners = [];
        foreach ($inviteIds as $inviteId) { $invite = namyu_character($inviteId); if ($invite !== null && (int)$invite['ownerId']>0 && !namyu_user_blocked((int)$user['id'],(int)$invite['ownerId'])) $owners[]=(int)$invite['ownerId']; }
        $roomInput = ['title'=>$_POST['title']??'', 'memberIds'=>implode(',',array_unique($owners))];
        $new = namyu_create_chat_room($roomInput, (int) $user['id']);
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
$inviteQuery=mb_substr(trim((string)($_GET['character_name']??'')),0,80);
$inviteCharacters=namyu_character_search($inviteQuery,(int)$user['id']);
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
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/feature/chat.css?v=20261014-21" />
        <script src="/assets/js/feature/community-chat.js?v=20261015-3" defer></script>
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
                <form method="get"><label>초대할 캐릭터명<input name="character_name" maxlength="80" value="<?= $escape($inviteQuery) ?>"></label><button>캐릭터 검색</button></form>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="room" />
                    <label>
                        방 이름
                        <input name="title" maxlength="160" required />
                    </label>
                    <label>
                        초대할 캐릭터 (여러 명 선택 가능)
                        <select name="invite_characters[]" multiple size="5"><?php foreach($inviteCharacters as $invite): ?><option value="<?= (int)$invite['id'] ?>"><?= $escape($invite['name']) ?> · #<?= (int)$invite['id'] ?></option><?php endforeach; ?></select>
                    </label>
                    <button type="submit">만들기</button>
                </form>
            </section>
            <div class="notice-list">
                <?php foreach($rooms as $item): ?>
                <a href="/chat?room=<?= (int) $item['id'] ?>">
                    <strong><?= $escape($item['title']) ?><?php if((int)($item['unreadCount']??0)>0): ?> · 안 읽음 <?= (int)$item['unreadCount'] ?><?php endif; ?></strong>
                    <time><?= $escape(mb_substr((string) ($item['lastMessage'] ?? ''), 0, 40)) ?></time>
                </a>
                <?php endforeach; ?>
            </div>
            <?php if($room!==null): ?>
            <?php namyu_touch_presence((int) $user['id'], 'chat:' . $roomId); $chatOnline = namyu_online_characters('chat:' . $roomId); ?>
            <article class="notice-detail chat-room">
                <div class="fishing-chat-head">
                    <h1><?= $escape($room['title']) ?></h1>
                    <div class="chat-online" data-online>
                        <?php foreach($chatOnline as $o): $on = $o['characterName'] ?: '캐릭터 미등록'; ?>
                        <span class="chat-online-chip" title="<?= $escape($on) ?>">
                            <?php if(($o['characterImage']??'')!==''): ?><img src="<?= $escape($o['characterImage']) ?>" alt="" /><?php else: ?><i><?= $escape(mb_substr($on, 0, 1)) ?></i><?php endif; ?>
                            <?= $escape($on) ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <p data-chat-status role="status">실시간으로 새 메시지를 확인합니다.</p>
                <div class="chat-log" data-chat-messages data-room="<?= (int) $roomId ?>" data-csrf="<?= $escape(namyu_csrf_token()) ?>">
                    <?php foreach($messages as $message): $mn = $message['characterName'] ?: ($message['authorName'] ?? '알 수 없음'); ?>
                    <div class="chat-msg">
                        <span class="chat-avatar"><?php if(($message['characterImage']??'')!==''): ?><img src="<?= $escape($message['characterImage']) ?>" alt="" /><?php else: ?><?= $escape(mb_substr($mn, 0, 1)) ?><?php endif; ?></span>
                        <span class="chat-bubble">
                            <b><?= $escape($mn) ?></b>
                            <span class="chat-text"><?= $escape($message['body']) ?></span>
                            <time><?= $escape(substr((string) $message['createdAt'], 11, 5)) ?></time>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <form method="post" class="chat-form" data-chat-send action="/api/chat/messages?room=<?= (int)$roomId ?>">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="message" />
                    <input name="body" maxlength="5000" required placeholder="메시지를 입력하세요" autocomplete="off" />
                    <button type="submit">전송</button>
                </form>
            </article>
            <?php endif; ?>
        </main>
    </body>
</html>
