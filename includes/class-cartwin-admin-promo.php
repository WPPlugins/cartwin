<?php
/**
 * Asks for a review and points problems to the support address.
 *
 * Everything in CartWin is free, and the plugin says so where the store owner looks: in the bar
 * above every page, in a strip at the end of every page, in the admin footer, on a card of the
 * dashboard and of the tools, and once — dismissible for good — as a notice, when the plugin has
 * plainly been doing its job.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- two counts on the plugin's own tables that change with every order and every engine run.

final class CartWin_Admin_Promo {

	/**
	 * Where problem reports go.
	 */
	const EMAIL = 'Info@CartWin.App';

	/**
	 * The brand line every page of the plugin opens with.
	 */
	const SLOGAN = 'Turn abandoned carts into winning checkouts.';

	/**
	 * Options: the store owner said "no, thanks" for good, and when the plugin was first used.
	 */
	const OPTION_DISMISSED = 'cartwin_review_dismissed';
	const OPTION_ACTIVATED = 'cartwin_activated_at';

	/**
	 * @var CartWin_Admin_Promo|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return CartWin_Admin_Promo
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
	 * Wires the admin footer.
	 */
	public function register() {
		add_filter( 'admin_footer_text', array( $this, 'footer' ) );
	}

	/**
	 * Where a rating is written. Another plugin or a mu-plugin can point it elsewhere while the
	 * listing on WordPress.org is being prepared.
	 *
	 * @return string
	 */
	public static function review_url() {
		return esc_url_raw( apply_filters( 'cartwin_review_url', 'https://wordpress.org/plugins/cartwin/reviews/#new-post' ) );
	}

	/**
	 * The brand line, shown beside the logo on every page of the plugin.
	 *
	 * @return string
	 */
	public static function slogan() {
		return (string) apply_filters( 'cartwin_slogan', self::SLOGAN );
	}

	/**
	 * The address problem reports go to.
	 *
	 * @return string
	 */
	public static function support_email() {
		return (string) apply_filters( 'cartwin_support_email', self::EMAIL );
	}

	/**
	 * A mailto: link with a subject that names the version, so a report can be answered about the right code.
	 *
	 * @return string
	 */
	public static function mailto() {
		$subject = rawurlencode( sprintf( 'CartWin problem report (version %s)', CARTWIN_VERSION ) );

		return 'mailto:' . self::support_email() . '?subject=' . $subject;
	}

	/**
	 * When the store started using the plugin. Installations from before this marker existed get
	 * it back-dated to now, so their first suggestion comes a week later at the earliest.
	 *
	 * @return int Unix timestamp.
	 */
	public static function activated_at() {
		$at = get_option( self::OPTION_ACTIVATED );
		if ( false === $at || ! is_numeric( $at ) ) {
			$at = time();
			add_option( self::OPTION_ACTIVATED, $at, '', false );
		}

		return (int) $at;
	}

	/**
	 * Whether the one-time suggestion should show: never after "no, thanks", and only once the
	 * plugin has plainly been useful — a week of use, a recovered cart, or twenty follow-ups sent.
	 *
	 * @return bool
	 */
	public function should_suggest_review() {
		if ( get_option( self::OPTION_DISMISSED ) ) {
			return false;
		}
		if ( ! current_user_can( CartWin_Admin::CAPABILITY ) ) {
			return false;
		}

		if ( time() - self::activated_at() >= 7 * DAY_IN_SECONDS ) {
			return true;
		}

		global $wpdb;
		$messages = CartWin_Install::table( 'messages' );
		$carts    = CartWin_Install::table( 'carts' );
		$sent     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( * ) FROM {$messages} WHERE status = %s", CartWin_Data::MSG_SENT ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the table name comes from the plugin's fixed map; the value is prepared.
		if ( $sent >= 20 ) {
			return true;
		}
		$recovered = (int) $wpdb->get_var( "SELECT COUNT( * ) FROM {$carts} WHERE recovered = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the table name comes from the plugin's fixed map; the query takes no value.

		return $recovered >= 1;
	}

	/**
	 * The footer of WordPress' own pages, while they are the plugin's pages.
	 *
	 * @param string $text The text WordPress would show.
	 * @return string
	 */
	public function footer( $text ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( CartWin_Admin::PAGE !== $page || ! current_user_can( CartWin_Admin::CAPABILITY ) ) {
			return $text;
		}

		return sprintf(
			/* translators: 1: link to the reviews, 2: support email address */
			wp_kses_post( __( 'Thank you for using CartWin — it is 100%% free. If it helps your store, please %1$s, and send problems (with a screenshot) to %2$s.', 'cartwin' ) ),
			'<a href="' . esc_url( self::review_url() ) . '" target="_blank" rel="noopener"><span class="cartwin-stars-glyph">&#9733;&#9733;&#9733;&#9733;&#9733;</span> ' . esc_html__( 'rate it', 'cartwin' ) . '</a>',
			'<a href="' . esc_url( self::mailto() ) . '">' . esc_html( self::support_email() ) . '</a>'
		);
	}

	/**
	 * The strip at the end of every page of the plugin.
	 *
	 * @return string HTML.
	 */
	public static function strip() {
		$stars = '<a href="' . esc_url( self::review_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'rate it', 'cartwin' ) . ' <span class="cartwin-stars-glyph">&#9733;&#9733;&#9733;&#9733;&#9733;</span></a>';
		$mail  = '<a href="' . esc_url( self::mailto() ) . '">' . esc_html( self::support_email() ) . '</a>';

		$html  = '<div class="cartwin-promo">';
		$html .= '<span><strong>' . esc_html__( 'Every feature of CartWin is free', 'cartwin' ) . '</strong> &mdash; ' . esc_html__( 'no paid version, nothing locked.', 'cartwin' ) . '</span>';
		$html .= '<span>' . sprintf(
			/* translators: %s: link to the reviews */
			wp_kses_post( __( 'If it helps your store, please %s &mdash; a good rating is what helps other store owners find a free plugin.', 'cartwin' ) ),
			$stars
		) . '</span>';
		$html .= '<span>' . sprintf(
			/* translators: %s: link that opens a mail to the support address */
			wp_kses_post( __( 'Found something that does not work right? Write to %s with a screenshot and a description, and it will be fixed. CartWin is a hobby project &mdash; we hope it helps you, too.', 'cartwin' ) ),
			$mail
		) . '</span>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * The support card on the dashboard and the tools.
	 *
	 * @return string HTML.
	 */
	public static function card() {
		$logo = plugins_url( 'assets/cartwin-logo.svg', CARTWIN_FILE );
		$html  = '<div class="cartwin-card cartwin-card-support">';
		$html .= '<div class="cartwin-card-head"><img class="cartwin-card-logo" src="' . esc_url( $logo ) . '" width="56" height="56" alt="' . esc_attr__( 'CartWin', 'cartwin' ) . '" loading="lazy">';
		$html .= '<h2 class="cartwin-card-title">' . esc_html__( 'Support CartWin', 'cartwin' ) . '</h2></div>';
		$html .= '<div class="cartwin-card-body">';
		$html .= '<p class="cartwin-card-text">' . esc_html__( 'CartWin is free &mdash; every feature of it, nothing locked. If it helps your store:', 'cartwin' ) . '</p>';
		$html .= '<div class="cartwin-actions">';
		$html .= '<a class="button button-primary" href="' . esc_url( self::review_url() ) . '" target="_blank" rel="noopener"><span class="cartwin-stars-glyph">&#9733;&#9733;&#9733;&#9733;&#9733;</span> ' . esc_html__( 'Rate it', 'cartwin' ) . '</a>';
		$html .= '<a class="button" href="' . esc_url( self::mailto() ) . '">' . esc_html__( 'Report a problem', 'cartwin' ) . '</a>';
		$html .= '</div>';
		$html .= '<p class="cartwin-card-note">' . sprintf(
			/* translators: %s: support email address */
			wp_kses_post( __( 'A good rating is what keeps a free plugin alive. Problems go straight to %s &mdash; screenshots and a description make them quick to fix.', 'cartwin' ) ),
			'<code>' . esc_html( self::support_email() ) . '</code>'
		) . '</p>';
		$html .= '</div></div>';

		return $html;
	}
}
