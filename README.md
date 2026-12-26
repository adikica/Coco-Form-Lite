# Coco Form Lite

Lightweight WordPress form builder: you write the questions (or the form's HTML), the plugin
handles nonces, spam, validation, uploads, email and entry storage.

Requires PHP 8.3+ and WordPress 6.2+. Embed with the block «Coco Form» or
`[coco_form id="123"]`. License: GPL-2.0-or-later.

## Install

1. On GitHub: *Code -> Download ZIP*. Unpack it, rename the folder to `coco-form-lite` (a later version
   then replaces this one) and put it in `wp-content/plugins/`, or zip that folder and use
   *Plugins -> Add New -> Upload Plugin*.
2. Activate it, open *Coco Form Lite -> Add New*, write your questions, save.
3. Add the block «Coco Form» to a page. Send yourself a message: WordPress sends the email, so a
   site without working email needs an SMTP plugin. Every message is also under *Entries*.

`tests/` and `tools/` are for developers and are not in the ZIP. The tests delete all entries: only
for a throw-away site.

---

## Layout

```text
coco-form-lite.php        Bootstrap, autoloader, activation/upgrade routine
uninstall.php             Opt-in data removal on delete
includes/
  Settings.php            Typed accessor + defaults for the option blob
  Security.php            IP resolution, honeypot, signed timestamp, rate limit, upload hardening
  Validator.php           Parses the form HTML into a field contract and enforces it server-side
  Uploads.php             Upload intake, protected storage, authenticated download endpoint
  Submit.php              AJAX endpoint: gates -> validate -> store -> mail; send_stored() mails a stored entry
  SpamFolder.php          Messages a spam rule stopped: status, reasons, «Not spam», the summary mail
  SubmitRejected.php      The exception a refused submission throws (code + visitor message)
  FallbackPost.php        The same submission as a plain POST to the page, when admin-ajax.php is blocked
  Shortcode.php           Front-end rendering, pop-up, asset registration, form cache
  Retention.php           Pruning cron, orphan-file cleanup, GDPR export/erase
  PostTypes.php           Registers coco_form and coco_form_entry
  AdminMenu.php           Menu, form list, duplicate, import/export, the HTML allow-list
  FormEditor.php          The form screen: fields, look, preview, test email
  SettingsPage.php        The settings screen; SpamTools.php answers «Try a message»
  Look.php                Styles and values of the site and of a form, and their controls
  Phrases.php             Finds a «Forbidden words» line in a text
  AiCheck.php             The AI spam check: what is asked, what its answer means, the pause when it fails
  Mails.php               The looks of the emails and the reply to the visitor; MailEditor.php shows them in the form
  FreeText.php            What a visitor wrote freely, apart from choices and from who they are
  AiClient.php            One question to one of five AI services, over HTTPS
  Suggestions.php         New «Forbidden words» out of the spam a site got
  Language.php            What visitors read, in their language; languages/visitors/<code>.php
  Block.php               The block «Coco Form»
  AdminEntries.php        Entries: Inbox, Email failed, Spam, Trash; detail view, bulk actions, CSV/Excel/print export
assets/js/coco-form.js    Front-end controller
assets/css/               coco-form-minimal, coco-form-modern, coco-popup (visitors); the rest is admin
templates/mail-template.html  Notification email
```

## Workflow

1. **Create a form** under *Coco Form Lite -> Add New*: write the questions, set recipients,
   subject, success message and redirect. Tick *Active*.
2. **Embed** with the block «Coco Form» or `[coco_form id="ID"]`.
3. **Submit** posts to `admin-ajax.php` and passes through, in order: nonce ->
   honeypot -> signed timestamp -> rate limit -> field validation -> spam rules (address,
   words, name, links) -> duplicate check -> reCAPTCHA -> a text judged spam in the last
   7 days -> AI check (if on) -> uploads -> store -> mail. When that AJAX call is
   blocked, the browser sends the same form as a plain POST to the page itself (see
   «Changed in 1.3.0»).
4. **Entries** are listed under *Coco Form Lite -> Entries*, with per-entry detail
   and CSV / Excel / print export. A message stopped by a spam rule is under *Spam*:
   «Not spam» moves it to the inbox and emails it.

## Writing the form HTML

Only form markup is allowed (`wp_kses` allow-list in `AdminMenu::allowed_form_html()`
— filterable via `cfl_allowed_form_html`). Give every field a `name`, and use a
`<label for="…">` so the server-side error messages can name the field the way the
visitor sees it.

The plugin injects the honeypot, the signed timestamp and the submit button
wrapper. Do not add your own `_cfl_*` fields.

Native HTML5 attributes are the contract: `required`, `type="email"`, `minlength`, `maxlength`,
`min`/`max`, and a `<select>`'s option list are all re-checked on the server, so a
direct POST to `admin-ajax.php` cannot bypass them.

## Settings

| Section | What it holds |
| --- | --- |
| Protection | Forbidden words, links allowed, bot-style names, temporary email addresses, limits per IP address, the Spam folder's summary and lifetime, «Try a message». |
| reCAPTCHA | Google's v3 keys and the score threshold. Empty keys switch it off; the other checks still run. |
| AI | A last look at each message by an AI service, off by default. See «AI spam check». |
| Look | Style None, Minimal or Modern and its values, messages next to the field. A form can differ. |
| Texts | The plugin's own sentences to visitors, per language. |
| Files | Largest file, allowed kinds, protected uploads. |
| Privacy | IP addresses, deleting old entries, what happens to the data when the plugin is deleted. |
| Technical | Sending without AJAX, proxy header, strict fields. |

### A note on `Protect uploaded files`

On by default. Uploads land in a random per-submission directory that denies
direct HTTP access, and the notification email links to
`admin-post.php?action=cfl_file&…`, which requires a logged-in administrator.

Turn it off only if recipients who are not WordPress administrators need to open
attachments from the email — then anyone holding the URL can download the file.
Ticking *Attach uploads to the notification email* on the form is usually the
better answer.

## Hooks

| Hook | Type | Signature |
| --- | --- | --- |
| `cfl_before_render` | action | `$form_id, $form_data` |
| `cfl_before_submit` | action | `$form_id, $fields` |
| `cfl_pre_submit_check` | filter | `$gate, $form_id, $fields` — return a `WP_Error` to reject |
| `cfl_after_submit` | action | `$form_id, $entry_id, $sent` |
| `cfl_held_as_spam` | action | `$form_id, $entry_id, $reason` — a message went to the Spam folder; the two submit actions do not run for it until «Not spam» |
| `cfl_replies_per_hour` | filter | `int $most` — emails to visitors from the whole site in one hour (30) |
| `cfl_email_body` | filter | `$html, $form_id, $fields` |
| `cfl_email_subject` | filter | `$subject, $form_id, $fields` |
| `cfl_email_template_paths` | filter | `string[] $paths` |
| `cfl_allowed_form_html` | filter | `array $tags` |
| `cfl_language` | filter | `array $data, $code` — name, send button, ready lists and sentences of a language |
| `cfl_recaptcha_threshold` | filter | `float $threshold, $form_id` |
| `cfl_ai_check` | filter | `bool $ask, $form_id` — `false` keeps the messages of that form away from the AI service |
| `cfl_min_fill_seconds` | filter | `int $seconds, $form_id` |
| `cfl_plain_post_fallback` | filter | `bool $enabled, $form_id` — `false` turns the plain-POST fallback off |
| `cfl_plain_post_only` | filter | `bool $on, $form_id` — `true` sends that form without AJAX (default: the *Send without AJAX* setting); ignored while the fallback is off |
| `cfl_allowed_hosts` | filter | `string[] $hosts, $form_id` — hosts the forms are served from (reCAPTCHA hostname and the plain-POST origin check; subdomains included) |

### Email template

Override by copying `templates/mail-template.html` to
`your-theme/coco-form-lite/mail-template.html`. Placeholders: `%%subject%%`,
`%%form_fields%%`, `%%site_url%%`, `%%site_name%%`, `%%visitor_ip%%`,
`%%entry_url%%`, `%%date%%`.

## Style a form yourself

Settings → Look has three styles. Each stylesheet loads only on a page with a form of that style, and once, however many
forms are on it.

| Style | What loads | For |
| --- | --- | --- |
| None | nothing (a pop-up loads `coco-popup.css`, the window only) | the theme styles everything |
| Minimal | order, spacing, clear errors; no letters or colours of its own | a theme with good form styles |
| Modern | a finished look with the choices below | a site without form styles |

«Minimal» weighs nothing (`:where()`), so `input { … }` in a theme wins. «Modern» weighs one class: use
`.my-section .cfl-field input`.

```text
.cfl-wrap                        the box: also .cfl-none | .cfl-minimal | .cfl-modern
  .cfl-upper-title .cfl-title .cfl-sub
  .cfl-error .cfl-success        the site's answer
  .cfl-form
    .cfl-field  (.cfl-half)      one question; .is-empty while nothing is filled in
      label, input | select | textarea, .cfl-field-error
    .cfl-actions                 the send button
.cfl-open                        the button of a pop-up
dialog.cfl-popup, .cfl-close     the window
```

Colours and sizes are variables. Set them on the box, a section or `:root`:

```css
.footer .cfl-wrap { --cfl-accent: #0f766e; --cfl-box: #14213d; --cfl-ink: #fff; --cfl-label: #b8c4d6; --cfl-radius: 4px; --cfl-space: .7; --cfl-font: Georgia, serif; --cfl-size: 1rem; }
```

A form with values of its own (its «Look» tab) carries them in a `style` attribute; a theme needs `!important` against those.

Labels that start in the field and move up, in the style «None»:

```css
.cfl-field { position: relative; }
.cfl-field > label[for] { position: absolute; top: .9em; left: .9em; transition: .15s; pointer-events: none; }
.cfl-field:not(.is-empty) > label[for], .cfl-field:is(:focus-within, :hover) > label[for] { top: -.6em; font-size: .8em; background: #fff; }
```

## Languages

What a visitor reads comes from three places:

1. **Questions, buttons, the thank-you message:** yours, written in each form. With a list in French the editor also
   suggests «Envoyer» for the button.
2. **The plugin's own sentences** («Please fill in the “%s” field.»): in the language of the site, or of the page with
   a multilingual plugin. Settings → Texts shows them all; a sentence you write there wins. No translation tool needed.
3. **The browser's** «yes / no» and date pickers: the visitor's own browser.

Order for 2: Settings → Texts, then a normal translation (`.po`/`.mo`, Loco Translate), then a language file, then
English. The plugin has files for `en it sq fr es de`; one file serves all its countries (`fr` for France, Canada, Belgium).

**Add a language:** copy `languages/visitors/es.php` to `your-theme/coco-form-lite/languages/pt.php` and translate the
right-hand sides. Keep `%s`, `%1$s`, `%2$d`: a sentence where one is missing is not used. The filter `cfl_language`
(`$data, $code`) does the same from code. The admin screens are in English and translate with a normal `.po` file.

## AI spam check

Off until you choose a service under *Settings -> AI* and enter its key: Claude (Anthropic), ChatGPT
(OpenAI), Gemini (Google), Mistral or DeepSeek. «Test the connection» tells at once whether it works.

- **It is asked last and once per message.** Whatever the free rules stop never costs anything, nor does a
  text that came before and was judged spam. At most as many messages a day as you allow.
- **Only mark, or hold.** «Only mark it» emails every message and writes the AI's opinion next to the entry.
  «Hold it» moves clear spam to the Spam folder. When the AI is not sure, the message is delivered.
- **It never loses a message.** No credit, a wrong key, an outage, a slow or unreadable answer: the message is
  delivered as without the check, after 5 seconds at most. A service that refuses is left alone for an hour, one email
  goes to the address you set, and the check comes back by itself.
- **It makes the free list stronger.** Phrases that stand in several spam messages and in none of your real ones are
  offered under *Protection -> Forbidden words*, once there are 10 real messages to compare with. Spam is what is in the
  Spam folder: with «Only mark it», move there what the AI marked rightly. Nothing is added without your click, and on the page of a held message
  you can try any phrase first and see what it would have held.
- **What leaves the site:** the questions, the message, the options the visitor chose, the form's name, the site's name and
  address, and the kind of the attached files. A short answer in a text field (a name, a city, a date, in any language) is
  replaced by a mark, phone, account and document numbers too, and of an email address only the part after the @ is sent. Not
  sent: the IP address, files, hidden and password fields. What people write about themselves inside the message is sent.
- **Where the key is:** `define( 'CFL_AI_KEY', '…' );` in `wp-config.php` (for the service that is saved), else the plugin's setting, else
  *Settings -> Connectors* of WordPress 7.0+ (Claude, ChatGPT, Gemini). `WP_AI_SUPPORT` set to false switches the check off.
- A form that asks for health or other private matters: switch it off there (form -> Email -> AI check).

## Emails

A form sends one email to its owner and, if you switch it on, one to the visitor.

| | Where | Looks |
| --- | --- | --- |
| To the owner | form -> Email | As before, Letter, Card, Own HTML |
| To the visitor | form -> After sending, off by default | Letter, Card, Own HTML |

«Show the email» shows it with what is on the screen, «Send me a test» sends both. The card has the site's icon and the form's
colour. Without a text of your own the visitor reads the standard one in the language of the page (after «Not spam»:
of the site). An answer to it goes to the first address the form sends to.

Marks in own HTML: `%%subject%%`, `%%name%%`, `%%site_name%%`, `%%site_url%%`, `%%date%%`; for the owner also `%%form_fields%%`,
`%%entry_url%%`, `%%visitor_ip%%`; for the visitor also `%%text%%`.

**The reply cannot be used against others.** Anybody can write a stranger's address into a form. So it goes out only for a
message that passed every spam check and reached the owner (a held one: after «Not spam»), once per message, once an hour per
form and address, 30 an hour from the whole site (filter `cfl_replies_per_hour`). It repeats nothing of the message, only a
name that looks like one.

---

## Changed in 1.7.0

**Existing forms keep their email**, and nobody gets a reply until you switch it on.

- **Two looks for the owner's email**, Letter and Card, or your own HTML, with a preview in the form.
- **An email to the visitor**: «We received your message», in their language or in your words.

## Changed in 1.6.0

**Existing sites keep their behaviour:** the AI check is off until somebody chooses a service.

- **AI spam check** with five services to choose from. See «AI spam check».
- **The same spam from many addresses:** a text that you moved to Spam, or that the AI held, is held again for 7 days,
  whoever sends it. «Not spam» ends that. This works without an AI service too.
- **«Hold the next ones like this»** on the page of a held message: try a phrase, see how many spam and real messages
  of the last 90 days have it, add it to «Forbidden words».
- **A draft for your privacy policy** under Settings -> Privacy -> Policy Guide.

| New reason in the Spam folder | What it means |
| --- | --- |
| `seen_before` | The same text was judged spam in the last 7 days |
| `ai_spam` | The AI service is sure it is spam |

## Changed in 1.5.0

**Existing sites keep their behaviour.** Everything below that could change a site is off or unset after an update. One
thing to look at once: a site that had «Load the bundled stylesheet» on now has the style «Minimal», which leaves more to
the theme than the old stylesheet did.

- **A form is made from fields, not from HTML.** Forms → a form: write one question per line or start from a ready list,
  then set each field's kind, width, «must be filled in», minimum and maximum characters. The preview next to it uses the
  theme's styles. The HTML is still there and still the one thing that is stored; HTML the field list cannot show is
  left alone.
- **In the page or as a pop-up.** A form has a setting for it, and one place can differ:
  `[coco_form id="123" display="popup" button="Ask us"]`. A link or menu item to `#cfl-form-123` opens it too.
- **Block «Coco Form»** in the page editor, with the form to look at. It stores the number of the form: renaming is safe.
- **Three styles, one look per form.** None, Minimal or Modern in Settings → Look; colours, corners, font, spacing and
  where the labels start, for the site or for one form. See «Style a form yourself».
- **Messages next to the field** (Settings → Look → Mistakes in a form; off on existing sites).
- **What visitors read is in their language**: English, Italian, Albanian, French, Spanish and German come with the
  plugin. See «Languages».
- **Forbidden words** match with or without accents, with invisible characters in between and with look-alike letters of
  another alphabet. «Whole words only» is new and off on existing sites. Settings shows what each rule held and which
  phrase stopped real messages, and «Try a message» tells what would happen to a text.
- **Minimum and maximum length are checked by the server** the way the browser counts them. Before, a line break counted
  as two characters, so a text the browser accepted could be refused.
- **Smaller files.** The release holds `.min` files; `SCRIPT_DEBUG` loads the readable ones. The plugin runs no
  minifier on the site, so it cannot collide with one in a theme. reCAPTCHA loads only when a visitor comes near the form.
- **`aria-…` attributes and tables** in a form's HTML survive saving. Before, both were removed without a word.
- **The settings page** is new, with the same settings. The reCAPTCHA secret is no longer printed in it.

**Update:** upload the whole zip, then purge the page cache. No data migration. Going back to 1.4.0 ignores the new
settings and shows a pop-up form in the page.

## Changed in 1.4.0

**A Spam folder: nothing a spam rule stops is thrown away.** Until now a refused message was gone, so a real enquiry
refused by mistake was never seen. Entries now has four folders: Inbox, Email failed, Spam, Trash.

| Rule | What the visitor sees | Spam folder |
| --- | --- | --- |
| Forbidden phrase, spam-tool name (`KevinexhabNH`), low reCAPTCHA score | the normal thank-you | held, with its files |
| Too many links, one-letter name, temporary email address | what to correct, as before | a copy, without files |
| Honeypot, timestamp, rate limit, missing or failed reCAPTCHA, a field filled in wrongly | the reason, as before | nothing |

A held message is not emailed, and `cfl_before_submit` / `cfl_after_submit` do not run for it, so a theme that mails
the visitor from there cannot be used by a spammer. **«Not spam»** moves it to the inbox, emails it once with the
sender as Reply-To and runs those two actions, once per message. `cfl_pre_submit_check` does not run for a held message.

**Summary email.** The morning after something was held, the form's recipients get one short email with the sender, the
first words and the reason (links removed), 20 written out and a link to the rest. No email when nothing was held. Settings → Spam prevention switches it off.
Held messages are deleted after 30 days (setting; 0 keeps them); a shorter «Delete entries after» covers them too.
The email and the cleanup are WP-Cron jobs: on a site without visitors they run at the next visit.

**Failed emails can be sent again.** Entries → Email failed lists messages that were saved but not emailed, with «Send
again». Trash has Restore, and every action now says how many entries it really changed. Two people, or a click while
the first email is still on its way, send one email. «Not known» means the server stopped (or the database refused) between
the email and the note of it: it may have arrived, so it is only sent again from its own page, where that is written.

**Fixed**

- A checkbox or multi-select option that holds a comma («Tirana, Albania») was always refused.
- Backslashes a visitor typed were lost in stored entries and exports, and in the form HTML when a form was duplicated
  (`pattern="\d{4}"` became `d{4}`).
- Tools → Erase Personal Data stopped after 50 submissions of a person and reported success; Export left some out when
  other entries contained the same address inside a longer one. If the database cannot be read, both now say so
  instead of «done».
- An entry whose form or files could not be stored was kept without them. Now it counts as not stored: the email carries
  the files, and if there is no email either the visitor is told.
- The Excel file was not valid XML. The CSV file now opens in Excel with ë and ç intact, and a «<» is not `&lt;`.

**Update:** upload the whole zip. No data migration. Going back to 1.3.5 hides the Spam folder's entries (they stay in
the database) and needs nothing else.

