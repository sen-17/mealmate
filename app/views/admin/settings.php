<?php
$errs = $errors ?? [];
$totalBanks = count($banks);
$bankModalMode = $bankOld['modal_mode'] ?? 'create';
$bankModalOpen = ($activeTab === 'bank' && !empty($errs) && !empty($bankOld));

$settingTabs = [
    'profil' => ['label' => 'Profil Akun', 'icon' => 'bi-person'],
    'password' => ['label' => 'Ubah Password', 'icon' => 'bi-key'],
    'bank' => ['label' => 'Rekening Bank', 'icon' => 'bi-bank'],
    'kapasitas' => ['label' => 'Kapasitas Slot', 'icon' => 'bi-sliders'],
];

$bankLogoDir = __DIR__ . '/../../../public/assets/img/';
$resolveBankLogo = static function (string $bankName) use ($bankLogoDir): ?string {
    $slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $bankName));
    if ($slug === '') {
        return null;
    }
    $file = $slug . '.webp';
    return is_file($bankLogoDir . $file) ? $file : null;
};

$field = static function (array $f) use ($errs): void {
    $id = $f['id'];
    $name = $f['name'];
    $type = $f['type'] ?? 'text';
    $isPwd = ($type === 'password');
    $hasErr = !empty($errs[$name]);
    ?>
    <label for="<?= $id ?>" class="profile-label"><?= escape($f['label']) ?><?php if (!empty($f['required'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
    <div class="settings-input-wrap">
        <i class="bi <?= escape($f['icon']) ?> settings-input-icon"></i>
        <input type="<?= $type ?>" name="<?= $name ?>" id="<?= $id ?>"
               <?= isset($f['maxlength']) ? 'maxlength="' . (int) $f['maxlength'] . '"' : '' ?>
               <?= isset($f['autocomplete']) ? 'autocomplete="' . escape($f['autocomplete']) . '"' : '' ?>
               <?= array_key_exists('value', $f) ? 'value="' . escape($f['value']) . '"' : '' ?>
               <?= array_key_exists('initial', $f) ? 'data-initial="' . escape($f['initial']) . '"' : '' ?>
               <?= !empty($f['required']) ? 'required' : '' ?>
               class="form-control settings-input <?= $isPwd ? 'has-toggle' : '' ?> <?= $hasErr ? 'is-invalid' : '' ?>">
        <?php if ($isPwd): ?>
            <button type="button" class="settings-toggle" onclick="togglePasswordVisibility('<?= $id ?>', this)" aria-label="Tampilkan password">
                <i class="bi bi-eye-slash"></i>
            </button>
        <?php endif; ?>
    </div>
    <?php if ($hasErr): ?>
        <div class="invalid-feedback d-block"><?= escape($errs[$name]) ?></div>
    <?php endif; ?>
    <?php
};
$pageHeaderMap = [
    'profil' => [
        'title' => 'Profil Akun',
        'subtitle' => 'Kelola informasi pribadi dan akses akun Administrator MealMate',
    ],
    'password' => [
        'title' => 'Ubah Password',
        'subtitle' => 'Perbarui kata sandi secara berkala untuk menjaga keamanan panel Admin',
    ],
    'bank' => [
        'title' => 'Rekening Bank',
        'subtitle' => 'Kelola rekening tujuan transfer yang tampil pada halaman pembayaran pelanggan',
    ],
    'kapasitas' => [
        'title' => 'Kapasitas Slot',
        'subtitle' => 'Atur batas maksimum porsi harian dapur untuk setiap sesi pengantaran',
    ],
];
$activeHeader = $pageHeaderMap[$activeTab] ?? $pageHeaderMap['profil'];
?>

<div class="settings-page-shell">
<div class="mb-4">
    <h1 class="admin-page-title mb-1"><?= escape($activeHeader['title']) ?></h1>
    <p class="admin-page-subtitle mb-0"><?= escape($activeHeader['subtitle']) ?></p>
</div>

<div class="tab-content settings-tab-content">
    <div class="tab-pane fade <?= $activeTab === 'profil' ? 'show active' : '' ?>" id="tab-profil" role="tabpanel" tabindex="0">
        <div class="admin-card settings-card p-3 p-md-4 p-lg-5">
            <div class="row g-4 g-lg-0 align-items-stretch">
                <section class="col-lg-4 pe-lg-4">
                    <div class="profile-summary settings-summary p-4 h-100">
                        <div class="profile-avatar"><?= escape(getInitials($profile['name'])) ?></div>

                        <div class="settings-name-row">
                            <h2 class="profile-name"><?= escape($profile['name']) ?></h2>
                            <span class="settings-role-badge">Admin</span>
                        </div>
                        <hr class="profile-divider">

                        <ul class="profile-info list-unstyled">
                            <li class="d-flex gap-3">
                                <i class="bi bi-person"></i>
                                <div>
                                    <span class="profile-info-label">Nama Lengkap</span>
                                    <span class="profile-info-value"><?= escape($profile['name']) ?></span>
                                </div>
                            </li>
                            <li class="d-flex gap-3">
                                <i class="bi bi-envelope"></i>
                                <div>
                                    <span class="profile-info-label">Email</span>
                                    <span class="profile-info-value"><?= escape($profile['email']) ?></span>
                                </div>
                            </li>
                            <li class="d-flex gap-3">
                                <i class="bi bi-telephone"></i>
                                <div>
                                    <span class="profile-info-label">No Telepon / WhatsApp</span>
                                    <span class="profile-info-value"><?= escape($profile['phone_number']) ?></span>
                                </div>
                            </li>
                        </ul>
                    </div>
                </section>

                <section class="col-lg-8 ps-lg-5 profile-form-col">
                    <div class="profile-head">
                        <h2 class="profile-section-title mb-1">Edit Data Diri</h2>
                        <p class="profile-subtitle mb-0">Perbarui informasi akun Admin Anda.</p>
                    </div>

                    <form id="settings-profile-form" action="index.php?page=admin-settings&tab=profil" method="POST" novalidate>
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="update_profile">

                        <div class="profile-field">
                            <?php $field([
                                'id' => 'settings_name', 'name' => 'name', 'label' => 'Nama Lengkap', 'icon' => 'bi-person',
                                'maxlength' => 100, 'value' => $form['name'], 'initial' => $profile['name'], 'required' => true,
                            ]); ?>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <?php $field([
                                    'id' => 'settings_email', 'name' => 'email', 'type' => 'email', 'label' => 'Email', 'icon' => 'bi-envelope',
                                    'maxlength' => 100, 'value' => $form['email'], 'initial' => $profile['email'], 'required' => true,
                                ]); ?>
                            </div>
                            <div class="col-md-6">
                                <?php $field([
                                    'id' => 'settings_phone', 'name' => 'phone_number', 'type' => 'tel', 'label' => 'No Telepon / WhatsApp', 'icon' => 'bi-telephone',
                                    'maxlength' => 15, 'value' => $form['phone_number'], 'initial' => $profile['phone_number'], 'required' => true,
                                ]); ?>
                            </div>
                        </div>

                        <div class="settings-form-footer">
                            <span class="settings-form-hint">
                                <i class="bi bi-shield-check me-1 text-success"></i>Mengubah email memerlukan verifikasi password saat ini.
                            </span>
                            <button type="submit" id="settings-profile-submit" class="btn profile-submit-btn settings-submit-btn fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
                                <i class="bi bi-floppy"></i>
                                <span>Simpan Perubahan</span>
                            </button>
                        </div>

                        <div class="modal fade profile-modal" id="settings-email-modal" tabindex="-1" aria-labelledby="settings-email-title" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header border-0 pb-0">
                                        <h2 class="modal-title" id="settings-email-title">Konfirmasi Perubahan Email</h2>
                                        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="profile-modal-text mb-3">Masukkan password Anda untuk melanjutkan. Setelah email diubah, Anda akan keluar dan perlu login ulang.</p>
                                        <?php $field([
                                            'id' => 'settings_current_password', 'name' => 'current_password', 'type' => 'password',
                                            'label' => 'Password Saat Ini', 'icon' => 'bi-lock', 'autocomplete' => 'current-password',
                                        ]); ?>
                                    </div>
                                    <div class="modal-footer border-0 pt-0">
                                        <button type="button" class="btn btn-light profile-cancel-btn" data-bs-dismiss="modal">Batal</button>
                                        <button type="submit" class="btn profile-submit-btn px-4">Konfirmasi</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        </form>
                </section>
            </div>
        </div>

        <div class="admin-card settings-card p-3 p-md-4 mt-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
                <div class="d-flex align-items-start gap-3">
                    <div class="settings-callout-icon mt-1"><i class="bi bi-shield-check"></i></div>
                    <div>
                        <h3 class="settings-subcard-title mb-1">Keamanan &amp; Pintasan Pengaturan</h3>
                        <p class="text-muted small mb-0">Akun Admin memiliki akses penuh ke data pesanan, pelanggan, dan laporan. Sesi otomatis berakhir setelah 30 menit tidak aktif.</p>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                    <a href="index.php?page=admin-settings&tab=password" class="btn settings-shortcut-btn">
                        <i class="bi bi-key me-1"></i>Ubah Password
                    </a>
                    <a href="index.php?page=admin-settings&tab=bank" class="btn settings-shortcut-btn">
                        <i class="bi bi-bank me-1"></i>Rekening Bank
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade <?= $activeTab === 'password' ? 'show active' : '' ?>" id="tab-password" role="tabpanel" tabindex="0">
        <div class="admin-card settings-card p-3 p-md-4 p-lg-5">
            <div class="row g-4 g-lg-0 align-items-stretch">
                <section class="col-lg-4 pe-lg-4">
                    <div class="profile-summary settings-summary p-4 h-100">
                        <div class="settings-guide-icon"><i class="bi bi-shield-lock"></i></div>
                        <h2 class="settings-guide-title">Panduan Keamanan Kata Sandi</h2>
                        <p class="settings-guide-sub">Akun Admin mengelola data pelanggan dan pembayaran, jadi jaga kata sandinya tetap kuat.</p>
                        <hr class="profile-divider">

                        <ul class="settings-guide-list list-unstyled mb-0">
                            <li><i class="bi bi-check-circle-fill"></i><span>Minimal <strong>8 karakter</strong> (maksimal 72 karakter).</span></li>
                            <li><i class="bi bi-check-circle-fill"></i><span><strong>Berbeda</strong> dari kata sandi Anda saat ini.</span></li>
                            <li><i class="bi bi-check-circle-fill"></i><span>Gunakan kombinasi <strong>huruf, angka, dan simbol</strong>.</span></li>
                            <li><i class="bi bi-check-circle-fill"></i><span><strong>Jangan bagikan</strong> kredensial Admin kepada siapa pun.</span></li>
                        </ul>
                    </div>
                </section>

                <section class="col-lg-8 ps-lg-5 profile-form-col">
                    <div class="profile-head">
                        <h2 class="profile-section-title mb-1">Ubah Password</h2>
                        <p class="profile-subtitle mb-0">Masukkan password lama, lalu tentukan password baru Anda.</p>
                    </div>

                    <form id="settings-password-form" action="index.php?page=admin-settings&tab=password" method="POST" novalidate>
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="change_password">

                        <div class="profile-field">
                            <?php $field([
                                'id' => 'settings_old_password', 'name' => 'old_password', 'type' => 'password', 'label' => 'Password Lama',
                                'icon' => 'bi-lock', 'maxlength' => 72, 'autocomplete' => 'current-password', 'required' => true,
                            ]); ?>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <?php $field([
                                    'id' => 'settings_new_password', 'name' => 'new_password', 'type' => 'password', 'label' => 'Password Baru',
                                    'icon' => 'bi-lock', 'maxlength' => 72, 'autocomplete' => 'new-password', 'required' => true,
                                ]); ?>
                            </div>
                            <div class="col-md-6">
                                <?php $field([
                                    'id' => 'settings_confirm_password', 'name' => 'confirm_password', 'type' => 'password', 'label' => 'Konfirmasi Password Baru',
                                    'icon' => 'bi-shield-check', 'maxlength' => 72, 'autocomplete' => 'new-password', 'required' => true,
                                ]); ?>
                            </div>
                        </div>

                        <div class="settings-form-footer">
                            <span class="settings-form-hint">
                                <i class="bi bi-info-circle me-1 text-success"></i>Minimal 8 karakter dan berbeda dari password lama.
                            </span>
                            <button type="submit" class="btn profile-submit-btn settings-submit-btn fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
                                <i class="bi bi-shield-lock"></i>
                                <span>Perbarui Password</span>
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        <div class="admin-card settings-card p-3 p-md-4 mt-4">
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <div class="settings-info-tile h-100">
                        <div class="settings-callout-icon mb-2"><i class="bi bi-lock"></i></div>
                        <div class="settings-subcard-title mb-1">Enkripsi Bcrypt</div>
                        <p class="text-muted small mb-0">Kata sandi disimpan dalam bentuk hash satu arah sehingga tidak dapat dibaca secara langsung.</p>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="settings-info-tile h-100">
                        <div class="settings-callout-icon mb-2"><i class="bi bi-clock-history"></i></div>
                        <div class="settings-subcard-title mb-1">Auto-Logout 30 Menit</div>
                        <p class="text-muted small mb-0">Sesi login otomatis diakhiri jika tidak ada aktivitas selama 30 menit untuk melindungi data.</p>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="settings-info-tile h-100">
                        <div class="settings-callout-icon mb-2"><i class="bi bi-envelope-check"></i></div>
                        <div class="settings-subcard-title mb-1">Pemulihan via Email</div>
                        <p class="text-muted small mb-0">Jika lupa kata sandi, tautan reset token sekali pakai (berlaku 15 menit) akan dikirim ke email akun.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade <?= $activeTab === 'bank' ? 'show active' : '' ?>" id="tab-bank" role="tabpanel" tabindex="0">
        <div class="admin-card settings-card p-3 p-md-4 p-lg-5">
            <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-between gap-3 mb-4">
                <div>
                    <h2 class="profile-section-title mb-1">Rekening Bank</h2>
                    <p class="profile-subtitle mb-0">Hanya satu rekening utama yang ditampilkan pada halaman pembayaran pelanggan.</p>
                </div>
                <button type="button" class="btn btn-mealmate-orange d-inline-flex align-items-center justify-content-center gap-2 flex-shrink-0" onclick="openBankModal('create')">
                    <i class="bi bi-plus-lg"></i>
                    <span>Tambah Bank</span>
                </button>
            </div>

            <?php if ($totalBanks === 0): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-bank fs-1 d-block mb-2"></i>
                    <p class="mb-0 fw-medium">Belum ada rekening bank.</p>
                    <p class="small mb-0">Pelanggan belum dapat mengunggah bukti pembayaran sampai ada rekening aktif.</p>
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($banks as $bank):
                        $isActive = ((int) $bank['is_active'] === 1);
                        $logoFile = $resolveBankLogo((string) $bank['bank_name']);
                        $deleteBlocked = ($isActive && $totalBanks > 1);
                        $switchId = 'bank-switch-' . (int) $bank['bank_id'];
                    ?>
                        <div class="settings-bank-card <?= $isActive ? 'is-active' : '' ?>">
                            <div class="settings-bank-logo <?= $logoFile === null ? 'is-fallback' : '' ?>">
                                <?php if ($logoFile !== null): ?>
                                    <img src="./assets/img/<?= escape($logoFile) ?>" alt="<?= escape($bank['bank_name']) ?>" loading="lazy">
                                <?php else: ?>
                                    <i class="bi bi-bank"></i>
                                <?php endif; ?>
                            </div>

                            <div class="settings-bank-main">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="settings-bank-name"><?= escape($bank['bank_name']) ?></span>
                                    <?php if ($isActive): ?>
                                        <span class="admin-status-pill admin-status-active"><span class="status-dot"></span>Rekening Utama</span>
                                    <?php endif; ?>
                                </div>
                                <div class="settings-bank-number"><?= escape(formatBankAccountNumber((string) $bank['account_number'])) ?></div>
                                <div class="settings-bank-meta">
                                    a.n. <?= escape($bank['account_holder']) ?> &middot; Cabang <?= escape($bank['branch']) ?>
                                </div>
                            </div>

                            <div class="settings-bank-controls">
                                <form action="index.php?page=admin-settings&tab=bank" method="POST" class="m-0">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="bank_set_active">
                                    <input type="hidden" name="bank_id" value="<?= (int) $bank['bank_id'] ?>">
                                    <div class="form-switch settings-switch-wrap">
                                        <input class="form-check-input settings-switch" type="checkbox" role="switch"
                                               id="<?= $switchId ?>"
                                               <?= $isActive ? 'checked disabled' : 'onchange="this.form.submit()"' ?>>
                                        <label class="settings-bank-label order-md-first <?= $isActive ? 'is-on' : '' ?>" for="<?= $switchId ?>">
                                            <?= $isActive ? 'Utama' : 'Jadikan utama' ?>
                                        </label>
                                    </div>
                                </form>

                                <div class="settings-bank-actions">
                                    <button type="button" class="btn btn-sm admin-action-btn"
                                            title="Ubah Rekening" aria-label="Ubah Rekening"
                                            data-id="<?= (int) $bank['bank_id'] ?>"
                                            data-name="<?= escape($bank['bank_name']) ?>"
                                            data-number="<?= escape($bank['account_number']) ?>"
                                            data-holder="<?= escape($bank['account_holder']) ?>"
                                            data-branch="<?= escape($bank['branch']) ?>"
                                            onclick="openBankModalFromBtn(this)">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm admin-action-btn"
                                            title="<?= $deleteBlocked ? 'Aktifkan rekening lain terlebih dahulu' : 'Hapus Rekening' ?>"
                                            aria-label="Hapus Rekening"
                                            data-id="<?= (int) $bank['bank_id'] ?>"
                                            data-name="<?= escape($bank['bank_name']) ?>"
                                            data-last="<?= $totalBanks === 1 ? '1' : '0' ?>"
                                            <?= $deleteBlocked ? 'disabled' : '' ?>
                                            onclick="openDeleteBankModal(this)">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="admin-card settings-card p-3 p-md-4 mt-4">
            <div class="settings-callout m-0">
                <div class="settings-callout-icon"><i class="bi bi-info-circle-fill"></i></div>
                <div class="min-w-0">
                    <div class="settings-callout-title">Bagaimana rekening ini dipakai pelanggan?</div>
                    <ul class="settings-callout-list">
                        <li>Hanya rekening berstatus <strong>Utama</strong> yang ditampilkan pada halaman pembayaran pelanggan.</li>
                        <li>Mengganti rekening Utama <strong>tidak memengaruhi</strong> pembayaran yang sudah diverifikasi maupun riwayat pesanan.</li>
                        <li>Pesanan yang belum dibayar atau perlu unggah ulang bukti akan menampilkan rekening Utama <strong>terbaru</strong>, jadi pastikan data rekening benar sebelum diaktifkan.</li>
                        <li>Tanpa rekening Utama, pelanggan tidak dapat mengunggah bukti pembayaran.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade <?= $activeTab === 'kapasitas' ? 'show active' : '' ?>" id="tab-kapasitas" role="tabpanel" tabindex="0">
        <?php
        $slotFormItems = [
            'Pagi' => ['field' => 'max_pagi', 'time' => '06.00 - 09.00 WIB', 'icon' => 'bi-sunrise', 'badge' => 'admin-slot-pagi'],
            'Siang' => ['field' => 'max_siang', 'time' => '11.00 - 13.00 WIB', 'icon' => 'bi-sun', 'badge' => 'admin-slot-siang'],
            'Malam' => ['field' => 'max_malam', 'time' => '17.00 - 20.00 WIB', 'icon' => 'bi-moon-stars', 'badge' => 'admin-slot-malam'],
        ];
        ?>
        <div class="admin-card settings-card p-3 p-md-4 p-lg-5">
            <div class="profile-head mb-4">
                <h2 class="profile-section-title mb-1">Batas Maksimum Porsi Harian</h2>
                <p class="profile-subtitle mb-0">Tentukan kapasitas produksi dapur per slot pengantaran. Sistem otomatis memvalidasi ketersediaan kuota di seluruh rentang tanggal saat pelanggan melakukan checkout.</p>
            </div>

            <?php if (($overCapacityTotal ?? 0) > 0): ?>
                <div class="alert alert-warning rounded-3 py-3 px-3 small mb-4" role="alert">
                    <div class="d-flex align-items-start gap-2">
                        <i class="bi bi-exclamation-triangle-fill mt-1 flex-shrink-0"></i>
                        <div class="min-w-0">
                            <div class="fw-semibold"><?= (int) $overCapacityTotal ?> jadwal melebihi batas kuota baru</div>
                            <div>Pesanan lama tetap diproses normal, dan pemesanan baru pada jadwal tersebut otomatis ditutup.</div>

                            <?php $ocIdx = 0; foreach ($overCapacityBySlot as $ocSlot => $ocGroups):
                                if (empty($ocGroups)) { continue; }
                                $ocIdx++;
                                $ocId = 'ocSlot' . $ocIdx;
                            ?>
                                <div class="mt-2">
                                        <a class="oc-toggle fw-semibold text-reset text-decoration-none" data-bs-toggle="collapse"
                                        href="#<?= $ocId ?>" role="button" aria-expanded="false" aria-controls="<?= $ocId ?>">
                                            Slot <?= escape($ocSlot) ?> (maks <?= (int) $ocGroups[0]['max'] ?> porsi)
                                            <i class="bi bi-chevron-down oc-chevron"></i>
                                        </a>
                                        <ul class="collapse mb-0 mt-1 ps-4" id="<?= $ocId ?>">
                                        <?php foreach ($ocGroups as $g): ?>
                                            <li>
                                                <?= $g['start'] === $g['end']
                                                    ? escape(formatDateIndo($g['start'], true))
                                                    : escape(formatDateIndo($g['start'], true) . ' - ' . formatDateIndo($g['end'], true)) ?>
                                                (+<?= (int) $g['extra'] ?> ekstra)
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <style>
                    .oc-chevron { display: inline-block; transition: transform .2s; font-size: .8em; }
                    .oc-toggle[aria-expanded="true"] .oc-chevron { transform: rotate(180deg); }
                </style>
            <?php endif; ?>

            <form action="index.php?page=admin-settings&tab=kapasitas" method="POST" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_slot_capacities">

                <div class="row g-3 mb-4">
                    <?php foreach ($slotFormItems as $slotName => $meta): ?>
                        <?php
                        $fieldName = $meta['field'];
                        $currentLimit = (int) ($slotCapacities[$slotName] ?? DEFAULT_SLOT_CAPACITY);
                        $inputVal = $capacityOld[$fieldName] ?? (string) $currentLimit;
                        $usage = $slotPeakSummary[$slotName] ?? ['today_used' => 0, 'peak_used' => 0, 'peak_date' => date('Y-m-d'), 'exceeds_limit' => false];
                        $todayPct = $currentLimit > 0 ? min(100, (int) round(($usage['today_used'] / $currentLimit) * 100)) : 0;
                        $barClass = !empty($usage['exceeds_limit']) || $usage['today_used'] >= $currentLimit
                            ? 'is-full'
                            : ($todayPct >= 80 ? 'is-low' : 'is-ok');
                        $hasErr = !empty($errs[$fieldName]);
                        ?>
                        <div class="col-12 col-lg-4">
                            <div class="settings-capacity-card h-100 <?= !empty($overCapacityBySlot[$slotName]) ? 'is-warning' : ''  ?>">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                    <span class="admin-slot-badge <?= escape($meta['badge']) ?>">
                                        <i class="bi <?= escape($meta['icon']) ?> me-1"></i>Slot <?= escape($slotName) ?>
                                    </span>
                                    <span class="text-muted" style="font-size: 11.5px;"><?= escape($meta['time']) ?></span>
                                </div>

                                <label for="<?= $fieldName ?>" class="profile-label">Maksimum Porsi / Hari <span class="text-danger">*</span></label>
                                <div class="input-group mb-2">
                                    <input type="number"
                                           name="<?= $fieldName ?>"
                                           id="<?= $fieldName ?>"
                                           min="1"
                                           max="10000"
                                           value="<?= escape($inputVal) ?>"
                                           class="form-control settings-capacity-input <?= $hasErr ? 'is-invalid' : '' ?>"
                                           required>
                                    <span class="input-group-text settings-capacity-suffix">porsi</span>
                                </div>
                                <?php if ($hasErr): ?>
                                    <div class="invalid-feedback d-block mb-2"><?= escape($errs[$fieldName]) ?></div>
                                <?php endif; ?>

                                <div class="settings-capacity-meter mt-3">
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span class="text-muted">Terjual hari ini</span>
                                        <strong class="text-dark"><?= (int) $usage['today_used'] ?> / <?= $currentLimit ?></strong>
                                    </div>
                                    <div class="settings-capacity-bar">
                                        <div class="settings-capacity-fill <?= $barClass ?>" style="width: <?= $todayPct ?>%;"></div>
                                    </div>
                                    <div class="text-muted mt-2" style="font-size: 11.5px;">
                                        Puncak 30 hari: <strong class="<?= !empty($usage['exceeds_limit']) ? 'text-danger' : 'text-dark' ?>"><?= (int) $usage['peak_used'] ?> porsi</strong>
                                        <?php if ((int) $usage['peak_used'] > 0): ?>
                                            (<?= escape(formatDateIndo($usage['peak_date'], true)) ?>)
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="settings-form-footer">
                    <span class="settings-form-hint">
                        <i class="bi bi-info-circle me-1 text-success"></i>Perubahan kapasitas langsung berlaku untuk pemesanan baru tanpa mengganggu pesanan yang sudah berjalan.
                    </span>
                    <button type="submit" class="btn profile-submit-btn settings-submit-btn fw-semibold d-inline-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-floppy"></i>
                        <span>Simpan Kapasitas</span>
                    </button>
                </div>
            </form>
        </div>
</div>
</div>

<!-- modal tambah / ubah bank -->
<div class="modal fade" id="bankFormModal" tabindex="-1" aria-hidden="true" <?= $bankModalOpen ? 'data-auto-open="true"' : '' ?>>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <form action="index.php?page=admin-settings&tab=bank" method="POST" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="action" id="bankFormAction" value="<?= $bankModalMode === 'update' ? 'bank_update' : 'bank_create' ?>">
                <input type="hidden" name="bank_id" id="bankFormId" value="<?= (int) ($bankOld['bank_id'] ?? 0) ?>">

                <div class="modal-header border-bottom-0 pb-0 px-4 pt-4">
                    <h5 class="modal-title fw-bold" id="bankFormTitle"><?= $bankModalMode === 'update' ? 'Ubah Rekening Bank' : 'Tambah Rekening Bank' ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body px-4 py-3">
                    <div class="mb-3">
                        <label for="bank_name" class="form-label fw-medium small">Nama Bank <span class="text-danger">*</span></label>
                        <input type="text" name="bank_name" id="bank_name" maxlength="50"
                               class="form-control <?= !empty($errs['bank_name']) ? 'is-invalid' : '' ?>"
                               value="<?= escape($bankOld['bank_name'] ?? '') ?>" placeholder="Contoh: BCA" required>
                        <?php if (!empty($errs['bank_name'])): ?>
                            <div class="invalid-feedback"><?= escape($errs['bank_name']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label for="account_number" class="form-label fw-medium small">Nomor Rekening <span class="text-danger">*</span></label>
                        <input type="text" name="account_number" id="account_number" maxlength="40" inputmode="numeric"
                               class="form-control <?= !empty($errs['account_number']) ? 'is-invalid' : '' ?>"
                               value="<?= escape($bankOld['account_number'] ?? '') ?>" placeholder="1234567890" required>
                        <?php if (!empty($errs['account_number'])): ?>
                            <div class="invalid-feedback"><?= escape($errs['account_number']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label for="account_holder" class="form-label fw-medium small">Atas Nama <span class="text-danger">*</span></label>
                        <input type="text" name="account_holder" id="account_holder" maxlength="100"
                               class="form-control <?= !empty($errs['account_holder']) ? 'is-invalid' : '' ?>"
                               value="<?= escape($bankOld['account_holder'] ?? '') ?>" placeholder="Contoh: Meal Mate" required>
                        <?php if (!empty($errs['account_holder'])): ?>
                            <div class="invalid-feedback"><?= escape($errs['account_holder']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-2">
                        <label for="branch" class="form-label fw-medium small">Cabang <span class="text-danger">*</span></label>
                        <input type="text" name="branch" id="branch" maxlength="50"
                               class="form-control <?= !empty($errs['branch']) ? 'is-invalid' : '' ?>"
                               value="<?= escape($bankOld['branch'] ?? '') ?>" placeholder="Contoh: Batam" required>
                        <?php if (!empty($errs['branch'])): ?>
                            <div class="invalid-feedback"><?= escape($errs['branch']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="form-text" id="bankFirstHint" <?= $totalBanks === 0 ? '' : 'style="display:none"' ?>>Rekening pertama otomatis menjadi rekening utama.</div>
                </div>

                <div class="modal-footer border-top-0 px-4 pb-4">
                    <button type="button" class="btn btn-light rounded-3 px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-mealmate-green px-4">Simpan Rekening</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- modal hapus bank -->
<div class="modal fade" id="deleteBankModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4">
            <form action="index.php?page=admin-settings&tab=bank" method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="bank_delete">
                <input type="hidden" name="bank_id" id="deleteBankId" value="0">

                <div class="modal-body text-center p-4">
                    <div class="text-danger mb-2"><i class="bi bi-exclamation-triangle-fill fs-1"></i></div>
                    <h6 class="fw-bold mb-2">Hapus Rekening?</h6>
                    <p class="text-muted small mb-2">Apakah Anda yakin ingin menghapus rekening <strong id="deleteBankName"></strong>?</p>
                    <p class="text-danger mb-4 d-none" id="deleteBankLastWarning" style="font-size: 11.5px;">
                        Ini rekening terakhir. Setelah dihapus, pelanggan tidak dapat mengunggah bukti pembayaran sampai ada rekening aktif.
                    </p>
                    <div class="d-flex justify-content-center gap-2" id="deleteBankActions">
                        <button type="button" class="btn btn-light rounded-3 px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger rounded-3 px-3">Ya, Hapus</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>