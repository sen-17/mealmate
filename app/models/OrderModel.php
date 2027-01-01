<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/SettingModel.php';

const MAX_UNPAID_ORDERS_PER_USER = 3;

function getValidOrderStatuses(): array {
    return ['Belum Dibayar', 'Menunggu Verifikasi', 'Aktif', 'Selesai', 'Dibatalkan', 'Ditolak'];
}

function calculateOrderEndDate(string $startDate, int $durationDays, string $applicableDays): string {
    $current = new DateTimeImmutable($startDate);
    $remaining = max(1, $durationDays);
    $weekdaysOnly = ($applicableDays === 'Senin-Jumat');

    while (true) {
        $dayOfWeek = (int) $current->format('N');
        if (!$weekdaysOnly || $dayOfWeek <= 5) {
            $remaining--;
            if ($remaining <= 0) {
                break;
            }
        }
        $current = $current->modify('+1 day');
    }

    return $current->format('Y-m-d');
}

function calculateOrderDurationDays(string $startDate, ?string $endDate, string $applicableDays, int $fallbackDays = 1): int {
    if ($endDate === null || $endDate === '') {
        return max(1, $fallbackDays);
    }

    try {
        $start = new DateTimeImmutable($startDate);
        $end = new DateTimeImmutable($endDate);
    } catch (Throwable $e) {
        return max(1, $fallbackDays);
    }

    if ($end < $start) {
        return max(1, $fallbackDays);
    }

    if ($applicableDays !== 'Senin-Jumat') {
        return (int) $start->diff($end)->days + 1;
    }

    $days = 0;
    $curr = $start;
    while ($curr <= $end) {
        if ((int) $curr->format('N') <= 5) {
            $days++;
        }
        $curr = $curr->modify('+1 day');
    }

    return max(1, $days);
}

function calculateOrderPaymentDeadline(string $createdAt, string $startDate): string {
    $deadline24h = (new DateTimeImmutable($createdAt))->modify('+24 hours');
    $deadlineBeforeStart = (new DateTimeImmutable($startDate . ' 00:00:00'))->modify('-1 second');
    return ($deadlineBeforeStart < $deadline24h ? $deadlineBeforeStart : $deadline24h)->format('Y-m-d H:i:s');
}

function getOrderDeliveryDates(string $startDate, int $durationDays, string $applicableDays, ?string $endDate = null): array {
    $current = new DateTimeImmutable($startDate);
    $weekdaysOnly = ($applicableDays === 'Senin-Jumat');
    $dates = [];

    if ($endDate !== null) {
        $last = new DateTimeImmutable($endDate);
        while ($current <= $last) {
            if (!$weekdaysOnly || (int) $current->format('N') <= 5) {
                $dates[] = $current->format('Y-m-d');
            }
            $current = $current->modify('+1 day');
        }
        return $dates;
    }

    $remaining = max(1, $durationDays);
    while ($remaining > 0) {
        if (!$weekdaysOnly || (int) $current->format('N') <= 5) {
            $dates[] = $current->format('Y-m-d');
            $remaining--;
        }
        $current = $current->modify('+1 day');
    }

    return $dates;
}

