# System

## Settings

**System → Settings** holds the general configuration: general, security and mail routing. The portal settings have their own page under **Customer portal** ([Portal and appearance](08-portal-appearance.md#the-public-portal)).

![Settings](../images/admin-settings.png)

### General

| Setting | Notes |
|---|---|
| **System name** | Shown in the top bar, page titles and mails |
| **Timezone** | Used for all displayed times, ticket numbers and "today" on the dashboard. Times are stored in UTC. |
| **Logo** | PNG or JPG, scaled down to 640 × 160 pixels. Also the browser tab icon and the app icon on phones ([details](08-portal-appearance.md#the-browser-tab-icon)) |
| **Maintenance mode** | Only admins can sign in; everyone else is signed out. Mail is still fetched. Also: `php artisan ticket:maintenance on\|off`. |

### Security

| Setting | Notes |
|---|---|
| **Remember a verified browser for (days)** | Default for new accounts: after MFA, skip MFA on that browser for this many days (0 = always ask). Each account can differ. |
| **Country filter: Mode** | *Off*, *Allow only the listed countries* or *Block the listed countries*. Applies to everyone, admins included. |
| **Countries** | Two-letter codes, for example `LU, BE, DE, FR` |
| **Always allow these IP addresses / ranges** | One per line, e.g. `203.0.113.7` or `203.0.113.0/24`. The page shows your own address. |
| **Allow visitors whose country cannot be determined** | Private networks, VPN exits without data, or a missing GeoIP database |

The country filter needs the GeoIP database (`php artisan ticket:geoip-update` with `MAXMIND_LICENSE_KEY`). The helpdesk refuses settings that would block your own address. Locked out anyway? Use `php artisan ticket:geo` on the server, for example `php artisan ticket:geo mode off`.

### Mail routing

| Setting | Notes |
|---|---|
| **Default queue** | For mail that no rule, alias or account default places (*First queue* if not set) |
| **Spam goes to** | *Trash (deleted)*, *Normal routing* or a queue |
| **Newsletters go to** | Same choices |

Spam and newsletters are recognised from the sender's [classification](02-people.md#customers) and the pre-filter.

## API keys

Other systems (a web shop, monitoring, a form on your website) use the REST API at `/api/v1` with a key. The API is described in [api.yaml](../../api.yaml) (OpenAPI 3).

![API keys](../images/admin-api-keys.png)

1. **Label**, for example "Web shop".
2. **Acts as:** the staff member the key works as. It sees only that person's queues. Tip: create a dedicated "API" agent, so keys do not depend on people.
3. **Permissions:** *read tickets, queues and statuses* and/or *create, change and answer tickets*.
4. **Expires after (days):** empty = never.
5. **Create key.** Copy the key immediately: it is not stored and cannot be shown again.

The list shows each key's prefix, last use and expiry. **Revoke** stops a key immediately. Keys can also be managed with `php artisan ticket:api-key`.

Example:

```bash
curl -X POST https://helpdesk.example.com/api/v1/tickets \
  -H "X-Api-Key: tk_xxxxxxxx_..." -H "Content-Type: application/json" \
  -d '{"customer_email":"buyer@example.com","subject":"Order not delivered","body":"Order 4711 never arrived."}'
```

### The Thunderbird add-on

Agents who use Thunderbird (128 or newer) can install the helpdesk add-on. It opens the helpdesk in a Thunderbird space and turns e-mails into tickets, or adds them to tickets, with one click. How agents use it is in the [agent guide, chapter 13](../agent/13-thunderbird.md).

**You don't have to create anything.** Agents sign in to the add-on themselves, with their helpdesk e-mail (or directory username), password and two-step verification, or with **Sign in with Microsoft** when [Microsoft 365 sign-in](02-people.md#microsoft-365-sign-in) is on (in the browser, including the group check). With [password sign-in](02-people.md#password-sign-in) switched off for staff, only Microsoft (or a directory account) works there too:

- Agents download the add-on on the website under their name → **Security**. At the bottom of the API keys page, the **Thunderbird add-on** card has the same **Download add-on** button, and the file is also at `/thunderbird/helpdesk.xpi`.
- Each sign-in gives the add-on its own key, which appears in the list above as **Thunderbird (Windows)** (or macOS, Linux) and acts as the agent with both permissions. The password isn't stored in Thunderbird.
- The sign-in follows the same rules as the website: wrong passwords lock the login for a minute after five tries, disabled accounts and customers can't sign in, and only admins can sign in during maintenance. Accounts that still have to set up two-step verification are sent to the website first.
- Sign-ins and sign-outs are written to the [audit log](#audit-log) (`auth.addon_login`, `auth.addon_logout`).

Good to know:

- The add-on works as its agent: it sees only their queues, and mails it adds show up like fetched mail. Every import is written to the audit log as `ticket.mail_imported`, with the key's label.
- **Revoke** an add-on's key here when an agent loses their PC; the add-on stops working at once and asks to sign in again. Agents can end their own sign-ins under **Security**, and changing their password signs all of them out. Disabled accounts stop working at once.
- Add-on keys don't expire.
- Keys you created for the add-on yourself (before version 1.3.0) keep working. Revoke them once the agents have signed in with their own accounts.
- The helpdesk's address is built into the download, and installed add-ons update themselves from the helpdesk. Server-side details are in [Operations](10-operations.md#the-thunderbird-add-on).

## Backups

A backup is one `.zip` file with the whole database and all stored files (attachments, logo). With a backup passphrase, it also contains the encrypted `.env` file.

![Backups](../images/admin-backups.png)

- **Create backup now** makes a backup immediately.
- **Nightly backup:** on by default at 02:30, keeping the newest 14. Needs the scheduler.
- Each backup shows its date, size, rows and files, and whether it **includes the encrypted .env**.
- **Download or restore** (asks for your password):
  - **Download** the file, to keep a copy somewhere other than the server.
  - **Restore this backup** replaces **all** tickets, users, settings and files with the backup's state. Type `RESTORE` to confirm. A safety backup of the current state is made first, the site is in maintenance mode meanwhile, and a failed restore rolls back automatically. Everyone is signed out afterwards.
  - **Also restore the .env file** (with the passphrase) when moving to a new server: it brings back `APP_KEY` and the mail and database settings. Restart PHP afterwards.
- **Upload a backup** from another server, then restore it from the list.

> **Set a backup passphrase.** Put `TICKET_BACKUP_PASSPHRASE` (12+ characters) in `.env` and keep the passphrase somewhere safe, away from the server. Without it, backups leave out `.env` and its `APP_KEY`, and a restore on a new server cannot decrypt mailbox passwords, OAuth tokens, MFA secrets and webhook secrets. The page warns you while no passphrase is set.

Backups are stored in `storage/app/backups` (or `TICKET_BACKUP_PATH`). On the command line: `php artisan ticket:backup` (also `list` and `verify <file>`) and `php artisan ticket:restore <file> [--with-env]`.

## Database

![Database](../images/admin-database.png)

- **Database in use:** type (SQLite or MySQL/MariaDB), location, size, tables and rows.
- **Schema:** pending migrations are listed here when the code was replaced by hand. Take a backup, then click **Run pending migrations** (or `php artisan migrate --force`). An update installed under [Updates](#updates) does this by itself.
- **Move to another database:** copies everything to another database, for example from SQLite to MySQL, in three steps:
  1. **Target:** the SQLite file, or MySQL server, port, database name, user and password. Create the MySQL database first (`CHARACTER SET utf8mb4`).
  2. **Check:** tests the connection and shows whether the target is empty. Existing tables there are deleted only if you confirm.
  3. **Move:** type `MOVE`. The site goes into maintenance mode, every row is copied and counted, and only when everything matches is `.env` switched to the new database (the old one is kept as `.env.before-database-move`). Everyone is signed out. If anything fails, nothing changes; the current database is never modified.

Also available as `php artisan ticket:db-move`.

## Updates

**System → Updates** installs a new version of the helpdesk from an **update package**, without SSH or Composer. It also shows the installed version.

New versions are published as releases on GitHub ([ploplu/pticket](https://github.com/ploplu/pticket/releases)), each with its signed packages. The helpdesk fetches them itself (see [New versions from GitHub](#new-versions-from-github)). Packages can also be built by hand from the source code (see [Operations → Building update packages](10-operations.md#building-update-packages)) and uploaded. There are two kinds:

- a **full package** (`ticket-1.1.0.zip`) holds the whole program and installs over any older version;
- an **update package** (`ticket-1.0.0-to-1.1.0.zip`) holds only the files that changed since one version and installs only over exactly that version. It is much smaller.

Every package is signed. The helpdesk accepts only packages signed with the key whose public part is in `release-key.pub` in the installation folder.

![An update package, checked and ready to install](../images/admin-updates.png)

### New versions from GitHub

The box **New versions from GitHub** at the top of the page:

1. Click **Check for updates**. The page shows the newest release, *Version … is available* or *Version … is up to date*, and when it last checked.
2. **What is new** lists the changes of that version (from its release notes); **Release on GitHub** opens the release page.
3. Click **Download …**. The package is downloaded into the update folder and compared with its SHA-256 checksum on GitHub. It then appears under **Packages** and is checked like an uploaded one, signature included.
4. Install it as described below.

The helpdesk also checks once a day by itself. When a new version is out, the [overview](01-overview.md#warnings) says *Version … is available*. It never installs anything without you.

If GitHub cannot be reached, the page says why: no connection from the server, too many requests (GitHub allows 60 an hour per server address without a token), or a repository that doesn't exist. Set `TICKET_GITHUB_TOKEN` in `.env` (see [Operations → Updating](10-operations.md#updating)) when the server shares its address with many others, or for a private copy of the repository.

An installation that is a **git checkout** (installed with `git clone`) is not updated with packages. The page says so; run `php artisan ticket:update` on the server instead.

### Installing an update

1. **Download** the package from GitHub (above) or **upload a package.** The page shows the upload limit of the server. A larger package can be copied by FTP into the folder shown on the page (`storage/app/updates`); reload the page and it is listed under **Packages**.
2. The package is checked right away (or click **Check** next to it). The page shows the new version, how many files are replaced, added and deleted, and when the package was built. It refuses the package, with the reason, when:
   - the signature is wrong: the package was changed, or signed with another key;
   - it is not newer than the installed version, or it is an update package for another version;
   - the new version needs a newer PHP;
   - PHP cannot write some of the files it would replace (fix the permissions in the hosting panel, then check again).
3. If files were changed by hand on this server since the last update, they are listed: the update will replace them.
4. Enter your password and click **Install update**. Keep the page open. The steps run one after the other and are ticked off:
   1. backup of database and files (a normal backup named `pre-update-…`, listed under [Backups](#backups));
   2. unpack the package and check every file against the signed checksums;
   3. maintenance mode on: other visitors see a "be right back" page, your browser continues;
   4. replace the files;
   5. update the database;
   6. finish and maintenance mode off.

The site is unavailable only during steps 3 to 6, usually less than a minute. Each step is short enough for the PHP time limit of shared hosts; unpacking a large package takes several steps and shows a percentage.

When it is done, the page says *Updated from … to …*. Reload other open pages with Ctrl+F5 so they get the new styles and scripts. The installed package is deleted; the backup is kept.

### When something goes wrong

- If a step fails, the update is **rolled back automatically**: the replaced files are put back, and if the database had already been changed, it is restored from the backup taken in step 1. The page shows the error and what was put back. The system then runs the version from before.
- If the update stops halfway (the browser was closed, the connection dropped), open the Updates page again: it continues where it stopped. If a step cannot finish (for example it was cut off by the time limit), the page shows the error with **Continue** and **Roll back**.
- If even the rollback fails, the page says so and names the backup. Restore it under [Backups](#backups) or with `php artisan ticket:restore`. If the site still shows the maintenance page, run `php artisan up` (or delete `storage/framework/down` by FTP).

While an update is unfinished or failed, the [overview](01-overview.md#warnings) shows a warning until you close the message on the Updates page.

### Good to know

- `.env`, the database and `storage` (attachments, logs, backups) are never touched by an update.
- Installations whose web root is a separate folder (`public_html`, see [shared-hosting.md](../../shared-hosting.md)) get the new styles, scripts and images copied there too. `index.php` and `.htaccess` there are left alone.
- With SSH, `php artisan ticket:update` downloads and installs the newest release from GitHub, `php artisan ticket:update <package.zip>` installs a package file, and `php artisan ticket:update --rollback` undoes an interrupted update. See [Operations → Updating](10-operations.md#updating).
- Installing updates needs the `update:write` permission. The Admin role has it.

## Audit log

The audit log records who did what and when: sign-ins (also failed ones), every change in the administration, ticket exports and deletions. Entries cannot be changed or removed. Changes to single tickets are in each ticket's history instead.

![The audit log](../images/admin-audit.png)

Search by action, person, subject or IP address, and filter by area and date range.

Reading the audit log needs the `audit:read` permission. **It is off by default, even for admins:** tick *Read the audit log* on the Admin role (or another role) under [Roles](02-people.md#roles) to enable it.

The audit entries are also written to `storage/logs/admin-*.log`.

## Jobs log

The jobs log shows what the background jobs did: answers sent, mail fetched, webhooks called, time events, the nightly backup and the daily clean-up. It also shows how long each run took, and why something failed.

![The jobs log](../images/admin-job-log.png)

- **Day:** one log file per day, newest first, kept 30 days. The list shows each file's size.
- **Level:** *All entries*, *Warnings and errors* or *Errors only*. Errors have a red background.
- **Search** looks in the messages and their details, for example a ticket number, an email address or a job name (`CallWebhook`).
- **Download this day** saves the day's raw log file.

Newest entries come first, 100 per page. Times are shown in the system's timezone. For a very large file, only its last 5 MB are shown; download it to see everything.

### Failed jobs

Jobs that gave up after their last attempt are listed above the log, under **Failed jobs**, with the time, the job, the details (for an answer: the ticket, linked, and the recipients; for a webhook: the event and the host) and the error.

- Fix the cause, for example the mail account's server or password, then **Remove** the entry, or **Remove all**.
- A failed answer disappears from the list by itself once it is sent, for example with **Send again** on the ticket. The daily clean-up also removes failures of answers that were sent later.

The [overview](01-overview.md#warnings) counts only the failed jobs listed here.

When the log has errors from the last 24 hours, the [overview](01-overview.md#warnings) shows a warning.

Reading the jobs log and removing failed jobs needs the `log:read` permission. The Admin role has it; give it to other roles under [Roles](02-people.md#roles).

The lines and their meaning are listed under [Operations → Log files](10-operations.md#log-files).
