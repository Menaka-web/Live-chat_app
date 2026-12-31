<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['error' => 'Security token expired. Refresh the page and try again.']);
    exit;
}

$message = trim($_POST['message'] ?? '');
if ($message === '' || mb_strlen($message) > 800) {
    http_response_code(400);
    echo json_encode(['error' => 'Message cannot be empty or exceed 800 characters.']);
    exit;
}

$currentUser = get_logged_in_user();
if (!$currentUser) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

try {
    $stmt = $pdo->prepare("INSERT INTO messages (user_id, username, avatar, message) VALUES (?, ?, ?, ?)");
    $stmt->execute([
        (int)$currentUser['id'],
        $currentUser['name'],
        $currentUser['picture'] ?? '',
        $message
    ]);

    echo json_encode([
        'status' => 'success',
        'id'     => (int)$pdo->lastInsertId()
    ]);
} catch (PDOException $e) {
    error_log('send message error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Failed to save message. Please try again.']);
}