function getSlotUsedCountsByDates(string $slot, array $targetDates, ?int $excludeOrderId = null): array {
    if (empty($targetDates)) {
        return [];
    }

    $counts = array_fill_keys($targetDates, 0);
    $minDate = min($targetDates);
    $maxDate = max($targetDates);
    $targetMap = array_flip($targetDates);

    $pdo = getDBConnection();
    $sql = "SELECT o.order_id, o.start_date, o.end_date, p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days
            FROM orders o
            JOIN packages p ON p.package_id = o.package_id
            WHERE o.slot = :slot
              AND o.status IN ('Belum Dibayar', 'Menunggu Verifikasi', 'Aktif')
              AND o.start_date <= :max_date
              AND (o.end_date IS NULL OR o.end_date >= :min_date)";
    $params = [
        'slot' => $slot,
        'max_date' => $maxDate,
        'min_date' => $minDate,
    ];
    if ($excludeOrderId !== null && $excludeOrderId > 0) {
        $sql .= " AND o.order_id != :exclude_id";
        $params['exclude_id'] = $excludeOrderId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    foreach ($stmt->fetchAll() as $row) {
        $endDate = $row['end_date'] ?? calculateOrderEndDate(
            $row['start_date'],
            (int) $row['duration_days'],
            $row['applicable_days']
        );
        $weekdaysOnly = ($row['applicable_days'] === 'Senin-Jumat');
        $cursor = new DateTimeImmutable(max($row['start_date'], $minDate));
        $last = new DateTimeImmutable(min($endDate, $maxDate));

        while ($cursor <= $last) {
            $d = $cursor->format('Y-m-d');
            if ((!$weekdaysOnly || (int) $cursor->format('N') <= 5) && isset($counts[$d])) {
                $counts[$d]++;
            }
            $cursor = $cursor->modify('+1 day');
        }
    }

    return $counts;
}

function checkSlotCapacityForOrder(
    string $startDate,
    int $durationDays,
    string $applicableDays,
    string $slot,
    ?int $excludeOrderId = null,
    ?string $endDate = null
): array {
    $maxPortions = getSlotCapacity($slot);
    $deliveryDates = getOrderDeliveryDates($startDate, $durationDays, $applicableDays, $endDate);
    $usedByDate = getSlotUsedCountsByDates($slot, $deliveryDates, $excludeOrderId);

    $fullDates = [];
    $maxUsed = 0;
    $minRemaining = $maxPortions;

    foreach ($deliveryDates as $d) {
        $used = (int) ($usedByDate[$d] ?? 0);
        if ($used > $maxUsed) {
            $maxUsed = $used;
        }
        $remaining = max(0, $maxPortions - $used);
        if ($remaining < $minRemaining) {
            $minRemaining = $remaining;
        }
        if ($used >= $maxPortions) {
            $fullDates[] = [
                'date' => $d,
                'used' => $used,
                'max' => $maxPortions,
            ];
        }
    }

    $available = empty($fullDates);
    $message = null;
    if (!$available) {
        $firstFull = $fullDates[0];
        $dt = new DateTimeImmutable($firstFull['date']);
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $tglLabel = sprintf('%d %s %s', (int) $dt->format('d'), $bulan[(int) $dt->format('n')], $dt->format('Y'));
        $extraCount = count($fullDates) - 1;
        $extraSuffix = $extraCount > 0 ? " (dan {$extraCount} tanggal berikutnya)" : '';
        $message = "Kuota pengantaran slot {$slot} sudah penuh pada {$tglLabel}{$extraSuffix} ({$firstFull['used']}/{$firstFull['max']} porsi). Silakan pilih slot waktu atau tanggal mulai lain.";
    }

    return [
        'available' => $available,
        'slot' => $slot,
        'max_portions' => $maxPortions,
        'max_used' => $maxUsed,
        'min_remaining' => $minRemaining,
        'full_dates' => $fullDates,
        'message' => $message,
    ];
}

function getSlotPeakUsageSummary(int $horizonDays = 30): array {
    $today = new DateTimeImmutable('today');
    $dates = [];
    for ($i = 0; $i < max(1, $horizonDays); $i++) {
        $dates[] = $today->modify("+{$i} days")->format('Y-m-d');
    }

    $capacities = getSlotCapacities();
    $summary = [];
    foreach (['Pagi', 'Siang', 'Malam'] as $slot) {
        $usedByDate = getSlotUsedCountsByDates($slot, $dates);
        $todayUsed = (int) ($usedByDate[$dates[0]] ?? 0);
        $peakUsed = 0;
        $peakDate = $dates[0];
        foreach ($usedByDate as $d => $count) {
            if ($count > $peakUsed) {
                $peakUsed = $count;
                $peakDate = $d;
            }
        }
        $maxCap = (int) $capacities[$slot];
        $summary[$slot] = [
            'max_portions' => $maxCap,
            'today_used' => $todayUsed,
            'peak_used' => $peakUsed,
            'peak_date' => $peakDate,
            'exceeds_limit' => ($peakUsed > $maxCap),
        ];
    }

    return $summary;
}

function getOverCapacityDates(int $maxHorizonDays = 400): array {
    $pdo = getDBConnection();
    $maxEnd = $pdo->query(
        "SELECT MAX(end_date) FROM orders
         WHERE status IN ('Belum Dibayar', 'Menunggu Verifikasi', 'Aktif')
           AND end_date >= CURDATE()"
    )->fetchColumn();

    if (!$maxEnd) {
        return [];
    }

    $today = new DateTimeImmutable('today');
    $last = new DateTimeImmutable((string) $maxEnd);
    $limitDate = $today->modify("+{$maxHorizonDays} days");
    if ($last > $limitDate) {
        $last = $limitDate;
    }

    $dates = [];
    for ($c = $today; $c <= $last; $c = $c->modify('+1 day')) {
        $dates[] = $c->format('Y-m-d');
    }

    $capacities = getSlotCapacities();
    $slotOrder = ['Pagi' => 1, 'Siang' => 2, 'Malam' => 3];
    $rows = [];

    foreach (array_keys($slotOrder) as $slot) {
        $max = (int) ($capacities[$slot] ?? DEFAULT_SLOT_CAPACITY);
        foreach (getSlotUsedCountsByDates($slot, $dates) as $date => $used) {
            if ($used > $max) {
                $rows[] = [
                    'date' => (string) $date,
                    'slot' => $slot,
                    'used' => (int) $used,
                    'max' => $max,
                    'extra' => (int) $used - $max,
                ];
            }
        }
    }

    usort($rows, static fn (array $a, array $b): int =>
        [$a['date'], $slotOrder[$a['slot']]] <=> [$b['date'], $slotOrder[$b['slot']]]
    );

    return $rows;
}

function groupOverCapacityRows(array $rows): array {
    usort($rows, fn($a, $b) => [$a['slot'], $a['date']] <=> [$b['slot'], $b['date']]);

    $groups = [];
    foreach ($rows as $r) {
        $key = array_key_last($groups);
        if ($key !== null
            && $groups[$key]['extra'] === $r['extra']
            && $groups[$key]['max'] === $r['max']
            && $groups[$key]['slot'] === $r['slot']
            && (new DateTimeImmutable($groups[$key]['end']))->diff(new DateTimeImmutable($r['date']))->days <= 1
        ) {
            $groups[$key]['end'] = $r['date'];
            $groups[$key]['days']++;
            continue;
        }
        $groups[] = [
            'slot' => $r['slot'], 'start' => $r['date'], 'end' => $r['date'],
            'max' => $r['max'], 'extra' => $r['extra'], 'days' => 1,
        ];
    }
    return $groups;
}   

function getSlotLockedCountsForDate(string $date): array {
    $result = [];
    foreach (['Pagi', 'Siang', 'Malam'] as $slot) {
        $result[$slot] = (int) (getSlotUsedCountsByDates($slot, [$date])[$date] ?? 0);
    }
    return $result;
}

function getNearestAvailableDateSummary(int $maxLookaheadDays = 30): array {
    $tomorrow = new DateTimeImmutable('tomorrow');
    $horizon = max(1, $maxLookaheadDays);
    $dates = [];
    for ($i = 0; $i < $horizon; $i++) {
        $dates[] = $tomorrow->modify("+{$i} days")->format('Y-m-d');
    }

    $capacities = getSlotCapacities();
    $slots = ['Pagi', 'Siang', 'Malam'];
    $usedBySlot = [];
    foreach ($slots as $slot) {
        $usedBySlot[$slot] = getSlotUsedCountsByDates($slot, $dates);
    }

    $chosenDate = $dates[0];
    $found = false;
    foreach ($dates as $d) {
        foreach ($slots as $slot) {
            $maxCap = (int) ($capacities[$slot] ?? DEFAULT_SLOT_CAPACITY);
            $used = (int) ($usedBySlot[$slot][$d] ?? 0);
            if ($used < $maxCap) {
                $chosenDate = $d;
                $found = true;
                break 2;
            }
        }
    }

    $slotSummary = [];
    foreach ($slots as $slot) {
        $maxCap = (int) ($capacities[$slot] ?? DEFAULT_SLOT_CAPACITY);
        $used = (int) ($usedBySlot[$slot][$chosenDate] ?? 0);
        $remaining = max(0, $maxCap - $used);
        $slotSummary[$slot] = [
            'used' => $used,
            'max' => $maxCap,
            'remaining' => $remaining,
            'available' => ($remaining > 0),
        ];
    }

    return [
        'found' => $found,
        'date' => $chosenDate,
        'is_tomorrow' => ($chosenDate === $dates[0]),
        'slots' => $slotSummary,
    ];
}

function findNearestAvailableStartDateForPackage(
    int $durationDays,
    string $applicableDays,
    int $maxLookaheadDays = 30
): string {
    $cursor = new DateTimeImmutable('tomorrow');
    $weekdaysOnly = ($applicableDays === 'Senin-Jumat');
    $candidates = [];
    $limit = max(1, $maxLookaheadDays);

    while (count($candidates) < $limit) {
        if (!$weekdaysOnly || (int) $cursor->format('N') <= 5) {
            $candidates[] = $cursor->format('Y-m-d');
        }
        $cursor = $cursor->modify('+1 day');
    }

    $firstCandidate = $candidates[0];
    $lastCandidate = $candidates[count($candidates) - 1];
    $lastEndDate = calculateOrderEndDate($lastCandidate, $durationDays, $applicableDays);

    $allDates = [];
    $dCursor = new DateTimeImmutable($firstCandidate);
    $dEnd = new DateTimeImmutable($lastEndDate);
    while ($dCursor <= $dEnd) {
        $allDates[] = $dCursor->format('Y-m-d');
        $dCursor = $dCursor->modify('+1 day');
    }

    $capacities = getSlotCapacities();
    $slots = ['Pagi', 'Siang', 'Malam'];
    $usedBySlot = [];
    foreach ($slots as $slot) {
        $usedBySlot[$slot] = getSlotUsedCountsByDates($slot, $allDates);
    }

    foreach ($candidates as $candDate) {
        $deliveryDates = getOrderDeliveryDates($candDate, $durationDays, $applicableDays);
        foreach ($slots as $slot) {
            $maxCap = (int) ($capacities[$slot] ?? DEFAULT_SLOT_CAPACITY);
            $slotOk = true;
            foreach ($deliveryDates as $d) {
                $used = (int) ($usedBySlot[$slot][$d] ?? 0);
                if ($used >= $maxCap) {
                    $slotOk = false;
                    break;
                }
            }
            if ($slotOk) {
                return $candDate;
            }
        }
    }

    return $firstCandidate;
}

function buildAdminOrderFilter(string $status = '', string $search = ''): array {
    $conditions = [];
    $params = [];

    if ($status !== '' && $status !== 'Semua' && in_array($status, getValidOrderStatuses(), true)) {
        $conditions[] = "o.status = :status";
        $params['status'] = $status;
    }

    $q = trim($search);
    if ($q !== '') {
        $cleanId = ltrim($q, '#ORDordMm-0');
        $idLike = '%' . ($cleanId !== '' ? $cleanId : $q) . '%';
        $textLike = '%' . $q . '%';
        $conditions[] = "(CAST(o.order_id AS CHAR) LIKE :q_id OR u.name LIKE :q_name OR p.package_name LIKE :q_pkg OR u.phone_number LIKE :q_phone)";
        $params['q_id'] = $idLike;
        $params['q_name'] = $textLike;
        $params['q_pkg'] = $textLike;
        $params['q_phone'] = $textLike;
    }

    if (empty($conditions)) {
        return ['', []];
    }

    return ['WHERE ' . implode(' AND ', $conditions), $params];
}

function countAdminOrders(string $status = '', string $search = ''): int {
    $pdo = getDBConnection();
    [$where, $params] = buildAdminOrderFilter($status, $search);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM orders o
         JOIN users u ON u.user_id = o.user_id
         JOIN packages p ON p.package_id = o.package_id
         {$where}"
    );
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function getAdminOrders(string $status = '', string $search = '', int $limit = 10, int $offset = 0): array {
    $pdo = getDBConnection();
    [$where, $params] = buildAdminOrderFilter($status, $search);
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.start_date, o.end_date, o.slot, o.total_price, o.status, o.created_at,
                u.name AS customer_name, u.phone_number AS customer_phone,
                p.package_name, p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days,
                pay.payment_id, pay.payment_proof, pay.status AS payment_status
         FROM orders o
         JOIN users u ON u.user_id = o.user_id
         JOIN packages p ON p.package_id = o.package_id
         LEFT JOIN payments pay ON pay.payment_id = (
             SELECT p2.payment_id
             FROM payments p2
             WHERE p2.order_id = o.order_id
             ORDER BY p2.payment_id DESC
             LIMIT 1
         )
         {$where}
         ORDER BY o.created_at DESC, o.order_id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $key => $val) {
        $stmt->bindValue(":{$key}", $val, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $endDate = $row['end_date'] ?? calculateOrderEndDate(
            $row['start_date'],
            (int) $row['duration_days'],
            $row['applicable_days']
        );
        $row['snapshot_duration_days'] = calculateOrderDurationDays(
            $row['start_date'],
            $endDate,
            $row['applicable_days'],
            (int) $row['duration_days']
        );
    }
    unset($row);

    return $rows;
}

function getOrderWithDetailsById(int $orderId, ?int $userId = null): ?array {
    $pdo = getDBConnection();
    $sql = "SELECT o.order_id, o.user_id, o.package_id, o.start_date, o.end_date, o.slot,
                   o.delivery_address, o.notes, o.total_price, o.status, o.created_at,
                   u.name AS customer_name, u.email AS customer_email, u.phone_number AS customer_phone,
                   p.package_name, p.description AS package_description, p.price AS package_price,
                   p.image AS package_image, p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days,
                   pay.payment_id, pay.payment_proof, pay.status AS payment_status, pay.rejection_reason
            FROM orders o
            JOIN users u ON u.user_id = o.user_id
            JOIN packages p ON p.package_id = o.package_id
            LEFT JOIN payments pay ON pay.payment_id = (
                SELECT p2.payment_id
                FROM payments p2
                WHERE p2.order_id = o.order_id
                ORDER BY p2.payment_id DESC
                LIMIT 1
            )
            WHERE o.order_id = :id";

    $params = ['id' => $orderId];
    if ($userId !== null) {
        $sql .= " AND o.user_id = :user_id";
        $params['user_id'] = $userId;
    }
    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $row['end_date'] = $row['end_date'] ?? calculateOrderEndDate(
        $row['start_date'],
        (int) $row['duration_days'],
        $row['applicable_days']
    );
    $row['snapshot_duration_days'] = calculateOrderDurationDays(
        $row['start_date'],
        $row['end_date'],
        $row['applicable_days'],
        (int) $row['duration_days']
    );

    return $row;
}

function countUnpaidOrdersByUser(int $userId): int {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = :uid AND status = 'Belum Dibayar'");
    $stmt->execute(['uid' => $userId]);
    return (int) $stmt->fetchColumn();
}

function lockSlotQuotaRow(PDO $pdo, string $slot): void {
    $keys = getSlotQuotaSettingKeys();
    $stmt = $pdo->prepare("SELECT setting_key FROM settings WHERE setting_key = :k FOR UPDATE");
    $stmt->execute(['k' => $keys[$slot]]);
    $stmt->fetchColumn();
}

function createCustomerOrderWithQuotaCheck(
    int $userId,
    array $package,
    string $startDate,
    string $slot,
    string $deliveryAddress,
    ?string $notes
): array {
    $pdo = getDBConnection();
    $durationDays = (int) $package['duration_days'];
    $applicableDays = (string) $package['applicable_days'];
    $endDate = calculateOrderEndDate($startDate, $durationDays, $applicableDays);

    try {
        $pdo->beginTransaction();

        $stmtUser = $pdo->prepare("SELECT user_id FROM users WHERE user_id = :id FOR UPDATE");
        $stmtUser->execute(['id' => $userId]);
        $stmtUser->fetchColumn();

        lockSlotQuotaRow($pdo, $slot);

        if (countUnpaidOrdersByUser($userId) >= MAX_UNPAID_ORDERS_PER_USER) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 'unpaid_limit',
                'message' => 'Anda masih memiliki ' . MAX_UNPAID_ORDERS_PER_USER . ' pesanan yang belum dibayar. Selesaikan pembayaran atau batalkan salah satunya sebelum membuat pesanan baru.',
            ];
        }

        $cap = checkSlotCapacityForOrder($startDate, $durationDays, $applicableDays, $slot);
        if (!$cap['available']) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'slot_full', 'message' => $cap['message']];
        }

        $stmt = $pdo->prepare(
            "INSERT INTO orders (user_id, package_id, start_date, end_date, applicable_days, slot, delivery_address, notes, total_price, status)
             VALUES (:user_id, :package_id, :start_date, :end_date, :applicable_days, :slot, :delivery_address, :notes, :total_price, 'Belum Dibayar')"
        );
        $stmt->execute([
            'user_id' => $userId,
            'package_id' => (int) $package['package_id'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'applicable_days' => $applicableDays,   
            'slot' => $slot,
            'delivery_address' => trim($deliveryAddress),
            'notes' => ($notes !== null && trim($notes) !== '') ? trim($notes) : null,
            'total_price' => (int) $package['price'],
        ]);
        $orderId = (int) $pdo->lastInsertId();

        $pdo->commit();
        return ['ok' => true, 'order_id' => $orderId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Checkout gagal: ' . $e->getMessage());
        return ['ok' => false, 'code' => 'error', 'message' => 'Gagal menyimpan pesanan. Silakan coba lagi.'];
    }
}

