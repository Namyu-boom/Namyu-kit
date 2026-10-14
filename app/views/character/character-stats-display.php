<?php
// Character stats display (separate from extra fields). Expects $escape, $character.
$statList = namyu_character_stats();
if ($statList !== []):
    $statValues = namyu_character_field_values((int) $character['id']);
?>
<dl class="character-stats">
    <?php foreach ($statList as $field):
        $value = $statValues[$field['key']] ?? ($field['min'] ?? 0);
    ?>
    <dt><?= $escape($field['label']) ?></dt>
    <dd><?php require __DIR__ . '/field-stat.php'; ?></dd>
    <?php endforeach; ?>
</dl>
<?php endif; ?>
