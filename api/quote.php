<?php
declare(strict_types=1);
require __DIR__ . '/domain.php';
method('POST');
$data = body();
$roomId = filter_var($data['room_id'] ?? null,FILTER_VALIDATE_INT) ?: 0;
if ($roomId < 1 && !empty($data['room'])) {
    $query = db()->prepare('SELECT id FROM rooms WHERE name=? AND is_active=1');
    $query->execute([$data['room']]); $roomId = (int)$query->fetchColumn();
}
out(['quote'=>(new BookingService())->quote($roomId,(string)($data['starts_at'] ?? ''),(int)($data['duration_hours'] ?? 1),is_array($data['service_ids'] ?? null)?$data['service_ids']:[],isset($data['promo_code'])?(string)$data['promo_code']:null)]);
