<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$editId = max(0, (int) ($_GET['edit'] ?? 0));
$id = max(0, (int) ($_GET['id'] ?? $editId));
$mode = $editId > 0 || isset($_GET['new']) ? 'form' : ($id > 0 ? 'detail' : 'list');
$item = $id ? namyu_item($id, true) : null;
if ($id && !$item) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        if (namyu_delete_item((int) ($_POST['item_id'] ?? 0))) {
            namyu_redirect('/admin/items?deleted=1');
        }
        $error = '사용 중인 아이템은 삭제할 수 없습니다.';
    } else {
        if (($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $image = namyu_store_uploaded_image($_FILES['image'] ?? null);
            if (!$image) {
                $error = '이미지 파일을 확인해 주세요.';
            } else {
                $_POST['imagePath'] = $image;
            }
        }
        if ($error === '') {
            $saved = namyu_save_item($_POST, (int) ($_POST['item_id'] ?? 0) ?: null);
            if ($saved) {
                namyu_redirect('/admin/items?id=' . $saved . '&saved=1');
            }
            $error = '이름과 카테고리를 확인해 주세요. 배치된 가구의 카테고리는 변경할 수 없습니다.';
        }
        $mode = 'form';
        $item = array_replace($item ?? [], $_POST);
    }
}
$categories = namyu_item_categories();
$q = trim((string) ($_GET['q'] ?? ''));
$categoryFilter = (int) ($_GET['category'] ?? 0);
$items =
    $mode === 'list'
        ? array_values(
            array_filter(
                namyu_items(true),
                static fn(array $row): bool => ($q === '' || mb_stripos($row['name'], $q) !== false) &&
                    (!$categoryFilter || (int) $row['categoryId'] === $categoryFilter),
            ),
        )
        : [];
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>아이템 관리</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261026-1" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU</a>
                <nav></nav>
            </aside>
            <main>
                <header>
                    <div><h1><?= $mode === 'list' ? '아이템 목록' : ($mode === 'form' ? '아이템 편집' : '아이템 상세') ?></h1></div>
                    <nav>
                        <a href="/admin/items">목록</a>
                        <a href="/admin/items?new=1">아이템 등록</a>
                        <a href="/admin/item-categories">카테고리 관리</a>
                    </nav>
                </header>
                <?php if($error!==''): ?>
                <p class="admin-alert error"><?= $escape($error) ?></p>
                <?php endif; ?>
                <?php if(isset($_GET['saved'])): ?>
                <p class="admin-alert success">저장했습니다.</p>
                <?php endif; ?>
                <?php if($mode==='list'): ?>
                <form method="get" class="board-search-form">
                    <input name="q" value="<?= $escape($q) ?>" placeholder="아이템 검색" />
                    <select name="category">
                        <option value="0">전체 카테고리</option>
                        <?php foreach($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>" <?= $categoryFilter === (int) $category['id'] ? ' selected' : '' ?>><?= $escape($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button>검색</button>
                </form>
                <section class="board-detail-section">
                    <div class="board-post-list">
                        <?php foreach($items as $row): ?>
                        <article>
                            <div>
                                <strong><?= $escape($row['name']) ?></strong>
                                <span><?= $escape($row['categoryName'] ?? '기타') ?> · 구매가 <?= (int) $row['price'] ?> · 판매가 <?= (int) $row['sell_price'] ?> · <?= $row['shop_enabled'] ? '상점 노출' : '상점 미노출' ?> · <?= $row['can_sell'] ? '판매 가능' : '판매 불가' ?> · <?= $row['can_gift'] ? '선물 가능' : '선물 불가' ?> · <?= $escape($row['status']) ?></span>
                            </div>
                            <a href="/admin/items?id=<?= (int) $row['id'] ?>">상세 보기</a>
                        </article>
                        <?php endforeach; ?>
                        <?php if(!$items): ?>
                        <p>아이템이 없습니다.</p>
                        <?php endif; ?>
                    </div>
                </section>
                <?php elseif($mode==='detail'): ?>
                <section class="board-detail-section">
                    <h2><?= $escape($item['name']) ?></h2>
                    <p><?= $escape($item['categoryName'] ?? '기타') ?> · 구매가 <?= (int) $item['price'] ?> · 판매가 <?= (int) $item['sell_price'] ?></p>
                    <p><?= nl2br($escape($item['description'])) ?></p>
                    <?php if($item['imagePath']): ?>
                    <img class="board-detail-image" src="<?= $escape($item['imagePath']) ?>" alt="<?= $escape($item['name']) ?>" />
                    <?php endif; ?>
                    <a href="/admin/items?edit=<?= (int) $item['id'] ?>">수정</a>
                    <form method="post" data-confirm="아이템을 삭제할까요?" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="delete" />
                        <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>" />
                        <button>삭제</button>
                    </form>
                </section>
                <?php else: ?>
                <form method="post" enctype="multipart/form-data" class="settings-form">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="item_id" value="<?= (int) ($item['id'] ?? 0) ?>" />
                    <input type="hidden" name="imagePath" value="<?= $escape($item['imagePath'] ?? '') ?>" />
                    <label>
                        이름
                        <input name="name" maxlength="120" required value="<?= $escape($item['name'] ?? '') ?>" />
                    </label>
                    <label>
                        카테고리
                        <select name="categoryId" required>
                            <?php foreach($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= (int) ($item['categoryId'] ?? 0) === (int) $category['id'] ? ' selected' : '' ?>><?= $escape($category['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        상점 구매가
                        <input name="price" type="number" min="0" max="1000000000" value="<?= (int) ($item['price'] ?? 0) ?>" />
                    </label>
                    <label>보유품 판매가<input name="sell_price" type="number" min="0" max="1000000000" value="<?= (int) ($item['sell_price'] ?? 0) ?>"></label>
                    <?php foreach (['shop_enabled'=>'상점에 표시', 'can_sell'=>'보유품 판매 허용', 'can_gift'=>'다른 캐릭터에게 선물 허용'] as $field=>$label): ?>
                    <label><?= $escape($label) ?><select name="<?= $escape($field) ?>"><option value="1" <?= ($item[$field] ?? ($field==='can_sell'?0:1)) ? 'selected' : '' ?>>허용</option><option value="0" <?= !($item[$field] ?? ($field==='can_sell'?0:1)) ? 'selected' : '' ?>>허용 안 함</option></select></label>
                    <?php endforeach; ?>
                    <label>사용 효과<select name="can_use"><option value="0" <?= empty($item['can_use'])?'selected':'' ?>>사용 불가</option><option value="1" <?= !empty($item['can_use'])?'selected':'' ?>>사용 시 1개 소모</option></select></label>
                    <label>영구 증가 스탯<select name="stat_key"><option value="">없음</option><?php foreach(namyu_character_stats() as $stat): ?><option value="<?= $escape($stat['key']) ?>" <?= ($item['stat_key']??'')===$stat['key']?'selected':'' ?>><?= $escape($stat['label']) ?></option><?php endforeach; ?></select></label>
                    <label>스탯 증가량 (개당)<input type="number" name="stat_effect" min="0" max="10000" value="<?= (int)($item['stat_effect']??0) ?>"></label>
                    <p>지정한 스탯을 영구 증가시킵니다. 스탯의 최대치를 넘지 않습니다.</p>
                    <label>체력 증감량<input type="number" name="hp_effect" min="-10000" max="10000" value="<?= (int)($item['hp_effect']??0) ?>"></label>
                    <label>마력 증감량<input type="number" name="mp_effect" min="-10000" max="10000" value="<?= (int)($item['mp_effect']??0) ?>"></label>
                    <p>양수는 회복, 음수는 감소입니다. 현재 수치는 0~캐릭터 최대치로 제한합니다. 전투 중 사용은 한 턴을 소모합니다.</p>
                    <label>
                        공개 상태
                        <select name="status">
                            <?php foreach(['published'=>'공개','draft'=>'초안','hidden'=>'숨김'] as $value=>$label): ?>
                            <option value="<?= $value ?>" <?= ($item['status'] ?? 'published') === $value ? ' selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        이미지
                        <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" />
                    </label>
                    <label>
                        설명
                        <textarea name="description" rows="8"><?= $escape($item['description'] ?? '') ?></textarea>
                    </label>
                    <button>저장</button>
                </form>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
