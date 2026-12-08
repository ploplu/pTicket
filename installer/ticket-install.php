<?php
/**
 * pTicket one-file installer, for web space without shell access (shared hosting).
 *
 *  1. Upload only this file into the empty folder that should hold the helpdesk. Best: the folder
 *     a domain or sub-domain points at, e.g. helpdesk.example.com → /home/you/helpdesk/.
 *  2. Open it in the browser: https://helpdesk.example.com/ticket-install.php
 *  3. It checks PHP, downloads the newest release package from GitHub (with vendor/), checks its
 *     signature and every file's checksum, unpacks it, creates .env with a new APP_KEY and
 *     deletes itself.
 *  4. The setup wizard (/install) opens: database, name, administrator.
 *
 * No Composer, git or SSH needed. Afterwards, point the domain's document root at the public/
 * folder if the hosting panel allows it; otherwise the .htaccess written here routes every
 * request into public/ (Apache).
 */
declare(strict_types=1);

const TICKET_REPO = 'ploplu/pticket';
/** release-key.pub: packages signed with another key are refused. */
const TICKET_PUBLIC_KEY = 'WWPVQyYiU1s/0bIpTHSZ/A4Gu1h/irIIO4bGAj2oviU=';
const TICKET_PACKAGE = '/^ticket-(\d{1,4}\.\d{1,4}\.\d{1,4})\.zip$/';
/** Top-level entries of a release (App\Release\Release::INCLUDE). */
const TICKET_INCLUDE = ['app', 'bootstrap', 'config', 'database', 'docs', 'lang', 'public', 'resources', 'routes', 'setup', 'vendor',
    '.env.example', 'artisan', 'CHANGELOG.md', 'composer.json', 'composer.lock', 'README.md', 'release-key.pub', 'VERSION'];

error_reporting(E_ALL);
ini_set('display_errors', '0');
@set_time_limit(600);
@ini_set('memory_limit', '256M');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
session_start();

$dir = rtrim(str_replace('\\', '/', __DIR__), '/');

/** @return list<array{0:string,1:bool,2:string}> label, ok, hint */
function checks(string $dir): array
{
    $missing = array_values(array_filter(['ctype', 'dom', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo', 'tokenizer', 'xml', 'zip'],
        fn (string $ext) => ! extension_loaded($ext)));

    return [
        ['PHP '.PHP_VERSION, PHP_VERSION_ID >= 80200, 'the helpdesk needs PHP 8.2 or newer: choose it in the hosting panel.'],
        ['PHP extensions ctype, dom, fileinfo, gd, intl, mbstring, openssl, pdo, tokenizer, xml, zip', $missing === [],
            'missing: '.implode(', ', $missing).'. Enable them in the hosting panel (PHP settings / extensions).'],
        ['A database driver (pdo_sqlite or pdo_mysql)', extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'),
            'enable pdo_sqlite (or pdo_mysql) in the hosting panel.'],
        ['PHP extension sodium (signature check)', function_exists('sodium_crypto_sign_verify_detached'),
            'enable "sodium" in the hosting panel: packages and updates are checked with it.'],
        ['HTTPS downloads', function_exists('curl_init') || (extension_loaded('openssl') && ini_get('allow_url_fopen')),
            'enable "curl" (or "openssl" with allow_url_fopen).'],
        ['This folder is writable', is_writable($dir), 'give PHP write access to '.$dir.'.'],
        ['The helpdesk is not installed here yet', ! is_file($dir.'/artisan'),
            'it is already here. Delete this file and open the folder\'s address without /'.basename(__FILE__).'.'],
    ];
}

/**
 * HTTPS GET that follows redirects (downloads go to another host). With $sink the body is
 * written to that file instead of being returned.
 *
 * @return array{0:int,1:string} status (0 = network error), body or error message
 */
function http_get(string $url, string $accept, ?string $sink = null): array
{
    $headers = ['Accept: '.$accept, 'User-Agent: pticket-installer', 'X-GitHub-Api-Version: 2022-11-28'];
    for ($hop = 0; $hop < 6; $hop++) {
        if (! str_starts_with($url, 'https://')) {
            return [0, 'refusing a non-HTTPS address'];
        }
        $out = $sink !== null ? fopen($sink, 'wb') : null;
        if ($sink !== null && ! $out) {
            return [0, 'cannot write '.$sink];
        }
        $location = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 540,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$location): int {
                    if (stripos($line, 'Location:') === 0) {
                        $location = trim(substr($line, 9));
                    }

                    return strlen($line);
                },
            ]);
            $out ? curl_setopt($ch, CURLOPT_FILE, $out) : curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if ($body === false) {
                $out && fclose($out);

                return [0, $error];
            }
            $body = $out ? '' : (string) $body;
        } else {
            $context = stream_context_create(['http' => ['header' => implode("\r\n", $headers), 'ignore_errors' => true,
                'timeout' => 540, 'follow_location' => 0]]);
            $in = @fopen($url, 'rb', false, $context);
            if (! $in) {
                $out && fclose($out);

                return [0, (string) (error_get_last()['message'] ?? 'request failed')];
            }
            $status = 0;
            foreach (stream_get_meta_data($in)['wrapper_data'] ?? [] as $h) {
                if (preg_match('~^HTTP/\S+\s+(\d{3})~', (string) $h, $m)) {
                    $status = (int) $m[1];
                } elseif (stripos((string) $h, 'Location:') === 0) {
                    $location = trim(substr((string) $h, 9));
                }
            }
            if ($out) {
                $copied = stream_copy_to_stream($in, $out);
                $body = '';
            } else {
                $copied = $body = stream_get_contents($in);
            }
            fclose($in);
            if ($copied === false) {
                $out && fclose($out);

                return [0, 'download interrupted'];
            }
        }
        $out && fclose($out);
        if ($status >= 300 && $status < 400 && $location !== '') {
            $url = $location;          // the signed download address; no token is ever sent
            continue;
        }

        return [$status, $body];
    }

    return [0, 'too many redirects'];
}

