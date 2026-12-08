<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("Akses ditolak! Setup database hanya boleh dijalankan melalui Command Line/Terminal.");
}

date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/models/SettingModel.php';
require_once __DIR__ . '/../app/models/OrderModel.php';

function dbTableExists(PDO $pdo, string $db, string $table): bool {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl"
    );
    $stmt->execute(['db' => $db, 'tbl' => $table]);
    return (int) $stmt->fetchColumn() > 0;
}

function dbColumnExists(PDO $pdo, string $db, string $table, string $column): bool {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND COLUMN_NAME = :col"
    );
    $stmt->execute(['db' => $db, 'tbl' => $table, 'col' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function dbIndexExists(PDO $pdo, string $db, string $table, string $index): bool {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND INDEX_NAME = :idx"
    );
    $stmt->execute(['db' => $db, 'tbl' => $table, 'idx' => $index]);
    return (int) $stmt->fetchColumn() > 0;
}

function seedDefaultSettings(PDO $pdo): void {
    $stmt = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (:k, :v)");
    foreach (getSlotQuotaSettingKeys() as $key) {
        $stmt->execute(['k' => $key, 'v' => (string) DEFAULT_SLOT_CAPACITY]);
    }
}

function migrateSlotCapacitiesToSettings(PDO $pdo, string $db): void {
    if (!dbTableExists($pdo, $db, 'slot_capacities')) {
        return;
    }

    $keys = getSlotQuotaSettingKeys();
    $rows = $pdo->query("SELECT slot, max_portions FROM slot_capacities")->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (:k, :v)");

    foreach ($rows as $row) {
        $key = $keys[$row['slot']] ?? null;
        if ($key === null) {
            continue;
        }
        $value = max(MIN_SLOT_CAPACITY, min(MAX_SLOT_CAPACITY, (int) $row['max_portions']));
        $stmt->execute(['k' => $key, 'v' => (string) $value]);
    }

    $pdo->exec("DROP TABLE slot_capacities");
    echo "Nilai kapasitas dimigrasikan dari slot_capacities ke settings, tabel lama dihapus.\n";
}

function backfillOrderApplicableDays(PDO $pdo): int {
    return (int) $pdo->exec(
        "UPDATE orders o JOIN packages p ON p.package_id = o.package_id
         SET o.applicable_days = p.applicable_days
         WHERE o.applicable_days IS NULL"
    );
}

function backfillOrderEndDates(PDO $pdo): int {
    $rows = $pdo->query(
        "SELECT o.order_id, o.start_date, p.duration_days, COALESCE(o.applicable_days, p.applicable_days) AS applicable_days
         FROM orders o
         JOIN packages p ON p.package_id = o.package_id
         WHERE o.end_date IS NULL"
    )->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        return 0;
    }

    $stmt = $pdo->prepare("UPDATE orders SET end_date = :end_date WHERE order_id = :id AND end_date IS NULL");
    foreach ($rows as $row) {
        $stmt->execute([
            'end_date' => calculateOrderEndDate($row['start_date'], (int) $row['duration_days'], $row['applicable_days']),
            'id' => (int) $row['order_id'],
        ]);
    }

    return count($rows);
}

$config = getDBConfig();

