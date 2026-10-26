<?php
declare(strict_types=1);
require_once __DIR__ . '/community.php';
require_once __DIR__ . '/page-design.php';
require_once __DIR__ . '/code-block.php';
require_once __DIR__ . '/installer.php';
require_once __DIR__ . '/markdown.php';
require_once __DIR__ . '/extensions.php';
require_once __DIR__ . '/template-package.php';
require_once __DIR__ . '/adventure.php';
require_once __DIR__ . '/battle.php';
require_once __DIR__ . '/skill-items.php';
require_once __DIR__ . '/party.php';
require_once __DIR__ . '/adventure-sheet.php';
require_once __DIR__ . '/battle-formula.php';
require_once __DIR__ . '/economy.php';
require_once __DIR__ . '/resources.php';
require_once __DIR__ . '/explore-results.php';
require_once __DIR__ . '/editor-validation.php';
require_once __DIR__ . '/attachments.php';
require_once __DIR__ . '/password-reset.php';
require_once __DIR__ . '/bgm.php';

function namyu_escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function namyu_color(mixed $value, string $fallback): string
{
    $candidate = (string) $value;
    return preg_match('/^#[0-9a-fA-F]{6}$/', $candidate) === 1 ? strtolower($candidate) : $fallback;
}
function namyu_safe_link(mixed $value): string
{
    $link = trim((string) $value);
    if ($link === '' || strlen($link) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $link)) {
        return '';
    }
    if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
        return namyu_local_path($link, '');
    }
    if (
        filter_var($link, FILTER_VALIDATE_URL) !== false &&
        in_array(strtolower((string) parse_url($link, PHP_URL_SCHEME)), ['http', 'https'], true)
    ) {
        return $link;
    }
    return '';
}
function namyu_public_menu_html(array $items): string
{
    $nodes = [];
    $roots = [];
    $user = namyu_current_user();
    foreach ($items as $index => $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($item['id'] ?? '')) ?: 'public-menu-' . $index;
        $parentId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($item['parentId'] ?? ''));
        if (!namyu_visibility_allowed((string) ($item['visibility'] ?? 'all'), $user)) {
            continue;
        }
        $nodes[$id] = [
            'id' => $id,
            'parentId' => $parentId,
            'label' => mb_substr((string) ($item['label'] ?? '메뉴'), 0, 30),
            'href' => namyu_safe_link($item['href'] ?? ''),
            'children' => [],
        ];
    }
    $invalid = [];
    foreach ($nodes as $id => $node) {
        $seen = [$id => true];
        $parent = $node['parentId'];
        $depth = 0;
        while ($parent !== '') {
            if (!isset($nodes[$parent]) || isset($seen[$parent]) || ++$depth > 6) {
                $invalid[] = $id;
                break;
            }
            $seen[$parent] = true;
            $parent = $nodes[$parent]['parentId'];
        }
    }
    foreach ($invalid as $id) {
        unset($nodes[$id]);
    }
    foreach (array_keys($nodes) as $id) {
        $parent = $nodes[$id]['parentId'];
        if ($parent !== '' && isset($nodes[$parent])) {
            $nodes[$parent]['children'][] = &$nodes[$id];
        } else {
            $roots[] = &$nodes[$id];
        }
    }
    $render = static function (array $menuItems) use (&$render): string {
        $html = '<ul>';
        foreach ($menuItems as $item) {
            if ($item['href'] === '') {
                continue;
            }
            $hasChildren = $item['children'] !== [];
            $html .=
                '<li' .
                ($hasChildren ? ' class="has-children"' : '') .
                '><a href="' .
                namyu_escape($item['href']) .
                '">' .
                namyu_escape($item['label']) .
                ($hasChildren ? '<span aria-hidden="true">⌄</span>' : '') .
                '</a>';
            if ($hasChildren) {
                $html .= $render($item['children']);
            }
            $html .= '</li>';
        }
        $html .= '</ul>';
        return $html;
    };
    return $render($roots);
}
function namyu_visibility_allowed(string $visibility, ?array $user = null): bool
{
    $user ??= namyu_current_user();
    return match ($visibility) {
        'guest' => $user === null,
        'member' => $user !== null,
        'admin' => $user !== null && in_array((string) ($user['role'] ?? 'member'), ['admin', 'owner'], true),
        'owner' => $user !== null && ($user['role'] ?? '') === 'owner',
        'hidden' => false,
        default => true,
    };
}
function namyu_admin_global_nav_html(string $currentPath, bool $side = false): string
{
    if ($currentPath === '/admin/notices') {
        $currentPath = '/admin/boards';
    }
    $groups = [
        '디자인' => [
            ['/admin', '사이트 디자인'],
            ['/admin/pages', '페이지 편집'],
            ['/admin/common-elements', '공통 요소 표시'],
            ['/admin/character-fields', '캐릭터 항목 설정'],
            ['/admin/stats', '스탯 관리'],
            ['/admin/menus', '사이트 메뉴'],
            ['/admin/templates', '템플릿'],
        ],
        '콘텐츠' => [
            ['/admin/boards', '게시판·게시글'],
            ['/admin/world', '세계관 문서'],
            ['/admin/custom-pages', '직접 만든 페이지'],
        ],
        '회원·대화' => [
            ['/admin/members', '회원'],
            ['/admin/characters', '캐릭터'],
            ['/admin/rooms', '캐릭터 마이룸'],
            ['/admin/chat', '채팅·신고'],
        ],
        '활동·경제' => [
            ['/admin/explore', '탐색 지역'],
            ['/admin/adventure', '조사·조합·전투·스킬'],
            ['/admin/fishing', '낚시터·물고기'],
            ['/admin/items', '아이템·상점'],
            ['/admin/item-categories', '아이템 카테고리'],
        ],
        '시스템' => array_values(array_filter([
            ['/admin/status', '상태·로그'],
            namyu_is_owner() ? ['/admin/backup', '백업·복원'] : null,
        ])),
    ];
    $groupHtml = '';
    $currentLabel = '관리자';
    foreach ($groups as $groupLabel => $items) {
        $links = '';
        $groupActive = false;
        foreach ($items as [$href, $label]) {
            $targetPath = rtrim((string) parse_url($href, PHP_URL_PATH), '/');
            $active =
                $currentPath === $targetPath ||
                ($targetPath !== '/admin' && str_starts_with($currentPath, $targetPath . '/'));
            if ($targetPath === '/admin/pages') {
                $active = $currentPath === $targetPath;
            }
            if ($active) {
                $groupActive = true;
                $currentLabel = $groupLabel . ' / ' . $label;
            }
            $links .=
                '<a href="' .
                namyu_escape($href) .
                '"' .
                ($active ? ' class="active" aria-current="page"' : '') .
                '><span>' .
                namyu_escape($label) .
                '</span></a>';
        }
        $groupHtml .=
            '<details class="admin-nav-group' .
            ($groupActive ? ' has-active' : '') .
            '"' .
            ($side ? ' open' : '') .
            '><summary>' .
            namyu_escape($groupLabel) .
            '<i aria-hidden="true">⌄</i></summary><div>' .
            $links .
            '</div></details>';
    }
    if ($side) {
        return '<nav class="admin-shared-side-nav" aria-label="관리자 메뉴">' . $groupHtml . '</nav>';
    }
    return '<nav class="admin-global-nav" aria-label="관리자 공통 메뉴"><a class="admin-global-brand" href="/admin">NAMYU KIT</a><div class="admin-global-groups">' .
        $groupHtml .
        '</div><span class="admin-current-section">' .
        namyu_escape($currentLabel) .
        '</span><details class="admin-global-mobile"><summary>관리 메뉴</summary><div>' .
        $groupHtml .
        '</div></details><a class="admin-global-site" href="/home" target="_blank" rel="noopener">사이트 보기 ↗</a></nav>';
}
function namyu_admin_side_nav_html(string $currentPath): string
{
    return namyu_admin_global_nav_html($currentPath, true);
}
function namyu_template_functions(string $pageKey): array
{
    $pageKey = namyu_template_source($pageKey);
    $catalog = [
        'board-list' => [
            ['label' => '게시글 목록', 'link' => '/board/notice'],
            ['label' => '글쓰기', 'link' => '/board/notice?mode=write'],
            ['label' => '내가 쓴 글', 'link' => '/mypage?tab=posts', 'binding' => 'member'],
        ],
        'board-detail' => [
            ['label' => '목록으로', 'link' => '/board/notice'],
            ['label' => '작성자 프로필', 'link' => '/mypage', 'binding' => 'member'],
        ],
        'board-write' => [
            ['label' => '게시글 목록', 'link' => '/board/notice'],
            ['label' => '내가 쓴 글', 'link' => '/mypage?tab=posts', 'binding' => 'member'],
        ],
        'member-profile' => [
            ['label' => '회원 프로필', 'link' => '/mypage', 'binding' => 'member'],
            ['label' => '대표 캐릭터', 'link' => '/characters', 'binding' => 'character'],
            ['label' => '현재 성장 단계 프로필', 'link' => '/characters', 'binding' => 'growth-stage'],
            ['label' => '작성한 글', 'link' => '/mypage?tab=posts', 'binding' => 'member'],
        ],
        'mypage' => [
            ['label' => '내 프로필', 'link' => '/mypage', 'binding' => 'member'],
            ['label' => '내 캐릭터', 'link' => '/characters', 'binding' => 'character'],
            ['label' => '성장 단계 프로필', 'link' => '/characters', 'binding' => 'growth-stage'],
        ],
        'character-list' => [
            ['label' => '캐릭터 목록', 'link' => '/characters'],
            ['label' => '내 캐릭터', 'link' => '/characters?mine=1', 'binding' => 'character'],
            ['label' => '캐릭터 신청', 'link' => '/characters?mode=apply'],
        ],
        'character-detail' => [
            ['label' => '캐릭터 프로필', 'link' => '/characters', 'binding' => 'character'],
            ['label' => '성장 단계 프로필', 'link' => '/characters', 'binding' => 'growth-stage'],
            ['label' => '캐릭터 목록', 'link' => '/characters'],
        ],
        'world-list' => [
            ['label' => '세계관 문서', 'link' => '/world'],
            ['label' => '지역 탐색', 'link' => '/explore'],
        ],
        'explore-list' => [
            ['label' => '지역 목록', 'link' => '/explore'],
            ['label' => '세계관', 'link' => '/world'],
        ],
        'fishing-list' => [
            ['label' => '낚시터', 'link' => '/fishing'],
            ['label' => '낚시 도감', 'link' => '/fishing/collection'],
            ['label' => '인벤토리', 'link' => '/inventory'],
        ],
        'inventory' => [
            ['label' => '인벤토리', 'link' => '/inventory'],
            ['label' => '상점', 'link' => '/shop'],
        ],
        'chat-list' => [
            ['label' => '채팅방 목록', 'link' => '/chat'],
            ['label' => '내 프로필', 'link' => '/mypage', 'binding' => 'member'],
        ],
    ];
    return array_values(
        array_filter(
            $catalog[$pageKey] ?? [],
            static fn(array $entry): bool => ($entry['binding'] ?? '') !== 'growth-stage' ||
                namyu_growth_enabled(),
        ),
    );
}
function namyu_template_feature(string $pageKey): string
{
    $pageKey = namyu_template_source($pageKey);
    foreach (
        [
            'board' => '게시판',
            'character' => '캐릭터',
            'world' => '세계관',
            'explore' => '탐색',
            'fishing' => '낚시',
            'fish-' => '낚시',
            'inventory' => '인벤토리',
            'shop' => '상점',
            'chat' => '채팅',
            'member' => '회원',
            'mypage' => '회원',
            'login' => '계정',
            'register' => '계정',
            'not-found' => '기타',
        ]
        as $prefix => $feature
    ) {
        if (str_starts_with($pageKey, $prefix)) {
            return $feature;
        }
    }
    return '기타';
}
function namyu_template_default_path(string $pageKey): string
{
    $feature = namyu_template_feature($pageKey);
    return match ($feature) {
        '게시판' => '/board/notice',
        '캐릭터' => '/characters',
        '세계관' => '/world',
        '탐색' => '/explore',
        '낚시' => '/fishing',
        '인벤토리' => '/inventory',
        '상점' => '/shop',
        '채팅' => '/chat',
        '회원' => '/mypage',
        '계정' => $pageKey === 'register' ? '/register' : '/login',
        default => '/home',
    };
}
function namyu_runtime_function_link(array $block): string
{
    $link = namyu_safe_link($block['link'] ?? '');
    $binding = (string) ($block['binding'] ?? '');
    if ($binding === 'member') {
        return namyu_current_user() === null ? '/login' : $link;
    }
    if (in_array($binding, ['character', 'growth-stage'], true)) {
        $character = namyu_current_character();
        if ($character === null) {
            return namyu_current_user() === null ? '/login' : '/characters?mode=apply';
        }
        $query = ['id' => (int) $character['id']];
        if ($binding === 'growth-stage' && namyu_growth_enabled()) {
            $query['stage'] = (string) ($character['stageSlug'] ?? 'current');
        }
        return strtok($link, '?') . '?' . http_build_query($query);
    }
    return $link;
}
function namyu_data_path(string $file = ''): string
{
    $base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
    return $file === '' ? $base : $base . DIRECTORY_SEPARATOR . $file;
}
function namyu_db_config(): array
{
    $file = namyu_data_path('database.php');
    $saved = is_file($file) ? require $file : [];
    return [
        'host' => (string) (getenv('NAMYU_DB_HOST') ?: $saved['host'] ?? ''),
        'port' => (int) (getenv('NAMYU_DB_PORT') ?: $saved['port'] ?? 3306),
        'database' => (string) (getenv('NAMYU_DB_NAME') ?: $saved['database'] ?? ''),
        'username' => (string) (getenv('NAMYU_DB_USER') ?: $saved['username'] ?? ''),
        'password' => (string) (getenv('NAMYU_DB_PASSWORD') ?: $saved['password'] ?? ''),
    ];
}
function namyu_db_configured(): bool
{
    $c = namyu_db_config();
    return $c['host'] !== '' && $c['database'] !== '' && $c['username'] !== '';
}
function namyu_connect(array $c): PDO
{
    return new PDO(
        "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4",
        $c['username'],
        $c['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ],
    );
}
function namyu_db(): PDO
{
    if (($GLOBALS['namyu_install_connection'] ?? null) instanceof PDO) return $GLOBALS['namyu_install_connection'];
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = namyu_db_config();
    $pdo = namyu_connect($c);
    return $pdo;
}
function namyu_migrate(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $db = namyu_db();
    $statements = [
        'CREATE TABLE IF NOT EXISTS settings (`key` VARCHAR(100) PRIMARY KEY, value_json LONGTEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(40) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(60) NOT NULL UNIQUE, email VARCHAR(190) NOT NULL UNIQUE, display_name VARCHAR(100) NOT NULL, password_hash VARCHAR(255) NOT NULL, role ENUM("member","admin","owner") NOT NULL DEFAULT "member", active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS pages (page_key VARCHAR(80) PRIMARY KEY, document_json LONGTEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS page_revisions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, page_key VARCHAR(80) NOT NULL, document_json LONGTEXT NOT NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX page_revision_list (page_key,id), CONSTRAINT fk_page_revision_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS custom_pages (page_key VARCHAR(80) PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, label VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS menu_templates (menu_id VARCHAR(80) PRIMARY KEY, page_key VARCHAR(80) NOT NULL UNIQUE, label VARCHAR(100) NOT NULL, source_template_key VARCHAR(80) NOT NULL, status ENUM("draft","applied") NOT NULL DEFAULT "applied", applied_at DATETIME NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS notices (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(120) NOT NULL, content TEXT NOT NULL, pinned TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX notice_order (pinned, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS boards (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL, description VARCHAR(255) NOT NULL DEFAULT "", display_type ENUM("list","gallery","calendar") NOT NULL DEFAULT "list", read_permission ENUM("all","member","admin") NOT NULL DEFAULT "all", write_permission ENUM("member","admin") NOT NULL DEFAULT "member", comment_permission ENUM("member","admin") NOT NULL DEFAULT "member", thumbnail_width SMALLINT UNSIGNED NOT NULL DEFAULT 320, thumbnail_height SMALLINT UNSIGNED NOT NULL DEFAULT 240, thumbnail_fit ENUM("cover","contain") NOT NULL DEFAULT "cover", posts_per_page SMALLINT UNSIGNED NOT NULL DEFAULT 20, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS posts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, board_id BIGINT UNSIGNED NOT NULL, author_id BIGINT UNSIGNED NULL, title VARCHAR(200) NOT NULL, content MEDIUMTEXT NOT NULL, category VARCHAR(60) NOT NULL DEFAULT "", tags VARCHAR(255) NOT NULL DEFAULT "", thumbnail_path VARCHAR(255) NULL, is_notice TINYINT(1) NOT NULL DEFAULT 0, status ENUM("draft","published","hidden") NOT NULL DEFAULT "published", view_count BIGINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX post_list (board_id,status,is_notice,id), INDEX post_search (board_id,status,category,title), CONSTRAINT fk_posts_board FOREIGN KEY (board_id) REFERENCES boards(id) ON DELETE CASCADE, CONSTRAINT fk_posts_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS characters (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, owner_id BIGINT UNSIGNED NULL, name VARCHAR(100) NOT NULL, summary VARCHAR(255) NOT NULL DEFAULT "", profile TEXT NOT NULL, image_path VARCHAR(255) NULL, growth_stage VARCHAR(80) NOT NULL DEFAULT "", status ENUM("pending","approved","rejected","hidden") NOT NULL DEFAULT "pending", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX character_list (status,id), CONSTRAINT fk_characters_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS world_documents (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, title VARCHAR(160) NOT NULL, category VARCHAR(80) NOT NULL DEFAULT "", summary VARCHAR(255) NOT NULL DEFAULT "", content MEDIUMTEXT NOT NULL, status ENUM("draft","published","hidden") NOT NULL DEFAULT "draft", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX world_list (status,category,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS economy_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, type VARCHAR(40) NOT NULL DEFAULT "etc", description TEXT NOT NULL, price INT UNSIGNED NOT NULL DEFAULT 0, image_path VARCHAR(255) NULL, status ENUM("draft","published","hidden") NOT NULL DEFAULT "published", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX item_list (status,type,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS user_wallets (user_id BIGINT UNSIGNED PRIMARY KEY, balance INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS user_inventory (user_id BIGINT UNSIGNED NOT NULL, item_id BIGINT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (user_id,item_id), CONSTRAINT fk_inventory_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_inventory_item FOREIGN KEY (item_id) REFERENCES economy_items(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS shop_orders (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, item_id BIGINT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, total_price INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_order_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_order_item FOREIGN KEY (item_id) REFERENCES economy_items(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS explore_regions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, description TEXT NOT NULL, requirement VARCHAR(255) NOT NULL DEFAULT "", reward_item_id BIGINT UNSIGNED NULL, reward_quantity INT UNSIGNED NOT NULL DEFAULT 0, image_path VARCHAR(255) NULL, status ENUM("draft","published","hidden") NOT NULL DEFAULT "published", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, CONSTRAINT fk_explore_reward FOREIGN KEY (reward_item_id) REFERENCES economy_items(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS explore_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, region_id BIGINT UNSIGNED NOT NULL, reward_item_id BIGINT UNSIGNED NULL, reward_quantity INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_explore_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_explore_log_region FOREIGN KEY (region_id) REFERENCES explore_regions(id) ON DELETE CASCADE, CONSTRAINT fk_explore_log_item FOREIGN KEY (reward_item_id) REFERENCES economy_items(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS fishing_spots (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, description TEXT NOT NULL, status ENUM("draft","published","hidden") NOT NULL DEFAULT "published", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS fish_entries (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, spot_id BIGINT UNSIGNED NOT NULL, item_id BIGINT UNSIGNED NULL, name VARCHAR(120) NOT NULL, probability SMALLINT UNSIGNED NOT NULL DEFAULT 100, description TEXT NOT NULL, status ENUM("draft","published","hidden") NOT NULL DEFAULT "published", CONSTRAINT fk_fish_spot FOREIGN KEY (spot_id) REFERENCES fishing_spots(id) ON DELETE CASCADE, CONSTRAINT fk_fish_item FOREIGN KEY (item_id) REFERENCES economy_items(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS fishing_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, spot_id BIGINT UNSIGNED NOT NULL, fish_id BIGINT UNSIGNED NULL, item_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_fishing_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_fishing_log_spot FOREIGN KEY (spot_id) REFERENCES fishing_spots(id) ON DELETE CASCADE, CONSTRAINT fk_fishing_log_fish FOREIGN KEY (fish_id) REFERENCES fish_entries(id) ON DELETE SET NULL, CONSTRAINT fk_fishing_log_item FOREIGN KEY (item_id) REFERENCES economy_items(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS spot_messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, spot_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NULL, body VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX spot_message_list (spot_id,id), CONSTRAINT fk_spot_message_spot FOREIGN KEY (spot_id) REFERENCES fishing_spots(id) ON DELETE CASCADE, CONSTRAINT fk_spot_message_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS region_messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, region_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NULL, body VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX region_message_list (region_id,id), CONSTRAINT fk_region_message_region FOREIGN KEY (region_id) REFERENCES explore_regions(id) ON DELETE CASCADE, CONSTRAINT fk_region_message_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS presence (context VARCHAR(80) NOT NULL, user_id BIGINT UNSIGNED NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (context,user_id), INDEX presence_recent (context,updated_at), CONSTRAINT fk_presence_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS chat_rooms (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(160) NOT NULL, room_type ENUM("direct","group") NOT NULL DEFAULT "group", created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, CONSTRAINT fk_chat_room_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS chat_members (room_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, role ENUM("member","owner") NOT NULL DEFAULT "member", last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0, joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (room_id,user_id), CONSTRAINT fk_chat_member_room FOREIGN KEY (room_id) REFERENCES chat_rooms(id) ON DELETE CASCADE, CONSTRAINT fk_chat_member_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS chat_messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NULL, body TEXT NOT NULL, status ENUM("visible","hidden") NOT NULL DEFAULT "visible", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_chat_message_room FOREIGN KEY (room_id) REFERENCES chat_rooms(id) ON DELETE CASCADE, CONSTRAINT fk_chat_message_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL, INDEX chat_room_messages (room_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS chat_reports (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_id BIGINT UNSIGNED NOT NULL, reporter_id BIGINT UNSIGNED NULL, reason VARCHAR(255) NOT NULL DEFAULT "", status ENUM("open","resolved") NOT NULL DEFAULT "open", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_chat_report_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE, CONSTRAINT fk_chat_report_user FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS audit_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL, action VARCHAR(80) NOT NULL, target_type VARCHAR(80) NOT NULL DEFAULT "", target_id VARCHAR(80) NOT NULL DEFAULT "", detail VARCHAR(255) NOT NULL DEFAULT "", ip_address VARCHAR(64) NOT NULL DEFAULT "", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX audit_list (created_at,action), CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS post_comments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id BIGINT UNSIGNED NOT NULL, parent_id BIGINT UNSIGNED NULL, author_id BIGINT UNSIGNED NULL, content TEXT NOT NULL, status ENUM("visible","hidden") NOT NULL DEFAULT "visible", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX comment_list (post_id,parent_id,id), CONSTRAINT fk_comment_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE, CONSTRAINT fk_comment_parent FOREIGN KEY (parent_id) REFERENCES post_comments(id) ON DELETE CASCADE, CONSTRAINT fk_comment_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS post_images (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id BIGINT UNSIGNED NOT NULL, image_path VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX post_image_list (post_id,id), CONSTRAINT fk_post_image_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS content_reports (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reporter_id BIGINT UNSIGNED NULL, target_type VARCHAR(40) NOT NULL, target_id BIGINT UNSIGNED NOT NULL, reason VARCHAR(255) NOT NULL DEFAULT "", status ENUM("open","resolved") NOT NULL DEFAULT "open", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX report_list (status,target_type,target_id), CONSTRAINT fk_content_report_user FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS login_attempts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identifier VARCHAR(190) NOT NULL, ip_address VARCHAR(64) NOT NULL DEFAULT "", success TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX login_attempt_lookup (identifier,ip_address,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS remember_tokens (selector CHAR(24) PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX remember_token_expiry (expires_at), CONSTRAINT fk_remember_token_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ];
    foreach ($statements as $sql) {
        $db->exec($sql);
    }
    $db->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)')->execute(['2026-10-13-core']);
    if (
        !$db->query("SELECT 1 FROM schema_migrations WHERE version='2026-10-15-core-columns'")->fetchColumn()
    ) {
        foreach (
            [
                'ALTER TABLE boards ADD COLUMN read_permission ENUM("all","member","admin") NOT NULL DEFAULT "all" AFTER display_type',
                'ALTER TABLE boards ADD COLUMN write_permission ENUM("member","admin") NOT NULL DEFAULT "member" AFTER read_permission',
                'ALTER TABLE boards ADD COLUMN comment_permission ENUM("member","admin") NOT NULL DEFAULT "member" AFTER write_permission',
                'ALTER TABLE boards MODIFY COLUMN display_type ENUM("list","gallery","calendar") NOT NULL DEFAULT "list"',
                'ALTER TABLE posts ADD COLUMN category VARCHAR(60) NOT NULL DEFAULT "" AFTER content',
                'ALTER TABLE posts ADD COLUMN tags VARCHAR(255) NOT NULL DEFAULT "" AFTER category',
                'ALTER TABLE posts ADD INDEX post_search (board_id,status,category,title)',
                'ALTER TABLE characters ADD COLUMN growth_stage VARCHAR(80) NOT NULL DEFAULT "" AFTER image_path',
                'ALTER TABLE fish_entries ADD COLUMN reward_currency INT UNSIGNED NOT NULL DEFAULT 0 AFTER item_id',
                'ALTER TABLE explore_regions ADD COLUMN reward_currency INT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_quantity',
                'ALTER TABLE fishing_spots ADD COLUMN success_rate TINYINT UNSIGNED NOT NULL DEFAULT 70 AFTER description',
                'ALTER TABLE fish_entries ADD COLUMN image_path VARCHAR(255) NULL AFTER item_id',
                'ALTER TABLE posts ADD COLUMN password_hash VARCHAR(255) NULL AFTER status',
            ]
            as $sql
        ) {
            try {
                $db->exec($sql);
            } catch (PDOException $error) {
                if (!in_array((int) ($error->errorInfo[1] ?? 0), [1060, 1061], true)) {
                    throw $error;
                }
            }
        }
        $db->prepare('INSERT IGNORE INTO schema_migrations(version) VALUES (?)')->execute([
            '2026-10-15-core-columns',
        ]);
    }
    if ((int) $db->query('SELECT COUNT(*) FROM settings')->fetchColumn() === 0) {
        $path = namyu_data_path('site.json');
        if (is_readable($path)) {
            $json = (string) file_get_contents($path);
            $stmt = $db->prepare('INSERT INTO settings (`key`,value_json) VALUES ("site",?)');
            $stmt->execute([$json]);
        }
    }
    if ((int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $path = namyu_data_path('users.json');
        $rows = is_readable($path) ? json_decode((string) file_get_contents($path), true) : [];
        $stmt = $db->prepare(
            'INSERT INTO users (id,username,email,display_name,password_hash,role,active,created_at) VALUES (?,?,?,?,?,?,?,?)',
        );
        foreach (is_array($rows) ? $rows : [] as $row) {
            $stmt->execute([
                (int) $row['id'],
                (string) $row['username'],
                (string) $row['email'],
                (string) $row['displayName'],
                (string) $row['passwordHash'],
                (string) $row['role'],
                (int) ($row['active'] ?? 1),
                (string) ($row['createdAt'] ?? date('Y-m-d H:i:s')),
            ]);
        }
    }
    if ((int) $db->query('SELECT COUNT(*) FROM notices')->fetchColumn() === 0) {
        $path = namyu_data_path('notices.json');
        $rows = is_readable($path) ? json_decode((string) file_get_contents($path), true) : [];
        $stmt = $db->prepare(
            'INSERT INTO notices (id,title,content,pinned,created_at,updated_at) VALUES (?,?,?,?,?,?)',
        );
        foreach (is_array($rows) ? $rows : [] as $row) {
            $stmt->execute([
                (int) $row['id'],
                (string) $row['title'],
                (string) $row['content'],
                (int) ($row['pinned'] ?? 0),
                (string) $row['createdAt'],
                (string) $row['updatedAt'],
            ]);
        }
    }
    if ((int) $db->query('SELECT COUNT(*) FROM boards')->fetchColumn() === 0) {
        $db->exec(
            'INSERT INTO boards (slug,name,description,display_type,read_permission,write_permission,comment_permission,thumbnail_width,thumbnail_height,thumbnail_fit,posts_per_page) VALUES ("notice","공지사항","사이트 운영 공지","list","all","admin","member",320,240,"cover",20)',
        );
    }
    if ((int) $db->query('SELECT COUNT(*) FROM pages')->fetchColumn() === 0) {
        $stmt = $db->prepare('INSERT INTO pages (page_key,document_json) VALUES (?,?)');
        foreach (array_keys(namyu_editable_pages()) as $key) {
            $path = namyu_data_path('page-' . $key . '.json');
            if (is_readable($path)) {
                $stmt->execute([$key, (string) file_get_contents($path)]);
            }
        }
    }
    $stmt = $db->prepare('INSERT IGNORE INTO pages (page_key,document_json) VALUES (?,?)');
    foreach (namyu_system_pages() as $key => $meta) {
        if (in_array($key, ['intro', 'home', 'guide'], true)) {
            continue;
        }
        $document = namyu_default_page_document_for($key, (string) $meta['label']);
        $stmt->execute([$key, json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }
    namyu_migrate_community();
    namyu_migrate_extensions();
    namyu_migrate_adventure();
    namyu_migrate_economy();
    namyu_migrate_primary_character();
    namyu_migrate_resources();
    namyu_migrate_explore_results();
    namyu_migrate_parties();
    namyu_migrate_skill_items();
    $done = true;
}
function namyu_site_config(): array
{
    $defaults = require __DIR__ . '/config/site.php';
    $stmt = namyu_db()->prepare('SELECT value_json FROM settings WHERE `key`="site"');
    $stmt->execute();
    $saved = json_decode((string) ($stmt->fetchColumn() ?: ''), true);
    return is_array($saved) ? array_replace_recursive($defaults, $saved) : $defaults;
}
function namyu_save_site_config(array $config): bool
{
    $json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $stmt = namyu_db()->prepare(
        'INSERT INTO settings (`key`,value_json) VALUES ("site",?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)',
    );
    return $stmt->execute([$json]);
}
function namyu_boards(): array
{
    $rows = namyu_db()
        ->query(
            'SELECT id,slug,name,description,display_type AS displayType,read_permission AS readPermission,write_permission AS writePermission,comment_permission AS commentPermission,thumbnail_width AS thumbnailWidth,thumbnail_height AS thumbnailHeight,thumbnail_fit AS thumbnailFit,posts_per_page AS postsPerPage,updated_at AS updatedAt FROM boards ORDER BY id',
        )
        ->fetchAll();
    return is_array($rows) ? $rows : [];
}
function namyu_update_board(int $id, array $input): bool
{
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 100);
    if ($id < 1 || $name === '') {
        return false;
    }
    $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 255);
    $type = in_array($input['displayType'] ?? '', ['list', 'gallery', 'calendar'], true)
        ? $input['displayType']
        : 'list';
    $fit = in_array($input['thumbnailFit'] ?? '', ['cover', 'contain'], true)
        ? $input['thumbnailFit']
        : 'cover';
    $width = max(80, min(1920, (int) ($input['thumbnailWidth'] ?? 320)));
    $height = max(80, min(1920, (int) ($input['thumbnailHeight'] ?? 240)));
    $perPage = max(5, min(500, (int) ($input['postsPerPage'] ?? 20)));
    $read = in_array($input['readPermission'] ?? '', ['all', 'member', 'admin'], true)
        ? $input['readPermission']
        : 'all';
    $write = in_array($input['writePermission'] ?? '', ['member', 'admin'], true)
        ? $input['writePermission']
        : 'member';
    $comment = in_array($input['commentPermission'] ?? '', ['member', 'admin'], true)
        ? $input['commentPermission']
        : 'member';
    $stmt = namyu_db()->prepare(
        'UPDATE boards SET name=?,description=?,display_type=?,read_permission=?,write_permission=?,comment_permission=?,thumbnail_width=?,thumbnail_height=?,thumbnail_fit=?,posts_per_page=? WHERE id=?',
    );
    return $stmt->execute([
        $name,
        $description,
        $type,
        $read,
        $write,
        $comment,
        $width,
        $height,
        $fit,
        $perPage,
        $id,
    ]);
}
function namyu_board(int $id): ?array
{
    foreach (namyu_boards() as $board) {
        if ((int) $board['id'] === $id) {
            return $board;
        }
    }
    return null;
}
function namyu_board_by_slug(string $slug): ?array
{
    foreach (namyu_boards() as $board) {
        if ((string) $board['slug'] === $slug) {
            return $board;
        }
    }
    return null;
}
function namyu_create_board(array $input): ?int
{
    $slug = namyu_entity_slug('boards', null);
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 100);
    if ($name === '' || preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) !== 1) {
        return null;
    }
    try {
        $stmt = namyu_db()->prepare(
            'INSERT INTO boards (slug,name,description,display_type,read_permission,write_permission,comment_permission,thumbnail_width,thumbnail_height,thumbnail_fit,posts_per_page) VALUES (?,?,?,"list","all","member","member",320,240,"cover",20)',
        );
        $stmt->execute([$slug, $name, mb_substr(trim((string) ($input['description'] ?? '')), 0, 255)]);
        return (int) namyu_db()->lastInsertId();
    } catch (Throwable) {
        return null;
    }
}
function namyu_delete_board(int $id): bool
{
    $board = namyu_board($id);
    if ($board === null || $board['slug'] === 'notice') {
        return false;
    }
    $stmt = namyu_db()->prepare('DELETE FROM boards WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}
function namyu_board_posts(int $boardId): array
{
    $stmt = namyu_db()->prepare(
        'SELECT p.id,p.title,p.status,p.category,p.tags,p.is_notice AS isNotice,p.thumbnail_path AS thumbnailPath,p.view_count AS viewCount,p.created_at AS createdAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName FROM posts p LEFT JOIN users u ON u.id=p.author_id WHERE p.board_id=? ORDER BY p.is_notice DESC,p.id DESC',
    );
    $stmt->execute([$boardId]);
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}
function namyu_public_board_posts(
    int $boardId,
    int $limit = 20,
    int $offset = 0,
    string $query = '',
    string $category = '',
    string $tag = '',
): array {
    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    $where = ['p.board_id=?', "p.status='published'"];
    $params = [$boardId];
    $query = mb_substr(trim($query), 0, 80);
    $category = mb_substr(trim($category), 0, 60);
    $tag = mb_substr(trim($tag), 0, 60);
    if ($query !== '') {
        $where[] = '(p.title LIKE ? OR p.content LIKE ? OR p.tags LIKE ?)';
        $like = '%' . $query . '%';
        array_push($params, $like, $like, $like);
    }
    if ($category !== '') {
        $where[] = 'p.category=?';
        $params[] = $category;
    }
    if ($tag !== '') {
        $where[] = "CONCAT(',',REPLACE(p.tags,' ',''),',') LIKE CONCAT('%,',?,',%')";
        $params[] = str_replace(' ', '', $tag);
    }
    $stmt = namyu_db()->prepare(
        'SELECT p.id,p.title,p.content,p.category,p.tags,p.is_notice AS isNotice,p.password_hash IS NOT NULL AS locked,p.thumbnail_path AS thumbnailPath,p.view_count AS viewCount,p.created_at AS createdAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName FROM posts p LEFT JOIN users u ON u.id=p.author_id WHERE ' .
            implode(' AND ', $where) .
            " ORDER BY p.is_notice DESC,p.id DESC LIMIT {$limit} OFFSET {$offset}",
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}
function namyu_public_board_post_count(
    int $boardId,
    string $query = '',
    string $category = '',
    string $tag = '',
): int {
    $where = ['board_id=?', "status='published'"];
    $params = [$boardId];
    $query = mb_substr(trim($query), 0, 80);
    $category = mb_substr(trim($category), 0, 60);
    $tag = mb_substr(trim($tag), 0, 60);
    if ($query !== '') {
        $where[] = '(title LIKE ? OR content LIKE ? OR tags LIKE ?)';
        $like = '%' . $query . '%';
        array_push($params, $like, $like, $like);
    }
    if ($category !== '') {
        $where[] = 'category=?';
        $params[] = $category;
    }
    if ($tag !== '') {
        $where[] = "CONCAT(',',REPLACE(tags,' ',''),',') LIKE CONCAT('%,',?,',%')";
        $params[] = str_replace(' ', '', $tag);
    }
    $stmt = namyu_db()->prepare('SELECT COUNT(*) FROM posts WHERE ' . implode(' AND ', $where));
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}
function namyu_public_board_calendar_posts(int $boardId, string $month, int $limit = 100): array
{
    if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
        $month = date('Y-m');
    }
    $start = $month . '-01 00:00:00';
    $end = date('Y-m-d H:i:s', strtotime($start . ' +1 month'));
    $limit = max(5, min(500, $limit));
    $stmt = namyu_db()->prepare(
        "SELECT p.id,p.title,p.category,p.created_at AS createdAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName FROM posts p LEFT JOIN users u ON u.id=p.author_id WHERE p.board_id=? AND p.status='published' AND p.created_at>=? AND p.created_at<? ORDER BY p.created_at ASC,p.id ASC LIMIT {$limit}",
    );
    $stmt->execute([$boardId, $start, $end]);
    return $stmt->fetchAll() ?: [];
}
function namyu_board_categories(int $boardId): array
{
    $stmt = namyu_db()->prepare(
        "SELECT DISTINCT category FROM posts WHERE board_id=? AND status='published' AND category<>'' ORDER BY category",
    );
    $stmt->execute([$boardId]);
    return array_values(array_filter(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
}
function namyu_board_post(int $boardId, int $postId, bool $admin = false): ?array
{
    $sql =
        'SELECT p.id,p.board_id AS boardId,p.author_id AS authorId,p.title,p.content,p.category,p.tags,p.status,p.password_hash AS passwordHash,p.is_notice AS isNotice,p.thumbnail_path AS thumbnailPath,p.view_count AS viewCount,p.created_at AS createdAt,p.updated_at AS updatedAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName FROM posts p LEFT JOIN users u ON u.id=p.author_id WHERE p.board_id=? AND p.id=?' .
        ($admin ? '' : " AND p.status='published'");
    $stmt = namyu_db()->prepare($sql);
    $stmt->execute([$boardId, $postId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}
function namyu_post_comments(int $postId, bool $admin = false): array
{
    $stmt = namyu_db()->prepare(
        'SELECT c.id,c.post_id AS postId,c.parent_id AS parentId,c.author_id AS authorId,c.content,c.status,c.created_at AS createdAt,c.updated_at AS updatedAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName FROM post_comments c LEFT JOIN users u ON u.id=c.author_id WHERE c.post_id=?' .
            ($admin ? '' : ' AND c.status="visible"') .
            ' ORDER BY COALESCE(c.parent_id,c.id),c.parent_id IS NOT NULL,c.id',
    );
    $stmt->execute([$postId]);
    return $stmt->fetchAll() ?: [];
}
function namyu_post_comment(int $postId, int $commentId, bool $admin = false): ?array
{
    $stmt = namyu_db()->prepare(
        'SELECT c.id,c.post_id AS postId,c.parent_id AS parentId,c.author_id AS authorId,c.content,c.status,c.created_at AS createdAt,c.updated_at AS updatedAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName FROM post_comments c LEFT JOIN users u ON u.id=c.author_id WHERE c.post_id=? AND c.id=?' .
            ($admin ? '' : ' AND c.status="visible"'),
    );
    $stmt->execute([$postId, $commentId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}
function namyu_save_post_comment(int $postId, int $authorId, string $content, int $parentId = 0): ?int
{
    $content = mb_substr(trim($content), 0, 10000);
    if ($postId < 1 || $authorId < 1 || $content === '') {
        return null;
    }
    $parentId = max(0, $parentId);
    if ($parentId > 0) {
        $parent = namyu_post_comment($postId, $parentId, true);
        if ($parent === null) {
            return null;
        }
        $parentId = (int) ($parent['parentId'] ?? 0) ?: $parentId;
    }
    $stmt = namyu_db()->prepare(
        'INSERT INTO post_comments (post_id,parent_id,author_id,content) VALUES (?,?,?,?)',
    );
    if (!$stmt->execute([$postId, $parentId ?: null, $authorId, $content])) {
        return null;
    }
    return (int) namyu_db()->lastInsertId();
}
function namyu_can_manage_comment(array $comment, ?array $user = null): bool
{
    $user ??= namyu_current_user();
    if ($user === null) {
        return false;
    }
    if (in_array((string) ($user['role'] ?? 'member'), ['admin', 'owner'], true)) {
        return true;
    }
    return (int) ($comment['authorId'] ?? 0) === (int) ($user['id'] ?? 0);
}
function namyu_update_post_comment(int $postId, int $commentId, string $content): bool
{
    $content = mb_substr(trim($content), 0, 10000);
    if ($content === '') {
        return false;
    }
    $stmt = namyu_db()->prepare(
        'UPDATE post_comments SET content=? WHERE post_id=? AND id=? AND status="visible"',
    );
    $stmt->execute([$content, $postId, $commentId]);
    return $stmt->rowCount() > 0;
}
function namyu_hide_post_comment(int $commentId): bool
{
    $stmt = namyu_db()->prepare('UPDATE post_comments SET status="hidden" WHERE id=?');
    $stmt->execute([$commentId]);
    return $stmt->rowCount() > 0;
}
function namyu_hide_board_post(int $postId): bool
{
    $stmt = namyu_db()->prepare('UPDATE posts SET status="hidden" WHERE id=?');
    $stmt->execute([$postId]);
    return $stmt->rowCount() > 0;
}
function namyu_report_content(int $reporterId, string $targetType, int $targetId, string $reason): bool
{
    if (!in_array($targetType, ['post', 'comment', 'character'], true) || $targetId < 1) {
        return false;
    }
    $reason = mb_substr(trim($reason), 0, 255);
    $stmt = namyu_db()->prepare(
        'INSERT INTO content_reports (reporter_id,target_type,target_id,reason) VALUES (?,?,?,?)',
    );
    return $stmt->execute([$reporterId, $targetType, $targetId, $reason]);
}
function namyu_content_reports(): array
{
    $rows = namyu_db()
        ->query(
            'SELECT r.id,r.target_type AS targetType,r.target_id AS targetId,r.reason,r.status,r.created_at AS createdAt,u.display_name AS reporterName FROM content_reports r LEFT JOIN users u ON u.id=r.reporter_id ORDER BY r.id DESC',
        )
        ->fetchAll();
    return $rows ?: [];
}
function namyu_resolve_content_report(int $reportId, bool $hideTarget = false): bool
{
    $stmt = namyu_db()->prepare('SELECT target_type,target_id,status FROM content_reports WHERE id=?');
    $stmt->execute([$reportId]);
    $report = $stmt->fetch();
    if (!is_array($report)) {
        return false;
    }
    if ($hideTarget) {
        $hidden = match ((string) $report['target_type']) {
            'post' => namyu_hide_board_post((int) $report['target_id']),
            'comment' => namyu_hide_post_comment((int) $report['target_id']),
            default => false,
        };
        if (!$hidden) {
            return false;
        }
    }
    $stmt = namyu_db()->prepare('UPDATE content_reports SET status="resolved" WHERE id=?');
    $stmt->execute([$reportId]);
    namyu_audit(
        $hideTarget ? 'report.hide_target' : 'report.resolve',
        'content-report',
        (string) $reportId,
        (string) $report['target_type'] . '#' . (int) $report['target_id'],
    );
    return true;
}
function namyu_save_board_post(int $boardId, array $input, ?int $postId = null): ?int
{
    $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 200);
    $content = mb_substr(trim((string) ($input['content'] ?? '')), 0, 50000);
    if ($boardId < 1 || $title === '' || $content === '') {
        return null;
    }
    $status = in_array($input['status'] ?? 'published', ['draft', 'published', 'hidden'], true)
        ? $input['status'] ?? 'published'
        : 'published';
    $isNotice = isset($input['isNotice']) ? 1 : 0;
    $category = mb_substr(trim((string) ($input['category'] ?? '')), 0, 60);
    $tags = mb_substr(trim((string) ($input['tags'] ?? '')), 0, 255);
    $thumbnail = trim((string) ($input['thumbnailPath'] ?? ''));
    if (
        $thumbnail !== '' &&
        preg_match('#^/media\?file=[a-f0-9]{32}(?:-thumb)?\.(?:png|jpe?g|webp|gif)$#', $thumbnail) !== 1
    ) {
        $thumbnail = '';
    }
    $author = namyu_current_user();
    $authorId = $author === null ? null : (int) $author['id'];
    $password = (string) ($input['postPassword'] ?? '');
    $passwordHash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
    if ($postId !== null && $postId > 0) {
        $existing = namyu_board_post($boardId, $postId, true);
        if ($existing === null) {
            return null;
        }
        if ($passwordHash === null) {
            $passwordHash =
                ($input['clearPassword'] ?? '') === '1' ? null : $existing['passwordHash'] ?? null;
        }
        $stmt = namyu_db()->prepare(
            'UPDATE posts SET title=?,content=?,category=?,tags=?,thumbnail_path=?,is_notice=?,status=?,password_hash=? WHERE board_id=? AND id=?',
        );
        if (
            !$stmt->execute([
                $title,
                $content,
                $category,
                $tags,
                $thumbnail !== '' ? $thumbnail : null,
                $isNotice,
                $status,
                $passwordHash,
                $boardId,
                $postId,
            ])
        ) {
            return null;
        }
        namyu_add_post_images($postId, $_FILES['images'] ?? null);
        return $postId;
    }
    $stmt = namyu_db()->prepare(
        'INSERT INTO posts (board_id,author_id,title,content,category,tags,thumbnail_path,is_notice,status,password_hash) VALUES (?,?,?,?,?,?,?,?,?,?)',
    );
    if (
        !$stmt->execute([
            $boardId,
            $authorId,
            $title,
            $content,
            $category,
            $tags,
            $thumbnail !== '' ? $thumbnail : null,
            $isNotice,
            $status,
            $passwordHash,
        ])
    ) {
        return null;
    }
    $saved = (int) namyu_db()->lastInsertId();
    namyu_add_post_images($saved, $_FILES['images'] ?? null);
    return $saved;
}
function namyu_post_images(int $postId): array
{
    if ($postId < 1) {
        return [];
    }
    $stmt = namyu_db()->prepare(
        'SELECT id,image_path AS imagePath FROM post_images WHERE post_id=? ORDER BY id',
    );
    $stmt->execute([$postId]);
    return $stmt->fetchAll() ?: [];
}
function namyu_add_post_images(int $postId, mixed $uploads, int $maxImages = 200): int
{
    if ($postId < 1 || !is_array($uploads) || !is_array($uploads['name'] ?? null)) {
        return 0;
    }
    $remaining = max(0, $maxImages - count(namyu_post_images($postId)));
    if ($remaining === 0) {
        return 0;
    }
    $added = 0;
    foreach (array_keys($uploads['name']) as $index) {
        if ($added >= $remaining) {
            break;
        }
        $file = [];
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
            $file[$key] = $uploads[$key][$index] ?? null;
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $image = namyu_store_uploaded_image($file);
        if ($image === null) {
            continue;
        }
        $stmt = namyu_db()->prepare('INSERT INTO post_images (post_id,image_path) VALUES (?,?)');
        if ($stmt->execute([$postId, $image])) {
            $added++;
        }
    }
    if ($added > 0) {
        namyu_audit('post.images.add', 'post', (string) $postId, (string) $added);
    }
    return $added;
}
function namyu_delete_post_image(int $postId, int $imageId): bool
{
    if ($postId < 1 || $imageId < 1) {
        return false;
    }
    $stmt = namyu_db()->prepare('DELETE FROM post_images WHERE id=? AND post_id=?');
    $stmt->execute([$imageId, $postId]);
    if ($stmt->rowCount() > 0) {
        namyu_audit('post.image.delete', 'post', (string) $postId, (string) $imageId);
        return true;
    }
    return false;
}
function namyu_delete_board_post(int $boardId, int $postId): bool
{
    $stmt = namyu_db()->prepare('DELETE FROM posts WHERE board_id=? AND id=?');
    $stmt->execute([$boardId, $postId]);
    return $stmt->rowCount() > 0;
}
function namyu_increment_post_views(int $boardId, int $postId): void
{
    $stmt = namyu_db()->prepare('UPDATE posts SET view_count=view_count+1 WHERE board_id=? AND id=?');
    $stmt->execute([$boardId, $postId]);
}
function namyu_permission_allowed(string $permission, ?array $user = null): bool
{
    $user ??= namyu_current_user();
    return match ($permission) {
        'all' => true,
        'member' => $user !== null,
        'admin' => $user !== null && in_array((string) ($user['role'] ?? 'member'), ['admin', 'owner'], true),
        default => false,
    };
}
function namyu_can_read_board(array $board, ?array $user = null): bool
{
    return namyu_permission_allowed((string) ($board['readPermission'] ?? 'all'), $user);
}
function namyu_can_write_board(array $board, ?array $user = null): bool
{
    return namyu_permission_allowed((string) ($board['writePermission'] ?? 'member'), $user);
}
function namyu_can_manage_post(array $post, ?array $user = null): bool
{
    $user ??= namyu_current_user();
    if ($user === null) {
        return false;
    }
    if (in_array((string) ($user['role'] ?? 'member'), ['admin', 'owner'], true)) {
        return true;
    }
    return (int) ($post['authorId'] ?? 0) === (int) ($user['id'] ?? 0);
}
function namyu_characters(bool $admin = false, string $query = ''): array
{
    $where = $admin ? ['1=1'] : ["c.status='approved'"];
    $params = [];
    $query = mb_substr(trim($query), 0, 80);
    if ($query !== '') {
        $where[] = 'LOCATE(?,c.name)>0';
        $params[] = $query;
    }
    $stmt = namyu_db()->prepare(
        'SELECT c.id,c.owner_id AS ownerId,c.name,c.summary,c.profile,c.image_path AS imagePath,c.growth_stage AS growthStage,c.status,c.created_at AS createdAt,c.updated_at AS updatedAt,u.display_name AS ownerName FROM characters c LEFT JOIN users u ON u.id=c.owner_id WHERE ' .
            implode(' AND ', $where) .
            ' ORDER BY c.id DESC',
    );
    $stmt->execute($params);
    return $stmt->fetchAll() ?: [];
}
function namyu_character(int $id, bool $admin = false): ?array
{
    $stmt = namyu_db()->prepare(
        'SELECT c.id,c.owner_id AS ownerId,c.name,c.summary,c.profile,c.image_path AS imagePath,c.growth_stage AS growthStage,c.status,c.created_at AS createdAt,c.updated_at AS updatedAt,u.display_name AS ownerName FROM characters c LEFT JOIN users u ON u.id=c.owner_id WHERE c.id=?' .
            ($admin ? '' : " AND c.status='approved'"),
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}
function namyu_save_character(array $input, ?int $id = null, bool $admin = false): ?int
{
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 100);
    $summary = mb_substr(trim((string) ($input['summary'] ?? '')), 0, 255);
    $profile = mb_substr(trim((string) ($input['profile'] ?? '')), 0, 50000);
    if ($name === '' || $profile === '') {
        return null;
    }
    $image = trim((string) ($input['imagePath'] ?? ($input['image_path'] ?? '')));
    if ($image !== '' && preg_match('#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#', $image) !== 1) {
        $image = '';
    }
    $stage = mb_substr(trim((string) ($input['growthStage'] ?? ($input['growth_stage'] ?? ''))), 0, 80);
    $user = namyu_current_user();
    $ownerId = $user === null ? null : (int) $user['id'];
    $status =
        $admin && in_array($input['status'] ?? '', ['pending', 'approved', 'rejected', 'hidden'], true)
            ? $input['status'] ?? 'published'
            : 'pending';
    $old = $id ? namyu_character($id, true) : null;
    if ($id && !$old) {
        return null;
    }
    if ($old && !$admin && $old['status'] !== 'pending') return null;
    if (!namyu_growth_enabled()) {
        $stage = (string) ($old['growthStage'] ?? '');
    }
    $fields = namyu_validate_character_fields($input, $id);
    if ($fields === null) {
        return null;
    }
    if ($admin) {
        $ownerId = array_key_exists('ownerId', $input)
            ? ((int) $input['ownerId'] ?:
            null)
            : $old['ownerId'] ?? $ownerId;
        if ($ownerId !== null && namyu_user((int) $ownerId) === null) {
            return null;
        }
    } elseif ($old && (int) $old['ownerId'] !== (int) ($user['id'] ?? 0)) {
        return null;
    }
    if ($id !== null && $id > 0) {
        $saved = namyu_update_character_record(
            $id,
            [$name, $summary, $profile, $image !== '' ? $image : null, $stage, $status],
            $ownerId,
            $admin,
            $fields,
        );
        return $saved;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'INSERT INTO characters (owner_id,name,summary,profile,image_path,growth_stage,status) VALUES (?,?,?,?,?,?,?)',
        );
        $stmt->execute([$ownerId, $name, $summary, $profile, $image !== '' ? $image : null, $stage, $status]);
        $saved = (int) $db->lastInsertId();
        namyu_store_character_fields($saved, $fields);
        $db->commit();
        return $saved;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_delete_character(int $id): bool
{
    $owned = namyu_db()->prepare('SELECT COUNT(*) FROM character_inventory WHERE character_id=? AND quantity>0');
    $owned->execute([$id]);
    if ((int)$owned->fetchColumn()>0) return false;
    $stmt = namyu_db()->prepare('DELETE FROM characters WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}
function namyu_world_documents(bool $admin = false, string $query = '', string $category = ''): array
{
    $where = $admin ? ['1=1'] : ["status='published'"];
    $params = [];
    $query = mb_substr(trim($query), 0, 80);
    $category = mb_substr(trim($category), 0, 80);
    if ($query !== '') {
        $where[] = '(title LIKE ? OR summary LIKE ? OR content LIKE ?)';
        $like = '%' . $query . '%';
        array_push($params, $like, $like, $like);
    }
    if ($category !== '') {
        $where[] = 'category=?';
        $params[] = $category;
    }
    $stmt = namyu_db()->prepare(
        'SELECT id,slug,title,category,summary,content,status,created_at AS createdAt,updated_at AS updatedAt FROM world_documents WHERE ' .
            implode(' AND ', $where) .
            ' ORDER BY category ASC,id DESC',
    );
    $stmt->execute($params);
    return $stmt->fetchAll() ?: [];
}
function namyu_world_document(string|int $key, bool $admin = false): ?array
{
    $field = is_int($key) ? 'id' : 'slug';
    $stmt = namyu_db()->prepare(
        'SELECT id,slug,title,category,summary,content,status,created_at AS createdAt,updated_at AS updatedAt FROM world_documents WHERE ' .
            $field .
            '=?' .
            ($admin ? '' : " AND status='published'"),
    );
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}
function namyu_save_world_document(array $input, ?int $id = null): ?int
{
    $slug = namyu_entity_slug('world_documents', $id);
    $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 160);
    $category = mb_substr(trim((string) ($input['category'] ?? '')), 0, 80);
    $summary = mb_substr(trim((string) ($input['summary'] ?? '')), 0, 255);
    $content = mb_substr(trim((string) ($input['content'] ?? '')), 0, 80000);
    $status = in_array($input['status'] ?? 'draft', ['draft', 'published', 'hidden'], true)
        ? ($input['status'] ?? 'published')
        : 'draft';
    if (preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) !== 1 || $title === '' || $content === '') {
        return null;
    }
    try {
        if ($id !== null && $id > 0) {
            $stmt = namyu_db()->prepare(
                'UPDATE world_documents SET slug=?,title=?,category=?,summary=?,content=?,status=? WHERE id=?',
            );
            return $stmt->execute([$slug, $title, $category, $summary, $content, $status, $id]) ? $id : null;
        }
        $stmt = namyu_db()->prepare(
            'INSERT INTO world_documents (slug,title,category,summary,content,status) VALUES (?,?,?,?,?,?)',
        );
        $stmt->execute([$slug, $title, $category, $summary, $content, $status]);
        return (int) namyu_db()->lastInsertId();
    } catch (Throwable) {
        return null;
    }
}
function namyu_delete_world_document(int $id): bool
{
    $stmt = namyu_db()->prepare('DELETE FROM world_documents WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}
function namyu_items(bool $admin = false, string $type = ''): array
{
    $where = $admin ? ['1=1'] : ["status='published'"];
    $params = [];
    $type = mb_substr(trim($type), 0, 40);
    if ($type !== '') {
        $where[] = 'type=?';
        $params[] = $type;
    }
    $stmt = namyu_db()->prepare(
        'SELECT id,slug,name,type,description,price,sell_price,shop_enabled,can_sell,can_gift,can_use,hp_effect,mp_effect,stat_key,stat_effect,image_path AS imagePath,status,category_id AS categoryId,(SELECT name FROM item_categories WHERE id=economy_items.category_id) AS categoryName,created_at AS createdAt,updated_at AS updatedAt FROM economy_items WHERE ' .
            implode(' AND ', $where) .
            ' ORDER BY type,name',
    );
    $stmt->execute($params);
    return $stmt->fetchAll() ?: [];
}
function namyu_item(int $id, bool $admin = false): ?array
{
    $stmt = namyu_db()->prepare(
        'SELECT id,slug,name,type,description,price,sell_price,shop_enabled,can_sell,can_gift,can_use,hp_effect,mp_effect,stat_key,stat_effect,image_path AS imagePath,status,category_id AS categoryId,(SELECT name FROM item_categories WHERE id=economy_items.category_id) AS categoryName FROM economy_items WHERE id=?' .
            ($admin ? '' : " AND status='published'"),
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}
function namyu_save_item(array $input, ?int $id = null): ?int
{
    return namyu_save_item_record($input, $id);
}

function namyu_delete_item(int $id): bool
{
    try {
        $used = namyu_db()->prepare('SELECT COUNT(*) FROM user_inventory WHERE item_id=? AND quantity>0');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            return false;
        }
        $stmt = namyu_db()->prepare('DELETE FROM economy_items WHERE id=?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    } catch (PDOException) {
        return false;
    }
}
function namyu_currency_name(): string
{
    $site = namyu_site_config();
    $name = trim((string) ($site['currencyName'] ?? ''));
    return $name !== '' ? $name : '코인';
}
function namyu_wallet(int $userId): int
{
    $stmt = namyu_db()->prepare('INSERT IGNORE INTO user_wallets (user_id,balance) VALUES (?,100)');
    $stmt->execute([$userId]);
    $stmt = namyu_db()->prepare('SELECT balance FROM user_wallets WHERE user_id=?');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}
function namyu_credit_wallet(int $userId, int $amount): void
{
    if ($amount <= 0) {
        return;
    }
    namyu_wallet($userId);
    $stmt = namyu_db()->prepare('UPDATE user_wallets SET balance=balance+? WHERE user_id=?');
    $stmt->execute([$amount, $userId]);
}
function namyu_admin_adjust_wallet(int $userId, int $delta): bool
{
    if ($delta === 0) {
        return true;
    }
    namyu_wallet($userId);
    $stmt = namyu_db()->prepare(
        'UPDATE user_wallets SET balance=GREATEST(0,CAST(balance AS SIGNED)+?) WHERE user_id=?',
    );
    return $stmt->execute([$delta, $userId]);
}
function namyu_admin_adjust_inventory(int $userId, int $itemId, int $delta): bool
{
    if ($itemId < 1 || $delta === 0) {
        return false;
    }
    $stmt = namyu_db()->prepare('SELECT id FROM economy_items WHERE id=?');
    $stmt->execute([$itemId]);
    if ($stmt->fetchColumn() === false) {
        return false;
    }
    namyu_add_inventory($userId, $itemId, $delta);
    return true;
}
function namyu_add_inventory(int $userId, int $itemId, int $quantity): void
{
    if ($quantity === 0) {
        return;
    }
    $character = namyu_inventory_character($userId);
    if ($character !== null) {
        namyu_character_add_inventory($character, $itemId, $quantity);
        return;
    }
    $stmt = namyu_db()->prepare(
        'INSERT INTO user_inventory (user_id,item_id,quantity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE quantity=GREATEST(0,quantity+VALUES(quantity))',
    );
    $stmt->execute([$userId, $itemId, $quantity]);
}
function namyu_inventory(int $userId): array
{
    $character = namyu_inventory_character($userId);
    if ($character !== null) {
        $stmt = namyu_db()->prepare('SELECT i.*,i.image_path AS imagePath,i.category_id AS categoryId,ic.name AS categoryName,ic.kind AS categoryKind,ui.quantity FROM character_inventory ui JOIN economy_items i ON i.id=ui.item_id LEFT JOIN item_categories ic ON ic.id=i.category_id WHERE ui.character_id=? AND ui.quantity>0 ORDER BY i.name');
        $stmt->execute([$character]);
        return $stmt->fetchAll();
    }
    $stmt = namyu_db()->prepare(
        'SELECT i.id,i.slug,i.name,i.type,i.category_id AS categoryId,ic.name AS categoryName,ic.kind AS categoryKind,i.description,i.image_path AS imagePath,ui.quantity FROM user_inventory ui JOIN economy_items i ON i.id=ui.item_id LEFT JOIN item_categories ic ON ic.id=i.category_id WHERE ui.user_id=? AND ui.quantity>0 ORDER BY i.type,i.name',
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll() ?: [];
}
function namyu_buy_item(int $userId, int $itemId, int $quantity): bool
{
    if ($quantity < 1 || $quantity > 99) {
        return false;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $userLock = $db->prepare('SELECT id FROM users WHERE id=? AND active=1 FOR UPDATE');
        $userLock->execute([$userId]);
        if (!$userLock->fetchColumn()) throw new RuntimeException('Invalid user');
        $stmt = $db->prepare('SELECT price FROM economy_items WHERE id=? AND status="published" AND shop_enabled=1 FOR UPDATE');
        $stmt->execute([$itemId]);
        $price = $stmt->fetchColumn();
        if ($price === false) {
            $db->rollBack();
            return false;
        }
        $total = (int) $price * $quantity;
        namyu_wallet($userId);
        $stmt = $db->prepare('UPDATE user_wallets SET balance=balance-? WHERE user_id=? AND balance>=?');
        $stmt->execute([$total, $userId, $total]);
        if ($total > 0 && $stmt->rowCount() !== 1) {
            $db->rollBack();
            return false;
        }
        namyu_add_inventory($userId, $itemId, $quantity);
        namyu_economy_log($userId, namyu_inventory_character($userId), 'buy', $itemId, $quantity, -$total);
        $stmt = $db->prepare(
            'INSERT INTO shop_orders (user_id,item_id,quantity,total_price) VALUES (?,?,?,?)',
        );
        $stmt->execute([$userId, $itemId, $quantity, $total]);
        $db->commit();
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}
function namyu_explore_regions(bool $admin = false): array
{
    $stmt = namyu_db()->query(
        'SELECT r.id,r.slug,r.name,r.description,r.requirement,r.reward_item_id AS rewardItemId,r.reward_quantity AS rewardQuantity,r.reward_currency AS rewardCurrency,r.image_path AS imagePath,r.status,i.name AS rewardName FROM explore_regions r LEFT JOIN economy_items i ON i.id=r.reward_item_id ' .
            ($admin ? '' : 'WHERE r.status="published"') .
            ' ORDER BY r.id DESC',
    );
    return $stmt->fetchAll() ?: [];
}
function namyu_save_explore_region(array $input, ?int $id = null): ?int
{
    $slug = namyu_entity_slug('explore_regions', $id);
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 120);
    $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 20000);
    $requirement = mb_substr(trim((string) ($input['requirement'] ?? '')), 0, 255);
    $reward = max(0, (int) ($input['rewardItemId'] ?? 0));
    $qty = max(0, min(999, (int) ($input['rewardQuantity'] ?? 0)));
    $currency = max(0, min(1000000, (int) ($input['rewardCurrency'] ?? 0)));
    $image = trim((string) ($input['imagePath'] ?? ''));
    if ($image !== '' && preg_match('#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#', $image) !== 1) {
        $image = '';
    }
    $status = in_array($input['status'] ?? 'published', ['draft', 'published', 'hidden'], true)
        ? $input['status']
        : 'published';
    if (preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) !== 1 || $name === '') {
        return null;
    }
    try {
        if ($id !== null && $id > 0) {
            $stmt = namyu_db()->prepare(
                'UPDATE explore_regions SET slug=?,name=?,description=?,requirement=?,reward_item_id=?,reward_quantity=?,reward_currency=?,image_path=?,status=? WHERE id=?',
            );
            return $stmt->execute([
                $slug,
                $name,
                $description,
                $requirement,
                $reward ?: null,
                $qty,
                $currency,
                $image ?: null,
                $status,
                $id,
            ])
                ? $id
                : null;
        }
        $stmt = namyu_db()->prepare(
            'INSERT INTO explore_regions (slug,name,description,requirement,reward_item_id,reward_quantity,reward_currency,image_path,status) VALUES (?,?,?,?,?,?,?,?,?)',
        );
        $stmt->execute([
            $slug,
            $name,
            $description,
            $requirement,
            $reward ?: null,
            $qty,
            $currency,
            $image ?: null,
            $status,
        ]);
        return (int) namyu_db()->lastInsertId();
    } catch (Throwable) {
        return null;
    }
}
function namyu_delete_explore_region(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $stmt = namyu_db()->prepare('DELETE FROM explore_regions WHERE id=?');
    return $stmt->execute([$id]);
}
function namyu_delete_fishing_spot(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $stmt = namyu_db()->prepare('DELETE FROM fishing_spots WHERE id=?');
    return $stmt->execute([$id]);
}
function namyu_delete_fish(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $stmt = namyu_db()->prepare('DELETE FROM fish_entries WHERE id=?');
    return $stmt->execute([$id]);
}
function namyu_activity_ready(int $userId, string $activity): bool
{
    // Called inside the reward transaction. A user-row lock serializes concurrent requests.
    $db = namyu_db();
    $stmt = $db->prepare('SELECT id FROM users WHERE id=? AND active=1 FOR UPDATE');
    $stmt->execute([$userId]);
    if ($stmt->fetchColumn() === false) {
        return false;
    }
    $table = $activity === 'fishing' ? 'fishing_logs' : 'explore_logs';
    $stmt = $db->prepare(
        'SELECT id FROM ' .
            $table .
            ' WHERE user_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 3 SECOND) LIMIT 1',
    );
    $stmt->execute([$userId]);
    return $stmt->fetchColumn() === false;
}
function namyu_run_explore(int $userId, int $regionId): bool
{
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$userId]);
        if (!namyu_activity_ready($userId, 'explore')) {
            throw new RuntimeException('잠시 뒤(3초) 다시 탐색해 주세요.');
        }
        $character = namyu_inventory_character($userId);
        if ($character === null) {
            throw new RuntimeException('탐색할 승인 캐릭터가 없습니다.');
        }
        if (namyu_party_busy_character($character)) {
            throw new RuntimeException('파티 출정 중인 캐릭터는 혼자 탐색할 수 없습니다.');
        }
        if (!namyu_consume_entry($character)) {
            throw new RuntimeException('기력이 없습니다. 내일 다시 회복됩니다.');
        }
        foreach (namyu_explore_regions(false) as $region) {
            if ((int) $region['id'] === $regionId) {
                $randomResult=namyu_explore_random_result($userId,$region);
                if($randomResult!==null){
                    namyu_economy_log($userId,namyu_inventory_character($userId),'explore',(int)$randomResult['rewardItem'],$randomResult['rewardItem']>0?(int)$randomResult['rewardQuantity']:0,(int)$randomResult['reward'],['name'=>$randomResult['name'],'text'=>$randomResult['text']]);
                    $db->prepare('INSERT INTO explore_logs(user_id,region_id,reward_item_id,reward_quantity) VALUES (?,?,?,?)')->execute([$userId,$regionId,$randomResult['rewardItem']?:null,$randomResult['rewardItem']>0?$randomResult['rewardQuantity']:0]);
                    $db->commit();return true;
                }
                throw new RuntimeException('이 지역에서는 아직 탐색할 수 없습니다.');
            }
        }
        throw new RuntimeException('공개된 지역이 아닙니다.');
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        // 안내할 수 있는 실패는 그대로 알리고, DB 오류 등은 숨긴다.
        if ($error instanceof RuntimeException && !$error instanceof PDOException) {
            throw $error;
        }
        return false;
    }
}
function namyu_fishing_spots(bool $admin = false): array
{
    $stmt = namyu_db()->query(
        'SELECT id,slug,name,description,success_rate AS successRate,status FROM fishing_spots ' .
            ($admin ? '' : 'WHERE status="published"') .
            ' ORDER BY id DESC',
    );
    return $stmt->fetchAll() ?: [];
}
function namyu_save_fishing_spot(array $input, ?int $id = null): ?int
{
    $slug = namyu_entity_slug('fishing_spots', $id);
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 120);
    $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 20000);
    $success = max(0, min(100, (int) ($input['successRate'] ?? 70)));
    $status = in_array($input['status'] ?? 'published', ['draft', 'published', 'hidden'], true)
        ? $input['status']
        : 'published';
    if (preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) !== 1 || $name === '') {
        return null;
    }
    try {
        if ($id !== null && $id > 0) {
            $stmt = namyu_db()->prepare(
                'UPDATE fishing_spots SET slug=?,name=?,description=?,success_rate=?,status=? WHERE id=?',
            );
            return $stmt->execute([$slug, $name, $description, $success, $status, $id]) ? $id : null;
        }
        $stmt = namyu_db()->prepare(
            'INSERT INTO fishing_spots (slug,name,description,success_rate,status) VALUES (?,?,?,?,?)',
        );
        $stmt->execute([$slug, $name, $description, $success, $status]);
        return (int) namyu_db()->lastInsertId();
    } catch (Throwable) {
        return null;
    }
}
function namyu_fish_entries(int $spotId = 0, bool $admin = false): array
{
    $where = $spotId > 0 ? ['f.spot_id=?'] : ['1=1'];
    $params = $spotId > 0 ? [$spotId] : [];
    if (!$admin) {
        $where[] = 'f.status="published"';
    }
    $stmt = namyu_db()->prepare(
        'SELECT f.id,f.spot_id AS spotId,f.item_id AS itemId,f.image_path AS imagePath,f.reward_currency AS rewardCurrency,f.name,f.probability,f.description,f.status,s.name AS spotName,i.name AS itemName FROM fish_entries f JOIN fishing_spots s ON s.id=f.spot_id LEFT JOIN economy_items i ON i.id=f.item_id WHERE ' .
            implode(' AND ', $where) .
            ' ORDER BY s.name,f.name',
    );
    $stmt->execute($params);
    return $stmt->fetchAll() ?: [];
}
function namyu_save_fish(array $input, ?int $id = null): ?int
{
    $spot = max(0, (int) ($input['spotId'] ?? 0));
    $item = max(0, (int) ($input['itemId'] ?? 0));
    $currency = max(0, min(1000000, (int) ($input['rewardCurrency'] ?? 0)));
    $image = trim((string) ($input['imagePath'] ?? ''));
    if ($image !== '' && preg_match('#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#', $image) !== 1) {
        $image = '';
    }
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 120);
    $prob = max(1, min(10000, (int) ($input['probability'] ?? 100)));
    $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 20000);
    $status = in_array($input['status'] ?? 'published', ['draft', 'published', 'hidden'], true)
        ? $input['status']
        : 'published';
    if ($spot < 1 || $name === '') {
        return null;
    }
    if ($id !== null && $id > 0) {
        $stmt = namyu_db()->prepare(
            'UPDATE fish_entries SET spot_id=?,item_id=?,image_path=?,reward_currency=?,name=?,probability=?,description=?,status=? WHERE id=?',
        );
        return $stmt->execute([
            $spot,
            $item ?: null,
            $image ?: null,
            $currency,
            $name,
            $prob,
            $description,
            $status,
            $id,
        ])
            ? $id
            : null;
    }
    $stmt = namyu_db()->prepare(
        'INSERT INTO fish_entries (spot_id,item_id,image_path,reward_currency,name,probability,description,status) VALUES (?,?,?,?,?,?,?,?)',
    );
    $stmt->execute([$spot, $item ?: null, $image ?: null, $currency, $name, $prob, $description, $status]);
    return (int) namyu_db()->lastInsertId();
}
function namyu_run_fishing(int $userId, int $spotId): ?array
{
    if ($spotId < 1) {
        return null;
    }
    $stmt = namyu_db()->prepare('SELECT success_rate FROM fishing_spots WHERE id=? AND status="published"');
    $stmt->execute([$spotId]);
    $successRate = $stmt->fetchColumn();
    if ($successRate === false) {
        return null;
    }
    $successRate = max(0, min(100, (int) $successRate));
    $db = namyu_db();
    $db->beginTransaction();
    try {
        if (!namyu_activity_ready($userId, 'fishing')) {
            $db->rollBack();
            return ['status' => 'cooldown'];
        }
        $fish = namyu_fish_entries($spotId, false);
        if ($fish === []) {
            $db->rollBack();
            return ['status' => 'empty'];
        }
        if (random_int(1, 100) > $successRate) {
            $stmt = namyu_db()->prepare(
                'INSERT INTO fishing_logs (user_id,spot_id,fish_id,item_id) VALUES (?,?,NULL,NULL)',
            );
            $stmt->execute([$userId, $spotId]);
            $db->commit();
            return ['status' => 'miss'];
        }
        $sum = array_sum(array_map(static fn(array $row): int => (int) $row['probability'], $fish));
        $roll = random_int(1, max(1, $sum));
        $cursor = 0;
        $caught = $fish[0];
        foreach ($fish as $row) {
            $cursor += (int) $row['probability'];
            if ($roll <= $cursor) {
                $caught = $row;
                break;
            }
        }
        if ((int) $caught['itemId'] > 0) {
            namyu_add_inventory($userId, (int) $caught['itemId'], 1);
        }
        namyu_credit_wallet($userId, (int) ($caught['rewardCurrency'] ?? 0));
        namyu_economy_log($userId, namyu_inventory_character($userId), 'fishing', (int)$caught['itemId'], (int)$caught['itemId']>0?1:0, (int)($caught['rewardCurrency']??0), ['name'=>$caught['name']]);
        $stmt = namyu_db()->prepare(
            'INSERT INTO fishing_logs (user_id,spot_id,fish_id,item_id) VALUES (?,?,?,?)',
        );
        $stmt->execute([$userId, $spotId, (int) $caught['id'], (int) $caught['itemId'] ?: null]);
        $db->commit();
        return array_merge($caught, ['status' => 'catch']);
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_fishing_collection(int $userId): array
{
    $stmt = namyu_db()->prepare(
        'SELECT DISTINCT f.id,f.name,f.description,f.image_path AS imagePath,s.name AS spotName,i.name AS itemName FROM fishing_logs l JOIN fish_entries f ON f.id=l.fish_id JOIN fishing_spots s ON s.id=f.spot_id LEFT JOIN economy_items i ON i.id=f.item_id WHERE l.user_id=? ORDER BY s.name,f.name',
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll() ?: [];
}
function namyu_spot_messages(int $spotId, int $limit = 50, int $afterId = 0): array
{
    if ($spotId < 1) {
        return [];
    }
    $limit = max(1, min(200, $limit));
    $where = 'm.spot_id=?';
    $viewer = (int) (namyu_current_user()['id'] ?? 0);
    $where .=
        ' AND NOT EXISTS(SELECT 1 FROM user_blocks ub WHERE (ub.user_id=' .
        $viewer .
        ' AND ub.blocked_id=m.user_id) OR (ub.blocked_id=' .
        $viewer .
        ' AND ub.user_id=m.user_id))';
    $params = [$spotId];
    if ($afterId > 0) {
        $where .= ' AND m.id>?';
        $params[] = $afterId;
    }
    $stmt = namyu_db()->prepare(
        'SELECT m.id,m.body,m.created_at AS createdAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName,' .
            '(SELECT name FROM characters WHERE owner_id=m.user_id AND status="approved" ORDER BY id LIMIT 1) AS characterName,' .
            '(SELECT image_path FROM characters WHERE owner_id=m.user_id AND status="approved" ORDER BY id LIMIT 1) AS characterImage ' .
            'FROM spot_messages m LEFT JOIN users u ON u.id=m.user_id WHERE ' .
            $where .
            ' ORDER BY m.id DESC LIMIT ' .
            $limit,
    );
    $stmt->execute($params);
    return array_reverse($stmt->fetchAll() ?: []);
}
function namyu_touch_presence(int $userId, string $context): void
{
    if ($userId < 1 || $context === '') {
        return;
    }
    $stmt = namyu_db()->prepare(
        'INSERT INTO presence (context,user_id) VALUES (?,?) ON DUPLICATE KEY UPDATE updated_at=NOW()',
    );
    $stmt->execute([mb_substr($context, 0, 80), $userId]);
}
function namyu_online_characters(string $context, int $windowSeconds = 60): array
{
    if ($context === '') {
        return [];
    }
    $windowSeconds = max(10, min(600, $windowSeconds));
    $stmt = namyu_db()->prepare(
        'SELECT u.id AS userId,u.display_name AS displayName,' .
            '(SELECT name FROM characters WHERE owner_id=u.id AND status="approved" ORDER BY id LIMIT 1) AS characterName,' .
            '(SELECT image_path FROM characters WHERE owner_id=u.id AND status="approved" ORDER BY id LIMIT 1) AS characterImage ' .
            'FROM presence p JOIN users u ON u.id=p.user_id WHERE p.context=? AND p.updated_at>DATE_SUB(NOW(),INTERVAL ? SECOND) AND NOT EXISTS(SELECT 1 FROM user_blocks ub WHERE (ub.user_id=' .
            (int) (namyu_current_user()['id'] ?? 0) .
            ' AND ub.blocked_id=u.id) OR (ub.blocked_id=' .
            (int) (namyu_current_user()['id'] ?? 0) .
            ' AND ub.user_id=u.id)) ORDER BY characterName,u.display_name',
    );
    $stmt->execute([mb_substr($context, 0, 80), $windowSeconds]);
    return $stmt->fetchAll() ?: [];
}
function namyu_post_spot_message(int $userId, int $spotId, string $body): bool
{
    $body = mb_substr(trim($body), 0, 500);
    if ($userId < 1 || $spotId < 1 || $body === '') {
        return false;
    }
    $stmt = namyu_db()->prepare('SELECT id FROM fishing_spots WHERE id=? AND status="published"');
    $stmt->execute([$spotId]);
    if ($stmt->fetchColumn() === false) {
        return false;
    }
    $stmt = namyu_db()->prepare('INSERT INTO spot_messages (spot_id,user_id,body) VALUES (?,?,?)');
    return $stmt->execute([$spotId, $userId, $body]);
}
function namyu_region_messages(int $regionId, int $limit = 50, int $afterId = 0): array
{
    if ($regionId < 1) {
        return [];
    }
    $limit = max(1, min(200, $limit));
    $viewer = (int) (namyu_current_user()['id'] ?? 0);
    $where =
        'm.region_id=? AND NOT EXISTS(SELECT 1 FROM user_blocks ub WHERE (ub.user_id=' .
        $viewer .
        ' AND ub.blocked_id=m.user_id) OR (ub.blocked_id=' .
        $viewer .
        ' AND ub.user_id=m.user_id))';
    $params = [$regionId];
    if ($afterId > 0) {
        $where .= ' AND m.id>?';
        $params[] = $afterId;
    }
    $stmt = namyu_db()->prepare(
        'SELECT m.id,m.body,m.created_at AS createdAt,u.display_name AS authorName,' .
            '(SELECT name FROM characters WHERE owner_id=m.user_id AND status="approved" ORDER BY id LIMIT 1) AS characterName,' .
            '(SELECT image_path FROM characters WHERE owner_id=m.user_id AND status="approved" ORDER BY id LIMIT 1) AS characterImage ' .
            'FROM region_messages m LEFT JOIN users u ON u.id=m.user_id WHERE ' .
            $where .
            ' ORDER BY m.id DESC LIMIT ' .
            $limit,
    );
    $stmt->execute($params);
    return array_reverse($stmt->fetchAll() ?: []);
}
function namyu_post_region_message(int $userId, int $regionId, string $body): bool
{
    $body = mb_substr(trim($body), 0, 500);
    if ($userId < 1 || $regionId < 1 || $body === '') {
        return false;
    }
    $stmt = namyu_db()->prepare('SELECT id FROM explore_regions WHERE id=? AND status="published"');
    $stmt->execute([$regionId]);
    if ($stmt->fetchColumn() === false) {
        return false;
    }
    $stmt = namyu_db()->prepare('INSERT INTO region_messages (region_id,user_id,body) VALUES (?,?,?)');
    return $stmt->execute([$regionId, $userId, $body]);
}
function namyu_chat_rooms(?int $userId = null, bool $admin = false): array
{
    if ($admin) {
        $rows = namyu_db()
            ->query(
                'SELECT r.id,r.title,r.room_type AS roomType,r.created_at AS createdAt,(SELECT body FROM chat_messages m WHERE m.room_id=r.id ORDER BY m.id DESC LIMIT 1) AS lastMessage FROM chat_rooms r ORDER BY r.updated_at DESC',
            )
            ->fetchAll();
        return $rows ?: [];
    }
    $stmt = namyu_db()->prepare(
        'SELECT r.id,r.title,r.room_type AS roomType,r.created_at AS createdAt,(SELECT COUNT(*) FROM chat_messages m WHERE m.room_id=r.id AND m.status="visible" AND m.id>cm.last_read_message_id AND (m.user_id IS NULL OR m.user_id<>cm.user_id) AND NOT EXISTS(SELECT 1 FROM user_blocks ub WHERE (ub.user_id=cm.user_id AND ub.blocked_id=m.user_id) OR (ub.blocked_id=cm.user_id AND ub.user_id=m.user_id))) AS unreadCount,(SELECT body FROM chat_messages m WHERE m.room_id=r.id AND m.status="visible" AND NOT EXISTS(SELECT 1 FROM user_blocks ub WHERE (ub.user_id=cm.user_id AND ub.blocked_id=m.user_id) OR (ub.blocked_id=cm.user_id AND ub.user_id=m.user_id)) ORDER BY m.id DESC LIMIT 1) AS lastMessage FROM chat_rooms r JOIN chat_members cm ON cm.room_id=r.id WHERE cm.user_id=? ORDER BY r.updated_at DESC',
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll() ?: [];
}
function namyu_chat_room(int $roomId, ?int $userId = null, bool $admin = false): ?array
{
    if ($admin) {
        $stmt = namyu_db()->prepare(
            'SELECT id,title,room_type AS roomType,created_at AS createdAt FROM chat_rooms WHERE id=?',
        );
        $stmt->execute([$roomId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }
    $stmt = namyu_db()->prepare(
        'SELECT r.id,r.title,r.room_type AS roomType,r.created_at AS createdAt FROM chat_rooms r JOIN chat_members cm ON cm.room_id=r.id WHERE r.id=? AND cm.user_id=?',
    );
    $stmt->execute([$roomId, $userId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}
function namyu_create_chat_room(array $input, int $creatorId): ?int
{
    $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 160);
    if ($title === '') {
        return null;
    }
    $type = ($input['roomType'] ?? 'group') === 'direct' ? 'direct' : 'group';
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO chat_rooms (title,room_type,created_by) VALUES (?,?,?)');
        $stmt->execute([$title, $type, $creatorId]);
        $roomId = (int) $db->lastInsertId();
        $stmt = $db->prepare('INSERT INTO chat_members (room_id,user_id,role) VALUES (?,?,?)');
        $stmt->execute([$roomId, $creatorId, 'owner']);
        foreach (
            array_unique(
                array_filter(array_map('intval', explode(',', (string) ($input['memberIds'] ?? '')))),
            )
            as $memberId
        ) {
            if ($memberId > 0 && $memberId !== $creatorId) {
                $stmt->execute([$roomId, $memberId, 'member']);
            }
        }
        $db->commit();
        return $roomId;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_chat_messages(int $roomId, bool $admin = false, int $beforeId = 0): array
{
    $stmt = namyu_db()->prepare(
        'SELECT m.id,m.room_id AS roomId,m.user_id AS userId,m.body,m.status,m.created_at AS createdAt,COALESCE((SELECT pc.name FROM characters pc WHERE pc.owner_id=u.id AND pc.status=0x617070726f766564 ORDER BY pc.id LIMIT 1),CONVERT(0xecba90eba6aded84b020ebafb8eb93b1eba19d USING utf8mb4)) AS authorName,' .
            '(SELECT name FROM characters WHERE owner_id=m.user_id AND status="approved" ORDER BY id LIMIT 1) AS characterName,' .
            '(SELECT image_path FROM characters WHERE owner_id=m.user_id AND status="approved" ORDER BY id LIMIT 1) AS characterImage ' .
            'FROM chat_messages m LEFT JOIN users u ON u.id=m.user_id WHERE m.room_id=?' .
            ($admin ? '' : ' AND m.status="visible"') .
            ($admin
                ? ''
                : ' AND NOT EXISTS(SELECT 1 FROM user_blocks ub WHERE (ub.user_id=' .
                    (int) (namyu_current_user()['id'] ?? 0) .
                    ' AND ub.blocked_id=m.user_id) OR (ub.blocked_id=' .
                    (int) (namyu_current_user()['id'] ?? 0) .
                    ' AND ub.user_id=m.user_id))') .
            ($beforeId > 0 ? ' AND m.id<' . $beforeId : '') .
            ' ORDER BY m.id DESC LIMIT 200',
    );
    $stmt->execute([$roomId]);
    return array_reverse($stmt->fetchAll() ?: []);
}
function namyu_send_chat_message(int $roomId, int $userId, string $body): ?int
{
    $room = namyu_chat_room($roomId, $userId);
    if ($room === null) {
        return null;
    }
    $body = mb_substr(trim($body), 0, 5000);
    if ($body === '') {
        return null;
    }
    $members = namyu_db()->prepare('SELECT user_id FROM chat_members WHERE room_id=? AND user_id<>?');
    $members->execute([$roomId, $userId]);
    $recipients = $members->fetchAll(PDO::FETCH_COLUMN);
    if (($room['roomType'] ?? '') === 'direct') {
        foreach ($recipients as $recipient) {
            if (namyu_user_blocked($userId, (int) $recipient)) {
                return null;
            }
        }
    }
    $stmt = namyu_db()->prepare('INSERT INTO chat_messages (room_id,user_id,body) VALUES (?,?,?)');
    if (!$stmt->execute([$roomId, $userId, $body])) {
        return null;
    }
    $messageId = (int) namyu_db()->lastInsertId();
    namyu_db()
        ->prepare('UPDATE chat_rooms SET updated_at=NOW() WHERE id=?')
        ->execute([$roomId]);
    foreach ($recipients as $recipient) {
        if (!namyu_user_blocked($userId, (int) $recipient)) {
            namyu_notify((int) $recipient, '새 채팅 메시지: ' . $room['title'], '/chat?room=' . $roomId);
        }
    }
    return $messageId;
}
function namyu_report_chat_message(int $messageId, int $reporterId, string $reason): bool
{
    $reason = mb_substr(trim($reason), 0, 255);
    if ($reason === '') {
        return false;
    }
    $stmt = namyu_db()->prepare(
        'SELECT m.id FROM chat_messages m JOIN chat_members cm ON cm.room_id=m.room_id WHERE m.id=? AND cm.user_id=? AND m.status="visible"',
    );
    $stmt->execute([$messageId, $reporterId]);
    if ($stmt->fetchColumn() === false) {
        return false;
    }
    $stmt = namyu_db()->prepare('INSERT INTO chat_reports (message_id,reporter_id,reason) VALUES (?,?,?)');
    return $stmt->execute([$messageId, $reporterId, $reason]);
}
function namyu_chat_reports(): array
{
    $rows = namyu_db()
        ->query(
            'SELECT r.id,r.reason,r.status,r.created_at AS createdAt,m.body,u.display_name AS reporterName FROM chat_reports r JOIN chat_messages m ON m.id=r.message_id LEFT JOIN users u ON u.id=r.reporter_id ORDER BY r.id DESC',
        )
        ->fetchAll();
    return $rows ?: [];
}
function namyu_trim_excess_records(string $table, int $limit = 1000): void
{
    $allowed = ['audit_logs', 'login_attempts', 'notifications', 'chat_messages'];
    if (!in_array($table, $allowed, true)) {
        return;
    }
    $db = namyu_db();
    try {
        $count = (int) $db->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
        if ($count > $limit) {
            $excess = $count - $limit;
            $db->exec('DELETE FROM `' . $table . '` ORDER BY id ASC LIMIT ' . $excess);
        }
    } catch (Throwable) {
    }
}

function namyu_audit(
    string $action,
    string $targetType = '',
    string $targetId = '',
    string $detail = '',
): void {
    try {
        $user = namyu_current_user();
        $stmt = namyu_db()->prepare(
            'INSERT INTO audit_logs (user_id,action,target_type,target_id,detail,ip_address) VALUES (?,?,?,?,?,?)',
        );
        $stmt->execute([
            $user['id'] ?? null,
            mb_substr($action, 0, 80),
            mb_substr($targetType, 0, 80),
            mb_substr($targetId, 0, 80),
            mb_substr($detail, 0, 255),
            mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
        ]);
        if (random_int(1, 20) === 1) {
            namyu_trim_excess_records('audit_logs', 1000);
        }
    } catch (Throwable) {
    }
}
function namyu_audit_logs(int $limit = 100): array
{
    $limit = max(1, min(500, $limit));
    $rows = namyu_db()
        ->query(
            "SELECT a.id,a.action,a.target_type AS targetType,a.target_id AS targetId,a.detail,a.ip_address AS ipAddress,a.created_at AS createdAt,u.display_name AS userName FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT {$limit}",
        )
        ->fetchAll();
    return $rows ?: [];
}
function namyu_install_lock_path(): string
{
    return namyu_data_path('installed.lock');
}
function namyu_is_install_locked(): bool
{
    return is_file(namyu_install_lock_path());
}
function namyu_write_install_lock(): void
{
    if (file_put_contents(namyu_install_lock_path(), date(DATE_ATOM), LOCK_EX) === false) throw new RuntimeException('Cannot write installation lock');
}
function namyu_restore_lock_path(): string
{
    return namyu_data_path('restore.lock');
}
function namyu_is_restore_locked(): bool
{
    $lockPath = namyu_restore_lock_path();
    if (!is_file($lockPath)) {
        return false;
    }
    $raw = @file_get_contents($lockPath);
    $data = @json_decode((string) $raw, true);
    $started = is_array($data) && isset($data['timestamp']) ? (int) $data['timestamp'] : (int) @filemtime($lockPath);
    if ($started > 0 && (time() - $started) > 900) {
        @unlink($lockPath);
        return false;
    }
    return true;
}
function namyu_backup_tables(): array
{
    return [
        'schema_migrations',
        'item_categories',
        'settings',
        'users',
        'pages',
        'page_drafts',
        'saved_templates',
        'page_revisions',
        'custom_pages',
        'menu_templates',
        'notices',
        'boards',
        'posts',
        'post_images',
        'post_comments',
        'characters',
        'character_field_values',
        'character_relations',
        'character_revisions',
        'character_rooms',
        'world_documents',
        'economy_items',
        'user_wallets',
        'user_inventory',
        'adventure_states',
        'character_inventory',
        'character_resources',
        'economy_logs',
        'room_furniture',
        'shop_orders',
        'explore_regions',
        'explore_logs',
        'fishing_spots',
        'fish_entries',
        'fishing_logs',
        'spot_messages',
        'region_messages',
        'presence',
        'chat_rooms',
        'chat_members',
        'chat_messages',
        'chat_reports',
        'user_blocks',
        'notifications',
        'password_resets',
        'post_attachments',
        'content_reports',
        'audit_logs',
        'adventure_parties',
        'adventure_party_members',
        'adventure_party_logs',
    ];
}
function namyu_create_backup(): array
{
    $db = namyu_db();
    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) {
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
    }
    $backup = ['version' => 1, 'createdAt' => date(DATE_ATOM), 'tables' => []];
    try {
        foreach (namyu_backup_tables() as $table) {
            $backup['tables'][$table] = $db->query('SELECT * FROM `' . $table . '`')->fetchAll() ?: [];
        }
        if ($ownsTransaction) {
            $db->commit();
        }
        return $backup;
    } catch (Throwable $error) {
        if ($ownsTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
function namyu_encrypt_backup(array $backup, string $passphrase): string
{
    if (mb_strlen($passphrase) < 8) {
        throw new InvalidArgumentException('백업 암호는 8자 이상이어야 합니다.');
    }
    $plaintext = json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $salt = random_bytes(16);
    $iv = random_bytes(12);
    $key = hash_pbkdf2('sha256', $passphrase, $salt, 100000, 32, true);
    $tag = '';
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($ciphertext === false) {
        throw new RuntimeException('백업 암호화에 실패했습니다.');
    }
    return json_encode([
        'format' => 'namyu-backup-encrypted',
        'version' => 1,
        'createdAt' => date(DATE_ATOM),
        'kdf' => [
            'algo' => 'sha256',
            'salt' => bin2hex($salt),
            'iterations' => 100000,
        ],
        'cipher' => 'aes-256-gcm',
        'iv' => bin2hex($iv),
        'tag' => bin2hex($tag),
        'data' => base64_encode($ciphertext),
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}
function namyu_decrypt_backup(string $raw, string $passphrase): ?array
{
    $package = @json_decode($raw, true);
    if (!is_array($package) || ($package['format'] ?? '') !== 'namyu-backup-encrypted') {
        return null;
    }
    $salt = hex2bin((string) ($package['kdf']['salt'] ?? ''));
    $iv = hex2bin((string) ($package['iv'] ?? ''));
    $tag = hex2bin((string) ($package['tag'] ?? ''));
    $iterations = (int) ($package['kdf']['iterations'] ?? 100000);
    $ciphertext = base64_decode((string) ($package['data'] ?? ''), true);
    if (!$salt || !$iv || !$tag || !$ciphertext || $iterations < 10000) {
        return null;
    }
    $key = hash_pbkdf2('sha256', $passphrase, $salt, $iterations, 32, true);
    $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($plaintext === false) {
        return null;
    }
    $data = @json_decode($plaintext, true);
    return is_array($data) ? $data : null;
}
function namyu_restore_backup(array $backup, ?array $currentOwner = null): bool
{
    if (!namyu_validate_backup($backup)) {
        return false;
    }
    $lockPath = namyu_restore_lock_path();
    $handle = @fopen($lockPath, 'x');
    if ($handle === false) {
        if (!namyu_is_restore_locked()) {
            $handle = @fopen($lockPath, 'w');
        }
        if ($handle === false) {
            return false;
        }
    }
    fwrite($handle, json_encode(['timestamp' => time(), 'date' => date(DATE_ATOM)], JSON_THROW_ON_ERROR));
    fclose($handle);
    @chmod($lockPath, 0600);
    try {
        @set_time_limit(0);
        @ignore_user_abort(true);
        $owner = $currentOwner ?? namyu_current_user();
        return namyu_restore_backup_data($backup, $owner);
    } catch (Throwable $error) {
        error_log('NAMYU backup restore failed: ' . $error->getMessage());
        return false;
    } finally {
        @unlink($lockPath);
    }
}
function namyu_restore_backup_data(array $backup, ?array $currentOwner = null): bool
{
    if (!namyu_validate_backup($backup)) {
        return false;
    }
    $db = namyu_db();
    $snapshotDirectory = namyu_data_path('backups');
    if (!is_dir($snapshotDirectory) && !mkdir($snapshotDirectory, 0700, true)) {
        return false;
    }
    // 복원 전 스냅샷 저장 및 최근 5개 유지
    $snapshotPath =
        $snapshotDirectory . '/before-restore-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.json';
    if (
        file_put_contents(
            $snapshotPath,
            json_encode(namyu_create_backup(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            LOCK_EX,
        ) === false
    ) {
        return false;
    }
    @chmod($snapshotPath, 0600);
    $existingSnapshots = glob($snapshotDirectory . '/before-restore-*.json') ?: [];
    if (count($existingSnapshots) > 5) {
        usort($existingSnapshots, static fn(string $a, string $b): int => filemtime($a) <=> filemtime($b));
        $removeCount = count($existingSnapshots) - 5;
        for ($i = 0; $i < $removeCount; $i++) {
            @unlink($existingSnapshots[$i]);
        }
    }

    $db->beginTransaction();
    try {
        $tables = array_reverse(namyu_backup_tables());
        foreach ($tables as $table) {
            $db->exec('DELETE FROM `' . $table . '`');
        }
        foreach (namyu_backup_tables() as $table) {
            $rows = $backup['tables'][$table] ?? [];
            if (!is_array($rows) || $rows === []) {
                continue;
            }
            foreach ($rows as $row) {
                if (!is_array($row) || $row === []) {
                    continue;
                }
                $cols = array_keys($row);
                $sql =
                    'INSERT INTO `' .
                    $table .
                    '` (`' .
                    implode('`,`', $cols) .
                    '`) VALUES (' .
                    implode(',', array_fill(0, count($cols), '?')) .
                    ')';
                $stmt = $db->prepare($sql);
                $stmt->execute(array_values($row));
            }
        }
        // 복원 후 현재 복원을 진행한 owner 계정 유지/복구
        if ($currentOwner !== null && !empty($currentOwner['username']) && !empty($currentOwner['passwordHash'])) {
            $ownerId = (int) ($currentOwner['id'] ?? 0);
            $check = $db->prepare('SELECT id FROM users WHERE id=?');
            $check->execute([$ownerId]);
            if ($check->fetchColumn() !== false) {
                $db->prepare('UPDATE users SET role="owner", active=1, password_hash=?, email=?, display_name=? WHERE id=?')->execute([
                    $currentOwner['passwordHash'],
                    $currentOwner['email'],
                    $currentOwner['displayName'],
                    $ownerId,
                ]);
            } else {
                $db->prepare('INSERT INTO users (id, username, email, display_name, password_hash, role, active) VALUES (?,?,?,?,?,"owner",1)')->execute([
                    $ownerId > 0 ? $ownerId : null,
                    $currentOwner['username'],
                    $currentOwner['email'],
                    $currentOwner['displayName'],
                    $currentOwner['passwordHash'],
                ]);
            }
        }

        $db->commit();
        namyu_audit('backup.restore', 'system', 'database', 'JSON restore');
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}

function namyu_validate_backup(array $backup): bool
{
    if (($backup['version'] ?? null) !== 1 || !is_array($backup['tables'] ?? null)) {
        return false;
    }
    foreach (namyu_backup_tables() as $table) {
        if (in_array($table, ['adventure_states','character_inventory','character_resources','economy_logs','adventure_parties','adventure_party_members','adventure_party_logs'], true) && !array_key_exists($table, $backup['tables'])) continue;
        if (!array_key_exists($table, $backup['tables']) || !is_array($backup['tables'][$table])) {
            return false;
        }
        $columns = namyu_db()
            ->query('SHOW COLUMNS FROM `' . $table . '`')
            ->fetchAll(PDO::FETCH_COLUMN);
        foreach ($backup['tables'][$table] as $row) {
            if (!is_array($row) || $row === [] || array_diff(array_keys($row), $columns) !== []) {
                return false;
            }
            foreach ($row as $value) {
                if ($value !== null && !is_scalar($value)) {
                    return false;
                }
            }
        }
    }
    return true;
}
function namyu_used_media_files(): array
{
    $used = [];
    $db = namyu_db();
    foreach (
        [
            'pages' => 'document_json',
            'adventure_states' => 'document_json',
            'page_drafts' => 'document_json',
            'page_revisions' => 'document_json',
            'character_revisions' => 'document_json',
            'settings' => 'value_json',
            'posts' => 'thumbnail_path',
            'post_images' => 'image_path',
            'characters' => 'image_path',
            'economy_items' => 'image_path',
            'explore_regions' => 'image_path',
            'fish_entries' => 'image_path',
        ]
        as $table => $column
    ) {
        try {
            $rows =
                $db->query('SELECT `' . $column . '` FROM `' . $table . '`')->fetchAll(PDO::FETCH_COLUMN) ?:
                [];
            foreach ($rows as $value) {
                if (
                    preg_match_all(
                        '/[a-f0-9]{32}(?:-thumb)?\.(?:png|jpe?g|webp|gif)/',
                        (string) $value,
                        $matches,
                    )
                ) {
                    foreach ($matches[0] as $file) {
                        $used[$file] = true;
                        if (str_contains($file, '-thumb.')) {
                            $used[str_replace('-thumb.', '.', $file)] = true;
                        }
                    }
                }
            }
        } catch (Throwable $error) {
            throw new RuntimeException('Media reference scan incomplete; cleanup stopped', 0, $error);
        }
    }
    return array_keys($used);
}
function namyu_cleanup_unused_media(): int
{
    $dir = namyu_data_path('uploads');
    if (!is_dir($dir)) {
        return 0;
    }
    $used = array_fill_keys(namyu_used_media_files(), true);
    $deleted = 0;
    $candidates = [];
    foreach (['png', 'jpg', 'jpeg', 'webp', 'gif'] as $extension) {
        foreach (['', '-thumb'] as $suffix) {
            $pattern = $dir . '/' . str_repeat('[a-f0-9]', 32) . $suffix . '.' . $extension;
            foreach (glob($pattern) ?: [] as $candidate) {
                $candidates[] = basename($candidate);
            }
        }
    }
    foreach ($candidates as $file) {
        if (!preg_match('/^[a-f0-9]{32}(?:-thumb)?\.(?:png|jpe?g|webp|gif)$/', $file)) {
            continue;
        }
        if (isset($used[$file])) {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        if (is_file($path) && filemtime($path) < time() - 86400 && @unlink($path)) {
            $deleted++;
        }
    }
    if ($deleted > 0) {
        namyu_audit('media.cleanup', 'media', 'unused', (string) $deleted);
    }
    return $deleted;
}
function namyu_media_path(string $file): ?string
{
    if (preg_match('/^[a-f0-9]{32}(?:-thumb)?\.(?:png|jpe?g|webp|gif)$/', $file) !== 1) {
        return null;
    }
    return namyu_data_path('uploads' . DIRECTORY_SEPARATOR . $file);
}
function namyu_store_uploaded_image(
    mixed $upload,
    int $maxBytes = 104857600,
    ?string &$thumbnailUrl = null,
    int $maxDimension = 0,
): ?string {
    if (
        !is_array($upload) ||
        ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        (int) ($upload['size'] ?? 0) < 1 ||
        (int) ($upload['size'] ?? 0) > $maxBytes
    ) {
        return null;
    }
    $tmp = (string) ($upload['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $dimensions = @getimagesize($tmp);
    if (
        !isset($extensions[$mime]) ||
        !is_array($dimensions) ||
        (int) ($dimensions[0] ?? 0) < 1 ||
        (int) ($dimensions[1] ?? 0) < 1 ||
        (int) $dimensions[0] > 15000 ||
        (int) $dimensions[1] > 15000 || (int) $dimensions[0] * (int) $dimensions[1] > 25000000
    ) {
        return null;
    }
    $directory = namyu_data_path('uploads');
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        return null;
    }
    $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $destination = $directory . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $destination)) {
        return null;
    }
    if ($maxDimension > 0 && !namyu_resize_uploaded_image($destination, $maxDimension)) {
        unlink($destination);
        return null;
    }
    $thumbnailUrl = namyu_create_image_thumbnail($destination, $name, $directory);
    namyu_audit('upload.image', 'media', $name, (string) $upload['size']);
    return '/media?file=' . $name;
}
function namyu_resize_uploaded_image(string $path, int $maxDimension): bool
{
    $info = @getimagesize($path);
    if (!$info || $maxDimension < 1) return false;
    [$width, $height] = $info;
    $scale = min(1, $maxDimension / $width, $maxDimension / $height);
    if ($scale >= 1) return true;
    $limit = ini_parse_quantity((string) ini_get('memory_limit'));
    if (!function_exists('imagecreatetruecolor') || ($limit > 0 && $width * $height * 8 + 16777216 > $limit - memory_get_usage(true))) return false;
    $loader = match ($info['mime']) {
        'image/png' => 'imagecreatefrompng', 'image/jpeg' => 'imagecreatefromjpeg',
        'image/webp' => 'imagecreatefromwebp', 'image/gif' => 'imagecreatefromgif', default => '',
    };
    if (!$loader || !function_exists($loader)) return false;
    $input = @$loader($path);
    if (!$input) return false;
    $w = max(1, (int) round($width * $scale)); $h = max(1, (int) round($height * $scale));
    $output = imagecreatetruecolor($w, $h);
    imagealphablending($output, false);
    imagesavealpha($output, true);
    imagefill($output, 0, 0, imagecolorallocatealpha($output, 0, 0, 0, 127));
    imagecopyresampled($output, $input, 0, 0, 0, 0, $w, $h, $width, $height);
    $ok = match ($info['mime']) {
        'image/png' => imagepng($output, $path), 'image/jpeg' => imagejpeg($output, $path, 88),
        'image/webp' => imagewebp($output, $path, 88), 'image/gif' => imagegif($output, $path), default => false,
    };
    imagedestroy($input); imagedestroy($output);
    return $ok;
}

function namyu_create_image_thumbnail(string $source, string $name, string $directory): ?string
{
    if (!function_exists('imagecreatetruecolor')) {
        return null;
    }
    $info = @getimagesize($source);
    if (!is_array($info)) {
        return null;
    }
    [$width, $height] = $info;
    $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
    $estimate = $width * $height * 8 + 16777216;
    if ($width < 1 || $height < 1 || $width * $height > 25000000 || ($memoryLimit > 0 && $estimate > $memoryLimit - memory_get_usage(true))) {
        return null;
    }
    $scale = min(1, 640 / $width, 480 / $height);
    $targetWidth = max(1, (int) round($width * $scale));
    $targetHeight = max(1, (int) round($height * $scale));
    $loader = match ($info['mime'] ?? '') {
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/gif' => 'imagecreatefromgif',
        'image/webp' => 'imagecreatefromwebp',
        default => null,
    };
    if ($loader === null || !function_exists($loader)) {
        return null;
    }
    $input = @$loader($source);
    if (!$input) {
        return null;
    }
    $output = imagecreatetruecolor($targetWidth, $targetHeight);
    $background = imagecolorallocate($output, 255, 255, 255);
    imagefill($output, 0, 0, $background);
    imagecopyresampled($output, $input, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
    $thumb = preg_replace('/\.[^.]+$/', '-thumb.jpg', $name);
    $ok = $thumb !== null && imagejpeg($output, $directory . DIRECTORY_SEPARATOR . $thumb, 84);
    imagedestroy($input);
    imagedestroy($output);
    return $ok ? '/media?file=' . $thumb : null;
}
function namyu_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function namyu_verify_csrf(): bool
{
    $value = $_POST['csrf_token'] ?? '';
    return is_string($value) && hash_equals(namyu_csrf_token(), $value);
}
function namyu_users(): array
{
    $rows = namyu_db()
        ->query(
            'SELECT id,username,email,display_name AS displayName,password_hash AS passwordHash,role,active,created_at AS createdAt FROM users ORDER BY id',
        )
        ->fetchAll();
    return is_array($rows) ? $rows : [];
}
function namyu_user(int $id): ?array
{
    $stmt = namyu_db()->prepare('SELECT id,username,email,display_name AS displayName,password_hash AS passwordHash,role,active,created_at AS createdAt FROM users WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}
function namyu_user_public_profile(int $id): ?array
{
    $stmt = namyu_db()->prepare(
        'SELECT id,username,display_name AS displayName,created_at AS createdAt FROM users WHERE id=? AND active=1',
    );
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!is_array($user)) {
        return null;
    }
    $viewer = namyu_current_user();
    $member = $viewer !== null ? 1 : 0;
    $admin = $viewer !== null && in_array($viewer['role'], ['admin', 'owner'], true) ? 1 : 0;
    $stmt = namyu_db()->prepare(
        'SELECT p.id,p.title,p.created_at AS createdAt FROM posts p JOIN boards b ON b.id=p.board_id WHERE p.author_id=? AND p.status="published" AND p.password_hash IS NULL AND (b.read_permission="all" OR (b.read_permission="member" AND ?=1) OR (b.read_permission="admin" AND ?=1)) ORDER BY p.id DESC LIMIT 10',
    );
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->bindValue(2, $member, PDO::PARAM_INT);
    $stmt->bindValue(3, $admin, PDO::PARAM_INT);
    $stmt->execute();
    $user['posts'] = $stmt->fetchAll() ?: [];
    $stmt = namyu_db()->prepare(
        'SELECT id,name,summary,image_path AS imagePath FROM characters WHERE owner_id=? AND status="approved" ORDER BY id DESC LIMIT 10',
    );
    $stmt->execute([$id]);
    $user['characters'] = $stmt->fetchAll() ?: [];
    return $user;
}
function namyu_is_https(): bool
{
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    if (isset($_SERVER['HTTP_CF_VISITOR']) && str_contains((string) $_SERVER['HTTP_CF_VISITOR'], '"scheme":"https"')) {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    $publicUrl = (string) (getenv('NAMYU_PUBLIC_URL') ?: (namyu_site_config()['publicUrl'] ?? ''));
    if ($publicUrl !== '' && str_starts_with($publicUrl, 'https://')) {
        return true;
    }
    return false;
}
function namyu_create_user(array $input, string $role = 'member'): ?int
{
    $username = mb_strtolower(trim((string) ($input['username'] ?? '')));
    $email = trim((string) ($input['email'] ?? ''));
    $display = mb_substr(trim((string) ($input['displayName'] ?? ($input['display_name'] ?? ''))), 0, 100);
    $password = (string) ($input['password'] ?? '');
    if (
        preg_match('/^[a-z0-9_]{3,30}$/', $username) !== 1 ||
        filter_var($email, FILTER_VALIDATE_EMAIL) === false ||
        $display === '' ||
        mb_strlen($password) < 8 || strlen($password) > 72
    ) {
        return null;
    }
    $role = in_array($role, ['member', 'admin', 'owner'], true) ? $role : 'member';
    if ($role === 'owner' && !namyu_is_owner()) {
        try {
            $userCount = (int) (namyu_db()->query('SELECT COUNT(*) FROM users')->fetchColumn() ?: 0);
            if ($userCount > 0) {
                $role = 'member';
            }
        } catch (Throwable) {
            $role = 'member';
        }
    }
    try {
        $stmt = namyu_db()->prepare(
            'INSERT INTO users (username,email,display_name,password_hash,role,active) VALUES (?,?,?,?,?,1)',
        );
        $stmt->execute([$username, $email, $display, password_hash($password, PASSWORD_DEFAULT), $role]);
        return (int) namyu_db()->lastInsertId();
    } catch (Throwable) {
        return null;
    }
}
function namyu_update_user(int $id, array $input, bool $admin = false): bool
{
    $user = namyu_user($id);
    if ($user === null) {
        return false;
    }
    $targetIsOwner = ($user['role'] ?? '') === 'owner';
    $requestedRole = (string) ($input['role'] ?? $user['role']);
    $roleChangingToOwner = ($requestedRole === 'owner');

    if ($admin && ($targetIsOwner || $roleChangingToOwner)) {
        if (!namyu_is_owner()) {
            return false;
        }
    }

    $display = mb_substr(
        trim((string) ($input['displayName'] ?? ($input['display_name'] ?? $user['displayName']))),
        0,
        100,
    );
    $email = trim((string) ($input['email'] ?? $user['email']));
    if ($display === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }
    $role =
        $admin && in_array($input['role'] ?? '', ['member', 'admin', 'owner'], true)
            ? $input['role']
            : $user['role'];
    $active = $admin ? (isset($input['active']) && $input['active'] === '1' ? 1 : 0) : (int) $user['active'];
    $db = namyu_db();
    try {
        if (!$admin) return $db->prepare('UPDATE users SET email=?,display_name=? WHERE id=?')->execute([$email, $display, $id]);
        $db->beginTransaction();
        $owners = $db->query("SELECT id FROM users WHERE role='owner' AND active=1 FOR UPDATE")->fetchAll();
        $current = $db->prepare('SELECT role,active FROM users WHERE id=? FOR UPDATE');
        $current->execute([$id]);
        $fresh = $current->fetch();
        if (!$fresh || ($fresh['role'] === 'owner' && (int) $fresh['active'] === 1 && ($role !== 'owner' || $active !== 1) && count($owners) <= 1)) {
            $db->rollBack();
            return false;
        }
        $db->prepare('UPDATE users SET email=?,display_name=?,role=?,active=? WHERE id=?')->execute([$email, $display, $role, $active, $id]);
        $db->commit();
        return true;
    } catch (PDOException) {
        if ($db->inTransaction()) $db->rollBack();
        return false;
    }
}
function namyu_change_password(int $id, string $current, string $next, bool $admin = false): bool
{
    $user = namyu_user($id);
    if ($user === null || mb_strlen($next) < 8 || strlen($next) > 72) {
        return false;
    }
    $targetIsOwner = ($user['role'] ?? '') === 'owner';
    if ($admin && $targetIsOwner && !namyu_is_owner()) {
        return false;
    }
    if (!$admin && !password_verify($current, (string) $user['passwordHash'])) {
        return false;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $hash = password_hash($next, PASSWORD_DEFAULT);
        $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$hash, $id]);
        $db->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$id]);
        $db->prepare('DELETE FROM password_resets WHERE user_id=?')->execute([$id]);
        $db->commit();
        if ((int) ($_SESSION['user_id'] ?? 0) === $id) $_SESSION['auth_fingerprint'] = hash('sha256', $hash);
        return true;
    } catch (Throwable) {
        if ($db->inTransaction()) $db->rollBack();
        return false;
    }
}
function namyu_withdraw_user(int $id, string $password): bool
{
    $db = namyu_db();
    try {
        $db->beginTransaction();
        // Use the same lock order as administrative role changes. Two owners
        // must not both pass the last-owner check before either is deleted.
        $owners = $db->query("SELECT id FROM users WHERE role='owner' AND active=1 FOR UPDATE")->fetchAll();
        $lookup = $db->prepare('SELECT password_hash,role,active FROM users WHERE id=? FOR UPDATE');
        $lookup->execute([$id]);
        $user = $lookup->fetch();
        if (!$user || !password_verify($password, (string) $user['password_hash'])
            || ($user['role'] === 'owner' && (int) $user['active'] === 1 && count($owners) < 2)) {
            $db->rollBack();
            return false;
        }
        $stmt = $db->prepare('DELETE FROM users WHERE id=?');
        $stmt->execute([$id]);
        $deleted = $stmt->rowCount() > 0;
        $db->commit();
        return $deleted;
    } catch (Throwable) {
        if ($db->inTransaction()) $db->rollBack();
        return false;
    }
}
function namyu_current_user(): ?array
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId < 1) {
        return null;
    }
    $user = namyu_user($userId);
    if ($user === null || (int) ($user['active'] ?? 1) !== 1) return null;
    $fingerprint = hash('sha256', (string) $user['passwordHash']);
    if (isset($_SESSION['auth_fingerprint']) && !hash_equals((string) $_SESSION['auth_fingerprint'], $fingerprint)) {
        unset($_SESSION['user_id'], $_SESSION['auth_fingerprint'], $_SESSION['board_unlocked']);
        return null;
    }
    $_SESSION['auth_fingerprint'] = $fingerprint;
    return $user;
}
function namyu_authenticate_user(string $identifier, string $password): ?array
{
    $identifier = trim($identifier);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $db = namyu_db();

    if ($ip !== '') {
        $stmtIp = $db->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_address=? AND success=0 AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
        );
        $stmtIp->execute([$ip]);
        if ((int) $stmtIp->fetchColumn() >= 30) {
            return null;
        }
    }

    $stmtId = $db->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE identifier=? AND success=0 AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
    );
    $stmtId->execute([$identifier]);
    if ((int) $stmtId->fetchColumn() >= 10) {
        return null;
    }

    $lookup = $db->prepare('SELECT id, password_hash AS passwordHash FROM users WHERE (username=? OR BINARY email=?) AND active=1 LIMIT 1');
    $lookup->execute([mb_strtolower($identifier), $identifier]);
    $found = $lookup->fetch();
    if ($found) {
        $userId = (int) $found['id'];
        $user = namyu_user($userId);
        if ($user && password_verify($password, (string) ($user['passwordHash'] ?? ''))) {
            $stmt = $db->prepare(
                'INSERT INTO login_attempts (identifier,ip_address,success) VALUES (?,?,1)',
            );
            $stmt->execute([$identifier, $ip]);
            if (random_int(1, 20) === 1) {
                namyu_trim_excess_records('login_attempts', 1000);
            }
            return $user;
        }
    }
    $stmt = $db->prepare('INSERT INTO login_attempts (identifier,ip_address,success) VALUES (?,?,0)');
    $stmt->execute([$identifier, $ip]);
    if (random_int(1, 20) === 1) {
        namyu_trim_excess_records('login_attempts', 1000);
    }
    return null;
}
function namyu_remember_cookie_options(int $expires): array
{
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => namyu_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}
function namyu_forget_remembered_login(): void
{
    $value = (string) ($_COOKIE['namyu_remember'] ?? '');
    $selector = strtok($value, '.');
    if (is_string($selector) && preg_match('/^[a-f0-9]{24}$/', $selector) === 1) {
        try {
            $stmt = namyu_db()->prepare('DELETE FROM remember_tokens WHERE selector=?');
            $stmt->execute([$selector]);
        } catch (Throwable) {
        }
    }
    setcookie('namyu_remember', '', namyu_remember_cookie_options(time() - 3600));
    unset($_COOKIE['namyu_remember']);
}
function namyu_remember_login(int $userId): void
{
    namyu_forget_remembered_login();
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + 60 * 60 * 24 * 30;
    $stmt = namyu_db()->prepare(
        'INSERT INTO remember_tokens (selector,user_id,token_hash,expires_at) VALUES (?,?,?,FROM_UNIXTIME(?))',
    );
    $stmt->execute([$selector, $userId, hash('sha256', $validator), $expires]);
    setcookie('namyu_remember', $selector . '.' . $validator, namyu_remember_cookie_options($expires));
    $_COOKIE['namyu_remember'] = $selector . '.' . $validator;
}
function namyu_restore_remembered_login(): void
{
    if (isset($_SESSION['user_id'])) {
        return;
    }
    $value = (string) ($_COOKIE['namyu_remember'] ?? '');
    $parts = explode('.', $value, 2);
    if (
        count($parts) !== 2 ||
        preg_match('/^[a-f0-9]{24}$/', $parts[0]) !== 1 ||
        preg_match('/^[a-f0-9]{64}$/', $parts[1]) !== 1
    ) {
        if ($value !== '') {
            namyu_forget_remembered_login();
        }
        return;
    }
    try {
        $stmt = namyu_db()->prepare(
            'SELECT u.id, u.password_hash AS passwordHash, t.token_hash AS tokenHash FROM remember_tokens t JOIN users u ON u.id=t.user_id WHERE t.selector=? AND t.expires_at>NOW() AND u.active=1 LIMIT 1',
        );
        $stmt->execute([$parts[0]]);
        $row = $stmt->fetch();
        if (!$row || !hash_equals((string) $row['tokenHash'], hash('sha256', $parts[1]))) {
            namyu_forget_remembered_login();
            return;
        }
        $userId = (int) $row['id'];
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['auth_fingerprint'] = hash('sha256', (string) $row['passwordHash']);
        namyu_remember_login($userId);
    } catch (Throwable) {
        namyu_forget_remembered_login();
    }
}
function namyu_login_user(array $user, bool $remember = false): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['auth_fingerprint'] = hash('sha256', (string) $user['passwordHash']);
    if ($remember) {
        namyu_remember_login((int) $user['id']);
    } else {
        namyu_forget_remembered_login();
    }
}
function namyu_logout_user(): void
{
    namyu_forget_remembered_login();
    $_SESSION = [];
    session_regenerate_id(true);
}
function namyu_is_owner(): bool
{
    $user = namyu_current_user();
    return $user !== null && ($user['role'] ?? '') === 'owner';
}
function namyu_is_admin(): bool
{
    $user = namyu_current_user();
    return $user !== null && in_array((string) ($user['role'] ?? 'member'), ['admin', 'owner'], true);
}
function namyu_current_character(): ?array
{
    $user = namyu_current_user();
    if ($user === null) {
        return null;
    }
    $primary = namyu_primary_character((int) $user['id']);
    if ($primary === null) {
        return null;
    }
    $stmt = namyu_db()->prepare(
        "SELECT id,name,summary,image_path,growth_stage FROM characters WHERE id=?",
    );
    $stmt->execute([$primary]);
    $character = $stmt->fetch();
    if (!$character) {
        return null;
    }
    return [
        'id' => (int) $character['id'],
        'name' => $character['name'],
        'subtitle' => $character['summary'],
        'stageSlug' => namyu_growth_enabled() ? $character['growth_stage'] : '',
        'image' => $character['image_path'] ?? '',
    ];
}
function namyu_redirect(string $path): never
{
    $path = namyu_local_path($path);
    header('Location: ' . $path, true, 303);
    exit();
}
function namyu_security_headers(string $nonce, bool $bgm = false): void
{
    $frames = $bgm ? "'self' https://www.youtube-nocookie.com" : "'self'";
    header(
        "Content-Security-Policy: default-src 'self'; frame-src {$frames}; style-src 'self' 'nonce-{$nonce}'; img-src 'self' data: blob:; font-src 'self'; script-src 'self'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'; object-src 'none'",
    );
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (namyu_is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function namyu_system_pages(): array
{
    return [
        'intro' => ['label' => '인트로', 'path' => '/', 'kind' => 'basic'],
        'home' => ['label' => '홈', 'path' => '/home', 'kind' => 'basic'],
        'guide' => ['label' => '이용 안내', 'path' => '/guide', 'kind' => 'basic'],
        'common-header' => ['label' => '공통 표시 요소', 'path' => '#common-elements', 'kind' => 'global'],
        'common-footer' => ['label' => '공통 푸터', 'path' => '#common-footer', 'kind' => 'global'],
        'board-list' => ['label' => '게시판 목록 템플릿', 'path' => '/board/{boardSlug}'],
        'board-detail' => ['label' => '게시글 상세 템플릿', 'path' => '/board/{boardSlug}/{postId}'],
        'board-write' => ['label' => '글쓰기 템플릿', 'path' => '/board/{boardSlug}/write'],
        'member-profile' => ['label' => '회원 프로필 템플릿', 'path' => '/member/{memberId}'],
        'mypage' => ['label' => '마이페이지 템플릿', 'path' => '/mypage'],
        'character-list' => ['label' => '캐릭터 목록 템플릿', 'path' => '/characters'],
        'character-detail' => ['label' => '캐릭터 상세 템플릿', 'path' => '/characters/{characterId}'],
        'character-form' => ['label' => '캐릭터 신청서 템플릿', 'path' => '/characters/apply'],
        'world-list' => ['label' => '세계관 목록 템플릿', 'path' => '/world'],
        'world-detail' => ['label' => '세계관 문서 템플릿', 'path' => '/world/{documentSlug}'],
        'explore-list' => ['label' => '지역 목록 템플릿', 'path' => '/explore'],
        'explore-map' => ['label' => '지도 탐색 템플릿', 'path' => '/explore/{regionSlug}'],
        'fishing-list' => ['label' => '낚시터 목록 템플릿', 'path' => '/fishing'],
        'fishing-play' => ['label' => '낚시 화면 템플릿', 'path' => '/fishing/{spotSlug}'],
        'fish-collection' => ['label' => '낚시 도감 템플릿', 'path' => '/fishing/collection'],
        'inventory' => ['label' => '인벤토리 템플릿', 'path' => '/inventory'],
        'shop' => ['label' => '상점 템플릿', 'path' => '/shop'],
        'chat-list' => ['label' => '채팅방 목록 템플릿', 'path' => '/chat'],
        'chat-room' => ['label' => '채팅방 템플릿', 'path' => '/chat/{roomId}'],
        'login' => ['label' => '로그인 템플릿', 'path' => '/login'],
        'register' => ['label' => '회원가입 템플릿', 'path' => '/register'],
        'not-found' => ['label' => '404 템플릿', 'path' => '/404'],
        'forbidden' => ['label' => '접근 거부 템플릿', 'path' => '/403'],
    ];
}

function namyu_editable_pages(): array
{
    $pages = namyu_system_pages();
    if (!namyu_db_configured()) {
        return $pages;
    }
    try {
        $rows = namyu_db()
            ->query('SELECT page_key,slug,label FROM custom_pages ORDER BY created_at ASC,page_key ASC')
            ->fetchAll();
        foreach ($rows as $row) {
            $pages[(string) $row['page_key']] = [
                'label' => (string) $row['label'],
                'path' => '/p/' . (string) $row['slug'],
                'kind' => 'custom',
            ];
        }
        foreach (namyu_saved_templates() as $row) {
            $pages[$row['pageKey']] = [
                'label' => $row['label'],
                'path' => namyu_system_pages()[$row['sourceKey']]['path'] ?? '/home',
                'kind' => 'template',
            ];
        }
        $menuRows = namyu_db()
            ->query('SELECT page_key,label FROM menu_templates ORDER BY updated_at DESC')
            ->fetchAll();
        foreach ($menuRows as $row) {
            $pages[(string) $row['page_key']] = [
                'label' => (string) $row['label'],
                'path' => '#menu-template',
                'kind' => 'menu-template',
            ];
        }
    } catch (Throwable) {
        return $pages;
    }
    return $pages;
}

function namyu_custom_pages(): array
{
    $rows = namyu_db()
        ->query(
            'SELECT page_key AS pageKey,slug,label,created_at AS createdAt FROM custom_pages ORDER BY created_at DESC',
        )
        ->fetchAll();
    return is_array($rows) ? $rows : [];
}

function namyu_create_custom_page(string $label, string $slug): ?string
{
    $label = mb_substr(trim($label), 0, 100);
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        $slug = 'page-' . bin2hex(random_bytes(8));
    }
    if ($label === '' || preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) !== 1) {
        return null;
    }
    $key = 'custom-' . $slug;
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO custom_pages (page_key,slug,label) VALUES (?,?,?)');
        $stmt->execute([$key, $slug, $label]);
        $document = namyu_default_page_document_for($key, $label);
        $stmt = $db->prepare('INSERT INTO pages (page_key,document_json) VALUES (?,?)');
        $stmt->execute([$key, json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $db->commit();
        return $key;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}

function namyu_delete_custom_page(string $key): bool
{
    if (!str_starts_with($key, 'custom-')) {
        return false;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('DELETE FROM page_revisions WHERE page_key=?');
        $stmt->execute([$key]);
        $db->prepare('DELETE FROM page_drafts WHERE page_key=?')->execute([$key]);
        $stmt = $db->prepare('DELETE FROM pages WHERE page_key=?');
        $stmt->execute([$key]);
        $stmt = $db->prepare('DELETE FROM custom_pages WHERE page_key=?');
        $stmt->execute([$key]);
        $db->commit();
        return $stmt->rowCount() > 0;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}
function namyu_rename_custom_page(string $key, string $label, string $slug): bool
{
    $label = mb_substr(trim($label), 0, 100);
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        $lookup = namyu_db()->prepare('SELECT slug FROM custom_pages WHERE page_key=?');
        $lookup->execute([$key]);
        $slug = (string) ($lookup->fetchColumn() ?: '');
    }
    if (
        !str_starts_with($key, 'custom-') ||
        $label === '' ||
        preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) !== 1
    ) {
        return false;
    }
    try {
        $stmt = namyu_db()->prepare('UPDATE custom_pages SET label=?,slug=? WHERE page_key=?');
        return $stmt->execute([$label, $slug, $key]);
    } catch (Throwable) {
        return false;
    }
}
function namyu_duplicate_custom_page(string $sourceKey, string $label, string $slug): ?string
{
    $label = mb_substr(trim($label), 0, 100);
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        $slug = 'page-' . bin2hex(random_bytes(8));
    }
    if (
        !str_starts_with($sourceKey, 'custom-') ||
        $label === '' ||
        preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) !== 1
    ) {
        return null;
    }
    $key = 'custom-' . $slug;
    $source = namyu_page_document($sourceKey);
    $source['pageKey'] = $key;
    $json = json_encode($source, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return null;
    }
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO custom_pages (page_key,slug,label) VALUES (?,?,?)');
        $stmt->execute([$key, $slug, $label]);
        $stmt = $db->prepare('INSERT INTO pages (page_key,document_json) VALUES (?,?)');
        $stmt->execute([$key, $json]);
        $db->commit();
        namyu_audit('page.duplicate', 'page', $key, $sourceKey);
        return $key;
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_menu_templates(): array
{
    $rows = namyu_db()
        ->query(
            'SELECT menu_id AS menuId,page_key AS pageKey,label,source_template_key AS sourceTemplateKey,status,applied_at AS appliedAt,updated_at AS updatedAt FROM menu_templates ORDER BY updated_at DESC',
        )
        ->fetchAll();
    $result = [];
    foreach ($rows as $row) {
        $result[(string) $row['menuId']] = $row;
    }
    return $result;
}
function namyu_menu_revision(array $menu): string
{
    return hash('sha256', (string) json_encode($menu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
function namyu_save_menu_configuration(
    array $menu,
    array $applications,
    array $statusChanges,
    string $expectedRevision,
): array {
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $db->query('SELECT value_json FROM settings WHERE `key`="site" FOR UPDATE')->fetchColumn();
        $fresh = namyu_site_config();
        if (!hash_equals(namyu_menu_revision($fresh['header']['menu'] ?? []), $expectedRevision)) {
            $db->rollBack();
            return [
                'ok' => false,
                'message' =>
                    '다른 화면에서 메뉴가 변경되었습니다. 현재 입력을 보관한 뒤 새로고침해 다시 저장해 주세요.',
            ];
        }
        $parents = [];
        foreach ($menu as $row) {
            if (isset($parents[$row['id']])) {
                throw new RuntimeException('Duplicate menu');
            }
            $parents[$row['id']] = (string) ($row['parentId'] ?? '');
        }
        foreach ($parents as $id => $parent) {
            $seen = [$id => true];
            $depth = 0;
            while ($parent !== '') {
                if (!isset($parents[$parent]) || isset($seen[$parent]) || ++$depth > 6) {
                    $db->rollBack();
                    return [
                        'ok' => false,
                        'message' =>
                            '메뉴 계층을 확인해 주세요. 부모 메뉴가 필요하며 최대 6단계까지 들여쓸 수 있습니다.',
                    ];
                }
                $seen[$parent] = true;
                $parent = $parents[$parent];
            }
        }
        foreach ($applications as [$id, $label, $template, $status]) {
            $created = namyu_apply_menu_template($id, $label, $template, $status);
            if ($created === null) {
                throw new RuntimeException('Template save failed');
            }
            foreach ($menu as &$row) {
                if ($row['id'] === $id) {
                    $row['templatePageKey'] = $created['pageKey'];
                    $row['templateKey'] = $template;
                    break;
                }
            }
            unset($row);
        }
        foreach ($statusChanges as [$id, $status]) {
            if (!namyu_set_menu_template_status($id, $status)) {
                throw new RuntimeException('Template status save failed');
            }
        }
        $fresh['header']['menu'] = $menu;
        if (!namyu_save_site_config($fresh)) {
            throw new RuntimeException('Site save failed');
        }
        namyu_prune_menu_templates(array_column($menu, 'id'));
        $db->commit();
        return ['ok' => true];
    } catch (Throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'message' => '메뉴를 저장하지 못했습니다. 변경사항은 반영되지 않았습니다.'];
    }
}
function namyu_apply_menu_template(
    string $menuId,
    string $menuLabel,
    string $sourceKey,
    string $status = 'applied',
): ?array {
    $menuId = preg_replace('/[^a-zA-Z0-9_-]/', '', $menuId);
    $status = in_array($status, ['draft', 'applied'], true) ? $status : 'draft';
    if ($menuId === '' || !isset(namyu_editable_pages()[$sourceKey])) {
        return null;
    }
    $pageKey = 'menu-template-' . substr($menuId, 0, 55);
    $label = mb_substr($menuLabel . ' 전용 템플릿', 0, 100);
    $source = namyu_page_document($sourceKey);
    $source['pageKey'] = $pageKey;
    $db = namyu_db();
    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) {
        $db->beginTransaction();
    }
    try {
        $stmt = $db->prepare(
            'INSERT INTO menu_templates (menu_id,page_key,label,source_template_key,status,applied_at) VALUES (?,?,?,?,?,IF(?="applied",NOW(),NULL)) ON DUPLICATE KEY UPDATE label=VALUES(label),source_template_key=VALUES(source_template_key),status=VALUES(status),applied_at=IF(VALUES(status)="applied",NOW(),NULL)',
        );
        $stmt->execute([$menuId, $pageKey, $label, $sourceKey, $status, $status]);
        $json = json_encode($source, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $db->prepare(
            'INSERT INTO pages (page_key,document_json) VALUES (?,?) ON DUPLICATE KEY UPDATE document_json=VALUES(document_json)',
        );
        $stmt->execute([$pageKey, $json]);
        if ($ownsTransaction) {
            $db->commit();
        }
        return [
            'menuId' => $menuId,
            'pageKey' => $pageKey,
            'label' => $label,
            'sourceTemplateKey' => $sourceKey,
            'status' => $status,
        ];
    } catch (Throwable) {
        if ($ownsTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        return null;
    }
}
function namyu_set_menu_template_status(string $menuId, string $status): bool
{
    $menuId = preg_replace('/[^a-zA-Z0-9_-]/', '', $menuId);
    $status = in_array($status, ['draft', 'applied'], true) ? $status : '';
    if ($menuId === '' || $status === '') {
        return false;
    }
    try {
        $stmt = namyu_db()->prepare(
            'UPDATE menu_templates SET status=?,applied_at=IF(?="applied",NOW(),NULL) WHERE menu_id=?',
        );
        return $stmt->execute([$status, $status, $menuId]);
    } catch (Throwable) {
        return false;
    }
}
function namyu_prune_menu_templates(array $menuIds): int
{
    $menuIds = array_values(
        array_filter(
            array_map(static fn($id): string => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $id), $menuIds),
            static fn(string $id): bool => $id !== '',
        ),
    );
    $db = namyu_db();
    $orphans = [];
    if ($menuIds === []) {
        $rows = $db->query('SELECT menu_id AS menuId,page_key AS pageKey FROM menu_templates')->fetchAll();
    } else {
        $placeholders = implode(',', array_fill(0, count($menuIds), '?'));
        $stmt = $db->prepare(
            "SELECT menu_id AS menuId,page_key AS pageKey FROM menu_templates WHERE menu_id NOT IN ({$placeholders})",
        );
        $stmt->execute($menuIds);
        $rows = $stmt->fetchAll();
    }
    foreach ($rows ?: [] as $row) {
        $orphans[] = $row;
    }
    if ($orphans === []) {
        return 0;
    }
    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) {
        $db->beginTransaction();
    }
    try {
        $deleteTemplate = $db->prepare('DELETE FROM menu_templates WHERE menu_id=?');
        $deleteRevision = $db->prepare('DELETE FROM page_revisions WHERE page_key=?');
        $deleteDraft = $db->prepare('DELETE FROM page_drafts WHERE page_key=?');
        $deletePage = $db->prepare('DELETE FROM pages WHERE page_key=?');
        foreach ($orphans as $row) {
            $deleteTemplate->execute([(string) $row['menuId']]);
            $deleteRevision->execute([(string) $row['pageKey']]);
            $deleteDraft->execute([(string) $row['pageKey']]);
            $deletePage->execute([(string) $row['pageKey']]);
        }
        if ($ownsTransaction) {
            $db->commit();
        }
        return count($orphans);
    } catch (Throwable $error) {
        if ($ownsTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        if (!$ownsTransaction) {
            throw $error;
        }
        return 0;
    }
}
function namyu_menu_template_for_path(string $path, array $site): ?string
{
    $templates = namyu_menu_templates();
    foreach ($site['header']['menu'] ?? [] as $item) {
        if (($item['href'] ?? '') === $path && ($item['templatePageKey'] ?? '') !== '') {
            $stored = $templates[(string) ($item['id'] ?? '')] ?? null;
            if (is_array($stored) && ($stored['status'] ?? '') === 'applied') {
                return (string) $item['templatePageKey'];
            }
        }
    }
    return null;
}

function namyu_page_key(string $key): string
{
    return array_key_exists($key, namyu_editable_pages()) ? $key : 'home';
}

function namyu_default_page_document(string $key = 'home'): array
{
    $key = namyu_page_key($key);
    $label = namyu_editable_pages()[$key]['label'];
    return namyu_default_page_document_for($key, $label);
}

function namyu_default_page_document_for(string $key, string $label): array
{
    if ($key === 'common-footer') {
        return [
            'pageKey' => $key,
            'mode' => 'free',
            'canvas' => ['width' => 1920, 'height' => 480, 'background' => 'transparent'],
            'blocks' => [],
        ];
    }
    if (in_array($key, ['intro', 'home', 'guide'], true)) {
        $seedPath = namyu_data_path('page-' . $key . '.json');
        $seed = is_readable($seedPath) ? json_decode((string) file_get_contents($seedPath), true) : null;
        if (is_array($seed) && !empty($seed['blocks'])) {
            return $seed;
        }
    }
    if ($key === 'common-header') {
        return [
            'version' => 1,
            'pageKey' => $key,
            'mode' => 'free',
            'canvas' => [
                'width' => 1920,
                'height' => 1080,
                'background' => 'transparent',
                'overflow' => 'visible',
                'effect' => 'none',
                'effectSpeed' => 5,
                'effectOpacity' => 55,
                'hideCommon' => false,
            ],
            'mobile' => ['enabled' => false, 'width' => 390, 'height' => 1080, 'blocks' => []],
            'blocks' => [
                [
                    'id' => 'header-brand',
                    'type' => 'text',
                    'content' => 'NAMYU',
                    'x' => 56,
                    'y' => 48,
                    'width' => 320,
                    'height' => 84,
                    'zIndex' => 4,
                    'style' => [
                        'fontSize' => 30,
                        'color' => '#403747',
                        'background' => 'transparent',
                        'borderRadius' => 0,
                    ],
                ],
                [
                    'id' => 'header-menu',
                    'type' => 'navigation',
                    'content' => '공통 메뉴',
                    'x' => 610,
                    'y' => 48,
                    'width' => 800,
                    'height' => 84,
                    'zIndex' => 4,
                    'style' => [
                        'fontSize' => 18,
                        'color' => '#403747',
                        'background' => 'transparent',
                        'borderRadius' => 0,
                    ],
                ],
                [
                    'id' => 'header-account',
                    'type' => 'button',
                    'content' => '관리',
                    'link' => '/admin',
                    'x' => 1680,
                    'y' => 58,
                    'width' => 150,
                    'height' => 64,
                    'zIndex' => 4,
                    'style' => [
                        'fontSize' => 16,
                        'color' => '#ffffff',
                        'background' => '#816d8e',
                        'borderRadius' => 18,
                    ],
                ],
            ],
        ];
    }
    $templates = [
        'board-list' => [
            '게시판',
            '게시글을 확인하고 원하는 글을 찾아보세요.',
            '공지사항\n최근 게시글\n인기 게시글\n검색 및 분류',
            '글쓰기',
        ],
        'board-detail' => [
            '게시글',
            '작성자와 작성일을 확인하고 내용을 읽을 수 있습니다.',
            '게시글 제목\n작성자 · 작성일 · 조회수\n\n게시글 내용이 표시됩니다.',
            '목록으로',
        ],
        'board-write' => [
            '글쓰기',
            '제목과 내용을 입력해 게시글을 등록합니다.',
            '제목\n\n내용을 입력해 주세요.\n\n첨부 이미지',
            '등록하기',
        ],
        'member-profile' => [
            '회원 프로필',
            '회원 정보와 활동 내역을 확인합니다.',
            '프로필 이미지\n회원 이름\n소개 문구\n가입일',
            '작성한 글',
        ],
        'mypage' => [
            '마이페이지',
            '내 정보와 캐릭터, 활동 내역을 관리합니다.',
            '내 프로필\n내 캐릭터\n작성한 글\n받은 알림',
            '정보 수정',
        ],
        'character-list' => [
            '캐릭터 목록',
            '등록된 캐릭터를 검색하고 살펴보세요.',
            '캐릭터 카드\n캐릭터 카드\n캐릭터 카드\n캐릭터 카드',
            '캐릭터 등록',
        ],
        'character-detail' => [
            '캐릭터 상세',
            '캐릭터의 기본 정보와 관계, 이야기를 확인합니다.',
            '캐릭터 이미지\n이름 · 한 줄 소개\n프로필\n관계\n기록',
            '목록으로',
        ],
        'character-form' => [
            '캐릭터 신청',
            '캐릭터 정보를 작성해 등록을 신청합니다.',
            '이름\n이미지\n소개\n상세 설정\n공개 범위',
            '신청하기',
        ],
        'world-list' => [
            '세계관',
            '세계관 문서와 설정을 분류별로 확인합니다.',
            '세계관 안내\n지역\n세력\n종족\n주요 사건',
            '문서 보기',
        ],
        'world-detail' => [
            '세계관 문서',
            '선택한 세계관 문서의 내용을 표시합니다.',
            '문서 제목\n최종 수정일\n\n세계관 문서 내용이 표시됩니다.',
            '목록으로',
        ],
        'explore-list' => [
            '지역 탐색',
            '이동할 지역을 선택하세요.',
            '지역 카드\n지역 카드\n지역 카드\n잠긴 지역',
            '지도 보기',
        ],
        'explore-map' => [
            '지역 지도',
            '지역의 장소와 등장 인물을 탐색합니다.',
            '지도 영역\n현재 위치\n이동 가능한 장소\n발견한 정보',
            '이동하기',
        ],
        'fishing-list' => [
            '낚시터',
            '낚시할 장소와 이용 조건을 확인합니다.',
            '낚시터 카드\n낚시터 카드\n낚시터 카드\n입장 조건',
            '낚시 시작',
        ],
        'fishing-play' => [
            '낚시',
            '찌의 움직임을 확인하고 물고기를 낚아보세요.',
            '낚시 화면\n현재 장비\n남은 미끼\n획득 기록',
            '낚싯대 던지기',
        ],
        'fish-collection' => [
            '낚시 도감',
            '잡은 물고기와 발견하지 못한 물고기를 확인합니다.',
            '도감 카드\n도감 카드\n미발견\n미발견',
            '전체 보기',
        ],
        'inventory' => [
            '인벤토리',
            '보유한 아이템을 종류별로 관리합니다.',
            '장비\n소비 아이템\n재료\n기타\n아이템 상세',
            '사용하기',
        ],
        'shop' => [
            '상점',
            '판매 중인 상품과 보유 재화를 확인합니다.',
            '추천 상품\n장비\n소비 아이템\n재료\n구매 정보',
            '구매하기',
        ],
        'chat-list' => [
            '채팅',
            '참여 중인 채팅방과 새 메시지를 확인합니다.',
            '채팅방 목록\n최근 메시지\n읽지 않은 메시지\n참여 인원',
            '채팅 시작',
        ],
        'chat-room' => [
            '채팅방',
            '참여자와 실시간으로 대화합니다.',
            '참여자\n\n대화 내용이 표시됩니다.\n\n메시지 입력',
            '전송',
        ],
        'login' => [
            '로그인',
            '가입한 계정으로 로그인해 주세요.',
            '아이디 또는 이메일\n비밀번호\n로그인 상태 유지',
            '로그인',
        ],
        'register' => [
            '회원가입',
            '서비스 이용을 위한 계정을 만듭니다.',
            '아이디\n이메일\n비밀번호\n비밀번호 확인\n이용약관 동의',
            '가입하기',
        ],
        'not-found' => [
            '페이지를 찾을 수 없습니다',
            '주소가 잘못되었거나 페이지가 이동되었습니다.',
            '404\n요청한 페이지를 찾을 수 없습니다.',
            '홈으로',
        ],
        'forbidden' => [
            '접근할 수 없습니다',
            '이 페이지를 볼 수 있는 권한이 없습니다.',
            '403\n로그인 상태와 접근 권한을 확인해 주세요.',
            '이전으로',
        ],
    ];
    if (isset($templates[$key])) {
        $copy = array_map(static fn(string $text): string => str_replace('\\n', "\n", $text), $templates[$key]);
        return [
            'version' => 1,
            'pageKey' => $key,
            'mode' => 'free',
            'canvas' => [
                'width' => 1920,
                'height' => 1080,
                'background' => '#f0e9f5',
                'overflow' => 'visible',
                'effect' => 'none',
                'effectSpeed' => 5,
                'effectOpacity' => 55,
                'hideCommon' => false,
            ],
            'mobile' => ['enabled' => false, 'width' => 390, 'height' => 1080, 'blocks' => []],
            'blocks' => [
                [
                    'id' => 'template-label',
                    'type' => 'text',
                    'content' => $label,
                    'x' => 110,
                    'y' => 70,
                    'width' => 720,
                    'height' => 48,
                    'zIndex' => 4,
                    'style' => [
                        'fontSize' => 18,
                        'color' => '#816d8e',
                        'background' => 'transparent',
                        'borderRadius' => 0,
                    ],
                ],
                [
                    'id' => 'template-title',
                    'type' => 'text',
                    'content' => $copy[0],
                    'x' => 110,
                    'y' => 135,
                    'width' => 1120,
                    'height' => 115,
                    'zIndex' => 4,
                    'style' => [
                        'fontSize' => 64,
                        'color' => '#403747',
                        'background' => 'transparent',
                        'borderRadius' => 0,
                    ],
                ],
                [
                    'id' => 'template-description',
                    'type' => 'text',
                    'content' => $copy[1],
                    'x' => 115,
                    'y' => 255,
                    'width' => 1050,
                    'height' => 70,
                    'zIndex' => 4,
                    'style' => [
                        'fontSize' => 22,
                        'color' => '#786d7e',
                        'background' => 'transparent',
                        'borderRadius' => 0,
                    ],
                ],
                [
                    'id' => 'template-content',
                    'type' =>
                        str_starts_with($key, 'board-') ? 'board-region' : (str_contains($key, 'list') ? 'board' : 'card'),
                    'content' => $copy[2],
                    'x' => 110,
                    'y' => 365,
                    'width' => 1180,
                    'height' => 560,
                    'zIndex' => 3,
                    'style' => [
                        'fontSize' => 22,
                        'color' => '#403747',
                        'background' => '#fffdfd',
                        'borderRadius' => 24,
                    ],
                ],
                [
                    'id' => 'template-side',
                    'type' => 'card',
                    'content' => "안내\n필요한 정보와 보조 기능을 이 영역에 배치할 수 있습니다.",
                    'x' => 1340,
                    'y' => 365,
                    'width' => 450,
                    'height' => 360,
                    'zIndex' => 3,
                    'style' => [
                        'fontSize' => 19,
                        'color' => '#403747',
                        'background' => '#fffdfd',
                        'borderRadius' => 24,
                    ],
                ],
                [
                    'id' => 'template-action',
                    'type' => 'button',
                    'content' => $copy[3],
                    'x' => 1340,
                    'y' => 765,
                    'width' => 450,
                    'height' => 82,
                    'zIndex' => 4,
                    'style' => [
                        'fontSize' => 20,
                        'color' => '#ffffff',
                        'background' => '#816d8e',
                        'borderRadius' => 18,
                    ],
                ],
            ],
        ];
    }
    return [
        'version' => 1,
        'pageKey' => $key,
        'mode' => 'free',
        'canvas' => [
            'width' => 1920,
            'height' => 1080,
            'background' => '#f0e9f5',
            'overflow' => 'visible',
            'effect' => 'none',
            'effectSpeed' => 5,
            'effectOpacity' => 55,
            'hideCommon' => false,
        ],
        'mobile' => ['enabled' => false, 'width' => 390, 'height' => 1080, 'blocks' => []],
        'blocks' => [
            [
                'id' => 'page-label',
                'type' => 'text',
                'content' => $label,
                'x' => 90,
                'y' => 55,
                'width' => 500,
                'height' => 60,
                'zIndex' => 4,
                'style' => [
                    'fontSize' => 18,
                    'color' => '#816d8e',
                    'background' => 'transparent',
                    'borderRadius' => 0,
                ],
            ],
            [
                'id' => 'welcome-title',
                'type' => 'text',
                'content' => '우리의 작은 세계에 어서 오세요.',
                'x' => 90,
                'y' => 100,
                'width' => 520,
                'height' => 140,
                'zIndex' => 2,
                'style' => [
                    'fontSize' => 54,
                    'color' => '#403747',
                    'background' => 'transparent',
                    'borderRadius' => 0,
                ],
            ],
            [
                'id' => 'welcome-card',
                'type' => 'card',
                'content' => '캐릭터와 이야기를 만들고 함께 탐색해 보세요.',
                'x' => 420,
                'y' => 260,
                'width' => 390,
                'height' => 190,
                'zIndex' => 3,
                'style' => [
                    'fontSize' => 18,
                    'color' => '#403747',
                    'background' => 'transparent',
                    'borderRadius' => 28,
                ],
            ],
        ],
    ];
}

function namyu_page_document(string $key = 'home'): array
{
    $key = namyu_page_key($key);
    $stmt = namyu_db()->prepare('SELECT document_json FROM pages WHERE page_key=?');
    $stmt->execute([$key]);
    $decoded = json_decode((string) ($stmt->fetchColumn() ?: ''), true);
    $document = is_array($decoded) ? $decoded : namyu_default_page_document($key);
    if (!isset($document['blocks']) || !is_array($document['blocks'])) {
        $sourceKey = $key;
        foreach (namyu_menu_templates() as $row) {
            if ($row['pageKey'] === $key) {
                $sourceKey = $row['sourceTemplateKey'];
                break;
            }
        }
        $fallback = namyu_default_page_document_for($sourceKey, namyu_editable_pages()[$key]['label']);
        $document = array_replace($fallback, $document);
        $document['blocks'] = $fallback['blocks'];
        $document['pageKey'] = $key;
    }
    $document['canvas'] = is_array($document['canvas'] ?? null) ? $document['canvas'] : [];
    $document['canvas']['width'] = max(720, min(2560, (int) ($document['canvas']['width'] ?? 1920)));
    $document['canvas']['height'] = max(480, (int) ($document['canvas']['height'] ?? 1080));
    return $document;
}

function namyu_validate_page_document(mixed $input, string $key = 'home'): ?array
{
    if (!is_array($input) || !isset($input['blocks']) || !is_array($input['blocks'])) {
        return null;
    }
    if(!namyu_valid_editor_numbers($input))return null;
    $coordinateWidth = max(720, min(2560, (int) ($input['canvas']['width'] ?? 1920)));
    $coordinateHeight = max(480, (int) ($input['canvas']['height'] ?? 1080));
    $allowedTypes = [
        'text',
        'card',
        'button',
        'image',
        'board',
        'shape',
        'profile',
        'calendar',
        'icon',
        'navigation',
        'code',
        'board-region',
    ];
    $blocks = [];
    $blockIds = [];
    foreach (array_slice($input['blocks'], 0, 150) as $block) {
        if (!is_array($block) || !in_array($block['type'] ?? '', $allowedTypes, true)) {
            continue;
        }
        $style = is_array($block['style'] ?? null) ? $block['style'] : [];
        if (($block['type'] ?? '') === 'code') {
            foreach (['html', 'css', 'js'] as $field) {
                if (strlen((string) ($block['code'][$field] ?? '')) > 16384) return null;
            }
        }
        $effect = is_array($block['effect'] ?? null) ? $block['effect'] : [];
        $effectName = in_array(
            $effect['name'] ?? '',
            ['fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'float', 'pulse'],
            true,
        )
            ? $effect['name']
            : 'none';
        $hover = is_array($block['hover'] ?? null) ? $block['hover'] : [];
        $hoverName = in_array($hover['name'] ?? '', ['lift', 'scale', 'rotate', 'glow', 'color'], true)
            ? $hover['name']
            : 'none';
        $source = '';
        if (
            ($block['type'] ?? '') === 'image' &&
            preg_match(
                '#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#',
                (string) ($block['source'] ?? ''),
            ) === 1
        ) {
            $source = (string) $block['source'];
        }
        $defaultFont = ($block['type'] ?? '') === 'text' ? 'display' : 'body';
        $fontFamily = in_array(
            $style['fontFamily'] ?? '',
            [
                'body',
                'ui',
                'display',
                'nexon',
                'score',
                'kopub',
                'noto-sans',
                'noto-serif',
                'gowun-dodum',
                'gowun-batang',
                'jua',
                'black-han',
            ],
            true,
        )
            ? $style['fontFamily']
            : $defaultFont;
        $blockId =
            preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($block['id'] ?? '')) ?: bin2hex(random_bytes(6));
        if (isset($blockIds[$blockId])) {
            return null;
        }
        $blockIds[$blockId] = true;
        $blocks[] = [
            'id' => $blockId,
            'type' => $block['type'],
            'content' => mb_substr((string) ($block['content'] ?? ''), 0, 500),
            'code' => ($block['type'] ?? '') === 'code' ? [
                'html' => mb_strcut((string) ($block['code']['html'] ?? ''), 0, 16384, 'UTF-8'),
                'css' => mb_strcut((string) ($block['code']['css'] ?? ''), 0, 16384, 'UTF-8'),
                'js' => mb_strcut((string) ($block['code']['js'] ?? ''), 0, 16384, 'UTF-8'),
            ] : [],
            'link' => in_array($block['type'] ?? '', ['image', 'code'], true) ? '' : namyu_safe_link($block['link'] ?? ''),
            'source' => $source,
            'locked' => ($block['locked'] ?? false) === true,
            'visibility' => in_array(
                $block['visibility'] ?? '',
                ['all', 'guest', 'member', 'admin', 'owner', 'hidden'],
                true,
            )
                ? $block['visibility']
                : 'all',
            'groupId' => preg_replace(
                '/[^a-zA-Z0-9_-]/',
                '',
                mb_substr((string) ($block['groupId'] ?? ''), 0, 80),
            ),
            'token' => preg_replace(
                '/[^a-zA-Z0-9_-]/',
                '',
                mb_substr((string) ($block['token'] ?? ''), 0, 40),
            ),
            'effect' => [
                'name' => $effectName,
                'duration' => max(100, min(30000, (int) ($effect['duration'] ?? 700))),
                'delay' => max(0, min(30000, (int) ($effect['delay'] ?? 0))),
                'distance' => max(0, min(500, (int) ($effect['distance'] ?? 30))),
                'iteration' => ($effect['iteration'] ?? '') === 'infinite' ? 'infinite' : 'once',
            ],
            'hover' => [
                'name' => $hoverName,
                'duration' => max(50, min(5000, (int) ($hover['duration'] ?? 220))),
                'distance' => max(0, min(100, (int) ($hover['distance'] ?? 8))),
                'color' => namyu_color($hover['color'] ?? '', '#ffffff'),
                'background' => namyu_color($hover['background'] ?? '', '#816d8e'),
            ],
            'x' => max(-2000, min(4000, (int) ($block['x'] ?? 0))),
            'y' => max(0, min($coordinateHeight, (int) ($block['y'] ?? 0))),
            'width' => max(($block['type'] ?? '') === 'image' ? 1 : 40, (int) ($block['width'] ?? 200)),
            'height' => max(20, (int) ($block['height'] ?? 100)),
            'zIndex' => max(-100, min(1000, (int) ($block['zIndex'] ?? 1))),
            'style' => [
                'textAlign' => in_array(
                    $style['textAlign'] ?? '',
                    ['left', 'center', 'right', 'justify'],
                    true,
                )
                    ? $style['textAlign']
                    : 'left',
                'fontSize' => max(10, min(160, (int) ($style['fontSize'] ?? 18))),
                'lineHeight' => max(
                    1,
                    min(
                        10000,
                        (float) ($style['lineHeight'] ??
                            max(10, min(160, (int) ($style['fontSize'] ?? 18))) * 1.5),
                    ),
                ),
                'letterSpacing' => max(-20, min(100, (float) ($style['letterSpacing'] ?? 0))),
                'fontFamily' => $fontFamily,
                'color' => namyu_color($style['color'] ?? '', '#403747'),
                'background' =>
                    ($style['background'] ?? '') === 'transparent'
                        ? 'transparent'
                        : namyu_color($style['background'] ?? '', '#ffffff'),
                'borderRadius' => max(0, min(200, (int) ($style['borderRadius'] ?? 16))),
                'borderWidth' => max(0, min(30, (int) ($style['borderWidth'] ?? 0))),
                'borderColor' => namyu_color($style['borderColor'] ?? '', '#ded3e4'),
            ],
        ];
    }
    foreach ($blocks as &$validatedBlock) {
        foreach ($input['blocks'] as $originalBlock) {
            if (is_array($originalBlock) && ($originalBlock['id'] ?? '') === $validatedBlock['id']) {
                $validatedBlock['binding'] = in_array(
                    $originalBlock['binding'] ?? '',
                    ['member', 'character', 'growth-stage'],
                    true,
                )
                    ? $originalBlock['binding']
                    : '';
                break;
            }
        }
        if ($validatedBlock['type'] === 'image') {
            $dimensions = namyu_image_dimensions($validatedBlock['source']);
            if ($dimensions) {
                $validatedBlock['naturalWidth'] = $dimensions['width'];
                $validatedBlock['naturalHeight'] = $dimensions['height'];
                $validatedBlock['height'] = max(
                    1,
                    (int) round(($validatedBlock['width'] * $dimensions['height']) / $dimensions['width']),
                );
                if($validatedBlock['height']>20000){$validatedBlock['height']=20000;$validatedBlock['width']=max(1,(int)round(20000*$dimensions['width']/$dimensions['height']));}
            }
            $validatedBlock['style']['background'] = 'transparent';
            $validatedBlock['style']['borderRadius'] = 0;
            $validatedBlock['style']['borderWidth'] = 0;
        }
    }
    unset($validatedBlock);
    $tokens = [];
    foreach (
        array_slice(is_array($input['tokens'] ?? null) ? $input['tokens'] : [], 0, 50, true)
        as $tokenId => $token
    ) {
        if (
            !is_string($tokenId) ||
            preg_match('/^[a-zA-Z0-9_-]{1,40}$/', $tokenId) !== 1 ||
            !is_array($token)
        ) {
            continue;
        }
        $tokenDoc = namyu_validate_page_document(
            ['blocks' => [['id' => 'token-style', 'type' => 'text', 'style' => $token['style'] ?? []]]],
            $key,
        );
        $tokens[$tokenId] = [
            'label' => mb_substr(trim((string) ($token['label'] ?? $tokenId)), 0, 40),
            'style' => $tokenDoc['blocks'][0]['style'],
        ];
    }
    $grid = is_array($input['grid'] ?? null) ? $input['grid'] : [];
    $canvas = is_array($input['canvas'] ?? null) ? $input['canvas'] : [];
    $canvasEffect = in_array($canvas['effect'] ?? '', ['rain', 'snow'], true) ? $canvas['effect'] : 'none';
    $mobileInput = is_array($input['mobile'] ?? null) ? $input['mobile'] : [];
    $mobileLayouts = [];
    $tabletInput = is_array($input['tablet'] ?? null) ? $input['tablet'] : [];
    $tabletLayouts = [];
    $validIds = array_column($blocks, 'id');
    foreach (is_array($mobileInput['blocks'] ?? null) ? $mobileInput['blocks'] : [] as $id => $layout) {
        if (!is_string($id) || !in_array($id, $validIds, true) || !is_array($layout)) {
            continue;
        }
        $mobileLayouts[$id] = [
            'x' => max(0, min(390, (int) ($layout['x'] ?? 0))),
            'y' => max(0, min(max(480, (int) ($mobileInput['height'] ?? 1080)), (int) ($layout['y'] ?? 0))),
            'width' => max(20, min(1000, (int) ($layout['width'] ?? 100))),
            'height' => max(20, (int) ($layout['height'] ?? 80)),
            'hidden' => ($layout['hidden'] ?? false) === true,
            'fontSize' => max(10, min(160, (float) ($layout['fontSize'] ?? 14))),
            'lineHeight' => max(1, min(10000, (float) ($layout['lineHeight'] ?? 21))),
            'letterSpacing' => max(-20, min(100, (float) ($layout['letterSpacing'] ?? 0))),
        ];
    }
    foreach (is_array($tabletInput['blocks'] ?? null) ? $tabletInput['blocks'] : [] as $id => $layout) {
        if (!is_string($id) || !in_array($id, $validIds, true) || !is_array($layout)) {
            continue;
        }
        $tabletLayouts[$id] = [
            'x' => max(0, min(1024, (int) ($layout['x'] ?? 0))),
            'y' => max(0, min(max(480, (int) ($tabletInput['height'] ?? 1080)), (int) ($layout['y'] ?? 0))),
            'width' => max(20, min(2000, (int) ($layout['width'] ?? 100))),
            'height' => max(20, (int) ($layout['height'] ?? 80)),
            'hidden' => ($layout['hidden'] ?? false) === true,
            'fontSize' => max(10, min(160, (float) ($layout['fontSize'] ?? 14))),
            'lineHeight' => max(1, min(10000, (float) ($layout['lineHeight'] ?? 21))),
            'letterSpacing' => max(-20, min(100, (float) ($layout['letterSpacing'] ?? 0))),
        ];
    }
    $seoInput = is_array($input['seo'] ?? null) ? $input['seo'] : [];
    return [
        'version' => 1,
        'pageKey' => namyu_page_key($key),
        'mode' => ($input['mode'] ?? '') === 'grid' ? 'grid' : 'free',
        'tokens' => $tokens,
        'grid' => [
            'columns' => max(1, min(12, (int) ($grid['columns'] ?? 3))),
            'tabletColumns' => max(1, min(12, (int) ($grid['tabletColumns'] ?? 2))),
            'mobileColumns' => max(1, min(12, (int) ($grid['mobileColumns'] ?? 1))),
            'gap' => max(0, min(200, (int) ($grid['gap'] ?? 24))),
            'rowHeight' => max(40, min(2000, (int) ($grid['rowHeight'] ?? 240))),
        ],
        'canvas' => [
            'width' => max(720, min(2560, (int) ($canvas['width'] ?? 1920))),
            'height' => max(480, (int) ($canvas['height'] ?? 1080)),
            'background' =>
                ($canvas['background'] ?? '') === 'transparent'
                    ? 'transparent'
                    : namyu_color($canvas['background'] ?? '', '#f0e9f5'),
            'backgroundImage' =>
                preg_match(
                    '#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#',
                    trim((string) ($canvas['backgroundImage'] ?? '')),
                ) === 1
                    ? trim((string) $canvas['backgroundImage'])
                    : '',
            'overflow' => ($canvas['overflow'] ?? '') === 'hidden' ? 'hidden' : 'visible',
            'effect' => $canvasEffect,
            'effectSpeed' => max(1, min(10, (float) ($canvas['effectSpeed'] ?? 5))),
            'effectOpacity' => max(0, min(100, (int) ($canvas['effectOpacity'] ?? 55))),
            'rainSplat' => ($canvas['rainSplat'] ?? true) === true,
            'rainBackRow' => ($canvas['rainBackRow'] ?? true) === true,
            'hideCommon' => ($canvas['hideCommon'] ?? false) === true,
        ],
        'seo' => [
            'title' => mb_substr(trim((string) ($seoInput['title'] ?? '')), 0, 80),
            'description' => mb_substr(trim((string) ($seoInput['description'] ?? '')), 0, 160),
        ],
        'tablet' => [
            'enabled' => ($tabletInput['enabled'] ?? false) === true,
            'width' => 1024,
            'height' => max(480, (int) ($tabletInput['height'] ?? 1080)),
            'blocks' => $tabletLayouts,
        ],
        'mobile' => [
            'enabled' => ($mobileInput['enabled'] ?? false) === true,
            'width' => 390,
            'height' => max(400, (int) ($mobileInput['height'] ?? 1080)),
            'blocks' => $mobileLayouts,
        ],
        'blocks' => $blocks,
    ];
}

function namyu_save_page_document(string $key, array $document): bool
{
    $key = namyu_page_key($key);
    $json = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $db = namyu_db();
    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) {
        $db->beginTransaction();
    }
    try {
        $previous = $db->prepare('SELECT document_json FROM pages WHERE page_key=? FOR UPDATE');
        $previous->execute([$key]);
        $before = $previous->fetchColumn();
        if (is_string($before) && $before !== '' && $before !== $json) {
            $user = namyu_current_user();
            $revision = $db->prepare(
                'INSERT INTO page_revisions (page_key,document_json,created_by) VALUES (?,?,?)',
            );
            $revision->execute([$key, $before, $user['id'] ?? null]);
        }
        $stmt = $db->prepare(
            'INSERT INTO pages (page_key,document_json) VALUES (?,?) ON DUPLICATE KEY UPDATE document_json=VALUES(document_json)',
        );
        $stmt->execute([$key, $json]);
        if ($ownsTransaction) {
            $db->commit();
        }
        namyu_audit('page.save', 'page', $key, 'canvas update');
        return true;
    } catch (Throwable) {
        if ($ownsTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}
function namyu_page_revisions(string $key, int $limit = 30): array
{
    $key = namyu_page_key($key);
    $limit = max(1, min(100, $limit));
    $stmt = namyu_db()->prepare(
        "SELECT r.id,r.page_key AS pageKey,r.document_json AS documentJson,r.created_at AS createdAt,u.display_name AS userName FROM page_revisions r LEFT JOIN users u ON u.id=r.created_by WHERE r.page_key=? ORDER BY r.id DESC LIMIT {$limit}",
    );
    $stmt->execute([$key]);
    return $stmt->fetchAll() ?: [];
}
function namyu_restore_page_revision(string $key, int $revisionId): bool
{
    $key = namyu_page_key($key);
    if ($revisionId < 1) {
        return false;
    }
    $stmt = namyu_db()->prepare('SELECT document_json FROM page_revisions WHERE id=? AND page_key=?');
    $stmt->execute([$revisionId, $key]);
    $document = json_decode((string) $stmt->fetchColumn(), true);
    $validated = namyu_validate_page_document($document, $key);
    if ($validated === null) {
        return false;
    }
    if (!namyu_save_page_document($key, $validated)) {
        return false;
    }
    namyu_audit('page.restore', 'page', $key, 'revision #' . $revisionId);
    return true;
}

function namyu_notices(): array
{
    $rows = namyu_db()
        ->query(
            'SELECT id,title,content,pinned,created_at AS createdAt,updated_at AS updatedAt FROM notices ORDER BY pinned DESC,id DESC',
        )
        ->fetchAll();
    foreach ($rows as &$row) {
        $row['pinned'] = (bool) $row['pinned'];
    }
    unset($row);
    return $rows;
}

function namyu_notice(int $id): ?array
{
    foreach (namyu_notices() as $notice) {
        if ((int) ($notice['id'] ?? 0) === $id) {
            return $notice;
        }
    }
    return null;
}

function namyu_save_notices(array $notices): bool
{
    $db = namyu_db();
    $db->beginTransaction();
    try {
        $db->exec('DELETE FROM notices');
        $stmt = $db->prepare(
            'INSERT INTO notices (id,title,content,pinned,created_at,updated_at) VALUES (?,?,?,?,?,?)',
        );
        foreach ($notices as $row) {
            $stmt->execute([
                (int) $row['id'],
                (string) $row['title'],
                (string) $row['content'],
                (int) ($row['pinned'] ?? 0),
                (string) $row['createdAt'],
                (string) $row['updatedAt'],
            ]);
        }
        return $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        return false;
    }
}
