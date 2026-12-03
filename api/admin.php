<?php
require __DIR__ . '/common.php';

admin();

if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
    $data = body();
    $allowed = ['new', 'scheduled', 'completed', 'cancelled'];
    if (!in_array($data['status'] ?? '', $allowed, true)) {
        out(['message' => 'Недопустимый статус'], 422);
    }

    $query = db()->prepare('UPDATE bookings SET status = ? WHERE id = ?');
    $query->execute([$data['status'], filter_var($data['id'] ?? null, FILTER_VALIDATE_INT) ?: 0]);
    if ($query->rowCount() === 0) {
        $check = db()->prepare('SELECT id FROM bookings WHERE id = ?');
        $check->execute([filter_var($data['id'] ?? null, FILTER_VALIDATE_INT) ?: 0]);
        if (!$check->fetch()) {
            out(['message' => 'Заявка не найдена'], 404);
        }
    }
    out(['message' => 'Статус обновлён']);
}

method('GET');

$bookings = db()->query(
    'SELECT b.id, u.full_name, u.phone, r.name AS room, b.starts_at,
            b.payment_method, b.payment_status, b.status
     FROM bookings b
     JOIN users u ON u.id = b.user_id
     JOIN rooms r ON r.id = b.room_id
     ORDER BY b.created_at DESC'
)->fetchAll();

$stats = db()->query(
    "SELECT COUNT(*) AS total,
            SUM(status = 'new') AS new,
            SUM(status = 'scheduled' AND DATE(starts_at) = CURDATE()) AS today,
            SUM(payment_status = 'paid') AS paid_count,
            ROUND(100 * SUM(payment_status = 'paid') / NULLIF(COUNT(*), 0)) AS paid_percent
     FROM bookings"
)->fetch();

$roomPopularity = db()->query(
    'SELECT r.name AS room, COUNT(b.id) AS total
     FROM rooms r LEFT JOIN bookings b ON b.room_id = r.id
     GROUP BY r.id, r.name ORDER BY r.id'
)->fetchAll();

$weeklyRows = db()->query(
    "SELECT WEEKDAY(starts_at) AS weekday, COUNT(*) AS total
     FROM bookings WHERE starts_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY WEEKDAY(starts_at)"
)->fetchAll();
$weekly = array_fill(0, 7, 0);
foreach ($weeklyRows as $row) {
    $weekly[(int) $row['weekday']] = (int) $row['total'];
}

out([
    'bookings' => $bookings,
    'stats' => [
        'total' => (int) ($stats['total'] ?? 0),
        'new' => (int) ($stats['new'] ?? 0),
        'today' => (int) ($stats['today'] ?? 0),
        'paid_count' => (int) ($stats['paid_count'] ?? 0),
        'paid_percent' => (int) ($stats['paid_percent'] ?? 0),
    ],
    'room_popularity' => $roomPopularity,
    'weekly' => $weekly,
]);
