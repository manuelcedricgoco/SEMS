# SEMS — System Audit Report

Date: 2026-12-04. Branch: `claude/keen-hamilton-ga1etm`. **Nothing has been committed or pushed.**

All testing ran against a **local copy** of the database, imported from `database/sems (1).sql` into a local MariaDB. Every local account password was reset to a test value. No production data or production database was touched.

---

## 1. Project overview

| Item | Finding |
|---|---|
| Stack | Vanilla PHP 8 with PDO/MySQL (MariaDB). There is no framework, no Composer and no build step. |
| Frontend | Tailwind (Play CDN), Font Awesome, lucide and Chart.js from CDNs, plus a vanilla JS file per page (`/js`) and a CSS file per page (`/CSS`). |
| Roles | **Student**, **Organizer** (represents one Organization or one Club) and **Admin**. All are in `users.role`, with a profile row in `profiles`, `organizer` or `admin`. |
| Main modules | Auth and registration; event creation and approval; registration tracking; QR attendance (with proof photo and face check); feedback; analytics; organizer↔student and admin↔organizer chat; org/club/department/venue management; user management with archiving. |
| Media | Profile images and logos are stored as LONGBLOBs and inlined as base64. Chat files are stored in `/uploads/chat`. |

## 2. System flow (as implemented, after fixes)

1. **Register.** The user picks a role. Students and organizers give a department, student number, year and section; an organizer gives an organization *or* a club. A QR token is created for students.
2. **Login.** Rate-limited and session-regenerated, then redirected to the role dashboard.
3. **Organizer creates an event.** It is validated: dates are sane and in the future, and the venue is checked for conflicts. The event is created as `pending`.
4. **Admin approves or rejects.** Only *pending*, non-archived events can be decided. One approval record per event. On approval, required students are auto-registered:
   - club events: the club's members, filtered by department if departments were selected;
   - department-restricted events: students of those departments.
5. **Student browses and registers.** The server re-checks approval, archive state, end date, eligibility, duplicates and venue capacity inside a transaction.
6. **Attendance.** The organizer scans a QR code or student number. This only works for their own approved event, on a day it is running. A **login scan is required before a logout scan**. "Present" means both login and logout were recorded.
7. **Feedback.** Allowed for approved events that have started. Every category must be rated 1–5.
8. **Archiving.** Soft delete keeps registrations, and restoring re-runs auto-registration. Users must be archived before they can be permanently deleted.

## 3. Logic and functionality issues found and fixed

| # | Issue | Fix |
|---|---|---|
| L1 | Archived events were still listed and open for registration for students. | `deleted_at IS NULL` is applied on all student pages and enforced server-side at registration. |
| L2 | Registration had no server-side check for eligibility, capacity, approval status or end date. | Transactional checks were added, using a shared `sems_student_event_access()`. |
| L3 | Events could end before they start; event #68 in the dump does. | Date validation was added; start must be at least now. |
| L4 | Admin could re-approve or re-reject already-decided events, and duplicate `event_approvals` rows piled up (`ON DUPLICATE KEY` never fired because there is no unique key). | Only pending events can be decided, and the approval row is replaced instead of duplicated. |
| L5 | Club auto-registration ignored the departments the organizer selected. | Shared `sems_auto_register_event()` applies the department filter. |
| L6 | Archiving an event deleted all of its registrations, so restoring lost them. | Archiving keeps registrations, and restoring re-runs auto-registration. |
| L7 | "Approved by" was always blank because it read the `profiles` table instead of `admin`. | Fixed join. |
| L8 | Admin "Edit role" wiped org/club memberships and left orphaned or missing profile rows. | Rewritten to run in a transaction: the profile row moves between tables, membership rules are enforced, and the email is validated. |
| L9 | Permanent delete worked on non-archived users and in an order that failed. | Users must be archived first; deletion relies on FK cascades. |
| L10 | QR scan crashed with a duplicate-key error on the 2nd day of multi-day events. | The existing-row lookup is per event+user and uses `FOR UPDATE`. |
| L11 | A logout could be recorded with no login, a row that can never count as Present. | Rejected with a clear message. Organizers can still override on the Attendance page. |
| L12 | Feedback accepted missing or out-of-range ratings. | Validated server-side, with a client-side check. |
| L13 | Registration dropdown polling called `/api/get_dropdown_data.php`, which returned 404. | Points to `/includes/get_dropdown_data.php`. |
| L14 | `student_attendance.php` loaded `/JS/student_attendance.js`, which 404s on case-sensitive (Linux) hosts. | Path corrected to `/js/`. |
| L15 | Opening the organizer Registrations page ran a **global DELETE** of registrations on every page view. | Removed. It was redundant (FK cascade plus visibility guard) and a write on GET. |
| L16 | Password rules were inconsistent: the registration checklist showed uppercase and number but the server didn't require them, and admins only needed 8 characters. | Registration (client and server) and admin password changes now require 8+ characters, an uppercase letter, a number and a symbol, the same rule as organizers. |
| L17 | Student settings: no validation, no Post/Redirect/Get (refresh re-submitted), no session regeneration after a password change. | Added. |

