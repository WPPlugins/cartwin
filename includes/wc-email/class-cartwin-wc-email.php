<?php
/**
 * A WooCommerce email object used only for its styling.
 *
 * It is not registered in the WooCommerce email loader and sends nothing on
 * its own. CartWin borrows style_inline() so follow-up emails
 * look like the store's other WooCommerce emails.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

class CartWin_WC_Email extends WC_Email {

	/**
	 * @var CartWin_WC_Email|null
	 */
	private static $instance = null;

	/**
	 * Returns the shared instance.
	 *
	 * @return CartWin_WC_Email
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function __construct() {
		$this->id = 'cartwin_recovery';
		parent::__construct();

		// The parent constructor reads the email type from WooCommerce's email
		// settings, where this email has none. Without "html" here WooCommerce
		// would treat the email as plain text and skip the styling.
		$this->email_type = 'html';
	}
}
