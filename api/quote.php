<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Booking};

Api::run(static function (): array {
    Request::requireMethod('POST');
    return (new Booking())->quote(Request::json());
});
