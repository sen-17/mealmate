<?php
require_once __DIR__ . '/../config/database.php';

const DEFAULT_SLOT_CAPACITY = 50;
const MIN_SLOT_CAPACITY = 1;
const MAX_SLOT_CAPACITY = 10000;

function ensureSlotCapacitiesTableExists(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS slot_capacities (
            slot ENUM('Pagi', 'Siang', 'Malam') PRIMARY KEY,
            max_portions INT NOT NULL DEFAULT 50,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )"
    );
    $pdo->exec(
        "INSERT IGNORE INTO slot_capacities (slot, max_portions) VALUES
         ('Pagi', 50),
         ('Siang', 50),
         ('Malam', 50)"
    );
}

function getSlotCapacities(): array {
    $defaults = [
        'Pagi' => DEFAULT_SLOT_CAPACITY,
        'Siang' => DEFAULT_SLOT_CAPACITY,
        'Malam' => DEFAULT_SLOT_CAPACITY,
    ];

    try {
        $pdo = getDBConnection();
        ensureSlotCapacitiesTableExists($pdo);
        $rows = $pdo->query("SELECT slot, max_portions FROM slot_capacities")->fetchAll();
        foreach ($rows as $row) {
            if (isset($defaults[$row['slot']])) {
                $defaults[$row['slot']] = max(MIN_SLOT_CAPACITY, (int) $row['max_portions']);
            }
        }
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }

    return $defaults;
}

function getSlotCapacity(string $slot): int {
    $all = getSlotCapacities();
    return $all[$slot] ?? DEFAULT_SLOT_CAPACITY;
}

function updateSlotCapacities(int $pagi, int $siang, int $malam): bool {
    $pdo = getDBConnection();
    ensureSlotCapacitiesTableExists($pdo);

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "INSERT INTO slot_capacities (slot, max_portions)
             VALUES (:slot, :max_portions)
             ON DUPLICATE KEY UPDATE max_portions = VALUES(max_portions)"
        );
        foreach (['Pagi' => $pagi, 'Siang' => $siang, 'Malam' => $malam] as $slot => $limit) {
            $stmt->execute([
                'slot' => $slot,
                'max_portions' => $limit,
            ]);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        return false;
    }
}
