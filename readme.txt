=== SIMPace ===
Contributors: kabirusambo
Donate link: https://simpace.bubblebotsolutions.com
Tags: sms, bulk sms, text message, android, broadcast
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.9.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send SMS broadcasts from a real SIM in a spare Android phone through the free SMSGate app. Paced, tracked, with replies and STOP.

== Description ==

SIMPace turns a spare Android phone with a SIM card into your own SMS gateway. You write a message in WordPress, pick a group of contacts, and SIMPace releases the messages a few at a time so the SIM is not flooded. Delivery reports come back to your site, so you can see who got the message and who did not.

It is not tied to any kind of organisation. Churches, clubs, schools, shops and small businesses all use the same features.

**What you get**

* Contacts with search, groups, opt-out and CSV import (with a preview and per-row error report).
* Scheduled sends, merge tags and saved templates.
* An inbox for replies, with automatic STOP opt-out.
* Delivery reports with CSV export, and a Health screen.
* Optional WooCommerce customer sync.
* A composer with a live segment counter, a phone preview and a confirm step showing how many people will receive the message.
* A paced queue that sends in small groups, respects quiet hours, and pauses and resumes at any time.
* Delivery tracking through webhooks, with automatic retries for temporary network failures and a clear reason shown for every failure.
* Logs you can export, a dashboard, and a setup guide.
* A developer API: `simpace_send()` and `simpace_send_to_group()`.

**Honest limits**

* A normal SIM is not a bulk-SMS service. Your mobile network may limit or block a SIM that sends too much. The defaults are deliberately slow and safe.
* Only message people who agreed to hear from you. SIMPace excludes opted-out contacts from every send.

= Requirements =

* A spare Android phone with a SIM card and the free SMSGate app installed.
* A site on HTTPS if you want delivery reports (the gateway only calls HTTPS addresses).
* A reliable WP-Cron or a system cron that calls wp-cron.php every minute.

== External services ==

SIMPace connects to **one** external service, the SMS gateway that you configure in Settings. By default this is the SMSGate cloud server (`https://api.sms-gate.app/3rdparty/v1`). You can change the address to your own private SMSGate server.

* **What is sent:** for every message, the recipient's phone number and the message text, plus your gateway username and password for authentication. Nothing else is sent, and nothing is sent until you confirm a send (or call the developer API).
* **When:** when you send a campaign, run "Test connection", register webhooks, or cancel a message.
* **What comes back:** delivery status events (sent, delivered, failed) which are sent to your site's webhook address.
* **Service:** SMSGate, an open-source project by capcom6. Project: https://github.com/capcom6/android-sms-gateway . Service terms and privacy: https://sms-gate.app .

SIMPace itself makes no other external requests. It loads no scripts, fonts or images from any third party: the interface and its font are bundled inside the plugin.

== WooCommerce ==

If WooCommerce is active, Contacts shows a Sync WooCommerce button. It reads the billing details of paid orders (processing, completed, on hold), adds each phone number once, tags the contact with the source "woocommerce" and can put them in a group. Numbers already in your contacts are untouched and anyone who opted out stays opted out. Customers do not always agree to promotional texts, so you must confirm you have permission before the sync runs. SIMPace does not send order notifications by itself.

== Cron job (recommended) ==

SIMPace sends through WordPress cron, which by default only runs when someone visits the site. For reliable timing set up a real cron job: add define( 'DISABLE_WP_CRON', true ); to wp-config.php and have the server call wp-cron.php every minute. SIMPace > Health shows the exact commands for your site.

== Reports ==

SIMPace > Reports shows, for any date range up to a year, how many messages were delivered, the delivery rate, the typical time to deliver, messages per day, the most common failure reasons and a table per campaign. Export CSV downloads the campaign table. Each campaign page has Export results with every recipient's outcome. Delivery rate counts delivered messages out of those that finished; cancelled messages are left out.

== Phone watch ==

SIMPace asks the gateway every 5 minutes when the phone last checked in. A recent delivery report or reply also counts as proof the phone is alive. If neither has happened for the time set in Settings (default 30 minutes), the sidebar and Health show the phone as offline, a banner appears and the site admin is emailed once. The SMSGate cloud normally hears from the phone about every 15 minutes; turn on Ping in the SMSGate app (Settings, Ping) for faster updates, then lower the limit in Settings.

== Inbox and STOP ==

Replies sent to the phone's number are shown in SIMPace > Inbox. A reply that is only an opt-out word (STOP, STOPALL, UNSUBSCRIBE, CANCEL, END, QUIT by default; change them in Settings) opts the person out. Opt-out words must be the whole reply, so a sentence that merely contains "stop" does nothing. SIMPace does not send an automatic confirmation reply.

== Templates ==

In Compose, press Templates to save the message you are writing and reuse it later. Templates keep merge tags as typed.

== Merge tags ==

In the message box use {first_name}, {last_name}, {name} and {group}. Add a fallback after a bar, for example {first_name|friend}, used when the contact has no name. Unknown tags are sent as written and flagged in Compose.

== Privacy ==

SIMPace stores contacts (name, phone number, optional email, consent source), message records and gateway events in your WordPress database. The gateway password is stored encrypted and is never shown again. Message text is not written to logs at debug level. Event logs are deleted after the retention period you choose (30 days by default). SIMPace works with WordPress's personal data export and erase tools (Tools > Export Personal Data / Erase Personal Data), matching contacts by their email address. By default your data is kept if you delete the plugin; turn on "Delete all data when the plugin is deleted" in Settings to remove it.