## 4. Security findings

| Severity | Finding | Status |
|---|---|---|
| **CRITICAL** | Anyone could register as **admin** by leaving the admin key empty; the check was skipped. Reproduced locally. | **Fixed.** The key is required and compared with `hash_equals`. Admin self-registration is disabled when no key is configured. |
| **CRITICAL** | Admin secret key hard-coded in source and git history (`includes/auth.php`). | **Fixed in code** (moved to `includes/config.local.php` or `SEMS_ADMIN_SECRET`). **You must rotate it:** it remains in git history (e.g. commit `92ec63d`). |
| HIGH | IDOR: any organizer could record attendance for any event, including other orgs' pending events. Reproduced. | **Fixed.** Event ownership, approved, not archived and running today are all checked server-side. |
| HIGH | Stored XSS through student names and event data in the QR scanner and student attendance JS (`innerHTML`). | **Fixed** (escaped). |
| HIGH | Chat uploads kept the client's file extension, so `.html`, `.svg`, `.phar` etc. could be planted under the web root. | **Fixed.** Type is detected from content, the extension is derived from it, names are random, and an `.htaccess` blocks script execution. |
| HIGH | Students could register for archived, pending or ineligible events by POSTing an id. | **Fixed** (L1/L2). |
| MEDIUM | No CSRF protection on almost all forms and AJAX endpoints. | **Fixed globally.** Same-origin (Origin/Referer) check on every non-GET request plus `SameSite=Lax` cookies. |
| MEDIUM | Session fixation; no idle timeout; cookies not HttpOnly/SameSite. | **Fixed** (`includes/security.php`). |
| MEDIUM | No login brute-force protection; login errors revealed whether an email exists. | **Fixed.** 5 attempts per 15 min per email+IP and 30 per IP; a generic error message. |
| MEDIUM | Database and exception messages (SQL, paths) shown to users. | **Fixed.** Errors are logged server-side and users see generic messages (details only with `debug`). |
| MEDIUM | Uploaded images not validated (any file stored as profile or logo; SVG logos allowed). | **Fixed.** Content-checked JPG/PNG/GIF/WEBP only, with size limits. |
| MEDIUM | `database/*.sql` dump and `.git` reachable over HTTP; directory listing enabled. | **Fixed** with `.htaccess` (Apache). See §8: not verifiable without Apache. |
| MEDIUM | Predictable QR tokens (`USER_<id>`), so anyone could forge a QR code for another student. | **Fixed for new tokens** (random suffix). **Existing tokens in the DB are still the old format**; see recommendation N4. |
| LOW | Admin's own name printed unescaped in admin headers. | Fixed. |
| LOW | `check_snum.php` allowed unlimited student-number lookups (enumeration). | Rate-limited (60 per 5 min). |
| LOW | Missing security headers. | `nosniff`, `X-Frame-Options`, `Referrer-Policy` and `Permissions-Policy` were added. |
| INFO | No Content-Security-Policy. | Not added: Tailwind Play CDN and inline scripts would need refactoring first. |
| INFO | Logout is a GET link. | Acceptable with SameSite cookies; noted only. |
| INFO | Organizer settings limits password attempts per session, which a new session bypasses. | Noted. Login itself is now rate-limited by IP. |

## 5. UI/UX changes (minimal, no redesign)

The existing interface is already modern and consistent, so no redesign was done. Changes:

- **Approvals page:** cards overflowed the screen on phones because long titles stretched the grid. Fixed with `minmax(0,1fr)`, and the date/time row now wraps.
- **Login and registration:** removed the Facebook, Google and LinkedIn buttons. They were plain `<div>`s that did nothing, which misleads users.
- **Registration:** the password checklist is now enforced before submitting.
- **Admin Edit Role modal:** students and organizers can be given an Organization and a Club. For organizers they are mutually exclusive, with a hint.
- **Feedback:** the form tells the user which ratings are missing instead of failing on the server.
- Clearer validation and error messages across settings and registration.

## 6. Responsiveness results

An automated Chromium sweep logged in as each role and loaded **26 pages** (24 role pages, landing and sign-in) at **375×800 (mobile), 768×1024 (tablet) and 1366×800 (desktop)**, 78 combinations in total.

- **Horizontal overflow:** 1 page before the fix (Approvals on mobile); **0 after**.
- **Interactions checked on mobile:**
  - the sidebar drawer opens;
  - the registration form fits without overflow;
  - the approval details modal fits and its actions are reachable.
- Data tables already use horizontal-scroll wrappers, or switch to card lists on small screens.

## 7. Testing performed

| Test | Result |
|---|---|
| `php -l` on all 39 PHP files | 0 errors |
| `node --check` on all 25 JS files | 0 errors |
| Smoke test: every role page per role, checked for PHP errors and status codes | 24/24 return 200 with no PHP errors |
| Exploit and regression suite (24 checks) | **24/24 pass** |
| Registration flow: weak password, valid signup, login, malicious image | 4/4 pass |
| Browser console and network errors (78 page/size loads) | None, apart from the test harness's own face-api stub |
| PHP server log | No warnings, notices or fatal errors |

