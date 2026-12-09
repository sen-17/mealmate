<?php
require_once __DIR__ . '/../config/database.php';

const DEFAULT_SLOT_CAPACITY = 50;
const MIN_SLOT_CAPACITY = 1;
const MAX_SLOT_CAPACITY = 10000;

function getSlotQuotaSettingKeys(): array {
    return [
        'Pagi' => 'max_quota_pagi',
        'Siang' => 'max_quota_siang',
        'Malam' => 'max_quota_malam',
    ];
}

function getSlotCapacities(): array {
    $keys = getSlotQuotaSettingKeys();
    $capacities = array_fill_keys(array_keys($keys), DEFAULT_SLOT_CAPACITY);

    try {
        $pdo = getDBConnection();
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $pdo->prepare(
            "SELECT setting_key, setting_value FROM settings WHERE setting_key IN ({$placeholders})"
        );
        $stmt->execute(array_values($keys));

        $slotByKey = array_flip($keys);
        foreach ($stmt->fetchAll() as $row) {
            $slot = $slotByKey[$row['setting_key']] ?? null;
            $raw = (string) $row['setting_value'];
            if ($slot === null || !ctype_digit($raw)) {
                continue;
            }
            $num = (int) $raw;
            if ($num >= MIN_SLOT_CAPACITY && $num <= MAX_SLOT_CAPACITY) {
                $capacities[$slot] = $num;
            }
        }
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }

    return $capacities;
}

function getSlotCapacity(string $slot): int {
    $all = getSlotCapacities();
    return $all[$slot] ?? DEFAULT_SLOT_CAPACITY;
}

function updateSlotCapacities(int $pagi, int $siang, int $malam): bool {
    $pdo = getDBConnection();
    $keys = getSlotQuotaSettingKeys();
    $ownTransaction = !$pdo->inTransaction();

    try {
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        $stmt = $pdo->prepare(
            "INSERT INTO settings (setting_key, setting_value)
             VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
        foreach (['Pagi' => $pagi, 'Siang' => $siang, 'Malam' => $malam] as $slot => $limit) {
            $stmt->execute([
                'k' => $keys[$slot],
                'v' => (string) $limit,
            ]);
        }
        if ($ownTransaction) {
            $pdo->commit();
        }
        return true;
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        return false;
    }
}