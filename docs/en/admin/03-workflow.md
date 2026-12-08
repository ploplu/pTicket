# Workflow

## Queues

Queues are where tickets live. A queue can contain sub-queues, to any depth.

![The queue tree](../images/admin-queues.png)

The tree shows for each queue its icon, badges (*top level*, number of sub-queues, *Portal* when offered on the request form, 🔔 when alerts are on), its groups, signature and sending address, and the number of tickets (in the queue / including sub-queues).

- **Add queue** creates a top-level queue; **+ Sub-queue** creates one inside.
- **Reorder or move** by dragging the ⠿ handle: drop on the upper or lower edge of another queue to place it before or after, in the middle to make it a sub-queue. With the keyboard: focus the handle, then arrow up/down to reorder, left to move out of the parent, right to move into the queue above.
- **Tickets** opens the ticket list of the queue.
- **Delete** only works for an empty queue; its sub-queues move up one level, its custom fields are removed. The last queue cannot be deleted.

Group chips with a dashed border are inherited: groups of a parent queue can also work in all its sub-queues.

### Queue settings

![Editing a queue](../images/admin-queues-edit.png)

| Setting | Notes |
|---|---|
| **Name**, **Icon** | The icon is an emoji or up to 8 characters, shown in the sidebar |
| **Parent queue**, **Order** | Position in the tree |
| **Signature** | Default signature of answers in this queue (agents can pick another one per answer). Sub-queues have their own setting. |
| **Send answers from** | The mail account whose address, footer and SMTP server answers use. **Set this on every queue.** Without it, a ticket can only be answered from the account it arrived on, and tickets created by hand, phone or API cannot be answered at all. |
| **Description** | What belongs in this queue. Shown to customers on the request form. |
| **Alert on new tickets** | Mails the members of groups marked *Alerts* when a ticket arrives |
| **Alert template** | *Built-in alert* or a [notification template](06-automation.md#notification-templates) |
| **SLA** | New tickets (and tickets moved here, unless their SLA was chosen by hand) get this SLA. Changing it updates the unsolved tickets that follow the queue. |
| **Automatic answer to customers** | A template sent to the customer when they open a ticket by mail or web form, from the queue's sending account, with the ticket number in the subject. Never sent to automatic mail or non-human senders, nor more than 3 times an hour to the same address. |
| **Offer on the public request form** | The queue becomes a topic visitors can choose ([portal](08-portal-appearance.md#the-public-portal)) |
| **Custom e-mail headers** | Extra headers for every mail the queue and its sub-queues send, one `Name: value` per line, for example `X-Department: Support`. Values may use placeholders. Sub-queues inherit them; a header with the same name replaces the inherited one. Address, threading and content headers cannot be set. |
| **Groups** | Which groups work here (**Access**) and get new-ticket mails (**Alerts**) |

## Statuses

Statuses are what agents choose. Each belongs to one of five fixed **states**, which decide the rules.

![Statuses](../images/admin-statuses.png)

| State | Behaviour |
|---|---|
| **New** | Not worked on yet. The first answer moves it to Open. |
| **Open** | Being worked on. SLA clocks run. |
| **Paused** | Waiting. SLA clocks stop. Can have a pending date. |
| **Closed** | Done. Can be reopened (to Open) or deleted. Customer mail reopens it. |
| **Deleted** | Final. Never reopened; new mail creates a new ticket. |

The built-in statuses (New, Open, Paused, Closed, Deleted) cannot be deleted or switched off, but you can rename and recolour them. Add your own, for example *Waiting for customer* (Paused) or *Solved* (Closed).

![Editing a status](../images/admin-statuses-edit.png)

| Field | Notes |
|---|---|
| **Name**, **Colour** | As agents and (translated) customers see it |
| **State** | One of the five above; built-in statuses keep theirs |
| **API name** | Used by event rules and the REST API |
| **Comment** | What the status means. Agents see it as a tooltip and below the status on a ticket. |
| **At the pending date** | For paused statuses: *Reopens and reminds the owner*, *Closes by itself*, or *Nothing (no date)*. Agents then set a *Pending until* date on the ticket. |
| **Active** | Inactive statuses cannot be chosen any more; tickets that have one keep it. |
| **Order** | Position in the lists |

Deleting a status moves its tickets to another status with the same state.

## Ticket types

Types say what kind of ticket it is: Incident, Problem, Request, Task, Unclassified (built in), or your own.

![Ticket types](../images/admin-types.png)

- Exactly one type is the **default** for new tickets. The default cannot be deleted.
- **API name** is used by event rules and the API.
- Inactive types cannot be chosen any more; tickets keep them.
- Deleting a type gives its tickets the default type.

## SLAs

An SLA sets how long a ticket may wait, in **hours**:

| Clock | Measures |
|---|---|
| **First response** | From creation until the first answer to the customer |
| **Next update** | While open: from the last answer (or the end of a pause) until the next one |
| **Solution** | From creation until the ticket is closed |

![SLAs](../images/admin-slas.png)

![Editing an SLA](../images/admin-slas-edit.png)

- Leave a field empty to not measure that clock.
- **Business hours:** choose a calendar so only opening hours count (holidays excluded), or *Around the clock (24/7)*.
- **Comment:** for staff, for example who the agreement is with. Shown on tickets with this SLA.
- Time in a **paused** status never counts.

Queues give their tickets an SLA; agents can choose another one on a ticket. A clock is **due soon** in the last quarter of its time. [Event rules](06-automation.md#event-rules) can react to *SLA due soon* and *SLA breached*, for example by mailing the owner.

## Business hours

Calendars define opening hours and holidays for SLAs.

![Business hours](../images/admin-calendars.png)

![Editing a calendar](../images/admin-calendars-edit.png)

- **Timezone** of the calendar.
- **Opening hours:** up to two time ranges per day, for example 08:00–12:00 and 13:00–17:00. Leave a day empty when closed; 24:00 means midnight.
- **Holidays**, one per line:
  - `2026-12-24 Christmas Eve`: one date
  - `12-25 Christmas Day`: every year
  - `easter+1 Easter Monday`: counted from Easter Sunday (Ascension: `easter+39`, Whit Monday: `easter+50`)
  - Lines starting with `#` are ignored.

The list shows the next holidays so you can check your entries. Deleting a calendar makes its SLAs count around the clock.
