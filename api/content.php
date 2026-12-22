<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Catalog};

Api::run(static function (): array {
    Request::requireMethod('GET');
    return (new Catalog())->get();
});