## Changed in 1.3.5

**New setting: Spam prevention → Links allowed in a message.** Empty (the default) keeps today's behaviour. A number
refuses a submission with more links than that, with «Please remove the links from your message.» (0) or «Please use
at most N links…». A link is a word with `https://`, `http://` or `ftp://`, a word starting with `www.`, or a domain
followed by a path (`smallpdf.com/file…`, the way spam dodges an https check; an `@` in the path, as in
`youtube.com/@name`, is still a link). Email addresses, bare dotted words (`ASP.NET`, `file.pdf`, `e.g.`),
slash-joined prose with a capitalised ending (`St.Albert/Edmonton`) and fields of type `url` or `hidden` do not count;
an all-capitals `EXAMPLE.COM/X` is not counted either (fewer false refusals). A value that is not a number saves as
«no limit», never as 0.

**New setting: Spam prevention → Bot-style names** (off by default). Checks person-name fields only (`name`,
`first_name`, `last_name`, `fname`, `surname`, `your-name`…; never `company_name`) and refuses: the spam-tool
signature, a name word of a capital, six or more lowercase letters and two capitals at the end (`KevinexhabNH`,
`PhillipdexKN`); a one-letter name or dots only (`R`, `C.`), with «Please enter your full name.» so a real visitor can
fix it. Not refused: one-character Han/Hangul/kana names (`李`, `김`), the same name twice (`Mohamed Mohamed`), short
brands in a single name field (`OpenAI`, `SmartHR`), any name by origin (`Ogochukwu Chukwuma`).

