<?php
require_once __DIR__ . '/config.php';

// Redirect if already logged in
if (is_logged_in()) {
    header("Location: chat.php");
    exit;
}

$activeMethod = 'mobile'; // 'mobile' | 'email'
$emailSubTab = 'login';   // 'login' | 'register'
$error = '';
$success = '';

// Handle Email/Password Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($csrf)) {
        $error = 'Security token expired. Please try again.';
    } elseif ($action === 'login') {
        $activeMethod = 'email';
        $emailSubTab = 'login';
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Please fill in both email and password.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && !empty($user['password']) && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id']         = $user['id'];
                $_SESSION['username']        = $user['name'];
                $_SESSION['email']           = $user['email'];
                $_SESSION['mobile']          = $user['mobile'] ?? '';
                $_SESSION['mobile_verified'] = (int)($user['mobile_verified'] ?? 0);
                $_SESSION['avatar']          = $user['picture'] ?? '';

                $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
                header("Location: chat.php");
                exit;
            } elseif ($user && empty($user['password']) && !empty($user['google_id'])) {
                $error = 'This account was registered using Gmail. Please click "Continue with Google / Gmail" above.';
            } else {
                $error = 'Invalid email or password.';
            }
        }

    } elseif ($action === 'register') {
        $activeMethod = 'email';
        $emailSubTab = 'register';
        $name     = trim($_POST['name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        if (empty($name) || empty($email) || empty($password)) {
            $error = 'All fields are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = 'This email is already registered. Please log in or use Gmail Sign-In.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, last_login) VALUES (?, ?, ?, NOW())");
                $stmt->execute([$name, $email, $hash]);

                $newId = (int)$pdo->lastInsertId();
                session_regenerate_id(true);
                $_SESSION['user_id']         = $newId;
                $_SESSION['username']        = $name;
                $_SESSION['email']           = $email;
                $_SESSION['mobile']          = '';
                $_SESSION['mobile_verified'] = 0;
                $_SESSION['avatar']          = '';

                set_flash('success', "Registration successful! Welcome, {$name}.");
                header("Location: chat.php");
                exit;
            }
        }
    }
}

