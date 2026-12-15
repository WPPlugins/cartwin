=== CartWin – Abandoned Cart Recovery for WooCommerce ===
Contributors: cartwinapp
Tags: woocommerce, abandoned cart, cart recovery, sms, whatsapp
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn abandoned carts into winning checkouts. Free email, SMS and WhatsApp follow-ups for WooCommerce in 7 languages — rules, coupons, reports.

== Description ==

**Turn abandoned carts into winning checkouts. Don't just recover carts — win them.**

Every day, shoppers fill their carts at your store and leave at the last step. CartWin remembers exactly what they wanted and brings them back with a perfectly timed email, SMS or WhatsApp message: their cart restored in one click, straight to checkout.

**In your language**

CartWin's screens speak English, Español, Français, Deutsch, Português, 日本語 and Italiano. Pick yours under **Settings → General → Language** — it applies at once — or leave it on Automatic and the plugin follows your WordPress language. Your follow-ups are yours to write, in the language your customers read.

**The idea in 30 seconds**

1. A shopper types their email address or phone number on the checkout page, then leaves.
2. CartWin saves the cart: items, value, address, email and phone.
3. At the moments you choose — 30 minutes, a day, three days later — follow-ups go out with their cart contents and a link that restores everything.
4. They click, check out, and the sale is yours.

**Everything runs on your own site.** No account with a cart recovery service, no monthly fee, no cut of your revenue. There is no paid version and nothing is locked.

**Follow-ups**

* Unlimited email templates, scheduled by minutes, hours or days after the cart was abandoned
* Three email layouts: in your store's WooCommerce email design, in the clean CartWin layout, or as simple HTML
* SMS through Twilio or any gateway with a JSON API — switched off until you turn it on under **Settings → SMS**
* WhatsApp through the Meta WhatsApp Business Cloud API, using your approved templates — switched off until you turn it on under **Settings → WhatsApp**
* 19 merge tags such as `{{customer.firstname}}`, `{{cart.product.table}}` and `{{cart.checkout_url}}`
* Conditional blocks: `{{#if cart.coupon_code}} ... {{/if}}`
* A follow-up the mail system or a provider refuses is tried again by itself — up to seven times, with growing pauses

**Recovering the cart**

* Every message carries a link that puts the items back in the cart, fills in the address and opens the checkout
* A unique, time-limited coupon per cart, or one fixed coupon code
* An out-of-stock notice instead of a reminder, when an item can no longer be bought

**Rules**

* Leave certain carts alone, for example when they contain a product you cannot back-order
* Skip certain templates, or send only certain templates, for certain carts
* Send a different coupon when the cart value passes a chosen amount
* Conditions: products, product categories, cart value, number of items, guest or registered customer, email domain

**Reports**

* Dashboard with abandoned and recovered carts, recovered revenue and email performance
* Abandoned cart list with search, sorting, filters and CSV export
* Message log: queued, sent, failed, skipped or cancelled — each with the reason
* Email insights per template: sent, opened, clicked, unsubscribed
* Product report: which products are abandoned and recovered most
* Weekly summary email
* An activity log that records every step: capture, queueing, sending, restoring, recovering, errors

**Good manners**

* One-click unsubscribe through the List-Unsubscribe mail header; the CartWin layout adds an unsubscribe link to every email
* Optional consent checkboxes on the checkout page for email and for phone numbers
* Export and erasure of personal data through the WordPress privacy tools
* Carts of chosen user roles are not tracked

**Connections**

* Webhooks when a cart is abandoned, a message is sent and a cart is recovered, for Zapier, Make, n8n and OttoKit
* Abilities for AI clients (WordPress 6.9 and later)
* One-click import of the carts and the sent-email history a previous cart-recovery plugin left behind: CartFlows "Cart Abandonment Recovery" and Abandoned Cart Lite / Pro

== Installation ==

1. Install and activate WooCommerce.
2. Install CartWin: search for "CartWin" under **Plugins → Add New**, upload the zip file, or run `wp plugin install cartwin --activate` with WP-CLI.
3. Open **CartWin** in the admin menu and look through the three email templates on the **Templates** tab. Send yourself a test from each.
4. Prefer another language? Pick it under **Settings → General → Language**.
5. Go to the **Settings** tab, open the **Emails** section, tick "Send follow-ups" and save.

Everything lives on one page with tabs along the top: Dashboard, Carts, Templates, Reports (Message Log, Insights, Products), Rules, Tools, Settings and Help.

