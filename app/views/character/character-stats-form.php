<?php
// Character stat inputs (separate from extra fields). Expects $escape, optional $editing.
$statList = namyu_character_stats();
if ($statList !== []):
    $statValues = $_POST['stats'] ?? (isset($editing['id']) ? namyu_character_field_values((int) $editing['id']) : []);
?>
<fieldset class="character-stats-fieldset">
    <legend>스탯</legend>
    <?php $statTotalLimit = namyu_character_stat_total(); if ($statTotalLimit > 0): ?>
    <p class="stat-budget">총 배분 가능 포인트: <strong><?= $statTotalLimit ?></strong> <small>(초과하면 저장되지 않습니다)</small></p>
    <?php endif; ?>
    <?php foreach ($statList as $stat):
        $statMin = (int) ($stat['min'] ?? 0);
        $statMax = max($statMin + 1, (int) ($stat['max'] ?? 100));
        $statValue = $statValues[$stat['key']] ?? $stat['default'] ?? $statMin;
    ?>
    <label class="full">
        <?= $escape($stat['label']) ?> <small>(<?= $statMin ?>~<?= $statMax ?>)</small>
        <input
            type="number"
            name="stats[<?= $escape($stat['key']) ?>]"
            min="<?= $statMin ?>"
            max="<?= $statMax ?>"
            value="<?= $escape((string) $statValue) ?>"
        />
    </label>
    <?php endforeach; ?>
</fieldset>
<?php endif; ?>
