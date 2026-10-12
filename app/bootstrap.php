<?php
declare(strict_types=1);

function namyu_escape(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function namyu_color(mixed $value, string $fallback): string { $candidate=(string)$value; return preg_match('/^#[0-9a-fA-F]{6}$/',$candidate)===1?strtolower($candidate):$fallback; }
function namyu_safe_link(mixed $value): string
{
    $link=trim((string)$value);
    if($link===''||strlen($link)>2048)return '';
    if(str_starts_with($link,'/')&&!str_starts_with($link,'//'))return $link;
    if(filter_var($link,FILTER_VALIDATE_URL)!==false&&in_array(strtolower((string)parse_url($link,PHP_URL_SCHEME)),['http','https'],true))return $link;
    return '';
}
function namyu_public_menu_html(array $items): string
{
    $nodes=[];$roots=[];$visibleIds=[];$user=namyu_current_user();
    foreach($items as $index=>$item){if(!is_array($item))continue;$id=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($item['id']??''))?:'public-menu-'.$index;$parentId=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($item['parentId']??''));if(!namyu_visibility_allowed((string)($item['visibility']??'all'),$user)||($parentId!==''&&!isset($visibleIds[$parentId])))continue;$nodes[$id]=['id'=>$id,'parentId'=>$parentId,'label'=>mb_substr((string)($item['label']??'메뉴'),0,30),'href'=>namyu_safe_link($item['href']??''),'children'=>[]];$visibleIds[$id]=true;}
    foreach(array_keys($nodes) as $id){$parent=$nodes[$id]['parentId'];if($parent!==''&&isset($nodes[$parent]))$nodes[$parent]['children'][]=&$nodes[$id];else $roots[]=&$nodes[$id];}
    $render=static function(array $menuItems) use (&$render):string{$html='<ul>';foreach($menuItems as $item){if($item['href']==='')continue;$hasChildren=$item['children']!==[];$html.='<li'.($hasChildren?' class="has-children"':'').'><a href="'.namyu_escape($item['href']).'">'.namyu_escape($item['label']).($hasChildren?'<span aria-hidden="true">⌄</span>':'').'</a>';if($hasChildren)$html.=$render($item['children']);$html.='</li>';}$html.='</ul>';return $html;};
    return $render($roots);
}
function namyu_visibility_allowed(string $visibility, ?array $user=null): bool
{
    $user??=namyu_current_user();
    return match($visibility){'guest'=>$user===null,'member'=>$user!==null,'admin'=>$user!==null&&in_array((string)($user['role']??'member'),['admin','owner'],true),default=>true};
}
function namyu_admin_global_nav_html(string $currentPath): string
{
    if($currentPath==='/admin/notices')$currentPath='/admin/boards';
    $groups=[
        '디자인'=>[['/admin','기본 디자인'],['/admin/header','공통 헤더'],['/admin/menus','메뉴 관리']],
        '페이지·템플릿'=>[['/admin/templates','템플릿 관리'],['/admin/pages','페이지 템플릿 수정','shortcut']],
        '운영'=>[['/admin/boards','게시판 관리']],
    ];
    $groupHtml='';$flatLinks='';
    foreach($groups as $groupLabel=>$items){$links='';$groupActive=false;foreach($items as $item){[$href,$label]=$item;$active=$currentPath===$href||($href!=='/admin'&&str_starts_with($currentPath,$href.'/'));$groupActive=$groupActive||$active;$suffix=($item[2]??'')==='shortcut'?'<b aria-label="바로가기">↗</b>':'';$link='<a href="'.namyu_escape($href).'"'.($active?' class="active" aria-current="page"':'').'><span>'.namyu_escape($label).'</span>'.$suffix.'</a>';$links.=$link;$flatLinks.=$link;}$groupHtml.='<details class="admin-nav-group"'.($groupActive?' open':'').'><summary>'.namyu_escape($groupLabel).'<i>⌄</i></summary><div>'.$links.'</div></details>';}
    return '<nav class="admin-global-nav" aria-label="관리자 공통 메뉴"><a class="admin-global-brand" href="/admin">NAMYU KIT</a><div class="admin-global-groups">'.$groupHtml.'</div><details class="admin-global-mobile"><summary>관리 메뉴</summary><div>'.$flatLinks.'</div></details><a class="admin-global-site" href="/home" target="_blank" rel="noopener">사이트 보기 ↗</a></nav>';
}
function namyu_admin_side_nav_html(string $currentPath): string
{
    $top=namyu_admin_global_nav_html($currentPath);preg_match('/<div class="admin-global-groups">(.*)<\/div><details class="admin-global-mobile">/s',$top,$match);return '<nav class="admin-shared-side-nav" aria-label="관리자 메뉴">'.($match[1]??'').'</nav>';
}
function namyu_template_functions(string $pageKey): array
{
    $catalog=[
        'board-list'=>[['label'=>'게시글 목록','link'=>'/board/notice'],['label'=>'글쓰기','link'=>'/board/notice?mode=write'],['label'=>'내가 쓴 글','link'=>'/mypage?tab=posts','binding'=>'member']],
        'board-detail'=>[['label'=>'목록으로','link'=>'/board/notice'],['label'=>'작성자 프로필','link'=>'/mypage','binding'=>'member']],
        'board-write'=>[['label'=>'게시글 목록','link'=>'/board/notice'],['label'=>'내가 쓴 글','link'=>'/mypage?tab=posts','binding'=>'member']],
        'member-profile'=>[['label'=>'회원 프로필','link'=>'/mypage','binding'=>'member'],['label'=>'대표 캐릭터','link'=>'/characters','binding'=>'character'],['label'=>'현재 성장 단계 프로필','link'=>'/characters','binding'=>'growth-stage'],['label'=>'작성한 글','link'=>'/mypage?tab=posts','binding'=>'member']],
        'mypage'=>[['label'=>'내 프로필','link'=>'/mypage','binding'=>'member'],['label'=>'내 캐릭터','link'=>'/characters','binding'=>'character'],['label'=>'성장 단계 프로필','link'=>'/characters','binding'=>'growth-stage']],
        'character-list'=>[['label'=>'캐릭터 목록','link'=>'/characters'],['label'=>'내 캐릭터','link'=>'/characters?mine=1','binding'=>'character'],['label'=>'캐릭터 신청','link'=>'/characters/apply']],
        'character-detail'=>[['label'=>'캐릭터 프로필','link'=>'/characters','binding'=>'character'],['label'=>'성장 단계 프로필','link'=>'/characters','binding'=>'growth-stage'],['label'=>'캐릭터 목록','link'=>'/characters']],
        'world-list'=>[['label'=>'세계관 문서','link'=>'/world'],['label'=>'지역 탐색','link'=>'/explore']],
        'explore-list'=>[['label'=>'지역 목록','link'=>'/explore'],['label'=>'세계관','link'=>'/world']],
        'fishing-list'=>[['label'=>'낚시터','link'=>'/fishing'],['label'=>'낚시 도감','link'=>'/fishing/collection'],['label'=>'인벤토리','link'=>'/inventory']],
        'inventory'=>[['label'=>'인벤토리','link'=>'/inventory'],['label'=>'상점','link'=>'/shop']],
        'chat-list'=>[['label'=>'채팅방 목록','link'=>'/chat'],['label'=>'내 프로필','link'=>'/mypage','binding'=>'member']],
    ];
    return $catalog[$pageKey]??[];
}
function namyu_template_feature(string $pageKey): string
{
    foreach(['board'=>'게시판','character'=>'캐릭터','world'=>'세계관','explore'=>'탐색','fishing'=>'낚시','fish-'=>'낚시','inventory'=>'인벤토리','shop'=>'상점','chat'=>'채팅','member'=>'회원','mypage'=>'회원','login'=>'계정','register'=>'계정','not-found'=>'기타'] as $prefix=>$feature)if(str_starts_with($pageKey,$prefix))return $feature;return '기타';
}
function namyu_template_default_path(string $pageKey): string
{
    $feature=namyu_template_feature($pageKey);return match($feature){'게시판'=>'/board/notice','캐릭터'=>'/characters','세계관'=>'/world','탐색'=>'/explore','낚시'=>'/fishing','인벤토리'=>'/inventory','상점'=>'/shop','채팅'=>'/chat','회원'=>'/mypage','계정'=>$pageKey==='register'?'/register':'/login',default=>'/home'};
}
function namyu_runtime_function_link(array $block): string
{
    $link=namyu_safe_link($block['link']??'');$binding=(string)($block['binding']??'');
    if($binding==='member')return namyu_current_user()===null?'/login':$link;
    if(in_array($binding,['character','growth-stage'],true)){$character=namyu_current_character();if($character===null)return '/login';$query=['character'=>(int)$character['id']];if($binding==='growth-stage')$query['stage']=(string)($character['stageSlug']??'current');return strtok($link,'?').'?'.http_build_query($query);}
    return $link;
}
function namyu_data_path(string $file=''): string { $base=dirname(__DIR__).DIRECTORY_SEPARATOR.'data'; return $file===''?$base:$base.DIRECTORY_SEPARATOR.$file; }
function namyu_db_config(): array
{
    $file=namyu_data_path('database.php');$saved=is_file($file)?require $file:[];
    return ['host'=>(string)(getenv('NAMYU_DB_HOST')?:($saved['host']??'')),'port'=>(int)(getenv('NAMYU_DB_PORT')?:($saved['port']??3306)),'database'=>(string)(getenv('NAMYU_DB_NAME')?:($saved['database']??'')),'username'=>(string)(getenv('NAMYU_DB_USER')?:($saved['username']??'')),'password'=>(string)(getenv('NAMYU_DB_PASSWORD')?:($saved['password']??''))];
}
function namyu_db_configured(): bool { $c=namyu_db_config();return $c['host']!==''&&$c['database']!==''&&$c['username']!==''; }
function namyu_connect(array $c): PDO { return new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4",$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false]); }
function namyu_db(): PDO
{
    static $pdo=null;if($pdo instanceof PDO)return $pdo;$c=namyu_db_config();
    $pdo=namyu_connect($c);return $pdo;
}
function namyu_migrate(): void
{
    static $done=false;if($done)return;$db=namyu_db();
    $statements=[
        'CREATE TABLE IF NOT EXISTS settings (`key` VARCHAR(100) PRIMARY KEY, value_json LONGTEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(60) NOT NULL UNIQUE, email VARCHAR(190) NOT NULL UNIQUE, display_name VARCHAR(100) NOT NULL, password_hash VARCHAR(255) NOT NULL, role ENUM("member","admin","owner") NOT NULL DEFAULT "member", active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS pages (page_key VARCHAR(80) PRIMARY KEY, document_json LONGTEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS custom_pages (page_key VARCHAR(80) PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, label VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS menu_templates (menu_id VARCHAR(80) PRIMARY KEY, page_key VARCHAR(80) NOT NULL UNIQUE, label VARCHAR(100) NOT NULL, source_template_key VARCHAR(80) NOT NULL, status ENUM("draft","applied") NOT NULL DEFAULT "applied", applied_at DATETIME NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS notices (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(120) NOT NULL, content TEXT NOT NULL, pinned TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX notice_order (pinned, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS boards (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL, description VARCHAR(255) NOT NULL DEFAULT "", display_type ENUM("list","gallery") NOT NULL DEFAULT "list", thumbnail_width SMALLINT UNSIGNED NOT NULL DEFAULT 320, thumbnail_height SMALLINT UNSIGNED NOT NULL DEFAULT 240, thumbnail_fit ENUM("cover","contain") NOT NULL DEFAULT "cover", posts_per_page SMALLINT UNSIGNED NOT NULL DEFAULT 20, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS posts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, board_id BIGINT UNSIGNED NOT NULL, author_id BIGINT UNSIGNED NULL, title VARCHAR(200) NOT NULL, content MEDIUMTEXT NOT NULL, thumbnail_path VARCHAR(255) NULL, is_notice TINYINT(1) NOT NULL DEFAULT 0, status ENUM("draft","published","hidden") NOT NULL DEFAULT "published", view_count BIGINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX post_list (board_id,status,is_notice,id), CONSTRAINT fk_posts_board FOREIGN KEY (board_id) REFERENCES boards(id) ON DELETE CASCADE, CONSTRAINT fk_posts_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    ];foreach($statements as $sql)$db->exec($sql);
    if((int)$db->query('SELECT COUNT(*) FROM settings')->fetchColumn()===0){$path=namyu_data_path('site.json');if(is_readable($path)){$json=(string)file_get_contents($path);$stmt=$db->prepare('INSERT INTO settings (`key`,value_json) VALUES ("site",?)');$stmt->execute([$json]);}}
    if((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()===0){$path=namyu_data_path('users.json');$rows=is_readable($path)?json_decode((string)file_get_contents($path),true):[];$stmt=$db->prepare('INSERT INTO users (id,username,email,display_name,password_hash,role,active,created_at) VALUES (?,?,?,?,?,?,?,?)');foreach(is_array($rows)?$rows:[] as $row)$stmt->execute([(int)$row['id'],(string)$row['username'],(string)$row['email'],(string)$row['displayName'],(string)$row['passwordHash'],(string)$row['role'],(int)($row['active']??1),(string)($row['createdAt']??date('Y-m-d H:i:s'))]);}
    if((int)$db->query('SELECT COUNT(*) FROM notices')->fetchColumn()===0){$path=namyu_data_path('notices.json');$rows=is_readable($path)?json_decode((string)file_get_contents($path),true):[];$stmt=$db->prepare('INSERT INTO notices (id,title,content,pinned,created_at,updated_at) VALUES (?,?,?,?,?,?)');foreach(is_array($rows)?$rows:[] as $row)$stmt->execute([(int)$row['id'],(string)$row['title'],(string)$row['content'],(int)($row['pinned']??0),(string)$row['createdAt'],(string)$row['updatedAt']]);}
    if((int)$db->query('SELECT COUNT(*) FROM boards')->fetchColumn()===0)$db->exec('INSERT INTO boards (slug,name,description,display_type,thumbnail_width,thumbnail_height,thumbnail_fit,posts_per_page) VALUES ("notice","공지사항","사이트 운영 공지","list",320,240,"cover",20)');
    if((int)$db->query('SELECT COUNT(*) FROM pages')->fetchColumn()===0){$stmt=$db->prepare('INSERT INTO pages (page_key,document_json) VALUES (?,?)');foreach(array_keys(namyu_editable_pages()) as $key){$path=namyu_data_path('page-'.$key.'.json');if(is_readable($path))$stmt->execute([$key,(string)file_get_contents($path)]);}}
    $stmt=$db->prepare('INSERT IGNORE INTO pages (page_key,document_json) VALUES (?,?)');foreach(namyu_system_pages() as $key=>$meta){if(in_array($key,['intro','home','guide'],true))continue;$document=namyu_default_page_document_for($key,(string)$meta['label']);$stmt->execute([$key,json_encode($document,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);}
    $done=true;
}
function namyu_site_config(): array { $defaults=require __DIR__.'/config/site.php';$stmt=namyu_db()->prepare('SELECT value_json FROM settings WHERE `key`="site"');$stmt->execute();$saved=json_decode((string)($stmt->fetchColumn()?:''),true);return is_array($saved)?array_replace_recursive($defaults,$saved):$defaults; }
function namyu_save_site_config(array $config): bool { $json=json_encode($config,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if($json===false)return false;$stmt=namyu_db()->prepare('INSERT INTO settings (`key`,value_json) VALUES ("site",?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)');return $stmt->execute([$json]); }
function namyu_boards(): array
{
    $rows=namyu_db()->query('SELECT id,slug,name,description,display_type AS displayType,thumbnail_width AS thumbnailWidth,thumbnail_height AS thumbnailHeight,thumbnail_fit AS thumbnailFit,posts_per_page AS postsPerPage,updated_at AS updatedAt FROM boards ORDER BY id')->fetchAll();return is_array($rows)?$rows:[];
}
function namyu_update_board(int $id,array $input): bool
{
    $name=mb_substr(trim((string)($input['name']??'')),0,100);if($id<1||$name==='')return false;
    $description=mb_substr(trim((string)($input['description']??'')),0,255);$type=in_array($input['displayType']??'',['list','gallery'],true)?$input['displayType']:'list';$fit=in_array($input['thumbnailFit']??'',['cover','contain'],true)?$input['thumbnailFit']:'cover';$width=max(80,min(1920,(int)($input['thumbnailWidth']??320)));$height=max(80,min(1920,(int)($input['thumbnailHeight']??240)));$perPage=max(5,min(100,(int)($input['postsPerPage']??20)));
    $stmt=namyu_db()->prepare('UPDATE boards SET name=?,description=?,display_type=?,thumbnail_width=?,thumbnail_height=?,thumbnail_fit=?,posts_per_page=? WHERE id=?');return $stmt->execute([$name,$description,$type,$width,$height,$fit,$perPage,$id]);
}
function namyu_board(int $id): ?array { foreach(namyu_boards() as $board)if((int)$board['id']===$id)return $board;return null; }
function namyu_create_board(array $input): ?int
{
    $slug=strtolower(trim((string)($input['slug']??'')));$name=mb_substr(trim((string)($input['name']??'')),0,100);if($name===''||preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/',$slug)!==1)return null;
    try{$stmt=namyu_db()->prepare('INSERT INTO boards (slug,name,description,display_type,thumbnail_width,thumbnail_height,thumbnail_fit,posts_per_page) VALUES (?,?,?,"list",320,240,"cover",20)');$stmt->execute([$slug,$name,mb_substr(trim((string)($input['description']??'')),0,255)]);return (int)namyu_db()->lastInsertId();}catch(Throwable){return null;}
}
function namyu_board_posts(int $boardId): array
{
    $stmt=namyu_db()->prepare('SELECT p.id,p.title,p.status,p.is_notice AS isNotice,p.view_count AS viewCount,p.created_at AS createdAt,u.display_name AS authorName FROM posts p LEFT JOIN users u ON u.id=p.author_id WHERE p.board_id=? ORDER BY p.is_notice DESC,p.id DESC');$stmt->execute([$boardId]);$rows=$stmt->fetchAll();return is_array($rows)?$rows:[];
}
function namyu_media_path(string $file): ?string { if(preg_match('/^[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$/',$file)!==1)return null; return namyu_data_path('uploads'.DIRECTORY_SEPARATOR.$file); }
function namyu_csrf_token(): string { if(!isset($_SESSION['csrf_token'])||!is_string($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32)); return $_SESSION['csrf_token']; }
function namyu_verify_csrf(): bool { $value=$_POST['csrf_token']??''; return is_string($value)&&hash_equals(namyu_csrf_token(),$value); }
function namyu_users(): array
{
    $rows=namyu_db()->query('SELECT id,username,email,display_name AS displayName,password_hash AS passwordHash,role,active,created_at AS createdAt FROM users ORDER BY id')->fetchAll();return is_array($rows)?$rows:[];
}
function namyu_current_user(): ?array
{
    $userId=(int)($_SESSION['user_id']??0);if($userId<1)return null;
    foreach(namyu_users() as $user)if((int)($user['id']??0)===$userId&&(int)($user['active']??1)===1)return $user;
    return null;
}
function namyu_authenticate_user(string $identifier,string $password): ?array
{
    $identifier=mb_strtolower(trim($identifier));
    foreach(namyu_users() as $user){
        $username=mb_strtolower((string)($user['username']??''));$email=mb_strtolower((string)($user['email']??''));
        if(($identifier!==$username&&$identifier!==$email)||(int)($user['active']??1)!==1)continue;
        if(password_verify($password,(string)($user['passwordHash']??'')))return $user;
    }
    return null;
}
function namyu_login_user(array $user): void { session_regenerate_id(true);$_SESSION['user_id']=(int)$user['id']; }
function namyu_logout_user(): void { $_SESSION=[];session_regenerate_id(true); }
function namyu_is_admin(): bool { $user=namyu_current_user();return $user!==null&&in_array((string)($user['role']??'member'),['admin','owner'],true); }
function namyu_current_character(): ?array
{
    $character=$_SESSION['current_character']??null;
    if(!is_array($character)||!isset($character['id'],$character['name'])){
        if(getenv('NAMYU_DEMO_PROFILE')!=='true')return null;
        $character=['id'=>1,'name'=>'테스트 캐릭터','subtitle'=>'대표 캐릭터 · 프로필 확인용','image'=>''];
    }
    return [
        'id'=>(int)$character['id'],
        'name'=>mb_substr((string)$character['name'],0,60),
        'subtitle'=>mb_substr((string)($character['subtitle']??'대표 캐릭터'),0,100),
        'stageSlug'=>preg_replace('/[^a-zA-Z0-9_-]/','',(string)($character['stageSlug']??'current'))?:'current',
        'image'=>(string)($character['image']??''),
    ];
}
function namyu_redirect(string $path): never { header('Location: '.$path,true,303); exit; }
function namyu_security_headers(string $nonce): void { header("Content-Security-Policy: default-src 'self'; style-src 'self' 'nonce-{$nonce}'; img-src 'self' data:; font-src 'self'; script-src 'self'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'"); header('Referrer-Policy: strict-origin-when-cross-origin'); header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Permissions-Policy: camera=(), microphone=(), geolocation=()'); }

function namyu_system_pages(): array
{
    return [
        'intro'=>['label'=>'인트로','path'=>'/','kind'=>'basic'], 'home'=>['label'=>'홈','path'=>'/home','kind'=>'basic'], 'guide'=>['label'=>'이용 안내','path'=>'/guide','kind'=>'basic'], 'common-header'=>['label'=>'공통 헤더 템플릿','path'=>'#common-header','kind'=>'global'],
        'board-list'=>['label'=>'게시판 목록 템플릿','path'=>'/board/{boardSlug}'], 'board-detail'=>['label'=>'게시글 상세 템플릿','path'=>'/board/{boardSlug}/{postId}'], 'board-write'=>['label'=>'글쓰기 템플릿','path'=>'/board/{boardSlug}/write'],
        'member-profile'=>['label'=>'회원 프로필 템플릿','path'=>'/member/{memberId}'], 'mypage'=>['label'=>'마이페이지 템플릿','path'=>'/mypage'],
        'character-list'=>['label'=>'캐릭터 목록 템플릿','path'=>'/characters'], 'character-detail'=>['label'=>'캐릭터 상세 템플릿','path'=>'/characters/{characterId}'], 'character-form'=>['label'=>'캐릭터 신청서 템플릿','path'=>'/characters/apply'],
        'world-list'=>['label'=>'세계관 목록 템플릿','path'=>'/world'], 'world-detail'=>['label'=>'세계관 문서 템플릿','path'=>'/world/{documentSlug}'],
        'explore-list'=>['label'=>'지역 목록 템플릿','path'=>'/explore'], 'explore-map'=>['label'=>'지도 탐색 템플릿','path'=>'/explore/{regionSlug}'],
        'fishing-list'=>['label'=>'낚시터 목록 템플릿','path'=>'/fishing'], 'fishing-play'=>['label'=>'낚시 화면 템플릿','path'=>'/fishing/{spotSlug}'], 'fish-collection'=>['label'=>'낚시 도감 템플릿','path'=>'/fishing/collection'],
        'inventory'=>['label'=>'인벤토리 템플릿','path'=>'/inventory'], 'shop'=>['label'=>'상점 템플릿','path'=>'/shop'],
        'chat-list'=>['label'=>'채팅방 목록 템플릿','path'=>'/chat'], 'chat-room'=>['label'=>'채팅방 템플릿','path'=>'/chat/{roomId}'],
        'login'=>['label'=>'로그인 템플릿','path'=>'/login'], 'register'=>['label'=>'회원가입 템플릿','path'=>'/register'], 'not-found'=>['label'=>'404 템플릿','path'=>'/404'], 'forbidden'=>['label'=>'접근 거부 템플릿','path'=>'/403'],
    ];
}

function namyu_editable_pages(): array
{
    $pages=namyu_system_pages();
    if(!namyu_db_configured())return $pages;
    try{
        $rows=namyu_db()->query('SELECT page_key,slug,label FROM custom_pages ORDER BY created_at ASC,page_key ASC')->fetchAll();
        foreach($rows as $row)$pages[(string)$row['page_key']]=['label'=>(string)$row['label'],'path'=>'/p/'.(string)$row['slug'],'kind'=>'custom'];
        $menuRows=namyu_db()->query('SELECT page_key,label FROM menu_templates ORDER BY updated_at DESC')->fetchAll();
        foreach($menuRows as $row)$pages[(string)$row['page_key']]=['label'=>(string)$row['label'],'path'=>'#menu-template','kind'=>'menu-template'];
    }catch(Throwable){return $pages;}
    return $pages;
}

function namyu_custom_pages(): array
{
    $rows=namyu_db()->query('SELECT page_key AS pageKey,slug,label,created_at AS createdAt FROM custom_pages ORDER BY created_at DESC')->fetchAll();
    return is_array($rows)?$rows:[];
}

function namyu_create_custom_page(string $label,string $slug): ?string
{
    $label=mb_substr(trim($label),0,100);$slug=strtolower(trim($slug));
    if($label===''||preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/',$slug)!==1)return null;
    $key='custom-'.$slug;$db=namyu_db();$db->beginTransaction();
    try{$stmt=$db->prepare('INSERT INTO custom_pages (page_key,slug,label) VALUES (?,?,?)');$stmt->execute([$key,$slug,$label]);$document=namyu_default_page_document_for($key,$label);$stmt=$db->prepare('INSERT INTO pages (page_key,document_json) VALUES (?,?)');$stmt->execute([$key,json_encode($document,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);$db->commit();return $key;}catch(Throwable){if($db->inTransaction())$db->rollBack();return null;}
}

function namyu_delete_custom_page(string $key): bool
{
    if(!str_starts_with($key,'custom-'))return false;$db=namyu_db();$db->beginTransaction();
    try{$stmt=$db->prepare('DELETE FROM pages WHERE page_key=?');$stmt->execute([$key]);$stmt=$db->prepare('DELETE FROM custom_pages WHERE page_key=?');$stmt->execute([$key]);$db->commit();return $stmt->rowCount()>0;}catch(Throwable){if($db->inTransaction())$db->rollBack();return false;}
}
function namyu_menu_templates(): array
{
    $rows=namyu_db()->query('SELECT menu_id AS menuId,page_key AS pageKey,label,source_template_key AS sourceTemplateKey,status,applied_at AS appliedAt,updated_at AS updatedAt FROM menu_templates ORDER BY updated_at DESC')->fetchAll();$result=[];foreach($rows as $row)$result[(string)$row['menuId']]=$row;return $result;
}
function namyu_apply_menu_template(string $menuId,string $menuLabel,string $sourceKey): ?array
{
    $menuId=preg_replace('/[^a-zA-Z0-9_-]/','',$menuId);if($menuId===''||!isset(namyu_system_pages()[$sourceKey]))return null;$pageKey='menu-template-'.substr($menuId,0,55);$label=mb_substr($menuLabel.' 전용 템플릿',0,100);$source=namyu_page_document($sourceKey);$source['pageKey']=$pageKey;$db=namyu_db();$db->beginTransaction();try{$stmt=$db->prepare('INSERT INTO menu_templates (menu_id,page_key,label,source_template_key,status,applied_at) VALUES (?,?,?,? ,"applied",NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),source_template_key=VALUES(source_template_key),status="applied",applied_at=NOW()');$stmt->execute([$menuId,$pageKey,$label,$sourceKey]);$json=json_encode($source,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$stmt=$db->prepare('INSERT INTO pages (page_key,document_json) VALUES (?,?) ON DUPLICATE KEY UPDATE document_json=VALUES(document_json)');$stmt->execute([$pageKey,$json]);$db->commit();return ['menuId'=>$menuId,'pageKey'=>$pageKey,'label'=>$label,'sourceTemplateKey'=>$sourceKey,'status'=>'applied'];}catch(Throwable){if($db->inTransaction())$db->rollBack();return null;}
}
function namyu_menu_template_for_path(string $path,array $site): ?string
{
    foreach(($site['header']['menu']??[]) as $item)if(($item['href']??'')===$path&&($item['templatePageKey']??'')!=='')return (string)$item['templatePageKey'];return null;
}

function namyu_page_key(string $key): string
{
    return array_key_exists($key,namyu_editable_pages())?$key:'home';
}

function namyu_default_page_document(string $key='home'): array
{
    $key=namyu_page_key($key); $label=namyu_editable_pages()[$key]['label'];
    return namyu_default_page_document_for($key,$label);
}

function namyu_default_page_document_for(string $key,string $label): array
{
    if($key==='common-header')return ['version'=>1,'pageKey'=>$key,'mode'=>'free','canvas'=>['width'=>1920,'height'=>180,'background'=>'#f0e9f5','overflow'=>'visible','effect'=>'none','effectSpeed'=>5,'effectOpacity'=>55,'showHeader'=>false],'mobile'=>['enabled'=>false,'width'=>390,'height'=>96,'blocks'=>[]],'blocks'=>[
        ['id'=>'header-brand','type'=>'text','content'=>'NAMYU','x'=>56,'y'=>48,'width'=>320,'height'=>84,'zIndex'=>4,'style'=>['fontSize'=>30,'color'=>'#403747','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'header-menu','type'=>'navigation','content'=>'공통 메뉴','x'=>610,'y'=>48,'width'=>800,'height'=>84,'zIndex'=>4,'style'=>['fontSize'=>18,'color'=>'#403747','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'header-account','type'=>'button','content'=>'관리','link'=>'/admin','x'=>1680,'y'=>58,'width'=>150,'height'=>64,'zIndex'=>4,'style'=>['fontSize'=>16,'color'=>'#ffffff','background'=>'#816d8e','borderRadius'=>18]],
    ]];
    $templates=[
        'board-list'=>['게시판','게시글을 확인하고 원하는 글을 찾아보세요.','공지사항\n최근 게시글\n인기 게시글\n검색 및 분류','글쓰기'],
        'board-detail'=>['게시글','작성자와 작성일을 확인하고 내용을 읽을 수 있습니다.','게시글 제목\n작성자 · 작성일 · 조회수\n\n게시글 내용이 표시됩니다.','목록으로'],
        'board-write'=>['글쓰기','제목과 내용을 입력해 게시글을 등록합니다.','제목\n\n내용을 입력해 주세요.\n\n첨부 이미지','등록하기'],
        'member-profile'=>['회원 프로필','회원 정보와 활동 내역을 확인합니다.','프로필 이미지\n회원 이름\n소개 문구\n가입일','작성한 글'],
        'mypage'=>['마이페이지','내 정보와 캐릭터, 활동 내역을 관리합니다.','내 프로필\n내 캐릭터\n작성한 글\n받은 알림','정보 수정'],
        'character-list'=>['캐릭터 목록','등록된 캐릭터를 검색하고 살펴보세요.','캐릭터 카드\n캐릭터 카드\n캐릭터 카드\n캐릭터 카드','캐릭터 등록'],
        'character-detail'=>['캐릭터 상세','캐릭터의 기본 정보와 관계, 이야기를 확인합니다.','캐릭터 이미지\n이름 · 한 줄 소개\n프로필\n관계\n기록','목록으로'],
        'character-form'=>['캐릭터 신청','캐릭터 정보를 작성해 등록을 신청합니다.','이름\n이미지\n소개\n상세 설정\n공개 범위','신청하기'],
        'world-list'=>['세계관','세계관 문서와 설정을 분류별로 확인합니다.','세계관 안내\n지역\n세력\n종족\n주요 사건','문서 보기'],
        'world-detail'=>['세계관 문서','선택한 세계관 문서의 내용을 표시합니다.','문서 제목\n최종 수정일\n\n세계관 문서 내용이 표시됩니다.','목록으로'],
        'explore-list'=>['지역 탐색','이동할 지역을 선택하세요.','지역 카드\n지역 카드\n지역 카드\n잠긴 지역','지도 보기'],
        'explore-map'=>['지역 지도','지역의 장소와 등장 인물을 탐색합니다.','지도 영역\n현재 위치\n이동 가능한 장소\n발견한 정보','이동하기'],
        'fishing-list'=>['낚시터','낚시할 장소와 이용 조건을 확인합니다.','낚시터 카드\n낚시터 카드\n낚시터 카드\n입장 조건','낚시 시작'],
        'fishing-play'=>['낚시','찌의 움직임을 확인하고 물고기를 낚아보세요.','낚시 화면\n현재 장비\n남은 미끼\n획득 기록','낚싯대 던지기'],
        'fish-collection'=>['낚시 도감','잡은 물고기와 발견하지 못한 물고기를 확인합니다.','도감 카드\n도감 카드\n미발견\n미발견','전체 보기'],
        'inventory'=>['인벤토리','보유한 아이템을 종류별로 관리합니다.','장비\n소비 아이템\n재료\n기타\n아이템 상세','사용하기'],
        'shop'=>['상점','판매 중인 상품과 보유 재화를 확인합니다.','추천 상품\n장비\n소비 아이템\n재료\n구매 정보','구매하기'],
        'chat-list'=>['채팅','참여 중인 채팅방과 새 메시지를 확인합니다.','채팅방 목록\n최근 메시지\n읽지 않은 메시지\n참여 인원','채팅 시작'],
        'chat-room'=>['채팅방','참여자와 실시간으로 대화합니다.','참여자\n\n대화 내용이 표시됩니다.\n\n메시지 입력','전송'],
        'login'=>['로그인','가입한 계정으로 로그인해 주세요.','아이디 또는 이메일\n비밀번호\n로그인 상태 유지','로그인'],
        'register'=>['회원가입','서비스 이용을 위한 계정을 만듭니다.','아이디\n이메일\n비밀번호\n비밀번호 확인\n이용약관 동의','가입하기'],
        'not-found'=>['페이지를 찾을 수 없습니다','주소가 잘못되었거나 페이지가 이동되었습니다.','404\n요청한 페이지를 찾을 수 없습니다.','홈으로'],
        'forbidden'=>['접근할 수 없습니다','이 페이지를 볼 수 있는 권한이 없습니다.','403\n로그인 상태와 접근 권한을 확인해 주세요.','이전으로'],
    ];
    if(isset($templates[$key])){$copy=$templates[$key];return ['version'=>1,'pageKey'=>$key,'mode'=>'free','canvas'=>['width'=>1920,'height'=>1080,'background'=>'#f0e9f5','overflow'=>'visible','effect'=>'none','effectSpeed'=>5,'effectOpacity'=>55,'showHeader'=>true],'mobile'=>['enabled'=>false,'width'=>390,'height'=>844,'blocks'=>[]],'blocks'=>[
        ['id'=>'template-label','type'=>'text','content'=>$label,'x'=>110,'y'=>70,'width'=>720,'height'=>48,'zIndex'=>4,'style'=>['fontSize'=>18,'color'=>'#816d8e','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'template-title','type'=>'text','content'=>$copy[0],'x'=>110,'y'=>135,'width'=>1120,'height'=>115,'zIndex'=>4,'style'=>['fontSize'=>64,'color'=>'#403747','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'template-description','type'=>'text','content'=>$copy[1],'x'=>115,'y'=>255,'width'=>1050,'height'=>70,'zIndex'=>4,'style'=>['fontSize'=>22,'color'=>'#786d7e','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'template-content','type'=>str_contains($key,'list')||str_starts_with($key,'board-')?'board':'card','content'=>$copy[2],'x'=>110,'y'=>365,'width'=>1180,'height'=>560,'zIndex'=>3,'style'=>['fontSize'=>22,'color'=>'#403747','background'=>'#fffdfd','borderRadius'=>24]],
        ['id'=>'template-side','type'=>'card','content'=>'안내\n필요한 정보와 보조 기능을 이 영역에 배치할 수 있습니다.','x'=>1340,'y'=>365,'width'=>450,'height'=>360,'zIndex'=>3,'style'=>['fontSize'=>19,'color'=>'#403747','background'=>'#fffdfd','borderRadius'=>24]],
        ['id'=>'template-action','type'=>'button','content'=>$copy[3],'x'=>1340,'y'=>765,'width'=>450,'height'=>82,'zIndex'=>4,'style'=>['fontSize'=>20,'color'=>'#ffffff','background'=>'#816d8e','borderRadius'=>18]],
    ]];}
    return ['version'=>1,'pageKey'=>$key,'mode'=>'free','canvas'=>['width'=>1920,'height'=>1080,'background'=>'#09090c','overflow'=>'visible','effect'=>'none','effectSpeed'=>5,'effectOpacity'=>55,'showHeader'=>$key!=='intro'],'mobile'=>['enabled'=>false,'width'=>390,'height'=>844,'blocks'=>[]],'blocks'=>[
        ['id'=>'page-label','type'=>'text','content'=>$label,'x'=>90,'y'=>55,'width'=>500,'height'=>60,'zIndex'=>4,'style'=>['fontSize'=>18,'color'=>'#816d8e','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'welcome-title','type'=>'text','content'=>'우리의 작은 세계에 어서 오세요.','x'=>90,'y'=>100,'width'=>520,'height'=>140,'zIndex'=>2,'style'=>['fontSize'=>54,'color'=>'#403747','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'welcome-card','type'=>'card','content'=>'캐릭터와 이야기를 만들고 함께 탐색해 보세요.','x'=>420,'y'=>260,'width'=>390,'height'=>190,'zIndex'=>3,'style'=>['fontSize'=>18,'color'=>'#403747','background'=>'transparent','borderRadius'=>28]],
        ['id'=>'accent-shape','type'=>'shape','content'=>'✦','x'=>720,'y'=>90,'width'=>190,'height'=>190,'zIndex'=>1,'style'=>['fontSize'=>62,'color'=>'#ffffff','background'=>'transparent','borderRadius'=>95]],
    ]];
}

function namyu_page_document(string $key='home'): array
{
    $key=namyu_page_key($key);$stmt=namyu_db()->prepare('SELECT document_json FROM pages WHERE page_key=?');$stmt->execute([$key]);$decoded=json_decode((string)($stmt->fetchColumn()?:''),true);$document=is_array($decoded)?$decoded:namyu_default_page_document($key);
    $document['canvas']=is_array($document['canvas']??null)?$document['canvas']:[];$document['canvas']['width']=1920;$document['canvas']['height']=$key==='common-header'?max(100,min(320,(int)($document['canvas']['height']??180))):1080;
    return $document;
}

function namyu_validate_page_document(mixed $input, string $key='home'): ?array
{
    if(!is_array($input)||!isset($input['blocks'])||!is_array($input['blocks']))return null;
    $allowedTypes=['text','card','button','image','board','shape','profile','calendar','icon','navigation']; $blocks=[];
    foreach(array_slice($input['blocks'],0,150) as $block){
        if(!is_array($block)||!in_array($block['type']??'',$allowedTypes,true))continue;
        $style=is_array($block['style']??null)?$block['style']:[];
        $effect=is_array($block['effect']??null)?$block['effect']:[]; $effectName=in_array($effect['name']??'',['fade','slide-up','slide-down','slide-left','slide-right','float','pulse'],true)?$effect['name']:'none';
        $hover=is_array($block['hover']??null)?$block['hover']:[]; $hoverName=in_array($hover['name']??'',['lift','scale','rotate','glow','color'],true)?$hover['name']:'none';
        $source=''; if(($block['type']??'')==='image'&&preg_match('#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#',(string)($block['source']??''))===1)$source=(string)$block['source'];
        $defaultFont=($block['type']??'')==='text'?'display':'body'; $fontFamily=in_array($style['fontFamily']??'',['body','ui','display','nexon','score','kopub'],true)?$style['fontFamily']:$defaultFont;
        $blocks[]=['id'=>preg_replace('/[^a-zA-Z0-9_-]/','',(string)($block['id']??''))?:bin2hex(random_bytes(6)),'type'=>$block['type'],'content'=>mb_substr((string)($block['content']??''),0,500),'link'=>namyu_safe_link($block['link']??''),'source'=>$source,'effect'=>['name'=>$effectName,'duration'=>max(100,min(30000,(int)($effect['duration']??700))),'delay'=>max(0,min(30000,(int)($effect['delay']??0))),'distance'=>max(0,min(500,(int)($effect['distance']??30))),'iteration'=>($effect['iteration']??'')==='infinite'?'infinite':'once'],'hover'=>['name'=>$hoverName,'duration'=>max(50,min(5000,(int)($hover['duration']??220))),'distance'=>max(0,min(100,(int)($hover['distance']??8))),'color'=>namyu_color($hover['color']??'','#ffffff'),'background'=>namyu_color($hover['background']??'','#816d8e')],'x'=>max(-2000,min(4000,(int)($block['x']??0))),'y'=>max(-2000,min(8000,(int)($block['y']??0))),'width'=>max(40,min(2000,(int)($block['width']??200))),'height'=>max(40,min(2000,(int)($block['height']??100))),'zIndex'=>max(-100,min(1000,(int)($block['zIndex']??1))),'style'=>['fontSize'=>max(10,min(160,(int)($style['fontSize']??18))),'fontFamily'=>$fontFamily,'color'=>namyu_color($style['color']??'','#403747'),'background'=>($style['background']??'')==='transparent'?'transparent':namyu_color($style['background']??'','#ffffff'),'borderRadius'=>max(0,min(200,(int)($style['borderRadius']??16)))]];
    }
    foreach($blocks as $index=>&$validatedBlock){$originalBlock=is_array($input['blocks'][$index]??null)?$input['blocks'][$index]:[];$validatedBlock['binding']=in_array($originalBlock['binding']??'',['member','character','growth-stage'],true)?$originalBlock['binding']:'';}unset($validatedBlock);
    $canvas=is_array($input['canvas']??null)?$input['canvas']:[];
    $canvasEffect=in_array($canvas['effect']??'',['rain','snow'],true)?$canvas['effect']:'none';
    $mobileInput=is_array($input['mobile']??null)?$input['mobile']:[];$mobileLayouts=[];$validIds=array_column($blocks,'id');
    foreach((is_array($mobileInput['blocks']??null)?$mobileInput['blocks']:[]) as $id=>$layout){if(!is_string($id)||!in_array($id,$validIds,true)||!is_array($layout))continue;$mobileLayouts[$id]=['x'=>max(-500,min(1000,(int)($layout['x']??0))),'y'=>max(-500,min(3000,(int)($layout['y']??0))),'width'=>max(20,min(1000,(int)($layout['width']??100))),'height'=>max(20,min(2000,(int)($layout['height']??80))),'hidden'=>($layout['hidden']??false)===true];}
    return ['version'=>1,'pageKey'=>namyu_page_key($key),'mode'=>($input['mode']??'')==='free'?'free':'flow','canvas'=>['width'=>1920,'height'=>1080,'background'=>namyu_color($canvas['background']??'','#f0e9f5'),'overflow'=>($canvas['overflow']??'')==='hidden'?'hidden':'visible','effect'=>$canvasEffect,'effectSpeed'=>max(1,min(10,(float)($canvas['effectSpeed']??5))),'effectOpacity'=>max(0,min(100,(int)($canvas['effectOpacity']??55))),'showHeader'=>(($canvas['showHeader']??($key!=='intro'))===true)],'mobile'=>['enabled'=>($mobileInput['enabled']??false)===true,'width'=>390,'height'=>844,'blocks'=>$mobileLayouts],'blocks'=>$blocks];
}

function namyu_save_page_document(string $key, array $document): bool
{
    $json=json_encode($document,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if($json===false)return false;$stmt=namyu_db()->prepare('INSERT INTO pages (page_key,document_json) VALUES (?,?) ON DUPLICATE KEY UPDATE document_json=VALUES(document_json)');return $stmt->execute([namyu_page_key($key),$json]);
}

function namyu_notices(): array
{
    $rows=namyu_db()->query('SELECT id,title,content,pinned,created_at AS createdAt,updated_at AS updatedAt FROM notices ORDER BY pinned DESC,id DESC')->fetchAll();foreach($rows as &$row)$row['pinned']=(bool)$row['pinned'];unset($row);return $rows;
}

function namyu_notice(int $id): ?array
{
    foreach(namyu_notices() as $notice)if((int)($notice['id']??0)===$id)return $notice;
    return null;
}

function namyu_save_notices(array $notices): bool
{
    $db=namyu_db();$db->beginTransaction();try{$db->exec('DELETE FROM notices');$stmt=$db->prepare('INSERT INTO notices (id,title,content,pinned,created_at,updated_at) VALUES (?,?,?,?,?,?)');foreach($notices as $row)$stmt->execute([(int)$row['id'],(string)$row['title'],(string)$row['content'],(int)($row['pinned']??0),(string)$row['createdAt'],(string)$row['updatedAt']]);return $db->commit();}catch(Throwable $e){$db->rollBack();return false;}
}
