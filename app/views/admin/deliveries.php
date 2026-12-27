<?php
$slotMeta = [
    'Pagi' => [
        'time' => '06.00 - 09.00 WIB',
        'icon' => 'bi-sunrise',
        'pill' => 'admin-slot-pagi',
    ],
    'Siang' => [
        'time' => '11.00 - 13.00 WIB',
        'icon' => 'bi-sun',
        'pill' => 'admin-slot-siang',
    ],
    'Malam' => [
        'time' => '17.00 - 20.00 WIB',
        'icon' => 'bi-moon-stars',
        'pill' => 'admin-slot-malam',
    ],
];

$visibleSlots = ($slotFilter === 'Semua') ? ['Pagi', 'Siang', 'Malam'] : [$slotFilter];

$buildDeliveryUrl = static function (array $override = []) use ($selectedDate, $slotFilter, $search): string {
    $params = array_merge([
        'page' => 'admin-deliveries',
        'date' => $selectedDate,
        'slot' => $slotFilter,
        'q' => $search,
    ], $override);
    if (($params['slot'] ?? '') === 'Semua') {
        unset($params['slot']);
    }
    if (($params['q'] ?? '') === '') {
        unset($params['q']);
    }
    return 'index.php?' . http_build_query($params);
};
?>

<div class="d-flex flex-column flex-md-row align-items-md-end justify-content-between gap-2 mb-4">
    <div>
        <h1 class="admin-page-title mb-1">Pengantaran Harian</h1>
        <p class="admin-page-subtitle mb-0">Daftar pengantaran makanan berdasarkan tanggal dan slot waktu dari pesanan Aktif</p>
    </div>
    <span class="admin-delivery-date-chip align-self-start align-self-md-auto">
        <i class="bi bi-calendar3"></i>
        <span><?= htmlspecialchars($selectedDateLabel) ?></span>
    </span>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="admin-card p-3 p-md-4 h-100 d-flex align-items-start justify-content-between gap-3">
            <div class="min-w-0">
                <div class="admin-kpi-label mb-1">Total Pengantaran</div>
                <div class="admin-kpi-value"><?= (int) $slotCounts['Semua'] ?> <span class="fs-6 fw-semibold text-muted">porsi</span></div>
                <div class="admin-kpi-sub text-muted"><?= htmlspecialchars($selectedDateLabel) ?></div>
            </div>
            <div class="admin-kpi-icon">
                <i class="bi bi-truck"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="admin-card p-3 p-md-4 h-100 d-flex align-items-start justify-content-between gap-3">
            <div class="min-w-0 flex-grow-1">
                <div class="admin-kpi-label mb-2">Total Porsi per Sesi (Dipesan / Kuota)    </div>
                <div class="d-flex align-items-center gap-4">
                    <?php foreach (['Pagi', 'Siang', 'Malam'] as $idx => $sKey): ?>
                        <?php
                        $usedCnt = (int) ($slotLocked[$sKey] ?? 0);
                        $capLim = (int) ($slotCapacities[$sKey] ?? DEFAULT_SLOT_CAPACITY);
                        $isOver = ($usedCnt > $capLim);
                        $activeCnt = (int) ($slotCounts[$sKey] ?? 0);
                        $waitingCnt = max(0, $usedCnt - $activeCnt);
                        ?>
                        <?php if ($idx > 0): ?><div class="vr opacity-25"></div><?php endif; ?>
                        <div>
                            <div class="fw-bold fs-5 lh-1 <?= $isOver ? 'text-danger' : 'text-dark' ?>">
                                <?= $usedCnt ?><span class="text-muted fw-normal" style="font-size: 0.78rem;">/<?= $capLim ?></span>
                            </div>
                            <div class="admin-kpi-sub text-muted"><?= htmlspecialchars($sKey) ?></div>
                            <div class="text-muted lh-sm mt-1" style="font-size: 0.68rem;">
                            <div><?= $activeCnt ?> aktif</div>
                            <?php if ($waitingCnt > 0): ?>
                                <div><?= $waitingCnt ?> menunggu</div>
                            <?php endif; ?>
                        </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="admin-kpi-icon admin-kpi-icon-warm">
                <i class="bi bi-clock"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="admin-card p-3 p-md-4 h-100 d-flex align-items-start justify-content-between gap-3">
            <div class="min-w-0">
                <div class="admin-kpi-label mb-1">Jadwal Menu Dapur</div>
                <div class="admin-kpi-value"><?= (int) $scheduledMenuCount ?> / 3 <span class="fs-6 fw-semibold text-muted">slot</span></div>
                <div class="admin-kpi-sub">
                    <a href="index.php?page=admin-schedules" class="admin-link-sm text-decoration-none">
                        Kelola Jadwal Menu <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
            <div class="admin-kpi-icon">
                <i class="bi bi-fork-knife"></i>
            </div>
        </div>
    </div>
