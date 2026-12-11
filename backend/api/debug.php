<?php
require __DIR__ . '/_bootstrap.php';
respond(200, [
    'HTTP_AUTHORIZATION'          => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'REDIRECT_HTTP_AUTHORIZATION' => $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null,
    'ALL_HEADERS'                 => array_keys($_SERVER),
]);
