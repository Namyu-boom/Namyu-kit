<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly'=>true,'secure'=>$isHttps,'samesite'=>'Lax','path'=>'/']);
session_start();
$styleNonce = base64_encode(random_bytes(18));
namyu_security_headers($styleNonce);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';
if ($path === '/install') { $site=require dirname(__DIR__).'/app/config/site.php'; require dirname(__DIR__).'/app/views/install.php'; exit; }
if (!namyu_db_configured()) { namyu_redirect('/install/'); }
try { namyu_migrate(); } catch (Throwable $error) { http_response_code(503); $databaseError=$error; $site=require dirname(__DIR__).'/app/config/site.php'; require dirname(__DIR__).'/app/views/install.php'; exit; }
$site = namyu_site_config();

ob_start(static function(string $html) use ($path):string{
    if(!str_contains($html,'</head>'))return $html;
    $links='';
    if(!str_contains($html,'/assets/css/feature.css'))$links.='<link rel="stylesheet" href="/assets/css/feature.css?v=20261013-1">';
    if(str_starts_with($path,'/admin')&&!str_contains($html,'/assets/css/admin-unified.css'))$links.='<link rel="stylesheet" href="/assets/css/admin-unified.css?v=20261013-1">';
    return $links===''?$html:str_replace('</head>',$links.'</head>',$html);
});

if($_SERVER['REQUEST_METHOD']==='GET'&&str_starts_with($path,'/admin')&&$path!=='/admin/upload'&&namyu_is_admin()){
    $adminNav=namyu_admin_global_nav_html($path);$adminSideNav=namyu_admin_side_nav_html($path);
    ob_start(static function(string $html) use ($adminNav,$adminSideNav):string{
        $html=str_replace('</head>','<link rel="stylesheet" href="/assets/css/admin-global-nav.css?v=20261012-2"><script src="/assets/js/admin-global-nav.js?v=20261012-1" defer></script></head>',$html);
        $html=preg_replace('/(<aside[^>]*>.*?)(<nav[^>]*>.*?<\/nav>)/s','$1'.$adminSideNav,$html,1)??$html;
        return preg_replace('/<body([^>]*)>/','<body$1>'.$adminNav,$html,1)??$html;
    });
}

