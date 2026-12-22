<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use ContentLab\{ApiException,Booking,Hall,Promocode,Analytics,Review,Notification,Catalog};

function db(): PDO {
    $dsn=getenv('CONTENTLAB_TEST_DSN');
    if(!$dsn || !preg_match('/dbname=[a-zA-Z0-9_]*test[a-zA-Z0-9_]*(?:;|$)/i',$dsn)) throw new RuntimeException('Use a disposable database with test in its name.');
    return new PDO($dsn,getenv('CONTENTLAB_TEST_USER')?:'root',getenv('CONTENTLAB_TEST_PASSWORD')?:'',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false
    ]);
}
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function worker(array $job): int {
    try {
        $booking=new Booking(db());
        if($job['op']==='create') $booking->create($job['user'],$job['data']);
        else $booking->change($job['user'],$job['data']);
        echo '201'; return 0;
    } catch(ApiException $e){echo $e->status;return 0;}
}
if(($argv[1]??'')==='worker') exit(worker(json_decode(base64_decode($argv[2]),true,512,JSON_THROW_ON_ERROR)));
function runPair(PDO $pdo,array $jobs,string $lock,array $params):array{
    $pdo->beginTransaction(); $q=$pdo->prepare($lock);$q->execute($params);$q->fetch();
    $workers=[];
    try {
        foreach($jobs as $job){
            $command=[PHP_BINARY];
            // Windows OSP may have a custom extension_dir and no usable default CLI ini.
            $extra=getenv('CONTENTLAB_TEST_PHP_ARGS');
            if($extra) $command=array_merge($command,json_decode($extra,true,512,JSON_THROW_ON_ERROR));
            $command=array_merge($command,[__FILE__,'worker',base64_encode(json_encode($job,JSON_THROW_ON_ERROR))]);
            $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($process))throw new RuntimeException('Cannot start worker');
            fclose($pipes[0]);$workers[]=[$process,$pipes];
        }
        usleep(300000);
        $pdo->commit();
        $statuses=[];
        foreach($workers as [$process,$pipes]){
            $out=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);
            fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
            check($exit===0 && ctype_digit($out),'Worker failed: '.$out.' '.$err);
            $statuses[]=(int)$out;
        }
        sort($statuses);return $statuses;
    }finally{if($pdo->inTransaction())$pdo->rollBack();}
}
$pdo=db(); $booking=new Booking($pdo);$prefix=bin2hex(random_bytes(5));
$users=[];
for($i=0;$i<2;$i++){
    $q=$pdo->prepare("INSERT INTO users(login,password_hash,full_name,phone,email,consent_at) VALUES(?,?,?,?,?,NOW())");
    $q->execute([$prefix.$i,password_hash('testpass123',PASSWORD_DEFAULT),'Test User','+79991234567',$prefix.$i.'@example.invalid']);
    $users[]=(int)$pdo->lastInsertId();
}
$day=(new DateTimeImmutable('+40 days'))->format('Y-m-d');
$day2=(new DateTimeImmutable('+41 days'))->format('Y-m-d');
$day3=(new DateTimeImmutable('+42 days'))->format('Y-m-d');
$data=fn($room,$day,$time='10:00',$promo='')=>['room_id'=>$room,'starts_at'=>$day.'T'.$time,'duration_hours'=>2,'service_ids'=>[1,2],'promo_code'=>$promo,'payment_method'=>'onsite'];
$job=fn($user,$payload)=>['op'=>'create','user'=>$user,'data'=>$payload];
$statuses=runPair($pdo,[$job($users[0],$data(1,$day)),$job($users[1],$data(1,$day))],'SELECT id FROM rooms WHERE id=? FOR UPDATE',[1]);
check($statuses===[201,409],'Overlapping booking race: '.json_encode($statuses));
echo "Concurrent overlapping bookings: 201 + 409\n";
$code='TEST'.strtoupper($prefix);
(new Promocode($pdo))->create(['code'=>$code,'discount_type'=>'percent','discount_value'=>10,'valid_from'=>date('Y-m-d H:i:s',time()-3600),'valid_until'=>date('Y-m-d H:i:s',time()+86400),'usage_limit'=>1]);
$statuses=runPair($pdo,[$job($users[0],$data(1,$day2,'10:00',$code)),$job($users[1],$data(2,$day2,'10:00',$code))],'SELECT id FROM promo_codes WHERE code=? FOR UPDATE',[$code]);
check($statuses===[201,409],'Promo race: '.json_encode($statuses));
$q=$pdo->prepare('SELECT usage_count FROM promo_codes WHERE code=?');$q->execute([$code]);check((int)$q->fetchColumn()===1,'Promo count');
$q=$pdo->prepare('SELECT COUNT(*) FROM promo_redemptions pr JOIN promo_codes p ON p.id=pr.promo_id WHERE p.code=?');$q->execute([$code]);check((int)$q->fetchColumn()===1,'Redemption count');
echo "Concurrent last promo use in distinct halls: 201 + 409, count=1\n";
$created=$booking->create($users[0],$data(1,$day3,'10:00'));
$id=$created['booking_id'];
$statuses=runPair($pdo,[
 ['op'=>'change','user'=>$users[0],'data'=>['id'=>$id,'action'=>'reschedule','starts_at'=>$day3.'T15:00']],
 $job($users[1],$data(1,$day3,'15:00'))
],'SELECT id FROM rooms WHERE id=? FOR UPDATE',[1]);
check($statuses===[201,409],'Reschedule race: '.json_encode($statuses));
echo "Concurrent reschedule vs create: success + 409\n";
$booking->adminChange(['id'=>$id,'status'=>'completed']);
$review=new Review($pdo);$review->create($users[0],['booking_id'=>$id,'rating'=>5,'comment'=>'Test review.']);
$q=$pdo->prepare('SELECT id FROM reviews WHERE booking_id=?');$q->execute([$id]);$review->moderate(['id'=>(int)$q->fetchColumn(),'status'=>'approved']);
check(count((new Catalog($pdo))->get()['reviews'])>0,'review missing');
check((new Notification($pdo))->list($users[0])['unread_count']>0,'notifications missing');
check(isset((new Analytics($pdo))->report(['from'=>$day,'to'=>$day3])['stats']),'analytics missing');
echo "Reviews, moderation, notifications, analytics: passed\n";
echo "Integration: all scenarios passed. Disposable data retained for inspection.\n";
