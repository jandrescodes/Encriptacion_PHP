# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Custom PHP MVC authentication system built with Composer, a lightweight router, and role-based access control.

- **Server:** XAMPP (Apache + MySQL) at `http://localhost/Encriptacion_PHP/public`
- **PHP:** >= 8.4
- **Database:** MySQL/MariaDB (import `database/schema.sql` to initialize)
- **Dependencies:** Composer — `phpmailer/phpmailer`, `vlucas/phpdotenv`, `phpunit/phpunit` (dev)

## Setup

```bash
# 1. Install dependencies
composer install

# 2. Copy environment config
cp .env.example .env
# Edit .env with your DB credentials and SMTP settings

# 3. Import database schema
mysql -u root -p < database/schema.sql

# 4. (Optional) Load seed data
mysql -u root -p < database/seeds.sql

# 5. Start XAMPP Apache and MySQL services
```

No build step needed — PHP files are served directly by Apache.

## Environment Variables (.env)

```
DB_HOST=localhost
DB_USERNAME=root
DB_PASSWORD=
DB_DATABASE=login

SMTP_HOST=smtp.gmail.com
SMTP_USERNAME=your@email.com
SMTP_PASSWORD=your_app_password
SMTP_PORT=587

APP_URL=http://localhost/Encriptacion_PHP/public
APP_TIMEZONE=America/Bogota
APP_VERSION=1.19.0

OAUTH_GOOGLE_ENABLED=false
OAUTH_GOOGLE_CLIENT_ID=
OAUTH_GOOGLE_CLIENT_SECRET=
OAUTH_GOOGLE_REDIRECT_URI=http://localhost/Encriptacion_PHP/public/auth/google/callback

CACHE_ENABLED=true
CACHE_TTL_USERS=60
CACHE_DRIVER=file
CACHE_VERSION=v1
SESSION_DRIVER=file

REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_USERNAME=
REDIS_PASSWORD=
REDIS_DB=0
REDIS_PREFIX=encphp:
REDIS_CONNECT_TIMEOUT=0.2
REDIS_READ_TIMEOUT=0.5

REMEMBER_ME_ENABLED=true
REMEMBER_ME_TTL=2592000

SESSION_TIMEOUT=1800

ACTIVE_SESSIONS_ENABLED=true

LOGIN_LOCKOUT_ENABLED=true
LOGIN_MAX_ATTEMPTS=5
LOGIN_LOCKOUT_MINUTES=15

LOGIN_IP_THROTTLE_ENABLED=false
LOGIN_IP_MAX_ATTEMPTS=20
LOGIN_IP_WINDOW=900
```

The `.env` file is loaded by `vlucas/phpdotenv` in `app/Config/config.php`, which also defines the `APP_URL` constant and the `env()` helper.

- `APP_VERSION` — displayed in the shared footer
- `CACHE_DRIVER` — `file` (default) or `redis` (needs `ext-redis` + a Redis/Valkey server; see `docs/redis/redis.conf.example`). With Redis unreachable the app keeps working without cache
- `CACHE_VERSION` — namespace version in Redis keys; bump it to invalidate the whole cache without `FLUSHDB`
- `SESSION_DRIVER` — `file` (default) or `redis` (native phpredis handler, locking, `use_strict_mode=1`; falls back to files if Redis is down)
- `REDIS_*` — connection (host, port, ACL user/password, db, key prefix `[a-z0-9_:-]`, short connect/read timeouts in seconds); only read when a Redis feature is enabled
- `LOGIN_IP_THROTTLE_ENABLED` / `LOGIN_IP_MAX_ATTEMPTS` / `LOGIN_IP_WINDOW` — per-IP login throttle in Redis (default off, 20 attempts per 900 s); independent of `LOGIN_MAX_ATTEMPTS`, fails open if Redis is down
- `REMEMBER_ME_ENABLED` — enable/disable persistent login via cookie (default `true`)
- `REMEMBER_ME_TTL` — cookie + token lifetime in seconds (default `2592000` = 30 days)
- `SESSION_TIMEOUT` — inactivity expiry in seconds (default `1800` = 30 min)
- `ACTIVE_SESSIONS_ENABLED` — enable/disable active-session tracking and server-side revocation (default `true`)
- `LOGIN_LOCKOUT_ENABLED` — enable/disable account lockout (default `true`)
- `LOGIN_MAX_ATTEMPTS` — failed attempts before lock (default `5`)
- `LOGIN_LOCKOUT_MINUTES` — lock duration in minutes (default `15`)
- `OAUTH_GOOGLE_ENABLED` — enable/disable "Continue with Google" login (default `false`)
- `OAUTH_GOOGLE_CLIENT_ID` / `OAUTH_GOOGLE_CLIENT_SECRET` / `OAUTH_GOOGLE_REDIRECT_URI` — Google Cloud OAuth 2.0 credentials (see `README.md` → "Google OAuth Setup"; the redirect URI must be added to the Google Console app before enabling)

## Architecture

### Request Flow

```
Browser → public/index.php → App\Core\Router → Controller::method()
       → App\Core\Controller::render() → views/layouts/header.php + view + views/layouts/footer.php
```

`public/index.php` bootstraps autoload, creates the router with the DB connection, loads `routes/web.php`, and dispatches by HTTP method + URI path.

### URL Scheme

| URL                            | Controller method                                                                |
| ------------------------------ | -------------------------------------------------------------------------------- |
| `/`                            | `HomeController::index()`                                                        |
| `/login`                       | `AuthController::login()`                                                        |
| `/logout`                      | `AuthController::logout()`                                                       |
| `GET /auth/google`             | `AuthController::googleLogin()` — feature-flagged by `OAUTH_GOOGLE_ENABLED`      |
| `GET /auth/google/callback`    | `AuthController::googleCallback()` — OAuth redirect target; also feature-flagged |
| `/forgot-password`             | `AuthController::forgotPassword()`                                               |
| `/reset-password?token=...`    | `AuthController::resetPassword()`                                                |
| `/profile`                     | `ProfileController::profile()`                                                   |
| `POST /profile/password`       | `ProfileController::changePassword()`                                            |
| `/users`                       | `UserController::index()`                                                        |
| `/users/create`                | `UserController::create()`                                                       |
| `/users/edit?id=X`             | `UserController::edit()`                                                         |
| `POST /users/delete`           | `UserController::delete()`                                                       |
| `/activity-logs`               | `ActivityLogController::index()`                                                 |
| `GET /activity-logs/data`      | `ActivityLogController::data()`                                                  |
| `/sessions`                    | `SessionController::index()`                                                     |
| `POST /sessions/revoke`        | `SessionController::revoke()`                                                    |
| `POST /sessions/revoke-others` | `SessionController::revokeOthers()`                                              |

