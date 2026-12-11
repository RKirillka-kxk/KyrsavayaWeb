<?php
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <title>PHP API · МИВлГУ</title>
  <style>
    body { font-family: "Segoe UI", system-ui, sans-serif; max-width: 720px; margin: 48px auto; color: #122033; }
    a { color: #1f5fa8; }
    code { background: #e7eef6; padding: 2px 6px; border-radius: 6px; }
  </style>
</head>
<body>
  <h1>PHP <?= PHP_VERSION ?></h1>
  <p>Это бэкенд учебного стенда. Интерфейс React: <a href="http://localhost:5173">http://localhost:5173</a></p>
  <ul>
    <li><a href="/db.php">/db.php</a> — клиент базы (как phpMyAdmin)</li>
    <li><a href="/api/ping.php">/api/ping.php</a> — проверка API</li>
    <li><a href="/api/notes.php">/api/notes.php</a> — заметки в SQLite</li>
    <li><a href="/info.php">/info.php</a> — phpinfo()</li>
  </ul>
  <p>Код этого файла: <code>backend/index.php</code></p>
</body>
</html>
