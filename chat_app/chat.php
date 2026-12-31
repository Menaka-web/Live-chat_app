<?php
require_once __DIR__ . '/config.php';

if (!is_logged_in()) {
    set_flash('warning', 'Please log in via Google, Mobile OTP, or Email to enter the chat room.');
    header("Location: index.php");
    exit;
}

$currentUser = get_logged_in_user();
if (!$currentUser) {
    header("Location: logout.php");
    exit;
}

$userId   = (int)$currentUser['id'];
$username = $currentUser['name'];
$email    = $currentUser['email'] ?? '';
$mobile   = $currentUser['mobile'] ?? '';
$mobileVerified = (int)($currentUser['mobile_verified'] ?? 0) === 1;
$avatar   = !empty($currentUser['picture']) ? $currentUser['picture'] : ($_SESSION['avatar'] ?? '');
$initial  = mb_strtoupper(mb_substr($username, 0, 1));
$flash    = get_flash();

// Keep session synchronized
$_SESSION['username']        = $username;
$_SESSION['email']           = $email;
$_SESSION['mobile']          = $mobile;
$_SESSION['mobile_verified'] = $mobileVerified ? 1 : 0;
$_SESSION['avatar']          = $avatar;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Chat Room - <?= e($username) ?></title>
  <!-- Bootstrap 5.3 CSS & Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body class="chat-page d-flex align-items-center justify-content-center min-vh-100 p-0 p-sm-3">

  <div class="card chat-wrapper border-0 shadow-lg w-100 overflow-hidden">
    <!-- CHAT HEADER -->
    <header class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
      <a href="profile.php" class="user-info text-decoration-none d-flex align-items-center gap-2" title="Click to edit profile & verify mobile">
        <div class="user-avatar-wrap">
          <?php if (!empty($avatar)): ?>
            <img class="header-avatar" src="<?= e($avatar) ?>" alt="<?= e($username) ?>" referrerpolicy="no-referrer" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
            <div class="header-avatar-initial" style="display:none;"><?= e($initial) ?></div>
          <?php else: ?>
            <div class="header-avatar-initial"><?= e($initial) ?></div>
          <?php endif; ?>
        </div>
        <div class="user-details">
          <h2 class="h6 fw-bold text-dark mb-0"><?= e($username) ?></h2>
          <span class="user-email-badge d-flex align-items-center gap-1 text-secondary" style="font-size: 0.75rem;">
            <span class="online-dot"></span>
            <?php if (!empty($mobile) && $mobileVerified): ?>
              <span><?= e($mobile) ?></span>
              <i class="bi bi-patch-check-fill text-success" title="Verified Mobile"></i>
            <?php elseif (!empty($email)): ?>
              <span><?= e($email) ?></span>
            <?php else: ?>
              <span>Active now</span>
            <?php endif; ?>
          </span>
        </div>
      </a>

      <div class="d-flex align-items-center gap-2">
        <a href="profile.php" class="btn btn-sm btn-primary bg-primary-subtle text-primary border-0 rounded-pill px-3 fw-semibold" title="Edit Profile, Photo & Mobile">
          <i class="bi bi-person-circle me-1"></i><span class="d-none d-sm-inline">Profile</span>
        </a>
        <a href="logout.php" class="btn btn-sm btn-light text-secondary rounded-pill px-3 fw-semibold btn-logout-hover" title="Sign out of Chat">
          <form action="logout.php" method="POST" class="m-0">
  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
  <button type="submit" class="btn btn-sm btn-light text-secondary rounded-pill px-3 fw-semibold btn-logout-hover" title="Sign out of Chat">
    <i class="bi bi-box-arrow-right me-1"></i><span class="d-none d-sm-inline">Logout</span>
  </button>
</form>
        </a>
      </div>
    </header>

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show rounded-0 mb-0 py-2 px-3 small" role="alert">
        <?= $flash['message'] ?>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endif; ?>

    <!-- CHAT MESSAGES BODY -->
    <main class="chat-messages flex-grow-1" id="messagesContainer">
      <div class="welcome-box text-center m-auto p-4 text-secondary">
        <div class="fs-1 mb-2">💬</div>
        <h3 class="h5 fw-bold text-dark">Welcome to Live Chat Room!</h3>
        <p class="small mb-0">Send a message below to start chatting with anyone in the room.</p>
      </div>
    </main>

    <!-- CHAT INPUT AREA -->
    <footer class="card-footer bg-white border-top py-2 px-3">
      <form id="chatForm" class="d-flex align-items-center gap-2">
        <input
          type="text"
          id="messageInput"
          class="form-control rounded-pill bg-light px-3 py-2"
          placeholder="Type your message..."
          maxlength="800"
          autocomplete="off"
          required
          autofocus
        >
        <button type="submit" id="sendBtn" class="btn btn-primary rounded-pill px-4 py-2 fw-semibold d-flex align-items-center gap-1 flex-shrink-0" title="Send Message">
          <i class="bi bi-send-fill"></i>
          <span>Send</span>
        </button>
      </form>
    </footer>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const CURRENT_USER = {
      id: <?= json_encode((int)$userId) ?>,
      name: <?= json_encode($username) ?>,
      avatar: <?= json_encode($avatar) ?>
    };
  </script>
  <script src="script.js"></script>
</body>
</html>
