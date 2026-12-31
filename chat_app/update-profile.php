<?php
require_once __DIR__ . '/config.php';

if (!is_logged_in()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_avatar') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!verify_csrf_token($csrf)) {
        if (($_POST['action'] ?? '') === 'upload_avatar') {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Security token expired. Refresh and try again.']);
            exit;
        }
        set_flash('danger', 'Security token expired. Please try again.');
        header("Location: profile.php");
        exit;
    }
}

$userId = (int)$_SESSION['user_id'];
$currentUser = get_logged_in_user();

if (!is_dir(AVATAR_UPLOAD_DIR)) {
    @mkdir(AVATAR_UPLOAD_DIR, 0755, true);
}

// -------------------------------------------------------------
// 1. AJAX CROPPED AVATAR UPLOAD
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_avatar') {
    header('Content-Type: application/json; charset=utf-8');

    $imageData = $_POST['image_data'] ?? '';
    if (empty($imageData)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'No image data received.']);
        exit;
    }

    if (!preg_match('/^data:image\/(jpeg|png|webp|jpg);base64,/', $imageData, $matches)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid image format. Allowed: JPG, PNG, WEBP.']);
        exit;
    }

    $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
    $cleanData = preg_replace('/^data:image\/\w+;base64,/', '', $imageData);
    $decodedBinary = base64_decode($cleanData);

    if ($decodedBinary === false) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Failed to decode image data.']);
        exit;
    }

    if (strlen($decodedBinary) > 5 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Image size exceeds 5MB limit.']);
        exit;
    }

    $img = @imagecreatefromstring($decodedBinary);
    if (!$img) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Corrupt or unreadable image.']);
        exit;
    }

    $fileName = 'avatar_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = AVATAR_UPLOAD_DIR . $fileName;
    $relativeUrl = AVATAR_UPLOAD_URL . $fileName;

    if (file_put_contents($targetPath, $decodedBinary) === false) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Failed to save avatar image to disk.']);
        imagedestroy($img);
        exit;
    }

    imagedestroy($img);

    if (!empty($currentUser['picture']) && str_starts_with($currentUser['picture'], AVATAR_UPLOAD_URL)) {
        $oldPath = __DIR__ . '/' . $currentUser['picture'];
        if (file_exists($oldPath)) {
            @unlink($oldPath);
        }
    }

    try {
        $stmt = $pdo->prepare("UPDATE users SET picture = ? WHERE id = ?");
        $stmt->execute([$relativeUrl, $userId]);
        $_SESSION['avatar'] = $relativeUrl;

        echo json_encode([
            'status'     => 'success',
            'message'    => 'Profile photo cropped and updated successfully!',
            'avatar_url' => $relativeUrl . '?t=' . time()
        ]);
        exit;
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
        exit;
    }
}

// -------------------------------------------------------------
// 2. REMOVE AVATAR
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove_avatar') {
    if (!empty($currentUser['picture']) && str_starts_with($currentUser['picture'], AVATAR_UPLOAD_URL)) {
        $oldPath = __DIR__ . '/' . $currentUser['picture'];
        if (file_exists($oldPath)) {
            @unlink($oldPath);
        }
    }

    $pdo->prepare("UPDATE users SET picture = NULL WHERE id = ?")->execute([$userId]);
    $_SESSION['avatar'] = '';

    set_flash('success', 'Profile photo removed.');
    header("Location: profile.php");
    exit;
}

// -------------------------------------------------------------
// 3. UPDATE PROFILE INFO (NAME & BIO)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_info') {
    $name = trim($_POST['name'] ?? '');
    $bio  = trim($_POST['bio'] ?? '');

    if ($name === '' || mb_strlen($name) > 50) {
        set_flash('danger', 'Name must be between 1 and 50 characters.');
        header("Location: profile.php");
        exit;
    }

    if (mb_strlen($bio) > 250) {
        set_flash('danger', 'Bio cannot exceed 250 characters.');
        header("Location: profile.php");
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE users SET name = ?, bio = ? WHERE id = ?");
        $stmt->execute([$name, $bio, $userId]);

        $_SESSION['username'] = $name;
        set_flash('success', 'Profile details updated successfully!');
        header("Location: profile.php");
        exit;
    } catch (PDOException $e) {
        set_flash('danger', 'Error updating profile: ' . $e->getMessage());
        header("Location: profile.php");
        exit;
    }
}

header("Location: profile.php");
exit;
