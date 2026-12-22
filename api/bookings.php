<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Session, Booking};

Api::run(static function (): array {
    Request::requireMethod('GET','POST','PATCH');
    $id=(int)Session::user()['id'];
    $bookings=new Booking();
    return match(Request::method()) {'GET'=>$bookings->list($id),'POST'=>$bookings->create($id,Request::json()),'PATCH'=>$bookings->change($id,Request::json())};
}, 201);
