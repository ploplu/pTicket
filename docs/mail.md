# Mail handling

## Fetching

The scheduler runs `ticket:fetch-mail` every minute. It queues a fetch for each
**active** mail account whose own `fetch_schedule` (a cron expression, default
`*/5 * * * *`) is due. A fetch reads up to `TICKET_MAIL_FETCH_LIMIT` unread
messages, oldest first.

After a message is processed it is **deleted**, or only **marked as read** when
the account has *leave mail on server* enabled. A message that fails is marked
read and flagged so it is not retried endlessly; check the log for the reason.

Encryption: `ssl`/`tls` = implicit TLS (IMAP 993), `starttls` = STARTTLS (IMAP 143).
Unencrypted connections are not supported.

### OAuth (Microsoft 365 / Google)

1. Register an application with the provider.
   - **Microsoft Entra ID:** add the redirect URI `https://<your-host>/admin/mail-oauth/callback`, then the delegated permissions `IMAP.AccessAsUser.All`, `SMTP.Send` and `offline_access`.
   - **Google Cloud:** create an OAuth client with the same redirect URI and the scope `https://mail.google.com/`.
2. On the mail account, set `auth_type = oauth`, `oauth_provider = microsoft|google`, and store `client_id`, `client_secret` (and `tenant` for Microsoft) in its credentials.
3. While signed in as an admin, open `/admin/mail-accounts/{id}/oauth` and give consent. Tokens are stored encrypted and refreshed automatically.

(The admin panel in phase 8 adds forms and a *Connect* button for all of this.)

#### Microsoft 365 shared mailboxes

A shared mailbox has no sign-in of its own; a licensed user who has access to it signs in instead (delegated access).

1. In the Exchange admin center, give that user **Full Access** and **Send As** on the shared mailbox, and enable **SMTP AUTH** for the user (Microsoft 365 admin center → user → Mail → *Manage email apps*).
2. On the mail account:
   - **Email address:** the shared mailbox (`support@contoso.com`). Replies are sent from this address.
   - **IMAP username:** empty (or the shared address). IMAP logs in with `user=<shared address>` and the delegate's token, which Exchange allows with Full Access.
   - **SMTP username:** the delegate user (`agent@contoso.com`). Exchange authenticates SMTP as the signed-in user; Send As lets it send with the shared address as From.
3. Click **Connect with provider** and sign in as the delegate. The sign-in page is pre-filled with the SMTP username.

4. Check it on the mail account page: **Test IMAP connection** reads the shared mailbox; **Test SMTP** with your address sends a test mail from the shared address, which fails (e.g. *SendAsDenied*) while Send As is missing.

If the delegate loses access or leaves, reconnect with another user who has the same permissions.

## Processing order

1. **Ignore**: no valid sender, or the sender is one of our own mailboxes or aliases (loop protection).
2. **Duplicate check**: a Message-ID that is already stored is skipped.
3. **Pre-filter**: active rules for the account plus the global rules, in `position` order (see below).
4. **Sender**: unknown senders are created as customers with the decided classification. A known sender's classification changes only when a *classify* rule matched.
5. **Threading**: a `[#<number>]` tag in the subject, or In-Reply-To/References matching a stored message, attaches the mail to that ticket. A closed or paused ticket is reopened. A deleted ticket is never reused: the mail creates a new ticket.
6. **New ticket**: status *New* in the decided queue, or status *Deleted* when trashed. Tickets trashed on arrival never get an audit history.
7. **Events**: `mail_received` (always) and `ticket_created` (new, not trashed) run the event rules. `ticket_created` also sends new-ticket alerts to the groups mapped to the queue, when the queue has alerts on.

## Pre-filter rules

A rule (`prefilter_rules`) has a list of `conditions` and a list of `actions` (JSON). With `match_all` true every condition must match, otherwise any one; a rule without conditions never matches.

A condition is `{field, header?, type, pattern}`:

| `field` | Matches against |
|---|---|
| `recipient` | To, Cc, Delivered-To, X-Original-To, Envelope-To |
| `sender` | From address |
| `subject` | Subject |
| `header` | Any header, named in `header` |

`type` is `exact`, `wildcard` (`*`, `?`) or `contains`, or the negations `not_exact`, `not_wildcard`, `not_contains`; all case-insensitive. With several values (recipients, repeated headers) a positive type holds when one value matches, a negation when none does; a missing header has no values.

Actions:
- `{type: queue, queue_id}`: route to that queue (skipped when the queue no longer exists).
- `{type: trash}`: create the ticket directly as *Deleted*.
- `{type: classify, classification}`: human, non_human, newsletter or spam.
- `{type: tag, tags: [names]}`: add tags to the ticket.

The admin form allows at most one routing action (queue or trash) and one classification per rule. `stop_processing` ends the rule run after a rule matches; turn it off on rules that only classify or tag, so routing rules still run. The first routing action of the matching rules wins, so does the first classification; tags of all matching rules are added.

**Destination when no routing rule matched:**
- Spam goes to the `prefilter_spam_target` setting (default `trash`).
- Newsletters go to the `prefilter_newsletter_target` setting (default `default`).
- Everything else, including the `default` target, goes to the queue of the recipient's alias. Failing that, the account's default queue, then the `default_queue_id` setting, then the first queue.

Each target setting accepts `trash`, `default` or a queue id.

**Classification when no rule decided it:**
1. A spam flag from the mail server: `X-Spam-Flag`, `X-Spam-Status` or the Microsoft SCL ≥ 5.
2. The sender's stored classification.
3. Header heuristics: List-Unsubscribe/List-Id/Precedence → newsletter; Auto-Submitted or no-reply/mailer-daemon senders → non-human.
4. Otherwise human.

## Event rules

Triggers: `mail_received`, `ticket_created`, `ticket_updated`, `ticket_trashed`, and the time-based `sla_warning`, `sla_breached`, `ticket_idle`, `pending_reached`. All conditions must match.

`ticket_updated` and `ticket_trashed` come from `TicketService::update()` (staff, bulk edits, macros, the status chosen with an answer, the API): one event per save that changed something, `ticket_trashed` instead of `ticket_updated` when the save moved the ticket to a *Deleted* status. Rule actions and the pre-filter change tickets directly, without `update()`, so they never raise these events (no loops). The changed properties are in the condition field `changed` and in the standard webhook body (`"changed": [...]`).

| Condition field | Value |
|---|---|
| `queue_id`, `subject`, `from`, `to`, `classification`, `source`, `status` (slug), `type` (slug), `priority`, `tags`, `auto_submitted` (yes/no) | compared with `equals`, `not_equals`, `contains`, `matches` (wildcard) or `in` (comma list) |
| `sla_metric` | `first_response`, `update`, `solution` (SLA triggers) |
| `changed` | `status`, `queue`, `owner`, `type`, `sla`, `priority`, `field`, `tags`, `pending` (`ticket_updated`, `ticket_trashed`) |

| Action | Config |
|---|---|
| `send_mail` | `to` (comma list), `subject`, `body`. Placeholders such as `{{ticket.number}}`, `{{ticket.subject}}`, `{{customer.name}}`, `{{customer.email}}`, `{{queue.name}}` are filled in. Never sent for auto-replies or non-human senders. |
| `webhook` | `url`, optional `secret`. JSON POST with `X-Ticket-Event` and `X-Ticket-Signature: sha256=HMAC(body, secret)`; 3 retries. |
| `set_status` | `status_id` (lifecycle rules apply: deleted tickets cannot change) |
| `set_queue` | `queue_id` |
| `set_priority` | `priority` 1–5 |
