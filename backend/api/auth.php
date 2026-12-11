<?php
require_once __DIR__ . '/_bootstrap.php';

$pdo = db();
$in  = json_input();
$action = $_GET['action'] ?? '';

switch ($action) {

    case 'register':
        $username = trim($in['username'] ?? '');
        $password = (string)($in['password'] ?? '');
        if (mb_strlen($username) < 3) respond(400, ['ok' => false, 'error' => 'Логин минимум 3 символа']);
        if (strlen($password) < 6)    respond(400, ['ok' => false, 'error' => 'Пароль минимум 6 символов']);
        try {
            $stmt = $pdo->prepare("INSERT INTO hotel_users (username, password_hash, role) VALUES (?, ?, 'user')");
            $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
            respond(201, ['ok' => true, 'message' => 'Пользователь создан']);
        } catch (PDOException $e) {
            respond(409, ['ok' => false, 'error' => 'Такой логин уже занят']);
        }

    case 'login':
        $username = trim($in['username'] ?? '');
        $password = (string)($in['password'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM hotel_users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(401, ['ok' => false, 'error' => 'Неверный логин или пароль']);
        }
        $token = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare('INSERT INTO hotel_sessions (token, user_id) VALUES (?, ?)');
        $stmt->execute([$token, $user['id']]);
        respond(200, ['ok' => true, 'token' => $token, 'role' => $user['role'], 'username' => $user['username']]);

    case 'me':
        $user = require_user($pdo);
        respond(200, ['ok' => true, 'user' => $user]);

    case 'logout':
        $token = bearer_token();
        $stmt = $pdo->prepare('DELETE FROM hotel_sessions WHERE token = ?');
        $stmt->execute([$token]);
        respond(200, ['ok' => true, 'message' => 'Вы вышли из системы']);

    default:
        respond(400, ['ok' => false, 'error' => 'Неизвестный action']);
}
