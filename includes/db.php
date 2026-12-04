<?php
/* ============================================================================
 * includes/db.php — PDO connection (returns the PDO instance)
 * Credentials come from includes/config.php (env vars / config.local.php).
 * ========================================================================== */
require_once __DIR__ . '/config.php';

if (!isset($GLOBALS['__sems_pdo']) || !($GLOBALS['__sems_pdo'] instanceof PDO)) {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;port=%d;charset=utf8mb4',
        sems_config('db_host'),
        sems_config('db_name'),
        (int) sems_config('db_port')
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $GLOBALS['__sems_pdo'] = new PDO($dsn, sems_config('db_user'), sems_config('db_pass'), $options);
    } catch (PDOException $e) {
        // Never expose connection details (host, user, driver message) to visitors.
        error_log('[SEMS] Database connection failed: ' . $e->getMessage());
        http_response_code(503);
        if (sems_config('debug')) {
            die('Connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
        die('The service is temporarily unavailable. Please try again later.');
    }
}

$pdo = $GLOBALS['__sems_pdo'];
return $pdo;
