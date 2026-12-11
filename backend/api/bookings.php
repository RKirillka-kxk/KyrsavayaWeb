<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/_bootstrap.php';

$pdo = db();
$in  = json_input();
$action = $_GET['action'] ?? '';

// Статусы, при которых номер занят на даты
define('BUSY_STATUSES', "('new','confirmed','occupied')");

switch ($action) {

    // ---------- Свободные номера на даты ----------
    case 'free':
        $checkIn  = trim($in['check_in']  ?? ($_GET['check_in']  ?? ''));
        $checkOut = trim($in['check_out'] ?? ($_GET['check_out'] ?? ''));
        $needCap  = (int)($in['guests'] ?? ($_GET['guests'] ?? 1));

        if (!strtotime($checkIn) || !strtotime($checkOut) || $checkIn >= $checkOut) {
            respond(400, ['ok' => false, 'error' => 'Некорректные даты']);
        }

        $stmt = $pdo->prepare(
            "SELECT r.id, r.number, r.type, r.capacity, r.price, r.photo
             FROM rooms r
             WHERE r.status = 'free' AND r.busy = 0
               AND r.capacity >= :cap
               AND NOT EXISTS (
                   SELECT 1 FROM bookings b
                   WHERE b.room_id = r.id
                     AND b.status IN " . BUSY_STATUSES . "
                     AND b.check_in < :dOut
                     AND b.check_out > :dIn
               )
             ORDER BY r.price"
        );
        $stmt->execute([':cap' => $needCap, ':dIn' => $checkIn, ':dOut' => $checkOut]);
        $rooms = $stmt->fetchAll();

        respond(200, ['ok' => true, 'rooms' => $rooms]);

    // ---------- Создание брони ----------
    case 'book':
        $user = require_user($pdo);

        $roomId   = (int)($in['room_id'] ?? 0);
        $checkIn  = trim($in['check_in'] ?? '');
        $checkOut = trim($in['check_out'] ?? '');
        $guests   = (int)($in['guests'] ?? 1);

        $name     = trim($in['guest_name'] ?? '');
        $passport = trim($in['guest_passport'] ?? '');
        $phone    = trim($in['guest_phone'] ?? '');
        $email    = trim($in['guest_email'] ?? '');
        $comment  = trim($in['guest_comment'] ?? '');

        if ($name === '' || $passport === '' || $phone === '') {
            respond(400, ['ok' => false, 'error' => 'Заполните ФИО, паспорт и телефон гостя']);
        }
        if (mb_strlen($name) < 3) {
            respond(400, ['ok' => false, 'error' => 'ФИО должно содержать минимум 3 символа']);
        }
        if (mb_strlen(preg_replace('/\D/', '', $passport)) < 6) {
            respond(400, ['ok' => false, 'error' => 'Укажите серию и номер паспорта']);
        }
        if (mb_strlen(preg_replace('/\D/', '', $phone)) < 5) {
            respond(400, ['ok' => false, 'error' => 'Укажите корректный телефон']);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            respond(400, ['ok' => false, 'error' => 'Некорректный email']);
        }
        if (!strtotime($checkIn) || !strtotime($checkOut)) {
            respond(400, ['ok' => false, 'error' => 'Некорректные даты']);
        }
        if ($checkIn >= $checkOut) {
            respond(400, ['ok' => false, 'error' => 'Дата выезда должна быть позже даты заезда']);
        }
        if ($checkIn < date('Y-m-d')) {
            respond(400, ['ok' => false, 'error' => 'Дата заезда не может быть в прошлом']);
        }

        $stmt = $pdo->prepare('SELECT id, capacity, price, status, busy FROM rooms WHERE id = ?');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room) {
            respond(400, ['ok' => false, 'error' => 'Номер не найден']);
        }
        if ($room['status'] !== 'free' || (int)$room['busy'] === 1) {
            respond(409, ['ok' => false, 'error' => 'Номер сейчас недоступен']);
        }
        if ($guests < 1 || $guests > (int)$room['capacity']) {
            respond(400, ['ok' => false, 'error' => 'Количество гостей превышает вместимость номера']);
        }

        // Проверка: нет ли пересекающейся брони на этот номер
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE room_id = ?
               AND status IN " . BUSY_STATUSES . "
               AND check_in < ?
               AND check_out > ?"
        );
        $stmt->execute([$roomId, $checkOut, $checkIn]);
        if ((int)$stmt->fetchColumn() > 0) {
            respond(409, ['ok' => false, 'error' => 'Номер уже занят на выбранные даты']);
        }

        $nights = max(1, (int)ceil((strtotime($checkOut) - strtotime($checkIn)) / 86400));
        $total  = $nights * (float)$room['price'];

        $pdo->beginTransaction();
        try {
            // Основной гость: ищем по паспорту или создаём — всё внутри транзакции
            $stmt = $pdo->prepare('SELECT id FROM guests WHERE passport = ?');
            $stmt->execute([$passport]);
            $guestId = (int)($stmt->fetchColumn() ?: 0);

            if (!$guestId) {
                $stmt = $pdo->prepare(
                    'INSERT INTO guests (full_name, passport, phone, email, comment) VALUES (?,?,?,?,?)'
                );
                $stmt->execute([$name, $passport, $phone, $email, $comment]);
                $guestId = (int)$pdo->lastInsertId();
            }

            $stmt = $pdo->prepare(
                "INSERT INTO bookings (user_id, room_id, guest_id, check_in, check_out, guests_count, total_price, status)
                 VALUES (?,?,?,?,?,?,?, 'new')"
            );
            $stmt->execute([$user['id'], $roomId, $guestId, $checkIn, $checkOut, $guests, $total]);
            $bookingId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare('INSERT INTO booking_guests (booking_id, guest_id, is_main) VALUES (?, ?, 1)');
            $stmt->execute([$bookingId, $guestId]);

            $pdo->commit();
            respond(201, ['ok' => true, 'booking_id' => $bookingId, 'nights' => $nights, 'total_price' => $total]);
        } catch (Exception $e) {
            $pdo->rollBack();
            respond(409, ['ok' => false, 'error' => $e->getMessage()]);
        }

    // ---------- Мои брони ----------
    case 'my':
        $user = require_user($pdo);
        $stmt = $pdo->prepare(
            "SELECT b.*, r.number AS room_number, r.type AS room_type, r.price AS price_per_night,
                    g.full_name, g.passport, g.phone
             FROM bookings b
             JOIN rooms r ON r.id = b.room_id
             JOIN booking_guests bg ON bg.booking_id = b.id AND bg.is_main = 1
             JOIN guests g ON g.id = bg.guest_id
             WHERE b.user_id = ?
             ORDER BY b.id DESC"
        );
        $stmt->execute([$user['id']]);
        respond(200, ['ok' => true, 'bookings' => $stmt->fetchAll()]);

    // ---------- Отмена своей новой заявки ----------
    case 'cancel':
        $user = require_user($pdo);
        $id = (int)($in['booking_id'] ?? 0);
        $stmt = $pdo->prepare(
            "UPDATE bookings SET status='cancelled' WHERE id=? AND user_id=? AND status='new'"
        );
        $stmt->execute([$id, $user['id']]);
        if ($stmt->rowCount() === 0) {
            respond(409, ['ok' => false, 'error' => 'Отменить можно только свою новую заявку']);
        }
        respond(200, ['ok' => true, 'message' => 'Заявка отменена']);

    default:
        respond(400, ['ok' => false, 'error' => 'Неизвестный action']);
}
