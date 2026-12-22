<?php
declare(strict_types=1);
namespace ContentLab;

final class ApiException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
