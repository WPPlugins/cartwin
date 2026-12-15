<?php
/**
 * The classic admin interface: menu, actions, notices and the CSV exports.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Admin {

	const NONCE_ACTION = 'cartwin_nonce';
	const ACTION       = 'cartwin_action';
	const CAPABILITY   = 'manage_woocommerce';

	/**
	 * The one page of the plugin every screen lives on.
	 */
	const PAGE = 'cartwin';

	/**
	 * The query argument that names the tab of the top bar, and the one that names a section inside it.
	 */
	const TAB      = 'tab';
	const SECTION  = 'section';
	const CHANNEL  = 'channel';
	const EDIT     = 'edit';
	const VIEW     = 'view';

	/**
	 * @var CartWin_Admin|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Admin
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
	 * Wires the admin screens.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'wp_ajax_cartwin_product_search', array( $this, 'product_search' ) );
		add_action( 'wp_ajax_cartwin_preview', array( $this, 'preview' ) );

		CartWin_Admin_Promo::instance()->register();

		// Links from before the screens became tabs have to be answered while the site loads: WordPress
		// looks the page up and refuses an unknown one with "not allowed" before "admin_init" runs.
		if ( isset( $GLOBALS['pagenow'] ) && 'admin.php' === $GLOBALS['pagenow'] ) {
			add_action( 'init', array( $this, 'redirect_old_links' ) );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Addresses
	 * ------------------------------------------------------------------ */

	/**
	 * The tabs of the top bar.
	 *
	 * @return array Tab id => title.
	 */
	public static function tabs() {
		return array(
			'dashboard' => __( 'Dashboard', 'cartwin' ),
			'carts'     => __( 'Carts', 'cartwin' ),
			'templates' => __( 'Templates', 'cartwin' ),
			'messages'  => __( 'Message Log', 'cartwin' ),
			'insights'  => __( 'Insights', 'cartwin' ),
			'products'  => __( 'Products', 'cartwin' ),
			'rules'     => __( 'Rules', 'cartwin' ),
			'tools'     => __( 'Tools', 'cartwin' ),
			'settings'  => __( 'Settings', 'cartwin' ),
			'help'      => __( 'Help', 'cartwin' ),
		);
	}

	/**
	 * The tabs that sit under "Reports" in the top bar.
	 *
	 * @return array
	 */
	public static function report_tabs() {
		return array( 'messages', 'insights', 'products' );
	}

	/**
	 * The tab the request is on, or an empty string when it names none.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tab = isset( $_GET[ self::TAB ] ) && is_string( $_GET[ self::TAB ] ) ? sanitize_key( wp_unslash( $_GET[ self::TAB ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return isset( self::tabs()[ $tab ] ) ? $tab : '';
	}

	/**
	 * Link to one of the plugin's tabs.
	 *
	 * @param string $tab  Tab id.
	 * @param array  $args Extra query arguments.
	 * @return string
	 */
	public static function url( $tab, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE, self::TAB => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Link that runs one of the plugin's actions and returns to a tab.
	 *
	 * @param string $action Action name.
	 * @param array  $args   Extra query arguments.
	 * @param string $tab    Tab the link points back to.
	 * @return string
	 */
	public static function action_url( $action, array $args = array(), $tab = 'tools' ) {
		return wp_nonce_url( self::url( $tab, array_merge( array( self::ACTION => $action ), $args ) ), self::NONCE_ACTION );
	}

	/**
	 * The channels the store uses: email always, the others once they are switched on in the settings.
	 *
	 * @return array Channel id => label.
	 */
	public static function channels() {
		$channels = array( 'email' => __( 'Email', 'cartwin' ) );
		foreach ( array( 'sms', 'whatsapp' ) as $id ) {
			$channel = CartWin_Channel::get( $id );
			if ( $channel && $channel->is_enabled() ) {
				$channels[ $id ] = $channel->get_label();
			}
		}

		return $channels;
	}

	/**
	 * The name of a channel, whether the store uses it or not.
	 *
	 * @param string $id Channel id.
	 * @return string
	 */
	public static function channel_label( $id ) {
		$labels = self::channels();
		if ( isset( $labels[ $id ] ) ) {
			return $labels[ $id ];
		}
		$channel = CartWin_Channel::get( $id );

		return $channel ? $channel->get_label() : ucfirst( (string) $id );
	}

	/**
	 * The tab of the templates list of a channel.
	 *
	 * @param string $channel Channel id.
	 * @return array Arguments for CartWin_Admin::url().
	 */
	public static function templates_args( $channel ) {
		return 'email' === $channel ? array() : array( self::CHANNEL => $channel );
	}

	/* ------------------------------------------------------------------ *
	 * Menu
	 * ------------------------------------------------------------------ */

	/**
	 * Adds the one menu entry of the plugin. The screens are tabs of that page, not menu entries.
	 */
	public function menu() {
		add_menu_page( __( 'CartWin', 'cartwin' ), __( 'CartWin', 'cartwin' ), self::CAPABILITY, self::PAGE, array( $this, 'page' ), 'dashicons-cart', 55.7 );

		// WordPress repeats a top-level entry as its first submenu entry; there is nothing to list under it.
		remove_submenu_page( self::PAGE, self::PAGE );
	}

	/**
	 * Marks the body of the plugin's page, so the stylesheet can shape the whole screen.
	 *
	 * @param string $classes Classes WordPress gives the body.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( self::PAGE === ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the page name decides a CSS class.
			$classes .= ' cartwin-screen';
		}

		return $classes;
	}

	/**
	 * Leads a link from before the screens became tabs (or from the plugin's working title) to the tab of today.
	 * Whatever else the link carries (a cart number, a channel, a period) goes along.
	 */
	public function redirect_old_links() {
		if ( ! isset( $_GET['page'] ) || ! is_string( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a redirect only.
			return;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// What the old link carries, read from the link itself.
		$link = function ( $key ) {
			return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		};
		$edit = absint( $link( 'id' ) ) ? (string) absint( $link( 'id' ) ) : 'new';

		// Historical addresses: the two working titles "ccr" and "cartback", and the page itself
		// under its first name. Each maps to the tab of today.
		$tab_of = function () use ( $link ) {
			$tab = $link( self::TAB );
			return isset( self::tabs()[ $tab ] ) ? $tab : 'dashboard';
		};
		$old = array(
			'cartback'                      => array( $tab_of() ),
			'cartback-carts'                => array( 'carts' ),
			'cartback-cart-view'            => array( 'carts', array( self::VIEW => 'cart' ) ),
			'cartback-templates'            => array( 'templates' ),
			'cartback-templates-sms'        => array( 'templates', array( self::CHANNEL => 'sms' ) ),
			'cartback-templates-whatsapp'   => array( 'templates', array( self::CHANNEL => 'whatsapp' ) ),
			'cartback-template-edit'        => array( 'templates', array( self::EDIT => $edit, self::CHANNEL => sanitize_key( $link( self::CHANNEL ) ) ) ),
			'cartback-messages'             => array( 'messages' ),
			'cartback-insights'             => array( 'insights' ),
			'cartback-products'             => array( 'products' ),
			'cartback-rules'                => array( 'rules' ),
			'cartback-rule-edit'            => array( 'rules', array( self::EDIT => $edit ) ),
			'cartback-settings'             => array( 'settings', array( self::SECTION => sanitize_key( $link( self::TAB ) ) ) ),
			'cartback-tools'                => array( 'tools' ),
			'ccr'                           => array( 'dashboard' ),
			'ccr-carts'                     => array( 'carts' ),
			'ccr-cart-view'                 => array( 'carts', array( self::VIEW => 'cart' ) ),
			'ccr-templates'                 => array( 'templates' ),
			'ccr-templates-sms'             => array( 'templates', array( self::CHANNEL => 'sms' ) ),
			'ccr-templates-whatsapp'        => array( 'templates', array( self::CHANNEL => 'whatsapp' ) ),
			'ccr-template-edit'             => array( 'templates', array( self::EDIT => $edit, self::CHANNEL => sanitize_key( $link( self::CHANNEL ) ) ) ),
			'ccr-messages'                  => array( 'messages' ),
			'ccr-insights'                  => array( 'insights' ),
			'ccr-products'                  => array( 'products' ),
			'ccr-rules'                     => array( 'rules' ),
			'ccr-rule-edit'                 => array( 'rules', array( self::EDIT => $edit ) ),
			'ccr-settings'                  => array( 'settings', array( self::SECTION => sanitize_key( $link( self::TAB ) ) ) ),
			'ccr-tools'                     => array( 'tools' ),
		);
		if ( ! isset( $old[ $page ] ) ) {
			return;
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		// "tab" named a section of the settings in the old links; it must not override the tab of today.
		// Only short text values travel along, sanitized: nothing from the link reaches the redirect raw.
		$get  = array_filter( array_diff_key( map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ), array( 'page' => '', self::TAB => '' ) ), function ( $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '' !== $value && ! is_array( $value );
		} );
		$args = array_filter( array_merge( $get, isset( $old[ $page ][1] ) ? $old[ $page ][1] : array() ), function ( $value ) {
			return '' !== $value;
		} );

		wp_safe_redirect( self::url( $old[ $page ][0], $args ), 301 );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Actions
	 * ------------------------------------------------------------------ */

	/**
	 * Runs the action named in the request, if any, and answers with a redirect,
	 * a notice or a download.
	 */
	public function handle() {
		if ( ! isset( $_REQUEST[ self::ACTION ] ) || ! is_string( $_REQUEST[ self::ACTION ] ) ) {
			return;
		}
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage cart recovery.', 'cartwin' ), '', array( 'response' => 403 ) );
		}

		$action = sanitize_key( wp_unslash( $_REQUEST[ self::ACTION ] ) );

		// The list forms carry WordPress' own nonce of their table ("bulk-cartwin-carts",
		// "bulk-cartwin-messages", "bulk-cartwin-products") next to ours, and PHP keeps only the
		// last one posted. Ours is accepted for every action; a table's nonce only for the filter
		// and bulk form it belongs to. Anything else dies with WordPress' standard "expired" message.
		$nonce = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		$valid = '' !== $nonce && wp_verify_nonce( $nonce, self::NONCE_ACTION );
		if ( ! $valid && 'carts_bulk' === $action && '' !== $nonce ) {
			foreach ( array( 'bulk-cartwin-carts', 'bulk-cartwin-messages', 'bulk-cartwin-products' ) as $table ) {
				if ( wp_verify_nonce( $nonce, $table ) ) {
					$valid = true;
					break;
				}
			}
		}
		if ( ! $valid ) {
			check_admin_referer( self::NONCE_ACTION );
		}

		if ( ! CartWin_Install::ready() ) {
			wp_die( esc_html__( 'CartWin is paused until its database tables are complete. The notice on the admin screens says what is missing.', 'cartwin' ), '', array( 'response' => 503 ) );
		}

		$data   = CartWin_Data::instance();

		// Every action of the store owner is on record: who changed what, and when.
		$who = wp_get_current_user();
		CartWin_Logger::info(
			'admin',
			'Action: ' . $action,
			array(
				'user'    => $who ? (string) $who->user_login : '',
				'id'      => $this->request_int( 'id' ),
				'type'    => $this->request_text( 'type' ),
				'channel' => $this->request_text( 'channel' ),
				'carts'   => isset( $_POST['cart_ids'] ) && is_array( $_POST['cart_ids'] ) ? count( $_POST['cart_ids'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
			)
		);

		switch ( $action ) {
			case 'export':
				$this->export_csv();
				return;

			case 'cart_delete':
				$data->delete_cart( $this->request_int( 'id' ) );
				$this->flash( 'success', __( 'Cart deleted.', 'cartwin' ) );
				$this->redirect( 'carts' );
				return;

			case 'cart_lost':
				$data->mark_lost_cart( $this->request_int( 'id' ) );
				$this->flash( 'success', __( 'Cart marked as lost. No more follow-ups will be sent for it.', 'cartwin' ) );
				$this->redirect( 'carts' );
				return;

			case 'cart_unsubscribe':
				$data->unsubscribe_cart( $this->request_int( 'id' ) );
				$this->flash( 'success', __( 'The customer is unsubscribed. No more follow-ups will be sent to this address.', 'cartwin' ) );
				$this->redirect( 'carts' );
				return;

			case 'cart_send':
				$this->cart_send( $this->request_int( 'id' ) );
				$this->redirect( 'carts' );
				return;

			case 'carts_bulk':
				$this->carts_bulk();
				return;

			case 'message_retry':
				$this->message_retry( $this->request_int( 'id' ) );
				$this->redirect( 'messages' );
				return;

			case 'template_toggle':
			case 'template_delete':
			case 'template_duplicate':
				$this->template_quick_action( $action, $this->request_int( 'id' ) );
				return;

			case 'template_save':
				$this->save_template();
				return;

			case 'template_send_test':
				$this->send_test();
				return;

			case 'template_export':
				$this->export_templates( sanitize_key( $this->request_text( 'channel' ) ) );
				return;

			case 'template_import':
				$this->import_templates();
				return;

			case 'rule_save':
				$this->save_rule();
				return;

			case 'rule_toggle':
				$rule = $data->get_rule( $this->request_int( 'id' ) );
				if ( $rule ) {
					$rule['is_active'] = $rule['is_active'] ? 0 : 1;
					$data->save_rule( $rule['id'], $rule );
					$data->unplan_abandoned_carts();
				}
				$this->redirect( 'rules' );
				return;

			case 'rule_delete':
				$data->delete_rule( $this->request_int( 'id' ) );
				$data->unplan_abandoned_carts();
				$this->flash( 'success', __( 'Rule deleted.', 'cartwin' ) );
				$this->redirect( 'rules' );
				return;

			case 'settings_save':
				CartWin_Admin_Settings::instance()->save();
				return;

			case 'cron_run':
				$summary = CartWin_Scheduler::instance()->run( 'run now button' );
				$this->flash(
					'success',
					sprintf(
						/* translators: 1: abandoned carts, 2: queued messages, 3: sent messages, 4: lost carts */
						__( 'The engine ran: %1$d carts became abandoned, %2$d messages queued, %3$d sent, %4$d carts marked as lost.', 'cartwin' ),
						$summary['abandoned'],
						$summary['planned'],
						$summary['sent'],
						$summary['lost']
					)
				);
				$this->redirect( 'tools' );
				return;

			case 'coupons_purge':
				$count = CartWin_Coupon::purge_all();
				/* translators: placeholders are replaced with the values shown on the screen. */
				$this->flash( 'success', sprintf( _n( '%s coupon deleted.', '%s coupons deleted.', $count, 'cartwin' ), number_format_i18n( $count ) ) );
				$this->redirect( 'tools' );
				return;

			case 'legacy_import':
				$import = CartWin_Admin_Legacy_Import::instance()->import();
				$this->flash( $import['ok'] ? 'success' : 'error', $import['message'] );
				$this->redirect( 'tools' );
				return;

			case 'log_clear':
				$removed = CartWin_Logger::clear_all();
				CartWin_Logger::info( 'log', 'All log files were deleted from the Tools page', array( 'files' => $removed ) );
				/* translators: placeholders are replaced with the values shown on the screen. */
				$this->flash( 'success', sprintf( _n( '%s log file deleted.', '%s log files deleted.', $removed, 'cartwin' ), number_format_i18n( $removed ) ) );
				$this->redirect( 'tools' );
				return;

			case 'review_dismiss':
				update_option( CartWin_Admin_Promo::OPTION_DISMISSED, CARTWIN_VERSION, false );
				$this->redirect( 'dashboard' );
				return;

			case 'log_download':
				$date = $this->request_text( 'date' );
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! in_array( $date, wp_list_pluck( CartWin_Logger::files(), 'date' ), true ) ) {
					$this->flash( 'warning', __( 'That log file does not exist.', 'cartwin' ) );
					$this->redirect( 'tools' );
				}
				header( 'Content-Type: text/plain; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="cartwin-log-' . $date . '.txt"' );
				header( 'Cache-Control: no-cache, no-store, must-revalidate' );
				echo CartWin_Logger::plain( $date ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a plain-text download.
				exit;
		}
	}

	/**
	 * An integer from the request.
	 *
	 * The readers below are used two ways: by an action, after handle() checked
	 * the nonce of the form it came from, and by the read-only filters of a list.
	 *
	 * @param string $key Parameter name.
	 * @return int
	 */
	private function request_int( $key ) {
		return isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) ? absint( wp_unslash( $_REQUEST[ $key ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
	}

	/**
	 * An integer from the request that may be negative, such as a rule's priority.
	 *
	 * @param string $key Parameter name.
	 * @return int
	 */
	private function request_signed_int( $key ) {
		return isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) ? (int) wp_unslash( $_REQUEST[ $key ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see request_int(); the cast to int is the sanitization.
	}

	/**
	 * A short text from the request.
	 *
	 * @param string $key Parameter name.
	 * @return string
	 */
	private function request_text( $key ) {
		return isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see request_int().
	}

	/**
	 * Stores a notice for the next screen.
	 *
	 * @param string $type success, error or info.
	 * @param string $text Message.
	 */
	private function flash( $type, $text ) {
		set_transient( 'cartwin_flash_' . get_current_user_id(), array( 'type' => $type, 'text' => wp_kses_post( $text ) ), MINUTE_IN_SECONDS );
	}

	/**
	 * Goes to one of the plugin's tabs.
	 *
	 * @param string $tab  Tab id.
	 * @param array  $args Extra query arguments.
	 */
	private function redirect( $tab, array $args = array() ) {
		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}

	/**
	 * A notice, in the look of the page.
	 *
	 * @param string $type success, error, warning or info.
	 * @param string $text  Message. A little HTML is allowed.
	 */
	private static function alert( $type, $text ) {
		$allowed = array(
			'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array() ),
			'strong' => array(),
			'em'     => array(),
			'code'   => array(),
			'br'     => array(),
			'span'   => array( 'class' => array() ),
		);
		printf( '<div class="cartwin-alert cartwin-alert-%1$s">%3$s<p>%2$s</p></div>', esc_attr( $type ), wp_kses( $text, $allowed ), self::alert_icon( $type ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the plugin's own helper.
	}

	/**
	 * The mark in front of a notice.
	 *
	 * @param string $type success, error, warning or info.
	 * @return string SVG.
	 */
	private static function alert_icon( $type ) {
		$path = array(
			'success' => '<path d="M20 6L9 17l-5-5"/>',
			'error'   => '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.5"/>',
			'warning' => '<path d="M12 3.5L2.5 20h19L12 3.5zM12 10v4.5M12 17.5v.5"/>',
			'info'    => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.5v.5"/>',
		);

		return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( isset( $path[ $type ] ) ? $path[ $type ] : $path['info'] ) . '</svg>';
	}

	/**
	 * Shows the stored notice and the standing warnings, above the content of the tab.
	 */
	public function notices() {
		$flash = get_transient( 'cartwin_flash_' . get_current_user_id() );
		if ( $flash && is_array( $flash ) && ( ! empty( $flash['text'] ) || ! empty( $flash['key'] ) ) ) {
			delete_transient( 'cartwin_flash_' . get_current_user_id() );
			// A notice stored with a key is translated here, when it is shown: a language
			// change is saved by the same request that shows the notice.
			$text = isset( $flash['text'] ) ? (string) $flash['text'] : '';
			if ( ! empty( $flash['key'] ) ) {
				// Only the messages the plugin itself stores as a key; a literal, so translators see it.
				$known = array( 'Settings saved.' => __( 'Settings saved.', 'cartwin' ) );
				$key   = (string) $flash['key'];
				$text  = isset( $known[ $key ] ) ? $known[ $key ] : $text;
			}
			self::alert( isset( $flash['type'] ) && '' !== $flash['type'] ? (string) $flash['type'] : 'info', $text );
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		if ( CartWin_Settings::get( 'enabled' ) && ! CartWin_Settings::get( 'sending_enabled' ) ) {
			self::alert(
				'warning',
				sprintf(
					/* translators: %s: link to the settings */
					__( 'Carts are being tracked, but <strong>sending follow-ups is switched off</strong>. No customer receives emails, SMS or WhatsApp messages until you turn it on under %s.', 'cartwin' ),
					'<a href="' . esc_url( self::url( 'settings', array( self::SECTION => 'emails' ) ) ) . '">' . esc_html__( 'Settings → Emails', 'cartwin' ) . '</a>'
				)
			);
		}

		foreach ( array( CartWin_Channel::get( 'sms' ), CartWin_Channel::get( 'whatsapp' ) ) as $channel ) {
			if ( $channel->is_enabled() ) {
				foreach ( $channel->validate_settings() as $problem ) {
					self::alert( 'error', '<strong>' . esc_html( $channel->get_label() ) . ':</strong> ' . esc_html( $problem ) );
				}
			}
		}

		if ( CartWin_Settings::get( 'enabled' ) && class_exists( 'CartWin_Scheduler' ) && ! wp_next_scheduled( CartWin_Scheduler::EVENT ) ) {
			self::alert( 'error', __( 'The scheduled job of CartWin is missing, so no follow-ups can be sent. Save the settings once to schedule it again.', 'cartwin' ) );
		}

		// Two plugins that remind about the same carts would reach every customer twice.
		if ( CartWin_Settings::get( 'enabled' ) && CartWin_Settings::get( 'sending_enabled' ) && class_exists( 'CartWin_Admin_Legacy_Import' ) && CartWin_Admin_Legacy_Import::previous_plugin_active() ) {
			self::alert( 'error', sprintf(
				/* translators: %s: link to the Plugins page. */
				__( 'Another abandoned-cart plugin, "Cart Abandonment Recovery", is active as well, and both plugins would send follow-ups, so customers would receive every reminder twice. Please <a href="%s">deactivate that plugin on the Plugins page</a>.', 'cartwin' ),
				esc_url( admin_url( 'plugins.php' ) )
			) );
		}

		// One friendly ask for a rating, once the plugin has plainly been useful. Dismissible for good.
		if ( CartWin_Admin_Promo::instance()->should_suggest_review() ) {
			self::alert(
				'success',
				sprintf(
					/* translators: 1: link to the reviews, 2: link that opens a mail to the support address, 3: support email address */
					__( 'It looks like CartWin is working for your store. Would you take a minute to <a href="%1$s" target="_blank" rel="noopener">rate it &#9733;&#9733;&#9733;&#9733;&#9733;</a>? Every feature is free, and a good rating is what helps other store owners find it. If something doesn&#039;t work, <a href="%2$s">write to %3$s</a> with a screenshot and a description instead &mdash; it will be fixed.', 'cartwin' ),
					esc_url( CartWin_Admin_Promo::review_url() ),
					esc_url( CartWin_Admin_Promo::mailto() ),
					esc_html( CartWin_Admin_Promo::support_email() )
				)
				. ' <a href="' . esc_url( self::action_url( 'review_dismiss', array(), 'dashboard' ) ) . '" class="cartwin-dismiss">' . esc_html__( 'Dismiss, no thanks', 'cartwin' ) . '</a>'
			);
		}
	}

	/* ------------------------------------------------------------------ *
	 * Single actions
	 * ------------------------------------------------------------------ */

	/**
	 * Sends the next queued reminder of a cart at once, instead of waiting for the engine.
	 *
	 * @param int $cart_id Cart id.
	 */
	private function cart_send( $cart_id ) {
		$data = CartWin_Data::instance();
		$cart = $data->get_cart( $cart_id );

		if ( ! $cart ) {
			$this->flash( 'warning', __( 'Cart not found. It may have been deleted.', 'cartwin' ) );

			return;
		}
		if ( CartWin_Data::STATUS_ABANDONED !== $cart['status'] || $cart['unsubscribed'] ) {
			$this->flash( 'warning', __( 'Only an abandoned cart that is still subscribed can have its next reminder sent.', 'cartwin' ) );

			return;
		}

		$pending = array_values(
			array_filter(
				$data->get_cart_messages( $cart_id ),
				function ( $message ) {
					return CartWin_Data::MSG_PENDING === $message['status'];
				}
			)
		);
		if ( ! $pending && ! (int) $cart['planned'] ) {
			// The cart was never planned: queue it now, then send what became due.
			CartWin_Scheduler::instance()->plan_cart( $cart );
			$pending = array_values(
				array_filter(
					$data->get_cart_messages( $cart_id ),
					function ( $message ) {
						return CartWin_Data::MSG_PENDING === $message['status'];
					}
				)
			);
		}
		if ( ! $pending ) {
			$this->flash( 'info', __( 'Nothing is queued for this cart: everything it could receive was sent, skipped or cancelled.', 'cartwin' ) );

			return;
		}

		$next   = $pending[0];
		$active = $data->get_template( $next['template_id'] );
		$due    = $active && (int) $active['is_active'] ? $next : null;
		if ( ! $due ) {
			$this->flash( 'info', __( 'The next reminder of this cart belongs to an inactive template. Nothing was sent.', 'cartwin' ) );

			return;
		}

		$data->update_message( $next['id'], array( 'scheduled_at' => cartwin_now() ) );
		$outcome = CartWin_Scheduler::instance()->deliver( $next['id'], true );
		$who     = '' !== trim( (string) $cart['first_name'] . (string) $cart['last_name'] ) ? trim( $cart['first_name'] . ' ' . $cart['last_name'] ) : $cart['email'];

		if ( CartWin_Data::MSG_SENT === $outcome ) {
			/* translators: placeholders are replaced with the values shown on the screen. */
			$this->flash( 'success', sprintf( __( 'The reminder "%1$s" was sent to %2$s.', 'cartwin' ), $next['title'], $who ) );

			return;
		}
		$message = $data->get_message( $next['id'] );
		$this->flash(
			CartWin_Data::MSG_FAILED === $outcome ? 'error' : 'warning',
			sprintf(
				/* translators: %s: the reason from the message log */
				__( 'The reminder "%1$s" was not sent to %2$s: %3$s', 'cartwin' ),
				$next['title'],
				$who,
				$message ? ( '' !== $message['note'] ? $message['note'] : $message['status'] ) : $outcome
			)
		);
	}

	/**
	 * Applies the chosen bulk action to the selected carts.
	 *
	 * Runs from handle(), which checked the nonce of the list form before calling.
	 */
	private function carts_bulk() {
		if ( isset( $_POST['filter_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
			$this->apply_list_filters();
		}

		$ids   = array();
		if ( isset( $_POST['cart_ids'] ) && is_array( $_POST['cart_ids'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
			foreach ( $_POST['cart_ids'] as $id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- checked in handle(); each value is unslashed and cast to int below.
				$id = absint( wp_unslash( $id ) );
				if ( $id ) {
					$ids[] = $id;
				}
			}
		}
		$ids   = array_values( array_unique( $ids ) );
		$which = '';
		foreach ( array( 'action', 'action2' ) as $key ) {
			if ( isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) && ! in_array( $_REQUEST[ $key ], array( '-1', '' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in handle().
				$which = sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in handle().
			}
		}

		if ( ! $ids ) {
			$this->flash( 'warning', __( 'Select at least one cart first.', 'cartwin' ) );
			$this->redirect( 'carts' );
		}

		switch ( $which ) {
			case 'delete':
				foreach ( $ids as $id ) {
					CartWin_Data::instance()->delete_cart( $id );
				}
				/* translators: placeholders are replaced with the values shown on the screen. */
				$this->flash( 'success', sprintf( _n( '%s cart deleted.', '%s carts deleted.', count( $ids ), 'cartwin' ), number_format_i18n( count( $ids ) ) ) );
				break;
			case 'lost':
				foreach ( $ids as $id ) {
					CartWin_Data::instance()->mark_lost_cart( $id );
				}
				/* translators: placeholders are replaced with the values shown on the screen. */
				$this->flash( 'success', sprintf( _n( '%s cart marked as lost.', '%s carts marked as lost.', count( $ids ), 'cartwin' ), number_format_i18n( count( $ids ) ) ) );
				break;
			case 'export':
				$this->export_csv( $ids );
				return;
			default:
				$this->flash( 'warning', __( 'Choose a bulk action first.', 'cartwin' ) );
		}

		$this->redirect( 'carts' );
	}

	/**
	 * Turns the filters typed into a list into a shareable address and goes there.
	 *
	 * The filters sit in the same form as the bulk actions, so they arrive as
	 * POST. The list itself reads them from the query string.
	 *
	 * Runs from carts_bulk(), so from handle(), which checked the nonce of the form.
	 */
	private function apply_list_filters() {
		$args = array();
		foreach ( array( 'period', 'from', 'to', 'status', 'channel', 'msg', 's' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) && '' !== $_POST[ $key ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
				$args[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
			}
		}

		$tab = isset( $_POST[ self::TAB ] ) && is_string( $_POST[ self::TAB ] ) ? sanitize_key( wp_unslash( $_POST[ self::TAB ] ) ) : 'carts'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
		$this->redirect( in_array( $tab, array( 'carts', 'messages', 'products' ), true ) ? $tab : 'carts', $args );
	}

	/**
	 * Queues a failed message again.
	 *
	 * @param int $message_id Message id.
	 */
	private function message_retry( $message_id ) {
		$data    = CartWin_Data::instance();
		$message = $data->get_message( $message_id );
		$cart    = $message ? $data->get_cart( $message['cart_id'] ) : null;

		if ( ! $message || ! $cart || CartWin_Data::STATUS_ABANDONED !== $cart['status'] ) {
			$this->flash( 'warning', __( 'This message cannot be queued again: its cart is no longer abandoned.', 'cartwin' ) );

			return;
		}

		$data->update_message(
			$message_id,
			array(
				'status'       => CartWin_Data::MSG_PENDING,
				'scheduled_at' => cartwin_now(),
				'note'         => __( 'Queued again by hand.', 'cartwin' ),
			)
		);
		$this->flash( 'success', __( 'The message is queued for the next engine run.', 'cartwin' ) );
	}

	/**
	 * Activates, deletes or duplicates a template.
	 *
	 * @param string $action      template_toggle, template_delete or template_duplicate.
	 * @param int    $template_id Template id.
	 */
	private function template_quick_action( $action, $template_id ) {
		$data     = CartWin_Data::instance();
		$template = $data->get_template( $template_id );
		$channel  = $template ? $template['channel'] : 'email';

		if ( ! $template ) {
			$this->flash( 'warning', __( 'Template not found.', 'cartwin' ) );
		} elseif ( 'template_delete' === $action ) {
			$data->delete_template( $template_id );
			$data->unplan_abandoned_carts();
			$this->flash( 'success', __( 'Template deleted.', 'cartwin' ) );
		} elseif ( 'template_duplicate' === $action ) {
			unset( $template['id'], $template['created_at'], $template['updated_at'] );
			/* translators: placeholders are replaced with the values shown on the screen. */
			$template['name']       = trim( sprintf( __( '%s (copy)', 'cartwin' ), $template['name'] ) );
			$template['is_active']  = 0;
			$new                    = $data->save_template( 0, $template );
			$this->flash( false !== $new ? 'success' : 'error', false !== $new ? __( 'Template duplicated. The copy is inactive.', 'cartwin' ) : __( 'The template could not be duplicated.', 'cartwin' ) );
		} else {
			$template['is_active'] = $template['is_active'] ? 0 : 1;
			$data->save_template( $template_id, $template );
			$data->unplan_abandoned_carts();
		}

		$this->redirect( 'templates', self::templates_args( $channel ) );
	}

	/* ------------------------------------------------------------------ *
	 * Exports
	 * ------------------------------------------------------------------ */

	/**
	 * Sends a CSV file and exits.
	 *
	 * @param array $only_ids Restrict the cart export to these cart ids.
	 */
	private function export_csv( array $only_ids = array() ) {
		list( $filters, $view, $range ) = self::filters();
		$type  = sanitize_key( $this->request_text( 'type' ) );
		$local = 'Y-m-d H:i:s';
		$head  = array();
		$rows  = array();
		unset( $view );

		switch ( $type ) {
			case 'carts':
				$head = array( 'ID', 'Captured', 'Abandoned', 'Status', 'Recovered', 'Email', 'Phone', 'First name', 'Last name', 'Value', 'Currency', 'Items', 'Recovered order', 'Recovered total', 'Unsubscribed' );
				$carts = array();
				if ( $only_ids ) {
					foreach ( $only_ids as $id ) {
						$cart = CartWin_Data::instance()->get_cart( $id );
						if ( $cart ) {
							$carts[] = $cart;
						}
					}
				} else {
					$filters['per_page'] = 5000;
					$filters['offset']   = 0;
					$carts               = CartWin_Reports::get_carts( $filters );
				}
				foreach ( $carts as $cart ) {
					$names = array();
					foreach ( $cart['items'] as $item ) {
						if ( is_array( $item ) && ! empty( $item['product_id'] ) ) {
							$names[] = cartwin_clean_name( isset( $item['name'] ) ? $item['name'] : '#' . $item['product_id'] ) . ' x ' . ( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
						}
					}
					$rows[] = array(
						$cart['id'],
						$cart['cart_time'] ? cartwin_local_date( $cart['cart_time'], $local ) : '',
						$cart['abandoned_at'] ? cartwin_local_date( $cart['abandoned_at'], $local ) : '',
						$cart['recovered'] ? 'recovered' : $cart['status'],
						$cart['recovered'],
						self::csv_cell( $cart['email'] ),
						self::csv_cell( $cart['phone'] ),
						self::csv_cell( $cart['first_name'] ),
						self::csv_cell( $cart['last_name'] ),
						$cart['cart_total'],
						$cart['currency'],
						self::csv_cell( implode( ', ', $names ) ),
						$cart['recovered_order_id'],
						$cart['recovered_total'],
						$cart['unsubscribed'],
					);
				}
				break;
			case 'messages':
				$head = array( 'ID', 'Cart', 'Customer', 'Channel', 'Template', 'Subject', 'Status', 'Sent / due', 'Coupon', 'Opens', 'Clicks', 'Unsubscribed', 'Note' );
				$filters['per_page'] = 5000;
				$filters['offset']   = 0;
				foreach ( CartWin_Reports::get_messages( $filters ) as $message ) {
					$rows[] = array(
						$message['id'],
						$message['cart_id'],
						self::csv_cell( $message['email'] ),
						$message['channel'],
						$message['title'],
						$message['subject'],
						$message['status'],
						$message['sent_at'] ? cartwin_local_date( $message['sent_at'], $local ) : ( $message['scheduled_at'] ? cartwin_local_date( $message['scheduled_at'], $local ) : '' ),
						$message['coupon_code'],
						$message['open_count'],
						$message['click_count'],
						$message['unsubscribed_at'] ? cartwin_local_date( $message['unsubscribed_at'], $local ) : '',
						self::csv_cell( $message['note'] ),
					);
				}
				break;
			case 'products':
				$head = array( 'Product', 'Product ID', 'Abandoned', 'Recovered', 'Lost', 'Recovery rate', 'Recovered revenue' );
				foreach ( CartWin_Reports::export_products( $range[0], $range[1] ) as $row ) {
					$rows[] = array(
						self::csv_cell( cartwin_clean_name( $row['name'] ) ),
						$row['product_id'],
						$row['abandoned'],
						$row['recovered'],
						$row['lost'],
						$row['abandoned'] ? round( 100 * $row['recovered'] / $row['abandoned'], 1 ) . '%' : '',
						$row['revenue'],
					);
				}
				break;
			case 'insights':
				$head = array( 'Template', 'Channel', 'Sent', 'Opened', 'Open rate', 'Clicked', 'Click rate', 'Unsubscribed', 'Unsubscribe rate' );
				foreach ( CartWin_Reports::insights( $range[0], $range[1] ) as $row ) {
					$rows[] = array(
						$row['title'],
						$row['channel'],
						$row['sent'],
						$row['opened'],
						$row['sent'] ? round( 100 * $row['opened'] / $row['sent'], 1 ) . '%' : '',
						$row['clicked'],
						$row['sent'] ? round( 100 * $row['clicked'] / $row['sent'], 1 ) . '%' : '',
						$row['unsubscribed'],
						$row['sent'] ? round( 100 * $row['unsubscribed'] / $row['sent'], 1 ) . '%' : '',
					);
				}
				break;
			default:
				$this->flash( 'warning', __( 'Unknown export.', 'cartwin' ) );
				$this->redirect( 'tools' );
		}

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cart-recovery-' . $type . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, $head, ',', '"', '\\' );
		foreach ( $rows as $row ) {
			fputcsv( $out, $row, ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Keeps spreadsheet programs from running customer input as a formula.
	 *
	 * A cell that starts with "=", "+", "-" or "@" is prefixed with a quote.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	private static function csv_cell( $value ) {
		$value = (string) $value;

		return $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ? "'" . $value : $value;
	}

	/* ------------------------------------------------------------------ *
	 * Filters shared by the list screens
	 * ------------------------------------------------------------------ */

	/**
	 * Reads the list screens' filters from the query string.
	 *
	 * @return array Array( prepared filters, filters as chosen, period start and end ).
	 */
	public static function filters( $default_period = '30' ) {
		// The search box may hold an apostrophe: take WordPress' slashes off before anything reads it.
		$get  = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Recommended -- the read-only filters of a list; each value is sanitized below or by the report's filter handling.
		$text = function ( $key ) use ( $get ) {
			return isset( $get[ $key ] ) && is_scalar( $get[ $key ] ) ? sanitize_text_field( (string) $get[ $key ] ) : '';
		};
		$view = array(
			'period'  => $text( 'period' ),
			'from'    => $text( 'from' ),
			'to'      => $text( 'to' ),
			'status'  => $text( 'status' ),
			'channel' => $text( 'channel' ),
			'msg'     => $text( 'msg' ),
			's'       => $text( 's' ),
		);
		if ( ! in_array( $view['period'], array( '7', '30', '90', 'all', 'custom' ), true ) ) {
			$view['period'] = $default_period;
		}

		if ( isset( $get['msg'] ) ) {
			$get['status'] = $get['msg'];
		}

		$prepared = CartWin_Reports::filter_args( $get, $default_period );

		return array( $prepared, $view, array( $prepared['from'], $prepared['to'] ) );
	}

	/* ------------------------------------------------------------------ *
	 * Assets
	 * ------------------------------------------------------------------ */

	/**
	 * Loads the admin stylesheet and script on the plugin's page.
	 *
	 * @param string $hook Current admin screen.
	 */
	public function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}

		wp_enqueue_style( 'cartwin-admin', CARTWIN_URL . 'admin/css/admin.css', array(), cartwin_asset_version( 'admin/css/admin.css' ) );
		wp_enqueue_script( 'cartwin-admin', CARTWIN_URL . 'admin/js/admin.js', array(), cartwin_asset_version( 'admin/js/admin.js' ), true );
		wp_localize_script(
			'cartwin-admin',
			'cartwinAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cartwin_ajax' ),
				'search'      => __( 'Search products…', 'cartwin' ),
				'confirm'     => __( 'Are you sure?', 'cartwin' ),
				'newTemplate' => self::url( 'templates', array( self::EDIT => 'new' ) ),
			)
		);

		// The rich-text editor belongs to the template editor and to the out-of-stock email of the settings.
		if ( ( 'templates' === self::current_tab() && $this->editing() ) || ( 'settings' === self::current_tab() && 'emails' === CartWin_Admin_Settings::current_section() ) ) {
			wp_enqueue_editor();
		}
	}

	/* ------------------------------------------------------------------ *
	 * The page
	 * ------------------------------------------------------------------ */

	/**
	 * Whether the request is for an editor screen (a template or a rule), new or existing.
	 *
	 * @return bool
	 */
	private function editing() {
		return isset( $_REQUEST[ self::EDIT ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * The one menu entry: shows the tab named in the link, the dashboard by default.
	 */
	public function page() {
		if ( ! CartWin_Install::ready() ) {
			// The tabs would only add failed queries: the notice at the top of the screen says what is missing.
			echo '<div class="wrap"><h1>' . esc_html__( 'CartWin', 'cartwin' ) . '</h1><p>' . esc_html__( 'CartWin is paused until its database tables are complete. The notice above says what is missing.', 'cartwin' ) . '</p></div>';

			return;
		}

		switch ( self::current_tab() ) {
			case 'carts':
				if ( 'cart' === $this->request_text( self::VIEW ) ) {
					$this->page_cart();
				} else {
					$this->page_carts();
				}
				break;

			case 'templates':
				if ( $this->editing() ) {
					$this->page_template_edit();
				} else {
					$this->page_templates();
				}
				break;

			case 'rules':
				if ( $this->editing() ) {
					$this->page_rule_edit();
				} else {
					$this->page_rules();
				}
				break;

			case 'messages':
				$this->page_messages();
				break;

			case 'insights':
				$this->page_insights();
				break;

			case 'products':
				$this->page_products();
				break;

			case 'settings':
				$this->page_settings();
				break;

			case 'tools':
				$this->page_tools();
				break;

			case 'help':
				$this->page_help();
				break;

			default:
				$this->page_dashboard();
		}
	}

	/**
	 * Opens the page: the bar with the tabs, the notices, then the content of the tab.
	 *
	 * @param string $tab The tab what is shown belongs to.
	 */
	private function layout_open( $tab ) {
		$tabs = self::tabs();

		echo '<div class="cartwin-app">';
		echo '<header class="cartwin-topbar">';
		printf( '<a class="cartwin-logo" href="%s" title="%s">%s</a>', esc_url( self::url( 'dashboard' ) ), esc_attr__( 'CartWin', 'cartwin' ), self::logo() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by the plugin's own helper.

		echo '<nav class="cartwin-tabs" aria-label="' . esc_attr__( 'CartWin', 'cartwin' ) . '">';
		foreach ( $tabs as $id => $title ) {
			if ( 'messages' === $id ) {
				// The three reports sit under one entry of the bar.
				echo '<div class="cartwin-menu">';
				echo '<a href="' . esc_url( self::url( 'messages' ) ) . '" class="cartwin-tab' . ( in_array( $tab, self::report_tabs(), true ) ? ' is-active' : '' ) . '" aria-haspopup="true">' . esc_html__( 'Reports', 'cartwin' ) . self::chevron() . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by the plugin's own helper.
				echo '<div class="cartwin-submenu">';
				foreach ( self::report_tabs() as $report ) {
					echo '<a href="' . esc_url( self::url( $report ) ) . '" class="cartwin-subtab' . ( $tab === $report ? ' is-active' : '' ) . '">' . esc_html( $tabs[ $report ] ) . '</a>';
				}
				echo '</div></div>';
				continue;
			}
			if ( in_array( $id, self::report_tabs(), true ) ) {
				continue; // It sits in the menu under "Reports".
			}
			echo '<a href="' . esc_url( self::url( $id ) ) . '" class="cartwin-tab' . ( $tab === $id ? ' is-active' : '' ) . '">' . esc_html( $title ) . '</a>';
		}
		echo '</nav>';
		echo '<div class="cartwin-bar-end">';
		echo '<img class="cartwin-brand" src="' . esc_url( plugins_url( 'assets/cartwin-logo.jpg', CARTWIN_FILE ) ) . '" width="768" height="511" alt="CartWin" />';
		echo '<span class="cartwin-free">' . esc_html__( '100% free', 'cartwin' ) . '</span>';
		echo '<a class="cartwin-stars" href="' . esc_url( CartWin_Admin_Promo::review_url() ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Rate CartWin', 'cartwin' ) . '">' . esc_html__( 'Rate it', 'cartwin' ) . ' <span class="cartwin-stars-glyph">&#9733;&#9733;&#9733;&#9733;&#9733;</span></a>';
		echo '<span class="cartwin-pill">v' . esc_html( CARTWIN_VERSION ) . '</span>';
		echo '</div>';
		echo '</header>';

		$this->notices();
		echo '<main class="cartwin-content">';
	}

	/**
	 * Closes the page.
	 */
	private function layout_close() {
		// The screens that already show the Support card need no strip below it: they say the
		// same thing twice.
		if ( ! in_array( self::current_tab(), array( 'dashboard', 'tools', 'help' ), true ) ) {
			echo CartWin_Admin_Promo::strip(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the strip is safe markup built in the plugin.
		}
		echo '</main></div>';
	}

	/**
	 * The mark of the plugin: a shopping cart in an orange square.
	 *
	 * @return string SVG.
	 */
	private static function logo() {
		// White on the orange badge, hard-coded: a theme or plugin that recolors admin links
		// must not turn the logo dark.
		return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#ffffff" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.2" fill="#ffffff" stroke="none"/><circle cx="18" cy="20" r="1.2" fill="#ffffff" stroke="none"/><path d="M2.5 3.5h2.2l2.5 11.2a1.6 1.6 0 0 0 1.6 1.3h8.6a1.6 1.6 0 0 0 1.6-1.3l1.4-7.2H6"/><path d="M10 8.7l2.4 2.6 4.5-4.9" stroke-width="2.2"/></svg>';
	}

	/**
	 * A small line icon.
	 *
	 * @param string $name back, arrow or plus.
	 * @return string SVG.
	 */
	public static function icon( $name ) {
		$paths = array(
			'back'  => '<path d="M19 12H5M11 18l-6-6 6-6"/>',
			'arrow' => '<path d="M7 17L17 7M9 7h8v8"/>',
			'plus'  => '<path d="M12 5v14M5 12h14"/>',
		);

		return '<svg class="cartwin-icon cartwin-icon-' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . ( isset( $paths[ $name ] ) ? '>' . $paths[ $name ] . '</svg>' : '/>' );
	}

	/**
	 * A small downward chevron, for the entry that has a menu under it.
	 *
	 * @return string SVG.
	 */
	private static function chevron() {
		return '<svg class="cartwin-chevron" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
	}

	/**
	 * Includes one of the page templates.
	 *
	 * @param string $name Template file name, without ".php".
	 * @param array  $data Variables for the template.
	 */
	private function view( $name, array $data = array() ) {
		$file = CARTWIN_PATH . 'admin/views/' . $name . '.php';
		if ( ! file_exists( $file ) ) {
			wp_die( esc_html__( 'This screen could not be found.', 'cartwin' ) );
		}

		// The keys of $data are the variable names the page template uses.
		extract( $data, EXTR_OVERWRITE ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		include $file;
	}

	/**
	 * Dashboard.
	 */
	public function page_dashboard() {
		list( , $view, $range ) = self::filters();

		$this->layout_open( 'dashboard' );
		$this->view(
			'dashboard',
			array(
				'totals' => CartWin_Reports::totals( $range[0], $range[1] ),
				'series' => CartWin_Reports::daily( 14 ),
				'recent' => CartWin_Reports::recent_carts( 5 ),
				'counts' => CartWin_Data::instance()->count_by_status(),
				'next'   => wp_next_scheduled( CartWin_Scheduler::EVENT ),
				'view'   => $view,
			)
		);
		$this->layout_close();
	}

	/**
	 * Abandoned carts.
	 */
	public function page_carts() {
		// The carts list shows everything by default: imported history must not hide behind a period filter.
		list( $filters, $view ) = self::filters( 'all' );

		$table = new CartWin_List_Table_Carts();
		$table->prepare_items( $filters, $view );

		$this->layout_open( 'carts' );
		$this->view( 'carts', array( 'table' => $table ) );
		$this->layout_close();
	}

	/**
	 * One cart.
	 */
	public function page_cart() {
		$data = CartWin_Data::instance();
		$cart = $data->get_cart( $this->request_int( 'id' ) );
		if ( ! $cart ) {
			wp_die( esc_html__( 'Cart not found. It may have been deleted.', 'cartwin' ) );
		}

		$order = $cart['recovered_order_id'] ? wc_get_order( $cart['recovered_order_id'] ) : false;

		$this->layout_open( 'carts' );
		$this->view( 'cart-view', array( 'cart' => $cart, 'messages' => $data->get_cart_messages( $cart['id'] ), 'order' => $order ) );
		$this->layout_close();
	}

	/**
	 * The templates of one channel.
	 */
	public function page_templates() {
		$data    = CartWin_Data::instance();
		$channel = self::template_channel();
		$table   = new CartWin_List_Table_Templates( $channel, CartWin_Reports::insights( '1970-01-02 00:00:00', '2999-12-31 23:59:59' ) );

		$table->prepare_items( $data->get_templates( $channel ) );

		$this->layout_open( 'templates' );
		$this->view(
			'templates',
			array(
				'table'   => $table,
				'channel' => $channel,
			)
		);
		$this->layout_close();
	}

	/**
	 * The channel whose templates are listed: the one named in the link, when the store uses that channel.
	 *
	 * @return string
	 */
	private static function template_channel() {
		$channel = isset( $_GET[ self::CHANNEL ] ) && is_string( $_GET[ self::CHANNEL ] ) ? sanitize_key( wp_unslash( $_GET[ self::CHANNEL ] ) ) : 'email'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return isset( self::channels()[ $channel ] ) ? $channel : 'email';
	}

	/**
	 * Template editor.
	 */
	public function page_template_edit() {
		$id       = $this->request_int( self::EDIT );
		$template = $id ? CartWin_Data::instance()->get_template( $id ) : null;
		if ( $id && ! $template ) {
			wp_die( esc_html__( 'Template not found. It may have been deleted.', 'cartwin' ) );
		}

		$template = $this->take_draft( 'template', $template ? $template : self::blank_template( self::new_template_channel() ) );

		$this->layout_open( 'templates' );
		$this->view( 'template-edit', array( 'template' => $template, 'channel' => CartWin_Channel::get( $template['channel'] ), 'tags' => CartWin_Merge_Tags::tags() ) );
		$this->layout_close();
	}

	/**
	 * A new, empty template.
	 *
	 * @param string $channel Channel id.
	 * @return array
	 */
	public static function blank_template( $channel ) {
		return array(
			'id'             => 0,
			'channel'        => $channel,
			'name'           => '',
			'subject'        => '',
			'body'           => '',
			'frequency'      => 30,
			'frequency_unit' => 'minute',
			'is_active'      => 1,
			'sort_order'     => 0,
			'meta'           => array(),
			'created_at'     => '',
			'updated_at'     => '',
		);
	}

	/**
	 * The channel named in the request, for new templates: email when the link names none that exists.
	 *
	 * @return string
	 */
	private static function request_channel() {
		$channel = isset( $_REQUEST[ self::CHANNEL ] ) && is_string( $_REQUEST[ self::CHANNEL ] ) ? sanitize_key( wp_unslash( $_REQUEST[ self::CHANNEL ] ) ) : 'email'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return CartWin_Channel::get( $channel ) ? $channel : 'email';
	}

	/**
	 * The channel for a new template: the one named in the link, when the store uses that channel.
	 *
	 * SMS and WhatsApp are switched off until the store owner turns them on in the settings; until then no
	 * template can be made for them, whatever a link says.
	 *
	 * @return string
	 */
	private static function new_template_channel() {
		$channels = self::channels();
		$channel  = self::request_channel();

		return isset( $channels[ $channel ] ) ? $channel : 'email';
	}

	/**
	 * Message log.
	 */
	public function page_messages() {
		list( $filters, $view ) = self::filters();

		$table = new CartWin_List_Table_Messages();
		$table->prepare_items( $filters, $view );

		$this->layout_open( 'messages' );
		$this->view( 'messages', array( 'table' => $table ) );
		$this->layout_close();
	}

	/**
	 * Insights: how each template performed.
	 */
	public function page_insights() {
		list( , $view, $range ) = self::filters();

		$rows   = CartWin_Reports::insights( $range[0], $range[1] );
		$totals = array_fill_keys( array( 'sent', 'opened', 'clicked', 'unsubscribed' ), 0 );
		foreach ( $rows as $row ) {
			foreach ( array_keys( $totals ) as $key ) {
				$totals[ $key ] += (int) $row[ $key ];
			}
		}

		$this->layout_open( 'insights' );
		$this->view( 'insights', array( 'rows' => $rows, 'totals' => $totals, 'view' => $view ) );
		$this->layout_close();
	}

	/**
	 * Product report.
	 */
	public function page_products() {
		list( $filters, $view, $range ) = self::filters();
		$view['placeholder'] = __( 'Search products', 'cartwin' );

		$table = new CartWin_List_Table_Products();
		$table->prepare_items( $range[0], $range[1], $filters['search'], $filters['orderby'], $filters['order'], $view );

		$this->layout_open( 'products' );
		$this->view( 'products', array( 'table' => $table ) );
		$this->layout_close();
	}

	/**
	 * Rules.
	 */
	public function page_rules() {
		$table = new CartWin_List_Table_Rules();
		$table->prepare_items( CartWin_Data::instance()->get_rules() );

		$this->layout_open( 'rules' );
		$this->view( 'rules', array( 'table' => $table ) );
		$this->layout_close();
	}

	/**
	 * Rule editor.
	 */
	public function page_rule_edit() {
		$id   = $this->request_int( self::EDIT );
		$rule = $id ? CartWin_Data::instance()->get_rule( $id ) : null;
		if ( $id && ! $rule ) {
			wp_die( esc_html__( 'Rule not found. It may have been deleted.', 'cartwin' ) );
		}

		$rule = $this->take_draft( 'rule', $rule ? $rule : self::blank_rule() );

		$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'id=>name' ) );

		$this->layout_open( 'rules' );
		$this->view(
			'rule-edit',
			array(
				'rule'       => $rule,
				'templates'  => CartWin_Data::instance()->get_templates(),
				'categories' => is_array( $categories ) ? $categories : array(),
				'types'      => CartWin_Rules::condition_types(),
				'operators'  => CartWin_Rules::operators(),
				'actions'    => CartWin_Rules::actions(),
			)
		);
		$this->layout_close();
	}

	/**
	 * A new, empty rule.
	 *
	 * @return array
	 */
	public static function blank_rule() {
		return array(
			'id'            => 0,
			'name'          => '',
			'is_active'     => 1,
			'priority'      => 10,
			'match_type'    => 'all',
			'conditions'    => array(),
			'action'        => CartWin_Rules::ACTION_SKIP,
			'action_value'  => array(),
			'created_at'    => '',
			'updated_at'    => '',
		);
	}

	/**
	 * Settings.
	 */
	public function page_settings() {
		$open  = function () {
			$this->layout_open( 'settings' );
		};
		$close = function () {
			$this->layout_close();
		};

		CartWin_Admin_Settings::instance()->page( $open, $close );
	}

	/**
	 * Help: the built-in manual and the frequently asked questions.
	 */
	public function page_help() {
		$this->layout_open( 'help' );
		include __DIR__ . '/views/help.php';
		echo CartWin_Admin_Promo::card(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built safe in the promo class.
		$this->layout_close();
	}

	/**
	 * Tools.
	 */
	public function page_tools() {
		$logs  = CartWin_Logger::files();
		$dates = wp_list_pluck( $logs, 'date' );

		// The log viewer shows one day at a time, filtered by level, source and a search term.
		$get  = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$text = function ( $key ) use ( $get ) {
			return isset( $get[ $key ] ) && is_scalar( $get[ $key ] ) ? sanitize_text_field( wp_unslash( $get[ $key ] ) ) : '';
		};
		$date   = $text( 'log_date' );
		$level  = $text( 'log_level' );
		$source = sanitize_key( $text( 'log_source' ) );
		$search = $text( 'log_s' );
		if ( ! in_array( $date, $dates, true ) ) {
			$date = $dates ? $dates[0] : gmdate( 'Y-m-d' );
		}
		$viewed = CartWin_Logger::entries(
			$date,
			array(
				'level'  => $level,
				'source' => $source,
				'search' => $search,
				'limit'  => 300,
			)
		);

		$this->layout_open( 'tools' );
		$this->view(
			'tools',
			array(
				'legacy'   => CartWin_Admin_Legacy_Import::instance()->status(),
				'coupons'  => count( CartWin_Coupon::generated( false ) ),
				'next'     => wp_next_scheduled( CartWin_Scheduler::EVENT ),
				'logs'     => $logs,
				'log_conf' => array(
					'enabled' => (bool) CartWin_Settings::get( 'log_enabled' ),
					'level'   => (string) CartWin_Settings::get( 'log_level' ),
					'days'    => (int) CartWin_Settings::get( 'log_retain_days' ),
				),
				'log_view' => array(
					'date'    => $date,
					'entries' => $viewed['entries'],
					'total'   => $viewed['total'],
					'level'   => $level,
					'source'  => $source,
					'search'  => $search,
				),
			)
		);
		$this->layout_close();
	}

	/* ------------------------------------------------------------------ *
	 * Drafts and AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Keeps what the user typed when a form could not be saved.
	 *
	 * @param string $kind    template or rule.
	 * @param array  $value   The form as submitted.
	 * @param string $message Why it was not saved.
	 */
	private function keep_draft( $kind, array $value, $message ) {
		set_transient( 'cartwin_draft_' . $kind . '_' . get_current_user_id(), $value, 15 * MINUTE_IN_SECONDS );
		$this->flash( 'error', $message );
	}

	/**
	 * Returns the stored draft for a form, or the given default.
	 *
	 * @param string $kind     template or rule.
	 * @param array  $fallback Value to return when there is no draft.
	 * @return array
	 */
	private function take_draft( $kind, array $fallback ) {
		$key   = 'cartwin_draft_' . $kind . '_' . get_current_user_id();
		$draft = get_transient( $key );
		delete_transient( $key );

		return is_array( $draft ) ? array_replace( $fallback, $draft ) : $fallback;
	}

	/**
	 * Finds products while the store owner types in the rule editor.
	 */
	public function product_search() {
		check_ajax_referer( 'cartwin_ajax', 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartwin' ), '', array( 'response' => 403 ) );
		}

		$term = isset( $_GET['term'] ) && is_string( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		$out  = array();
		if ( '' !== $term ) {
			foreach ( (array) wc_get_products( array( 'limit' => 15, 'search' => $term, 'status' => 'publish', 'return' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ) ) as $product_id ) {
				$out[] = array(
					'id'   => (int) $product_id,
					'text' => cartwin_clean_name( get_the_title( (int) $product_id ) ) . ' (#' . (int) $product_id . ')',
				);
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcasecmp( $a['text'], $b['text'] );
			}
		);

		wp_send_json( $out );
	}

	/**
	 * Renders the saved version of an email template with sample data.
	 */
	public function preview() {
		check_ajax_referer( 'cartwin_ajax', 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to preview templates.', 'cartwin' ) ), 403 );
		}
		if ( ! CartWin_Install::ready() ) {
			wp_send_json_error( array( 'message' => __( 'CartWin is paused until its database tables are complete.', 'cartwin' ) ), 503 );
		}

		$id       = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$template = $id ? CartWin_Data::instance()->get_template( $id ) : null;
		if ( ! $template || 'email' !== $template['channel'] ) {
			wp_send_json_error( array( 'message' => __( 'Save the template first, then preview it.', 'cartwin' ) ) );
		}

		wp_send_json_success( array( 'html' => CartWin_Channel_Email::instance()->preview( $template ) ) );
	}

	/* ------------------------------------------------------------------ *
	 * Templates
	 * ------------------------------------------------------------------ */

	/**
	 * Saves the template from the editor.
	 */
	private function save_template() {
		$data     = CartWin_Data::instance();
		$id       = $this->request_int( 'id' );
		$existing = $id ? $data->get_template( $id ) : null;
		if ( $id && ! $existing ) {
			$this->flash( 'error', __( 'Template not found. It may have been deleted.', 'cartwin' ) );
			$this->redirect( 'templates' );
		}

		$channel = $existing ? $existing['channel'] : self::request_channel();
		if ( ! $existing && ! isset( self::channels()[ $channel ] ) ) {
			/* translators: placeholders are replaced with the values shown on the screen. */
			$this->flash( 'error', sprintf( __( '%s follow-ups are switched off. Turn the channel on under Settings before making a template for it.', 'cartwin' ), CartWin_Channel::get( $channel )->get_label() ) );
			$this->redirect( 'templates' );
		}
		$body    = isset( $_POST['body'] ) && is_string( $_POST['body'] ) ? wp_unslash( $_POST['body'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in handle(); the body is HTML and goes through wp_kses_post() below unless the user may save unfiltered HTML.

		$template = array(
			'channel'        => $channel,
			'name'           => $this->request_text( 'name' ),
			'subject'        => $this->request_text( 'subject' ),
			'body'           => current_user_can( 'unfiltered_html' ) ? $body : wp_kses_post( $body ),
			'frequency'      => $this->request_int( 'frequency' ),
			'frequency_unit' => $this->request_text( 'frequency_unit' ),
			'is_active'      => $this->request_int( 'is_active' ),
			'sort_order'     => $existing ? (int) $existing['sort_order'] : 0,
			'meta'           => array_merge(
				$existing ? (array) $existing['meta'] : array(),
				array( 'heading' => $this->request_text( 'heading' ) ),
				CartWin_Channel::get( $channel )->sanitize_meta( $_POST ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle(); sanitize_meta() sanitizes each field it reads.
			),
		);
		if ( ! in_array( $template['frequency_unit'], array( 'minute', 'hour', 'day' ), true ) ) {
			$template['frequency_unit'] = 'minute';
		}

		$errors = CartWin_Channel::get( $channel )->validate_template( $template );
		if ( '' === $template['name'] ) {
			$errors[] = __( 'Give the template a name.', 'cartwin' );
		}
		if ( $errors ) {
			$template['id'] = $id;
			$this->keep_draft( 'template', $template, implode( ' ', $errors ) );
			$this->redirect( 'templates', array( self::EDIT => $id ? $id : 'new' ) + ( $id ? array( self::CHANNEL => $channel ) : array( self::CHANNEL => $channel ) ) );
		}

		$saved = $data->save_template( $id, $template );
		if ( false === $saved ) {
			$template['id'] = $id;
			$this->keep_draft( 'template', $template, __( 'The template could not be saved.', 'cartwin' ) );
			$this->redirect( 'templates', array( self::EDIT => $id ? $id : 'new', self::CHANNEL => $channel ) );
		}

		$data->unplan_abandoned_carts();
		$this->flash( 'success', __( 'Template saved.', 'cartwin' ) );
		$this->redirect( 'templates', array( self::EDIT => $saved, self::CHANNEL => $channel ) );
	}

	/**
	 * Sends a template with sample data to the store owner.
	 */
	private function send_test() {
		$template = CartWin_Data::instance()->get_template( $this->request_int( 'id' ) );
		$channel  = $template ? CartWin_Channel::get( $template['channel'] ) : null;
		$to       = $this->request_text( 'to' );

		if ( ! $channel ) {
			$this->flash( 'error', __( 'Template not found.', 'cartwin' ) );
			$this->redirect( 'templates' );
		}

		$result = $channel->send_test( $template, $to );
		/* translators: placeholders are replaced with the values shown on the screen. */
		$this->flash( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : sprintf( __( 'Test message sent to %s.', 'cartwin' ), $to ) );
		$this->redirect( 'templates', array( self::EDIT => (int) $template['id'], self::CHANNEL => $template['channel'] ) );
	}

	/**
	 * Downloads the templates of one channel as JSON.
	 *
	 * @param string $channel Channel id.
	 */
	private function export_templates( $channel ) {
		if ( ! CartWin_Channel::get( $channel ) ) {
			$channel = 'email';
		}

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cart-recovery-templates-' . $channel . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );

		echo wp_json_encode(
			array(
				'plugin'    => 'cartwin',
				'version'   => CARTWIN_VERSION,
				'channel'   => $channel,
				'templates' => CartWin_Data::instance()->get_templates( $channel ),
			)
		);
		exit;
	}

	/**
	 * Adds the templates from an uploaded JSON file. Imported templates start inactive.
	 */
	private function import_templates() {
		$channel = self::request_channel();
		if ( ! isset( self::channels()[ $channel ] ) ) {
			/* translators: placeholders are replaced with the values shown on the screen. */
			$this->flash( 'error', sprintf( __( '%s follow-ups are switched off. Turn the channel on under Settings before importing its templates.', 'cartwin' ), CartWin_Channel::get( $channel )->get_label() ) );
			$this->redirect( 'templates' );
		}

		$file    = isset( $_FILES['templates_file'] ) && is_array( $_FILES['templates_file'] ) ? $_FILES['templates_file'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in handle(); the upload is validated on the next line (error code, is_uploaded_file, size) before its content is read.

		if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( (string) $file['tmp_name'] ) || (int) $file['size'] > 1048576 ) {
			$this->flash( 'error', __( 'Please upload a template file you exported earlier (JSON, up to 1 MB).', 'cartwin' ) );
			$this->redirect( 'templates', self::templates_args( $channel ) );
		}

		$list = json_decode( (string) file_get_contents( (string) $file['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $list ) || empty( $list['templates'] ) || ! is_array( $list['templates'] ) ) {
			$this->flash( 'error', __( 'That file does not contain any templates.', 'cartwin' ) );
			$this->redirect( 'templates', self::templates_args( $channel ) );
		}

		$data     = CartWin_Data::instance();
		$existing = wp_list_pluck( $data->get_templates( $channel ), 'id', 'name' );
		$may_html = current_user_can( 'unfiltered_html' );
		$added    = 0;
		$skipped  = 0;

		foreach ( $list['templates'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['name'] ) || isset( $existing[ (string) $item['name'] ] ) ) {
				$skipped++;
				continue;
			}

			$item['channel']        = $channel;
			$item['name']           = sanitize_text_field( (string) $item['name'] );
			$item['subject']        = isset( $item['subject'] ) ? sanitize_text_field( (string) $item['subject'] ) : '';
			$item['body']           = isset( $item['body'] ) && is_string( $item['body'] ) ? ( $may_html ? $item['body'] : wp_kses_post( $item['body'] ) ) : '';
			$item['is_active']      = 0;
			$item['sort_order']     = 0;
			$item['frequency']      = empty( $item['frequency'] ) ? 30 : absint( $item['frequency'] );
			$item['frequency_unit'] = isset( $item['frequency_unit'] ) && in_array( $item['frequency_unit'], array( 'minute', 'hour', 'day' ), true ) ? $item['frequency_unit'] : 'minute';
			$meta           = isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : array();
			// The channel's sanitiser is the same one the editor uses: unknown keys are dropped,
			// the rest are whitelisted and cleaned, so an imported file cannot smuggle data in.
			$item['meta']   = CartWin_Channel::get( $channel )->sanitize_meta( $meta );
			unset( $item['id'] );

			if ( false !== $data->save_template( 0, $item ) ) {
				$added++;
			} else {
				$skipped++;
			}
		}

		$data->unplan_abandoned_carts();
		$this->flash(
			$added ? 'success' : 'warning',
			sprintf(
				/* translators: 1: number imported, 2: number skipped */
				_n( '%1$s template imported (inactive), %2$s skipped.', '%1$s templates imported (inactive), %2$s skipped.', $added, 'cartwin' ),
				number_format_i18n( $added ),
				number_format_i18n( $skipped )
			)
		);
		$this->redirect( 'templates', self::templates_args( $channel ) );
	}

	/* ------------------------------------------------------------------ *
	 * Rules
	 * ------------------------------------------------------------------ */

	/**
	 * Saves the rule from the editor.
	 */
	private function save_rule() {
		$id      = $this->request_int( 'id' );
		$existing = $id ? CartWin_Data::instance()->get_rule( $id ) : null;
		if ( $id && ! $existing ) {
			$this->flash( 'error', __( 'Rule not found. It may have been deleted.', 'cartwin' ) );
			$this->redirect( 'rules' );
		}

		$action     = $this->request_text( 'rule_action' );
		$conditions = $this->parse_conditions();
		$rule       = array(
			'name'         => $this->request_text( 'name' ),
			'is_active'    => $this->request_int( 'is_active' ),
			'priority'     => max( -999, min( 999, $this->request_signed_int( 'priority' ) ) ),
			'match_type'   => 'any' === $this->request_text( 'match_type' ) ? 'any' : 'all',
			'conditions'   => $conditions,
			'action'       => $action,
			'action_value' => $this->parse_action_value( $action ),
		);

		$errors = array();
		if ( '' === $rule['name'] ) {
			$errors[] = __( 'Give the rule a name.', 'cartwin' );
		}
		if ( ! $conditions ) {
			$errors[] = __( 'Add at least one condition.', 'cartwin' );
		}
		if ( ! array_key_exists( $action, CartWin_Rules::actions() ) ) {
			$errors[] = __( 'Choose what the rule should do.', 'cartwin' );
		}
		if ( in_array( $action, array( CartWin_Rules::ACTION_SKIP, CartWin_Rules::ACTION_USE ), true ) && empty( $rule['action_value']['template_ids'] ) ) {
			$errors[] = __( 'Choose at least one template.', 'cartwin' );
		}

		if ( $errors ) {
			$rule['id'] = $id;
			$this->keep_draft( 'rule', $rule, implode( ' ', $errors ) );
			$this->redirect( 'rules', array( self::EDIT => $id ? $id : 'new' ) );
		}

		$saved = CartWin_Data::instance()->save_rule( $id, $rule );
		if ( false === $saved ) {
			$this->flash( 'error', __( 'The rule could not be saved.', 'cartwin' ) );
			$this->redirect( 'rules' );
		}

		CartWin_Data::instance()->unplan_abandoned_carts();
		$this->flash( 'success', __( 'Rule saved. It applies to carts that are abandoned from now on, and to the queued follow-ups of carts that are abandoned already.', 'cartwin' ) );
		$this->redirect( 'rules', array( self::EDIT => $saved ) );
	}

	/**
	 * Reads the conditions of the rule editor.
	 *
	 * @return array Conditions with type, operator and value.
	 */
	private function parse_conditions() {
		$types      = array_keys( CartWin_Rules::condition_types() );
		$operators  = array_keys( CartWin_Rules::operators() );
		$conditions = array();
		$rows       = isset( $_POST['conditions'] ) && is_array( $_POST['conditions'] ) ? wp_unslash( $_POST['conditions'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- checked in handle(); every field of a row is validated below.
		$field      = function ( $row, $key ) {
			return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
		};

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['type'] ) || ! in_array( $row['type'], $types, true ) ) {
				continue;
			}
			$condition = array(
				'type'  => $row['type'],
				'op'    => '',
				'value' => '',
			);

			// Every condition type has fields of its own. The editor only hides the inputs of the
			// other types, so they arrive too; a shared name would let a hidden one win.
			if ( in_array( $row['type'], array( 'products_in', 'products_not_in', 'categories_in' ), true ) ) {
				$list = 'categories_in' === $row['type'] ? 'value_categories' : 'value_products';
				$ids  = array();
				if ( isset( $row[ $list ] ) && is_array( $row[ $list ] ) ) {
					foreach ( $row[ $list ] as $id ) {
						if ( is_scalar( $id ) && (int) $id > 0 ) {
							$ids[] = (int) $id;
						}
					}
				}
				$condition['value'] = array_values( array_unique( $ids ) );
				$condition['op']    = 'all' === $field( $row, 'op_list' ) ? 'all' : 'any';
			} elseif ( 'customer_type' === $row['type'] ) {
				$condition['value'] = 'registered' === $field( $row, 'value_customer' ) ? 'registered' : 'guest';
			} elseif ( 'email_domain' === $row['type'] ) {
				$condition['value'] = sanitize_text_field( $field( $row, 'value_domain' ) );
			} else {
				$number = $field( $row, 'subtotal' === $row['type'] ? 'value_subtotal' : 'value_item_count' );
				$op     = sanitize_key( $field( $row, 'op_number' ) );
				if ( '' === $number || ! is_numeric( $number ) || ! in_array( $op, $operators, true ) ) {
					continue; // No number, or an operator the engine does not know: never a condition.
				}
				$condition['value'] = max( 0, (float) $number );
				$condition['op']    = $op;
			}

			if ( CartWin_Rules::has_value( $condition ) ) {
				$conditions[] = $condition;
			}
		}

		return $conditions;
	}

	/**
	 * Reads what a rule does, from the rule editor.
	 *
	 * @param string $action Rule action.
	 * @return array
	 */
	private function parse_action_value( $action ) {
		switch ( $action ) {
			case CartWin_Rules::ACTION_SKIP:
			case CartWin_Rules::ACTION_USE:
				$value = array( 'template_ids' => array() );
				if ( isset( $_POST['rule_templates'] ) && is_array( $_POST['rule_templates'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
					foreach ( $_POST['rule_templates'] as $id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- checked in handle(); each value is cast to int below.
						if ( is_scalar( $id ) && (int) $id > 0 ) {
							$value['template_ids'][] = (int) $id;
						}
					}
				}

				return $value;
			case CartWin_Rules::ACTION_COUPON:
				$coupon = isset( $_POST['rule_coupon'] ) && is_array( $_POST['rule_coupon'] ) ? array_map( // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
					function ( $field ) {
						return is_scalar( $field ) ? wp_unslash( $field ) : '';
					},
					$_POST['rule_coupon'] // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- checked in handle(); unslashed by the callback; every field is cast or sanitized when it is read below.
				) : array();

				return array(
					'type'          => isset( $coupon['type'] ) && 'fixed_cart' === $coupon['type'] ? 'fixed_cart' : 'percent',
					'amount'        => isset( $coupon['amount'] ) ? max( 0, (float) $coupon['amount'] ) : 10,
					'expiry'        => isset( $coupon['expiry'] ) ? max( 0, (int) $coupon['expiry'] ) : 7,
					'unit'          => isset( $coupon['unit'] ) && in_array( $coupon['unit'], array( 'hour', 'day', 'week' ), true ) ? $coupon['unit'] : 'day',
					'free_shipping' => ! empty( $coupon['free_shipping'] ),
					'individual'    => ! empty( $coupon['individual'] ),
					'prefix'        => isset( $coupon['prefix'] ) ? sanitize_text_field( (string) $coupon['prefix'] ) : '',
				);
		}

		return array();
	}
}
