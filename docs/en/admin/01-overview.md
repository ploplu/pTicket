# The administration area

Click **⚙ Administration** in the top bar. It is shown to everyone with at least one administration permission; each person sees only the sections their [role](02-people.md#roles) allows. Accounts with the **Admin** role see everything.

![The administration overview](../images/admin-overview.png)

## Layout

- The **sidebar** lists all sections, grouped by topic. **← Back to the dashboard** returns to ticket work.
- The **overview** shows the same sections as cards, each with a short description and a count.
- Every change in the administration is written to the [audit log](09-system.md#audit-log).
- The installed **version** is shown at the bottom of the overview.

| Group | Sections |
|---|---|
| **People & access** | Admins & agents, Groups, Roles, Customers, Organizations, Sign-in (with the tabs Password, Microsoft 365, Active Directory / LDAP) |
| **Workflow** | Queues, Statuses, Ticket types, SLAs, Business hours |
| **Ticket data** | Custom fields, Tags, List columns, Ticket numbers |
| **Mail & automation** | Mail accounts, Pre-filter, Signatures, Notification templates, Event rules |
| **Agent tools** | Canned replies, Macros |
| **Customer portal** | Portal settings, Languages, Portal links |
| **Look** | Themes |
| **System** | Settings, API keys, Backups, Database, Updates, Audit log, Jobs log |

## Warnings

At the top of the overview, a red box lists problems that need attention. When all is well it says *Everything looks fine.*

| Warning | What to do |
|---|---|
| *Maintenance mode is on* | Switch it off under [Settings](09-system.md#settings) when you are done. |
| *Mail account "…" failed: …* | Open the account, fix the server or password, and use **Test IMAP connection**. |
| *Mail account "…" has not fetched mail for over an hour* | The scheduler (cron / Task Scheduler) is probably not running. See [Operations](10-operations.md#the-scheduler). |
| *Country filtering is on but the GeoIP database is missing* | Run `php artisan ticket:geoip-update` with a MaxMind license key. |
| *… background job(s) failed* | Open the [Jobs log](09-system.md#failed-jobs): the failed jobs are listed at the top with the reason. Fix the cause, then remove the entry. |
| *Version … is available. See Administration → Updates.* | A new release is out on GitHub (checked once a day). Download and install it under [Updates](09-system.md#new-versions-from-github). |
| *An update did not finish* | Open [Updates](09-system.md#updates): continue or roll back the update, or close the message after a failed one. |
| *The jobs log has … error(s) from the last 24 hours* | Open the [Jobs log](09-system.md#jobs-log) and filter on *Errors only* to see what failed and why. |
| *Queue … has no mail account to send from* | Set **Send answers from** on that queue. Otherwise tickets created by hand, phone or API cannot be answered. |

## Setup checklist

For a new installation, this order works well:

1. **[Settings](09-system.md#settings):** system name, logo, timezone.
2. **[Mail accounts](05-mail.md#mail-accounts):** add your support mailbox(es), test the connection.
3. **[Queues](03-workflow.md#queues):** create the queues, set *Send answers from* and the signature.
4. **[Groups](02-people.md#groups):** create teams and map them to queues.
5. **[Admins & agents](02-people.md#admins-and-agents):** invite your colleagues and put them in groups.
6. **[Signatures](06-automation.md#signatures)** and **[canned replies](07-agent-tools.md#canned-replies)**.
7. **[Pre-filter](05-mail.md#pre-filter)** rules for routing, spam and newsletters.
8. Optional: **[SLAs](03-workflow.md#slas)** with **business hours**, **[custom fields](04-ticket-data.md#custom-fields)**, **[event rules](06-automation.md#event-rules)**, the **[public portal](08-portal-appearance.md#the-public-portal)**.
9. **[Backups](09-system.md#backups):** check that the nightly backup is on and set a backup passphrase.
