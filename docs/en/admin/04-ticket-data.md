# Ticket data

## Custom fields

Custom fields add your own properties to tickets, for example an asset number or a contract level.

![Custom fields](../images/admin-fields.png)

![Editing a custom field](../images/admin-fields-edit.png)

| Setting | Notes |
|---|---|
| **Label** | What agents see |
| **Key** | Lowercase letters, digits and `_`, starting with a letter. Used by the REST API. |
| **Type** | *Text*, *Long text*, *Number*, *Date*, *Choice list* (enter the **Choices**, one per line) or *Yes/no* |
| **Applies to** | *All queues*, or one queue. A field bound to a queue also applies to its sub-queues. |
| **Required** | Agents must fill it in when saving the ticket's properties |
| **Active**, **Order** | Inactive fields are hidden |

Agents edit the fields in the ticket's **Properties** panel and can set them in bulk. Changes appear in the ticket history. Fields can also be shown as [list columns](#list-columns). Deleting a field deletes its stored values.

## Tags

Agents create tags simply by typing a new name on a ticket. This page tidies them up.

![Tags](../images/admin-tags.png)

- **Rename** or **recolour** a tag.
- **Merge:** rename a tag to the name of another one; the two become one.
- **Delete:** removes the tag from all tickets.

Each tag shows how many tickets carry it. Pre-filter rules, event rules and macros can add tags automatically.

## List columns

Choose the columns of the ticket list for all staff, and their order.

![List columns](../images/admin-columns.png)

- Tick the columns to show. The subject is always shown.
- Reorder by dragging the ⠿ handle, with the arrow buttons, or by focusing the handle and pressing arrow up/down.
- Custom fields can be columns too (up to 10). Agents only see field columns of queues they work in.
- **Back to default** restores the standard set. **Open the ticket list** shows the result.

The same columns are used by the [export](../agent/03-ticket-list.md#exporting-the-list).

## Ticket numbers

![Ticket number format](../images/admin-numbers.png)

Build the number format from pieces:

| Piece | Example |
|---|---|
| `{year}` | 2026 |
| `{yy}` | 26 |
| `{month}` | 10 |
| `{day}` | 27 |
| `{number}` | the running number (required, exactly once) |

Between the pieces you may type letters, digits and `- . _ /`, for example `HD-{year}-{number}`.

- **Digits of the running number:** padded with zeros (4 gives `0007`); larger numbers simply get longer.
- The running number **restarts** every day, month or year depending on the date pieces used (with `{year}{month}{day}` it restarts daily; with no date piece it never restarts).
- **Example** shows what the next number looks like.

**Save and renumber** renumbers all existing tickets, oldest first. Nothing is lost: replies to mails with an old number still reach their ticket, and searching for an old number finds it.
