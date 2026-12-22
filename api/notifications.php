<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Session, Notification};

Api::run(static function (): array {
    Request::requireMethod('GET','PATCH');
    $id=(int)Session::user()['id'];
    $notifications=new Notification();
    return Request::method()==='GET'?$notifications->list($id):$notifications->markRead($id,Request::json());
});
