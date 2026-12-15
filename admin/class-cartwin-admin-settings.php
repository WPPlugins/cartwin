<?php
/**
 * The settings tab: a list of sections on the left, and the section's settings as rows on the right.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Admin_Settings {

	/**
	 * @var CartWin_Admin_Settings|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Admin_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
	}

	/**
	 * The sections of the settings tab.
	 *
	 * @return array Section id => title.
	 */
	public function sections() {
		return array(
			'general'  => __( 'General', 'cartwin' ),
			'emails'   => __( 'Emails', 'cartwin' ),
			'coupons'  => __( 'Coupons', 'cartwin' ),
			'consent'  => __( 'Consent', 'cartwin' ),
			'sms'      => __( 'SMS', 'cartwin' ),
			'whatsapp' => __( 'WhatsApp', 'cartwin' ),
			'webhooks' => __( 'Webhooks', 'cartwin' ),
			'weekly'   => __( 'Weekly Summary', 'cartwin' ),
		);
	}

	/**
	 * The settings that each section's form contains.
	 *
	 * Saving a section only touches these keys, so the other sections keep their values.
	 *
	 * @param string $section Section id.
	 * @return array Setting keys.
	 */
	public function section_keys( $section ) {
		$tabs = array(
			'general'  => array( 'ui_language', 'enabled', 'capture_enabled', 'cart_lost_minutes', 'cart_lost_days', 'cron_minutes', 'emails_per_run', 'ignored_roles', 'log_enabled', 'log_level', 'log_retain_days', 'abilities_enabled', 'delete_data' ),
			'emails'   => array( 'sending_enabled', 'from_name', 'from_email', 'reply_to', 'use_woo_style', 'admin_copy', 'admin_copy_address', 'notify_recovered', 'notify_address', 'open_tracking', 'click_tracking', 'exclude_order_statuses', 'oos_enabled', 'oos_subject', 'oos_body' ),
			'coupons'  => array( 'coupon_mode', 'coupon_custom_code', 'coupon_type', 'coupon_amount', 'coupon_expiry', 'coupon_expiry_unit', 'coupon_individual', 'coupon_free_shipping', 'coupon_usage_limit', 'coupon_prefix', 'coupon_auto_delete', 'coupon_min_amount', 'coupon_max_amount', 'coupon_exclude_sale', 'coupon_products_only' ),
			'consent'  => array( 'gdpr_enabled', 'gdpr_message', 'gdpr_phone_enabled', 'gdpr_phone_message' ),
			'sms'      => array( 'sms_enabled', 'sms_provider', 'sms_account_sid', 'sms_auth_token', 'sms_from', 'sms_http_url', 'sms_http_body', 'sms_default_cc', 'sms_optout_text' ),
			'whatsapp' => array( 'wa_enabled', 'wa_version', 'wa_phone_number_id', 'wa_token', 'wa_from' ),
			'webhooks' => array( 'webhook_abandoned_url', 'webhook_recovered_url', 'webhook_sent_url', 'webhook_secret' ),
			'weekly'   => array( 'weekly_enabled', 'weekly_day', 'weekly_address' ),
		);

		return isset( $tabs[ $section ] ) ? $tabs[ $section ] : array();
	}

	/**
	 * Saves the submitted section and returns to it.
	 */
	public function save() {
		$section = isset( $_POST[ CartWin_Admin::SECTION ] ) && is_string( $_POST[ CartWin_Admin::SECTION ] ) ? sanitize_key( wp_unslash( $_POST[ CartWin_Admin::SECTION ] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in CartWin_Admin::handle()
		if ( ! isset( $this->sections()[ $section ] ) ) {
			$section = 'general';
		}

		CartWin_Settings::save_form( (array) wp_unslash( $_POST ), $this->section_keys( $section ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in CartWin_Admin::handle()

		// Stored as a key, so the notice speaks the language that was just chosen.
		set_transient( 'cartwin_flash_' . get_current_user_id(), array( 'type' => 'success', 'text' => '', 'key' => 'Settings saved.' ), MINUTE_IN_SECONDS );

		wp_safe_redirect( CartWin_Admin::url( 'settings', array( CartWin_Admin::SECTION => $section ) ) );
		exit;
	}

	/**
	 * The section named in the link, the first one when the link names none.
	 *
	 * @return string
	 */
	public static function current_section() {
		$section = isset( $_GET[ CartWin_Admin::SECTION ] ) && is_string( $_GET[ CartWin_Admin::SECTION ] ) ? sanitize_key( wp_unslash( $_GET[ CartWin_Admin::SECTION ] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return isset( self::instance()->sections()[ $section ] ) ? $section : 'general';
	}

	/**
	 * Shows the settings tab.
	 *
	 * @param callable $open  Opens the page (the bar with the tabs) around the section.
	 * @param callable $close Closes it.
	 */
	public function page( $open, $close ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the settings view, included below, calls $open() and $close().
		$tab   = self::current_section();
		$tabs  = $this->sections();
		$icons = $this->icons();

		$settings = CartWin_Settings::all();
		$method   = 'tab_' . $tab;

		ob_start();
		$this->$method( $settings );
		$fields = ob_get_clean();

		include CARTWIN_PATH . 'admin/views/settings.php';
	}

	/**
	 * The icon shown in front of each section.
	 *
	 * @return array Section id => Dashicon name.
	 */
	private function icons() {
		return array(
			'general'  => 'dashicons-admin-generic',
			'emails'   => 'dashicons-email-alt',
			'coupons'  => 'dashicons-tickets-alt',
			'consent'  => 'dashicons-privacy',
			'sms'      => 'dashicons-smartphone',
			'whatsapp' => 'dashicons-format-chat',
			'webhooks' => 'dashicons-share-alt2',
			'weekly'   => 'dashicons-calendar-alt',
		);
	}

	/* ------------------------------------------------------------------ *
	 * Field helpers
	 * ------------------------------------------------------------------ */

	/**
	 * One setting: what it is and what it does on the left, the control on the right.
	 *
	 * A row without a title holds a control that carries its own label; it takes the whole width.
	 *
	 * @param string $label       Title.
	 * @param string $input       The control's HTML.
	 * @param string $description Optional help text.
	 */
	private function row( $label, $input, $description = '' ) {
		if ( '' === $label ) {
			echo '<div class="cartwin-row cartwin-row-plain">' . $input . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the plugin's own helper.
			return;
		}

		echo '<div class="cartwin-row"><div class="cartwin-row-label"><strong>' . esc_html( $label ) . '</strong>';
		if ( '' !== $description ) {
			echo '<p class="cartwin-row-note">' . esc_html( $description ) . '</p>';
		}
		echo '</div><div class="cartwin-row-input">' . $input . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the plugin's own helper.
	}

	/**
	 * A yes/no setting, as a switch on the right of its row.
	 *
	 * @param string $name        Setting key.
	 * @param string $label       Title.
	 * @param mixed  $checked     Whether it is on.
	 * @param string $description Optional help text.
	 */
	private function toggle( $name, $label, $checked, $description = '' ) {
		$this->row(
			$label,
			'<label class="cartwin-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $checked, true, false ) . '/><span class="cartwin-switch-track"></span><span class="screen-reader-text">' . esc_html( $label ) . '</span></label>',
			$description
		);
	}

	/**
	 * A title between the settings of a section.
	 *
	 * @param string $title       Title.
	 * @param string $description Optional text under the title.
	 */
	private function heading( $title, $description = '' ) {
		echo '<div class="cartwin-heading"><h3>' . esc_html( $title ) . '</h3>';
		if ( '' !== $description ) {
			echo '<p>' . esc_html( $description ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * A text, number, email or password input.
	 *
	 * @param string $name  Setting key.
	 * @param mixed  $value Value.
	 * @param string $type  Input type.
	 * @param array  $attrs Extra attributes, e.g. array( 'min' => 1, 'step' => 1 ).
	 * @return string
	 */
	private function input( $name, $value, $type = 'text', array $attrs = array() ) {
		$class = isset( $attrs['class'] ) && is_string( $attrs['class'] ) ? $attrs['class'] : 'regular-text';
		unset( $attrs['class'] );

		$extra = '';
		foreach ( $attrs as $key => $attr ) {
			$extra .= ' ' . sanitize_key( $key ) . '="' . esc_attr( $attr ) . '"';
		}

		return '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="' . esc_attr( $class ) . '"' . $extra . '/>';
	}

	/**
	 * A checkbox with its label.
	 *
	 * @param string $name    Setting key.
	 * @param string $label   Label.
	 * @param mixed  $checked Whether it is ticked.
	 * @return string
	 */
	private function checkbox( $name, $label, $checked ) {
		return '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $checked, true, false ) . '/> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * A dropdown.
	 *
	 * @param string $name    Setting key.
	 * @param array  $options Value => label.
	 * @param mixed  $value   Selected value.
	 * @return string
	 */
	private function select( $name, array $options, $value, $extra = '' ) {
		$id = 'cartwin_' . $name;
		$html = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" ' . $extra . '>';
		foreach ( $options as $option_value => $label ) {
			$html .= '<option value="' . esc_attr( $option_value ) . '" ' . selected( (string) $value, (string) $option_value, false ) . '>' . esc_html( $label ) . '</option>';
		}

		return $html . '</select>';
	}

	/**
	 * A multi-line text input.
	 *
	 * @param string $name  Setting key.
	 * @param mixed  $value Value.
	 * @param int    $rows  Height in rows.
	 * @return string
	 */
	private function textarea( $name, $value, $rows = 5 ) {
		return '<textarea name="' . esc_attr( $name ) . '" class="large-text code" rows="' . (int) $rows . '">' . esc_textarea( $value ) . '</textarea>';
	}

	/**
	 * A WordPress rich-text editor. Prints directly, so call it while output is buffered.
	 *
	 * @param string $name  Setting key.
	 * @param mixed  $value Value.
	 */
	private function editor( $name, $value ) {
		wp_editor(
			(string) $value,
			'cartwin_editor_' . $name,
			array(
				'textarea_name' => $name,
				'textarea_rows' => 8,
				'media_buttons' => false,
				'teeny'         => true,
				'quicktags'     => true,
			)
		);
	}

	/**
	 * The store's WordPress roles as checkboxes.
	 *
	 * @param array $checked Ticked roles.
	 * @return string
	 */
	private function roles( array $checked ) {
		$html = '';
		foreach ( wp_roles()->roles as $role => $details ) {
			$html .= '<label><input type="checkbox" name="ignored_roles[]" value="' . esc_attr( $role ) . '" ' . checked( in_array( $role, $checked, true ), true, false ) . '/> ' . esc_html( $details['name'] ) . '</label>';
		}

		return '<div class="cartwin-checks">' . $html . '</div>';
	}

	/* ------------------------------------------------------------------ *
	 * Sections
	 * ------------------------------------------------------------------ */

	/**
	 * General.
	 *
	 * @param array $s Settings.
	 */
	private function tab_general( array $s ) {
		// The language applies at once: picking another one submits this form, so the page
		// reloads already speaking it. data-init keeps the browser's restored value from
		// submitting on its own when the page merely loads.
		$languages = array( '' => __( 'Automatic (detected)', 'cartwin' ) ) + CartWin_Settings::languages();
		$ui_now    = CartWin_Settings::ui_locale();

		$this->row(
			__( 'Language', 'cartwin' ),
			'<select name="ui_language" id="cartwin_ui_language" data-init="' . esc_attr( $ui_now ) . '" onchange="if (this.value !== this.getAttribute(\'data-init\')) { this.form.requestSubmit ? this.form.requestSubmit() : HTMLFormElement.prototype.submit.call(this.form); }">'
				. implode(
					'',
					array_map(
						function ( $locale, $label ) use ( $ui_now ) {
							return '<option value="' . esc_attr( $locale ) . '"' . selected( $ui_now, $locale, false ) . '>' . esc_html( $label ) . '</option>';
						},
						array_keys( $languages ),
						array_values( $languages )
					)
				)
				. '</select>',
			__( 'The language of these screens. Picking one saves the form at once and the screen reloads speaking it. "Automatic" follows the admin profile, then the site language, then the browser, and falls back to English.', 'cartwin' )
		);
		$this->toggle( 'enabled', __( 'Track abandoned carts', 'cartwin' ), $s['enabled'], __( 'Switch off to pause everything: no carts are recorded and no messages are sent.', 'cartwin' ) );
		$this->toggle( 'capture_enabled', __( 'Checkout capture', 'cartwin' ), $s['capture_enabled'], __( 'Record the email address and phone number shoppers type on the checkout page.', 'cartwin' ) );
		$this->row( __( 'Abandoned after', 'cartwin' ), $this->input( 'cart_lost_minutes', $s['cart_lost_minutes'], 'number', array( 'min' => 1, 'max' => 1440 ) ) . ' ' . esc_html__( 'minutes without activity', 'cartwin' ), __( 'When a shopper comes back, the clock restarts.', 'cartwin' ) );
		$this->row( __( 'Lost after', 'cartwin' ), $this->input( 'cart_lost_days', $s['cart_lost_days'], 'number', array( 'min' => 1, 'max' => 365 ) ) . ' ' . esc_html__( 'days after it was abandoned', 'cartwin' ), __( 'A lost cart gets no more follow-ups. It stays in the reports.', 'cartwin' ) );
		$this->row( __( 'Engine runs', 'cartwin' ), $this->select( 'cron_minutes', array( 5 => __( 'Every 5 minutes', 'cartwin' ), 10 => __( 'Every 10 minutes', 'cartwin' ), 15 => __( 'Every 15 minutes', 'cartwin' ), 30 => __( 'Every 30 minutes', 'cartwin' ), 60 => __( 'Every hour', 'cartwin' ) ), $s['cron_minutes'] ) );
		$this->row( __( 'Messages per run', 'cartwin' ), $this->input( 'emails_per_run', $s['emails_per_run'], 'number', array( 'min' => 1, 'max' => 500 ) ), __( 'The engine sends at most this many messages per run; the rest follow in the next run.', 'cartwin' ) );
		$this->row( __( 'Do not track', 'cartwin' ), $this->roles( (array) $s['ignored_roles'] ), __( 'Carts of users with these roles are not recorded.', 'cartwin' ) );
		$this->toggle( 'log_enabled', __( 'Activity log', 'cartwin' ), $s['log_enabled'], __( 'Record every step of the flow in a daily log file: capture, abandoning, queueing, sending, restoring and errors, readable under Tools. The files contain customer email addresses, so keep them private.', 'cartwin' ) );
		$this->row( __( 'Log detail', 'cartwin' ), $this->select( 'log_level', array( 'debug' => __( 'Everything, including tracking events (best while tuning)', 'cartwin' ), 'info' => __( 'Key events only (capture, sending, recovering, errors)', 'cartwin' ) ), $s['log_level'] ) );
		$this->row( __( 'Keep logs for', 'cartwin' ), $this->input( 'log_retain_days', $s['log_retain_days'], 'number', array( 'min' => 1, 'max' => 365 ) ) . ' ' . esc_html__( 'days (older files are deleted automatically)', 'cartwin' ) );
		$this->toggle(
			'abilities_enabled',
			__( 'AI client access', 'cartwin' ),
			$s['abilities_enabled'],
			__( 'Let AI clients that support the WordPress Abilities API read the recovery numbers and change the timings. Off: no abilities are registered.', 'cartwin' )
		);
		$this->toggle( 'delete_data', __( 'Delete everything when the plugin is deleted', 'cartwin' ), $s['delete_data'], __( 'Carts, messages, templates and settings go with the plugin.', 'cartwin' ) );
	}

	/**
	 * Emails.
	 *
	 * @param array $s Settings.
	 */
	private function tab_emails( array $s ) {
		$this->toggle(
			'sending_enabled',
			__( 'Send follow-ups', 'cartwin' ),
			$s['sending_enabled'],
			__( 'By email, and by SMS or WhatsApp once those are switched on in their sections. While this is off, carts are still recorded. When you switch it on, carts that are abandoned right now receive their due follow-ups too — the overdue ones go out one after another, not all at once.', 'cartwin' )
		);
		$this->row( __( '"From" name', 'cartwin' ), $this->input( 'from_name', $s['from_name'] ) );
		$this->row( __( '"From" email', 'cartwin' ), $this->input( 'from_email', $s['from_email'], 'email', array( 'placeholder' => __( 'Empty: the sender of your mail system', 'cartwin' ) ) ), __( 'Optional. Use an address on this domain, or your mail provider may reject the mails. Leave it empty to send from the address your mail system uses.', 'cartwin' ) );
		$this->row( __( '"Reply to" email', 'cartwin' ), $this->input( 'reply_to', $s['reply_to'], 'email' ), __( 'Where replies to a follow-up go. It is always sent along, even when it is the same as the "From" address.', 'cartwin' ) );
		$this->toggle( 'use_woo_style', __( 'WooCommerce email design', 'cartwin' ), $s['use_woo_style'], __( 'Wrap follow-up emails in the design of the store\'s WooCommerce emails.', 'cartwin' ) );
		$this->row(
			__( 'Send the store a copy', 'cartwin' ),
			$this->select( 'admin_copy', array( 'none' => __( 'No copy', 'cartwin' ), 'bcc' => __( 'As a hidden copy (Bcc)', 'cartwin' ), 'cc' => __( 'As a visible copy (Cc)', 'cartwin' ) ), $s['admin_copy'] )
			. ' ' . $this->input( 'admin_copy_address', $s['admin_copy_address'], 'email', array( 'placeholder' => __( 'Copy to', 'cartwin' ), 'style' => 'max-width:260px;' ) )
		);
		$this->toggle( 'notify_recovered', __( 'Email me when a cart is recovered', 'cartwin' ), $s['notify_recovered'] );
		$this->row( __( 'Send it to', 'cartwin' ), $this->input( 'notify_address', $s['notify_address'], 'email' ) );
		$this->toggle( 'open_tracking', __( 'Open tracking', 'cartwin' ), $s['open_tracking'], __( 'Record when an email is opened. Open counts are estimates: many mail clients block tracking images.', 'cartwin' ) );
		$this->toggle( 'click_tracking', __( 'Click tracking', 'cartwin' ), $s['click_tracking'], __( 'Record which links in an email are clicked.', 'cartwin' ) );
		$this->heading( __( 'Orders', 'cartwin' ), __( 'A cart stops receiving follow-ups when its customer places an order with one of these statuses that contains the same items.', 'cartwin' ) );
		$statuses = '';
		foreach ( cartwin_order_statuses() as $status => $label ) {
			if ( 'checkout-draft' === $status ) {
				continue;
			}
			$statuses .= '<label><input type="checkbox" name="exclude_order_statuses[]" value="' . esc_attr( $status ) . '" ' . checked( in_array( $status, (array) $s['exclude_order_statuses'], true ), true, false ) . '/> ' . esc_html( $label ) . '</label>';
		}
		$this->row( __( 'Order statuses that count as a purchase', 'cartwin' ), '<div class="cartwin-checks">' . $statuses . '</div>' );
		$this->heading( __( 'Out-of-stock items', 'cartwin' ), __( 'Instead of reminding someone about items they cannot buy, send this email once and stop the sequence.', 'cartwin' ) );
		$this->toggle( 'oos_enabled', __( 'Out-of-stock notice', 'cartwin' ), $s['oos_enabled'], __( 'Send a notice when an item in an abandoned cart is out of stock.', 'cartwin' ) );
		$this->row( __( 'Notice subject', 'cartwin' ), $this->input( 'oos_subject', $s['oos_subject'], 'text', array( 'class' => 'large-text' ) ) );
		$this->row( '', $this->editor( 'oos_body', $s['oos_body'] ) );
	}

	/**
	 * Coupons.
	 *
	 * @param array $s Settings.
	 */
	private function tab_coupons( array $s ) {
		$this->row(
			__( 'Coupons in follow-ups', 'cartwin' ),
			$this->select(
				'coupon_mode',
				array(
					'none'   => __( 'No coupons', 'cartwin' ),
					'auto'   => __( 'A unique, time-limited coupon per cart', 'cartwin' ),
					'custom' => __( 'One fixed coupon code for everyone', 'cartwin' ),
				),
				$s['coupon_mode']
			),
			sprintf(
				/* translators: merge tag */
				esc_html__( 'Templates show the code with the %s merge tag. A template that does not use it simply has no coupon.', 'cartwin' ),
				'{{cart.coupon_code}}'
			)
		);
		$this->row( __( 'Fixed coupon code', 'cartwin' ), $this->input( 'coupon_custom_code', $s['coupon_custom_code'] ), __( 'Create the coupon under Marketing → Coupons first, then type its code here.', 'cartwin' ) );
		$this->heading( __( 'Unique coupons', 'cartwin' ), __( 'These apply to the coupons CartWin creates for each cart.', 'cartwin' ) );
		$this->row( __( 'Discount', 'cartwin' ), $this->input( 'coupon_amount', $s['coupon_amount'], 'number', array( 'min' => 0, 'step' => '0.01' ) ) . ' ' . $this->select( 'coupon_type', array( 'percent' => __( 'percent of the cart', 'cartwin' ), 'fixed_cart' => __( 'fixed amount off the cart', 'cartwin' ) ), $s['coupon_type'] ) );
		$this->row( __( 'Valid for', 'cartwin' ), $this->input( 'coupon_expiry', $s['coupon_expiry'], 'number', array( 'min' => 0, 'max' => 365 ) ) . ' ' . $this->select( 'coupon_expiry_unit', array( 'hour' => __( 'hours', 'cartwin' ), 'day' => __( 'days', 'cartwin' ), 'week' => __( 'weeks', 'cartwin' ) ), $s['coupon_expiry_unit'] ), __( 'Enter 0 for no expiry.', 'cartwin' ) );
		$this->row(
			__( 'Code prefix', 'cartwin' ),
			$this->input( 'coupon_prefix', $s['coupon_prefix'] ),
			sprintf(
				/* translators: example code prefix */
				esc_html__( 'The rest of each code is random, for example %sK7M2PQ9R.', 'cartwin' ),
				$s['coupon_prefix']
			)
		);
		$this->row( __( 'Minimum cart value', 'cartwin' ), $this->input( 'coupon_min_amount', $s['coupon_min_amount'], 'number', array( 'min' => 0, 'step' => '0.01' ) ) );
		$this->row( __( 'Maximum cart value', 'cartwin' ), $this->input( 'coupon_max_amount', $s['coupon_max_amount'], 'number', array( 'min' => 0, 'step' => '0.01' ) ) );
		$this->row(
			__( 'Usage limit', 'cartwin' ),
			$this->input( 'coupon_usage_limit', $s['coupon_usage_limit'], 'number', array( 'min' => 1, 'max' => 100, 'style' => 'width:80px;' ) ) . ' ' . esc_html__( 'times in total, and at most once per customer', 'cartwin' )
		);
		$this->row( __( 'Options', 'cartwin' ), $this->checkbox( 'coupon_individual', __( 'Cannot be combined with other coupons', 'cartwin' ), $s['coupon_individual'] ) );
		$this->row( '', $this->checkbox( 'coupon_free_shipping', __( 'Also allows free shipping', 'cartwin' ), $s['coupon_free_shipping'] ) );
		$this->row( '', $this->checkbox( 'coupon_exclude_sale', __( 'Not valid for sale items', 'cartwin' ), $s['coupon_exclude_sale'] ) );
		$this->row( '', $this->checkbox( 'coupon_products_only', __( 'Only valid for the items that were in the abandoned cart', 'cartwin' ), $s['coupon_products_only'] ) );
		$this->toggle( 'coupon_auto_delete', __( 'Delete expired coupons automatically', 'cartwin' ), $s['coupon_auto_delete'] );
	}

	/**
	 * Consent.
	 *
	 * @param array $s Settings.
	 */
	private function tab_consent( array $s ) {
		$this->toggle( 'gdpr_enabled', __( 'Ask guests for consent before recording their email address', 'cartwin' ), $s['gdpr_enabled'], __( 'A checkbox appears on the checkout page. Guests who do not tick it are not recorded.', 'cartwin' ) );
		$this->row( __( 'Email consent text', 'cartwin' ), $this->input( 'gdpr_message', $s['gdpr_message'], 'text', array( 'class' => 'large-text' ) ) );
		$this->toggle( 'gdpr_phone_enabled', __( 'Ask for separate consent before recording phone numbers', 'cartwin' ), $s['gdpr_phone_enabled'], __( 'Text marketing usually needs its own consent. Leave this on unless your legal advice says otherwise.', 'cartwin' ) );
		$this->row( __( 'Phone consent text', 'cartwin' ), $this->input( 'gdpr_phone_message', $s['gdpr_phone_message'], 'text', array( 'class' => 'large-text' ) ) );
	}

	/**
	 * SMS.
	 *
	 * @param array $s Settings.
	 */
	private function tab_sms( array $s ) {
		$this->toggle( 'sms_enabled', __( 'Send follow-ups by SMS', 'cartwin' ), $s['sms_enabled'], __( 'Off until you switch it on. Only carts with a phone number receive SMS, and text messaging needs the shopper\'s consent in most countries.', 'cartwin' ) );
		$this->row( __( 'Provider', 'cartwin' ), $this->select( 'sms_provider', array( 'twilio' => __( 'Twilio', 'cartwin' ), 'http' => __( 'Other gateway with a JSON API', 'cartwin' ) ), $s['sms_provider'] ) );
		$this->row( __( 'Account SID', 'cartwin' ), $this->input( 'sms_account_sid', $s['sms_account_sid'] ) );
		$this->row( __( 'Auth token', 'cartwin' ), $this->input( 'sms_auth_token', $s['sms_auth_token'], 'password' ) );
		$this->row( __( 'Default country code', 'cartwin' ), '+' . $this->input( 'sms_default_cc', $s['sms_default_cc'], 'text', array( 'style' => 'width:80px;' ) ), __( 'Added in front of phone numbers typed without a country code. 1 for the US and Canada.', 'cartwin' ) );
		$this->heading( __( 'Twilio', 'cartwin' ) );
		$this->row( __( 'Sender', 'cartwin' ), $this->input( 'sms_from', $s['sms_from'] ), __( 'Your Twilio phone number or messaging service ID, in E.164 format.', 'cartwin' ) );
		$this->row( __( 'STOP replies', 'cartwin' ), '<code>' . esc_html( add_query_arg( CartWin_Links::SMS_EVENT, '1', home_url( '/' ) ) ) . '</code>', __( 'Enter this URL as the "A MESSAGE COMES IN" webhook of your Twilio number. Shoppers who reply STOP are unsubscribed.', 'cartwin' ) );
		$this->heading( __( 'Other gateway', 'cartwin' ), __( 'A JSON request is sent to the URL. Use {to}, {from} and {message} where the values go.', 'cartwin' ) );
		$this->row( __( 'Gateway URL', 'cartwin' ), $this->input( 'sms_http_url', $s['sms_http_url'], 'text', array( 'class' => 'large-text', 'placeholder' => 'https://gateway.example.com/sms' ) ) );
		$this->row( __( 'Request body', 'cartwin' ), $this->textarea( 'sms_http_body', $s['sms_http_body'], 4 ), __( 'Example: {"to": "{to}", "from": "{from}", "text": "{message}"}', 'cartwin' ) );
		$this->row( __( 'Opt-out hint', 'cartwin' ), $this->input( 'sms_optout_text', $s['sms_optout_text'], 'text', array( 'class' => 'large-text' ) ), __( 'Appended to every SMS whose text does not yet say how to opt out. Leave empty for none.', 'cartwin' ) );
	}

	/**
	 * WhatsApp.
	 *
	 * @param array $s Settings.
	 */
	private function tab_whatsapp( array $s ) {
		$this->toggle( 'wa_enabled', __( 'Send follow-ups by WhatsApp', 'cartwin' ), $s['wa_enabled'], __( 'Off until you switch it on. Works with the WhatsApp Business Cloud API from Meta, and requires that shoppers opted in before you message them.', 'cartwin' ) );
		$this->row( __( 'API version', 'cartwin' ), $this->input( 'wa_version', $s['wa_version'] ), __( 'As shown in your Meta developer dashboard, for example v22.0.', 'cartwin' ) );
		$this->row( __( 'Phone number ID', 'cartwin' ), $this->input( 'wa_phone_number_id', $s['wa_phone_number_id'] ), __( 'Found under WhatsApp Manager → API setup. It is not the phone number itself.', 'cartwin' ) );
		$this->row( __( 'Access token', 'cartwin' ), $this->input( 'wa_token', $s['wa_token'], 'password' ), __( 'Use a permanent token from a system user.', 'cartwin' ) );
	}

	/**
	 * Webhooks.
	 *
	 * @param array $s Settings.
	 */
	private function tab_webhooks( array $s ) {
		$this->row( __( 'Cart abandoned', 'cartwin' ), $this->input( 'webhook_abandoned_url', $s['webhook_abandoned_url'], 'url', array( 'class' => 'large-text', 'placeholder' => 'https://hooks.zapier.com/…' ) ) );
		$this->row( __( 'Message sent', 'cartwin' ), $this->input( 'webhook_sent_url', $s['webhook_sent_url'], 'url', array( 'class' => 'large-text' ) ) );
		$this->row( __( 'Cart recovered', 'cartwin' ), $this->input( 'webhook_recovered_url', $s['webhook_recovered_url'], 'url', array( 'class' => 'large-text' ) ) );
		$this->row(
			__( 'Signing secret', 'cartwin' ),
			$this->input( 'webhook_secret', $s['webhook_secret'] ),
			__( 'Each request is signed with this secret in the X-CartWin-Signature header. Leave empty to use a secret generated from your site.', 'cartwin' )
		);
		$this->row( '', '<p class="description">' . esc_html__( 'Zapier, Make, n8n and OttoKit can all receive these requests: start your automation with a "Webhook" or "HTTP request" trigger.', 'cartwin' ) . '</p>' );
	}

	/**
	 * Weekly summary.
	 *
	 * @param array $s Settings.
	 */
	private function tab_weekly( array $s ) {
		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[ $i ] = $GLOBALS['wp_locale']->get_weekday( $i );
		}

		$this->toggle( 'weekly_enabled', __( 'Email me a summary once a week', 'cartwin' ), $s['weekly_enabled'] );
		$this->row( __( 'Send on', 'cartwin' ), $this->select( 'weekly_day', $days, $s['weekly_day'] ) );
		$this->row( __( 'Send to', 'cartwin' ), $this->input( 'weekly_address', $s['weekly_address'], 'email' ) );
	}
}
