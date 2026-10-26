<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$header = is_array($site['header'] ?? null) ? $site['header'] : [];
$defaultElements = [
    'brand' => ['x' => 40, 'y' => 42, 'width' => 360, 'height' => 76],
    'menu' => ['x' => 650, 'y' => 42, 'width' => 760, 'height' => 76],
    'account' => ['x' => 1650, 'y' => 42, 'width' => 180, 'height' => 76],
];
$defaults = [
    'layout' => 'left',
    'height' => 160,
    'background' => '#f0e9f5',
    'text' => '#403747',
    'accent' => '#816d8e',
    'dropdown' => '#fffdfd',
    'border' => '#ded3e4',
    'logoStyle' => 'circle',
    'visibility' => 'all',
    'sticky' => false,
    'shadow' => false,
    'elements' => $defaultElements,
];
$design = array_replace($defaults, is_array($header['design'] ?? null) ? $header['design'] : []);
$design['elements'] = array_replace($defaultElements, is_array($design['elements'] ?? null) ? $design['elements'] : []);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'reset') {
        $next = $site;
        $next['header']['design'] = $defaults;
        if (namyu_save_site_config($next)) {
            namyu_audit('site.update', 'settings', 'site', '공통 헤더 디자인 초기화');
            namyu_redirect('/admin/header?reset=1');
        }
        $error = '공통 헤더 디자인을 초기화하지 못했습니다.';
    } else {
        $brand = mb_substr(trim((string) ($_POST['brand'] ?? '')), 0, 40);
        $layout = in_array($_POST['layout'] ?? '', ['left', 'center', 'split', 'free'], true)
            ? (string) $_POST['layout']
            : 'left';
        $logoStyle = in_array($_POST['logo_style'] ?? '', ['circle', 'rounded', 'square', 'none'], true)
            ? (string) $_POST['logo_style']
            : 'circle';
        $visibility = in_array($_POST['visibility'] ?? '', ['all', 'guest', 'member', 'admin'], true)
            ? (string) $_POST['visibility']
            : 'all';
        $elementsInput = json_decode((string) ($_POST['element_layout'] ?? ''), true);
        $elements = [];
        foreach ($defaultElements as $key => $fallback) {
            $element = is_array($elementsInput[$key] ?? null) ? $elementsInput[$key] : $fallback;
            $elements[$key] = [
                'x' => max(0, min(1880, (int) ($element['x'] ?? $fallback['x']))),
                'y' => max(0, min(200, (int) ($element['y'] ?? $fallback['y']))),
                'width' => max(80, min(1200, (int) ($element['width'] ?? $fallback['width']))),
                'height' => max(40, min(160, (int) ($element['height'] ?? $fallback['height']))),
            ];
        }
        $nextDesign = [
            'layout' => $layout,
            'height' => max(100, min(240, (int) ($_POST['height'] ?? 160))),
            'background' => namyu_color($_POST['background'] ?? '', '#f0e9f5'),
            'text' => namyu_color($_POST['text'] ?? '', '#403747'),
            'accent' => namyu_color($_POST['accent'] ?? '', '#816d8e'),
            'dropdown' => namyu_color($_POST['dropdown'] ?? '', '#fffdfd'),
            'border' => namyu_color($_POST['border'] ?? '', '#ded3e4'),
            'logoStyle' => $logoStyle,
            'visibility' => $visibility,
            'sticky' => isset($_POST['sticky']),
            'shadow' => isset($_POST['shadow']),
            'elements' => $elements,
        ];
        if ($brand === '') {
            $error = '헤더 이름을 입력해 주세요.';
        } else {
            $next = $site;
            $next['header']['brand'] = $brand;
            $next['header']['design'] = $nextDesign;
            if (namyu_save_site_config($next)) {
                namyu_redirect('/admin/header?saved=1');
            }
            $error = '공통 헤더 템플릿을 저장하지 못했습니다.';
        }
        $header['brand'] = $brand;
        $design = $nextDesign;
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>공통 헤더 템플릿 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261026-1" />
        <link rel="stylesheet" href="/assets/css/admin/admin-header-template.css?v=20261012-1" />
        <script src="/assets/js/admin/admin-header-template.js?v=20261012-1" defer></script>
    </head>
    <body class="admin-page header-template-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav>
                    <a href="/admin">◈ 디자인</a>
                    <a class="active" href="/admin/header">▰ 공통 헤더</a>
                    <a href="/admin/menus">☰ 메뉴 관리</a>
                    <a href="/admin/templates">▤ 템플릿 관리</a>
                    <a href="/admin/pages">□ 페이지 편집</a>
                    <a href="/admin/notices">▦ 공지사항</a>
                </nav>
            </aside>
            <main>
                <header class="header-template-heading">
                    <div>
                        <p>공통 요소 템플릿</p>
                        <h1>공통 헤더 디자인</h1>
                        <span>모든 페이지에 공통으로 표시되는 헤더의 외형을 설정합니다.</span>
                    </div>
                    <a href="/admin/menus">메뉴 구성 관리 →</a>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">공통 헤더 템플릿을 저장했습니다.</div>
                <?php endif; ?>
                <?php if(($_GET['reset']??'')==='1'): ?>
                <div class="admin-alert success">공통 헤더 디자인을 기본값으로 되돌렸습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <form class="settings-form header-template-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <section class="header-preview-section">
                        <div class="section-title">
                            <div>
                                <h2>미리보기</h2>
                                <p>설정을 변경하면 바로 반영됩니다.</p>
                            </div>
                            <span>컴퓨터</span>
                        </div>
                        <div class="header-preview-stage">
                            <div class="header-preview" data-header-preview>
                                <a class="preview-brand" href="#">
                                    <b>N</b>
                                    <span data-preview-brand><?= $escape($header['brand'] ?? ($site['name'] ?? 'NAMYU')) ?></span>
                                </a>
                                <nav>
                                    <a href="#">홈</a>
                                    <a href="#">이용 안내</a>
                                    <a href="#" class="has-child">커뮤니티⌄</a>
                                </nav>
                                <a class="preview-login" href="#">관리</a>
                            </div>
                        </div>
                    </section>
                    <section class="header-visibility-setting">
                        <div>
                            <h2>헤더 표시 대상</h2>
                            <p>선택한 권한의 방문자에게만 공통 헤더가 표시됩니다.</p>
                        </div>
                        <label>
                            공개 범위
                            <select name="visibility">
                                <option value="all" <?= $design['visibility'] === 'all' ? ' selected' : '' ?>>모두</option>
                                <option value="guest" <?= $design['visibility'] === 'guest' ? ' selected' : '' ?>>비로그인 방문자만</option>
                                <option value="member" <?= $design['visibility'] === 'member' ? ' selected' : '' ?>>로그인 회원</option>
                                <option value="admin" <?= $design['visibility'] === 'admin' ? ' selected' : '' ?>>관리자만</option>
                            </select>
                        </label>
                    </section>
                    <div class="header-setting-grid">
                        <section>
                            <h2>기본 설정</h2>
                            <label>
                                헤더 이름
                                <input name="brand" maxlength="40" required value="<?= $escape($header['brand'] ?? ($site['name'] ?? 'NAMYU')) ?>" data-brand />
                            </label>
                            <label>
                                배치
                                <select name="layout" data-layout>
                                    <option value="left" <?= $design['layout'] === 'left' ? ' selected' : '' ?>>로고 왼쪽 · 메뉴 오른쪽</option>
                                    <option value="center" <?= $design['layout'] === 'center' ? ' selected' : '' ?>>메뉴 가운데</option>
                                    <option value="split" <?= $design['layout'] === 'split' ? ' selected' : '' ?>>양쪽 균등 배치</option>
                                </select>
                            </label>
                            <label>
                                높이
                                <output data-height-output><?= (int) $design['height'] ?>px</output>
                                <input
                                    type="range"
                                    name="height"
                                    min="56"
                                    max="120"
                                    value="<?= (int) $design['height'] ?>"
                                    data-height
                                />
                            </label>
                            <label>
                                로고 모양
                                <select name="logo_style" data-logo-style>
                                    <option value="circle" <?= $design['logoStyle'] === 'circle' ? ' selected' : '' ?>>원형</option>
                                    <option value="rounded" <?= $design['logoStyle'] === 'rounded' ? ' selected' : '' ?>>둥근 사각형</option>
                                    <option value="square" <?= $design['logoStyle'] === 'square' ? ' selected' : '' ?>>사각형</option>
                                    <option value="none" <?= $design['logoStyle'] === 'none' ? ' selected' : '' ?>>로고 도형 없음</option>
                                </select>
                            </label>
                            <div class="toggle-row">
                                <label>
                                    <input type="checkbox" name="sticky" <?= $design['sticky'] ? ' checked' : '' ?> data-sticky />
                                    <span>
                                        <b>상단 고정</b>
                                        <small>스크롤해도 헤더 유지</small>
                                    </span>
                                </label>
                                <label>
                                    <input type="checkbox" name="shadow" <?= $design['shadow'] ? ' checked' : '' ?> data-shadow />
                                    <span>
                                        <b>그림자</b>
                                        <small>배경과 헤더 구분</small>
                                    </span>
                                </label>
                            </div>
                        </section>
                        <section>
                            <h2>색상</h2>
                            <p>사이트 공통색과 별개로 헤더에만 적용됩니다.</p>
                            <div class="header-color-grid">
                                <?php foreach(['background'=>'배경','text'=>'글자','accent'=>'강조','dropdown'=>'하위 메뉴','border'=>'테두리'] as $key=>$label): ?>
                                <label>
                                    <span><?= $escape($label) ?></span>
                                    <input
                                        type="color"
                                        name="<?= $escape($key) ?>"
                                        value="<?= $escape($design[$key]) ?>"
                                        data-color="<?= $escape($key) ?>"
                                    />
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    </div>
                    <div class="save-bar">
                        <span>메뉴 이름과 계층은 메뉴 관리에서 변경할 수 있습니다.</span>
                        <div class="save-bar-actions">
                            <button type="submit" class="is-reset" form="reset-header-form" data-confirm="헤더 디자인(배치·높이·색상·위치 등)을 기본값으로 되돌릴까요? 헤더 이름과 메뉴는 그대로 유지됩니다.">기본 디자인으로 초기화</button>
                            <button type="submit">헤더 템플릿 저장</button>
                        </div>
                    </div>
                </form>
                <form id="reset-header-form" method="post" hidden>
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="reset" />
                </form>
            </main>
        </div>
    </body>
</html>
