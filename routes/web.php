<?php

use App\Http\Controllers\Account\AppearanceController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Admin\ApiKeyController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\JobLogController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\CustomFieldController;
use App\Http\Controllers\Admin\DatabaseController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\DirectoryController;
use App\Http\Controllers\Admin\MicrosoftSignInController;
use App\Http\Controllers\Admin\EventRuleController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\MacroController as AdminMacroController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\PortalLinkController;
use App\Http\Controllers\Admin\TextModuleController;
use App\Http\Controllers\Admin\SlaController;
use App\Http\Controllers\Admin\TicketTypeController;
use App\Http\Controllers\Admin\GroupController;
use App\Http\Controllers\Admin\LanguageController;
use App\Http\Controllers\Admin\MailAccountController;
use App\Http\Controllers\Admin\MailOAuthController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PrefilterRuleController;
use App\Http\Controllers\Admin\QueueController;
use App\Http\Controllers\Admin\PortalSettingsController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SignatureController;
use App\Http\Controllers\Admin\SignInController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StatusController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\ListColumnController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\TicketNumberController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MicrosoftLoginController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Install\InstallController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\PublicRequestController;
use App\Http\Controllers\Tickets\ArticleController;
use App\Http\Controllers\Tickets\AttachmentController;
use App\Http\Controllers\Tickets\BulkController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Tickets\MacroController;
use App\Http\Controllers\Tickets\TicketController;
use App\Http\Controllers\Tickets\TicketLinkController;
use App\Http\Controllers\Tickets\TicketMergeController;
use App\Http\Controllers\Tickets\TicketSplitController;
use App\Http\Controllers\ThunderbirdController;
use App\Http\Controllers\CaptchaController;
use App\Http\Middleware\EnsureNotInstalled;
use Illuminate\Support\Facades\Route;

Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');
Route::get('/theme.css', [BrandingController::class, 'themeCss'])->name('theme.css');
Route::get('/manifest.webmanifest', [BrandingController::class, 'manifest'])->name('branding.manifest');
Route::get('/branding/icon-{size}.png', [BrandingController::class, 'icon'])->whereNumber('size')->name('branding.icon');
Route::get('/branding/favicon-{size}.png', [BrandingController::class, 'favicon'])->whereNumber('size')->name('branding.favicon');
Route::get('/favicon.ico', [BrandingController::class, 'favicon'])->defaults('size', 48)->name('favicon');

// Challenge for the invisible captcha (ProofOfWork) of the request, sign-in and password forms.
// Own counter (prefix), so fetching challenges doesn't use up the limits of the forms themselves.
Route::get('/captcha', CaptchaController::class)->middleware('throttle:30,1,captcha')->name('captcha');

// Thunderbird add-on: package and auto-update manifest (fetched by Thunderbird without a session).
Route::middleware('throttle:30,1')->prefix('thunderbird')->name('thunderbird.')->group(function () {
    Route::get('/helpdesk.xpi', [ThunderbirdController::class, 'download'])->name('download');
    Route::get('/helpdesk-{version}.xpi', [ThunderbirdController::class, 'download'])->where('version', '[0-9][0-9.]*')->name('download.version');
    Route::get('/updates.json', [ThunderbirdController::class, 'updates'])->name('updates');
});

Route::prefix('install')->name('install.')->middleware(EnsureNotInstalled::class)->controller(InstallController::class)->group(function () {
    Route::get('/', 'welcome')->name('welcome');
    Route::get('/database', 'database')->name('database');
    Route::post('/database', 'storeDatabase')->middleware('throttle:20,1')->name('database.store');
    Route::get('/site', 'site')->name('site');
    Route::post('/site', 'storeSite')->middleware('throttle:10,1')->name('site.store');
});

