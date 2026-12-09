<?php
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/BankAccountModel.php';
require_once __DIR__ . '/../models/SettingModel.php';
require_once __DIR__ . '/../models/OrderModel.php';

requireRole('Admin');
autoCompleteExpiredOrders();

$adminId = currentUser()['user_id'];
$admin = findUserById($adminId);

if (!$admin || $admin['role'] !== 'Admin') {
    session_unset();
    session_destroy();
    session_start();
    setFlash('warning', 'Akun Anda tidak ditemukan. Silakan login kembali.');
    redirect('index.php?page=login');
}

$validTabs = ['profil', 'password', 'bank', 'kapasitas'];
$settingsUrl = static function (string $tab) : string {
    return 'index.php?page=admin-settings&tab=' . $tab;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Profil Akun
    if ($action === 'update_profile') {
        $url = $settingsUrl('profil');
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone_number'] ?? '');
        $currentPassword = $_POST['current_password'] ?? '';
        $emailChanged = $email !== strtolower($admin['email']);
        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Nama lengkap wajib diisi.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Nama lengkap maksimal 100 karakter.';
        }

        if ($email === '') {
            $errors['email'] = 'Email wajib diisi.';
        } elseif (mb_strlen($email) > 100) {
            $errors['email'] = 'Email maksimal 100 karakter.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid.';
        } elseif ($emailChanged && isEmailTakenByOther($email, $adminId)) {
            $errors['email'] = 'Email sudah terdaftar';
        }

        $normalizedPhone = normalizePhoneNumber($phone);
        if ($phone === '') {
            $errors['phone_number'] = 'Nomor telepon wajib diisi.';
        } elseif ($normalizedPhone === null) {
            $errors['phone_number'] = 'Format nomor telepon tidak valid (9-15 digit angka).';
        }

        if ($emailChanged && empty($errors['email'])) {
            if ($currentPassword === '') {
                $errors['current_password'] = 'Password wajib diisi untuk mengubah email.';
            } elseif (!password_verify($currentPassword, $admin['password'])) {
                $errors['current_password'] = 'Password salah.';
            }
        }

        $old = [
            'section' => 'profil',
            'name' => $name,
            'email' => $email,
            'phone_number' => $phone,
        ];

        if (!empty($errors)) {
            redirectWithErrors($url, $errors, $old);
        }

        $saved = false;
        try {
            $saved = updateAdminProfile(
                $adminId,
                $name,
                $emailChanged ? $email : $admin['email'],
                $normalizedPhone
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                redirectWithErrors($url, ['email' => 'Email sudah terdaftar'], $old);
            }
            error_log($e->getMessage());
        }

        if (!$saved) {
            setFlash('danger', 'Profil gagal diperbarui. Silakan coba lagi.');
            redirect($url);
        }

        if ($emailChanged) {
            session_unset();
            session_destroy();
            session_start();
            setFlash('success', 'Email berhasil diubah. Silakan login kembali dengan email baru.');
            redirect('index.php?page=login');
        }

        $_SESSION['name'] = $name;
        setFlash('success', 'Profil berhasil diperbarui.');
        redirect($url);
    }

    // Ubah Password
    if ($action === 'change_password') {
        $url = $settingsUrl('password');
        $oldPassword = $_POST['old_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $errors = [];

        if ($oldPassword === '') {
            $errors['old_password'] = 'Password lama wajib diisi.';
        } elseif (!password_verify($oldPassword, $admin['password'])) {
            $errors['old_password'] = 'Password lama salah.';
        }

        if ($newPassword === '') {
            $errors['new_password'] = 'Password baru wajib diisi.';
        } elseif (strlen($newPassword) < 8) {
            $errors['new_password'] = 'Password baru minimal 8 karakter.';
        } elseif (strlen($newPassword) > 72) {
            $errors['new_password'] = 'Password baru maksimal 72 karakter.';
        } elseif ($newPassword === $oldPassword) {
            $errors['new_password'] = 'Password baru harus berbeda dari password lama.';
        }

        if ($confirmPassword === '') {
            $errors['confirm_password'] = 'Konfirmasi password wajib diisi.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors['confirm_password'] = 'Konfirmasi password tidak cocok.';
        }

        if (!empty($errors)) {
            redirectWithErrors($url, $errors);
        }

        if (!updateUserPassword($adminId, $newPassword)) {
            setFlash('danger', 'Password gagal diperbarui. Silakan coba lagi.');
            redirect($url);
        }

        session_regenerate_id(true);
        setFlash('success', 'Password berhasil diperbarui.');
        redirect($url);
    }

    // Rekening Bank
    if ($action === 'bank_create' || $action === 'bank_update') {
        $url = $settingsUrl('bank');
        $bankId = (int) ($_POST['bank_id'] ?? 0);
        $bankName = trim($_POST['bank_name'] ?? '');
        $numberRaw = trim($_POST['account_number'] ?? '');
        $holder = trim($_POST['account_holder'] ?? '');
        $branch = trim($_POST['branch'] ?? '');
        $errors = [];

        if ($action === 'bank_update' && ($bankId <= 0 || !getBankAccountById($bankId))) {
            setFlash('danger', 'Rekening bank tidak ditemukan.');
            redirect($url);
        }

        if ($bankName === '') {
            $errors['bank_name'] = 'Nama bank wajib diisi.';
        } elseif (mb_strlen($bankName) > 50) {
            $errors['bank_name'] = 'Nama bank maksimal 50 karakter.';
        }

        $number = normalizeBankAccountNumber($numberRaw);
        if ($numberRaw === '') {
            $errors['account_number'] = 'Nomor rekening wajib diisi.';
        } elseif ($number === null) {
            $errors['account_number'] = 'Nomor rekening hanya boleh berisi angka (maksimal 30 digit).';
        }

        if ($holder === '') {
            $errors['account_holder'] = 'Atas nama wajib diisi.';
        } elseif (mb_strlen($holder) > 100) {
            $errors['account_holder'] = 'Atas nama maksimal 100 karakter.';
        }

        if ($branch === '') {
            $errors['branch'] = 'Cabang wajib diisi.';
        } elseif (mb_strlen($branch) > 50) {
            $errors['branch'] = 'Cabang maksimal 50 karakter.';
        }

        $old = [
            'section' => 'bank',
            'modal_mode' => $action === 'bank_create' ? 'create' : 'update',
            'bank_id' => $bankId,
            'bank_name' => $bankName,
            'account_number' => $numberRaw,
            'account_holder' => $holder,
            'branch' => $branch,
        ];

        if (!empty($errors)) {
            redirectWithErrors($url, $errors, $old);
        }

        try {
            if ($action === 'bank_create') {
                createBankAccount($bankName, $number, $holder, $branch);
            } else {
                updateBankAccount($bankId, $bankName, $number, $holder, $branch);
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            setFlash('danger', 'Rekening bank gagal disimpan. Silakan coba lagi.');
            redirect($url);
        }

        setFlash('success', $action === 'bank_create' ? 'Rekening bank berhasil ditambahkan.' : 'Rekening bank berhasil diperbarui.');
        redirect($url);
    }

    if ($action === 'bank_set_active') {
        $url = $settingsUrl('bank');
        $bankId = (int) ($_POST['bank_id'] ?? 0);
        $bank = $bankId > 0 ? getBankAccountById($bankId) : null;

        if (!$bank) {
            setFlash('danger', 'Rekening bank tidak ditemukan.');
            redirect($url);
        }

        if ((int) $bank['is_active'] === 1) {
            setFlash('info', 'Rekening ' . $bank['bank_name'] . ' sudah menjadi rekening utama. Aktifkan rekening lain untuk menggantinya.');
            redirect($url);
        }

        $result = setActiveBankAccount($bankId);
        if (!$result['ok']) {
            setFlash('danger', $result['message']);
            redirect($url);
        }

        setFlash('success', 'Rekening ' . $bank['bank_name'] . ' kini menjadi rekening utama untuk pembayaran.');
        redirect($url);
    }

    if ($action === 'bank_delete') {
        $url = $settingsUrl('bank');
        $bankId = (int) ($_POST['bank_id'] ?? 0);
        $bank = $bankId > 0 ? getBankAccountById($bankId) : null;

        if (!$bank) {
            setFlash('danger', 'Rekening bank tidak ditemukan.');
            redirect($url);
        }

        $result = deleteBankAccount($bankId);
        if (!$result['ok']) {
            setFlash('danger', $result['message']);
            redirect($url);
        }

        if (!empty($result['was_last'])) {
            setFlash('warning', 'Rekening terakhir dihapus. Pelanggan tidak dapat mengunggah bukti pembayaran sampai ada rekening aktif.');
        } else {
            setFlash('success', 'Rekening ' . $bank['bank_name'] . ' berhasil dihapus.');
        }
        redirect($url);
    }

    if ($action === 'update_slot_capacities') {
        $url = $settingsUrl('kapasitas');
        $rawValues = [
            'max_pagi' => trim((string) ($_POST['max_pagi'] ?? '')),
            'max_siang' => trim((string) ($_POST['max_siang'] ?? '')),
            'max_malam' => trim((string) ($_POST['max_malam'] ?? '')),
        ];
        $labels = [
            'max_pagi' => 'Kapasitas Slot Pagi',
            'max_siang' => 'Kapasitas Slot Siang',
            'max_malam' => 'Kapasitas Slot Malam',
        ];
        $errors = [];
        $parsed = [];

        foreach ($rawValues as $fieldKey => $rawVal) {
            if ($rawVal === '') {
                $errors[$fieldKey] = $labels[$fieldKey] . ' wajib diisi.';
            } elseif (!ctype_digit($rawVal)) {
                $errors[$fieldKey] = $labels[$fieldKey] . ' harus berupa bilangan bulat positif.';
            } else {
                $num = (int) $rawVal;
                if ($num < MIN_SLOT_CAPACITY || $num > MAX_SLOT_CAPACITY) {
                    $errors[$fieldKey] = $labels[$fieldKey] . ' harus antara ' . MIN_SLOT_CAPACITY . ' hingga ' . MAX_SLOT_CAPACITY . ' porsi.';
                } else {
                    $parsed[$fieldKey] = $num;
                }
            }
        }

        if (!empty($errors)) {
            redirectWithErrors($url, $errors, array_merge(['section' => 'kapasitas'], $rawValues));
        }

        if (!updateSlotCapacities($parsed['max_pagi'], $parsed['max_siang'], $parsed['max_malam'])) {
            setFlash('danger', 'Kapasitas slot gagal disimpan. Silakan coba lagi.');
            redirect($url);
        }

        $overRows = getOverCapacityDates();
        if (!empty($overRows)) {
            setFlash('warning', 'Kapasitas disimpan. Ada ' . count($overRows) . ' jadwal yang melebihi kuota baru, lihat peringatan di bawah.');
        } else {
            setFlash('success', 'Kapasitas maksimum porsi harian per slot berhasil diperbarui.');
        }
        redirect($url);
    }

    redirect($settingsUrl('profil'));
}

$activeTab = $_GET['tab'] ?? 'profil';
if (!in_array($activeTab, $validTabs, true)) {
    $activeTab = 'profil';
}

$profile = [
    'name' => $admin['name'],
    'email' => $admin['email'],
    'phone_number' => $admin['phone_number'] ?? '',
];

$old = getOldInput();
$profileForm = (($old['section'] ?? '') === 'profil') ? array_merge($profile, $old) : $profile;
$bankOld = (($old['section'] ?? '') === 'bank') ? $old : [];
$capacityOld = (($old['section'] ?? '') === 'kapasitas') ? $old : [];

$banks = getAllBankAccounts();
$slotCapacities = getSlotCapacities();
$slotPeakSummary = getSlotPeakUsageSummary(30);
$overCapacityBySlot = ['Pagi' => [], 'Siang' => [], 'Malam' => []];
$overCapacityTotal = 0;
if ($activeTab === 'kapasitas') {
    $overRows = getOverCapacityDates();
    $overCapacityTotal = count($overRows);
    foreach (groupOverCapacityRows($overRows) as $g) {
        $overCapacityBySlot[$g['slot']][] = $g;
    }
}

render('admin/settings', [
    'title' => 'Pengaturan - MealMate',
    'activeTab' => $activeTab,
    'profile' => $profile,
    'form' => $profileForm,
    'bankOld' => $bankOld,
    'capacityOld' => $capacityOld,
    'banks' => $banks,
    'slotCapacities' => $slotCapacities,
    'slotPeakSummary' => $slotPeakSummary,
    'overCapacityBySlot' => $overCapacityBySlot,
    'overCapacityTotal' => $overCapacityTotal,
    'errors' => getValidationErrors(),
], 'admin');