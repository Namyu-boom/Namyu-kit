<?php

function namyu_code_frame_url(array $code): string
{
    $payload = ['execute' => true];
    foreach (['html', 'css', 'js'] as $key) $payload[$key] = mb_strcut((string) ($code[$key] ?? ''), 0, 16384, 'UTF-8');
    return '/code-frame#' . rawurlencode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}

function namyu_code_frame_html(array $block): string
{
    return '<iframe class="namyu-code-frame" title="격리된 코드 블록" sandbox="allow-scripts" credentialless referrerpolicy="no-referrer" allow="camera \'none\'; microphone \'none\'; geolocation \'none\'; fullscreen \'none\'; clipboard-read \'none\'; clipboard-write \'none\'" src="' . namyu_escape(namyu_code_frame_url($block['code'] ?? [])) . '"></iframe>';
}

function namyu_serve_code_frame(): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Permissions-Policy: camera=(), microphone=(), geolocation=(), fullscreen=(), payment=(), usb=()");
    header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src data:; connect-src 'none'; frame-src 'none'; worker-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-scripts");
    echo '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html,body{margin:0;min-height:100%;box-sizing:border-box}*{box-sizing:border-box}</style></head><body><script>';
    $publicRoot = dirname(__DIR__) . '/public';
    if (!is_dir($publicRoot)) $publicRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
    $jquery = file_get_contents($publicRoot . '/assets/vendor/jquery/jquery-4.0.0.min.js');
    echo '(()=>{const s=document.createElement("script");s.textContent=atob("' . base64_encode($jquery) . '");document.head.append(s);})();';
    echo '</script><script>';
    readfile(__DIR__ . '/code-frame-runtime.js');
    echo '</script></body></html>';
    exit();
}
