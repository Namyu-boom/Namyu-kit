<?php
declare(strict_types=1);
$user = namyu_current_user();
if ($user === null) namyu_redirect('/login?next=/party');
$escape = static fn(mixed $value): string => namyu_escape($value);
$partyConfig = namyu_party_config();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!namyu_verify_csrf()) throw new RuntimeException('요청이 만료되었습니다. 다시 시도해 주세요.');
        $target = namyu_party_member_action((int) $user['id'], (string) ($_POST['action'] ?? ''), $_POST);
        namyu_redirect('/party' . ($target > 0 ? '?id=' . $target : ''));
    } catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException && !$exception instanceof PDOException ? $exception->getMessage() : '처리하지 못했습니다. 다시 시도해 주세요.';
    }
}
$myParties = namyu_user_parties((int) $user['id']);
$partyIds = array_column($myParties, 'id');
$requested = (int) ($_GET['id'] ?? 0);
$current = null;
foreach ($myParties as $candidate) {
    if ($candidate['id'] === $requested) {
        $current = $candidate;
    }
}
$current ??= $myParties[0] ?? null;
if ($current !== null) namyu_party_touch($current['id'], (int) $user['id']);
$currentKind = '';
if ($current !== null) {
    $kindQuery = namyu_db()->prepare('SELECT kind FROM adventure_parties WHERE id=?');
    $kindQuery->execute([$current['id']]);
    $currentKind = (string) $kindQuery->fetchColumn();
}
?>
<!doctype html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>파티 출정 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
<link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3"><link rel="stylesheet" href="/assets/css/feature/adventure.css?v=20261015-3"><link rel="stylesheet" href="/assets/css/feature/party.css?v=20261026-3">
<?php if ($current !== null): ?><script src="/assets/js/feature/party.js?v=20261026-4" defer></script><?php endif; ?></head>
<body><main class="adventure-shell party-shell">
<nav><a href="/home">홈</a><a href="/explore">탐색</a><a href="/adventure">조사 · 조합 · 전투</a><a href="/inventory">인벤토리</a></nav>
<?php if ($error !== ''): ?><p role="alert" class="party-error"><?= $escape($error) ?></p><?php endif; ?>
<?php if (count($myParties) > 1): ?><p class="party-switch">내 파티 <?php foreach ($myParties as $item): ?><a href="/party?id=<?= (int) $item['id'] ?>" <?= $current !== null && $item['id'] === $current['id'] ? 'aria-current="page"' : '' ?>><?= $escape($item['name']) ?></a><?php endforeach; ?></p><?php endif; ?>
<?php if ($current !== null): ?>
<section class="party-app" data-party="<?= (int) $current['id'] ?>">
    <input type="hidden" data-csrf value="<?= $escape(namyu_csrf_token()) ?>">
    <header class="party-head"><div><p>파티 출정</p><h1 data-party-name><?= $escape($current['name']) ?></h1></div><span class="party-phase" data-phase>불러오는 중…</span></header>
    <div class="party-layout">
        <div class="party-main">
            <section class="party-members" data-members aria-label="파티 멤버"></section>
            <section class="party-stage" data-stage aria-live="polite"></section>
        </div>
        <section class="party-log"><h2>진행 기록</h2><ol data-log></ol></section>
    </div>
    <p class="party-status" data-status role="status"></p>
</section>
<?php if ($currentKind === 'member'): ?>
<form method="post" class="party-leave" data-confirm-leave><input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="action" value="member_leave"><input type="hidden" name="party_id" value="<?= (int) $current['id'] ?>"><button>파티 탈퇴</button></form>
<?php endif; ?>
<?php else: ?>
<h1>파티 출정</h1>
<p class="adventure-message">아직 소속된 파티가 없습니다. <?= $partyConfig['allowMemberParties'] ? '파티를 만들거나 모집 중인 파티에 참가해 보세요.' : '관리자가 파티를 편성하면 이곳에서 함께 탐색하고 전투할 수 있어요.' ?></p>
<?php endif; ?>
<?php if ($partyConfig['allowMemberParties']): $owned = namyu_owned_characters((int) $user['id']); ?>
<section class="party-recruit"><h2>회원 파티</h2>
<?php if ($owned === []): ?><p>승인된 캐릭터가 있어야 파티에 참가할 수 있습니다.</p><?php else: ?>
<form method="post" class="party-create"><input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="action" value="member_create">
<label>파티 이름<input name="name" maxlength="60" required></label>
<label>참가 캐릭터<select name="character_id"><?php foreach ($owned as $character): ?><option value="<?= (int) $character['id'] ?>"<?= (int) $character['id'] === namyu_primary_character((int) $user['id']) ? ' selected' : '' ?>><?= $escape($character['name']) ?></option><?php endforeach; ?></select></label>
<button>파티 만들기</button></form>
<?php $openParties = array_filter(namyu_open_member_parties(), static fn(array $party): bool => !in_array($party['id'], $partyIds, true)); ?>
<?php foreach ($openParties as $party): ?>
<article class="party-recruit-card"><strong><?= $escape($party['name']) ?></strong><small><?= count($party['members']) ?> / <?= (int) $party['maxMembers'] ?>명 · <?= $escape(implode(', ', array_column($party['members'], 'name'))) ?></small>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="action" value="member_join"><input type="hidden" name="party_id" value="<?= (int) $party['id'] ?>"><select name="character_id" aria-label="참가 캐릭터"><?php foreach ($owned as $character): ?><option value="<?= (int) $character['id'] ?>"<?= (int) $character['id'] === namyu_primary_character((int) $user['id']) ? ' selected' : '' ?>><?= $escape($character['name']) ?></option><?php endforeach; ?></select><button>참가</button></form></article>
<?php endforeach; ?>
<?php if ($openParties === []): ?><p>모집 중인 회원 파티가 없습니다.</p><?php endif; ?>
<?php endif; ?></section>
<?php endif; ?>
</main></body></html>
