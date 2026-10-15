<section id="edit-<?= $escape($kind) ?>"><form method="post" enctype="multipart/form-data" data-adventure-entry="<?= $escape(json_encode($editingEntry,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)) ?>">
<?php $formFields('save',$editingEntry!==[]?$editingId:''); ?><input type="hidden" name="kind" value="<?= $escape($kind) ?>">
<label>이름<input name="name" maxlength="100" required></label>
<?php if ($kind === 'outcomes'): ?>
<label>지역<select name="region" required><?php foreach($regions as $region): ?><option value="<?= (int)$region['id'] ?>" <?= (int)($_GET['region']??0)===(int)$region['id']?'selected':'' ?>><?= $escape($region['name']) ?></option><?php endforeach; ?></select></label>
<label>탐색 결과 문구<textarea name="text" rows="5" maxlength="2000" required></textarea></label><label>추첨 가중치<input type="number" name="weight" value="1" min="1" max="10000" required></label><p>모두 1이면 같은 확률입니다. 가중치가 2인 결과는 1인 결과보다 두 배 자주 선택됩니다.</p>
<label>획득 아이템<select name="rewardItem"><option value="0">없음</option><?php foreach($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label><label>획득 수량<input type="number" name="rewardQuantity" min="1" max="999" value="1"></label><label>획득 재화<input type="number" name="reward" min="0" max="1000000" value="0"></label>
<label>조우 몬스터<select name="monster"><option value="">없음 · 결과 문구와 보상만 출력</option><?php foreach($config['monsters']??[] as $id=>$monster): ?><option value="<?= $escape($id) ?>"><?= $escape($monster['name']) ?></option><?php endforeach; ?></select></label><p>전투를 연결하려면 먼저 몬스터의 출현 지역에 이 지역을 지정해 주세요.</p>
<?php elseif ($kind === 'skills'): ?>
<label>기준 스탯<select name="stat" required><?php foreach(namyu_character_stats() as $stat): ?><option value="<?= $escape($stat['key']) ?>"><?= $escape($stat['label']) ?></option><?php endforeach; ?></select></label>
<label>효과<select name="effect"><option value="damage">상대에게 피해</option><option value="heal">내 체력 회복</option></select></label>
<label>마력 소모<input type="number" name="manaCost" min="0" max="10000" value="5" required></label>
<label>계산식<input name="formula" value="{선택스탯}+1d5" maxlength="150" required></label>
<p>스탯은 {선택스탯}, {체력}, {스탯 키}로 참조합니다. 주사위는 1d5처럼 씁니다. 괄호 → 곱셈(*) → 덧셈·뺄셈 순서로 계산합니다.</p><p>예: {선택스탯}*2+1d5 / ({선택스탯}+1d5)*2</p>
<?php elseif ($kind === 'recipes'): ?>
<?php foreach (['material' => '재료', 'result' => '결과 아이템'] as $field => $fieldLabel): ?><label><?= $escape($fieldLabel) ?><select name="<?= $escape($field) ?>" required><?php foreach ($items as $item): ?><option value="<?= (int) $item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
<label>재료 수량<input type="number" name="quantity" min="1" max="999" value="1" required></label><label>결과 수량<input type="number" name="output" min="1" max="99" value="1" required></label>
<label>성공률 (%)<input type="number" name="successRate" min="0" max="100" value="100" required></label><label>실패 시 재료 소모<select name="consumeOnFailure"><option value="1">소모</option><option value="0">보존</option></select></label>
<?php elseif ($kind === 'monsters'): ?>
<input type="hidden" name="image" value="<?= $escape($editingEntry['image']??'') ?>"><label>몬스터 이미지<input type="file" name="monster_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
<p>큰 이미지는 비율을 유지하여 가로·세로 최대 1,024px로 자동 축소합니다. 축소된 GIF는 첫 프레임만 저장됩니다.</p>
<?php if(!empty($editingEntry['image'])): ?><img class="adventure-monster-preview" src="<?= $escape($editingEntry['image']) ?>" alt="현재 몬스터 이미지"><label><input type="checkbox" name="remove_image">이미지 삭제</label><?php endif; ?>
<label>출현 지역 (여러 지역 선택 가능)<select name="regions[]" multiple size="5"><?php foreach($regions as $region): ?><option value="<?= (int)$region['id'] ?>" <?= (int)($_GET['region']??0)===(int)$region['id']?'selected':'' ?>><?= $escape($region['name']) ?><?= $region['status']==='published'?'':' (비공개)' ?></option><?php endforeach; ?></select></label><p>지역을 연결하면 해당 맵에서만 전투를 시작할 수 있습니다. 미연결 몬스터는 자유 전투에 표시됩니다.</p>
<label>체력<input type="number" name="hp" min="1" max="1000" value="30" required></label><label>공격력<input type="number" name="attack" min="1" max="100" value="8" required></label><label>승리 보상 (재화)<input type="number" name="reward" min="0" max="100000" value="0" required></label>
<label>방어력<input type="number" name="defense" min="0" max="1000" value="0"></label><label>승리 보상 아이템<select name="rewardItem"><option value="0">없음</option><?php foreach($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= $escape($item['name']) ?></option><?php endforeach; ?></select></label><label>아이템 수량<input type="number" name="rewardQuantity" min="1" max="999" value="1"></label><label>아이템 획득 확률 (%)<input type="number" name="dropRate" min="0" max="100" value="100"></label>
<?php else: ?>
<label>지역<select name="region" required><?php foreach (namyu_explore_regions() as $region): ?><option value="<?= (int) $region['id'] ?>"><?= $escape($region['name']) ?></option><?php endforeach; ?></select></label><label>발견 내용<textarea name="text" maxlength="2000" required></textarea></label>
<?php endif; ?><button><?= $editingEntry!==[]?'수정 저장':'등록' ?></button><?php if($editingEntry!==[]): ?><a href="/admin/adventure">수정 취소</a><?php endif; ?></form>
</section>
