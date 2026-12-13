# Mail

The helpdesk reads mail from IMAP mailboxes and answers through SMTP. Only encrypted connections are used.

## Mail accounts

![Mail accounts](../images/admin-mail.png)

The list shows each account with its address, schedule, last fetch and last error. **Fetch all now** fetches new mail from every active account right away.

![Editing a mail account](../images/admin-mail-edit.png)

### General

| Setting | Notes |
|---|---|
| **Name**, **Email address** | Answers are sent from this address |
| **Default queue** | Where mail goes that no rule or alias places |
| **Fetch schedule (cron)** | How often to fetch, for example `*/5 * * * *` = every five minutes. Needs the [scheduler](10-operations.md#the-scheduler). |
| **Fetch mail from this account** | Inactive accounts are not fetched but can still send |
| **Leave messages on the server** | Fetched messages are marked as read instead of deleted |

### Authentication

- **Password:** used for IMAP and SMTP. The stored value is never shown; leave the field empty to keep it.
- **OAuth (Microsoft 365 / Google):** choose the **Provider**, enter **Client ID**, **Client secret** and (Microsoft) **Tenant**. Register the redirect URI shown on the page with the provider. Save, then click **Connect with provider** and give consent. Tokens are stored encrypted and refreshed automatically. Details in [mail.md](../../mail.md#oauth-microsoft-365--google).
- **Microsoft 365 shared mailbox:** a shared mailbox cannot sign in itself, so a user with **Full Access** and **Send As** on it connects the account. Leave the IMAP **Username** empty, set the SMTP **Username** to that user's address, then click **Connect with provider** and sign in as that user. SMTP AUTH must be enabled for the user. Replies are sent from the shared address. Details in [mail.md](../../mail.md#microsoft-365-shared-mailboxes).

### Incoming (IMAP) and outgoing (SMTP)

| Setting | Notes |
|---|---|
| **Server**, **Port** | IMAP usually 993, SMTP 465 or 587 |
| **Encryption** | *SSL/TLS* (IMAP 993, SMTP 465) or *STARTTLS* (IMAP 143, SMTP 587) |
| **Username** | Empty = the email address |
| **Folder** | IMAP folder to read, usually `INBOX` |

Leave the SMTP server empty to send through the system mail settings in `.env`.

### Footer

Text added below the signature of every answer sent from this account, for example your address. Placeholders work here.

### Connection and aliases

- **Test IMAP connection** signs in and reads the folder without fetching anything (save first).
- **Test SMTP** signs in to the SMTP server with the saved settings. With an address in the field next to it (your own is filled in), it also sends a short **test mail from the account's address**; leave the field empty to only sign in. The test mail shows more than the sign-in: the server must also let this sign-in send from that address. For a Microsoft 365 [shared mailbox](../../mail.md#microsoft-365-shared-mailboxes) that is the *Send As* permission; without it the test fails with a message like *SendAsDenied*. Accounts without their own SMTP server send through the system mail settings and have nothing to test here.
- **Fetch now** fetches this account right away and reports how many tickets were created, replies added, mails trashed, duplicates skipped and failures.
- **Aliases:** other addresses delivered to the same mailbox, each with its own queue. Example: `it@helpdesk.example → IT Support`. Mail to an alias goes to that queue.

Deleting an account deletes its aliases and its own pre-filter rules; existing tickets stay.

## Pre-filter

Pre-filter rules sort incoming mail before it becomes a ticket. They run **top to bottom** on every mail.

![Pre-filter rules](../images/admin-prefilter.png)

Reorder rules by dragging the ⠿ handle (or arrow keys on the handle).

![Editing a pre-filter rule](../images/admin-prefilter-edit.png)

A rule can apply to one **Mail account** or to all.

**When:** a rule has one or more conditions, one per row. Each row is a field, a match type and a value:

| Field | Matches against |
|---|---|
| **Recipient** | To, Cc, Delivered-To, X-Original-To, Envelope-To |
| **Sender** | The From address |
| **Subject** | The subject |
| **Header** | Any header, named in the box that appears below the field |

| Match | True when |
|---|---|
| *is* / *is not* | The value is (is not) exactly the text |
| *matches* / *does not match* | The value fits (does not fit) the pattern: `*` for anything, `?` for one character, e.g. `*@partner.com` |
| *contains* / *does not contain* | The value contains (does not contain) the text |

Case is ignored. A mail can have several recipients: *is*, *matches* and *contains* hold when **one** of them does, the *not* forms only when **none** does. A header the mail does not have contains nothing, so *does not contain* holds for it.

**Conditions** above the rows decides how they combine: **All conditions must match**, or **Any one condition is enough**. Empty rows are ignored; save the rule to get more empty rows.

**Then:** a rule can do any of three things at once; choose at least one.

| Setting | Effect |
|---|---|
| **Route the mail** | **As usual** (alias, account default, spam and newsletter routing), **Move to queue** (choose the **Queue**), or **Trash**: the ticket is created directly as *Deleted* (no history, no alerts) |
| **Classify the sender** | Sets the sender's classification: human, non-human, newsletter or spam. **Leave as it is** keeps it. |
| **Add tags** | Adds these tags to the ticket |

**Stop after this rule** ends the rule run when the rule matches. Untick it on rules that only classify or tag, so the routing rules below still run. When several matching rules route, the first one wins; when several classify, the first classification wins. Tags of all matching rules are added.

*Example:* conditions *Sender matches `*@partner.com`* and *Subject does not contain `invoice`* (all must match); then **Move to queue** *Partners*, **Classify the sender** *human* and **Add tags** *partner*.

### Testing rules

**Test a message** lets you paste a mail (at least its headers) and shows where it would go and which rules matched. Nothing is stored and no ticket is created.

![Testing the pre-filter](../images/admin-prefilter-test.png)

## How incoming mail is processed

1. **Ignored:** mails without a valid sender, or from one of the helpdesk's own addresses (loop protection).
2. **Duplicates:** a Message-ID already stored is skipped.
3. **Pre-filter:** the account's rules and the global rules, in order.
4. **Sender:** unknown senders become customers. A known sender's classification only changes when a matching rule classifies the sender.
5. **Threading:** a `[#number]` tag in the subject, or a reply to a stored message, adds the mail to that ticket. A closed or paused ticket is reopened. A deleted ticket is never reused: the mail creates a new ticket.
6. **New ticket:** status *New* in the decided queue, or *Deleted* when trashed.
7. **Events:** [event rules](06-automation.md#event-rules) for *Any mail arrives* and *A ticket is created* run, new-ticket alerts are sent and, if configured, the customer gets the automatic answer.

**Where a mail goes when no routing rule matched:**

- Spam goes to the *Spam goes to* target, newsletters to the *Newsletters go to* target ([Settings → Mail routing](09-system.md#mail-routing)).
- Everything else goes to the queue of the recipient's alias, else the account's default queue, else the default queue in Settings, else the first queue.
