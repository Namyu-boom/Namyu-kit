<?php $fieldValues = namyu_character_field_values((int) $character['id']); ?>
<dl class="character-extra-fields">
    <?php foreach (namyu_character_fields() as $field): ?>
    <?php $value = $fieldValues[$field['key']] ?? ''; if ($value === '') continue; ?>
    <dt><?= $escape($field['label']) ?></dt>
    <dd>
        <?php if ($field['type'] === 'image'): ?>
        <img class="board-detail-image" src="<?= $escape($value) ?>" alt="<?= $escape($field['label']) ?>" />
        <?php elseif ($field['type'] === 'stat'): ?>
        <?php
        $statMin = (int) ($field['min'] ?? 0);
        $statMax = max($statMin + 1, (int) ($field['max'] ?? 100));
        $statVal = max((float) $statMin, min((float) $statMax, (float) $value));
        ?>
        <span class="stat-row">
            <meter class="stat-meter" min="<?= $statMin ?>" max="<?= $statMax ?>" value="<?= $escape((string) $statVal) ?>"></meter>
            <span class="stat-value"><?= $escape($value) ?> / <?= $statMax ?></span>
        </span>
        <?php else: ?>
        <?= nl2br($escape($value)) ?>
        <?php endif; ?>
    </dd>
    <?php endforeach; ?>
</dl>
