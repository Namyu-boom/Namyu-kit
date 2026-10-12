<?php
declare(strict_types=1);
$escape=static fn(mixed $value):string=>namyu_escape($value);$user=namyu_current_user();$error='';$success='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if($user===null)namyu_redirect('/login?next=/shop');
    elseif(!namyu_verify_csrf())$error='요청이 만료되었습니다. 다시 시도해 주세요.';
    elseif(namyu_buy_item((int)$user['id'],max(0,(int)($_POST['item_id']??0)),max(1,(int)($_POST['quantity']??1))))$success='구매했습니다.';
    else $error='구매할 수 없습니다. 재화와 상품 상태를 확인해 주세요.';
}
$items=namyu_items(false);$balance=$user!==null?namyu_wallet((int)$user['id']):0;
?>
<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>상점 · <?= $escape($site['name']??'NAMYU') ?></title><link rel="stylesheet" href="/assets/css/base.css"><link rel="stylesheet" href="/assets/css/published-page.css"></head><body><header class="published-header"><a href="/home"><b>N</b><?= $escape($site['name']??'NAMYU') ?></a><nav><a href="/explore">탐색</a><a href="/fishing">낚시</a><a href="/shop" aria-current="page">상점</a><a href="/inventory">인벤토리</a></nav><a href="/mypage">마이페이지</a></header><main class="notice-shell"><header class="notice-heading"><p>SHOP</p><h1>상점</h1><span><?= $user!==null?'보유 재화 '.(int)$balance:'로그인 후 구매할 수 있습니다.' ?></span></header><?php if($success!==''): ?><p class="board-form-error"><?= $escape($success) ?></p><?php endif; ?><?php if($error!==''): ?><p class="board-form-error"><?= $escape($error) ?></p><?php endif; ?><div class="public-gallery-list"><?php foreach($items as $item): ?><article><?php if(($item['imagePath']??'')!==''): ?><img src="<?= $escape($item['imagePath']) ?>" alt=""><?php else: ?><span class="gallery-placeholder">ITEM</span><?php endif; ?><strong><?= $escape($item['name']) ?></strong><small><?= $escape($item['description']) ?></small><form method="post"><input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>"><input type="number" name="quantity" min="1" max="99" value="1"><button type="submit"><?= (int)$item['price'] ?> 구매</button></form></article><?php endforeach; ?><?php if($items===[]): ?><p class="notice-empty">판매 중인 상품이 없습니다.</p><?php endif; ?></div></main></body></html>
