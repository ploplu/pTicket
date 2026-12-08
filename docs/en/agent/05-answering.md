# Answering, notes and forwarding

Below the conversation of every ticket is a box with three tabs: **Reply**, **Internal note** and **Forward**.

> If a red message says that replies and forwards are not possible, the ticket's queue has no mail account to send from. Internal notes still work. Ask an administrator to set the queue's *Send answers from* account.

## Replying to the customer

![The reply form](../images/agent-ticket-reply.png)

1. **To** is filled in with the customer's address. Separate several addresses with commas.
   - **+ Sender** adds the customer's address again (useful after you changed the field).
   - **+ Queue team** adds the members of the queue's groups.
   - **Cc / Bcc** shows the copy fields.
2. **Subject** starts as "RE: *ticket subject*". The ticket number tag, for example `[#20261026-0001]`, is added when the mail is sent, so the customer's answer finds its way back to this ticket.
3. Write your message in the editor (see [The editor](#the-editor)).
4. **Signature**: preselected with the queue's signature, marked *(queue default)*. Pick another one or **No signature** for this answer only.
5. **Quote the previous message** adds the last mail below your answer.
6. **Attach files** if needed.
7. **Then set status** (optional) changes the status after sending, for example to *Closed* or a paused status. *— keep —* leaves it.
8. Click **Send**.

The answer appears in the conversation with *Sending…*, then *Sent*. If it fails, the message shows the reason and a **Retry sending** button.

What happens automatically:

- The first answer to a **new** ticket opens it, records the **first response** for the SLA, and makes you the **owner** if the ticket had none.
- Every answer restarts the SLA's **next update** clock.
- If enabled by your admins, the mail contains a link that lets the customer see the ticket online ([chapter 11](11-customers.md)).
- The mail account's **footer** is added below the signature.

## Internal notes

Notes are for colleagues: customers never see them.

![The internal note form](../images/agent-ticket-note.png)

1. Write the note.
2. To alert colleagues, open **@ Notify colleagues** and tick their names. They are named at the top of the note, get a notification, and **follow** the ticket from then on.
3. Attach files if needed and click **Add note**.

Notes start in plain text; switch to *Formatted* if you want.

## Forwarding

**Forward** sends a message of the ticket, with its attachments, to somebody else, for example a supplier.

![The forward form](../images/agent-ticket-forward.png)

1. Enter **To** (and optionally **Cc**).
2. Under **Message to forward**, pick the mail (the latest one is preselected).
3. Optionally write a comment above it and choose a **Signature**.
4. Click **Forward**.

Answers to the forwarded mail come back into the same ticket.

## The editor

The editor has two modes, chosen with the radio buttons:

- **Formatted** (HTML): the toolbar offers **bold**, *italic*, underline, bulleted and numbered lists, quote, link and *clear formatting*. You can paste formatted text from other programs.
- **Plain text**: no formatting; what you type is what is sent.

Switching from formatted to plain text removes the formatting.

### Canned replies

Canned replies are texts your admins prepared, such as greetings or instructions. They are filled in for the current ticket and for you (customer name, your name …).

![The canned replies picker](../images/agent-ticket-canned.png)

There are two ways to insert one:

- Click **📋 Canned replies**, type to search, then click the text.
- Type `::` followed by the keyword and a space or Tab, for example `::hello` + space.

Canned replies can be limited to certain queues, so the list differs between tickets.

### FAQ articles

Some answers are already written down in the [FAQ](09-faq.md): how to reset a password, set up the VPN, and so on. Articles marked **May be sent to customers** can be put into a reply or a forward:

![The FAQ picker in the answer editor](../images/agent-ticket-faq.png)

1. Click where the article should go in your text.
2. Click **📚 FAQ** in the editor bar, type to search (title, category and keywords), then click the article.
3. The article is inserted: its title in bold, then its text with the formatting. In **Plain text** mode it is inserted without formatting.
4. Adapt it to the customer if needed, then send the answer as usual.

Only published articles marked **May be sent to customers** are listed. Internal articles never appear here. If the list is empty, nobody has marked an article yet: ask whoever writes the FAQ. The button is shown to everyone who may read the FAQ.

## Signatures

Signatures are managed by your admins and set per queue. They can contain your name, team and phone number from your [profile](10-account.md#profile), so keep it up to date. Formatted signatures (with a logo, bold text or links) appear formatted in formatted answers and as plain text in plain-text answers.

## Attachments

Use **Attach files** to add up to 20 files. The maximum size per file is set by your administrators. Attachments of incoming mails are listed below the mail; click to download.