== Name and logo ==

The SIMPace name and logo are trademarks of Kabiru Sambo. The code is GPL; see TRADEMARKS.md in the repository for how the name and logo may be used.

== Source code ==

The admin interface in `assets/app/` is compiled (Vue 3, Vite, Tailwind CSS). The readable source is in the `src/` folder of the public repository, with the build steps in its README: https://github.com/Bcp-Sambo/simpace

== Screenshots ==

1. Dashboard: queue, delivery numbers and the last 7 days.
2. Compose: live segment counter, phone preview, merge tags and a confirm step.
3. Campaign page with per-recipient delivery and a Refresh button.
4. Contacts with groups, search and CSV import.
5. Inbox: replies as conversations, with automatic STOP opt-out.
6. Reports: delivery rate, messages per day and failure reasons.
7. Health: what is working, what is not, and how to fix it.
8. Settings: gateway, safe sending limits, quiet hours and opt-out words.

== Installation ==

1. Upload the plugin and activate it.
2. Open SIMPace in the admin menu and follow the setup guide.
3. Install the SMSGate app on the phone, create a login in the app, and enter it in Settings.
4. Press "Test connection", then send a test message to your own number.

You can define `SIMPACE_GATEWAY_USER` and `SIMPACE_GATEWAY_PASS` in wp-config.php instead of saving the login in the database.

== Frequently Asked Questions ==

= Is it free? =

Yes. SIMPace and SMSGate are both free and open source. You pay your mobile network for the SMS you send.

= A reply I sent to the SIM phone did not appear in the Inbox. =

If both phones use RCS chat (the Google Messages "chat features"), the text does not travel as SMS and the SMSGate app may not see it. Open Messages on the SIM phone, go to Settings, RCS chats, and turn RCS off. Replies then arrive as normal SMS. Replies that arrive as MMS are received too, text only, once you have pressed Register with gateway after upgrading to 0.9.0.

= Why did one message fail when others worked? =

Some networks return a temporary error (for example RESULT_RIL_GENERIC_ERROR) when a batch is sent quickly. SIMPace retries such failures automatically and shows the reason in Logs and on the campaign page.

= Does it send my message text anywhere else? =

No. Only to the gateway you configured. See "External services".

== Changelog ==

= 0.9.2 =
* Compatibility: no longer needs a function that only exists in WordPress 7.1 and later (works on 6.2+, as stated).
* Plugin header: the author link differs from the plugin link.

= 0.9.1 =
* Fix: the Reports bar chart showed no bars.
* The WordPress footer is now hidden with an enqueued style instead of inline output.
* Added plugin directory assets, screenshots and a trademark notice.

= 0.9.0 =
* Phone watch: every 5 minutes SIMPace asks the gateway when the phone was last seen. The sidebar shows Phone online or offline with a Check now link, a red banner appears if it goes quiet, and you get one email per outage. Set how long counts as offline in Settings (default 30 minutes).
* Inbox: replies that arrive as MMS (including RCS chats and pictures) are now received, text only. Press Register with gateway once after upgrading.
* Campaign page: Refresh button, and it keeps updating while messages are still waiting for a delivery report.
* Setup guide and Inbox explain turning off RCS chat features on the SIM phone.

= 0.8.0 =
* Reports: delivery rate, messages per day, why messages failed and a per-campaign table for any date range (up to a year), with CSV export. Campaigns also have an Export results button with every recipient's outcome.
= 0.7.1 =
* Menu: Health and Logs now sit under Settings.
= 0.7.0 =
* WooCommerce: copy customers' billing names and phone numbers into your contacts (Contacts > Sync WooCommerce). Only runs when WooCommerce is active and you confirm you have permission to message them.
* Health screen: one place to see whether the queue, the phone, delivery reports and failure rates are working, with plain fixes.
* Cron job instructions (with copy-ready commands) in Settings and on the Health screen.
* Inbox: replies from contacts appear as conversations, with an unread count. A reply that is exactly STOP (or another opt-out word you set) opts the person out and cancels anything still waiting for them. After updating, press "Register with gateway" in Settings once so the gateway also sends received messages.
* Templates: save a message once and reuse it from Compose (Templates button).
* Scheduling: send a campaign at a chosen date and time (your computer's clock). Scheduled campaigns can be sent early or cancelled, and anyone who opts out before the time is skipped.
* Groups: add a new person with name and number together (for example: Ada Obi 08012345678).

= 0.2.0 =
* Merge tags ({first_name}, {last_name}, {name}, {group}, with |fallback).
* SIM watch: pauses sending and alerts after a run of phone radio failures (likely no airtime).
* WordPress privacy exporter and eraser; uninstall now removes every SIMPace option.
* Groups: search and add members, including by local number such as 0803...; add a new number straight to a group.
* Sidebar stays in view; WordPress menu collapses on SIMPace screens.

= 0.1.0 =
* First milestone: settings with connection test, contacts, groups, CSV import, composer with confirm step, paced queue, webhook delivery tracking, retries, logs, dashboard, demo data and uninstall options.

== Upgrade Notice ==

= 0.9.2 =
Pre-release. After upgrading from an older build, open Settings and press "Register with gateway" once so replies (Inbox) reach your site. Check SIMPace > Health afterwards.