function cancelCustomerOrder(int $orderId, int $userId): array {
    $order = getOrderWithDetailsById($orderId, $userId);
    if (!$order) {
        return ['ok' => false, 'message' => 'Pesanan tidak ditemukan.'];
    }

    if ($order['status'] !== 'Belum Dibayar' || !empty($order['payment_id'])) {
        return [
            'ok' => false,
            'message' => 'Pesanan yang sudah mengirim bukti pembayaran, sedang diproses, atau selesai tidak dapat dibatalkan.',
        ];
    }

    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        "UPDATE orders
         SET status = 'Dibatalkan'
         WHERE order_id = :order_id AND user_id = :user_id AND status = 'Belum Dibayar'"
    );
    $stmt->execute([
        'order_id' => $orderId,
        'user_id' => $userId,
    ]);

    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'message' => 'Gagal membatalkan pesanan.'];
    }

    return ['ok' => true];
}

function buildCustomerOrderFilter(int $userId, string $search = ''): array {
    $where = 'WHERE o.user_id = :user_id';
    $params = ['user_id' => $userId];

    $q = trim($search);
    if ($q !== '') {
        // "#ORD-001" / "ORD-001" / "001" -> "1"
        $clean = preg_replace('/^#?(?:ORD)?-?/i', '', $q);
        $idTerm = ($clean !== '' && ctype_digit($clean)) ? ltrim($clean, '0') : '';

        if ($idTerm !== '') {
            $where .= ' AND (CAST(o.order_id AS CHAR) LIKE :q_id OR p.package_name LIKE :q_pkg)';
            $params['q_id'] = '%' . $idTerm . '%';
        } else {
            $where .= ' AND p.package_name LIKE :q_pkg';
        }
        $params['q_pkg'] = '%' . $q . '%';
    }

    return [$where, $params];
}