**Three more recommended spam phrases** for the SEO cold pitch that carries no link («I found a few SEO issues that
may be holding back your rankings»): `few seo issues`, `some seo issues`, `holding back your rankings`. An existing
site gets them from Settings → Forbidden words → «Add the 3 recommended spam phrases that are missing»; its own lines
stay. Why: a «proof of payment as
requested» message with a file-share link got through on a live site; honeypot and timing checks cannot stop a message
typed by a person, and the wording changes every time, the link does not.

## Changed in 1.3.4

**New setting: Settings → Sending → Send without AJAX.** Off by default. Turn it on for a site whose
`wp-admin/admin-ajax.php` visitors cannot reach (Cloudflare Access or a firewall rule on `/wp-admin/`). Forms then go
straight to the plain-POST path the fallback already uses: no blocked request first, no CORS error in the console, no
wait before the page reloads with the message. Every send then goes through the plain-POST checks (Sec-Fetch-Site,
Origin, Referer) instead of the AJAX nonce. Purge the page cache after switching: cached pages keep the old setting.
With it off nothing changes: AJAX first, plain POST when that is blocked. One form can be switched with the `cfl_plain_post_only` filter. The setting does nothing while
`cfl_plain_post_fallback` is `false`.

## Changed in 1.3.3

**The plain-POST fallback no longer depends on the form's own `method`.** One theme's pop-up script removes the form's `action` and
`method` when the pop-up opens. The fallback's native submit then went out as a GET: nothing was stored, and every field landed in the
address. The script now sets `method="post"`, the multipart `enctype` and the page's own `action` on the form right
before it submits. A GET that still arrives with the plugin's fields (an old cached script, another theme) is never
processed: it is answered with a 303 back to the clean page, so the visitor's text leaves the address bar. It cannot
take that address out of logs that already recorded it.

