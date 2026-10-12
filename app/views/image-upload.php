<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=UTF-8');
if(!namyu_is_admin()){http_response_code(403);echo json_encode(['ok'=>false,'message'=>'권한이 없습니다.']);exit;}
if(!namyu_verify_csrf()){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'요청이 만료되었습니다.']);exit;}
$upload=$_FILES['image']??null;
if(!is_array($upload)||($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($upload['size']??0)>5*1024*1024){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'5MB 이하 이미지를 선택해 주세요.']);exit;}
$tmp=(string)$upload['tmp_name']; $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp); $extensions=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif'];
[$width,$height]=getimagesize($tmp)?:[0,0];
if(!isset($extensions[$mime])||$width<1||$height<1){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'PNG, JPEG, WebP, GIF만 사용할 수 있습니다.']);exit;}
if($width>4096||$height>4096){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'이미지 해상도는 4096×4096 이하만 사용할 수 있습니다.']);exit;}
$directory=namyu_data_path('uploads'); if(!is_dir($directory)&&!mkdir($directory,0750,true)&&!is_dir($directory)){http_response_code(500);echo json_encode(['ok'=>false]);exit;}
$name=bin2hex(random_bytes(16)).'.'.$extensions[$mime]; if(!move_uploaded_file($tmp,$directory.DIRECTORY_SEPARATOR.$name)){http_response_code(500);echo json_encode(['ok'=>false]);exit;}
namyu_audit('upload.image','media',$name,(string)$upload['size']);
echo json_encode(['ok'=>true,'url'=>'/media?file='.$name],JSON_UNESCAPED_SLASHES); exit;
