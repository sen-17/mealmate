<?php
// Jalankan: php database/seed_realistic.php
// Semua data dihapus dan diisi ulang, kecuali satu akun admin dan settings.

declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/models/OrderModel.php';

function insertRows(PDO $pdo, string $table, array $columns, array $rows): void
{
    $names = '`' . implode('`, `', $columns) . '`';
    $marks = implode(', ', array_fill(0, count($columns), '?'));
    $statement = $pdo->prepare("INSERT INTO $table ($names) VALUES ($marks)");

    foreach ($rows as $row) {
        $statement->execute($row);
    }
}

$pdo = getDBConnection();
$pdo->exec("SET time_zone = '+07:00'");

$adminId = $pdo->query("SELECT user_id FROM users WHERE role = 'Admin' ORDER BY user_id LIMIT 1")->fetchColumn();
if (!$adminId) {
    fwrite(STDERR, "Akun admin tidak ditemukan.\n");
    exit(1);
}

$customers = [
    [2, 'Rizky Ramadhan', 'rizky.ramadhan@example.com', '081270112201', 'Perum. Taman Raya Tahap 2 Blok C No. 14, Kel. Belian, Kec. Batam Kota, Kota Batam 29464'],
    [3, 'Siti Nurhaliza', 'siti.nurhaliza@example.com', '081364223302', 'Jl. Teuku Umar No. 28, Kel. Lubuk Baja Kota, Kec. Lubuk Baja, Kota Batam 29444'],
    [4, 'Budi Hartono', 'budi.hartono@example.com', '085272334403', 'Perum. Cendana Tahap 3 Blok F No. 7, Batam Center, Kec. Batam Kota, Kota Batam 29461'],
    [5, 'Nadia Putri', 'nadia.putri@example.com', '081268445504', 'Komp. Nagoya Hill Residence Blok A No. 5, Nagoya, Kota Batam 29444'],
    [6, 'Fajar Nugroho', 'fajar.nugroho@example.com', '081377556605', 'Perum. Bengkong Sadai Blok D No. 19, Kec. Bengkong, Kota Batam 29432'],
    [7, 'Dewi Lestari', 'dewi.lestari@example.com', '085363667706', 'Jl. Gajah Mada No. 45, Tiban Indah, Kec. Sekupang, Kota Batam 29426'],
    [8, 'Andi Wijaya', 'andi.wijaya@example.com', '081275778807', 'Perum. Baloi Center Blok B No. 12, Lubuk Baja, Kota Batam 29441'],
    [9, 'Fitri Handayani', 'fitri.handayani@example.com', '081362889908', 'Perum. Marina City Blok E No. 8, Kel. Tanjung Riau, Kec. Sekupang, Kota Batam 29425'],
    [10, 'Agus Setiawan', 'agus.setiawan@example.com', '085271990009', 'Jl. Letjen Suprapto No. 102, Sagulung, Kec. Batu Aji, Kota Batam 29422'],
    [11, 'Rina Kusuma', 'rina.kusuma@example.com', '081266101110', 'Perum. Sukajadi Residence No. 21, Kel. Sukajadi, Kec. Batam Kota, Kota Batam 29462'],
    [12, 'Dimas Prasetyo', 'dimas.prasetyo@example.com', '081374212211', 'Jl. Hang Tuah No. 16, Kel. Sambau, Kec. Nongsa, Kota Batam 29466'],
    [13, 'Larasati Wulandari', 'larasati.wulandari@example.com', '085369323312', 'Komp. Botania Garden Blok H No. 3, Kel. Belian, Kec. Batam Kota, Kota Batam 29464'],
    [14, 'Hendra Gunawan', 'hendra.gunawan@example.com', '081273434413', 'Jl. Laksamana Bintan No. 55, Sungai Panas, Kec. Batam Kota, Kota Batam 29456'],
    [15, 'Maya Puspita', 'maya.puspita@example.com', '081365545514', 'Perum. Tiban Koperasi Blok K No. 27, Kec. Sekupang, Kota Batam 29426'],
];

