<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Installation lock
    |--------------------------------------------------------------------------
    | The installer writes this file when setup completes. While it is missing
    | every request is redirected to /install and plain HTTP is tolerated.
    */
    'install_lock' => env('TICKET_INSTALL_LOCK', storage_path('app/installed.lock')),

    // The .env file the installer writes to.
    'env_path' => env('TICKET_ENV_PATH', base_path('.env')),

    // Language of the staff side. Kept apart from app.locale, which follows the visitor (SetPortalLocale).
    'staff_locale' => env('APP_LOCALE', 'en'),

    /*
    |--------------------------------------------------------------------------
    | Transport security
    |--------------------------------------------------------------------------
    | Once installed, plain HTTP requests are redirected to HTTPS and an HSTS
    | header is sent. Only disable this for local development.
    */
    'force_https' => (bool) env('TICKET_FORCE_HTTPS', true),

    'hsts_max_age' => (int) env('TICKET_HSTS_MAX_AGE', 31536000),

    // Comma-separated proxy IPs/CIDRs whose X-Forwarded-* headers are trusted, or "*".
    'trusted_proxies' => env('TICKET_TRUSTED_PROXIES'),

    'backup' => [
        // Outside the web root. Downloads go through the admin panel only.
        'path' => env('TICKET_BACKUP_PATH', storage_path('app/backups')),
        // Encrypts the copy of .env (with APP_KEY) inside each backup; without it .env is left out.
        'passphrase' => env('TICKET_BACKUP_PASSPHRASE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Releases and updates
    |--------------------------------------------------------------------------
    | `php artisan ticket:release` builds signed update packages on the
    | developer's PC; Administration → Updates installs them. The private key
    | never leaves that PC; the public key ships as release-key.pub.
    */
    // Key for calling public/cron.php as a web address (hosts without a usable cron job).
    // Empty: cron.php only runs from the command line. Use at least 32 random characters.
    'cron_key' => env('TICKET_CRON_KEY'),

    'release' => [
        // The installation the packages are built from and installed into.
        'root' => base_path(),
        'public_key' => env('TICKET_RELEASE_PUBLIC_KEY', base_path('release-key.pub')),
        'private_key' => env('TICKET_RELEASE_PRIVATE_KEY', rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME') ?: base_path('..')), '\\/').'/.ticket-release/signing.key'),
        // Built packages, and the file list of every release (needed for small update packages).
        'output' => env('TICKET_RELEASE_OUTPUT', base_path('releases')),
        // Uploaded packages and the state of a running update.
        'updates' => env('TICKET_UPDATES_PATH', storage_path('app/updates')),
        // Longest a single step may run in the browser, below the hosts' usual 30 s limit.
        'step_seconds' => 15,
        // Published releases on GitHub: Administration → Updates and `ticket:update` download
        // their signed packages from there. A token is only needed for a private fork
        // (fine-grained, "Contents: read-only") or past GitHub's 60 anonymous requests an hour.
        'github' => [
            'repo' => env('TICKET_GITHUB_REPO', 'ploplu/pTicket'),
            'token' => env('TICKET_GITHUB_TOKEN'),
            // Look for a new release once a day (scheduler) and mention it on the admin overview.
            'daily_check' => (bool) env('TICKET_UPDATE_CHECK', true),
        ],
        // Composer for `ticket:update` in a git checkout (e.g. "php C:/tools/composer.phar").
        'composer' => env('TICKET_COMPOSER', 'composer'),
    ],

    // The Markdown documentation shown under /help.
    'docs_path' => env('TICKET_DOCS_PATH', base_path('docs')),

    // Timezone for displayed times and dashboard day boundaries; storage stays in app.timezone (UTC).
    'timezone' => env('TICKET_TIMEZONE', 'UTC'),

    /*
    |--------------------------------------------------------------------------
    | Multi-factor authentication
    |--------------------------------------------------------------------------
    */
    'mfa' => [
        'email_code_ttl' => 10,      // minutes an emailed code stays valid
        'max_attempts' => 5,         // wrong codes before the challenge is reset
        'trust_cookie' => 'mfa_trust',
    ],

    /*
    |--------------------------------------------------------------------------
    | Mail ingestion
    |--------------------------------------------------------------------------
    */
    'mail' => [
        'fetch_limit' => (int) env('TICKET_MAIL_FETCH_LIMIT', 50),   // messages per account per run
        'max_attachment_mb' => (int) env('TICKET_MAIL_MAX_ATTACHMENT_MB', 25),
        'imap_timeout' => 30,
    ],

    // REST API requests per minute per key.
    'api_rate_limit' => (int) env('TICKET_API_RATE_LIMIT', 120),

    'webhooks' => [
        'timeout' => 10,
        // Allow webhook targets on private/loopback networks (intranet integrations).
        'allow_private' => (bool) env('TICKET_WEBHOOKS_ALLOW_PRIVATE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Country filtering (MaxMind GeoLite2)
    |--------------------------------------------------------------------------
    | The mode and country list are admin settings; these are infrastructure.
    */
    'geoip' => [
        'database' => env('TICKET_GEOIP_DATABASE', storage_path('app/geoip/GeoLite2-Country.mmdb')),
        'license_key' => env('MAXMIND_LICENSE_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Branding
    |--------------------------------------------------------------------------
    */
    'logo_max_kb' => 2048,

    'logo_mimes' => ['png', 'jpg', 'jpeg'],

    'ticket_number_prefix' => env('TICKET_NUMBER_PREFIX', ''),

];
