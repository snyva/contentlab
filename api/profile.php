<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Session, User};

Api::run(static function (): array {
    Request::requireMethod('GET','PATCH');
    $id=(int)Session::user()['id'];
    $users=new User();
    return Request::method()==='GET'?$users->profile($id):$users->update($id,Request::json());
});