// Urutan: 1-9 pagi, 10-18 siang, 19-27 malam.
$menus = [
    [1, 'Nasi Uduk Spesial', 'Nasi uduk gurih santan dengan telur balado, bihun goreng, kerupuk, dan sambal kacang.', 'menu_m01_nasi_uduk.jpg'],
    [2, 'Bubur Ayam Komplit', 'Bubur nasi lembut dengan ayam suwir, kacang kedelai goreng, daun bawang, kerupuk, dan sambal.', 'menu_m02_bubur_ayam.jpg'],
    [3, 'Lontong Sayur Padang', 'Potongan lontong dalam kuah gulai nangka santan gurih, dilengkapi telur rebus, daging, dan kerupuk merah.', 'menu_m03_lontong_sayur.jpg'],
    [4, 'Nasi Kuning Komplit', 'Nasi kuning harum kunyit dan santan dengan ayam goreng, tempe orek, telur dadar iris, lalapan, dan sambal.', 'menu_m04_nasi_kuning.jpg'],
    [5, 'Nasi Goreng Kampung', 'Nasi goreng berbumbu rempah rumahan disajikan dengan telur mata sapi, ayam goreng, dan irisan jeruk nipis.', 'menu_m05_nasi_goreng.jpg'],
    [6, 'Mie Goreng Jawa', 'Mie goreng bumbu kecap manis gurih dengan suwiran ayam, sayuran segar, dan kerupuk renyah.', 'menu_m06_mie_goreng.jpg'],
    [7, 'Ketoprak Jakarta', 'Ketupat, bihun, tahu goreng, dan tauge disiram bumbu kacang bawang putih dengan telur rebus dan kerupuk.', 'menu_m07_ketoprak.jpg'],
    [8, 'Nasi Pecel Madiun', 'Nasi hangat dengan aneka sayuran rebus, siraman sambal pecel kacang, tempe goreng, dan sate telur puyuh.', 'menu_m08_nasi_pecel.jpg'],
    [9, 'Nasi Liwet Solo', 'Nasi liwet gurih khas Solo dengan suwiran ayam kampung, labu siam, dan siraman santan areh kental.', 'menu_m09_nasi_liwet.jpg'],
    [10, 'Rendang Ayam Padang', 'Ayam dimasak perlahan dengan santan dan rempah Minang hingga bumbu meresap kering, disajikan dengan nasi.', 'menu_m10_rendang.jpg'],
    [11, 'Ayam Bakar Madu', 'Potongan ayam bakar olesan bumbu madu dan kecap manis yang gurih, harum, dan empuk.', 'menu_m11_ayam_bakar.jpg'],
    [12, 'Sate Ayam Madura', 'Tusuk sate ayam panggang arang yang empuk dengan bumbu kacang halus dan kecap manis.', 'menu_m12_sate_ayam.jpg'],
    [13, 'Ayam Geprek Sambal Bawang', 'Ayam goreng tepung renyah digeprek bersama sambal bawang pedas, disajikan dengan nasi hangat dan timun.', 'menu_m13_ayam_geprek.jpg'],
    [14, 'Ikan Bakar Kecap', 'Ikan gurame bakar bumbu kecap manis dan rempah pilihan, dilengkapi sambal kecap dan irisan tomat timun.', 'menu_m14_ikan_bakar.jpg'],
    [15, 'Ayam Goreng Kremes', 'Ayam goreng bumbu ungkep yang gurih dan renyah di luar, empuk di dalam, disajikan bersama lalapan segar.', 'menu_m15_ayam_goreng.jpg'],
    [16, 'Gudeg Jogja Komplit', 'Nangka muda masak manis khas Yogyakarta dengan ayam suwir, krecek, tahu bacem, dan telur pindang.', 'menu_m16_gudeg.jpg'],
    [17, 'Rawon Sapi Surabaya', 'Daging sapi empuk dalam kuah kluwek hitam gurih dengan nasi hangat, tauge pendek, telur asin, dan sambal.', 'menu_m17_rawon.jpg'],
    [18, 'Gado-Gado Siram', 'Sayuran rebus segar, tahu, tempe, telur, dan kerupuk disiram bumbu kacang gurih yang pas.', 'menu_m18_gado_gado.jpg'],
    [19, 'Soto Ayam Lamongan', 'Soto kuah kuning bening harum rempah dengan ayam suwir, soun, telur rebus, dan perasan jeruk nipis.', 'menu_m19_soto_ayam.jpg'],
    [20, 'Sop Buntut Kuah', 'Sup buntut sapi empuk berkuah kaldu rempah hangat dengan wortel, kentang, tomat, dan nasi putih.', 'menu_m20_sop_buntut.jpg'],
    [21, 'Capcay Kuah Ayam', 'Tumis wortel, kembang kol, sawi, dan potongan ayam dalam kuah gurih ringan yang segar.', 'menu_m21_capcay.jpg'],
    [22, 'Bakso Sapi Kuah', 'Bakso sapi kenyal dengan tahu, bihun, dan kuah kaldu sapi hangat bertabur bawang goreng dan seledri.', 'menu_m22_bakso.jpg'],
    [23, 'Bebek Goreng Krispi', 'Bebek goreng garing berbumbu rempah khas disajikan dengan nasi putih hangat dan irisan buah segar.', 'menu_m23_bebek_goreng.jpg'],
    [24, 'Gulai Ayam Rempah', 'Ayam dimasak dalam kuah gulai santan kaya kunyit, lengkuas, dan serai, disajikan bersama nasi dan lalapan.', 'menu_m24_gulai.jpg'],
    [25, 'Semur Ayam & Tempe', 'Ayam dan tempe goreng dalam balutan bumbu kecap rempah manis gurih, lengkap dengan lalapan dan sambal.', 'menu_m25_semur.jpg'],
    [26, 'Bihun Goreng Spesial', 'Bihun goreng lembut dengan suwiran ayam, sayuran, dan taburan bawang goreng yang harum.', 'menu_m26_bihun_goreng.jpg'],
    [27, 'Kwetiau Goreng Spesial', 'Kwetiau goreng bumbu kecap gurih dengan tauge, sawi, telur, dan acar mentimun wortel segar.', 'menu_m27_kwetiau_goreng.jpg'],
];

