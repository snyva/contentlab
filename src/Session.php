<?php
declare(strict_types=1);
namespace ContentLab;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        $paths = [session_save_path(), dirname(__DIR__) . '/var/sessions', sys_get_temp_dir()];
        foreach ($paths as $path) {
            if ($path === '') continue;
            if (!is_dir($path)) @mkdir($path, 0700, true);
            if (!is_dir($path) || !is_writable($path)) continue;
            session_save_path($path);
            ini_set('session.use_strict_mode', '1');
            session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
            if (session_start()) return;
        }
        throw new \RuntimeException('Session storage unavailable.');
    }

    public static function user(): array
    {
        if (empty($_SESSION['user'])) throw new ApiException(401, 'Sign in first.');
        return $_SESSION['user'];
    }

    public static function admin(): array
    {
        $user = self::user();
        if ($user['role'] !== 'admin') throw new ApiException(403, 'Access denied.');
        return $user;
    }

    public static function signIn(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id'=>(int)$user['id'], 'role'=>$user['role'], 'full_name'=>$user['full_name']];
    }

    public static function signOut(): array
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        return ['message'=>'Signed out.'];
    }
}
