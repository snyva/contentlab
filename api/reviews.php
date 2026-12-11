<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
$current=user();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $data=body(); $rating=filter_var($data['rating']??null,FILTER_VALIDATE_INT); $comment=trim((string)($data['comment']??'')); $bookingId=filter_var($data['booking_id']??null,FILTER_VALIDATE_INT) ?: 0;
    if (!$rating || $rating<1 || $rating>5 || mb_strlen($comment)<5 || mb_strlen($comment)>2000) out(['message'=>'Rating must be 1–5 and comment 5–2000 characters.'],422);
    $query=db()->prepare("INSERT INTO reviews(booking_id,user_id,rating,comment) SELECT id,user_id,?,? FROM bookings WHERE id=? AND user_id=? AND status='completed'");
    $query->execute([$rating,$comment,$bookingId,$current['id']]);
    if (!$query->rowCount()) out(['message'=>'A review can only be added to a completed booking, once.'],422);
    out(['message'=>'Review submitted for moderation.'],201);
}
if ($_SERVER['REQUEST_METHOD']==='PATCH' || $_SERVER['REQUEST_METHOD']==='DELETE') {
    $data=$_SERVER['REQUEST_METHOD']==='PATCH'?body():['id'=>$_GET['id']??0];
    $id=filter_var($data['id']??null,FILTER_VALIDATE_INT)?:0;
    $check=db()->prepare("SELECT rv.id FROM reviews rv JOIN bookings b ON b.id=rv.booking_id WHERE rv.id=? AND rv.user_id=? AND b.status='completed'"); $check->execute([$id,$current['id']]);
    if (!$check->fetch()) out(['message'=>'Review not found.'],404);
    if ($_SERVER['REQUEST_METHOD']==='DELETE') { db()->prepare('DELETE FROM reviews WHERE id=? AND user_id=?')->execute([$id,$current['id']]); out(['message'=>'Review deleted.']); }
    $rating=filter_var($data['rating']??null,FILTER_VALIDATE_INT); $comment=trim((string)($data['comment']??''));
    if (!$rating || $rating<1 || $rating>5 || mb_strlen($comment)<5 || mb_strlen($comment)>2000) out(['message'=>'Rating must be 1–5 and comment 5–2000 characters.'],422);
    db()->prepare("UPDATE reviews SET rating=?,comment=?,moderation_status='pending' WHERE id=? AND user_id=?")->execute([$rating,$comment,$id,$current['id']]);
    out(['message'=>'Review updated and submitted for moderation.']);
}
method('POST');
