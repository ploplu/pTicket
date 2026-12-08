# Running on shared hosting

The ticket system runs on ordinary shared hosting (cPanel, Plesk, DirectAdmin, …). It needs no Node.js,
no background daemon and no database server: SQLite is a file inside the project. This guide moves an
existing installation from your PC to a hosting account, or sets up a fresh one.

**Just want a fresh helpdesk?** The quickest way is the one-file installer: upload `ticket-install.php`
from the [newest release](https://github.com/ploplu/pticket/releases/latest) into the empty folder of a
(sub-)domain and open it in the browser. See [section 5](#5-fresh-installation-instead).

## 1. Check the host first

Upload **`setup/hosting-check.php`** on its own to the hosting account's web folder (usually
`public_html`) and open `https://your-domain/hosting-check.php`.

It checks the PHP version, the required extensions, `proc_open`, the memory and upload limits and HTTPS. It
also tests whether the host can reach your mail server on the IMAP/SMTP ports.

It also works out what this guide cannot know in advance, whatever host you end up on: the control panel,
the operating system and web server, where to put the project, and the **exact cron line** with that host's
PHP path. Keep that page open while following the steps below. It stops working 24 hours after the upload
and should be **deleted** once you are done.

### Choosing a host

Any "PHP hosting" plan works if it has:

- PHP 8.2 or newer, selectable in the panel
- cron jobs, ideally every minute (without them, an external service can call
  [`cron.php`](#381-without-a-usable-cron-job-cronphp) instead)
- a free SSL certificate (Let's Encrypt)
- a choosable document root per domain (most cPanel, Plesk and DirectAdmin plans)
- outgoing connections to your mail provider on ports 993 and 465/587
- SSH access (optional: makes updates and large restores easier)

Linux hosting with cPanel or Plesk is the most common and the easiest case. Windows hosting (Plesk on
IIS) also works: `public/web.config` replaces `.htaccess`, and the cron job becomes a *Scheduled Task*.

Two things it cannot see, so check them in the hosting panel or ask the host:

| Needed | Why |
|---|---|
| A cron job **every minute** | Fetches mail, sends replies and alerts, runs the nightly backup. Every 5 or 15 minutes also works, mail is just that much slower. Without cron, see [`cron.php`](#381-without-a-usable-cron-job-cronphp). |
| Choosing the domain's **document root** | Only `public/` may be reachable from the web. If the host does not allow this, see [section 4](#4-if-the-document-root-cannot-be-changed). |

Fix anything marked ✘ with the panel's PHP settings ("Select PHP version", "PHP extensions",
"MultiPHP Manager") before continuing.

## 2. Target layout

Keep the application **outside** the public web folder and point the domain at its `public/` folder:

```
/home/youruser/
├── ticket/                 ← the whole project (app, vendor, storage, database, .env, …)
│   └── public/             ← the domain's document root
└── public_html/            ← left alone (or used by another site)
```

In cPanel: *Domains → (your domain) → Manage → Document Root* → `ticket/public`.
In Plesk: *Hosting Settings → Document root* → `ticket/public`.

## 3. Move the existing installation

This copies everything as it is: tickets, users, settings, attachments, and the `APP_KEY` that encrypts
mailbox passwords and MFA secrets. Nothing has to be re-entered.

### 3.1 Stop changes on the PC

Stop `php artisan serve`, so the database is not written to while you copy it.

### 3.2 Pack the project

Zip the whole `ticket` folder, **including** `vendor/` (no Composer needed on the host), `.env`,
`database/database.sqlite`, `storage/` and `public/.htaccess`.

Leave out `storage/framework/testing/` and old `storage/app/backups/*.zip` if you want a smaller file.

### 3.3 Upload and extract

Upload the zip with the panel's **File Manager** (much faster than FTP for thousands of small files),
next to `public_html`, and use *Extract*. Afterwards check that the files whose names start with a dot
are there: `ticket/.env` and `ticket/public/.htaccess`. Some file managers and FTP clients hide them; turn on
"show hidden files".

### 3.4 Edit `.env` on the server

Open `ticket/.env` in the File Manager's editor and change these lines. Keep every other line, **above
all `APP_KEY`**: with a different key, stored mailbox passwords, OAuth tokens and MFA secrets cannot be read.

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://helpdesk.example.com

DB_DATABASE=database/database.sqlite

TICKET_FORCE_HTTPS=true
SESSION_SECURE_COOKIE=true
```

`DB_DATABASE` on your PC is a Windows path like `D:\…\database.sqlite`. On the server use the relative path
above: it is read from the helpdesk folder, so the website, `artisan` and the cron job all find the same
file, whatever folder they start in. (`../database/database.sqlite`, relative to `public/`, is accepted too.)

Sign-in codes sent by email, password resets and new-ticket alerts use the **system mailer** below. On your
PC it is set to `log` (mail is written to a file, not sent). Use the SMTP details of a real mailbox, for
example one created in the hosting panel:

```ini
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.example.com
MAIL_PORT=465
MAIL_USERNAME=helpdesk@example.com
MAIL_PASSWORD="the mailbox password"
MAIL_FROM_ADDRESS="helpdesk@example.com"
MAIL_FROM_NAME="Helpdesk"
```

Use `MAIL_SCHEME=smtp` with `MAIL_PORT=587` for STARTTLS. Replies to customers do not use this: they go
out through each queue's mail account, as configured under Administration → Mail accounts.

### 3.5 Clear cached files

Delete `bootstrap/cache/config.php` and any `bootstrap/cache/routes-*.php` if they exist: they would
still contain the PC's paths. `packages.php` and `services.php` can stay.

### 3.6 Permissions

PHP must be able to write to `storage/`, `bootstrap/cache/` and the **`database/` folder itself**
(SQLite creates temporary journal files next to the database). On most shared hosts PHP runs as your own
user and nothing needs changing. Otherwise set these folders to `755` (files `644`). Never use `777`.

### 3.7 HTTPS

Enable the panel's free certificate (*SSL/TLS Status → Run AutoSSL* in cPanel, *Let's Encrypt* in
Plesk), then open `https://helpdesk.example.com` and sign in with your usual account.

### 3.8 Cron job

Add one cron job, running every minute (`* * * * *`):

```
/usr/local/bin/php /home/youruser/ticket/artisan schedule:run >> /dev/null 2>&1
```

The PHP path differs between hosts and PHP versions (for example `/opt/cpanel/ea-php82/root/usr/bin/php`
or `/usr/bin/php8.2`). The check page prints the complete line for your host; otherwise the panel's cron
page often shows the path. It must be the same PHP version (8.2+) as
the website: the plain `php` on many hosts is an older version.

If the line above cannot be used, use `cron.php` instead (next section).

### 3.8.1 Without a usable cron job: `cron.php`

`public/cron.php` does the same work as `artisan schedule:run`, but every task runs inside its own PHP
process. Use it when:

- the panel's cron can only run a PHP file, without `artisan` or extra arguments,
- `proc_open` is disabled (the check page says so), so `schedule:run` cannot start its tasks,
- the host has no cron jobs at all, or can only call a web address.

**As a PHP file**, every minute:

```
/usr/local/bin/php /home/youruser/ticket/public/cron.php
```

**As a web address.** The host's "call a URL" cron, or a free external service such as cron-job.org,
calls it every minute:

1. Add a key to `.env`, at least 32 random characters, for example from a password generator:

   ```
   TICKET_CRON_KEY=q7Vb2…(at least 32 characters)
   ```

2. Clear the cached configuration if you cached it (3.5).
3. Let the service call `https://helpdesk.example.com/cron.php?key=<the same key>` every minute.

Without the key, or with a wrong one, `cron.php` answers *403* and does nothing. Keep the address
private: anyone who has it can make the helpdesk run its due tasks (no more than that).

The answer is one line, for example `3 task(s) due, 3 ran, 0 skipped, 0 failed, 2.4 s.`, with
status 500 if a task failed. Most cron services can send an alert on that. The details are in the
[jobs log](en/admin/10-operations.md#log-files).

Good to know:

- The run continues even if the service stops waiting. The queue worker runs last and stops in time
  for the PHP time limit, so with a 30-second limit, waiting answers are sent in smaller portions.
- Every 5 minutes also works. Mail and alerts are just that much slower.
- With the document root on `public_html` (section 4), copy `cron.php` there as well and change its
  `$project` line to the helpdesk folder, like the paths in `index.php`.
- nginx: the example in `setup/nginx.conf.example` allows `cron.php` next to `index.php`. Other
  configurations that only allow `index.php` answer *404*.

### 3.9 Check that everything runs

1. **Administration → Overview** shows no warnings. "has not fetched mail for over an hour" means the cron
   job is not running. Check the PHP path, then wait a few minutes. With `cron.php` as a web address, open
   the address in the browser: it shows what ran or why it refused.
2. **Administration → Mail accounts → Test connection** for each account.
3. Send a test mail to a queue's address and wait for the ticket to appear.
4. Reply to it and check the mail arrives.
5. **Administration → Backups → Create backup now**, then download it. Keep copies off the server.

### 3.10 Mail accounts that use OAuth (Microsoft 365 / Google)

The OAuth redirect address contains the domain. In the Microsoft Entra / Google Cloud app registration, add
`https://helpdesk.example.com/admin/mail-oauth/callback` as a redirect URI. Then click *Connect* again on
each such mail account.

### 3.11 Troubleshooting

| Symptom | Fix |
|---|---|
| Endless redirects, or "too many redirects" | The host ends HTTPS at a proxy in front of PHP. Add `TICKET_TRUSTED_PROXIES=*` to `.env`. |
| Error 500 with a blank page | See `storage/logs/laravel.log`. Usually a wrong `DB_DATABASE` path, a missing PHP extension, or a non-writable folder (3.6). |
| A file list or "Forbidden" instead of the site | The document root is not `ticket/public` (section 2). |
| "Not Found" on every page except the start page | `public/.htaccess` is missing (hidden file not uploaded). |
| No sign-in code arrives by mail | Check the `MAIL_*` lines (3.4). Errors are in `storage/logs/laravel.log`. |
| The cron job reports *Database file at path [...] does not exist* | `DB_DATABASE` names a file that is not there. Use `database/database.sqlite` (3.4) or the full path, and delete `bootstrap/cache/config.php` if the configuration was cached (3.5). |
| `cron.php` answers *Not enabled* | `TICKET_CRON_KEY` is missing in `.env` or shorter than 32 characters, or the old configuration is still cached (3.5). |
| `cron.php` answers *Wrong key* | The `key=` in the address differs from `TICKET_CRON_KEY`. Special characters in the key must be URL-encoded; letters and digits only avoid that. |

## 4. If the document root cannot be changed

Some hosts always serve `public_html`. **Do not** upload the whole project into `public_html`: `.env` and
the database would be downloadable. Instead:

1. Upload the project to `/home/youruser/ticket` as above (outside `public_html`).
2. Copy the **contents** of `ticket/public/` (including `.htaccess`) into `public_html/`.
3. Edit `public_html/index.php`: point the three `__DIR__.'/../` paths at the project, and tell Laravel
   where its public folder now is:

```php
if (file_exists($maintenance = __DIR__.'/../ticket/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../ticket/vendor/autoload.php';

$app = require_once __DIR__.'/../ticket/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
```

4. If you use [`cron.php`](#381-without-a-usable-cron-job-cronphp) as a web address, edit
   `public_html/cron.php` too: `$project = __DIR__.'/../ticket';`. Otherwise delete it from `public_html/`,
   and run `ticket/public/cron.php` or `artisan` from cron.

Updates installed under Administration → Updates (section 8) copy the new `css`, `js` and `images` into
`public_html/` by themselves and leave `index.php`, `cron.php` and `.htaccess` alone. After an update by hand,
copy `public/css`, `public/js` and `public/images` into `public_html/` again. Do not overwrite your edited
`index.php` and `cron.php`.

## 5. Fresh installation instead

**With the one-file installer** (no SSH, Composer or FTP of the whole project):

1. Download `ticket-install.php` from the [newest release](https://github.com/ploplu/pticket/releases/latest).
2. Upload only this file into the empty folder the domain points at, for example `/home/youruser/ticket/`.
3. Open `https://your-domain/ticket-install.php`. It checks PHP, downloads the release package from GitHub,
   checks its signature and every file, unpacks it, creates `.env` with a new `APP_KEY` and deletes itself.
4. The setup wizard opens: database, system name, first administrator.
5. Point the domain's document root at `ticket/public` (section 2) if the panel allows it. Otherwise the
   `.htaccess` the installer wrote routes every request into `public/`.
6. Set the `MAIL_*` lines (3.4), add the cron job (3.8) and check (3.9).

**By hand:** upload the project **without** `.env`, `database/database.sqlite` and
`storage/app/installed.lock`. Then:

1. Copy `.env.example` to `.env` and set `APP_KEY` to a new random key. If the host has SSH,
   run `php artisan key:generate`. Otherwise, run it on your PC in a copy of the project and paste the
   resulting line.
2. Open `https://your-domain/install` and follow the wizard. It writes the rest of `.env`.
3. Set the `MAIL_*` lines (3.4), add the cron job (3.8) and check (3.9).

To bring data over **with** the backup system instead of copying files: restores only work into the same
database type (SQLite → SQLite, MySQL → MySQL), and the target must have the **same `APP_KEY`**. Put the old
`APP_KEY` into the new `.env` before running the wizard. Then upload the backup under Administration →
Backups and restore it **without** "restore .env": the backup's `.env` holds your PC's paths and addresses.

## 6. SQLite or MySQL?

SQLite is fine for a small team. Prefer the host's MySQL/MariaDB if several agents work at the same
time all day, or if the host says its storage is a network filesystem (NFS), where SQLite's file locking
is unreliable.

You can switch at any time without losing anything: **Administration → Database → Move to another
database**.

1. Create an empty MySQL database and user in the hosting panel (character set `utf8mb4`).
2. Enter its details. The wizard tests the connection and refuses the database already in use.
3. Confirm with your password. The site goes into maintenance mode while the wizard copies every
   table and counts the rows, and then it switches `.env` over. The old `.env` is kept as
   `.env.before-database-move`.

The old database is only read, never changed. If anything fails, the system stays on it. Everyone is
signed out afterwards.

With SSH, the same move works from the command line:
`php artisan ticket:db-move mysql --host=localhost --database=helpdesk --username=desk`. It also works the
other way: `php artisan ticket:db-move sqlite`.

The same page also shows **pending schema migrations** after an update by hand and runs them with one click.
Updates installed with a package (section 8) run them by themselves.

## 7. Limits to know about

- **Execution time:** the hosts' PHP time limit (often 30–60 s) applies to web requests. A large restore
  from the browser can be cut off. It rolls back automatically, but finishes reliably only with SSH:
  `php artisan ticket:restore <file>`.
- **Upload size:** attachments and backup uploads are limited by `upload_max_filesize` and
  `post_max_size` (panel → PHP settings).
- **Outgoing mail limits:** many hosts cap mails per hour. Large alert groups or event rules can hit it.
- **Update packages:** a full package is about 50 MB, often more than the upload limit. *Download* on the
  Updates page fetches it from GitHub without an upload. Otherwise use the small update packages, or copy
  the package by FTP into `storage/app/updates` (section 8).

## 8. Updates

Install new versions under **Administration → Updates**. No SSH, Composer or file copying is needed.
The helpdesk checks GitHub once a day and the admin overview says when a new version is available.

1. Click **Check for updates**, read **What is new**, then click **Download …**. The signed package of the
   release is fetched from GitHub into `storage/app/updates/` and checked.
2. Check the summary, enter your password and click **Install update**. Keep the page open.

If the host blocks outgoing connections to GitHub, download `ticket-x.y.z.zip` (or the small
`ticket-a.b.c-to-x.y.z.zip` from your installed version) from the
[releases](https://github.com/ploplu/pticket/releases) on your PC and upload it on the same page. If it is
larger than the upload limit shown there, copy it by FTP (binary mode) into `ticket/storage/app/updates/`
and reload the page. Packages built by hand with `php artisan ticket:release` work the same way, see
[Operations → Building update packages](en/admin/10-operations.md#building-update-packages).

With SSH, `php artisan ticket:update` downloads and installs the newest release in one go.

The page takes a backup first, then unpacks and checks every file, switches to maintenance mode, replaces
the files, clears the cached configuration and routes, runs the migrations and switches maintenance mode
off again. Every step stays within the host's PHP time limit. If a step fails, the files and the database
are put back automatically. Details: [System → Updates](en/admin/09-system.md#updates).

**The first time:** installations copied before version 1.0.0 have no update page yet. Copy the project
once more as in section 3 (it now contains `VERSION`, `release-key.pub` and the update page). Keep `.env`,
`database/` and `storage/` on the host, delete `bootstrap/cache/config.php` and `routes-*.php`, then click
*Run pending migrations* under Administration → Database. From then on, use packages.

**By hand** (without a package): upload the new code over the old (keep `.env`, `database/`, `storage/`),
delete `bootstrap/cache/config.php` and `routes-*.php`, then open Administration → Database and click *Run
pending migrations* (or run `php artisan migrate --force` over SSH).
