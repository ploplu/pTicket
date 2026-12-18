# People and access

Who can sign in, what they may do, and which tickets they see:

- An **admin or agent** has one **role** (what they may do) and belongs to **groups** (which queues they see).
- A **customer** is created automatically from incoming mail and can use the customer portal.

## Admins and agents

**People & access → Admins & agents** lists staff accounts in two tabs, *Admins* and *Agents*, with role, groups, MFA state and last sign-in.

![The list of admins and agents](../images/admin-staff.png)

Click **Add admin** / **Add agent** or a name to edit:

![Editing an agent](../images/admin-staff-edit.png)

| Field | Notes |
|---|---|
| **Display name**, **Email** | The email is the sign-in name. It must not belong to another account (also not a customer). |
| **Team**, **Phone number** | Used in signatures (`{{agent.team}}`, `{{agent.phone}}`). Staff can change them in their own profile. |
| **Role** | What the person may do (see [Roles](#roles)). Only admins can give the Admin role. |
| **Avatar** | Gravatar (from the email address) or initials |
| **Active** | Inactive accounts are signed out and cannot sign in. Their tickets and history stay. |
| **Groups** | Which queues the person works in |
| **Require two-factor authentication** | Recommended and on by default |
| **Remember a verified browser for (days)** | After MFA, skip MFA on that browser for this many days. 0 = always ask. |
| **New password** | Optional. Better: tick **Email a link to set the password** when creating the account, so the person chooses it. |

**Account actions** (for existing accounts):

- **Email a password link:** sends a link to choose a new password.
- **Reset MFA:** for someone who lost their phone. They set up MFA again at the next sign-in, and remembered browsers are forgotten.

Safety rules: you cannot remove your own admin rights or deactivate yourself, and the last active admin cannot be demoted.

Accounts created through [directory sign-in](#active-directory--ldap) show a *Directory* badge; their password, role and groups come from the directory.

With [Microsoft 365 sign-in](#microsoft-365-sign-in) switched on, the account page also shows whether the account is linked to a Microsoft account, with **Unlink**. Staff who only sign in with Microsoft need no helpdesk password; to stop staff passwords altogether, see [Password sign-in](#password-sign-in).

## Groups

A group is a team. Its members work in every queue mapped to the group, including sub-queues.

![Groups](../images/admin-groups.png)

![Editing a group](../images/admin-groups-edit.png)

For each queue, tick:

- **Access:** members see and work the queue.
- **Alerts:** members get a mail about every new ticket in the queue, if the queue has *Alert on new tickets* on.

Admins (and roles with *All queues*) always see every queue. Deleting a group removes its members' access to its queues.

## Roles

A role is a set of permissions. Every admin and agent has exactly one role; customers have the Customer role.

![Roles](../images/admin-roles.png)

![Editing a role's permissions](../images/admin-roles-edit.png)

The three built-in roles cannot be deleted:

| Role | Permissions |
|---|---|
| **Admin** | Always every permission, so nobody can lock the administration out. Only the name and access to the audit log (`audit:read`, off by default) can be changed. |
| **Agent** | Starts with ticket read, create, write, delete and export, and FAQ read |
| **Customer** | See and answer their own tickets in the portal |

Create more roles with **New role**, for example *Team lead* (agent permissions plus *Canned replies* and *Macros*) or *Read only*. You can only grant permissions you have yourself.

| Area | Permission | Allows |
|---|---|---|
| Tickets | `ticket:read` | See the ticket list and tickets in their queues |
| | `ticket:create` | Create tickets |
| | `ticket:write` | Answer, add notes and change tickets (also in bulk) |
| | `ticket:delete` | Delete tickets (final) |
| | `ticket:export` | Export the ticket list |
| | `queue:all` | All queues, whatever the groups say |
| Audit | `audit:read` | Read the audit log |
| FAQ | `faq:read`, `faq:write` | Read / write the internal FAQ |
| Administration | `staff:write`, `group:write`, `role:write`, `customer:write`, `organization:write`, `queue:write`, `status:write`, `type:write`, `field:write`, `tag:write`, `column:write`, `number:write`, `sla:write`, `calendar:write`, `signature:write`, `mail:write`, `prefilter:write`, `rule:write`, `template:write`, `setting:write`, `theme:write`, `language:write`, `link:write`, `textmodule:write`, `macro:write`, `apikey:write`, `backup:write`, `database:write`, `update:write`, `log:read` | One administration section each |
| Portal | `portal:read`, `portal:reply` | Customers: see / answer their own tickets |

`staff:write` manages agents but never admin accounts. The *Sign-in* section (password, Microsoft 365, Active Directory / LDAP) is reserved for the Admin role.

A role still assigned to people cannot be deleted; give them another role first.

## Customers

Customers are created automatically the first time they write (or when an agent creates a ticket for them).

![Customers, with two ticked and the Change several customers panel open](../images/admin-customers.png)

Search by name or email and filter by classification. Edit a customer to change:

| Field | Notes |
|---|---|
| **Email** | Mail from this address goes to this customer, and they sign in to the portal with it. See *Changing the address* below. |
| **Classification** | *Human*, *Non-human (system mail)*, *Newsletter* or *Spam*. It steers how their future mail is routed (see [Settings → Mail routing](09-system.md#mail-routing)). No automatic mails go to non-humans. |
| **Organization** | Set automatically from the mail domain; can be changed |
| **Active** | Inactive customers cannot sign in and their ticket links stop working. Their mail is still received. |
| **Two-step login** | Applies when they sign in with a password (see [Password sign-in](#password-sign-in) to switch customer passwords off) |

![Editing a customer](../images/admin-customers-edit.png)

**Change several customers:** tick one or more customers in the list. The **Change several customers** panel appears above the list as soon as a customer is ticked, and hides again when none is. Set the *classification*, *Account* active/inactive or *Two-step login* on/off, choose *The ticked customers* or *All … customers matching this search* (across all pages of the list), and click **Apply**. Fields left on *— unchanged —* keep each customer's value.

**Changing the address:** enter the new address and click **Save**. Mail that still arrives from the old address creates a new customer. An address that belongs to an agent or admin is refused.

If the address already belongs to another customer, nothing is saved yet. Instead, a warning names that customer and how many tickets each one has, with a **Merge into …** button. Merging moves this customer's tickets, messages and portal links to the other customer and removes this one; the other customer keeps their own name, organization and settings. Use it for duplicates, e.g. someone who wrote from a private and a work address.

![The merge offer when the address is already used](../images/admin-customers-merge.png)

**Deleting customers:** deleting a customer also deletes **all their tickets**, with every message and attachment. This cannot be undone. To keep a ticket, assign it to another customer first, or merge the customer instead of deleting it.

- One customer: **Delete this customer** at the bottom of their page. The confirmation says how many tickets go with them.
- Several customers: tick them (or choose *All … customers matching this search*, e.g. all customers classified as *Spam*) and click **Delete…** in the **Change several customers** panel. A confirmation page shows how many customers and tickets will be deleted and lists the customers; nothing is deleted until you click **Delete permanently** there.

![Confirming a bulk delete](../images/admin-customers-delete.png)

Agents and admins cannot be deleted here. Every delete and merge is recorded in the [audit log](09-system.md#audit-log). If a deleted customer writes again, they are created anew.

## Organizations

Organizations group customers of the same company.

![Organizations](../images/admin-organizations.png)

![Editing an organization](../images/admin-organizations-edit.png)

| Field | Notes |
|---|---|
| **Name** | |
| **Mail domains** | One per line or comma-separated, e.g. `acme.lu`. Customers with an address in these domains join automatically, also existing ones when you save. Sub-domains need their own line. A domain belongs to one organization only. |
| **Colleagues see each other's tickets** | Customers of the organization see and answer all its tickets in the portal (signed in with a password). |
| **Note** | For staff only |

Agents see the organization (🏢) on each ticket and can search for it in the ticket list. Deleting an organization keeps its customers.

## Sign-in

**People & access → Sign-in** decides how people sign in. Only the **Admin** role can open it. Its three tabs:

- **[Password](#password-sign-in):** whether staff and customers may sign in with a password stored in the helpdesk.
- **[Microsoft 365](#microsoft-365-sign-in):** *Sign in with Microsoft* for agents and admins.
- **[Active Directory / LDAP](#active-directory--ldap):** sign-in with company accounts from your directory.

### Password sign-in

![The Password tab of the sign-in settings](../images/admin-sign-in.png)

| Setting | Notes |
|---|---|
| **Admins and agents may sign in with a helpdesk password** | Untick to let staff sign in only with Microsoft 365 or through the directory. |
| **Customers may sign in with a helpdesk password** | Untick to let customers reach their tickets only through the links in the helpdesk's mails. |

Both are ticked after installing or updating. When a switch is off, for the people it covers:

- **Their helpdesk password stops working** on the sign-in page and in the [Thunderbird add-on](09-system.md#the-thunderbird-add-on). They see *Sign-in with a password is switched off for this account.* A wrong password still gets the usual error.
- **No password links are sent:** *Forgot your password?* answers as always but sends nothing, and links sent earlier no longer let them choose a password.
- **Customers:** the portal no longer offers to create a login and no longer shows *Sign in*. Customers keep reaching their tickets through the links in the helpdesk's mails.
- **People who are already signed in stay signed in**, and add-ons that are already signed in keep working. To lock someone out at once, deactivate their account.
- **Directory accounts are not affected:** the directory checks their password, so they keep signing in with the form.

The staff switch applies to **admins too**. To keep you from locking everyone out:

- It can only be unticked while [Microsoft 365](#microsoft-365-sign-in) or [directory](#active-directory--ldap) sign-in is on. Before unticking it, sign in once with Microsoft (or your directory account) yourself.
- If both are switched off later, staff passwords work again until one of them is back on. The page then shows a warning.

When no password can be used at all (both switches off, Microsoft on, the directory off), the sign-in page shows only **Sign in with Microsoft**.

Every change is recorded in the [audit log](09-system.md#audit-log) (`settings.local_login`); refused sign-ins as `auth.local_disabled`.
### Active Directory / LDAP

Staff can sign in with their company account (tab **Active Directory / LDAP**).

![Directory sign-in settings](../images/admin-directory.png)

How it works: someone without a helpdesk account signs in with their directory username (or email) and password. If they are a member of one of the listed directory groups, an account is created automatically. **Their role and helpdesk groups follow the directory at every sign-in**; whoever leaves the groups can no longer sign in. Existing local accounts keep their own password (see [Password sign-in](#password-sign-in) to switch those off).

| Setting | Notes |
|---|---|
| **Allow sign-in through the directory** | Master switch. Switching it off stops directory accounts from signing in. |
| **Directory** | *Active Directory* or *Other LDAP*; fills in typical attribute names and the port |
| **Server**, **Port**, **Encryption** | LDAPS (636) or StartTLS (389) recommended. The server certificate is always verified. |
| **Base DN** | Where to search for people and groups |
| **Service account DN / password** | A read-only account to find people and read their groups; empty for an anonymous bind |
| **Filter for people**, **Username / Email / Display name attribute** | Usually left as filled in |
| **Groups allowed to sign in** | Full DNs of directory groups, each with a **role** and **helpdesk groups**. With several matching groups, the first in the list decides the role; helpdesk groups add up. Nested groups count on Active Directory. |

**Test the connection** checks the saved settings. With a username and password it also tries that sign-in and shows the matching groups, without creating an account.

> The PHP `ldap` extension must be enabled on the server. The page tells you if it is missing.

### Microsoft 365 sign-in

Agents and admins can sign in with their **Microsoft 365 work account** (tab **Microsoft 365**): with **Sign in with Microsoft** on the login page, and in the [Thunderbird add-on](../agent/13-thunderbird.md).

![Microsoft 365 sign-in settings](../images/admin-microsoft.png)

How it works:

- **Only existing accounts.** Create the agent or admin first ([Admins and agents](#admins-and-agents)). Nobody gets an account just by signing in with Microsoft, and customers cannot use it.
- **The first sign-in links the accounts.** The Microsoft account's email address (its mail address, otherwise its user name) must match the helpdesk account's email. From then on only that Microsoft account signs in to it, even if an email address changes later.
- **Only your organization.** People of other Microsoft 365 tenants and guest accounts in yours are refused.
- **Optionally only certain groups.** With groups under *Who may sign in*, only their members can sign in with Microsoft (see below).
- **Microsoft's MFA applies.** The helpdesk's own two-step login is not asked after a Microsoft sign-in; use Microsoft Entra (security defaults or Conditional Access) to require MFA.
- Accounts keep their helpdesk password, if they have one, and can still sign in with it, unless [password sign-in](#password-sign-in) is switched off for staff.

#### Setting it up

1. In the **Microsoft Entra admin center**, open **App registrations → New registration**. Name it e.g. *Helpdesk*, choose *Accounts in this organizational directory only*.
2. Add a **Redirect URI** of type **Web**: the address shown on this page, `https://<your helpdesk>/login/microsoft/callback`.
3. Under **Certificates & secrets**, create a **client secret** and copy its **value**.
4. On this page, enter the **Directory (tenant) ID** and **Application (client) ID** from the app's *Overview*, and the **client secret value**. Tick **Allow sign-in with Microsoft** and save.

The default API permission *User.Read* (Microsoft Graph) is enough. The client secret is stored encrypted and never shown again; leave the field empty to keep it.

> Client secrets expire (at most after two years). Before that, create a new one in Entra ID and paste it here, or nobody can sign in with Microsoft.

#### Who may sign in: Microsoft 365 groups

To let only some people of your organization sign in with Microsoft, list Microsoft Entra ID groups under **Who may sign in**:

- **Group Object ID:** in the Entra admin center under **Groups → All groups**, open the group; the *Object ID* is on its *Overview*. Security groups and Microsoft 365 groups both work.
- **Name (for you):** any label, e.g. the group's name. It is not checked.

Up to 20 groups. Two empty rows are always offered; save to get more. Empty all rows to let every member of your organization sign in again (still only with an existing helpdesk account). Below the rows, the page says which of the two applies.

How the check works:

- A person must be a member of **at least one** of the groups. Members of a group that is itself a member of a listed group (nested groups) count too.
- It is checked at **every** Microsoft sign-in, on the login page and in the Thunderbird add-on, and before an account is linked. Whoever is removed from the groups can no longer sign in with Microsoft, also if their account was linked before. They see *Your Microsoft account is not a member of a group that may use the helpdesk.*
- If Microsoft cannot be asked about the groups, the sign-in is refused.
- No extra permission is needed in Entra ID: *User.Read* is enough. Groups with **hidden membership** only count for their own members as Microsoft reports them; avoid them here.

> The groups are checked when someone signs in, not afterwards. A browser session that is already signed in stays signed in until it ends, and a Thunderbird add-on keeps its sign-in until it is signed out. To lock someone out at once, deactivate their account ([Admins and agents](#admins-and-agents)): that also stops their add-on. To stop only the add-on, **Revoke** its key under [API keys](09-system.md#the-thunderbird-add-on). The groups only apply to *Sign in with Microsoft*: an account that also has a helpdesk password can still sign in with it, unless [password sign-in](#password-sign-in) is switched off for staff.

The staff page of an agent or admin shows whether the account is **linked to a Microsoft account**. **Unlink** removes the link, e.g. after their Microsoft account was recreated; the next Microsoft sign-in with the account's email links it again.

Sign-ins, links, refusals and unlinks are recorded in the [audit log](09-system.md#audit-log).
