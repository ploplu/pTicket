# pTicket

[![Latest release](https://img.shields.io/github/v/release/ploplu/pTicket)](https://github.com/ploplu/pTicket/releases/latest)
[![License: GPL v3](https://img.shields.io/badge/license-GPLv3-blue)](LICENSE)

Email-driven helpdesk built on Laravel 12 (PHP 8.2+). No Node.js build step: server-rendered pages,
plain CSS with themeable CSS variables and one small vanilla JavaScript file. It runs on ordinary shared
hosting and updates itself from the GitHub releases.

User documentation: [agent and admin guides](docs/en/README.md).

## Requirements

- PHP 8.2+ with `pdo`, `pdo_sqlite` and/or `pdo_mysql`, `openssl`, `mbstring`, `intl`, `gd`, `zip`,
  `fileinfo`, `curl`, `tokenizer`, `xml`, `ctype`, `sodium` (checks the signature of updates)
- Composer 2 (not needed with the release package or the one-file installer)
- SQLite (default) or MySQL/MariaDB
- A TLS certificate: HTTPS is enforced once installation completes

## Install

**One-file installer (shared hosting, no shell):** download `ticket-install.php` from the
[newest release](https://github.com/ploplu/pTicket/releases/latest), upload only this file into the empty folder
a domain or sub-domain points at, and open it in the browser (`https://helpdesk.example.com/ticket-install.php`).
It checks PHP, downloads the release package (with `vendor/`), checks its signature and every file's checksum,
unpacks it, creates `.env` with a new `APP_KEY` and deletes itself. Then the setup wizard opens. Afterwards point
the document root at `public/` if the panel allows it (the `.htaccess` it writes routes requests there otherwise),
and add the cron job (see [docs/shared-hosting.md](docs/shared-hosting.md)).

**Release package:** download `ticket-x.y.z.zip`, unpack `files/` into the installation folder, copy
`.env.example` to `.env`, set `APP_KEY` (`php artisan key:generate`) and open `/install`.

**From git:**

```bash
git clone https://github.com/ploplu/pTicket.git helpdesk && cd helpdesk
```

then continue with the install script for your system:

**Linux**

```bash
sudo ./setup/install-linux.sh --web-user www-data
```

**Windows** (elevated PowerShell)

```powershell
.\setup\install-windows.ps1
```

Both scripts check PHP, run `composer install`, create `.env` and the app key, and register the
every-minute scheduler (cron / Task Scheduler). Then point the web server at `public/`
(see `setup/nginx.conf.example`, `setup/apache.conf.example`, or `public/web.config` for IIS) and either:

- open `https://your-host/install` and follow the wizard, or
- run `php artisan ticket:install` (all values can be given as options, see `--help`).

Plain HTTP is accepted only until installation completes. For local testing without a certificate,
untick "Require HTTPS" in the wizard or pass `--no-https`.

To reinstall, delete `storage/app/installed.lock` (and the database).

**Shared hosting** (cPanel, Plesk, …): see [docs/shared-hosting.md](docs/shared-hosting.md). It covers a
host check page (`setup/hosting-check.php`), moving an existing installation, and cron without SSH.

Times are stored in UTC. The timezone chosen during installation (`timezone` setting, falling back to
`TICKET_TIMEZONE`) is used for displayed times, ticket numbers and the dashboard's "today"/"this week".

## Development

```bash
php artisan serve
php artisan test
```

## Administration

Admins manage everything under **Administration** (`/admin`): settings (name, logo, timezone,
maintenance mode, MFA default, country filter, portal links, spam/newsletter routing), queues, groups,
admins and agents, customers, mail accounts (with aliases, OAuth connect and a connection test),
pre-filter rules (with a dry-run tester), event rules, statuses, custom fields, signatures, themes and
API keys. Changes are logged to `storage/logs/admin-*.log`.

Eight themes are built in (Light, Dark, Ocean, Forest, Sunset, High Contrast, Solarized, Midnight Purple).
Admins copy one to make their own (colours, corner radius, font, optional custom CSS) and pick the default;
everyone can choose their own theme under **Account → Appearance**.

## Backup and restore

A backup is one `.zip` with the whole database, all stored files (attachments, logo) and, when
`TICKET_BACKUP_PASSPHRASE` is set, the `.env` file encrypted with that passphrase. Set it: `.env` holds
`APP_KEY`, without which a restored system cannot decrypt mailbox passwords, OAuth tokens and MFA secrets.
Keep the passphrase somewhere other than the server.

- **Nightly:** on by default at 02:30, keeping the newest 14 (Administration → Backups).
- **Manually:** `php artisan ticket:backup` (also `list` and `verify <file>`), or "Create backup now".
- **Off-site:** copy the files from `storage/app/backups` (`TICKET_BACKUP_PATH`) or download them in the panel.
- **Restore:** `php artisan ticket:restore <file>` (add `--with-env` on a new server), or from the panel.
  The backup is checked first, a `pre-restore-…` safety backup is taken, the site is in maintenance mode
  meanwhile, and a failed restore rolls back automatically. Everyone is signed out afterwards.

**Moving to a new server:** install the code, run the installer with the same database type, copy the backup into
`storage/app/backups`, then `php artisan ticket:restore <file> --with-env` and restart PHP.

## Updating

Every published release carries signed update packages. Installations accept them only with a valid signature
of the key in `release-key.pub`; a package that was changed or signed with another key is refused.

- **Administration → Updates → Check for updates** shows the newest release and its notes; **Download** fetches
  the package, then **Install update** takes a backup, replaces the files step by step (within the hosts' PHP
  time limit), runs the migrations and rolls everything back if a step fails. The scheduler checks once a day
  and the admin overview mentions a new version (`TICKET_UPDATE_CHECK=false` turns that off).
- **Command line:** `php artisan ticket:update --check` (exit code 10 = update available),
  `php artisan ticket:update` (download and install the newest release), `php artisan ticket:update <file>`
  (a package file), `php artisan ticket:update --rollback`.
- **Git checkouts** (a `.git` folder in the installation): `php artisan ticket:update` takes a backup, runs
  `git pull --ff-only`, `composer install` when `composer.lock` changed, and the migrations.
- **By hand:** after replacing the code, `composer install --no-dev`, then `php artisan migrate --force`
  (or *Run pending migrations* in Administration → Database).

The repository is set with `TICKET_GITHUB_REPO` (default `ploplu/pTicket`). A token (`TICKET_GITHUB_TOKEN`,
fine-grained, *Contents: read-only*) is only needed for a private fork, or past GitHub's 60 anonymous requests
an hour.

## Releasing a version

1. Raise the number in `VERSION` and add its section to `CHANGELOG.md` (`## 1.4.0 (date)`).
2. Commit, tag and push: `git tag v1.4.0 && git push && git push origin v1.4.0`.

The workflow [`release-package.yml`](.github/workflows/release-package.yml) then creates the GitHub release with
the notes from `CHANGELOG.md` and attaches the signed full package `ticket-x.y.z.zip`, the small update package
from the previous release `ticket-a.b.c-to-x.y.z.zip`, and the one-file installer. It refuses to run when
`VERSION` doesn't match the tag.

It signs with the repository secret **`TICKET_SIGNING_KEY`**: the content of the private key file that
`php artisan ticket:release --keys` created once (`~/.ticket-release/signing.key`). Set it under *Settings →
Secrets and variables → Actions*. Keep the key: installations accept only packages signed with it.

Packages can also be built locally with `php artisan ticket:release [--from=<version>]` (into `releases/`).

## Operations

| Command | Purpose |
|---|---|
| `php artisan ticket:maintenance on\|off` | Only admins can sign in while on |
| `php artisan ticket:geo [show\|mode\|countries\|allow-ip\|remove-ip] [value]` | Country filtering and the IP allow-list (e.g. `ticket:geo allow-ip 203.0.113.0/24`) |
| `php artisan ticket:geoip-update` | Download the GeoLite2 country database (needs `MAXMIND_LICENSE_KEY`) |
| `php artisan ticket:fetch-mail [account] [--sync]` | Fetch mail (the scheduler runs this every minute; each account has its own cron schedule) |
| `php artisan ticket:mail-test {account}` | Test an account's IMAP connection and login |
| `php artisan ticket:import-eml {account} {files...}` | Process .eml files exactly like fetched mail |
| `php artisan ticket:api-key create --user=<email> --name=<label> [--scopes=..] [--days=N]` | Create a REST API key (shown once); also `list` and `revoke <prefix>` |
| `php artisan ticket:db-move {sqlite\|mysql} [--host= --database= --username=] [--path=] [--replace]` | Copy all data to another database (e.g. SQLite → MySQL) and switch `.env` to it; also in Administration → Database |

Security controls are documented in [docs/security.md](docs/security.md), mail handling in [docs/mail.md](docs/mail.md), and the REST API in [docs/api.yaml](docs/api.yaml) (OpenAPI 3).

## REST API quick start

```bash
php artisan ticket:api-key create --user=agent@example.com --name="Webshop"
curl -X POST https://helpdesk.example.com/api/v1/tickets \
  -H "X-Api-Key: tk_xxxxxxxx_..." -H "Content-Type: application/json" \
  -d '{"customer_email":"buyer@example.com","subject":"Order not delivered","body":"Order 4711 never arrived."}'
```
