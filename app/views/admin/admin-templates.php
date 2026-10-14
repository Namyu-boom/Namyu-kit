<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$pages = namyu_editable_pages();
$templates = array_filter($pages, static fn(array $meta): bool => ($meta['kind'] ?? 'template') === 'template');
$groups = [
    'board' => ['label' => '게시판', 'description' => '목록, 상세, 글쓰기 화면', 'keys' => []],
    'member' => ['label' => '회원', 'description' => '로그인, 가입 및 회원 화면', 'keys' => []],
    'character' => ['label' => '캐릭터', 'description' => '캐릭터 목록과 상세 화면', 'keys' => []],
    'world' => ['label' => '세계관·탐색', 'description' => '문서, 지역 및 지도 화면', 'keys' => []],
    'content' => ['label' => '콘텐츠', 'description' => '낚시와 커뮤니티 기능 화면', 'keys' => []],
    'system' => ['label' => '시스템', 'description' => '상태와 오류 안내 화면', 'keys' => []],
];
foreach (array_keys($templates) as $key) {
    $group = 'content';
    if (str_starts_with($key, 'board-')) {
        $group = 'board';
    } elseif (str_starts_with($key, 'character-')) {
        $group = 'character';
    } elseif (str_starts_with($key, 'world-') || str_starts_with($key, 'explore-')) {
        $group = 'world';
    } elseif (in_array($key, ['member-profile', 'mypage', 'login', 'register'], true)) {
        $group = 'member';
    } elseif (in_array($key, ['not-found', 'forbidden'], true)) {
        $group = 'system';
    }
    $groups[$group]['keys'][] = $key;
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>템플릿 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-templates.css?v=20261012-1" />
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
                    <?php foreach($groups as $groupKey=>$group): if($group['keys']===[])continue; ?>
                    <a href="#group-<?= $escape($groupKey) ?>">
                        <?= $escape($group['label']) ?>
                        <span><?= count($group['keys']) ?></span>
                    </a>
                    <?php endforeach; ?>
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
                    <?php foreach($groups as $groupKey=>$group): if($group['keys']===[])continue; ?>
                    <section class="template-group" id="group-<?= $escape($groupKey) ?>">
                        <header>
                            <div>
                                <h2><?= $escape($group['label']) ?></h2>
                                <p><?= $escape($group['description']) ?></p>
                            </div>
                            <span><?= count($group['keys']) ?>개</span>
                        </header>
                        <div class="template-grid">
                            <?php foreach($group['keys'] as $key): $meta=$templates[$key]; ?>
                            <article class="template-card">
                                <div class="template-card-preview" aria-hidden="true">
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                </div>
                                <div class="template-card-body">
                                    <small><?= $escape(strtoupper(str_replace('-', ' ', $key))) ?></small>
                                    <h3><?= $escape($meta['label']) ?></h3>
                                    <code><?= $escape($meta['path']) ?></code>
                                </div>
                                <a href="/admin/pages/?page=<?= $escape($key) ?>">
                                    <span>템플릿 편집</span>
                                    <b>→</b>
                                </a>
                            </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endforeach; ?>
                </div>
            </main>
        </div>
    </body>
</html>
