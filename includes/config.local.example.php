<?php
/* ============================================================================
 * Copy this file to includes/config.local.php and fill in real values.
 * config.local.php is listed in .gitignore and must never be committed.
 * ========================================================================== */
return [
    'db_host'      => 'localhost',
    'db_port'      => 3306,
    'db_name'      => 'sems',
    'db_user'      => 'root',
    'db_pass'      => '',

    // Long random string. Anyone who knows it can create an ADMIN account
    // from the public registration page. Leave empty to disable admin
    // self-registration entirely (recommended once your admins exist).
    'admin_secret' => '',

    'debug'        => false,
    'session_idle' => 14400,
];
