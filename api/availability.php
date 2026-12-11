<?php
declare(strict_types=1);
require __DIR__ . '/domain.php';
method('GET');
$roomId = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$date = (string)($_GET['date'] ?? '');
$duration = filter_var($_GET['duration'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
if ($roomId < 1 || $duration < 1 || $duration > 12) out(['message'=>'Choose a valid room and duration.'],422);
try { $day = new DateTimeImmutable($date . ' 12:00:00'); }
catch (Throwable) { out(['message' => 'Choose a valid date.'], 422); }
$schedule = db()->prepare('SELECT open_time,close_time,is_closed FROM room_schedule WHERE room_id=? AND weekday=?');
$schedule->execute([$roomId,(int)$day->format('N')-1]);
$hours = $schedule->fetch();
if (!$hours || (int)$hours['is_closed']) out(['room_id'=>$roomId,'date'=>$day->format('Y-m-d'),'slots'=>[]]);
$slots = [];
$open = new DateTimeImmutable($day->format('Y-m-d') . ' ' . $hours['open_time']);
$close = new DateTimeImmutable($day->format('Y-m-d') . ' ' . $hours['close_time']);
$service = new BookingService();
for ($slot = $open; $slot->modify('+' . $duration . ' hours') <= $close; $slot = $slot->modify('+30 minutes')) {
    $available = $slot > new DateTimeImmutable();
    if ($available) {
        $available = $service->unavailableReason($roomId,$slot,$duration) === null;
    }
    $slots[] = ['starts_at'=>$slot->format('H:i'),'available'=>$available];
}
out(['room_id'=>$roomId,'date'=>$day->format('Y-m-d'),'duration'=>$duration,'slots'=>$slots]);