Carts are recorded from the moment the plugin is active. Sending is off until you switch it on, and coupons are only created after you choose that under **Settings → Coupons**. From then on, follow-ups go out once a captured cart has been abandoned for the configured time.

One thing to know before you switch sending on: every cart that is abandoned at that moment — and not lost yet — receives its follow-ups too, including carts recorded while sending was off. Have a look at **Carts** first, and mark as lost any cart nobody should be contacted about.

== Privacy and data ==

CartWin stores in the site's own database the details a shopper types on the checkout page — email address, name, phone number, billing or shipping address — together with the cart contents, when the cart was abandoned and which follow-ups were sent. With the consent fields switched on, nothing is recorded from a guest until the shopper agrees.

The optional activity log writes the same details to a daily file in `wp-content/uploads/cartwin-logs/`, protected from direct web access, kept for a number of days you choose, and erasable from the Tools page.

Follow-ups leave through services the store owner configures: emails go through the site's own mail (WordPress or the SMTP plugin the store already uses), SMS and WhatsApp through the gateway the store owner enters in Settings, and webhook URLs receive the events the store owner chooses. CartWin itself contacts no other service.

Export and erasure of a shopper's data work through the WordPress privacy tools, and the admin can delete any cart and its data from the Carts list.

== Frequently Asked Questions ==

= Is everything really free? =

Yes. Every feature of CartWin is free: there is no paid version and nothing is locked. If the plugin helps your store, please rate it — good ratings are what let other store owners find a free plugin.

= Which languages does it speak? =

Seven: English, Spanish, French, German, Portuguese (Brazil), Japanese and Italian. Choose one under **Settings → General → Language**, or leave it on Automatic. Picking a language applies at once. The language setting changes the plugin's screens only; your follow-ups are written in whatever language you write them.

= How do I report a problem? =

Write to info@cartwin.app with a description and, if you can, a screenshot of what you saw. Problems reported this way are fixed as time allows: CartWin is a hobby project, made in the hope of helping people.

= I don't see SMS or WhatsApp anywhere =

Both are switched off when the plugin is new. Turn a channel on under **Settings → SMS** or **Settings → WhatsApp**; it then appears as a channel on the **Templates** tab.

= When is a cart "abandoned"? =

After a number of minutes without activity, fifteen by default. If the shopper comes back in that time, the clock restarts.

= Nothing is being sent. Why? =

Sending is switched off when the plugin is new. Every screen of the plugin then shows a warning that links to **Settings → Emails**.

= What happens to carts that were abandoned while sending was off? =

They are contacted like any other abandoned cart once you switch sending on, as long as they are not lost yet. The first follow-up that is overdue goes out at once; the next ones keep their usual spacing. Look at **Carts** before you switch sending on.

= A message says "Attempt 2 failed, retrying in 5 min". What is happening? =

The mail system, or the SMS or WhatsApp provider, refused the message, and CartWin is trying again by itself: after 1, 5 and 15 minutes, then 1, 3, 12 and 24 hours. What follows the colon is the reason. Only after the eighth failed try does the message become Failed.

= What does "Sent" mean? =

That the message was handed over: to your site's mail system for an email, to the provider for an SMS or WhatsApp message. CartWin is not told whether it reached the customer. Only email has open and click tracking.

= How do customers unsubscribe? =

Through the unsubscribe link in the email, the unsubscribe button of their mail app, or — with Twilio — by replying STOP to an SMS. An unsubscribe counts for every channel.

= What counts as a recovered cart? =

A cart the customer had been reminded about, through a follow-up message or its restore link, that the customer then completed.

= Does it work with the block checkout? =

Yes. The capture script supports the classic checkout and the block checkout.

= What happens when I deactivate or delete the plugin? =

Deactivating stops all follow-ups and keeps the data. Deleting removes the data only if you ticked "Delete everything when the plugin is deleted" under Settings → General.

== Screenshots ==

1. Dashboard: the recovery numbers of a period, the 14-day chart of abandoned and recovered carts, and the newest carts.
2. The abandoned carts list: statuses, follow-up counts, and actions per cart, with filters, search and CSV export.
3. Message Log: every follow-up that was queued or sent, with its rendered subject, state and tracking numbers.
4. The email template editor, with the merge tags sidebar, a live preview and a send-a-test button.
5. Rules: per-cart decisions with conditions and actions, evaluated from top to bottom by priority.
6. Settings: tracking, timings, channels (email, SMS, WhatsApp), coupons, consent, webhooks and the weekly summary.

