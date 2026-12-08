# Operations

This chapter is for whoever runs the server. More technical details are in the [project README](../../../README.md), [mail.md](../../mail.md), [security.md](../../security.md) and [shared-hosting.md](../../shared-hosting.md).

## Requirements

- PHP 8.2 or newer with `pdo`, `pdo_sqlite` and/or `pdo_mysql`, `openssl`, `mbstring`, `intl`, `gd`, `zip`, `fileinfo`, `curl`, `tokenizer`, `xml`, `ctype`, `sodium` (checks the signature of updates; also used for encrypted backups), `ldap` for directory sign-in
- Composer 2, only when installing from git (the release packages and the one-file installer contain `vendor/`)
- SQLite (default, no database server needed) or MySQL/MariaDB
- A TLS certificate: HTTPS is enforced once installation is complete
- No Node.js and no background daemon: everything runs through PHP and the scheduler

## Installation

There are three ways. All of them end in the setup wizard.

### One-file installer (shared hosting, no SSH)

1. Download `ticket-install.php` from the [newest release](https://github.com/ploplu/pticket/releases/latest).
2. Upload only this file into the empty folder that should hold the helpdesk, best the folder a domain or sub-domain points at.
3. Open it in the browser, for example `https://helpdesk.example.com/ticket-install.php`.

It checks PHP (version, extensions, a database driver, `sodium`, HTTPS downloads, a writable folder) and lists what is missing. Then it downloads the newest release package from GitHub, checks its signature against the key built into the installer and every file against its checksum, unpacks it, creates `.env` with a new `APP_KEY` and deletes itself. The setup wizard opens.

Afterwards, point the domain's document root at the `public/` folder if the hosting panel allows it. Otherwise the `.htaccess` it wrote routes every request into `public/` (Apache). Then add the cron job (see [The scheduler](#the-scheduler) and [shared-hosting.md](../../shared-hosting.md)).

### Release package

Download `ticket-x.y.z.zip` from the [releases](https://github.com/ploplu/pticket/releases), unpack its `files/` folder into the installation folder, copy `.env.example` to `.env`, set `APP_KEY` (`php artisan key:generate`) and open `/install`.

### From git, with the install scripts

```bash
git clone https://github.com/ploplu/pticket.git helpdesk && cd helpdesk
```

**Linux:**

```bash
sudo ./setup/install-linux.sh --web-user www-data
```

**Windows** (elevated PowerShell):

```powershell
.\setup\install-windows.ps1
```

The scripts check PHP, run `composer install`, create `.env` and the app key, and register the every-minute scheduler. Point the web server at the `public/` folder (examples: `setup/nginx.conf.example`, `setup/apache.conf.example`, `public/web.config` for IIS), then either:

- open `https://your-host/install` and follow the wizard (database, system name, timezone, first admin account), or
- run `php artisan ticket:install` (see `--help` for all options).

Plain HTTP is accepted only until installation completes; for local tests without a certificate untick *Require HTTPS* in the wizard (or `--no-https`).

Shared hosting (cPanel, Plesk, DirectAdmin): see [shared-hosting.md](../../shared-hosting.md), including the host check page `setup/hosting-check.php`.

## The scheduler

The helpdesk needs `php artisan schedule:run` **every minute** (cron on Linux, Task Scheduler on Windows; the install scripts set it up). It runs:

- fetching mail (each account on its own schedule),
- sending queued answers and webhooks,
- SLA warnings and breaches, idle-ticket rules, pending dates,
- the nightly backup and the weekly GeoIP update.

If the scheduler stops, mail is no longer fetched; the [administration overview](01-overview.md#warnings) warns after an hour.

**When the host's cron cannot run `artisan`**, use `public/cron.php` instead. It runs the same tasks, all inside one PHP process, so it also works where `proc_open` is disabled. Two ways:

| Way | Set-up |
|---|---|
| As a PHP file, every minute | `php /path/to/ticket/public/cron.php` |
| As a web address, called every minute by the host or an external service such as cron-job.org | Set `TICKET_CRON_KEY` in `.env` to at least 32 random characters, then call `https://your-host/cron.php?key=<that key>` |

Without the key, or with a wrong one, the address answers *403* and runs nothing. It answers with one line such as `3 task(s) due, 3 ran, 0 skipped, 0 failed, 2.4 s.`, and with status 500 if a task failed. Details and the set-up with a separate web root are in [shared-hosting.md](../../shared-hosting.md#381-without-a-usable-cron-job-cronphp).

## Log files

All logs are in `storage/logs/`. One file is written per day, and old files are deleted automatically.

| File | Contents | Kept |
|---|---|---|
| `jobs-YYYY-MM-DD.log` | Background work, see below | 30 days (`LOG_JOBS_DAYS`) |
| `admin-YYYY-MM-DD.log` | Changes in the administration, the same entries as the [audit log](09-system.md#audit-log) | 365 days (`LOG_ADMIN_DAYS`) |
| `laravel.log` | Application errors | – |

The jobs log can also be read in the browser: Administration → [Jobs log](09-system.md#jobs-log).

The **jobs log** records every queued job and every scheduled task: when it ran, how long it took, and why it failed. Each job also adds a line about its result:

| Line | Meaning |
|---|---|
| `Mail sent.` / `Mail not sent.` | An answer or forward: ticket number, recipients and, on failure, the reason |
| `Mail fetched.` | New mail from a mail account, counted by result (new ticket, added to a ticket, ignored, …) |
| `Mail fetch failed.`, `Inbound message failed` | The mailbox could not be read, or one message could not be processed (it is flagged in the mailbox) |
| `Webhook delivered.` / `Webhook refused.` | A webhook call with the HTTP status. Only the host of the address is logged, never its path, which often holds a token. |
| `Time events fired.` | Pending dates reached, SLA warnings and breaches, idle-ticket rules |
| `Nightly backup created.` / `Nightly backup failed.` | File name, size, rows, files, whether `.env` is included, old backups deleted |
| `Expired rows removed.` | The daily clean-up of expired trusted browsers, portal links and web requests, and of failed answers that were sent later |
| `Job attempt failed, it will be retried.` | A temporary failure; the job runs again later |
| `Job failed.` / `Task failed.` | The job or task gave up, with the error. Failed jobs are also listed on the [Jobs log](09-system.md#failed-jobs) page. |
| `Task skipped: its previous run is still busy.` | A long task (for example the backup) was still running |

Example:

```text
[2026-10-27 02:30:41] production.INFO: Nightly backup created. {"file":"backup-2026-10-27-023012.zip","size":48211933,"rows":18422,"files":311,"env":"included"}
[2026-10-27 02:30:41] production.INFO: Task finished. {"task":"ticket:backup --scheduled","seconds":29.4}
[2026-10-27 09:12:03] production.INFO: Mail sent. {"ticket":"20261027-0012","article":5521,"type":"outbound","to":"anna@customer.example"}
[2026-10-27 09:12:03] production.INFO: Job finished. {"job":"SendArticleMail","id":"912","attempt":1,"tries":3,"seconds":0.84}
```

The tasks that run every minute (fetch scheduling, time events, the queue worker) are not logged when they succeed, so the file stays readable. To see every run, for example while checking that the scheduler works, set `LOG_JOBS_LEVEL=debug` in `.env`. `LOG_JOBS_PATH` moves the log elsewhere.

## Command line

| Command | Purpose |
|---|---|
| `php artisan ticket:maintenance on\|off` | Maintenance mode: only admins can sign in |
| `php artisan ticket:geo [show\|mode\|countries\|allow-ip\|remove-ip] [value]` | Country filter and IP allow-list, also to recover from a lock-out |
| `php artisan ticket:geoip-update` | Download the GeoLite2 country database (needs `MAXMIND_LICENSE_KEY`) |
| `php artisan ticket:fetch-mail [account] [--sync]` | Fetch mail now |
| `php artisan ticket:mail-test {account}` | Test an account's IMAP connection and login |
| `php artisan ticket:import-eml {account} {files...}` | Process `.eml` files exactly like fetched mail |
| `php artisan ticket:api-key create --user=<email> --name=<label> [--scopes=..] [--days=N]` | Create an API key (also `list` and `revoke <prefix>`) |
| `php artisan ticket:backup [list\|verify <file>]` | Create, list or verify backups |
| `php artisan ticket:restore <file> [--with-env]` | Restore a backup |
| `php artisan ticket:db-move {sqlite\|mysql} …` | Move to another database |
| `php artisan ticket:release [--from=<version>] [--keys]` | Build a signed update package (on the PC with the source code) |
| `php artisan ticket:update [<package.zip>] [--check] [--rollback] [--yes]` | Update from GitHub (no file given), install a package file, only check for a new version, or undo an interrupted update |
| `php artisan ticket:cron` | Run the due scheduled tasks in this process (what `cron.php` does) |

## Updating

The usual way is Administration → [Updates](09-system.md#updates): **Check for updates** finds the newest release on GitHub, **Download** fetches its signed package, and **Install update** takes a backup, replaces the files, updates the database and rolls everything back if a step fails.

On the command line:

| Command | What it does |
|---|---|
| `php artisan ticket:update --check` | Only checks GitHub. Exit code 10 means a new version is available, 0 that it is up to date (for monitoring scripts). |
| `php artisan ticket:update` | Downloads the newest release from GitHub and installs it, after asking. `--yes` skips the question. |
| `php artisan ticket:update <package.zip>` | Installs a package file. |
| `php artisan ticket:update --rollback` | Undoes an interrupted update. |

Packages are installed exactly as on the Updates page, backup and automatic rollback included.

**Git checkouts:** in an installation made with `git clone` (it has a `.git` folder), `php artisan ticket:update` takes a backup, runs `git pull --ff-only`, `composer install` when `composer.lock` changed (without development packages if they weren't installed before), and the migrations. `--no-backup` skips the backup, for when you have just taken one. The Updates page doesn't install packages there.

**Settings in `.env`:**

| Setting | Purpose |
|---|---|
| `TICKET_GITHUB_REPO` | The repository the releases come from, default `ploplu/pticket`. Change it only for your own copy (fork). |
| `TICKET_GITHUB_TOKEN` | Optional. A fine-grained GitHub token with *Contents: read-only*, for a private repository or when GitHub's 60 anonymous requests an hour per server address are not enough. |
| `TICKET_UPDATE_CHECK` | `false` turns off the daily check and the overview's *Version … is available* message. |

The server needs outgoing HTTPS to `api.github.com` and `github.com`, and to the GitHub download servers the packages are redirected to. Without it, download the package on a PC and upload it on the Updates page.

By hand, without a package:

1. Take a backup (Administration → Backups or `php artisan ticket:backup`).
2. Replace the code with the new version.
3. `composer install --no-dev`
4. `php artisan migrate --force`, or **Run pending migrations** under Administration → Database.

## Publishing a release on GitHub

This is for whoever maintains the code. Releases are built on GitHub by the workflow `.github/workflows/release-package.yml`; nothing has to be built on a PC.

**Once:** create the signing key on your PC with `php artisan ticket:release --keys` (see below), and store the content of the private key file (`.ticket-release/signing.key` in your user folder) as the repository secret **`TICKET_SIGNING_KEY`** (GitHub → the repository → *Settings → Secrets and variables → Actions*). Without it the workflow stops and publishes nothing.

**For each new version:**

1. Raise the number in `VERSION` and add its section to `CHANGELOG.md`, headed `## 1.5.0 (date)`.
2. Commit and push, then tag and push the tag:

   ```bash
   git tag v1.5.0
   git push origin v1.5.0
   ```

The workflow checks that `VERSION` matches the tag, builds the packages with the signing key and creates the release with that version's section of `CHANGELOG.md` as its notes. It attaches:

| File | What it is |
|---|---|
| `ticket-1.5.0.zip` | The full signed package (program and `vendor/`): for new installations and for updates from any older version. |
| `ticket-1.4.0-to-1.5.0.zip` | A small signed update package from the previous release: only what changed. |
| `ticket-install.php` | The [one-file installer](#one-file-installer-shared-hosting-no-ssh). |

Installations see the new version at their next check. If the workflow failed (for example the secret was missing), fix the cause and run it again for the existing tag: GitHub → *Actions → Release package → Run workflow*, with the tag.

Good to know:

- The repository uses SHA-256 object names, which `actions/checkout` cannot fetch; the workflow checks the tag out with plain git commands instead.
- The installer has the public key and the list of top-level folders built in. A test (`GitHubUpdateTest`) fails when they no longer match `release-key.pub` and the release contents.

## Building update packages

Packages can also be built by hand on the PC that holds the source code, with `php artisan ticket:release`, for example for a server without access to GitHub. The version number is in the file `VERSION` (the first version is 1.0.0); `CHANGELOG.md` lists what changed in each version.

**Once:** create the signing key.

```bash
php artisan ticket:release --keys
```

- The **private key** is written to `.ticket-release/signing.key` in your user folder (`TICKET_RELEASE_PRIVATE_KEY` changes the place). Keep it there, back it up, and never upload it: whoever has it can build packages that your installations accept. If it is lost, installations accept new packages only after `release-key.pub` was replaced on them by hand.
- The **public key** is written to `release-key.pub` in the project. It ships with every release; installations check packages against it.

The key is created only once; the GitHub releases use the same one (as the `TICKET_SIGNING_KEY` secret).

**For each new version:**

1. Raise the number in `VERSION`, for example `1.0.0` → `1.1.0`, and add a section to `CHANGELOG.md`.
2. Build the package:

   | Command | Builds |
   |---|---|
   | `php artisan ticket:release --from=1.0.0` | `releases/ticket-1.0.0-to-1.1.0.zip`: only the files changed since 1.0.0, plus the list of files to delete. Small; installs only over 1.0.0. |
   | `php artisan ticket:release` | `releases/ticket-1.1.0.zip`: the whole program (about 50 MB with `vendor`). Installs over any older version. |

3. Install it under Administration → Updates on each server.

Good to know:

- A package contains `app`, `bootstrap`, `config`, `database` (without the database file), `docs`, `lang`, `public`, `resources`, `routes`, `setup`, `vendor` and the files in the project root such as `composer.lock` and `VERSION`. Never `.env`, `storage`, `tests` or caches.
- `vendor` is packed as it is on the PC. An update package contains it only where it changed, for example after `composer update`.
- The file list of every built version is kept in `releases/manifests/`. Keep the `releases` folder: update packages can only be built from versions listed there. Do not upload it to the servers.
- A version number cannot be built twice with different files: raise the number instead.
- **Never add a new top-level folder** to the project for the program. Installed versions accept only the folders listed above and refuse a whole package that contains anything else (*This is not an update package of this helpdesk*). New files go into an existing folder, usually `resources/`.

## The documentation

The guides are Markdown files in `docs/`, and the helpdesk shows them under **❓ Help** (see the [agent guide](../agent/01-getting-started.md#help)).

- `docs/<language>/` holds the guides of one language (`en/agent`, `en/admin`, their images in `en/images`). Help uses the folder of the staff language (`APP_LOCALE`) when it has a `README.md`, otherwise `en`. A translation is added by copying `docs/en` to, for example, `docs/de` and translating the files.
- The technical references (`mail.md`, `security.md`, `shared-hosting.md`, `api.yaml`) are in `docs/` itself.
- New or changed files appear right away; nothing has to be built. The sidebar takes each chapter's title from its first heading and sorts the chapters by file name.
- The agent guide is shown to all staff. The administrator guide and the technical references are shown only to people who may open the administration. Links to pages a reader may not open appear as plain text.
- Updates replace `docs/` like the rest of the program. `TICKET_DOCS_PATH` points Help at another folder.

## The mobile app

The helpdesk can be installed as an app on phones and tablets (a "progressive web app"; see the [agent guide](../agent/12-mobile-app.md)). There is no app store and nothing to build; the browser installs it from the website.

- **The certificate must be trusted by the phones.** Browsers only install the app over HTTPS with a certificate they trust. With a public certificate (Let's Encrypt or a commercial one) this just works. With a certificate from your own certificate authority, install and trust that CA on every phone: on iPhone install the profile, then switch it on under *Settings → General → About → Certificate Trust Settings*. On Android add it under *Settings → Security → Encryption & credentials → Install a certificate → CA certificate*.
- **The phones must reach the server.** If the helpdesk is only reachable inside your network, the app only works on the office Wi-Fi or over VPN. Otherwise it shows its "No connection" page.
- **Files involved:** `public/sw.js` (the service worker), `public/offline.html` (the "No connection" page), `/manifest.webmanifest` and the icons under `/branding/icon-…png`. The icons are made from the logo and kept in `storage/app/app-icons`. A web server or proxy in front of the helpdesk must let these addresses through.
- **What is stored on the phone:** only the stylesheet, the script and the offline page. Pages, tickets and attachments are never cached on the device. They are always loaded from the server.
- **Sign-ins:** the app uses the normal session cookies. *Keep me signed in* and the remembered two-step browsers apply to the app like to any browser. On iPhone the app has its own cookie store, separate from Safari.

## The Thunderbird add-on

The helpdesk ships its own Thunderbird add-on (see [System → The Thunderbird add-on](09-system.md#the-thunderbird-add-on) and the [agent guide](../agent/13-thunderbird.md)). Nothing has to be built: the helpdesk packs it the first time someone downloads it.

- **Addresses:** `/thunderbird/helpdesk.xpi` (the add-on) and `/thunderbird/updates.json` (Thunderbird checks it for updates). Both are public on purpose, because Thunderbird fetches updates without signing in. They hold no secrets: agents sign in to the add-on with their own account, through `/api/v1/addon/login`. A proxy in front of the helpdesk must let them through, together with `/api/v1/`.
- **The address is built in.** The package contains `APP_URL` as the helpdesk address and as the update address. After changing `APP_URL`, the next download is packed again with the new address. Add-ons that are already installed keep the old address until the agent changes it in the settings.
- **Sources and package:** the sources are in `resources/thunderbird-addon/`. The packed file and its details are kept in `storage/app/thunderbird/`. It is packed again automatically when a source file changes.
- **Updates:** installed add-ons update only when the `version` in `resources/thunderbird-addon/manifest.json` goes up. Raise it whenever the add-on changes. Helpdesk updates carry the add-on along.
- **The add-on isn't signed by Mozilla.** Thunderbird installs it from a file anyway; it doesn't come from addons.thunderbird.net.
- **The certificate must be trusted by Thunderbird.** Thunderbird has its own list of certificate authorities. With a certificate from your own CA, either set `security.enterprise_roots.enabled` to `true` (Settings → General → Config Editor; Thunderbird then trusts the CAs in the Windows certificate store), or import the CA under Settings → Privacy & Security → Manage Certificates → Authorities. Otherwise the add-on reports *Cannot reach …* and the space shows a certificate warning.
- **Large mails:** mails are uploaded as a whole (up to 50 MB). PHP's `upload_max_filesize` and `post_max_size` must allow that size. Attachments larger than the mail attachment limit are skipped, as with fetched mail.

## Moving to a new server

1. Install the code on the new server and run the installer with the same database type.
2. Copy the backup into `storage/app/backups` (or upload it under Administration → Backups).
3. `php artisan ticket:restore <file> --with-env` and restart PHP.

## Security in short

- HTTPS only, with HSTS; strict Content-Security-Policy and security headers.
- Two-step verification (authenticator app or email codes), on by default.
- Passwords of at least 12 characters; bcrypt hashing.
- Mailbox passwords, OAuth tokens, MFA secrets and webhook secrets are encrypted with `APP_KEY`.
- Incoming HTML mail is sanitised and shown in a sandboxed frame without external content.
- Optional country filter with an IP allow-list.
- The audit log records sign-ins and administration changes.
- Update packages are signed (Ed25519) and every file is checked before it is installed.

The full list is in [security.md](../../security.md).
