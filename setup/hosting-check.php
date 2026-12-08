<?php
/**
 * Shared-hosting pre-flight check for the ticket system (see docs/shared-hosting.md).
 *
 * Upload this single file to the web folder of the hosting account, open it in a
 * browser, then DELETE it. It shows pass/fail results plus the host's folder and
 * PHP paths (never secrets or php.ini values), and stops working 24 hours after
 * it was uploaded.
 *
 * Standalone on purpose: it runs before the application is on the server.
 */

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'");

if (time() - (int) filectime(__FILE__) > 86400) {
    http_response_code(410);
    exit('This check has expired. Delete hosting-check.php, or upload it again to re-run it.');
}

const EXTENSIONS = ['pdo', 'openssl', 'mbstring', 'intl', 'gd', 'zip', 'fileinfo', 'curl', 'tokenizer', 'xml', 'ctype'];
const MAIL_PORTS = [993 => 'IMAP (SSL)', 143 => 'IMAP (STARTTLS)', 465 => 'SMTP (SSL)', 587 => 'SMTP (STARTTLS)'];

function bytes(string $value): int
{
    $value = trim($value);
    $unit = strtolower(substr($value, -1));
    $number = (int) $value;

    return match ($unit) {
        'g' => $number * 1024 ** 3,
        'm' => $number * 1024 ** 2,
        'k' => $number * 1024,
        default => $number,
    };
}

$disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
$checks = [];
$add = function (string $label, bool $ok, bool $required = true, string $hint = '') use (&$checks) {
    $checks[] = compact('label', 'ok', 'required', 'hint');
};

$add('PHP 8.2 or newer (found '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.')', PHP_VERSION_ID >= 80200, true,
    'Choose PHP 8.2 or newer in the hosting panel ("Select PHP version" / "PHP settings").');

foreach (EXTENSIONS as $extension) {
    $add("PHP extension: {$extension}", extension_loaded($extension), true, 'Enable it in the hosting panel\'s PHP extension list.');
}