### Key Files

| Path                                       | Purpose                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| ------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `public/index.php`                         | Front controller — bootstraps autoload, router, and dispatches requests                                                                                                                                                                                                                                                                                                                                                                        |
| `public/.htaccess`                         | Apache rewrite rules + HTTP Security Headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `CSP`, etc.) via `mod_headers`                                                                                                                                                                                                                                                                                                   |
| `routes/web.php`                           | All route definitions — GET/POST mapped to controller methods                                                                                                                                                                                                                                                                                                                                                                                  |
| `app/Config/config.php`                    | Loads `.env` via phpdotenv; defines `APP_URL` constant and `env()` helper                                                                                                                                                                                                                                                                                                                                                                      |
| `app/Config/database.php`                  | `App\Config\Database` singleton — `Database::getConnection()` returns the shared `\mysqli` instance (`utf8mb4`); a connection failure is logged and answers 503 with the error view                                                                                                                                                                                                                                                                                                                                            |
| `app/Config/cache.php`                     | Cache bootstrap; exposes `appCache()` with graceful fallback when cache dir is not writable                                                                                                                                                                                                                                                                                                                                                    |
| `app/Config/session.php`                   | `configure_session_storage()` — switches PHP sessions to Redis (or `'files'` on fallback); called before `session_start_secure()`                                                                                                                                                                                                                                                                                                              |
| `app/Config/autoload.php`                  | Bootstrap entry point: sets timezone, loads cache + database, defines `session_start_secure()` helper (httponly + samesite + secure), starts session, calls `Auth::restoreFromCookie()`                                                                                                                                                                                                                                                        |
| `app/Core/Router.php`                      | `App\Core\Router` — registers GET/POST routes, strips APP_URL base path, runs each route's middleware chain (declared with `group([...], fn)` in `routes/web.php`) and then dispatches to the controller; `middlewareFor()`/`routes()` expose the chain for tests                                                                                                                                                                              |
| `app/Core/Flash.php`                       | `App\Core\Flash` — `success/error/warning/info(string)` write the toast into `$_SESSION['message']`/`['icon']`; `pull()` returns and consumes it (read by `views/layouts/messages.php`)                                                                                                                                                                                                                                                        |
| `app/Core/Controller.php`                  | Abstract base — `render(string $view, array $data, bool $protected)`, `redirect(string $path)`, `verifyCsrf()`; builds `$this->audit` (`AuditLog`, injectable through the constructor)                                                                                                                                                                                                                                                         |
| `app/Core/Model.php`                       | Abstract base — holds `protected \mysqli $db`                                                                                                                                                                                                                                                                                                                                                                                                  |
| `app/Core/Auth.php`                        | `App\Core\Auth` — credential verify, remember-me token issue/consume/clear, password reset tokens (stored as SHA-256 hash), `restoreFromCookie()`, lockout methods                                                                                                                                                                                                                                                                             |
| `app/Model/LoginAttempt.php`               | `App\Model\LoginAttempt` — atomic `registerFailure()` via `INSERT ... ON DUPLICATE KEY UPDATE`, `lockedSecondsRemaining()`, `clear()`, `getLockedCount(): int`; `identifier` is the PK (no surrogate id)                                                                                                                                                                                                                                       |
| `app/Core/Csrf.php`                        | `App\Core\Csrf` — `token()` generates/returns session CSRF token; `verify()` validates `$_POST['_csrf']` with `hash_equals()`                                                                                                                                                                                                                                                                                                                  |
| `app/Middleware/*Middleware.php`           | `Middleware` interface (`handle(\mysqli)`) plus `TimeoutMiddleware`, `ActiveSessionMiddleware` (checks the `session_token` hash against `user_sessions`; destroys the session and redirects to `/login` if revoked), `AuthenticateMiddleware` and `AdminMiddleware`; controllers never call them — the order `Timeout → ActiveSession → Authenticate [→ Admin]` is declared per route group                                                    |
| `app/Controller/AuthController.php`        | All auth logic: login, logout, forgotPassword, resetPassword, and Google OAuth entry points `googleLogin()` (GET /auth/google) + `googleCallback()` (GET /auth/google/callback), both feature-flagged by `OAUTH_GOOGLE_ENABLED`                                                                                                                                                                                                                |
| `app/Controller/HomeController.php`        | Dashboard: applies timeout + auth middleware, instancia `User`/`ActivityLog`/`LoginAttempt` para pasar métricas reales a la vista                                                                                                                                                                                                                                                                                                              |
| `app/Controller/ProfileController.php`     | User profile: `profile()` (edit info) and `changePassword()` — any authenticated user; `$id` always from `$_SESSION['user_id']`                                                                                                                                                                                                                                                                                                                |
| `app/Controller/UserController.php`        | Full user CRUD — guarded by `admin()` middleware; `create()`/`edit()` stash non-password fields in `$_SESSION['old']` on validation failure and rehydrate the form on redirect (old-input retention)                                                                                                                                                                                                                                           |
| `app/Controller/ActivityLogController.php` | Audit log viewer — `index()` GET `/activity-logs` (HTML, guarded by `admin()`); `data()` GET `/activity-logs/data` (JSON endpoint for DataTables server-side); private `sanitizeFilters(array): array`                                                                                                                                                                                                                                         |
| `app/Controller/SessionController.php`     | Active sessions management — `index()` lists the authenticated user's sessions; `revoke()` deletes one session by id (scoped to `user_id`); `revokeOthers()` deletes all sessions except the current one; private `guard()` (timeout + session + auth) and `currentTokenHash()`                                                                                                                                                                |
| `app/Model/User.php`                       | `App\Model\User` — all DB queries via MySQLi prepared statements; `updateProfile()` (info only, no password/is_admin), `getAll()` (explicit columns, never password or remember hashes), `hasPassword()` (false for Google-only accounts), `getPasswordById()`, `updatePasswordProfile()` (by id), `getTotalCount(): int`, OAuth helpers `getByOAuth()`, `findByEmail()`, `getByEmailForLogin()`, `insertOAuthUser()`, `linkOAuthProvider()`, `unlinkOAuthProvider()`, `generateUniqueUsername()`, `rejectPasswordLogin()` (OAuth users have `password = NULL`)    |
| `app/Model/ActivityLog.php`                | `App\Model\ActivityLog` — `getAll(array $filters = [], ?int $limit = null, ?int $offset = null): array` (LEFT JOIN users, dynamic WHERE, prepared statements), `getTotalCount(array $filters = []): int`, `getCountTodayByEvent(string): int`, `getRecentEvents(int=5): array`; private `buildWhere(array): array`; event constants                                                                                                            |
| `app/Model/UserSession.php`                | `App\Model\UserSession` — `create()`/static `createTo(\mysqli, ...)` (stores SHA-256 hash of the session token, never raw), `touch(hash)` (updates `last_activity`), `existsActive(hash, ttl): bool`, `getForUser(userId, currentHash, ttl): array` (omits expired rows; marks `is_current` via hash comparison in SQL), `revoke(id, userId): bool` (scoped to owner), `revokeAllExcept(userId, currentHash): int`, `deleteByTokenHash(hash)`, `purgeExpired(ttl): int` |
| `app/Service/GoogleOAuthService.php`       | `App\Service\GoogleOAuthService` — pure-PHP OAuth 2.0 + OpenID Connect client (no libraries): `buildAuthorizationUrl(state)`, `exchangeCodeForTokens(code)`, `fetchUserInfo(accessToken)`; cURL hardened (SSL verify, timeouts, `client_secret` only via `env()`, never logged). Credentials from `OAUTH_GOOGLE_CLIENT_ID`/`OAUTH_GOOGLE_CLIENT_SECRET`/`OAUTH_GOOGLE_REDIRECT_URI`                                                            |
| `app/Service/LoginThrottle.php`            | Per-IP login attempt limit in Redis (`MULTI` + `INCR` + `EXPIRE NX`, SHA-256 of the IP in the key); `hit(ip)` returns 0 or the seconds to wait; `fromEnv()` is null when disabled/unavailable                                                                                                                                                                                                                                                  |
| `app/Service/AuditLog.php`                 | `record(string $event, string $description, ?int $userId = null)` — inserts into `activity_logs` with the request IP; a failure goes to `error_log()` and never aborts the request. Replaces the old static `ActivityLog::log()`                                                                                                                                                                                                               |
| `app/Service/PasswordPolicy.php`           | `MIN_LENGTH = 8` and `validate(string): ?string` — the one place for the password rule (reset, profile, user CRUD, `minlength` in the profile view)                                                                                                                                                                                                                                                                                            |
| `app/Service/UserValidator.php`            | `validate($data, $excludeId, emailRequired, passwordRequired): ?string` — names, username, email format, password rule and email/username uniqueness; used by `UserController` (password required on create) and `ProfileController` (email required) |
| `app/Policy/UserPolicy.php`                | `canDelete($actorId, $targetId)` and `canSetAdminFlag($actorId, $targetId, $isAdmin)` — admin self-protection rules used by `UserController`                                                                                                                                                                                                                                                                                                   |
| `app/Service/SessionIssuer.php`            | `issue(array $user, bool $viaRemember = false): string` — the single place that opens a session (password, Google, remember-me): regenerates the id only if a PHP session is active, writes `user_id` (int), `name`, `is_admin` (bool), `last_activity`, `session_token`, and inserts the `user_sessions` row only when `ACTIVE_SESSIONS_ENABLED` (purging expired rows first and truncating the user agent to 255 characters)                                                                                              |
| `app/Service/LoginService.php`             | Password login rules: IP throttle → empty fields → lockout → OAuth-only rejection → credentials → failure counter / `login_failed` or session + `login_success`; returns `LoginResult` (`ok`, `message`, `icon`, `user`); the controller keeps CSRF, flash, remember cookie and redirect                                                                                                                                                       |
| `app/Service/OAuthAccountResolver.php`     | `resolve(array $googleUser): ?array` — finds the linked user, links by verified email, or creates the Google account                                                                                                                                                                                                                                                                                                                           |
| `app/Service/RememberCookie.php`           | `set()`/`clear()` for the `remember_me` cookie (`HttpOnly`, `SameSite=Strict`, `Secure` on HTTPS) — the only `setcookie` for it                                                                                                                                                                                                                                                                                                                |
| `app/Service/MailerService.php`            | PHPMailer encapsulation — SMTP via STARTTLS                                                                                                                                                                                                                                                                                                                                                                                                    |
| `views/layouts/header.php`                 | Shared `<head>` + nav for all protected pages; accepts `$pageTitle`, `$favicon`, `$bodyClass`, `$useDataTables`, `$pageStyles`                                                                                                                                                                                                                                                                                                                 |
| `views/layouts/footer.php`                 | Shared footer with version; accepts `$useDataTables`, `$pageScripts`                                                                                                                                                                                                                                                                                                                                                                           |
| `views/layouts/messages.php`               | Centralized SweetAlert2 toast notification logic                                                                                                                                                                                                                                                                                                                                                                                               |
| `views/home/index.php`                     | Dashboard — hero + 4 stat-cards (usuarios totales, logins hoy, fallos hoy, cuentas bloqueadas) + tabla Bootstrap de últimos 5 eventos del audit log; sin DataTables; wrapped by shared layout via `protected: true`                                                                                                                                                                                                                            |
| `views/auth/`                              | Standalone auth views (login, forgot-password, reset-password) — include their own `<head>`; assets self-hosted (no external CDN)                                                                                                                                                                                                                                                                                                              |
| `views/profile/index.php`                  | Unified profile view — two independent forms: edit info (`POST /profile`) and change password (`POST /profile/password`); each with its own `_csrf` token                                                                                                                                                                                                                                                                                      |
| `views/activity-log/index.php`             | Audit log view — Bootstrap table with DataTables server-side; `<tbody>` vacío (AJAX); formulario de filtros colapsable (evento, username, date_from, date_to); badge warning cuando hay filtros activos; badges por tipo de evento; wrapped by shared layout                                                                                                                                                                                   |
| `views/user/`                              | Protected user CRUD views — wrapped by shared layout                                                                                                                                                                                                                                                                                                                                                                                           |
| `views/session/index.php`                  | Active sessions view — table of the user's sessions (device/browser, IP, created, last activity, current-session badge); "Close all other sessions" form shown only when more than one session exists; per-row revoke button disabled for the current session                                                                                                                                                                                  |
| `views/errors/`                            | Standalone error views (`404.php`, `403.php`, `500.php`) sharing `layout.php` — no app layout dependency; used by Router, AdminMiddleware and Database on failure                                                                                                                                                                                                                                                                              |
| `storage/.htaccess`                        | `Require all denied` — prevents direct web access to cache files                                                                                                                                                                                                                                                                                                                                                                               |
| `public/css/estilo.css`                    | Global styles + CSS palette variables (`--color-dark`, `--color-accent`)                                                                                                                                                                                                                                                                                                                                                                       |
| `public/css/layout-protected.css`          | Full-height flex layout for protected pages                                                                                                                                                                                                                                                                                                                                                                                                    |
| `public/js/users-table.js`                 | DataTables initialization — loaded only in `UserController::index()` via `pageScripts`                                                                                                                                                                                                                                                                                                                                                         |
| `public/js/users-delete.js`                | SweetAlert2 delete confirmation — loaded only in `UserController::index()` via `pageScripts`                                                                                                                                                                                                                                                                                                                                                   |
| `public/js/activity-logs-table.js`         | DataTables initialization for audit log — server-side processing (`serverSide: true`); `ajax.data` callback pasa filtros del formulario al endpoint `/activity-logs/data`; `searching: false`; order by date DESC, pageLength 25; Buttons + ColVis conservados                                                                                                                                                                                 |
| `public/js/sessions-revoke.js`             | SweetAlert2 confirmation for `.js-revoke-session` buttons — builds and submits a hidden POST form (`_csrf`, `session_id`, `btnrevoke`) to `/sessions/revoke` on confirm                                                                                                                                                                                                                                                                        |
| `database/schema.sql`                      | Current DB schema — `users`, `password_resets`, `login_attempts`, `activity_logs`, `user_sessions` tables                                                                                                                                                                                                                                                                                                                                      |
| `database/seeds.sql`                       | Sample users with bcrypt-hashed passwords                                                                                                                                                                                                                                                                                                                                                                                                      |

