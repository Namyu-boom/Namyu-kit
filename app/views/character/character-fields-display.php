<?php $fieldValues = namyu_character_field_values((int) $character['id']); ?>
<dl class="character-extra-fields">
    <?php foreach (namyu_character_fields() as $field): ?>
    <?php $value = $fieldValues[$field['key']] ?? ''; if ($value === '') continue; ?>
    <dt><?= $escape($field['label']) ?></dt>
    <dd>
        <?php if ($field['type'] === 'image'): ?>
        <img class="board-detail-image" src="<?= $escape($value) ?>" alt="<?= $escape($field['label']) ?>" />
        <?php elseif ($field['type'] === 'stat'): ?>
        <?php require __DIR__ . '/field-stat.php'; ?>
        <?php else: ?>
        <?= nl2br($escape($value)) ?>
        <?php endif; ?>
    </dd>
    <?php endforeach; ?>
</dl>
