<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect("/admin");
}
$escape = static fn(mixed $v): string => namyu_escape($v);
$pages = namyu_editable_pages();
$targets = array_filter(
    $pages,
    static fn(array $m): bool => in_array($m["kind"] ?? "", ["basic", "custom"], true),
);
$templates = array_filter(
    namyu_editable_pages(),
    static fn(array $m): bool => ($m["kind"] ?? "template") === "template",
);
$features = [];
foreach (array_keys($templates) as $templateKey) {
    $features[namyu_template_feature($templateKey)] = true;
}
$menuTemplates = namyu_menu_templates();
$destinations = [];
foreach ($targets as $key => $meta) {
    $destinations[(string) $meta["path"]] = [
        "label" => (string) $meta["label"],
        "group" => ($meta["kind"] ?? "") === "custom" ? "커스텀 페이지" : "기본 페이지",
        "pageKey" => $key,
    ];
}
foreach (
    [
        "/board/notice" => "공지사항",
        "/characters" => "캐릭터",
        "/world" => "세계관",
        "/explore" => "탐색",
        "/fishing" => "낚시",
        "/inventory" => "인벤토리",
        "/shop" => "상점",
        "/chat" => "채팅",
        "/mypage" => "마이페이지",
        "/login" => "로그인",
        "/register" => "회원가입",
    ]
    as $href => $label
) {
    if (!isset($destinations[$href])) {
        $destinations[$href] = ["label" => $label, "group" => "사이트 기능", "pageKey" => ""];
    }
}
$menuLimit = 50;
$menu = is_array($site["header"]["menu"] ?? null) ? array_values($site["header"]["menu"]) : [];
foreach ($menu as $i => &$item) {
    $item["id"] = preg_replace("/[^a-zA-Z0-9_-]/", "", (string) ($item["id"] ?? "")) ?: "menu-" . ($i + 1);
    $item["parentId"] = preg_replace("/[^a-zA-Z0-9_-]/", "", (string) ($item["parentId"] ?? ""));
    $stored = $menuTemplates[$item["id"]] ?? null;
    if (is_array($stored)) {
        $item["templateKey"] = $stored["sourceTemplateKey"];
        $item["templatePageKey"] = $stored["pageKey"];
    }
}
unset($item);
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다. 다시 시도해 주세요.";
    } else {
        $labels = is_array($_POST["menu_label"] ?? null) ? $_POST["menu_label"] : [];
        $hrefs = is_array($_POST["menu_href"] ?? null) ? $_POST["menu_href"] : [];
        $templateKeys = is_array($_POST["template_key"] ?? null) ? $_POST["template_key"] : [];
        $featureKeys = is_array($_POST["feature_key"] ?? null) ? $_POST["feature_key"] : [];
        $visibilities = is_array($_POST["visibility"] ?? null) ? $_POST["visibility"] : [];
        $templateStatuses = is_array($_POST["template_status"] ?? null) ? $_POST["template_status"] : [];
        $menuIds = is_array($_POST["menu_id"] ?? null) ? $_POST["menu_id"] : [];
        $parentIds = is_array($_POST["parent_id"] ?? null) ? $_POST["parent_id"] : [];
        $apply = is_array($_POST["apply_template"] ?? null) ? $_POST["apply_template"] : [];
        $nextMenu = [];
        $applications = [];
        $statusChanges = [];
        $accepted = [];
        $saveOne = preg_replace("/[^a-zA-Z0-9_-]/", "", (string) ($_POST["save_one"] ?? ""));
        $submittedCount = min(
            $menuLimit,
            max(
                count($labels),
                count($hrefs),
                count($templateKeys),
                count($featureKeys),
                count($visibilities),
                count($templateStatuses),
                count($menuIds),
                count($parentIds),
            ),
        );
        $indexes = $submittedCount > 0 ? range(0, $submittedCount - 1) : [];
        if ($saveOne !== "") {
            $indexes = [];
            foreach ($menuIds as $index => $postedId) {
                if ((string) $postedId === $saveOne) {
                    $indexes[] = (int) $index;
                    break;
                }
            }
            if ($indexes === []) {
                $error = "저장할 메뉴를 찾지 못했습니다.";
            }
            $nextMenu = $menu;
        }
        foreach ($indexes as $i) {
            $label = mb_substr(trim((string) ($labels[$i] ?? "")), 0, 30);
            $template = (string) ($templateKeys[$i] ?? "");
            $feature = (string) ($featureKeys[$i] ?? "");
            $href = (string) ($hrefs[$i] ?? "");
            if ($href === "" && isset($templates[$template])) {
                $href = namyu_template_default_path($template);
            }
            $id = preg_replace("/[^a-zA-Z0-9_-]/", "", (string) ($menuIds[$i] ?? "")) ?: "menu-" . ($i + 1);
            $parent = preg_replace("/[^a-zA-Z0-9_-]/", "", (string) ($parentIds[$i] ?? ""));
            if ($label === "" && $template === "" && $saveOne === "") {
                continue;
            }
            if (
                $label === "" ||
                !isset($templates[$template]) ||
                namyu_template_feature($template) !== $feature ||
                !isset($destinations[$href])
            ) {
                $error = "메뉴 이름, 기능, 연결할 템플릿을 순서대로 선택해 주세요.";
                break;
            }
            if ($saveOne === "") {
                if (in_array($id, $accepted, true)) {
                    $error = "메뉴 식별자가 중복되었습니다. 페이지를 새로 고친 뒤 다시 시도해 주세요.";
                    break;
                }
                if (!in_array($parent, $accepted, true)) {
                    $parent = "";
                }
            } else {
                $knownIds = array_column($nextMenu, "id");
                if ($parent === $id || ($parent !== "" && !in_array($parent, $knownIds, true))) {
                    $parent = "";
                }
                $cursor = $parent;
                $guard = 0;
                while ($cursor !== "" && $guard++ < $menuLimit) {
                    $owner = null;
                    foreach ($nextMenu as $candidate) {
                        if (($candidate["id"] ?? "") === $cursor) {
                            $owner = $candidate;
                            break;
                        }
                    }
                    if (!is_array($owner)) {
                        break;
                    }
                    if (($owner["parentId"] ?? "") === $id) {
                        $parent = "";
                        break;
                    }
                    $cursor = (string) ($owner["parentId"] ?? "");
                }
            }
            $visibility = in_array($visibilities[$i] ?? "", ["all", "guest", "member", "admin"], true)
                ? (string) $visibilities[$i]
                : "all";
            $status = "applied";
            $stored = $menuTemplates[$id] ?? null;
            $source = $template;
            $parsed = [
                "id" => $id,
                "parentId" => $parent,
                "label" => $label,
                "href" => $href,
                "visibility" => $visibility,
                "feature" => $feature,
                "pageKey" => $destinations[$href]["pageKey"],
                "templateKey" => $source,
                "templatePageKey" => (string) ($stored["pageKey"] ?? ""),
            ];
            if ($saveOne === "") {
                $nextMenu[] = $parsed;
                $accepted[] = $id;
            } else {
                $replaced = false;
                foreach ($nextMenu as $menuIndex => $existing) {
                    if (($existing["id"] ?? "") === $id) {
                        $nextMenu[$menuIndex] = $parsed;
                        $replaced = true;
                        break;
                    }
                }
                if (!$replaced) {
                    $nextMenu[] = $parsed;
                }
            }
            if (!is_array($stored) || ($stored["sourceTemplateKey"] ?? "") !== $template) {
                $applications[] = [$id, $label, $template, $status];
            } elseif (($stored["status"] ?? "draft") !== $status) {
                $statusChanges[] = [$id, $status];
            }
        }

        if ($error === "") {
            $result = namyu_save_menu_configuration(
                $nextMenu,
                $applications,
                $statusChanges,
                (string) ($_POST["menu_revision"] ?? ""),
            );
            if ($result["ok"]) {
                namyu_audit(
                    $saveOne !== "" ? "menu.update_one" : "menu.update",
                    "settings",
                    $saveOne !== "" ? $saveOne : "header.menu",
                );
                namyu_redirect("/admin/menus?saved=" . ($saveOne !== "" ? "one" : "1"));
            }
            $error = $result["message"];
        }
        $menu = [];
        for ($i = 0; $i < $submittedCount; $i++) {
            $menu[] = [
                "id" => (string) ($menuIds[$i] ?? "menu-" . ($i + 1)),
                "parentId" => (string) ($parentIds[$i] ?? ""),
                "label" => (string) ($labels[$i] ?? ""),
                "href" => (string) ($hrefs[$i] ?? ""),
                "visibility" => (string) ($visibilities[$i] ?? "all"),
                "feature" => (string) ($featureKeys[$i] ?? ""),
                "templateKey" => (string) ($templateKeys[$i] ?? ""),
            ];
        }
    }
}
if (count($menu) < $menuLimit) {
    $n = count($menu) + 1;
    $menu[] = [
        "id" => "menu-new-" . $n,
        "parentId" => "",
        "label" => "",
        "href" => "",
        "visibility" => "all",
        "templateKey" => "",
    ];
}
$groups = [];
foreach ($destinations as $href => $d) {
    $groups[$d["group"]][$href] = $d;
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>메뉴 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-menus.css?v=20261014-1" />
        <script src="/assets/js/admin/admin-menus.js?v=20261014-1" defer></script>
    </head>
    <body class="admin-page menu-admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav></nav>
            </aside>
            <main>
                <header class="menu-heading">
                    <div>
                        <p>메뉴</p>
                        <h1>메뉴 관리</h1>
                        <span>헤더 메뉴와 메뉴별 전용 템플릿을 한곳에서 관리합니다.</span>
                    </div>
                    <a href="/home" target="_blank" rel="noopener">
                        홈페이지 보기
                        <b>↗</b>
                    </a>
                </header>
                <?php if (in_array($_GET["saved"] ?? "", ["1", "one"], true)): ?>
                <div class="admin-alert success"><?= ($_GET["saved"] ?? "") === "one"
                    ? "선택한 메뉴를 저장했습니다."
                    : "메뉴와 전용 템플릿을 저장했습니다." ?></div>
                <?php endif; ?>
                <?php if ($error !== ""): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>

                <form class="settings-form menu-form" method="post">
                    <input type="hidden" name="menu_revision" value="<?= $escape(
                        (string) ($_POST["menu_revision"] ??
                            namyu_menu_revision($site["header"]["menu"] ?? [])),
                    ) ?>" />
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <section class="menu-section">
                        <div class="menu-section-heading">
                            <div>
                                <h2>메뉴 트리</h2>
                                <p>순서를 바꾸거나 들여쓰기해 하위 메뉴를 만드세요.</p>
                            </div>
                        </div>
                        <div class="menu-admin-list">
                            <?php foreach ($menu as $i => $item):

                                $id = (string) $item["id"];
                                $stored = $menuTemplates[$id] ?? null;
                                $source =
                                    (string) ($stored["sourceTemplateKey"] ?? ($item["templateKey"] ?? ""));
                                ?>
                            <?php if (($item["label"] ?? "") === ""): ?>
                            <template id="blank-menu-card">
                                <?php endif; ?>
                                <article
                                    class="menu-card"
                                    data-menu-card
                                    data-menu-id="<?= $escape($id) ?>"
                                    data-parent-id="<?= $escape($item["parentId"]) ?>"
                                >
                                    <input type="hidden" name="menu_id[]" value="<?= $escape(
                                        $id,
                                    ) ?>" data-menu-id-input />
                                    <input
                                        type="hidden"
                                        name="parent_id[]"
                                        value="<?= $escape($item["parentId"]) ?>"
                                        data-parent-input
                                    />
                                    <div class="menu-card-number">
                                        <span><?= $i + 1 ?></span>
                                    </div>
                                    <div class="menu-card-fields">
                                        <label>
                                            <span>메뉴 이름</span>
                                            <input
                                                name="menu_label[]"
                                                maxlength="30"
                                                value="<?= $escape($item["label"] ?? "") ?>"
                                                placeholder="예: 이용 안내"
                                            />
                                        </label>
                                        <label>
                                            <span>
                                                연결할 페이지
                                                <small>템플릿 선택 시 자동 설정</small>
                                            </span>
                                            <select name="menu_href[]" data-destination>
                                                <option value="">자동 선택</option>
                                                <?php foreach ($groups as $group => $items): ?>
                                                <optgroup label="<?= $escape($group) ?>">
                                                    <?php foreach ($items as $href => $d): ?>
                                                    <option value="<?= $escape($href) ?>" <?= ($item[
    "href"
] ??
    "") ===
