<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once dirname(__DIR__) . '/app/Services/MapsService.php';
$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/', '/');
$method = $_SERVER['REQUEST_METHOD'];
try {
    if ($path === 'api/health') respond(['ok'=>true,'service'=>'NooN API','time'=>date(DATE_ATOM)]);
    if ($path === 'api/products' && $method === 'GET') {
        $rows = db()->query("SELECT p.id,p.name,p.description,p.image_url,c.name category,v.id variant_id,v.variant_name,v.unit,v.price,v.compare_price,v.stock_qty FROM products p LEFT JOIN categories c ON c.id=p.category_id JOIN product_variants v ON v.product_id=p.id WHERE p.is_active=1 AND v.is_active=1 ORDER BY p.id DESC")->fetchAll();
        respond(['items'=>$rows]);
    }
    if ($path === 'api/categories' && $method === 'GET') respond(['items'=>db()->query("SELECT id,name,image_url FROM categories WHERE is_active=1 ORDER BY sort_order,id")->fetchAll()]);
    if ($path === 'api/eta' && $method === 'POST') {
        $data=input_json(); $maps=new MapsService();
        $route=$maps->route((float)($data['originLat']??0),(float)($data['originLng']??0),(float)($data['destLat']??0),(float)($data['destLng']??0));
        $settings=db()->query("SELECT prep_minutes,minutes_per_queued_order FROM delivery_settings WHERE id=1")->fetch() ?: ['prep_minutes'=>8,'minutes_per_queued_order'=>1];
        $queued=(int)db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('new','confirmed','preparing','ready','assigned','on_way')")->fetchColumn();
        $extra=(int)$settings['prep_minutes'] + $queued*(int)$settings['minutes_per_queued_order'];
        respond(['route'=>$route,'queuedOrders'=>$queued,'etaMinutes'=>(int)ceil($route['durationMinutes']+$extra)]);
    }
    if ($path === 'api/orders' && $method === 'POST') {
        $d=input_json();
        foreach (['customerId','items','address','lat','lng'] as $key) if (!isset($d[$key])) respond(['error'=>"الحقل مطلوب: $key"],422);
        if (!is_array($d['items']) || count($d['items'])<1) respond(['error'=>'السلة فارغة'],422);
        $pdo=db(); $pdo->beginTransaction();
        try {
            $subtotal=0; $lines=[];
            foreach ($d['items'] as $item) {
                $q=$pdo->prepare("SELECT v.id,v.price,v.stock_qty,p.name,v.variant_name FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND v.is_active=1 FOR UPDATE");
                $q->execute([(int)$item['variantId']]); $v=$q->fetch();
                $qty=(float)$item['qty'];
                if (!$v || $qty<=0 || $qty>(float)$v['stock_qty']) throw new RuntimeException('منتج غير متاح أو كمية غير كافية');
                $line=$qty*(float)$v['price']; $subtotal+=$line; $lines[]=[$v,$qty,$line];
            }
            $total=$subtotal; $no='NN'.date('ymd').strtoupper(bin2hex(random_bytes(3)));
            $q=$pdo->prepare("INSERT INTO orders(order_no,customer_id,payment_method,subtotal,total,address_text,lat,lng,customer_note) VALUES(?,?,?,?,?,?,?,?,?)");
            $q->execute([$no,(int)$d['customerId'],($d['paymentMethod']??'cod')==='online'?'online':'cod',$subtotal,$total,$d['address'],(float)$d['lat'],(float)$d['lng'],$d['note']??null]);
            $orderId=(int)$pdo->lastInsertId();
            foreach($lines as [$v,$qty,$line]) {
                $pdo->prepare("INSERT INTO order_items(order_id,variant_id,product_name,variant_name,qty,unit_price,line_total) VALUES(?,?,?,?,?,?,?)")->execute([$orderId,$v['id'],$v['name'],$v['variant_name'],$qty,$v['price'],$line]);
                $pdo->prepare("UPDATE product_variants SET stock_qty=stock_qty-? WHERE id=?")->execute([$qty,$v['id']]);
            }
            $pdo->commit(); respond(['ok'=>true,'orderId'=>$orderId,'orderNo'=>$no],201);
        } catch(Throwable $e) { $pdo->rollBack(); throw $e; }
    }
    respond(['error'=>'المسار غير موجود'],404);
} catch(Throwable $e) {
    error_log($e->getMessage()); respond(['error'=> 'تعذر تنفيذ الطلب. تحقق من إعدادات الخادم.'],500);
}
