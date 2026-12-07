<?php
require_once __DIR__ . '/../config/database.php';

function getAllBankAccounts(): array {
    $pdo = getDBConnection();
    return $pdo->query(
        "SELECT bank_id, bank_name, account_number, account_holder, branch, is_active
         FROM bank_accounts
         ORDER BY is_active DESC, bank_id ASC"
    )->fetchAll();
}

function countBankAccounts(): int {
    $pdo = getDBConnection();
    return (int) $pdo->query("SELECT COUNT(*) FROM bank_accounts")->fetchColumn();
}

function getBankAccountById(int $bankId): ?array {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        "SELECT bank_id, bank_name, account_number, account_holder, branch, is_active
         FROM bank_accounts WHERE bank_id = :id LIMIT 1"
    );
    $stmt->execute(['id' => $bankId]);
    return $stmt->fetch() ?: null;
}

function getActiveBankAccount(): ?array {
    $pdo = getDBConnection();
    $row = $pdo->query(
        "SELECT bank_id, bank_name, account_number, account_holder, branch
         FROM bank_accounts
         WHERE is_active = 1
         ORDER BY bank_id ASC
         LIMIT 1"
    )->fetch();

    if (!$row) {
        return null;
    }

    $logoFile = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $row['bank_name'])) . '.webp';
    $logoPath = __DIR__ . '/../../public/assets/img/' . $logoFile;

    return [
        'bank' => $row['bank_name'],
        'account_number' => formatBankAccountNumber((string) $row['account_number']),
        'account_name' => $row['account_holder'],
        'branch' => $row['branch'],
        'logo' => is_file($logoPath) ? $logoFile : null,
    ];
}

function formatBankAccountNumber(string $digits): string {
    return trim(chunk_split($digits, 4, ' '));
}

function normalizeBankAccountNumber(string $raw): ?string {
    $raw = trim($raw);
    if (!preg_match('/^[0-9\s\-]+$/', $raw)) {
        return null;
    }
    $digits = preg_replace('/\D/', '', $raw);
    return ($digits !== '' && strlen($digits) <= 30) ? $digits : null;
}

function createBankAccount(string $name, string $number, string $holder, string $branch): int {
    $pdo = getDBConnection();

    try {
        $pdo->beginTransaction();

        $isFirst = ((int) $pdo->query("SELECT COUNT(*) FROM bank_accounts FOR UPDATE")->fetchColumn() === 0);

        $stmt = $pdo->prepare(
            "INSERT INTO bank_accounts (bank_name, account_number, account_holder, branch, is_active)
             VALUES (:name, :number, :holder, :branch, :active)"
        );
        $stmt->execute([
            'name' => trim($name),
            'number' => $number,
            'holder' => trim($holder),
            'branch' => trim($branch),
            'active' => $isFirst ? 1 : 0,
        ]);
        $newId = (int) $pdo->lastInsertId();

        $pdo->commit();
        return $newId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function updateBankAccount(int $bankId, string $name, string $number, string $holder, string $branch): bool {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        "UPDATE bank_accounts
         SET bank_name = :name, account_number = :number, account_holder = :holder, branch = :branch
         WHERE bank_id = :id"
    );
    return $stmt->execute([
        'id' => $bankId,
        'name' => trim($name),
        'number' => $number,
        'holder' => trim($holder),
        'branch' => trim($branch),
    ]);
}

function setActiveBankAccount(int $bankId): array {
    $pdo = getDBConnection();

    try {
        $pdo->beginTransaction();

        $stmtCheck = $pdo->prepare("SELECT bank_id FROM bank_accounts WHERE bank_id = :id FOR UPDATE");
        $stmtCheck->execute(['id' => $bankId]);
        if (!$stmtCheck->fetch()) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Rekening bank tidak ditemukan.'];
        }

        $pdo->exec("UPDATE bank_accounts SET is_active = 0 WHERE is_active = 1");
        $stmt = $pdo->prepare("UPDATE bank_accounts SET is_active = 1 WHERE bank_id = :id");
        $stmt->execute(['id' => $bankId]);

        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        return ['ok' => false, 'message' => 'Gagal mengaktifkan rekening. Silakan coba lagi.'];
    }
}

function deleteBankAccount(int $bankId): array {
    $pdo = getDBConnection();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT is_active FROM bank_accounts WHERE bank_id = :id FOR UPDATE");
        $stmt->execute(['id' => $bankId]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Rekening bank tidak ditemukan.'];
        }

        $total = (int) $pdo->query("SELECT COUNT(*) FROM bank_accounts")->fetchColumn();
        if ((int) $row['is_active'] === 1 && $total > 1) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'message' => 'Rekening aktif tidak dapat dihapus. Aktifkan rekening lain terlebih dahulu.',
            ];
        }

        $stmtDel = $pdo->prepare("DELETE FROM bank_accounts WHERE bank_id = :id");
        $stmtDel->execute(['id' => $bankId]);

        $pdo->commit();
        return ['ok' => true, 'was_last' => ($total === 1)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        return ['ok' => false, 'message' => 'Rekening gagal dihapus. Silakan coba lagi.'];
    }
}