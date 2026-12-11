<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
$current = user();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $query = db()->prepare('SELECT login,full_name,phone,email FROM users WHERE id=?');
    $query->execute([$current['id']]); out(['profile'=>$query->fetch()]);
}
method('PATCH');
$data = body();
$name = trim((string)($data['full_name'] ?? ''));
$phone = trim((string)($data['phone'] ?? ''));
$email = trim((string)($data['email'] ?? ''));
$password = (string)($data['password'] ?? '');
if (mb_strlen($name) < 3 || mb_strlen($name) > 160) out(['field'=>'full_name','message'=>'Enter a valid full name.'],422);
if (!preg_match('/^\+7\([0-9]{3}\)[0-9]{3}-[0-9]{2}-[0-9]{2}$/D',$phone)) out(['field'=>'phone','message'=>'Phone format: +7(999)123-45-67.'],422);
if (!filter_var($email,FILTER_VALIDATE_EMAIL)) out(['field'=>'email','message'=>'Enter a valid email address.'],422);
if ($password !== '' && strlen($password) < 8) out(['field'=>'password','message'=>'Password must contain at least 8 characters.'],422);
try {
    if ($password !== '') {
        $query = db()->prepare('UPDATE users SET full_name=?,phone=?,email=?,password_hash=? WHERE id=?');
        $query->execute([$name,$phone,$email,password_hash($password,PASSWORD_DEFAULT),$current['id']]);
    } else {
        $query = db()->prepare('UPDATE users SET full_name=?,phone=?,email=? WHERE id=?');
        $query->execute([$name,$phone,$email,$current['id']]);
    }
    $_SESSION['user']['full_name'] = $name;
    out(['message'=>'Profile updated.']);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') out(['field'=>'email','message'=>'This email address is already in use.'],409);
    throw $exception;
}
