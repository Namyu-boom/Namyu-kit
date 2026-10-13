<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$sessionLifetime = 60 * 60 * 12;
ini_set('session.gc_maxlifetime',(string)$sessionLifetime);
session_set_cookie_params(['lifetime'=>$sessionLifetime,'httponly'=>true,'secure'=>$isHttps,'samesite'=>'Lax','path'=>'/']);
session_start();
$styleNonce = base64_encode(random_bytes(18));
namyu_security_headers($styleNonce);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';
if ($path === '/install') { $site=require dirname(__DIR__).'/app/config/site.php'; require dirname(__DIR__).'/app/views/install.php'; exit; }
if (!namyu_db_configured()) { namyu_redirect('/install/'); }
try { namyu_migrate(); } catch (Throwable $error) { http_response_code(503); $databaseError=$error; $site=require dirname(__DIR__).'/app/config/site.php'; require dirname(__DIR__).'/app/views/install.php'; exit; }
namyu_restore_remembered_login();
$site = namyu_site_config();

ob_start(static function(string $html) use ($path):string{
    if(!str_contains($html,'</head>'))return $html;
    if(in_array($path,['/characters','/admin/characters','/admin/items','/admin/explore'],true)||str_starts_with($path,'/admin/boards/')){
        $html=str_replace('<form method="post"','<form method="post" enctype="multipart/form-data"',$html);
        $html=preg_replace_callback('/<label([^>]*)>이미지 경로<input name="imagePath"([\s\S]*?)><\/label>/',static fn(array $match):string=>'<input type="hidden" name="imagePath"'.$match[2].'><label'.$match[1].'>이미지 파일<input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif"><small>변경하지 않으면 기존 이미지가 유지됩니다.</small></label>',$html)??$html;
        $html=preg_replace_callback('/<label([^>]*)>대표 이미지 경로<input name="thumbnailPath"([\s\S]*?)><\/label>/',static fn(array $match):string=>'<input type="hidden" name="thumbnailPath"'.$match[2].'><label'.$match[1].'>대표 이미지 파일<input type="file" name="thumbnail" accept="image/png,image/jpeg,image/webp,image/gif"><small>변경하지 않으면 기존 이미지가 유지됩니다.</small></label>',$html)??$html;
        if(str_starts_with($path,'/admin/boards/'))$html=preg_replace('/(<select name="displayType">)([\s\S]*?)(<\/select>)/',static fn(array $match):string=>$match[1].$match[2].'<option value="calendar"'.((($GLOBALS['board']['displayType']??'')==='calendar')?' selected':'').'>캘린더 게시판</option>'.$match[3],$html,1)??$html;
    }
    if(str_starts_with($path,'/board/')||str_starts_with($path,'/admin/boards/')){
        $html=str_replace('<input type="file" name="thumbnail" accept="image/png,image/jpeg,image/webp,image/gif">','<input type="file" name="thumbnail" accept="image/png,image/jpeg,image/webp,image/gif"><small>추가 이미지 (최대 5장)</small><input type="file" name="images[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple>',$html);
    }
    if(str_starts_with($path,'/board/')&&isset($GLOBALS['post'])&&is_array($GLOBALS['post'])){
        $images=namyu_post_images((int)($GLOBALS['post']['id']??0));if($images!==[]){$gallery='<section class="board-post-images"><h2>추가 이미지</h2><div>';foreach($images as $image)$gallery.='<a href="'.namyu_escape($image['imagePath']??'').'" target="_blank" rel="noopener"><img src="'.namyu_escape($image['imagePath']??'').'" alt="게시글 첨부 이미지"></a>';$gallery.='</div></section>';$html=str_replace('<footer class="board-post-actions">',$gallery.'<footer class="board-post-actions">',$html);}
    }
    if($path==='/admin/custom-pages'&&isset($GLOBALS['customPages'])&&is_array($GLOBALS['customPages'])){
        $tools='<section class="settings-form"><h2>페이지 복제·이름 변경</h2><p>기존 캔버스 구성은 복제하고, 새 주소는 독립적으로 관리합니다.</p>';foreach($GLOBALS['customPages'] as $page){$key=namyu_escape($page['pageKey']??'');$label=namyu_escape($page['label']??'');$slug=namyu_escape($page['slug']??'');$token=namyu_escape(namyu_csrf_token());$tools.='<details><summary>'.$label.' · /p/'.$slug.'</summary><form method="post" class="field-grid"><input type="hidden" name="csrf_token" value="'.$token.'"><input type="hidden" name="page_key" value="'.$key.'"><label>페이지 이름<input name="label" maxlength="100" required value="'.$label.'"></label><label>주소<input name="slug" maxlength="80" pattern="[a-z0-9][a-z0-9-]{1,78}" required value="'.$slug.'"></label><button name="action" value="rename" type="submit">이름·주소 저장</button><button name="action" value="duplicate" type="submit">이 구성으로 복제</button></form></details>';}$tools.='</section>';$html=str_replace('</main>',$tools.'</main>',$html);
    }
    if($path==='/mypage'&&isset($GLOBALS['user'])&&is_array($GLOBALS['user'])){
        $token=namyu_escape(namyu_csrf_token());$withdraw='<section class="settings-form danger-form"><div><h2>회원 탈퇴</h2><p>탈퇴하면 로그인은 즉시 종료됩니다. 게시글과 댓글은 작성자 정보 없이 유지됩니다.</p></div><form method="post" onsubmit="return confirm(\'정말 탈퇴할까요? 이 작업은 되돌릴 수 없습니다.\')"><input type="hidden" name="csrf_token" value="'.$token.'"><input type="hidden" name="action" value="withdraw"><label>현재 비밀번호<input type="password" name="current_password" required autocomplete="current-password"></label><label>확인 문구<input name="confirmation" required placeholder="회원 탈퇴"></label><button type="submit">회원 탈퇴</button></form></section>';$html=str_replace('</main>',$withdraw.'</main>',$html);
    }
    if($path==='/admin/members'&&isset($GLOBALS['selected'])&&is_array($GLOBALS['selected'])){
        $characters=is_array($GLOBALS['memberCharacters']??null)?$GLOBALS['memberCharacters']:[];$cards='<section class="member-character-summary"><h3>연결된 캐릭터 <span>'.count($characters).'명</span></h3>';
        if($characters===[])$cards.='<p>연결된 캐릭터가 없습니다.</p>';else foreach($characters as $character){$id=(int)($character['id']??0);$image=namyu_escape($character['imagePath']??'');$cards.='<a href="/admin/characters?edit='.$id.'">'.($image!==''?'<img src="'.$image.'" alt="">':'<b>NO IMAGE</b>').'<span><strong>'.namyu_escape($character['name']??'이름 없음').'</strong><small>'.namyu_escape($character['growthStage']??'성장 단계 없음').' · '.namyu_escape($character['status']??'pending').'</small></span><em>관리</em></a>';}
        $cards.='</section>';$html=str_replace('</aside></div></main>',$cards.'</aside></div></main>',$html);
    }
    $links='';
    if($path==='/admin/members')$links.='<link rel="stylesheet" href="/assets/css/admin-member-characters.css">';
    if($path==='/admin/pages')$links.='<link rel="stylesheet" href="/assets/css/page-editor-layout-fix.css"><link rel="stylesheet" href="/assets/css/page-editor-pan.css">';
    if(str_starts_with($path,'/admin'))$links.='<link rel="stylesheet" href="/assets/css/admin-list-filter.css"><script src="/assets/js/admin-list-filter.js" defer></script>';
    if(!str_starts_with($path,'/admin')&&isset($GLOBALS['document'])&&is_array($GLOBALS['document'])){$links.='<link rel="stylesheet" href="/assets/css/mobile-common-menu.css?v=20261013-1"><script src="/assets/js/mobile-common-menu.js?v=20261013-1" defer></script><script src="/assets/js/common-layer-fit.js?v=20261013-1" defer></script>';$seo=is_array($GLOBALS['document']['seo']??null)?$GLOBALS['document']['seo']:[];$description=mb_substr(trim((string)($seo['description']??'')),0,160);if($description!=='')$links.='<meta name="description" content="'.namyu_escape($description).'">';$mobile=$GLOBALS['document']['mobile']??[];if(is_array($mobile)&&($mobile['enabled']??false)===true){$mobileHeight=max(400,min(2400,(int)($mobile['height']??844)));$links.='<style>@media(max-width:720px){.published-page{aspect-ratio:390/'.$mobileHeight.'}}</style>';}}
    if(!str_contains($html,'/assets/css/feature.css'))$links.='<link rel="stylesheet" href="/assets/css/feature.css?v=20261013-1">';
    if(str_starts_with($path,'/admin/boards/'))$links.='<script src="/assets/js/admin-board-calendar.js?v=20261013-1" defer></script>';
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
if (preg_match('#^/board/([a-z0-9][a-z0-9-]{1,78})$#',$path,$boardMatch)===1) { $boardSlug=$boardMatch[1]; $routeBoard=namyu_board_by_slug($boardSlug); if(is_array($routeBoard)&&($routeBoard['displayType']??'')==='calendar'&&empty($_GET['id'])&&empty($_GET['edit'])&&empty($_GET['mode'])){require dirname(__DIR__).'/app/views/board-calendar.php';exit;} require dirname(__DIR__).'/app/views/board.php'; exit; }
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
// 공통 표시 요소는 별도 설정 폼이 아니라 1920×1080 공통 캔버스에서 편집한다.
if ($path === '/admin/header') { namyu_redirect('/admin/pages/?page=common-header'); }
if ($path === '/admin/menus') { require dirname(__DIR__).'/app/views/admin-menus.php'; exit; }
if ($path === '/admin/boards') { require dirname(__DIR__).'/app/views/admin-boards.php'; exit; }
if ($path === '/admin/members') { require dirname(__DIR__).'/app/views/admin-members-v2.php'; exit; }
if ($path === '/admin/characters') { require dirname(__DIR__).'/app/views/admin-characters.php'; exit; }
if ($path === '/admin/world') { require dirname(__DIR__).'/app/views/admin-world.php'; exit; }
if ($path === '/admin/items') { require dirname(__DIR__).'/app/views/admin-items.php'; exit; }
if ($path === '/admin/explore') { require dirname(__DIR__).'/app/views/admin-explore.php'; exit; }
if ($path === '/admin/fishing') { require dirname(__DIR__).'/app/views/admin-fishing-v2.php'; exit; }
if ($path === '/admin/chat') { require dirname(__DIR__).'/app/views/admin-chat.php'; exit; }
if ($path === '/admin/status') { require dirname(__DIR__).'/app/views/admin-status.php'; exit; }
if ($path === '/admin/backup') { require dirname(__DIR__).'/app/views/admin-backup.php'; exit; }
if (preg_match('#^/admin/boards/([1-9][0-9]*)$#',$path,$boardAdminMatch)===1) { $boardAdminId=(int)$boardAdminMatch[1]; require dirname(__DIR__).'/app/views/admin-board.php'; exit; }
if ($path === '/admin/templates') { require dirname(__DIR__).'/app/views/admin-templates.php'; exit; }
if ($path === '/admin/page-revisions') { require dirname(__DIR__).'/app/views/admin-page-revisions.php'; exit; }
if ($path === '/admin/custom-pages') { require dirname(__DIR__).'/app/views/admin-custom-pages.php'; exit; }
if ($path === '/admin/notices') { require dirname(__DIR__).'/app/views/admin-notices.php'; exit; }
if ($path === '/admin/pages') { require dirname(__DIR__).'/app/views/page-editor.php'; exit; }
if ($path === '/admin/upload') { require dirname(__DIR__).'/app/views/image-upload.php'; exit; }
if ($path === '/media') { require dirname(__DIR__).'/app/views/media.php'; exit; }
if (preg_match('#^/p/([a-z0-9][a-z0-9-]{1,78})$#',$path,$customMatch)===1) { $pageKey='custom-'.$customMatch[1]; if(array_key_exists($pageKey,namyu_editable_pages())){require dirname(__DIR__).'/app/views/editable-public.php';exit;} }
if ($path !== '/') { http_response_code(404); require dirname(__DIR__).'/app/views/not-found.php'; exit; }
$pageKey='intro'; require dirname(__DIR__).'/app/views/editable-public.php';
