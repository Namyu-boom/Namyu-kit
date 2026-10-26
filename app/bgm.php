<?php
declare(strict_types=1);

// Accept video URLs only. Never fetch a user-supplied URL on the server.
function namyu_youtube_id(string $url): ?string
{
    if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return null;
    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return null;
    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '';
    $id = null;
    if ($host === 'youtu.be') $id = substr($path, 1);
    elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com'], true)) {
        if ($path === '/watch') {
            parse_str($parts['query'] ?? '', $query);
            $id = $query['v'] ?? null;
        } elseif (preg_match('~^/(?:embed|shorts|live)/([^/]+)$~D', $path, $matches)) $id = $matches[1];
    }
    return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id) === 1 ? $id : null;
}

function namyu_local_path(string $path, string $fallback = '/home'): string
{
    // Backslashes and controls can be normalized into an external authority by browsers.
    if ($path === '' || strlen($path) > 4096 || $path[0] !== '/' || str_starts_with($path, '//')
        || preg_match('/[\x00-\x20\x7f\\\\]/', $path)) return $fallback;
    $decoded = rawurldecode($path);
    if (str_starts_with($decoded, '//') || preg_match('/[\x00-\x1f\x7f\\\\]/', $decoded)) return $fallback;
    return $path;
}
