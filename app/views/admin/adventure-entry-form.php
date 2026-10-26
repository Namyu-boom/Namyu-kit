<section id="edit-<?= $escape($kind) ?>"><form method="post" enctype="multipart/form-data" data-adventure-entry="<?= $escape(json_encode($editingEntry,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)) ?>">
<?php $formFields('save',$editingEntry!==[]?$editingId:''); ?><input type="hidden" name="kind" value="<?= $escape($kind) ?>">
<label>이름<input name="name" maxlength="100" required></label>
<?php if ($kind === 'outcomes'): ?>
<label>지역<select name="region" required><?php foreach($regions as $region): ?><option value="<?= (int)$region['id'] ?>" <?= (int)($_GET['region']??0)===(int)$region['id']?'selected':'' ?>><?= $escape($region['name']) ?></option><?php endforeach; ?></select></label>
<label>탐색 결과 문구<textarea name="text" rows="5" maxlength="2000" required></textarea></label><label>추첨 가중치<input type="number" name="weight" value="1" min="1" max="10000" required></label><p>모두 1이면 같은 확률입니다. 가중치가 2인 결과는 1인 결과보다 두 배 자주 선택됩니다.</p>
<label>획득 아이템<select name="rewardItem"><option value="0">없음</option><?php foreach($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label><label>획득 수량<input type="number" name="rewardQuantity" min="1" max="999" value="1"></label><label>획득 재화<input type="number" name="reward" min="0" max="1000000" value="0"></label>
<label>조우 몬스터 · 무리<select name="monster"><option value="">없음 · 결과 문구와 보상만 출력</option><optgroup label="몬스터"><?php foreach($config['monsters']??[] as $id=>$monster): ?><option value="<?= $escape($id) ?>"><?= $escape($monster['name']) ?></option><?php endforeach; ?></optgroup><?php if(!empty($config['groups'])): ?><optgroup label="몬스터 무리"><?php foreach($config['groups'] as $id=>$group): ?><option value="group:<?= $escape($id) ?>"><?= $escape($group['name']) ?></option><?php endforeach; ?></optgroup><?php endif; ?></select></label><p>전투를 연결하려면 먼저 몬스터의 출현 지역에 이 지역을 지정해 주세요.</p>
<?php elseif ($kind === 'skills'): ?>
<label>기준 스탯<select name="stat" required><?php foreach(namyu_character_stats() as $stat): ?><option value="<?= $escape($stat['key']) ?>"><?= $escape($stat['label']) ?></option><?php endforeach; ?></select></label>
<label>효과<select name="effect"><option value="damage">상대에게 피해</option><option value="heal">내 체력 회복</option></select></label>
<label>체력 소모<input type="number" name="healthCost" min="0" max="10000" value="0" required></label>
<label>마력 소모<input type="number" name="manaCost" min="0" max="10000" value="5" required></label>
<label>계산식<input name="formula" value="{선택스탯}+1d5" maxlength="150" required></label>
<p>스탯은 {선택스탯}, {체력}, {스탯 키}로 참조합니다. 주사위는 1d5처럼 씁니다. 괄호 → 곱셈(*) → 덧셈·뺄셈 순서로 계산합니다.</p><p>예: {선택스탯}*2+1d5 / ({선택스탯}+1d5)*2</p>
<?php elseif ($kind === 'recipes'): ?>
<?php foreach (['material' => '재료', 'result' => '결과 아이템'] as $field => $fieldLabel): ?><label><?= $escape($fieldLabel) ?><select name="<?= $escape($field) ?>" required><?php foreach ($items as $item): ?><option value="<?= (int) $item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
<label>재료 수량<input type="number" name="quantity" min="1" max="999" value="1" required></label><label>결과 수량<input type="number" name="output" min="1" max="99" value="1" required></label>
<label>성공률 (%)<input type="number" name="successRate" min="0" max="100" value="100" required></label><label>실패 시 재료 소모<select name="consumeOnFailure"><option value="1">소모</option><option value="0">보존</option></select></label>
<?php elseif ($kind === 'skillItems'): $skillEffects = namyu_skill_effects(); ?>
<label>기반 아이템 (캐릭터가 이 아이템을 가지고 있어야 장착 가능)<select name="item" required><?php foreach($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label>
<label>효과<select name="effect" required><?php foreach(['공격','방어','민첩','조사'] as $family): ?><optgroup label="<?= $escape($family) ?>"><?php foreach($skillEffects as $key=>$effect): if($effect['family']!==$family) continue; ?><option value="<?= $escape($key) ?>"><?= $escape(($effect['kind']==='active'?'[액티브] ':'[패시브] ').str_replace('{v}','n',$effect['label'])) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label>
<label>수치 n (효과 문구의 n)<input type="number" name="value" min="0" max="10000" step="0.1" value="0"></label>
<label>강화 1단계당 수치 증가<input type="number" name="valuePerLevel" min="0" max="10000" step="0.1" value="0"></label>
<label>적 대상 (적에게 거는 효과만)<select name="target"><option value="single">적 하나 (전투에서 선택)</option><option value="all">적 전체</option></select></label>
<label>액티브 사용 비용 방식<select name="costType"><option value="mp">마력 소모</option><option value="uses">전투당 사용 횟수</option></select></label>
<label>비용 (마력 또는 전투당 횟수)<input type="number" name="cost" min="0" max="10000" value="5"></label>
<label>강화 1단계당 비용 감소 (마력이면 마력 감소, 횟수면 감소량을 빼서 계산하므로 보통 0)<input type="number" name="costDropPerLevel" min="0" max="10000" value="0"></label>
<h3>강화 비용 (다음 단계 기준 × 단계)</h3>
<label>재화<input type="number" name="enhanceCurrency" min="0" max="1000000" value="100"></label>
<label>재료 아이템<select name="enhanceMaterial"><option value="0">없음</option><?php foreach($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label>
<label>재료 수량<input type="number" name="enhanceMaterialQuantity" min="0" max="999" value="1"></label>
<label>성공 확률 (%)<input type="number" name="enhanceRate" min="0" max="100" value="80"></label>
<label>단계마다 성공 확률 감소 (%p)<input type="number" name="enhanceRateDrop" min="0" max="100" value="10"></label>
<p>예: 재화 100, 재료 1개, 성공 80%, 감소 10이면 +1 강화는 재화 100·재료 1개·80%, +3 강화는 재화 300·재료 3개·60%입니다. 실패해도 비용은 소모됩니다.</p>
<?php elseif ($kind === 'groups'): ?>
<label>출현 지역 (여러 지역 선택 가능)<select name="regions[]" multiple size="5"><?php foreach($regions as $region): ?><option value="<?= (int)$region['id'] ?>"><?= $escape($region['name']) ?><?= $region['status']==='published'?'':' (비공개)' ?></option><?php endforeach; ?></select></label>
<p>지역의 전투 확률로 조우하거나, 탐색 결과의 "조우 몬스터 · 무리"로 연결합니다. 혼자 전투에서 무리 전체와 싸우며, 파티 출정은 아직 무리의 첫 몬스터와만 싸웁니다.</p>
<fieldset><legend>구성 (최대 5줄, 합계 10마리)</legend><?php for($line=0;$line<5;$line++): $member=$editingEntry['members'][$line]??['monster'=>'','count'=>1]; ?><div class="adventure-filter"><select name="members[<?= $line ?>][monster]" aria-label="<?= $line+1 ?>번째 몬스터"><option value="">— 비움 —</option><?php foreach($config['monsters']??[] as $id=>$monster): ?><option value="<?= $escape($id) ?>" <?= (string)$member['monster']===(string)$id?'selected':'' ?>><?= $escape($monster['name']) ?></option><?php endforeach; ?></select><input type="number" name="members[<?= $line ?>][count]" min="1" max="5" value="<?= (int)$member['count'] ?>" aria-label="<?= $line+1 ?>번째 마리 수"></div><?php endfor; ?></fieldset>
<?php elseif ($kind === 'monsters'): ?>
<input type="hidden" name="image" value="<?= $escape($editingEntry['image']??'') ?>"><label>몬스터 이미지<input type="file" name="monster_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
<p>큰 이미지는 비율을 유지하여 가로·세로 최대 1,024px로 자동 축소합니다. 축소된 GIF는 첫 프레임만 저장됩니다.</p>
<?php if(!empty($editingEntry['image'])): ?><img class="adventure-monster-preview" src="<?= $escape($editingEntry['image']) ?>" alt="현재 몬스터 이미지"><label><input type="checkbox" name="remove_image">이미지 삭제</label><?php endif; ?>
<label>출현 지역 (여러 지역 선택 가능)<select name="regions[]" multiple size="5"><?php foreach($regions as $region): ?><option value="<?= (int)$region['id'] ?>" <?= (int)($_GET['region']??0)===(int)$region['id']?'selected':'' ?>><?= $escape($region['name']) ?><?= $region['status']==='published'?'':' (비공개)' ?></option><?php endforeach; ?></select></label><p>전투는 탐색 중에만 시작됩니다. 연결한 지역에서 전투 확률이나 탐색 결과로 조우하며, 연결하지 않은 몬스터는 몬스터 무리의 구성원으로만 나옵니다.</p>
<label>체력<input type="number" name="hp" min="1" max="1000" value="30" required></label><label>공격력<input type="number" name="attack" min="1" max="100" value="8" required></label><label>승리 보상 (재화)<input type="number" name="reward" min="0" max="100000" value="0" required></label>
<label>방어력<input type="number" name="defense" min="0" max="1000" value="0"></label><label>민첩 (회피·행동 순서)<input type="number" name="agility" min="0" max="1000" value="0"></label><label>승리 보상 아이템<select name="rewardItem"><option value="0">없음</option><?php foreach($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label><label>아이템 수량<input type="number" name="rewardQuantity" min="1" max="999" value="1"></label><label>아이템 획득 확률 (%)<input type="number" name="dropRate" min="0" max="100" value="100"></label>
<?php else: ?>
<label>지역<select name="region" required><?php foreach (namyu_explore_regions() as $region): ?><option value="<?= (int) $region['id'] ?>"><?= $escape($region['name']) ?></option><?php endforeach; ?></select></label><label>성공 시 발견 내용<textarea name="text" maxlength="2000" required></textarea></label>
<h3>파티 출정 조사 규칙</h3><p>아래 설정은 파티 출정에서 참가자 과반이 찬성해 조사할 때 적용됩니다. 보상과 함정 피해는 참가자 전원에게 각각 적용됩니다.</p>
<label>출정당 조사 횟수 (0 = 제한 없음)<input type="number" name="uses" min="0" max="99" value="1" required></label>
<label>성공률 (%)<input type="number" name="successRate" min="0" max="100" value="100" required></label>
<label>성공 보상 재화<input type="number" name="reward" min="0" max="1000000" value="0"></label>
<label>성공 보상 아이템<select name="rewardItem"><option value="0">없음</option><?php foreach($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label><label>아이템 수량<input type="number" name="rewardQuantity" min="1" max="999" value="1"></label>
<label>실패 문구<textarea name="failText" maxlength="2000" placeholder="비워 두면 '아무것도 찾지 못했습니다.'"></textarea></label>
<label>실패 시 함정 피해 (체력, 0 = 없음)<input type="number" name="trapDamage" min="0" max="10000" value="0"></label>
<label>실패 시 출현 몬스터<select name="failMonster"><option value="">없음</option><?php foreach($config['monsters']??[] as $id=>$monster): ?><option value="<?= $escape($id) ?>"><?= $escape($monster['name']) ?></option><?php endforeach; ?></select></label><p>몬스터는 이 지역이 출현 지역으로 연결되어 있어야 합니다.</p>
<?php endif; ?><button><?= $editingEntry!==[]?'수정 저장':'등록' ?></button><?php if($editingEntry!==[]): ?><a href="/admin/adventure">수정 취소</a><?php endif; ?></form>
</section>
