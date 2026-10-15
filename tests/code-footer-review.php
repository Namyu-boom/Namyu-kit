<?php
require '/var/www/app/bootstrap.php';
function check_code_footer(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$code = ['html' => '<div id="widget">안녕</div>', 'css' => 'body{background:red}', 'js' => 'document.body.dataset.ran="yes"'];
$doc = namyu_validate_page_document(['canvas'=>['width'=>1920,'height'=>1080], 'blocks'=>[['id'=>'code-one','type'=>'code','link'=>'/admin','code'=>$code,'zIndex'=>7]]]);
check_code_footer($doc['blocks'][0]['code'] === $code, 'Code did not roundtrip');
check_code_footer($doc['blocks'][0]['link'] === '', 'Code frame must not be wrapped in a link');
check_code_footer($doc['blocks'][0]['zIndex'] === 7, 'Code block lost z-index');
$frame = namyu_code_frame_html($doc['blocks'][0]);
check_code_footer(str_contains($frame, 'sandbox="allow-scripts"') && !str_contains($frame, 'allow-same-origin'), 'Unsafe sandbox');
check_code_footer(!str_contains($frame, '<div id='), 'Code leaked into parent markup');
$doc['blocks'][0]['code']['html'] = str_repeat('한', 20000);
$limited = namyu_validate_page_document($doc);
check_code_footer($limited === null, 'Oversized code must be rejected instead of silently truncated');
$doc['blocks'][0]['code']['html'] = str_repeat('한', 5000);
$limited = namyu_validate_page_document($doc);
check_code_footer($limited['blocks'][0]['code']['html'] === $doc['blocks'][0]['code']['html'], 'Valid Unicode code was truncated');
$footer = ['mode'=>'free','canvas'=>['width'=>1920,'height'=>1080],'blocks'=>[
    ['id'=>'notice','type'=>'text','content'=>'Notice','x'=>56,'y'=>944,'width'=>780,'height'=>48],
    ['id'=>'links','type'=>'text','content'=>'Links','x'=>1450,'y'=>944,'width'=>400,'height'=>48],
], 'mobile'=>['enabled'=>true,'height'=>1080,'blocks'=>[
    'notice'=>['x'=>20,'y'=>700,'width'=>350,'height'=>40],
    'links'=>['x'=>20,'y'=>756,'width'=>350,'height'=>40],
]]];
$compact = namyu_compact_footer_document($footer);
check_code_footer($compact['canvas']['height'] === 48.0, 'Footer retained full canvas height');
check_code_footer($compact['blocks'][0]['y'] === 0.0, 'Footer retained empty leading space');
check_code_footer($compact['mobile']['height'] === 96.0 && $compact['mobile']['blocks']['links']['y'] === 56.0, 'Mobile footer crop wrong');
check_code_footer(str_contains(namyu_device_layout_css($compact, '#footer-block-'), '390/96'), 'Mobile footer min-height resurrected');
check_code_footer($footer['blocks'][0]['y'] === 944, 'Footer source was mutated');
echo "Code serialization, sandbox markup and desktop/mobile footer bounds passed\n";
