<?php
declare(strict_types=1);
namespace ContentLab;

use DateTimeImmutable;
use DatePeriod;
use DateInterval;

final class Analytics extends Repository
{
    public function report(array $filters): array
    {
        $from=Validator::date($filters['from']??date('Y-m-01'),'from')->format('Y-m-d');
        $to=Validator::date($filters['to']??date('Y-m-d'),'to')->format('Y-m-d');
        if($to<$from) Validator::fail('to','Invalid analytics date range.');
        $periodStart=new DateTimeImmutable($from); $periodEnd=new DateTimeImmutable($to);
        if($periodStart->diff($periodEnd)->days>3660) Validator::fail('to','Analytics period cannot exceed 10 years.');
        $where=' WHERE b.starts_at>=? AND b.starts_at<?'; $periodParams=[$from,$periodEnd->modify('+1 day')->format('Y-m-d')]; $params=$periodParams;
        if(!empty($filters['status'])) { $where.=' AND b.status=?'; $params[]=Validator::choice($filters['status'],'status',['new','scheduled','completed','cancelled']); }
        if(!empty($filters['room_id'])) { $where.=' AND b.room_id=?'; $params[]=Validator::int($filters['room_id'],'room_id'); }
        if(!empty($filters['search'])) { $needle='%'.Validator::text($filters['search'],'search',0,160).'%'; $where.=' AND (u.full_name LIKE ? OR u.phone LIKE ?)'; $params[]=$needle; $params[]=$needle; }
        $bookings=$this->query("SELECT b.id,u.full_name,u.phone,r.name AS room,b.room_id,b.starts_at,b.duration_hours,b.total_price,b.discount_amount,b.payment_method,b.payment_status,b.status,b.created_at FROM bookings b JOIN users u ON u.id=b.user_id JOIN rooms r ON r.id=b.room_id $where ORDER BY b.starts_at DESC",$params)->fetchAll();
        $stats=$this->query("SELECT COUNT(*) AS total,SUM(b.status='new') AS new,SUM(b.status='scheduled' AND DATE(b.starts_at)=CURDATE()) AS today,SUM(b.payment_status='paid') AS paid_count,COALESCE(SUM(CASE WHEN b.payment_status='paid' THEN b.total_price ELSE 0 END),0) AS revenue FROM bookings b JOIN users u ON u.id=b.user_id $where",$params)->fetch();
        $popularity=$this->query('SELECT r.name AS room,COUNT(b.id) AS total FROM rooms r LEFT JOIN bookings b ON b.room_id=r.id AND b.starts_at>=? AND b.starts_at<? GROUP BY r.id,r.name ORDER BY r.id',$periodParams)->fetchAll();
        $popularService=$this->query('SELECT s.name,COALESCE(SUM(CASE WHEN b.id IS NOT NULL THEN bs.quantity ELSE 0 END),0) AS total FROM services s LEFT JOIN booking_services bs ON bs.service_id=s.id LEFT JOIN bookings b ON b.id=bs.booking_id AND b.starts_at>=? AND b.starts_at<? GROUP BY s.id,s.name ORDER BY total DESC LIMIT 1',$periodParams)->fetch();
        $revenue=$this->query("SELECT DATE_FORMAT(b.starts_at,'%Y-%u') AS period,MIN(DATE(b.starts_at)) AS label,COALESCE(SUM(CASE WHEN b.payment_status='paid' THEN b.total_price ELSE 0 END),0) AS revenue FROM bookings b WHERE b.starts_at>=? AND b.starts_at<? GROUP BY period ORDER BY period",$periodParams)->fetchAll();
        $scheduleRows=$this->query('SELECT weekday,open_time,close_time FROM room_schedule rs JOIN rooms r ON r.id=rs.room_id WHERE r.is_active=1 AND rs.is_closed=0')->fetchAll();
        $hoursPerWeekday=array_fill(0,7,0.0);
        foreach($scheduleRows as $row) $hoursPerWeekday[(int)$row['weekday']]+=(strtotime($row['close_time'])-strtotime($row['open_time']))/3600;
        $capacity=0.0;
        foreach(new DatePeriod($periodStart,new DateInterval('P1D'),$periodEnd->modify('+1 day')) as $day) $capacity+=$hoursPerWeekday[(int)$day->format('N')-1];
        $occupied=(float)$this->query("SELECT COALESCE(SUM(duration_hours),0) FROM bookings WHERE status IN ('scheduled','completed') AND starts_at>=? AND starts_at<?",$periodParams)->fetchColumn();
        $weekly=array_fill(0,7,0);
        foreach($this->query('SELECT WEEKDAY(starts_at) AS weekday,COUNT(*) AS total FROM bookings WHERE starts_at>=? AND starts_at<? GROUP BY WEEKDAY(starts_at)',$periodParams)->fetchAll() as $row) $weekly[(int)$row['weekday']]=(int)$row['total'];
        return [
            'period'=>['from'=>$from,'to'=>$to],'bookings'=>$bookings,
            'stats'=>['total'=>(int)$stats['total'],'new'=>(int)$stats['new'],'today'=>(int)$stats['today'],'paid_count'=>(int)$stats['paid_count'],'revenue'=>(float)$stats['revenue'],'paid_percent'=>(int)($stats['total']?100*$stats['paid_count']/$stats['total']:0),'occupancy_percent'=>$capacity>0?min(100,round($occupied/$capacity*100,1)):0],
            'room_popularity'=>$popularity,'weekly'=>$weekly,'popular_service'=>$popularService,'revenue_by_week'=>$revenue,'reviews'=>(new Review($this->pdo))->catalog(true)
        ];
    }
}
