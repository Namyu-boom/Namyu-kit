<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$config = namyu_site_config();
$fields = namyu_character_fields();
$editKey = (string) ($_GET['edit'] ?? '');
$editing = null;
foreach ($fields as $field) {
    if ($field['key'] === $editKey) {
        $editing = $field;
    }
}
$showForm = isset($_GET['new']) || $editing !== null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'growth') {
            $config['characters']['growthEnabled'] = isset($_POST['growth_enabled']);
        } elseif ($action === 'delete') {
            $key = (string) ($_POST['key'] ?? '');
            $config['characters']['fields'] = array_values(
                array_filter($fields, static fn(array $field): bool => $field['key'] !== $key),
            );
        } elseif ($action === 'save') {
            $label = mb_substr(trim((string) ($_POST['label'] ?? '')), 0, 80);
            $type = (string) ($_POST['type'] ?? 'text');
            if ($label === '' || !in_array($type, ['text', 'textarea', 'number', 'image', 'stat'], true)) {
                $error = '항목 이름과 입력 형식을 확인해 주세요.';
            } else {
                $key = $editing['key'] ?? 'field_' . bin2hex(random_bytes(8));
                $nextField = [
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'required' => isset($_POST['required']),
                ];
                if ($type === 'stat') {
                    $statMin = max(0, min(100000, (int) ($_POST['min'] ?? 0)));
                    $statMax = max(1, min(100000, (int) ($_POST['max'] ?? 100)));
                    if ($statMax <= $statMin) {
                        $statMax = $statMin + 1;
                    }
                    $nextField['min'] = $statMin;
                    $nextField['max'] = $statMax;
                }
                if ($editing && $editing['type'] !== $type) {
                    $error = '저장된 값 보호를 위해 기존 항목의 입력 형식은 바꿀 수 없습니다. 새 항목을 추가해 주세요.';
                } else {
                    if ($editing) {
                        foreach ($fields as &$field) {
                            if ($field['key'] === $key) {
                                $field = $nextField;
                            }
                        }
                        unset($field);
                    } else {
                        $fields[] = $nextField;
                    }
                    $config['characters']['fields'] = $fields;
                }
            }
        } else {
            $error = '지원하지 않는 요청입니다.';
        }
        if ($error === '' && namyu_save_site_config($config)) {
            namyu_redirect('/admin/character-fields?saved=1');
        }
        if ($error === '') {
            $error = '설정을 저장하지 못했습니다.';
        }
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>캐릭터 항목 설정</title>
        <link rel="stylesheet" href="/assets/css/base.css?v=20261014-13" />
        <link rel="stylesheet" href="/assets/css/admin.css?v=20261014-13" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside><nav></nav></aside>
            <main>
                <h1>캐릭터 항목 설정</h1>
                <p>
                    <a href="/admin/characters">캐릭터 관리</a>
                    ·
                    <a href="/admin/character-fields">항목 목록</a>
                </p>
                <?php if ($error !== ''): ?>
                <p class="admin-alert error"><?= $escape($error) ?></p>
                <?php endif; ?>
                <?php if ($showForm): ?>
                <form class="settings-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="save" />
                    <label>
                        항목 이름
                        <input name="label" maxlength="80" required value="<?= $escape($_POST['label'] ?? ($editing['label'] ?? '')) ?>" />
                    </label>
                    <label>
                        입력 형식
                        <select name="type">
                            <?php foreach (['text' => '한 줄 글', 'textarea' => '여러 줄 글', 'number' => '숫자', 'stat' => '스탯 (막대)', 'image' => '이미지 첨부'] as $type => $label): ?>
                            <option value="<?= $type ?>" <?= ($editing['type'] ?? 'text') === $type ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="field-grid">
                        <label>
                            스탯 최소값 <small>(스탯 형식일 때)</small>
                            <input type="number" name="min" min="0" max="100000" value="<?= (int) ($editing['min'] ?? 0) ?>" />
                        </label>
                        <label>
                            스탯 최대값 <small>(막대 기준)</small>
                            <input type="number" name="max" min="1" max="100000" value="<?= (int) ($editing['max'] ?? 100) ?>" />
                        </label>
                    </div>
                    <label>
                        <input type="checkbox" name="required" <?= $editing['required'] ?? false ? 'checked' : '' ?> />
                        필수 입력
                    </label>
                    <button type="submit">저장</button>
                </form>
                <?php else: ?>
                <form class="settings-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="growth" />
                    <label>
                        <input type="checkbox" name="growth_enabled" <?= namyu_growth_enabled() ? 'checked' : '' ?> />
                        성장 단계 사용
                    </label>
                    <button type="submit">사용 설정 저장</button>
                </form>
                <p>이름과 프로필은 기본 항목입니다. 추가 항목은 신청서와 캐릭터 프로필에 자동으로 표시됩니다.</p>
                <p><a href="/admin/character-fields?new=1">항목 추가</a></p>
                <?php foreach ($fields as $field): ?>
                <article class="admin-card">
                    <a href="/admin/character-fields?edit=<?= $escape($field['key']) ?>"><?= $escape($field['label']) ?></a>
                    <span><?= $escape($field['type']) ?><?= $field['required'] ? ' · 필수' : '' ?></span>
                    <form method="post" data-confirm="이 항목을 신청서와 프로필에서 제거할까요?">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="delete" />
                        <input type="hidden" name="key" value="<?= $escape($field['key']) ?>" />
                        <button type="submit">삭제</button>
                    </form>
                </article>
                <?php endforeach; ?>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
