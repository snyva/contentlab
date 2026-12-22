<?php
declare(strict_types=1);
namespace ContentLab;

final class Review extends Repository
{
    public function catalog(bool $admin=false): array
    {
        $sql='SELECT rv.id,rv.rating,rv.comment,rv.moderation_status,rv.created_at,u.full_name,r.name AS room FROM reviews rv JOIN users u ON u.id=rv.user_id JOIN bookings b ON b.id=rv.booking_id JOIN rooms r ON r.id=b.room_id';
        return $this->query($sql.($admin?' ORDER BY rv.created_at DESC':" WHERE rv.moderation_status='approved' ORDER BY rv.created_at DESC LIMIT 20"))->fetchAll();
    }

    private function values(array $data): array
    {
        return [Validator::int($data['rating']??null,'rating',1,5),Validator::text($data['comment']??'','comment',5,2000)];
    }

    public function create(int $userId,array $data): array
    {
        [$rating,$comment]=$this->values($data);
        $id=Validator::int($data['booking_id']??null,'booking_id');
        $stmt=$this->query("INSERT INTO reviews(booking_id,user_id,rating,comment) SELECT id,user_id,?,? FROM bookings WHERE id=? AND user_id=? AND status='completed'",[$rating,$comment,$id,$userId]);
        if (!$stmt->rowCount()) throw new ApiException(409,'A review requires a completed booking.');
        return ['message'=>'Review submitted for moderation.'];
    }

    public function update(int $userId,array $data): array
    {
        $id=Validator::int($data['id']??null,'id');
        [$rating,$comment]=$this->values($data);
        $this->assertOwner($id,$userId);
        $this->query("UPDATE reviews SET rating=?,comment=?,moderation_status='pending' WHERE id=? AND user_id=?",[$rating,$comment,$id,$userId]);
        return ['message'=>'Review updated and submitted for moderation.'];
    }

    public function delete(int $userId,array $data): array
    {
        $id=Validator::int($data['id']??null,'id');
        $this->assertOwner($id,$userId);
        $this->query('DELETE FROM reviews WHERE id=? AND user_id=?',[$id,$userId]);
        return ['message'=>'Review deleted.'];
    }

    private function assertOwner(int $id,int $userId): void
    {
        if (!$this->query("SELECT rv.id FROM reviews rv JOIN bookings b ON b.id=rv.booking_id WHERE rv.id=? AND rv.user_id=? AND b.status='completed'",[$id,$userId])->fetch()) throw new ApiException(404,'Review not found.');
    }

    public function moderate(array $data): array
    {
        $status=Validator::choice($data['status']??'','status',['approved','hidden']);
        $this->query('UPDATE reviews SET moderation_status=? WHERE id=?',[$status,Validator::int($data['id']??null,'id')]);
        return ['message'=>'Review status updated.'];
    }
}
