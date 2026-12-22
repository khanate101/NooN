<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/config/bootstrap.php';
$name=trim($argv[1]??'');$phone=trim($argv[2]??'');$password=(string)($argv[3]??'');
if($name===''||$phone===''||strlen($password)<12){fwrite(STDERR,"Usage: php scripts/create_admin.php \"Name\" \"Phone\" \"PasswordAtLeast12Chars\"\n");exit(1);}
$q=db()->prepare("INSERT INTO users(name,phone,password_hash,role,is_active) VALUES(?,?,?,?,1) ON DUPLICATE KEY UPDATE name=VALUES(name),password_hash=VALUES(password_hash),role='admin',is_active=1");
$q->execute([$name,$phone,password_hash($password,PASSWORD_DEFAULT),'admin']);
echo "Admin account created/updated.\n";
