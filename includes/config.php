<?php
/* ============================================================================
 * includes/config.php — central configuration for SEMS
 *
 * Values are read, in order of priority, from:
 *   1. includes/config.local.php  (NOT committed — copy config.local.example.php)
 *   2. Environment variables       (SEMS_DB_HOST, SEMS_DB_NAME, SEMS_DB_USER,
 *                                   SEMS_DB_PASS, SEMS_DB_PORT,
 *                                   SEMS_ADMIN_SECRET, SEMS_DEBUG)
 *   3. The defaults below          (XAMPP-style local development)
 *
 * Secrets (DB password, admin registration key) must never be hard-coded in
 * files that are committed to git.
 * ========================================================================== */

if (!function_exists('sems_config')) {
    function sems_config(?string $key = null)
    {
        static $cfg = null;

        if ($cfg === null) {
            $env = static function (string $name, $default) {
                $v = getenv($name);
                return ($v === false || $v === '') ? $default : $v;
            };

            $cfg = [
                'db_host'      => $env('SEMS_DB_HOST', 'localhost'),
                'db_port'      => (int) $env('SEMS_DB_PORT', 3306),
                'db_name'      => $env('SEMS_DB_NAME', 'sems'),
                'db_user'      => $env('SEMS_DB_USER', 'root'),
                'db_pass'      => $env('SEMS_DB_PASS', ''),
                // Secret key required to self-register an admin account.
                // Empty = admin self-registration is DISABLED.
                'admin_secret' => $env('SEMS_ADMIN_SECRET', ''),
                // Show raw error details (never enable in production).
                'debug'        => $env('SEMS_DEBUG', '0') === '1',
                // Idle session timeout in seconds (default 4 hours).
                'session_idle' => (int) $env('SEMS_SESSION_IDLE', 14400),
            ];

            $local = __DIR__ . '/config.local.php';
            if (is_file($local)) {
                $override = require $local;
                if (is_array($override)) {
                    $cfg = array_merge($cfg, $override);
                }
            }
        }

        return $key === null ? $cfg : ($cfg[$key] ?? null);
    }
}

return sems_config();
