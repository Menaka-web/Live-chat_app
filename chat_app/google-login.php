<?php
require_once __DIR__ . '/config.php';

if (is_logged_in()) {
    header("Location: chat.php");
    exit;
}

$isConfigured = (
    GOOGLE_CLIENT_ID !== '' &&
    GOOGLE_CLIENT_ID !== 'YOUR_GOOGLE_CLIENT_ID.apps.googleusercontent.com' &&
    GOOGLE_CLIENT_SECRET !== '' &&
    GOOGLE_CLIENT_SECRET !== 'YOUR_GOOGLE_CLIENT_SECRET'
);

if ($isConfigured && !isset($_GET['setup'])) {
    $state = bin2hex(random_bytes(32));
    $nonce = bin2hex(random_bytes(32));

    $_SESSION['oauth_state'] = $state;
    $_SESSION['oauth_nonce'] = $nonce;

    $authParams = [
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'nonce'         => $nonce,
        'access_type'   => 'online',
        'prompt'        => 'select_account'
    ];

    $authUrl = GOOGLE_AUTH_URL . '?' . http_build_query($authParams, '', '&', PHP_QUERY_RFC3986);
    header('Location: ' . $authUrl);
    exit;
}

$saveError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_keys') {
    $newClientId = trim($_POST['client_id'] ?? '');
    $newClientSecret = trim($_POST['client_secret'] ?? '');

    if (empty($newClientId) || empty($newClientSecret)) {
        $saveError = 'Both Client ID and Client Secret are required.';
    } elseif (!str_contains($newClientId, '.apps.googleusercontent.com')) {
        $saveError = 'Invalid Client ID. It should end with .apps.googleusercontent.com';
    } else {
        $saved = save_app_secrets([
            'google_client_id'     => $newClientId,
            'google_client_secret' => $newClientSecret,
            'google_redirect_uri'  => GOOGLE_REDIRECT_URI ?: 'http://localhost/chat_app/google-callback.php',
        ]);

        if ($saved) {
            set_flash('success', 'Google credentials saved securely! Click "Continue with Google" to log in.');
            header("Location: google-login.php");
            exit;
        }
        $saveError = 'Failed to save credentials to secrets file outside the web root.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'sandbox_login') {
    $sandboxEmail = strtolower(trim($_POST['sandbox_email'] ?? ''));
    $sandboxName  = trim($_POST['sandbox_name'] ?? '');

    if (empty($sandboxEmail) || !filter_var($sandboxEmail, FILTER_VALIDATE_EMAIL)) {
        $saveError = 'Please enter a valid Gmail address for sandbox login.';
    } elseif (!str_ends_with($sandboxEmail, '@gmail.com')) {
        $saveError = 'Sandbox email must end with @gmail.com';
    } else {
        if (empty($sandboxName)) {
            $sandboxName = ucwords(strstr($sandboxEmail, '@', true));
        }

        $googleId = 'mock_google_' . substr(md5($sandboxEmail), 0, 16);
        $avatarUrl = 'https://api.dicebear.com/7.x/initials/svg?seed=' . urlencode($sandboxName) . '&backgroundColor=2563eb&textColor=ffffff';

        $stmt = $pdo->prepare("SELECT * FROM users WHERE google_id = ? OR email = ?");
        $stmt->execute([$googleId, $sandboxEmail]);
        $user = $stmt->fetch();
        $isNew = false;

        if ($user) {
            $userId = (int)$user['id'];
            $pdo->prepare("UPDATE users SET google_id = ?, last_login = NOW() WHERE id = ?")->execute([$googleId, $userId]);
            $displayName = $user['name'] ?: $sandboxName;
            $userAvatar  = $user['picture'] ?: $avatarUrl;
        } else {
            $insert = $pdo->prepare("INSERT INTO users (google_id, name, email, picture, last_login) VALUES (?, ?, ?, ?, NOW())");
            $insert->execute([$googleId, $sandboxName, $sandboxEmail, $avatarUrl]);
            $userId = (int)$pdo->lastInsertId();
            $displayName = $sandboxName;
            $userAvatar  = $avatarUrl;
            $isNew = true;
        }

        session_regenerate_id(true);
        $_SESSION['user_id']         = $userId;
        $_SESSION['username']        = $displayName;
        $_SESSION['email']           = $sandboxEmail;
        $_SESSION['mobile']          = $user['mobile'] ?? '';
        $_SESSION['mobile_verified'] = (int)($user['mobile_verified'] ?? 0);
        $_SESSION['avatar']          = $userAvatar;

        set_flash('success', $isNew ? "Welcome to Chat App, {$displayName} (Registered via Gmail)!" : "Welcome back, {$displayName}!");
        header("Location: chat.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Google / Gmail Sign-In Setup &amp; Sandbox</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body class="auth-page d-flex align-items-center justify-content-center min-vh-100 py-4 px-3">

  <div class="card auth-card border-0 shadow-lg rounded-4 w-100" style="max-width: 540px;">
    <div class="card-body p-4 p-sm-5">
      <div class="text-center mb-4">
        <div class="brand-badge mx-auto mb-2 bg-primary-subtle text-primary">
          <i class="bi bi-google"></i>
        </div>
        <h1 class="h4 fw-bold text-dark mb-1">Google / Gmail Sign-In</h1>
        <p class="text-secondary small mb-0">Use Instant Sandbox Mode or connect Google Cloud API keys</p>
      </div>

      <?php if ($saveError): ?>
        <div class="alert alert-danger small"><?= e($saveError) ?></div>
      <?php endif; ?>

      <!-- OPTION 1: INSTANT SANDBOX -->
      <div class="card border-success-subtle bg-success-subtle bg-opacity-25 rounded-3 mb-4">
        <div class="card-body p-3">
          <div class="d-flex align-items-center gap-2 mb-2">
            <span class="badge text-bg-success">FASTEST</span>
            <h2 class="h6 fw-bold text-success-emphasis mb-0">Option 1: Quick Sandbox Sign-In</h2>
          </div>
          <p class="small text-success-emphasis mb-3">
            Test Gmail registration, mobile OTP linking, and profile cropping right away without Google Cloud keys.
          </p>
          <form method="post" action="google-login.php" class="d-grid gap-2">
            <input type="hidden" name="action" value="sandbox_login">
            <input type="text" class="form-control form-control-sm" name="sandbox_name" placeholder="Full Name" value="Alex Developer" required>
            <input type="email" class="form-control form-control-sm" name="sandbox_email" placeholder="example@gmail.com" value="alex.developer@gmail.com" required>
            <button type="submit" class="btn btn-success btn-sm fw-semibold py-2 mt-1">
              <i class="bi bi-check-circle-fill me-1"></i> Sign In with this Gmail
            </button>
          </form>
        </div>
      </div>

      <!-- OPTION 2: LIVE GOOGLE CREDENTIALS -->
      <div class="card border rounded-3">
        <div class="card-body p-3">
          <h2 class="h6 fw-bold text-dark mb-1">Option 2: Connect Live Google Cloud Keys</h2>
          <p class="small text-secondary mb-3">Paste your OAuth credentials to save them directly into <code>config.php</code>.</p>
          <form method="post" action="google-login.php">
            <input type="hidden" name="action" value="save_keys">
            <div class="mb-2">
              <label class="form-label small fw-semibold">Google Client ID</label>
              <input type="text" class="form-control form-control-sm" name="client_id" placeholder="123456789-xxxxx.apps.googleusercontent.com" required>
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold">Google Client Secret</label>
              <input type="text" class="form-control form-control-sm" name="client_secret" placeholder="GOCSPX-xxxxxxxxxxxxxxxx" required>
            </div>
            <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold py-2">Save &amp; Enable Live Google Sign-In</button>
          </form>
        </div>
      </div>

      <div class="text-center mt-3">
        <a href="index.php" class="small text-secondary text-decoration-none">
          <i class="bi bi-arrow-left me-1"></i> Back to Sign In
        </a>
      </div>
    </div>
  </div>

</body>
</html>
