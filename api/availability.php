<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Hall};

Api::run(static function (): array {
    Request::requireMethod('GET');
    return (new Hall())->availability($_GET);
});
