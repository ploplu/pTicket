<?php

namespace App\Models;

use App\Enums\UserClassification;
use App\Enums\UserType;
use App\Support\Translations;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /** @var list<int>|null */
    private ?array $accessibleQueueIds = null;

    /** @var list<string>|null */
    private ?array $permissionCache = null;

    /**
     * Mirrors the column defaults so new instances behave like stored ones.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'customer',
        'classification' => 'human',
        'avatar_mode' => 'gravatar',
        'team' => null,
        'phone' => null,
        'role_id' => null,
        'auth_source' => 'local',
        'directory_username' => null,
        'directory_dn' => null,
        'notification_prefs' => null,
        'organization_id' => null,
        'is_active' => true,
        'mfa_enabled' => true,
        'mfa_method' => null,
        'mfa_remember_days' => 7,
        'theme_id' => null,
        'locale' => null,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'type',
        'classification',
        'avatar_mode',
        'theme_id',
        'locale',
        'is_active',
        'mfa_enabled',
        'mfa_remember_days',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'totp_secret',
        'microsoft_oid',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'totp_secret' => 'encrypted',
            'type' => UserType::class,
            'classification' => UserClassification::class,
            'is_active' => 'boolean',
            'mfa_enabled' => 'boolean',
            'notification_prefs' => 'array',
        ];
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }

    public function trustedDevices(): HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    /** Tickets this user opened as a customer. */
    public function customerTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'customer_id');
    }

    /**
     * Queues this user may work in. With "queue:all" (admins always) every queue;
     * otherwise the queues mapped to their groups, including their child queues.
     *
     * @return list<int>
     */
    public function accessibleQueueIds(): array
    {
        return $this->accessibleQueueIds ??= match (true) {
            ! $this->isStaff() => [],
            $this->hasPermission('queue:all') => Queue::query()->pluck('id')->all(),
            default => Queue::withDescendantIds(
                Queue::whereHas('groups', fn ($query) => $query->whereIn('groups.id', $this->groups()->select('groups.id')))
                    ->pluck('id')
                    ->all(),
            ),
        };
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * The user's role; without one, the built-in role of their account type.
     */
    public function effectiveRole(): ?Role
    {
        $role = $this->role_id ? $this->role : null;

        // An admin account is always on the admin role, a customer never on a staff role.
        if (! $role || $role->isAdmin() !== $this->isAdmin() || ($role->kind === 'customer') === $this->isStaff()) {
            $role = Role::system($this->type->value);
        }

        return $role;
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return $this->permissionCache ??= $this->is_active || ! $this->exists
            ? ($this->effectiveRole()?->grants() ?? [])
            : [];
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Whether the user may open the administration (any of its sections).
     */
    public function canAdminister(): bool
    {
        return array_intersect(array_values(\App\Support\AdminMenu::PERMISSIONS), $this->permissions()) !== [];
    }

    /**
     * Forgets cached queue access and permissions (after the role or groups changed).
     */
    protected static function booted(): void
    {
        // New customers join the organization of their mail domain.
        static::creating(function (User $user) {
            if ($user->type === UserType::Customer && $user->organization_id === null) {
                $user->organization_id = Organization::forEmail($user->email)?->id;
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Whether this agent also wants notifications of this kind by mail (see AgentNotice).
     */
    public function wantsNotificationMail(string $kind): bool
    {
        $prefs = (array) $this->notification_prefs;

        return array_key_exists($kind, $prefs) ? (bool) $prefs[$kind] : in_array($kind, \App\Notifications\AgentNotice::MAIL_BY_DEFAULT, true);
    }

    /**
     * Whether Active Directory / LDAP checks this account's password (it has no local one).
     */
    public function usesDirectory(): bool
    {
        return $this->auth_source === 'directory';
    }

    public function refreshAccess(): static
    {
        $this->accessibleQueueIds = null;
        $this->permissionCache = null;
        $this->unsetRelation('role');

        return $this;
    }

    public function canAccessQueue(?int $queueId): bool
    {
        return $queueId !== null && in_array($queueId, $this->accessibleQueueIds(), true);
    }

    public function isAdmin(): bool
    {
        return $this->type === UserType::Admin;
    }

    public function isStaff(): bool
    {
        return $this->type->isStaff();
    }

    /**
     * Language for mails and notifications: customers get theirs (if still
     * offered) or the portal default; staff keep the application language.
     */
    public function preferredLocale(): ?string
    {
        if ($this->type->isStaff()) {
            return null;
        }

        $translations = app(Translations::class);

        return $translations->enabled($this->locale) ? $this->locale : $translations->defaultLocale();
    }

    public function avatarUrl(int $size = 64): string
    {
        if ($this->avatar_mode === 'initials') {
            $initials = collect(preg_split('/\s+/u', trim((string) $this->name)) ?: [])
                ->filter()
                ->take(2)
                ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                ->join('') ?: '?';
            $hue = hexdec(substr(md5(strtolower($this->email)), 0, 2)) * 360 / 256;
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="hsl('.round($hue).',45%,45%)"/>'
                .'<text x="32" y="32" dy=".35em" text-anchor="middle" font-family="sans-serif" font-size="26" fill="#fff">'
                .htmlspecialchars($initials, ENT_XML1).'</text></svg>';

            return 'data:image/svg+xml;base64,'.base64_encode($svg);
        }

        $hash = hash('sha256', strtolower(trim($this->email)));

        return "https://www.gravatar.com/avatar/{$hash}?s={$size}&d=identicon";
    }
}