### Session Variables

Set on login (only after successful `password_verify()`), required for all protected pages:

- `$_SESSION['user_id']` — user ID
- `$_SESSION['name']` — display name (first_name)
- `$_SESSION['is_admin']` — boolean, controls admin menu visibility
- `$_SESSION['last_activity']` — Unix timestamp; updated on every request; used by `TimeoutMiddleware` to enforce inactivity expiry
- `$_SESSION['session_token']` — raw random token (`bin2hex(random_bytes(32))`) issued at login; SHA-256 hash is the row identity in `user_sessions`; used by `ActiveSessionMiddleware` to check revocation and by `SessionController` to identify the current session (`is_current`)

Flash notifications (rendered by `views/layouts/messages.php`):

- `$_SESSION['message']` — toast message text
- `$_SESSION['icon']` — SweetAlert2 icon type (`success`, `error`, `warning`, `info`)

Google OAuth one-shot flow:

- `$_SESSION['oauth_google_state']` — random `state` for the OAuth Authorization Code flow (`bin2hex(random_bytes(32))`); set in `googleLogin()`, read once + `unset()` in `googleCallback()` before any side effect, validated with `hash_equals()`

### Database Tables

- **users**: `id, first_name, last_name, email, username, password` (bcrypt, **NULLABLE since OAuth**), `is_admin (DEFAULT 0)`, `remember_token` (sha256 hash, nullable), `remember_token_expires` (datetime, nullable), `oauth_provider` (VARCHAR 20, nullable), `oauth_id` (VARCHAR 100, nullable)
  - `email` and `username` have UNIQUE constraints; `remember_token` has an index (`idx_remember_token`)
  - `password = NULL` marks a Google-only account — `rejectPasswordLogin()` blocks it before `password_verify()`; hybrid accounts (OAuth + later-set password) have both
  - Unique key `uq_oauth_provider_id` on (`oauth_provider`, `oauth_id`) — one Google account links to one local user
