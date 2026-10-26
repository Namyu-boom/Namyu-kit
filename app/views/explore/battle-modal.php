<?php
declare(strict_types=1);
// 혼자 전투 창. 진행 중이거나 결과를 아직 확인하지 않은 전투가 있으면 어느 화면에서든 모달로 띄운다.
// 필요: $state(모험 상태), $config, $escape, $battleReturn(행동 후 돌아올 경로), 선택: $battleError
$battle = isset($state['battle']) ? namyu_battle_normalize($state['battle']) : [];
$battleStatus = $battle['status'] ?? '';
if (!$battle || !in_array($battleStatus, ['active', 'won', 'lost', 'fled'], true)) return;
$myHpMax = max(1, (int) ($battle['stats']['hp'] ?? 100));
$myHp = max(0, (int) $battle['hp']);
$myMpMax = max(0, (int) ($battle['stats']['mp'] ?? 0));
$myMp = max(0, (int) ($battle['mp'] ?? 0));
$aliveTargets = array_filter($battle['enemies'], static fn(array $enemy): bool => $enemy['hp'] > 0);
$combatRules = namyu_combat_rules($config);
$exitPenalty = namyu_exit_penalty($myHpMax, $combatRules);
$statusLabel = ['active' => '전투 중', 'won' => '승리', 'lost' => '패배', 'fled' => '퇴장'][$battleStatus];
$usableItems = [];
if ($battleStatus === 'active') {
    $itemQuery = namyu_db()->prepare('SELECT i.* ,ci.quantity FROM character_inventory ci JOIN economy_items i ON i.id=ci.item_id WHERE ci.character_id=? AND ci.quantity>0 AND i.status="published" AND i.can_use=1 ORDER BY i.name');
    $itemQuery->execute([(int) $battle['character']]);
    $usableItems = $itemQuery->fetchAll();
}
$battleFields = static function (string $action, string $id = '') use ($state, $battle, $escape, $battleReturn): void { ?>
    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
    <input type="hidden" name="revision" value="<?= (int) ($state['revision'] ?? 0) ?>">
    <input type="hidden" name="action" value="<?= $escape($action) ?>">
    <input type="hidden" name="id" value="<?= $escape($id) ?>">
    <input type="hidden" name="region_id" value="<?= (int) ($battle['region'] ?? 0) ?>">
    <input type="hidden" name="return" value="<?= $escape($battleReturn) ?>">
<?php };
?>
<div class="battle-modal" role="dialog" aria-modal="true" aria-labelledby="battle-modal-title" data-battle-modal>
<div class="battle-modal-panel">
<div class="battle-stage is-<?= $escape($battleStatus) ?>">
    <div class="battle-topbar">
        <h2 id="battle-modal-title"><?= $escape($battle['encounterName'] ?? '전투') ?> <small><?= $escape($battle['regionName'] ?? '') ?></small></h2>
        <span><span class="battle-turn"><?= (int) $battle['turn'] ?>턴</span> <span class="battle-status-badge is-<?= $escape($battleStatus) ?>"><?= $escape($statusLabel) ?></span></span>
    </div>
    <?php if (!empty($battleError)): ?><p class="battle-error" role="alert"><?= $escape($battleError) ?></p><?php endif; ?>
    <?php if (count($battle['enemies']) > 1): ?><p class="battle-encounter">적 <?= count($aliveTargets) ?> / <?= count($battle['enemies']) ?></p><?php endif; ?>
    <div class="battle-enemies<?= count($battle['enemies']) > 1 ? ' is-group' : '' ?>">
        <?php foreach ($battle['enemies'] as $enemyIndex => $enemy): $enemyHpMax = max(1, (int) $enemy['maxHp']); ?>
        <div class="battle-enemy<?= $enemy['hp'] <= 0 ? ' is-down' : '' ?>">
            <div class="battle-portrait">
                <?php if ($enemy['image'] !== ''): ?><img src="<?= $escape($enemy['image']) ?>" alt="<?= $escape($enemy['name']) ?>"><?php else: ?><span class="battle-portrait-fallback"><?= $escape(mb_substr($enemy['name'], 0, 1)) ?></span><?php endif; ?>
            </div>
            <div class="battle-hpblock">
                <div class="battle-hplabel"><b><?= $escape($enemy['name']) ?></b><span><?= max(0, (int) $enemy['hp']) ?> / <?= $enemyHpMax ?></span></div>
                <meter class="battle-hpbar is-enemy" min="0" max="<?= $enemyHpMax ?>" value="<?= max(0, (int) $enemy['hp']) ?>" low="<?= (int) round($enemyHpMax * 0.3) ?>"></meter>
                <small class="battle-enemy-stats">공격 <?= (int) $enemy['attack'] ?> · 방어 <?= (int) $enemy['defense'] ?> · 민첩 <?= (int) $enemy['agility'] ?><?php foreach (['evasionDown' => '회피↓', 'attackDown' => '공격↓', 'skip' => '행동 불가', 'redirect' => '혼란'] as $effectKey => $effectLabel): if (($enemy['effects'][$effectKey]['until'] ?? 0) >= (int) $battle['turn'] + 1): ?> · <b><?= $escape($effectLabel) ?></b><?php endif; endforeach; ?></small>
            </div>
            <?php if ($battleStatus === 'active' && $enemy['hp'] > 0): ?><form method="post" action="/adventure"><?php $battleFields('attack'); ?><input type="hidden" name="target" value="<?= (int) $enemyIndex ?>"><button class="battle-cmd is-attack">공격</button></form><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="battle-player">
        <div class="battle-hpblock">
            <div class="battle-hplabel"><b>내 캐릭터</b><span>HP <?= $myHp ?> / <?= $myHpMax ?></span></div>
            <meter class="battle-hpbar is-hp" min="0" max="<?= $myHpMax ?>" value="<?= $myHp ?>" low="<?= (int) round($myHpMax * 0.3) ?>"></meter>
            <?php if ($myMpMax > 0): ?>
            <div class="battle-hplabel"><b>MP</b><span><?= $myMp ?> / <?= $myMpMax ?></span></div>
            <meter class="battle-hpbar is-mp" min="0" max="<?= $myMpMax ?>" value="<?= $myMp ?>"></meter>
            <?php endif; ?>
            <?php $passiveText = []; foreach ($battle['gear']['passive'] ?? [] as $passiveKey => $passiveValue) { $passiveText[] = str_replace('{v}', (string) $passiveValue, namyu_skill_effects()[$passiveKey]['label'] ?? ''); } if ($passiveText !== []): ?><p class="battle-mystats">장착 효과: <?= $escape(implode(' · ', $passiveText)) ?></p><?php endif; ?>
            <p class="battle-mystats">공격 <?= (int) ($battle['stats']['attack'] ?? 12) ?> · 방어 <?= (int) ($battle['stats']['defense'] ?? 0) ?> · 민첩 <?= (int) ($battle['stats']['agility'] ?? 0) ?> (회피 <?= namyu_evasion_rate((int) ($battle['stats']['agility'] ?? 0), $combatRules) ?>%) · 크리티컬 <?= min(100, $combatRules['critRate'] + (float) ($battle['gear']['passive']['critRate'] ?? 0)) ?>%</p>
        </div>
    </div>
    <?php if (isset($state['message'])): ?><p class="battle-log" role="status"><?= $escape($state['message']) ?></p><?php endif; ?>
    <?php if ($battleStatus === 'active'): ?>
    <div class="battle-commands">
        <div class="battle-command-row">
            <form method="post" action="/adventure"><?php $battleFields('defend'); ?><button class="battle-cmd is-defend">방어</button></form>
            <form method="post" action="/adventure" data-battle-exit="전투를 마치지 않고 퇴장하면 체력이 <?= $exitPenalty ?> 줄어들고 보상을 받지 못합니다. 퇴장할까요?"><?php $battleFields('abandon'); ?><button class="battle-cmd is-flee">퇴장<small>체력 -<?= $exitPenalty ?></small></button></form>
        </div>
        <?php if (!empty($battle['gear']['actives'])): ?>
        <div class="battle-command-group"><h3>장착 스킬 · 한 턴 사용</h3><div class="battle-command-row">
        <?php foreach ($battle['gear']['actives'] as $gearId => $gear): $enemyEffect = !empty(namyu_skill_effects()[$gear['effect']]['enemy']); $gearReady = $gear['costType'] === 'uses' ? (int) $gear['usesLeft'] > 0 : ($battle['mp'] ?? 0) >= $gear['cost']; ?>
        <form method="post" action="/adventure"><?php $battleFields('gear', (string) $gearId); ?><?php if ($enemyEffect && $gear['target'] === 'single' && count($aliveTargets) > 1): ?><select name="target" aria-label="<?= $escape($gear['name']) ?> 대상"><?php foreach ($aliveTargets as $enemyIndex => $enemy): ?><option value="<?= (int) $enemyIndex ?>"><?= $escape($enemy['name']) ?></option><?php endforeach; ?></select><?php elseif ($enemyEffect && $aliveTargets !== []): ?><input type="hidden" name="target" value="<?= (int) array_key_first($aliveTargets) ?>"><?php endif; ?><button class="battle-cmd is-gear" <?= $gearReady ? '' : 'disabled' ?> title="<?= $escape($gear['description']) ?>"><span><?= $escape($gear['name']) ?></span><small><?= $gear['costType'] === 'uses' ? '남은 ' . (int) $gear['usesLeft'] . '회' : '마력 ' . (int) $gear['cost'] ?></small></button></form>
        <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <?php if (!empty($battle['buffs']['sureCrit'])): ?><p class="battle-hint">다음 공격은 반드시 치명타입니다.</p><?php endif; ?>
        <?php if (!empty($battle['skills'])): ?>
        <div class="battle-command-group"><h3>스킬</h3><div class="battle-command-row">
        <?php foreach ($battle['skills'] as $skillId => $skill): ?>
        <form method="post" action="/adventure"><?php $battleFields('skill', (string) $skillId); ?><?php if ($skill['effect'] !== 'heal' && count($aliveTargets) > 1): ?><select name="target" aria-label="<?= $escape($skill['name']) ?> 대상"><?php foreach ($aliveTargets as $enemyIndex => $enemy): ?><option value="<?= (int) $enemyIndex ?>"><?= $escape($enemy['name']) ?></option><?php endforeach; ?></select><?php elseif ($skill['effect'] !== 'heal' && $aliveTargets !== []): ?><input type="hidden" name="target" value="<?= (int) array_key_first($aliveTargets) ?>"><?php endif; ?><button class="battle-cmd is-skill" <?= (($battle['mp'] ?? 0) < $skill['manaCost'] || ($battle['hp'] ?? 0) <= ($skill['healthCost'] ?? 0)) ? 'disabled' : '' ?>><span><?= $escape($skill['name']) ?></span><small>마력 <?= (int) $skill['manaCost'] ?> / 체력 <?= (int) ($skill['healthCost'] ?? 0) ?> · <?= $skill['effect'] === 'heal' ? '회복' : '피해' ?></small></button></form>
        <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <?php if ($usableItems !== []): ?>
        <div class="battle-command-group"><h3>아이템</h3><div class="battle-command-row">
        <?php foreach ($usableItems as $usable): ?>
        <form method="post" action="/adventure"><?php $battleFields('item', (string) $usable['id']); ?><button class="battle-cmd is-item"><span><?= $escape($usable['name']) ?> ×<?= (int) $usable['quantity'] ?></span><small>체력 <?= sprintf('%+d', (int) $usable['hp_effect']) ?> · 마력 <?= sprintf('%+d', (int) $usable['mp_effect']) ?><?php if (!empty($usable['stat_key']) && !empty($usable['stat_effect'])): ?> / <?= $escape($usable['stat_key']) ?> +<?= (int) $usable['stat_effect'] ?><?php endif; ?></small></button></form>
        <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <p class="battle-hint">적 카드의 공격 버튼으로 대상을 고릅니다. 한 턴에 민첩이 높은 순서로 행동하고, 공격은 회피·크리티컬 판정을 거칩니다. 방어하면 이번 턴에 받는 피해가 줄어듭니다. 다른 화면으로 가도 전투는 이어지며, 끝내지 않고 나가려면 퇴장해야 합니다.</p>
    </div>
    <?php else: ?>
    <div class="battle-result-actions"><form method="post" action="/adventure"><?php $battleFields('dismiss'); ?><button class="battle-cmd is-attack" autofocus>확인</button></form></div>
    <?php endif; ?>
</div>
</div>
</div>
