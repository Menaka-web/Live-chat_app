<?php
require_once __DIR__ . '/config.php';

$next = ($_GET['next'] ?? ($_POST['next'] ?? 'index')) === 'profile' ? 'profile.php' : 'index.php';
$csrfToken = csrf_token();
$error = '';
$statusInfo = null;
$isConfigured = is_sms_configured();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $action = (string)($_POST['action'] ?? 'save');

    if (!verify_csrf_token($csrf)) {
        $error = 'Security token expired. Please refresh and try again.';
    } elseif ($action === 'check_status') {
        $apiKey   = trim((string)($_POST['simgate_api_key'] ?? ''));
        $deviceId = trim((string)($_POST['simgate_device_id'] ?? ''));

        if ($apiKey === '') {
            $apiKey = SIMGATE_API_KEY;
        }
        if ($deviceId === '') {
            $deviceId = SIMGATE_DEVICE_ID;
        }

        try {
            $res = simgate_device_status($apiKey, $deviceId);
            if (!empty($res['ok'])) {
                $statusData = $res['data'] ?? [];
                $rawState = $statusData['connectionStatus'] ?? ($statusData['status'] ?? ($statusData['connected'] ?? ($statusData['online'] ?? null)));
                $label = is_bool($rawState) ? ($rawState ? 'Online' : 'Offline') : ucfirst((string)($rawState ?: 'Connected'));
                $statusInfo = ['ok' => true, 'message' => 'SimGate device status: ' . $label];
            } else {
                $statusInfo = ['ok' => false, 'message' => 'Status check failed: ' . ($res['message'] ?? 'Unknown error')];
            }
        } catch (Throwable $e) {
            $statusInfo = ['ok' => false, 'message' => $e->getMessage()];
        }
    } else {
        $apiKey   = trim((string)($_POST['simgate_api_key'] ?? ''));
        $deviceId = trim((string)($_POST['simgate_device_id'] ?? ''));

        if ($apiKey === '' && $isConfigured) {
            $apiKey = SIMGATE_API_KEY;
        }

        if ($apiKey === '' || $deviceId === '') {
            $error = 'Please enter both your SimGate API Key and Device ID.';
        } else {
            $saved = save_app_secrets([
                'sms_provider'      => 'simgate',
                'simgate_api_key'   => $apiKey,
                'simgate_device_id' => $deviceId,
            ]);

            if ($saved) {
                set_flash('success', 'SimGate SMS Gateway saved! Click "Send OTP" to receive real SMS via your Android device.');
                header('Location: ' . $next);
                exit;
            }
            $error = 'Could not save credentials to secrets file outside the web root.';
        }
    }
}

$deviceIdVal = (string)($_POST['simgate_device_id'] ?? SIMGATE_DEVICE_ID);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SimGate SMS Setup - Live Chat App</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body class="auth-page d-flex align-items-center justify-content-center min-vh-100 py-4 px-3">

  <div class="card border-0 shadow-lg rounded-4 w-100" style="max-width: 520px;">
    <div class="card-body p-4 p-sm-5">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <a href="<?= e($next) ?>" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold text-secondary">
          <i class="bi bi-arrow-left me-1"></i> Back
        </a>
        <span class="badge <?= $isConfigured ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary' ?> rounded-pill px-3 py-2">
          <?= $isConfigured ? 'SimGate Connected' : 'SimGate Setup' ?>
        </span>
      </div>

      <div class="text-center mb-4">
        <div class="brand-badge mx-auto mb-2">
          <i class="bi bi-phone-vibrate-fill"></i>
        </div>
        <h1 class="h4 fw-bold text-dark mb-1">Connect SimGate SMS OTP</h1>
        <p class="text-secondary small mb-0">Send real OTP SMS through your registered Android SIM device</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger small"><?= e($error) ?></div>
      <?php endif; ?>

      <?php if ($statusInfo !== null): ?>
        <div class="alert alert-<?= $statusInfo['ok'] ? 'success' : 'warning' ?> small">
          <i class="bi bi-<?= $statusInfo['ok'] ? 'check-circle-fill' : 'exclamation-triangle-fill' ?> me-1"></i>
          <?= e($statusInfo['message']) ?>
        </div>
      <?php endif; ?>

      <div class="alert alert-info small py-2 px-3 mb-3">
        <strong>From your SimGate Dashboard:</strong>
        <ol class="mb-0 ps-3 mt-1">
          <li>Open <a href="https://simgate.app/dashboard" target="_blank" rel="noopener" class="fw-semibold">simgate.app/dashboard</a> and ensure your Android device shows <strong>Online</strong>.</li>
          <li>Copy your <strong>API Key</strong> and <strong>Device ID</strong> below.</li>
          <li>Credentials are stored securely outside the web root in <code>C:\wamp64\secrets\chat_app.php</code>.</li>
        </ol>
      </div>

      <form method="post" action="sms-setup.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="next" value="<?= e($next === 'profile.php' ? 'profile' : 'index') ?>">

        <div class="mb-3">
          <label class="form-label small fw-semibold text-secondary">SimGate API Key</label>
          <input type="password" class="form-control" name="simgate_api_key"
                 placeholder="<?= $isConfigured ? 'Saved (leave blank to keep current key)' : 'Paste your SimGate x-api-key' ?>"
                 autocomplete="off" <?= $isConfigured ? '' : 'required' ?>>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold text-secondary">SimGate Device ID</label>
          <input type="text" class="form-control" name="simgate_device_id"
                 value="<?= e($deviceIdVal) ?>"
                 placeholder="e.g. android-xxxxxxxxxxxxxxxx" required>
        </div>

        <div class="d-grid gap-2">
          <button type="submit" name="action" value="save" class="btn btn-primary py-2 fw-semibold rounded-3">
            <i class="bi bi-check-circle-fill me-1"></i> Save SimGate &amp; Enable Real SMS
          </button>
          <button type="submit" name="action" value="check_status" class="btn btn-outline-secondary py-2 fw-semibold rounded-3">
            <i class="bi bi-broadcast me-1"></i> Check Live Device Status
          </button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