function countCustomerOrders(int $userId, string $search = ''): int {
    $pdo = getDBConnection();
    [$where, $params] = buildCustomerOrderFilter($userId, $search);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM orders o
         JOIN packages p ON p.package_id = o.package_id
         {$where}"
    );
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function getCustomerOrders(int $userId, string $search = '', int $limit = 5, int $offset = 0): array {
    $pdo = getDBConnection();
    [$where, $params] = buildCustomerOrderFilter($userId, $search);
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.start_date, o.end_date, o.slot, o.status, o.created_at,
                p.package_name, p.image AS package_image, p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days
         FROM orders o
         JOIN packages p ON p.package_id = o.package_id
         {$where}
         ORDER BY o.created_at DESC, o.order_id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $key => $val) {
        $stmt->bindValue(":{$key}", $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['end_date'] = $row['end_date'] ?? calculateOrderEndDate(
            $row['start_date'],
            (int) $row['duration_days'],
            $row['applicable_days']
        );
        $row['snapshot_duration_days'] = calculateOrderDurationDays(
            $row['start_date'],
            $row['end_date'],
            $row['applicable_days'],
            (int) $row['duration_days']
        );
    }
    unset($row);

    return $rows;
}

function createOrderPayment(int $orderId, int $userId, string $proofFilename): array {
    $pdo = getDBConnection();

    try {
        $pdo->beginTransaction();

        $stmtLock = $pdo->prepare(
            "SELECT status, start_date, end_date, slot, created_at FROM orders WHERE order_id = :oid AND user_id = :uid FOR UPDATE"
        );
        $stmtLock->execute(['oid' => $orderId, 'uid' => $userId]);
        $orderRow = $stmtLock->fetch();

        if (!$orderRow) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Pesanan tidak ditemukan.'];
        }

        $status = (string) $orderRow['status'];
        $startDate = (string) $orderRow['start_date'];
        $createdAt = (string) $orderRow['created_at'];

        if ($status === 'Belum Dibayar') {
            $deadlineTs = strtotime(calculateOrderPaymentDeadline($createdAt, $startDate));
            if (date('Y-m-d') >= $startDate || ($deadlineTs !== false && time() > $deadlineTs)) {
                $stmtExpire = $pdo->prepare(
                    "UPDATE orders SET status = 'Dibatalkan'
                     WHERE order_id = :oid AND user_id = :uid AND status = 'Belum Dibayar'"
                );
                $stmtExpire->execute(['oid' => $orderId, 'uid' => $userId]);
                $pdo->commit();
                return ['ok' => false, 'message' => 'Batas waktu pembayaran telah berakhir. Pesanan otomatis dibatalkan.'];
            }
            $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = :oid");
            $stmtCheck->execute(['oid' => $orderId]);
            if ((int) $stmtCheck->fetchColumn() > 0) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Bukti pembayaran untuk pesanan ini sudah dikirim.'];
            }
        } elseif ($status === 'Ditolak') {
            if (date('Y-m-d') >= $startDate) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Tanggal mulai langganan sudah terlewati sehingga bukti pembayaran tidak dapat diunggah ulang.'];
            }
            lockSlotQuotaRow($pdo, (string) $orderRow['slot']);
            $stmtPkg = $pdo->prepare(
                "SELECT p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days, o.slot
                 FROM orders o
                 JOIN packages p ON p.package_id = o.package_id
                 WHERE o.order_id = :oid LIMIT 1"
            );
            $stmtPkg->execute(['oid' => $orderId]);
            $pkgRow = $stmtPkg->fetch();
            if ($pkgRow) {
                $capCheck = checkSlotCapacityForOrder(
                    $startDate,
                    (int) $pkgRow['duration_days'],
                    (string) $pkgRow['applicable_days'],
                    (string) $pkgRow['slot'],
                    $orderId,
                    ($orderRow['end_date'] !== null ? (string) $orderRow['end_date'] : null)
                );
                if (!$capCheck['available']) {
                    $pdo->rollBack();
                    return ['ok' => false, 'message' => $capCheck['message']];
                }
            }
        } else {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Pesanan ini tidak dapat dibayar. Status pesanan telah berubah.'];
        }

        $stmtPay = $pdo->prepare("INSERT INTO payments (order_id, payment_proof) VALUES (:oid, :proof)");
        $stmtPay->execute(['oid' => $orderId, 'proof' => $proofFilename]);

        $stmtOrd = $pdo->prepare(
            "UPDATE orders SET status = 'Menunggu Verifikasi'
             WHERE order_id = :oid AND user_id = :uid AND status = :prev_status"
        );
        $stmtOrd->execute(['oid' => $orderId, 'uid' => $userId, 'prev_status' => $status]);

        if ($stmtOrd->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Gagal memperbarui status pesanan.'];
        }

        $pdo->commit();
        return ['ok' => true, 'reupload' => ($status === 'Ditolak')];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        return ['ok' => false, 'message' => 'Gagal menyimpan bukti pembayaran. Silakan coba lagi.'];
    }
}

