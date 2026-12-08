<#
.SYNOPSIS
    Prepares the ticket system on Windows: checks PHP, installs dependencies
    and registers the every-minute scheduler task.

.EXAMPLE
    # From an elevated PowerShell prompt:
    .\setup\install-windows.ps1
    .\setup\install-windows.ps1 -Php C:\php\php.exe -TaskUser "NT AUTHORITY\SYSTEM"
#>
[CmdletBinding()]
param(
    [string]$Php = "C:\xampp\php\php-win.exe",
    [string]$Composer = "",
    [string]$TaskName = "TicketSystem Scheduler",
    [string]$TaskUser = "NT AUTHORITY\SYSTEM",
    [switch]$SkipTask
)

$ErrorActionPreference = "Stop"
$AppDir = Split-Path -Parent $PSScriptRoot

function Info($msg) { Write-Host "==> $msg" -ForegroundColor Cyan }
function Fail($msg) { Write-Host "ERROR: $msg" -ForegroundColor Red; exit 1 }

if (-not $Php) {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { $Php = $cmd.Source } elseif (Test-Path "C:\xampp\php\php.exe") { $Php = "C:\xampp\php\php.exe" }
}
if (-not $Php -or -not (Test-Path $Php)) { Fail "PHP not found. Install PHP 8.2+ or pass -Php C:\path\to\php.exe" }

Info "Checking PHP ($Php)"
& $Php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);'
if ($LASTEXITCODE -ne 0) { Fail "PHP 8.2 or newer is required." }

$missing = @()
foreach ($ext in @("pdo", "openssl", "mbstring", "intl", "gd", "zip", "fileinfo", "curl", "tokenizer", "xml", "ctype")) {
    & $Php -r "exit(extension_loaded('$ext') ? 0 : 1);"
    if ($LASTEXITCODE -ne 0) { $missing += $ext }
}
& $Php -r 'exit(extension_loaded("pdo_sqlite") || extension_loaded("pdo_mysql") ? 0 : 1);'
if ($LASTEXITCODE -ne 0) { $missing += "pdo_sqlite or pdo_mysql" }
if ($missing.Count -gt 0) {
    $ini = (& $Php -r 'echo php_ini_loaded_file();')
    Fail "Missing PHP extensions: $($missing -join ', '). Enable them in $ini"
}

if (-not $Composer) {
    $cmd = Get-Command composer -ErrorAction SilentlyContinue
    if ($cmd) { $Composer = $cmd.Source } elseif (Test-Path "C:\ProgramData\ComposerSetup\bin\composer.bat") { $Composer = "C:\ProgramData\ComposerSetup\bin\composer.bat" }
}
if (-not $Composer) { Fail "Composer not found. Install it from https://getcomposer.org/download/" }

Push-Location $AppDir
try {
    Info "Installing PHP dependencies"
    & $Composer install --no-dev --optimize-autoloader --no-interaction
    if ($LASTEXITCODE -ne 0) { Fail "composer install failed." }

    if (-not (Test-Path ".env")) {
        Info "Creating .env"
        Copy-Item ".env.example" ".env"
    }

    if (-not (Select-String -Path ".env" -Pattern '^APP_KEY=.+' -Quiet)) {
        Info "Generating application key"
        & $Php artisan key:generate --force
    }
}
finally {
    Pop-Location
}

if (-not $SkipTask) {
    $isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
    if (-not $isAdmin) { Fail "Registering the scheduled task needs an elevated prompt. Re-run as Administrator or use -SkipTask." }

    Info "Registering scheduled task '$TaskName' (every minute)"
    $action = New-ScheduledTaskAction -Execute $Php -Argument "artisan schedule:run" -WorkingDirectory $AppDir
    $trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1) -RepetitionDuration (New-TimeSpan -Days 3650)
    $settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10) -StartWhenAvailable
    Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -User $TaskUser -RunLevel Limited -Force | Out-Null
}

Write-Host ""
Write-Host "Setup complete. Next steps:" -ForegroundColor Green
Write-Host "  1. Point IIS / Apache / nginx at: $AppDir\public  (IIS: public\web.config is included, needs URL Rewrite)"
Write-Host "     Give the web server account write access to storage, bootstrap\cache, database and .env"
Write-Host "  2. Install a TLS certificate - HTTPS is enforced after installation."
Write-Host "  3. Open https://your-host/install in a browser, or run:  $Php artisan ticket:install"
