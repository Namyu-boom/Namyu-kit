<?php
declare(strict_types=1);

function namyu_markdown_inline(string $text, int $depth = 0): string
{
    if ($depth > 4) {
        return namyu_escape($text);
    }
    $parts = preg_split(
        '/(`[^`\n]+`|\[[^\]\n]+\]\([^\s)]+\)|\*\*[^*\n]+\*\*|~~[^~\n]+~~|\*[^*\n]+\*)/u',
        $text,
        -1,
        PREG_SPLIT_DELIM_CAPTURE,
    );
    $html = '';
    foreach ($parts ?: [] as $part) {
        if (preg_match('/^`([^`]+)`$/u', $part, $m)) {
            $html .= '<code>' . namyu_escape($m[1]) . '</code>';
        } elseif (preg_match('/^\[([^\]]+)\]\(([^\s)]+)\)$/u', $part, $m)) {
            $url = namyu_safe_link($m[2]);
            $html .=
                $url === ''
                    ? namyu_escape($m[1])
                    : '<a href="' .
                        namyu_escape($url) .
                        '" rel="nofollow noopener noreferrer">' .
                        namyu_markdown_inline($m[1], $depth + 1) .
                        '</a>';
        } elseif (preg_match('/^\*\*(.+)\*\*$/u', $part, $m)) {
            $html .= '<strong>' . namyu_markdown_inline($m[1], $depth + 1) . '</strong>';
        } elseif (preg_match('/^~~(.+)~~$/u', $part, $m)) {
            $html .= '<del>' . namyu_markdown_inline($m[1], $depth + 1) . '</del>';
        } elseif (preg_match('/^\*(.+)\*$/u', $part, $m)) {
            $html .= '<em>' . namyu_markdown_inline($m[1], $depth + 1) . '</em>';
        } else {
            $html .= namyu_escape($part);
        }
    }
    return $html;
}

function namyu_markdown(string $source): string
{
    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", mb_substr($source, 0, 50000)));
    $html = '';
    $paragraph = [];
    $list = '';
    $code = null;
    $flush = static function () use (&$html, &$paragraph, &$list): void {
        if ($paragraph !== []) {
            $html .= '<p>' . implode('<br>', array_map('namyu_markdown_inline', $paragraph)) . '</p>';
            $paragraph = [];
        }
        if ($list !== '') {
            $html .= '</' . $list . '>';
            $list = '';
        }
    };
    foreach ($lines as $line) {
        if (preg_match('/^\s*```/', $line)) {
            if ($code !== null) {
                $html .= '<pre><code>' . namyu_escape(implode("\n", $code)) . '</code></pre>';
                $code = null;
            } else {
                $flush();
                $code = [];
            }
            continue;
        }
        if ($code !== null) {
            $code[] = $line;
            continue;
        }
        if (trim($line) === '') {
            $flush();
            continue;
        }
        if (preg_match('/^(#{1,6})\s+(.+)$/u', $line, $m)) {
            $flush();
            $level = strlen($m[1]);
            $html .= '<h' . $level . '>' . namyu_markdown_inline($m[2]) . '</h' . $level . '>';
            continue;
        }
        if (preg_match('/^\s*(?:---+|\*\*\*+)\s*$/', $line)) {
            $flush();
            $html .= '<hr>';
            continue;
        }
        if (preg_match('/^>\s?(.*)$/u', $line, $m)) {
            $flush();
            $html .= '<blockquote>' . namyu_markdown_inline($m[1]) . '</blockquote>';
            continue;
        }
        if (preg_match('/^\s*(?:([-+*])|(\d+)\.)\s+(.+)$/u', $line, $m)) {
            $kind = ($m[1] ?? '') !== '' ? 'ul' : 'ol';
            if ($list !== $kind) {
                $flush();
                $html .= '<' . $kind . '>';
                $list = $kind;
            }
            $html .= '<li>' . namyu_markdown_inline($m[3]) . '</li>';
            continue;
        }
        if ($list !== '') {
            $flush();
        }
        $paragraph[] = $line;
    }
    if ($code !== null) {
        $html .= '<pre><code>' . namyu_escape(implode("\n", $code)) . '</code></pre>';
    }
    $flush();
    return '<div class="markdown-content">' . $html . '</div>';
}
