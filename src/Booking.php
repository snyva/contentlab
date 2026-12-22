<?php
declare(strict_types=1);
namespace ContentLab;

use DateTimeImmutable;

final class Booking extends Repository
{
    private function hall(): Hall { return new Hall($this->pdo); }
    private function services(): Service { return new Service($this->pdo); }
    private function promos(): Promocode { return new Promocode($this->pdo); }
    private function notifications(): Notification { return new Notification($this->pdo); }

    private function input(array $data): array
    {
        return [
            $this->hall()->resolve($data),
            Validator::dateTime($data['starts_at']??'','starts_at',true),
            Validator::int($data['duration_hours']??1,'duration_hours',1,12),
            Validator::serviceIds($data['service_ids']??[]),
            Validator::text($data['promo_code']??'','promo_code',0,40)
        ];
    }

    /** Preview only. A definitive calculation is made under locks in create/reschedule. */
    public function quote(array $data): array
    {
        return ['quote'=>$this->calculate(...$this->input($data))];
    }

    private function calculate(int $roomId,DateTimeImmutable $start,int $duration,array $serviceIds,string $code,?int $exclude=null,?int $existingPromo=null,bool $locked=false): array
    {
        if ($start<=new DateTimeImmutable()) Validator::fail('starts_at','Choose a future date and time.');
        $room=$this->hall()->active($roomId);
        $this->hall()->assertAvailable($roomId,$start,$duration,$exclude);
        // Load rules once; deterministic priority (and id as a tie-breaker).
        $rules=$this->query('SELECT day_type,starts_at,ends_at,multiplier FROM pricing_rules WHERE is_active=1 ORDER BY priority DESC,id')->fetchAll();
        $base=0.0; $hours=[];
        for ($i=0;$i<$duration;$i++) {
            $hour=$start->modify("+$i hours");
            $dayType=(int)$hour->format('N')>=6?'weekend':'weekday';
            $time=$hour->format('H:i:s'); $multiplier=1.0;
            foreach ($rules as $rule) {
                if (in_array($rule['day_type'],[$dayType,'any'],true) && $rule['starts_at']<=$time && $rule['ends_at']>$time) { $multiplier=(float)$rule['multiplier']; break; }
            }
            $line=round((float)$room['hourly_rate']*$multiplier,2);
            $base+=$line;
            $hours[]=['at'=>$hour->format('Y-m-d H:i:s'),'hourly_rate'=>$line];
        }
        $services=$this->services()->selected($serviceIds);
        $serviceTotal=round(array_sum(array_map(static fn($item)=>(float)$item['price'],$services)),2);
        $promo=$this->promos()->find($code,$existingPromo,$locked);
        $discount=$this->promos()->discount($promo,round($base+$serviceTotal,2));
        return [
            'room'=>$room,'starts_at'=>$start->format('Y-m-d H:i:s'),'duration_hours'=>$duration,
            'hours'=>$hours,'services'=>$services,'base_amount'=>round($base,2),'services_amount'=>$serviceTotal,
            'discount_amount'=>round($discount,2),'total_price'=>round(max(0,$base+$serviceTotal-$discount),2),
            'promo'=>$promo?['id'=>(int)$promo['id'],'code'=>$promo['code'],'type'=>$promo['discount_type'],'value'=>$promo['discount_value']]:null
        ];
    }

    public function list(int $userId): array
    {
        $items=$this->query('SELECT b.id,r.name AS room,b.room_id,b.starts_at,b.duration_hours,b.total_price,b.discount_amount,b.options,b.payment_method,b.payment_status,b.status,b.created_at,rv.id AS review_id,rv.rating,rv.comment,rv.moderation_status FROM bookings b JOIN rooms r ON r.id=b.room_id LEFT JOIN reviews rv ON rv.booking_id=b.id WHERE b.user_id=? ORDER BY b.created_at DESC',[$userId])->fetchAll();
        foreach ($items as &$item) $item['services']=$this->services()->bookingItems((int)$item['id']);
        return ['bookings'=>$items];
    }

