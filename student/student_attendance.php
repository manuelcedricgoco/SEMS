<?php
/*
 * ============================================================
 *  student_attendance.php — SEMS
 * ============================================================
 */
require_once __DIR__ . '/../includes/security.php';
$pdo = require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../includes/auth.php?error=unauthorized");
    exit();
}

$uid = (int) $_SESSION['user_id'];

// ── ARCHIVED SESSION GUARD ────────────────────────────────────
$archivedCheck = $pdo->prepare("SELECT deleted_at FROM users WHERE user_id = ? LIMIT 1");
$archivedCheck->execute([$uid]);
$archivedRow = $archivedCheck->fetch(PDO::FETCH_ASSOC);
if (!$archivedRow || !empty($archivedRow['deleted_at'])) {
    session_destroy();
    header("Location: ../includes/auth.php?error=archived");
    exit();
}

// ── ORG/CLUB ARCHIVED GUARD ──────────────────────────────────
$orgClubArchivedCheck = $pdo->prepare("
    SELECT o.deleted_at AS org_deleted, c.deleted_at AS club_deleted
    FROM users u
    LEFT JOIN organizations o ON u.org_id  = o.org_id
    LEFT JOIN clubs         c ON u.club_id = c.club_id
    WHERE u.user_id = ? LIMIT 1
");
$orgClubArchivedCheck->execute([$uid]);
$orgClubRow = $orgClubArchivedCheck->fetch(PDO::FETCH_ASSOC);
if ($orgClubRow && (!empty($orgClubRow['org_deleted']) || !empty($orgClubRow['club_deleted']))) {
    session_destroy();
    header("Location: ../includes/auth.php?error=org_archived");
    exit();
}

// ── NOTIFICATION BELL ─────────────────────────────────────────
require_once '../includes/notif_bell.php';
$notif_list  = notif_fetch($pdo, $uid);
$notif_count = count($notif_list);

// ── STUDENT NAME ──────────────────────────────────────────────
$welcomeName = 'Student';
$stmt = $pdo->prepare("SELECT first_name, middle_name, last_name FROM profiles WHERE user_id = :uid LIMIT 1");
$stmt->execute(['uid' => $uid]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row) {
    $mn = !empty($row['middle_name']) ? ' ' . strtoupper(substr(trim($row['middle_name']), 0, 1)) . '.' : '';
    $welcomeName = trim($row['first_name'] . $mn . ' ' . $row['last_name']) ?: 'Student';
}

// ── PROFILE IMAGE ─────────────────────────────────────────────
$hasProfileImage  = false;
$profileMime      = 'image/jpeg';
$profileImageData = '';
$profileInitials  = 'S';

$stmtImg = $pdo->prepare("SELECT first_name, last_name, profile_image FROM profiles WHERE user_id = :uid LIMIT 1");
$stmtImg->execute(['uid' => $uid]);
$profileRow = $stmtImg->fetch(PDO::FETCH_ASSOC);
if ($profileRow) {
    $fn = $profileRow['first_name'] ?? 'S';
    $ln = $profileRow['last_name']  ?? '';
    $profileInitials = strtoupper(substr($fn, 0, 1) . substr($ln, 0, 1));
    if (!empty($profileRow['profile_image'])) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $det   = $finfo->buffer($profileRow['profile_image']);
        if ($det && strpos($det, 'image/') === 0) $profileMime = $det;
        $profileImageData = base64_encode($profileRow['profile_image']);
        $hasProfileImage  = true;
    }
}

// ── ATTENDANCE HISTORY ────────────────────────────────────────
$stmtHistory = $pdo->prepare("
    SELECT
        a.login_time, a.logout_time, a.scan_time,
        e.event_id, e.title, e.start_datetime, e.end_datetime,
        et.type_name, v.venue_name,
        COALESCE(o.org_name, c.club_name,
            NULLIF(TRIM(CONCAT(COALESCE(p.first_name,''), ' ', COALESCE(p.last_name,''))), '')
        ) AS organizer_name
    FROM attendance   a
    JOIN events      e  ON a.event_id      = e.event_id
    JOIN event_types et ON e.event_type_id = et.type_id
    JOIN venues      v  ON e.venue_id      = v.venue_id
    JOIN users       u  ON e.organizer_id  = u.user_id
    LEFT JOIN profiles      p ON u.user_id = p.user_id
    LEFT JOIN organizations o ON e.org_id  = o.org_id
    LEFT JOIN clubs         c ON e.club_id = c.club_id
    WHERE a.user_id = :uid AND e.deleted_at IS NULL
    ORDER BY a.login_time DESC
");
$stmtHistory->execute(['uid' => $uid]);
$attendanceHistory = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);
$totalRecords = count($attendanceHistory);

