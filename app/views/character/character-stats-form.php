<?php
// Character stat inputs (separate from extra fields). Expects $escape, optional $editing.
$statList = namyu_character_stats();
if ($statList !== []):
    $statValues = $_POST['stats'] ?? (isset($editing['id']) ? namyu_character_field_values((int) $editing['id']) : []);
?>
<fieldset class="character-stats-fieldset">
    <legend>스탯</legend>
    <?php foreach ($statList as $stat):
        $statMin = (int) ($stat['min'] ?? 0);
        $statMax = max($statMin + 1, (int) ($stat['max'] ?? 100));
        $statValue = $statValues[$stat['key']] ?? $statMin;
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
