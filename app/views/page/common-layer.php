<?php
$escape = static fn(mixed $value): string => namyu_escape($value);
$headerDesign = array_replace(
    ['visibility' => 'all', 'sticky' => false, 'shadow' => false],
    is_array($site['header']['design'] ?? null) ? $site['header']['design'] : [],
);
$headerDocument = namyu_page_document('common-header');
$headerBlocks = namyu_visible_blocks($headerDocument);
$headerWidth = max(720, min(2560, (int) ($headerDocument['canvas']['width'] ?? 1920)));
$headerHeight = max(480, (int) ($headerDocument['canvas']['height'] ?? 1080));
?>
<?php if(namyu_common_elements_enabled($site,$pageKey??null,$path??null)&&namyu_visibility_allowed((string)$headerDesign['visibility'])): ?>
<style nonce="<?= $escape($styleNonce) ?>">
    
    .custom-published-header{--custom-header-width:<?= $headerWidth ?>px;--custom-header-ratio-width:<?= $headerWidth ?>;--custom-header-height:<?= $headerHeight ?>;background:<?= $escape(namyu_color($headerDocument['canvas']['background'] ?? '', '#f0e9f5')) ?>}<?= namyu_grid_css($headerDocument, '.custom-published-header', '.custom-header-block') ?><?php foreach($headerBlocks as $headerBlock): $headerId=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($headerBlock['id']??''));$headerStyle=is_array($headerBlock['style']??null)?$headerBlock['style']:[]; ?>#header-block-<?= $escape($headerId) ?>{left:<?= ((int) ($headerBlock['x'] ?? 0) / $headerWidth) * 100 ?>%;top:<?= ((int) ($headerBlock['y'] ?? 0) / $headerHeight) * 100 ?>%;width:<?= ((int) ($headerBlock['width'] ?? 100) / $headerWidth) * 100 ?>%;height:<?= ((int) ($headerBlock['height'] ?? 60) / $headerHeight) * 100 ?>%;z-index:<?= (int) ($headerBlock['zIndex'] ?? 1) ?>;font-size:<?= ((float) ($headerStyle['fontSize'] ?? 18) / $headerWidth) * 100 ?>cqw;line-height:<?= ((float) ($headerStyle['lineHeight'] ?? (float) ($headerStyle['fontSize'] ?? 18) * 1.5) / $headerWidth) * 100 ?>cqw;letter-spacing:<?= ((float) ($headerStyle['letterSpacing'] ?? 0) / $headerWidth) * 100 ?>cqw;padding:<?= (12 / $headerWidth) * 100 ?>cqw;text-align:<?= namyu_text_align($headerStyle) ?>;color:<?= $escape(namyu_color($headerStyle['color'] ?? '', '#403747')) ?>;background:<?= ($headerStyle['background'] ?? '') === 'transparent'
    ? 'transparent'
    : $escape(namyu_color($headerStyle['background'] ?? '', '#ffffff')) ?>;--hover-distance:<?= (float) ($headerBlock['hover']['distance'] ?? 8) ?>px;--hover-duration:<?= (float) ($headerBlock['hover']['duration'] ?? 220) ?>ms;--hover-color:<?= $escape(namyu_color($headerBlock['hover']['color'] ?? '', '#ffffff')) ?>;--hover-background:<?= $escape(namyu_color($headerBlock['hover']['background'] ?? '', '#816d8e')) ?>;--effect-distance:<?= (float) ($headerBlock['effect']['distance'] ?? 30) ?>px;animation-duration:<?= (float) ($headerBlock['effect']['duration'] ?? 700) ?>ms;animation-delay:<?= (float) ($headerBlock['effect']['delay'] ?? 0) ?>ms;border-radius:<?= max(0, (int) ($headerStyle['borderRadius'] ?? 0)) ?>px;border:<?= max(0, min(30, (int) ($headerStyle['borderWidth'] ?? 0))) ?>px solid <?= $escape(namyu_color($headerStyle['borderColor'] ?? '', '#ded3e4')) ?>}<?php endforeach; ?>

<?= namyu_device_layout_css($headerDocument, '#header-block-') ?>
</style>
<header class="custom-published-header<?= $headerDesign['sticky'] ? ' is-sticky' : '' ?><?= $headerDesign['shadow'] ? ' has-shadow' : '' ?>">
    <?php
    foreach($headerBlocks as $headerBlock): $headerId=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($headerBlock['id']??''));$headerType=(string)($headerBlock['type']??'text');$headerLink=namyu_safe_link($headerBlock['link']??'');$headerTag=$headerLink!==''?'a':'div';
    ?>
    <<?= $headerTag ?>
        id="header-block-<?= $escape($headerId) ?>"
        class="custom-header-block custom-header-<?= $escape($headerType) ?> font-<?= $escape((string) ($headerBlock['style']['fontFamily'] ?? 'body')) ?> effect-<?= $escape((string) ($headerBlock['effect']['name'] ?? 'none')) ?> hover-<?= $escape((string) ($headerBlock['hover']['name'] ?? 'none')) ?><?= ($headerBlock['effect']['iteration'] ?? '') === 'infinite' ? ' effect-infinite' : '' ?>"
        <?= $headerLink !== '' ? ' href="' . $escape($headerLink) . '"' : '' ?>
    >
        <?php if($headerType==='code'): ?>
        <?= namyu_code_frame_html($headerBlock) ?>
        <?php elseif($headerType==='navigation'): ?>
        <?= namyu_public_menu_html($site['header']['menu'] ?? []) ?>
        <?php elseif($headerType==='image'&&($headerBlock['source']??'')!==''): ?>
        <img src="<?= $escape($headerBlock['source']) ?>" alt="<?= $escape($headerBlock['content'] ?? '') ?>" />
        <?php else: ?>
        <span class="block-content"><?= $escape($headerBlock['content'] ?? '') ?></span>
        <?php endif; ?>
    </<?= $headerTag ?>>
    <?php endforeach; ?>
</header>
<?php endif; ?>
