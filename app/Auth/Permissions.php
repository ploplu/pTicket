<?php

namespace App\Auth;

/**
 * Every permission a role can grant, written "<area>:<right>". Staff roles
 * choose from the staff groups, customer roles from the portal group.
 * Labels live in lang/en/admin.php under roles.permissions.
 */
final class Permissions
{
    /** Group => permissions, in the order the role editor shows them. */
    public const STAFF = [
        'tickets' => [
            'ticket:read',      // see the ticket list and tickets (in their queues)
            'ticket:create',    // create tickets by hand
            'ticket:write',     // answer, add notes, change properties, bulk changes
            'ticket:delete',    // set tickets to "deleted" (final)
            'ticket:export',    // export the ticket list (PDF, CSV, text)
            'queue:all',        // all queues, whatever their groups say
        ],
        'audit' => [
            'audit:read',       // read the audit log
        ],
        'knowledge' => [
            'faq:read',         // read the internal FAQ
            'faq:write',        // write, change and delete FAQ articles and categories
        ],
        'administration' => [
            'staff:write',
            'group:write',
            'role:write',
            'customer:write',
            'organization:write',
            'queue:write',
            'status:write',
            'type:write',
            'field:write',
            'tag:write',
            'column:write',
            'number:write',
            'sla:write',
            'calendar:write',
            'signature:write',
            'mail:write',
            'prefilter:write',
            'rule:write',
            'template:write',
            'textmodule:write',
            'macro:write',
            'setting:write',
            'theme:write',
            'language:write',
            'link:write',
            'apikey:write',
            'backup:write',
            'database:write',
            'update:write',     // install update packages
            'log:read',         // read the background jobs log
        ],
    ];

    public const CUSTOMER = [
        'portal' => [
            'portal:read',      // see their own tickets in the portal
            'portal:reply',     // answer their own tickets in the portal
        ],
    ];

    /**
     * Permissions the admin role does not get automatically: it has them only
     * when they are ticked on the role, like any other role.
     */
    public const OPT_IN = ['audit:read'];

    /** What the three built-in roles start with (the admin role always has everything but OPT_IN). */
    public const OPERATOR_DEFAULTS = ['ticket:read', 'ticket:create', 'ticket:write', 'ticket:delete', 'ticket:export', 'faq:read'];

    public const CUSTOMER_DEFAULTS = ['portal:read', 'portal:reply'];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [...self::forKind('staff'), ...self::forKind('customer')];
    }

    /**
     * @return list<string>
     */
    public static function forKind(string $kind): array
    {
        return array_merge(...array_values(self::groups($kind)));
    }

    /**
     * @return array<string, list<string>>
     */
    public static function groups(string $kind): array
    {
        return $kind === 'customer' ? self::CUSTOMER : self::STAFF;
    }

    /**
     * @return list<string>
     */
    public static function administration(): array
    {
        return self::STAFF['administration'];
    }
}