// ── SUMMARY STATS ─────────────────────────────────────────────
$totalAttended  = $totalRecords;
$fullSessions   = 0;
$checkInOnly    = 0;
$totalDuration  = 0;
$uniqueTypes    = [];

foreach ($attendanceHistory as $h) {
    if (!empty($h['type_name'])) $uniqueTypes[$h['type_name']] = true;
    if (!empty($h['login_time']) && !empty($h['logout_time'])) {
        $fullSessions++;
        $diff = strtotime($h['logout_time']) - strtotime($h['login_time']);
        if ($diff > 0) $totalDuration += $diff;
    } elseif (!empty($h['login_time'])) {
        $checkInOnly++;
    }
}
$avgDurationLabel = '—';
if ($fullSessions > 0 && $totalDuration > 0) {
    $avg  = $totalDuration / $fullSessions;
    $hrs  = floor($avg / 3600);
    $mins = floor(($avg % 3600) / 60);
    $avgDurationLabel = ($hrs > 0 ? $hrs . 'h ' : '') . $mins . 'm';
}

// ── BUILD JS DATA BRIDGE ──────────────────────────────────────
$jsData = [];
foreach ($attendanceHistory as $h) {
    $jsData[] = [
        'title'     => $h['title'],
        'type'      => $h['type_name'],
        'venue'     => $h['venue_name'],
        'organizer' => $h['organizer_name'] ?? 'Unknown',
        'login'     => $h['login_time']   ?? null,
        'logout'    => $h['logout_time']  ?? null,
        'start'     => $h['start_datetime'] ?? null,
    ];
}
$jsDataJson   = json_encode($jsData,   JSON_HEX_TAG | JSON_HEX_AMP);
$uniqueTypes  = array_keys($uniqueTypes);
sort($uniqueTypes);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Attendance History | SEMS</title>
  <link rel="icon" href="/assets/dashboard-icon-indigo.svg">
  <link rel="stylesheet" href="/CSS/student_attendance.css">
  <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>

<!-- ═══════════════════════════════════════════════════════
     SIDEBAR
════════════════════════════════════════════════════════ -->
<aside class="sidebar" id="sidebar" aria-label="Main navigation">

  <div class="sb-brand">
    <div class="sb-logo" aria-hidden="true">
      <i data-lucide="graduation-cap" style="width:20px;height:20px;color:#fff;"></i>
    </div>
    <div>
      <div class="sb-name">SEMS</div>
      <div class="sb-tagline">Student Portal</div>
    </div>
  </div>

  <nav aria-label="Site navigation">
    <div class="sb-section">Overview</div>
    <a href="student_dashboard.php" class="sb-link">
      <i data-lucide="layout-dashboard" class="sb-link-icon" style="width:15px;height:15px;"></i>
      Dashboard
    </a>

    <div class="sb-section">Events</div>
    <a href="student_event.php" class="sb-link">
      <i data-lucide="calendar-days" class="sb-link-icon" style="width:15px;height:15px;"></i>
      Browse Events
    </a>

    <div class="sb-section">Participation</div>
    <a href="student_attendance.php" class="sb-link active" aria-current="page">
      <i data-lucide="clipboard-list" class="sb-link-icon" style="width:15px;height:15px;"></i>
      Attendance History
    </a>
    <a href="student_myqr.php" class="sb-link">
      <i data-lucide="qr-code" class="sb-link-icon" style="width:15px;height:15px;"></i>
      My QR Code
    </a>
    <a href="student_feedback.php" class="sb-link">
      <i data-lucide="message-square" class="sb-link-icon" style="width:15px;height:15px;"></i>
      Feedback
    </a>
    <a href="student_chat.php" class="sb-link">
      <i data-lucide="message-circle" class="sb-link-icon" style="width:15px;height:15px;"></i>
      Messages
    </a>

    <div class="sb-section">Account</div>
    <a href="student_settings.php" class="sb-link">
      <i data-lucide="settings" class="sb-link-icon" style="width:15px;height:15px;"></i>
      Settings
    </a>
  </nav>

  <div class="sb-footer">
    <div class="sb-user-pill">
      <div class="avatar" style="width:32px;height:32px;border-radius:8px;">
        <?php if ($hasProfileImage): ?>
          <img src="data:<?= $profileMime ?>;base64,<?= $profileImageData ?>" alt="Profile photo">
        <?php else: ?>
          <?= $profileInitials ?>
        <?php endif; ?>
      </div>
      <div>
        <div class="sb-user-name"><?= htmlspecialchars($welcomeName) ?></div>
        <div class="sb-user-role">Student</div>
      </div>
    </div>
    <a href="../includes/logout.php" class="sb-link signout">
      <i data-lucide="log-out" style="width:15px;height:15px;"></i>
      Sign Out
    </a>
  </div>