if (preg_match('#^/preview/template/([a-z0-9-]+)$#',$path,$previewMatch)===1) { if(!namyu_is_admin()){http_response_code(403);exit;} $pageKey=$previewMatch[1];$meta=namyu_editable_pages()[$pageKey]??null;if(is_array($meta)&&in_array($meta['kind']??'template',['template','menu-template'],true)){require dirname(__DIR__).'/app/views/editable-public.php';exit;} }
$menuTemplateKey=namyu_menu_template_for_path($path,$site);
if($menuTemplateKey!==null&&isset(namyu_editable_pages()[$menuTemplateKey])){$pageKey=$menuTemplateKey;require dirname(__DIR__).'/app/views/editable-public.php';exit;}
if ($path === '/home') { $pageKey='home'; require dirname(__DIR__).'/app/views/editable-public.php'; exit; }
if ($path === '/guide') { $pageKey='guide'; require dirname(__DIR__).'/app/views/editable-public.php'; exit; }
if ($path === '/board/notice') { require dirname(__DIR__).'/app/views/notices.php'; exit; }
if (preg_match('#^/board/([a-z0-9][a-z0-9-]{1,78})$#',$path,$boardMatch)===1) { $boardSlug=$boardMatch[1]; require dirname(__DIR__).'/app/views/board.php'; exit; }
if ($path === '/login') { require dirname(__DIR__).'/app/views/login.php'; exit; }
if ($path === '/register') { require dirname(__DIR__).'/app/views/register.php'; exit; }
if ($path === '/mypage') { require dirname(__DIR__).'/app/views/mypage.php'; exit; }
if (preg_match('#^/member/([1-9][0-9]*)$#',$path,$memberMatch)===1) { $memberId=(int)$memberMatch[1]; require dirname(__DIR__).'/app/views/member-profile.php'; exit; }
if ($path === '/characters') { require dirname(__DIR__).'/app/views/characters.php'; exit; }
if ($path === '/world') { require dirname(__DIR__).'/app/views/world.php'; exit; }
if ($path === '/inventory') { require dirname(__DIR__).'/app/views/inventory.php'; exit; }
if ($path === '/shop') { require dirname(__DIR__).'/app/views/shop.php'; exit; }
if ($path === '/explore') { require dirname(__DIR__).'/app/views/explore.php'; exit; }
if ($path === '/fishing') { require dirname(__DIR__).'/app/views/fishing.php'; exit; }
if ($path === '/chat') { require dirname(__DIR__).'/app/views/chat.php'; exit; }
if (array_key_exists($path,[
    '/characters'=>true,'/world'=>true,'/explore'=>true,
    '/fishing'=>true,'/inventory'=>true,'/shop'=>true,'/chat'=>true,'/mypage'=>true,
])) { require dirname(__DIR__).'/app/views/feature.php'; exit; }
if ($path === '/admin') { require dirname(__DIR__).'/app/views/admin.php'; exit; }
if ($path === '/admin/header') { require dirname(__DIR__).'/app/views/admin-header.php'; exit; }
if ($path === '/admin/menus') { require dirname(__DIR__).'/app/views/admin-menus.php'; exit; }
if ($path === '/admin/boards') { require dirname(__DIR__).'/app/views/admin-boards.php'; exit; }
if ($path === '/admin/members') { require dirname(__DIR__).'/app/views/admin-members.php'; exit; }
if ($path === '/admin/characters') { require dirname(__DIR__).'/app/views/admin-characters.php'; exit; }
if ($path === '/admin/world') { require dirname(__DIR__).'/app/views/admin-world.php'; exit; }
if ($path === '/admin/items') { require dirname(__DIR__).'/app/views/admin-items.php'; exit; }
if ($path === '/admin/explore') { require dirname(__DIR__).'/app/views/admin-explore.php'; exit; }
if ($path === '/admin/fishing') { require dirname(__DIR__).'/app/views/admin-fishing.php'; exit; }
if ($path === '/admin/chat') { require dirname(__DIR__).'/app/views/admin-chat.php'; exit; }
if ($path === '/admin/status') { require dirname(__DIR__).'/app/views/admin-status.php'; exit; }
if ($path === '/admin/backup') { require dirname(__DIR__).'/app/views/admin-backup.php'; exit; }
if (preg_match('#^/admin/boards/([1-9][0-9]*)$#',$path,$boardAdminMatch)===1) { $boardAdminId=(int)$boardAdminMatch[1]; require dirname(__DIR__).'/app/views/admin-board.php'; exit; }
if ($path === '/admin/templates') { require dirname(__DIR__).'/app/views/admin-templates.php'; exit; }
if ($path === '/admin/custom-pages') { require dirname(__DIR__).'/app/views/admin-custom-pages.php'; exit; }
if ($path === '/admin/notices') { require dirname(__DIR__).'/app/views/admin-notices.php'; exit; }
if ($path === '/admin/pages') { require dirname(__DIR__).'/app/views/page-editor.php'; exit; }
if ($path === '/admin/upload') { require dirname(__DIR__).'/app/views/image-upload.php'; exit; }
if ($path === '/media') { require dirname(__DIR__).'/app/views/media.php'; exit; }
if (preg_match('#^/p/([a-z0-9][a-z0-9-]{1,78})$#',$path,$customMatch)===1) { $pageKey='custom-'.$customMatch[1]; if(array_key_exists($pageKey,namyu_editable_pages())){require dirname(__DIR__).'/app/views/editable-public.php';exit;} }
if ($path !== '/') { http_response_code(404); require dirname(__DIR__).'/app/views/not-found.php'; exit; }
$pageKey='intro'; require dirname(__DIR__).'/app/views/editable-public.php';
