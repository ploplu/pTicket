# Portal and appearance

## The public portal

The public portal is what visitors and customers see: a start page with a request form, the sign-in, ticket links and the customer's own requests. See the [agent guide](../agent/11-customers.md) for screenshots of the customer side.

![The public start page](../images/portal-landing.png)

Everything about it is in the **Customer portal** group of the administration menu: **Portal settings**, **Languages** and **Portal links**.

![Portal settings](../images/admin-portal.png)

**Portal settings** has four parts:

| Setting | Notes |
|---|---|
| **Default language** | The language of the start page, the portal and the mails to customers, for everyone who hasn't picked another one. The languages are added under [Languages](#languages). |
| **Use the visitor's browser language when the portal offers it** | On by default: someone whose browser is set to French sees the portal in French if you offer French, and the default language is only for the others. Off: everyone starts in the default language. Either way, a language picked from the portal's language menu wins and is remembered on the customer's account. |
| **Show the public start page** | When off, visitors go straight to the sign-in page and requests can only arrive by mail. |
| **Theme of the public pages** | For visitors and customers who did not choose a theme |
| **Topics on the request form** | The queues with *Offer on the public request form* switched on ([Queues](03-workflow.md#queue-settings)). The visitor's choice decides the queue. Without any, the form is hidden. |
| **Confirm the sender's email address first** | Recommended. Requests become tickets only after a click on a link mailed to the sender. Without it, anyone can raise tickets in someone else's name. The link works for a limited number of hours. |
| **Confirmation mail** | Built-in (in the visitor's language) or a template containing `{{request.link}}` |
| **Add a ticket link to answers sent to customers** | Answers contain a link that opens that ticket without a password |
| **Ticket links stay valid for (days)** | |
| **Portal link text below answers** | Built-in or a template containing `{{portal.link}}` (only its text is used) |
| **Portal login mail** | Built-in or a template containing `{{login.link}}`; sent when a customer asks for a login |

The request form is protected against bots and floods: very fast submissions are refused and each address can only send a few requests per hour.

Each queue offered on the portal must have a *Send answers from* mail account, otherwise answers to web requests are not possible; the page warns you.

### Spam protection (captcha)

An invisible check against spam robots. When a page with a checked form opens, the visitor's browser solves a small computing task in the background, and the form is sent with the answer. People see no puzzle; a robot has to spend computing time on every single form it sends. It runs on your helpdesk only, without outside services or cookies.

| Setting | Notes |
|---|---|
| **Check these forms** | The request form on the start page, the sign-in page (customers, agents and admins) and the *Forgot your password?* page. All three are on after installing or updating; untick a form to stop checking it. |
| **Strength** | *Low*, *Medium* (recommended) or *High*. More strength means more work for each robot and a longer wait on slow devices. On a normal PC even *High* takes about a second, and the check starts when the page opens, so it is usually finished before the form is filled in. |

Good to know:

- The browser needs **JavaScript**. Without it the form says so and cannot be sent.
- If the check isn't finished when someone clicks the button, the button shows *Checking…* for a moment, then the form is sent.
- Each answer works once and for 20 minutes. If a form is refused (*Your browser could not finish the automatic check …*), sending it again is enough.
- Not checked: **Sign in with Microsoft**, the **Thunderbird add-on** and the **REST API**. They have their own protection.

## Languages

The public portal (start page, request form, customer portal, sign-in and the mails customers get) can be offered in several languages. The staff side stays in English.

![Languages](../images/admin-languages.png)

- **Add a language** with its code (ISO 639-1, e.g. `fr`, `de`, `lb`, `pt_BR`) and its name in that language ("Français").
- **Translate** opens the texts side by side: English on the left, your translation on the right. Empty fields show in English. Keep words starting with a colon (`:name`, `:email`) unchanged; they are filled in automatically.
- Sections: *Start page & request form*, *Customer portal & emails*, *Sign in & account*, and *Topics & statuses* (queue names and descriptions offered on the portal, status names customers see, portal link labels).
- **Adjust texts** on English changes the wording of the original texts.
- **Make default** sets the default language, the same setting as **Default language** under [Portal settings](#the-public-portal).

Visitors pick a language in the top bar. Otherwise their browser's language is used if offered (unless switched off under Portal settings), else the default language.

## Portal links

Links shown in the portal header or footer, for example your website, privacy policy or imprint. Staff screens do not show them.

![Portal links](../images/admin-portal-links.png)

| Field | Notes |
|---|---|
| **Label** | In the portal's main language; translate it under Languages |
| **Address** | `https://…`, `mailto:…`, `tel:…` or a path on this site (`/…`) |
| **Where** | Header (top bar) or footer |
| **Open in a new tab**, **Order**, **Active** | |

## Themes

Eight themes are built in: Light, Dark, Ocean, Forest, Sunset, High Contrast, Solarized and Midnight Purple.

![Themes](../images/admin-themes.png)

- **Make default** sets the theme for everyone who has not picked one. Each person can choose their own under *Account → Appearance*.
- Built-in themes cannot be changed: **Copy** one to make your own.
- The list shows how many people chose each theme. Deleting a theme switches its users to the default.

![Creating a theme](../images/admin-themes-edit.png)

| Setting | Notes |
|---|---|
| **Colours** | Page background, cards, secondary surfaces, borders, text, secondary text, primary (links, buttons), text on primary, accent, danger, warning, success |
| **Corner radius (px)** | |
| **Font** | System, Humanist sans-serif, Serif, Rounded or Monospace |
| **Custom CSS** | Optional plain CSS rules (also inside `@media`/`@supports`). Not allowed: `url()`, `@import`, `@font-face`, other at-rules, backslash escapes and the `>` selector. Use `var(--primary)` etc. to stay in the theme. |

The **preview** updates while you change colours, radius and font. Colour pairs that are hard to read show a **contrast warning** with the measured ratio.

## Name and logo

Under **Settings → General**: the **System name** (top bar, mails, `{{app.name}}`) and the **Logo** (PNG or JPG, scaled down to at most 640 × 160 pixels). *Remove the logo* returns to the default logo.

### The browser tab icon

The small icon in the browser tab and in bookmarks (*favicon*) is made from the **logo** too: the logo on a transparent square, with white or empty margins cut away so the logo fills it. A new logo shows up in the tab at once; nothing has to be set up. A square logo works best here as well.

On **nginx**, `/favicon.ico` must be handed to the helpdesk: use the `location = /favicon.ico` line of `setup/nginx.conf.example` (configurations made from an older example serve an empty file there). Apache and IIS need no change.

### The app icon

People can install the helpdesk as an app on their phones ([agent guide, chapter 12](../agent/12-mobile-app.md)). The app takes its name from the **System name** and its icon from the **logo**: the helpdesk centres the logo on a square in the top-bar colour of the default theme (or the portal theme, if one is set). Nothing has to be set up.

- A logo that is much wider than high gets small on a square icon. If the icon matters to you, upload a logo that is roughly square or only a little wider than high.
- After a new logo or theme, the browsers fetch the new icon by themselves, but a phone may keep the old home-screen icon until the app is removed and added again.
- The colour of the phone's status bar follows each person's own theme.
