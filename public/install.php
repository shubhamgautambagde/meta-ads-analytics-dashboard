<?php
declare(strict_types=1);
/* One-time installer. Creates config.php + MySQL schema + first admin.
   Locked automatically once config.php exists. Delete this file after use. */
$root=dirname(__DIR__); $err=''; $done=false;
if(is_file($root.'/config.php')){ http_response_code(403); exit('Installer locked: config.php already exists. Delete public/install.php.'); }
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if(version_compare(PHP_VERSION,'8.1','<')) throw new RuntimeException('PHP 8.1+ required (8.3+ recommended).');
        if(!extension_loaded('pdo_mysql')) throw new RuntimeException('pdo_mysql extension missing.');
        $host=trim((string)$_POST['host']); $port=(int)$_POST['port']; $dbn=trim((string)$_POST['database']);
        $user=trim((string)$_POST['username']); $pass=(string)$_POST['password'];
        $adminName=trim((string)$_POST['admin_name']); $adminEmail=strtolower(trim((string)$_POST['admin_email']));
        $adminPass=(string)$_POST['admin_password'];
        if(!preg_match('/^[A-Za-z0-9_]+$/',$dbn)) throw new RuntimeException('Invalid database name.');
        if(!filter_var($adminEmail,FILTER_VALIDATE_EMAIL)||strlen($adminPass)<10) throw new RuntimeException('Admin email invalid or password under 10 chars.');
        $pdo=new PDO("mysql:host=$host;port=$port;dbname=$dbn;charset=utf8mb4",$user,$pass,
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
        $sql=file_get_contents($root.'/database/schema.sql');
        foreach(array_filter(array_map('trim',explode(";\n",$sql))) as $stmt) $pdo->exec($stmt);
        $st=$pdo->prepare('SELECT id FROM users WHERE email=?'); $st->execute([$adminEmail]);
        if(!$st->fetch()) $pdo->prepare('INSERT INTO users(name,email,password_hash,role,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$adminName,$adminEmail,password_hash($adminPass,PASSWORD_DEFAULT),'admin']);
        $cfg="<?php\nreturn ".var_export(['driver'=>'mysql','host'=>$host,'port'=>$port,'database'=>$dbn,'username'=>$user,'password'=>$pass],true).";\n";
        if(file_put_contents($root.'/config.php',$cfg)===false) throw new RuntimeException('Could not write config.php — check permissions.');
        $done=true;
    }catch(Throwable $e){ $err=$e->getMessage(); }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install — Meta Ads Analytics Dashboard</title><link rel="stylesheet" href="assets/style.css"></head><body><main class="wrap">
<h1>Install</h1>
<?php if($done): ?><div class="flash">Installed. Now <b>delete public/install.php</b>, then <a href="index.php?page=login">log in</a> as admin.</div>
<?php else: if($err) echo '<div class="flash err">'.htmlspecialchars($err,ENT_QUOTES,'UTF-8').'</div>'; ?>
<p>Create an empty MySQL 8 database + least-privilege user first. PHP <?=PHP_VERSION?> · pdo_mysql: <?=extension_loaded('pdo_mysql')?'yes':'NO'?> · pdo_sqlite (demo): <?=extension_loaded('pdo_sqlite')?'yes':'no'?></p>
<form method="post" class="form">
<label>DB host <input name="host" value="127.0.0.1" required></label>
<label>DB port <input name="port" value="3306" required></label>
<label>Database <input name="database" required></label>
<label>DB username <input name="username" required></label>
<label>DB password <input name="password" type="password"></label>
<label>Admin name <input name="admin_name" required></label>
<label>Admin email <input name="admin_email" type="email" required></label>
<label>Admin password (10+ chars) <input name="admin_password" type="password" required minlength="10"></label>
<button class="btn">Install</button></form><?php endif; ?>
</main></body></html>