    public function create(int $userId,array $data): array
    {
        [$roomId,$start,$duration,$ids,$code]=$this->input($data);
        $payment=Validator::choice($data['payment_method']??'','payment_method',['onsite','sbp']);
        return Database::transaction($this->pdo,function()use($userId,$roomId,$start,$duration,$ids,$code,$payment){
            // Global order: room -> booking (if any) -> promo. All overlapping writers take room lock.
            $this->hall()->lock($roomId);
            $quote=$this->calculate($roomId,$start,$duration,$ids,$code,null,null,true);
            $promoId=$quote['promo']['id']??null;
            $options=['Basic light'=>'basic_light','RGB light'=>'rgb','Smoke machine'=>'smoke'];
            $option='none';
            foreach ($quote['services'] as $service) if (isset($options[$service['name']])) { $option=$options[$service['name']]; break; }
            $this->query('INSERT INTO bookings(user_id,room_id,starts_at,duration_hours,total_price,discount_amount,promo_id,options,payment_method) VALUES(?,?,?,?,?,?,?,?,?)',[$userId,$roomId,$quote['starts_at'],$duration,$quote['total_price'],$quote['discount_amount'],$promoId,$option,$payment]);
            $id=(int)$this->pdo->lastInsertId();
            foreach ($quote['services'] as $service) $this->query('INSERT INTO booking_services(booking_id,service_id,quantity,unit_price) VALUES(?,?,1,?)',[$id,$service['id'],$service['price']]);
            if ($promoId!==null) $this->promos()->redeem($promoId,$id,$userId,$quote['discount_amount']);
            $this->query('INSERT INTO payments(booking_id,amount,method,status) VALUES(?,?,?,?)',[$id,$quote['total_price'],$payment,'pending']);
            $this->notifications()->create($userId,$id,'booking_created','Booking received','Your booking request is waiting for studio confirmation.');
            return ['message'=>'Booking request sent.','booking_id'=>$id,'quote'=>$quote];
        });
    }

    /** Discover immutable room id before starting a transaction, then lock room BEFORE booking. */
    private function withLockedBooking(int $id,?int $userId,callable $work): array
    {
        $sql='SELECT room_id FROM bookings WHERE id=?'; $params=[$id];
        if ($userId!==null) { $sql.=' AND user_id=?'; $params[]=$userId; }
        $roomId=$this->query($sql,$params)->fetchColumn();
        if ($roomId===false) throw new ApiException(404,'Booking not found.');
        return Database::transaction($this->pdo,function()use($id,$userId,$roomId,$work){
            $this->hall()->lock((int)$roomId);
            $sql='SELECT * FROM bookings WHERE id=?'; $params=[$id];
            if($userId!==null){$sql.=' AND user_id=?';$params[]=$userId;}
            $row=$this->query($sql.' FOR UPDATE',$params)->fetch();
            if (!$row) throw new ApiException(404,'Booking not found.');
            if ((int)$row['room_id']!==(int)$roomId) throw new ApiException(409,'Booking changed. Retry.');
            return $work($row);
        });
    }

