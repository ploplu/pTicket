# Changelog

Every release gets a section, newest first. The version number in `VERSION` must match the newest one.

## 1.4.6 (2026-12-23)

- Documentation: the new **Sign-in** section of the administration (tabs Password, Microsoft 365, Active Directory / LDAP) with the password switches for staff and customers, what they change on the login page, for password resets, in the portal and in the Thunderbird add-on, and how the lockout protection works. New and updated screenshots; the security notes describe how the switches are enforced.

## 1.4.5 (2026-12-13)

- **Switch off sign-in with a helpdesk password.** New tab **Password** under Administration → People & access → **Sign-in**, with one switch for admins and agents and one for customers. Switched off, passwords stored in the helpdesk stop working on the login page and in the Thunderbird add-on, and no password reset links are sent; for customers the portal no longer offers to create a login. It applies to admins too. Directory accounts are not affected. Staff passwords can only be switched off while sign-in with Microsoft 365 or through the directory is on, and keep working if both are switched off later, so nobody gets locked out. When no password can be used at all, the login page shows only the Microsoft button.
- Administration: all sign-in methods are under one menu entry, **Sign-in**, with the tabs **Password**, **Microsoft 365** and **Active Directory / LDAP** (until now *Microsoft 365 sign-in* and *Active Directory / LDAP* were separate entries). The addresses of the pages are unchanged.
- Pre-filter: the hint under *Stop after this rule* names the rules it is meant for (rules that only classify the sender or add tags).

## 1.4.4 (2026-12-13)

- **Fix: an update from 1.4.2 to 1.4.3 could break installations set up from a package built before 1.4.0** (every page answered with error 500, the rollback included). Such installations have Composer autoloader files from another build than the GitHub releases, and the 1.4.3 update package replaced only one of the two files that belong together. Update packages now always carry all of Composer's autoloader files, and every build uses the same autoloader name (`autoloader-suffix` in `composer.json`), whichever machine it is built on.

## 1.4.3 (2026-12-13)

- **Event rules for changed and trashed tickets.** Two new triggers: **A ticket is changed** (status, queue, owner, type, SLA, priority, a field, the tags or the pending date) and **A ticket is moved to the trash**. They run once per save by staff or the API: on the ticket page, in a bulk edit, by a macro, or with the status chosen when answering. The new condition **Changed** (e.g. *Changed is status*, *Changed is one of owner, queue*) narrows a rule to some changes. Changes made by event rules or the pre-filter do not run them, so rules cannot set each other off. The standard webhook content now has `changed` for these triggers.

## 1.4.2 (2026-12-10)

- **Pre-filter rules with several conditions and several actions.** Under *When*, a rule has as many conditions as needed and says whether **all** of them must match or **any one** is enough. New match types **is not**, **does not match** and **does not contain** (with several recipients they hold when none of them matches; "does not contain" also holds when a header is missing). Under *Then*, one rule can do three things at once: **route the mail** (as usual, to one queue, or to the trash), **classify the sender** and **add tags**. Existing rules are converted on update and work as before.

## 1.4.1 (2026-12-08)

- Documentation: **updates from GitHub** in the system chapter (Check for updates, what is new, download, the daily check, git checkouts) and the *Version … is available* warning in the overview. The operations chapter describes the three ways to install (one-file installer, release package, git), the options of `php artisan ticket:update`, the settings `TICKET_GITHUB_REPO`, `TICKET_GITHUB_TOKEN` and `TICKET_UPDATE_CHECK`, and how to publish a release. `docs/shared-hosting.md`: fresh installation with `ticket-install.php`, updates downloaded from GitHub.
- Release workflow: the tag is checked out with plain git, because `actions/checkout` cannot fetch repositories with SHA-256 object names.

## 1.4.0 (2026-12-08)

