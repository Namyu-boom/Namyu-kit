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
        $id = max(0, (int) ($_POST['user_id'] ?? 0));
        $action = (string) ($_POST['action'] ?? '');
        $targetUser = $id > 0 ? namyu_user($id) : null;
        $isOwnerOp = namyu_is_owner();

        if ($action === 'create') {
            if ((string) ($_POST['role'] ?? '') === 'owner' && !$isOwnerOp) {
                $error = '총괄 관리자 권한은 총괄 관리자만 부여할 수 있습니다.';
            } elseif ((string) ($_POST['password'] ?? '') !== (string) ($_POST['password_confirm'] ?? '')) {
                $error = '비밀번호 확인이 일치하지 않습니다.';
            } else {
                $createdId = namyu_create_user($_POST, (string) ($_POST['role'] ?? 'member'));
                if ($createdId !== null) {
                    namyu_audit('member.create', 'user', (string) $createdId, '관리자 회원 등록');
                    namyu_redirect('/admin/members?edit=' . $createdId . '&created=1');
                }
                $error = '회원 정보를 확인해 주세요. 아이디·이메일이 이미 사용 중일 수도 있습니다.';
            }
        } elseif ($action === 'update') {
            if ($targetUser && (($targetUser['role'] === 'owner') || (($_POST['role'] ?? '') === 'owner')) && !$isOwnerOp) {
                $error = '총괄 관리자 정보 및 권한은 총괄 관리자만 변경할 수 있습니다.';
            } elseif (namyu_update_user($id, $_POST, true)) {
                namyu_redirect('/admin/members?edit=' . $id . '&saved=1');
            } else {
                $error = '회원 정보를 저장하지 못했습니다. 마지막 활성 소유자는 해제하거나 정지할 수 없습니다.';
            }
        } elseif ($action === 'password') {
            if ($targetUser && ($targetUser['role'] === 'owner') && !$isOwnerOp) {
                $error = '총괄 관리자의 비밀번호는 총괄 관리자만 변경할 수 있습니다.';
            } elseif (namyu_change_password($id, '', (string) ($_POST['password'] ?? ''), true)) {
                namyu_redirect('/admin/members?edit=' . $id . '&saved=1');
            } else {
                $error = '비밀번호는 8자 이상, 72바이트 이하로 입력해 주세요.';
            }
        } elseif ($action === 'wallet' && $id > 0) {
            namyu_admin_adjust_wallet($id, (int) ($_POST['delta'] ?? 0));
            namyu_audit('member.wallet', 'user', (string) $id, '재화 조정 ' . (int) ($_POST['delta'] ?? 0));
            namyu_redirect('/admin/members?edit=' . $id . '&saved=1');
        } elseif ($action === 'grant-item' && $id > 0 && namyu_admin_adjust_inventory($id, (int) ($_POST['item_id'] ?? 0), (int) ($_POST['delta'] ?? 0))) {
            namyu_audit('member.item', 'user', (string) $id, '아이템 조정');
            namyu_redirect('/admin/members?edit=' . $id . '&saved=1');
        } else {
            $error = '요청을 처리하지 못했습니다.';
        }
    }
}
$q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
$role = (string) ($_GET['role'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$editId = max(0, (int) ($_GET['edit'] ?? 0));
$createMode =
    ($_GET['create'] ?? '') === '1' || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create');
$users = array_values(
    array_filter(namyu_users(), static function (array $user) use ($q, $role, $status): bool {
        $matches =
            $q === '' ||
            str_contains(mb_strtolower((string) $user['username']), $q) ||
            str_contains(mb_strtolower((string) $user['email']), $q) ||
            str_contains(mb_strtolower((string) $user['displayName']), $q);
        return $matches &&
            ($role === '' || (string) $user['role'] === $role) &&
            ($status === '' || ($status === 'active' ? (int) $user['active'] === 1 : (int) $user['active'] === 0));
    }),
);
$selected = $editId > 0 ? namyu_user($editId) : null;
$memberCharacters =
    $selected === null
        ? []
        : array_values(
            array_filter(
                namyu_characters(true),
                static fn(array $character): bool => (int) ($character['ownerId'] ?? 0) === (int) $selected['id'],
            ),
        );
$memberItems = $selected === null ? [] : namyu_items(true);
$memberWallet = $selected === null ? 0 : namyu_wallet((int) $selected['id']);
$showDetail = $createMode || $editId > 0 || $_SERVER['REQUEST_METHOD'] === 'POST';
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>회원 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-records.css?v=20261013-2" />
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
                        <p>회원</p>
                        <h1>회원 관리</h1>
                        <span>회원을 직접 등록하고 상태·권한·비밀번호를 관리합니다.</span>
                    </div>
                    <a class="admin-create-link" href="/admin/members?create=1">+ 회원 등록</a>
                    <a class="back-link" href="/admin/members">&#47785;&#47197;</a>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if(($_GET['created']??'')==='1'): ?>
                <div class="admin-alert success">새 회원을 등록했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <div class="admin-record-layout admin-single-screen">
                    <?php if(!$showDetail): ?>
                    <section class="board-detail-section admin-record-list">
                        <div class="section-title">
                            <div>
                                <h2>회원 목록</h2>
                                <p>이름, 아이디 또는 이메일로 검색할 수 있습니다.</p>
                            </div>
                            <span><?= count($users) ?>명</span>
                        </div>
                        <form class="admin-filter-bar" method="get">
                            <input name="q" value="<?= $escape($q) ?>" placeholder="이름 · 아이디 · 이메일 검색" />
                            <select name="role">
                                <option value="">모든 권한</option>
                                <?php foreach(['member'=>'일반 회원','admin'=>'관리자','owner'=>'소유자'] as $value=>$label): ?>
                                <option value="<?= $value ?>" <?= $role === $value ? ' selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="status">
                                <option value="">모든 상태</option>
                                <option value="active" <?= $status === 'active' ? ' selected' : '' ?>>활성</option>
                                <option value="inactive" <?= $status === 'inactive' ? ' selected' : '' ?>>비활성</option>
                            </select>
                            <button type="submit">적용</button>
                            <?php if($q!==''||$role!==''||$status!==''): ?>
                            <a href="/admin/members">초기화</a>
                            <?php endif; ?>
                        </form>
                        <div class="admin-record-cards">
                            <?php foreach($users as $member): ?>
                            <a class="admin-record-card<?= (int) $member['id'] === $editId ? ' active' : '' ?>" href="/admin/members?<?= $escape(
    http_build_query(array_filter(['edit' => (int) $member['id'], 'q' => $q, 'role' => $role, 'status' => $status])),
) ?>">
                                <span class="admin-avatar"><?= $escape(mb_substr((string) $member['displayName'], 0, 1)) ?></span>
                                <span>
                                    <strong><?= $escape($member['displayName']) ?></strong>
                                    <small>@<?= $escape($member['username']) ?> · <?= $escape($member['email']) ?></small>
                                </span>
                                <em class="role-<?= $escape($member['role']) ?>"><?= $escape($member['role']) ?></em>
                                <i class="<?= (int) $member['active'] === 1 ? 'is-active' : 'is-inactive' ?>"><?= (int) $member['active'] === 1 ? '활성' : '비활성' ?></i>
                            </a>
                            <?php endforeach; ?>
                            <?php if($users===[]): ?>
                            <p class="empty-posts">조건에 맞는 회원이 없습니다.</p>
                            <?php endif; ?>
                        </div>
                    </section>
                    <?php endif; ?>
                    <?php if($showDetail): ?>
                    <aside class="board-detail-section admin-record-detail">
                        <?php if($createMode): ?>
                        <div class="section-title">
                            <div>
                                <p>회원 추가</p>
                                <h2>회원 등록</h2>
                                <small>아이디와 이메일은 중복 사용할 수 없습니다.</small>
                            </div>
                            <a href="/admin/members" aria-label="등록 취소">×</a>
                        </div>
                        <form method="post" class="settings-form admin-detail-form">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="create" />
                            <label>
                                아이디
                                <input
                                    name="username"
                                    pattern="[a-z0-9_]{3,30}"
                                    minlength="3"
                                    maxlength="30"
                                    required
                                    autocomplete="off"
                                    value="<?= $escape($_POST['username'] ?? '') ?>"
                                />
                                <small>영문 소문자, 숫자, 밑줄 3~30자</small>
                            </label>
                            <label>
                                표시 이름
                                <input name="displayName" maxlength="100" required value="<?= $escape($_POST['displayName'] ?? '') ?>" />
                            </label>
                            <label>
                                이메일
                                <input type="email" name="email" maxlength="190" required value="<?= $escape($_POST['email'] ?? '') ?>" />
                            </label>
                            <label>
                                권한
                                <select name="role">
                                    <option value="member">일반 회원</option>
                                    <option value="admin" <?= ($_POST['role'] ?? '') === 'admin' ? ' selected' : '' ?>>관리자</option>
                                    <?php if ($isOwnerOp): ?>
                                    <option value="owner" <?= ($_POST['role'] ?? '') === 'owner' ? ' selected' : '' ?>>소유자</option>
                                    <?php endif; ?>
                                </select>
                            </label>
                            <label>
                                비밀번호
                                <input
                                    type="password"
                                    name="password"
                                    minlength="8"
                                    required
                                    autocomplete="new-password"
                                    placeholder="8자 이상"
                                />
                            </label>
                            <label>
                                비밀번호 확인
                                <input
                                    type="password"
                                    name="password_confirm"
                                    minlength="8"
                                    required
                                    autocomplete="new-password"
                                />
                            </label>
                            <button type="submit">회원 등록</button>
                        </form>
                        <?php elseif($selected===null): ?>
                        <div class="admin-empty-detail">
                            <h2>회원 선택</h2>
                            <p>왼쪽 목록에서 회원을 선택하거나 회원 등록 버튼을 눌러 주세요.</p>
                        </div>
                        <?php else: ?>
                        <div class="section-title">
                            <div>
                                <p>회원 정보</p>
                                <h2><?= $escape($selected['displayName']) ?></h2>
                                <small>@<?= $escape($selected['username']) ?> · 가입 <?= $escape(substr((string) $selected['createdAt'], 0, 10)) ?></small>
                            </div>
                            <a href="/admin/members" aria-label="선택 해제">×</a>
                        </div>
                        <?php if ($selected['role'] === 'owner' && !$isOwnerOp): ?>
                        <div class="admin-alert error">총괄 관리자(소유자) 계정의 정보 및 비밀번호는 총괄 관리자만 수정할 수 있습니다.</div>
                        <div class="settings-form admin-detail-form">
                            <label>표시 이름<input disabled value="<?= $escape($selected['displayName']) ?>" /></label>
                            <label>이메일<input disabled value="<?= $escape($selected['email']) ?>" /></label>
                            <div class="field-grid">
                                <label>권한<input disabled value="소유자 (총괄 관리자)" /></label>
                                <label>상태<input disabled value="<?= (int) $selected['active'] === 1 ? '활성' : '비활성' ?>" /></label>
                            </div>
                        </div>
                        <?php else: ?>
                        <form method="post" class="settings-form admin-detail-form">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="update" />
                            <input type="hidden" name="user_id" value="<?= (int) $selected['id'] ?>" />
                            <label>
                                표시 이름
                                <input name="displayName" maxlength="100" required value="<?= $escape($selected['displayName']) ?>" />
                            </label>
                            <label>
                                이메일
                                <input type="email" name="email" required value="<?= $escape($selected['email']) ?>" />
                            </label>
                            <div class="field-grid">
                                <label>
                                    권한
                                    <select name="role">
                                        <option value="member" <?= $selected['role'] === 'member' ? ' selected' : '' ?>>일반 회원</option>
                                        <option value="admin" <?= $selected['role'] === 'admin' ? ' selected' : '' ?>>관리자</option>
                                        <?php if ($isOwnerOp): ?>
                                        <option value="owner" <?= $selected['role'] === 'owner' ? ' selected' : '' ?>>소유자</option>
                                        <?php endif; ?>
                                    </select>
                                </label>
                                <label>
                                    상태
                                    <select name="active">
                                        <option value="1" <?= (int) $selected['active'] === 1 ? ' selected' : '' ?>>활성</option>
                                        <option value="0" <?= (int) $selected['active'] === 0 ? ' selected' : '' ?>>비활성</option>
                                    </select>
                                </label>
                            </div>
                            <button type="submit">회원 정보 저장</button>
                        </form>
                        <form method="post" class="admin-password-form" data-confirm="이 회원의 비밀번호를 변경할까요?">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="password" />
                            <input type="hidden" name="user_id" value="<?= (int) $selected['id'] ?>" />
                            <label>
                                새 비밀번호
                                <input type="password" name="password" minlength="8" required placeholder="8자 이상" />
                            </label>
                            <button type="submit">비밀번호 변경</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" class="settings-form admin-detail-form">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="wallet" />
                            <input type="hidden" name="user_id" value="<?= (int) $selected['id'] ?>" />
                            <label>
                                재화 조정 (현재 보유: <?= (int) $memberWallet ?>)
                                <input type="number" name="delta" value="0" step="1" />
                                <small>지급은 양수, 차감은 음수로 입력하세요.</small>
                            </label>
                            <button type="submit">재화 적용</button>
                        </form>
                        <form method="post" class="settings-form admin-detail-form">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="grant-item" />
                            <input type="hidden" name="user_id" value="<?= (int) $selected['id'] ?>" />
                            <label>
                                아이템 지급·차감
                                <select name="item_id" required>
                                    <?php foreach($memberItems as $item): ?>
                                    <option value="<?= (int) $item['id'] ?>"><?= $escape($item['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                수량 변화
                                <input type="number" name="delta" value="1" step="1" />
                                <small>지급은 양수, 회수는 음수로 입력하세요.</small>
                            </label>
                            <button type="submit">아이템 적용</button>
                        </form>
                        <?php endif; ?>
                    </aside>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </body>
</html>
