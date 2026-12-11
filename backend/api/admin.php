<?php
require_once __DIR__ . '/_bootstrap.php';

$pdo = db();
$in  = json_input();
$action = $_GET['action'] ?? '';

switch ($action) {

    // ---------- Все заявки ----------
    case 'bookings':
        require_admin($pdo);
        $rows = $pdo->query(
            "SELECT b.*, r.number AS room_number, r.type AS room_type, r.price AS price_per_night,
                    u.username,
                    g.full_name, g.passport, g.phone, g.email,
                    (SELECT COUNT(*) FROM booking_guests x WHERE x.booking_id = b.id) AS occupied_now
             FROM bookings b
             JOIN rooms r ON r.id = b.room_id
             JOIN hotel_users u ON u.id = b.user_id
             JOIN booking_guests bg ON bg.booking_id = b.id AND bg.is_main = 1
             JOIN guests g ON g.id = bg.guest_id
             ORDER BY (b.status='new') DESC, b.id DESC"
        )->fetchAll();

        foreach ($rows as &$row) {
            $stmt = $pdo->prepare(
                "SELECT g.full_name, g.passport, g.phone, bg.is_main
                 FROM booking_guests bg
                 JOIN guests g ON g.id = bg.guest_id
                 WHERE bg.booking_id = ?
                 ORDER BY bg.is_main DESC, bg.id"
            );
            $stmt->execute([(int)$row['id']]);
            $row['guest_list'] = $stmt->fetchAll();
        }
        unset($row);

        respond(200, ['ok' => true, 'bookings' => $rows]);

    // ---------- Все номера с жильцом ----------
    case 'rooms':
        require_admin($pdo);

        // Синхронизируем busy с реальными активными бронями:
        // занят = есть бронь confirmed или occupied
        $pdo->exec("UPDATE rooms SET busy = 1 WHERE busy = 0 AND id IN (
            SELECT DISTINCT room_id FROM bookings WHERE status IN ('confirmed','occupied')
        )");
        $pdo->exec("UPDATE rooms SET busy = 1 WHERE busy = 1 AND id NOT IN (
            SELECT DISTINCT room_id FROM bookings WHERE status IN ('confirmed','occupied')
        )");

        $rows = $pdo->query(
            "SELECT r.*,
                    (SELECT COUNT(*) FROM booking_guests x
                     JOIN bookings b2 ON b2.id = x.booking_id
                     WHERE b2.room_id = r.id AND b2.status IN ('confirmed','occupied')) AS occupied_now,
                    g.full_name AS guest_name, g.passport AS guest_passport,
                    b.check_in, b.check_out, b.status AS booking_status
             FROM rooms r
             LEFT JOIN bookings b ON b.id = (
                 SELECT id FROM bookings
                  WHERE room_id = r.id AND status IN ('confirmed','occupied')
                  ORDER BY check_in ASC, id DESC
                  LIMIT 1
             )
             LEFT JOIN booking_guests bg ON bg.booking_id = b.id AND bg.is_main = 1
             LEFT JOIN guests g ON g.id = bg.guest_id
             ORDER BY r.number"
        )->fetchAll();
        respond(200, ['ok' => true, 'rooms' => $rows]);

    
    // ---------- Подтвердить ----------
    case 'confirm':
        require_admin($pdo);
        $id = (int)($in['booking_id'] ?? 0);
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE bookings SET status='confirmed' WHERE id=? AND status='new'");
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) throw new RuntimeException('Подтвердить можно только новую заявку');

            $stmt = $pdo->prepare("SELECT room_id FROM bookings WHERE id=?");
            $stmt->execute([$id]);
            $roomId = (int)$stmt->fetchColumn();

            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM bookings WHERE room_id=? AND status IN ('confirmed','occupied') AND id<>?"
            );
            $stmt->execute([$roomId, $id]);
            if ((int)$stmt->fetchColumn() > 0) throw new RuntimeException('Номер уже закреплён другой бронью');

            $pdo->prepare('UPDATE rooms SET busy=1 WHERE id=?')->execute([$roomId]);
            $pdo->commit();
            respond(200, ['ok' => true, 'message' => 'Заявка подтверждена, номер закреплён']);
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            respond(409, ['ok' => false, 'error' => $e->getMessage()]);
        }

    // ---------- Отклонить ----------
    case 'reject':
        require_admin($pdo);
        $id = (int)($in['booking_id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE bookings SET status='rejected' WHERE id=? AND status='new'");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) respond(409, ['ok' => false, 'error' => 'Отклонить можно только новую заявку']);
        respond(200, ['ok' => true, 'message' => 'Заявка отклонена']);

    // ---------- Заселить (+ доп. гости опционально) ----------
    case 'checkin':
        require_admin($pdo);
        $id = (int)($in['booking_id'] ?? 0);
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "UPDATE bookings SET status='occupied', checked_in_at=datetime('now','localtime')
                 WHERE id=? AND status='confirmed'"
            );
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) throw new RuntimeException('Заселить можно только подтверждённую бронь');

            // Заселён — номер занят
            $stmt = $pdo->prepare("SELECT room_id FROM bookings WHERE id=?");
            $stmt->execute([$id]);
            $roomId = (int)$stmt->fetchColumn();
            $pdo->prepare('UPDATE rooms SET busy=1 WHERE id=?')->execute([$roomId]);

            foreach (($in['guests'] ?? []) as $g) {
                $fname = trim($g['full_name'] ?? '');
                $fpass = trim($g['passport'] ?? '');
                if ($fname === '' || $fpass === '') continue;

                $stmt = $pdo->prepare('SELECT id FROM guests WHERE passport = ?');
                $stmt->execute([$fpass]);
                $gid = (int)($stmt->fetchColumn() ?: 0);
                if (!$gid) {
                    $stmt = $pdo->prepare('INSERT INTO guests (full_name, passport, phone) VALUES (?,?,?)');
                    $stmt->execute([$fname, $fpass, trim($g['phone'] ?? '-')]);
                    $gid = (int)$pdo->lastInsertId();
                }
                $stmt = $pdo->prepare('INSERT OR IGNORE INTO booking_guests (booking_id, guest_id, is_main) VALUES (?, ?, 0)');
                $stmt->execute([$id, $gid]);
            }

            $pdo->commit();
            respond(200, ['ok' => true, 'message' => 'Гость заселён']);
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            respond(409, ['ok' => false, 'error' => $e->getMessage()]);
        }

    // ---------- Закрыть бронь (выселение) ----------
    case 'checkout':
        require_admin($pdo);
        $id = (int)($in['booking_id'] ?? 0);
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "UPDATE bookings SET status='completed', checked_out_at=datetime('now','localtime')
                 WHERE id=? AND status IN ('confirmed','occupied')"
            );
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) throw new RuntimeException('Закрыть можно только подтверждённую или заселённую бронь');

            $stmt = $pdo->prepare('SELECT room_id FROM bookings WHERE id=?');
            $stmt->execute([$id]);
            $roomId = (int)$stmt->fetchColumn();
            $pdo->prepare('UPDATE rooms SET busy=0 WHERE id=?')->execute([$roomId]);
            $pdo->commit();

            $stmt = $pdo->prepare('SELECT total_price FROM bookings WHERE id=?');
            $stmt->execute([$id]);
            $total = (float)$stmt->fetchColumn();
            respond(200, [
                'ok' => true,
                'total_price' => $total,
                'message' => 'Бронь закрыта. К оплате: ' . number_format($total, 2, '.', ' ') . ' руб.',
            ]);
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            respond(409, ['ok' => false, 'error' => $e->getMessage()]);
        }

    // ---------- Отменить ----------
    case 'cancel':
        require_admin($pdo);
        $id = (int)($in['booking_id'] ?? 0);
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "UPDATE bookings SET status='cancelled'
                 WHERE id=? AND status IN ('new','confirmed','occupied')"
            );
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) throw new RuntimeException('Эту бронь отменить нельзя');
            $pdo->prepare('UPDATE rooms SET busy=0 WHERE id=(SELECT room_id FROM bookings WHERE id=?)')->execute([$id]);
            $pdo->commit();
            respond(200, ['ok' => true, 'message' => 'Бронь отменена, номер свободен']);
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            respond(409, ['ok' => false, 'error' => $e->getMessage()]);
        }

    // ---------- Дашборд «сегодня» ----------
    case 'today':
        require_admin($pdo);
        $today = date('Y-m-d');

        $stmt = $pdo->prepare(
            "SELECT b.*, r.number AS room_number, r.type AS room_type,
                    g.full_name, g.passport, g.phone,
                    (b.check_out < :today) AS overdue
             FROM bookings b
             JOIN rooms r ON r.id = b.room_id
             JOIN booking_guests bg ON bg.booking_id = b.id AND bg.is_main = 1
             JOIN guests g ON g.id = bg.guest_id
             WHERE b.status IN ('confirmed','occupied') AND b.check_out <= :today
             ORDER BY b.check_out ASC"
        );
        $stmt->execute([':today' => $today]);
        $checkouts = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            "SELECT b.*, r.number AS room_number, r.type AS room_type,
                    g.full_name, g.passport, g.phone
             FROM bookings b
             JOIN rooms r ON r.id = b.room_id
             JOIN booking_guests bg ON bg.booking_id = b.id AND bg.is_main = 1
             JOIN guests g ON g.id = bg.guest_id
             WHERE b.status = 'confirmed' AND b.check_in = :today
             ORDER BY r.number"
        );
        $stmt->execute([':today' => $today]);
        $arrivals = $stmt->fetchAll();

        respond(200, [
            'ok' => true,
            'date' => $today,
            'checkouts_today' => $checkouts,
            'arrivals_today' => $arrivals,
        ]);

    // ---------- Статистика ----------
    case 'stats':
        require_admin($pdo);
        respond(200, ['ok' => true, 'stats' => [
            'new'        => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='new'")->fetchColumn(),
            'occupied'   => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='occupied'")->fetchColumn(),
            'free_rooms' => (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE busy=0")->fetchColumn(),
            'revenue'    => (float)$pdo->query("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE status='completed'")->fetchColumn(),
        ]]);
    
        // ---------- Плановое число гостей ----------
    case 'update_guests':
        require_admin($pdo);
        $id    = (int)($in['booking_id'] ?? 0);
        $count = (int)($in['guests_count'] ?? 0);

        if ($count < 1) respond(400, ['ok' => false, 'error' => 'Некорректное число гостей']);

        $stmt = $pdo->prepare(
            "UPDATE bookings SET guests_count = ? WHERE id = ? AND status IN ('new','confirmed','occupied')"
        );
        $stmt->execute([$count, $id]);

        if ($stmt->rowCount() === 0) {
            respond(409, ['ok' => false, 'error' => 'Бронь не найдена или в этом статусе число гостей менять нельзя']);
        }
        respond(200, ['ok' => true, 'message' => 'Плановое число гостей обновлено']);


    default:
        respond(400, ['ok' => false, 'error' => 'Неизвестный action']);
}
