<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Session, Booking, Analytics};

Api::run(static function (): array {
    Request::requireMethod('GET','PATCH');
    Session::admin();
    return Request::method()==='GET'?(new Analytics())->report($_GET):(new Booking())->adminChange(Request::json());
});
