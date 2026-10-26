<?php
$availableSkills = namyu_adventure_config()['skills'] ?? [];
$selectedSkills = isset($_POST['skills_present']) ? ($_POST['skills'] ?? []) : array_keys(namyu_character_skills((int) ($editing['id'] ?? 0)));
if (!is_array($selectedSkills)) $selectedSkills = [];
?>
<fieldset class="character-stats-fieldset">
    <legend>캐릭터 스킬</legend>
    <p>사용할 스킬을 여러 개 선택하세요. 변경 사항은 다음 전투부터 적용됩니다.</p>
    <input type="hidden" name="skills_present" value="1">
    <?php foreach ($availableSkills as $skillId => $skill): ?>
    <label><input type="checkbox" name="skills[]" value="<?= $escape($skillId) ?>" <?= in_array($skillId, $selectedSkills, true) ? 'checked' : '' ?>> <?= $escape($skill['name']) ?> · 마력 <?= (int) $skill['manaCost'] ?> / 체력 <?= (int) ($skill['healthCost'] ?? 0) ?> · <?= $escape($skill['formula']) ?></label>
    <?php endforeach; ?>
    <?php if (!$availableSkills): ?><p>관리자가 등록한 스킬이 없습니다.</p><?php endif; ?>
</fieldset>
