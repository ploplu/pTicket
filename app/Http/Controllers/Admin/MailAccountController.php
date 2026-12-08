<?php

namespace App\Http\Controllers\Admin;

use App\Mail\Inbound\FetchInProgressException;
use App\Mail\Inbound\InboundProcessor;
use App\Mail\Inbound\MailboxFetcher;
use App\Mail\Outbound\OutboundMailer;
use App\Models\MailAccount;
use App\Models\MailAlias;
use App\Models\Queue;
use Cron\CronExpression;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Mailboxes to fetch from and answer with. Secrets (password, OAuth client
 * secret, tokens) are write-only: the form never shows them, and an empty
 * field keeps the stored value.
 */
class MailAccountController extends AdminController
{
    private const HOST = 'regex:/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/';

    public function index(): View
    {
        return view('admin.mail.index', [
            'accounts' => MailAccount::with(['aliases', 'defaultQueue'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new MailAccount);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = new MailAccount;
        $this->fill($account, $request);
        $account->save();
        $this->audit('mail_account.created', $account, ['email' => $account->email]);

        return redirect()->route('admin.mail-accounts.edit', $account)->with('status', __('admin.saved'));
    }

    public function edit(MailAccount $account): View
    {
        return $this->form($account->load('aliases.queue'));
    }

    public function update(Request $request, MailAccount $account): RedirectResponse
    {
        $this->fill($account, $request);
        $account->save();
        $this->audit('mail_account.updated', $account, ['email' => $account->email, 'active' => $account->active]);

        return redirect()->route('admin.mail-accounts.edit', $account)->with('status', __('admin.saved'));
    }

    public function destroy(MailAccount $account): RedirectResponse
    {
        $account->delete();
        $this->audit('mail_account.deleted', $account, ['email' => $account->email]);

        return $this->done('admin.mail-accounts.index', __('admin.deleted'));
    }

    /**
     * Connects and logs in to IMAP without fetching anything.
     */
    /**
     * Fetches one account now, in this request, regardless of its schedule.
     */
    public function fetch(MailAccount $account, MailboxFetcher $fetcher): RedirectResponse
    {
        @set_time_limit(300);

        [$message, $failed] = $this->fetchOne($account, $fetcher);

        return back()->with($failed ? 'fetch_error' : 'status', $message);
    }

    /**
     * Fetches every active account now, one after the other.
     */
    public function fetchAll(MailboxFetcher $fetcher): RedirectResponse
    {
        @set_time_limit(0);

        $ok = [];
        $errors = [];
        foreach (MailAccount::where('active', true)->whereNotNull('imap_host')->orderBy('name')->get() as $account) {
            [$message, $failed] = $this->fetchOne($account, $fetcher);
            $failed ? $errors[] = $message : $ok[] = $message;
        }

        if (! $ok && ! $errors) {
            return back()->with('fetch_error', __('admin.mail.fetch_none_active'));
        }

        return back()->with('status', implode(' ', $ok) ?: null)->with('fetch_error', implode(' ', $errors) ?: null);
    }

    /**
     * @return array{0: string, 1: bool} message and whether it failed
     */
    private function fetchOne(MailAccount $account, MailboxFetcher $fetcher): array
    {
        try {
            $stats = $fetcher->fetch($account);
        } catch (FetchInProgressException $e) {
            return [$e->getMessage(), true];
        } catch (Throwable $e) {
            $this->audit('mail_account.fetch_failed', $account);

            return [__('admin.mail.fetch_failed', ['name' => $account->name, 'error' => $e->getMessage()]), true];
        }

        $this->audit('mail_account.fetched', $account, $stats);

        $parts = [];
        foreach ([InboundProcessor::CREATED, InboundProcessor::APPENDED, InboundProcessor::TRASHED, InboundProcessor::DUPLICATE, InboundProcessor::IGNORED, 'failed'] as $result) {
            if ($stats[$result] ?? 0) {
                $parts[] = trans_choice('admin.mail.fetch_results.'.$result, $stats[$result], ['count' => $stats[$result]]);
            }
        }

        return [$parts
            ? __('admin.mail.fetched', ['name' => $account->name, 'results' => implode(', ', $parts)])
            : __('admin.mail.fetched_nothing', ['name' => $account->name]), ($stats['failed'] ?? 0) > 0];
    }

    public function test(MailAccount $account, MailboxFetcher $fetcher): RedirectResponse
    {
        try {
            $count = $fetcher->test($account);
        } catch (Throwable $e) {
            $this->audit('mail_account.test_failed', $account);

            return back()->withErrors(['test' => __('admin.mail.test_failed', ['error' => $e->getMessage()])]);
        }

        return back()->with('status', __('admin.mail.test_ok', ['folder' => $account->imap_folder, 'count' => $count]));
    }

    /**
     * Signs in to the SMTP server; with an address, also sends a test mail from the account's address.
     */
    public function testSmtp(Request $request, MailAccount $account, OutboundMailer $mailer): RedirectResponse
    {
        $to = $request->validate(['test_to' => ['nullable', 'email:rfc', 'max:255']])['test_to'] ?? null;
        $to = $to !== null ? strtolower(trim($to)) : null;

        try {
            $mailer->testSmtp($account, $to);
        } catch (Throwable $e) {
            $this->audit('mail_account.smtp_test_failed', $account, ['to' => $to]);

            return back()->withInput()->withErrors(['test' => __('admin.mail.smtp_test_failed', ['error' => $e->getMessage()])]);
        }

        $this->audit('mail_account.smtp_tested', $account, ['to' => $to]);

        return back()->withInput()->with('status', $to
            ? __('admin.mail.smtp_test_sent', ['host' => $account->smtp_host, 'to' => $to, 'from' => $account->email])
            : __('admin.mail.smtp_test_ok', ['host' => $account->smtp_host]));
    }

    public function storeAlias(Request $request, MailAccount $account): RedirectResponse
    {
        $data = $request->validate([
            'address' => ['required', 'email:rfc', 'max:255', Rule::unique('mail_aliases', 'address')],
            'queue_id' => ['nullable', 'integer', 'exists:queues,id'],
        ]);

        $alias = $account->aliases()->create($data);
        $this->audit('mail_alias.created', $alias, ['address' => $alias->address, 'account' => $account->id]);

        return back()->with('status', __('admin.saved'));
    }

    public function destroyAlias(MailAccount $account, MailAlias $alias): RedirectResponse
    {
        $alias->delete();
        $this->audit('mail_alias.deleted', $alias, ['address' => $alias->address, 'account' => $account->id]);

        return back()->with('status', __('admin.deleted'));
    }

    private function form(MailAccount $account): View
    {
        return view('admin.mail.form', [
            'account' => $account,
            'queues' => Queue::tree(),
            'callbackUrl' => route('mail.oauth.callback'),
        ]);
    }

    private function fill(MailAccount $account, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'active' => ['boolean'],
            'imap_host' => ['nullable', 'required_if:active,1', 'string', 'max:255', self::HOST],
            'imap_port' => ['required', 'integer', 'between:1,65535'],
            'imap_encryption' => ['required', Rule::in(MailAccount::ENCRYPTIONS)],
            'imap_username' => ['nullable', 'string', 'max:255'],
            'imap_folder' => ['required', 'string', 'max:255'],
            'smtp_host' => ['nullable', 'string', 'max:255', self::HOST],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', Rule::in(MailAccount::ENCRYPTIONS)],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'auth_type' => ['required', 'in:password,oauth'],
            'oauth_provider' => ['nullable', 'required_if:auth_type,oauth', 'in:microsoft,google'],
            'password' => ['nullable', 'string', 'max:1000'],
            'client_id' => ['nullable', 'required_if:auth_type,oauth', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:1000'],
            'tenant' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.-]+$/'],
            'fetch_schedule' => ['required', 'string', 'max:100', function (string $attribute, string $value, \Closure $fail) {
                if (! CronExpression::isValidExpression($value)) {
                    $fail(__('admin.mail.bad_cron'));
                }
            }],
            'leave_on_server' => ['boolean'],
            'footer' => ['nullable', 'string', 'max:5000'],
            'default_queue_id' => ['nullable', 'integer', 'exists:queues,id'],
        ]);

        $credentials = (array) ($account->credentials ?? []);
        $switched = $account->exists && ($account->auth_type !== $data['auth_type'] || $account->oauth_provider !== ($data['oauth_provider'] ?? null));

        if ($data['auth_type'] === 'oauth') {
            // Tokens belong to one provider and app registration: start over when that changes.
            if ($switched || ($credentials['client_id'] ?? null) !== $data['client_id']) {
                unset($credentials['refresh_token'], $credentials['access_token'], $credentials['expires_at']);
            }
            unset($credentials['password']);
            $credentials['client_id'] = $data['client_id'];
            $credentials['tenant'] = $data['tenant'] ?? null;
            if (filled($data['client_secret'] ?? null)) {
                $credentials['client_secret'] = $data['client_secret'];
            }
        } else {
            $credentials = array_intersect_key($credentials, ['password' => true]);
            if (filled($data['password'] ?? null)) {
                $credentials['password'] = $data['password'];
            }
        }

        $account->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'active' => $request->boolean('active'),
            'imap_host' => $data['imap_host'] ?? null,
            'imap_port' => (int) $data['imap_port'],
            'imap_encryption' => $data['imap_encryption'],
            'imap_username' => $data['imap_username'] ?? null,
            'imap_folder' => $data['imap_folder'],
            'smtp_host' => $data['smtp_host'] ?? null,
            'smtp_port' => (int) $data['smtp_port'],
            'smtp_encryption' => $data['smtp_encryption'],
            'smtp_username' => $data['smtp_username'] ?? null,
            'auth_type' => $data['auth_type'],
            'oauth_provider' => $data['auth_type'] === 'oauth' ? $data['oauth_provider'] : null,
            'credentials' => $credentials,
            'fetch_schedule' => $data['fetch_schedule'],
            'leave_on_server' => $request->boolean('leave_on_server'),
            'footer' => $data['footer'] ?? null,
            'default_queue_id' => $data['default_queue_id'] ?? null,
        ]);

        // A changed configuration deserves a fresh error state.
        if ($account->isDirty()) {
            $account->last_error = null;
        }
    }
}