- **password_resets**: `id, email, token, created_at, expires_at, used`
- **login_attempts**: `identifier` (PRIMARY KEY — varchar, normalized lowercase), `attempts`, `locked_until` (datetime, nullable), `last_attempt`
  - No surrogate id — `identifier` is the natural key; one row per username tracked
  - Only created for usernames that exist in `users`; deleted on successful login or password reset
- **activity_logs**: `id, user_id` (INT NULL, FK → `users.id` ON DELETE SET NULL), `event` (VARCHAR 50), `description` (VARCHAR 255), `ip_address` (VARCHAR 45, supports IPv6), `created_at` (DATETIME DEFAULT CURRENT_TIMESTAMP)
  - Indexes on `created_at` and `user_id`; `user_id` NULL for unauthenticated events (e.g. failed login)
  - Immutable — no update/delete endpoints; records preserved when user is deleted via ON DELETE SET NULL
- **user_sessions**: `id, user_id` (INT, FK → `users.id` ON DELETE CASCADE), `token_hash` (CHAR 64, SHA-256 of the session token, UNIQUE), `ip_address` (VARCHAR 45, nullable), `user_agent` (VARCHAR 255, nullable), `via_remember` (TINYINT default 0), `created_at`, `last_activity` (both DATETIME DEFAULT CURRENT_TIMESTAMP)
  - Indexes on `user_id` and `last_activity`; one row per active login (created on password login and on remember-me auto-login)
  - Deleted on logout (`deleteByTokenHash`), on explicit revoke, and cascades when the user is deleted