== External services ==

CartWin itself contacts no service on its own. It only reaches the services you configure, to deliver the follow-ups you wrote:

**Twilio (optional, for SMS follow-ups)**

* What it is: an SMS provider. When you switch on SMS and choose Twilio, CartWin asks Twilio to send each follow-up text message.
* What is sent and when: for every SMS that is due, the recipient's phone number, your sender (number or messaging service ID) and the message text. Nothing is sent until a follow-up is due. When a customer replies STOP and you set up Twilio's incoming-message webhook, Twilio calls your site with the reply so the customer can be unsubscribed.
* Service terms: https://www.twilio.com/en-us/legal/tos
* Privacy policy: https://www.twilio.com/en-us/legal/privacy

**Meta WhatsApp Business Cloud API (optional, for WhatsApp follow-ups)**

* What it is: Meta's API for WhatsApp Business messages. When you switch on WhatsApp, CartWin asks the API to send each follow-up message from your approved WhatsApp template.
* What is sent and when: for every WhatsApp follow-up that is due, the recipient's phone number, your WhatsApp phone number ID, the template name and language, and the template values (for example the customer's first name and the cart total). Nothing is sent until a follow-up is due.
* Terms of service: https://developers.facebook.com/terms/
* Privacy policy: https://www.facebook.com/privacy/policy/
* WhatsApp Business terms: https://www.whatsapp.com/legal/business-terms/

**Webhooks (optional)**

* If you enter webhook URLs under Settings -> Webhooks, CartWin sends a JSON summary of an event (cart abandoned, follow-up sent, cart recovered) to those URLs the moment the event happens. The data goes only to the addresses you enter; no address is contacted before you enter one.

== Changelog ==

= 1.0.7 =
* Fixed: a checkbox list in the settings can be emptied again. A list with every box unticked (Do not track, order statuses that count as a purchase) sends no value at all, and the form used to keep the old list; it now saves an empty list, so nothing and nobody is excluded.
* Fixed: the reports chart groups the carts by day in the site's timezone without MySQL-only date SQL, so it also draws on hosts that run WordPress on SQLite.

= 1.0.6 =
* Fixed: the database version is only recorded after every table and column of the plugin was read back from the database — dbDelta() does not report a statement it could not run. When something is missing, the plugin records what it is and what the database answered, pauses until the layout is complete, and tells on every admin screen what is missing and how to fix it. It tries again by itself (at most every ten minutes), so missing tables are never marked as installed.
* Fixed: a table or column that goes missing later is put back at the next run of the engine, or reported the same way when the database refuses it.
* Fixed: the scheduled job is created at activation itself, not on the first visit to the site.

= 1.0.5 =
* Fixed: the log folder and its secret subfolder receive their protection files — a .htaccess that denies every web request, and an empty index.html — before the first entry is written to them. This also holds when entries of the plugin's earlier builds are moved there. When the protection cannot be put in place, nothing is written.
* Fixed: a restore link of the CartFlows plugin is only followed when it carries its signature. A link without one no longer restores a cart, so nobody can open a customer's cart — and see what they typed at the checkout — just by knowing its session id.
* Fixed: a filter of the carts list, the message log or the reports that arrives as a list instead of a single value (for example `?status[]=`) no longer writes a PHP warning to the debug log; it counts as no filter.

= 1.0.4 =
* Fixed: the checkout capture only picks up a cart through the visitor's own token or a logged-in customer's account — no longer through the email address alone, so nobody can write into another shopper's cart by typing their address.
* Fixed: every request of the checkout capture script carries a nonce of the checkout page, and the engine's lock is read and set with prepared database queries.
* Fixed: deactivating the plugin removes its scheduled jobs from WordPress' cron, so no empty cron run is started while it is off; a fresh installation no longer starts its debug log with a translation notice.
* Fixed: the log files of the plugin's previous name are no longer moved as files; their entries are copied into the protected log folder and the old files are removed.
* Fixed: a report query about the messages of several carts is now built with placeholders.
* Changed: the Twilio service terms link in the readme points to Twilio's current terms page.

