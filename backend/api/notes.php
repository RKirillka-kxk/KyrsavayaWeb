<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function json_input(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function respond(array $payload, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

try {
    $pdo = mivlgu_pdo();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $notes = $pdo->query('SELECT id, text, created_at FROM notes ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
        respond(['ok' => true, 'notes' => $notes]);
    }

    if ($method === 'POST') {
        $text = trim((string) (json_input()['text'] ?? ''));
        if ($text === '') {
            respond(['ok' => false, 'error' => 'Текст заметки пустой'], 422);
        }
        $stmt = $pdo->prepare('INSERT INTO notes (text, created_at) VALUES (:text, :created_at)');
        $stmt->execute([
            ':text' => $text,
            ':created_at' => date('c'),
        ]);
        respond(['ok' => true, 'id' => (int) $pdo->lastInsertId()], 201);
    }

    if ($method === 'DELETE') {
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            respond(['ok' => false, 'error' => 'Не указан id'], 422);
        }
        $stmt = $pdo->prepare('DELETE FROM notes WHERE id = :id');
        $stmt->execute([':id' => $id]);
        respond(['ok' => true, 'deleted' => $stmt->rowCount()]);
    }

    respond(['ok' => false, 'error' => 'Метод не поддерживается'], 405);
} catch (Throwable $e) {
    respond(['ok' => false, 'error' => $e->getMessage()], 500);
}
