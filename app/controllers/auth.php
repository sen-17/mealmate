<?php
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../helpers/mailer.php';

function hitRateLimit(string $key, int $maxAttempts, int $windowSeconds): bool {
    $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'mealmate_fp_rl';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        error_log('Rate limit error: gagal membuat direktori ' . $dir);
        return false;
    }

    $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        error_log('Rate limit error: gagal membuka berkas rate limit.');
        return false;
    }

    flock($fp, LOCK_EX);
    $now = time();
    $raw = stream_get_contents($fp);
    $hits = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($hits)) {
        $hits = [];
    }

    $hits = array_values(array_filter($hits, fn($ts) => is_int($ts) && ($now - $ts) < $windowSeconds));
    $limited = count($hits) >= $maxAttempts;
    if (!$limited) {
        $hits[] = $now;
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($hits));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    return $limited;
}

$page = $_GET['page'] ?? 'login';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

switch ($page) {
    case 'login':
        requireGuest();

        if ($method === 'POST') {
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $errors = [];

            if ($email === '') {
                $errors['email'] = 'Email wajib diisi.';
            }
            if ($password === '') {
                $errors['password'] = 'Password wajib diisi.';
            }
            if (!empty($errors)) {
                redirectWithErrors('index.php?page=login', $errors, ['email' => $email]);
            }

            $user = findUserByEmail($email);
            if (!$user || !password_verify($password, $user['password'])) {
                redirectWithErrors('index.php?page=login', ['general' => 'Email atau password salah'], ['email' => $email]);
            }

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['user_id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['last_activity'] = time();

            $redirectUrl = ($user['role'] === 'Admin')
                ? 'index.php?page=admin-dashboard'
                : ($_SESSION['redirect_after_login'] ?? 'index.php?page=home');
            unset($_SESSION['redirect_after_login']);
            redirect($redirectUrl);
        }

        render('auth/login', [
            'title' => 'Login - MealMate',
            'errors' => getValidationErrors(),
            'old' => getOldInput(),
        ], 'auth');
        break;

    case 'signup':
        requireGuest();

        if ($method === 'POST') {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone_number'] ?? '');
            $password = $_POST['password'] ?? '';
            $errors = [];

            if ($name === '') {
                $errors['name'] = 'Nama lengkap wajib diisi.';
            } elseif (mb_strlen($name) > 100) {
                $errors['name'] = 'Nama lengkap maksimal 100 karakter.';
            }

            if ($email === '') {
                $errors['email'] = 'Email wajib diisi.';
            } elseif (mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Format email tidak valid.';
            } elseif (isEmailTaken($email)) {
                $errors['email'] = 'Email sudah terdaftar';
            }

            if ($phone === '') {
                $errors['phone_number'] = 'Nomor telepon wajib diisi.';
            } elseif (normalizePhoneNumber($phone) === null) {
                $errors['phone_number'] = 'Format nomor telepon tidak valid (9-15 digit angka).';
            }

            if ($password === '') {
                $errors['password'] = 'Password wajib diisi.';
            } elseif (strlen($password) < 8) {
                $errors['password'] = 'Password tidak memenuhi ketentuan: minimal 8 karakter.';
            }

            if (!empty($errors)) {
                redirectWithErrors('index.php?page=signup', $errors, [
                    'name' => $name,
                    'email' => $email,
                    'phone_number' => $phone,
                ]);
            }

            createCustomerUser($name, $email, normalizePhoneNumber($phone), $password);
            setFlash('success', 'Pendaftaran akun berhasil! Silakan masuk menggunakan email dan password Anda.');
            redirect('index.php?page=login');
        }

        render('auth/signup', [
            'title' => 'Daftar Akun - MealMate',
            'errors' => getValidationErrors(),
            'old' => getOldInput(),
        ], 'auth');
        break;

    case 'logout':
        session_unset();
        session_destroy();
        session_start();
        setFlash('success', 'Anda telah berhasil keluar dari sesi.');
        redirect('index.php?page=login');

    case 'forgot-password':
        requireGuest();

        if ($method === 'POST') {
            $email = trim($_POST['email'] ?? '');
            $errors = [];

            if ($email === '') {
                $errors['email'] = 'Email wajib diisi.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Format email tidak valid.';
            }

            if (!empty($errors)) {
                redirectWithErrors('index.php?page=forgot-password', $errors, ['email' => $email]);
            }

            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $normalizedEmail = strtolower($email);
            if (hitRateLimit('ip:' . $ip, 5, 900) || hitRateLimit('email:' . $normalizedEmail, 3, 900)) {
                http_response_code(429);
                setFlash('warning', 'Terlalu banyak permintaan reset kata sandi. Silakan coba lagi beberapa saat lagi.');
                render('auth/forgot_password', [
                    'title' => 'Reset Password - MealMate',
                    'errors' => [],
                    'old' => ['email' => $email],
                ], 'auth');
                break;
            }

            $startedAt = microtime(true);
            $rawToken = bin2hex(random_bytes(32));

            try {
                $user = findUserByEmail($email);
                if ($user) {
                    savePasswordResetToken((int) $user['user_id'], $rawToken, 900);
                    $resetLink = buildAppBaseUrl() . '/index.php?page=reset-password&token=' . urlencode($rawToken);
                    $mailResult = sendPasswordResetEmail($user['email'], $user['name'], $resetLink);
                    if (!$mailResult['ok']) {
                        clearPasswordResetToken((int) $user['user_id']);
                    }
                }
            } catch (Throwable $e) {
                error_log('Forgot password error: ' . $e->getMessage());
            }

            // shortcut: Brevo call is synchronous and can exceed 400ms; move to an async queue for strict constant-time responses.
            $elapsedUs = (int) ((microtime(true) - $startedAt) * 1_000_000);
            $targetUs = 400_000 + random_int(0, 100_000);
            if ($elapsedUs < $targetUs) {
                usleep($targetUs - $elapsedUs);
            }

            setFlash('success', 'Jika email terdaftar, tautan reset akan dikirim ke email tersebut. Tautan berlaku 15 menit.');
            redirect('index.php?page=forgot-password');
        }

        render('auth/forgot_password', [
            'title' => 'Reset Password - MealMate',
            'errors' => getValidationErrors(),
            'old' => getOldInput(),
        ], 'auth');
        break;


    case 'reset-password':
        requireGuest();

        $token = trim((string) ($_GET['token'] ?? ($_POST['token'] ?? '')));
        $user = ($token !== '') ? findUserByValidResetToken($token) : null;

        if (!$user) {
            setFlash('warning', 'Tautan pemulihan kata sandi tidak valid atau telah kedaluwarsa. Silakan kirim ulang tautan reset.');
            redirect('index.php?page=forgot-password');
        }

        if ($method === 'POST') {
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            $errors = [];

            if ($password === '') {
                $errors['password'] = 'Password baru wajib diisi.';
            } elseif (strlen($password) < 8) {
                $errors['password'] = 'Password baru minimal 8 karakter.';
            } elseif (strlen($password) > 72) {
                $errors['password'] = 'Password baru maksimal 72 karakter.';
            } elseif (password_verify($password, $user['password'])) {
                $errors['password'] = 'Password baru harus berbeda dari password yang digunakan sebelumnya.';
            }

            if ($confirmPassword === '') {
                $errors['confirm_password'] = 'Konfirmasi password wajib diisi.';
            } elseif ($password !== $confirmPassword) {
                $errors['confirm_password'] = 'Konfirmasi password tidak cocok.';
            }

            if (!empty($errors)) {
                redirectWithErrors('index.php?page=reset-password&token=' . urlencode($token), $errors);
            }

            if (!resetPasswordWithToken($token, $password)) {
                setFlash('warning', 'Tautan pemulihan kata sandi tidak valid atau telah kedaluwarsa. Silakan kirim ulang tautan reset.');
                redirect('index.php?page=forgot-password');
            }
            setFlash('success', 'Kata sandi Anda berhasil diperbarui! Silakan login dengan kata sandi baru.');
            redirect('index.php?page=login');
        }

        render('auth/reset_password', [
            'title' => 'Buat Kata Sandi Baru - MealMate',
            'token' => $token,
            'email' => $user['email'],
            'errors' => getValidationErrors(),
        ], 'auth');
        break;

    case 'change-password':
        requireRole('Pelanggan');

        $userId = currentUser()['user_id'];
        $user = findUserById($userId);

        if (!$user) {
            session_unset();
            session_destroy();
            session_start();
            setFlash('warning', 'Akun Anda tidak ditemukan. Silakan login kembali.');
            redirect('index.php?page=login');
        }

        if ($method === 'POST') {
            $oldPassword = $_POST['old_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            $errors = [];

            if ($oldPassword === '') {
                $errors['old_password'] = 'Password lama wajib diisi.';
            } elseif (!password_verify($oldPassword, $user['password'])) {
                $errors['old_password'] = 'Password lama salah.';
            }

            if ($newPassword === '') {
                $errors['new_password'] = 'Password baru wajib diisi.';
            } elseif (strlen($newPassword) < 8) {
                $errors['new_password'] = 'Password baru minimal 8 karakter.';
            } elseif (strlen($newPassword) > 72) {
                $errors['new_password'] = 'Password baru maksimal 72 karakter.';
            } elseif (empty($errors['old_password']) && $newPassword === $oldPassword) {
                $errors['new_password'] = 'Password baru harus berbeda dari password lama.';
            }

            if ($confirmPassword === '') {
                $errors['confirm_password'] = 'Konfirmasi password wajib diisi.';
            } elseif ($newPassword !== $confirmPassword) {
                $errors['confirm_password'] = 'Konfirmasi password tidak cocok.';
            }

            if (!empty($errors)) {
                redirectWithErrors('index.php?page=change-password', $errors);
            }

            $saved = false;

            try {
                $saved = updateUserPassword($userId, $newPassword);
            } catch (PDOException $e) {
                error_log($e->getMessage());
            }

            if (!$saved) {
                setFlash('danger', 'Password gagal diubah. Silakan coba lagi.');
                redirect('index.php?page=change-password');
            }

            session_regenerate_id(true);
            $_SESSION['password_changed'] = true;
            redirect('index.php?page=change-password');
        }

        $passwordChanged = !empty($_SESSION['password_changed']);
        unset($_SESSION['password_changed']);

        render('auth/change_password', [
            'title' => 'Ubah Password - MealMate',
            'passwordChanged' => $passwordChanged,
            'errors' => getValidationErrors(),
        ], 'auth');
        break;
}
