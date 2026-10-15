<?php
declare(strict_types=1);
$escape = static fn(mixed $v): string => namyu_escape($v);
$user = namyu_current_user();
$characterId = max(0, (int) ($_GET['character'] ?? 0));
$room = namyu_room($characterId);
$isOwner = $room && $user && (int) $room['ownerId'] === (int) $user['id'];
if (!$room || !(int) $room['enabled'] || ($room['status'] !== 'approved' && !$isOwner && !namyu_is_admin())) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    return;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isOwner) {
        http_response_code(403);
        $error = '이 캐릭터의 소유자만 방을 꾸밀 수 있습니다.';
    } elseif (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        $layout = json_decode((string) ($_POST['layout'] ?? ''), true);
        if (is_array($layout) && namyu_save_room_layout($characterId, (int) $user['id'], $layout)) {
            namyu_redirect('/myroom?character=' . $characterId . '&saved=1');
        }
        $error = '가구 수량과 위치를 확인해 주세요. 다른 방에 배치한 가구는 중복 사용할 수 없습니다.';
    }
}
$layout = namyu_room_furniture($characterId);
$furniture = $isOwner ? namyu_available_furniture((int) $user['id'], $characterId) : [];
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title><?= $escape($room['name']) ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/feature/myroom.css" />
        <script src="/assets/js/feature/myroom.js" defer></script>
    </head>
    <body>
        <main class="feature-shell">
            <a href="/characters?id=<?= $characterId ?>">← 캐릭터 프로필</a>
            <h1><?= $escape($room['name']) ?></h1>
            <p><?= $escape($room['characterName']) ?>의 마이룸</p>
            <?php if($error): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <?php if(isset($_GET['saved'])): ?>
            <p class="board-form-success">배치를 저장했습니다.</p>
            <?php endif; ?>
            <div
                class="myroom-layout"
                id="myroom"
                data-editable="<?= $isOwner ? '1' : '0' ?>"
                data-layout="<?= $escape(json_encode($layout, JSON_UNESCAPED_UNICODE)) ?>"
                data-furniture="<?= $escape(json_encode($furniture, JSON_UNESCAPED_UNICODE)) ?>"
            >
                <section>
                    <div class="room-canvas" aria-label="가구 배치 공간"></div>
                    <?php if($isOwner): ?>
                    <p>
                        오른쪽에서 가구를 선택하고 방 안에서 끌어 배치하세요. 선택한 가구는 방향키로도 이동할 수
                        있습니다.
                    </p>
                    <form method="post" class="room-save">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="layout" id="room-layout-input" />
                        <button>배치 저장</button>
                        <span data-room-state role="status"></span>
                    </form>
                    <?php endif; ?>
                </section>
                <?php if($isOwner): ?>
                <aside class="room-inventory">
                    <h2>내 가구</h2>
                    <p>가구 카테고리의 인벤토리만 표시합니다.</p>
                    <div data-furniture-list></div>
                    <section class="room-selection" hidden>
                        <h3 data-selected-name></h3>
                        <label>
                            X
                            <input data-room-x type="number" min="0" max="90" />
                        </label>
                        <label>
                            Y
                            <input data-room-y type="number" min="0" max="90" />
                        </label>
                        <button type="button" data-remove-furniture>가구 돌려놓기</button>
                    </section>
                    <a href="/shop">상점에서 가구 찾기</a>
                </aside>
                <?php endif; ?>
            </div>
        </main>
    </body>
</html>
