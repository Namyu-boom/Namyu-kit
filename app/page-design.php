<?php
declare(strict_types=1);

function namyu_visible_blocks(array $document): array
{
    $blocks = array_filter(
        $document['blocks'] ?? [],
        static fn(array $block): bool => namyu_visibility_allowed((string) ($block['visibility'] ?? 'all')),
    );
    $blocks = array_values(
        array_map(static function (array $block) use ($document): array {
            $token = $document['tokens'][$block['token'] ?? '']['style'] ?? null;
            if (is_array($token)) {
                $block['style'] = array_replace($block['style'] ?? [], $token);
            }
            $block['content'] = namyu_resolve_text_tokens((string) ($block['content'] ?? ''));
            return $block;
        }, $blocks),
    );
    if (($document['mode'] ?? '') === 'grid') {
        usort(
            $blocks,
            static fn(array $a, array $b): int => (int) ($a['zIndex'] ?? 0) <=> (int) ($b['zIndex'] ?? 0),
        );
    }
    return $blocks;
}

function namyu_text_align(array $style): string
{
    return in_array($style['textAlign'] ?? '', ['left', 'center', 'right', 'justify'], true)
        ? $style['textAlign']
        : 'left';
}

function namyu_resolve_text_tokens(string $content): string
{
    if (!str_contains($content, '{{')) {
        return $content;
    }
    $site = namyu_site_config();
    $user = namyu_current_user();
    $character = namyu_current_character();
    $values = [
        'site.name' => (string) ($site['name'] ?? ''),
        'site.description' => (string) ($site['description'] ?? ''),
        'member.name' => (string) ($user['displayName'] ?? ''),
        'character.name' => (string) ($character['name'] ?? ''),
        'character.stage' => (string) ($character['stageSlug'] ?? ''),
    ];
    return preg_replace_callback(
        '/\{\{\s*([a-z.]+)\s*\}\}/',
        static fn(array $m): string => $values[$m[1]] ?? $m[0],
        $content,
    ) ?? $content;
}

function namyu_grid_css(array $document, string $selector, string $blockSelector): string
{
    if (($document['mode'] ?? '') !== 'grid') {
        return '';
    }
    $grid = $document['grid'] ?? [];
    $columns = max(1, min(12, (int) ($grid['columns'] ?? 3)));
    $tablet = max(1, min(12, (int) ($grid['tabletColumns'] ?? 2)));
    $mobile = max(1, min(12, (int) ($grid['mobileColumns'] ?? 1)));
    $gap = max(0, min(200, (int) ($grid['gap'] ?? 24)));
    $height = max(40, min(2000, (int) ($grid['rowHeight'] ?? 240)));
    return "{$selector}{display:grid!important;grid-template-columns:repeat($columns,minmax(0,1fr));gap:{$gap}px;grid-auto-rows:minmax({$height}px,auto);align-content:start;aspect-ratio:auto!important;min-height:{$height}px;height:auto!important}{$selector}>{$blockSelector}{position:relative!important;inset:auto!important;width:100%!important;height:100%!important;min-height:{$height}px}@media(max-width:1199px){ {$selector}{grid-template-columns:repeat($tablet,minmax(0,1fr))}}@media(max-width:720px){ {$selector}{grid-template-columns:repeat($mobile,minmax(0,1fr))}}";
}

