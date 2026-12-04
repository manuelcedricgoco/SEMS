<?php
/* ============================================================================
 * includes/security.php — shared security bootstrap for every SEMS entry point
 *
 * Include this INSTEAD of calling session_start() directly:
 *     require_once __DIR__ . '/../includes/security.php';
 *
 * What it does:
 *   1. Hardened session cookie (HttpOnly, SameSite=Lax, Secure on HTTPS,
 *      strict mode) + idle timeout.
 *   2. Baseline security headers (nosniff, clickjacking, referrer, permissions).
 *   3. CSRF defence for every state-changing request: the request's Origin /
 *      Referer must match this host. Combined with SameSite=Lax cookies this
 *      blocks cross-site form posts and fetches without touching every form.
 *   4. Small helpers used across the app (escaping, upload validation,
 *      rate limiting, generic error replies).
 *
 * NOTE: do not require db.php from here — pages use
 *       `$pdo = require_once '../includes/db.php';` and a second require_once
 *       would return `true` instead of the PDO object.
 * ========================================================================== */

require_once __DIR__ . '/config.php';

/* ── 1. Session ──────────────────────────────────────────────────────────── */
if (!function_exists('sems_is_https')) {
    function sems_is_https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
    }
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => sems_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Idle timeout: silently end stale authenticated sessions.
if (!empty($_SESSION['user_id'])) {
    $idle = (int) sems_config('session_idle');
    $last = (int) ($_SESSION['__last_activity'] ?? 0);
    if ($idle > 0 && $last > 0 && (time() - $last) > $idle) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['__last_activity'] = time();
}

/* ── 2. Security headers ─────────────────────────────────────────────────── */
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // Camera is needed by the organizer QR scanner / face check (same origin only).
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()');
    header_remove('X-Powered-By');
}

/* ── 3. Same-origin check for state-changing requests (CSRF) ─────────────── */
if (!function_exists('sems_request_is_same_origin')) {
    function sems_request_is_same_origin(): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') return true;

        $source = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($source === '' || $source === 'null') {
            $source = $_SERVER['HTTP_REFERER'] ?? '';
        }
        // No Origin/Referer at all → not a browser-initiated cross-site request
        // (browsers always attach Origin to cross-origin POSTs).
        if ($source === '') return true;

        $parts = parse_url($source);
        if (empty($parts['host'])) return false;

        $srcHost = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        // Compare with and without default ports.
        $strip = static fn(string $h) => preg_replace('/:(80|443)$/', '', $h);
        return $strip($srcHost) === $strip($host);
    }
}

$__method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($__method, ['GET', 'HEAD', 'OPTIONS'], true) && !sems_request_is_same_origin()) {
    http_response_code(403);
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if (stripos($accept, 'application/json') !== false || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'success' => false, 'error' => 'Cross-site request blocked.', 'message' => 'Cross-site request blocked.']);
    } else {
        echo 'Cross-site request blocked.';
    }
    exit();
}
unset($__method);

/* ── 4. Helpers ──────────────────────────────────────────────────────────── */
if (!function_exists('sems_e')) {
    /** HTML-escape any value for output in markup or attributes. */
    function sems_e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('sems_db_error')) {
    /** Log the real exception and return a message safe to show users. */
    function sems_db_error(Throwable $e, string $public = 'Something went wrong. Please try again.'): string
    {
        error_log('[SEMS] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        return sems_config('debug') ? $public . ' (' . $e->getMessage() . ')' : $public;
    }
}

if (!function_exists('sems_read_image_upload')) {
    /**
     * Validate an uploaded image and return its binary content.
     * Returns null and fills $error on failure. Only JPEG/PNG/GIF/WEBP.
     */
    function sems_read_image_upload(?array $file, int $maxBytes, ?string &$error = null): ?string
    {
        $error = null;
        if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $error = 'Please select an image.';
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'The image is larger than the server allows.'
                : 'The image upload failed. Please try again.';
            return null;
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            $error = 'Invalid upload.';
            return null;
        }
        if ((int) $file['size'] > $maxBytes) {
            $error = 'Image must be ' . round($maxBytes / 1048576, 1) . ' MB or smaller.';
            return null;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)
            || @getimagesize($file['tmp_name']) === false) {
            $error = 'Only JPG, PNG, GIF or WEBP images are allowed.';
            return null;
        }
        $data = file_get_contents($file['tmp_name']);
        if ($data === false || $data === '') {
            $error = 'Could not read the uploaded image.';
            return null;
        }
        return $data;
    }
}

