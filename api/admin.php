<?php
declare(strict_types=1);
require __DIR__ . '/domain.php';
$adminUser=admin();
if ($_SERVER['REQUEST_METHOD']==='PATCH') {
    $data=body(); $allowed=['new','scheduled','completed','cancelled']; $status=$data['status']??''; $id=filter_var($data['id']??null,FILTER_VALIDATE_INT)?:0;
    if (isset($data['payment_status'])) {
        if (!in_array($data['payment_status'],['unpaid','paid'],true)) out(['message'=>'Invalid payment status.'],422);
        $pdo=db();$pdo->beginTransaction();$check=$pdo->prepare('SELECT id FROM bookings WHERE id=? FOR UPDATE');$check->execute([$id]);if(!$check->fetch()){$pdo->rollBack();out(['message'=>'Booking not found.'],404);}
        $pdo->prepare('UPDATE bookings SET payment_status=? WHERE id=?')->execute([$data['payment_status'],$id]);
        $pdo->prepare("UPDATE payments SET status=? WHERE booking_id=? AND status IN ('pending','paid')")->execute([$data['payment_status']==='paid'?'paid':'pending',$id]);
        $pdo->commit();out(['message'=>'Payment status updated.']);
    }
    if (!in_array($status,$allowed,true)) out(['message'=>'Invalid booking status.'],422);
    $pdo=db(); $pdo->beginTransaction();
    $query=$pdo->prepare('SELECT user_id,status FROM bookings WHERE id=? FOR UPDATE'); $query->execute([$id]); $booking=$query->fetch();
    if (!$booking) { $pdo->rollBack(); out(['message'=>'Booking not found.'],404); }
    $pdo->prepare('UPDATE bookings SET status=? WHERE id=?')->execute([$status,$id]);
    $title=['scheduled'=>'Booking confirmed','completed'=>'Booking completed','cancelled'=>'Booking cancelled','new'=>'Booking status updated'][$status];
    $body=['scheduled'=>'The studio has confirmed your booking.','completed'=>'Your studio session is complete. You can leave a review.','cancelled'=>'The studio has cancelled your booking.','new'=>'Your booking status has changed.'][$status];
    NotificationService::create((int)$booking['user_id'],$id,'booking_'.$status,$title,$body);
    if ($status==='cancelled') $pdo->prepare("UPDATE payments SET status='refunded' WHERE booking_id=? AND status='pending'")->execute([$id]);
    $pdo->commit(); out(['message'=>'Booking status updated.']);
}
method('GET');
$from=(string)($_GET['from']??date('Y-m-01'));
$to=(string)($_GET['to']??date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$to) || $to<$from) out(['message'=>'Invalid analytics date range.'],422);
$pdo=db();
$where=' WHERE DATE(b.starts_at) BETWEEN ? AND ?'; $params=[$from,$to];
foreach (['status','room_id'] as $key) {
    if (!empty($_GET[$key])) { $where .= ' AND b.'.($key==='status'?'status':'room_id').'=?'; $params[]=$_GET[$key]; }
}
if (!empty($_GET['search'])) { $where .= ' AND (u.full_name LIKE ? OR u.phone LIKE ?)'; $needle='%'.trim((string)$_GET['search']).'%'; $params[]=$needle; $params[]=$needle; }
$bookQuery=$pdo->prepare("SELECT b.id,u.full_name,u.phone,r.name AS room,b.room_id,b.starts_at,b.duration_hours,b.total_price,b.discount_amount,b.payment_method,b.payment_status,b.status,b.created_at FROM bookings b JOIN users u ON u.id=b.user_id JOIN rooms r ON r.id=b.room_id $where ORDER BY b.starts_at DESC");
$bookQuery->execute($params); $bookings=$bookQuery->fetchAll();
$statsQuery=$pdo->prepare("SELECT COUNT(*) AS total,SUM(b.status='new') AS new,SUM(b.status='scheduled' AND DATE(b.starts_at)=CURDATE()) AS today,SUM(b.payment_status='paid') AS paid_count,COALESCE(SUM(CASE WHEN b.payment_status='paid' THEN b.total_price ELSE 0 END),0) AS revenue FROM bookings b JOIN users u ON u.id=b.user_id $where");
$statsQuery->execute($params); $stats=$statsQuery->fetch();
$popQuery=$pdo->prepare("SELECT r.name AS room,COUNT(b.id) AS total FROM rooms r LEFT JOIN bookings b ON b.room_id=r.id AND DATE(b.starts_at) BETWEEN ? AND ? GROUP BY r.id,r.name ORDER BY r.id"); $popQuery->execute([$from,$to]); $popularity=$popQuery->fetchAll();
$serviceQuery=$pdo->prepare("SELECT s.name,COALESCE(SUM(CASE WHEN b.id IS NOT NULL THEN bs.quantity ELSE 0 END),0) AS total FROM services s LEFT JOIN booking_services bs ON bs.service_id=s.id LEFT JOIN bookings b ON b.id=bs.booking_id AND DATE(b.starts_at) BETWEEN ? AND ? GROUP BY s.id,s.name ORDER BY total DESC LIMIT 1"); $serviceQuery->execute([$from,$to]); $popularService=$serviceQuery->fetch();
$revenueQuery=$pdo->prepare("SELECT DATE_FORMAT(b.starts_at,'%Y-%u') AS period,MIN(DATE(b.starts_at)) AS label,COALESCE(SUM(CASE WHEN b.payment_status='paid' THEN b.total_price ELSE 0 END),0) AS revenue FROM bookings b WHERE DATE(b.starts_at) BETWEEN ? AND ? GROUP BY period ORDER BY period"); $revenueQuery->execute([$from,$to]);
$scheduleRows=$pdo->query('SELECT weekday,open_time,close_time FROM room_schedule rs JOIN rooms r ON r.id=rs.room_id WHERE r.is_active=1 AND rs.is_closed=0')->fetchAll();
$hoursPerWeekday=array_fill(0,7,0.0);foreach($scheduleRows as $row){$hoursPerWeekday[(int)$row['weekday']]+=(strtotime($row['close_time'])-strtotime($row['open_time']))/3600;}
$capacity=0.0;$periodStart=new DateTimeImmutable($from);$periodEnd=new DateTimeImmutable($to);$periodEnd=$periodEnd->modify('+1 day');
foreach(new DatePeriod($periodStart,new DateInterval('P1D'),$periodEnd) as $day)$capacity+=$hoursPerWeekday[(int)$day->format('N')-1];
$occupiedQuery=$pdo->prepare("SELECT COALESCE(SUM(b.duration_hours),0) FROM bookings b WHERE b.status IN ('scheduled','completed') AND DATE(b.starts_at) BETWEEN ? AND ?");$occupiedQuery->execute([$from,$to]);$occupied=(float)$occupiedQuery->fetchColumn();
$occupancy=$capacity>0?min(100,round($occupied/$capacity*100,1)):0;
$weekly=[]; foreach($pdo->query("SELECT WEEKDAY(starts_at) AS weekday,COUNT(*) AS total FROM bookings WHERE DATE(starts_at) BETWEEN " . $pdo->quote($from) . ' AND ' . $pdo->quote($to) . ' GROUP BY WEEKDAY(starts_at)')->fetchAll() as $row) $weekly[(int)$row['weekday']]=(int)$row['total'];
$reviews=$pdo->query("SELECT rv.id,rv.rating,rv.comment,rv.moderation_status,rv.created_at,u.full_name,r.name AS room FROM reviews rv JOIN users u ON u.id=rv.user_id JOIN bookings b ON b.id=rv.booking_id JOIN rooms r ON r.id=b.room_id ORDER BY rv.created_at DESC")->fetchAll();
out(['period'=>['from'=>$from,'to'=>$to],'bookings'=>$bookings,'stats'=>['total'=>(int)$stats['total'],'new'=>(int)$stats['new'],'today'=>(int)$stats['today'],'paid_count'=>(int)$stats['paid_count'],'revenue'=>(float)$stats['revenue'],'paid_percent'=>(int)($stats['total']?100*$stats['paid_count']/$stats['total']:0),'occupancy_percent'=>$occupancy],'room_popularity'=>$popularity,'weekly'=>array_values(array_replace(array_fill(0,7,0),$weekly)),'popular_service'=>$popularService,'revenue_by_week'=>$revenueQuery->fetchAll(),'reviews'=>$reviews]);