</aside>

<div class="overlay" id="overlay" onclick="closeSidebar()" aria-hidden="true"></div>

<!-- ═══════════════════════════════════════════════════════
     MOBILE TOPBAR
════════════════════════════════════════════════════════ -->
<header class="topbar" role="banner">
  <button class="icon-btn" id="menuBtn" onclick="openSidebar()"
    aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
    <i data-lucide="menu" style="width:17px;height:17px;"></i>
  </button>
  <div style="display:flex;align-items:center;gap:.5rem;">
    <div class="sb-logo" style="width:30px;height:30px;border-radius:8px;">
      <i data-lucide="graduation-cap" style="width:13px;height:13px;color:#fff;"></i>
    </div>
    <span class="sb-name" style="font-size:.9rem;">SEMS</span>
  </div>
  <div class="topbar-spacer"></div>
  <?php echo notif_bell_html($notif_list); ?>
  <button class="icon-btn" onclick="toggleDark()" aria-label="Toggle dark mode">
    <i data-lucide="sun"  id="sunIconM"  style="width:15px;height:15px;display:none;"></i>
    <i data-lucide="moon" id="moonIconM" style="width:15px;height:15px;"></i>
  </button>
  <div class="avatar avatar-sm">
    <?php if ($hasProfileImage): ?>
      <img src="data:<?= $profileMime ?>;base64,<?= $profileImageData ?>" alt="Profile photo">
    <?php else: ?>
      <?= $profileInitials ?>
    <?php endif; ?>
  </div>
</header>

<!-- ═══════════════════════════════════════════════════════
     MAIN CONTENT
