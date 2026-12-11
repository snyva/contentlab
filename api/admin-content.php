<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
admin();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rooms=$pdo->query('SELECT * FROM rooms ORDER BY id')->fetchAll();
    foreach($rooms as &$room){$gallery=$pdo->prepare('SELECT image_url FROM room_gallery WHERE room_id=? ORDER BY sort_order,id');$gallery->execute([$room['id']]);$room['gallery_urls']=implode("\n",array_column($gallery->fetchAll(),'image_url'));}unset($room);
    out([
        'rooms'=>$rooms,
        'services'=>$pdo->query('SELECT * FROM services ORDER BY id')->fetchAll(),
        'promos'=>$pdo->query('SELECT * FROM promo_codes ORDER BY created_at DESC')->fetchAll(),
        'reviews'=>$pdo->query("SELECT rv.id,rv.rating,rv.comment,rv.moderation_status,rv.created_at,u.full_name,r.name AS room FROM reviews rv JOIN users u ON u.id=rv.user_id JOIN bookings b ON b.id=rv.booking_id JOIN rooms r ON r.id=b.room_id ORDER BY rv.created_at DESC")->fetchAll(),
    ]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'PATCH') method('POST');
$data = body(); $action = (string)($data['action'] ?? '');
if ($action === 'review_moderation') {
    if (!in_array($data['status'] ?? '',['approved','hidden'],true)) out(['message'=>'Invalid review status.'],422);
    $query=$pdo->prepare('UPDATE reviews SET moderation_status=? WHERE id=?'); $query->execute([$data['status'],(int)($data['id']??0)]); out(['message'=>'Review status updated.']);
}
if ($action === 'room') {
    $id=(int)($data['id']??0); $name=trim((string)($data['name']??'')); $rate=(float)($data['hourly_rate']??0);
    if ($name==='' || $rate<0) out(['message'=>'Enter a room name and valid rate.'],422);
    $values=[$name,$rate,trim((string)($data['description']??'')),max(0,(float)($data['area_m2']??0)),max(0,(float)($data['ceiling_height_m']??0)),trim((string)($data['basic_equipment']??'')),trim((string)($data['studio_rules']??'')),trim((string)($data['photo_url']??'')),!empty($data['is_active'])?1:0];
    if ($id>0) { $values[]=$id; $pdo->prepare('UPDATE rooms SET name=?,hourly_rate=?,description=?,area_m2=?,ceiling_height_m=?,basic_equipment=?,studio_rules=?,photo_url=?,is_active=? WHERE id=?')->execute($values); }
    else { $pdo->prepare('INSERT INTO rooms(name,hourly_rate,description,area_m2,ceiling_height_m,basic_equipment,studio_rules,photo_url,is_active) VALUES(?,?,?,?,?,?,?,?,?)')->execute($values); $id=(int)$pdo->lastInsertId(); }
    if (array_key_exists('gallery_urls',$data)) {
        $pdo->prepare('DELETE FROM room_gallery WHERE room_id=?')->execute([$id]);
        $insert=$pdo->prepare('INSERT INTO room_gallery(room_id,image_url,alt_text,sort_order) VALUES(?,?,?,?)');
        foreach(array_filter(array_map('trim',preg_split('/\R/',(string)$data['gallery_urls']))) as $index=>$url) {
            if(filter_var($url,FILTER_VALIDATE_URL)) $insert->execute([$id,$url,$name.' photo', $index]);
        }
    }
    out(['message'=>'Room saved.','id'=>$id]);
}
if ($action === 'service') {
    $id=(int)($data['id']??0); $values=[trim((string)($data['name']??'')),trim((string)($data['description']??'')),max(0,(float)($data['price']??0)),!empty($data['is_active'])?1:0];
    if ($values[0]==='') out(['message'=>'Service name is required.'],422);
    if ($id>0) { $values[]=$id; $pdo->prepare('UPDATE services SET name=?,description=?,price=?,is_active=? WHERE id=?')->execute($values); }
    else $pdo->prepare('INSERT INTO services(name,description,price,is_active) VALUES(?,?,?,?)')->execute($values);
    out(['message'=>'Service saved.']);
}
if ($action === 'promo') {
    $code=strtoupper(trim((string)($data['code']??''))); $type=$data['discount_type']??''; $value=(float)($data['discount_value']??0);
    if (!preg_match('/^[A-Z0-9_-]{3,40}$/',$code) || !in_array($type,['percent','fixed'],true) || $value<=0 || ($type==='percent' && $value>100)) out(['message'=>'Check the promo code and discount.'],422);
    $limit=filter_var($data['usage_limit']??null,FILTER_VALIDATE_INT); $from=(string)($data['valid_from']??''); $until=(string)($data['valid_until']??'');
    if (!$from || !$until || strtotime($until)<=strtotime($from)) out(['message'=>'Choose a valid promo period.'],422);
    $query=$pdo->prepare('INSERT INTO promo_codes(code,discount_type,discount_value,valid_from,valid_until,usage_limit) VALUES(?,?,?,?,?,?)');
    try { $query->execute([$code,$type,$value,$from,$until,$limit?:null]); } catch(PDOException $e) { if($e->getCode()==='23000')out(['message'=>'Promo code already exists.'],409); throw $e; }
    out(['message'=>'Promo code created.']);
}
if ($action === 'promo_toggle') {
    $id=(int)($data['id']??0); $pdo->prepare('UPDATE promo_codes SET is_active=IF(is_active=1,0,1) WHERE id=?')->execute([$id]); out(['message'=>'Promo code status updated.']);
}
if ($action === 'schedule') {
    $query=$pdo->prepare('INSERT INTO room_schedule(room_id,weekday,open_time,close_time,is_closed) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE open_time=VALUES(open_time),close_time=VALUES(close_time),is_closed=VALUES(is_closed)');
    $query->execute([(int)($data['room_id']??0),(int)($data['weekday']??0),(string)($data['open_time']??'09:00'),(string)($data['close_time']??'23:00'),!empty($data['is_closed'])?1:0]); out(['message'=>'Room schedule saved.']);
}
out(['message'=>'Unknown action.'],422);
