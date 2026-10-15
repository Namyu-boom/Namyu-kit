<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect("/admin");
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['export-package', 'import-package'], true)) {
    try {
        if (!namyu_verify_csrf()) throw new RuntimeException('요청이 만료되었습니다.');
        if ($_POST['action'] === 'export-package') {
            $package = namyu_export_template_package((string) ($_POST['key'] ?? ''), isset($_POST['include_common']));
            try {
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="namyu-template.zip"');
                header('Content-Length: ' . filesize($package));
                readfile($package);
            } finally { unlink($package); }
            exit;
        }
        $upload = $_FILES['package'] ?? [];
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '')) throw new RuntimeException('ZIP 파일을 선택해 주세요.');
        namyu_import_template_package($upload['tmp_name']);
        namyu_redirect('/admin/templates?imported=1');
    } catch (Throwable $exception) { $error = $exception instanceof RuntimeException && !$exception instanceof PDOException ? $exception->getMessage() : '처리하지 못했습니다. ZIP 파일과 서버 상태를 확인해 주세요.'; }
}
if ($_SERVER["REQUEST_METHOD"] === "POST" && !in_array($_POST['action'] ?? '', ['export-package', 'import-package'], true)) {
    $key = (string) ($_POST["key"] ?? "");
    $label = mb_substr(trim((string) ($_POST["label"] ?? "")), 0, 100);
    if (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다.";
    } elseif (($_POST['action'] ?? '') === 'apply-common' && str_starts_with($key, 'saved-')) {
        $destination = namyu_template_source($key);
        if (!in_array($destination, ['common-header', 'common-footer'], true) || !isset($_POST['confirm_common'])) {
            $error = '공통 요소 교체를 확인해 주세요.';
        } else {
            $document = namyu_validate_page_document(namyu_page_document($key), $destination);
            if ($document !== null && namyu_save_draft($destination, $document, (string) ($_POST['expected_revision'] ?? ''), true) !== null) namyu_redirect('/admin/templates?saved=1');
            $error = '다른 편집 내용이 있습니다. 새로고침 후 다시 확인해 주세요.';
        }
    } elseif (($_POST["action"] ?? "") === "copy") {
        $copied = namyu_copy_template($key, $label);
        if ($copied !== null) {
            namyu_redirect("/admin/templates?saved=1");
        }
        $error = "복제할 템플릿과 이름을 확인해 주세요.";
    } elseif (str_starts_with($key, "saved-") && ($_POST["action"] ?? "") === "rename" && $label !== "") {
        namyu_db()
            ->prepare("UPDATE saved_templates SET label=? WHERE page_key=?")
            ->execute([$label, $key]);
        namyu_redirect("/admin/templates?saved=1");
    } elseif (($_POST["action"] ?? "") === "delete" && namyu_delete_saved_template($key)) {
        namyu_redirect("/admin/templates?saved=1");
    } else {
        $error = "템플릿을 변경하지 못했습니다.";
    }
}
$pages = namyu_editable_pages();
$templates = array_filter(
    $pages,
    static fn(array $meta): bool => ($meta["kind"] ?? "template") === "template",
);
$groups = [
    "board" => ["label" => "게시판", "description" => "목록, 상세, 글쓰기 화면", "keys" => []],
    "member" => ["label" => "회원", "description" => "로그인, 가입 및 회원 화면", "keys" => []],
    "character" => ["label" => "캐릭터", "description" => "캐릭터 목록과 상세 화면", "keys" => []],
    "world" => ["label" => "세계관·탐색", "description" => "문서, 지역 및 지도 화면", "keys" => []],
    "content" => ["label" => "콘텐츠", "description" => "낚시와 커뮤니티 기능 화면", "keys" => []],
    "system" => ["label" => "시스템", "description" => "상태와 오류 안내 화면", "keys" => []],
];
foreach (array_keys($templates) as $key) {
    $group = "content";
    if (str_starts_with($key, "board-")) {
        $group = "board";
    } elseif (str_starts_with($key, "character-")) {
        $group = "character";
    } elseif (str_starts_with($key, "world-") || str_starts_with($key, "explore-")) {
        $group = "world";
    } elseif (in_array($key, ["member-profile", "mypage", "login", "register"], true)) {
        $group = "member";
    } elseif (in_array($key, ["not-found", "forbidden"], true)) {
        $group = "system";
    }
    $groups[$group]["keys"][] = $key;
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>템플릿 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-templates.css?v=20261015-1" />
    </head>
    <body class="admin-page template-admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav>
                    <a href="/admin">◈ 디자인</a>
                    <a href="/admin/pages/?page=common-header">▰ 공통 표시 요소</a>
                    <a href="/admin/menus">☰ 메뉴 관리</a>
                    <a class="active" href="/admin/templates">▤ 템플릿 관리</a>
                    <a href="/admin/pages">□ 페이지 편집</a>
                    <a href="/admin/notices">▦ 공지사항</a>
                </nav>
            </aside>
            <main>
                <?php if ($error !== ""): ?><p class="admin-alert error"><?= $escape(
    $error,
) ?></p><?php endif; ?>
                <header class="template-heading">
                    <div>
                        <p>페이지 템플릿</p>
                        <h1>템플릿 관리</h1>
                        <span>공통 헤더와 <?= count($templates) ?>개의 기능 화면을 관리합니다.</span>
                    </div>
                    <a class="template-apply-link" href="/admin/menus">
                        메뉴에 적용하기
                        <b>→</b>
                    </a>
                </header>
                <section class="template-intro">
                    <div>
                        <h2>템플릿 내보내기 · 불러오기</h2>
                        <p>공개 저장본과 사용한 이미지를 ZIP으로 옮깁니다. 편집 중인 초안은 먼저 공개 저장해 주세요. 불러온 항목은 새 템플릿으로 추가되며 기존 페이지에 자동 적용되지 않습니다.</p>
                        <?php if (isset($_GET['imported'])): ?><p role="status">템플릿을 불러왔습니다. 아래 목록에서 편집하고 메뉴에 적용해 주세요.</p><?php endif; ?>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
                            <input type="hidden" name="action" value="export-package">
                            <label>페이지 <select name="key"><?php foreach ($pages as $pageKey => $pageMeta): ?><option value="<?= $escape($pageKey) ?>"><?= $escape($pageMeta['label']) ?></option><?php endforeach; ?></select></label>
                            <label><input type="checkbox" name="include_common"> 공통 헤더·푸터 포함</label>
                            <button type="submit">ZIP 내보내기</button>
                        </form>
                        <form method="post" enctype="multipart/form-data" id="template-import-form">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
                            <input type="hidden" name="action" value="import-package">
                            <label id="template-drop-zone">ZIP을 여기에 끌어 놓거나 파일을 선택하세요 (최대 80MB).
                                <input type="file" name="package" accept=".zip,application/zip" required>
                            </label>
                            <button type="submit">새 템플릿으로 불러오기</button>
                        </form>
                    </div>
                </section>
                <section class="template-intro">
                    <div class="template-intro-icon">T</div>
                    <div>
                        <strong>템플릿은 원본으로 보관됩니다.</strong>
                        <p>여기에서 디자인을 편집한 다음 메뉴 관리에서 원하는 페이지에 선택하여 적용하세요.</p>
                    </div>
                </section>
                <nav class="template-index" aria-label="템플릿 분류">
                    <a href="#group-common">
                        공통 요소
                        <span>1</span>
                    </a>
                    <?php foreach ($groups as $groupKey => $group):
                        if ($group["keys"] === []) {
                            continue;
                        } ?>
                    <a href="#group-<?= $escape($groupKey) ?>">
                        <?= $escape($group["label"]) ?>
                        <span><?= count($group["keys"]) ?></span>
                    </a>
                    <?php
                    endforeach; ?>
                </nav>
                <div class="template-groups">
                    <section class="template-group" id="group-common">
                        <header>
                            <div>
                                <h2>공통 표시 요소</h2>
                                <p>모든 공개 페이지에 같은 위치로 표시되는 전체 화면 요소</p>
                            </div>
                            <span>1개</span>
                        </header>
                        <div class="template-grid">
                            <article class="template-card common-template-card">
                                <div class="template-card-preview header-card-preview" aria-hidden="true">
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                </div>
                                <div class="template-card-body">
                                    <small>공통 요소</small>
                                    <h3>공통 표시 요소</h3>
                                    <code>텍스트 · 이미지 · 도형 · 버튼 · 메뉴</code>
                                </div>
                                <a href="/admin/pages/?page=common-header">
                                    <span>캔버스에서 편집</span>
                                    <b>→</b>
                                </a>
                            </article>
                        </div>
                    </section>
                    <?php foreach ($groups as $groupKey => $group):
                        if ($group["keys"] === []) {
                            continue;
                        } ?>
                    <section class="template-group" id="group-<?= $escape($groupKey) ?>">
                        <header>
                            <div>
                                <h2><?= $escape($group["label"]) ?></h2>
                                <p><?= $escape($group["description"]) ?></p>
                            </div>
                            <span><?= count($group["keys"]) ?>개</span>
                        </header>
                        <div class="template-grid">
                            <?php foreach ($group["keys"] as $key):
                                $meta = $templates[$key]; ?>
                            <article class="template-card">
                                <div class="template-card-preview" aria-hidden="true">
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                </div>
                                <div class="template-card-body">
                                    <small><?= $escape(strtoupper(str_replace("-", " ", $key))) ?></small>
                                    <h3><?= $escape($meta["label"]) ?></h3>
                                    <code><?= $escape($meta["path"]) ?></code>
                                </div>
                                <a href="/admin/pages/?page=<?= $escape($key) ?>">
                                    <span>템플릿 편집</span>
                                    <b>→</b>
                                </a>
                                <form method="post" class="template-actions">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(
                                        namyu_csrf_token(),
                                    ) ?>">
                                    <input type="hidden" name="key" value="<?= $escape($key) ?>">
                                    <label>이름<input name="label" maxlength="100" value="<?= $escape(
                                        $meta["label"],
                                    ) ?>" required></label>
                                    <button name="action" value="copy">복제</button>
                                    <?php if (str_starts_with($key, "saved-")): ?>
                                    <button name="action" value="rename">이름 변경</button>
                                    <button name="action" value="delete" data-confirm="저장한 템플릿을 삭제할까요? 적용한 메뉴의 문서는 유지됩니다.">삭제</button>
                                    <?php endif; ?>
                                </form>
                                <?php $commonSource = namyu_template_source($key); if (str_starts_with($key, 'saved-') && in_array($commonSource, ['common-header', 'common-footer'], true)): ?>
                                <form method="post" class="template-actions">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
                                    <input type="hidden" name="key" value="<?= $escape($key) ?>">
                                    <input type="hidden" name="expected_revision" value="<?= $escape(namyu_draft_revision($commonSource)) ?>">
                                    <label><input type="checkbox" name="confirm_common" required> 현재 공통 <?= $commonSource === 'common-header' ? '헤더' : '푸터' ?>를 이 템플릿으로 교체</label>
                                    <button name="action" value="apply-common">공통 요소에 적용</button>
                                </form>
                                <?php endif; ?>
                            </article>
                            <?php
                            endforeach; ?>
                        </div>
                    </section>
                    <?php
                    endforeach; ?>
                </div>
            </main>
        </div>
        <script src="/assets/js/admin/template-package.js?v=20261015-1" defer></script>
    </body>
</html>