</div>

<div class="admin-card p-3 p-md-4">
    <div class="admin-delivery-toolbar d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3 pb-3 mb-4 border-bottom">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="<?= htmlspecialchars($buildDeliveryUrl(['date' => $prevDate])) ?>"
               class="btn admin-date-nav-btn"
               title="Hari Sebelumnya"
               aria-label="Hari Sebelumnya">
                <i class="bi bi-chevron-left"></i>
            </a>

            <form action="index.php" method="GET" class="admin-delivery-date-form m-0">
                <input type="hidden" name="page" value="admin-deliveries">
                <?php if ($slotFilter !== 'Semua'): ?>
                    <input type="hidden" name="slot" value="<?= htmlspecialchars($slotFilter) ?>">
                <?php endif; ?>
                <?php if ($search !== ''): ?>
                    <input type="hidden" name="q" value="<?= htmlspecialchars($search) ?>">
                <?php endif; ?>
                <input type="date"
                       name="date"
                       value="<?= htmlspecialchars($selectedDate) ?>"
                       class="form-control admin-delivery-date-input"
                       onchange="this.form.submit()"
                       aria-label="Pilih Tanggal Pengantaran">
            </form>

            <a href="<?= htmlspecialchars($buildDeliveryUrl(['date' => $nextDate])) ?>"
               class="btn admin-date-nav-btn"
               title="Hari Berikutnya"
               aria-label="Hari Berikutnya">
                <i class="bi bi-chevron-right"></i>
            </a>

            <?php if ($selectedDate !== $today): ?>
                <a href="<?= htmlspecialchars($buildDeliveryUrl(['date' => $today])) ?>" class="btn admin-view-pill px-3">
                    Hari Ini
                </a>
            <?php endif; ?>
        </div>

        <form action="index.php" method="GET" class="admin-delivery-search position-relative m-0">
            <input type="hidden" name="page" value="admin-deliveries">
            <input type="hidden" name="date" value="<?= htmlspecialchars($selectedDate) ?>">
            <?php if ($slotFilter !== 'Semua'): ?>
                <input type="hidden" name="slot" value="<?= htmlspecialchars($slotFilter) ?>">
            <?php endif; ?>
            <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left: 14px;"></i>
            <input type="search"
                   name="q"
                   value="<?= htmlspecialchars($search) ?>"
                   class="form-control ps-5 rounded-3 admin-search-input"
                   placeholder="Cari pelanggan, Order ID, alamat, atau menu...">
        </form>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php foreach (['Semua', 'Pagi', 'Siang', 'Malam'] as $sTab): ?>
                <?php $isActiveTab = ($slotFilter === $sTab); ?>
                <a href="<?= htmlspecialchars($buildDeliveryUrl(['slot' => $sTab])) ?>"
                   class="btn admin-view-pill d-inline-flex align-items-center gap-2 <?= $isActiveTab ? 'active' : '' ?>">
                    <span><?= htmlspecialchars($sTab) ?></span>
                    <span class="admin-pill-count <?= $isActiveTab ? 'active' : '' ?>">
                        <?= (int) $slotCounts[$sTab] ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($search !== '' || $slotFilter !== 'Semua'): ?>
            <a href="<?= htmlspecialchars($buildDeliveryUrl(['slot' => 'Semua', 'q' => ''])) ?>" class="admin-link-sm text-decoration-none">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Filter
            </a>
        <?php endif; ?>
    </div>

    <?php if ($totalFiltered === 0): ?>
        <div class="text-center py-5">
            <div class="admin-empty-icon mx-auto mb-3">
                <i class="bi bi-truck"></i>
            </div>
            <h6 class="fw-bold text-dark mb-1">Tidak ada Jadwal Pengantaran Pada Sesi Ini</h6>
            <p class="text-muted small mb-0">
                <?php if ($search !== ''): ?>
                    Tidak ditemukan pengantaran yang cocok dengan pencarian "<?= htmlspecialchars($search) ?>".
                <?php else: ?>
                    Belum ada pesanan berstatus Aktif yang dijadwalkan untuk diantar pada tanggal dan sesi terpilih.
                <?php endif; ?>
            </p>
            <?php if ($search !== '' || $slotFilter !== 'Semua'): ?>
                <a href="<?= htmlspecialchars($buildDeliveryUrl(['slot' => 'Semua', 'q' => ''])) ?>" class="btn btn-sm admin-btn-primary rounded-3 mt-3 px-3">
                    Tampilkan Semua Sesi
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="d-flex flex-column gap-4">
            <?php foreach ($visibleSlots as $slotName): ?>
                <?php
                $items = $groupedDeliveries[$slotName] ?? [];
                if ($slotFilter === 'Semua' && empty($items)) {
                    continue;
                }
                $meta = $slotMeta[$slotName];
                $scheduledMenu = $slotMenus[$slotName] ?? null;
                ?>
                <section class="admin-delivery-group">
                    <div class="admin-delivery-slot-header d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 px-3 py-2 rounded-3 mb-3">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="admin-slot-badge <?= htmlspecialchars($meta['pill']) ?>">
                                <i class="bi <?= htmlspecialchars($meta['icon']) ?> me-1"></i><?= htmlspecialchars($slotName) ?>
                            </span>
                            <span class="text-muted small fw-medium"><?= htmlspecialchars($meta['time']) ?></span>
                            <span class="text-muted small">&middot;</span>
                            <span class="small fw-semibold text-dark">
                                Menu: <?= htmlspecialchars($scheduledMenu['menu_name'] ?? 'Belum dijadwalkan') ?>
                            </span>
                        </div>
                        <?php
                        $slotMaxCap = (int) ($slotCapacities[$slotName] ?? DEFAULT_SLOT_CAPACITY);
                        $slotLockedNow = (int) ($slotLocked[$slotName] ?? 0);
                        $slotExtra = max(0, $slotLockedNow - $slotMaxCap);
                        $slotActiveNow = (int) ($slotCounts[$slotName] ?? 0);
                        $slotCapBadgeClass = ($slotExtra > 0)
                            ? 'admin-status-rejected'
                            : ($slotLockedNow >= $slotMaxCap ? 'admin-status-pending' : 'admin-status-active');
                        ?>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-muted small"><?= $slotActiveNow ?> pengantaran aktif</span>
                            <span class="admin-status-pill <?= $slotCapBadgeClass ?>">
                                <span class="status-dot"></span>
                                Slot Terkunci: <?= $slotLockedNow ?> / <?= $slotMaxCap ?> porsi<?= $slotExtra > 0 ? " (+{$slotExtra} ekstra)" : '' ?>
                            </span>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table admin-table align-middle mb-0 admin-responsive-deliveries">
                            <thead>
                                <tr>
                                    <th style="width: 105px;">Order ID</th>
                                    <th style="width: 22%;">Pelanggan</th>
                                    <th style="width: 19%;">Menu &amp; Paket</th>
                                    <th>Alamat Pengantaran</th>
                                    <th style="width: 16%;">Catatan</th>
                                    <th style="width: 112px;" class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                    <?php
                                    $ordCode = sprintf('#ORD-%03d', (int) $item['order_id']);
                                    $avatarClass = 'admin-avatar-c' . ((int) $item['user_id'] % 3);
                                    $menuName = !empty($item['menu_name']) ? $item['menu_name'] : 'Belum dijadwalkan';
                                    ?>
                                    <tr>
                                        <td class="admin-del-id-cell">
                                            <span class="fw-bold text-dark"><?= htmlspecialchars($ordCode) ?></span>
                                        </td>
                                        <td class="admin-del-cust-cell" data-label="Pelanggan">
                                            <div class="d-flex align-items-center gap-2 min-w-0">
                                                <span class="admin-cust-avatar <?= htmlspecialchars($avatarClass) ?> d-none d-md-inline-flex">
                                                    <?= htmlspecialchars(getInitials($item['customer_name'])) ?>
                                                </span>
                                                <div class="min-w-0">
                                                    <div class="fw-semibold text-dark text-truncate"><?= htmlspecialchars($item['customer_name']) ?></div>
                                                    <div class="text-muted small"><?= htmlspecialchars($item['customer_phone'] ?? '-') ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="admin-del-menu-cell" data-label="Menu & Paket">
                                            <div class="fw-medium text-dark"><?= htmlspecialchars($menuName) ?></div>
                                            <div class="text-muted small"><?= htmlspecialchars($item['package_name']) ?></div>
                                        </td>
                                        <td class="admin-del-addr-cell" data-label="Alamat">
                                            <div class="small text-dark"><?= nl2br(htmlspecialchars($item['delivery_address'])) ?></div>
                                        </td>
                                        <td class="admin-del-notes-cell" data-label="Catatan">
                                            <?php if (!empty(trim((string) ($item['notes'] ?? '')))): ?>
                                                <span class="admin-delivery-note-badge">
                                                    <?= htmlspecialchars($item['notes']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-md-end admin-del-action-cell">
                                            <a href="index.php?page=admin-order-detail&id=<?= (int) $item['order_id'] ?>" class="admin-detail-btn text-decoration-none">
                                                <span>Detail</span>
                                                <i class="bi bi-chevron-right"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
