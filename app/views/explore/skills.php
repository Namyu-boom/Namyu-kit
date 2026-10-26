<?php
declare(strict_types=1);
$user = namyu_current_user();
if ($user === null) namyu_redirect('/login?next=/skills');
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!namyu_verify_csrf()) throw new RuntimeException('요청이 만료되었습니다. 다시 시도해 주세요.');
        $character = namyu_inventory_character((int) $user['id']);
        if ($character === null) throw new RuntimeException('캐릭터를 선택해 주세요.');
        $entryId = (string) ($_POST['entry'] ?? '');
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'enhance') {
            $notice = namyu_skill_enhance((int) $user['id'], $character, $entryId);
        } elseif ($action === 'equip' || $action === 'unequip') {
            $notice = namyu_skill_set_equipped($character, $entryId, $action === 'equip');
        } else {
            throw new RuntimeException('지원하지 않는 행동입니다.');
        }
        $_SESSION['skills_notice'] = $notice;
        namyu_redirect('/skills');
    } catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException && !$exception instanceof PDOException ? $exception->getMessage() : '처리하지 못했습니다. 다시 시도해 주세요.';
    }
}
$notice = (string) ($_SESSION['skills_notice'] ?? '');
unset($_SESSION['skills_notice']);
$config = namyu_adventure_config();
$rules = namyu_skill_rules($config);
$character = namyu_inventory_character((int) $user['id']);
$skillItems = $character !== null ? namyu_character_skill_items($character, $config) : [];
$equippedCount = count(array_filter($skillItems, static fn(array $entry): bool => $entry['equipped']));
$effects = namyu_skill_effects();
$state = namyu_adventure_state((int) $user['id']);
$fields = static function (string $action, string $entry) use ($escape, $character): void { ?>
    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
    <input type="hidden" name="character_id" value="<?= (int) $character ?>">
    <input type="hidden" name="action" value="<?= $escape($action) ?>">
    <input type="hidden" name="entry" value="<?= $escape($entry) ?>">
<?php };
?>
<!doctype html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>스킬 장착·강화 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
<link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3"><link rel="stylesheet" href="/assets/css/feature/adventure.css?v=20261026-3"><script src="/assets/js/feature/battle-modal.js?v=20261026-1" defer></script></head>
<body><main class="adventure-shell skills-shell">
<nav><a href="/home">홈</a><a href="/explore">탐색</a><a href="/inventory">인벤토리</a><a href="/skills" aria-current="page">스킬</a></nav>
<h1>스킬 장착 · 강화</h1>
<?php namyu_render_inventory_selector((int) $user['id']); ?>
<?php if ($error !== ''): ?><p class="adventure-message skill-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php if ($notice !== ''): ?><p class="adventure-message" role="status"><?= $escape($notice) ?></p><?php endif; ?>
<?php if ($character === null): ?><p>승인된 캐릭터가 있어야 스킬을 장착할 수 있습니다.</p><?php else: ?>
<p>장착 <?= $equippedCount ?> / <?= $rules['slots'] ?>칸 · 최대 강화 +<?= $rules['maxLevel'] ?> · 패시브는 장착하면 항상 적용되고, 액티브는 전투에서 한 턴을 써서 발동합니다. 장착 변경은 다음 전투부터 반영됩니다.</p>
<?php if ($skillItems === []): ?><p class="adventure-message">가지고 있는 스킬 아이템이 없습니다. 상점이나 탐색·전투 보상으로 얻을 수 있어요.</p><?php endif; ?>
<div class="skill-grid">
<?php foreach ($skillItems as $id => $entry): $effect = $effects[$entry['effect']] ?? ['family' => '', 'kind' => '']; $cost = namyu_skill_enhance_cost($entry, $entry['level']); ?>
<article class="skill-card<?= $entry['equipped'] ? ' is-equipped' : '' ?>">
    <header><span class="skill-family"><?= $escape($effect['family']) ?> · <?= $effect['kind'] === 'active' ? '액티브' : '패시브' ?></span><strong><?= $escape($entry['name']) ?> <span class="skill-level">+<?= (int) $entry['level'] ?></span></strong></header>
    <p><?= $escape(namyu_skill_describe($entry, $entry['level'])) ?></p>
    <?php if ($entry['level'] < $rules['maxLevel'] && namyu_skill_describe($entry, $entry['level'] + 1) !== namyu_skill_describe($entry, $entry['level'])): ?><small>다음 단계: <?= $escape(namyu_skill_describe($entry, $entry['level'] + 1)) ?></small><?php endif; ?>
    <div class="skill-actions">
        <form method="post"><?php $fields($entry['equipped'] ? 'unequip' : 'equip', $id); ?><button class="<?= $entry['equipped'] ? '' : 'is-primary' ?>"><?= $entry['equipped'] ? '장착 해제' : '장착' ?></button></form>
        <?php if ($entry['level'] < $rules['maxLevel']): ?>
        <form method="post"><?php $fields('enhance', $id); ?><button <?= $cost['rate'] < 1 ? 'disabled' : '' ?>>강화 +<?= (int) $entry['level'] + 1 ?></button><small>재화 <?= $cost['currency'] ?><?php if ($cost['material'] > 0 && $cost['materialQuantity'] > 0): ?> · <?= $escape(namyu_item($cost['material'], true)['name'] ?? '재료') ?> ×<?= $cost['materialQuantity'] ?><?php endif; ?> · 성공 <?= $cost['rate'] ?>%</small></form>
        <?php else: ?><small>최대 강화 단계입니다.</small><?php endif; ?>
    </div>
</article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php $battleReturn = '/skills'; require __DIR__ . '/battle-modal.php'; ?>
</main></body></html>