## Frontend / Assets

### Color Palette

Defined as CSS variables in `public/css/estilo.css`:

- `--color-accent: #04a1fc` — blue (buttons, gradient end, hover)
- `--color-dark: #142e3d` — navy (navbars, card headers, gradient start)

Utility classes: `.btn-app-primary` (accent button with hover), `.hero` (full-height gradient section), `.feature-icon` (circular icon container), `body.dashboard` (flex column layout for dashboard).

### FontAwesome

Use only `public/css/all.min.css` (CSS + webfonts in `public/webfonts/`). The JS version (`fontawesome.js`) was removed — do not re-add it.

### Bootstrap

`public/css/bootstrap.css` + `public/js/bootstrap.min.js` + `public/js/popper.min.js`. `bootstrap.bundle.js` and `bootstrap.js` were removed.

**Load order:** `bootstrap.css` must be loaded before `estilo.css` so that `.btn-app-primary` overrides Bootstrap's `.btn` defaults correctly.

### DataTables

Loaded **only** on pages that set `$useDataTables = true`. The flag loads the full bundle in `header.php` (CSS) and `footer.php` (JS) — DataTables core + Buttons 2.4.2 + ColVis. App-specific init scripts are passed via `$pageScripts`.

- `/users` — `users-table.js` (Buttons collection: Copy, PDF, Excel, CSV, Print + ColVis; `no-export` class excludes the Actions column) + `users-delete.js`
- `/activity-logs` — `activity-logs-table.js` (same Buttons collection; all columns exported)
- PDF exports use `customize` with project palette (`#142e3d` header), title, subtitle, date and per-page footer
- **Never add new per-page Buttons assets via `$pageScripts`** — they are already bundled inside the `$useDataTables` block in `footer.php`

### Auth module (standalone views)

`views/auth/` pages are standalone (own `<head>`, no shared layout) and use `public/css/style.css` — **not** `estilo.css`.

- **Palette tokens live in `style.css:root`** (`--color-accent`, `--color-dark`, `--color-muted`, `--color-bg`, `--color-border`, `--color-text`, `--color-white`) — mirror of the accent/dark/muted tokens in `estilo.css`. Keep both in sync when changing the palette; do not hard-code hex values in auth CSS.
- **No font is actually loaded** — declare no custom `font-family` (Poppins/Exo were referenced but never fetched). Rely on the system font stack in `body`.
- **`sweetalert2.all.min.js` loads only when a flash toast exists** — the `<script>` lives inside `views/layouts/messages.php`, rendered only when `$_SESSION['message']` + `$_SESSION['icon']` are set; not in `<head>` and not unconditionally in the view footers. Auth views only load `main.js` + `main2.js` (no jQuery/Popper/Bootstrap JS — Bootstrap CSS is still used for layout utilities).
- **Accessibility baseline:** password inputs use `<label for>` (floating labels are real `<label>` elements, not `<h5>`); every field has `autocomplete` (`username`, `current-password`, `new-password`, `email`); the unique heading is an `<h1>`; `aria-hidden="true"` on decorative FontAwesome icons; the password-visibility toggle is a `<button type="button" aria-pressed aria-label>` handled in `public/js/main2.js` (event listener, no inline `onclick`). The password-reset form includes a visually-hidden `autocomplete="username"` field so password managers associate the account.
- **Keyboard focus:** inputs keep a `:focus-visible` accent outline independent of JS (the floating-label/underline `.focus` animation via `main.js` is a JS enhancement, not the only indicator); `prefers-reduced-motion: reduce` kills transitions/animations globally but state changes (label float, accent underline) persist via class toggling.
- **Touch targets:** the Remember-me checkbox is **24×24 px** (WCAG 2.5.8); the `.verPassword` toggle is a `<button>` styled with generous padding so its hit box also exceeds 24×24.
- **Contrast floor:** form labels/links use `--color-muted` (`#5f6b73`); the accent button uses **dark-colored text** (`--color-dark`) on the `--color-accent` background (white-on-accent is ~2.8:1 — below AA; do not regress to it).
- **Auth copy stays in English** (product decision) — do not translate the auth forms; they coexist with a Spanish dashboard by design.

### Per-page assets in layouts

`header.php` and `footer.php` support opt-in per-page assets:

- `$pageStyles` — array of CSS paths (relative to `APP_URL`) injected in `<head>` after DataTables CSS
- `$pageScripts` — array of JS paths (relative to `APP_URL`) injected in footer after DataTables JS
- `$useDataTables` — bool (default `false`) — enables DataTables CSS + JS bundle (core + Buttons 2.4.2 + ColVis); no additional variables needed for export buttons
- `$pageTitle` — string (default `'SecureAuth'`) — browser tab title
- `$favicon` — filename in `public/img/` (default `'usuario.png'`)
- `$bodyClass` — string added to `<body class="...">` (e.g. `'dashboard'`); also suppresses `mt-3` on `<main>`

### Cache

