<?php
declare(strict_types=1);
use Inklet\Core\Database;
use Inklet\Core\Security;
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/bootstrap.php';
Security::assertKeyConfigured();
$email=$argv[1]??'';$password=$argv[2]??'';
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12){fwrite(STDERR,"Usage: php bin/create-admin.php email password (min. 12 chars)\n");exit(1);}
$pdo=Database::connection();$pdo->beginTransaction();
try {
    $q=$pdo->prepare('INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,?,?)');
    $q->execute([strtolower($email),password_hash($password,PASSWORD_DEFAULT),'active',1,time()]);
    $userId=(int)$pdo->lastInsertId();$now=time();$title='Admin Blog';
    $profile=$pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)');
    $profile->execute([$userId,unique_username((string)strstr($email,'@',true),$pdo)]);
    $blog=$pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)');
    $blog->execute([$userId,$title,unique_slug($title,$pdo),$now]);
    $pdo->commit();
} catch (Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    throw $e;
}
echo "Admin account created.\n";