<?php
declare(strict_types=1);
$error = '';
$success = ($_GET['saved'] ?? '') === '1';
$resetDone = ($_GET['reset'] ?? '') === '1';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'login') {
        $user = namyu_authenticate_user(
            (string) ($_POST['identifier'] ?? ''),
            (string) ($_POST['password'] ?? ''),
        );
        if ($user !== null && in_array((string) ($user['role'] ?? 'member'), ['admin', 'owner'], true)) {
            namyu_login_user($user, ($_POST['remember'] ?? '') === '1');
            namyu_redirect('/admin');
        }
        $error = '관리자 권한이 있는 계정 정보를 확인해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'logout') {
        namyu_logout_user();
        namyu_redirect('/admin');
    } elseif (!namyu_is_admin()) {
        http_response_code(403);
        $error = '관리자 로그인이 필요합니다.';
    } elseif (($_POST['action'] ?? '') === 'reset-design') {
        $defaults = require dirname(__DIR__, 2) . '/config/site.php';
        $next = $site;
        $next['theme'] = $defaults['theme'];
        if (namyu_save_site_config($next)) {
            namyu_audit('site.update', 'settings', 'site', '기본 색상 초기화');
            namyu_redirect('/admin?reset=1');
        }
        $error = '설정을 초기화하지 못했습니다.';
    } elseif (($_POST['action'] ?? '') === 'save-design') {
        $next = $site;
        $next['name'] = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 40);
        $next['description'] = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 120);
        $next['notice'] = mb_substr(trim((string) ($_POST['notice'] ?? '')), 0, 300);
        $next['currencyName'] = mb_substr(trim((string) ($_POST['currencyName'] ?? '')), 0, 20);
        $publicUrl = rtrim(trim((string) ($_POST['publicUrl'] ?? '')), '/');
        if (
            $publicUrl !== '' &&
            (!filter_var($publicUrl, FILTER_VALIDATE_URL) ||
                parse_url($publicUrl, PHP_URL_SCHEME) !== 'https')
        ) {
            $error = '공개 주소는 https://로 시작하는 주소를 입력해 주세요.';
        }
        $next['publicUrl'] = $publicUrl;
        $bgmUrl = trim((string) ($_POST['bgmUrl'] ?? ''));
        if ($bgmUrl !== '' && namyu_youtube_id($bgmUrl) === null) {
            $error = '올바른 YouTube 영상 링크를 입력해 주세요.';
        }
        $next['bgmUrl'] = $bgmUrl;
        foreach (['background', 'surface', 'text', 'muted', 'primary', 'primaryText', 'border'] as $key) {
            $next['theme'][$key] = namyu_color(
                $_POST[$key] ?? '',
                (string) ($site['theme'][$key] ?? '#000000'),
            );
        }
        if ($error === '' && ($next['name'] === '' || $next['description'] === '')) {
            $error = '사이트 이름과 소개 문구를 입력해 주세요.';
        } elseif ($error === '' && namyu_save_site_config($next)) {
            namyu_audit('site.update', 'settings', 'site', '기본 디자인 설정 변경');
            namyu_redirect('/admin?saved=1');
        } elseif ($error === '') {
            $error = '설정을 저장하지 못했습니다. data 폴더 쓰기 권한을 확인해 주세요.';
        }
    }
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$stats = [];
$quickLogs = [];
if (namyu_is_admin()) {
    $db = namyu_db();
    foreach (
        [
            'members' => 'SELECT COUNT(*) FROM users',
            'posts' => 'SELECT COUNT(*) FROM posts',
            'boards' => 'SELECT COUNT(*) FROM boards',
            'characters' => 'SELECT COUNT(*) FROM characters',
            'pendingCharacters' => 'SELECT COUNT(*) FROM characters WHERE status="pending"',
            'reports' => 'SELECT COUNT(*) FROM content_reports WHERE status="open"',
            'chatReports' => 'SELECT COUNT(*) FROM chat_reports WHERE status="open"',
            'items' => 'SELECT COUNT(*) FROM economy_items',
        ]
        as $key => $sql
    ) {
        try {
            $stats[$key] = (int) $db->query($sql)->fetchColumn();
        } catch (Throwable) {
            $stats[$key] = 0;
        }
    }
    try {
        $quickLogs = namyu_audit_logs(8);
    } catch (Throwable) {
        $quickLogs = [];
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>관리자 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261026-1" />
    </head>
    <body class="admin-page">
        <?php if (!namyu_is_admin()): ?>
        <main class="admin-login">
            <a class="admin-brand" href="/">NAMYU KIT</a>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                <input type="hidden" name="action" value="login" />
                <h1>관리자 로그인</h1>
                <p>관리자 권한이 있는 회원 계정으로 로그인해 주세요.</p>
                <?php if ($error !== ''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <label>
                    아이디 또는 이메일
                    <input type="text" name="identifier" autocomplete="username" required autofocus />
                </label>
                <label>
                    비밀번호
                    <input type="password" name="password" autocomplete="current-password" required />
                </label>
                <label>
                    <input type="checkbox" name="remember" value="1" />
                    로그인 상태 유지 (30일)
                </label>
                <button type="submit">로그인</button>
            </form>
        </main>
        <?php else: ?>
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav>
                    <a class="active" href="/admin">대시보드</a>
                    <a href="/admin/pages">페이지</a>
                    <a href="/admin/menus">메뉴</a>
                    <a href="/admin/templates">템플릿</a>
                    <a href="/admin/boards">게시판</a>
                    <a href="/admin/members">회원</a>
                    <a href="/admin/characters">캐릭터</a>
                    <a href="/admin/status">상태·로그</a>
                </nav>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="logout" />
                    <button class="logout" type="submit">로그아웃</button>
                </form>
            </aside>
            <main>
                <header>
                    <div>
                        <p>관리</p>
                        <h1>운영 대시보드</h1>
                        <span>사이트 상태, 커뮤니티 데이터, 빠른 작업을 한 화면에서 확인합니다.</span>
                    </div>
                    <a href="/home" target="_blank" rel="noopener">홈 보기</a>
                </header>
                <?php if ($success): ?>
                <div class="admin-alert success">설정을 저장했습니다.</div>
                <?php endif; ?>
                <?php if ($resetDone): ?>
                <div class="admin-alert success">색상을 기본값으로 되돌렸습니다.</div>
                <?php endif; ?>
                <?php if ($error !== ''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <section class="admin-dashboard">
                    <div class="dashboard-stats">
                        <a href="/admin/members">
                            <strong><?= (int) $stats['members'] ?></strong>
                            <span>회원</span>
                        </a>
                        <a href="/admin/boards">
                            <strong><?= (int) $stats['posts'] ?></strong>
                            <span>게시글</span>
                        </a>
                        <a href="/admin/characters">
                            <strong><?= (int) $stats['pendingCharacters'] ?></strong>
                            <span>승인 대기 캐릭터</span>
                        </a>
                        <a href="/admin/status">
                            <strong><?= (int) $stats['reports'] + (int) $stats['chatReports'] ?></strong>
                            <span>열린 신고</span>
                        </a>
                    </div>
                    <div class="quick-actions">
                        <a href="/admin/menus">메뉴·트리 편집</a>
                        <a href="/admin/templates">기능 템플릿</a>
                        <a href="/admin/boards">게시판 생성</a>
                        <a href="/admin/items">아이템·상점</a>
                        <a href="/admin/explore">탐색 관리</a>
                        <a href="/admin/fishing">낚시 관리</a>
                        <a href="/admin/chat">채팅 관리</a>
                        <a href="/admin/backup">백업·복원</a>
                    </div>
                </section>
                <form class="settings-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="save-design" />
                    <section>
                        <h2>사이트 정보</h2>
                        <div class="field-grid">
                            <label>
                                사이트 이름
                                <input name="name" maxlength="40" required value="<?= $escape(
                                    $site['name'] ?? '',
                                ) ?>" />
                            </label>
                            <label>
                                소개 문구
                                <input name="description" maxlength="120" required value="<?= $escape(
                                    $site['description'] ?? '',
                                ) ?>" />
                            </label>
                            <label>
                                재화 이름
                                <input name="currencyName" maxlength="20" placeholder="예: 코인, 포인트, 골드" value="<?= $escape(
                                    $site['currencyName'] ?? '',
                                ) ?>" />
                            </label>
                            <label class="full">
                                공개 사이트 주소 (비밀번호 재설정용)
                                <input name="publicUrl" type="url" placeholder="https://example.com" value="<?= $escape(
                                    $site['publicUrl'] ?? '',
                                ) ?>">
                            </label>
                            <label class="full">
                                배경 BGM (YouTube 링크)
                                <input name="bgmUrl" type="url" maxlength="2048" placeholder="https://www.youtube.com/watch?v=..." value="<?= $escape($site['bgmUrl'] ?? '') ?>" />
                                <small>비워 두면 사용하지 않습니다. 방문자가 BGM 켜기를 누르면 사이트 안에서 페이지를 이동해도 재생이 이어집니다.</small>
                            </label>
                            <label class="full">
                                안내 문구
                                <textarea name="notice" maxlength="300" rows="3"><?= $escape(
                                    $site['notice'] ?? '',
                                ) ?></textarea>
                            </label>
                        </div>
                    </section>
                    <section>
                        <h2>색상</h2>
                        <p>공개 화면과 관리자 보조 UI에 즉시 반영됩니다.</p>
                        <div class="color-grid">
                            <?php foreach (
                                [
                                    'background' => '배경',
                                    'surface' => '표면',
                                    'text' => '본문',
                                    'muted' => '보조 글자',
                                    'primary' => '강조',
                                    'primaryText' => '강조 글자',
                                    'border' => '테두리',
                                ]
                                as $key => $label
                            ): ?>
                            <label>
                                <span><?= $escape($label) ?></span>
                                <input type="color" name="<?= $escape($key) ?>" value="<?= $escape(
    namyu_color($site['theme'][$key] ?? '', '#000000'),
) ?>" />
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <div class="save-bar">
                        <span>공개 화면에 바로 적용됩니다.</span>
                        <div class="save-bar-actions">
                            <button type="submit" class="is-reset" form="reset-design-form" data-confirm="색상을 기본값으로 되돌릴까요? 사이트 이름·소개 문구 등은 그대로 유지됩니다.">기본 색상으로 초기화</button>
                            <button type="submit">변경사항 저장</button>
                        </div>
                    </div>
                </form>
                <form id="reset-design-form" method="post" hidden>
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="reset-design" />
                </form>
            </main>
        </div>
        <?php endif; ?>
    </body>
</html>
