<?php
declare(strict_types=1);
if ($block['runtimeCollection'] === 'feature') {
    echo '<div class="template-feature">' . $featureHtml . '</div>';
    return;
}
if ($block['runtimeCollection'] === 'shortcuts') {
    echo '<nav class="community-shortcuts" aria-label="커뮤니티 메뉴">';
    foreach (
        [
            '/characters' => '캐릭터',
            '/world' => '세계관',
            '/explore' => '탐색',
            '/fishing' => '낚시',
            '/shop' => '상점',
            '/chat' => '채팅',
        ]
        as $href => $label
    ) {
        echo '<a href="' . $escape($href) . '">' . $escape($label) . '</a>';
    }
    echo '</nav>';
    return;
}
if ($block['runtimeCollection'] === 'login') {
    ?>
<form class="home-login-form" method="post" action="/login">
    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
    <input type="hidden" name="next" value="/home" />
    <strong>로그인</strong>
    <input type="text" name="identifier" placeholder="아이디 또는 이메일" aria-label="아이디 또는 이메일" autocomplete="username" required />
    <input type="password" name="password" placeholder="비밀번호" aria-label="비밀번호" autocomplete="current-password" required />
    <label><input type="checkbox" name="remember" value="1" /> 로그인 상태 유지</label>
    <button type="submit">로그인</button>
    <nav>
        <a href="/register">회원가입</a>
        <a href="/forgot-password">비밀번호 찾기</a>
    </nav>
</form>
<?php
    return;
}
$isCharacters = $block['runtimeCollection'] === 'characters';
$rows = $isCharacters ? $templateCharacters : $templatePosts;
$isGallery = $isCharacters || ($templateBoard['displayType'] ?? '') === 'gallery';
?>
<div class="template-collection">
    <?php if(!$isCharacters&&$templateBoard===null): ?>
    <p>표시할 수 있는 게시판이 없습니다.</p>
    <?php else: ?>
    <div class="template-collection-toolbar">
        <strong><?= $escape($isCharacters ? '캐릭터 목록' : $templateBoard['name']) ?></strong>
        <?php if($isCharacters): ?>
        <a href="/characters?mode=apply">캐릭터 신청</a>
        <?php elseif($pageKey!=='home'&&namyu_can_write_board($templateBoard)): ?>
        <a href="/board/<?= $escape($templateBoard['slug']) ?>?mode=write">글쓰기</a>
        <?php endif; ?>
    </div>
    <div class="<?= $isGallery ? 'template-collection-grid' : 'template-collection-list' ?>">
        <?php
        foreach($rows as $row):
                $href=$row['href']??($isCharacters?'/characters?id='.(int)$row['id']:'/board/'.$templateBoard['slug'].'?id='.(int)$row['id']);
                $image=namyu_safe_link($isCharacters?($row['imagePath']??''):($row['thumbnailPath']??''));
        ?>
        <a class="template-collection-item" href="<?= $escape($href) ?>">
            <?php if($isGallery): ?>
            <?php if($image!==''): ?>
            <img src="<?= $escape($image) ?>" alt="" loading="lazy" />
            <?php else: ?>
            <span class="gallery-placeholder">이미지 없음</span>
            <?php endif; ?>
            <?php endif; ?>
            <strong><?= $escape($isCharacters ? $row['name'] : $row['title']) ?></strong>
            <small><?= $escape(
    $isCharacters
        ? $row['summary'] ?? ''
        : ($row['authorName'] ?? '') . ' · ' . substr((string) ($row['createdAt'] ?? ''), 0, 10),
) ?></small>
        </a>
        <?php endforeach; ?>
        <?php if($rows===[]): ?>
        <p>등록된 <?= $isCharacters ? '공개 캐릭터' : '공개 게시글' ?>가 없습니다.</p>
        <?php endif; ?>
    </div>
    <?php if(!$isCharacters): ?>
    <a class="template-collection-more" href="/board/<?= $escape($templateBoard['slug']) ?>?mode=list">전체 게시글 보기</a>
    <?php endif; ?>
    <?php endif; ?>
</div>