- Implementation: `libs/Cache/CacheInterface.php` with `FileCache` (default), `NullCache` (disabled/unavailable) and `RedisCache` (phpredis, `CACHE_DRIVER=redis`); `appCache()` in `app/Config/cache.php` picks one and `User` receives it via constructor (`?CacheInterface`)
- Redis: `libs/Redis/RedisConnector.php` (short timeouts, ACL auth, one connection/failure per request); keys `{REDIS_PREFIX}{CACHE_VERSION}:cache:{key}` with native TTL; `unserialize` with `allowed_classes=false`; any `RedisException` degrades to no-cache for the request (never HTTP 500)
- Cached queries: users listing (`App\Model\User::getAll()`) with key `users.all.v2`, plus Activity Log queries with `activity_log.*` keys and a 60-second TTL
- TTL: `CACHE_TTL_USERS` (seconds)
- Enable/disable: `CACHE_ENABLED=true|false`
- Invalidation: on `create`, `update`, `delete`, `updatePassword` in `app/Model/User.php`
- Runtime files (file driver): `storage/cache/*.cache`
- If the cache directory is not writable, cache is disabled for the request and a warning is logged (no HTTP 500)
- `login_attempts` (per-user lockout) and `user_sessions` (revocation source of truth) deliberately stay in MySQL: with Redis down they would fail open (brute force / revoked sessions accepted) and they rely on SQL listing + FK cascade. Rationale in `docs/redis/por-que-mysql.md`

## Security Patterns

- Passwords hashed with `password_hash($pass, PASSWORD_DEFAULT)` (bcrypt, cost 12 on PHP 8.4; older cost-10 hashes still verify and are not rehashed on login)
- Session variables assigned only after successful `password_verify()` — never on failed login
- `session_regenerate_id(true)` called immediately after login to prevent session fixation
- **Secure session cookie**: `session_start_secure()` (defined in `app/Config/autoload.php`) applies `httponly=true`, `samesite=Lax`, `secure=true` (on HTTPS) before every `session_start()` — called on bootstrap, logout, and session timeout. `Lax` (not `Strict`) so the cookie is sent on the cross-site top-level navigation the Google OAuth callback performs (`accounts.google.com` → `localhost`) without losing the one-shot `state`; `Lax` still blocks cross-site POST
- **Google OAuth**: `state` parameter (`$_SESSION['oauth_google_state']`) validated with `hash_equals()` and **consumed one-shot** before any side effect (regenerate session, DB writes); feature-flagged by `OAUTH_GOOGLE_ENABLED` (off by default) — routes and login button no-op with a flash when disabled; account resolution links by Google-verified email (`email_verified = true`) only; users created via Google have `password = NULL` and are rejected by `User::rejectPasswordLogin()` (never reach `password_verify()`); hybrid accounts (OAuth + later-set password) log in with either method; forgot/reset password is available only to accounts with a password (`User::hasPassword()`): hybrid accounts can reset it, Google-only accounts get no token and `/forgot-password` answers them with the same generic message; hybrid accounts must give the current password to change it, Google-only accounts set one from the profile without it; `client_secret` read from `env()` per request, never logged
- **HTTP Security Headers**: set in `public/.htaccess` via `mod_headers` — `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-XSS-Protection: 1; mode=block`, `Permissions-Policy`, `Content-Security-Policy` (`default-src 'self'`, `form-action 'self'`, `frame-ancestors 'none'`); HSTS commented out, ready for HTTPS
- **CSRF**: `App\Core\Csrf::token()` generates a `bin2hex(random_bytes(32))` token stored in `$_SESSION['csrf_token']`; all POST forms include `<input type="hidden" name="_csrf">` with this value; controllers call `$this->verifyCsrf($redirectPath)` which uses `hash_equals()` to compare — prevents timing attacks; token is **rotated** after each successful verification (`unset($_SESSION['csrf_token'])` in `Csrf::verify()`)
- **Logout is POST-only** — `/logout` route only accepts POST; `header.php` renders a `<form>` with CSRF token; `AuthController::logout()` calls `verifyCsrf()` before processing — prevents logout CSRF via `<img>` or link
- Reset tokens: `bin2hex(random_bytes(32))` raw token sent in email URL; SHA-256 hash stored in `password_resets.token` — 1-hour expiry computed in MySQL (as is the remember-me expiry), single-use: `consumeResetToken()` claims the token with `UPDATE ... WHERE used = 0` inside a transaction, then deletes every `user_sessions` row and the remember token of that user. A password change from the profile keeps only the current session and clears the remember token
- **Password minimum length**: `PasswordPolicy::validate()` is called by `AuthController::resetPassword()`, `ProfileController::changePassword()` and `UserValidator::validate()`, before calling `consumeResetToken()` — previously only checked `new_password === confirm_password`, allowing arbitrarily short/empty passwords via the reset flow (fixed 2026-07-15)
- **User enumeration prevention**: `AuthController::forgotPassword()` always returns the same generic message regardless of whether the email is registered — email is sent silently if the token was created
- All DB queries in `app/Model/User.php` use MySQLi prepared statements
- Email sanitized with `filter_var($email, FILTER_SANITIZE_EMAIL)` before DB queries
- SMTP uses STARTTLS encryption (port 587)
- **Self-hosted assets**: all JS and fonts in auth views use local files — no external CDN (eliminates supply-chain risk and `Referer` token leakage to third parties)
- Remember-me tokens: `bin2hex(random_bytes(32))` stored raw in cookie; SHA-256 hash stored in DB. Cookie is `HttpOnly`, `SameSite=Strict`, `Secure` on HTTPS. TTL controlled by `REMEMBER_ME_TTL`. Cleared on logout and on session expiry. The remember-me cookie stays `Strict` (only set and consumed on same-site requests), unlike the session cookie which is `Lax` for the OAuth callback
- Session timeout: `TimeoutMiddleware` runs on every protected route; destroys session + clears remember cookie if `SESSION_TIMEOUT` seconds of inactivity exceeded
- User delete uses POST — not exploitable via `<img>` tags or link prefetch; `users-delete.js` dynamically creates and submits a form with the CSRF token after SweetAlert2 confirmation
- **Admin self-protection**: `UserPolicy` — `UserController::delete()` blocks deletion of the authenticated admin's own account; `UserController::edit()` blocks removing one's own `is_admin` flag
- Flash messages rendered via `json_encode()` in `views/layouts/messages.php` — prevents XSS from user-controlled values (e.g. `first_name`) injected into the JavaScript SweetAlert2 call
- **Redis sessions**: payload (`session_token`, `csrf_token`, `oauth_google_state`) is stored in clear, as it is today in the session files; the Redis key is the session ID, so anyone who can read Redis can hijack sessions. Mitigation is operational: local `bind`, ACL user without `@dangerous`/`@admin`, no persistence (`docs/redis/redis.conf.example`). Encrypting the payload would need a custom `SessionHandlerInterface` (not implemented). `session.use_strict_mode=1` is set only with the Redis driver
- **IP login throttle**: separate from the per-user lockout; IP stored as SHA-256, fixed window, fails open on Redis errors; message "Too many login attempts. Try again in N minute(s)."
- **Account lockout**: `LoginAttempt::registerFailure()` uses `INSERT ... ON DUPLICATE KEY UPDATE` with `attempts + 1` evaluated in SQL — atomic, no read-modify-write race; `locked_until` set when `attempts >= LOGIN_MAX_ATTEMPTS`; all date math done in MySQL (`NOW()`, `DATE_ADD`, `TIMESTAMPDIFF`) to avoid PHP/MySQL drift; only tracked for existing usernames (`Auth::userExists()` checked before registering)
- **Custom error pages**: `views/errors/404.php`, `403.php`, `500.php` — standalone (no DB/session dependency), rendered by Router (404), `AdminMiddleware` (403) and Database::getConnection() (500); DB errors logged via `error_log()`, never exposed to the browser
- **Active sessions / server-side revocation**: every login (password or remember-me) creates a `user_sessions` row keyed by SHA-256 hash of a random `session_token` (never stored raw); `ActiveSessionMiddleware` runs on every protected route (a route outside the `$authenticated` group in `routes/web.php` would skip it; `RouterTest` fails if a protected route lacks it), checks `existsActive()` against `SESSION_TIMEOUT`, and force-logs-out (destroy session + redirect `/login`) if the row was deleted (i.e. revoked from another device); `SessionController` lets a user list/revoke their own sessions — `revoke()`/`revokeOthers()` always scope `DELETE` to `user_id` so one user cannot revoke another's session; gated by `ACTIVE_SESSIONS_ENABLED`