function verifyOrderPayment(int $orderId, string $decision, ?string $rejectionReason = null): array {
    $order = getOrderWithDetailsById($orderId);
    if (!$order) {
        return ['ok' => false, 'message' => 'Pesanan tidak ditemukan.'];
    }

    if ($order['status'] !== 'Menunggu Verifikasi' || empty($order['payment_id'])) {
        return ['ok' => false, 'message' => 'Pesanan ini tidak sedang menunggu verifikasi bukti pembayaran.'];
    }

    if (!in_array($decision, ['approve', 'reject'], true)) {
        return ['ok' => false, 'message' => 'Keputusan verifikasi tidak valid.'];
    }

    $cleanReason = trim((string) $rejectionReason);
    if ($decision === 'reject' && $cleanReason === '') {
        return ['ok' => false, 'field' => 'rejection_reason', 'message' => 'Alasan penolakan wajib diisi.'];
    }

    $pdo = getDBConnection();
    $pdo->beginTransaction();

    try {
        if ($decision === 'approve') {
            $stmtPay = $pdo->prepare("UPDATE payments SET status = 'Valid', rejection_reason = NULL WHERE payment_id = :pid");
            $stmtPay->execute(['pid' => (int) $order['payment_id']]);

            $stmtOrd = $pdo->prepare("UPDATE orders SET status = 'Aktif' WHERE order_id = :oid");
            $stmtOrd->execute(['oid' => $orderId]);
        } else {
            $stmtPay = $pdo->prepare("UPDATE payments SET status = 'Tidak Valid', rejection_reason = :reason WHERE payment_id = :pid");
            $stmtPay->execute(['reason' => $cleanReason, 'pid' => (int) $order['payment_id']]);

            $stmtOrd = $pdo->prepare("UPDATE orders SET status = 'Ditolak' WHERE order_id = :oid");
            $stmtOrd->execute(['oid' => $orderId]);
        }

        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Gagal menyimpan hasil verifikasi pembayaran.'];
    }
}

