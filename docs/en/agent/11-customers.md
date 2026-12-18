# What customers see

Knowing the customer's side helps when you explain things on the phone.

## Mails

Customers get your answers by mail, from the queue's mail address, with the ticket number in the subject, for example `RE: Printer error [#20261026-0001]`. When they answer, their mail lands in the same ticket. Keep the number in the subject.

Depending on the queue, customers may also get an **automatic answer** when they open a ticket ("We received your request …").

## The public start page

If your admins enabled it, visitors find a start page with a request form at the helpdesk address. No account is needed.

![The public start page](../images/portal-landing.png)

1. The visitor enters name, email address and topic (each topic is a queue), and describes the request.
2. Usually they first get a mail with a confirmation link. Only after they click it does the request become a ticket (source **W**, web form). This stops people from opening tickets in somebody else's name.

## Ticket links

Answers can contain a link "View this request online". It opens that one ticket **without a password**: the customer sees the conversation (never your internal notes) and can add a message with attachments. The link expires after a number of days set by the admins; the link in the newest mail always works.

## The customer portal

From a ticket link, customers can ask for a login ("Email me a link") and choose a password. Signed in, they see **My requests**: all their tickets.

If your administrators switched off [password sign-in](../admin/02-people.md#password-sign-in) for customers, the portal offers no login: customers then use the links in your mails, one ticket at a time.

![A customer's list of requests](../images/portal-requests.png)

![A ticket as the customer sees it](../images/portal-ticket.png)

- Customers see the status names (translated into their language, if your admins set that up), your answers and their own messages.
- They **never see internal notes**, the owner, the queue, tags, priority or the history.
- In organizations with **shared tickets**, colleagues of the same company see and answer each other's tickets.
- The portal is available in the languages your admins enabled; customers pick one in the top bar.
- On a phone, customers can install the helpdesk as an app, just like you ([chapter 12](12-mobile-app.md)).
