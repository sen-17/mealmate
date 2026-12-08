<?php
require_once __DIR__ . '/../models/PackageModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/OrderModel.php';

requireRole('Pelanggan');
autoCompleteExpiredOrders();

$packageId = (int) ($_GET['package_id'] ?? $_POST['package_id'] ?? 0);
$package = $packageId > 0 ? getPackageById($packageId) : null;

if (!$package) {
    setFlash('danger', 'Paket langganan yang dipilih tidak ditemukan.');
    redirect('index.php?page=menu#packages-section');
}

$currentUserId = (int) $_SESSION['user_id'];
$userRecord = findUserById($currentUserId);

$minDateObj = new DateTimeImmutable('tomorrow');
if ($package['applicable_days'] === 'Senin-Jumat') {
    while ((int) $minDateObj->format('N') > 5) {
        $minDateObj = $minDateObj->modify('+1 day');
    }
}
$minStartDate = $minDateObj->format('Y-m-d');
$validSlots = ['Pagi', 'Siang', 'Malam'];

if (($_GET['check_availability'] ?? '') === '1') {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');

    $qDate = trim((string) ($_GET['start_date'] ?? ''));
    $parsedQ = DateTimeImmutable::createFromFormat('Y-m-d', $qDate);
    $isQValid = $parsedQ && $parsedQ->format('Y-m-d') === $qDate;

    if (!$isQValid || $qDate < date('Y-m-d', strtotime('+1 day'))) {
        echo json_encode(['ok' => false, 'slots' => []]);
        exit;
    }

    if ($package['applicable_days'] === 'Senin-Jumat' && (int) $parsedQ->format('N') > 5) {
        echo json_encode(['ok' => false, 'weekend' => true, 'slots' => []]);
        exit;
    }

    $slotsPayload = [];
    foreach ($validSlots as $s) {
        $slotsPayload[$s] = checkSlotCapacityForOrder(
            $qDate,
            (int) $package['duration_days'],
            $package['applicable_days'],
            $s
        );
    }

    echo json_encode(['ok' => true, 'slots' => $slotsPayload]);
    exit;
}