$flash = get_flash();
$csrfToken = csrf_token();
$googleConfigured = (GOOGLE_CLIENT_ID !== 'YOUR_GOOGLE_CLIENT_ID.apps.googleusercontent.com' && !empty(GOOGLE_CLIENT_ID));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Chat App - Sign In & Registration</title>
  <!-- Bootstrap 5.3 CSS & Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body class="auth-page d-flex align-items-center justify-content-center min-vh-100 py-4 px-3">

  <div class="card auth-card border-0 shadow-lg rounded-4 w-100" style="max-width: 460px;">
    <div class="card-body p-4 p-sm-5">
      <!-- Brand Header -->
      <div class="text-center mb-4">
        <div class="brand-badge mx-auto mb-2">
          <i class="bi bi-chat-dots-fill"></i>
        </div>
        <h1 class="h4 fw-bold text-dark mb-1">Live Chat App</h1>
        <p class="text-secondary small mb-0">Sign in or register in seconds</p>
      </div>

      <!-- Flash / Server Alerts -->
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show small" role="alert">
          <?= $flash['message'] ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show small" role="alert">
          <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($error) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <!-- Dynamic JS Alert for Mobile OTP -->
      <div id="otpFeedbackAlert" class="alert small d-none" role="alert"></div>

      <!-- PRIMARY: GOOGLE / GMAIL 1-CLICK SIGN-IN -->
      <div class="d-grid gap-2 mb-3">
        <a href="google-login.php" class="btn btn-outline-secondary google-btn d-flex align-items-center justify-content-center gap-2 py-2 rounded-pill fw-semibold" id="googleLoginBtn">
          <svg class="google-icon" viewBox="0 0 24 24" width="20" height="20">
            <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/>
            <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.1-6.72-4.93H1.25v3.15C3.26 21.36 7.33 24 12 24z"/>
            <path fill="#FBBC05" d="M5.28 14.27c-.25-.72-.38-1.49-.38-2.27s.13-1.55.38-2.27V6.58H1.25C.45 8.18 0 9.99 0 12s.45 3.82 1.25 5.42l4.03-3.15z"/>
            <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.33 0 3.26 2.64 1.25 6.58l4.03 3.15c.95-2.83 3.6-4.98 6.72-4.98z"/>
          </svg>
          <span>Continue with Google / Gmail</span>
        </a>
        <?php if (!$googleConfigured): ?>
          <div class="text-center text-muted" style="font-size: 0.75rem;">
            <i class="bi bi-lightning-charge-fill text-warning"></i> Supports Google OAuth &amp; Instant Gmail Sandbox
          </div>
        <?php endif; ?>
      </div>

      <div class="divider my-3">
        <span>OR CONTINUE WITH</span>
      </div>

      <!-- AUTH METHOD PILLS: MOBILE OTP vs EMAIL -->
      <ul class="nav nav-pills nav-fill bg-light p-1 rounded-3 mb-3" id="authMethodTabs" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link <?= $activeMethod === 'mobile' ? 'active' : '' ?> rounded-2 fw-semibold small py-2"
                  id="mobile-tab" data-bs-toggle="pill" data-bs-target="#mobile-pane" type="button" role="tab">
            <i class="bi bi-phone-fill me-1"></i> Mobile OTP
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link <?= $activeMethod === 'email' ? 'active' : '' ?> rounded-2 fw-semibold small py-2"
                  id="email-tab" data-bs-toggle="pill" data-bs-target="#email-pane" type="button" role="tab">
            <i class="bi bi-envelope-fill me-1"></i> Email &amp; Password
          </button>
        </li>
      </ul>

      <div class="tab-content" id="authMethodContent">
        <!-- ================= PANE 1: MOBILE NUMBER + OTP ================= -->
        <div class="tab-pane fade <?= $activeMethod === 'mobile' ? 'show active' : '' ?>" id="mobile-pane" role="tabpanel">
          <!-- Step 1: Enter Username & Mobile Number -->
          <div id="mobileStep1">
            <div class="mb-3">
              <label for="authStep1Name" class="form-label small fw-semibold text-secondary">Username</label>
              <input type="text" class="form-control" id="authStep1Name" placeholder="Enter your username" maxlength="50" autocomplete="username">
              <div class="form-text">Used for new accounts (existing users can leave this blank).</div>
            </div>

            <div class="mb-3">
              <label for="authMobileInput" class="form-label small fw-semibold text-secondary">Mobile Number</label>
              <div class="input-group">
                <select class="form-select" id="authCountryCode" style="flex: 0 0 auto; width: auto; min-width: 96px;" aria-label="Country code">
                  <option value="+91" selected>IN +91</option>
                  <option value="+1">US +1</option>
                  <option value="+44">UK +44</option>
                  <option value="+971">AE +971</option>
                  <option value="+61">AU +61</option>
                  <option value="+65">SG +65</option>
                </select>
                <input type="tel" class="form-control" id="authMobileInput" placeholder="Enter 10-digit mobile number" maxlength="15" inputmode="numeric" autocomplete="tel-national">
              </div>
              <div class="form-text">We'll send a 6-digit OTP to log you in or register automatically.</div>
            </div>

            <div class="d-grid">
              <button type="button" class="btn btn-primary py-2 fw-semibold rounded-3" id="sendAuthOtpBtn">
                <i class="bi bi-send-fill me-1"></i> Send OTP
              </button>
            </div>

            <?php if (!is_sms_configured()): ?>
              <div class="text-center mt-2">
                <a href="sms-setup.php?next=index" class="small fw-semibold text-decoration-none">
                  <i class="bi bi-gear-fill me-1"></i> SimGate SMS Setup
                </a>
              </div>
            <?php endif; ?>
          </div>

          <!-- Step 2: Verify 6-Digit OTP -->
          <div id="mobileStep2" class="d-none">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="small text-secondary">
                OTP sent to <strong class="text-dark" id="authMaskedMobile"></strong>
              </span>
              <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="changeMobileBtn">
                Change
              </button>
            </div>

            <!-- New User Name Input (shown only if mobile is not yet registered) -->
            <div id="authNewUserWrap" class="mb-3 d-none">
              <label for="authFullName" class="form-label small fw-semibold text-primary">
                <i class="bi bi-person-plus-fill me-1"></i> New Number! Enter Your Username to Register
              </label>
              <input type="text" class="form-control" id="authFullName" placeholder="e.g. Rahul Sharma" maxlength="50" autocomplete="username">
            </div>

            <!-- 6-digit OTP Input Group -->
            <div class="mb-3">
              <label class="form-label small fw-semibold text-secondary">Enter 6-Digit OTP</label>
              <div class="otp-input-group d-flex justify-content-between gap-2" id="authOtpInputs">
                <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
                <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
                <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
                <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
                <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
                <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
              </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-3 small">
              <span class="text-muted" id="authOtpTimer"></span>
              <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" id="resendAuthOtpBtn" disabled>
                Resend OTP
              </button>
            </div>

            <div class="d-grid">
              <button type="button" class="btn btn-primary py-2 fw-semibold rounded-3" id="verifyAuthOtpBtn">
                <i class="bi bi-shield-check me-1"></i> Verify &amp; Continue
              </button>
            </div>
          </div>
        </div>

        <!-- ================= PANE 2: EMAIL & PASSWORD ================= -->
        <div class="tab-pane fade <?= $activeMethod === 'email' ? 'show active' : '' ?>" id="email-pane" role="tabpanel">
          <div class="btn-group w-100 mb-3" role="group" aria-label="Email auth mode">
            <button type="button" class="btn btn-sm <?= $emailSubTab === 'login' ? 'btn-dark' : 'btn-outline-secondary' ?>" id="emailModeLoginBtn" onclick="switchEmailMode('login')">Log In</button>
            <button type="button" class="btn btn-sm <?= $emailSubTab === 'register' ? 'btn-dark' : 'btn-outline-secondary' ?>" id="emailModeRegisterBtn" onclick="switchEmailMode('register')">Register</button>
          </div>

          <!-- Email Login Form -->
          <form method="post" action="index.php" class="<?= $emailSubTab === 'login' ? '' : 'd-none' ?>" id="loginForm">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="action" value="login">
            <div class="mb-3">
              <label for="login-email" class="form-label small fw-semibold text-secondary">Email Address</label>
              <input type="email" class="form-control" id="login-email" name="email" placeholder="name@example.com" required autocomplete="email">
            </div>
            <div class="mb-3">
              <label for="login-password" class="form-label small fw-semibold text-secondary">Password</label>
              <input type="password" class="form-control" id="login-password" name="password" placeholder="••••••••" required autocomplete="current-password">
            </div>
            <div class="d-grid">
              <button type="submit" class="btn btn-primary py-2 fw-semibold rounded-3">Log In to Chat</button>
            </div>
          </form>

          <!-- Email Registration Form -->
          <form method="post" action="index.php" class="<?= $emailSubTab === 'register' ? '' : 'd-none' ?>" id="registerForm">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="action" value="register">
            <div class="mb-2">
              <label for="reg-name" class="form-label small fw-semibold text-secondary">Full Name</label>
              <input type="text" class="form-control" id="reg-name" name="name" placeholder="John Doe" maxlength="50" required>
            </div>
            <div class="mb-2">
              <label for="reg-email" class="form-label small fw-semibold text-secondary">Email Address</label>
              <input type="email" class="form-control" id="reg-email" name="email" placeholder="name@example.com" required autocomplete="email">
            </div>
            <div class="mb-2">
              <label for="reg-password" class="form-label small fw-semibold text-secondary">Password (min 6 chars)</label>
              <input type="password" class="form-control" id="reg-password" name="password" placeholder="••••••••" minlength="6" required autocomplete="new-password">
            </div>
            <div class="mb-3">
              <label for="reg-confirm" class="form-label small fw-semibold text-secondary">Confirm Password</label>
              <input type="password" class="form-control" id="reg-confirm" name="confirm_password" placeholder="••••••••" minlength="6" required autocomplete="new-password">
            </div>
            <div class="d-grid">
              <button type="submit" class="btn btn-dark py-2 fw-semibold rounded-3">Create Account</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap 5.3 JS + Shared OTP Helper -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="otp-helper.js"></script>
  <script>
    const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;

    function switchEmailMode(mode) {
      const isLogin = mode === 'login';
      document.getElementById('loginForm').classList.toggle('d-none', !isLogin);
      document.getElementById('registerForm').classList.toggle('d-none', isLogin);
      document.getElementById('emailModeLoginBtn').className = 'btn btn-sm ' + (isLogin ? 'btn-dark' : 'btn-outline-secondary');
      document.getElementById('emailModeRegisterBtn').className = 'btn btn-sm ' + (!isLogin ? 'btn-dark' : 'btn-outline-secondary');
    }

    // Mobile OTP Elements
    const otpFeedbackAlert = document.getElementById('otpFeedbackAlert');
    const step1 = document.getElementById('mobileStep1');
    const step2 = document.getElementById('mobileStep2');
    const countryCodeEl = document.getElementById('authCountryCode');
    const mobileInputEl = document.getElementById('authMobileInput');
    const sendOtpBtn = document.getElementById('sendAuthOtpBtn');
    const resendOtpBtn = document.getElementById('resendAuthOtpBtn');
    const verifyOtpBtn = document.getElementById('verifyAuthOtpBtn');
    const changeMobileBtn = document.getElementById('changeMobileBtn');
    const maskedMobileEl = document.getElementById('authMaskedMobile');
    const newUserWrap = document.getElementById('authNewUserWrap');
    const step1NameInput = document.getElementById('authStep1Name');
    const fullNameInput = document.getElementById('authFullName');

    let isExistingUser = true;

    const authOtpWidget = new OtpWidget({
      container: document.getElementById('authOtpInputs'),
      resendBtn: resendOtpBtn,
      timerLabel: document.getElementById('authOtpTimer'),
      onComplete: () => {
        if (isExistingUser || fullNameInput.value.trim().length >= 2) {
          submitOtpVerification();
        }
      }
    });

    function showOtpAlert(type, msg) {
      otpFeedbackAlert.className = `alert alert-${type} small`;
      otpFeedbackAlert.textContent = msg;
      otpFeedbackAlert.classList.remove('d-none');
    }

    function hideOtpAlert() {
      otpFeedbackAlert.classList.add('d-none');
    }

    async function requestAuthOtp(isResend = false) {
      hideOtpAlert();
      const rawNumber = mobileInputEl.value.replace(/\D/g, '');
      if (rawNumber.length < 6) {
        showOtpAlert('danger', 'Please enter a valid mobile number.');
        mobileInputEl.focus();
        return;
      }

      const targetBtn = isResend ? resendOtpBtn : sendOtpBtn;
      const originalText = targetBtn.innerHTML;
      targetBtn.disabled = true;
      targetBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending...';

      try {
        const body = new URLSearchParams({
          csrf_token: CSRF_TOKEN,
          purpose: 'auth',
          country_code: countryCodeEl.value,
          mobile_number: rawNumber
        });

        const res = await fetch('send-otp.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        });
        const data = await res.json();

        if (!res.ok || data.status !== 'success') {
          if (data.status === 'setup_required' && data.setup_url) {
            window.location.href = data.setup_url;
            return;
          }
          showOtpAlert('danger', data.message || 'Could not send OTP.');
          if (data.wait_secs) {
            authOtpWidget.startCooldown(data.wait_secs);
          }
          return;
        }

        isExistingUser = Boolean(data.is_existing_user);
        maskedMobileEl.textContent = data.masked_mobile || data.mobile;
        const enteredName = step1NameInput.value.trim();
        if (enteredName !== '') {
          fullNameInput.value = enteredName;
        }
        newUserWrap.classList.toggle('d-none', isExistingUser);

        showOtpAlert('success', data.message || '6-digit OTP sent via SMS to your mobile.');

        step1.classList.add('d-none');
        step2.classList.remove('d-none');
        authOtpWidget.clear();
        authOtpWidget.startCooldown(data.resend_cooldown || 30);

        if (!isExistingUser && fullNameInput.value.trim().length < 2) {
          fullNameInput.focus();
        }
      } catch (err) {
        console.error(err);
        showOtpAlert('danger', 'Network error while sending OTP.');
      } finally {
        if (!isResend) targetBtn.disabled = false;
        targetBtn.innerHTML = originalText;
      }
    }

    async function submitOtpVerification() {
      hideOtpAlert();
      const otp = authOtpWidget.getValue();
      if (otp.length !== 6) {
        showOtpAlert('danger', 'Please enter all 6 digits of the OTP.');
        return;
      }

      const name = (fullNameInput.value.trim() || step1NameInput.value.trim());
      if (!isExistingUser && name.length < 2) {
        showOtpAlert('warning', 'Please enter your username to finish registering.');
        fullNameInput.focus();
        return;
      }

      verifyOtpBtn.disabled = true;
      const prevHtml = verifyOtpBtn.innerHTML;
      verifyOtpBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Verifying...';

      try {
        const body = new URLSearchParams({
          csrf_token: CSRF_TOKEN,
          purpose: 'auth',
          country_code: countryCodeEl.value,
          mobile_number: mobileInputEl.value.replace(/\D/g, ''),
          otp: otp,
          name: name
        });

        const res = await fetch('verify-otp.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        });
        const data = await res.json();

        if (res.ok && data.status === 'success') {
          showOtpAlert('success', data.message || 'Verified! Redirecting...');
          window.location.href = data.redirect || 'chat.php';
          return;
        }

        if (data.status === 'need_name') {
          isExistingUser = false;
          newUserWrap.classList.remove('d-none');
          fullNameInput.focus();
        }
        showOtpAlert('danger', data.message || 'OTP verification failed.');
      } catch (err) {
        console.error(err);
        showOtpAlert('danger', 'Network error during verification.');
      } finally {
        verifyOtpBtn.disabled = false;
        verifyOtpBtn.innerHTML = prevHtml;
      }
    }

    sendOtpBtn.addEventListener('click', () => requestAuthOtp(false));
    resendOtpBtn.addEventListener('click', () => requestAuthOtp(true));
    verifyOtpBtn.addEventListener('click', submitOtpVerification);
    changeMobileBtn.addEventListener('click', () => {
      hideOtpAlert();
      authOtpWidget.stopCooldown();
      step2.classList.add('d-none');
      step1.classList.remove('d-none');
      mobileInputEl.focus();
    });
    mobileInputEl.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        requestAuthOtp(false);
      }
    });
  </script>
</body>
</html>
