<?php

function namyu_install_site(array $config, string $username, string $email, string $password): void
{
    if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 10 || strlen($password) > 72) throw new RuntimeException('Invalid installation account');
    if (namyu_db_configured() || namyu_is_install_locked()) throw new RuntimeException('Installation is locked');
    $mutex = fopen(namyu_data_path('installing.lock'), 'c');
    if ($mutex === false) throw new RuntimeException('Cannot open installation lock');
    if (!flock($mutex, LOCK_EX | LOCK_NB)) {
        fclose($mutex);
        throw new RuntimeException('Installation is already running');
    }
    $db = null;
    $configCreated = false;
    $lockCreated = false;
    try {
        if (namyu_db_configured() || namyu_is_install_locked()) throw new RuntimeException('Installation is locked');
        $db = namyu_connect($config);
        if ($db->query("SHOW TABLES LIKE 'users'")->fetchColumn() && (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            throw new RuntimeException('Existing user database cannot be installed over');
        }
        $GLOBALS['namyu_install_connection'] = $db;
        namyu_migrate();
        $db->beginTransaction();
        $db->prepare('INSERT INTO users(username,email,display_name,password_hash,role,active) VALUES (?,?,?,?,"owner",1)')->execute([$username, $email, '관리자', password_hash($password, PASSWORD_DEFAULT)]);
        $contents = "<?php\ndeclare(strict_types=1);\nreturn " . var_export($config, true) . ";\n";
        $file = fopen(namyu_data_path('database.php'), 'x');
        if ($file === false) throw new RuntimeException('Cannot create database configuration');
        $configCreated = true;
        try {
            if (fwrite($file, $contents) !== strlen($contents)) throw new RuntimeException('Cannot write complete database configuration');
            fflush($file);
        } finally { fclose($file); }
        chmod(namyu_data_path('database.php'), 0600);
        $lockCreated = true;
        namyu_write_install_lock();
        $db->commit();
    } catch (Throwable $error) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        if ($configCreated) unlink(namyu_data_path('database.php'));
        if ($lockCreated && is_file(namyu_install_lock_path())) unlink(namyu_install_lock_path());
        throw $error;
    } finally {
        unset($GLOBALS['namyu_install_connection']);
        flock($mutex, LOCK_UN);
        fclose($mutex);
    }
}