## Testing

### Stack

- **PHPUnit ^13.5** — integration + unit tests against a real MySQL database (`login_test`)
- **203 tests total:** 2 in `tests/Unit/PasswordPolicyTest.php`, 2 in `tests/Unit/UserPolicyTest.php`, 6 in `tests/Integration/SessionIssuerTest.php`, 6 in `tests/Integration/LoginServiceTest.php`, 4 in `tests/Unit/FlashTest.php`, 6 in `tests/Unit/RouterTest.php` (middleware chain per route), 16 in `tests/Unit/UserTest.php` (User model), 7 in `tests/Unit/LoginAttemptTest.php` (LoginAttempt model), 18 in `tests/Unit/ActivityLogTest.php` (ActivityLog model), 14 in `tests/Unit/UserSessionTest.php` (UserSession model), 14 in `tests/Unit/UserOAuthTest.php` (OAuth User helpers), 19 in `tests/Integration/AuthTest.php` (Auth class), 8 in `tests/Integration/AuthLoginTest.php` (login/logout characterization), 10 in `tests/Integration/AuthGoogleCallbackTest.php` (Google OAuth callback), 9 in `tests/Integration/PasswordSecurityTest.php` (current password, reset, session revocation, expiry), 10 in `tests/Integration/UserValidationTest.php` (admin CRUD validation), 2 in `tests/Integration/DatabaseConnectionTest.php` (503 on connection failure, utf8mb4); plus 10 in `tests/Unit/Cache/FileCacheTest.php`, 17 in `tests/Unit/Cache/RedisCacheTest.php` (both extend `CacheContractTestCase`), 11 in `tests/Integration/UserCacheRedisTest.php`, 2 in `tests/Integration/ActivityLogCacheRedisTest.php`, 6 in `tests/Integration/SessionStorageTest.php` (session handler, uses `#[RunInSeparateProcess]`) and 4 in `tests/Integration/LoginThrottleTest.php` — 110 unit + 93 integration. Redis tests hit a real server (DB 15, prefix `encphp_test:`; `Tests\Support\InteractsWithRedis` refuses DB 0 or a prefix without `test`) and are skipped when it is absent unless `REDIS_REQUIRED=true` (CI)
- **CI:** `.github/workflows/tests.yml` — runs on push/PR to `master` with a MySQL 9.7 service; a second `quality` job runs `composer stan` (PHPStan level 1 with `phpstan-baseline.neon`: raise one level per round and shrink the baseline) and `composer lint` (Pint, preset `psr12`, `views/` excluded). Dependabot (`.github/dependabot.yml`) groups minor/patch for composer and GitHub Actions
- A local `.env.testing` with `LOGIN_LOCKOUT_ENABLED=false` and the Redis IP throttle (it accumulates across runs) would break the login tests, so `AuthLoginTest` and `LoginServiceTest` force both via `$_ENV`; controllers audit through `$this->audit` on the test connection, so the DB singleton is never needed in tests

### Running tests locally

```bash
# Prerequisites: create login_test DB and import schema
mysql -u root -p -e "CREATE DATABASE login_test;"
mysql -u root -p login_test < database/schema_test.sql

# Create .env.testing with DB_DATABASE=login_test (never login)
# Then run:
composer test              # full suite (203 tests)
composer test:unit         # models + OAuth helpers + cache (110 tests)
composer test:integration  # Auth + Google OAuth callback + Redis (cache, sessions, IP throttle) (93 tests)
```

### Key conventions