function updateOrderStatusByAdmin(int $orderId, string $newStatus): array {
    $order = getOrderWithDetailsById($orderId);
    if (!$order) {
        return ['ok' => false, 'message' => 'Pesanan tidak ditemukan.'];
    }

    $allowedTransitions = [
        'Aktif' => ['Selesai', 'Dibatalkan'],
    ];

    $currentStatus = $order['status'];
    if (!in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
        return [
            'ok' => false,
            'message' => "Perubahan status ditolak: pesanan berstatus '{$currentStatus}' tidak dapat diubah langsung ke '{$newStatus}'.",
        ];
    }

    $pdo = getDBConnection();
    $stmt = $pdo->prepare("UPDATE orders SET status = :status WHERE order_id = :id AND status = :current_status");
    $stmt->execute(['status' => $newStatus, 'id' => $orderId, 'current_status' => $currentStatus]);
    if ($stmt->rowCount() === 0) {
        return [
            'ok' => false,
            'message' => 'Gagal memperbarui status karena status pesanan sudah berubah. Silakan muat ulang halaman.',
        ];
    }

    return ['ok' => true];
}

function autoCancelExpiredUnpaidOrders(): int {
    static $synced = false;
    if ($synced) {
        return 0;
    }
    $synced = true;

    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        "UPDATE orders
         SET status = 'Dibatalkan'
         WHERE status = 'Belum Dibayar'
           AND (
               created_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)
               OR start_date <= CURDATE()
           )"
    );
    $stmt->execute();

    return $stmt->rowCount();
}

