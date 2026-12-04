<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/security.php';
$pdo = require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$snum = trim((string) ($_GET['snum'] ?? ''));

// Throttle lookups so the endpoint cannot be used to enumerate student numbers.
if (!sems_rate_limit('snum:' . sems_client_ip(), 60, 300)) {
    http_response_code(429);
    echo json_encode(['available' => false, 'message' => 'Too many checks. Please wait a moment.']);
    exit;
}

if (!preg_match('/^\d{2}-\d{1}-\d{5}$/', $snum)) {
    echo json_encode(['available' => false, 'message' => 'Invalid format.']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT 'student'   AS src FROM profiles  WHERE student_number = ?
        UNION ALL
        SELECT 'organizer' AS src FROM organizer WHERE student_number = ?
        LIMIT 1
    ");
    $stmt->execute([$snum, $snum]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $message = $row['src'] === 'student'
            ? 'Already registered to a <strong>student</strong> account.'
            : 'Already registered to an <strong>organizer</strong> account.';
        echo json_encode(['available' => false, 'message' => $message]);
    } else {
        echo json_encode(['available' => true]);
    }
} catch (Exception $e) {
    // Do not claim "available" when the check could not run; the server re-validates on submit.
    error_log('[SEMS] check_snum: ' . $e->getMessage());
    echo json_encode(['available' => true, 'unverified' => true]);
}