<?php
$fieldValues = $_POST['fields'] ?? (isset($editing['id']) ? namyu_character_field_values((int) $editing['id']) : []);
foreach (namyu_character_fields() as $field):
    $fieldValue = $fieldValues[$field['key']] ?? '';
?>
<label class="full">
    <?= $escape($field['label']) ?><?= $field['required'] ? ' *' : '' ?>
    <?php if ($field['type'] === 'textarea'): ?>
    <textarea name="fields[<?= $escape($field['key']) ?>]" maxlength="10000" <?= $field['required'] ? 'required' : '' ?>><?= $escape($fieldValue) ?></textarea>
    <?php elseif ($field['type'] === 'image'): ?>
    <?php if ($fieldValue !== ''): ?>
    <img src="<?= $escape($fieldValue) ?>" alt="기존 첨부 이미지" width="160" />
    <?php endif; ?>
    <input
        type="file"
        name="field_<?= $escape($field['key']) ?>"
        accept="image/png,image/jpeg,image/webp,image/gif"
        <?= $field['required'] && $fieldValue === '' ? 'required' : '' ?>
    />
    <?php else: ?>
    <input
        type="<?= in_array($field['type'], ['number', 'stat'], true) ? 'number' : 'text' ?>"
        step="any"
        name="fields[<?= $escape($field['key']) ?>]"
        value="<?= $escape($fieldValue) ?>"
        maxlength="10000"
        <?= $field['required'] ? 'required' : '' ?>
    />
    <?php endif; ?>
</label>
<?php endforeach; ?>
