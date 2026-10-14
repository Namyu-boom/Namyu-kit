<?php
declare(strict_types=1);
// Fixed internal views reuse the functional lists/forms and their permission checks.
$featureViews = [
    'world-list' => ['world/world', '/world'],
    'explore-list' => ['explore/explore', '/explore'],
    'fishing-list' => ['fishing/fishing', '/fishing'],
    'fish-collection' => ['fishing/fishing', '/fishing'],
    'inventory' => ['inventory/inventory', '/inventory'],
    'shop' => ['shop/shop', '/shop'],
    'chat-list' => ['chat/chat', '/chat'],
    'mypage' => ['account/mypage', '/mypage'],
    'login' => ['account/login', '/login'],
    'register' => ['account/register', '/register'],
];
$featureHtml = '';
if (isset($featureViews[$runtimeTemplateKey]) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    [$featureView, $featurePath] = $featureViews[$runtimeTemplateKey];
    $featureHtml = (static function (string $view, array $site): string {
        ob_start();
        try {
            require __DIR__ . '/../' . $view . '.php';
            return (string) ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    })($featureView, $site);
    if (preg_match('/<main\b[^>]*>([\s\S]*)<\/main>/', $featureHtml, $featureMatch) === 1) {
        $featureHtml = $featureMatch[1];
        $featureHtml =
            preg_replace(
                '/<form\b(?![^>]*\baction=)/',
                '<form action="' . namyu_escape($featurePath) . '"',
                $featureHtml,
            ) ?? $featureHtml;
    } else {
        $featureHtml = '';
    }
}