## Changed in 1.3.2

**The answer to a form in a theme's own pop-up is always seen.** After a plain-POST reload, a pop-up the theme
built itself (a `<div>` it opens, not a `<dialog>`) is closed again, and the thank-you or the reason for a refusal
sat inside it, unseen (no message and, on a refusal, no clue why). When the answer's form copy is
still hidden once `cfl:status` has fired, the plugin shows the same text as a notice fixed at the top of the page,
focused and announced, with a close button. Visible copies and `<dialog>` pop-ups are unchanged.

## Changed in 1.3.1

**The script and stylesheet URLs survive «remove query strings».** Some sites strip `?ver=` from asset URLs (a query-cache
plugin that cuts everything from `?ver=` on). The URL of `coco-form.js` then never
changed between versions, and Cloudflare kept serving the 1.1.0 script after 1.3.0 was installed, so the plain-POST
fallback never ran. The plugin now adds its own `cfl=<version>.<file time>` parameter, on a filter that runs after
any other, so every upload gets a new URL. A rule that strips every query string inside the cached HTML, or a CDN
set to ignore query strings, still needs a cache purge after an update.

## Changed in 1.3.0

**Forms still send when `admin-ajax.php` is blocked.** Some sites block it for visitors: a Cloudflare or host
rule on `/wp-admin/*`, a bot challenge, a ModSecurity rule. Until now every message on such a site failed with
«Submission failed». Now, when the AJAX answer is not the plugin's own (a block page, a challenge, any non-2xx, a
failed request while the visitor is online), the browser sends the same form as a normal POST to the page it is
on, which those rules leave alone:

