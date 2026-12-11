<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
method('GET');
$rooms = db()->query('SELECT id,name,hourly_rate,description,area_m2,ceiling_height_m,basic_equipment,studio_rules,photo_url FROM rooms WHERE is_active=1 ORDER BY id')->fetchAll();
foreach ($rooms as &$room) {
    $gallery = db()->prepare('SELECT image_url,alt_text FROM room_gallery WHERE room_id=? ORDER BY sort_order,id');
    $gallery->execute([$room['id']]); $room['gallery'] = $gallery->fetchAll();
}
unset($room);
$services = db()->query('SELECT id,name,description,price FROM services WHERE is_active=1 ORDER BY id')->fetchAll();
$reviews = db()->query("SELECT rv.id,rv.rating,rv.comment,rv.created_at,u.full_name,r.name AS room FROM reviews rv JOIN users u ON u.id=rv.user_id JOIN bookings b ON b.id=rv.booking_id JOIN rooms r ON r.id=b.room_id WHERE rv.moderation_status='approved' ORDER BY rv.created_at DESC LIMIT 20")->fetchAll();
out(['rooms'=>$rooms,'services'=>$services,'reviews'=>$reviews]);