if (countUnpaidOrdersByUser($currentUserId) >= MAX_UNPAID_ORDERS_PER_USER) {
    setFlash('warning', 'Anda masih memiliki ' . MAX_UNPAID_ORDERS_PER_USER . ' pesanan yang belum dibayar. Selesaikan pembayaran atau batalkan salah satunya sebelum membuat pesanan baru.');
    redirect('index.php?page=orders');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $startDate = trim((string) ($_POST['start_date'] ?? ''));
    $slot = trim((string) ($_POST['slot'] ?? ''));
    $deliveryAddress = trim((string) ($_POST['delivery_address'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));

    $errors = [];
    $old = [
        'start_date' => $startDate,
        'slot' => $slot,
        'delivery_address' => $deliveryAddress,
        'notes' => $notes,
    ];

    $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
    $isDateValid = $parsedDate && $parsedDate->format('Y-m-d') === $startDate;

    if ($startDate === '') {
        $errors['start_date'] = 'Tanggal mulai langganan wajib diisi.';
    } elseif (!$isDateValid) {
        $errors['start_date'] = 'Format tanggal mulai tidak valid.';
    } elseif ($startDate < date('Y-m-d', strtotime('+1 day'))) {
        $errors['start_date'] = 'Tanggal mulai minimal adalah besok (' . date('d/m/Y', strtotime('+1 day')) . ').';
    } elseif ($package['applicable_days'] === 'Senin-Jumat' && (int) $parsedDate->format('N') > 5) {
        $errors['start_date'] = 'Paket Senin - Jumat tidak dapat dimulai pada hari Sabtu atau Minggu.';
    }

    if ($slot === '' || !in_array($slot, $validSlots, true)) {
        $errors['slot'] = 'Pilih slot waktu pengantaran yang valid (Pagi, Siang, atau Malam).';
    }

    if ($deliveryAddress === '') {
        $errors['delivery_address'] = 'Alamat pengantaran wajib diisi.';
    } elseif (mb_strlen($deliveryAddress) > 500) {
        $errors['delivery_address'] = 'Alamat pengantaran maksimal 500 karakter.';
    }

    if (mb_strlen($notes) > 500) {
        $errors['notes'] = 'Catatan tambahan maksimal 500 karakter.';
    }

    if (empty($errors['start_date']) && empty($errors['slot'])) {
        $capacityCheck = checkSlotCapacityForOrder(
            $startDate,
            (int) $package['duration_days'],
            $package['applicable_days'],
            $slot
        );
        if (!$capacityCheck['available']) {
            $errors['slot'] = $capacityCheck['message'];
        }
    }

    if (!empty($errors)) {
        redirectWithErrors(
            'index.php?page=checkout&package_id=' . (int) $package['package_id'],
            $errors,
            $old,
            'Mohon periksa kembali data pengantaran pesanan Anda.'
        );
    }

    $checkoutUrl = 'index.php?page=checkout&package_id=' . (int) $package['package_id'];
    $result = createCustomerOrderWithQuotaCheck(
        $currentUserId,
        $package,
        $startDate,
        $slot,
        $deliveryAddress,
        $notes !== '' ? $notes : null
    );

    if (!$result['ok']) {
        if ($result['code'] === 'unpaid_limit') {
            setFlash('warning', $result['message']);
            redirect('index.php?page=orders');
        }
        if ($result['code'] === 'slot_full') {
            redirectWithErrors($checkoutUrl, ['slot' => $result['message']], $old);
        }
        setFlash('danger', $result['message']);
        redirectWithErrors($checkoutUrl, [], $old);
    }

    setFlash('success', 'Pesanan berhasil dibuat. Silakan periksa rincian pesanan dan lanjutkan ke pembayaran.');
    redirect('index.php?page=order-detail&id=' . $result['order_id']);
}

$errors = getValidationErrors();
$old = getOldInput();

$nearestAvailableStartDate = findNearestAvailableStartDateForPackage(
    (int) $package['duration_days'],
    $package['applicable_days']
);
$selectedStartDate = $old['start_date'] ?? $nearestAvailableStartDate;
$selectedAddress = $old['delivery_address'] ?? (string) ($userRecord['address'] ?? '');
$selectedNotes = $old['notes'] ?? '';

$parsedSelectedDate = DateTimeImmutable::createFromFormat('Y-m-d', $selectedStartDate);
$previewStartDate = ($parsedSelectedDate && $parsedSelectedDate->format('Y-m-d') === $selectedStartDate)
    ? $selectedStartDate
    : $nearestAvailableStartDate;

$estimatedEndDate = calculateOrderEndDate(
    $previewStartDate,
    (int) $package['duration_days'],
    $package['applicable_days']
);

$slotAvailability = [];
foreach ($validSlots as $s) {
    $slotAvailability[$s] = checkSlotCapacityForOrder(
        $previewStartDate,
        (int) $package['duration_days'],
        $package['applicable_days'],
        $s
    );
}

$defaultSlot = '';
foreach ($validSlots as $s) {
    if (!empty($slotAvailability[$s]['available'])) {
        $defaultSlot = $s;
        break;
    }
}
$selectedSlot = $old['slot'] ?? $defaultSlot;

render('customer/checkout', [
    'title' => 'Checkout Langganan - MealMate',
    'page' => 'checkout',
    'hideFooter' => true,
    'package' => $package,
    'minStartDate' => $minStartDate,
    'selectedStartDate' => $selectedStartDate,
    'selectedSlot' => $selectedSlot,
    'selectedAddress' => $selectedAddress,
    'selectedNotes' => $selectedNotes,
    'estimatedEndDate' => $estimatedEndDate,
    'slotAvailability' => $slotAvailability,
    'errors' => $errors,
]);