if (!function_exists('sems_store_chat_attachment')) {
    /**
     * Validate and store a chat attachment under /uploads/chat/.
     * The stored extension is derived from the detected MIME type, never from
     * the client file name, so nothing executable/HTML can be planted.
     * Returns ['url','name','type','size'] or calls $fail($message).
     */
    function sems_store_chat_attachment(array $file, string $prefix, callable $fail): array
    {
        $map = [
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/gif'       => 'gif',
            'image/webp'      => 'webp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/zip' => 'zip',
            'application/x-zip-compressed' => 'zip',
            'text/plain'      => 'txt',
        ];
        // Office files are zip containers; libmagic sometimes reports them as zip.
        $officeByExt = ['docx' => 1, 'xlsx' => 1, 'pptx' => 1];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $fail('File upload failed');
        }
        $size = (int) $file['size'];
        if ($size <= 0)                 $fail('Empty file');
        if ($size > 20 * 1024 * 1024)   $fail('File too large (max 20 MB)');

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($file['tmp_name']);
        if (!isset($map[$mime])) $fail('File type not allowed');

        $origName = basename((string) $file['name']);
        $clientExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $ext = $map[$mime];
        if ($ext === 'zip' && isset($officeByExt[$clientExt])) {
            $ext = $clientExt; // keep docx/xlsx/pptx when libmagic says "zip"
        }

        $safeBase = preg_replace('/[^a-z0-9_\-]/i', '_', pathinfo($origName, PATHINFO_FILENAME));
        $safeBase = substr($safeBase !== '' ? $safeBase : 'file', 0, 80);
        $newName  = $prefix . bin2hex(random_bytes(8)) . '_' . $safeBase . '.' . $ext;

        $uploadDir = dirname(__DIR__) . '/uploads/chat/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) $fail('File upload failed');
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) $fail('File upload failed');

        return [
            'url'  => '/uploads/chat/' . $newName,
            'name' => mb_substr($origName, 0, 255),
            'type' => $mime,
            'size' => $size,
        ];
    }
}

if (!function_exists('sems_rate_limit')) {
    /**
     * Simple file-based sliding-window rate limiter (no schema change needed).
     * Returns true if the action is allowed, false if the limit is exceeded.
     * Pass $record=false to only check without counting an attempt.
     */
    function sems_rate_limit(string $bucket, int $max, int $windowSeconds, bool $record = true): bool
    {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sems_ratelimit';
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        $path = $dir . DIRECTORY_SEPARATOR . hash('sha256', $bucket) . '.json';

        $fh = @fopen($path, 'c+');
        if (!$fh) return true; // fail open rather than locking everyone out
        flock($fh, LOCK_EX);
        $raw  = stream_get_contents($fh);
        $hits = json_decode($raw ?: '[]', true);
        if (!is_array($hits)) $hits = [];
        $now  = time();
        $hits = array_values(array_filter($hits, static fn($t) => is_int($t) && $t > $now - $windowSeconds));
        $allowed = count($hits) < $max;
        if ($allowed && $record) $hits[] = $now;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($hits));
        flock($fh, LOCK_UN);
        fclose($fh);
        return $allowed;
    }

    function sems_rate_limit_clear(string $bucket): void
    {
        $path = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sems_ratelimit'
              . DIRECTORY_SEPARATOR . hash('sha256', $bucket) . '.json';
        if (is_file($path)) @unlink($path);
    }
}

if (!function_exists('sems_client_ip')) {
    function sems_client_ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }
}
