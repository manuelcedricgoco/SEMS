<?php
/* =============================================================================
 * includes/notifications_read.php
 * Marks one or all notifications as read for the logged-in student.
 * Called via fetch() POST from all student pages.
 * ============================================================================= */
require_once __DIR__ . '/security.php';
$pdo = require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit();
}

$uid = (int) $_SESSION['user_id'];

try {
    if (!empty($_POST['mark_all'])) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")
            ->execute([$uid]);
    } elseif (!empty($_POST['notif_id'])) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE notif_id = ? AND user_id = ?")
            ->execute([(int) $_POST['notif_id'], $uid]);
    } else {
        echo json_encode(['ok' => false, 'error' => 'No action specified']);
        exit();
    }

    echo json_encode(['ok' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error']);
}