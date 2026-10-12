<?php

declare(strict_types=1);

return [
    'name' => 'NAMYU',
    'eyebrow' => 'ORIGINAL CHARACTER COMMUNITY',
    'description' => '이야기와 캐릭터가 머무는 작은 세계',
    'status' => [
        'label' => '현재 운영 중',
        'tone' => 'open',
    ],
    'period' => '2026. 10. 12 — OPEN END',
    'notice' => '본 사이트는 창작 캐릭터 커뮤니티입니다. 안내와 이용 규칙을 확인한 뒤 입장해 주세요.',
    'actions' => [
        'enter' => [
            'label' => '홈페이지 입장',
            'href' => '/home',
        ],
        'guide' => [
            'label' => '이용 안내',
            'href' => '/guide',
        ],
    ],
    'header' => [
        'brand' => 'NAMYU',
        'design' => [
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
        'menu' => [
            ['label' => '안내', 'href' => '/guide'],
            ['label' => '게시판', 'href' => '/board/notice'],
            ['label' => '캐릭터', 'href' => '/characters'],
            ['label' => '탐색', 'href' => '/explore'],
        ],
    ],
    'theme' => [
        'background' => '#f0e9f5',
        'surface' => '#fffdfd',
        'text' => '#403747',
        'muted' => '#786d7e',
        'primary' => '#816d8e',
        'primaryText' => '#ffffff',
        'border' => '#ded3e4',
    ],
];
