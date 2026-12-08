<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserType;
use App\Models\ApiKey;
use App\Models\CustomField;
use App\Models\EventRule;
use App\Models\Group;
use App\Models\MailAccount;
use App\Models\PrefilterRule;
use App\Models\Role;
use App\Models\Queue;
use App\Models\Signature;
use App\Models\Tag;
use App\Models\Theme;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\FailedJobs;
use App\Support\JobLogReader;
use App\Support\Settings;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class OverviewController extends AdminController
{
    public function __invoke(Settings $settings): View
    {
        $warnings = [];

        if ($settings->get('maintenance_mode', false)) {
            $warnings[] = __('admin.overview.maintenance_on');
        }

        foreach (MailAccount::where('active', true)->get() as $account) {
            if ($account->last_error) {
                $warnings[] = __('admin.overview.mail_error', ['name' => $account->name, 'error' => $account->last_error]);
            } elseif (! $account->last_fetched_at || $account->last_fetched_at->lt(now()->subHour())) {
                $warnings[] = __('admin.overview.mail_stale', ['name' => $account->name]);
            }
        }

        // Without a sending account only tickets that arrived by mail can be answered (see TicketService::canSendMail).
        $withoutAccount = Queue::query()->whereNull('send_mail_account_id')->orderBy('name')->pluck('name');
        if ($withoutAccount->isNotEmpty()) {
            $warnings[] = trans_choice('admin.overview.queue_no_account', $withoutAccount->count(), [
                'queues' => $withoutAccount->map(fn ($name) => '"'.$name.'"')->implode(', '),
            ]);
        }

        if ($settings->get('geo_mode', 'off') !== 'off' && ! is_file((string) config('ticket.geoip.database'))) {
            $warnings[] = __('admin.overview.geoip_missing');
        }

        $failedJobs = Schema::hasTable('failed_jobs') ? app(FailedJobs::class)->openCount() : 0;
        if ($failedJobs) {
            $warnings[] = trans_choice('admin.overview.failed_jobs', $failedJobs, ['count' => $failedJobs]);
        }

        if (in_array(app(\App\Release\Updater::class)->state()['status'] ?? null, ['running', 'failed'], true)) {
            $warnings[] = __('admin.overview.update_unfinished');
        } elseif ($available = app(\App\Release\GitHubUpdates::class)->available()) {
            $warnings[] = __('admin.overview.update_available', ['version' => $available]);
        }

        if ($jobErrors = app(JobLogReader::class)->recentErrors()) {
            $warnings[] = trans_choice('admin.overview.job_errors', $jobErrors, ['count' => $jobErrors]);
        }

        return view('admin.overview', [
            'warnings' => $warnings,
            'version' => \App\Release\Release::version(),
            'counts' => [
                'queues' => Queue::count(),
                'groups' => Group::count(),
                'roles' => Role::count(),
                'staff' => User::whereIn('type', [UserType::Admin, UserType::Operator])->where('is_active', true)->count(),
                'customers' => User::where('type', UserType::Customer)->count(),
                'mail_accounts' => MailAccount::where('active', true)->count(),
                'prefilter' => PrefilterRule::where('active', true)->count(),
                'event_rules' => EventRule::where('active', true)->count(),
                'api_keys' => ApiKey::whereNull('revoked_at')->count(),
                'statuses' => TicketStatus::count(),
                'fields' => CustomField::count(),
                'signatures' => Signature::count(),
                'themes' => Theme::count(),
                'tags' => Tag::count(),
                'types' => \App\Models\TicketType::where('active', true)->count(),
                'slas' => \App\Models\Sla::where('active', true)->count(),
                'calendars' => \App\Models\Calendar::count(),
                'text_modules' => \App\Models\TextModule::where('active', true)->count(),
                'macros' => \App\Models\Macro::where('active', true)->count(),
                'organizations' => \App\Models\Organization::count(),
                'templates' => \App\Models\NotificationTemplate::count(),
                'directory' => User::where('auth_source', 'directory')->count(),
            ],
        ]);
    }
}
