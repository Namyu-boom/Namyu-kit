<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$pageKey = namyu_page_key($pageKey ?? 'home');
$pageMeta = namyu_editable_pages()[$pageKey];
$document = isset($draftPreview) && $draftPreview === true ? namyu_page_draft($pageKey) : namyu_page_document($pageKey);
$document['canvas'] = is_array($document['canvas'] ?? null) ? $document['canvas'] : [];

$seo = is_array($document['seo'] ?? null) ? $document['seo'] : [];
$seoTitle = trim((string) ($seo['title'] ?? ''));
if ($seoTitle !== '') {
    $pageMeta['label'] = $seoTitle;
}
$width = max(720, (int) ($document['canvas']['width'] ?? 1100));
$height = max(400, (int) ($document['canvas']['height'] ?? 720));
$bgImage = trim((string) ($document['canvas']['backgroundImage'] ?? ''));
if ($bgImage !== '' && preg_match('#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#', $bgImage) !== 1) {
    $bgImage = '';
}
$blocks = namyu_visible_blocks($document);
$runtimeTemplateKey = $pageKey;
foreach (namyu_menu_templates() as $menuTemplate) {
    if (($menuTemplate['pageKey'] ?? '') === $pageKey) {
        $runtimeTemplateKey = (string) ($menuTemplate['sourceTemplateKey'] ?? $pageKey);
        break;
    }
}
$runtimeTemplateKey = namyu_template_source($runtimeTemplateKey);
$templateBoard = null;
$templatePosts = [];
$templateCharacters = [];
if (str_starts_with($runtimeTemplateKey, 'board-')) {
    $routeSlug = preg_match('#^/board/([a-z0-9-]+)$#', (string) ($path ?? ''), $routeMatch) === 1 ? $routeMatch[1] : '';
    $requestedBoard =
        $routeSlug !== '' ? $routeSlug : preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_GET['board'] ?? '')));
    $templateBoard = $requestedBoard !== '' ? namyu_board_by_slug($requestedBoard) : null;
    if ($requestedBoard === '') {
        foreach (namyu_boards() as $availableBoard) {
            if (namyu_can_read_board($availableBoard)) {
                $templateBoard = $availableBoard;
                break;
            }
        }
    }
    if (is_array($templateBoard) && !namyu_can_read_board($templateBoard)) {
        http_response_code(403);
    }
    if (is_array($templateBoard) && namyu_can_read_board($templateBoard)) {
        $templatePosts = namyu_public_board_posts(
            (int) $templateBoard['id'],
            max(1, (int) $templateBoard['postsPerPage']),
            0,
            mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80),
            mb_substr(trim((string) ($_GET['category'] ?? '')), 0, 60),
        );
    }
}
require __DIR__ . '/template-feature.php';
if ($runtimeTemplateKey === 'character-list' || $pageKey === 'home') {
    $templateCharacters = namyu_characters(false, trim((string) ($_GET['q'] ?? '')));
}
if ($pageKey === 'home') {
    $templateBoard = ['name' => '공지사항', 'slug' => 'notice', 'displayType' => 'list'];
    $templatePosts = namyu_notice_feed(5);
    foreach ($blocks as &$homeBlock) {
        if (($homeBlock['id'] ?? '') === 'hero-orbit') {
            $homeBlock['runtimeCollection'] = 'characters';
            $homeBlock['link'] = '';
        }
        if (($homeBlock['id'] ?? '') === 'notice' && $templateBoard !== null) {
            $homeBlock['runtimeCollection'] = 'posts';
            $homeBlock['link'] = '';
        }
        if (($homeBlock['id'] ?? '') === 'quick-menu') {
            $homeBlock['runtimeCollection'] = 'shortcuts';
            $homeBlock['link'] = '';
        }
    }
    unset($homeBlock);
}
$currentCharacter = namyu_current_character();
foreach ($blocks as &$runtimeBlock) {
    if (($runtimeBlock['type'] ?? '') !== 'profile') {
        continue;
    }
    if ($pageKey === 'home' && namyu_current_user() === null) {
        $runtimeBlock['runtimeCollection'] = 'login';
        $runtimeBlock['link'] = '';
        continue;
    }
    $runtimeBlock['link'] =
        $currentCharacter !== null
            ? '/characters?id=' . (int) $currentCharacter['id']
            : (namyu_current_user() === null
                ? '/login'
                : '/characters?mode=apply');
    $runtimeBlock['content'] =
        $currentCharacter !== null
            ? "내 캐릭터\n{$currentCharacter['name']}\n{$currentCharacter['subtitle']}\n프로필 보기 →"
            : "내 캐릭터\n로그인하면 대표 캐릭터가 표시됩니다.\n로그인하기 →";
}
unset($runtimeBlock);
foreach ($blocks as &$runtimeBlock) {
    $type = (string) ($runtimeBlock['type'] ?? '');
    if ($featureHtml !== '' && (($runtimeBlock['id'] ?? '') === 'template-content' || $type === 'board-region')) {
        $runtimeBlock['runtimeCollection'] = 'feature';
        $runtimeBlock['link'] = '';
    }
    if ($type === 'board' && str_starts_with($runtimeTemplateKey, 'board-') && !isset($runtimeBlock['runtimeCollection'])) {
        $runtimeBlock['runtimeCollection'] = 'posts';
        $runtimeBlock['link'] = '';
    }
    if ($runtimeTemplateKey === 'character-list' && ($runtimeBlock['id'] ?? '') === 'template-content') {
        $runtimeBlock['runtimeCollection'] = 'characters';
        $runtimeBlock['link'] = '';
    }
    if (
        in_array($type, ['card', 'profile'], true) &&
        str_contains($runtimeTemplateKey, 'character') &&
        $currentCharacter !== null
    ) {
        $runtimeBlock['content'] =
            $currentCharacter['name'] .
            "\n" .
            $currentCharacter['subtitle'] .
            (namyu_growth_enabled() ? "\n성장 단계: " . ($currentCharacter['stageSlug'] ?? '') : '');
    }
}
unset($runtimeBlock);
foreach ($blocks as &$runtimeBlock) {
    if (($runtimeBlock['binding'] ?? '') !== '') {
        $runtimeBlock['link'] = namyu_runtime_function_link($runtimeBlock);
    }
}
unset($runtimeBlock);
$weatherSpeed = max(1, min(10, (float) ($document['canvas']['effectSpeed'] ?? 5)));
$weatherOpacity = max(0, min(100, (int) ($document['canvas']['effectOpacity'] ?? 55))) / 100;
$mobile = is_array($document['mobile'] ?? null) ? $document['mobile'] : [];
$mobileEnabled = ($mobile['enabled'] ?? false) === true;
$mobileHeight = max(400, (int) ($mobile['height'] ?? 1080));
$mobileBlocks = is_array($mobile['blocks'] ?? null) ? $mobile['blocks'] : [];
$tablet = is_array($document['tablet'] ?? null) ? $document['tablet'] : [];
$tabletEnabled = ($tablet['enabled'] ?? false) === true;
$tabletHeight = max(480, (int) ($tablet['height'] ?? 1080));
$tabletBlocks = is_array($tablet['blocks'] ?? null) ? $tablet['blocks'] : [];
$headerDesign = array_replace(
    [
        'layout' => 'left',
        'height' => 76,
        'background' => '#f0e9f5',
        'text' => '#403747',
        'accent' => '#816d8e',
        'dropdown' => '#fffdfd',
        'border' => '#ded3e4',
        'logoStyle' => 'circle',
        'visibility' => 'all',
        'sticky' => false,
        'shadow' => false,
    ],
    is_array($site['header']['design'] ?? null) ? $site['header']['design'] : [],
);
$headerDocument = namyu_page_document('common-header');
$headerBlocks = namyu_visible_blocks($headerDocument);
$headerWidth = max(720, min(2560, (int) ($headerDocument['canvas']['width'] ?? 1920)));
$headerHeight = max(480, (int) ($headerDocument['canvas']['height'] ?? 1080));
?>
<style nonce="<?= $escape($styleNonce) ?>">
    
    .published-page{--weather-speed:<?= $weatherSpeed ?>;--weather-opacity:<?= $weatherOpacity ?>}.published-header{--header-height:<?= max(56, min(120, (int) $headerDesign['height'])) ?>px;--header-bg:<?= $escape(namyu_color($headerDesign['background'], '#f0e9f5')) ?>;--header-text:<?= $escape(namyu_color($headerDesign['text'], '#403747')) ?>;--header-accent:<?= $escape(namyu_color($headerDesign['accent'], '#816d8e')) ?>;--header-dropdown:<?= $escape(namyu_color($headerDesign['dropdown'], '#fffdfd')) ?>;--header-border:<?= $escape(namyu_color($headerDesign['border'], '#ded3e4')) ?>}<?php if($tabletEnabled&&($document['mode']??'free')!=='grid'): ?>@media(min-width:721px) and (max-width:1199px){.published-page{aspect-ratio:1024/<?= $tabletHeight ?>}<?php foreach($tabletBlocks as $tabletId=>$layout): $safeTabletId=preg_replace('/[^a-zA-Z0-9_-]/','',(string)$tabletId); ?>#block-<?= $escape($safeTabletId) ?>{left:<?= ((int) ($layout['x'] ?? 0) / 1024) * 100 ?>%!important;top:<?= ((int) ($layout['y'] ?? 0) / $tabletHeight) * 100 ?>%!important;width:<?= ((int) ($layout['width'] ?? 100) / 1024) * 100 ?>%!important;height:<?= ((int) ($layout['height'] ?? 80) / $tabletHeight) * 100 ?>%!important;<?= ($layout['hidden'] ?? false) === true ? 'display:none!important;' : '' ?>}<?php endforeach; ?>}<?php endif; ?><?php if($mobileEnabled&&($document['mode']??'free')!=='grid'): ?>@media(max-width:720px){.published-page{aspect-ratio:390/<?= $mobileHeight ?>}<?php foreach($mobileBlocks as $mobileId=>$layout): $safeMobileId=preg_replace('/[^a-zA-Z0-9_-]/','',(string)$mobileId); ?>#block-<?= $escape($safeMobileId) ?>{left:<?= ((int) ($layout['x'] ?? 0) / 390) * 100 ?>%!important;top:<?= ((int) ($layout['y'] ?? 0) / $mobileHeight) * 100 ?>%!important;width:<?= ((int) ($layout['width'] ?? 100) / 390) * 100 ?>%!important;height:<?= ((int) ($layout['height'] ?? 80) / $mobileHeight) * 100 ?>%!important;<?= ($layout['hidden'] ?? false) === true ? 'display:none!important;' : '' ?>}<?php endforeach; ?>}<?php endif; ?>

<?= namyu_device_layout_css($document, '#block-') ?>
</style>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title><?= $escape($pageMeta['label']) ?> · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261026-1" />
        <script src="/assets/js/common/space-effects.js?v=20261014-10" defer></script>
        <style nonce="<?= $escape($styleNonce) ?>">
            
            :root{--page-width:<?= $width ?>;--page-height:<?= $height ?>;--page-bg:<?= $escape(namyu_color($document['canvas']['background'] ?? '', '#09090c')) ?>}.published-page{overflow:<?= ($document['canvas']['overflow'] ?? '') === 'hidden' ? 'hidden' : 'visible' ?><?= $bgImage !== '' ? ';background-image:url(\'' . $escape($bgImage) . '\')!important;background-size:cover!important;background-position:center;background-repeat:no-repeat' : '' ?>}<?= namyu_grid_css($document, '.published-page', '.published-block') ?><?php foreach($blocks as $block): $id=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($block['id']??'')); $style=is_array($block['style']??null)?$block['style']:[]; $effect=is_array($block['effect']??null)?$block['effect']:[]; $hover=is_array($block['hover']??null)?$block['hover']:[]; ?>#block-<?= $escape($id) ?>{left:<?= ((int) ($block['x'] ?? 0) / $width) * 100 ?>%;top:<?= ((int) ($block['y'] ?? 0) / $height) * 100 ?>%;width:<?= ((int) ($block['width'] ?? 100) / $width) * 100 ?>%;height:<?= ((int) ($block['height'] ?? 100) / $height) * 100 ?>%;z-index:<?= (int) ($block['zIndex'] ?? 1) ?>;font-size:<?= ((float) ($style['fontSize'] ?? 18) / $width) * 100 ?>cqw;line-height:<?= ((float) ($style['lineHeight'] ?? (float) ($style['fontSize'] ?? 18) * 1.5) / $width) * 100 ?>cqw;letter-spacing:<?= ((float) ($style['letterSpacing'] ?? 0) / $width) * 100 ?>cqw;padding:<?= (12 / $width) * 100 ?>cqw;text-align:<?= namyu_text_align($style) ?>;color:<?= $escape(namyu_color($style['color'] ?? '', '#f0e9f5')) ?>;background:<?= ($style['background'] ?? '') === 'transparent'
    ? 'transparent'
    : $escape(namyu_color($style['background'] ?? '', '#11111a')) ?>;border-radius:<?= max(0, (int) ($style['borderRadius'] ?? 0)) ?>px;border:<?= max(0, min(30, (int) ($style['borderWidth'] ?? 0))) ?>px solid <?= $escape(namyu_color($style['borderColor'] ?? '', '#ded3e4')) ?>;--effect-distance:<?= max(0, min(500, (int) ($effect['distance'] ?? 30))) ?>px;--hover-distance:<?= max(0, min(100, (int) ($hover['distance'] ?? 8))) ?>px;--hover-color:<?= $escape(namyu_color($hover['color'] ?? '', '#ffffff')) ?>;--hover-background:<?= $escape(namyu_color($hover['background'] ?? '', '#816d8e')) ?>;--hover-duration:<?= max(50, min(5000, (int) ($hover['duration'] ?? 220))) ?>ms;animation-duration:<?= max(100, min(30000, (int) ($effect['duration'] ?? 700))) ?>ms;animation-delay:<?= max(0, min(30000, (int) ($effect['delay'] ?? 0))) ?>ms}<?php endforeach; ?>
        
        </style>
    </head>
    <body class="page-<?= $escape($pageKey) ?>">
        <canvas class="space-effects" aria-hidden="true"></canvas>
        <a class="skip-link" href="#page-content">본문으로 건너뛰기</a>
        <?php require __DIR__.'/common-layer.php'; ?>
        <main id="page-content" class="published-shell<?= $pageKey === 'intro' ? ' is-intro' : '' ?>">
            <section
                class="published-page <?= ($document['mode'] ?? 'free') === 'grid' ? 'grid-mode' : 'free-mode' ?><?= $mobileEnabled ? ' has-mobile-layout' : '' ?> canvas-effect-<?= $escape((string) ($document['canvas']['effect'] ?? 'none')) ?>"
                data-rain-splat="<?= $document['canvas']['rainSplat'] ?? true ? '1' : '0' ?>"
                data-rain-back-row="<?= $document['canvas']['rainBackRow'] ?? true ? '1' : '0' ?>"
                aria-label="<?= $escape($pageMeta['label']) ?>"
            >
                <?php
                foreach($blocks as $block): $id=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($block['id']??'')); $type=(string)($block['type']??'text'); $link=namyu_safe_link($block['link']??''); $tag=$link!==''?'a':'div'; $effect=is_array($block['effect']??null)?$block['effect']:[]; $effectName=(string)($effect['name']??'none'); $iteration=($effect['iteration']??'')==='infinite'?' effect-infinite':''; $hover=is_array($block['hover']??null)?$block['hover']:[]; $hoverName=(string)($hover['name']??'none'); $fontFamily=(string)($block['style']['fontFamily']??($type==='text'?'display':'body'));
                ?>
                <<?= $tag ?>
                    id="block-<?= $escape($id) ?>"
                    class="published-block published-<?= $escape($type) ?> font-<?= $escape($fontFamily) ?> effect-<?= $escape($effectName) ?><?= $iteration ?> hover-<?= $escape($hoverName) ?>"
                    <?= $link !== '' ? ' href="' . $escape($link) . '"' : '' ?>
                >
                    <?php if(isset($block['runtimeCollection'])): ?>
                    <?php require __DIR__.'/template-collection.php'; ?>
                    <?php elseif($type==='code'): ?>
                    <?= namyu_code_frame_html($block) ?>
                    <?php elseif($type==='image'&&($block['source']??'')!==''): ?>
                    <img src="<?= $escape($block['source']) ?>" alt="<?= $escape($block['content'] ?? '') ?>" />
                    <?php elseif($type==='navigation'): ?>
                    <?= namyu_public_menu_html($site['header']['menu'] ?? []) ?>
                    <?php else: ?>
                    <span class="block-content"><?= $escape($type === 'image' ? '이미지를 선택해 주세요' : $block['content'] ?? '') ?></span>
                    <?php endif; ?>
                </<?= $tag ?>>
                <?php endforeach; ?>
            </section>
        </main>
    </body>
</html>
