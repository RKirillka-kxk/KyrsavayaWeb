<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

echo json_encode([
    'ok' => true,
    'message' => 'PHP API работает',
    'php' => PHP_VERSION,
    'time' => date('c'),
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
