<?php
// $releaseFiles is supplied from the checked ZIP by the Python launcher.
$taskRoot=sys_get_temp_dir().'/namyu-release-'.bin2hex(random_bytes(6));
$paths=[];$directories=[$taskRoot,$taskRoot.'/data'];
mkdir($taskRoot);mkdir($taskRoot.'/data');
$dbName='namyu_install_'.bin2hex(random_bytes(6));$created=false;$root=null;
try {
    foreach ($releaseFiles as $relative=>$encoded) {
        if (basename($relative)==='globals.properties') continue;
        if (!preg_match('#^(?:app|public)/#',$relative) || str_contains($relative,'..')) throw new RuntimeException('Unsafe fixture path');
        $target=$taskRoot.'/'.$relative;
        if (!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
        for($directory=dirname($target);$directory!==$taskRoot;$directory=dirname($directory)) $directories[]=$directory;
        file_put_contents($target,base64_decode($encoded,true));$paths[]=$target;
    }
    $host=getenv('NAMYU_DB_HOST');$port=getenv('NAMYU_DB_PORT')?:3306;$password=getenv('NAMYU_REVIEW_ROOT_PASSWORD');
    $root=new PDO('mysql:host='.$host.';port='.$port.';charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    if(!preg_match('/^namyu_install_[a-f0-9]{12}$/',$dbName))throw new RuntimeException('Invalid temporary DB');
    $root->exec('CREATE DATABASE `'.$dbName.'` CHARACTER SET utf8mb4');$created=true;
    foreach(['NAMYU_DB_HOST','NAMYU_DB_PORT','NAMYU_DB_NAME','NAMYU_DB_USER','NAMYU_DB_PASSWORD'] as $name) putenv($name);
    require $taskRoot.'/app/bootstrap.php';
    $config=['host'=>$host,'port'=>$port,'database'=>$dbName,'username'=>'root','password'=>$password];
    $mutex=fopen(namyu_data_path('installing.lock'),'c');flock($mutex,LOCK_EX);
    try {namyu_install_site($config,'release_owner','owner@example.test','release-only-password');throw new LogicException('Concurrent installer accepted');}
    catch(RuntimeException $expected) {if(is_file(namyu_data_path('database.php')))throw new LogicException('Concurrent install wrote configuration');}
    flock($mutex,LOCK_UN);fclose($mutex);
    $connection=namyu_connect($config);
    $connection->exec('CREATE TABLE users(id INT PRIMARY KEY)');$connection->exec('INSERT INTO users VALUES (1)');
    try {namyu_install_site($config,'release_owner','owner@example.test','release-only-password');throw new LogicException('Existing DB accepted');}
    catch(RuntimeException $expected) {if(is_file(namyu_data_path('database.php')))throw new LogicException('Existing DB installation wrote configuration');}
    $connection->exec('DROP TABLE users');
    mkdir(namyu_install_lock_path());
    set_error_handler(static function(): never { throw new RuntimeException('Simulated installation persistence failure'); });
    try {namyu_install_site($config,'release_owner','owner@example.test','release-only-password');throw new LogicException('Failed lock persistence accepted');}
    catch(RuntimeException $expected) {
        if(is_file(namyu_data_path('database.php')))throw new LogicException('Failed install left configuration');
        if((int)$connection->query('SELECT COUNT(*) FROM users')->fetchColumn()!==0)throw new LogicException('Failed install left owner account');
    } finally {restore_error_handler();rmdir(namyu_install_lock_path());}
    namyu_install_site($config,'release_owner','owner@example.test','release-only-password');
    if(!namyu_is_install_locked() || !namyu_db_configured())throw new LogicException('Fresh install did not persist locks/config');
    $user=namyu_authenticate_user('release_owner','release-only-password');
    if(!$user || $user['role']!=='owner')throw new LogicException('Owner cannot authenticate');
    if((int)namyu_db()->query('SELECT COUNT(*) FROM users')->fetchColumn()!==1)throw new LogicException('Release seeded unexpected users');
    $hash=$user['passwordHash'];
    try {namyu_install_site($config,'release_owner','owner@example.test','replacement-password');throw new LogicException('Repeated installer accepted');}
    catch(RuntimeException $expected) {if(namyu_user((int)$user['id'])['passwordHash']!==$hash)throw new LogicException('Repeated install changed owner');}
    foreach(['home','intro','guide','board-list','common-footer'] as $key) if(!is_array(namyu_page_document($key)))throw new LogicException('Missing default document');
    echo "Clean release installation passed: one owner, authentication, configuration/lock, defaults, failed-install rollback/retry, concurrency lock, existing-user DB rejection, repeated install rejection\n";
} finally {
    if($created)$root->exec('DROP DATABASE `'.$dbName.'`');
    foreach(['database.php','installed.lock','installing.lock'] as $file) { $target=$taskRoot.'/data/'.$file;if(is_file($target))unlink($target); }
    foreach($paths as $path)unlink($path);
    $directories=array_unique($directories);usort($directories,static fn($a,$b)=>strlen($b)<=>strlen($a));
    foreach($directories as $directory)if(is_dir($directory))rmdir($directory);
}
