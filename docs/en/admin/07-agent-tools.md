# Agent tools

## Canned replies

Canned replies are ready-made texts agents insert in answers, notes and forwards, with the 📋 button or by typing `::keyword` followed by a space or Tab.

![Canned replies](../images/admin-text-modules.png)

![Editing a canned reply](../images/admin-text-modules-edit.png)

| Field | Notes |
|---|---|
| **Name** | Shown in the picker |
| **Keyword** | Typed as `::keyword`. Letters, digits, `-` and `_`; unique. |
| **Text** | Plain text. Placeholders such as `{{customer.name}}` and `{{agent.name}}` are filled in for the ticket and the agent writing. |
| **Queue** | *All queues*, or only tickets in one queue and its sub-queues |
| **Active** | |

## Macros

A macro applies several changes with one click: on a ticket (⚡ Macros) or on tickets selected in the list.

![Macros](../images/admin-macros.png)

![Editing a macro](../images/admin-macros-edit.png)

| Field | Notes |
|---|---|
| **Name**, **Icon** | As agents see it in the menu |
| **What it does** | Status, owner (a person or *the agent who runs it*), queue, priority, type, tags to add, and an internal note (placeholders are filled in). Fields left on *unchanged* keep the ticket's value. At least one change is required. |
| **Order**, **Active** | |

Macros respect the agent's permissions: a macro cannot move a ticket into a queue the agent may not use, for example.

Ideas: *Solved – close* (status Closed, note "Closed by {{agent.name}}"), *Take it* (owner = the agent who runs it, status Open), *Escalate to IT* (queue, priority 2, tag `escalated`).

## The FAQ

The internal FAQ is managed by everyone with the `faq:write` permission, directly in the FAQ (not in the administration): **New article**, **Edit**, **Delete** and **FAQ → Categories**.

![FAQ categories](../images/admin-faq-categories.png)

Categories have a name, an icon and an order. Deleting a category keeps its articles, without category. See the [agent guide](../agent/09-faq.md) for writing articles.

Who may read the FAQ is set by the `faq:read` permission (on for agents by default). Customers never browse it. Articles ticked **May be sent to customers** can be inserted into answers by everyone with `faq:read` ([agent guide, chapter 5](../agent/05-answering.md#faq-articles)). The tick is off by default, so the FAQ stays internal until writers mark articles.
