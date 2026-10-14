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
    } else {
        $created = namyu_create_board($_POST);
        if ($created !== null) {
            namyu_redirect('/admin/boards/' . $created);
        }
        $error = '입력한 이름과 내용을 확인해 주세요.';
    }
}
$boards = namyu_boards();
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>게시판 관리 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css?v=20261012-2" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css?v=20261012-1" />
    </head>
    <body class="admin-page board-admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav></nav>
            </aside>
            <main>
                <header>
                    <div>
                        <p>게시판</p>
                        <h1>게시판 관리</h1>
                        <span>관리할 게시판을 선택하거나 새 게시판을 만드세요.</span>
                    </div>
                    <nav>
                        <a href="/admin/boards">&#47785;&#47197;</a>
                        <a href="/admin/boards?new=1">&#44172;&#49884;&#54032; &#52628;&#44032;</a>
                    </nav>
                </header>
                <?php if(($_GET['deleted']??'')==='1'): ?>
                <div class="admin-alert success">게시판을 삭제했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <div class="board-management-grid">
                    <?php if(!isset($_GET['new'])&&$error===''): ?>
                    <section class="board-overview">
                        <div class="section-title">
                            <div>
                                <h2>게시판 목록</h2>
                                <p>게시판마다 별도의 설정과 글 목록을 관리합니다.</p>
                            </div>
                            <span><?= count($boards) ?>개</span>
                        </div>
                        <div class="board-index-list">
                            <?php foreach($boards as $board): ?>
                            <a href="/admin/boards/<?= (int) $board['id'] ?>" class="board-index-card">
                                <div>
                                    <small>/board/<?= $escape($board['slug']) ?></small>
                                    <strong><?= $escape($board['name']) ?></strong>
                                    <p><?= $escape($board['description']) ?></p>
                                </div>
                                <span>
                                    <?= $board['displayType'] === 'gallery' ? '이미지형' : '목록형' ?>
                                    <b>→</b>
                                </span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endif; ?>
                    <?php if(isset($_GET['new'])||$error!==''): ?>
                    <section class="new-board-panel">
                        <h2>새 게시판</h2>
                        <p>생성 후 개별 관리 화면으로 이동합니다.</p>
                        <form method="post" class="settings-form">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <label>
                                게시판 이름
                                <input name="name" maxlength="100" required placeholder="자유게시판" />
                            </label>
                            <label>
                                설명
                                <input name="description" maxlength="255" placeholder="게시판 안내 문구" />
                            </label>
                            <button type="submit">게시판 만들기</button>
                        </form>
                    </section>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </body>
</html>
