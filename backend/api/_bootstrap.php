<?php
declare(strict_types=1);

define('DB_PATH', '/var/www/html/data/app.db');

function send_headers(int $code): void {
    http_response_code($code);
    if (!isset($_SERVER['HTTP_ORIGIN'])) return;
    header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    send_headers(200);
    exit;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

function respond(int $code, array $data): void {
    send_headers($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_input(): array {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw ?: '', true);
    return is_array($d) ? $d : $_POST;
}

function bearer_token(): string {
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $k) {
        $h = $_SERVER[$k] ?? '';
        if ($h !== '') {
            if (stripos($h, 'Bearer ') === 0) return trim(substr($h, 7));
            return trim($h);
        }
    }
    return '';
}

function current_user(PDO $pdo): ?array {
    static $cached = false;
    if ($cached !== false) return $cached;
    $token = bearer_token();
    if ($token === '') return null;
    $stmt = $pdo->prepare(
        'SELECT u.id, u.username, u.role
         FROM hotel_users u
         JOIN hotel_sessions s ON s.user_id = u.id
         WHERE s.token = ?'
    );
    $stmt->execute([$token]);
    $u = $stmt->fetch();
    $cached = $u ?: null;
    return $cached;
}

function require_user(PDO $pdo): array {
    $u = current_user($pdo);
    if (!$u) respond(401, ['ok' => false, 'error' => 'Требуется авторизация']);
    return $u;
}

function require_admin(PDO $pdo): array {
    $u = require_user($pdo);
    if ($u['role'] !== 'admin') respond(403, ['ok' => false, 'error' => 'Доступ только для администратора']);
    return $u;
}

function status_name(string $s): string {
    return [
        'new' => 'Новая', 'confirmed' => 'Подтверждена', 'occupied' => 'Гость проживает',
        'completed' => 'Завершена', 'rejected' => 'Отклонена', 'cancelled' => 'Отменена',
    ][$s] ?? $s;
}