$packages = [
    [1, 'Paket Harian Praktis', 'Langganan 5 hari kerja dengan pilihan menu rumahan seimbang, cocok untuk mahasiswa dan pekerja.', 125000, 'pkg_p01_paket_harian.jpg', 5, 'Senin-Jumat'],
    [2, 'Paket Kerja Mantap', 'Menu makan 5 hari kerja dengan porsi lebih lengkap dan lauk bervariasi untuk aktivitas padat.', 150000, 'pkg_p02_paket_kerja.jpg', 5, 'Senin-Jumat'],
    [3, 'Paket Seminggu Penuh', 'Solusi makan praktis selama 7 hari penuh termasuk akhir pekan tanpa perlu repot memikirkan menu.', 210000, 'pkg_p03_paket_seminggu.jpg', 7, 'Senin-Minggu'],
    [4, 'Paket Bulanan Hemat', 'Paket makan selama 20 hari kerja dengan harga per porsi paling hemat dan variasi menu setiap hari.', 460000, 'pkg_p04_paket_bulanan.jpg', 20, 'Senin-Jumat'],
];

// [id, user, paket, mulai, slot, catatan, status, dibuat]
$orders = [
    [1, 2, 1, '2026-12-28', 'Pagi', 'Titip di teras depan bila belum buka pintu.', 'Selesai', '2026-12-27 10:15:00'],
    [2, 3, 2, '2026-12-28', 'Siang', 'Sambal dipisah kalau bisa.', 'Selesai', '2026-12-27 11:40:00'],
    [3, 4, 1, '2026-12-28', 'Malam', 'Antar lewat gerbang samping.', 'Selesai', '2026-12-27 14:05:00'],
    [4, 5, 2, '2026-12-28', 'Pagi', null, 'Selesai', '2026-12-27 16:20:00'],
    [5, 6, 1, '2026-12-28', 'Siang', 'Kurangi minyak kalau memungkinkan.', 'Selesai', '2026-12-27 19:10:00'],
    [6, 7, 3, '2026-12-31', 'Malam', 'Hubungi WA saat sampai depan rumah.', 'Aktif', '2026-12-30 09:30:00'],
    [7, 8, 3, '2027-01-01', 'Siang', null, 'Aktif', '2026-12-31 15:45:00'],
    [8, 9, 1, '2027-01-04', 'Pagi', 'Titip di pos satpam blok E.', 'Aktif', '2027-01-01 08:20:00'],
    [9, 10, 2, '2027-01-04', 'Siang', null, 'Aktif', '2027-01-01 10:15:00'],
    [10, 11, 3, '2027-01-02', 'Pagi', 'Tanpa daun seledri.', 'Aktif', '2027-01-01 13:50:00'],
    [11, 12, 4, '2027-01-04', 'Siang', 'Antar ke resepsionis kantor.', 'Aktif', '2027-01-01 16:30:00'],
    [12, 13, 1, '2027-01-04', 'Malam', null, 'Aktif', '2027-01-01 19:05:00'],
    [13, 14, 2, '2027-01-04', 'Pagi', null, 'Menunggu Verifikasi', '2027-01-02 09:10:00'],
    [14, 15, 3, '2027-01-03', 'Siang', 'Tidak terlalu pedas.', 'Menunggu Verifikasi', '2027-01-02 10:35:00'],
    [15, 2, 1, '2027-01-04', 'Malam', null, 'Menunggu Verifikasi', '2027-01-02 12:00:00'],
    [16, 3, 4, '2027-01-04', 'Pagi', 'Kirim sebelum jam 07.30.', 'Menunggu Verifikasi', '2027-01-02 13:20:00'],
    [17, 4, 1, '2027-01-04', 'Siang', null, 'Ditolak', '2027-01-02 08:45:00'],
    [18, 5, 2, '2027-01-04', 'Malam', null, 'Ditolak', '2027-01-02 11:15:00'],
    [19, 6, 3, '2027-01-04', 'Malam', null, 'Belum Dibayar', '2027-01-02 15:10:00'],
    [20, 7, 1, '2027-01-05', 'Pagi', null, 'Belum Dibayar', '2027-01-02 16:40:00'],
    [21, 8, 2, '2027-01-04', 'Siang', 'Titip di meja depan.', 'Belum Dibayar', '2027-01-02 18:25:00'],
    [22, 9, 1, '2027-01-04', 'Malam', null, 'Dibatalkan', '2027-01-01 11:00:00'],
    [23, 10, 3, '2027-01-03', 'Pagi', null, 'Dibatalkan', '2027-01-01 14:30:00'],
    [24, 11, 2, '2027-01-05', 'Siang', null, 'Dibatalkan', '2027-01-02 07:50:00'],
];

