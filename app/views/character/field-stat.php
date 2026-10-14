<?php
// Stat field renderer. Expects $field (with optional min/max) and $value in scope.
declare(strict_types=1);
$escape = $escape ?? static fn(mixed $v): string => namyu_escape($v);
$statMin = (int) ($field['min'] ?? 0);
$statMax = max($statMin + 1, (int) ($field['max'] ?? 100));
$statVal = max((float) $statMin, min((float) $statMax, (float) $value));
?>
<span class="stat-row">
    <meter class="stat-meter" min="<?= $statMin ?>" max="<?= $statMax ?>" value="<?= $escape((string) $statVal) ?>"></meter>
    <span class="stat-value"><?= $escape($value) ?> / <?= $statMax ?></span>
</span>
