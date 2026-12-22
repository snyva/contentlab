<?php
declare(strict_types=1);
namespace ContentLab;

final class Request
{
    public static function method(): string { return $_SERVER['REQUEST_METHOD'] ?? 'GET'; }

    public static function requireMethod(string ...$allowed): void
    {
        if (!in_array(self::method(), $allowed, true)) {
            header('Allow: ' . implode(', ', $allowed));
            throw new ApiException(405, 'Method not allowed.');
        }
    }

    public static function json(): array
    {
        try {
            $value = json_decode(file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException(400, 'Invalid JSON.');
        }
        if (!$value instanceof \stdClass) throw new ApiException(400, 'Expected a JSON object.');
        // Decode nested JSON lists as arrays, too.
        return json_decode(json_encode($value, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