function namyu_compact_footer_document(array $document): array
{
    if (($document['mode'] ?? 'free') === 'grid') return $document;
    $visible = namyu_visible_blocks($document);
    $bounds = static function (array $blocks): array {
        if ($blocks === []) return [0, 1];
        $top = min(array_map(static fn(array $b): float => (float) ($b['y'] ?? 0), $blocks));
        $bottom = max(array_map(static fn(array $b): float => (float) ($b['y'] ?? 0) + (float) ($b['height'] ?? 0), $blocks));
        return [$top, max(1, $bottom - $top)];
    };
    [$top, $height] = $bounds($visible);
    $original = $document['blocks'] ?? [];
    foreach ($document['blocks'] as &$block) $block['y'] = (float) ($block['y'] ?? 0) - $top;
    unset($block);
    $document['canvas']['height'] = $height;
    foreach (['tablet', 'mobile'] as $device) {
        $deviceWidth = $device === 'mobile' ? 390 : 1024;
        $scale = $deviceWidth / max(720, (int) ($document['canvas']['width'] ?? 1920));
        if (($document[$device]['enabled'] ?? false) !== true) {
            $document[$device] = ['enabled' => true, 'width' => $deviceWidth, 'blocks' => []];
            $nextY = 0;
            foreach ($visible as $block) {
                $font = max(14, round((float) ($block['style']['fontSize'] ?? 18) * $scale));
                $blockHeight = max(48, ceil((float) ($block['height'] ?? 48) * $scale), ceil($font * 1.5 + 16));
                $document[$device]['blocks'][$block['id']] = ['x' => $device === 'mobile' ? 16 : (float) ($block['x'] ?? 0) * $scale, 'y' => $device === 'mobile' ? $nextY : ((float) ($block['y'] ?? 0) - $top) * $scale, 'width' => $device === 'mobile' ? 358 : (float) ($block['width'] ?? 100) * $scale, 'height' => $blockHeight, 'fontSize' => $font, 'lineHeight' => $font * 1.5];
                $nextY += $blockHeight + 8;
            }
        }
        $layouts = [];
        foreach ($original as $block) {
            $layout = $document[$device]['blocks'][$block['id']] ?? ['x' => (float) ($block['x'] ?? 0) * $scale, 'y' => (float) ($block['y'] ?? 0) * $scale, 'width' => (float) ($block['width'] ?? 100) * $scale, 'height' => (float) ($block['height'] ?? 48) * $scale];
            $document[$device]['blocks'][$block['id']] = $layout;
            if (($layout['hidden'] ?? false) !== true && in_array($block['id'], array_column($visible, 'id'), true)) $layouts[] = $layout;
        }
        [$deviceTop, $deviceHeight] = $bounds($layouts);
        foreach ($document[$device]['blocks'] as &$layout) $layout['y'] = (float) ($layout['y'] ?? 0) - $deviceTop;
        unset($layout);
        $document[$device]['height'] = $deviceHeight;
    }
    return $document;
}

function namyu_device_layout_css(array $document, string $prefix): string
{
    $css = '';
    $desktop = max(720, (int) ($document['canvas']['width'] ?? 1920));
    $styles = [];
    foreach ($document['blocks'] ?? [] as $block) {
        $styles[$block['id']] = array_replace(
            $block['style'] ?? [],
            $document['tokens'][$block['token'] ?? '']['style'] ?? [],
        );
    }
    foreach (
        [
            'tablet' => ['(min-width:721px) and (max-width:1199px)', 1024],
            'mobile' => ['(max-width:720px)', 390],
        ]
        as $device => $settings
    ) {
        $layout = $document[$device] ?? [];
        if (($layout['enabled'] ?? false) !== true) {
            continue;
        }
        [$query, $width] = $settings;
        $css .= '@media' . $query . '{';
        $height = max($prefix === '#footer-block-' ? 1 : 480, (int) ($layout['height'] ?? 1080));
        if ($prefix === '#footer-block-') {
            $css .= '.custom-published-footer{aspect-ratio:' . $width . '/' . $height . '!important}';
        }
        if ($prefix === '#header-block-') {
            $css .= '.custom-published-header{--custom-header-height:' . ($height * $desktop) / $width . '}';
        }
        foreach ($layout['blocks'] ?? [] as $id => $block) {
            if (!isset($styles[$id]) || preg_match('/^[a-zA-Z0-9_-]+$/', (string) $id) !== 1) {
                continue;
            }
            $style = $styles[$id];
            $font = max(
                10,
                min(
                    160,
                    (float) ($block['fontSize'] ??
                        max(14, round((($style['fontSize'] ?? 18) * $width) / $desktop))),
                ),
            );
            $line = max(
                1,
                min(
                    10000,
                    (float) ($block['lineHeight'] ??
                        ($font * ($style['lineHeight'] ?? 27)) / max(1, $style['fontSize'] ?? 18)),
                ),
            );
            $spacing = max(-20, min(100, (float) ($block['letterSpacing'] ?? 0)));
            $css .=
                $prefix .
                $id .
                '{font-size:' .
                ($font / $width) * 100 .
                'cqw!important;line-height:' .
                ($line / $width) * 100 .
                'cqw!important;letter-spacing:' .
                ($spacing / $width) * 100 .
                'cqw!important;' .
                (($document['mode'] ?? 'free') !== 'grid' && $prefix !== '#block-'
                    ? 'left:' .
                        ((int) ($block['x'] ?? 0) / $width) * 100 .
                        '%!important;top:' .
                        ((int) ($block['y'] ?? 0) / $height) * 100 .
                        '%!important;width:' .
                        ((int) ($block['width'] ?? 100) / $width) * 100 .
                        '%!important;height:' .
                        ((int) ($block['height'] ?? 80) / $height) * 100 .
                        '%!important;'
                    : '') .
                (($block['hidden'] ?? false) === true ? 'display:none!important;' : '') .
                '}';
        }
        $css .= '}';
    }
    return $css;
}
