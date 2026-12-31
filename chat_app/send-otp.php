<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

// Validate CSRF token (supports header or POST body)
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
if (!verify_csrf_token($csrf)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Security token expired. Please refresh the page.']);
    exit;
}

$purpose = ($_POST['purpose'] ?? 'auth') === 'profile_update' ? 'profile_update' : 'auth';

if (!is_sms_configured()) {
    $setupNext = $purpose === 'profile_update' ? 'profile' : 'index';
    http_response_code(400);
    echo json_encode([
        'status'    => 'setup_required',
        'setup_url' => 'sms-setup.php?next=' . $setupNext,
        'message'   => 'Real SMS gateway is not configured yet. Redirecting to 1-Step SMS Setup...'
    ]);
    exit;
}

$countryCode = trim((string)($_POST['country_code'] ?? '+91'));
$mobileInput = trim((string)($_POST['mobile_number'] ?? ''));

$mobile = normalize_mobile($countryCode, $mobileInput);
if ($mobile === null) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid mobile number (7–12 digits).']);
    exit;
}

$userId = null;
$isExistingUser = false;

try {
    if ($purpose === 'profile_update') {
        if (!is_logged_in()) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Please log in first.']);
            exit;
        }
        $userId = (int)$_SESSION['user_id'];

        // Ensure no other user owns this mobile number
        $stmt = $pdo->prepare("SELECT id FROM users WHERE mobile = ? AND id != ?");
        $stmt->execute([$mobile, $userId]);
        if ($stmt->fetch()) {
            http_response_code(409);
            echo json_encode(['status' => 'error', 'message' => 'This mobile number is already linked to another account.']);
            exit;
        }

        // Check if current user already has this exact number verified
        $meStmt = $pdo->prepare("SELECT mobile, mobile_verified FROM users WHERE id = ?");
        $meStmt->execute([$userId]);
        $me = $meStmt->fetch();
        if ($me && $me['mobile'] === $mobile && (int)$me['mobile_verified'] === 1) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'This mobile number is already verified on your profile.']);
            exit;
        }
    } else {
        // Auth flow: check whether user already exists with this mobile number
        $stmt = $pdo->prepare("SELECT id, name FROM users WHERE mobile = ?");
        $stmt->execute([$mobile]);
        $existing = $stmt->fetch();
        if ($existing) {
            $isExistingUser = true;
            $userId = (int)$existing['id'];
        }
    }

    // Enforce resend cooldown using MySQL clock
    $coolStmt = $pdo->prepare("
        SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed
        FROM otp_verifications
        WHERE mobile = ? AND purpose = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $coolStmt->execute([$mobile, $purpose]);
    $lastOtp = $coolStmt->fetch();

    if ($lastOtp && $lastOtp['elapsed'] !== null && (int)$lastOtp['elapsed'] < OTP_RESEND_COOLDOWN) {
        $wait = OTP_RESEND_COOLDOWN - (int)$lastOtp['elapsed'];
        http_response_code(429);
        echo json_encode([
            'status'    => 'error',
            'message'   => "Please wait {$wait} seconds before requesting another OTP.",
            'wait_secs' => $wait
        ]);
        exit;
    }

    // Generate cryptographically secure 6-digit OTP
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);

    // Store hashed OTP with MySQL-computed expiry
    $ins = $pdo->prepare("
        INSERT INTO otp_verifications (mobile, purpose, user_id, otp_hash, expires_at)
        VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))
    ");
    $ins->execute([$mobile, $purpose, $userId, $otpHash, OTP_EXPIRY_SECONDS]);
    $otpRowId = (int)$pdo->lastInsertId();

    try {
        // Dispatch real SMS to the user's phone via SimGate
        send_sms_otp($mobile, $otp);
    } catch (Throwable $smsEx) {
        // Remove unsent OTP row so user is not blocked by cooldown
        $pdo->prepare("DELETE FROM otp_verifications WHERE id = ?")->execute([$otpRowId]);
        http_response_code(502);
        echo json_encode(['status' => 'error', 'message' => $smsEx->getMessage()]);
        exit;
    }

    echo json_encode([
        'status'           => 'success',
        'message'          => '6-digit OTP sent via SMS to ' . mask_mobile($mobile),
        'mobile'           => $mobile,
        'masked_mobile'    => mask_mobile($mobile),
        'is_existing_user' => $isExistingUser,
        'expires_in'       => OTP_EXPIRY_SECONDS,
        'resend_cooldown'  => OTP_RESEND_COOLDOWN
    ]);
} catch (Throwable $e) {
    error_log('send-otp error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Could not send OTP right now. Please try again.']);
}
