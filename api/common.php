<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

// Prefer PHP's configured folder, then a project-local writable folder, then system temp.
$sessionPaths = [
    session_save_path(),
    __DIR__ . '/../var/sessions',
    sys_get_temp_dir(),
];
$sessionReady = false;
foreach ($sessionPaths as $candidatePath) {
    if ($candidatePath === '') {
        continue;
    }
    if (!is_dir($candidatePath)) {
        @mkdir($candidatePath, 0700, true);
    }
    if (is_dir($candidatePath) && is_writable($candidatePath)) {
        session_save_path($candidatePath);
        $sessionReady = true;
        break;
    }
}
if (!$sessionReady) {
    http_response_code(500);
    echo json_encode(
        ['message' => 'Не удалось подготовить папку для сессий ContentLab. Проверьте права на запись.'],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

session_start();

set_exception_handler(static function (Throwable $exception): void {
    error_log((string) $exception);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(
        ['message' => 'Внутренняя ошибка сервера. Проверьте подключение к базе данных.'],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
});

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $configFile = __DIR__ . '/../config.php';
        if (!is_file($configFile)) {
            throw new RuntimeException('Не найден config.php');
        }
        $config = require $configFile;
        self::$connection = new PDO(
            $config['dsn'],
            $config['db_user'],
            $config['db_password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        return self::$connection;
    }
}

function db(): PDO
{
    return Database::connection();
}

function body(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        out(['message' => 'Некорректный JSON'], 400);
    }
    return $data;
}

function out(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function user(): array
{
    if (empty($_SESSION['user'])) {
        out(['message' => 'Войдите в систему'], 401);
    }
    return $_SESSION['user'];
}

function admin(): array
{
    $currentUser = user();
    if ($currentUser['role'] !== 'admin') {
        out(['message' => 'Недостаточно прав'], 403);
    }
    return $currentUser;
}

function method(string $expected): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $expected) {
        out(['message' => 'Метод не поддерживается'], 405);
    }
}
