<?php
$currentPage = $_GET['page'] ?? 'admin-dashboard';
$currentTab  = $_GET['tab'] ?? 'profil';

$navGroups = [
    'UTAMA' => [
        ['page' => 'admin-dashboard', 'icon' => 'bi-house-door', 'label' => 'Dashboard'],
    ],
    'MASTER DATA' => [
        ['page' => 'admin-menus', 'icon' => 'bi-fork-knife', 'label' => 'Menu'],
        ['page' => 'admin-packages', 'icon' => 'bi-box-seam', 'label' => 'Kelola Paket'],
    ],
    'OPERASIONAL & TRANSAKSI' => [
        ['page' => 'admin-schedules', 'icon' => 'bi-calendar3', 'label' => 'Jadwal Menu', 'match' => ['admin-schedules']],
        ['page' => 'admin-deliveries', 'icon' => 'bi-truck', 'label' => 'Pengantaran Harian', 'match' => ['admin-deliveries']],
        ['page' => 'admin-orders', 'icon' => 'bi-credit-card', 'label' => 'Pesanan & Pembayaran', 'match' => ['admin-orders', 'admin-order-detail']],
        ['page' => 'admin-customers', 'icon' => 'bi-people', 'label' => 'Data Pelanggan', 'match' => ['admin-customers']],
    ],
    'ANALISIS' => [
        ['page' => 'admin-reports', 'icon' => 'bi-bar-chart', 'label' => 'Laporan'],
        ['page' => 'admin-reviews', 'icon' => 'bi-star', 'label' => 'Ulasan Pelanggan'],
    ],
    'PENGATURAN' => [
        [
            'page'     => 'admin-settings',
            'icon'     => 'bi-gear',
            'label'    => 'Pengaturan',
            'children' => [
                ['tab' => 'profil', 'icon' => 'bi-person', 'label' => 'Profil Akun'],
                ['tab' => 'password', 'icon' => 'bi-key', 'label' => 'Ubah Password'],
                ['tab' => 'bank', 'icon' => 'bi-bank', 'label' => 'Rekening Bank'],
                ['tab' => 'kapasitas', 'icon' => 'bi-sliders', 'label' => 'Kapasitas Slot'],
            ],
        ],
    ],
];
?>

<aside class="admin-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="adminSidebarOffcanvas" aria-labelledby="adminSidebarLabel">
    <div class="offcanvas-body d-flex flex-column justify-content-between py-4 px-3 w-100 h-100">
        <div>
            <div class="d-flex align-items-center justify-content-between px-2 mb-4">
                <a href="index.php?page=admin-dashboard" class="logo d-flex align-items-center gap-2 text-decoration-none text-dark" id="adminSidebarLabel">
                    <img src="./assets/img/logo.png" alt="MealMate Logo" width="44" height="44">
                    <h2 class="mb-0" style="font-family: 'Kaushan Script', cursive; font-size: 24px;">Meal Mate</h2>
                </a>
                <button type="button" class="btn-close d-lg-none shadow-none" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebarOffcanvas" aria-label="Close"></button>
            </div>

            <?php foreach ($navGroups as $groupTitle => $items): ?>
                <div class="admin-nav-group mb-3">
                    <p class="admin-nav-section-title px-3 mb-1"><?= htmlspecialchars($groupTitle) ?></p>
                    <ul class="nav flex-column gap-1">
                        <?php foreach ($items as$item):
                            $matchPages = $item['match'] ?? [$item['page']]; $isActive = in_array($currentPage,$matchPages, true);
                            $hasChildren = !empty($item['children']);
                            $collapseId  = 'submenu-' . htmlspecialchars($item['page']);
                        ?>
                            <li class="nav-item <?= $hasChildren ? 'admin-nav-dropdown' : '' ?>">
                                <?php if ($hasChildren): ?>
                                    <a href="index.php?page=<?= htmlspecialchars($item['page']) ?>&tab=profil"
                                       class="admin-nav-link admin-nav-parent d-flex align-items-center justify-content-between px-3 py-2 rounded-3 text-decoration-none <?= $isActive ? 'active' : '' ?>"
                                       data-bs-toggle="collapse"
                                       data-bs-target="#<?= $collapseId ?>"
                                       role="button"
                                       aria-expanded="<?= $isActive ? 'true' : 'false' ?>"
                                       aria-controls="<?= $collapseId ?>">
                                        <span class="d-flex align-items-center gap-3">
                                            <i class="bi <?= htmlspecialchars($item['icon']) ?>"></i>
                                            <span><?= htmlspecialchars($item['label']) ?></span>
                                        </span>
                                        <i class="bi bi-chevron-right admin-nav-arrow d-inline d-lg-none"></i>
                                    </a>

                                    <div class="collapse admin-submenu-panel <?= $isActive ? 'show' : '' ?>" id="<?= $collapseId ?>">
                                        <div class="admin-submenu-inner">
                                            <ul class="nav flex-column gap-1">
                                                <?php foreach ($item['children'] as$child):
                                                    $isChildActive = ($isActive && $currentTab ===$child['tab']);
                                                ?>
                                                    <li class="nav-item">
                                                        <a href="index.php?page=<?= htmlspecialchars($item['page']) ?>&tab=<?= htmlspecialchars($child['tab']) ?>"
                                                           class="admin-submenu-link d-flex align-items-center gap-2 text-decoration-none <?= $isChildActive ? 'is-sub-active' : '' ?>">
                                                            <i class="bi <?= htmlspecialchars($child['icon']) ?>"></i>
                                                            <span><?= htmlspecialchars($child['label']) ?></span>
                                                        </a>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <a href="index.php?page=<?= htmlspecialchars($item['page']) ?>"
                                       class="admin-nav-link d-flex align-items-center gap-3 px-3 py-2 rounded-3 text-decoration-none <?= $isActive ? 'active' : '' ?>">
                                        <i class="bi <?= htmlspecialchars($item['icon']) ?>"></i>
                                        <span><?= htmlspecialchars($item['label']) ?></span>
                                    </a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="pt-3 border-top mt-3">
            <a href="index.php?page=logout" class="admin-nav-link d-flex align-items-center gap-3 px-3 py-2 rounded-3 text-decoration-none text-dark">
                <i class="bi bi-box-arrow-right"></i>
                <span>Log Out</span>
            </a>
        </div>
    </div>
</aside>