function autoCompleteExpiredOrders(): int {
    autoCancelExpiredUnpaidOrders();

    static $synced = false;
    if ($synced) {
        return 0;
    }
    $synced = true;

    $pdo = getDBConnection();
    $stmt = $pdo->query(
        "SELECT o.order_id, o.start_date, o.end_date, p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days
         FROM orders o
         JOIN packages p ON p.package_id = o.package_id
         WHERE o.status = 'Aktif'"
    );
    $activeOrders = $stmt->fetchAll();
    if (empty($activeOrders)) {
        return 0;
    }

    $today = date('Y-m-d');
    $expiredIds = [];
    foreach ($activeOrders as $row) {
        $endDate = $row['end_date'] ?? calculateOrderEndDate(
            $row['start_date'],
            (int) $row['duration_days'],
            $row['applicable_days']
        );
        if ($endDate < $today) {
            $expiredIds[] = (int) $row['order_id'];
        }
    }

    if (empty($expiredIds)) {
        return 0;
    }

    $placeholders = implode(', ', array_fill(0, count($expiredIds), '?'));
    $updateStmt = $pdo->prepare(
        "UPDATE orders SET status = 'Selesai'
         WHERE status = 'Aktif' AND order_id IN ({$placeholders})"
    );
    $updateStmt->execute($expiredIds);

    return $updateStmt->rowCount();
}

