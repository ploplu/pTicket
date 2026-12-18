# The helpdesk in Thunderbird

If you read your mail in **Thunderbird**, the helpdesk add-on lets you work on tickets without leaving it:

- The **Helpdesk space** opens the whole helpdesk in a Thunderbird tab, with everything you can do in the browser.
- Any e-mail in your own mailbox can be turned into a **new ticket** or **added to an existing ticket** with a click, attachments included.
- For the e-mail you are reading, you see **which ticket it belongs to** and the sender's **open tickets**.

You need Thunderbird 128 or newer and your helpdesk account. You sign in to the add-on yourself, with the same e-mail (or username) and password as on the website, or with **Sign in with Microsoft** if your helpdesk offers it. If your administrator switched off sign-in with a helpdesk password, only Microsoft (or your company account) works.

## Installing the add-on

1. Download the add-on file `helpdesk-….xpi`: on the website under your name → **Security** → **Download add-on** ([chapter 10](10-account.md#security)). Your administrator can also send it to you.
2. In Thunderbird open **☰ → Add-ons and Themes**, click the **gear** icon and choose **Install Add-on From File…**. Select the downloaded file and confirm with **Add**.
3. The add-on's settings open (otherwise: Add-ons and Themes → **Helpdesk** → **Options**):
   - **Helpdesk address** is already filled in.
   - **Open tickets in:** *a Thunderbird tab* or *the default web browser*.
   - Under **Account**, enter your **e-mail or username** and your **password**.

   ![The add-on settings before signing in](../images/agent-thunderbird-settings.png)

4. Click **Sign in**. The first time, Thunderbird asks whether the add-on may contact the helpdesk: allow it.
5. If you use two-step verification, the add-on asks for your **code**: from your authenticator app, or the one the helpdesk just e-mailed you (**Send a new code** sends another). Click **Confirm**.

**With your Microsoft account** (if your helpdesk shows **Sign in with Microsoft** below the password):

1. Click **Sign in with Microsoft**. The first time, allow the add-on to contact the helpdesk. Your web browser opens a helpdesk page, and the add-on shows a **4-digit number**.

   ![The add-on waiting for the sign-in in the browser](../images/agent-thunderbird-microsoft.png)

2. Check that the browser page shows **the same number**, then click **Continue with Microsoft** and sign in with your work account.

   ![The browser page with the same number](../images/agent-thunderbird-microsoft-browser.png)

3. The browser says the add-on is signed in. Close the page: the add-on notices by itself within a few seconds.

Only continue in the browser if you clicked the button in Thunderbird yourself and the numbers match. A page like this that you did not start (for example from a link someone sent you) would sign in *their* add-on with your account: close it.

The settings now show **Signed in as** *your name* and how many queues you can work in.

![The add-on settings after signing in](../images/agent-thunderbird-signed-in.png)

Good to know:

- **Your password isn't stored in Thunderbird.** The add-on gets its own sign-in, which stays valid until you sign out. You don't have to sign in again when Thunderbird restarts.
- **Sign out** in the add-on settings ends that sign-in. You can also end it on the website under **Security** ([chapter 10](10-account.md#security)), for example for a PC you no longer have. When you **change your password**, every add-on is signed out.
- Two-step verification is set up on the website. If your account still has to set it up, the add-on asks you to sign in on the website once first.
- While you are signed in, the helpdesk address can't be changed. Sign out first.

The add-on updates itself when your helpdesk gets a new version of it.

## The Helpdesk space

After installing, a **Helpdesk** icon appears in the spaces bar on the far left of Thunderbird, under Mail, Address Book and Calendar. Click it to open the helpdesk in a tab.

- It is the normal helpdesk ([chapter 1](01-getting-started.md) onwards): ticket list, answering, macros, merging, the FAQ, notifications … all work as in the browser.
- **Sign in once** in this tab, with your usual password and two-step verification. Tick **Keep me signed in** so you don't have to sign in every time Thunderbird starts.
- The space has its own sign-in, separate from the add-on settings. Signing out of the browser or the add-on doesn't sign you out here, and the other way round.

## Working with an e-mail

Open an e-mail and click the **Helpdesk** button in the message toolbar (above the message, next to Reply and Forward). A panel opens:

![The Helpdesk panel for an e-mail: create a ticket, search a ticket to add the e-mail to, and the sender's open tickets](../images/agent-thunderbird-popup.png)

| Part | What it does |
|---|---|
| **This e-mail is in** | Shown when the e-mail is already part of a ticket, for example a customer mail that was fetched by the helpdesk or an answer sent from it. Click the ticket to open it. |
| **Create ticket** | Choose a queue (or leave *Default queue*) and click **Create**. The e-mail becomes a new ticket, with the sender as the customer. |
| **Add to ticket** | Type a ticket number, part of the subject or the customer's name, click **Search**, then **Add** next to the right ticket. The e-mail is added to that ticket's conversation. |
| **Open tickets of this sender** | The sender's tickets that are not closed. Click one to open it. |
| **Open helpdesk** | Opens the ticket list. |

![The panel for an e-mail that is already part of a ticket](../images/agent-thunderbird-known.png)

The e-mail is sent to the helpdesk **exactly as you received it**: sender, recipients, text, formatting and attachments. In the ticket it looks like any mail the helpdesk fetched itself. The helpdesk's usual rules apply to it, for example notifications and the customer's auto-reply.

Good to know:

- **No answer is sent for you.** Creating a ticket or adding a mail to one doesn't answer the customer: answer in the ticket as usual ([chapter 5](05-answering.md)). If your admins set up an automatic confirmation for the queue, a **new** ticket sends it, as with any incoming mail: the customer then learns the ticket number.
- **The original stays in your mailbox.** Move or delete it yourself if you like.
- **No duplicates.** If the e-mail is already in the helpdesk, the panel says **Already in the helpdesk (ticket …)** and nothing is added twice.
- **Replies find their ticket.** If the subject already carries a ticket number, or the e-mail answers a mail of a ticket, **Create** adds it to that ticket instead of starting a new one. To choose the ticket yourself, use **Add to ticket**.
- **The spam filter doesn't trash it.** Mails you hand over yourself are never moved to the trash by the helpdesk's pre-filter, even if they look like spam.
- **Your queues only.** You can create tickets only in your own queues, and add mails only to tickets you may change.

## Several e-mails at once

Select one or more e-mails in the message list and right-click:

- **Helpdesk: create ticket** opens a small window and turns each selected e-mail into a ticket (or adds it to the ticket it belongs to). The window then shows the result, for example *Ticket 20261031-0031 created.*, or how many were created, added, already there or failed. Click a ticket to open it, or **Close**.
- **Helpdesk: add to ticket…** opens the same window with a search: search for the ticket and click **Add**. All selected e-mails are added to that ticket, and the window shows the result.

![The "Create ticket" window after turning an e-mail into a ticket](../images/agent-thunderbird-create.png)

![The "Add to ticket" window for three selected e-mails](../images/agent-thunderbird-pick.png)

## When it does not work

| Message or problem | What to do |
|---|---|
| **Sign in to the helpdesk in the add-on settings** | Open the settings (Add-ons and Themes → Helpdesk → Options) and sign in. |
| **You are signed out of the helpdesk** | The sign-in was ended: on the website, by an administrator, or because you changed your password. Sign in again in the add-on settings. |
| **These credentials do not match our records** | Wrong e-mail, username or password. Use the same ones as on the website. After several tries you have to wait a minute. |
| **Your account needs two-step verification** | Sign in on the website once and set it up, then sign in to the add-on again. |
| **That code is not valid** | Enter the current code; codes from the authenticator app change every 30 seconds. If you take longer than 10 minutes, the add-on starts over with the password. |
| **Sign-in with Microsoft is not enabled on this helpdesk** | Your helpdesk doesn't offer it. Sign in with your e-mail and password. |
| **The sign-in with Microsoft took too long** | Finish the browser part within 10 minutes. Click **Sign in with Microsoft** again. |
| The browser page says **This sign-in link has expired or was already used** | Start again from the add-on; each link works once. |
| **There is no agent or admin account for this Microsoft account here** or **… not a member of a group that may use the helpdesk** | See [Getting started](01-getting-started.md#when-you-cannot-sign-in). |
| **Cannot reach …** | Check that you are on the office network or VPN. If it still fails, Thunderbird doesn't trust the helpdesk's certificate yet: ask your IT team. |
| *This sign-in may only read tickets* | The add-on still uses an older key from your administrator that may only read tickets. Sign out and sign in with your account. |
| **The e-mail was not imported: … sent from a helpdesk address** | The mail came from one of the helpdesk's own mailboxes. Such mails are never imported, so they can't cause mail loops. |
| The **Helpdesk** button is missing above the message | Check under Add-ons and Themes that the Helpdesk add-on is switched on. The button only appears while an e-mail is displayed. |
| The Helpdesk space asks you to sign in every time | Tick **Keep me signed in** when signing in in the space. |