- accepted: the browser goes to the form's redirect page, or back to the page at the form with
  `?cfl_sent=<id>` and the success message (that view is `noindex` and not cached; the script then removes the
  query from the address);
- refused: the page shows the reason above the form and puts the visitor's text back in the fields.

Every check of the AJAX path still runs (honeypot, signed timestamp, rate limit, validation, spam words,
duplicates, reCAPTCHA) except the nonce: the only cure for an expired nonce on a cached page is the AJAX refresh,
which is blocked too. In its place the plain POST is refused when the browser says it came from another site
(`Sec-Fetch-Site`, `Origin`, else `Referer`); a request with none of them passes (old browsers, privacy proxies). A
visitor with no script at all can send a form this way when the form has its own submit button and reCAPTCHA is
off; putting their text back after a refusal needs the script, and a chosen file must always be chosen again.

**The same form twice on a page** (a section and a pop-up) works: each copy is numbered in render order, the
answer comes back to the copy that was used (`?cfl_sent=<id>&cfl_slot=<n>`), and from the second copy on every id
the form HTML declares gets a `-<n>` suffix, with its `for` / `aria-*` / `list` references, so labels keep working.
A copy inside a closed `<dialog>` is opened again to show its answer; any other pop-up can listen for the
`cfl:status` event (`detail: {formId, slot, state}`, bubbles from the form) and open itself. After a page reload
the answer takes the keyboard focus, so screen readers announce it.

