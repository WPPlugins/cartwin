<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
/**
 * Help: the built-in manual and the frequently asked questions.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

?>
<div class="cartwin-card cartwin-help">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Start here — your first recovered cart in five minutes', 'cartwin' ); ?></h2>
	</div>
	<div class="cartwin-card-body">
		<ol class="cartwin-help-steps">
			<li><?php esc_html_e( 'Open the Templates tab: three proven follow-up emails are already written for you — 30 minutes, one day and three days after a cart is abandoned. Edit the texts to your voice, or leave them as they are.', 'cartwin' ); ?></li>
			<li><?php esc_html_e( 'Open Settings → Emails and tick "Send follow-ups". Nothing is sent before you do this.', 'cartwin' ); ?></li>
			<li><?php esc_html_e( 'Optional: Settings → Coupons to send a discount with the reminders, and Settings → SMS / WhatsApp to add those channels (they are switched off until you turn them on).', 'cartwin' ); ?></li>
			<li><?php esc_html_e( 'Place a test order, abandon it, wait for the first reminder — and watch it appear on the Dashboard.', 'cartwin' ); ?></li>
		</ol>
		<p class="cartwin-help-actions">
			<a class="button button-primary" href="<?php echo esc_url( CartWin_Admin::url( 'templates' ) ); ?>"><?php esc_html_e( 'Review the templates', 'cartwin' ); ?></a>
			<a class="button" href="<?php echo esc_url( CartWin_Admin::url( 'settings' ) ); ?>"><?php esc_html_e( 'Open the settings', 'cartwin' ); ?></a>
		</p>
	</div>
</div>

<div class="cartwin-card cartwin-help">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Frequently asked questions', 'cartwin' ); ?></h2>
	</div>
	<div class="cartwin-card-body">
		<details class="cartwin-help-item" open>
			<summary><?php esc_html_e( 'Nothing is being sent. Why?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'Sending is switched off when the plugin is new — every screen shows a warning banner while it is. Tick "Send follow-ups" under Settings → Emails.', 'cartwin' ); ?></p>
				<p><?php esc_html_e( 'Follow-ups go out when WordPress runs its cron, normally on every visit. On a quiet shop, visits can be hours apart. For reliable timing, trigger wp-cron every 5 minutes with a server cron job (curl of https://your-site/wp-cron.php?doing_wp_cron) and set DISABLE_WP_CRON to true in wp-config.php.', 'cartwin' ); ?></p>
				<p><?php esc_html_e( 'Mail leaves through your own mail system: WordPress mail or the SMTP plugin you already run. If nothing arrives, send any test mail through that plugin first — the reminder uses exactly the same route.', 'cartwin' ); ?></p>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'Carts are not being recorded. What should I check?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'Recording starts the moment a shopper types their email on the checkout page — the classic checkout and the block checkout are both supported. Check, in order:', 'cartwin' ); ?></p>
				<ol>
					<li><?php esc_html_e( 'A page cache is not serving a stale checkout page. Purge the cache and reload the checkout.', 'cartwin' ); ?></li>
					<li><?php esc_html_e( 'Consent checkboxes: if Settings → Emails asks for consent, nothing is recorded until the shopper agrees.', 'cartwin' ); ?></li>
					<li><?php esc_html_e( 'The shopper reached the checkout with something in the cart — empty carts are not saved.', 'cartwin' ); ?></li>
					<li><?php esc_html_e( 'The Tools tab keeps an activity log: turn it to "info" or "debug" and place a test order to see every step.', 'cartwin' ); ?></li>
				</ol>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'When is a cart "abandoned", and how often are reminders sent?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'A cart counts as abandoned after fifteen minutes without activity (Settings → General). If the shopper comes back, the clock restarts. The default cadence is one reminder 30 minutes later, one after a day and one after three days — every template carries its own delay. Queued reminders are never mailed twice, and lost or recovered carts are left alone.', 'cartwin' ); ?></p>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'How do the coupons work?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'Settings → Coupons: either a unique, time-limited coupon per cart, or one fixed code. The third default email offers it automatically and prints its expiry date. A template can override the store-wide coupon under its own settings — its own code, its own discount. Coupons the plugin creates are deleted automatically once their cart is gone (optional).', 'cartwin' ); ?></p>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'How do I switch on SMS or WhatsApp?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'Both are switched off until you turn them on. SMS: Settings → SMS, pick Twilio or any gateway with a JSON API, and add a consent checkbox for the phone number. WhatsApp: Settings → WhatsApp with your Meta WhatsApp Cloud API token, phone number id and an approved message template. When a channel is on, it appears as a channel on the Templates tab and you write templates for it like for email.', 'cartwin' ); ?></p>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'What does the import from a previous cart plugin bring over?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'Tools → Import: every cart of the previous plugin whatever its age, with items, address, recovered carts linked to their orders, and every email it already sent, kept as history and titled after the template it used. Your own templates are not touched: the store keeps the templates it has.', 'cartwin' ); ?></p>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'Can a shopper stop the reminders?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'Yes — every email carries a one-click stop link, and the mails also send the RFC 8058 List-Unsubscribe header that Gmail and Apple Mail turn into a native "Unsubscribe" button. A shopper who opted out is never contacted again, even if they abandon a cart later. Carts of chosen user roles (administrators, shop managers) are not tracked at all.', 'cartwin' ); ?></p>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'Where is my data, and what happens when I remove the plugin?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'Everything lives in your own database: nothing is sent to us, there is no account. Export and erasure for a shopper work through the WordPress privacy tools. Deactivating stops all sending and keeps the data; deleting removes it only if you ticked that option under Settings → General.', 'cartwin' ); ?></p>
			</div>
		</details>
		<details class="cartwin-help-item">
			<summary><?php esc_html_e( 'Merge tags — what can I put in a template?', 'cartwin' ); ?></summary>
			<div class="cartwin-help-answer">
				<p><?php esc_html_e( 'The template editor lists them all next to the editor: customer name, cart contents table, checkout URL, coupon code, its expiry date, unsubscribe link, site name and more. Conditional blocks show a paragraph only when it applies, for example a coupon line that appears only when the cart carries one.', 'cartwin' ); ?></p>
			</div>
		</details>
	</div>
</div>

<div class="cartwin-card cartwin-help">
	<div class="cartwin-card-head">
		<h2 class="cartwin-card-title"><?php esc_html_e( 'Quick troubleshooting', 'cartwin' ); ?></h2>
	</div>
	<div class="cartwin-card-body">
		<ol class="cartwin-help-steps">
			<li><?php esc_html_e( 'Is there a warning banner at the top of this screen? Follow it first — it points at the exact switch that is off.', 'cartwin' ); ?></li>
			<li><?php esc_html_e( 'Open the Tools tab: the activity log shows every capture, every queued reminder and every send, with the reason for anything skipped.', 'cartwin' ); ?></li>
			<li><?php esc_html_e( 'Check Settings → Sending window and the "emails per run" cap if very old carts should have been reminded.', 'cartwin' ); ?></li>
			<li><?php esc_html_e( 'A shopper says the restore link does not work: links expire and stop after the cart was recovered — send a fresh reminder from the Carts list with "Send now".', 'cartwin' ); ?></li>
		</ol>
		<p><?php esc_html_e( 'Still stuck? Write to', 'cartwin' ); ?> <a href="<?php echo esc_url( CartWin_Admin_Promo::mailto() ); ?>"><?php echo esc_html( CartWin_Admin_Promo::support_email() ); ?></a><?php esc_html_e( ' with a screenshot and, if you can, a few lines from the activity log — problems reported this way are fixed as time allows.', 'cartwin' ); ?></p>
	</div>
</div>