- **Never mock `\mysqli`** — all tests hit real MySQL
- **Never load `app/Config/autoload.php`** in tests — it starts a session, reads cookies, and connects the DB singleton
- `tests/bootstrap.php` populates `$_ENV` via `parse_ini_file('.env.testing')` before Composer autoload (so `config.php` picks up test vars when it runs as part of `autoload.files`)
- `.env.testing.example` is the single template (local and CI: the workflow copies it and only injects `REDIS_PASSWORD`). `tests/bootstrap.php` reads it with `parse_ini_file`, so comments must start with `;` and avoid quotes/parentheses — a `#` line with those characters breaks the whole file and the suite fails with 143 errors
- `tests/TestCase.php` creates a direct `\mysqli` connection — does NOT use `App\Config\Database` singleton
- Tables are truncated in `setUp()` per test; schema is applied once per process via a static flag
- **Safeguard:** `TestCase` throws if `DB_DATABASE === 'login'` to prevent running against production DB
- Timezone-sensitive date comparisons use `DATE_SUB(NOW(), INTERVAL X HOUR)` in SQL — never PHP-computed timestamps — to avoid PHP/MySQL timezone drift
- `CACHE_ENABLED=false` in `.env.testing` and forced via `phpunit.xml` `<env>` — `appCache()` short-circuits before checking directory writability
- **OAuth tests never call real Google**: `OAUTH_GOOGLE_ENABLED=false` / empty client id in `.env.testing`; callback flows are driven by factory userinfo payloads and a controller subclass that captures redirects

### Files

| Path                                           | Purpose                                                                                                                                                                                                                                                             |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `phpunit.xml`                                  | PHPUnit 13 config — suites, bootstrap, env overrides                                                                                                                                                                                                                |
| `.env.testing`                                 | Test environment vars (gitignored)                                                                                                                                                                                                                                  |
| `database/schema_test.sql`                     | Table-only schema for `login_test` (no `CREATE DATABASE`)                                                                                                                                                                                                           |
| `tests/bootstrap.php`                          | Minimal bootstrap — `.env.testing` → `$_ENV`, then autoload                                                                                                                                                                                                         |
| `tests/TestCase.php`                           | Abstract base — connection, schema, truncate, `createUser()`                                                                                                                                                                                                        |
| `tests/Unit/UserTest.php`                      | 16 tests for `App\Model\User`                                                                                                                                                                                                                                       |
| `tests/Unit/LoginAttemptTest.php`              | 7 tests for `App\Model\LoginAttempt`                                                                                                                                                                                                                                |
| `tests/Unit/ActivityLogTest.php`               | 18 tests for `App\Model\ActivityLog`                                                                                                                                                                                                                                |
| `tests/Unit/UserSessionTest.php`               | 14 tests for `App\Model\UserSession`                                                                                                                                                                                                                                |
| `tests/Unit/UserOAuthTest.php`                 | 14 tests for the OAuth User helpers (`getByOAuth`, `insertOAuthUser`, `linkOAuthProvider`, username derivation, `rejectPasswordLogin`)                                                                                                                              |
| `tests/Integration/AuthTest.php`               | 19 tests for `App\Core\Auth`                                                                                                                                                                                                                                        |
| `tests/Integration/AuthGoogleCallbackTest.php` | 10 tests for the Google OAuth callback flow — account resolution through `OAuthAccountResolver`, feature-flag + `state` handling through a `CapturingAuthController` subclass that captures `redirect()` (simulates the `exit` after redirect), no real Google HTTP |
| `.github/workflows/tests.yml`                  | GitHub Actions CI workflow                                                                                                                                                                                                                                          |

## Notes

- Every PHP file in `app/`, `libs/`, `routes/` and `public/index.php` declares `strict_types=1` (views stay without it). Nullable DB columns such as `activity_logs.ip_address` must be cast (`(string) ($row['x'] ?? '')`) before reaching string functions, or they raise `TypeError`
- PHPMailer is loaded via Composer autoload (`phpmailer/phpmailer`)
- All asset paths use the `APP_URL` constant via `<?= APP_URL ?>` short-tag syntax
- `App\Config\Database::getConnection()` is a singleton — the same `\mysqli` instance is reused across all controllers and models within a request
- `views/home/index.php` contains only content markup (no `<html>`/`<head>`/`<body>`) — dashboard with 4 stat-cards and a recent-events table; wrapped by the shared layout via `Controller::render(..., protected: true)`
- Error/success messages use unified session flash: `$_SESSION['message']` and `$_SESSION['icon']`. Rendered via `views/layouts/messages.php`. Never pass them via URL query params
- Auth views use `<button type="submit">` (not `<input type="submit">`); POST detection uses `isset($_POST['btnXXX'])` — not `!empty()` — since `<button>` without a `value` attribute submits an empty string
- User delete flow uses `.js-delete-user` buttons with `data-delete-url`, `data-name`, `data-username`; confirmation handled in `public/js/users-delete.js`

## E2E / Browser testing (playwright-cli skill)

Browser automation runs via the **`playwright-cli`** skill (`~/.agents/skills/playwright-cli/SKILL.md`), global command `playwright-cli` (npm `@playwright/cli`), user-level browsers in `~/.cache/ms-playwright` (chromium + firefox). Do **not** scaffold `package.json`/`node_modules`/configs into the project for e2e.

- Requires XAMPP Apache + MySQL up (DB `login` with seed users, e.g. `Admin` / `123456`).
- Preferred flow (visible window): `playwright-cli open --browser=firefox --headed http://localhost/Encriptacion_PHP/public/login`, interact via refs (`playwright-cli click e20`), inspect with `playwright-cli eval "el => el.type" e19`, verify conditional asset loads via `eval` (`typeof Swal`, `document.querySelectorAll('script[src]')`), console via `playwright-cli console`.
- User browsers: system **Brave Origin** is driven by CDP — `brave-origin --remote-debugging-port=9222` then `playwright-cli attach --cdp=http://localhost:9222`. System **Firefox** cannot be automated by Playwright (needs its own build; `playwright-cli install-browser firefox`).
- Run one long-lived interaction as a single `playwright-cli run-code "async page => {...}"` with `waitForNavigation`/`waitForTimeout` — the daemon's separate `eval` commands race against redirects and will miss a 5s Swal toast.
- Key e2e checks already validated (2026-08-07): h1 single, real labels/`autocomplete`, toggle `aria-pressed` toggling `type=text`, `:focus-visible` on Tab, contrast AA (label/btn/link ≥4.5:1), no horizontal overflow at 375px, checkbox 24px, `prefers-reduced-motion` → `0.01ms`, sweetalert2 loads only on flash, login redirects `Admin`/`123456` → `public/`.
