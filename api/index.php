<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once dirname(__DIR__) . '/app/Services/MapsService.php';

function bearer(): ?string {
    $h=$_SERVER['HTTP_AUTHORIZATION']??'';
    return preg_match('/Bearer\\s+(.+)/i',$h,$m)?trim($m[1]):null;
}
function current_user(): ?array {
    $token=bearer(); if(!$token)return null;
    $q=db()->prepare("SELECT u.id,u.name,u.phone,u.email,u.role FROM auth_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>NOW() AND u.is_active=1");
    $q->execute([hash('sha256',$token)]); return $q->fetch()?:null;
}
function require_user(array $roles=[]): array {
    $u=current_user(); if(!$u)respond(['error'=>'يلزم تسجيل الدخول'],401);
    if($roles && !in_array($u['role'],$roles,true))respond(['error'=>'ليس لديك صلاحية لتنفيذ العملية'],403);
    return $u;
}
function issue_session(int $id): string {
    $token=bin2hex(random_bytes(32));
    $q=db()->prepare("INSERT INTO auth_sessions(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))");
    $q->execute([$id,hash('sha256',$token)]); return $token;
}
function order_payload(int $id): array {
    $q=db()->prepare("SELECT o.*,u.name customer_name,u.phone customer_phone,d.name driver_name FROM orders o JOIN users u ON u.id=o.customer_id LEFT JOIN users d ON d.id=o.driver_id WHERE o.id=?");
    $q->execute([$id]); $o=$q->fetch(); if(!$o)return [];
    $q=db()->prepare("SELECT product_name,variant_name,qty,unit_price,line_total FROM order_items WHERE order_id=?");$q->execute([$id]);$o['items']=$q->fetchAll();return $o;
}

function normalize_sa_phone(string $value): string {
    $phone=preg_replace('/\\D/','',$value)??'';
    if(str_starts_with($phone,'00'))$phone=substr($phone,2);
    if(str_starts_with($phone,'0'))$phone='966'.substr($phone,1);
    elseif(str_starts_with($phone,'5'))$phone='966'.$phone;
    return $phone;
}
function require_whatsapp_bridge(): void {
    $expected=envv('WHATSAPP_BRIDGE_TOKEN','');
    $header=$_SERVER['HTTP_AUTHORIZATION']??'';
    $provided=preg_match('/Bearer\\s+(.+)/i',$header,$m)?trim($m[1]):'';
    if(strlen($expected)<32 || !$provided || !hash_equals($expected,$provided)) {
        respond(['error'=>'غير مصرح لخدمة واتساب'],401);
    }
}

