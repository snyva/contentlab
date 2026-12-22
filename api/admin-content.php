<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Session, Catalog};

Api::run(static function (): array {
    Request::requireMethod('GET','POST','PATCH');
    Session::admin();
    $catalog=new Catalog();
    return Request::method()==='GET'?$catalog->get(true):$catalog->save(Request::json());
});
