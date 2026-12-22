<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Session, Review};

Api::run(static function (): array {
    Request::requireMethod('POST','PATCH','DELETE');
    $id=(int)Session::user()['id'];
    $reviews=new Review();
    return match(Request::method()) {'POST'=>$reviews->create($id,Request::json()),'PATCH'=>$reviews->update($id,Request::json()),'DELETE'=>$reviews->delete($id,$_GET)};
}, 201);
