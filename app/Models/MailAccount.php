<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An IMAP mailbox to fetch from plus the SMTP server used to answer from it.
 *
 * Encryption values: "ssl"/"tls" = implicit TLS (IMAP 993, SMTP 465),
 * "starttls" = upgrade a plain connection (IMAP 143, SMTP 587).
 * Unencrypted connections are not supported.
 *
 * credentials (encrypted): {password} or, for OAuth,
 * {client_id, client_secret, tenant, refresh_token, access_token, expires_at}.
 */
class MailAccount extends Model
{
    public const ENCRYPTIONS = ['ssl', 'tls', 'starttls'];

    protected $fillable = [
        'name',
        'email',
        'active',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_username',
        'imap_folder',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'auth_type',
        'oauth_provider',
        'credentials',
        'fetch_schedule',
        'leave_on_server',
        'footer',
        'default_queue_id',
    ];

    protected $hidden = ['credentials'];

    protected $attributes = [
        'active' => false,
        'imap_port' => 993,
        'imap_encryption' => 'ssl',
        'imap_folder' => 'INBOX',
        'smtp_port' => 587,
        'smtp_encryption' => 'starttls',
        'auth_type' => 'password',
        'fetch_schedule' => '*/5 * * * *',
        'leave_on_server' => false,
    ];

    protected static function booted(): void
    {
        static::saving(fn (self $account) => $account->email = strtolower(trim($account->email)));
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'leave_on_server' => 'boolean',
            'credentials' => 'encrypted:array',
            'last_fetched_at' => 'datetime',
        ];
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(MailAlias::class);
    }

    public function defaultQueue(): BelongsTo
    {
        return $this->belongsTo(Queue::class, 'default_queue_id');
    }

    public function usesOAuth(): bool
    {
        return $this->auth_type === 'oauth';
    }

    public function credential(string $key): mixed
    {
        return ($this->credentials ?? [])[$key] ?? null;
    }

    /**
     * Every address this account receives for: its own plus its aliases.
     *
     * @return list<string>
     */
    public function addresses(): array
    {
        return collect([$this->email])
            ->merge($this->aliases->pluck('address'))
            ->map(fn ($address) => strtolower($address))
            ->unique()
            ->values()
            ->all();
    }
}
