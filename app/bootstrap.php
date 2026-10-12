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
function namyu_data_path(string $file=''): string { $base=dirname(__DIR__).DIRECTORY_SEPARATOR.'data'; return $file===''?$base:$base.DIRECTORY_SEPARATOR.$file; }
function namyu_site_config(): array { $defaults=require __DIR__.'/config/site.php'; $path=namyu_data_path('site.json'); if(!is_file($path)||!is_readable($path)) return $defaults; $saved=json_decode((string)file_get_contents($path),true); return is_array($saved)?array_replace_recursive($defaults,$saved):$defaults; }
function namyu_save_site_config(array $config): bool { $dir=namyu_data_path(); if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir)) return false; $json=json_encode($config,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); if($json===false)return false; $tmp=namyu_data_path('site.json.tmp'); if(file_put_contents($tmp,$json.PHP_EOL,LOCK_EX)===false)return false; return rename($tmp,namyu_data_path('site.json')); }
function namyu_media_path(string $file): ?string { if(preg_match('/^[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$/',$file)!==1)return null; return namyu_data_path('uploads'.DIRECTORY_SEPARATOR.$file); }
function namyu_csrf_token(): string { if(!isset($_SESSION['csrf_token'])||!is_string($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32)); return $_SESSION['csrf_token']; }
function namyu_verify_csrf(): bool { $value=$_POST['csrf_token']??''; return is_string($value)&&hash_equals(namyu_csrf_token(),$value); }
function namyu_admin_password(): string { $value=getenv('NAMYU_ADMIN_PASSWORD'); return is_string($value)?$value:''; }
function namyu_is_admin(): bool { return ($_SESSION['is_admin']??false)===true; }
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
        'image'=>(string)($character['image']??''),
    ];
}
function namyu_redirect(string $path): never { header('Location: '.$path,true,303); exit; }
function namyu_security_headers(string $nonce): void { header("Content-Security-Policy: default-src 'self'; style-src 'self' 'nonce-{$nonce}'; img-src 'self' data:; font-src 'self'; script-src 'self'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'"); header('Referrer-Policy: strict-origin-when-cross-origin'); header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Permissions-Policy: camera=(), microphone=(), geolocation=()'); }

function namyu_editable_pages(): array
{
    return [
        'intro'=>['label'=>'인트로','path'=>'/'], 'home'=>['label'=>'홈','path'=>'/home'], 'guide'=>['label'=>'이용 안내','path'=>'/guide'],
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

function namyu_page_key(string $key): string
{
    return array_key_exists($key,namyu_editable_pages())?$key:'home';
}

function namyu_default_page_document(string $key='home'): array
{
    $key=namyu_page_key($key); $label=namyu_editable_pages()[$key]['label'];
    return ['version'=>1,'pageKey'=>$key,'mode'=>'free','canvas'=>['width'=>1920,'height'=>1080,'background'=>'#09090c','overflow'=>'visible'],'blocks'=>[
        ['id'=>'page-label','type'=>'text','content'=>$label,'x'=>90,'y'=>55,'width'=>500,'height'=>60,'zIndex'=>4,'style'=>['fontSize'=>18,'color'=>'#816d8e','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'welcome-title','type'=>'text','content'=>'우리의 작은 세계에 어서 오세요.','x'=>90,'y'=>100,'width'=>520,'height'=>140,'zIndex'=>2,'style'=>['fontSize'=>54,'color'=>'#403747','background'=>'transparent','borderRadius'=>0]],
        ['id'=>'welcome-card','type'=>'card','content'=>'캐릭터와 이야기를 만들고 함께 탐색해 보세요.','x'=>420,'y'=>260,'width'=>390,'height'=>190,'zIndex'=>3,'style'=>['fontSize'=>18,'color'=>'#403747','background'=>'#fffdfd','borderRadius'=>28]],
        ['id'=>'accent-shape','type'=>'shape','content'=>'✦','x'=>720,'y'=>90,'width'=>190,'height'=>190,'zIndex'=>1,'style'=>['fontSize'=>62,'color'=>'#ffffff','background'=>'#816d8e','borderRadius'=>95]],
    ]];
}

function namyu_page_document(string $key='home'): array
{
    $key=namyu_page_key($key); $path=namyu_data_path('page-'.$key.'.json'); if(!is_file($path)||!is_readable($path))return namyu_default_page_document($key);
    $decoded=json_decode((string)file_get_contents($path),true); return is_array($decoded)?$decoded:namyu_default_page_document($key);
}

function namyu_validate_page_document(mixed $input, string $key='home'): ?array
{
    if(!is_array($input)||!isset($input['blocks'])||!is_array($input['blocks']))return null;
    $allowedTypes=['text','card','button','image','board','shape','profile','calendar','icon']; $blocks=[];
    foreach(array_slice($input['blocks'],0,150) as $block){
        if(!is_array($block)||!in_array($block['type']??'',$allowedTypes,true))continue;
        $style=is_array($block['style']??null)?$block['style']:[];
        $effect=is_array($block['effect']??null)?$block['effect']:[]; $effectName=in_array($effect['name']??'',['fade','slide-up','slide-down','slide-left','slide-right','float','pulse'],true)?$effect['name']:'none';
        $hover=is_array($block['hover']??null)?$block['hover']:[]; $hoverName=in_array($hover['name']??'',['lift','scale','rotate','glow','color'],true)?$hover['name']:'none';
        $source=''; if(($block['type']??'')==='image'&&preg_match('#^/media\?file=[a-f0-9]{32}\.(?:png|jpe?g|webp|gif)$#',(string)($block['source']??''))===1)$source=(string)$block['source'];
        $defaultFont=($block['type']??'')==='text'?'display':'body'; $fontFamily=in_array($style['fontFamily']??'',['body','ui','display','nexon','score','kopub'],true)?$style['fontFamily']:$defaultFont;
        $blocks[]=['id'=>preg_replace('/[^a-zA-Z0-9_-]/','',(string)($block['id']??''))?:bin2hex(random_bytes(6)),'type'=>$block['type'],'content'=>mb_substr((string)($block['content']??''),0,500),'link'=>namyu_safe_link($block['link']??''),'source'=>$source,'effect'=>['name'=>$effectName,'duration'=>max(100,min(30000,(int)($effect['duration']??700))),'delay'=>max(0,min(30000,(int)($effect['delay']??0))),'distance'=>max(0,min(500,(int)($effect['distance']??30))),'iteration'=>($effect['iteration']??'')==='infinite'?'infinite':'once'],'hover'=>['name'=>$hoverName,'duration'=>max(50,min(5000,(int)($hover['duration']??220))),'distance'=>max(0,min(100,(int)($hover['distance']??8))),'color'=>namyu_color($hover['color']??'','#ffffff'),'background'=>namyu_color($hover['background']??'','#816d8e')],'x'=>max(-2000,min(4000,(int)($block['x']??0))),'y'=>max(-2000,min(8000,(int)($block['y']??0))),'width'=>max(40,min(2000,(int)($block['width']??200))),'height'=>max(40,min(2000,(int)($block['height']??100))),'zIndex'=>max(-100,min(1000,(int)($block['zIndex']??1))),'style'=>['fontSize'=>max(10,min(160,(int)($style['fontSize']??18))),'fontFamily'=>$fontFamily,'color'=>namyu_color($style['color']??'','#403747'),'background'=>($style['background']??'')==='transparent'?'transparent':namyu_color($style['background']??'','#ffffff'),'borderRadius'=>max(0,min(200,(int)($style['borderRadius']??16)))]];
    }
    $canvas=is_array($input['canvas']??null)?$input['canvas']:[];
    $canvasEffect=in_array($canvas['effect']??'',['rain','stars'],true)?$canvas['effect']:'none';
    return ['version'=>1,'pageKey'=>namyu_page_key($key),'mode'=>($input['mode']??'')==='free'?'free':'flow','canvas'=>['width'=>max(720,min(2560,(int)($canvas['width']??1100))),'height'=>max(400,min(6000,(int)($canvas['height']??720))),'background'=>namyu_color($canvas['background']??'','#f0e9f5'),'overflow'=>($canvas['overflow']??'')==='hidden'?'hidden':'visible','effect'=>$canvasEffect],'blocks'=>$blocks];
}

function namyu_save_page_document(string $key, array $document): bool
{
    $dir=namyu_data_path(); if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))return false;
    $json=json_encode($document,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); if($json===false)return false;
    $key=namyu_page_key($key); $tmp=namyu_data_path('page-'.$key.'.json.tmp'); if(file_put_contents($tmp,$json.PHP_EOL,LOCK_EX)===false)return false; return rename($tmp,namyu_data_path('page-'.$key.'.json'));
}