= 1.0.3 =
* New: the Message Log and the detail page of a cart have a "Subject" column that shows the subject each customer received, with their name filled in. Messages sent before this version get their subject reconstructed.
* Changed: clicking "Reports" in the bar opens the Message Log right away; its menu still opens on hover.
* Fixed: the "Reply to" address is now always sent along with a follow-up, also when it is the same as the "From" address. Replies reach the address you chose even when your mail system rewrites the sender.
* Changed: the "From" email is optional. Leave it empty to send from the address your mail system uses; replies still go to the "Reply to" address.
* Fixed: the Filter form of the Message Log and of the Products report was refused with "The link you followed has expired"; it works again.
* Fixed: in the rule editor every kind of condition saves its own value, and a rule can have a negative priority.
* Fixed: the engine can no longer run twice at the same moment; a second run waits. A run that stops unfinished frees the engine after ten minutes.
* Fixed: the activity log counts every entry, and the privacy eraser removes exactly the entries of the shopper it was asked about — and none when the given address is not a valid email address.
* Fixed: the out-of-stock email goes out exactly as stored when the engine reads it, and switching sending on is written to the activity log as "Settings changed".
* Fixed: a shopper who agrees to texts but not to emails is recorded by phone number, a consent once given stays on record, and the phone number of an order gets the Default country code of Settings → SMS.
* Fixed: the SMS opt-out hint is no longer added twice, and replies such as "Please stop" or "opt out" count as an opt-out; "cancel my order" does not.
* Fixed: long values of a WhatsApp template are cut by characters, not bytes, and the link of a URL button is cut to the length Meta allows.
* Fixed: subjects of messages sent before the "Subject" column existed are filled in 500 at a time, so no visitor waits for the whole history.
* Fixed: the unsubscribe line in the footer of a follow-up speaks the site language.
* Fixed: screens in Deutsch, Español, Français, Italiano and Português use the right plural ("2 Warenkörbe gelöscht" instead of "2 Warenkorb gelöscht"), and thirteen sentences of the Settings page are translated.
* Fixed: a customer who already ordered the items of a cart no longer gets three reminders queued and cancelled again every time a rule, a template or a setting is saved; nothing is queued for that cart, and the log says why.
* Fixed: a customer who already ordered the items — or whose cart a rule excludes — no longer receives the out-of-stock notice in place of a reminder.

= 1.0.2 =
* Fixed: the Settings page could stop with a fatal error in an earlier build.
* Fixed: a follow-up whose provider settings are missing, or whose text is invalid, is no longer retried for hours; it ends as Failed at once.
* Fixed: an address that answers a webhook with an HTTP error is now reported in the activity log.
* Fixed: provider error messages are cleaned of tokens before they reach the log.
* Fixed: the screen language also works on sites where another plugin switches the locale (TranslatePress).
* New: the three default emails carry an unsubscribe link.
* New: AI client access has a switch under Settings → General.
* New: the suggested country code for SMS and WhatsApp follows the site language.
* New: the plugin's own screens in seven languages — English, Español, Français, Deutsch, Português, 日本語 and Italiano — one row under Settings → General, or automatic.
* New: a follow-up that the mail system or a provider refuses is tried again by itself, up to seven times with growing pauses.
* New: full activity log. Every step — capture, abandoning, queueing, sending, restoring, recovering, errors — is written to a daily file under CartWin → Tools, with a level setting and automatic cleanup.
* New: the Dashboard shows the latest carts; the lists can be searched, sorted and filtered, and a filtered list has its own address.
* New: "Send now" and "Unsubscribe" row actions on the carts list.
* New: per-template settings — coupon override, admin copy, email layout, product table columns.
* New: the import brings over every cart of the previous plugin, whatever its age — lost and recovered ones included, each recovered cart linked to its order — and follows the "Lost after" setting instead of a fixed number of days.
* New: the phone number is always recorded, so a cart can be recovered by SMS or WhatsApp even without an email address.
* Changed: switching sending on now also gives every cart that is abandoned at that moment — and not lost yet — its follow-ups.
* New: every page of the plugin says that everything is free, asks for a rating, and points problems (with screenshots) to info@cartwin.app.
* New: the whole admin lives on one page with tabs along the top — Dashboard, Carts, Templates, Reports (Message Log, Insights, Products), Rules, Tools, Settings and Help. Links from earlier versions still work.
* New: SMS and WhatsApp have no menus of their own and are switched off until you turn them on under Settings; they then appear on the Templates tab.

= 1.0.1 =

* Initial public release: email follow-ups, cart capture, restore links, coupons, rules, reports, webhooks, privacy tools.

= 1.0.0 =

* First release.