$add('Database driver: SQLite', extension_loaded('pdo_sqlite'), false, 'Needed only if you keep the SQLite database.');
$add('Database driver: MySQL / MariaDB', extension_loaded('pdo_mysql'), false, 'Needed only if you use a MySQL database.');
$add('At least one database driver', extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'));
$add('PHP extension: sodium (encrypted backups)', extension_loaded('sodium'), false);

$add('proc_open is allowed (scheduler)', function_exists('proc_open') && ! in_array('proc_open', $disabled, true), false,
    'Without it, use public/cron.php as the cron job (guide section 3.8.1).');

$memory = (string) ini_get('memory_limit');
$add('memory_limit at least 128M (found '.$memory.')', $memory === '-1' || bytes($memory) >= 128 * 1024 ** 2, false);

$upload = min(bytes((string) ini_get('upload_max_filesize')), bytes((string) ini_get('post_max_size')));
$add('Uploads up to '.round($upload / 1024 ** 2).' MB (attachments, backup uploads)', $upload >= 20 * 1024 ** 2, false,
    'Raise upload_max_filesize and post_max_size if you want to upload larger attachments or backups.');

$add('This folder is writable', is_writable(__DIR__), false);

$https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$add('Opened over HTTPS', $https, false, 'Enable a (free Let\'s Encrypt) certificate for the domain, then open this page with https://.');

if (function_exists('apache_get_modules')) {
    $add('Apache mod_rewrite', in_array('mod_rewrite', apache_get_modules(), true), true);
}

// Outbound mail connections: only to a host the visitor types in, only on the mail ports.
$host = trim((string) ($_POST['host'] ?? ''));
$portResults = [];
if ($host !== '' && preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i', $host)) {
    foreach (MAIL_PORTS as $port => $label) {
        $socket = @fsockopen($host, $port, $errno, $error, 5);
        $portResults[] = ['label' => "{$label}: {$host}:{$port}", 'ok' => (bool) $socket];
        if ($socket) {
            fclose($socket);
        }
    }
}

// ---- What kind of host is this? Only filesystem probes; open_basedir may hide them, hence "unknown".

$probe = function (string $path): bool {
    try {
        return @file_exists($path);
    } catch (Throwable) {
        return false;
    }
};
$windows = DIRECTORY_SEPARATOR === '\\';

$panel = match (true) {
    $probe('/usr/local/cpanel') => 'cPanel',
    $probe('/opt/plesk') || $probe('/usr/local/psa') || $probe('C:\\Program Files (x86)\\Plesk') || $probe('C:\\Program Files\\Plesk') => 'Plesk',
    $probe('/usr/local/directadmin') => 'DirectAdmin',
    $probe('/usr/local/ispconfig') => 'ISPConfig',
    default => null,
};

$software = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
$server = match (true) {
    stripos($software, 'litespeed') !== false => 'LiteSpeed',
    stripos($software, 'apache') !== false => 'Apache',
    stripos($software, 'iis') !== false => 'IIS',
    stripos($software, 'nginx') !== false => 'nginx',
    default => null,
};
$serverNote = match ($server) {
    'Apache', 'LiteSpeed' => 'Uses the included public/.htaccess: nothing to configure.',
    'IIS' => 'Uses the included public/web.config (needs the IIS URL Rewrite module, usually installed by the host).',
    'nginx' => 'nginx ignores .htaccess. Many hosts put Apache behind it; if pages other than the start page show "Not Found", ask the host to apply setup/nginx.conf.example.',
    default => 'Could not tell. On Apache or LiteSpeed the included public/.htaccess is used.',
};

// The command-line PHP for cron must match the website's version; PHP_BINARY is often php-fpm/php-cgi/lsphp.
$v = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
$vv = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
$candidates = [];
if (PHP_BINARY !== '') {
    $dir = dirname(PHP_BINARY);
    $ext = $windows ? '.exe' : '';
    $candidates[] = $dir.DIRECTORY_SEPARATOR.'php'.$ext;
    $candidates[] = dirname($dir).DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'php'.$ext;   // .../sbin/php-fpm → .../bin/php
}
array_push($candidates,
    "/opt/cpanel/ea-php{$vv}/root/usr/bin/php",
    "/opt/alt/php{$vv}/usr/bin/php",
    "/opt/plesk/php/{$v}/bin/php",
    "/usr/local/php{$vv}/bin/php",
    "/usr/local/lsws/lsphp{$vv}/bin/php",
    "/usr/bin/php{$v}",
    "/usr/local/bin/php{$vv}",
    "/usr/local/bin/php{$v}",
);
$phpCli = null;
foreach (array_unique($candidates) as $candidate) {
    if (@is_file($candidate) && preg_match('/(^|[\\\\\/])php(\.exe|\d[\d.]*)?$/', $candidate)) {
        $phpCli = $candidate;
        break;
    }
}

// Where the project would go: next to the web folder, in a folder named "ticket".
$projectGuess = dirname(__DIR__).DIRECTORY_SEPARATOR.'ticket';
$cronLine = $windows
    ? '"'.($phpCli ?? 'C:\\path\\to\\php.exe').'" "'.$projectGuess.'\\artisan" schedule:run'
    : '* * * * * '.($phpCli ?? '/path/to/php'.$v).' '.$projectGuess.'/artisan schedule:run >> /dev/null 2>&1';

$failedRequired = array_filter($checks, fn ($c) => $c['required'] && ! $c['ok']);
$e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hosting check</title>
    <style>
        body { font: 15px/1.5 system-ui, sans-serif; max-width: 760px; margin: 2rem auto; padding: 0 16px; color: #1f2937; background: #f8fafc; }
        h1 { font-size: 1.4rem; }
        .box { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 1rem 1.25rem; margin: 1rem 0; }
        .summary-ok { border-color: #16a34a; } .summary-bad { border-color: #dc2626; }
        ul { list-style: none; padding: 0; margin: 0; }
        li { padding: .4rem 0; border-bottom: 1px solid #f1f5f9; }
        li:last-child { border-bottom: 0; }
        .ok::before { content: "✔ "; color: #16a34a; } .bad::before { content: "✘ "; color: #dc2626; } .warn::before { content: "! "; color: #d97706; font-weight: 700; }
        .hint { display: block; color: #6b7280; font-size: .85rem; margin-left: 1.3rem; }
        input { padding: .45rem .6rem; border: 1px solid #cbd5e1; border-radius: 6px; width: min(100%, 320px); }
        button { padding: .45rem .9rem; border: 0; border-radius: 6px; background: #2563eb; color: #fff; cursor: pointer; }
        .delete { color: #b91c1c; font-weight: 600; }
        pre { background: #f1f5f9; padding: .6rem .8rem; border-radius: 6px; white-space: pre-wrap; word-break: break-all; }
    </style>
</head>
<body>
<h1>Ticket system: hosting check</h1>

<div class="box <?= $failedRequired ? 'summary-bad' : 'summary-ok' ?>">
    <?= $failedRequired
        ? '<strong>'.count($failedRequired).' required item(s) missing.</strong> Fix them in the hosting panel or ask the host.'
        : '<strong>All required items are present.</strong> Items marked ! are recommendations.' ?>
</div>

<div class="box">
    <ul>
        <?php foreach ($checks as $check): ?>
            <li class="<?= $check['ok'] ? 'ok' : ($check['required'] ? 'bad' : 'warn') ?>">
                <?= $e($check['label']) ?>
                <?php if (! $check['ok'] && $check['hint'] !== ''): ?><span class="hint"><?= $e($check['hint']) ?></span><?php endif ?>
            </li>
        <?php endforeach ?>
    </ul>
</div>

<div class="box">
    <h2>About this host</h2>
    <ul>
        <li><strong>Control panel:</strong> <?= $e($panel ?? 'unknown (look at the host\'s login page or ask them)') ?></li>
        <li><strong>Operating system:</strong> <?= $windows ? 'Windows' : 'Linux / Unix' ?></li>
        <li><strong>Web server:</strong> <?= $e($server ?? 'unknown') ?><span class="hint"><?= $e($serverNote) ?></span></li>
        <li><strong>Web folder:</strong> <code><?= $e(__DIR__) ?></code>
            <span class="hint">Put the project next to it, in <code><?= $e($projectGuess) ?></code>, and point the domain at <code><?= $e($projectGuess.DIRECTORY_SEPARATOR.'public') ?></code>.</span></li>
        <li><strong>PHP for the cron job:</strong>
            <?php if ($phpCli): ?>
                <code><?= $e($phpCli) ?></code>
            <?php else: ?>
                not found automatically. The cron page of the panel usually names it; it must be PHP <?= $e($v) ?>, the same as the website.
            <?php endif ?>
        </li>
    </ul>
    <?php if ($windows): ?>
        <p>Create a scheduled task (Plesk: <em>Scheduled Tasks</em>) that runs every minute:</p>
    <?php else: ?>
        <p>Cron job, every minute<?= $panel === 'cPanel' ? ' (cPanel: <em>Advanced → Cron Jobs</em>)' : ($panel === 'Plesk' ? ' (Plesk: <em>Scheduled Tasks</em>)' : ($panel === 'DirectAdmin' ? ' (DirectAdmin: <em>Advanced Features → Cronjobs</em>)' : '')) ?>:</p>
    <?php endif ?>
    <pre><code><?= $e($cronLine) ?></code></pre>
    <?php if (! in_array('proc_open', $disabled, true) && function_exists('proc_open')): ?>
        <p class="hint">proc_open is allowed, so this single line is all the cron you need.</p>
    <?php else: ?>
        <p class="hint">proc_open is disabled: run public/cron.php instead of artisan schedule:run (guide section 3.8.1).</p>
    <?php endif ?>
</div>

<div class="box">
    <h2>Can this host reach your mail server?</h2>
    <p>Type the IMAP/SMTP server name of your mailbox (e.g. <code>outlook.office365.com</code>, <code>imap.gmail.com</code>, <code>mail.example.com</code>).</p>
    <form method="post">
        <input name="host" value="<?= $e($host) ?>" placeholder="mail.example.com" required>
        <button type="submit">Test ports</button>
    </form>
    <?php if ($host !== '' && ! $portResults): ?>
        <p class="bad">That is not a valid server name.</p>
    <?php elseif ($portResults): ?>
        <ul>
            <?php foreach ($portResults as $result): ?>
                <li class="<?= $result['ok'] ? 'ok' : 'warn' ?>"><?= $e($result['label']) ?></li>
            <?php endforeach ?>
        </ul>
        <p class="hint">You only need the ports your mailbox uses (usually 993 for IMAP and 465 or 587 for SMTP). Blocked ones must be opened by the host.</p>
    <?php endif ?>
</div>

<p>Still to check by hand: a cron job can run <strong>every minute</strong>, and the domain's document root can point to a folder of your choice. See the hosting panel or ask the host.</p>
<p class="delete">Delete hosting-check.php from the server when you are done.</p>
</body>
</html>