If a rule also blocks POSTs to ordinary pages, the fallback cannot get through either. The better fix on such a
site is to exempt `/wp-admin/admin-ajax.php` from the `/wp-admin/*` rule: other plugins send visitor requests
there too. Turn the fallback off with `add_filter('cfl_plain_post_fallback', '__return_false');`.

**One click of Send, one entry.** The browser sends a random submit id with the AJAX call and with its plain-POST
retry. Only one request per id may store and send (a database claim, so an AJAX call still running at the server
after a CDN timeout and its retry cannot both write; the other is told the message is already being sent). A
submission is remembered under the id the moment it is stored, so a retry of a request that did get through (the
answer was lost, or the request died while mailing) returns the same result: no second entry, no second mail. When
the entry cannot be stored AND the mail fails, the visitor is now told so instead of «received».

**reCAPTCHA checks where and for what the token was made.** Google's answer names the `action` and the
`hostname`. A v3 token must now carry the action this plugin asks for (`coco_form_submit`), and its hostname must
be the site's own host or a subdomain of it (`www.` is ignored); an answer without a hostname is refused too. A site that serves its forms from another domain
adds it with the `cfl_allowed_hosts` filter, or every reCAPTCHA submission from that domain is refused.

## Changed in 1.2.2

**A recommended spam list for «Forbidden words».** `includes/recommended-forbidden-words.txt` holds about 85
spam phrases that real enquiries rarely contain (SEO and backlink pitches, widget and domain scams, crypto scams,
casino and betting in English, Italian, Albanian, Turkish and Indonesian, pharma and adult, prize scams, BBCode
link spam). Phrases that depend on the business (a pharmacy, a loan broker, an estate firm, a web agency's own
clients) are deliberately left out: add them yourself. A fresh install (no settings and no version record) starts
with it filled in; a site that already has saved settings is never changed by an update. In Settings › Spam
prevention, tick «Add the recommended spam phrases when I save» to merge it into an existing list (your own lines
stay; running it twice adds nothing). The check is a case-insensitive **substring** match, field by field (a phrase
never matches across two fields; line breaks and double spaces inside a phrase are ignored), so the list avoids
short words that sit inside normal words (`cialis` is inside `specialist`, `porn` inside the Italian `disporne`,
`t.me/` inside `visit.me/`); keep your own entries to phrases. A rejected message is **not stored** in Entries, so a
false positive is invisible there (since 1.4.0 it goes to the Spam folder): after changing the list, send yourself a normal test enquiry. With `WP_DEBUG`
on, the matched phrase (never the visitor's text) is written to the debug log.

## Changed in 1.2.0

Security and correctness fixes; no data migration required.

**Spam protection was bypassable.** reCAPTCHA verification was guarded by
`if ($secret && $token && !verify(...))`, so omitting `recaptcha_token` skipped it
entirely; the same shape (`if ($started > 0 …)`) let a bot skip the timing check
by omitting `_cfl_started` — and that value was a browser-written timestamp it
could backdate anyway. Both are now fail-closed, the timestamp is signed
server-side, and a honeypot (documented in the old README but never implemented)
was added. Rate limiting is new: the old duplicate check only matched byte-identical
resubmissions, so changing one character allowed unlimited sends.

**No visitor ever saw an error or success message.** The status elements render
inside `.cfl-wrap`, outside `<form>`, but the script looked them up with
`form.querySelector()` — always `null`. Now scoped from the wrapper.

**Editing a form did nothing for 24 hours.** The rendered form was cached in a
transient that nothing ever deleted. Every write path now flushes it.

**Uploads were public and extension-checked only.** Files landed in a guessable
path with no execution guard and were validated on the filename alone. They now go
through `wp_handle_upload()` (real MIME inspection), into a random directory with
`.htaccess`/`web.config` guards, optionally behind an admin-only download endpoint.
Multi-file inputs (`name="docs[]"`) previously caused a fatal.

**Settings that did nothing now work.** `max_file_size` and `allowed_file_types`
had a full UI but `Submit.php` used hardcoded constants.

**The branded email template was never loaded.** `load_email_template()` probed
`assets/` and the plugin root; the file ships in `templates/`. Every notification
used the bare inline fallback.

**Message bodies lost their line breaks.** `sanitize_text_field()` collapses
newlines, so textareas arrived as one run-on line and the `nl2br()` in the mail
builder was a no-op. Multi-line fields now use `sanitize_textarea_field()`.

**A failed email lost the visitor's retry.** The entry was stored but the visitor
was told the send failed, while the duplicate guard — set during the check rather
than after success — blocked the retry for five minutes.

Also: server-side validation mirroring the form's HTML5 constraints; per-IP rate
limits; GDPR export/erase and optional entry pruning; uploaded files deleted with
their entry; exports streamed instead of loading every entry into memory;
`includes/Submit.txt` and `includes/Submission-Handler.txt` removed (a web server
serves `.txt` as plain text, publishing the plugin's source); front-end JS moved
out of an inline `<script>` into a cacheable, CSP-friendly file; full i18n; and an
`uninstall.php` that removes data only when the admin has opted in.