// Sign in with Microsoft. The callback path is registered in Entra ID: keep it stable.
// The add-on pages and the callback also work while signed in in this browser.
Route::controller(MicrosoftLoginController::class)->prefix('login/microsoft')->name('login.microsoft')->group(function () {
    Route::get('/', 'redirect')->middleware(['guest', 'throttle:20,1']);
    Route::get('/callback', 'callback')->middleware('throttle:20,1')->name('.callback');
    Route::get('/addon/{code}', 'addon')->where('code', '[A-Za-z0-9]{32}')->name('.addon');
    Route::post('/addon/{code}', 'addonContinue')->where('code', '[A-Za-z0-9]{32}')->middleware('throttle:20,1')->name('.addon.continue');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware(['throttle:20,1', 'captcha:login'])->name('login.store');

    Route::controller(MfaController::class)->prefix('login/mfa')->name('mfa.')->group(function () {
        Route::get('/', 'challenge')->name('challenge');
        Route::post('/', 'verify')->middleware('throttle:20,1')->name('verify');
        Route::post('/resend', 'resend')->middleware('throttle:5,1')->name('resend');
        Route::get('/setup', 'setup')->name('setup');
        Route::post('/setup/totp', 'setupTotp')->middleware('throttle:20,1')->name('setup.totp');
        Route::post('/setup/email/send', 'sendSetupEmail')->middleware('throttle:5,1')->name('setup.email.send');
        Route::post('/setup/email', 'setupEmail')->middleware('throttle:20,1')->name('setup.email');
    });

    Route::controller(PasswordResetController::class)->group(function () {
        Route::get('/forgot-password', 'request')->name('password.request');
        Route::post('/forgot-password', 'email')->middleware(['throttle:5,1', 'captcha:password'])->name('password.email');
        Route::get('/reset-password/{token}', 'edit')->name('password.reset');
        Route::post('/reset-password', 'update')->middleware('throttle:10,1')->name('password.update');
    });
});

/*
| Customer portal. Reachable signed in or through a magic link (which grants
| one ticket to the session without signing in); PortalAccess decides.
| Mail bodies and attachments are shared with the staff screens.
*/
/*
| Landing page: guests get the request form and the way to sign in, signed-in
| users their dashboard or portal. auth.session still guards signed-in visits.
*/
Route::get('/', HomeController::class)->middleware('auth.session')->name('home');

Route::controller(PublicRequestController::class)->prefix('request')->name('request.')->group(function () {
    Route::post('/', 'store')->middleware(['throttle:20,60', 'captcha:request'])->name('store');
    Route::get('/confirm/{token}', 'show')->middleware('throttle:30,1')->name('confirm');
    Route::post('/confirm/{token}', 'confirm')->middleware('throttle:10,1')->name('confirm.store');
});

