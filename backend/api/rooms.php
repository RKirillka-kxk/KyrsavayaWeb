<?php
require_once __DIR__ . '/_bootstrap.php';

$pdo = db();
$action = $_GET['action'] ?? '';

if ($action === 'rooms') {
    $rows = $pdo->query(
        "SELECT id, number, type, capacity, price, status
         FROM rooms
         WHERE busy = 0 AND status = 'free'
         ORDER BY price ASC"
    )->fetchAll();
    respond(200, ['ok' => true, 'rooms' => $rows]);
}

respond(400, ['ok' => false, 'error' => 'Неизвестный action']);
