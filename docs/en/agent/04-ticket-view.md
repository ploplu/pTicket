# Working on a ticket

Click a ticket's subject in the list to open it.

![A ticket](../images/agent-ticket.png)

## The header

The top of the page shows:

- **Number**, **source** (E = email, P = phone, M = manual, A = API, W = web form), **type** and creation date
- The **subject**
- The **status** badge, a ⏰ *until …* note if the ticket waits for a pending date, the **customer** with their email address and **organization** (🏢), and the ticket's **tags**

The buttons on the right:

| Button | Purpose |
|---|---|
| **☆ Follow / ★ Following** | Get notified about answers and notes on this ticket ([chapter 8](08-notifications.md)) |
| **⚡ Macros** | Apply a macro to this ticket ([chapter 6](06-ticket-tools.md#macros)) |
| **⤵ Merge…** | Merge this ticket into another ([chapter 6](06-ticket-tools.md#merging-tickets)) |
| **🗑 Delete ticket** | Only with the delete permission ([chapter 6](06-ticket-tools.md#deleting-a-ticket)) |

## The conversation

The left column lists everything that happened, oldest first:

| Kind | Colour | What it is |
|---|---|---|
| **Email** | grey | A mail from the customer (or anybody else who wrote to the ticket) |
| **Answer** | blue | A reply or forward sent from the helpdesk. *Sending…*, *Sent* or *Sending failed* shows its state |
| **Internal note** | orange | Text for colleagues only |
| **Phone call** | grey | A ticket recorded from a phone call |
| **🤖 Automatic answer** | blue | The automatic confirmation sent to the customer, if the queue has one |

Formatted (HTML) mails are shown in a protected frame: scripts never run, and images from other websites are blocked (images embedded in the mail itself are shown). This protects you against tracking pixels and harmful content. Attachments are listed below each message; click one to download it.

If a mail contains images from other websites, for example a company logo in a signature, a bar above it says *Images from other websites are hidden …*. Click **🖼 Show images** to load them for that mail. The sender's server can then see that the mail was opened, so do this only for mails you trust. The choice isn't remembered: the next time you open the ticket the images are hidden again.

![A customer mail with its logo hidden and the Show images button](../images/agent-ticket-images.png)

If an answer could not be sent, it shows **Sending failed** with the reason, and a **Retry sending** button.

**⑂ Split** on a message moves it into a new ticket, see [Splitting](06-ticket-tools.md#splitting-a-message-off).

Below the conversation is the box for [answers, notes and forwards](05-answering.md).

## The side panel

![The full ticket page with the side panel](../images/agent-ticket-properties.png)

### SLA

If the ticket has an SLA, a panel shows up to three clocks:

| Clock | Runs |
|---|---|
| **First response** | From creation until the first answer to the customer |
| **Next update** | While the ticket is open: from the last answer until the next one |
| **Solution** | From creation until the ticket is closed |

Each clock shows its state: **Met**, *x h left*, **due soon** (last quarter of its time), **overdue** or **missed**, and its due time. Time in a paused status does not count. If the SLA uses business hours, nights, weekends and holidays do not count either.

### Properties

Change any of these and click **Save changes**:

| Field | Notes |
|---|---|
| **Status** | See [Statuses](#statuses) below. Hover over the status list to see each status's explanation. |
| **Pending until** | Only for paused statuses. See [Waiting for something](#waiting-for-something-pending). |
| **Owner** | Only people who can work in this queue are listed. The new owner is notified. |
| **Queue** | Moves the ticket. If you move it to a queue you cannot see, it disappears from your view. |
| **Type** | Incident, Problem, Request, Task … as defined by your admins |
| **Tags** | Type a tag and press Enter or comma. New names create new tags. Click × on a tag to remove it. |
| **Priority** | 1 – Critical to 5 – Very low. 3 – Normal is the default. |
| **SLA** | *From the queue* (default), *No SLA*, or a specific SLA |
| **Custom fields** | Extra fields your admins defined for all queues or for this queue. Fields marked * are required. |

### Statuses

Every status belongs to one of five fixed states:

| State | Meaning |
|---|---|
| **New** | Nobody has worked on it yet |
| **Open** | Somebody is working on it |
| **Paused** | Waiting for something (the customer, a delivery, a date) |
| **Closed** | Done. A closed ticket can be reopened. |
| **Deleted** | Thrown away. **Deleting is final**: a deleted ticket can never be reopened. |

Your admins may have added more statuses, for example *Waiting for customer* (a paused status). The first answer to a new ticket sets it to Open automatically and makes you the owner if nobody owns it yet.

A customer answer on a closed or paused ticket reopens it. A mail to a deleted ticket creates a new ticket.

### Waiting for something (pending)

When you choose a paused status, the **Pending until** field appears. Choose a date and time (empty means the same time tomorrow). Depending on the status, at that time the ticket either:

- **reopens and reminds the owner** (you get a notification), or
- **closes by itself**, or
- just waits (statuses without a date).

Any answer from the customer reopens the ticket earlier. The ⏰ note next to the status turns red once the date has passed.

### Related tickets

Link tickets that belong together, for example two reports of the same problem. Type at least 3 characters of a ticket number or subject in **Ticket number**, pick the ticket from the suggestions and click **Link**. The link appears on both tickets. ✕ removes it.

![Related tickets with the autocomplete](../images/agent-ticket-related.png)

### History

**History** lists every change: status, owner, queue, priority, type, tags, fields, SLA, answers, forwards, notes, macros, merges, links and splits, with time and person.

![The history of a ticket](../images/agent-ticket-history.png)

The history starts when a ticket is first opened, assigned or moved. A ticket that goes straight from New to Closed or Deleted (for example spam) keeps no history.