$path=trim(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)??'/','/');
$method=$_SERVER['REQUEST_METHOD'];
try {
 if($path==='api/health')respond(['ok'=>true,'service'=>'NooN API','time'=>date(DATE_ATOM)]);

 if($path==='api/auth/phone/request'&&$method==='POST'){
  $d=input_json();$phone=normalize_sa_phone((string)($d['phone']??''));
  if(!preg_match('/^9665[0-9]{8}$/',$phone))respond(['error'=>'أدخل رقم جوال سعودي صحيحاً يبدأ بـ 05 أو 9665'],422);
  $secret=envv('APP_KEY','');
  if(strlen($secret)<32)respond(['error'=>'إعداد APP_KEY غير مكتمل على الخادم'],503);
  $ip=substr((string)($_SERVER['REMOTE_ADDR']??''),0,45);
  $q=db()->prepare("SELECT COUNT(*) FROM phone_verification_requests WHERE phone=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)");
  $q->execute([$phone]);if((int)$q->fetchColumn()>=5)respond(['error'=>'تجاوزت عدد طلبات الرمز. حاول بعد ساعة.'],429);
  $q=db()->prepare("SELECT COUNT(*) FROM phone_verification_requests WHERE ip_address=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)");
  $q->execute([$ip]);if((int)$q->fetchColumn()>=60)respond(['error'=>'تم تجاوز حد طلبات التحقق من هذا الاتصال. حاول لاحقاً.'],429);
  $q=db()->prepare("SELECT created_at FROM phone_verification_requests WHERE phone=? ORDER BY id DESC LIMIT 1");$q->execute([$phone]);$last=$q->fetchColumn();
  if($last && strtotime((string)$last)>time()-60)respond(['error'=>'انتظر دقيقة قبل طلب رمز جديد'],429);
  $q=db()->prepare("SELECT id FROM users WHERE phone=? LIMIT 1");$q->execute([$phone]);
  if($q->fetchColumn())respond(['error'=>'هذا الرقم مسجل مسبقاً. سجّل الدخول بدلاً من إنشاء حساب جديد.'],409);
  $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
  $pdo=db();$pdo->beginTransaction();
  try{
   $pdo->prepare("DELETE FROM whatsapp_outbox WHERE phone=? AND status='pending'")->execute([$phone]);
   $pdo->prepare("INSERT INTO phone_verifications(phone,code_hash,expires_at,attempts,verified_at,created_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 5 MINUTE),0,NULL,NOW()) ON DUPLICATE KEY UPDATE code_hash=VALUES(code_hash),expires_at=VALUES(expires_at),attempts=0,verified_at=NULL,created_at=NOW()")
       ->execute([$phone,hash_hmac('sha256',$code,$secret)]);
   $pdo->prepare("INSERT INTO whatsapp_outbox(phone,message) VALUES(?,?)")
       ->execute([$phone,"رمز التحقق الخاص بحسابك في نُون هو: ".$code."\nصالح لمدة 5 دقائق. لا تشاركه مع أي شخص."]);
   $pdo->prepare("INSERT INTO phone_verification_requests(phone,ip_address) VALUES(?,?)")->execute([$phone,$ip?:null]);
   $pdo->prepare("DELETE FROM phone_verification_requests WHERE created_at<DATE_SUB(NOW(),INTERVAL 7 DAY)")->execute();
   $pdo->commit();
  }catch(Throwable $e){$pdo->rollBack();throw $e;}
  respond(['ok'=>true,'message'=>'تم تجهيز طلب إرسال الرمز. سيصلك عبر واتساب إذا كان جسر الهاتف متصلاً.'],202);
 }
 if($path==='api/auth/phone/verify'&&$method==='POST'){
  $d=input_json();$phone=normalize_sa_phone((string)($d['phone']??''));$code=trim((string)($d['code']??''));
  if(!preg_match('/^9665[0-9]{8}$/',$phone)||!preg_match('/^[0-9]{6}$/',$code))respond(['error'=>'رقم الجوال أو رمز التحقق غير صحيح'],422);
  $secret=envv('APP_KEY','');$q=db()->prepare("SELECT code_hash,attempts FROM phone_verifications WHERE phone=? AND expires_at>NOW() AND verified_at IS NULL");
  $q->execute([$phone]);$row=$q->fetch();
  if(!$row||(int)$row['attempts']>=5)respond(['error'=>'انتهت صلاحية الرمز أو تجاوزت عدد المحاولات. اطلب رمزاً جديداً.'],422);
  $hash=hash_hmac('sha256',$code,$secret);
  if(!hash_equals((string)$row['code_hash'],$hash)){
   db()->prepare("UPDATE phone_verifications SET attempts=attempts+1 WHERE phone=?")->execute([$phone]);
   respond(['error'=>'رمز التحقق غير صحيح'],422);
  }
  db()->prepare("UPDATE phone_verifications SET verified_at=NOW() WHERE phone=?")->execute([$phone]);
  respond(['ok'=>true,'phoneVerified'=>true,'message'=>'تم التحقق من رقم الجوال بنجاح']);
 }
 if($path==='api/whatsapp-bridge/jobs'&&$method==='GET'){
  require_whatsapp_bridge();$pdo=db();$pdo->beginTransaction();
  try{
   $rows=$pdo->query("SELECT id,phone,message FROM whatsapp_outbox WHERE attempts<5 AND available_at<=NOW() AND (status='pending' OR (status='sending' AND claimed_until<NOW())) ORDER BY id ASC LIMIT 5 FOR UPDATE")->fetchAll();
   if($rows){$ids=array_map(fn($r)=>(int)$r['id'],$rows);$marks=implode(',',array_fill(0,count($ids),'?'));
    $pdo->prepare("UPDATE whatsapp_outbox SET status='sending',attempts=attempts+1,claimed_until=DATE_ADD(NOW(),INTERVAL 90 SECOND) WHERE id IN ($marks)")->execute($ids);
   }
   $pdo->commit();respond(['jobs'=>$rows]);
  }catch(Throwable $e){$pdo->rollBack();throw $e;}
 }
 if($path==='api/whatsapp-bridge/ack'&&$method==='POST'){
  require_whatsapp_bridge();$d=input_json();$id=(int)($d['id']??0);
  if($id<1)respond(['error'=>'معرف المهمة غير صحيح'],422);
  if(!empty($d['success']))db()->prepare("DELETE FROM whatsapp_outbox WHERE id=?")->execute([$id]);
  else db()->prepare("UPDATE whatsapp_outbox SET status=IF(attempts>=5,'failed','pending'),available_at=DATE_ADD(NOW(),INTERVAL 20 SECOND),claimed_until=NULL WHERE id=?")->execute([$id]);
  respond(['ok'=>true]);
 }

 if($path==='api/auth/register'&&$method==='POST'){
  $d=input_json();$name=trim($d['name']??'');$phone=normalize_sa_phone((string)($d['phone']??''));$password=(string)($d['password']??'');
  $verified=db()->prepare("SELECT verified_at FROM phone_verifications WHERE phone=? AND verified_at IS NOT NULL AND verified_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)");$verified->execute([$phone]);
  if(!$verified->fetchColumn())respond(['error'=>'تحقق من رقم جوالك أولاً قبل إنشاء الحساب'],403);
  if($name===''||$phone===''||strlen($password)<8)respond(['error'=>'أدخل الاسم ورقم الجوال وكلمة مرور لا تقل عن 8 أحرف'],422);
  $q=db()->prepare("INSERT INTO users(name,phone,email,password_hash) VALUES(?,?,?,?)");
  try{$q->execute([$name,$phone,$d['email']??null,password_hash($password,PASSWORD_DEFAULT)]);}catch(PDOException $e){respond(['error'=>'رقم الجوال أو البريد مسجل مسبقاً'],409);}
  $id=(int)db()->lastInsertId();db()->prepare('DELETE FROM phone_verifications WHERE phone=?')->execute([$phone]);respond(['token'=>issue_session($id),'user'=>['id'=>$id,'name'=>$name,'phone'=>$phone,'role'=>'customer']],201);
 }
 if($path==='api/auth/login'&&$method==='POST'){
  $d=input_json();$identity=trim((string)($d['identity']??''));$normalizedIdentity=normalize_sa_phone($identity);$q=db()->prepare("SELECT id,name,phone,email,password_hash,role,is_active FROM users WHERE phone IN (?,?) OR email=? LIMIT 1");$q->execute([$normalizedIdentity,$identity,$identity]);$u=$q->fetch();
  if(!$u||!$u['is_active']||!password_verify((string)($d['password']??''),$u['password_hash']))respond(['error'=>'بيانات الدخول غير صحيحة'],401);
  respond(['token'=>issue_session((int)$u['id']),'user'=>['id'=>(int)$u['id'],'name'=>$u['name'],'phone'=>$u['phone'],'role'=>$u['role']]]);
 }
 if($path==='api/auth/me'&&$method==='GET')respond(['user'=>require_user()]);
 if($path==='api/auth/logout'&&$method==='POST'){$t=bearer();if($t)db()->prepare("DELETE FROM auth_sessions WHERE token_hash=?")->execute([hash('sha256',$t)]);respond(['ok'=>true]);}
 if($path==='api/store-settings'&&$method==='GET'){
  $s=db()->query("SELECT store_name,order_receiving_mode,whatsapp_number,free_delivery,default_fee,prep_minutes,minutes_per_queued_order FROM delivery_settings WHERE id=1")->fetch();
  respond(['settings'=>$s?:[]]);
 }
 if($path==='api/admin/settings'&&$method==='PATCH'){
  require_user(['admin']);$d=input_json();$mode=$d['orderReceivingMode']??'drivers';
  if(!in_array($mode,['whatsapp','drivers'],true))respond(['error'=>'طريقة استقبال الطلبات غير صحيحة'],422);
  $phone=preg_replace('/[^0-9]/','',(string)($d['whatsappNumber']??''));$name=trim((string)($d['storeName']??'نُون'));
  db()->prepare("UPDATE delivery_settings SET order_receiving_mode=?,whatsapp_number=?,store_name=?,free_delivery=?,default_fee=?,prep_minutes=?,minutes_per_queued_order=? WHERE id=1")
   ->execute([$mode,$phone?:null,$name?:'نُون',!empty($d['freeDelivery'])?1:0,max(0,(float)($d['deliveryFee']??0)),max(0,(int)($d['prepMinutes']??8)),max(0,(int)($d['minutesPerQueuedOrder']??1))]);
  respond(['ok'=>true]);
 }
 if($path==='api/products'&&$method==='GET'){
  $rows=db()->query("SELECT p.id,p.name,p.description,p.image_url,c.name category,v.id variant_id,v.variant_name,v.unit,v.price,v.compare_price,v.stock_qty FROM products p LEFT JOIN categories c ON c.id=p.category_id JOIN product_variants v ON v.product_id=p.id WHERE p.is_active=1 AND v.is_active=1 ORDER BY p.id DESC")->fetchAll();respond(['items'=>$rows]);
 }
 if($path==='api/categories'&&$method==='GET')respond(['items'=>db()->query("SELECT id,name,image_url FROM categories WHERE is_active=1 ORDER BY sort_order,id")->fetchAll()]);
 if($path==='api/admin/products'&&$method==='POST'){
  require_user(['admin','staff']);$d=input_json();if(trim($d['name']??'')==='')respond(['error'=>'اسم المنتج مطلوب'],422);
  $pdo=db();$pdo->beginTransaction();try{
   $q=$pdo->prepare("INSERT INTO products(category_id,name,description,sku,image_url) VALUES(?,?,?,?,?)");
   $q->execute([$d['categoryId']??null,trim($d['name']),$d['description']??null,$d['sku']??null,$d['imageUrl']??null]);$pid=(int)$pdo->lastInsertId();
   $v=$pdo->prepare("INSERT INTO product_variants(product_id,variant_name,unit,price,compare_price,stock_qty,low_stock_at,barcode) VALUES(?,?,?,?,?,?,?,?)");
   $v->execute([$pid,$d['variantName']??'الافتراضي',$d['unit']??'حبة',(float)($d['price']??0),$d['comparePrice']??null,(float)($d['stock']??0),(float)($d['lowStockAt']??5),$d['barcode']??null]);
   $pdo->commit();respond(['ok'=>true,'productId'=>$pid],201);
  }catch(Throwable $e){$pdo->rollBack();throw $e;}
 }
 if($path==='api/eta'&&$method==='POST'){
  $d=input_json();$settings=db()->query("SELECT prep_minutes,minutes_per_queued_order FROM delivery_settings WHERE id=1")->fetch();
  $queued=(int)db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('new','confirmed','preparing','ready','assigned','on_way')")->fetchColumn();
  $route=['distanceMeters'=>0,'durationMinutes'=>0];
  try{$route=(new MapsService())->route((float)($d['originLat']??0),(float)($d['originLng']??0),(float)($d['destLat']??0),(float)($d['destLng']??0));}catch(Throwable $ignored){}
  $extra=(int)($settings['prep_minutes']??8)+$queued*(int)($settings['minutes_per_queued_order']??1);
  respond(['route'=>$route,'queuedOrders'=>$queued,'etaMinutes'=>(int)ceil($route['durationMinutes']+$extra),'mapsConfigured'=>$route['distanceMeters']>0]);
 }
 if($path==='api/orders'&&$method==='POST'){
  $u=require_user(['customer']);$d=input_json();
  foreach(['items','address','lat','lng'] as $key)if(!isset($d[$key]))respond(['error'=>"الحقل مطلوب: $key"],422);
  if(!is_array($d['items'])||!count($d['items']))respond(['error'=>'السلة فارغة'],422);
  $settings=db()->query("SELECT order_receiving_mode,free_delivery,default_fee,prep_minutes,minutes_per_queued_order FROM delivery_settings WHERE id=1")->fetch();
  if(($settings['order_receiving_mode']??'drivers')==='whatsapp')respond(['error'=>'استقبال الطلبات مضبوط على واتساب. أرسل الطلب عبر رابط واتساب من المتجر.','mode'=>'whatsapp'],409);
  $pdo=db();$pdo->beginTransaction();
  try{
   $subtotal=0;$lines=[];
   foreach($d['items'] as $item){$q=$pdo->prepare("SELECT v.id,v.price,v.stock_qty,p.name,v.variant_name FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND v.is_active=1 AND p.is_active=1 FOR UPDATE");$q->execute([(int)$item['variantId']]);$v=$q->fetch();$qty=(float)$item['qty'];
    if(!$v||$qty<=0||$qty>(float)$v['stock_qty'])throw new RuntimeException('منتج غير متاح أو كمية غير كافية');
    $line=$qty*(float)$v['price'];$subtotal+=$line;$lines[]=[$v,$qty,$line];
   }
   $fee=!empty($settings['free_delivery'])?0:(float)$settings['default_fee'];$total=$subtotal+$fee;$no='NN'.date('ymd').strtoupper(bin2hex(random_bytes(3)));
   $q=$pdo->prepare("INSERT INTO orders(order_no,customer_id,payment_method,subtotal,delivery_fee,total,address_text,lat,lng,customer_note) VALUES(?,?,?,?,?,?,?,?,?,?)");
   $q->execute([$no,(int)$u['id'],($d['paymentMethod']??'cod')==='online'?'online':'cod',$subtotal,$fee,$total,trim($d['address']),(float)$d['lat'],(float)$d['lng'],$d['note']??null]);$oid=(int)$pdo->lastInsertId();
   foreach($lines as [$v,$qty,$line]){$pdo->prepare("INSERT INTO order_items(order_id,variant_id,product_name,variant_name,qty,unit_price,line_total) VALUES(?,?,?,?,?,?,?)")->execute([$oid,$v['id'],$v['name'],$v['variant_name'],$qty,$v['price'],$line]);$pdo->prepare("UPDATE product_variants SET stock_qty=stock_qty-? WHERE id=?")->execute([$qty,$v['id']]);}
   $driver=$pdo->query("SELECT u.id FROM users u LEFT JOIN orders o ON o.driver_id=u.id AND o.status IN ('assigned','on_way') WHERE u.role='driver' AND u.is_active=1 GROUP BY u.id ORDER BY COUNT(o.id),u.id LIMIT 1 FOR UPDATE")->fetchColumn();
   if($driver){$pdo->prepare("UPDATE orders SET driver_id=?,status='assigned' WHERE id=?")->execute([(int)$driver,$oid]);$pdo->prepare("INSERT INTO notifications(user_id,title,body) VALUES(?,?,?)")->execute([(int)$driver,'طلب توصيل جديد','تم تعيين الطلب '.$no.' لك']);}
   $pdo->prepare("INSERT INTO notifications(user_id,title,body) VALUES(?,?,?)")->execute([(int)$u['id'],'تم استلام طلبك','رقم الطلب '.$no]);
   $pdo->commit();respond(['ok'=>true,'orderId'=>$oid,'orderNo'=>$no,'driverAssigned'=>(bool)$driver,'total'=>$total],201);
  }catch(Throwable $e){$pdo->rollBack();throw $e;}
 }
 if($path==='api/orders'&&$method==='GET'){
  $u=require_user();if(in_array($u['role'],['admin','staff'],true))$q=db()->query("SELECT id FROM orders ORDER BY created_at DESC LIMIT 200");
  elseif($u['role']==='driver'){$q=db()->prepare("SELECT id FROM orders WHERE driver_id=? ORDER BY created_at DESC LIMIT 200");$q->execute([$u['id']]);}
  else{$q=db()->prepare("SELECT id FROM orders WHERE customer_id=? ORDER BY created_at DESC LIMIT 100");$q->execute([$u['id']]);}
  respond(['items'=>array_map(fn($r)=>order_payload((int)$r['id']),$q->fetchAll())]);
 }
 if(preg_match('#^api/orders/(\\d+)/status$#',$path,$m)&&$method==='PATCH'){
  $u=require_user(['admin','staff','driver']);$d=input_json();$status=$d['status']??'';
  $allowed=['confirmed','preparing','ready','on_way','delivered','cancelled'];if(!in_array($status,$allowed,true))respond(['error'=>'حالة الطلب غير صحيحة'],422);
  $q=db()->prepare("UPDATE orders SET status=? WHERE id=? AND (? IN ('admin','staff') OR driver_id=?)");$q->execute([$status,(int)$m[1],$u['role'],$u['id']]);
  if(!$q->rowCount())respond(['error'=>'الطلب غير موجود أو لا تملك صلاحية تعديله'],404);respond(['ok'=>true,'order'=>order_payload((int)$m[1])]);
 }
 if($path==='api/notifications'&&$method==='GET'){$u=require_user();$q=db()->prepare("SELECT id,title,body,is_read,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100");$q->execute([$u['id']]);respond(['items'=>$q->fetchAll()]);}
 respond(['error'=>'المسار غير موجود'],404);
} catch(Throwable $e){error_log($e->getMessage());respond(['error'=>'تعذر تنفيذ الطلب. تحقق من إعدادات الخادم.'],500);}