    public function change(int $userId,array $data): array
    {
        $id=Validator::int($data['id']??null,'id');
        $action=Validator::choice($data['action']??'','action',['cancel','reschedule']);
        $start=$action==='reschedule'?Validator::dateTime($data['starts_at']??'','starts_at',true):null;
        return $this->withLockedBooking($id,$userId,function(array $booking)use($id,$userId,$action,$start){
            if($action==='cancel'){
                if($booking['status']!=='new') throw new ApiException(409,'Only new bookings can be cancelled here.');
                $this->cancel($id,$userId,'Your booking request has been cancelled.');
                return ['message'=>'Booking cancelled.'];
            }
            if (!in_array($booking['status'],['new','scheduled'],true) || (new DateTimeImmutable($booking['starts_at']))->getTimestamp()-time()<=86400) throw new ApiException(409,'Rescheduling is available more than 24 hours before the booking.');
            $ids=array_map('intval',array_column($this->services()->bookingItems($id),'id'));
            $promoId=$booking['promo_id']===null?null:(int)$booking['promo_id'];
            $code=$promoId===null?'':($this->promos()->code($promoId)??'');
            $quote=$this->calculate((int)$booking['room_id'],$start,(int)$booking['duration_hours'],$ids,$code,$id,$promoId,true);
            if ($booking['payment_status']==='paid' && abs((float)$booking['total_price']-$quote['total_price'])>0.005) throw new ApiException(409,'The price of a paid booking cannot change automatically. Contact the studio.');
            $this->query('UPDATE bookings SET starts_at=?,total_price=?,discount_amount=? WHERE id=?',[$quote['starts_at'],$quote['total_price'],$quote['discount_amount'],$id]);
            foreach($quote['services'] as $service) $this->query('UPDATE booking_services SET unit_price=? WHERE booking_id=? AND service_id=?',[$service['price'],$id,$service['id']]);
            if($promoId!==null) $this->query('UPDATE promo_redemptions SET discount_amount=? WHERE booking_id=?',[$quote['discount_amount'],$id]);
            $this->query("UPDATE payments SET amount=? WHERE booking_id=? AND status='pending'",[$quote['total_price'],$id]);
            $this->notifications()->create($userId,$id,'booking_rescheduled','Booking rescheduled','Your booking date and time have been updated.');
            return ['message'=>'Booking rescheduled.'];
        });
    }

    private function cancel(int $id,int $userId,string $message): void
    {
        $this->query("UPDATE bookings SET status='cancelled' WHERE id=?",[$id]);
        $this->query("UPDATE payments SET status='refunded' WHERE booking_id=? AND status='pending'",[$id]);
        $this->notifications()->create($userId,$id,'booking_cancelled','Booking cancelled',$message);
    }

    public function adminChange(array $data): array
    {
        $id=Validator::int($data['id']??null,'id');
        $payment=isset($data['payment_status'])?Validator::choice($data['payment_status'],'payment_status',['unpaid','paid']):null;
        $status=$payment===null?Validator::choice($data['status']??'','status',['new','scheduled','completed','cancelled']):null;
        return $this->withLockedBooking($id,null,function(array $booking)use($id,$payment,$status){
            if ($payment!==null) {
                $this->query('UPDATE bookings SET payment_status=? WHERE id=?',[$payment,$id]);
                $this->query("UPDATE payments SET status=? WHERE booking_id=? AND status IN ('pending','paid')",[$payment==='paid'?'paid':'pending',$id]);
                return ['message'=>'Payment status updated.'];
            }
            if($status===$booking['status']) return ['message'=>'Booking status updated.'];
            // Admin reactivation must perform the same overlap test, or it could bypass booking locks.
            if (in_array($status,['new','scheduled'],true) && !in_array($booking['status'],['new','scheduled'],true)){
                $this->hall()->active((int)$booking['room_id']);
                $this->hall()->assertAvailable((int)$booking['room_id'],new DateTimeImmutable($booking['starts_at']),(int)$booking['duration_hours'],$id);
            }
            $userId=(int)$booking['user_id'];
            if($status==='cancelled') $this->cancel($id,$userId,'The studio has cancelled your booking.');
            else {
                $this->query('UPDATE bookings SET status=? WHERE id=?',[$status,$id]);
                $titles=['scheduled'=>'Booking confirmed','completed'=>'Booking completed','new'=>'Booking status updated'];
                $messages=['scheduled'=>'The studio has confirmed your booking.','completed'=>'Your studio session is complete. You can leave a review.','new'=>'Your booking status has changed.'];
                $this->notifications()->create($userId,$id,'booking_'.$status,$titles[$status],$messages[$status]);
            }
            return ['message'=>'Booking status updated.'];
        });
    }
}