════════════════════════════════════════════════════════ -->
<main class="main" id="main-content">

  <!-- PAGE BANNER -->
  <div class="page-banner anim">
    <div class="banner-inner">
      <div>
        <div class="banner-eyebrow">
          <i data-lucide="clipboard-list" style="width:12px;height:12px;"></i>
          Participation
        </div>
        <h1 class="banner-title">Attendance History</h1>
        <p class="banner-sub">Your full check-in and check-out record across all events.</p>
      </div>
      <div style="display:flex;align-items:center;gap:.625rem;flex-shrink:0;">
        <div class="banner-date">
          <i data-lucide="calendar" style="width:13px;height:13px;"></i>
          <?= date('l, F j, Y') ?>
        </div>
        <?php echo notif_bell_html($notif_list); ?>
        <button class="theme-toggle" id="themeToggleD" onclick="toggleDark()" aria-label="Toggle dark mode">
          <i data-lucide="sun"  id="sunIconD"  style="width:15px;height:15px;display:none;"></i>
          <i data-lucide="moon" id="moonIconD" style="width:15px;height:15px;"></i>
        </button>
      </div>
    </div>
  </div>

  <!-- STAT CARDS -->
  <div class="stats-grid">

    <div class="stat-card anim" style="--card-bar:#7c3aed;animation-delay:.05s;">
      <div class="live-badge">
        <span class="live-dot"></span> Live
      </div>
      <div class="stat-icon" style="background:#f5f3ff;color:#7c3aed;">
        <i data-lucide="clipboard-check" style="width:22px;height:22px;"></i>
      </div>
      <div class="stat-value"><?= $totalAttended ?></div>
      <div class="stat-label">Total Attended</div>
      <div class="stat-progress">
        <div class="stat-progress-fill" style="width:<?= min($totalAttended * 10, 100) ?>%;"></div>
      </div>
      <div class="stat-icon-bg">
        <i data-lucide="clipboard-check" style="width:60px;height:60px;"></i>
      </div>
    </div>

    <div class="stat-card anim" style="--card-bar:#16a34a;animation-delay:.1s;">
      <div class="stat-icon" style="background:#f0fdf4;color:#16a34a;">
        <i data-lucide="check-circle-2" style="width:22px;height:22px;"></i>
      </div>
      <div class="stat-value"><?= $fullSessions ?></div>
      <div class="stat-label">Full Sessions</div>
      <div class="stat-progress">
        <div class="stat-progress-fill" style="width:<?= $totalAttended > 0 ? round($fullSessions / $totalAttended * 100) : 0 ?>%;background:#16a34a;"></div>
      </div>
      <div class="stat-icon-bg" style="color:#16a34a;">
        <i data-lucide="check-circle-2" style="width:60px;height:60px;"></i>
      </div>
    </div>

    <div class="stat-card anim" style="--card-bar:#d97706;animation-delay:.15s;">
      <div class="stat-icon" style="background:#fffbeb;color:#d97706;">
        <i data-lucide="log-in" style="width:22px;height:22px;"></i>
      </div>
      <div class="stat-value"><?= $checkInOnly ?></div>
      <div class="stat-label">Check-In Only</div>
      <div class="stat-progress">
        <div class="stat-progress-fill" style="width:<?= $totalAttended > 0 ? round($checkInOnly / $totalAttended * 100) : 0 ?>%;background:#d97706;"></div>
      </div>
      <div class="stat-icon-bg" style="color:#d97706;">
        <i data-lucide="log-in" style="width:60px;height:60px;"></i>
      </div>
    </div>

    <div class="stat-card anim" style="--card-bar:#0d9488;animation-delay:.2s;">
      <div class="stat-icon" style="background:#f0fdfa;color:#0d9488;">
        <i data-lucide="timer" style="width:22px;height:22px;"></i>
      </div>
      <div class="stat-value" style="font-size:1.5rem;"><?= $avgDurationLabel ?></div>
      <div class="stat-label">Avg Duration</div>
      <div class="stat-progress">
        <div class="stat-progress-fill" style="width:60%;background:#0d9488;"></div>
      </div>
      <div class="stat-icon-bg" style="color:#0d9488;">
        <i data-lucide="timer" style="width:60px;height:60px;"></i>
      </div>
    </div>

  </div><!-- /.stats-grid -->

  <!-- HISTORY CARD -->
  <div class="history-card anim" style="animation-delay:.25s;">

    <!-- Card header -->
    <div class="card-head">
      <div>
        <div class="card-head-title">
          <span class="head-icon">
            <i data-lucide="history" style="width:14px;height:14px;"></i>
          </span>
          All Attendance Records
          <?php if ($totalRecords > 0): ?>
            <span class="pill pill-green" style="font-size:.63rem;">
              <i data-lucide="check-circle" style="width:9px;height:9px;"></i>
              <span id="resultsCount"><?= $totalRecords ?></span>
              record<span id="resultsPlural"><?= $totalRecords !== 1 ? 's' : '' ?></span>
            </span>
          <?php endif; ?>
        </div>
        <div class="card-head-sub">Page <span id="pageInfo">1 / 1</span></div>
      </div>
      <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;">
        <select id="perPageSelect" class="filter-select" style="flex:none;width:auto;"
          aria-label="Records per page">
          <option value="10">10 / page</option>
          <option value="25" selected>25 / page</option>
          <option value="50">50 / page</option>
          <option value="100">100 / page</option>
        </select>
        <button class="btn-export" id="exportCsvBtn">
          <i data-lucide="download" style="width:13px;height:13px;"></i>
          Export CSV
        </button>
      </div>
    </div>

    <?php if (!empty($attendanceHistory)): ?>

    <!-- Filter bar -->
    <div class="filter-bar">
      <div class="search-wrap">
        <span class="si">
          <i data-lucide="search" style="width:13px;height:13px;"></i>
        </span>
        <input type="text" id="searchInput" class="filter-input"
          placeholder="Search events, venues, types…" autocomplete="off">
      </div>
      <select id="typeFilter" class="filter-select" aria-label="Filter by type">
        <option value="">All Types</option>
        <?php foreach ($uniqueTypes as $t): ?>
          <option value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars($t) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="statusFilter" class="filter-select" aria-label="Filter by status">
        <option value="">All Statuses</option>
        <option value="full">Full Session</option>
        <option value="in_only">Check-In Only</option>
        <option value="no_scan">No Scan</option>
      </select>
      <div class="filter-dates-wrap">
        <input type="date" id="dateFrom" class="filter-date" aria-label="From date">
        <input type="date" id="dateTo"   class="filter-date" aria-label="To date">
      </div>
      <button class="btn-clear" id="clearFilters" type="button">
        <i data-lucide="x" style="width:12px;height:12px;"></i>
        Clear
      </button>
    </div>

    <!-- Results bar -->
    <div class="results-bar">
      <span id="paginationInfo" style="color:var(--ink3);font-size:.72rem;">
        Showing all records
      </span>
      <span class="filter-badge" id="activeFilterBadge" style="display:none;"></span>
    </div>

    <!-- Desktop table -->
    <div class="table-desktop">
      <table class="history-table" role="table">
        <thead>
          <tr>
            <th class="sortable-col" data-col="title">Event</th>
            <th class="sortable-col" data-col="type">Type</th>
            <th class="sortable-col" data-col="venue">Venue</th>
            <th class="sortable-col" data-col="login">Check-In</th>
            <th class="sortable-col" data-col="logout">Check-Out</th>
            <th>Duration</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody id="tableBody"></tbody>
      </table>
      <div id="noResultsDesktop" style="display:none;">
        <div class="empty-state">
          <div class="empty-icon">
            <i data-lucide="search-x" style="width:24px;height:24px;"></i>
          </div>
          <div class="empty-title">No matching records</div>
          <p class="empty-sub">Try adjusting your search or filters.</p>
          <button class="btn-primary" onclick="clearAllFilters()" style="margin-top:.5rem;">
            Clear Filters
          </button>
        </div>
      </div>
    </div>

    <!-- Mobile cards -->
    <div class="table-mobile">
      <div id="mobileCardContainer"></div>
      <div id="noResultsMobile" style="display:none;">
        <div class="empty-state">
          <div class="empty-icon">
            <i data-lucide="search-x" style="width:24px;height:24px;"></i>
          </div>
          <div class="empty-title">No matching records</div>
          <p class="empty-sub">Try adjusting your search or filters.</p>
          <button class="btn-primary" onclick="clearAllFilters()" style="margin-top:.5rem;">
            Clear Filters
          </button>
        </div>
      </div>
    </div>

    <!-- Pagination -->
    <div class="pagination-bar">
      <span id="paginationInfo" style="font-size:.72rem;color:var(--ink3);">—</span>
      <div style="display:flex;align-items:center;gap:.375rem;" id="paginationControls"></div>
    </div>

    <?php else: ?>
    <!-- Empty state (no records at all) -->
    <div class="empty-state" style="padding:4rem 1.5rem;">
      <div class="empty-icon">
        <i data-lucide="clipboard-x" style="width:26px;height:26px;"></i>
      </div>
      <div class="empty-title">No attendance records yet</div>
      <p class="empty-sub">
        Your check-in and check-out history will appear here once you attend an event.
      </p>
      <a href="student_event.php" class="btn-primary" style="margin-top:.5rem;">
        <i data-lucide="calendar-days" style="width:13px;height:13px;"></i>
        Browse Events
      </a>
    </div>
    <?php endif; ?>

  </div><!-- /.history-card -->

</main>

<?php echo notif_bell_styles(); ?>
<?php echo notif_bell_scripts($notif_list); ?>

<!-- ── JS Data bridge ──────────────────────────────────────────── -->
<script>
const SEMS_ATTENDANCE = { data: <?= $jsDataJson ?> };
</script>
<script src="/js/student_attendance.js"></script>
</body>
</html>