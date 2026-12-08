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

| Field | Matches against |
|---|---|
| `recipient` | To, Cc, Delivered-To, X-Original-To, Envelope-To |
| `sender` | From address |
| `subject` | Subject |
| `header` | Any header, named in `header_name` |

Match types are `exact`, `wildcard` (`*`, `?`) and `contains`, all case-insensitive.

Actions:
- `queue`: route to `target_queue_id`.
- `trash`: create the ticket directly as *Deleted*.
- `classify`: set the classification to human, non_human, newsletter or spam.

`stop_processing` ends the rule run after a rule matches; turn it off on *classify* rules so routing rules still run. The first routing rule that matches wins.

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

Triggers: `mail_received`, `ticket_created`. All conditions must match.

| Condition field | Value |
|---|---|
| `queue_id`, `subject`, `from`, `to`, `classification`, `source`, `status` (slug), `auto_submitted` (yes/no) | compared with `equals`, `not_equals`, `contains`, `matches` (wildcard) or `in` (comma list) |

| Action | Config |
|---|---|
| `send_mail` | `to` (comma list), `subject`, `body`. Placeholders such as `{{ticket.number}}`, `{{ticket.subject}}`, `{{customer.name}}`, `{{customer.email}}`, `{{queue.name}}` are filled in. Never sent for auto-replies or non-human senders. |
| `webhook` | `url`, optional `secret`. JSON POST with `X-Ticket-Event` and `X-Ticket-Signature: sha256=HMAC(body, secret)`; 3 retries. |
| `set_status` | `status_id` (lifecycle rules apply: deleted tickets cannot change) |
| `set_queue` | `queue_id` |
| `set_priority` | `priority` 1–5 |