function getDailyDeliveries(string $date, string $slotFilter = 'Semua', string $search = ''): array {
    $pdo = getDBConnection();
    $dayOfWeek = (int) (new DateTimeImmutable($date))->format('N');
    $isWeekend = ($dayOfWeek >= 6);

    $params = ['target_date' => $date, 'target_end' => $date, 'menu_date' => $date];
    $where = "WHERE o.status = 'Aktif' AND o.start_date <= :target_date AND (o.end_date IS NULL OR o.end_date >= :target_end)";

    if (in_array($slotFilter, ['Pagi', 'Siang', 'Malam'], true)) {
        $where .= " AND o.slot = :slot_filter";
        $params['slot_filter'] = $slotFilter;
    }

    $q = trim($search);
    if ($q !== '') {
        $cleanId = preg_replace('/^#?(?:ORD)?-?/i', '', $q);
        if ($cleanId !== '' && ctype_digit($cleanId)) {
            $where .= " AND (o.order_id = :q_id OR u.name LIKE :q1 OR o.delivery_address LIKE :q2 OR COALESCE(o.notes, '') LIKE :q3 OR COALESCE(m.menu_name, '') LIKE :q4)";
            $params['q_id'] = (int) $cleanId;
        } else {
            $where .= " AND (u.name LIKE :q1 OR o.delivery_address LIKE :q2 OR COALESCE(o.notes, '') LIKE :q3 OR COALESCE(m.menu_name, '') LIKE :q4)";
        }
        $like = '%' . $q . '%';
        $params['q1'] = $like;
        $params['q2'] = $like;
        $params['q3'] = $like;
        $params['q4'] = $like;
    }

    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.start_date, o.end_date, o.slot, o.delivery_address, o.notes,
                u.user_id, u.name AS customer_name, u.phone_number AS customer_phone,
                p.package_name, p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days,
                m.menu_id, m.menu_name, m.image AS menu_image
         FROM orders o
         JOIN users u ON u.user_id = o.user_id
         JOIN packages p ON p.package_id = o.package_id
         LEFT JOIN daily_menus dm ON dm.`date` = :menu_date AND dm.slot = o.slot
         LEFT JOIN menus m ON m.menu_id = dm.menu_id
         {$where}
         ORDER BY FIELD(o.slot, 'Pagi', 'Siang', 'Malam') ASC, o.order_id ASC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $deliveries = [];
    foreach ($rows as $row) {
        if ($isWeekend && $row['applicable_days'] === 'Senin-Jumat') {
            continue;
        }
        $endDate = $row['end_date'] ?? calculateOrderEndDate(
            $row['start_date'],
            (int) $row['duration_days'],
            $row['applicable_days']
        );
        if ($date > $endDate) {
            continue;
        }
        $row['end_date'] = $endDate;
        $deliveries[] = $row;
    }

    return $deliveries;
}
