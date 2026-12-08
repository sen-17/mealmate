<?php
require_once __DIR__ . '/../models/OrderModel.php';
require_once __DIR__ . '/../models/BankAccountModel.php';
require_once __DIR__ . '/../helpers/upload.php';

requireRole('Pelanggan');
autoCompleteExpiredOrders();

$currentUserId = (int) $_SESSION['user_id'];

$rawOrderId = trim((string) ($_GET['order_id'] ?? ($_POST['order_id'] ?? '0')));
$validOrderId = filter_var($rawOrderId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
$orderId = $validOrderId !== false ? $validOrderId : 0;

if ($orderId <= 0) {
    setFlash('danger', 'ID pesanan tidak valid.');
    redirect('index.php?page=menu#packages-section');
}

$order = getOrderWithDetailsById($orderId, $currentUserId);
if (!$order) {
    setFlash('danger', 'Pesanan tidak ditemukan atau Anda tidak memiliki akses ke pesanan tersebut.');
    redirect('index.php?page=menu#packages-section');
}

$detailUrl = 'index.php?page=order-detail&id=' . $orderId;
$isBeforeStartDate = (date('Y-m-d') < (string) $order['start_date']);
$paymentDeadlineStr = calculateOrderPaymentDeadline((string) $order['created_at'], (string) $order['start_date']);
$paymentDeadlineTs = strtotime($paymentDeadlineStr);
$isWithinDeadline = ($paymentDeadlineTs !== false && time() <= $paymentDeadlineTs);
$isFirstPayment = ($order['status'] === 'Belum Dibayar' && empty($order['payment_id']) && $isBeforeStartDate && $isWithinDeadline);
$isRejectedOrder = ($order['status'] === 'Ditolak');
$canReupload = ($isRejectedOrder && $isBeforeStartDate);

if ($canReupload) {
    $reuploadCapCheck = checkSlotCapacityForOrder(
        (string) $order['start_date'],
        (int) $order['duration_days'],
        (string) $order['applicable_days'],
        (string) $order['slot'],
        $orderId,
        (string) $order['end_date']
    );
    if (!$reuploadCapCheck['available']) {
        setFlash('warning', $reuploadCapCheck['message']);
        redirect($detailUrl);
    }
}

if (!$isFirstPayment && !$canReupload) {
    if ($isRejectedOrder && !$isBeforeStartDate) {
        setFlash('warning', 'Tanggal mulai langganan sudah terlewati sehingga bukti pembayaran tidak dapat diunggah ulang. Silakan buat pesanan baru.');
    } elseif ($order['status'] === 'Belum Dibayar') {
        setFlash('warning', 'Batas waktu pembayaran telah berakhir. Pesanan tidak dapat dibayar lagi.');
    } else {
        setFlash('warning', 'Pesanan ini tidak dapat dibayar. Bukti pembayaran sudah dikirim atau status pesanan telah berubah.');
    }
    redirect($detailUrl);
}

$bankAccount = getActiveBankAccount();
if ($bankAccount === null) {
    setFlash('warning', 'Rekening pembayaran belum tersedia saat ini. Silakan hubungi admin atau coba lagi nanti.');
    redirect($detailUrl);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $paymentUrl = 'index.php?page=payment&order_id=' . $orderId;

    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        redirectWithErrors($paymentUrl, [
            'payment_proof' => 'Ukuran berkas melebihi batas unggahan server (maksimal 2 MB).',
        ]);
    }

    $upload = validateAndUploadImage(
        $_FILES['payment_proof'] ?? ['error' => UPLOAD_ERR_NO_FILE],
        __DIR__ . '/../../public/assets/img',
        'pay_'
    );

    if (!$upload['ok']) {
        redirectWithErrors($paymentUrl, ['payment_proof' => $upload['error']]);
    }

    $result = createOrderPayment($orderId, $currentUserId, $upload['filename']);

    if (!$result['ok']) {
        @unlink(__DIR__ . '/../../public/assets/img/' . $upload['filename']);
        setFlash('danger', $result['message']);
        redirect($detailUrl);
    }

    $successMsg = !empty($result['reupload'])
        ? 'Bukti pembayaran baru berhasil diunggah ulang. Pesanan Anda kembali menunggu verifikasi admin.'
        : 'Bukti pembayaran berhasil dikirim. Pesanan Anda sedang menunggu verifikasi admin.';
    setFlash('success', $successMsg);
    redirect($detailUrl);
}

$orderCode = '#ORD-' . str_pad((string) $order['order_id'], 3, '0', STR_PAD_LEFT);
$accountDigits = preg_replace('/\D/', '', (string) $bankAccount['account_number']);

$bankLogoUrl = (!empty($bankAccount['logo']) && is_file(__DIR__ . '/../../public/assets/img/' . $bankAccount['logo']))
    ? './assets/img/' . $bankAccount['logo']
    : null;

$maxUploadBytes = 2097152; // 2 MB
$maxUploadMb = round($maxUploadBytes / 1048576, 1);

$reuploadDeadlineTs = strtotime((string) $order['start_date'] . ' 00:00:00') - 1;
$activeDeadlineTs = $canReupload ? $reuploadDeadlineTs : $paymentDeadlineTs;
$paymentDeadlineText = $activeDeadlineTs
    ? formatDateIndo(date('Y-m-d', $activeDeadlineTs), true) . ', ' . date('H:i', $activeDeadlineTs) . ' WIB'
    : '-';

render('customer/payment', [
    'title' => $canReupload ? 'Unggah Ulang Bukti Bayar - MealMate' : 'Pembayaran Pesanan - MealMate',
    'page' => 'payment',
    'hideFooter' => true,
    'order' => $order,
    'orderCode' => $orderCode,
    'bankAccount' => $bankAccount,
    'accountDigits' => $accountDigits,
    'bankLogoUrl' => $bankLogoUrl,
    'maxUploadBytes' => $maxUploadBytes,
    'maxUploadMb' => $maxUploadMb,
    'isReupload' => $canReupload,
    'rejectionReason' => (string) ($order['rejection_reason'] ?? ''),
    'paymentDeadlineText' => $paymentDeadlineText,
    'errors' => getValidationErrors(),
]);