// [order, menu, rating, komentar, dibuat]
$reviews = [
    [1, 1, 5, 'Nasi uduknya wangi santan dan sambal kacangnya pas untuk sarapan sebelum kerja.', '2026-12-28 09:20:00'],
    [1, 2, 4, 'Bubur ayamnya lembut dan porsinya cukup mengenyangkan, kerupuknya tetap renyah.', '2026-12-29 09:45:00'],
    [1, 3, 5, 'Lontong sayur Padangnya juara, kuah gulai nangkanya kental dan tidak enek.', '2026-12-30 10:10:00'],
    [2, 10, 5, 'Rendang ayamnya empuk banget, bumbunya meresap sampai ke dalam.', '2026-12-28 13:35:00'],
    [2, 11, 4, 'Ayam bakar madunya manis gurih, cocok dimakan siang-siang.', '2026-12-29 14:05:00'],
    [2, 13, 3, 'Sambalnya lumayan pedas, tapi bagian tepungnya agak lembek waktu sampai.', '2026-12-31 13:50:00'],
    [3, 19, 5, 'Soto ayam Lamongannya hangat dan segar, pas banget untuk makan malam.', '2026-12-28 20:15:00'],
    [3, 20, 4, 'Sop buntutnya empuk, kuahnya gurih ringan.', '2026-12-29 20:40:00'],
    [3, 22, 4, null, '2026-12-31 20:25:00'],
    [4, 4, 5, 'Nasi kuningnya komplet dan harum kunyit, tempe oreknya garing.', '2026-12-31 09:30:00'],
    [4, 5, 4, 'Nasi goreng kampungnya enak, tidak terlalu berminyak.', '2027-01-01 09:15:00'],
    [5, 12, 5, 'Sate ayam Maduranya mantap, bumbu kacangnya halus dan tidak pahit.', '2026-12-30 13:45:00'],
    [5, 14, 2, 'Ikannya enak, cuma di pesanan saya agak keasinan di bagian kulit.', '2027-01-01 14:20:00'],
    [5, 11, 4, null, '2027-01-02 10:05:00'],
];

$bankAccounts = [
    [1, 'BCA', '0000012345', 'MealMate Catering', 'Nagoya', 1],
    [2, 'Mandiri', '0000067890', 'MealMate Catering', 'Batam Center', 0],
];

