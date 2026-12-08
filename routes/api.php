<?php

use App\Http\Controllers\Api\AddonAuthController;
use App\Http\Controllers\Api\MailImportController;
use App\Http\Controllers\Api\TicketApiController;
use App\Models\Ticket;
use Illuminate\Support\Facades\Route;

/*
| REST API v1 (prefix /api). Authenticate with "X-Api-Key: tk_..." or
| "Authorization: Bearer tk_...". See docs/api.yaml.
*/

// {apiTicket} accepts the numeric id or the ticket number (e.g. 20261019-0001).
Route::bind('apiTicket', fn (string $value) => Ticket::query()
    ->when(ctype_digit($value), fn ($q) => $q->whereKey((int) $value), fn ($q) => $q->where('number', $value))
    ->firstOrFail());

Route::prefix('v1')->name('api.')->middleware('throttle:api')->group(function () {
    // Sign-in of the Thunderbird add-on: password, then the second factor; answers with a key.
    Route::controller(AddonAuthController::class)->prefix('addon')->name('addon.')->group(function () {
        Route::post('/login', 'login')->middleware('throttle:20,1')->name('login');
        Route::post('/login/mfa', 'verify')->middleware('throttle:20,1')->name('mfa');
        Route::post('/login/mfa/resend', 'resend')->middleware('throttle:5,1')->name('mfa.resend');
        Route::get('/config', 'config')->name('config');
        Route::post('/login/microsoft', 'microsoftStart')->middleware('throttle:10,1')->name('microsoft');
        Route::post('/login/microsoft/poll', 'microsoftPoll')->middleware('throttle:60,1')->name('microsoft.poll');
        Route::post('/logout', 'logout')->middleware('api.key')->name('logout');
    });

    Route::middleware('api.key:tickets:read')->group(function () {
        Route::get('/tickets', [TicketApiController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/{apiTicket}', [TicketApiController::class, 'show'])->name('tickets.show');
        Route::get('/queues', [TicketApiController::class, 'queues'])->name('queues');
        Route::get('/statuses', [TicketApiController::class, 'statuses'])->name('statuses');
        Route::get('/me', [MailImportController::class, 'me'])->name('me');
    });

    Route::middleware('api.key:tickets:write')->group(function () {
        Route::post('/tickets', [TicketApiController::class, 'store'])->name('tickets.store');
        Route::patch('/tickets/{apiTicket}', [TicketApiController::class, 'update'])->name('tickets.update');
        Route::post('/tickets/{apiTicket}/articles', [TicketApiController::class, 'addArticle'])->name('tickets.articles.store');
        // Raw RFC 822 message (multipart field "message"), e.g. from the Thunderbird add-on.
        Route::post('/mail/import', [MailImportController::class, 'import'])->name('mail.import');
    });
});
