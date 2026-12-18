# Security overview

How the ticket system addresses the OWASP Top 10 (2021) and the security
requirements from the specification. Update this file when a control changes.

## Requirements from the specification

| Requirement | Implementation |
|---|---|
| Country allow/deny | `CountryFilter` middleware + MaxMind GeoLite2 (`php artisan ticket:geoip-update`, weekly when `MAXMIND_LICENSE_KEY` is set). Applies to everyone, admins included. Settings `geo_mode` (off/allow/deny), `geo_countries`, `geo_allow_unknown`, plus `geo_ip_allowlist` (IPs/CIDR ranges that always pass). Manage it, or recover from a lock-out, with `php artisan ticket:geo`. `/up` is never blocked. |
| TLS only (HTTP only during setup) | `ForceHttps`: after installation every HTTP request gets a 301 to HTTPS and responses carry HSTS. `TICKET_TRUSTED_PROXIES` for TLS-terminating proxies. |
| CORS | `config/cors.php`: only `api/*`, no credentials, origins must be listed in `TICKET_CORS_ORIGINS`. |
| SQL safety | Eloquent / query builder only (bound parameters). No raw SQL with interpolated input. Install form validates DB names with a strict pattern. `Model::shouldBeStrict()` outside production. |
| MFA (email + OTP) | TOTP (RFC 6238, ±30 s, replay-protected) or 6-digit email codes (HMAC-hashed, 10 min TTL, 5 attempts). On by default, per-user switch `mfa_enabled`. |
| Keep login for a week after MFA | `mfa_remember_days` per user (default 7, 0 = always ask): remember-me cookie and a trusted-browser cookie for that duration. Password reset or "Forget all browsers" revokes trusted browsers. |
| Maintenance mode | Setting `maintenance_mode` (`php artisan ticket:maintenance on|off`): non-admins cannot sign in and active non-admin sessions are ended. |

## OWASP Top 10

**A01 Broken access control.** `TicketPolicy` covers access: admins can reach everything, agents only the queues mapped to their groups (and child queues), customers only their own tickets. Staff routes use the `staff` middleware and admin routes `can:admin`. `auth.session` invalidates other sessions after a password change.

**A02 Cryptographic failures.** HTTPS is enforced and session cookies are `Secure` when HTTPS is enabled. Sessions are encrypted (`SESSION_ENCRYPT=true`). TOTP secrets and mail credentials are encrypted at rest with the app key. Passwords use bcrypt. Trusted-device tokens and email codes are stored only as hashes.

**A03 Injection.** Queries use parameter binding. Blade escapes output by default, and the only unescaped output is the server-generated QR SVG. Inbound HTML mail is cleaned with HTMLPurifier (phase 3). `EnvWriter` rejects line breaks so installer input cannot inject extra `.env` keys.

**A04 Insecure design.** Password reset never signs the user in, so MFA still applies. Login gives the same error for unknown emails and wrong passwords. Reset-link requests return the same answer whether or not the address exists.