try {
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $config['host'], $config['port'], $config['charset']);
    $pdo = new PDO($dsn, $config['user'], $config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $dbName = $config['dbname'];
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$dbName}`");

    echo "Database `{$dbName}` berhasil disiapkan.\n";

    $sqlFilePath = __DIR__ . '/schema.sql';
    if (file_exists($sqlFilePath)) {
        $sql = file_get_contents($sqlFilePath);
        $pdo->exec($sql);

        $pdo->exec(
            "ALTER TABLE orders MODIFY COLUMN status
             ENUM('Belum Dibayar', 'Menunggu Verifikasi', 'Aktif', 'Selesai', 'Dibatalkan', 'Ditolak')
             NOT NULL DEFAULT 'Belum Dibayar'"
        );

        $userResetCols = [
            'reset_token' => 'VARCHAR(64) NULL',
            'reset_expires_at' => 'DATETIME NULL',
        ];
        foreach ($userResetCols as $colName => $colDef) {
            if (!dbColumnExists($pdo, $dbName, 'users', $colName)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN {$colName} {$colDef}");
                echo "Kolom users.{$colName} ditambahkan.\n";
            }
        }

        // cegah ulasan ganda (order_id, menu_id)
        if (!dbIndexExists($pdo, $dbName, 'reviews', 'uniq_order_menu')) {
            // sisakan review_id terkecil pada pasangan yang terlanjur ganda
            $pdo->exec(
                "DELETE r1 FROM reviews r1
                 JOIN reviews r2
                   ON r1.order_id = r2.order_id
                  AND r1.menu_id = r2.menu_id
                  AND r1.review_id > r2.review_id"
            );
            $pdo->exec("ALTER TABLE reviews ADD UNIQUE KEY uniq_order_menu (order_id, menu_id)");
            echo "unique key reviews(order_id, menu_id) ditambahkan.\n";
        }

        // snapshot tanggal selesai pesanan (untuk database lama)
        if (!dbColumnExists($pdo, $dbName, 'orders', 'end_date')) {
            $pdo->exec("ALTER TABLE orders ADD COLUMN end_date DATE NULL AFTER start_date");
            echo "Kolom orders.end_date ditambahkan.\n";
        }
        if (!dbColumnExists($pdo, $dbName, 'orders', 'applicable_days')) {
            $pdo->exec("ALTER TABLE orders ADD COLUMN applicable_days ENUM('Senin-Jumat','Senin-Minggu') NULL AFTER end_date");
            echo "Kolom orders.applicable_days ditambahkan.\n";
        }
        if (!dbIndexExists($pdo, $dbName, 'orders', 'idx_orders_quota')) {
            $pdo->exec("ALTER TABLE orders ADD INDEX idx_orders_quota (slot, status, end_date)");
            echo "Index orders(slot, status, end_date) ditambahkan.\n";
        }

        migrateSlotCapacitiesToSettings($pdo, $dbName);
        seedDefaultSettings($pdo);

        echo "Seluruh tabel berhasil dibuat/diperbarui dari file schema.sql.\n";
    } else {
        die("Gagal: File schema.sql tidak ditemukan di " . $sqlFilePath . "\n");
    }

    // Hapus data demo jika dijalankan dengan flag --reset
    if (in_array('--reset', $argv ?? [], true)) {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $pdo->exec("TRUNCATE TABLE reviews");
        $pdo->exec("TRUNCATE TABLE payments");
        $pdo->exec("TRUNCATE TABLE orders");
        $pdo->exec("TRUNCATE TABLE daily_menus");
        $pdo->exec("TRUNCATE TABLE packages");
        $pdo->exec("TRUNCATE TABLE menus");
        $pdo->exec("TRUNCATE TABLE users");
        $pdo->exec("TRUNCATE TABLE bank_accounts");
        $pdo->exec("TRUNCATE TABLE settings");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        seedDefaultSettings($pdo);
        echo "Data lama berhasil di-reset.\n";
    }

    // Data demo dijalankan dengan flag --demo
    if (in_array('--demo', $argv ?? [], true)) {
        $seedFilePath = __DIR__ . '/seed.sql';

        if (file_exists($seedFilePath)) {
            $pdo->exec(file_get_contents($seedFilePath));

            $startOfWeek = new DateTime('monday this week');
            $slots = ['Pagi', 'Siang', 'Malam'];
            $stmtSchedule = $pdo->prepare(
                "INSERT INTO daily_menus (menu_id, `date`, slot)
                 VALUES (:menu_id, :date, :slot)
                 ON DUPLICATE KEY UPDATE menu_id = VALUES(menu_id)"
            );
            $menuIndex = 1;
            for ($dayOffset = 0; $dayOffset < 14; $dayOffset++) {
                $currDate = (clone $startOfWeek)->modify("+{$dayOffset} days")->format('Y-m-d');
                foreach ($slots as $slot) {
                    $stmtSchedule->execute([
                        'menu_id' => $menuIndex,
                        'date' => $currDate,
                        'slot' => $slot,
                    ]);
                    $menuIndex = ($menuIndex % 21) + 1;
                }
            }

            echo "Data demo berhasil dimasukkan dari seed.sql (termasuk jadwal menu minggu berjalan).\n";
        } else {
            die("Gagal: File seed.sql tidak ditemukan di " . $seedFilePath . "\n");
        }
    } else {
        echo "Data demo dilewati (jalankan dengan --demo untuk mengisi data demo).\n";
    }

    $filledDays = backfillOrderApplicableDays($pdo);
    if ($filledDays > 0) {
        echo "orders.applicable_days diisi untuk {$filledDays} pesanan.\n";
    }

    // isi end_date untuk pesanan yang belum punya (data lama / seed demo)
    $filled = backfillOrderEndDates($pdo);
    if ($filled > 0) {
        echo "orders.end_date diisi untuk {$filled} pesanan.\n";
    }

    echo "Setup database selesai.\n";
} catch (PDOException $e) {
    http_response_code(500);
    die("Gagal melakukan setup database: " . $e->getMessage() . "\n");
}