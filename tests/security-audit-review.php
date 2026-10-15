<?php
require '/var/www/app/bootstrap.php';
function audit_expect(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$config=namyu_db_config();
$root=new PDO('mysql:host='.$config['host'].';port='.$config['port'].';charset=utf8mb4','root',getenv('NAMYU_REVIEW_ROOT_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='namyu_audit_'.bin2hex(random_bytes(6));
$created=false;
try {
    audit_expect(preg_match('/^namyu_audit_[a-f0-9]{12}$/',$name)===1,'Invalid audit DB');
    $root->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4');$created=true;
    putenv('NAMYU_DB_NAME='.$name);putenv('NAMYU_DB_USER=root');putenv('NAMYU_DB_PASSWORD='.getenv('NAMYU_REVIEW_ROOT_PASSWORD'));
    namyu_migrate();$db=namyu_db();
    $id=namyu_create_user(['username'=>'audit_member','email'=>'audit@example.test','displayName'=>'Audit','password'=>'original-password']);
    audit_expect(is_int($id),'Cannot create audit member');
    audit_expect(namyu_create_user(['username'=>'too_long','email'=>'long@example.test','displayName'=>'Long','password'=>str_repeat('한',25)])===null,'Registration accepts bcrypt-truncated password');
    $_SESSION=['user_id'=>$id];
    audit_expect(namyu_current_user()!==null,'Cannot establish session fingerprint');
    $oldSession=$_SESSION;
    $token=namyu_issue_password_reset($id);
    audit_expect(!namyu_complete_password_reset($token,'한글셋'),'Password reset uses byte count as character minimum');
    $db->prepare('INSERT INTO remember_tokens(selector,user_id,token_hash,expires_at) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 1 DAY))')->execute([str_repeat('a',24),$id,hash('sha256','remember-token')]);
    audit_expect(!namyu_change_password($id,'wrong-password','replacement-password'),'Wrong current password accepted');
    audit_expect(!namyu_change_password($id,'original-password',str_repeat('x',73)),'Password change silently truncates');
    audit_expect(namyu_change_password($id,'original-password','replacement-password'),'Valid password change failed');
    audit_expect((int)$db->query('SELECT COUNT(*) FROM remember_tokens WHERE user_id='.$id)->fetchColumn()===0,'Old remember token survives password change');
    audit_expect(!namyu_complete_password_reset($token,'reset-after-change'),'Old reset token survives password change');
    audit_expect(namyu_current_user()!==null,'Current session unexpectedly lost after own password change');
    $_SESSION=$oldSession;
    audit_expect(namyu_current_user()===null,'Old authenticated session survives password change');
    audit_expect(namyu_authenticate_user('AUDIT_MEMBER','replacement-password')!==null,'Indexed username login failed');
    audit_expect(namyu_authenticate_user('audit@example.test','replacement-password')!==null,'Indexed email login failed');
    $owner=namyu_create_user(['username'=>'audit_owner','email'=>'audit-owner@example.test','displayName'=>'Owner','password'=>'owner-password'],'owner');
    audit_expect(!namyu_update_user($owner,['role'=>'member','active'=>'1'],true),'Last owner can be demoted');
    audit_expect(!namyu_update_user($owner,['role'=>'owner'],true),'Last owner can be disabled');
    $secondOwner=namyu_create_user(['username'=>'audit_owner_two','email'=>'audit-owner-two@example.test','displayName'=>'Owner Two','password'=>'owner-password'],'owner');
    audit_expect(namyu_update_user($secondOwner,['role'=>'member','active'=>'1'],true),'Demotion with another active owner rejected');
    audit_expect(!namyu_update_user($owner,['role'=>'member','active'=>'1'],true),'Last owner protection lost after demotion');
    audit_expect(namyu_update_user($id,['displayName'=>'Updated','role'=>'owner'],false),'Member profile update failed');
    audit_expect(namyu_user($id)['role']==='member','Member profile changes role');
    $db->exec('RENAME TABLE fish_entries TO audit_fish_entries');
    try { namyu_used_media_files();throw new LogicException('Incomplete media scan accepted'); }
    catch(RuntimeException $expected) { audit_expect(str_contains($expected->getMessage(),'cleanup stopped'),'Unexpected media scan failure'); }
    finally { $db->exec('RENAME TABLE audit_fish_entries TO fish_entries'); }
    $databaseError=new RuntimeException('Simulated DB outage');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=[];
    ob_start();require '/var/www/app/views/account/install.php';$html=ob_get_clean();
    audit_expect(http_response_code()===403,'DB error unlocks existing installer');
    audit_expect(!str_contains($html,'name="db_password"'),'DB outage exposes reinstallation form');
    echo "Security audit passed: installation outage lock, password byte limits, remember/reset revocation, stale sessions, indexed login\n";
} finally { if($created)$root->exec('DROP DATABASE `'.$name.'`'); }
