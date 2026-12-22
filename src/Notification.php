<?php
declare(strict_types=1);
namespace ContentLab;

final class Notification extends Repository
{
    public function create(int $userId,?int $bookingId,string $type,string $title,string $body): void
    {
        $this->query('INSERT INTO notifications(user_id,booking_id,type,title,body) VALUES(?,?,?,?,?)',[$userId,$bookingId,$type,$title,$body]);
    }
    public function list(int $userId): array
    {
        $items=$this->query('SELECT id,booking_id,type,title,body,is_read,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50',[$userId])->fetchAll();
        $unread=$this->query('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0',[$userId])->fetchColumn();
        return ['notifications'=>$items,'unread_count'=>(int)$unread];
    }
    public function markRead(int $userId,array $data): array
    {
        if (!empty($data['all'])) $this->query('UPDATE notifications SET is_read=1 WHERE user_id=?',[$userId]);
        else $this->query('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?',[Validator::int($data['id']??null,'id'),$userId]);
        return ['message'=>'Notifications marked as read.'];
    }
}
