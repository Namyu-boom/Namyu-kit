<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$pages = namyu_editable_pages();
$requestedPage = (string) ($_GET['page'] ?? ($_POST['page_key'] ?? 'home'));
if (!isset($pages[$requestedPage])) {
    http_response_code(404);
    exit('편집할 페이지가 없습니다.');
}
$pageKey = namyu_page_key((string) ($_GET['page'] ?? ($_POST['page_key'] ?? 'home')));
$pageMeta = $pages[$pageKey];
$templateSource = namyu_template_source($pageKey);
foreach (namyu_menu_templates() as $entry) {
    if (($entry['pageKey'] ?? '') === $pageKey) $templateSource = namyu_template_source((string) ($entry['sourceTemplateKey'] ?? $pageKey));
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        $decoded = json_decode((string) ($_POST['document'] ?? ''), true);
        $validated = namyu_validate_page_document($decoded, $pageKey);
        if ($validated !== null && $pageKey === 'common-header') {
            $validated['canvas']['hideCommon'] = false;
        }
        if ($validated === null) {
            $error = '페이지 데이터 또는 숫자 범위가 올바르지 않습니다. 너비 1~10000px, 높이 1~20000px, 캔버스 높이 480~20000px, 글자 크기 10~160px를 확인해 주세요.';
        } elseif (
            ($revision = namyu_save_draft(
                $pageKey,
                $validated,
                (string) ($_POST['revision'] ?? ''),
                ($_POST['publish'] ?? '') === '1',
            )) === null
        ) {
            $error = '다른 편집 화면에서 변경되었습니다. 입력을 보관한 뒤 새로고침해 주세요.';
        } else {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['ok' => true, 'revision' => $revision], JSON_UNESCAPED_UNICODE);
            exit();
        }
    }
    if ($error !== '') {
        http_response_code(422);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'message' => $error], JSON_UNESCAPED_UNICODE);
        exit();
    }
}
$document = namyu_page_draft($pageKey);
$escape = static fn(mixed $value): string => namyu_escape($value);
$basicPageKeys = ['intro', 'home', 'guide'];
$basicPages = array_intersect_key($pages, array_flip($basicPageKeys));
$globalPages = array_filter($pages, static fn(array $meta): bool => ($meta['kind'] ?? '') === 'global');
$menuPages = array_filter($pages, static fn(array $meta): bool => ($meta['kind'] ?? '') === 'menu-template');
$templatePages = array_filter(
    $pages,
    static fn(array $meta): bool => ($meta['kind'] ?? 'template') === 'template',
);
$customPages = array_filter($pages, static fn(array $meta): bool => ($meta['kind'] ?? '') === 'custom');
$templateFunctions = namyu_template_functions($pageKey);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>페이지 편집 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/editor/page-editor.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/editor/page-editor-extra.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/editor/page-editor-navigation.css?v=20261015-6" />
        <script src="/assets/js/common/space-effects.js?v=20261014-21" defer></script>
    </head>
    <body class="editor-page">
        <div
            class="editor-shell"
            id="page-editor"
            data-page-key="<?= $escape($pageKey) ?>"
            data-template-source="<?= $escape($templateSource) ?>"
            data-revision="<?= $escape(namyu_draft_revision($pageKey)) ?>"
            data-common-enabled="<?= $site['header']['commonEnabled'] ?? true ? '1' : '0' ?>"
            data-document="<?= $escape(
                json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ) ?>"
            data-common-document="<?= $escape(
                json_encode(
                    namyu_page_document('common-header'),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ),
            ) ?>"
            data-pages="<?= $escape(json_encode($pages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
            data-functions="<?= $escape(
                json_encode($templateFunctions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ) ?>"
            data-menu-html="<?= $escape(namyu_public_menu_html($site['header']['menu'] ?? [])) ?>"
            data-csrf="<?= $escape(namyu_csrf_token()) ?>"
        >
            <header class="editor-topbar">
                <a href="/admin">← 관리자</a>
                <div>
                    <strong><?= $escape($pageMeta['label']) ?></strong>
                    <span id="save-state">저장됨</span>
                </div>
                <div class="editor-actions">
                    <?php if ($pageKey !== 'common-header'): ?>
                    <a class="editor-history-link" href="/admin/pages/?page=common-header">공통 요소 편집</a>
                    <?php endif; ?>
                    <a class="editor-history-link" href="/admin/page-revisions?page=<?= $escape(
                        $pageKey,
                    ) ?>">이력</a>
                    <button type="button" data-action="undo">실행 취소</button>
                    <button type="button" data-action="redo">다시 실행</button>
                    <button type="button" data-action="save">저장</button>
                    <button class="primary" type="button" data-action="publish">공개하기</button>
                </div>
            </header>
            <aside class="editor-library">
                <h2>편집할 화면 선택</h2>
                <select class="page-picker" aria-label="편집할 화면 선택">
                    <optgroup label="기본 페이지">
                        <?php foreach ($basicPages as $key => $meta): ?>
                        <option value="<?= $escape($key) ?>" <?= $key === $pageKey
    ? ' selected'
    : '' ?>><?= $escape($meta['label']) ?> · <?= $escape($meta['path']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="공통 요소">
                        <?php foreach ($globalPages as $key => $meta): ?>
                        <option value="<?= $escape($key) ?>" <?= $key === $pageKey
    ? ' selected'
    : '' ?>><?= $escape($meta['label']) ?> · 모든 공개 페이지</option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php if ($templatePages): ?>
                    <optgroup label="기능 템플릿">
                        <?php foreach ($templatePages as $key => $meta): ?>
                        <option value="<?= $escape($key) ?>" <?= $key === $pageKey
    ? ' selected'
    : '' ?>><?= $escape($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                    <?php if ($menuPages): ?>
                    <optgroup label="메뉴별 템플릿">
                        <?php foreach ($menuPages as $key => $meta): ?>
                        <option value="<?= $escape($key) ?>" <?= $key === $pageKey
    ? ' selected'
    : '' ?>><?= $escape($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                    <?php if ($customPages): ?>
                    <optgroup label="직접 만든 페이지">
                        <?php foreach ($customPages as $key => $meta): ?>
                        <option value="<?= $escape($key) ?>" <?= $key === $pageKey
    ? ' selected'
    : '' ?>><?= $escape($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                </select>
                <p class="template-path">
                    공통 화면 요소는 모든 공개 페이지 위에 표시됩니다. 이 편집기에서 선택해 바로 수정하세요.
                </p>
                <a class="template-path" href="/admin/menus">메뉴 관리</a>
                <small class="template-path">현재 화면: <?= $escape($pageMeta['label']) ?> · <?= $escape(
     $pageMeta['path'],
 ) ?></small>
                <h2>블록 추가</h2>
                <p>블록을 누르면 캔버스에 추가됩니다.</p>
                <div class="block-buttons">
                    <?php if (str_starts_with($templateSource, 'board-')): ?>
                    <button data-add="board-region">▤<span>게시글 영역</span></button>
                    <?php endif; ?>
                    <button data-add="code">&lt;/&gt;<span>HTML / CSS / JS</span></button>
                    <button data-add="text">
                        T
                        <span>텍스트</span>
                    </button>
                    <button data-add="card">
                        ▢
                        <span>카드</span>
                    </button>
                    <button data-add="button">
                        ↗
                        <span>버튼</span>
                    </button>
                    <button data-add="image">
                        ▧
                        <span>이미지</span>
                    </button>
                    <button data-add="board">
                        ▦
                        <span>게시판</span>
                    </button>
                    <button data-add="shape">
                        ●
                        <span>도형</span>
                    </button>
                </div>
                <h2>사이트 기능</h2>
                <div class="feature-list">
                    <button data-add="board" data-content="공지사항">▦ 공지사항</button>
                    <button data-add="board" data-content="자유게시판">▦ 자유게시판</button>
                    <button disabled>⌖ 탐색 · 준비 중</button>
                    <button disabled>◌ 낚시터 · 준비 중</button>
                </div>
            </aside>
            <main class="editor-workspace">
                <div class="workspace-toolbar">
                    <label>
                        캔버스 너비
                        <input id="canvas-width" type="number" min="720" max="2560" step="1" />
                        px
                    </label>
                    <label>
                        캔버스 높이
                        <input id="canvas-height" type="number" min="480" max="20000" step="1" />
                        px
                    </label>
                    <label>
                        배치
                        <select id="layout-mode">
                            <option value="free">자유 배치</option>
                            <option value="grid">그리드</option>
                        </select>
                    </label>
                    <label>
                        <input id="canvas-overflow" type="checkbox" />
                        영역 밖 표시
                    </label>
                    <label>
                        <input id="canvas-hide-common" type="checkbox" />
                        이 페이지에서 공통 요소 숨김
                    </label>
                    <span id="canvas-size-label">캔버스 기준</span>
                </div>
                <div class="canvas-frame">
                    <div id="editor-canvas" class="editor-canvas" aria-label="페이지 편집 캔버스"></div>
                </div>
            </main>
            <aside class="editor-properties">
                <div class="empty-properties" id="empty-properties">
                    <h2>속성</h2>
                    <p>블록을 선택해 주세요.</p>
                </div>
                <div id="block-properties" hidden>
                    <h2>블록 속성</h2>
                    <label>
                        내용
                        <textarea id="prop-content" rows="4"></textarea>
                    </label>
                    <div class="property-grid">
                        <label>
                            X
                            <input id="prop-x" type="number" />
                        </label>
                        <label>
                            Y
                            <input id="prop-y" type="number" />
                        </label>
                        <label>
                            너비
                            <input id="prop-width" type="number" min="1" max="10000" />
                        </label>
                        <label>
                            높이
                            <input id="prop-height" type="number" min="1" max="20000" />
                        </label>
                    </div>
                    <label>
                        앞뒤 순서
                        <input id="prop-z" type="number" min="-100" max="1000" />
                    </label>
                    <label>
                        <input id="prop-locked" type="checkbox" />
                        블록 잠금
                        <small>이동·크기 변경·삭제 방지</small>
                    </label>
                    <div class="layer-actions">
                        <button data-layer="front">맨 앞으로</button>
                        <button data-layer="up">앞으로</button>
                        <button data-layer="down">뒤로</button>
                        <button data-layer="back">맨 뒤로</button>
                    </div>
                    <div class="property-grid">
                        <label>
                            글자 크기
                            <input id="prop-font-size" type="number" min="10" max="160" />
                        </label>
                        <label>
                            둥근 모서리
                            <input id="prop-radius" type="number" min="0" max="200" />
                        </label>
                        <label>
                            글자색
                            <input id="prop-color" type="color" />
                        </label>
                        <label>
                            배경색
                            <input id="prop-background" type="color" />
                        </label>
                    </div>
                    <label>
                        <input id="prop-background-enabled" type="checkbox" />
                        배경 적용
                    </label>
                    <button class="danger" data-action="delete" type="button">블록 삭제</button>
                </div>
                <section class="layer-panel">
                    <h2>레이어</h2>
                    <p>위에 있는 항목일수록 화면에서도 앞에 표시됩니다.</p>
                    <ol id="layer-list"></ol>
                </section>
            </aside>
        </div>
        <script src="/assets/js/editor/editor-model.js?v=20261015-7" defer></script>
        <script src="/assets/js/editor/editor-tools.js?v=20261015-7" defer></script>
        <script src="/assets/js/editor/page-editor.js?v=20261015-15" defer></script>
    </body>
</html>
