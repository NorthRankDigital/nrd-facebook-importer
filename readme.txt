=== NRD Facebook Importer ===
Contributors: northrankdigital
Tags: facebook, events, importer, social media
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 3.0.0-beta1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import Facebook events from a Facebook page into WordPress as custom post types.

== Description ==

NRD Facebook Importer connects to the Facebook Graph API and imports events from your Facebook page into WordPress. Events are stored as a custom post type with full control over scheduling, media handling, and display.

= Features =

* One menu: Events, Add event, Preview changes, Settings, Activity. Works on a phone
* Editors manage events; connection and settings stay with administrators
* Scheduled imports (hourly, twice daily, daily, weekly) and "Sync now"
* Hosted and co-hosted events told apart, with a switch for co-hosted ones
* One real event listed twice is shown once when the match is certain, and asked about when it is not
* Hide, show and feature events; your own edits to name, text and picture survive syncs
* Events added by hand are never changed or removed by a sync
* Removed events go to the trash, never straight to deletion
* "Upcoming events" block for block themes
* Optional public event pages with schema.org Event data
* Email alerts for an expiring connection and repeated sync failures

== Installation ==

1. Upload the plugin to `wp-content/plugins/nrd-facebook-importer/` (the folder name matters)
2. Activate it
3. Facebook Events > Settings: save your App ID and App Secret, connect, choose your page, choose how often to sync
4. Press "Sync now" on the Events screen

Updating from 2.0.1 or 1.1.9 needs no setup and no new Facebook sign-in.

== Changelog ==

= 3.0.0-beta1 =
Test release. Try it on a copy of a site first, with automatic updates off.

* Fixed: different events at the same time were treated as duplicates and dropped
* Fixed: a sync deleted events that had been made by hand
* Fixed: an empty or partial answer from Facebook deleted events
* Fixed: a changed cover picture was never downloaded
* Fixed: only the first 50 events were read
* Fixed: events in another time zone could be treated as over too early
* Changed: Facebook API v25.0 (v20.0 was retired on 2026-09-24)
* Changed: removed events go to the trash; unusually large removals wait for a person
* Changed: the four settings tabs are replaced by one menu
* Added: hosted and co-hosted events, duplicate matching with "Needs a look"
* Added: Preview changes, Add event by hand, Hide, Show, Feature, kept edits, "Check what Facebook sends"
* Added: Upcoming events block, schema.org data on public event pages
* Security: the App Secret is no longer put back into the settings page; tokens are kept out of the log

= 2.0.1 =
* Added: WordPress-standard readme.txt with changelog
* Added: .gitignore file

= 2.0.0 =
* Added: Options tab with configurable plugin settings
* Added: Enable Event Pages setting — makes events public with archive/single pages and REST API
* Added: Email expiry alert setting — notifies admin when token is expiring or expired
* Added: Event deduplication for events with the same start and end time
* Added: Automatic cleanup of canceled/removed events not returned by the API
* Added: Sortable columns (start, end, status) on the admin event table
* Added: Status and month filters on the admin event table
* Added: Featured image re-download if accidentally removed from a post
* Added: Image alt text automatically set to event name
* Added: Past event cleanup using end time (or start time + 1 hour)
* Added: Log retention — keeps last 5 sync cycles instead of unlimited
* Changed: Renamed Settings tab to FB Connection
* Changed: Page selection changed to manual Page ID text input
* Changed: Events CPT is private by default (no public URLs unless enabled)
* Changed: Meta box fields styled with two-column grid layout
* Changed: First card on each tab connects seamlessly to navigation tabs
* Fixed: Sortable columns filter name for hyphenated post types
* Fixed: Log pagination TypeError on PHP 8.2+
* Fixed: Meta box CSS not loading on CPT edit screens
* Fixed: Removed debug logging of sensitive credentials
* Fixed: All error_log calls gated behind WP_DEBUG
* Fixed: Added wp_unslash to meta box nonce and field sanitization
* Security: Removed logTokenPermissions debug method that exposed app secrets
* Security: Cleaned up uninstall.php to remove all plugin options

= 1.1.9 =
* Fixed: CSS bug

= 1.1.8 =
* Fixed: Update issue

= 1.1.7 =
* Fixed: Date handling in post creation

= 1.1.6 =
* Fixed: Date issues

= 1.1.5 =
* Increased event pull count

== Upgrade Notice ==

= 2.0.0 =
Major update with new options tab, event deduplication, automatic cleanup of canceled events, sortable admin columns, and security improvements. Review the new Options tab after updating.