The exploit and regression suite covered:

- admin registration without a key, and with the old leaked key;
- cross-origin POST and AJAX;
- students opening admin or organizer pages;
- registering for archived, pending and eligible events;
- chat `.html` upload, and a `.php` file disguised as a PNG (stored as `.png`);
- QR scan on a foreign event, an ended event, logout before login, login, duplicate login and logout;
- role changes in both directions, and an organizer with both an org and a club;
- deleting an active user, and an admin acting on themself;
- the login lockout.

## 8. Not verified (stated honestly)

- **Apache `.htaccess` rules**: blocking the dump, `.git` and uploads. Tests used PHP's built-in server, which ignores `.htaccess`. Check these on your real server, e.g. `/database/sems%20(1).sql` must return 403/404. **On Nginx these files do nothing**, and equivalent rules are needed.
- **Camera, QR decoding and face recognition** on real devices; headless browsers have no camera.
- **Email sending (`mail()`)** and HTTPS-only cookie behaviour, since tests ran over plain HTTP.
- **Production database**: schema drift versus the dump has not been checked.
- **CDN-loaded pages:** CDNs are blocked in this sandbox, so the browser tests served the same libraries from npm (Tailwind v3 compiled per page). Rendering should match, but was not tested against the live CDNs.

## 9. Recommendations

### Necessary (do these before deploying)

1. **Rotate the admin secret.** Create `includes/config.local.php` from `config.local.example.php` (or set `SEMS_ADMIN_SECRET`). Admin self-registration stays **disabled** until a key is set, which is the safe default.
2. **Configure DB credentials** the same way. Defaults are `localhost`, `root` and an empty password.
3. **Remove sensitive files from git:** `git rm --cached "database/sems (1).sql"` and the files in `uploads/chat/`. They contain real users' data, password hashes and uploaded files. `.gitignore` now prevents new uploads from being added, but already-tracked files stay tracked.
4. **Re-issue old QR tokens.** Existing students still have forgeable `USER_<id>` values. Back up first and run on production only once you approve:
   ```sql
   UPDATE student_qr_codes
   SET qr_value = CONCAT('USER_', user_id, '_', LOWER(HEX(RANDOM_BYTES(12))))
   WHERE qr_value REGEXP '^USER_[0-9]+$';
   ```
   This was tested as a read-only SELECT on the local copy, where it matched 7 rows. `RANDOM_BYTES` needs MySQL 5.6.17+ or MariaDB 10.10+. Students' "My QR" page will then show the new code, and any printed codes must be reprinted.
5. **Verify the `.htaccess` rules on the real server** (see §8).

### Optional (improvements)

- **Performance:** pages are 0.2–7.5 MB because every image is inlined as base64 (`organizer_attendance` is about 7.4 MB). Serve images through a cached endpoint (one already exists, `includes/get_avatar.php`) or store them as files.
- Add a unique key on `event_approvals(event_id)` and on `attendance(event_id, user_id, scan_time)` if per-day attendance is wanted.
- Replace the Tailwind Play CDN with a compiled CSS file. This makes pages faster and enables a strict Content-Security-Policy.
- Move the hard-coded organization and department name maps in `organizer_event.php` and `student_feedback.php` to database lookups.
- The sign-in page shows fixed marketing stats ("500+ Events, 10k+ Users, 98% Satisfied"); consider real numbers or removing them.
- Notifications are only shown to students; organizers get no notification when their event is approved or rejected.
- Extract the repeated sidebar and header markup into shared includes to reduce duplication.

## 10. Assessment

| Area | Before | After | Notes |
|---|---|---|---|
| **Functionality** | Fair | Good | All role pages load cleanly; broken endpoints and crashes fixed. |
| **Business logic** | Weak | Good | Approval, registration, attendance and role rules are now enforced server-side in one shared place. |
| **System architecture** | Fair | Fair | A simple page-per-file PHP structure. Now has shared config, security bootstrap and event rules, but still has a lot of duplicated markup. |
| **Security** | **Poor** (critical admin takeover, IDOR, XSS, no CSRF) | Good | Pending: key rotation, removing the dump from git, re-issuing QR tokens, and checking `.htaccess` on the real server. |
| **Database** | Fair | Fair | Good FK cascades; missing some unique keys; images as BLOBs inflate pages. |
| **UI/UX** | Good | Good | Already modern; fixed misleading buttons and unclear validation. |
| **Responsiveness** | Good | Very good | 0 overflow across 78 page/size combinations. |
| **Maintainability** | Fair | Fair+ | Helpers reduce copy-paste. Large inline pages and mixed-language comments remain. |

### New files

- `includes/security.php`: session hardening, headers, CSRF and helpers.
- `includes/config.php` and `includes/config.local.example.php`: configuration without secrets in code.
- `includes/event_helpers.php`: shared event eligibility and auto-registration rules.
- `.htaccess`, `database/.htaccess` and an updated `uploads/chat/.htaccess`: access and execution blocking.
- `.gitignore`

### Modified files

42 existing files, about 900 lines added and 650 removed. See `git diff`.
