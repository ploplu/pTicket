<?php

namespace App\Support;

/**
 * The admin panel's sections, grouped by topic. Shared by the admin sidebar
 * and the overview page so both always list the same entries in the same order.
 */
class AdminMenu
{
    /**
     * Group key => [section key => index route].
     */
    public const GROUPS = [
        'people' => [
            'staff' => 'admin.staff.index',
            'groups' => 'admin.groups.index',
            'roles' => 'admin.roles.index',
            'customers' => 'admin.customers.index',
            'organizations' => 'admin.organizations.index',
            'sign_in' => 'admin.sign-in.edit',
        ],
        'workflow' => [
            'queues' => 'admin.queues.index',
            'statuses' => 'admin.statuses.index',
            'types' => 'admin.types.index',
            'slas' => 'admin.slas.index',
            'calendars' => 'admin.calendars.index',
        ],
        'ticket_data' => [
            'fields' => 'admin.fields.index',
            'tags' => 'admin.tags.index',
            'columns' => 'admin.columns.edit',
            'numbers' => 'admin.numbers.edit',
        ],
        'mail' => [
            'mail_accounts' => 'admin.mail-accounts.index',
            'prefilter' => 'admin.prefilter.index',
            'signatures' => 'admin.signatures.index',
            'templates' => 'admin.templates.index',
            'event_rules' => 'admin.event-rules.index',
        ],
        'agent_tools' => [
            'text_modules' => 'admin.text-modules.index',
            'macros' => 'admin.macros.index',
        ],
        'portal' => [
            'portal' => 'admin.portal.edit',
            'languages' => 'admin.languages.index',
            'portal_links' => 'admin.portal-links.index',
        ],
        'appearance' => [
            'themes' => 'admin.themes.index',
        ],
        'system' => [
            'settings' => 'admin.settings',
            'api_keys' => 'admin.api-keys.index',
            'backups' => 'admin.backups.index',
            'database' => 'admin.database.index',
            'updates' => 'admin.updates.index',
            'audit' => 'admin.audit.index',
            'job_log' => 'admin.job-log.index',
        ],
    ];

    /**
     * Section key => icon, shown in the admin sidebar and on the overview.
     */
    public const ICONS = [
        'overview' => '🏠',
        'staff' => '👔',
        'groups' => '👥',
        'roles' => '🛡',
        'sign_in' => '🔐',
        'customers' => '🙋',
        'organizations' => '🏢',
        'queues' => '📁',
        'statuses' => '🚦',
        'types' => '🔖',
        'fields' => '🧩',
        'tags' => '🏷',
        'columns' => '📋',
        'numbers' => '🔢',
        'slas' => '⏱',
        'calendars' => '🕘',
        'signatures' => '✍',
        'mail_accounts' => '📮',
        'prefilter' => '🧹',
        'event_rules' => '⚡',
        'templates' => '📨',
        'settings' => '⚙',
        'themes' => '🎨',
        'portal' => '🌍',
        'languages' => '🌐',
        'portal_links' => '🔗',
        'text_modules' => '📋',
        'macros' => '🪄',
        'api_keys' => '🔑',
        'backups' => '💾',
        'database' => '🗄',
        'updates' => '⬆',
        'audit' => '📜',
        'job_log' => '🧾',
    ];

    /**
     * Section key => the permission that opens it.
     */
    public const PERMISSIONS = [
        'staff' => 'staff:write',
        'groups' => 'group:write',
        'roles' => 'role:write',
        'sign_in' => 'admin-account', // only the Admin role: the directory decides who becomes staff (or admin)
        'customers' => 'customer:write',
        'organizations' => 'organization:write',
        'queues' => 'queue:write',
        'statuses' => 'status:write',
        'types' => 'type:write',
        'fields' => 'field:write',
        'tags' => 'tag:write',
        'columns' => 'column:write',
        'numbers' => 'number:write',
        'slas' => 'sla:write',
        'calendars' => 'calendar:write',
        'signatures' => 'signature:write',
        'mail_accounts' => 'mail:write',
        'prefilter' => 'prefilter:write',
        'event_rules' => 'rule:write',
        'templates' => 'template:write',
        'settings' => 'setting:write',
        'themes' => 'theme:write',
        'portal' => 'setting:write',
        'languages' => 'language:write',
        'portal_links' => 'link:write',
        'text_modules' => 'textmodule:write',
        'macros' => 'macro:write',
        'api_keys' => 'apikey:write',
        'backups' => 'backup:write',
        'database' => 'database:write',
        'updates' => 'update:write',
        'audit' => 'audit:read',
        'job_log' => 'log:read',
    ];

    /**
     * Further route prefixes that belong to a section: its sub-pages (shown as
     * tabs on the section's pages) and routes outside the "admin." names.
     */
    private const EXTRA_ROUTES = [
        'mail.oauth' => 'mail_accounts',
        'admin.microsoft' => 'sign_in',
        'admin.directory' => 'sign_in',
    ];

    public static function icon(string $key): string
    {
        return self::ICONS[$key] ?? '•';
    }

    /**
     * The groups and sections the user may open.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupsFor(?\App\Models\User $user): array
    {
        $groups = [];

        foreach (self::GROUPS as $group => $sections) {
            $allowed = array_filter($sections, fn ($route, $key) => (bool) $user?->can(self::PERMISSIONS[$key]), ARRAY_FILTER_USE_BOTH);

            if ($allowed) {
                $groups[$group] = $allowed;
            }
        }

        return $groups;
    }

    /**
     * The permission a route of the administration needs: "admin" for the overview,
     * null for a route no section claims (which is then refused).
     */
    public static function permissionForRoute(?string $name): ?string
    {
        if ($name === 'admin.index') {
            return 'admin';
        }

        $prefixes = self::EXTRA_ROUTES;
        foreach (self::GROUPS as $sections) {
            foreach ($sections as $key => $route) {
                $prefixes[preg_replace('/\.(index|edit)$/', '', $route)] = $key;
            }
        }

        foreach ($prefixes as $prefix => $key) {
            if ($name === $prefix || str_starts_with((string) $name, $prefix.'.')) {
                return self::PERMISSIONS[$key];
            }
        }

        return null;
    }

    /**
     * Whether the current request is on the given section (its index, any page below it or one of its sub-pages).
     */
    public static function isActive(string $route, ?string $key = null): bool
    {
        $patterns = [$route, preg_replace('/\.(index|edit)$/', '', $route).'.*'];
        foreach (self::EXTRA_ROUTES as $prefix => $section) {
            if ($section === $key) {
                array_push($patterns, $prefix, $prefix.'.*');
            }
        }

        return request()->routeIs(...$patterns);
    }
}
