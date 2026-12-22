<?php
declare(strict_types=1);
namespace ContentLab;

use DateTimeImmutable;
use Throwable;

final class Hall extends Repository
{
    public function resolve(array $data): int
    {
        if (isset($data['room_id']) && $data['room_id'] !== '') return Validator::int($data['room_id'],'room_id');
        $name=Validator::text($data['room']??'','room',1,100);
        $id=$this->query('SELECT id FROM rooms WHERE name=? AND is_active=1',[$name])->fetchColumn();
        if (!$id) throw new ApiException(404,'Room not found.');
        return (int)$id;
    }

    /** Room row is the mutex for EVERY write that changes availability. */
    public function lock(int $id): array
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Hall lock requires transaction.');
        $row=$this->query('SELECT * FROM rooms WHERE id=? FOR UPDATE',[$id])->fetch();
        if (!$row) throw new ApiException(404,'Room not found.');
        return $row;
    }

    public function active(int $id): array
    {
        $room=$this->query('SELECT id,name,hourly_rate FROM rooms WHERE id=? AND is_active=1',[$id])->fetch();
        if (!$room) throw new ApiException(404,'Room not found.');
        return $room;
    }

    public function unavailableReason(int $id,DateTimeImmutable $start,int $duration,?int $exclude=null): ?string
    {
        $end=$start->modify("+$duration hours");
        $schedule=$this->query('SELECT open_time,close_time,is_closed FROM room_schedule WHERE room_id=? AND weekday=?',[$id,(int)$start->format('N')-1])->fetch();
        if (!$schedule || (int)$schedule['is_closed'] || $start->format('Y-m-d')!==$end->format('Y-m-d') || $start->format('H:i:s')<$schedule['open_time'] || $end->format('H:i:s')>$schedule['close_time']) return 'The selected time is outside this room schedule.';
        $params=[$id,$end->format('Y-m-d H:i:s'),$start->format('Y-m-d H:i:s')];
        $sql="SELECT id FROM bookings WHERE room_id=? AND status IN ('new','scheduled') AND starts_at<? AND TIMESTAMPADD(HOUR,duration_hours,starts_at)>?";
        if ($exclude!==null) { $sql.=' AND id<>?'; $params[]=$exclude; }
        if ($this->query($sql.' LIMIT 1',$params)->fetch()) return 'This room is already booked for the selected time.';
        if ($this->query('SELECT id FROM room_blocks WHERE room_id=? AND starts_at<? AND ends_at>? LIMIT 1',[$id,$params[1],$params[2]])->fetch()) return 'The room is unavailable during the selected time.';
        return null;
    }

    public function assertAvailable(int $id,DateTimeImmutable $start,int $duration,?int $exclude=null): void
    {
        $reason=$this->unavailableReason($id,$start,$duration,$exclude);
        if ($reason!==null) throw new ApiException(409,$reason);
    }

    public function availability(array $data): array
    {
        $id=Validator::int($data['room_id']??null,'room_id');
        $day=Validator::date($data['date']??'');
        $duration=Validator::int($data['duration']??1,'duration',1,12);
        $this->active($id);
        $schedule=$this->query('SELECT open_time,close_time,is_closed FROM room_schedule WHERE room_id=? AND weekday=?',[$id,(int)$day->format('N')-1])->fetch();
        $date=$day->format('Y-m-d'); $slots=[];
        if ($schedule && !(int)$schedule['is_closed']) {
            $open=new DateTimeImmutable($date.' '.$schedule['open_time']);
            $close=new DateTimeImmutable($date.' '.$schedule['close_time']);
            for ($slot=$open;$slot->modify("+$duration hours")<=$close;$slot=$slot->modify('+30 minutes')) {
                $slots[]=['starts_at'=>$slot->format('H:i'),'available'=>$slot>new DateTimeImmutable() && $this->unavailableReason($id,$slot,$duration)===null];
            }
        }
        return ['room_id'=>$id,'date'=>$date,'duration'=>$duration,'slots'=>$slots];
    }

    public function catalog(bool $admin=false): array
    {
        $rooms=$this->query($admin?'SELECT * FROM rooms ORDER BY id':'SELECT id,name,hourly_rate,description,area_m2,ceiling_height_m,basic_equipment,studio_rules,photo_url FROM rooms WHERE is_active=1 ORDER BY id')->fetchAll();
        foreach ($rooms as &$room) {
            $gallery=$this->query('SELECT image_url,alt_text FROM room_gallery WHERE room_id=? ORDER BY sort_order,id',[$room['id']])->fetchAll();
            if ($admin) $room['gallery_urls']=implode("\n",array_column($gallery,'image_url'));
            else $room['gallery']=$gallery;
        }
        return $rooms;
    }

    public function save(array $data): array
    {
        $id=Validator::int($data['id']??0,'id',0);
        $name=Validator::text($data['name']??'','name',1,100);
        $values=[$name,Validator::number($data['hourly_rate']??0,'hourly_rate',0,9999999.99),Validator::text($data['description']??'','description',0,255),Validator::number(($data['area_m2']??'')==''?0:$data['area_m2'],'area_m2',0,99999.99),Validator::number(($data['ceiling_height_m']??'')==''?0:$data['ceiling_height_m'],'ceiling_height_m',0,99.99),Validator::text($data['basic_equipment']??'','basic_equipment'),Validator::text($data['studio_rules']??'','studio_rules'),Validator::imageUrl($data['photo_url']??'','photo_url'),!empty($data['is_active'])?1:0];
        $gallery=null;
        if (array_key_exists('gallery_urls',$data)) {
            $urls=preg_split('/\R/',Validator::text($data['gallery_urls'],'gallery_urls',0,30000));
            $gallery=[];
            foreach ($urls as $url) if (trim($url)!=='') $gallery[]=Validator::imageUrl($url,'gallery_urls');
        }
        return Database::transaction($this->pdo,function()use($id,$name,$values,$gallery){
            if ($id>0) {
                $this->lock($id);
                $this->query('UPDATE rooms SET name=?,hourly_rate=?,description=?,area_m2=?,ceiling_height_m=?,basic_equipment=?,studio_rules=?,photo_url=?,is_active=? WHERE id=?',[...$values,$id]);
            } else {
                $this->query('INSERT INTO rooms(name,hourly_rate,description,area_m2,ceiling_height_m,basic_equipment,studio_rules,photo_url,is_active) VALUES(?,?,?,?,?,?,?,?,?)',$values);
                $id=(int)$this->pdo->lastInsertId();
                for($day=0;$day<7;$day++) $this->query("INSERT INTO room_schedule(room_id,weekday,open_time,close_time) VALUES(?,?,'09:00:00','23:00:00')",[$id,$day]);
            }
            if ($gallery!==null) {
                $this->query('DELETE FROM room_gallery WHERE room_id=?',[$id]);
                foreach ($gallery as $index=>$url) $this->query('INSERT INTO room_gallery(room_id,image_url,alt_text,sort_order) VALUES(?,?,?,?)',[$id,$url,$name.' photo',$index]);
            }
            return ['message'=>'Room saved.','id'=>$id];
        });
    }

    public function saveSchedule(array $data): array
    {
        $id=Validator::int($data['room_id']??null,'room_id');
        $weekday=Validator::int($data['weekday']??null,'weekday',0,6);
        $open=Validator::time($data['open_time']??'09:00','open_time');
        $close=Validator::time($data['close_time']??'23:00','close_time');
        if ($close<=$open) Validator::fail('close_time','Closing time must be after opening time.');
        return Database::transaction($this->pdo,function()use($id,$weekday,$open,$close,$data){
            $this->lock($id);
            $this->query('INSERT INTO room_schedule(room_id,weekday,open_time,close_time,is_closed) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE open_time=VALUES(open_time),close_time=VALUES(close_time),is_closed=VALUES(is_closed)',[$id,$weekday,$open,$close,!empty($data['is_closed'])?1:0]);
            return ['message'=>'Room schedule saved.'];
        });
    }

    public function upload(array $data,mixed $files): array
    {
        $id=Validator::int($data['room_id']??null,'room_id');
        $photos=Validator::photos($files); // validate ALL before moving any
        $folder=dirname(__DIR__).'/uploads/rooms';
        if (!is_dir($folder) && !mkdir($folder,0755,true) && !is_dir($folder)) throw new \RuntimeException('Photo folder unavailable.');
        if (!is_writable($folder)) throw new \RuntimeException('Photo folder is not writable.');
        $stored=[]; $paths=[];
        try {
            return Database::transaction($this->pdo,function()use($id,$data,$photos,$folder,&$stored,&$paths){
                $room=$this->lock($id);
                $sort=(int)$this->query('SELECT COALESCE(MAX(sort_order),-1)+1 FROM room_gallery WHERE room_id=?',[$id])->fetchColumn();
                foreach ($photos as $index=>$photo) {
                    $filename=bin2hex(random_bytes(16)).'.'.$photo['extension'];
                    $path=$folder.DIRECTORY_SEPARATOR.$filename;
                    if (!move_uploaded_file($photo['tmp'],$path)) throw new \RuntimeException('Could not save photo.');
                    $paths[]=$path; $url='/uploads/rooms/'.$filename; $stored[]=$url;
                    $this->query('INSERT INTO room_gallery(room_id,image_url,alt_text,sort_order) VALUES(?,?,?,?)',[$id,$url,$room['name'].' photo '.($index+1),$sort+$index]);
                }
                if (!empty($data['main_photo'])) $this->query('UPDATE rooms SET photo_url=? WHERE id=?',[$stored[0],$id]);
                return ['message'=>'Photos uploaded.','urls'=>$stored];
            });
        } catch(Throwable $e) {
            foreach ($paths as $path) if(is_file($path)) @unlink($path);
            throw $e;
        }
    }
}
