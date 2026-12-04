# SEMS — School Event Management System

A web app for managing school events. It has three roles:

- **Students** browse and register for events, show their QR code for attendance and give feedback.
- **Organizers** represent one Organization or one Club. They create events, track registrations, scan attendance and view analytics.
- **Admins** approve or reject events and manage users, organizations, clubs, departments and venues.

There is also chat between students and organizers, and between organizers and admins.

## Tech stack

- PHP 8 with PDO, and MySQL / MariaDB. There is no framework and no build step.
- Tailwind CSS, Font Awesome, lucide and Chart.js, loaded from CDNs.
- Vanilla JavaScript (`/js`) and per-page CSS (`/CSS`).
- face-api.js models in `/weights`, used for the face check during attendance.

## Project structure

```
admin/        Admin pages
organizer/    Organizer pages
student/      Student pages
includes/     Auth, DB connection, config, security bootstrap, chat APIs, shared helpers
js/  CSS/     Page scripts and styles
assets/       Icons and images
weights/      face-api.js model files
database/     SQL dump (schema + data)
uploads/chat/ Chat attachments (not tracked in git)
```

## Requirements

- PHP 8.0 or newer, with the `pdo_mysql`, `fileinfo` and `mbstring` extensions.
- MySQL 5.7+ or MariaDB 10.4+.
- Apache with `.htaccess` enabled (`AllowOverride All`). XAMPP works. If you use Nginx, see [Security notes](#security-notes).
- HTTPS in production. Phone browsers only allow camera access on HTTPS, and the QR scanner needs the camera.

## Setup

1. **Put the project in the web root.** The app uses absolute paths like `/CSS/...` and `/includes/...`, so it must be served from the domain root, e.g. `http://localhost/`, not `http://localhost/sems/`.

2. **Create the database and import the dump.**
   ```bash
   mysql -u root -p -e "CREATE DATABASE sems CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
   ```
   ```bash
   mysql -u root -p sems < "database/sems (1).sql"
   ```

3. **Create the config file.** Copy the example:
   ```bash
   cp includes/config.local.example.php includes/config.local.php
   ```
   Then edit `includes/config.local.php`:

   | Key | Meaning |
   |---|---|
   | `db_host`, `db_port`, `db_name`, `db_user`, `db_pass` | Database connection |
   | `admin_secret` | Secret needed to register an **admin** account. Leave it empty to turn off admin self-registration. |
   | `debug` | `true` shows database error details. Keep it `false` in production. |
   | `session_idle` | Seconds of inactivity before automatic logout (default 14400 = 4 hours) |

   Instead of the file, you can use environment variables: `SEMS_DB_HOST`, `SEMS_DB_PORT`, `SEMS_DB_NAME`, `SEMS_DB_USER`, `SEMS_DB_PASS`, `SEMS_ADMIN_SECRET`, `SEMS_DEBUG` and `SEMS_SESSION_IDLE`. Values in `config.local.php` take priority.

   **Never commit `config.local.php`.** It is already listed in `.gitignore`.

4. **Make `uploads/chat/` writable** by the web server user, so chat attachments can be saved.

5. **Open the site** and sign in or register at `/includes/auth.php`.

## Before deploying — checklist

1. **Set a new admin secret** in `includes/config.local.php`. Until you set one, admin self-registration stays off. Treat the old key as compromised, because it is still in git history. Once all admin accounts exist, you can set it back to empty.
2. **Set the database login details** in the same file. Don't use `root` with an empty password in production.
3. **Stop tracking the database dump and chat uploads in git.** They contain real users' data. Run these, then commit the removal:
   ```bash
   git rm --cached "database/sems (1).sql"
   ```
   ```bash
   git rm -r --cached uploads/chat
   git add uploads/chat/.htaccess
   ```
   The second pair stops tracking the chat uploads but keeps the folder's protection file. The files stay on disk; they are only removed from git.
4. **Re-issue existing students' QR codes.** Older accounts still have guessable codes (`USER_<id>`). **Back up the database first**, then run:
   ```sql
   UPDATE student_qr_codes
   SET qr_value = CONCAT('USER_', user_id, '_', LOWER(HEX(RANDOM_BYTES(12))))
   WHERE qr_value REGEXP '^USER_[0-9]+$';
   ```
   This needs MySQL 5.6.17+ or MariaDB 10.10+. Students' **My QR** page will then show the new code. Any printed codes must be reprinted.
5. **Check the `.htaccess` rules on the real server.** Each of these URLs must return **403 or 404**:
   - `/database/sems%20(1).sql`
   - `/.git/config`
   - `/includes/config.local.php`
   - any `.php` file under `/uploads/chat/`

## Security notes

- Every page loads `includes/security.php` instead of calling `session_start()` directly. It provides:
  - hardened session cookies and an idle timeout;
  - security headers;
  - a same-origin check that blocks cross-site form posts (CSRF);
  - helpers for safe uploads, rate limiting and error messages.
- Login, registration and student-number lookups are rate-limited. The counters are stored in the system temp folder.
- Database errors are written to the PHP error log, not shown to users.
- The `.htaccess` files only work on **Apache**. On Nginx, add equivalent rules that:
  - deny `/database/`, `/.git` and `config.local*.php`;
  - stop PHP from running inside `/uploads/`.

## Audit report

See [`SEMS_AUDIT_REPORT.md`](SEMS_AUDIT_REPORT.md) for the full audit. It covers the issues found and fixed, security findings by severity, test results, what could not be verified, and recommendations.
