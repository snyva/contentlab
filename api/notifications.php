<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
$current = user();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $query = db()->prepare('SELECT id,booking_id,type,title,body,is_read,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50');
    $query->execute([$current['id']]); $items = $query->fetchAll();
    $unread = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $unread->execute([$current['id']]); out(['notifications'=>$items,'unread_count'=>(int)$unread->fetchColumn()]);
}
method('PATCH');
$data = body();
if (!empty($data['all'])) {
    db()->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?')->execute([$current['id']]);
} else {
    $id = filter_var($data['id'] ?? null,FILTER_VALIDATE_INT) ?: 0;
    db()->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?')->execute([$id,$current['id']]);
}
out(['message'=>'Notifications marked as read.']);
