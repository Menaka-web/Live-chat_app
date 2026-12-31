<?php
require_once __DIR__ . '/config.php';

if (!is_logged_in()) {
    set_flash('warning', 'Please log in to view your profile.');
    header("Location: index.php");
    exit;
}

$user = get_logged_in_user();
if (!$user) {
    header("Location: logout.php");
    exit;
}

$flash     = get_flash();
$csrfToken = csrf_token();
$avatar    = !empty($user['picture']) ? $user['picture'] : '';
$initial   = mb_strtoupper(mb_substr($user['name'], 0, 1));
$isGmail   = !empty($user['google_id']);
$hasEmail  = !empty($user['email']);
$isMobileVerified = !empty($user['mobile']) && (int)($user['mobile_verified'] ?? 0) === 1;
[$prefillCc, $prefillLocal] = split_mobile($user['mobile'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Edit Profile - <?= e($user['name']) ?></title>
  <!-- Bootstrap 5.3 CSS, Bootstrap Icons & Cropper.js CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.css">
  <link rel="stylesheet" href="style.css">
</head>
<body class="profile-page d-flex align-items-center justify-content-center min-vh-100 py-4 px-3">

  <div class="card border-0 shadow-lg rounded-4 w-100" style="max-width: 540px;">
    <div class="card-body p-4 p-sm-5">
      <!-- TOP NAVIGATION -->
      <div class="d-flex justify-content-between align-items-center mb-4">
        <a href="chat.php" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold text-primary">
          <i class="bi bi-arrow-left me-1"></i> Back to Chat
        </a>
        <a href="logout.php" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-semibold">
          <i class="bi bi-box-arrow-right me-1"></i> Logout
        </a>
      </div>

      <!-- FLASH MESSAGES -->
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show small" id="profileFlash" role="alert">
          <?= $flash['message'] ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <div id="dynamicAlert" class="alert alert-success small d-none" role="alert"></div>

      <div class="text-center mb-4">
        <h2 class="h4 fw-bold text-dark mb-1">My Profile</h2>
        <p class="text-secondary small mb-0">Manage your photo, display details, and verified mobile number</p>
      </div>

      <!-- AVATAR SECTION WITH CROP TRIGGER -->
      <div class="d-flex flex-column align-items-center mb-4">
        <div class="avatar-edit-wrap">
          <div class="avatar-preview-box" id="avatarPreviewBox">
            <?php if (!empty($avatar)): ?>
              <img id="userAvatarImg" src="<?= e($avatar) ?>" alt="<?= e($user['name']) ?>" referrerpolicy="no-referrer" onerror="this.style.display='none';document.getElementById('userAvatarInitial').style.display='flex';">
              <div id="userAvatarInitial" class="avatar-initial-large" style="display:none;"><?= e($initial) ?></div>
            <?php else: ?>
              <img id="userAvatarImg" src="" alt="" style="display:none;">
              <div id="userAvatarInitial" class="avatar-initial-large"><?= e($initial) ?></div>
            <?php endif; ?>
          </div>

          <button type="button" class="btn-camera-badge" id="choosePhotoBtn" title="Change & Crop Photo">
            <i class="bi bi-camera-fill"></i>
          </button>

          <input type="file" id="avatarFileInput" accept="image/png, image/jpeg, image/webp" class="d-none">
        </div>

        <div class="d-flex gap-3 align-items-center mt-1">
          <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" onclick="document.getElementById('avatarFileInput').click()">
            Upload &amp; Crop Photo
          </button>
          <?php if (!empty($avatar)): ?>
            <form method="post" action="update-profile.php" class="d-inline" onsubmit="return confirm('Remove your profile photo?');">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <input type="hidden" name="action" value="remove_avatar">
              <button type="submit" class="btn btn-link btn-sm p-0 text-danger text-decoration-none">Remove Photo</button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <!-- MOBILE NUMBER & OTP VERIFICATION CARD -->
      <div class="card bg-light border rounded-3 mb-4">
        <div class="card-body p-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <label for="profMobileInput" class="form-label small fw-bold text-dark mb-0">
              <i class="bi bi-phone-fill text-primary me-1"></i> Mobile Number
            </label>
            <span id="mobileVerifiedBadge" class="badge <?= $isMobileVerified ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' ?>">
              <?php if ($isMobileVerified): ?>
                <i class="bi bi-patch-check-fill me-1"></i>Verified
              <?php elseif (!empty($user['mobile'])): ?>
                <i class="bi bi-exclamation-circle me-1"></i>Unverified
              <?php else: ?>
                <i class="bi bi-plus-circle me-1"></i>Not Added
              <?php endif; ?>
            </span>
          </div>

          <div id="profileMobileAlert" class="alert small py-2 px-3 d-none mb-2"></div>

          <div class="input-group input-group-sm">
            <select class="form-select" id="profCountryCode" style="flex: 0 0 auto; width: auto; min-width: 92px;" aria-label="Country code">
              <?php
                $codes = ['+91' => 'IN +91', '+1' => 'US +1', '+44' => 'UK +44', '+971' => 'AE +971', '+61' => 'AU +61', '+65' => 'SG +65'];
                foreach ($codes as $codeVal => $codeLabel):
              ?>
                <option value="<?= e($codeVal) ?>" <?= $prefillCc === $codeVal ? 'selected' : '' ?>><?= e($codeLabel) ?></option>
              <?php endforeach; ?>
            </select>
            <input type="tel" class="form-control" id="profMobileInput" value="<?= e($prefillLocal) ?>" placeholder="Enter 10-digit mobile number" maxlength="15" inputmode="numeric">
            <button type="button" class="btn btn-primary fw-semibold" id="sendProfileOtpBtn">
              <?= $isMobileVerified ? 'Update &amp; Verify' : 'Verify via OTP' ?>
            </button>
          </div>
          <div class="form-text d-flex justify-content-between align-items-center flex-wrap gap-1" style="font-size: 0.75rem;">
            <span>Updating your mobile requires a 6-digit OTP verification.</span>
            <?php if (!is_sms_configured()): ?>
              <a href="sms-setup.php?next=profile" class="fw-semibold text-decoration-none">SimGate SMS Setup</a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- PROFILE DETAILS FORM -->
      <form method="post" action="update-profile.php" class="d-grid gap-3">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="action" value="update_info">

        <div>
          <label for="prof-name" class="form-label small fw-semibold text-secondary">Display Name</label>
          <input type="text" class="form-control" id="prof-name" name="name" value="<?= e($user['name']) ?>" maxlength="50" required>
        </div>

        <?php if ($hasEmail): ?>
          <div>
            <label for="prof-email" class="form-label small fw-semibold text-secondary d-flex align-items-center gap-2">
              <span>Email Address</span>
              <?php if ($isGmail): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle">
                  <i class="bi bi-check-circle-fill me-1"></i>Gmail Linked
                </span>
              <?php endif; ?>
            </label>
            <input type="email" class="form-control bg-light text-secondary" id="prof-email" value="<?= e($user['email']) ?>" readonly>
          </div>
        <?php endif; ?>

        <div>
          <label for="prof-bio" class="form-label small fw-semibold text-secondary">Status / Bio</label>
          <textarea class="form-control" id="prof-bio" name="bio" rows="2" maxlength="250" placeholder="Hey there! I am chatting on Chat App."><?= e($user['bio'] ?? '') ?></textarea>
        </div>

        <button type="submit" class="btn btn-primary py-2 fw-semibold rounded-3 mt-1">
          <i class="bi bi-check2-circle me-1"></i> Save Profile Details
        </button>
      </form>
    </div>
  </div>

  <!-- ========================================================
       MODAL 1: IMAGE CROPPER DIALOG
       ======================================================== -->
  <div class="crop-modal-overlay" id="cropModal">
    <div class="crop-modal-dialog">
      <div class="crop-modal-header">
        <h3 class="h6 fw-bold mb-0">Crop Your Profile Picture</h3>
        <button type="button" class="btn-close-modal" id="closeCropModalBtn">&times;</button>
      </div>

      <div class="crop-modal-body">
        <div class="crop-image-wrapper">
          <img id="imageToCrop" src="" alt="Picture to crop">
        </div>

        <div class="crop-sidebar">
          <span class="preview-label">Live Preview:</span>
          <div class="circular-preview" id="circularPreview"></div>

          <div class="crop-toolbar">
            <button type="button" class="btn-tool" id="btnZoomIn" title="Zoom In">+</button>
            <button type="button" class="btn-tool" id="btnZoomOut" title="Zoom Out">&minus;</button>
            <button type="button" class="btn-tool" id="btnRotateLeft" title="Rotate Left">&#8634;</button>
            <button type="button" class="btn-tool" id="btnRotateRight" title="Rotate Right">&#8635;</button>
            <button type="button" class="btn-tool" id="btnResetCrop" title="Reset">&#10226;</button>
          </div>
        </div>
      </div>

      <div class="crop-modal-footer">
        <button type="button" class="btn btn-light border" id="cancelCropBtn">Cancel</button>
        <button type="button" class="btn btn-primary fw-semibold" id="applyCropBtn">Crop &amp; Save Avatar</button>
      </div>
    </div>
  </div>

  <!-- ========================================================
       MODAL 2: BOOTSTRAP MOBILE OTP VERIFICATION MODAL
       ======================================================== -->
  <div class="modal fade" id="mobileOtpModal" tabindex="-1" aria-labelledby="mobileOtpModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow-lg rounded-4">
        <div class="modal-header border-bottom-0 pb-1">
          <h5 class="modal-title fw-bold fs-6" id="mobileOtpModalLabel">
            <i class="bi bi-shield-lock-fill text-primary me-1"></i> Verify Mobile Number
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body pt-2">
          <p class="small text-secondary mb-3">
            Enter the 6-digit OTP sent to <strong class="text-dark" id="profMaskedMobile"></strong>
          </p>

          <div id="profModalAlert" class="alert small py-2 px-3 d-none"></div>

          <div class="otp-input-group d-flex justify-content-between gap-2 mb-3" id="profOtpInputs">
            <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
            <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
            <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
            <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
            <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
            <input type="text" class="form-control otp-digit text-center fw-bold fs-5" maxlength="1" inputmode="numeric">
          </div>

          <div class="d-flex justify-content-between align-items-center small">
            <span class="text-muted" id="profOtpTimer"></span>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" id="resendProfOtpBtn" disabled>
              Resend OTP
            </button>
          </div>
        </div>

        <div class="modal-footer border-top-0 pt-0">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-primary fw-semibold" id="confirmProfOtpBtn">Verify &amp; Save Number</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap 5.3 JS, Cropper.js & Shared OTP Helper -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.js"></script>
  <script src="otp-helper.js"></script>

  <script>
    const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;

    // ================== IMAGE CROPPER LOGIC ==================
    const fileInput = document.getElementById('avatarFileInput');
    const choosePhotoBtn = document.getElementById('choosePhotoBtn');
    const cropModal = document.getElementById('cropModal');
    const imageToCrop = document.getElementById('imageToCrop');
    const closeCropModalBtn = document.getElementById('closeCropModalBtn');
    const cancelCropBtn = document.getElementById('cancelCropBtn');
    const applyCropBtn = document.getElementById('applyCropBtn');
    const userAvatarImg = document.getElementById('userAvatarImg');
    const userAvatarInitial = document.getElementById('userAvatarInitial');
    const dynamicAlert = document.getElementById('dynamicAlert');

    let cropper = null;

    choosePhotoBtn.addEventListener('click', () => fileInput.click());

    fileInput.addEventListener('change', (e) => {
      const files = e.target.files;
      if (!files || files.length === 0) return;

      const file = files[0];
      if (!file.type.startsWith('image/')) {
        alert('Please select a valid image file (JPG, PNG, WEBP).');
        return;
      }

      const reader = new FileReader();
      reader.onload = (event) => {
        imageToCrop.src = event.target.result;
        openCropModal();
      };
      reader.readAsDataURL(file);
    });

    function openCropModal() {
      cropModal.classList.add('is-open');
      if (cropper) cropper.destroy();

      cropper = new Cropper(imageToCrop, {
        aspectRatio: 1,
        viewMode: 1,
        dragMode: 'move',
        autoCropArea: 0.9,
        restore: false,
        guides: true,
        center: true,
        highlight: false,
        cropBoxMovable: true,
        cropBoxResizable: true,
        toggleDragModeOnDblclick: false,
        preview: '#circularPreview'
      });
    }

    function closeCropModal() {
      cropModal.classList.remove('is-open');
      if (cropper) {
        cropper.destroy();
        cropper = null;
      }
      fileInput.value = '';
    }

    closeCropModalBtn.addEventListener('click', closeCropModal);
    cancelCropBtn.addEventListener('click', closeCropModal);

    document.getElementById('btnZoomIn').addEventListener('click', () => cropper && cropper.zoom(0.1));
    document.getElementById('btnZoomOut').addEventListener('click', () => cropper && cropper.zoom(-0.1));
    document.getElementById('btnRotateLeft').addEventListener('click', () => cropper && cropper.rotate(-90));
    document.getElementById('btnRotateRight').addEventListener('click', () => cropper && cropper.rotate(90));
    document.getElementById('btnResetCrop').addEventListener('click', () => cropper && cropper.reset());

    applyCropBtn.addEventListener('click', async () => {
      if (!cropper) return;

      applyCropBtn.disabled = true;
      applyCropBtn.textContent = 'Saving...';

      const canvas = cropper.getCroppedCanvas({
        width: 400,
        height: 400,
        imageSmoothingEnabled: true,
        imageSmoothingQuality: 'high'
      });

      const croppedDataUrl = canvas.toDataURL('image/jpeg', 0.9);

      try {
        const formData = new URLSearchParams({
          csrf_token: CSRF_TOKEN,
          action: 'upload_avatar',
          image_data: croppedDataUrl
        });

        const response = await fetch('update-profile.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: formData.toString()
        });

        const result = await response.json();

        if (response.ok && result.status === 'success') {
          userAvatarImg.src = result.avatar_url;
          userAvatarImg.style.display = 'block';
          if (userAvatarInitial) userAvatarInitial.style.display = 'none';

          dynamicAlert.textContent = result.message;
          dynamicAlert.classList.remove('d-none');
          closeCropModal();
          window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
          alert(result.message || 'Error uploading cropped image.');
        }
      } catch (err) {
        console.error('Upload error:', err);
        alert('Connection error occurred while saving the avatar.');
      } finally {
        applyCropBtn.disabled = false;
        applyCropBtn.textContent = 'Crop & Save Avatar';
      }
    });

    // ================== MOBILE OTP VERIFICATION & UPDATE ==================
    const profCountryCode = document.getElementById('profCountryCode');
    const profMobileInput = document.getElementById('profMobileInput');
    const sendProfileOtpBtn = document.getElementById('sendProfileOtpBtn');
    const profileMobileAlert = document.getElementById('profileMobileAlert');
    const mobileVerifiedBadge = document.getElementById('mobileVerifiedBadge');

    const mobileOtpModalEl = document.getElementById('mobileOtpModal');
    const mobileOtpModal = new bootstrap.Modal(mobileOtpModalEl);
    const profMaskedMobile = document.getElementById('profMaskedMobile');
    const profModalAlert = document.getElementById('profModalAlert');
    const resendProfOtpBtn = document.getElementById('resendProfOtpBtn');
    const confirmProfOtpBtn = document.getElementById('confirmProfOtpBtn');

    const profOtpWidget = new OtpWidget({
      container: document.getElementById('profOtpInputs'),
      resendBtn: resendProfOtpBtn,
      timerLabel: document.getElementById('profOtpTimer'),
      onComplete: () => verifyProfileOtp()
    });

    function showInlineMobileAlert(type, msg) {
      profileMobileAlert.className = `alert alert-${type} small py-2 px-3 mb-2`;
      profileMobileAlert.textContent = msg;
      profileMobileAlert.classList.remove('d-none');
    }

    function showModalAlert(type, msg) {
      profModalAlert.className = `alert alert-${type} small py-2 px-3`;
      profModalAlert.textContent = msg;
      profModalAlert.classList.remove('d-none');
    }

    async function sendProfileOtp(isResend = false) {
      profileMobileAlert.classList.add('d-none');
      profModalAlert.classList.add('d-none');

      const rawNum = profMobileInput.value.replace(/\D/g, '');
      if (rawNum.length < 6) {
        showInlineMobileAlert('danger', 'Please enter a valid mobile number (7–12 digits).');
        profMobileInput.focus();
        return;
      }

      const btn = isResend ? resendProfOtpBtn : sendProfileOtpBtn;
      const prevText = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending...';

      try {
        const body = new URLSearchParams({
          csrf_token: CSRF_TOKEN,
          purpose: 'profile_update',
          country_code: profCountryCode.value,
          mobile_number: rawNum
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
          if (isResend) {
            showModalAlert('danger', data.message || 'Could not resend OTP.');
          } else {
            showInlineMobileAlert('danger', data.message || 'Could not send OTP.');
          }
          if (data.wait_secs) {
            profOtpWidget.startCooldown(data.wait_secs);
          }
          return;
        }

        profMaskedMobile.textContent = data.masked_mobile || data.mobile;
        showModalAlert('success', data.message || '6-digit OTP sent via SMS to your mobile.');

        if (!isResend) {
          mobileOtpModal.show();
        }
        setTimeout(() => profOtpWidget.clear(), 250);
        profOtpWidget.startCooldown(data.resend_cooldown || 30);
      } catch (err) {
        console.error(err);
        showInlineMobileAlert('danger', 'Network error while sending OTP.');
      } finally {
        if (!isResend) btn.disabled = false;
        btn.innerHTML = prevText;
      }
    }

    async function verifyProfileOtp() {
      profModalAlert.classList.add('d-none');
      const otp = profOtpWidget.getValue();
      if (otp.length !== 6) {
        showModalAlert('danger', 'Please enter all 6 digits.');
        return;
      }

      confirmProfOtpBtn.disabled = true;
      const prevHtml = confirmProfOtpBtn.innerHTML;
      confirmProfOtpBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Verifying...';

      try {
        const body = new URLSearchParams({
          csrf_token: CSRF_TOKEN,
          purpose: 'profile_update',
          country_code: profCountryCode.value,
          mobile_number: profMobileInput.value.replace(/\D/g, ''),
          otp: otp
        });

        const res = await fetch('verify-otp.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        });
        const data = await res.json();

        if (!res.ok || data.status !== 'success') {
          showModalAlert('danger', data.message || 'Invalid OTP.');
          return;
        }

        // Update UI badge & alert
        mobileVerifiedBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
        mobileVerifiedBadge.innerHTML = '<i class="bi bi-patch-check-fill me-1"></i>Verified';
        sendProfileOtpBtn.textContent = 'Update & Verify';

        profOtpWidget.stopCooldown();
        mobileOtpModal.hide();

        dynamicAlert.textContent = data.message || 'Mobile number verified and updated!';
        dynamicAlert.classList.remove('d-none');
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } catch (err) {
        console.error(err);
        showModalAlert('danger', 'Network error during verification.');
      } finally {
        confirmProfOtpBtn.disabled = false;
        confirmProfOtpBtn.innerHTML = prevHtml;
      }
    }

    sendProfileOtpBtn.addEventListener('click', () => sendProfileOtp(false));
    resendProfOtpBtn.addEventListener('click', () => sendProfileOtp(true));
    confirmProfOtpBtn.addEventListener('click', verifyProfileOtp);
    mobileOtpModalEl.addEventListener('hidden.bs.modal', () => {
      profOtpWidget.stopCooldown();
    });
  </script>
</body>
</html>
