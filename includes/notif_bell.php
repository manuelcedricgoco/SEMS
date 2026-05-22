<?php
/* =============================================================================
 * includes/notif_bell.php  — SEMS notification bell
 *
 * USAGE in each student page:
 *
 *   // 1. Near the top (after $uid is set):
 *   require_once '../includes/notif_bell.php';
 *   $notif_list  = notif_fetch($pdo, $uid);
 *   $notif_count = count($notif_list);
 *
 *   // 2. In the topbar / page-header (as many times as needed — mobile + desktop):
 *   <?php echo notif_bell_html($notif_list); ?>
 *
 *   // 3. Just before </body> — MUST pass $notif_list:
 *   <?php echo notif_bell_styles(); ?>
 *   <?php echo notif_bell_scripts($notif_list); ?>
 * ============================================================================= */

// ── 1. Fetch unread rows ──────────────────────────────────────────────────────
function notif_fetch(PDO $pdo, int $uid): array {
    try {
        $s = $pdo->prepare("
            SELECT notif_id, type, title, message, created_at
            FROM   notifications
            WHERE  user_id = ? AND is_read = 0
            ORDER  BY created_at DESC
            LIMIT  15
        ");
        $s->execute([$uid]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { return []; }
}

// ── 2. Bell button (call as many times as needed per page) ────────────────────
function notif_bell_html(array $notif_list): string {
    $count = count($notif_list);
    $hide  = $count > 0 ? '' : 'display:none;';
    return '
    <div class="nb-wrap">
        <button class="icon-btn nb-bell-btn" onclick="nbToggle(this)"
                aria-label="Notifications" aria-expanded="false">
            <i data-lucide="bell" style="width:17px;height:17px;"></i>
            <span class="nb-badge" style="' . $hide . '">' . $count . '</span>
        </button>
    </div>';
}

// ── 3. Styles ─────────────────────────────────────────────────────────────────
function notif_bell_styles(): string { return '
<style id="nb-styles">
.nb-wrap     { position:relative; display:inline-flex; }
.nb-bell-btn { position:relative; }
.nb-badge {
    position:absolute; top:0; right:0;
    background:#ef4444; color:#fff;
    border-radius:999px; font-size:.58rem; font-weight:800;
    min-width:16px; height:16px; padding:0 4px;
    display:flex; align-items:center; justify-content:center;
    border:2px solid var(--surface,#fff);
    pointer-events:none;
    animation:nb-pop .25s cubic-bezier(.34,1.56,.64,1) both;
}
@keyframes nb-pop { from{transform:scale(0)} to{transform:scale(1)} }

/* Panel — position:fixed so it escapes every stacking context */
#nb-panel {
    position:fixed;
    z-index:99999;
    width:320px; max-height:420px;
    background:var(--surface,#fff);
    border:1px solid var(--border,#e5e7eb);
    border-radius:16px;
    box-shadow:0 16px 48px rgba(0,0,0,.18),0 2px 8px rgba(0,0,0,.08);
    display:none; flex-direction:column;
    overflow:hidden;
}
#nb-panel.open { display:flex; animation:nb-slide .18s ease both; }
@keyframes nb-slide {
    from{opacity:0;transform:scale(.93) translateY(-6px)}
    to  {opacity:1;transform:scale(1)   translateY(0)}
}
.nb-panel-head {
    display:flex; align-items:center; justify-content:space-between;
    padding:.75rem 1rem; gap:.5rem;
    border-bottom:1px solid var(--border,#e5e7eb); flex-shrink:0;
}
.nb-panel-title {
    display:flex; align-items:center; gap:.4rem;
    font-size:.8rem; font-weight:700; color:var(--ink,#111827);
}
.nb-count {
    background:var(--purplebg,#ede9fe); color:var(--purple,#7c3aed);
    border:1px solid var(--purplebdr,#ddd6fe);
    border-radius:999px; font-size:.62rem; font-weight:800;
    padding:.05rem .4rem; min-width:18px; text-align:center;
}
.nb-mark-all {
    font-size:.7rem; font-weight:600; color:var(--purple,#7c3aed);
    background:none; border:none; cursor:pointer; padding:0; white-space:nowrap;
}
.nb-mark-all:hover { text-decoration:underline; }
.nb-list  { overflow-y:auto; flex:1; }
.nb-item  {
    display:flex; align-items:flex-start; gap:.625rem;
    padding:.75rem 1rem; border-bottom:1px solid var(--border,#f3f4f6);
    transition:background .15s;
}
.nb-item:last-child { border-bottom:none; }
.nb-item:hover      { background:var(--surface2,#f9fafb); }
.nb-item.removing   { animation:nb-fade .22s ease forwards; }
@keyframes nb-fade  { to{opacity:0;transform:translateX(8px);max-height:0;padding:0;overflow:hidden} }
.nb-item-icon {
    flex-shrink:0; width:28px; height:28px; border-radius:8px;
    background:var(--rosebg,#fff1f2); border:1px solid var(--rosebdr,#fecdd3);
    color:var(--rose,#ef4444);
    display:flex; align-items:center; justify-content:center; margin-top:.1rem;
}
.nb-item-body  { flex:1; min-width:0; }
.nb-item-title { font-size:.78rem; font-weight:700; color:var(--ink,#111827); line-height:1.3; margin-bottom:.15rem; }
.nb-item-msg   { font-size:.72rem; color:var(--ink2,#4b5563); line-height:1.45; white-space:normal; word-break:break-word; }
.nb-item-age   { font-size:.66rem; color:var(--ink4,#9ca3af); margin-top:.25rem; }
.nb-dismiss {
    flex-shrink:0; width:20px; height:20px; border-radius:5px;
    background:none; border:none; cursor:pointer; padding:0;
    color:var(--ink4,#9ca3af);
    display:flex; align-items:center; justify-content:center;
    transition:background .15s,color .15s;
}
.nb-dismiss:hover { background:var(--rosebg,#fff1f2); color:var(--rose,#ef4444); }
.nb-empty {
    display:flex; flex-direction:column; align-items:center;
    gap:.5rem; padding:2.5rem 1rem;
    color:var(--ink3,#6b7280); font-size:.78rem; font-weight:500;
}
html.dark #nb-panel      { background:var(--surface,#1f2937); border-color:var(--border,#374151); }
html.dark .nb-badge      { border-color:var(--surface,#1f2937); }
html.dark .nb-item:hover { background:rgba(255,255,255,.04); }
html.dark .nb-item-icon  { background:rgba(239,68,68,.15); border-color:rgba(239,68,68,.25); }
html.dark .nb-count      { background:rgba(124,58,237,.2); }
html.dark .nb-panel-head { border-color:#374151; }
html.dark .nb-item       { border-bottom-color:#374151; }
</style>'; }

// ── 4. Scripts — MUST receive $notif_list so panel HTML is baked in ───────────
function notif_bell_scripts(array $notif_list = []): string {

    $count = count($notif_list);

    // ── Build items HTML in PHP ───────────────────────────────────────────────
    $items_html = '';
    if ($count === 0) {
        $items_html =
            '<div class=\"nb-empty\">' .
            '<i data-lucide=\"bell-off\" style=\"width:22px;height:22px;opacity:.35;\"></i>' .
            '<span>You\'re all caught up</span>' .
            '</div>';
    } else {
        foreach ($notif_list as $n) {
            $id    = (int)    $n['notif_id'];
            $title = addslashes(htmlspecialchars($n['title'],   ENT_QUOTES));
            $msg   = addslashes(htmlspecialchars($n['message'], ENT_QUOTES));
            $age   = addslashes(htmlspecialchars(notif_age($n['created_at']), ENT_QUOTES));
            $items_html .=
                '<div class=\"nb-item\" data-notif-id=\"' . $id . '\">' .
                    '<span class=\"nb-item-icon\"><i data-lucide=\"bell\" style=\"width:13px;height:13px;\"></i></span>' .
                    '<div class=\"nb-item-body\">' .
                        '<div class=\"nb-item-title\">' . $title . '</div>' .
                        '<div class=\"nb-item-msg\">'   . $msg   . '</div>' .
                        '<div class=\"nb-item-age\">'   . $age   . '</div>' .
                    '</div>' .
                    '<button class=\"nb-dismiss\" onclick=\"nbDismiss(' . $id . ')\" title=\"Dismiss\">' .
                        '<i data-lucide=\"x\" style=\"width:10px;height:10px;\"></i>' .
                    '</button>' .
                '</div>';
        }
    }

    $mark_all_btn = $count > 0
        ? '<button class=\"nb-mark-all\" onclick=\"nbMarkAll()\">Mark all read</button>'
        : '';

    // Full panel inner HTML baked in at PHP render time
    $panel_inner =
        '<div class=\"nb-panel-head\">' .
            '<span class=\"nb-panel-title\">' .
                '<i data-lucide=\"bell\" style=\"width:13px;height:13px;\"></i>' .
                'Notifications&nbsp;<span class=\"nb-count\">' . $count . '</span>' .
            '</span>' .
            $mark_all_btn .
        '</div>' .
        '<div class=\"nb-list\">' . $items_html . '</div>';

    // Determine endpoint path relative to document root so it works in any subdir
    $endpoint = '/includes/notifications_read.php';

    return '
<script id="nb-scripts">
(function(){
"use strict";

var ENDPOINT   = "' . $endpoint . '";
var _panel     = null;
var _activeBtn = null;

/* ── Build & inject panel once ── */
function ensurePanel() {
    if (_panel) return;
    _panel = document.createElement("div");
    _panel.id = "nb-panel";
    _panel.setAttribute("role", "dialog");
    _panel.setAttribute("aria-label", "Notifications");
    _panel.innerHTML = "' . $panel_inner . '";
    document.body.appendChild(_panel);
    renderIcons();
}

/* ── Render Lucide icons safely ── */
function renderIcons() {
    if (typeof lucide !== "undefined") {
        lucide.createIcons();
    } else {
        /* Lucide not yet loaded — retry once after a short delay */
        setTimeout(function() {
            if (typeof lucide !== "undefined") lucide.createIcons();
        }, 300);
    }
}

/* ── Position panel under the clicked bell ── */
function positionUnder(btn) {
    var r  = btn.getBoundingClientRect();

    /* Guard: button is hidden (display:none) — zero rect, skip */
    if (r.width === 0 && r.height === 0) return false;

    var pw   = 320;
    var top  = r.bottom + 8;
    var left = r.right - pw;

    /* Keep inside viewport horizontally */
    if (left < 8) left = 8;
    if (left + pw > window.innerWidth - 8) left = window.innerWidth - pw - 8;

    /* Keep inside viewport vertically — flip above if no room below */
    var panelH = Math.min(420, window.innerHeight - top - 8);
    if (panelH < 120 && r.top > 420) {
        top = r.top - Math.min(420, r.top - 8);
    }

    _panel.style.top  = top  + "px";
    _panel.style.left = left + "px";
    return true;
}

/* ── Toggle open/close ── */
window.nbToggle = function(btn) {
    ensurePanel();

    var isOpen = _panel.classList.contains("open");

    /* Same bell clicked while open → close */
    if (isOpen && _activeBtn === btn) {
        _panel.classList.remove("open");
        btn.setAttribute("aria-expanded", "false");
        _activeBtn = null;
        return;
    }

    /* Different bell or panel is closed */
    if (_activeBtn && _activeBtn !== btn) {
        _activeBtn.setAttribute("aria-expanded", "false");
    }

    var positioned = positionUnder(btn);
    if (!positioned) return; /* invisible bell — do nothing */

    _panel.classList.add("open");
    btn.setAttribute("aria-expanded", "true");
    _activeBtn = btn;
    renderIcons();
};

/* ── Reposition on scroll / resize ── */
function reposition() {
    if (_panel && _panel.classList.contains("open") && _activeBtn) {
        positionUnder(_activeBtn);
    }
}
window.addEventListener("scroll", reposition, { passive: true });
window.addEventListener("resize", reposition, { passive: true });

/* ── Close on outside click ── */
document.addEventListener("click", function(e) {
    if (!_panel || !_panel.classList.contains("open")) return;
    if (!e.target.closest(".nb-wrap") && !e.target.closest("#nb-panel")) {
        _panel.classList.remove("open");
        if (_activeBtn) {
            _activeBtn.setAttribute("aria-expanded", "false");
            _activeBtn = null;
        }
    }
});

/* ── Close on Escape ── */
document.addEventListener("keydown", function(e) {
    if (e.key === "Escape" && _panel && _panel.classList.contains("open")) {
        _panel.classList.remove("open");
        if (_activeBtn) {
            _activeBtn.setAttribute("aria-expanded", "false");
            _activeBtn = null;
        }
    }
});

/* ── Refresh all badge counts after a dismiss / mark-all ── */
function refreshBadges() {
    if (!_panel) return;

    var remaining = _panel.querySelectorAll(".nb-item[data-notif-id]").length;

    /* Update every bell badge on the page */
    document.querySelectorAll(".nb-badge").forEach(function(b) {
        b.textContent   = remaining;
        b.style.display = remaining > 0 ? "" : "none";
    });

    /* Update counter inside panel header */
    var cnt = _panel.querySelector(".nb-count");
    if (cnt) cnt.textContent = remaining;

    /* Hide mark-all button when empty */
    var markAll = _panel.querySelector(".nb-mark-all");
    if (markAll) markAll.style.display = remaining > 0 ? "" : "none";

    /* Show empty state when all dismissed */
    if (remaining === 0) {
        var list = _panel.querySelector(".nb-list");
        if (list && !list.querySelector(".nb-empty")) {
            list.innerHTML =
                \'<div class="nb-empty">\' +
                \'<i data-lucide="bell-off" style="width:22px;height:22px;opacity:.35;"></i>\' +
                \'<span>You\\\'re all caught up</span>\' +
                \'</div>\';
            renderIcons();
        }
    }
}

/* ── Dismiss a single notification ── */
window.nbDismiss = function(id) {
    ensurePanel();
    var el = _panel.querySelector(\'.nb-item[data-notif-id="\' + id + \'"]\');
    if (!el) return;

    el.classList.add("removing");
    el.addEventListener("animationend", function() {
        el.remove();
        refreshBadges();
    }, { once: true });

    fetch(ENDPOINT, {
        method:  "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body:    "notif_id=" + encodeURIComponent(id)
    }).catch(function(err) {
        console.error("nbDismiss fetch error:", err);
    });
};

/* ── Mark all notifications as read ── */
window.nbMarkAll = function() {
    ensurePanel();
    var items = Array.from(_panel.querySelectorAll(".nb-item[data-notif-id]"));
    if (!items.length) return;

    var done = 0;
    items.forEach(function(el) {
        el.classList.add("removing");
        el.addEventListener("animationend", function() {
            el.remove();
            done++;
            if (done === items.length) refreshBadges();
        }, { once: true });
    });

    fetch(ENDPOINT, {
        method:  "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body:    "mark_all=1"
    }).catch(function(err) {
        console.error("nbMarkAll fetch error:", err);
    });
};

/* ── Initialise: inject panel as early as possible ── */
if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", ensurePanel);
} else {
    ensurePanel();
}

})();
</script>';
}

// ── Kept for backward compatibility ──────────────────────────────────────────
function notif_bell_data_bridge(array $notif_list): string { return ''; }

// ── Relative timestamp ────────────────────────────────────────────────────────
function notif_age(string $created_at): string {
    $diff = max(0, time() - strtotime($created_at));
    if ($diff < 60)       return 'Just now';
    if ($diff < 3600)     return floor($diff / 60)   . 'm ago';
    if ($diff < 86400)    return floor($diff / 3600)  . 'h ago';
    if ($diff < 86400*7)  return floor($diff / 86400) . 'd ago';
    return date('M j', strtotime($created_at));
}