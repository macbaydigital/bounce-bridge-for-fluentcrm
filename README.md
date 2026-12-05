# Bounce Bridge for FluentCRM

Automatically mark FluentCRM contacts as **Bounced** or **Complained** when your email provider tells you an email bounced or was reported as spam.

FluentCRM has built-in bounce handling for Amazon SES, Mailgun, SendGrid and others, but not for every provider. Bounce Bridge adds the missing piece. It supports **Emailit** today and is built so other providers can be added.

## Features

- Receives provider webhooks on a private, unguessable URL
- Verifies each request's cryptographic signature (HMAC-SHA256 for Emailit) and rejects stale timestamps
- **Multi-site safe:** only acts on emails sent from the sending domains you list, so several sites sharing one provider account never touch each other's contacts
- Configurable action per event (bounced, failed, suppressed, spam complaint)
- Never downgrades a contact (a later bounce can't undo an unsubscribe or complaint)
- Activity log showing what was applied, ignored or rejected, and why
- Dry-run test tool
- Provider integrations are pluggable through the `bbfc_providers` filter

## Requirements

- WordPress 5.8+, PHP 7.4+
- FluentCRM (free version is enough)
- An Emailit account

## Publisher and original source

This fork is published and maintained by [Macbay Digital](https://macbay.digital). It is based on the original [Bounce Bridge for FluentCRM](https://forgejo.webactive.dev/webactive/bounce-bridge-for-fluentcrm) project by Web Active.

## Installation

1. Download the latest zip from the [releases page](https://github.com/macbaydigital/bounce-bridge-for-fluentcrm/releases), or build it yourself (`bin/build-zip.sh`).
2. In WordPress go to **Plugins → Add New → Upload Plugin**, upload the zip, and activate.

## Setup (Emailit)

Do this once per WordPress site.

### 1. Add your sending domains

Go to **Settings → Bounce Bridge → Settings**. Under **Watched sending domains** enter the domain(s) in the *From* address FluentCRM uses on this site, one per line, then save.

| Entry | Matches |
| --- | --- |
| `example.com` | that exact domain only |
| `*.example.com` | any subdomain of it (not `example.com` itself) |
| `news@example.com` | a single From address |

If this list is empty the plugin ignores every event. That is deliberate.

### 2. Create the webhook in Emailit

1. Log in to Emailit and open **Webhooks**, then create a new webhook.
2. Name it after the site.
3. Paste the **Webhook URL** shown on the Bounce Bridge settings page as the endpoint.
4. Select these events: `email.bounced` and `email.complained`. Optionally also `email.suppressed` and `email.failed`. (Other events are ignored by the plugin.)
5. Save, then copy the webhook's **signing secret** (starts with `whsec_`).

### 3. Save the signing secret

Paste the secret into the **Emailit signing secret** field on the Bounce Bridge settings page and save.

### 4. Let the webhook through your firewall (Cloudflare etc.)

If your site is behind Cloudflare, or another firewall or bot protection, allow requests to `/wp-json/bounce-bridge/` through. A managed challenge or Bot Fight Mode can't be completed by a webhook sender, so events are blocked before they reach WordPress and nothing appears in the Activity Log.

In Cloudflare: **Security → WAF → Custom rules → Create rule**. Set the field *URI Path*, operator *starts with*, value `/wp-json/bounce-bridge/`, and action **Skip** (tick all the remaining security features, including Bot Fight Mode / Super Bot Fight Mode and rate limiting if they appear). Place the rule above your other rules. The endpoint is still protected by its secret URL and the provider's signature check.

Security plugins that restrict the REST API to logged-in users need the same exception.

### 5. Check the event actions

The defaults suit most sites:

| Event | Default |
| --- | --- |
| Bounced | Set to Bounced |
| Failed | Count as soft bounce (FluentCRM bounces the contact after its soft bounce limit, default 5) |
| Suppressed | Set to Bounced |
| Spam complaint | Set to Complained |

### 6. Test it

1. Open the **Test** tab and dry-run an event using a real contact's email and one of your From addresses. It tells you what would happen without changing anything.
2. For a live check, send an email from FluentCRM to an address that will bounce, such as a made-up mailbox on a real domain you control. After a few minutes check the **Activity Log** tab and the contact in FluentCRM.

## Updates

New versions are published as [releases](https://github.com/macbaydigital/bounce-bridge-for-fluentcrm/releases) in this repository. The plugin checks for them and offers the update on the normal **Plugins** and **Dashboard → Updates** screens, with the release notes under *View details*.

- The check asks only for the latest release of this repo. No information about your site is sent.
- **Settings → Bounce Bridge → Advanced → Plugin updates** turns the check off. **Check for updates now** (bottom of the Settings tab) refreshes immediately; otherwise the result is cached for 6 hours.
- The download must come from the same host as the release information, otherwise it is ignored.
- Versions installed before 0.3.0 have no updater: install 0.3.0 once by hand, after that updates arrive automatically.

## Several sites on one Emailit account

Install the plugin on every site. For each site:

- create its **own webhook** in Emailit (its own URL and secret), and
- list **only that site's** sending domains under *Watched sending domains*.

Each site ignores events for domains it doesn't watch. If two sites send from the *same* domain, list full addresses (`news@example.com`) to tell them apart.

## Troubleshooting

| Symptom | Likely cause |
| --- | --- |
| Nothing in the log | Emailit can't reach the URL. Check the URL was pasted exactly. The usual cause is Cloudflare (managed challenge / Bot Fight Mode) or a security plugin blocking `POST` to `/wp-json/bounce-bridge/`; see step 4 of the setup. |
| *Rejected: signature does not match* | Wrong signing secret. Re-copy it from the Emailit webhook. Re-creating a webhook changes its secret. |
| *Rejected: timestamp outside window* | Server clock is wrong, or raise the tolerance under *Advanced*. |
| An expected email isn't in the log | Events for senders that aren't on your watched list are deliberately not logged. Check the From address is covered by your watched domains; the **Test** tab shows whether a sender matches. |
| *Ignored: no contact* | The recipient isn't a FluentCRM contact on this site. Normal for transactional mail. |

If the webhook URL leaks, use **Regenerate URL** on the settings page and update it in Emailit.

## Adding a provider

Implement `BBFC_Provider` (see `includes/providers/interface-provider.php` and the Emailit example) and register it:

```php
add_filter( 'bbfc_providers', function ( $providers ) {
	$providers[] = new My_Provider();
	return $providers;
} );
```

A provider verifies the request signature, converts the payload into normalised events (`bounced`, `failed`, `suppressed`, `complained`), and supplies its own setup steps for the guide tab. Settings, URL, filtering, logging and contact updates are handled for it.

## Releasing

1. Bump the version in `bounce-bridge-for-fluentcrm.php` (the header and the `BBFC_VERSION` constant) and in `readme.txt` (`Stable tag`), add a `## <version>` section to `CHANGELOG.md`, commit and push.
2. Run `tests/run.sh`, then `bin/build-zip.sh`.
3. On GitHub open **Releases → New Release**: tag `v<version>` on `main`, title `v<version>`, the `CHANGELOG.md` section as the notes, and attach `dist/bounce-bridge-for-fluentcrm-<version>.zip` under its original name. Leave pre-release and draft unticked.

Only the latest published release is offered to sites.

### WordPress.org build

`bin/build-zip.sh --wporg` builds `dist/bounce-bridge-for-fluentcrm-<version>-wporg.zip`: the same plugin without the external updater (WordPress.org does not allow plugins that update themselves from elsewhere) and with `readme.txt`. Check `Contributors` in `readme.txt` is your WordPress.org username before submitting.

## Development and tests

`tests/run.sh` starts a throwaway WordPress + FluentCRM in Docker (port 8089) and installs the built zip into it. It sends signed Emailit webhooks (contact statuses, sender filtering, signature/timestamp rejection, duplicates, soft bounces) and runs the updater against a mock release server (version checks, host validation, a real upgrade, wrong-folder archives). Requires Docker. Stop it with `docker compose -f tests/compose.yml down -v`.

`bin/build-zip.sh` builds an installable zip into `dist/` (not tracked by git). `tests/plugin-check.sh` runs WordPress.org's Plugin Check against the WordPress.org build.

## Uninstall

Deleting the plugin from the Plugins screen removes its settings, webhook token and log table.

## License

GPL-2.0-or-later.
