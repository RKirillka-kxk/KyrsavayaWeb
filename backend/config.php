<?php
declare(strict_types=1);

/**
 * Учебная база данных.
 *
 * SQLite: один файл, сервера нет. Логин и пароль защищают клиент
 * http://localhost:8080/db.php (как в phpMyAdmin), а не сам файл .db.
 *
 * Начальные значения можно задать здесь. Если студенты зададут доступы
 * в клиенте, они сохранятся в data/db-auth.json и будут важнее этих констант.
 */
const DB_DRIVER = 'sqlite';
const DB_FILE = __DIR__ . '/data/app.db';
const DB_DSN = 'sqlite:' . DB_FILE;
const DB_USER = '';
const DB_PASSWORD = '';
const DB_NAME = 'app.db';
const DB_AUTH_FILE = __DIR__ . '/data/db-auth.json';

function mivlgu_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dir = dirname(DB_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать каталог data');
    }

    $pdo = new PDO(DB_DSN, '', '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS notes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            text TEXT NOT NULL,
            created_at TEXT NOT NULL
        )'
    );

    return $pdo;
}

function mivlgu_auth_load(): array
{
    if (is_file(DB_AUTH_FILE)) {
        $data = json_decode((string) file_get_contents(DB_AUTH_FILE), true);
        if (is_array($data) && isset($data['user'], $data['password_hash'])) {
            return [
                'user' => (string) $data['user'],
                'password_hash' => (string) $data['password_hash'],
                'source' => 'file',
            ];
        }
    }

    if (DB_USER !== '') {
        return [
            'user' => DB_USER,
            'password_hash' => '',
            'source' => 'config',
        ];
    }

    return ['user' => '', 'password_hash' => '', 'source' => 'none'];
}

function mivlgu_auth_configured(): bool
{
    return mivlgu_auth_load()['user'] !== '';
}

function mivlgu_auth_save(string $user, string $password): void
{
    $user = trim($user);
    if ($user === '' || $password === '') {
        throw new InvalidArgumentException('Логин и пароль не должны быть пустыми');
    }

    $dir = dirname(DB_AUTH_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось сохранить доступы');
    }

    $payload = json_encode([
        'user' => $user,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($payload === false || file_put_contents(DB_AUTH_FILE, $payload) === false) {
        throw new RuntimeException('Не удалось записать файл доступов');
    }
}

function mivlgu_auth_verify(string $user, string $password): bool
{
    $auth = mivlgu_auth_load();
    if ($auth['user'] === '') {
        return false;
    }
    if (!hash_equals($auth['user'], $user)) {
        return false;
    }
    if ($auth['source'] === 'config') {
        return hash_equals(DB_PASSWORD, $password);
    }
    return password_verify($password, $auth['password_hash']);
}

function mivlgu_logged_in(): bool
{
    return isset($_SESSION['db_user']) && is_string($_SESSION['db_user']) && $_SESSION['db_user'] !== '';
}
