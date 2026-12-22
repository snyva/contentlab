<?php
declare(strict_types=1);
namespace ContentLab;

use PDOException;
use Throwable;

final class Api
{
    public static function run(callable $controller, int $postStatus = 200): void
    {
        ini_set('display_errors', '0');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            Session::start();
            $result = $controller();
            $status = Request::method() === 'POST' ? $postStatus : 200;
            self::respond($result, $status);
        } catch (ApiException $e) {
            $data = ['message' => $e->getMessage()];
            if ($e->field !== null) $data['field'] = $e->field;
            self::respond($data, $e->status);
        } catch (PDOException $e) {
            $driverCode = (int)($e->errorInfo[1] ?? 0);
            if (in_array($driverCode, [1062, 1205, 1213], true)) {
                self::respond(['message' => 'Conflict. Refresh the data and try again.'], 409);
            } else {
                error_log((string)$e);
                self::respond(['message' => 'Internal server error.'], 500);
            }
        } catch (Throwable $e) {
            error_log((string)$e);
            self::respond(['message' => 'Internal server error.'], 500);
        }
    }

    private static function respond(array $data, int $status): void
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
