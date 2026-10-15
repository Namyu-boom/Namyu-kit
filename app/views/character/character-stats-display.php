<?php
// Character stats display (separate from extra fields). Expects $escape, $character.
$statList = namyu_character_stats();
$derivedList = namyu_character_derived_stats();
if ($statList !== [] || $derivedList !== []):
    $statValues = namyu_character_field_values((int) $character['id']);
?>
<?php if ($statList !== []): ?>
<dl class="character-stats">
    <?php foreach ($statList as $field):
        $value = $statValues[$field['key']] ?? ($field['default'] ?? ($field['min'] ?? 0));
    ?>
    <dt><?= $escape($field['label']) ?></dt>
    <dd><?php require __DIR__ . '/field-stat.php'; ?></dd>
    <?php endforeach; ?>
</dl>
<?php endif; ?>
<?php if ($derivedList !== []): ?>
<dl class="character-stats character-derived">
    <?php foreach ($derivedList as $derived): ?>
    <dt><?= $escape($derived['label'] ?? '') ?></dt>
    <dd><strong><?= (int) namyu_compute_derived_stat($derived, $statValues) ?></strong></dd>
    <?php endforeach; ?>
</dl>
<?php endif; ?>
<?php endif; ?>