function safe_path(string $path): bool
{
    if ($path === '' || strlen($path) > 400 || preg_match('#[\\\\:\x00-\x1f]|^/|//|(^|/)\.\.?(/|$)#', $path)) {
        return false;
    }

    return in_array(explode('/', $path, 2)[0], TICKET_INCLUDE, true);
}

/** Replaces KEY=… in an .env text, or appends the line. */
function env_set(string $env, string $key, string $value): string
{
    $line = $key.'='.$value;
    $count = 0;
    $env = preg_replace('/^'.preg_quote($key, '/').'=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $env, 1, $count);

    return $count ? $env : rtrim($env)."\n".$line."\n";
}

/** The helpdesk's address, from the address of this script. */
function base_url(): string
{
    $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');

    return ($https ? 'https' : 'http').'://'.$host.$path;
}

/** @return string the installed version */
function install(string $dir): string
{
    [$status, $body] = http_get('https://api.github.com/repos/'.TICKET_REPO.'/releases/latest', 'application/vnd.github+json');
    if ($status === 404) {
        throw new RuntimeException('No published release of '.TICKET_REPO.' found.');
    }
    if ($status === 403 || $status === 429) {
        throw new RuntimeException('GitHub limits requests from this server right now (rate limit). Try again in an hour.');
    }
    $release = json_decode($body, true);
    if ($status !== 200 || ! is_array($release)) {
        throw new RuntimeException($status === 0 ? "GitHub cannot be reached: $body" : "GitHub error $status: ".substr($body, 0, 200));
    }
    $asset = null;
    foreach ((array) ($release['assets'] ?? []) as $a) {
        if (preg_match(TICKET_PACKAGE, (string) ($a['name'] ?? ''))) {
            $asset = $a;
        }
    }
    if ($asset === null) {
        throw new RuntimeException('Release '.($release['tag_name'] ?? '?').' has no package (ticket-x.y.z.zip) yet. Try again in a few minutes.');
    }

    $tmp = $dir.'/ticket-download-'.bin2hex(random_bytes(6)).'.zip';
    try {
        [$status, $error] = http_get('https://api.github.com/repos/'.TICKET_REPO.'/releases/assets/'.(int) $asset['id'], 'application/octet-stream', $tmp);
        if ($status !== 200 || (string) @file_get_contents($tmp, false, null, 0, 2) !== 'PK') {
            throw new RuntimeException("Download of {$asset['name']} failed ($status) $error");
        }
        if (preg_match('/^sha256:([0-9a-f]{64})$/', (string) ($asset['digest'] ?? ''), $m) && ! hash_equals($m[1], (string) hash_file('sha256', $tmp))) {
            throw new RuntimeException('The download does not match its SHA-256 checksum.');
        }

        return unpack_package($tmp, $dir);
    } finally {
        @unlink($tmp);
    }
}

/** Checks the signature, then writes every file after checking its checksum. */
function unpack_package(string $zipFile, string $dir): string
{
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('The package cannot be opened.');
    }
    try {
        $json = $zip->getFromName('release.json');
        $signature = base64_decode(trim((string) $zip->getFromName('release.sig')), true);
        if ($json === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! sodium_crypto_sign_verify_detached($signature, $json, base64_decode(TICKET_PUBLIC_KEY))) {
            throw new RuntimeException('The package signature is not valid. Nothing was installed.');
        }
        $manifest = json_decode($json, true);
        if (! is_array($manifest) || ($manifest['app'] ?? null) !== 'ticket' || ($manifest['from'] ?? null) !== null
            || ! is_array($manifest['files'] ?? null) || ! is_array($manifest['included'] ?? null)) {
            throw new RuntimeException('This is not a full package of the helpdesk.');
        }
        if (! empty($manifest['php']) && version_compare(PHP_VERSION, (string) $manifest['php'], '<')) {
            throw new RuntimeException("This version needs PHP {$manifest['php']}.");
        }

        foreach ($manifest['included'] as $path) {
            $path = (string) $path;
            if (! safe_path($path) || ! isset($manifest['files'][$path])) {
                throw new RuntimeException("Unsafe path in the package: $path");
            }
            $content = $zip->getFromName('files/'.$path);
            if ($content === false || ! hash_equals((string) $manifest['files'][$path], hash('sha256', $content))) {
                throw new RuntimeException("The file $path in the package is damaged.");
            }
            $target = $dir.'/'.$path;
            if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
                throw new RuntimeException('Cannot create '.dirname($target));
            }
            if (file_put_contents($target, $content) === false) {
                throw new RuntimeException("Cannot write $path");
            }
        }
    } finally {
        $zip->close();
    }

    // Folders Laravel writes to; they are not part of a release.
    foreach (['storage/app/private', 'storage/app/public', 'storage/app/updates', 'storage/framework/cache/data',
        'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $folder) {
        is_dir("$dir/$folder") || mkdir("$dir/$folder", 0755, true);
    }

    // The file list of this version: later full updates delete what a new version no longer has.
    file_put_contents("$dir/storage/app/updates/installed.json",
        json_encode(['version' => $manifest['version'], 'files' => $manifest['files']], JSON_UNESCAPED_SLASHES));

    // .env with a new key; the setup wizard fills in the rest.
    if (! is_file("$dir/.env")) {
        $env = (string) file_get_contents("$dir/.env.example");
        $env = env_set($env, 'APP_KEY', 'base64:'.base64_encode(random_bytes(32)));
        $env = env_set($env, 'APP_ENV', 'production');
        $env = env_set($env, 'APP_DEBUG', 'false');
        $env = env_set($env, 'APP_URL', base_url());
        file_put_contents("$dir/.env", $env);
        @chmod("$dir/.env", 0600);
    }

    // Apache with the document root on this folder: every request goes into public/,
    // so .env, the database and the code are never served. A host's own lines are kept.
    $htaccess = "# pTicket: only public/ is served. Better: point the document root at public/.\n"
        ."Options -Indexes\n"
        ."<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteRule ^public/ - [L]\n    RewriteRule ^(.*)$ public/$1 [L]\n</IfModule>\n"
        ."<IfModule !mod_rewrite.c>\n    Require all denied\n</IfModule>\n";
    if (is_file("$dir/.htaccess")) {
        $htaccess .= "\n# --- kept from the previous .htaccess ---\n".file_get_contents("$dir/.htaccess");
    }
    file_put_contents("$dir/.htaccess", $htaccess);

    return (string) $manifest['version'];
}

