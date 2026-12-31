<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(403);
    echo json_encode([]);
    exit;
}

$lastId = (int)($_GET['last_id'] ?? 0);

try {
    if ($lastId === 0) {
        // Initial load: get last 60 messages in ascending order
        $stmt = $pdo->query("SELECT * FROM (
            SELECT id, user_id, username, avatar, message, 
                   DATE_FORMAT(created_at, '%h:%i %p') AS time,
                   DATE_FORMAT(created_at, '%b %d') AS date
            FROM messages 
            ORDER BY id DESC 
            LIMIT 60
        ) t ORDER BY id ASC");
    } else {
        // Incremental poll: fetch messages with id > lastId
        $stmt = $pdo->prepare("
            SELECT id, user_id, username, avatar, message, 
                   DATE_FORMAT(created_at, '%h:%i %p') AS time,
                   DATE_FORMAT(created_at, '%b %d') AS date
            FROM messages 
            WHERE id > ? 
            ORDER BY id ASC
        ");
        $stmt->execute([$lastId]);
    }

    $messages = $stmt->fetchAll();
    echo json_encode($messages);
} catch (PDOException $e) {
    error_log('fetch messages error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not load messages.']);
}