$href
    ? " selected"
    : "" ?>>
                                                        <?= $escape($d["label"]) ?> · <?= $escape($href) ?>
                                                    </option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label class="menu-visibility">
                                            <span>
                                                표시 대상
                                                <small>권한 설정</small>
                                            </span>
                                            <select name="visibility[]">
                                                <option value="all" <?= ($item["visibility"] ?? "all") ===
                                                "all"
                                                    ? " selected"
                                                    : "" ?>>모두</option>
                                                <option value="guest" <?= ($item["visibility"] ?? "") ===
                                                "guest"
                                                    ? " selected"
                                                    : "" ?>>비로그인 방문자</option>
                                                <option value="member" <?= ($item["visibility"] ?? "") ===
                                                "member"
                                                    ? " selected"
                                                    : "" ?>>로그인 회원</option>
                                                <option value="admin" <?= ($item["visibility"] ?? "") ===
                                                "admin"
                                                    ? " selected"
                                                    : "" ?>>관리자만</option>
                                            </select>
                                        </label>
                                        <div class="template-choice">
                                            <label>
                                                <span>
                                                    기능 선택
                                                    <em>먼저 선택</em>
                                                </span>
                                                <select name="feature_key[]" data-feature>
                                                    <option value="">기능을 선택하세요</option>
                                                    <?php
                                                    $selectedFeature =
                                                        (string) ($item["feature"] ??
                                                            ($source !== ""
                                                                ? namyu_template_feature($source)
                                                                : ""));
                                                    foreach (array_keys($features) as $feature): ?>
                                                    <option value="<?= $escape(
                                                        $feature,
                                                    ) ?>" <?= $selectedFeature === $feature
    ? " selected"
    : "" ?>>
                                                        <?= $escape($feature) ?>
                                                    </option>
                                                    <?php endforeach;
                                                    ?>
                                                </select>
                                            </label>
                                            <label>
                                                <span>
                                                    연결할 화면
                                                    <em>템플릿</em>
                                                </span>
                                                <select name="template_key[]" data-template>
                                                    <option value="">템플릿을 선택하세요</option>
                                                    <?php foreach ($templates as $key => $meta): ?>
                                                    <option
                                                        value="<?= $escape($key) ?>"
                                                        data-feature="<?= $escape(
                                                            namyu_template_feature($key),
                                                        ) ?>"
                                                        data-path="<?= $escape(
                                                            namyu_template_default_path($key),
                                                        ) ?>"
                                                        <?= $source === $key ? " selected" : "" ?>
                                                    >
                                                        <?= $escape($meta["label"]) ?>
                                                    </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <input type="hidden" name="template_status[]" value="applied" />
                                            <div class="template-actions">
                                                <a data-template-preview target="_blank" rel="noopener">
                                                    선택 템플릿 미리보기 ↗
                                                </a>
                                                <?php if (is_array($stored)): ?>
                                                <a href="/admin/pages/?page=<?= $escape(
                                                    $stored["pageKey"],
                                                ) ?>">전용 템플릿 수정 ↗</a>
                                                <?php endif; ?>
                                            </div>
                                            <input type="hidden" data-apply />
                                            <?php if (is_array($stored)): ?>
                                            <div class="template-status">
                                                <span><?= ($stored["status"] ?? "draft") === "applied"
                                                    ? "공개됨"
                                                    : "초안" ?></span>
                                                <strong><?= $escape(
                                                    $templates[$stored["sourceTemplateKey"]]["label"] ??
                                                        $stored["label"],
                                                ) ?></strong>
                                                <small><?= $escape(
                                                    (string) ($stored["updatedAt"] ?? ""),
                                                ) ?></small>
                                            </div>
                                            <?php else: ?>
                                            <div class="template-status is-empty">
                                                <span>미연결</span>
                                                <strong>기능과 템플릿을 선택하세요</strong>
                                            </div>
                                            <?php endif; ?>
                                            <p class="template-help" data-template-help></p>
                                        </div>
                                    </div>
                                    <div class="tree-actions">
                                        <button type="button" data-tree="up" title="위로">↑</button>
                                        <button type="button" data-tree="down" title="아래로">↓</button>
                                        <button type="button" data-tree="outdent" title="상위 메뉴">←</button>
                                        <button type="button" data-tree="indent" title="하위 메뉴">→</button>
                                        <button
                                            class="menu-save-one"
                                            type="submit"
                                            name="save_one"
                                            value="<?= $escape($id) ?>"
                                        >
                                            저장
                                        </button>
                                        <button class="menu-clear" type="button" data-clear-menu>비우기</button>
                                    </div>
                                </article>
                                <?php if (($item["label"] ?? "") === ""): ?>
                            </template>
                            <?php endif; ?>
                            <?php
                            endforeach; ?>
                        </div>
                        <button class="menu-add" type="button" data-add-menu>+ 메뉴 추가</button>
                    </section>
                    <div class="save-bar">
                        <button type="submit">저장</button>
                    </div>
                </form>
            </main>
        </div>
    </body>
</html>
