<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use ContentLab\{Api, Request, Session, Hall};

Api::run(static function (): array {
    Request::requireMethod('POST');
    Session::admin();
    return (new Hall())->upload($_POST,$_FILES['files']??null);
});
