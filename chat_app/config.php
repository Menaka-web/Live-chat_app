<?php
// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    session_set_cookie_params([
        'lifetime' => 86400 * 7, // 7 days
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
    session_start();
}

// Secrets live outside the web root (C:\wamp64\secrets), not in this folder.
define('APP_SECRETS_FILE', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'secrets' . DIRECTORY_SEPARATOR . 'chat_app.php');
define('APP_CA_BUNDLE', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'secrets' . DIRECTORY_SEPARATOR . 'cacert.pem');

function &app_secret_bag(): array {
    static $bag = null;
    if ($bag === null) {
        $bag = [];
        if (is_file(APP_SECRETS_FILE)) {
            $loaded = require APP_SECRETS_FILE;
            if (is_array($loaded)) {
                $bag = $loaded;
            }
        }
    }
    return $bag;
}

function save_app_secrets(array $updates): bool {
    $bag = &app_secret_bag();
    if (empty($bag['db_user']) || empty($bag['db_pass']) || !is_file(APP_SECRETS_FILE)) {
        return false;
    }
    foreach ($updates as $key => $value) {
        $bag[$key] = $value;
    }

    $content = "<?php\n// Stored outside the web root. Do not move this file into www.\nreturn " . var_export($bag, true) . ";\n";
    $tmp = APP_SECRETS_FILE . '.tmp';
    if (file_put_contents($tmp, $content, LOCK_EX) === false) {
        return false;
    }

    $backup = APP_SECRETS_FILE . '.bak';
    @unlink($backup);
    if (!@rename(APP_SECRETS_FILE, $backup)) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, APP_SECRETS_FILE)) {
        @rename($backup, APP_SECRETS_FILE);
        @unlink($tmp);
        return false;
    }
    @unlink($backup);
    return true;
}

$appSecrets = app_secret_bag();
if (empty($appSecrets['db_user']) || empty($appSecrets['db_pass'])) {
    error_log('Chat app secrets file is missing or incomplete: ' . APP_SECRETS_FILE);
    die('The app is not configured yet.');
}

// ================= DATABASE CONFIGURATION =================
define('DB_HOST', (string)($appSecrets['db_host'] ?? 'localhost'));
define('DB_NAME', (string)($appSecrets['db_name'] ?? 'chat_app'));
define('DB_USER', (string)$appSecrets['db_user']);
define('DB_PASS', (string)$appSecrets['db_pass']);

// ================= GOOGLE / GMAIL OAUTH CONFIGURATION =================
define('GOOGLE_CLIENT_ID', (string)($appSecrets['google_client_id'] ?? ''));
define('GOOGLE_CLIENT_SECRET', (string)($appSecrets['google_client_secret'] ?? ''));
define('GOOGLE_REDIRECT_URI', (string)($appSecrets['google_redirect_uri'] ?? 'http://localhost/chat_app/google-callback.php'));
define('GOOGLE_AUTH_URL', 'https://accounts.google.com/o/oauth2/v2/auth');
define('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token');
define('GOOGLE_USERINFO_URL', 'https://www.googleapis.com/oauth2/v3/userinfo');
define('GOOGLE_JWKS_URL', 'https://www.googleapis.com/oauth2/v3/certs');
define('GOOGLE_OAUTH_TIMEOUT', 20);

// ================= REAL SMS GATEWAY CONFIGURATION (SIMGATE) =================
define('SMS_PROVIDER', (string)($appSecrets['sms_provider'] ?? 'simgate'));
define('SIMGATE_API_KEY', (string)($appSecrets['simgate_api_key'] ?? ''));
define('SIMGATE_DEVICE_ID', (string)($appSecrets['simgate_device_id'] ?? ''));

define('OTP_EXPIRY_SECONDS', 300);  // 5 minutes
define('OTP_RESEND_COOLDOWN', 30);  // 30 seconds
define('OTP_MAX_ATTEMPTS', 5);      // Max wrong OTP attempts before invalidation

// ================= AVATAR UPLOAD CONFIGURATION =================
define('AVATAR_UPLOAD_DIR', __DIR__ . '/uploads/avatars/');
define('AVATAR_UPLOAD_URL', 'uploads/avatars/');

