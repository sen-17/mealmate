<?php
require_once __DIR__ . '/../models/OrderModel.php';
require_once __DIR__ . '/../models/MenuModel.php';
require_once __DIR__ . '/../models/SettingModel.php';

requireRole('Admin');
autoCompleteExpiredOrders();

$today = date('Y-m-d');
$rawDate = trim((string) ($_GET['date'] ?? $today));
$parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $rawDate);
$selectedDate = ($parsedDate && $parsedDate->format('Y-m-d') === $rawDate) ? $rawDate : $today;

$rawSlot = trim((string) ($_GET['slot'] ?? 'Semua'));
$slotFilter = in_array($rawSlot, ['Semua', 'Pagi', 'Siang', 'Malam'], true) ? $rawSlot : 'Semua';

$search = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) {
    $search = mb_substr($search, 0, 100);
}

$allDayDeliveries = getDailyDeliveries($selectedDate, 'Semua', '');
$filteredDeliveries = ($slotFilter === 'Semua' && $search === '')
    ? $allDayDeliveries
    : getDailyDeliveries($selectedDate, $slotFilter, $search);

$slotCounts = [
    'Semua' => count($allDayDeliveries),
    'Pagi' => 0,
    'Siang' => 0,
    'Malam' => 0,
];
foreach ($allDayDeliveries as $row) {
    if (isset($slotCounts[$row['slot']])) {
        $slotCounts[$row['slot']]++;
    }
}

$dayMenusRaw = getMenuByDate($selectedDate);
$slotMenus = [
    'Pagi' => null,
    'Siang' => null,
    'Malam' => null,
];
foreach ($dayMenusRaw as $dm) {
    if (array_key_exists($dm['slot'], $slotMenus)) {
        $slotMenus[$dm['slot']] = $dm;
    }
}

$scheduledMenuCount = count(array_filter($slotMenus, static fn ($m): bool => $m !== null));

$groupedDeliveries = [
    'Pagi' => [],
    'Siang' => [],
    'Malam' => [],
];
foreach ($filteredDeliveries as $item) {
    if (isset($groupedDeliveries[$item['slot']])) {
        $groupedDeliveries[$item['slot']][] = $item;
    }
}

$daysIndo = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu',
];
$dtSelected = new DateTimeImmutable($selectedDate);
$selectedDateLabel = ($daysIndo[(int) $dtSelected->format('N')] ?? '') . ', ' . formatDateIndo($selectedDate);
$prevDate = $dtSelected->modify('-1 day')->format('Y-m-d');
$nextDate = $dtSelected->modify('+1 day')->format('Y-m-d');

$slotCapacities = getSlotCapacities();
$slotLocked = getSlotLockedCountsForDate($selectedDate);

render('admin/deliveries', [
    'title' => 'Pengantaran Harian - MealMate',
    'today' => $today,
    'selectedDate' => $selectedDate,
    'selectedDateLabel' => $selectedDateLabel,
    'prevDate' => $prevDate,
    'nextDate' => $nextDate,
    'slotFilter' => $slotFilter,
    'search' => $search,
    'slotCounts' => $slotCounts,
    'slotCapacities' => $slotCapacities,
    'slotLocked' => $slotLocked,
    'slotMenus' => $slotMenus,
    'scheduledMenuCount' => $scheduledMenuCount,
    'groupedDeliveries' => $groupedDeliveries,
    'totalFiltered' => count($filteredDeliveries),
], 'admin');
