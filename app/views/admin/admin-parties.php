<?php
declare(strict_types=1);
$partyConfig = namyu_party_config($config);
$dailyRules = namyu_daily_rules($config);
$parties = namyu_parties();
$freeCharacters = namyu_db()->query('SELECT c.id,c.name,u.display_name AS ownerName FROM characters c JOIN users u ON u.id=c.owner_id WHERE c.status="approved" AND NOT EXISTS(SELECT 1 FROM adventure_party_members m WHERE m.character_id=c.id) ORDER BY c.name,c.id')->fetchAll();
$phaseLabels = ['idle' => '대기', 'ready' => '출정 준비', 'exploring' => '탐색 중', 'battle' => '전투 중'];
$partyFields = static function (string $action, int $party = 0) use ($escape): void { ?>
    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
    <input type="hidden" name="kind" value="parties">
    <input type="hidden" name="action" value="<?= $escape($action) ?>">
    <input type="hidden" name="party_id" value="<?= $party ?>">
<?php };
?>
<section class="adventure-admin-panel adventure-edit-panel"><div class="adventure-section-heading"><div><h2>파티 규칙</h2><p>라운드마다 참가자 전원이 행동을 고르고, 모두 고르거나 제한 시간이 지나면 한꺼번에 정산합니다. 고르지 않은 참가자는 자동으로 방어합니다.</p></div></div>
<form method="post" class="adventure-edit-form"><input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="kind" value="party"><input type="hidden" name="action" value="save">
<label>라운드 제한 시간 (초, 10~120)<input type="number" name="roundSeconds" min="10" max="120" value="<?= $partyConfig['roundSeconds'] ?>" required></label>
<label>출정당 턴 수 (1~20) · 탐색·조사 1회가 1턴이며, 모두 쓰면 자동으로 귀환합니다.<input type="number" name="turns" min="1" max="20" value="<?= $partyConfig['turns'] ?>" required></label>
<label>제안 투표 시간 (초, 10~120) · 탐색·조사·귀환 제안이 이 시간 안에 과반 찬성을 얻지 못하면 취소됩니다.<input type="number" name="proposalSeconds" min="10" max="120" value="<?= $partyConfig['proposalSeconds'] ?>" required></label>
<label>인원당 몬스터 체력 배율 (0~2) · 체력 × (1 + 배율 × (인원 − 1))<input type="number" name="hpScale" min="0" max="2" step="0.05" value="<?= $partyConfig['hpScale'] ?>" required></label>
<label>회원 파티 최대 인원 (2~8)<input type="number" name="maxMembers" min="2" max="8" value="<?= $partyConfig['maxMembers'] ?>" required></label>
<label>파티 기능<select name="enabled"><option value="1" <?= $partyConfig['enabled'] ? 'selected' : '' ?>>사용</option><option value="0" <?= !$partyConfig['enabled'] ? 'selected' : '' ?>>사용 안 함 (파티 화면·출정 닫힘)</option></select></label>
<label>회원이 직접 파티 만들기<select name="allowMemberParties"><option value="0" <?= !$partyConfig['allowMemberParties'] ? 'selected' : '' ?>>끄기 (관리자만 편성)</option><option value="1" <?= $partyConfig['allowMemberParties'] ? 'selected' : '' ?>>켜기</option></select></label>
<h3>기력 · 하루 회복</h3><p>기력은 탐색 가능 횟수입니다. 혼자 탐색 1회, 파티 출정 입장 1회마다 기력 1을 씁니다. 체력·마력·기력은 캐릭터별로 매일 한국 시간 0시 기준으로 아래 수치만큼 회복합니다(최대치 초과 없음).</p>
<label>기력 최대치 (1~100)<input type="number" name="staminaMax" min="1" max="100" value="<?= $dailyRules['staminaMax'] ?>" required></label>
<label>하루 기력 회복량 (0~100)<input type="number" name="staminaDaily" min="0" max="100" value="<?= $dailyRules['stamina'] ?>" required></label>
<label>하루 체력 회복량 (0~10000)<input type="number" name="hpDaily" min="0" max="10000" value="<?= $dailyRules['hp'] ?>" required></label>
<label>하루 마력 회복량 (0~10000)<input type="number" name="mpDaily" min="0" max="10000" value="<?= $dailyRules['mp'] ?>" required></label>
<?php if (($config['recover']['hp'] ?? true) || ($config['recover']['mp'] ?? true)): ?><p class="adventure-notice">전투 규칙 탭의 "새 전투 시작 시 회복"이 켜져 있어 전투마다 체력·마력이 가득 찹니다. 하루 회복과 함정 피해를 의미 있게 쓰려면 "이전 수치 유지"로 바꿔 주세요. <a href="/admin/adventure?tab=stats">전투 규칙</a></p><?php endif; ?>
<button>파티 규칙 저장</button></form>
<p>보상은 출정에 참가한 멤버에게만 각자 지급합니다. 전투 중 쓰러진 참가자도 파티가 이기면 보상을 받고, 도주하거나 출정에서 제외된 참가자는 받지 않습니다. 자리를 비운 참가자는 파티 편성 목록에서 "출정에서 제외"로 정리해 주세요. 출정 중 탐색·조사·귀환은 참가자 누구나 제안하고 과반이 찬성하면 실행됩니다. 출정 준비와 출발은 파티장이 합니다.</p></section>
<section class="adventure-admin-panel"><div class="adventure-section-heading"><div><h2>파티 편성</h2><p>총 <?= count($parties) ?>개 · 캐릭터는 한 파티에만 소속되며, 한 파티에 같은 회원의 캐릭터는 하나만 들어갈 수 있습니다.</p></div><a class="adventure-link-button" href="/party">플레이 화면 ↗</a></div>
<form method="post" class="adventure-filter"><?php $partyFields('party_create'); ?><input name="name" maxlength="60" required placeholder="새 파티 이름" aria-label="새 파티 이름"><input type="number" name="max_members" min="2" max="8" value="<?= $partyConfig['maxMembers'] ?>" aria-label="최대 인원"><button>+ 파티 만들기</button></form>
<?php foreach ($parties as $party): $leader = namyu_party_leader(['leader_character_id' => $party['leaderCharacterId']], $party['members']); ?>
<article class="adventure-admin-panel party-admin-card">
<div class="adventure-section-heading"><div><h3><?= $escape($party['name']) ?> <span class="adventure-badge"><?= $party['kind'] === 'member' ? '회원 파티' : '관리자 편성' ?></span> <span class="adventure-badge<?= $party['phase'] !== 'idle' ? ' is-warning' : '' ?>"><?= $escape($phaseLabels[$party['phase']] ?? $party['phase']) ?></span></h3><p><?= count($party['members']) ?> / <?= $party['maxMembers'] ?>명</p></div>
<div class="adventure-row-actions"><?php if ($party['phase'] !== 'idle'): ?><form method="post" data-confirm="진행 중인 출정을 강제로 종료할까요? 전투 보상은 지급되지 않습니다."><?php $partyFields('party_reset', $party['id']); ?><button>출정 강제 종료</button></form><?php endif; ?><form method="post" data-confirm="파티를 삭제할까요? 진행 기록도 함께 삭제됩니다."><?php $partyFields('party_delete', $party['id']); ?><button class="adventure-delete">삭제</button></form></div></div>
<form method="post" class="adventure-filter"><?php $partyFields('party_update', $party['id']); ?><input name="name" maxlength="60" required value="<?= $escape($party['name']) ?>" aria-label="파티 이름"><input type="number" name="max_members" min="2" max="8" value="<?= $party['maxMembers'] ?>" aria-label="최대 인원"><button>이름·인원 저장</button></form>
<div class="adventure-table-wrap"><table><thead><tr><th>캐릭터</th><th>회원</th><th>접속 상태</th><th>관리</th></tr></thead><tbody>
<?php foreach ($party['members'] as $member): ?>
<tr><td><strong><?= $escape($member['name']) ?></strong><?php if ($member['characterId'] === $leader): ?> <span class="adventure-badge">파티장</span><?php endif; ?></td><td><?= $escape($member['userName']) ?></td><td><?php $away = $member['lastSeen'] > 0 ? time() - $member['lastSeen'] : null; ?><?php if ($away !== null && $away < 60): ?><span class="adventure-badge">접속 중</span><?php elseif ($away !== null): ?><span class="adventure-badge<?= in_array($member['characterId'], $party['running'], true) ? ' is-warning' : '' ?>">자리 비움 <?= $escape($away < 3600 ? intdiv($away, 60) . '분' : date('m-d H:i', $member['lastSeen'])) ?></span><?php else: ?>-<?php endif; ?><?php if (in_array($member['characterId'], $party['running'], true)): ?> <span class="adventure-badge">출정 참가</span><?php endif; ?></td>
<td><div class="adventure-row-actions"><?php if (in_array($member['characterId'], $party['running'], true)): ?><form method="post" data-confirm="이 캐릭터를 진행 중인 출정에서 제외할까요? 이번 출정 보상은 받지 않습니다."><?php $partyFields('party_run_remove', $party['id']); ?><input type="hidden" name="character_id_member" value="<?= $member['characterId'] ?>"><button>출정에서 제외</button></form><?php endif; ?><?php if ($member['characterId'] !== $leader): ?><form method="post"><?php $partyFields('party_leader', $party['id']); ?><input type="hidden" name="character_id_member" value="<?= $member['characterId'] ?>"><button>파티장 지정</button></form><?php endif; ?><form method="post" data-confirm="이 캐릭터를 파티에서 제외할까요?"><?php $partyFields('party_member_remove', $party['id']); ?><input type="hidden" name="character_id_member" value="<?= $member['characterId'] ?>"><button class="adventure-delete">제외</button></form></div></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php if ($party['members'] === []): ?><div class="adventure-empty">멤버가 없습니다. 아래에서 캐릭터를 추가하세요.</div><?php endif; ?>
<?php if (count($party['members']) < $party['maxMembers']): ?>
<form method="post" class="adventure-filter"><?php $partyFields('party_member_add', $party['id']); ?><select name="character_id_member" aria-label="추가할 캐릭터" required><option value="">추가할 캐릭터 선택</option><?php foreach ($freeCharacters as $character): ?><option value="<?= (int) $character['id'] ?>"><?= $escape($character['name']) ?> · <?= $escape($character['ownerName']) ?></option><?php endforeach; ?></select><button>멤버 추가</button></form>
<?php endif; ?>
</article>
<?php endforeach; ?>
<?php if ($parties === []): ?><div class="adventure-empty">편성된 파티가 없습니다. 파티를 만든 뒤 캐릭터를 추가하세요.</div><?php endif; ?>
</section>
