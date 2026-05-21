<?php
/* =============================================================================
 * includes/notif_bell.php
 * ─────────────────────────────────────────────────────────────────────────────
 * Drop-in notification bell component used by:
 *   • student_dashboard.php
 *   • student_event.php
 *   • student_attendance.php
 *
 * USAGE — add this near the top of each student PHP file (after $uid is set):
 *
 *   require_once '../includes/notif_bell.php';     // sets $notif_list, $notif_count
 *
 * Then echo the bell HTML inside your topbar:
 *
 *   <?php echo notif_bell_html(); ?>
 *
 * And inside <head> or before </body>:
 *
 *   <?php echo notif_bell_styles(); ?>
 *   <?php echo notif_bell_scripts(); ?>
 * ============================================================================= */

// ── Fetch unread notifications for this student ────────────────────────────────
function notif_fetch(PDO $pdo, int $uid): array {
    try {
        $s = $pdo->prepare("
            SELECT notif_id, type, title, message, created_at
            FROM notifications
            WHERE user_id = ? AND is_read = 0
            ORDER BY created_at DESC
            LIMIT 15
        ");
        $s->execute([$uid]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

// ── Bell button + dropdown panel ───────────────────────────────────────────────
function notif_bell_html(array $notif_list): string {
    $count = count($notif_list);
    $badge_display = $count > 0 ? '' : 'display:none;';

    $items_html = '';
    if (empty($notif_list)) {
        $items_html = '
            <div class="nb-empty">
                <i data-lucide="bell-off" style="width:22px;height:22px;opacity:.35;"></i>
                <span>You\'re all caught up</span>
            </div>';
    } else {
        foreach ($notif_list as $n) {
            $age = notif_age($n['created_at']);
            $title_esc = htmlspecialchars($n['title']);
            $msg_esc   = htmlspecialchars($n['message']);
            $items_html .= "
            <div class=\"nb-item\" id=\"nb-item-{$n['notif_id']}\">
                <span class=\"nb-item-icon\">
                    <i data-lucide=\"calendar-x\" style=\"width:13px;height:13px;\"></i>
                </span>
                <div class=\"nb-item-body\">
                    <div class=\"nb-item-title\">{$title_esc}</div>
                    <div class=\"nb-item-msg\">{$msg_esc}</div>
                    <div class=\"nb-item-age\">{$age}</div>
                </div>
                <button class=\"nb-dismiss\" onclick=\"nbDismiss({$n['notif_id']})\" title=\"Dismiss\">
                    <i data-lucide=\"x\" style=\"width:10px;height:10px;\"></i>
                </button>
            </div>";
        }
    }

    $mark_all_btn = $count > 0
        ? '<button class="nb-mark-all" onclick="nbMarkAll()">Mark all read</button>'
        : '';

    return "
    <div class=\"nb-wrap\" id=\"nbWrap\">
        <button class=\"icon-btn nb-bell-btn\" id=\"nbBellBtn\"
                onclick=\"nbToggle()\" aria-label=\"Notifications\"
                aria-expanded=\"false\" aria-controls=\"nbPanel\">
            <i data-lucide=\"bell\" style=\"width:17px;height:17px;\"></i>
            <span class=\"nb-badge\" id=\"nbBadge\" style=\"{$badge_display}\">{$count}</span>
        </button>

        <div class=\"nb-panel\" id=\"nbPanel\" role=\"dialog\" aria-label=\"Notifications\">
            <div class=\"nb-panel-head\">
                <span class=\"nb-panel-title\">
                    <i data-lucide=\"bell\" style=\"width:13px;height:13px;\"></i>
                    Notifications
                    <span class=\"nb-count\" id=\"nbCount\">{$count}</span>
                </span>
                {$mark_all_btn}
            </div>
            <div class=\"nb-list\" id=\"nbList\">
                {$items_html}
            </div>
        </div>
    </div>";
}

// ── Inline CSS ─────────────────────────────────────────────────────────────────
function notif_bell_styles(): string {
    return '
    <style id="nb-styles">
    /* ── Notification Bell — SEMS shared component ── */
    .nb-wrap          { position: relative; display: inline-flex; }

    .nb-bell-btn      { position: relative; }
    .nb-badge         {
        position: absolute; top: 0; right: 0;
        background: #ef4444; color: #fff;
        border-radius: 999px; font-size: .58rem; font-weight: 800;
        min-width: 16px; height: 16px; padding: 0 4px;
        display: flex; align-items: center; justify-content: center;
        border: 2px solid var(--surface, #fff);
        pointer-events: none;
        animation: nb-pop .25s cubic-bezier(.34,1.56,.64,1) both;
    }
    @keyframes nb-pop { from { transform: scale(0); } to { transform: scale(1); } }

    /* Panel */
    .nb-panel         {
        position: absolute; right: 0; top: calc(100% + 10px);
        width: 320px; max-height: 420px;
        background: var(--surface, #fff);
        border: 1px solid var(--border, #e5e7eb);
        border-radius: 16px;
        box-shadow: 0 12px 40px rgba(0,0,0,.14), 0 2px 8px rgba(0,0,0,.06);
        z-index: 200;
        display: none; flex-direction: column;
        overflow: hidden;
        transform-origin: top right;
        animation: nb-slide .18s ease both;
    }
    @keyframes nb-slide {
        from { opacity: 0; transform: scale(.92) translateY(-6px); }
        to   { opacity: 1; transform: scale(1)  translateY(0);     }
    }
    .nb-panel.open { display: flex; }

    /* Panel head */
    .nb-panel-head    {
        display: flex; align-items: center; justify-content: space-between;
        padding: .75rem 1rem; gap: .5rem;
        border-bottom: 1px solid var(--border, #e5e7eb);
        flex-shrink: 0;
    }
    .nb-panel-title   {
        display: flex; align-items: center; gap: .4rem;
        font-size: .8rem; font-weight: 700;
        color: var(--ink, #111827);
    }
    .nb-count         {
        background: var(--purplebg, #ede9fe); color: var(--purple, #7c3aed);
        border: 1px solid var(--purplebdr, #ddd6fe);
        border-radius: 999px; font-size: .62rem; font-weight: 800;
        padding: .05rem .4rem; min-width: 18px; text-align: center;
    }
    .nb-mark-all      {
        font-size: .7rem; font-weight: 600;
        color: var(--purple, #7c3aed);
        background: none; border: none; cursor: pointer; padding: 0;
        white-space: nowrap;
    }
    .nb-mark-all:hover { text-decoration: underline; }

    /* List */
    .nb-list          { overflow-y: auto; flex: 1; }

    /* Item */
    .nb-item          {
        display: flex; align-items: flex-start; gap: .625rem;
        padding: .75rem 1rem;
        border-bottom: 1px solid var(--border, #f3f4f6);
        transition: background .15s;
    }
    .nb-item:last-child { border-bottom: none; }
    .nb-item:hover    { background: var(--surface2, #f9fafb); }
    .nb-item.removing {
        animation: nb-fade .22s ease forwards;
    }
    @keyframes nb-fade {
        to { opacity: 0; transform: translateX(8px); max-height: 0; padding: 0; overflow: hidden; }
    }

    .nb-item-icon     {
        flex-shrink: 0; width: 28px; height: 28px; border-radius: 8px;
        background: var(--rosebg, #fff1f2); border: 1px solid var(--rosebdr, #fecdd3);
        color: var(--rose, #ef4444);
        display: flex; align-items: center; justify-content: center; margin-top: .1rem;
    }
    .nb-item-body     { flex: 1; min-width: 0; }
    .nb-item-title    {
        font-size: .78rem; font-weight: 700;
        color: var(--ink, #111827); line-height: 1.3; margin-bottom: .15rem;
    }
    .nb-item-msg      {
        font-size: .72rem; color: var(--ink2, #4b5563); line-height: 1.45;
        white-space: normal; word-break: break-word;
    }
    .nb-item-age      {
        font-size: .66rem; color: var(--ink4, #9ca3af); margin-top: .25rem;
        display: flex; align-items: center; gap: .25rem;
    }
    .nb-dismiss       {
        flex-shrink: 0; width: 20px; height: 20px; border-radius: 5px;
        background: none; border: none; cursor: pointer; padding: 0;
        color: var(--ink4, #9ca3af); display: flex; align-items: center; justify-content: center;
        transition: background .15s, color .15s;
    }
    .nb-dismiss:hover { background: var(--rosebg, #fff1f2); color: var(--rose, #ef4444); }

    /* Empty state */
    .nb-empty         {
        display: flex; flex-direction: column; align-items: center;
        gap: .5rem; padding: 2.5rem 1rem;
        color: var(--ink3, #6b7280); font-size: .78rem; font-weight: 500;
    }

    /* Dark mode overrides */
    html.dark .nb-panel      { background: var(--surface, #1f2937); border-color: var(--border, #374151); }
    html.dark .nb-badge      { border-color: var(--surface, #1f2937); }
    html.dark .nb-item:hover { background: rgba(255,255,255,.04); }
    html.dark .nb-item-icon  { background: rgba(239,68,68,.15); border-color: rgba(239,68,68,.25); }
    html.dark .nb-count      { background: rgba(124,58,237,.2); }
    html.dark .nb-panel-head { border-color: #374151; }
    html.dark .nb-item       { border-bottom-color: #374151; }
    </style>';
}

// ── Inline JS ──────────────────────────────────────────────────────────────────
function notif_bell_scripts(): string {
    return '
    <script id="nb-scripts">
    (function () {
        "use strict";

        var ENDPOINT = "/includes/notifications_read.php";

        function getPanel()  { return document.getElementById("nbPanel"); }
        function getBadge()  { return document.getElementById("nbBadge"); }
        function getList()   { return document.getElementById("nbList"); }
        function getCount()  { return document.getElementById("nbCount"); }

        // ── Open / close ──────────────────────────────────────────────────────
        window.nbToggle = function () {
            var p   = getPanel();
            var btn = document.getElementById("nbBellBtn");
            if (!p) return;
            var open = p.classList.toggle("open");
            if (btn) btn.setAttribute("aria-expanded", open);
        };

        // Close when clicking anywhere outside the bell wrap
        document.addEventListener("click", function (e) {
            var wrap = document.getElementById("nbWrap");
            if (wrap && !wrap.contains(e.target)) {
                var p = getPanel();
                if (p) p.classList.remove("open");
                var btn = document.getElementById("nbBellBtn");
                if (btn) btn.setAttribute("aria-expanded", "false");
            }
        });

        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") {
                var p = getPanel();
                if (p) p.classList.remove("open");
            }
        });

        // ── Badge / count helpers ─────────────────────────────────────────────
        function refreshBadge() {
            var items = getList() ? getList().querySelectorAll(".nb-item") : [];
            var n     = items.length;
            var badge = getBadge();
            var cnt   = getCount();
            if (badge) { badge.textContent = n; badge.style.display = n > 0 ? "" : "none"; }
            if (cnt)   cnt.textContent = n;

            if (n === 0 && getList()) {
                getList().innerHTML =
                    \'<div class="nb-empty">\' +
                    \'<i data-lucide="bell-off" style="width:22px;height:22px;opacity:.35;"></i>\' +
                    \'<span>You\\\'re all caught up</span></div>\';
                if (typeof lucide !== "undefined") lucide.createIcons();
            }
        }

        // ── Dismiss single ────────────────────────────────────────────────────
        window.nbDismiss = function (id) {
            var el = document.getElementById("nb-item-" + id);
            if (!el) return;
            el.classList.add("removing");
            el.addEventListener("animationend", function () {
                el.remove();
                refreshBadge();
            }, { once: true });

            fetch(ENDPOINT, {
                method:  "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body:    "notif_id=" + encodeURIComponent(id)
            }).catch(function () { /* silent */ });
        };

        // ── Mark all read ─────────────────────────────────────────────────────
        window.nbMarkAll = function () {
            var items = getList() ? Array.from(getList().querySelectorAll(".nb-item")) : [];
            items.forEach(function (el) {
                el.classList.add("removing");
                el.addEventListener("animationend", function () {
                    el.remove();
                    refreshBadge();
                }, { once: true });
            });

            fetch(ENDPOINT, {
                method:  "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body:    "mark_all=1"
            }).catch(function () { /* silent */ });
        };
    })();
    </script>';
}

// ── Relative time helper ───────────────────────────────────────────────────────
function notif_age(string $created_at): string {
    $diff = max(0, time() - strtotime($created_at));
    if ($diff < 60)           return 'Just now';
    if ($diff < 3600)         return floor($diff / 60) . 'm ago';
    if ($diff < 86400)        return floor($diff / 3600) . 'h ago';
    if ($diff < 86400 * 7)   return floor($diff / 86400) . 'd ago';
    return date('M j', strtotime($created_at));
}