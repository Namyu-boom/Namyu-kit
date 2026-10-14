<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$features = [
    '/board/notice' => ['공지사항', '운영 공지와 이용 안내를 확인합니다.'],
    '/characters' => ['캐릭터', '등록된 캐릭터를 확인하고 신청할 수 있습니다.'],
    '/world' => ['세계관', '세계관 문서와 설정을 확인합니다.'],
    '/explore' => ['탐색', '지역을 선택하고 탐색을 진행합니다.'],
    '/fishing' => ['낚시', '낚시터와 보유한 미끼를 확인합니다.'],
    '/inventory' => ['인벤토리', '보유한 재화와 아이템을 확인합니다.'],
    '/shop' => ['상점', '구매할 수 있는 아이템을 확인합니다.'],
    '/chat' => ['채팅', '참여 중인 채팅방을 확인합니다.'],
    '/mypage' => ['마이페이지', '내 정보와 대표 캐릭터를 관리합니다.'],
    '/login' => ['로그인', '회원 계정으로 로그인합니다.'],
    '/register' => ['회원가입', '새 회원 계정을 만듭니다.'],
];
[$title, $description] = $features[$path] ?? ['안내', '페이지를 준비하고 있습니다.'];
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title><?= $escape($title) ?> · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261014-21" />
    </head>
    <body>
        <a class="skip-link" href="#feature-content">본문으로 건너뛰기</a>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/board/notice">공지</a>
                <a href="/characters">캐릭터</a>
                <a href="/world">세계관</a>
                <a href="/explore">탐색</a>
            </nav>
            <a href="/admin">관리</a>
        </header>
        <main id="feature-content" class="feature-shell">
            <p class="feature-label">기능 안내</p>
            <h1><?= $escape($title) ?></h1>
            <p><?= $escape($description) ?></p>
            <nav class="feature-grid" aria-label="기능 메뉴">
                <?php foreach($features as $featurePath=>$feature): ?>
                <a href="<?= $escape($featurePath) ?>" <?= $featurePath === $path ? ' aria-current="page"' : '' ?>>
                    <strong><?= $escape($feature[0]) ?></strong>
                    <span><?= $escape($feature[1]) ?></span>
                </a>
                <?php endforeach; ?>
            </nav>
            <a class="feature-home" href="/home">홈으로 돌아가기</a>
        </main>
    </body>
</html>