Route::get('/t/{token}', [PortalController::class, 'magic'])->middleware('throttle:30,1')->name('portal.magic');
Route::controller(PortalController::class)->prefix('portal/tickets/{ticket}')->name('portal.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/reply', 'reply')->middleware('throttle:10,1')->name('reply');
    Route::post('/login', 'requestLogin')->middleware('throttle:5,1')->name('login');
});
Route::get('/tickets/{ticket}/articles/{article}/body', [ArticleController::class, 'body'])->name('tickets.articles.body');
Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');


    Route::middleware('staff')->group(function () {
        // The audit log moved into the administration; old bookmarks still work.
        Route::redirect('/audit', '/admin/audit')->name('audit.legacy');
        Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::post('/tickets/bulk', BulkController::class)->name('tickets.bulk');
        Route::post('/tickets/bulk-macro', [MacroController::class, 'bulk'])->name('tickets.macro.bulk');
        Route::post('/tickets/{ticket}/macros/{macro}', [MacroController::class, 'apply'])->name('tickets.macro');
        Route::get('/tickets/export/{format}', [TicketController::class, 'export'])->whereIn('format', ['csv', 'txt', 'pdf'])->middleware('throttle:10,1')->name('tickets.export');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
        Route::patch('/tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
        Route::delete('/tickets/{ticket}', [TicketController::class, 'destroy'])->name('tickets.destroy');
        Route::post('/tickets/{ticket}/related', [TicketLinkController::class, 'store'])->name('tickets.related.store');
        Route::get('/tickets/{ticket}/related/suggest', [TicketLinkController::class, 'suggest'])->middleware('throttle:120,1')->name('tickets.related.suggest');
        Route::post('/tickets/{ticket}/merge', [TicketMergeController::class, 'store'])->name('tickets.merge');
        Route::get('/tickets/{ticket}/merge/suggest', [TicketMergeController::class, 'suggest'])->middleware('throttle:120,1')->name('tickets.merge.suggest');
        Route::post('/tickets/{ticket}/articles/{article}/split', [TicketSplitController::class, 'store'])->scopeBindings()->name('tickets.split');
        Route::delete('/tickets/{ticket}/related/{related}', [TicketLinkController::class, 'destroy'])->name('tickets.related.destroy');

        Route::controller(ArticleController::class)->prefix('/tickets/{ticket}')->name('tickets.')->group(function () {
            Route::post('/reply', 'reply')->name('reply');
            Route::post('/note', 'note')->name('note');
            Route::post('/forward', 'forward')->name('forward');
            Route::post('/articles/{article}/resend', 'resend')->name('articles.resend');
        });
    });

    Route::get('/portal', [PortalController::class, 'index'])->name('portal.index');

    Route::middleware(['staff', 'admin.section'])->prefix('admin')->group(function () {
        // Registered with Microsoft/Google as the redirect URI: keep path and names stable.
        Route::get('/mail-accounts/{account}/oauth', [MailOAuthController::class, 'redirect'])->name('mail.oauth.redirect');
        Route::get('/mail-oauth/callback', [MailOAuthController::class, 'callback'])->name('mail.oauth.callback');

        Route::name('admin.')->group(function () {
            Route::get('/', OverviewController::class)->name('index');
            Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
            Route::get('/job-log', [JobLogController::class, 'index'])->name('job-log.index');
            Route::delete('/job-log/failed', [JobLogController::class, 'flushFailed'])->name('job-log.failed.flush');
            Route::delete('/job-log/failed/{id}', [JobLogController::class, 'forgetFailed'])->name('job-log.failed.forget');
            Route::get('/job-log/{day}/download', [JobLogController::class, 'download'])->middleware('throttle:20,1')->name('job-log.download');
            Route::get('/directory', [DirectoryController::class, 'edit'])->name('directory.edit');
            Route::put('/directory', [DirectoryController::class, 'update'])->name('directory.update');
            Route::post('/directory/test', [DirectoryController::class, 'test'])->middleware('throttle:10,1')->name('directory.test');
            Route::get('/microsoft-login', [MicrosoftSignInController::class, 'edit'])->name('microsoft.edit');
            Route::put('/microsoft-login', [MicrosoftSignInController::class, 'update'])->name('microsoft.update');
            Route::get('/sign-in', [SignInController::class, 'edit'])->name('sign-in.edit');
            Route::put('/sign-in', [SignInController::class, 'update'])->name('sign-in.update');
            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::get('/portal', [PortalSettingsController::class, 'edit'])->name('portal.edit');
            Route::put('/portal', [PortalSettingsController::class, 'update'])->name('portal.update');

            Route::resource('statuses', StatusController::class)->except('show');
            Route::resource('fields', CustomFieldController::class)->except('show');
            Route::resource('signatures', SignatureController::class)->except('show');
            Route::resource('tags', TagController::class)->only(['index', 'update', 'destroy']);
            Route::get('/columns', [ListColumnController::class, 'edit'])->name('columns.edit');
            Route::put('/columns', [ListColumnController::class, 'update'])->name('columns.update');
            Route::get('/ticket-numbers', [TicketNumberController::class, 'edit'])->name('numbers.edit');
            Route::put('/ticket-numbers', [TicketNumberController::class, 'update'])->middleware('throttle:10,1')->name('numbers.update');

            Route::controller(LanguageController::class)->prefix('languages')->name('languages.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('/default', 'setDefault')->name('default');
                Route::get('/{locale}', 'edit')->name('edit');
                Route::patch('/{locale}', 'rename')->name('rename');
                Route::put('/{locale}/{group}', 'update')->name('update');
                Route::delete('/{locale}', 'destroy')->name('destroy');
            });
            Route::resource('groups', GroupController::class)->except('show');
            Route::resource('roles', RoleController::class)->except('show');
            Route::resource('queues', QueueController::class)->except('show');
            Route::post('/queues/{queue}/move', [QueueController::class, 'move'])->middleware('throttle:60,1')->name('queues.move');

            // Before the resource routes, so "fetch" is not taken for an account id.
            Route::post('/mail-accounts/fetch', [MailAccountController::class, 'fetchAll'])->middleware('throttle:6,1')->name('mail-accounts.fetch-all');
            Route::resource('mail-accounts', MailAccountController::class)->except('show')->parameters(['mail-accounts' => 'account']);
            Route::post('/mail-accounts/{account}/fetch', [MailAccountController::class, 'fetch'])->middleware('throttle:10,1')->name('mail-accounts.fetch');
            Route::post('/mail-accounts/{account}/test', [MailAccountController::class, 'test'])->middleware('throttle:10,1')->name('mail-accounts.test');
            Route::post('/mail-accounts/{account}/test-smtp', [MailAccountController::class, 'testSmtp'])->middleware('throttle:10,1')->name('mail-accounts.test-smtp');
            Route::post('/mail-accounts/{account}/aliases', [MailAccountController::class, 'storeAlias'])->name('mail-accounts.aliases.store');
            Route::delete('/mail-accounts/{account}/aliases/{alias}', [MailAccountController::class, 'destroyAlias'])->scopeBindings()->name('mail-accounts.aliases.destroy');

            Route::resource('staff', StaffController::class)->except(['show', 'destroy'])->parameters(['staff' => 'user']);
            Route::post('/staff/{user}/reset-mfa', [StaffController::class, 'resetMfa'])->name('staff.reset-mfa');
            Route::delete('/staff/{user}/microsoft', [StaffController::class, 'unlinkMicrosoft'])->name('staff.microsoft-unlink');
            Route::post('/staff/{user}/password-link', [StaffController::class, 'sendPasswordLink'])->middleware('throttle:10,1')->name('staff.password-link');

            Route::resource('customers', CustomerController::class)->only(['index', 'edit', 'update', 'destroy'])->parameters(['customers' => 'user']);
            Route::patch('/customers/{user}/classification', [CustomerController::class, 'classify'])->name('customers.classify');
            Route::post('/customers/bulk', [CustomerController::class, 'bulk'])->name('customers.bulk');

            Route::get('/prefilter/test', [PrefilterRuleController::class, 'test'])->name('prefilter.test');
            Route::post('/prefilter/test', [PrefilterRuleController::class, 'test'])->middleware('throttle:30,1')->name('prefilter.test.run');
            Route::resource('prefilter', PrefilterRuleController::class)->except('show')->parameters(['prefilter' => 'rule']);
            Route::post('/prefilter/{rule}/move', [PrefilterRuleController::class, 'move'])->name('prefilter.move');

            Route::resource('themes', ThemeController::class)->except('show');
            Route::post('/themes/{theme}/default', [ThemeController::class, 'makeDefault'])->name('themes.default');

            Route::resource('event-rules', EventRuleController::class)->except('show')->parameters(['event-rules' => 'rule']);
            Route::resource('templates', NotificationTemplateController::class)->except('show');
            Route::resource('slas', SlaController::class)->except('show');
            Route::resource('calendars', CalendarController::class)->except('show');
            Route::resource('types', TicketTypeController::class)->except('show');
            Route::resource('portal-links', PortalLinkController::class)->except('show');
            Route::resource('text-modules', TextModuleController::class)->except('show');
            Route::resource('organizations', OrganizationController::class)->except('show');
            Route::resource('macros', AdminMacroController::class)->except('show');

            Route::controller(BackupController::class)->prefix('backups')->name('backups.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->middleware('throttle:5,1')->name('store');
                Route::put('/settings', 'updateSettings')->name('settings');
                Route::post('/upload', 'upload')->middleware('throttle:5,1')->name('upload');
                Route::post('/{name}/download', 'download')->middleware('throttle:10,1')->name('download');
                Route::post('/{name}/restore', 'restore')->middleware('throttle:5,1')->name('restore');
                Route::delete('/{name}', 'destroy')->name('destroy');
            });

            Route::controller(UpdateController::class)->prefix('updates')->name('updates.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/upload', 'upload')->middleware('throttle:10,1')->name('upload');
                Route::post('/start', 'start')->middleware('throttle:5,1')->name('start');
                Route::post('/step', 'step')->name('step');
                Route::post('/rollback', 'rollback')->middleware('throttle:5,1')->name('rollback');
                Route::post('/dismiss', 'dismiss')->name('dismiss');
                Route::post('/github/check', 'checkGitHub')->middleware('throttle:10,1')->name('github.check');
                Route::post('/github/download', 'downloadGitHub')->middleware('throttle:5,1')->name('github.download');
                Route::post('/{name}/check', 'check')->middleware('throttle:20,1')->name('check');
                Route::delete('/{name}', 'destroy')->name('destroy');
            });
            Route::controller(DatabaseController::class)->prefix('database')->name('database.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/migrate', 'migrate')->middleware('throttle:5,1')->name('migrate');
                Route::post('/check', 'check')->middleware('throttle:20,1')->name('check');
                Route::get('/move', 'review')->name('review');
                Route::post('/move', 'move')->middleware('throttle:5,1')->name('move');
            });

            Route::get('/api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
            Route::post('/api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
            Route::delete('/api-keys/{key}', [ApiKeyController::class, 'revoke'])->name('api-keys.revoke');
        });
    });

    Route::middleware('staff')->group(function () {
        Route::get('/account/profile', [ProfileController::class, 'show'])->name('account.profile');
        Route::put('/account/profile', [ProfileController::class, 'update'])->name('account.profile.update');
        Route::get('/account/notifications', [NotificationController::class, 'preferences'])->name('account.notifications');
        Route::put('/account/notifications', [NotificationController::class, 'updatePreferences'])->name('account.notifications.update');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{id}/open', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
        Route::post('/tickets/{ticket}/follow', [NotificationController::class, 'follow'])->name('tickets.follow');

        // The documentation (docs/*.md); access is checked in the controller.
        Route::get('/help', [HelpController::class, 'index'])->name('help.index');
        Route::get('/help/assets/{path}', [HelpController::class, 'asset'])->where('path', '.+')->name('help.asset');
        Route::get('/help/{path}', [HelpController::class, 'show'])->where('path', '.+\.md')->name('help.show');

        // Internal FAQ (permissions checked in the controller: faq:read / faq:write).
        Route::controller(FaqController::class)->prefix('faq')->name('faq.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/categories', 'categories')->name('categories');
            Route::post('/categories', 'saveCategory')->name('categories.store');
            Route::put('/categories/{category}', 'saveCategory')->name('categories.update');
            Route::delete('/categories/{category}', 'destroyCategory')->name('categories.destroy');
            Route::get('/{article}', 'show')->whereNumber('article')->name('show');
            Route::get('/{article}/answer', 'answer')->whereNumber('article')->middleware('throttle:120,1')->name('answer');
            Route::get('/{article}/edit', 'edit')->whereNumber('article')->name('edit');
            Route::put('/{article}', 'update')->whereNumber('article')->name('update');
            Route::delete('/{article}', 'destroy')->whereNumber('article')->name('destroy');
        });
    });

    Route::get('/account/appearance', [AppearanceController::class, 'show'])->name('account.appearance');
    Route::put('/account/appearance', [AppearanceController::class, 'update'])->name('account.appearance.update');

    Route::controller(SecurityController::class)->prefix('account/security')->name('account.security')->group(function () {
        Route::get('/', 'show');
        Route::put('/password', 'updatePassword')->middleware('throttle:10,1')->name('.password');
        Route::delete('/devices', 'forgetDevices')->name('.devices');
        Route::delete('/mfa', 'resetMfa')->middleware('throttle:10,1')->name('.mfa');
        Route::delete('/addons/{key}', 'signOutAddon')->whereNumber('key')->name('.addon');
    });
});
