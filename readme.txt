=== Bounce Bridge for FluentCRM ===
Contributors: macbaydigital
Tags: fluentcrm, bounce, emailit, webhook, email
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: fluent-crm
Stable tag: 0.3.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Marks FluentCRM contacts as bounced or complained from Emailit webhooks. Safe for several sites sharing one Emailit account.

== Description ==

FluentCRM has built-in bounce handling for providers such as Amazon SES, Mailgun and SendGrid, but not for every email service. Bounce Bridge receives your provider's webhooks and updates the matching FluentCRM contact. It supports **Emailit** today and is built so other providers can be added.

**Features**

* Private, unguessable webhook URL per site
* Verifies each request's signature (HMAC-SHA256 for Emailit) and rejects stale timestamps
* **Multi-site safe:** only acts on emails sent from the sending domains you list, so several sites sharing one provider account never touch each other's contacts
* Configurable action for each event (bounced, failed, suppressed, spam complaint)
* Uses FluentCRM's own bounce handling, so automations and status hooks fire as usual
* Soft bounce counting through FluentCRM's soft bounce limit
* Never downgrades a contact (a later bounce can't undo an unsubscribe or complaint)
* Activity log showing what was applied, ignored or rejected, and why
* Dry-run test tool and a built-in setup guide

**Requirements:** FluentCRM, and an Emailit account.

== External services ==

This plugin does not send any data to external services. It only receives webhook requests that your email provider (Emailit, https://emailit.com) sends to your site, and updates your own FluentCRM contacts from them. See Emailit's privacy policy at https://emailit.com/privacy for how Emailit handles your email data.

== Installation ==

1. Install and activate FluentCRM, then activate Bounce Bridge for FluentCRM.
2. Go to Settings > Bounce Bridge and add your **Watched sending domains** (the domains in the From address FluentCRM uses on this site).
3. In Emailit open Webhooks, create a webhook with the URL shown in the plugin settings, and select `email.bounced` and `email.complained` (optionally `email.suppressed` and `email.failed`).
4. Copy the webhook's signing secret (starts with `whsec_`) into the plugin settings and save.
5. If your site is behind Cloudflare or another firewall, allow requests to `/wp-json/bounce-bridge/` through. Managed challenges and Bot Fight Mode block webhooks.
6. Use the Test tab for a dry run, then check the Activity Log after a real bounce.

The Setup Guide tab in the plugin has the same steps and troubleshooting tips.

== Frequently Asked Questions ==

= Nothing appears in the Activity Log =

Emailit cannot reach the URL. The usual cause is Cloudflare (managed challenge or Bot Fight Mode) or a security plugin blocking requests to `/wp-json/bounce-bridge/`. Add an exception for that path.

= I have several sites on one Emailit account =

Create a separate webhook in Emailit for each site and list only that site's sending domains under Watched sending domains. Each site ignores events for other domains. If two sites send from the same domain, list full addresses (for example news@example.com).

= What happens to the data when I delete the plugin? =

Its settings, webhook token and activity log table are removed.

== Changelog ==

= 0.3.6 =
* Removed the unsubscribe event, which Emailit no longer offers as a webhook.

= 0.3.4 =
* The activity log no longer shows anything about emails sent from senders that are not on your watched list. Existing entries of that kind are removed.

= 0.3.3 =
* A leftover "update available" notice for the installed version is now removed.

= 0.3.2 =
* Fixed an "update available" notice showing right after updating.

= 0.3.0 =
* Added update checks (not included in the WordPress.org build).

= 0.2.1 =
* Documented the Cloudflare / firewall exception for the webhook.

= 0.2.0 =
* Contacts are now updated through FluentCRM's own bounce handling.
* New "Count as soft bounce" action, the default for Emailit failed events.

= 0.1.0 =
* First release.