// Database Connection & Auto-Migration
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    // Ensure users table exists (supports Google OAuth, Mobile OTP, and Email/Password)
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        google_id VARCHAR(100) NULL UNIQUE,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(150) NULL UNIQUE,
        mobile VARCHAR(20) NULL UNIQUE,
        mobile_verified TINYINT(1) NOT NULL DEFAULT 0,
        password VARCHAR(255) NULL,
        picture VARCHAR(500) NULL,
        bio VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        last_login DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Ensure messages table exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        username VARCHAR(100) NOT NULL,
        avatar VARCHAR(500) NULL,
        message TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Ensure otp_verifications table exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS otp_verifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mobile VARCHAR(20) NOT NULL,
        purpose ENUM('auth', 'profile_update') NOT NULL DEFAULT 'auth',
        user_id INT NULL,
        otp_hash VARCHAR(255) NOT NULL,
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        expires_at DATETIME NOT NULL,
        verified_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_mobile_purpose (mobile, purpose, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Upgrade existing messages table if user_id or avatar columns are missing
    $msgCols = $pdo->query("SHOW COLUMNS FROM messages")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('user_id', $msgCols, true)) {
        $pdo->exec("ALTER TABLE messages ADD COLUMN user_id INT NULL AFTER id");
    }
    if (!in_array('avatar', $msgCols, true)) {
        $pdo->exec("ALTER TABLE messages ADD COLUMN avatar VARCHAR(500) NULL AFTER username");
    }

    // Upgrade existing users table columns if needed
    $userColRows = $pdo->query("SHOW COLUMNS FROM users")->fetchAll();
    $userColMap = [];
    foreach ($userColRows as $col) {
        $userColMap[$col['Field']] = $col;
    }

    if (isset($userColMap['email']) && strtoupper((string)$userColMap['email']['Null']) === 'NO') {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN email VARCHAR(150) NULL");
    }
    if (!isset($userColMap['mobile'])) {
        $pdo->exec("ALTER TABLE users ADD COLUMN mobile VARCHAR(20) NULL UNIQUE AFTER email");
    }
    if (!isset($userColMap['mobile_verified'])) {
        $pdo->exec("ALTER TABLE users ADD COLUMN mobile_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER mobile");
    }
    if (!isset($userColMap['bio'])) {
        $pdo->exec("ALTER TABLE users ADD COLUMN bio VARCHAR(255) NULL AFTER picture");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_ip_time (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS otp_request_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_ip_time (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $usernameCol = $pdo->query("SHOW COLUMNS FROM messages LIKE 'username'")->fetch();
    if ($usernameCol && stripos((string)$usernameCol['Type'], 'varchar(30)') !== false) {
        $pdo->exec("ALTER TABLE messages MODIFY username VARCHAR(100) NOT NULL");
    }

    $messageStatus = $pdo->query("SHOW TABLE STATUS WHERE Name = 'messages'")->fetch();
    if ($messageStatus && strtolower((string)$messageStatus['Engine']) !== 'innodb') {
        $pdo->exec("ALTER TABLE messages ENGINE=InnoDB");
    }
    if ($messageStatus && strcasecmp((string)($messageStatus['Collation'] ?? ''), 'utf8mb4_unicode_ci') !== 0) {
        $pdo->exec("ALTER TABLE messages CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    $pdo->exec("UPDATE messages m LEFT JOIN users u ON u.id = m.user_id SET m.user_id = NULL WHERE m.user_id IS NOT NULL AND u.id IS NULL");
    $fkStmt = $pdo->prepare("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'messages' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
    $fkStmt->execute([DB_NAME]);
    if (!$fkStmt->fetch()) {
        $pdo->exec("ALTER TABLE messages ADD CONSTRAINT fk_messages_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL");
    }

} catch (PDOException $e) {
    error_log('Database connection error: ' . $e->getMessage());
    die('The app cannot connect to the database right now.');
}

// ================= HELPER FUNCTIONS =================
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function safe_flash_type($type) {
    $type = (string)$type;
    return in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info';
}

function is_local_request() {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return $ip === '127.0.0.1' || $ip === '::1';
}

function client_ip() {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function rate_limit_hit($table, $max, $seconds) {
    global $pdo;
    if (!in_array($table, ['login_attempts', 'otp_request_log'], true)) {
        return true;
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)");
    $stmt->execute([client_ip(), (int)$seconds]);
    return (int)$stmt->fetchColumn() >= (int)$max;
}

function rate_limit_record($table) {
    global $pdo;
    if (!in_array($table, ['login_attempts', 'otp_request_log'], true)) {
        return;
    }
    $pdo->prepare("INSERT INTO `{$table}` (ip, created_at) VALUES (?, NOW())")->execute([client_ip()]);
    $pdo->prepare("DELETE FROM `{$table}` WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)")->execute();
}

function rate_limit_clear($table) {
    global $pdo;
    if (!in_array($table, ['login_attempts', 'otp_request_log'], true)) {
        return;
    }
    $pdo->prepare("DELETE FROM `{$table}` WHERE ip = ?")->execute([client_ip()]);
}

function apply_curl_ssl($ch) {
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    if (is_file(APP_CA_BUNDLE)) {
        curl_setopt($ch, CURLOPT_CAINFO, APP_CA_BUNDLE);
    }
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token) {
    if (empty($_SESSION['csrf_token']) || !is_string($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['username']);
}

function get_logged_in_user() {
    global $pdo;
    if (!is_logged_in()) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, google_id, name, email, mobile, mobile_verified, picture, bio FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function set_flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Normalize country code + phone digits to E.164 format (e.g. +919876543210).
 * Returns null if invalid.
 */
function normalize_mobile($countryCode, $number) {
    $cc = preg_replace('/\D+/', '', (string)$countryCode);
    $num = preg_replace('/\D+/', '', (string)$number);

    // Strip leading zero from local subscriber number if entered (e.g., 09876543210)
    $num = ltrim($num, '0');

    // If user pasted number with country code already prefixed (e.g. 919384237688), strip duplicate prefix
    if ($cc !== '' && strlen($num) > 10 && str_starts_with($num, $cc)) {
        $num = substr($num, strlen($cc));
    }

    if ($cc === '' || strlen($cc) > 4) {
        return null;
    }
    if (strlen($num) < 6 || strlen($num) > 12) {
        return null;
    }
    $fullLength = strlen($cc) + strlen($num);
    if ($fullLength < 8 || $fullLength > 15) {
        return null;
    }

    return '+' . $cc . $num;
}

/**
 * Split E.164 mobile number into [country_code, local_number] for form prefill.
 */
function split_mobile($mobile) {
    $knownCodes = ['+971', '+91', '+65', '+61', '+44', '+81', '+1'];
    $mobile = trim((string)$mobile);
    foreach ($knownCodes as $code) {
        if (str_starts_with($mobile, $code)) {
            return [$code, substr($mobile, strlen($code))];
        }
    }
    return ['+91', ltrim($mobile, '+')];
}

/**
 * Mask mobile number for privacy in UI (e.g. +91 ******3210).
 */
function mask_mobile($mobile) {
    $len = strlen($mobile);
    if ($len <= 6) {
        return $mobile;
    }
    return substr($mobile, 0, 3) . ' ' . str_repeat('*', max(4, $len - 7)) . substr($mobile, -4);
}

/**
 * Check whether the SimGate SMS gateway has valid credentials.
 */
function is_sms_configured() {
    return SMS_PROVIDER === 'simgate'
        && !empty(SIMGATE_API_KEY)
        && !empty(SIMGATE_DEVICE_ID);
}

/**
 * Execute an HTTP request via cURL with WAMP local SSL fallback.
 */
function sms_curl_request($url, $method = 'GET', $postFields = null, $headers = [], $basicAuth = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);

    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($postFields !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($postFields) ? http_build_query($postFields) : $postFields);
        }
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    if (!empty($basicAuth)) {
        curl_setopt($ch, CURLOPT_USERPWD, $basicAuth);
    }

    apply_curl_ssl($ch);

    $response = curl_exec($ch);
    $errno = curl_errno($ch);

    if ($errno) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception('SMS cURL error: ' . $err);
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['code' => $httpCode, 'raw' => $response, 'data' => json_decode($response, true)];
}

/**
 * Dispatch a real SMS OTP to the user's mobile phone via SimGate.
 * Throws Exception if sending fails.
 */
function send_sms_otp($mobile, $otp) {
    if (!is_sms_configured()) {
        throw new Exception('SimGate SMS gateway is not configured. Please add your SimGate API Key and Device ID in SimGate SMS Setup.');
    }

    $res = sms_curl_request(
        'https://api.simgate.app/v1/sms/send',
        'POST',
        json_encode([
            'deviceId'    => SIMGATE_DEVICE_ID,
            'phoneNumber' => $mobile,
            'message'     => "Your Live Chat App OTP is {$otp}. Valid for 5 minutes."
        ]),
        [
            'x-api-key: ' . SIMGATE_API_KEY,
            'Content-Type: application/json'
        ]
    );

    if ($res['code'] < 200 || $res['code'] >= 300) {
        $msg = $res['data']['message'] ?? ($res['data']['error'] ?? 'SimGate failed to send SMS.');
        throw new Exception('SimGate error: ' . (is_array($msg) ? implode(', ', $msg) : (string)$msg));
    }

    return 'local_otp';
}

/**
 * Check the live connection status of the configured SimGate Android device.
 */
function simgate_device_status($apiKey = null, $deviceId = null) {
    $key = $apiKey !== null ? trim((string)$apiKey) : SIMGATE_API_KEY;
    $dev = $deviceId !== null ? trim((string)$deviceId) : SIMGATE_DEVICE_ID;

    if ($key === '' || $dev === '') {
        return ['ok' => false, 'message' => 'SimGate API Key and Device ID are required.'];
    }

    $url = 'https://api.simgate.app/v1/devices/' . rawurlencode($dev) . '/status';
    $res = sms_curl_request($url, 'GET', null, [
        'x-api-key: ' . $key,
        'Accept: application/json'
    ]);

    if ($res['code'] >= 200 && $res['code'] < 300) {
        return ['ok' => true, 'code' => $res['code'], 'data' => $res['data'] ?? []];
    }

    $msg = $res['data']['message'] ?? ($res['data']['error'] ?? ('HTTP ' . $res['code']));
    return ['ok' => false, 'code' => $res['code'], 'message' => (string)$msg];
}