- **Published on GitHub as pTicket** (https://github.com/ploplu/pticket, GPL-3.0). Every release carries a signed full package, a small signed update package from the previous release and a one-file installer, built by a GitHub workflow when a version tag is pushed.
- **Updates from GitHub.** Administration → Updates has **Check for updates**: it shows the newest release with its notes and downloads its package with one click (the small one when it fits the installed version). The package is then checked and installed like an uploaded one: signature of `release-key.pub`, backup, step-by-step install, automatic rollback. The scheduler checks once a day; the admin overview mentions a new version. Settings: `TICKET_GITHUB_REPO`, `TICKET_GITHUB_TOKEN` (private forks only), `TICKET_UPDATE_CHECK`.
- **`php artisan ticket:update` without a file** downloads and installs the newest release; `--check` only looks (exit code 10 = update available). In a git checkout it takes a backup, runs `git pull --ff-only`, `composer install` when `composer.lock` changed, and the migrations. `ticket:update <file>` and `--rollback` work as before.
- **One-file installer** `ticket-install.php` for shared hosting: upload it into an empty folder and open it in the browser. It checks PHP, downloads the newest release package, checks its signature and every file, unpacks it, writes `.env` with a new `APP_KEY` and an `.htaccess` that serves only `public/`, warns when the web server would serve `.env` anyway, deletes itself and opens the setup wizard.

## 1.3.7 (2026-11-17)

- **Spam protection (captcha)** for the request form on the start page, the sign-in page and the *Forgot your password?* page. It is invisible: when the page opens, the visitor's browser solves a small computing task in the background, and the form is sent with the answer. People see no puzzle; robots have to spend computing time on every form. It runs on the helpdesk only, without outside services or cookies, and needs JavaScript in the browser. **On for all three forms after the update**; choose the forms and the strength (low, medium, high) under Customer portal → Portal settings. Sign in with Microsoft, the Thunderbird add-on and the REST API are not affected.
- **New menu group "Customer portal"** in the administration, with **Portal settings**, **Languages** and **Portal links**. Portal settings is a new page with everything that used to be in the *Public portal* and *Customer portal* parts of Settings: the start page and request form, the confirmation mail, ticket links in answers, the portal mails, plus the captcha. Settings keeps the general, security and mail-routing settings. "Look & language" is now "Look", with Themes.
- **Default language of the portal** on Portal settings (the same setting as *Make default* under Languages), and a new option **Use the visitor's browser language when the portal offers it**. On by default, as before; switched off, everyone starts in the default language unless they pick another one.
- **The browser tab icon (favicon) is made from the logo**: the logo on a transparent square, with white or empty margins cut away. `/favicon.ico` used to be an empty file; it now gives the same icon. **nginx:** use the new `location = /favicon.ico` line from `setup/nginx.conf.example`, or the address keeps serving an empty file. Apache and IIS need no change.
- Documentation: the portal chapter (Portal settings with the default language, the browser language and the captcha; the browser tab icon), the settings section of the system chapter, the menu table of the overview, the captcha in getting started and in `docs/security.md`. New screenshot of Portal settings; updated: Settings and the administration overview.

## 1.3.6 (2026-11-17)

- **Images in mails keep their size.** In the ticket view, pictures in formatted mails are shown with the width and height the mail gives them. They used to get their height recalculated, which stretched or squashed pictures whose size was set in the mail (e.g. logos in signatures). Pictures wider than the message area are still made narrower.
- Documentation: **HTML code** for signatures in the automation chapter, **Show images** in the ticket-view chapter, both in `docs/security.md`. New screenshot of a mail with hidden images; the signature editor screenshot shows a signature made from HTML code.

## 1.3.5 (2026-11-17)

- **Signatures from HTML code.** The signature editor has a new **`</>`** button: paste HTML code (for example from a signature generator or Outlook's `.htm` signature file) and click **`</>`** again to see it formatted. Pasted code used to appear as text. Inline styles, tables, links and images are kept; `<style>` blocks, scripts and event attributes are removed when saving.
- The signature editor now shows formatted signatures as they look in the mail, with their colours, layout and `https://` logo. The page's security policy used to block inline styles and images from other websites there.
- **Show images** in the ticket view: a mail with images from other websites shows *Images from other websites are hidden …* with a **🖼 Show images** button, which loads them for that mail. They stay blocked otherwise, so senders can't see when a mail is read. Loaded images don't learn the helpdesk's address.
- Documentation: allowed Microsoft 365 groups in the people chapter, in the add-on section of the system chapter, in the getting-started and Thunderbird troubleshooting tables and in `docs/security.md`. The Microsoft 365 sign-in screenshot shows **Who may sign in**.

## 1.3.4 (2026-11-16)

- **Microsoft 365 sign-in: Who may sign in.** Sign-in with Microsoft can be limited to members of up to 20 Microsoft 365 / Entra ID groups (by Object ID; nested groups count), checked at every sign-in on the website and in the add-on. People in none of them get *Your Microsoft account is not a member of a group that may use the helpdesk.* If Microsoft can't be asked, the sign-in is refused. Without groups, every member of the organization with a helpdesk account may sign in. No extra Entra permission is needed (*User.Read*).

## 1.3.3 (2026-11-16)

- **Sign in with Microsoft 365.** Agents and admins can sign in with their Microsoft 365 work account: a **Sign in with Microsoft** button on the login page. Set it up under Administration → **Microsoft 365 sign-in** (Admin role only) with an app registration of your Entra ID tenant (tenant ID, client ID, client secret). Only existing staff accounts can sign in; the first sign-in links the account with the same email address to that Microsoft account, and afterwards only that Microsoft account signs in to it. Other tenants and guest accounts are refused. Microsoft's MFA replaces the helpdesk's two-step login for these sign-ins. Staff pages show whether an account is linked, with **Unlink**. Needs `php artisan migrate` (new column `users.microsoft_oid`).
- Thunderbird add-on 1.2.0 (installed add-ons update themselves): **Sign in with Microsoft** in the settings. The sign-in happens in the web browser; the browser page and the add-on show the same 4-digit number, so a sign-in link sent by someone else is noticed. The add-on picks up its sign-in by itself. REST API: `GET /api/v1/addon/config`, `POST /api/v1/addon/login/microsoft` and `/addon/login/microsoft/poll`.
- **Test SMTP** for mail accounts, next to *Test IMAP connection*: signs in to the SMTP server, and with an address (your own is filled in) sends a short test mail from the account's address. That also shows whether the server lets the account send from that address, e.g. *Send As* for a Microsoft 365 shared mailbox.
- Documentation: **Test SMTP** in the mail chapter and in `docs/mail.md`; **Microsoft 365 sign-in** (setup in Entra ID, linking, unlinking) in the people chapter; signing in with Microsoft in the getting-started and Thunderbird chapters, with new troubleshooting entries; Microsoft sign-in in `docs/security.md`. New screenshots: the login page, the Microsoft 365 sign-in settings and the add-on's Microsoft sign-in; updated: the mail account page.

## 1.3.2 (2026-11-15)

- **Customers: change the email address.** The customer page has an **Email** field. If the new address already belongs to another customer, the page offers to **merge** into that customer: tickets, messages and portal links move there and the duplicate is removed. Addresses of agents and admins are refused.
- **Customers: delete.** **Delete this customer** on the customer page, and **Delete…** in the **Change several customers** panel of the list (ticked customers or everyone matching the search, e.g. all spam senders). Their tickets are deleted too, with all messages and attachment files. The single delete asks first and names the number of tickets; the bulk delete shows a confirmation page with the number of customers and tickets and the list of customers. Deletes and merges are recorded in the audit log.
- Documentation: changing, merging and deleting customers in the people chapter. New screenshots: the customer list and page, the merge offer and the bulk delete confirmation.

## 1.3.1 (2026-11-15)

- **Microsoft 365 shared mailboxes** can be connected as mail accounts with OAuth. A user with Full Access and Send As on the shared mailbox signs in for it: leave the IMAP username empty and set the SMTP username to that user. Mail is fetched from the shared mailbox and answers are sent from its address. The mail account page explains this under OAuth.
- **Connect with provider** now pre-fills the Microsoft/Google sign-in with the SMTP username when one is set. It used to suggest the mailbox address, which a shared mailbox cannot sign in with.
- Documentation: shared mailboxes in the mail chapter and in `docs/mail.md`. New screenshot of the mail account page.

## 1.3.0 (2026-11-01)

- **Agents sign in to the Thunderbird add-on themselves.** The add-on settings now ask for the helpdesk e-mail (or directory username), the password and, with two-step verification, the code from the authenticator app or e-mail. Admins no longer create and hand out a key for each agent. The add-on gets its own key, shown under Administration → API keys as "Thunderbird (Windows)" and similar. The password is not stored in Thunderbird. The same rules as on the login page apply: lockout after wrong passwords, disabled accounts, maintenance mode; customers cannot sign in. Accounts that still have to set up two-step verification are sent to the website first.
- Thunderbird add-on 1.1.0 (installed add-ons update themselves): sign-in and **Sign out** in the settings. When a sign-in has ended, the add-on says so and offers its settings. Keys created by an admin keep working until they are revoked.
- **Account → Security** shows agents where the add-on is signed in, with **Sign out** for each, and a **Download add-on** button. Changing the password signs every add-on out.
- REST API: `POST /api/v1/addon/login`, `/addon/login/mfa`, `/addon/login/mfa/resend` and `/addon/logout`.
- Documentation: the Thunderbird chapter (signing in, new troubleshooting entries), the Security section of the account chapter, the admin section on the add-on; new and updated screenshots.

## 1.2.4 (2026-10-31)

- **📋 Canned replies** is always shown in the reply and forward editors, next to **📚 FAQ**. Without canned replies for the ticket's queue it says where admins create them (Administration → Canned replies). The button used to stay hidden until the first canned reply existed.

## 1.2.3 (2026-10-31)

- **FAQ articles in answers.** FAQ articles get a new checkbox, **May be sent to customers** (off for all existing articles). Agents can put marked articles into a reply or a forward with the new **📚 FAQ** button in the editor bar. The title and text are inserted at the cursor and can be edited before sending. Drafts and internal articles never appear there. Marked articles show a "for customers" badge.
- The editor bar keeps **Canned replies** and **FAQ** together when the space gets tight.
- The stylesheet and script are loaded with their file date, so browsers always use the current version after an update.
- Fixed: the FAQ article breadcrumb showed "FAQ › › category"; FAQ badges stretched across the whole list entry.
- Documentation: FAQ articles in the answering and FAQ chapters, the Thunderbird "create ticket" window, new and updated screenshots.

## 1.2.2 (2026-10-31)

- Thunderbird add-on 1.0.1 (installed add-ons update themselves):
  - **Helpdesk: create ticket** in the right-click menu now opens a small window that shows the result, with links to the tickets. It used to report through a desktop notification, which Windows often doesn't show.
  - The e-mail panel shows sender names that are written in encoded form (e.g. `=?utf-8?B?…?=`) as plain text.
- Incoming mail: sender names whose encoded form is split into several pieces no longer get a stray space ("Lëtzebue rger"). Customers stored with a still-encoded name get the decoded name with their next mail.

## 1.2.1 (2026-10-31)

- Fixed: on Administration → API keys ("Acts as") and when editing a group, people's account type showed as a code such as `admin.types.admin` instead of Admin or Agent.
- Documentation: screenshots for the Thunderbird chapter, and a new screenshot of Administration → API keys with the Thunderbird add-on card.

## 1.2.0 (2026-10-31)

- **Thunderbird add-on.** Agents can work in Thunderbird 128 or newer:
  - a Helpdesk space opens the helpdesk in a Thunderbird tab;
  - one click turns an e-mail into a ticket or adds it to an existing one, attachments included;
  - the e-mail panel shows the ticket the mail belongs to and the sender's open tickets.

  Admins download the add-on and create a key for each agent under Administration → API keys. Installed add-ons update themselves from the helpdesk.
- **The helpdesk as an app on phones.** It can be installed to the home screen on Android and iPhone/iPad. The icon is made from the logo, and a "No connection" page appears when the network is gone. Pages and tickets are never stored on the phone.
- **Phone layout.** The top bar keeps only the main buttons; FAQ, Help, Administration and Sign out move into a **⋯** menu.
- **REST API:**
  - `POST /api/v1/mail/import` takes a raw e-mail (.eml) and files it as a new ticket or onto a given ticket. The pre-filter never trashes such mails, and a mail that is already in the helpdesk returns 409.
  - `GET /api/v1/me` describes the key: its user, permissions and queues.
  - `GET /api/v1/tickets` accepts `message_id=` to find the ticket an e-mail belongs to.
  - Tickets carry `web_url`, their address in the web interface.
- Documentation: new agent chapters "The helpdesk on your phone" and "The helpdesk in Thunderbird", plus admin sections on both.

## 1.1.0 (2026-10-28)

- **Webhooks with your own content.** A webhook action can send its own text or JSON with placeholders instead of the standard ticket data, for example a message to Slack, Microsoft Teams, Discord or Mattermost. In JSON content, placeholder values are escaped, so ticket data cannot break the JSON. Content that is not valid JSON is refused when saving.
- **"Operator" is now called "Agent"** everywhere in the interface and the documentation. The built-in Operator role is renamed to Agent, unless you had already renamed it. Permissions and existing accounts don't change.
- **SQLite path:** a relative `DB_DATABASE` now means the same file for the website, `artisan` and the cron job, whatever folder they start in. This fixes *Database file at path [...] does not exist* from the cron job on shared hosting.
- Documentation: webhook examples, updated screenshots, a troubleshooting entry for the SQLite path.

## 1.0.0 (2026-10-27)

- First numbered release. From this version on, updates are installed under Administration → Updates.
