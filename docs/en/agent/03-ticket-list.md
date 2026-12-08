# The ticket list

Click **All tickets**, **My tickets**, **Unassigned** or a queue in the sidebar to open the ticket list with that filter.

![The ticket list](../images/agent-ticket-list.png)

## Reading the list

Each row is one ticket. Which columns appear is set by your administrators. Common ones:

| Column | Shows |
|---|---|
| **Number** | The ticket number |
| **Subject** | Click it to open the ticket |
| **Customer** | Name of the person who wrote |
| **Queue** | Where the ticket lives; click the name to open the list of that queue |
| **Status** | A coloured badge; hover over it to read what the status means |
| **Owner** | Who is responsible, or *Unassigned* |
| **Age** | Time since the ticket was created |
| **Last activity** | Time since the last mail, answer, note or change |
| **Source** | E = email, P = phone, M = manual, A = API, W = web form |
| **SLA** | The state of the most urgent SLA clock |

A **red** bar on the left marks priority 1 (Critical), an **orange** bar priority 2 (High).

## Filters, search and sorting

The toolbar above the list:

- **Search** finds tickets by number (also old numbers after a renumbering), subject, customer name or email, organization name and tag.
- **Show** limits the list by state: *Active* (New, Open, Paused, the default), *New*, *Closed*, *Deleted* or *All*.
- **All tags** shows only tickets with one tag. Clicking a tag anywhere in the helpdesk does the same.
- **Sort**: *Last activity* (default), *Newest*, *Oldest*, *Priority* or *Number*.
- **Apply** runs the search. The drop-down lists apply immediately.

The sidebar filter (all, mine, unassigned or one queue) stays active while you search, so you can search inside a queue.

### Sorting by a column

Click a column header to sort the list by that column; click it again to reverse the order. The sorted column shows **▲** (ascending) or **▼** (descending).

- The first click sorts text columns A to Z. **Number**, **Created** and **Last activity** start with the newest, **Age** with the oldest ticket, **Priority** with Critical.
- **Status** follows the order of the statuses set by your administrators.
- Custom field columns can be sorted too. Only the **SLA** column cannot.
- Filter, state, search and tag stay as they are, and **Export** uses the same order.
- While the list is sorted by a column, the **Sort** menu shows that column, for example *Queue ▲*.

On a phone the column headers are hidden; use the **Sort** menu there.

> Tip: bookmark a filtered list. The address contains all filter values.

## Changing several tickets at once

Tick the box in front of one or more tickets (or the box in the header row to select the whole page). The **Change selected** panel opens above the list.

![Bulk changes on three selected tickets](../images/agent-ticket-list-bulk.png)

1. Pick the new values. Fields left on **— unchanged —** keep each ticket's current value.
   - **Status**, **Owner** (or *— unassign —*), **Queue**, **Priority**
   - **Custom field** and **Value**: set one custom field on all selected tickets
   - **Add tags** / **Remove tag**
2. Click **Apply**.

The helpdesk tells you how many tickets were updated. Tickets you are not allowed to change (another queue, a forbidden status change) are skipped and counted separately.

### Running a macro on selected tickets

In the same panel, under **Macros**, choose a macro and click **Run on selected**. It is applied to each selected ticket in turn. See [Macros](06-ticket-tools.md#macros).

## Exporting the list

**Export** (top right, if your role allows it) downloads all tickets that match the current filters and search, not only the visible page, with the list's columns.

![The export menu](../images/agent-ticket-list-export.png)

| Format | Use |
|---|---|
| **PDF** | Printing or sending a report (up to 1000 tickets) |
| **CSV (spreadsheet)** | Opening in Excel or LibreOffice (up to 5000 tickets) |
| **Text** | A plain text table (up to 5000 tickets) |

If more tickets match, the export says so; narrow the filters to export the rest. Every export is recorded in the audit log.
