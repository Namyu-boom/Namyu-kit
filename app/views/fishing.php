<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
$result = $_SESSION['fishing_result'] ?? null;
unset($_SESSION['fishing_result']);
$error = '';
$spotId = max(0, (int) ($_GET['spot'] ?? 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user === null) {
        namyu_redirect('/login?next=/fishing');
    } elseif (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } elseif (($_POST['action'] ?? '') === 'chat') {
        $postSpot = max(0, (int) ($_POST['spot_id'] ?? 0));
        namyu_post_spot_message((int) $user['id'], $postSpot, (string) ($_POST['body'] ?? ''));
        namyu_redirect('/fishing?spot=' . $postSpot . '#chat');
    } else {
        $postSpot = max(0, (int) ($_POST['spot_id'] ?? 0));
        $outcome = namyu_run_fishing((int) $user['id'], $postSpot);
        if ($outcome === null) {
            $error = '낚시터 상태를 확인하거나 3초 뒤 다시 시도해 주세요.';
        } else {
            $_SESSION['fishing_result'] = $outcome;
            namyu_redirect('/fishing?spot=' . $postSpot);
        }
    }
}
$collection = $user !== null ? namyu_fishing_collection((int) $user['id']) : [];
$spots = namyu_fishing_spots(false);
$selectedSpot = null;
foreach ($spots as $spot) {
    if ((int) $spot['id'] === $spotId) {
        $selectedSpot = $spot;
    }
}
$messages = $selectedSpot !== null ? namyu_spot_messages((int) $selectedSpot['id']) : [];
$resultStatus = '';
if (is_array($result)) {
    $resultStatus = (string) ($result['status'] ?? '');
    if ($resultStatus === '' && (string) ($result['name'] ?? '') !== '') {
        $resultStatus = 'catch';
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>낚시 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/base.css?v=20261014-13" />
        <link rel="stylesheet" href="/assets/css/published-page.css?v=20261014-13" />
        <link rel="stylesheet" href="/assets/css/fishing.css?v=20261014-13" />
        <script src="/assets/js/fishing.js?v=20261014-13" defer></script>
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/fishing" aria-current="page">낚시</a>
                <a href="/inventory">인벤토리</a>
                <a href="/shop">상점</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <?php if($selectedSpot!==null): ?>
            <header class="notice-heading">
                <p><a href="/fishing">← 낚시터 목록</a></p>
                <h1><?= $escape($selectedSpot['name']) ?></h1>
                <span><?= $escape($selectedSpot['description']) ?></span>
            </header>
            <?php if($error!==''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <section class="fishing-stage">
                <?php if($resultStatus==='catch'): ?>
                <div class="fishing-result is-catch" role="status">
                    <?php if(($result['imagePath']??'')!==''): ?>
                    <img src="<?= $escape($result['imagePath']) ?>" alt="<?= $escape($result['name'] ?? '') ?>" />
                    <?php else: ?>
                    <div class="fishing-result-icon">🐟</div>
                    <?php endif; ?>
                    <strong><?= $escape($result['name'] ?? '') ?>을(를) 낚았어요!</strong>
                    <?php if((int)($result['rewardCurrency']??0)>0): ?>
                    <small><?= $escape(namyu_currency_name()) ?> +<?= (int) $result['rewardCurrency'] ?></small>
                    <?php endif; ?>
                </div>
                <?php elseif($resultStatus==='miss'): ?>
                <div class="fishing-result is-miss" role="status">
                    <div class="fishing-result-icon">💧</div>
                    <strong>아쉽게 놓쳤어요…</strong>
                    <small>다시 던져 보세요.</small>
                </div>
                <?php else: ?>
                <div class="fishing-result is-idle">
                    <div class="fishing-result-icon">🎣</div>
                    <small>찌를 던져 입질을 기다려 보세요.</small>
                </div>
                <?php endif; ?>
                <?php if($user!==null): ?>
                <form method="post" class="fishing-cast-form" data-cast>
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="fish" />
                    <input type="hidden" name="spot_id" value="<?= (int) $selectedSpot['id'] ?>" />
                    <button type="submit" class="fishing-cast-button">낚시하기</button>
                    <span class="fishing-casting" hidden>🎣 던지는 중…</span>
                </form>
                <?php else: ?>
                <p><a href="/login?next=/fishing">로그인</a> 후 낚시할 수 있어요.</p>
                <?php endif; ?>
            </section>
            <section id="chat" class="fishing-chat">
                <h2>낚시터 채팅</h2>
                <div class="fishing-chat-log">
                    <?php foreach($messages as $message): ?>
                    <p><strong><?= $escape($message['authorName'] ?? '알 수 없음') ?></strong> <?= $escape($message['body']) ?> <time><?= $escape(substr((string) $message['createdAt'], 11, 5)) ?></time></p>
                    <?php endforeach; ?>
                    <?php if($messages===[]): ?>
                    <p class="notice-empty">아직 대화가 없어요. 먼저 인사해 보세요!</p>
                    <?php endif; ?>
                </div>
                <?php if($user!==null): ?>
                <form method="post" class="fishing-chat-form">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="action" value="chat" />
                    <input type="hidden" name="spot_id" value="<?= (int) $selectedSpot['id'] ?>" />
                    <input name="body" maxlength="500" required placeholder="메시지를 입력하세요" />
                    <button type="submit">보내기</button>
                </form>
                <?php else: ?>
                <p><a href="/login?next=/fishing">로그인</a> 후 채팅할 수 있어요.</p>
                <?php endif; ?>
            </section>
            <?php else: ?>
            <header class="notice-heading">
                <p>낚시</p>
                <h1>낚시</h1>
                <span>낚시터를 선택해 낚시하고 다른 캐릭터와 대화해요.</span>
            </header>
            <?php if($error!==''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <div class="public-gallery-list">
                <?php foreach($spots as $spot): ?>
                <a href="/fishing?spot=<?= (int) $spot['id'] ?>" class="fishing-spot-card">
                    <span class="gallery-placeholder">낚시터</span>
                    <strong><?= $escape($spot['name']) ?></strong>
                    <small><?= $escape($spot['description']) ?></small>
                </a>
                <?php endforeach; ?>
                <?php if($spots===[]): ?>
                <p class="notice-empty">공개된 낚시터가 없습니다.</p>
                <?php endif; ?>
            </div>
            <section>
                <h2>내 도감</h2>
                <div class="public-gallery-list">
                    <?php foreach($collection as $fish): ?>
                    <article>
                        <?php if(($fish['imagePath']??'')!==''): ?>
                        <img src="<?= $escape($fish['imagePath']) ?>" alt="" />
                        <?php else: ?>
                        <span class="gallery-placeholder">🐟</span>
                        <?php endif; ?>
                        <strong><?= $escape($fish['name']) ?></strong>
                        <small><?= $escape($fish['spotName']) ?></small>
                    </article>
                    <?php endforeach; ?>
                    <?php if($collection===[]): ?>
                    <p class="notice-empty">아직 낚은 물고기가 없습니다.</p>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>
        </main>
    </body>
</html>