$pdo->beginTransaction();

try {
    $pdo->exec("INSERT IGNORE INTO settings (setting_key, setting_value)
        VALUES ('max_quota_pagi', '50'), ('max_quota_siang', '30'), ('max_quota_malam', '50')");

    foreach (['reviews', 'payments', 'orders', 'daily_menus', 'packages', 'menus', 'bank_accounts'] as $table) {
        $pdo->exec("DELETE FROM $table");
    }
    $pdo->prepare('DELETE FROM users WHERE user_id != ?')->execute([$adminId]);

    $passwordHash = password_hash('pelanggan123', PASSWORD_DEFAULT);
    $userRows = [];
    foreach ($customers as [$id, $name, $email, $phone, $address]) {
        $userRows[] = [$id, $name, $email, $passwordHash, $phone, $address, 'Pelanggan'];
    }
    insertRows($pdo, 'users', ['user_id', 'name', 'email', 'password', 'phone_number', 'address', 'role'], $userRows);
    insertRows($pdo, 'menus', ['menu_id', 'menu_name', 'description', 'image'], $menus);
    insertRows($pdo, 'packages', ['package_id', 'package_name', 'description', 'price', 'image', 'duration_days', 'applicable_days'], $packages);

    // Riwayat 5 hari, lalu periode utama 9 hari dengan 27 menu tanpa pengulangan.
    $scheduleRows = [];
    foreach (['2026-12-28' => 5, '2027-01-02' => 9] as $startDate => $dayCount) {
        for ($day = 0; $day < $dayCount; $day++) {
            $date = date('Y-m-d', strtotime("$startDate +$day days"));
            foreach (['Pagi' => 1, 'Siang' => 10, 'Malam' => 19] as $slot => $firstMenuId) {
                $scheduleRows[] = [$firstMenuId + $day, $date, $slot];
            }
        }
    }
    insertRows($pdo, 'daily_menus', ['menu_id', 'date', 'slot'], $scheduleRows);

    $addresses = array_column($customers, 4, 0);
    $packagesById = array_column($packages, null, 0);
    $orderRows = [];
    foreach ($orders as [$id, $userId, $packageId, $startDate, $slot, $notes, $status, $createdAt]) {
        [, , , $price, , $duration, $applicableDays] = $packagesById[$packageId];
        $endDate = calculateOrderEndDate($startDate, $duration, $applicableDays);
        $orderRows[] = [$id, $userId, $packageId, $startDate, $endDate, $applicableDays, $slot, $addresses[$userId], $notes, $price, $status, $createdAt];
    }
    insertRows($pdo, 'orders', ['order_id', 'user_id', 'package_id', 'start_date', 'end_date', 'applicable_days', 'slot', 'delivery_address', 'notes', 'total_price', 'status', 'created_at'], $orderRows);

    // Pesanan 1-12 valid, 13-16 menunggu, 17-18 ditolak, sisanya tanpa pembayaran.
    $rejectionReasons = [
        17 => 'Nominal transfer tidak sesuai dengan total tagihan pesanan.',
        18 => 'Foto bukti transfer buram dan nomor referensi terpotong. Mohon unggah ulang.',
    ];
    $paymentRows = [];
    for ($id = 1; $id <= 18; $id++) {
        $status = $id <= 12 ? 'Valid' : ($id <= 16 ? null : 'Tidak Valid');
        $paymentRows[] = [$id, $id, sprintf('pay_contoh_%02d.png', $id), $status, $rejectionReasons[$id] ?? null];
    }
    insertRows($pdo, 'payments', ['payment_id', 'order_id', 'payment_proof', 'status', 'rejection_reason'], $paymentRows);

    $reviewRows = [];
    foreach ($reviews as $index => $review) {
        $reviewRows[] = [$index + 1, ...$review];
    }
    insertRows($pdo, 'reviews', ['review_id', 'order_id', 'menu_id', 'rating', 'comment', 'created_at'], $reviewRows);

    insertRows($pdo, 'bank_accounts', ['bank_id', 'bank_name', 'account_number', 'account_holder', 'branch', 'is_active'], $bankAccounts);

    $pdo->commit();
    echo "Seed berhasil dijalankan.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Seed gagal: ' . $e->getMessage() . "\n");
    exit(1);
}