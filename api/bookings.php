<?php
declare(strict_types=1);
require __DIR__ . '/domain.php';
$current = user();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $query = db()->prepare("SELECT b.id,r.name AS room,b.room_id,b.starts_at,b.duration_hours,b.total_price,b.discount_amount,b.options,b.payment_method,b.payment_status,b.status,b.created_at,rv.id AS review_id,rv.rating,rv.comment,rv.moderation_status FROM bookings b JOIN rooms r ON r.id=b.room_id LEFT JOIN reviews rv ON rv.booking_id=b.id WHERE b.user_id=? ORDER BY b.created_at DESC");
    $query->execute([$current['id']]);
    $bookings = $query->fetchAll();
    foreach ($bookings as &$booking) {
        $services = db()->prepare('SELECT s.id,s.name,bs.quantity,bs.unit_price FROM booking_services bs JOIN services s ON s.id=bs.service_id WHERE bs.booking_id=?');
        $services->execute([$booking['id']]);
        $booking['services'] = $services->fetchAll();
    }
    unset($booking);
    out(['bookings' => $bookings]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = body();
    $roomId = filter_var($data['room_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    if ($roomId < 1 && !empty($data['room'])) {
        $roomQuery = db()->prepare('SELECT id FROM rooms WHERE name=? AND is_active=1');
        $roomQuery->execute([$data['room']]);
        $roomId = (int) $roomQuery->fetchColumn();
    }
    $duration = filter_var($data['duration_hours'] ?? 1, FILTER_VALIDATE_INT) ?: 0;
    $serviceIds = is_array($data['service_ids'] ?? null) ? $data['service_ids'] : [];
    $promoCode = isset($data['promo_code']) ? (string) $data['promo_code'] : null;
    $payment = $data['payment_method'] ?? '';
    if (!in_array($payment, ['onsite', 'sbp'], true)) out(['field' => 'payment_method', 'message' => 'Choose a payment method.'], 422);
    $quote = (new BookingService())->quote($roomId, (string) ($data['starts_at'] ?? ''), $duration, $serviceIds, $promoCode);
    $pdo = db();
    try {
        $pdo->beginTransaction();
        // Recheck the interval while holding a room row lock to serialize concurrent requests.
        $lock = $pdo->prepare('SELECT id FROM rooms WHERE id=? FOR UPDATE');
        $lock->execute([$roomId]);
        (new BookingService())->assertAvailable($roomId, new DateTimeImmutable($quote['starts_at']), $duration);
        $promoId = $quote['promo']['id'] ?? null;
        $legacyOptions = ['Basic light'=>'basic_light','RGB light'=>'rgb','Smoke machine'=>'smoke','Базовый свет'=>'basic_light','Цветной свет RGB'=>'rgb','Дым-машина'=>'smoke'];
        $optionCode = 'none';
        foreach ($quote['services'] as $service) {
            if (isset($legacyOptions[$service['name']])) { $optionCode = $legacyOptions[$service['name']]; break; }
        }
        $insert = $pdo->prepare("INSERT INTO bookings(user_id,room_id,starts_at,duration_hours,total_price,discount_amount,promo_id,options,payment_method) VALUES(?,?,?,?,?,?,?,?,?)");
        $insert->execute([$current['id'],$roomId,$quote['starts_at'],$duration,$quote['total_price'],$quote['discount_amount'],$promoId,$optionCode,$payment]);
        $bookingId = (int) $pdo->lastInsertId();
        foreach ($quote['services'] as $service) {
            $add = $pdo->prepare('INSERT INTO booking_services(booking_id,service_id,quantity,unit_price) VALUES(?,?,1,?)');
            $add->execute([$bookingId,$service['id'],$service['price']]);
        }
        if ($promoId) {
            $limitUpdate=$pdo->prepare('UPDATE promo_codes SET usage_count=usage_count+1 WHERE id=? AND is_active=1 AND (usage_limit IS NULL OR usage_count<usage_limit)');
            $limitUpdate->execute([$promoId]);
            if ($limitUpdate->rowCount()!==1) { $pdo->rollBack(); out(['field'=>'promo_code','message'=>'Promo code usage limit has been reached.'],409); }
            $redeem = $pdo->prepare('INSERT INTO promo_redemptions(promo_id,booking_id,user_id,discount_amount) VALUES(?,?,?,?)');
            $redeem->execute([$promoId,$bookingId,$current['id'],$quote['discount_amount']]);
        }
        $pdo->prepare('INSERT INTO payments(booking_id,amount,method,status) VALUES(?,?,?,?)')->execute([$bookingId,$quote['total_price'],$payment,'pending']);
        NotificationService::create((int)$current['id'],$bookingId,'booking_created','Booking received','Your booking request is waiting for studio confirmation.');
        $pdo->commit();
        out(['message' => 'Booking request sent.','booking_id' => $bookingId,'quote' => $quote], 201);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
    $data = body();
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $action = $data['action'] ?? '';
    $pdo = db();
    $query = $pdo->prepare('SELECT * FROM bookings WHERE id=? AND user_id=? FOR UPDATE');
    $pdo->beginTransaction();
    $query->execute([$id,$current['id']]);
    $booking = $query->fetch();
    if (!$booking) { $pdo->rollBack(); out(['message' => 'Booking not found.'], 404); }
    if ($action === 'cancel') {
        if ($booking['status'] !== 'new') { $pdo->rollBack(); out(['message' => 'Only new bookings can be cancelled here.'], 409); }
        $pdo->prepare("UPDATE bookings SET status='cancelled' WHERE id=?")->execute([$id]);
        $pdo->prepare("UPDATE payments SET status='refunded' WHERE booking_id=? AND status='pending'")->execute([$id]);
        NotificationService::create((int)$current['id'],$id,'booking_cancelled','Booking cancelled','Your booking request has been cancelled.');
        $pdo->commit(); out(['message' => 'Booking cancelled.']);
    }
    if ($action === 'reschedule') {
        $oldStart = new DateTimeImmutable($booking['starts_at']);
        if ($oldStart->getTimestamp() - time() <= 86400 || !in_array($booking['status'], ['new','scheduled'], true)) {
            $pdo->rollBack(); out(['message' => 'Rescheduling is available more than 24 hours before the booking.'], 409);
        }
        $newStart = (new BookingService())->date((string)($data['starts_at'] ?? ''));
        if ($newStart <= new DateTimeImmutable()) { $pdo->rollBack(); out(['message'=>'Choose a future date and time.'],422); }
        $serviceQuery=$pdo->prepare('SELECT service_id FROM booking_services WHERE booking_id=?');$serviceQuery->execute([$id]);$serviceIds=array_map('intval',array_column($serviceQuery->fetchAll(),'service_id'));
        $promoCode=null;if(!empty($booking['promo_id'])){$promoQuery=$pdo->prepare('SELECT code FROM promo_codes WHERE id=?');$promoQuery->execute([$booking['promo_id']]);$promoCode=$promoQuery->fetchColumn()?:null;}
        $quote=(new BookingService())->quote((int)$booking['room_id'],$newStart->format('Y-m-d H:i:s'),(int)$booking['duration_hours'],$serviceIds,$promoCode,$id);
        $pdo->prepare('UPDATE bookings SET starts_at=?,total_price=?,discount_amount=? WHERE id=?')->execute([$newStart->format('Y-m-d H:i:s'),$quote['total_price'],$quote['discount_amount'],$id]);
        $pdo->prepare("UPDATE payments SET amount=? WHERE booking_id=? AND status='pending'")->execute([$quote['total_price'],$id]);
        NotificationService::create((int)$current['id'],$id,'booking_rescheduled','Booking rescheduled','Your booking date and time have been updated.');
        $pdo->commit(); out(['message' => 'Booking rescheduled.']);
    }
    $pdo->rollBack(); out(['message' => 'Unknown action.'], 422);
}

method('GET');
