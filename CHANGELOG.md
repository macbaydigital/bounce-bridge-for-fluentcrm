# Changelog

## 0.3.7
- Updated the publisher and maintainer information to Macbay Digital (`https://macbay.digital`).
- Preserved attribution to the original Web Active project in the project documentation.


## 0.3.6
- Migrated the automatic update source from Forgejo to GitHub Releases at `macbaydigital/bounce-bridge-for-fluentcrm`.


## 0.3.5
- Removed the unsubscribe event (`email.unsubscribed`), which Emailit no longer offers as a webhook: it is gone from the Emailit event list, the setup steps, the settings screen and the docs. Contacts who unsubscribed in FluentCRM are still never overridden by a later bounce.

## 0.3.4
- The activity log no longer shows anything about emails sent from senders that are not on your watched list (typically other sites sharing the same provider account). Existing entries of that kind are removed on update.
- The Test tab still tells you when a sender is not on the list.

## 0.3.3
- A leftover "update available" notice for the version that is already installed is now removed whenever WordPress reads its update list.
- Internal: the updater can be left out of a build (needed for a WordPress.org copy).

## 0.3.2
- Fixed: right after updating the plugin, the Plugins screen could still show "update available" for the version that had just been installed.

## 0.3.1
- Added a "Setup guide" link to the plugin's row on the Plugins screen.

## 0.3.0
- Added automatic update checks from this repository's GitHub releases. New versions appear on the Plugins and Updates screens, with release notes under "View details".
- Settings: new "Plugin updates" switch and a "Check for updates now" button.
- The update check sends no information about your site.

## 0.2.1
- Documented the Cloudflare / firewall exception needed for the webhook (`/wp-json/bounce-bridge/`), in the Setup Guide tab and the README.

## 0.2.0
- Contacts are now updated through FluentCRM's own bounce handling, so the campaign email is marked bounced, the reason is stored on the contact, and FluentCRM's status-change hooks and automations fire as they do for its built-in providers.
- New action "Count as soft bounce" using FluentCRM's soft bounce counter. It is now the default for Emailit `email.failed` events.
- Added Docker end-to-end tests.

## 0.1.0
- First release: Emailit webhook receiver with signature and timestamp verification, watched sending domains (safe for several sites on one Emailit account), configurable action per event, activity log, dry-run test tool and setup guide.
