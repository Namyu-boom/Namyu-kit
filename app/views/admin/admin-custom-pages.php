<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'create') {
        $key = namyu_create_custom_page((string) ($_POST['label'] ?? ''), (string) ($_POST['slug'] ?? ''));
        if ($key !== null) {
            namyu_redirect('/admin/pages/?page=' . rawurlencode($key));
        }
        $error = '이름과 주소를 확인해 주세요. 이미 사용 중인 주소일 수 있습니다.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        if (namyu_delete_custom_page((string) ($_POST['page_key'] ?? ''))) {
            namyu_redirect('/admin/custom-pages?saved=1');
        }
        $error = '페이지를 삭제하지 못했습니다.';
    } elseif (($_POST['action'] ?? '') === 'rename') {
        if (
            namyu_rename_custom_page(
                (string) ($_POST['page_key'] ?? ''),
                (string) ($_POST['label'] ?? ''),
                (string) ($_POST['slug'] ?? ''),
            )
        ) {
            namyu_redirect('/admin/custom-pages?renamed=1');
        }
        $error = '이름 또는 주소를 변경하지 못했습니다. 이미 사용 중인 주소인지 확인해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'duplicate') {
        $key = namyu_duplicate_custom_page(
            (string) ($_POST['page_key'] ?? ''),
            (string) ($_POST['label'] ?? ''),
            (string) ($_POST['slug'] ?? ''),
        );
        if ($key !== null) {
            namyu_redirect('/admin/pages/?page=' . rawurlencode($key));
        }
        $error = '복제할 이름과 주소를 확인해 주세요. 이미 사용 중인 주소일 수 있습니다.';
    }
}
$customPages = namyu_custom_pages();
$showForm = isset($_GET['new']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create');
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>커스텀 페이지 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav>
                    <a href="/admin">◈ 디자인</a>
                    <a href="/admin/header">▰ 공통 헤더</a>
                    <a href="/admin/pages">▤ 페이지 편집</a>
                    <a class="active" href="/admin/custom-pages">＋ 커스텀 페이지</a>
                    <a href="/admin/notices">▦ 공지사항</a>
                </nav>
            </aside>
            <main>
                <header>
                    <div>
                        <p>직접 만든 페이지</p>
                        <h1>커스텀 페이지</h1>
                    </div>
                    <a href="/admin/pages">페이지 편집으로 이동</a>
                    <nav>
                        <a href="/admin/custom-pages">&#47785;&#47197;</a>
                        <a href="/admin/custom-pages?new=1">&#52628;&#44032;</a>
                    </nav>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">페이지를 삭제했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <div class="notice-admin-grid">
                    <?php if($showForm&&!isset($_GET['manage'])): ?>
                    <section>
                        <h2>새 페이지</h2>
                        <form class="settings-form" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="create" />
                            <label>
                                페이지 이름
                                <input name="label" maxlength="100" required placeholder="소개 페이지" />
                            </label>
                            <div class="save-bar">
                                <span>생성 후 바로 편집 화면으로 이동합니다.</span>
                                <button type="submit">페이지 만들기</button>
                            </div>
                        </form>
                    </section>
                    <?php endif; ?>
                    <?php if(!$showForm&&!isset($_GET['manage'])): ?>
                    <section>
                        <h2>만든 페이지</h2>
                        <div class="admin-notice-list">
                            <?php foreach($customPages as $page): ?>
                            <article>
                                <div>
                                    <strong><?= $escape($page['label']) ?></strong>
                                    <time>/p/<?= $escape($page['slug']) ?></time>
                                </div>
                                <div>
                                    <a href="/admin/custom-pages?manage=<?= $escape($page['pageKey']) ?>">&#49444;&#51221;</a>
                                    <a href="/p/<?= $escape($page['slug']) ?>" target="_blank" rel="noopener">보기</a>
                                    <a href="/admin/pages/?page=<?= $escape($page['pageKey']) ?>">편집</a>
                                    <form method="post" data-confirm="이 페이지를 삭제할까요?">
                                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                        <input type="hidden" name="action" value="delete" />
                                        <input type="hidden" name="page_key" value="<?= $escape($page['pageKey']) ?>" />
                                        <button type="submit">삭제</button>
                                    </form>
                                </div>
                            </article>
                            <?php endforeach; ?>
                            <?php if($customPages===[]): ?>
                            <p>아직 만든 페이지가 없습니다.</p>
                            <?php endif; ?>
                        </div>
                    </section>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </body>
</html>
