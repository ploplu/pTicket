# Ticket tools

## Macros

A macro applies several changes with one click, for example "Solved – close" (status Closed plus a note) or "Escalate to IT" (queue, priority and a tag). Your admins define the macros.

![The macro menu on a ticket](../images/agent-ticket-macros.png)

- **On one ticket:** click **⚡ Macros** in the ticket header and pick a macro.
- **On several tickets:** select them in the ticket list and use **Run on selected** in the *Change selected* panel ([chapter 3](03-ticket-list.md#running-a-macro-on-selected-tickets)).

A macro can change the status, owner (also "the agent who runs it"), queue, priority and type, add tags and add an internal note. Fields the macro does not set stay as they are. The ticket history shows *Macro* with the macro's name.

## Related tickets

See [Related tickets](04-ticket-view.md#related-tickets) in chapter 4.

## Merging tickets

When a customer writes twice about the same thing, merge one ticket into the other.

![The merge dialog](../images/agent-ticket-merge.png)

1. Open the ticket that should **disappear** (usually the newer one).
2. Click **⤵ Merge…**.
3. Type at least 3 characters of the other ticket's number or subject and pick it from the suggestions. Only tickets you can merge into are offered: not deleted ones and not tickets that were merged themselves.
4. Click **Merge** and confirm.

What happens:

- All mails, notes and attachments move to the target ticket, keeping their dates, so the conversation stays in order.
- Tags, related tickets and custom field values the target does not have are carried over.
- The merged ticket is closed and shows a banner *This ticket was merged into …* with a link.
- Later mails to the old ticket number arrive in the target ticket.

**Merging cannot be undone.**

## Splitting a message off

Sometimes a customer answers with a new, unrelated question. Click **⑂ Split** on that message to move it (with its attachments) into a **new ticket**. Both tickets are linked as related. A ticket's only message cannot be split off.

## Deleting a ticket

**🗑 Delete ticket** (only with the delete permission) sets the status *Deleted*. Deleting is final: a deleted ticket cannot be reopened, and a new mail about it creates a new ticket. Use *Closed* for tickets that are simply done.

Deleted tickets stay visible under **Show: Deleted** in the ticket list.