/** True when the web server hands out .env (it ignores .htaccess and serves this folder): APP_KEY would leak. */
function env_exposed(): bool
{
    $url = base_url().'/.env';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return $status === 200 && str_contains($body, 'APP_KEY=');
    }
    $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10, 'follow_location' => 0],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]));

    return is_string($body) && str_contains($body, 'APP_KEY=');
}

$error = null;
$done = null;
$exposed = false;
$_SESSION['ticket_installer'] ??= bin2hex(random_bytes(16));
$checks = checks($dir);
$ok = ! in_array(false, array_column($checks, 1), true);
$subfolder = trim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') !== '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (! hash_equals($_SESSION['ticket_installer'], (string) ($_POST['csrf'] ?? ''))) {
        $error = 'The form expired. Please try again.';
    } elseif (! $ok) {
        $error = 'Fix the requirements first.';
    } else {
        try {
            $done = install($dir);
            @unlink(__FILE__);
            $exposed = env_exposed();
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install pTicket</title>
<style>
    body { font: 15px/1.6 "Segoe UI", system-ui, -apple-system, Roboto, sans-serif; background: #f4f5f7; color: #1b1f24; margin: 0; }
    main { max-width: 680px; margin: 48px auto; padding: 0 16px; }
    .card { background: #fff; border: 1px solid #e3e6ea; border-radius: 10px; padding: 18px 22px; margin: 18px 0; }
    h1 { margin: 0 0 4px; font-size: 1.6rem; }
    .muted { color: #5f6b78; }
    ul { list-style: none; padding: 0; margin: 0; }
    li { padding: 3px 0; }
    .ok::before { content: "✓ "; color: #1a7f45; font-weight: 700; }
    .fail { color: #b42318; }
    .fail::before { content: "✗ "; font-weight: 700; }
    button, .btn { display: inline-block; margin-top: 14px; background: #2563eb; color: #fff; border: 0; border-radius: 6px; padding: 10px 20px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
    button[disabled] { opacity: .5; cursor: not-allowed; }
    .error { background: #fdecec; color: #8f1a22; border-radius: 8px; padding: 10px 14px; }
    .warn { background: #fff6e0; color: #6b4a00; border-radius: 8px; padding: 10px 14px; }
    .done { background: #e7f6ed; color: #116329; border-radius: 8px; padding: 10px 14px; }
    small { color: #5f6b78; }
    code { background: #eef1f5; padding: 1px 5px; border-radius: 4px; }
</style>
</head>
<body>
<main>
    <h1>Install pTicket</h1>
    <p class="muted">Downloads the newest release of <code><?= $h(TICKET_REPO) ?></code> into <code><?= $h($dir) ?></code>.</p>

<?php if ($done !== null): ?>
    <div class="done">pTicket <?= $h($done) ?> was installed, and this installer has deleted itself.</div>
    <?php if ($exposed): ?>
        <div class="error"><strong>Stop: the web server serves the whole folder, including <code>.env</code> with the secret key.</strong>
            It ignores <code>.htaccess</code> files. Point the domain's document root at <code><?= $h($dir) ?>/public</code>
            before you go on, then check that <code><?= $h(base_url()) ?>/.env</code> is no longer shown.</div>
    <?php endif; ?>
    <div class="card">
        <p><strong>Next: the setup wizard.</strong> It sets up the database, the helpdesk's name and the first administrator.</p>
        <a class="btn" href="install">Open the setup wizard</a>
        <p><small>If the address shows an error or a file list, the web server ignores <code>.htaccess</code> files
            (nginx, IIS): point the domain's document root at <code><?= $h($dir) ?>/public</code>.
            That is the better setup anyway. Then add the cron job: <code>php <?= $h($dir) ?>/artisan schedule:run</code> every minute.</small></p>
    </div>
<?php else: ?>
    <?php if ($error !== null): ?><div class="error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($subfolder): ?>
        <div class="warn">This file is opened in a sub-folder (<code><?= $h(dirname((string) $_SERVER['SCRIPT_NAME'])) ?>/</code>).
            The helpdesk must run at the root of a domain or sub-domain: after installing, point a (sub-)domain at
            <code><?= $h($dir) ?>/public</code>.</div>
    <?php endif; ?>
    <div class="card">
        <strong>Requirements</strong>
        <ul>
            <?php foreach ($checks as [$label, $good, $hint]): ?>
                <li class="<?= $good ? 'ok' : 'fail' ?>"><?= $h($label) ?><?php if (! $good): ?>: <?= $h($hint) ?><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <form method="post" class="card">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['ticket_installer']) ?>">
        <button type="submit" <?= $ok ? '' : 'disabled' ?>>Download and install</button>
        <p><small>The package is about 50 MB; this takes up to a few minutes. Afterwards this file deletes itself.</small></p>
    </form>
<?php endif; ?>
</main>
</body>
</html>
