<?php
require __DIR__ . '/common.php';
method('POST');
$data = body();

$login = trim($data['login'] ?? '');
$password = $data['password'] ?? '';
$fullName = trim($data['full_name'] ?? '');
$phone = trim($data['phone'] ?? '');
$email = trim($data['email'] ?? '');

if (!preg_match('/^[A-Za-z0-9]{6,32}$/', $login)) {
    out(['field' => 'login', 'message' => 'Введите от 6 до 32 латинских букв или цифр'], 422);
}
if (strlen($password) < 8) {
    out(['field' => 'password', 'message' => 'Пароль должен содержать не менее 8 символов'], 422);
}
if (!preg_match('/^[А-Яа-яЁё -]{3,160}$/u', $fullName)) {
    out(['field' => 'full_name', 'message' => 'Укажите ФИО кириллицей'], 422);
}
if (!preg_match('/^\+7\([0-9]{3}\)[0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $phone)) {
    out(['field' => 'phone', 'message' => 'Формат: +7(999)123-45-67'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    out(['field' => 'email', 'message' => 'Проверьте адрес электронной почты'], 422);
}
if (empty($data['consent'])) {
    out(['field' => 'consent', 'message' => 'Необходимо согласие на обработку персональных данных'], 422);
}

try {
    $query = db()->prepare(
        'INSERT INTO users (login, password_hash, full_name, phone, email, consent_at) VALUES (?, ?, ?, ?, ?, NOW())'
    );
    $query->execute([
        $login,
        password_hash($password, PASSWORD_DEFAULT),
        $fullName,
        $phone,
        $email,
    ]);

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) db()->lastInsertId(),
        'role' => 'client',
        'full_name' => $fullName,
    ];
    out(['message' => 'Аккаунт создан', 'role' => 'client']);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        out(['field' => 'login', 'message' => 'Этот логин или email уже используется'], 409);
    }
    throw $exception;
}