**A05 Security misconfiguration.** A strict nonce-based CSP with no `unsafe-inline` (the signature editor also allows inline style attributes, see [Inbound mail](#inbound-mail)), plus `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy` and COOP. The installer refuses to run once installed. Production mode hides debug output. The example web-server configs block dotfiles and stray PHP files.

**A06 Vulnerable components.** Run `composer audit` regularly; Composer also checks advisories on update.

**A07 Identification and authentication failures.** Rate limits: login (5 per email+IP per minute), MFA (5 attempts per 5 minutes), resend and reset links. The sign-in and password-reset forms can also require a proof-of-work [captcha](#captcha-request-form-sign-in-password-reset). Passwords need at least 12 characters with mixed case and digits. The session is regenerated on login and invalidated on logout. A pending MFA login expires after 10 minutes.

*Password sign-in* (setting `local_login`, Administration → Sign-in → Password) switches passwords stored in the helpdesk off, separately for staff and customers: `PasswordSignIn` refuses them after the password check (so the answer to a wrong password does not change), for the login page and the Thunderbird add-on alike; reset links are not sent and reset tokens are refused for such accounts, and the portal offers no login to customers. Directory accounts are not affected. The staff switch can only be turned off while Microsoft 365 or directory sign-in is enabled, and it fails open (passwords work again) if both are disabled later, so the admins cannot lock themselves out. Existing sessions and API keys are not ended.

*Microsoft 365 sign-in* (staff only, optional) uses the authorization code flow with PKCE and a confidential client against the configured tenant's own endpoints (no `common`), so only members of that tenant can sign in; guest accounts (`userType = Guest`) are refused. The identity comes from Microsoft Graph `/me` with the access token, not from client-supplied data. When groups are configured, Graph `POST /me/checkMemberGroups` (transitive, delegated *User.Read*) must return at least one of them at every sign-in, before the account is linked; a failing check refuses the sign-in (fail closed). Membership is not re-checked for sessions or add-on keys that already exist. Only existing staff accounts sign in: the first sign-in matches the email address and stores the Entra object id (`users.microsoft_oid`); afterwards only that object id is accepted for the account, and a second Microsoft account with the same address is refused. The `state` parameter is bound to the session. The helpdesk's MFA is not asked after a Microsoft sign-in: MFA is Entra ID's job (Conditional Access). The client secret is stored encrypted. For the Thunderbird add-on, the browser sign-in is handed over with two separate random values: the add-on keeps a poll token, the browser link carries a different code, both stored hashed, valid 10 minutes and usable once. The browser page shows a 4-digit check number that the add-on also shows, with a warning, so that a sign-in link sent by an attacker (to get a key for *their* add-on) is noticed before the user signs in.

**A08 Software and data integrity failures.** CSRF protection covers every web form. Webhook bodies are signed with HMAC-SHA256 (`X-Ticket-Signature: sha256=<hex>`) when a secret is set; for admin-written content the signature covers the body as sent. In JSON content, placeholder values are JSON-escaped, so ticket data (a subject, a mail text) cannot add fields or break out of a string; a body that is still not valid JSON after filling in is not sent. Update packages are signed with Ed25519 and every file is checked against the signed checksums before it is installed (see *Updates* below).

**A09 Logging and monitoring failures.** Installer failures and GeoIP problems are logged. Tickets keep an audit trail from their first new→open move. Every admin-panel change is written to `storage/logs/admin-*.log` (who, what, from which IP; never secrets), kept 365 days (`LOG_ADMIN_DAYS`). Queued jobs and scheduled tasks (mail sending and fetching, webhooks, backups) are written to `storage/logs/jobs-*.log` with their outcome and errors, kept 30 days (`LOG_JOBS_DAYS`); webhook URLs are logged by host only.

**A10 SSRF.** Webhook targets must be http(s) with no embedded credentials and must resolve only to public addresses (`TICKET_WEBHOOKS_ALLOW_PRIVATE` opts out for intranets). The connection is pinned to the checked IP (no DNS rebinding) and redirects are not followed.

## Admin panel

- **Access:** `/admin` requires an active admin (`staff` + `can:admin`); agents and customers get 403.
- **Write-only secrets:** mailbox passwords, OAuth client secrets and tokens, and webhook secrets are never sent back to the browser. An empty field keeps the stored value. They are encrypted at rest.
- **Lock-out protection:** a country-filter change that would block the admin's own address is refused. An admin cannot demote or deactivate themselves, so at least one active admin always remains. `php artisan ticket:geo` recovers from a lock-out made any other way.
- **Deactivation:** a deactivated user's open sessions end on their next request, and their remembered browsers are forgotten. API keys of deactivated users stop working.
- **Logo uploads** are re-encoded with GD (PNG/JPG only, scaled to at most 640×160), which drops metadata and anything appended to the image.
- **API keys** created in the panel are shown once, on a `Cache-Control: no-store` page, and only their hash is kept.
- **Theme CSS:** admin-written custom CSS is parsed and rebuilt by `App\Support\ThemeCss`. Only plain rules (optionally inside one level of `@media`/`@supports`) are accepted. `url()`, `image-set()`, `expression()`, `@import`/`@font-face` and all other at-rules, bindings, backslash escapes and angle brackets are refused, so a theme cannot load anything, exfiltrate data via selectors plus `url()`, or break out of the stylesheet. Colours must be `#rrggbb`, fonts come from a fixed list of local font stacks. `/theme.css` is served as `text/css` with `nosniff`.
- **Audit log:** see A09.

## Backups

- **Storage:** backups are written to `storage/app/backups` (outside the web root, folder mode 0700). In the panel, downloading or restoring a backup needs the admin's password again (rate-limited) and is audit-logged.
- **Secrets:** `.env` (with `APP_KEY`) is only included encrypted with `TICKET_BACKUP_PASSPHRASE`: Argon2id key derivation, XSalsa20-Poly1305 (libsodium). The rest of the archive is not encrypted. It contains customer data, so store copies like the database itself.
- **Integrity:** every entry carries a SHA-256 in the manifest. Restore refuses damaged archives, unknown entries, path traversal (`..`, absolute or drive paths), other database drivers, backups from newer versions, and, unless the `.env` is restored or `--ignore-key` is given, backups made with another `APP_KEY`.
- **Restore safety:** all checks run before anything changes. A safety backup is taken, Laravel's maintenance mode blocks requests meanwhile, and any failure restores the safety backup. SQLite restores run in one transaction. Afterwards all sessions and caches are cleared, because restored user ids may belong to different people.
- **Not backed up:** sessions, cache, pending jobs.

## Updates

- **Signing:** `ticket:release` signs `release.json` (version, the SHA-256 of every file of the new version, the files included and to delete) with an Ed25519 key (libsodium). The private key stays on the developer's PC (`~/.ticket-release/signing.key`, mode 0600, outside the project); installations hold only the public key, `release-key.pub`. A package is verified against the key of the **installed** version, so a package cannot bring its own key. A new key in a package takes effect only for later updates.
- **Checks before anything changes:** wrong signature, other app, unknown format, a version that is not newer, an update package for another version, a too old PHP, and any path outside the release are refused. Paths must be relative, without `..`, backslashes, drive letters or control characters, start with one of the release folders, and never point to `.env`, `storage`, the database file or `bootstrap/cache`.
- **File integrity:** every extracted file is compared with its signed SHA-256 before the files are replaced. Files changed on the server since the last update are listed before installing.
- **Access:** the Updates page needs the `update:write` permission. Starting an update needs the admin's password again; uploading, starting and rolling back are rate-limited, and uploading, starting, finishing, failing and rolling back are audit-logged. Packages and the update state live in `storage/app/updates` (mode 0700, outside the web root).
- **Maintenance mode and rollback:** Laravel's maintenance mode, with its pre-boot check in `storage/framework/maintenance.php`, answers every other request with 503 while files change. The admin running the update gets the bypass cookie: a random 40-character secret, HMAC-signed and valid for 12 hours, and therefore not encrypted (`laravel_maintenance` is excluded from cookie encryption so the pre-boot check can read it). A backup is taken first; replaced and deleted files are moved aside and journaled. On failure, or on **Roll back**, files are restored from the journal and, if migrations had run, the database from the backup.
## Scheduler as a web address (`cron.php`)

- **Off by default:** `public/cron.php` answers 403 to web requests until `TICKET_CRON_KEY` is set to at least 32 characters. The key is compared with `hash_equals`. From the command line no key is needed.
- **What a caller can do:** only run the scheduled tasks that are due anyway, as `php artisan schedule:run` would. Tasks with `withoutOverlapping` keep their locks, so repeated calls do not run them twice at once. Nothing runs before installation or, except tasks marked for it, during maintenance mode.
- **Exposure:** the key travels in the query string and can appear in web server and proxy logs; use a key used nowhere else and change it if a log leaks. The answer is a short plain-text summary (`no-store`, `noindex`) without error details; errors go to the jobs log.
- **Updates** never overwrite `cron.php` in a separate web root (it is a site file like `index.php`).

## Help (documentation pages)

- **Access:** `/help` is staff only. The agent guide (`docs/<lang>/agent`, the language's `README.md` and images) is open to all staff; the administrator guide and the technical references need `can:admin` (403 otherwise). Links to pages the reader may not open are rendered as plain text.
- **Paths:** only files inside `docs/` are served. Paths are checked against a strict character set, `.`/`..` segments are refused, and the resolved real path must lie inside the docs folder. Assets are limited to images and `api.yaml` (served as `text/plain`), with `nosniff`.
- **Rendering:** CommonMark with `html_input: escape` and `allow_unsafe_links: false`, so raw HTML in a Markdown file is shown as text and `javascript:` links are dropped. Only `http(s)` and `mailto` links leave the helpdesk.

## Installable web app (PWA)

- **No private data on the device:** the service worker (`public/sw.js`) caches only `/css/app.css`, `/js/app.js` and `/offline.html`. Page navigations always go to the network (falling back to the offline page); API calls, attachments, POST requests and cross-origin requests are not intercepted at all.
- **CSP unchanged:** the worker is a same-origin script registered from `app.js`; `default-src 'self'` covers the worker and the manifest. No inline code was added.
- **Public endpoints:** `/manifest.webmanifest` and `/branding/icon-{180|192|512}.png` reveal only the system name, theme colours and logo, which the sign-in page shows anyway. Icon sizes are whitelisted (404 otherwise); icons are re-encoded by GD from the already re-encoded logo and cached in `storage/app/app-icons`.
- **Secure context:** browsers register the worker and offer installation only over HTTPS with a trusted certificate.

## REST API

- **Key format and storage:** keys look like `tk_<8-char prefix>_<40-char secret>`. Only the prefix (for lookup) and a SHA-256 hash of the secret are stored; the full key is shown once, when it is created.
- **Permissions:** a key acts as an active admin or agent, so queue access, policies and lifecycle rules are the same as in the web UI. Customer or disabled users' keys are refused. Scopes are `tickets:read` and `tickets:write`.
- **Revocation and limits:** keys can expire or be revoked (`ticket:api-key revoke`). Last use is recorded. Each key is limited to `TICKET_API_RATE_LIMIT` requests per minute.
- **No cookies:** the API has no session or cookie authentication, so it is not exposed to CSRF. CORS only allows origins listed in `TICKET_CORS_ORIGINS`, without credentials.
- **Maintenance mode** blocks keys of non-admin users (503).

## Customer portal and magic links

- **Link scope:** each answer to a customer (customer in To or Cc; never Bcc or third parties) carries a link to that one ticket. The token (48 random characters) is added at send time and stored only as a SHA-256 hash, so neither the stored mail body nor a database dump contains a usable link.
- **Expiry:** links expire after the `magic_link_days` setting (default 30) and are pruned daily.
- **Revocation:** a link stops working when the ticket is deleted, its customer changes, the customer is disabled, or maintenance mode is on. The `portal_links` setting turns links off entirely.
- **Session:** opening a link does **not** sign anyone in. The session is regenerated and granted that ticket only, and the browser is redirected so the token leaves the address bar and Referer.
- **Visibility:** portal visitors never see internal notes or their attachments.
- **Creating a login:** this emails a set-password link to the customer's own address (rate-limited: 3 per hour). Holding a forwarded mail is therefore not enough to take over the account. Customers then sign in normally, with MFA when it is enabled.

## Captcha (request form, sign-in, password reset)

A self-hosted proof-of-work check (the ALTCHA scheme), switched on per form under Customer portal → Portal settings. No third party, no cookies.

- **Challenge:** `GET /captcha` (30 per minute per IP, on its own rate-limit counter) returns a random salt with an expiry (`…?expires=<unix time>`, 20 minutes), `challenge = SHA-256(salt + n)` for a secret random `n` up to the strength's maximum (100 000 / 500 000 / 2 000 000), and `signature = HMAC-SHA256(challenge, APP_KEY)`. `Cache-Control: no-store`.
- **Solving:** `public/js/captcha-worker.js` (a same-origin Web Worker, so `default-src 'self'` covers it; no CSP change) tries `n = 0, 1, …` until the hash matches, and the form sends `{challenge, salt, number, signature}` base64-encoded in the `captcha` field.
- **Verifying** (`RequireCaptcha` middleware, before the controller): the HMAC must match (constant-time), `SHA-256(salt + number)` must equal the challenge, the expiry must not have passed, and the challenge must not have been used before (`Cache::add`, kept until after the expiry). A refused form returns to the page with its input, except passwords.
- **Limits:** it raises the cost of mass submissions; it does not stop a person, or a bot that runs a real browser, and it is no substitute for the rate limits, the honeypot and the minimum fill-in time of the request form, which stay in place. Sign in with Microsoft, the add-on login and the REST API are not covered; they have their own rate limits.

## Inbound mail

- **Untrusted HTML:** message bodies are cleaned with HTMLPurifier (`mail` profile in `config/purifier.php`). Scripts, event handlers, forms and `javascript:` URLs are removed before storage.
- **Attachments:** stored outside the web root under random names. Filenames are reduced to a safe basename, and files over `TICKET_MAIL_MAX_ATTACHMENT_MB` are skipped.
- **Mail loops:** mail from our own mailboxes or aliases is ignored. Rule mails and alerts are sent with `Auto-Submitted: auto-generated`. The `send_mail` rule action never answers auto-replies or non-human senders.
- **Display:** HTML bodies are shown in an `<iframe sandbox>` without `allow-scripts`. The frame is served from its own route with `default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'`, so remote images and trackers don't load. Only when an agent clicks **Show images** on a mail is that one frame reloaded with `?images=1`, which adds `https: http:` to `img-src` (nothing else changes; scripts stay off). The frame document sends `Referrer-Policy: no-referrer` (meta), so loaded images don't learn the helpdesk's address. Inline (`cid:`) images map to authorised attachment URLs.
- **Signature editor:** the signature create/edit pages send their own CSP with two additions, `style-src-attr 'unsafe-inline'` (style attributes only, no `<style>` blocks) and `https:` in `img-src`, so a formatted signature is shown with its inline styles and its logo. `script-src` stays nonce-only, so pasted HTML code can't run scripts before it is sanitised (`mail` Purifier profile) on save.
- **Attachment downloads:** each one checks access to its ticket. Only PNG/JPEG/GIF/WebP are shown inline; everything else downloads as `application/octet-stream`, with `nosniff` and `CSP: sandbox`.
- **Outbound:** SMTP uses implicit TLS or mandatory STARTTLS (`setRequireTls`), with XOAUTH2 for OAuth accounts. Agent HTML is sanitized with the same `mail` profile before sending.
- **Transport:** IMAP connections always use TLS (implicit or STARTTLS) with certificate validation. Mailbox passwords and OAuth tokens are encrypted at rest.
