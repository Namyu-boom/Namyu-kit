<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
$error = '';
$success = ($_GET['completed'] ?? '') === '1' ? '탐색을 완료하고 보상을 지급했습니다.' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user === null) {
        namyu_redirect('/login?next=/explore');
    } elseif (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'chat') {
        $postRegion = max(0, (int) ($_POST['region_id'] ?? 0));
        namyu_post_region_message((int) $user['id'], $postRegion, (string) ($_POST['body'] ?? ''));
        namyu_redirect('/explore?region=' . $postRegion . '#chat');
    } elseif (($exploreCharacter = namyu_inventory_character((int) $user['id'])) === null) {
        $error = '탐색할 캐릭터를 선택해 주세요.';
    } elseif (($blocker = namyu_entry_blocker($exploreCharacter)) !== null) {
        $error = $blocker;
    } else {
        try {
            $explored = namyu_run_explore((int) $user['id'], max(0, (int) ($_POST['region_id'] ?? 0)));
        } catch (RuntimeException $exception) {
            $explored = false;
            $error = $exception->getMessage();
        }
        if ($explored) {
            $currentState = namyu_adventure_state((int) $user['id']);
            if (($currentState['battle']['status'] ?? '') === 'active') {
                namyu_redirect('/explore?region=' . (int) $_POST['region_id']);
            }
            namyu_redirect('/explore?completed=1&region=' . (int) $_POST['region_id']);
        }
        if ($error === '') {
            $error = '탐색하지 못했습니다. 잠시 뒤 다시 시도해 주세요.';
        }
    }
}
$regions = namyu_explore_regions(false);
$config = namyu_adventure_config();
$regionId = max(0, (int) ($_GET['region'] ?? 0));
$selectedRegion = null;
foreach ($regions as $region) {
    if ((int) $region['id'] === $regionId) {
        $selectedRegion = $region;
    }
}
$messages = $selectedRegion !== null ? namyu_region_messages((int) $selectedRegion['id']) : [];
$online = [];
if ($selectedRegion !== null) {
    if ($user !== null) {
        namyu_touch_presence((int) $user['id'], 'explore:' . (int) $selectedRegion['id']);
    }
    $online = namyu_online_characters('explore:' . (int) $selectedRegion['id']);
}
$lastMessageId = 0;
foreach ($messages as $m) {
    $lastMessageId = max($lastMessageId, (int) $m['id']);
}
$regionHasOutcomes = static fn(int $id): bool => namyu_region_explorable($config, $id);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>탐색 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/feature/adventure-map.css?v=20261015-4" />
        <link rel="stylesheet" href="/assets/css/feature/fishing.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/feature/adventure.css?v=20261026-3" />
        <script src="/assets/js/feature/battle-modal.js?v=20261026-1" defer></script>
        <?php if ($selectedRegion !== null): ?>
        <script src="/assets/js/feature/fishing-chat.js?v=20261015-3" defer></script>
        <?php endif; ?>
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/adventure">조사 · 조합 · 전투</a>
                <a href="/explore" aria-current="page">탐색</a>
                <?php if (namyu_party_config()['enabled']): ?><a href="/party">파티</a><?php endif; ?>
                <a href="/inventory">인벤토리</a>
                <a href="/skills">스킬</a>
                <a href="/shop">상점</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <?php if ($user !== null): namyu_render_inventory_selector((int)$user['id']); $energyCharacter = namyu_inventory_character((int) $user['id']); if ($energyCharacter !== null): $energy = namyu_character_resources($energyCharacter); ?>
            <p class="explore-energy">기력 <?= (int) $energy['stamina'] ?> / <?= (int) $energy['maxStamina'] ?> · 체력 <?= (int) $energy['hp'] ?> / <?= (int) $energy['maxHp'] ?> · 탐색 1회마다 기력 1을 씁니다.</p>
            <?php endif; endif; ?>
            <?php if ($selectedRegion !== null): ?>
            <header class="notice-heading">
                <p><a href="/explore">← 탐색 지역 목록</a></p>
                <h1><?= $escape($selectedRegion['name']) ?></h1>
                <span><?= $escape($selectedRegion['description']) ?></span>
            </header>
            <?php if ($error !== ''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
            <p class="board-form-success" role="status"><?= $escape($success) ?></p>
            <?php $result = $user !== null ? (namyu_adventure_state((int) $user['id'])['exploreResult'] ?? null) : null; if ($result && (int) $result['region'] === $regionId): ?>
            <section class="explore-result" role="status">
                <h2><?= $escape($result['name']) ?></h2>
                <p><?= nl2br($escape($result['text'])) ?></p>
                <?php if ($result['rewardItem'] > 0): ?><p>아이템 <?= $escape(namyu_item((int) $result['rewardItem'])['name'] ?? '획득 아이템') ?> × <?= (int) $result['rewardQuantity'] ?></p><?php endif; ?>
                <p>획득 재화 <?= (int) $result['reward'] ?></p>
            </section>
            <?php endif; ?>
            <?php endif; ?>
            <section class="explore-detail-card">
                <?php if (($selectedRegion['imagePath'] ?? '') !== ''): ?>
                <img src="<?= $escape($selectedRegion['imagePath']) ?>" alt="" />
                <?php endif; ?>
                <small>조사 <?= count(array_filter($config['clues'] ?? [], static fn($entry) => (int) $entry['region'] === $regionId)) ?>곳 · 몬스터 <?= count(array_filter($config['monsters'] ?? [], static fn($entry) => in_array($regionId, $entry['regions'] ?? [], true))) ?>종</small>
                <?php if ($user !== null): $hasOutcomes = $regionHasOutcomes($regionId); ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="region_id" value="<?= (int) $selectedRegion['id'] ?>" />
                    <button type="submit" class="fishing-cast-button" <?= !$hasOutcomes ? 'disabled' : '' ?>><?= $hasOutcomes ? '탐색하기' : '등록된 탐색 결과 없음' ?></button>
                </form>
                <p><a href="/adventure?region_id=<?= (int) $selectedRegion['id'] ?>">이 지역에서 조사 · 조합 · 전투하기 →</a></p>
                <?php if (namyu_party_config()['enabled'] && namyu_user_parties((int) $user['id']) !== []): ?><p><a href="/party">파티와 함께 출정하기 →</a></p><?php endif; ?>
                <?php else: ?>
                <p><a href="/login?next=/explore?region=<?= (int) $selectedRegion['id'] ?>">로그인</a> 후 탐색할 수 있어요.</p>
                <?php endif; ?>
            </section>
            <section id="chat" class="fishing-chat" data-chat data-channel="<?= (int) $selectedRegion['id'] ?>" data-param="region" data-last="<?= (int) $lastMessageId ?>" data-poll="/explore/poll">
                <div class="fishing-chat-head">
                    <h2>지역 채팅</h2>
                    <div class="chat-online" data-online>
                        <?php foreach ($online as $o): $on = $o['characterName'] ?: '캐릭터 미등록'; ?>
                        <span class="chat-online-chip" title="<?= $escape($on) ?>">
                            <?php if (($o['characterImage'] ?? '') !== ''): ?><img src="<?= $escape($o['characterImage']) ?>" alt="" /><?php else: ?><i><?= $escape(mb_substr($on, 0, 1)) ?></i><?php endif; ?>
                            <?= $escape($on) ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="chat-log" data-chat-log>
                    <?php foreach ($messages as $message): $mn = $message['characterName'] ?: ($message['authorName'] ?? '알 수 없음'); ?>
                    <div class="chat-msg">
                        <span class="chat-avatar"><?php if (($message['characterImage'] ?? '') !== ''): ?><img src="<?= $escape($message['characterImage']) ?>" alt="" /><?php else: ?><?= $escape(mb_substr($mn, 0, 1)) ?><?php endif; ?></span>
                        <span class="chat-bubble"><b><?= $escape($mn) ?></b><span class="chat-text"><?= $escape($message['body']) ?></span><time><?= $escape(substr((string) $message['createdAt'], 11, 5)) ?></time></span>
                    </div>
                    <?php endforeach; ?>
                    <p class="notice-empty" data-chat-empty<?= $messages === [] ? '' : ' hidden' ?>>아직 대화가 없어요. 같은 지역에 있는 사람과 인사해 보세요!</p>
                </div>
                <?php if ($user !== null): ?>
                <form method="post" class="chat-form" data-chat-form action="/explore/poll?region=<?= (int) $selectedRegion['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="say" />
                    <input name="body" maxlength="500" required placeholder="메시지를 입력하세요" autocomplete="off" />
                    <button type="submit">보내기</button>
                </form>
                <?php else: ?>
                <p><a href="/login?next=/explore?region=<?= (int) $selectedRegion['id'] ?>">로그인</a> 후 채팅할 수 있어요.</p>
                <?php endif; ?>
            </section>
            <?php else: ?>
            <header class="notice-heading">
                <p>탐색</p>
                <h1>탐색</h1>
                <span>지역을 선택해 보상을 획득하고 같은 지역의 사람들과 대화해요.</span>
            </header>
            <?php if ($error !== ''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <?php $mapRegions = $regions; require __DIR__ . '/adventure-map.php'; ?>
            <?php $chapterOf = static fn(array $region): string => namyu_region_rules($config, (int) $region['id'])['chapter']; usort($regions, static fn(array $a, array $b): int => ($chapterOf($a) === '') <=> ($chapterOf($b) === '') ?: strnatcmp($chapterOf($a), $chapterOf($b))); ?>
            <div class="public-gallery-list">
                <?php foreach ($regions as $region): $hasOutcomes = $regionHasOutcomes((int) $region['id']); $chapter = $chapterOf($region); ?>
                <article id="explore-region-<?= (int) $region['id'] ?>">
                    <?php if (($region['imagePath'] ?? '') !== ''): ?>
                    <img src="<?= $escape($region['imagePath']) ?>" alt="" />
                    <?php else: ?>
                    <span class="gallery-placeholder">탐색 지역</span>
                    <?php endif; ?>
                    <?php if ($chapter !== ''): ?><small><?= $escape($chapter) ?></small><?php endif; ?>
                    <strong><?= $escape($region['name']) ?></strong>
                    <small>조사 <?= count(array_filter($config['clues'] ?? [], static fn($entry) => (int) $entry['region'] === (int) $region['id'])) ?>곳 · 몬스터 <?= count(array_filter($config['monsters'] ?? [], static fn($entry) => in_array((int) $region['id'], $entry['regions'] ?? [], true))) ?>종</small>
                    <small><?= $escape($region['description']) ?></small>
                    <a href="/explore?region=<?= (int) $region['id'] ?>" class="button">입장 · 채팅</a>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="region_id" value="<?= (int) $region['id'] ?>" />
                        <button type="submit" <?= !$hasOutcomes ? 'disabled' : '' ?>><?= $hasOutcomes ? '바로 탐색하기' : '등록된 탐색 결과 없음' ?></button>
                    </form>
                </article>
                <?php endforeach; ?>
                <?php if ($regions === []): ?>
                <p class="notice-empty">공개된 탐색 지역이 없습니다.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if ($user !== null) { $state = namyu_adventure_state((int) $user['id']); $battleReturn = '/explore' . ($selectedRegion !== null ? '?region=' . (int) $selectedRegion['id'] : ''); require __DIR__ . '/battle-modal.php'; } ?>
        </main>
    </body>
</html>
