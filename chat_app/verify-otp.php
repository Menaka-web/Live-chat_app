<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
if (!verify_csrf_token($csrf)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Security token expired. Please refresh the page.']);
    exit;
}

$purpose = ($_POST['purpose'] ?? 'auth') === 'profile_update' ? 'profile_update' : 'auth';
$countryCode = trim((string)($_POST['country_code'] ?? '+91'));
$mobileInput = trim((string)($_POST['mobile_number'] ?? ''));
$otpCode = preg_replace('/\D+/', '', (string)($_POST['otp'] ?? ''));
$fullName = trim((string)($_POST['name'] ?? ''));

$mobile = normalize_mobile($countryCode, $mobileInput);
if ($mobile === null) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid mobile number.']);
    exit;
}

if (strlen($otpCode) !== 6) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Please enter the complete 6-digit OTP.']);
    exit;
}

if ($purpose === 'profile_update' && !is_logged_in()) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Session expired. Please log in again.']);
    exit;
}

try {
    // Fetch latest unverified OTP for this mobile & purpose
    $stmt = $pdo->prepare("
        SELECT id, user_id, otp_hash, attempts, (expires_at < NOW()) AS is_expired
        FROM otp_verifications
        WHERE mobile = ? AND purpose = ? AND verified_at IS NULL
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$mobile, $purpose]);
    $record = $stmt->fetch();

    if (!$record) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'No active OTP found. Please request a new OTP.']);
        exit;
    }

    if ((int)$record['is_expired'] === 1) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'OTP has expired. Please click Resend OTP.']);
        exit;
    }

    if ((int)$record['attempts'] >= OTP_MAX_ATTEMPTS) {
        http_response_code(429);
        echo json_encode(['status' => 'error', 'message' => 'Too many incorrect attempts. Please request a new OTP.']);
        exit;
    }

    $isOtpValid = password_verify($otpCode, $record['otp_hash']);

    if (!$isOtpValid) {
        $newAttempts = (int)$record['attempts'] + 1;
        $pdo->prepare("UPDATE otp_verifications SET attempts = ? WHERE id = ?")->execute([$newAttempts, $record['id']]);
        $remaining = max(0, OTP_MAX_ATTEMPTS - $newAttempts);

        http_response_code(400);
        echo json_encode([
            'status'  => 'error',
            'message' => $remaining > 0
                ? "Incorrect OTP. {$remaining} attempt(s) remaining."
                : 'Too many incorrect attempts. Please request a new OTP.'
        ]);
        exit;
    }

    // OTP is valid! Execute purpose-specific business logic before/with marking verified
    if ($purpose === 'profile_update') {
        $currentUserId = (int)$_SESSION['user_id'];

        // Re-verify uniqueness
        $dup = $pdo->prepare("SELECT id FROM users WHERE mobile = ? AND id != ?");
        $dup->execute([$mobile, $currentUserId]);
        if ($dup->fetch()) {
            http_response_code(409);
            echo json_encode(['status' => 'error', 'message' => 'This mobile number is already registered with another account.']);
            exit;
        }

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE otp_verifications SET verified_at = NOW() WHERE id = ?")->execute([$record['id']]);
        $pdo->prepare("UPDATE users SET mobile = ?, mobile_verified = 1 WHERE id = ?")->execute([$mobile, $currentUserId]);
        $pdo->commit();

        $_SESSION['mobile'] = $mobile;
        $_SESSION['mobile_verified'] = 1;

        echo json_encode([
            'status'          => 'success',
            'message'         => 'Mobile number verified and updated successfully!',
            'mobile'          => $mobile,
            'masked_mobile'   => mask_mobile($mobile),
            'mobile_verified' => 1
        ]);
        exit;
    }

    // AUTH FLOW (Login or Registration via Mobile OTP)
    $userStmt = $pdo->prepare("SELECT * FROM users WHERE mobile = ?");
    $userStmt->execute([$mobile]);
    $user = $userStmt->fetch();

    if (!$user) {
        // New user registration requires a display name
        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 50) {
            http_response_code(400);
            echo json_encode([
                'status'    => 'need_name',
                'message'   => 'Please enter your full name (2–50 characters) to complete registration.'
            ]);
            exit;
        }

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE otp_verifications SET verified_at = NOW() WHERE id = ?")->execute([$record['id']]);
        $ins = $pdo->prepare("INSERT INTO users (name, mobile, mobile_verified, last_login) VALUES (?, ?, 1, NOW())");
        $ins->execute([$fullName, $mobile]);
        $userId = (int)$pdo->lastInsertId();
        $pdo->commit();

        $displayName = $fullName;
        $userEmail = '';
        $userAvatar = '';
        $isNew = true;
    } else {
        $userId = (int)$user['id'];
        $displayName = $user['name'];
        $userEmail = $user['email'] ?? '';
        $userAvatar = $user['picture'] ?? '';
        $isNew = false;

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE otp_verifications SET verified_at = NOW() WHERE id = ?")->execute([$record['id']]);
        $pdo->prepare("UPDATE users SET mobile_verified = 1, last_login = NOW() WHERE id = ?")->execute([$userId]);
        $pdo->commit();
    }

    session_regenerate_id(true);
    $_SESSION['user_id']         = $userId;
    $_SESSION['username']        = $displayName;
    $_SESSION['email']           = $userEmail;
    $_SESSION['mobile']          = $mobile;
    $_SESSION['mobile_verified'] = 1;
    $_SESSION['avatar']          = $userAvatar;

    set_flash('success', $isNew
        ? "Registration successful! Welcome to Live Chat, {$displayName}."
        : "Welcome back, {$displayName}!"
    );

    echo json_encode([
        'status'   => 'success',
        'message'  => $isNew ? 'Registration successful!' : 'Login successful!',
        'redirect' => 'chat.php',
        'is_new'   => $isNew
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('verify-otp error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Verification failed. Please try again.']);
}
