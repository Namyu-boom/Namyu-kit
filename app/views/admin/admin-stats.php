<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $v): string => namyu_escape($v);
$error = '';
$config = namyu_site_config();
$stats = namyu_character_stats();
$editKey = (string) ($_POST['edit_key'] ?? ($_GET['edit'] ?? ''));
$editing = null;
foreach ($stats as $stat) {
    if (($stat['key'] ?? '') === $editKey) {
        $editing = $stat;
    }
}
$showForm = isset($_GET['new']) || $editing !== null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            $key = (string) ($_POST['key'] ?? '');
            $config['characters']['stats'] = array_values(
                array_filter($stats, static fn(array $stat): bool => ($stat['key'] ?? '') !== $key),
            );
        } elseif ($action === 'save') {
            $label = mb_substr(trim((string) ($_POST['label'] ?? '')), 0, 80);
            $min = max(0, min(100000, (int) ($_POST['min'] ?? 0)));
            $max = max(1, min(100000, (int) ($_POST['max'] ?? 100)));
            if ($max <= $min) {
                $max = $min + 1;
            }
            if ($label === '') {
                $error = '스탯 이름을 입력해 주세요.';
            } else {
                $key = $editing['key'] ?? 'stat_' . bin2hex(random_bytes(8));
                $nextStat = ['key' => $key, 'label' => $label, 'min' => $min, 'max' => $max, 'default'=>max($min,min($max,(int)($_POST['default']??$editing['default']??$min)))];
                if ($editing) {
                    foreach ($stats as &$stat) {
                        if (($stat['key'] ?? '') === $key) {
                            $stat = $nextStat;
                        }
                    }
                    unset($stat);
                } else {
                    $stats[] = $nextStat;
                }
                $config['characters']['stats'] = $stats;
            }
        } elseif ($action === 'settings') {
            $config['characters']['statTotal'] = max(0, min(10000000, (int) ($_POST['statTotal'] ?? 0)));
        } elseif ($action === 'derived-save') {
            $derived = namyu_character_derived_stats();
            $dLabel = mb_substr(trim((string) ($_POST['d_label'] ?? '')), 0, 80);
            if ($dLabel === '') {
                $error = '파생 스탯 이름을 입력해 주세요.';
            } else {
                $dKey = (string) ($_POST['d_edit_key'] ?? '') ?: 'derived_' . bin2hex(random_bytes(8));
                $next = [
                    'key' => $dKey,
                    'label' => $dLabel,
                    'source' => (string) ($_POST['d_source'] ?? ''),
                    'mult' => max(0, (float) ($_POST['d_mult'] ?? 1)),
                    'base' => max(0, (int) ($_POST['d_base'] ?? 0)),
                ];
                $found = false;
                foreach ($derived as &$d) {
                    if (($d['key'] ?? '') === $dKey) {
                        $d = $next;
                        $found = true;
                    }
                }
                unset($d);
                if (!$found) {
                    $derived[] = $next;
                }
                $config['characters']['derivedStats'] = $derived;
            }
        } elseif ($action === 'derived-delete') {
            $dKey = (string) ($_POST['key'] ?? '');
            $config['characters']['derivedStats'] = array_values(
                array_filter(namyu_character_derived_stats(), static fn(array $d): bool => ($d['key'] ?? '') !== $dKey),
            );
        } else {
            $error = '지원하지 않는 요청입니다.';
        }
        if ($error === '' && namyu_save_site_config($config)) {
            namyu_redirect('/admin/stats?saved=1');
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
        <title>스탯 관리</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav></nav>
            </aside>
            <main>
                <h1>스탯 관리</h1>
                <p>
                    <a href="/admin/characters">캐릭터 관리</a>
                    ·
                    <a href="/admin/character-fields">캐릭터 항목</a>
                    ·
                    <a href="/admin/stats">스탯</a>
                </p>
                <p>스탯은 캐릭터 항목과 별개로, 신청서·프로필에 막대 형태로 표시됩니다.</p>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <p class="admin-alert success">저장했습니다.</p>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <p class="admin-alert error"><?= $escape($error) ?></p>
                <?php endif; ?>
                <?php if($showForm): ?>
                <form class="settings-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="save" />
                    <input type="hidden" name="edit_key" value="<?= $escape($editing['key'] ?? '') ?>" />
                    <label>
                        스탯 이름
                        <input name="label" maxlength="80" required value="<?= $escape($_POST['label'] ?? ($editing['label'] ?? '')) ?>" />
                    </label>
                    <div class="field-grid">
                        <label>
                            최소값
                            <input type="number" name="min" min="0" max="100000" value="<?= (int) ($editing['min'] ?? 0) ?>" />
                        </label>
                        <label>
                            최대값
                            <input type="number" name="max" min="1" max="100000" value="<?= (int) ($editing['max'] ?? 100) ?>" />
                        </label>
                    </div>
                    <label>새 캐릭터 기본값<input type="number" name="default" min="0" max="100000" value="<?= (int)($editing['default']??$editing['min']??0) ?>"></label>
                    <button type="submit">저장</button>
                </form>
                <?php else: ?>
                <p><a href="/admin/stats?new=1">스탯 추가</a></p>
                <?php foreach ($stats as $stat): ?>
                <article class="admin-card">
                    <a href="/admin/stats?edit=<?= $escape($stat['key']) ?>"><?= $escape($stat['label']) ?></a>
                    <span><?= (int) ($stat['min'] ?? 0) ?> ~ <?= (int) ($stat['max'] ?? 100) ?></span>
                    <form method="post" data-confirm="이 스탯을 삭제할까요?">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="delete" />
                        <input type="hidden" name="key" value="<?= $escape($stat['key']) ?>" />
                        <button type="submit">삭제</button>
                    </form>
                </article>
                <?php endforeach; ?>
                <?php if($stats===[]): ?>
                <p class="empty">아직 등록된 스탯이 없습니다.</p>
                <?php endif; ?>

                <section class="settings-form stat-admin-section">
                    <h2>총 가능 스탯</h2>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="settings" />
                        <label>
                            총 배분 가능 포인트 <small>(0 = 제한 없음)</small>
                            <input type="number" name="statTotal" min="0" max="10000000" value="<?= (int) namyu_character_stat_total() ?>" />
                        </label>
                        <button type="submit">저장</button>
                    </form>
                </section>

                <section class="settings-form stat-admin-section">
                    <h2>파생 스탯 (체력 / 마력 등)</h2>
                    <p>값 = <strong>기본값 + 기준 스탯 × 배수</strong></p>
                    <?php foreach(namyu_character_derived_stats() as $d): ?>
                    <article class="admin-card">
                        <form method="post" class="derived-form">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="derived-save" />
                            <input type="hidden" name="d_edit_key" value="<?= $escape($d['key'] ?? '') ?>" />
                            <label>이름<input name="d_label" maxlength="80" required value="<?= $escape($d['label'] ?? '') ?>" /></label>
                            <label>기준 스탯
                                <select name="d_source">
                                    <option value="">없음</option>
                                    <?php foreach($stats as $s): ?>
                                    <option value="<?= $escape($s['key']) ?>" <?= ($d['source'] ?? '') === $s['key'] ? 'selected' : '' ?>><?= $escape($s['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <div class="field-grid">
                                <label>배수<input type="number" name="d_mult" step="0.1" min="0" value="<?= $escape((string) ($d['mult'] ?? 1)) ?>" /></label>
                                <label>기본값<input type="number" name="d_base" min="0" value="<?= (int) ($d['base'] ?? 0) ?>" /></label>
                            </div>
                            <button type="submit">저장</button>
                        </form>
                        <form method="post" data-confirm="이 파생 스탯을 삭제할까요?">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="derived-delete" />
                            <input type="hidden" name="key" value="<?= $escape($d['key'] ?? '') ?>" />
                            <button type="submit">삭제</button>
                        </form>
                    </article>
                    <?php endforeach; ?>
                    <form method="post" class="derived-add">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="derived-save" />
                        <label>새 파생 스탯 이름<input name="d_label" maxlength="80" placeholder="예: 체력" /></label>
                        <label>기준 스탯
                            <select name="d_source">
                                <option value="">없음</option>
                                <?php foreach($stats as $s): ?>
                                <option value="<?= $escape($s['key']) ?>"><?= $escape($s['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="field-grid">
                            <label>배수<input type="number" name="d_mult" step="0.1" min="0" value="1" /></label>
                            <label>기본값<input type="number" name="d_base" min="0" value="0" /></label>
                        </div>
                        <button type="submit">파생 스탯 추가</button>
                    </form>
                </section>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
