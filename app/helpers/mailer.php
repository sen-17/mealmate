<?php
require_once __DIR__ . '/../config/database.php';

function buildAppBaseUrl(): string {
    $config = getDBConfig();
    $configured = trim((string) ($config['app_url'] ?? ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    $basePath = ($scriptDir === '/' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/');

    return $scheme . '://' . $host . $basePath;
}

function sendPasswordResetEmail(string $toEmail, string $toName, string $resetLink): array {
    $config = getDBConfig();
    $apiKey = trim((string) ($config['brevo_api_key'] ?? ''));
    $fromEmail = trim((string) ($config['mail_from_email'] ?? ''));
    $fromName = trim((string) ($config['mail_from_name'] ?? 'MealMate Catering'));

    if ($apiKey === '' || $fromEmail === '') {
        return [
            'ok' => false,
            'message' => 'Konfigurasi API Email (Brevo) belum diisi pada app/config/credentials.php.',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'message' => 'Ekstensi PHP cURL tidak aktif pada server.',
        ];
    }

    $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
    $safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');

    $htmlContent = '
    <div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; background: #FAF8F2; padding: 24px; border-radius: 14px; border: 1px solid #E8E3D5;">
        <h2 style="color: #13523C; margin-top: 0;">Pemulihan Kata Sandi MealMate</h2>
        <p style="color: #2B332E; font-size: 14px; line-height: 1.6;">Halo <strong>' . $safeName . '</strong>,</p>
        <p style="color: #2B332E; font-size: 14px; line-height: 1.6;">
            Kami menerima permintaan untuk mengatur ulang kata sandi akun MealMate Anda. Klik tombol di bawah ini untuk membuat kata sandi baru:
        </p>
        <p style="text-align: center; margin: 28px 0;">
            <a href="' . $safeLink . '" style="background: #1F5A3F; color: #FFFFFF; text-decoration: none; padding: 12px 26px; border-radius: 10px; font-weight: 600; display: inline-block;">
                Buat Kata Sandi Baru
            </a>
        </p>
        <p style="color: #5C645F; font-size: 13px; line-height: 1.5;">
            Tautan ini hanya dapat digunakan <strong>satu kali</strong> dan akan kedaluwarsa dalam <strong>15 menit</strong>.
            Jika Anda tidak merasa meminta pengaturan ulang kata sandi, silakan abaikan email ini.
        </p>
        <hr style="border: none; border-top: 1px solid #E2DDD0; margin: 20px 0;">
        <p style="color: #7D8580; font-size: 12px; word-break: break-all;">
            Jika tombol di atas tidak berfungsi, salin dan tempel tautan berikut ke browser Anda:<br>
            <a href="' . $safeLink . '" style="color: #13523C;">' . $safeLink . '</a>
        </p>
    </div>';

    $payload = json_encode([
        'sender' => [
            'name' => $fromName,
            'email' => $fromEmail,
        ],
        'to' => [
            [
                'email' => $toEmail,
                'name' => $toName,
            ],
        ],
        'subject' => 'Tautan Reset Kata Sandi - MealMate',
        'htmlContent' => $htmlContent,
    ]);

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'accept: application/json',
            'api-key: ' . $apiKey,
            'content-type: application/json',
        ],
    ]);

    $responseBody = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responseBody === false || $curlErr !== '') {
        error_log('Brevo API cURL error: ' . $curlErr);
        return [
            'ok' => false,
            'message' => 'Gagal terhubung ke layanan pengiriman email. Silakan coba beberapa saat lagi.',
        ];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        error_log('Brevo API HTTP ' . $httpCode . ': ' . $responseBody);
        $decoded = json_decode($responseBody, true);
        $apiDetail = is_array($decoded) && !empty($decoded['message']) ? ' (' . $decoded['message'] . ')' : '';
        return [
            'ok' => false,
            'message' => 'Layanan pengiriman email menolak permintaan (HTTP ' . $httpCode . ')' . $apiDetail . '.',
        ];
    }

    return ['ok' => true];
}
