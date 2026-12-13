# Automation and templates

## Signatures

Signatures are added below answers. Each queue has a default signature; agents can choose another (or none) per answer.

![Signatures](../images/admin-signatures.png)

![Editing a formatted signature: a table with a logo, made from HTML code; the </> button is at the right of the editor bar](../images/admin-signatures-edit.png)

- **Formatted** signatures can contain bold text, links and images, such as a logo from an `https://` address (🖼 button). You can also paste a signature from your mail program. Scripts and unsafe markup are removed when you save.
- **HTML code**, for example from a signature generator or Outlook's `.htm` signature file: click **`</>`** in the editor bar, paste the code into the box and click **`</>`** again to see the result. The editor shows the signature as it will look in the mail, with its colours, table layout and logo. Styles must be written into the tags (`style="…"`, which signature generators do); `<style>` blocks, scripts and `onclick`-style attributes are removed when you save.
- **Plain text** signatures are sent as they are.
- Formatted signatures are added as plain text to plain-text answers.
- Use [placeholders](#placeholders) such as `{{agent.name}}`, `{{agent.team}}` and `{{agent.phone}}`. They work in link addresses too, for example a link to `{{ticket.url}}`. Values are inserted safely: a name like `<R&D>` cannot break the layout.

The mail account's **footer** follows the signature. The list shows which queues use each signature. Deleting a signature leaves its queues without one.

## Notification templates

Templates are reusable mails with placeholders. They are used by:

- event rules (*Send a mail* action),
- a queue's **new-ticket alert** and **automatic answer to customers**,
- the system mails under [Customer portal → Portal settings](08-portal-appearance.md#the-public-portal): the web form confirmation, the portal link text below answers and the portal login mail.

![Notification templates](../images/admin-templates.png)

![Editing a template with preview](../images/admin-templates-edit.png)

- **Name** is only shown in the administration.
- **Subject** and **Text** (plain text). Click a placeholder in the list to insert it.
- **Preview** shows the saved version filled in with a real ticket.
- Unknown placeholders (typos) are refused when saving.
- The template is read when the mail is sent, so a change applies everywhere it is used. The list shows where each template is used; a template in use cannot be deleted.
- Templates for the system mails must keep their link placeholder (`{{request.link}}`, `{{portal.link}}` or `{{login.link}}`).

## Event rules

Event rules perform actions automatically when something happens.

![Event rules](../images/admin-events.png)

![Editing an event rule](../images/admin-events-edit.png)

### When (triggers)

| Trigger | Runs |
|---|---|
| **Any mail arrives (new or reply)** | For every incoming mail |
| **A ticket is created** | For new tickets (not for tickets trashed on arrival) |
| **A ticket is changed** | When staff or the API change the status, queue, owner, type, SLA, priority, a field, the tags or the pending date |
| **A ticket is moved to the trash** | When staff or the API move a ticket to the trash (a status of the *Deleted* kind) |
| **An SLA is due soon** | When an SLA clock enters the last quarter of its time |
| **An SLA is breached** | When an SLA clock becomes overdue |
| **A new or open ticket had no activity for some hours** | After the **Hours without activity** you enter; once per quiet period |
| **A pending reminder date is reached** | When a paused ticket's pending date arrives and it reopens |

The time-based triggers are checked every minute by the scheduler. They run once per ticket and clock, so a rule never repeats itself. Rules with the same trigger run in their **Order**.

**A ticket is changed** and **A ticket is moved to the trash** run once per save, however many things it changed: on the ticket page, in a bulk edit (once for each ticket), when a macro is applied, when a status is chosen while answering, and through the API. A save that changes nothing runs nothing. Moving a ticket to the trash runs only the *moved to the trash* rules, not the *changed* ones as well.

These changes do **not** run them:

- changes made by event rules or the pre-filter, so rules cannot set each other off;
- the owner and fields filled in while creating a ticket by hand (that is *A ticket is created*);
- a customer reply that reopens a ticket (that is *Any mail arrives*), a pending date that is reached, and the source ticket closed by a merge;
- a mail that the pre-filter trashes on arrival.

To react to some changes only, add the condition **Changed** (see below).

### Conditions

All conditions must match; leave them empty to always run.

| Field | Value |
|---|---|
| Queue number | The queue's id |
| Subject, Customer email, Recipient | Text |
| Customer classification | human, non_human, newsletter, spam |
| Source | email, phone, manual, api, web |
| Status (API name), Type (API name) | For example `open`, `incident` |
| Priority | 1–5 |
| Tags | A tag name |
| SLA clock | first_response, update or solution (SLA triggers only) |
| Changed | status, queue, owner, type, sla, priority, field, tags or pending (*changed* and *moved to the trash* only). A save that changed several things has several values: *Changed is status* holds when the status was one of them, *Changed is one of owner, queue* when either was. |
| Auto-submitted | yes / no (automatic mails such as out-of-office replies) |

Comparisons: *is*, *is not*, *contains*, *matches* (`*` and `?`), *is one of* (comma-separated list). Case is ignored.

### Actions

Actions run in order. Set an action to *Remove* to delete it.

| Action | Notes |
|---|---|
| **Send a mail** | To any addresses (placeholders allowed, e.g. `{{owner.email}}`), using a template or a subject and text written in the rule. Never sent to auto-replies or non-human senders, to avoid mail loops. |
| **Call a webhook** | POSTs to an `http(s)://` URL (without username or password in it): the standard ticket data, or content you write yourself (see [Webhooks](#webhooks) below). With a **signing secret**, requests carry `X-Ticket-Signature: sha256=<HMAC of the body>`. |
| **Set status**, **Move to queue**, **Set priority**, **Set type** | Change the ticket |
| **Add tags**, **Remove tags** | |

### Webhooks

![A webhook action that sends its own content](../images/admin-events-webhook.png)

**What to send** decides the body of the request. Every request carries the header `X-Ticket-Event` with the trigger, for example `ticket_created`.

**Standard (all ticket data as JSON)** sends the event, the ticket and the mail or answer that started it:

```json
{
  "event": "ticket_created",
  "occurred_at": "2026-10-27T10:42:00+01:00",
  "ticket": {
    "id": 42, "number": "20261027-0004", "subject": "Order not delivered",
    "queue": {"id": 6, "name": "Sales"},
    "status": {"id": 1, "name": "New", "slug": "new"},
    "priority": 3, "source": "email",
    "customer": {"id": 17, "name": "Léa Muller", "email": "lea.muller@mail.example"},
    "tags": []
  },
  "article": {"id": 99, "type": "inbound", "from": "…", "subject": "…", "text": "…"}
}
```

For *A ticket is changed* and *A ticket is moved to the trash*, `event` is `ticket_updated` or `ticket_trashed`, a `changed` list follows it (for example `"changed": ["status", "owner"]`) and `article` is `null`.

**Own content** sends exactly the text you write in **Content**, with the [placeholders](#placeholders) filled in, for example `{{ticket.number}}`, `{{ticket.subject}}`, `{{ticket.url}}`, `{{customer.email}}` or `{{article.text}}`. `{{event}}` is the trigger. Choose the **Format**:

- **JSON** (`application/json`) for most services. Put each placeholder inside quotes: its value is escaped for you, so a subject with quotes or line breaks still gives valid JSON.
- **Plain text** (`text/plain`) for services that take a simple message.

Saving checks the content: invalid JSON (a missing comma, quote or brace) and misspelt placeholders are refused with a message. A placeholder outside quotes can still break the JSON once its value is filled in; such a request is not sent, and the [jobs log](09-system.md#jobs-log) says why.

Chat services each expect their own fields. Two examples:

| Service | Content (JSON) |
|---|---|
| Slack, Mattermost (incoming webhook) | `{"text": "New ticket {{ticket.number}}: {{ticket.subject}}\n{{ticket.url}}"}` |
| Discord | `{"content": "New ticket {{ticket.number}}: {{ticket.subject}}\n{{ticket.url}}"}` |

For Microsoft Teams, create a *Workflows* webhook and write the fields the workflow expects.

Failed webhooks are retried up to three times. Addresses in private networks are refused unless `TICKET_WEBHOOKS_ALLOW_PRIVATE=true` is set.

**Examples**

- *ACME tickets get high priority:* trigger *A ticket is created*, condition *Customer email matches `*@acme.example`*, actions *Set priority 2* and *Add tags vip*.
- *Warn before an SLA breach:* trigger *An SLA is due soon*, action *Send a mail* to `{{owner.email}}` with an escalation template.
- *Nobody touched it:* trigger *no activity for 24 hours*, condition *Priority is one of 1,2*, action *Send a mail* to the team lead.
- *Tell the new owner's team chat:* trigger *A ticket is changed*, condition *Changed is owner*, action *Call a webhook* with own content such as `{"text": "{{ticket.number}} is now with {{owner.name}}"}`.
- *Keep a record of deleted tickets:* trigger *A ticket is moved to the trash*, action *Send a mail* to an archive address with the subject `Deleted: {{ticket.number}} {{ticket.subject}}`.

## Placeholders

Placeholders are written in double braces, for example `{{ticket.number}}`. Where they work: signatures, footers, notification templates, event-rule mails and webhooks, queue mail headers, canned replies and macro notes.

| Placeholder | Value |
|---|---|
| `{{ticket.number}}` | Ticket number |
| `{{ticket.subject}}` | Ticket subject |
| `{{ticket.status}}` | Status |
| `{{ticket.priority}}` | Priority (1–5) |
| `{{ticket.priority_name}}` | Priority with its name |
| `{{ticket.type}}` | Ticket type |
| `{{ticket.source}}` | Source (Email, Phone …) |
| `{{ticket.created}}` | Created on (date and time) |
| `{{ticket.tags}}` | Tags |
| `{{ticket.url}}` | Link to the ticket (for staff) |
| `{{queue.name}}` | Queue |
| `{{customer.name}}`, `{{customer.email}}` | Customer |
| `{{owner.name}}`, `{{owner.email}}` | Owner (empty if unassigned) |
| `{{article.from}}`, `{{article.subject}}`, `{{article.text}}` | The mail that triggered the event |
| `{{agent.name}}`, `{{agent.email}}`, `{{agent.team}}`, `{{agent.phone}}` | The agent writing (answers, canned replies, macros only) |
| `{{request.name}}`, `{{request.email}}`, `{{request.topic}}`, `{{request.text}}`, `{{request.link}}`, `{{request.hours}}` | Web form confirmation mail only |
| `{{portal.link}}` | Ticket link without password (portal link text only) |
| `{{login.link}}`, `{{login.minutes}}` | Portal login mail only |
| `{{app.name}}` | Name of the helpdesk |
| `{{date}}`, `{{time}}` | Today's date, current time |
| `{{event}}` | The trigger, for example `ticket_created` (webhook content only) |

Known placeholders without a value in a given place (for example `{{agent.name}}` in an event-rule mail) become empty.
