# Getting started

## Signing in

Open the helpdesk address in your browser. If your organisation shows the public start page, click **Sign in** at the top right.

![The sign-in page](../images/agent-login.png)

- Enter your **email address** and **password**. If your company uses Active Directory / LDAP sign-in, you can also use your company **username** and directory password.
- **Keep me signed in** keeps you signed in on this browser.
- **Forgot your password?** sends you a link to choose a new password. Directory accounts change their password in the company directory instead.
- **Sign in with Microsoft** (if your administrator switched it on): sign in with your Microsoft 365 work account on Microsoft's page, then you are back in the helpdesk. No helpdesk password and no helpdesk code are needed; Microsoft asks for its own verification if your company requires it. Your helpdesk account must use the same email address as your Microsoft account.
- Your administrator can switch off sign-in with a helpdesk password. Then the sign-in page says *Sign-in with a password is switched off for this account*: use **Sign in with Microsoft** or your company account. If only Microsoft is left, the page shows just that button.

The sign-in page checks in the background that you are not a spam robot. You see nothing of it, but your browser needs JavaScript. If the check is still running when you click **Sign in**, the button says *Checking…* for a moment.

Your administrator creates your account. You get either a password from them or, better, a mail with a link to choose your own.

Passwords need at least 12 characters with upper- and lowercase letters and a digit.

### Two-step verification (MFA)

Two-step verification is on for most accounts. At your first sign-in you choose how to get your codes:

- **Authenticator app (recommended):** scan the QR code with Microsoft Authenticator, Google Authenticator, 1Password, Aegis or a similar app, then type the 6-digit code it shows.
- **Email codes:** a 6-digit code is mailed to you each time you sign in from a new browser. It is valid for 10 minutes.

After a successful check, the helpdesk remembers your browser for a number of days (7 by default), so you are not asked every time. Under [Account → Security](10-account.md#security) you see the remembered browsers and can forget them.

Lost your phone? Ask an administrator to **reset MFA** for you; you set it up again at the next sign-in.

### When you cannot sign in

| Message | What it means |
|---|---|
| *This account has been disabled.* | An administrator deactivated your account. |
| *The system is in maintenance mode.* | Only administrators can sign in right now. Try again later. |
| *Access from your location is not permitted.* | The country filter blocks your network. Ask an administrator. |
| *Your browser could not finish the automatic check against spam robots.* | Click **Sign in** again; if it keeps failing, reload the page. Make sure JavaScript is on. |
| *Your directory account is not a member of a group that may use the helpdesk.* | Directory sign-in: you are not in an allowed directory group. |
| *There is no agent or admin account for this Microsoft account here.* | Microsoft sign-in: no helpdesk account has your Microsoft account's email address. Ask an administrator to create it, or to correct the address. |
| *Your Microsoft account is not a member of a group that may use the helpdesk.* | Microsoft sign-in is limited to certain Microsoft 365 groups, and you are in none of them. Ask an administrator to add you to the right group. |
| *This helpdesk account is linked to a different Microsoft account.* | Your helpdesk account was first used with another Microsoft account. An administrator can unlink it. |
| *Guest accounts of your organization cannot sign in.* | Sign in with your own company account, not a guest account. |
| *The sign-in took too long or was started in another browser.* | Click **Sign in with Microsoft** again and finish within a few minutes, in the same browser. |

## The screen

![The dashboard with the top bar and the sidebar](../images/agent-dashboard.png)

**Top bar**

| Element | Purpose |
|---|---|
| Logo and name | Back to the dashboard |
| **+ New ticket** | Record a phone call or create a ticket by hand ([chapter 7](07-new-tickets.md)) |
| **FAQ** | The internal knowledge base ([chapter 9](09-faq.md)) |
| ❓ **Help** | This guide, inside the helpdesk (see [Help](#help) below) |
| 🔔 Bell | Your notifications; the red number counts the unread ones ([chapter 8](08-notifications.md)) |
| **Administration** | Only shown if you have an administration permission |
| Your name | Your account settings ([chapter 10](10-account.md)) |
| **Sign out** | Ends your session |

**Sidebar**

- **Dashboard**
- **Tickets:** *All tickets*, *My tickets* (you are the owner) and *Unassigned*
- **Queues:** every queue you work in, with sub-queues indented

The grey number next to each entry counts its **active** tickets (New, Open and Paused).

On a phone or small tablet the sidebar is hidden behind the **☰ Menu** button, and **FAQ**, **Help**, **Administration** and **Sign out** move into the **⋯** menu at the right of the top bar. Every page works on mobile devices, and you can install the helpdesk as an app on your phone: see [The helpdesk on your phone](12-mobile-app.md).

## Which tickets you see

You see the tickets of the queues your **groups** are mapped to, including their sub-queues. Admins and roles with the permission *All queues* see every queue. If a queue is missing in your sidebar, ask an administrator to add your group to it.

What you may do (answer, delete, export, …) depends on your **role**. See the table in the [administrator guide](../admin/02-people.md#roles) if you want to know more.

## Help

Click **❓ Help** in the top bar to read this guide inside the helpdesk.

![This guide under Help](../images/agent-help.png)

- The **sidebar** lists the chapters. People who may open the administration also see the administrator guide and the technical references.
- Long chapters start with **On this page**, a list of their sections.
- Links between chapters open the right page and section. Point at a heading and click the **#** next to it to get a link to that section, for example to send to a colleague.
- **Search the documentation** finds the chapters that contain all your words. Each result names the section and shows the words highlighted; click it to jump there.

**← Back to the dashboard** at the top of the sidebar returns to your tickets.
