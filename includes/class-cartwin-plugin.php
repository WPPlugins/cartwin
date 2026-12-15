<?php
/**
 * Plugin bootstrap: autoloading, text domain, version upgrades and component wiring.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Plugin {

	/**
	 * Singleton.
	 *
	 * @var CartWin_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Components that are wired once WooCommerce is available.
	 *
	 * @var bool
	 */
	private $wired = false;

	/**
	 * Returns the plugin instance.
	 *
	 * @return CartWin_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}

		return self::$instance;
	}

	private function __construct() {
	}

	/**
	 * Boots the plugin. Nothing here may touch WooCommerce classes directly:
	 * WooCommerce loads its own includes on "plugins_loaded".
	 */
	private function boot() {
		require_once CARTWIN_PATH . 'includes/cartwin-functions.php';

		spl_autoload_register( array( $this, 'autoload' ) );

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_filter( 'gettext', array( $this, 'translate_text' ), 10, 3 );
		add_filter( 'gettext_with_context', array( $this, 'translate_text_with_context' ), 10, 4 );
		add_filter( 'ngettext', array( $this, 'translate_plural' ), 10, 5 );
		add_filter( 'ngettext_with_context', array( $this, 'translate_plural_with_context' ), 10, 6 );
		add_action( 'plugins_loaded', array( $this, 'wire' ), 20 );
		add_filter( 'plugin_action_links_' . CARTWIN_BASENAME, array( $this, 'action_links' ) );
		// Shown on every admin screen while the tables are not all in place, so that a
		// failed installation is explained instead of failing silently.
		add_action( 'admin_notices', array( 'CartWin_Install', 'database_notice' ) );
	}

	/**
	 * Loads plugin components once all plugins are loaded.
	 */
	public function wire() {
		if ( $this->wired ) {
			return;
		}
		$this->wired = true;

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );

			return;
		}

		add_action( 'cartwin_subjects_backfill', array( 'CartWin_Install', 'continue_backfill' ) );
		// Tables and one-time maintenance are brought up to date on "init", right after the text
		// domain has loaded (the maintenance names preset templates in the site's language). WordPress
		// reports a translation asked for before "init" as "_load_textdomain_just_in_time was called
		// incorrectly" — the activity log of a fresh installation would start with that notice.
		add_action( 'init', array( 'CartWin_Install', 'maybe_upgrade' ), 11 );

		CartWin_Capture::instance()->register();
		CartWin_Order_Watcher::instance()->register();
		CartWin_Links::instance()->register();
		CartWin_Scheduler::instance()->register();
		CartWin_Privacy::instance()->register();
		CartWin_Abilities::instance()->register();

		if ( is_admin() ) {
			CartWin_Admin::instance()->register();
		}
	}

	/**
	 * Class autoloader.
	 *
	 * @param string $name Class name.
	 */
	public function autoload( $name ) {
		if ( 0 !== strpos( $name, 'CartWin_' ) ) {
			return;
		}

		$relative = 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';

		// Class files live in several folders. "CartWin_Admin_Settings" is easy to
		// place by its prefix, but "CartWin_Admin" and "CartWin_List_Table" themselves
		// carry no hint, so every folder is searched until the file is found.
		$dirs = array(
			'includes/',
			'includes/channels/',
			'includes/wc-email/',
			'admin/',
			'admin/list-tables/',
		);

		foreach ( $dirs as $dir ) {
			$file = CARTWIN_PATH . $dir . $relative;
			if ( file_exists( $file ) ) {
				require_once $file;

				return;
			}
		}
	}

	/**
	 * Loads translations for the site language, the WordPress way.
	 */
	public function load_textdomain() {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- the plugin ships its own translations in /languages.
		load_plugin_textdomain( 'cartwin', false, dirname( CARTWIN_BASENAME ) . '/languages' );
	}

	/**
	 * Translation file for the language chosen in the settings.
	 *
	 * @var WP_Translation_File|false|null
	 */
	private $ui_translations = null;

	/**
	 * The locale that file was read for, so a language change mid-request is picked up.
	 *
	 * @var string|null
	 */
	private $ui_locale = null;

	/**
	 * Reads the translation file that matches the language chosen in the settings.
	 *
	 * The plugin's screens must speak the chosen language while the rest of WordPress
	 * keeps the site language. The chosen file is therefore applied to the plugin's
	 * own text domain only, through the gettext filters below, instead of switching
	 * the locale of the request (which would translate the whole admin).
	 *
	 * @return WP_Translation_File|false
	 */
	private function ui_translations() {
		$locale = CartWin_Settings::ui_locale();

		if ( null !== $this->ui_translations && $locale === $this->ui_locale ) {
			return $this->ui_translations;
		}

		$this->ui_translations = false;
		$this->ui_locale       = $locale;

		if ( '' === $locale || 'en_US' === $locale ) {
			return $this->ui_translations;
		}

		$base = CARTWIN_PATH . 'languages/cartwin-' . $locale;

		foreach ( array( $base . '.l10n.php', $base . '.mo' ) as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}

			$translations = WP_Translation_File::create( $file );
			if ( $translations && null === $translations->error() ) {
				$this->ui_translations = $translations;
				break;
			}
		}

		return $this->ui_translations;
	}

	/**
	 * Whether the request shows one of the plugin's own admin screens.
	 *
	 * Checked without any other plugin class, because the gettext filters run very early
	 * in a request, and during the recovery mode of WordPress.
	 *
	 * @return bool
	 */
	private function on_plugin_screen() {
		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks a language file.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return 'cartwin' === $page;
	}

	/**
	 * Looks a string up in the translation file chosen in the settings.
	 *
	 * A message with plural forms is stored as "one\0many"; a plain lookup wants the first.
	 *
	 * @param string $text Original string, or "context\x04string".
	 * @return string|false
	 */
	private function own_translation( $text ) {
		$translations = $this->ui_translations();
		$own          = $translations ? $translations->translate( $text ) : false;

		if ( false === $own ) {
			return false;
		}
		$forms = explode( "\0", $own );

		return $forms[0];
	}

	/**
	 * Picks the plural form from the translation file chosen in the settings.
	 *
	 * The file stores a message with plural forms under its singular, as "one\0many",
	 * the way WordPress reads it too.
	 *
	 * @param string $text     Lookup key, "singular\0plural".
	 * @param int    $number   Count.
	 * @param string $fallback Translation WordPress produced.
	 * @return string
	 */
	private function own_plural( $text, $number, $fallback ) {
		$translations = $this->ui_translations();
		if ( ! $translations ) {
			return $fallback;
		}

		$translated = $translations->translate( $text );
		if ( false === $translated ) {
			$translated = $translations->translate( (string) strstr( $text, "\0", true ) );
		}
		if ( false === $translated ) {
			return $fallback;
		}

		$forms = explode( "\0", $translated );
		$index = $translations->get_plural_form( (int) $number );
		// A file without the plural form of this message would show "3 cart": leave it to WordPress.
		if ( ! isset( $forms[ $index ] ) ) {
			return $fallback;
		}

		return $forms[ $index ];
	}

	/**
	 * Filters a translated string of the plugin's text domain.
	 *
	 * @param string $translation Translation WordPress produced.
	 * @param string $text        Original string.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function translate_text( $translation, $text, $domain ) {
		// Only the plugin's own screens speak the chosen language; emails, restore pages
		// and every other request keep the site language.
		if ( ! $this->on_plugin_screen() ) {
			return $translation;
		}

		if ( 'cartwin' !== $domain ) {
			return $translation;
		}

		$own = $this->own_translation( $text );

		return false === $own ? $translation : $own;
	}

	/**
	 * Filters a translated string that carries a context.
	 *
	 * @param string $translation Translation WordPress produced.
	 * @param string $text        Original string.
	 * @param string $context     Context.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function translate_text_with_context( $translation, $text, $context, $domain ) {
		// Only the plugin's own screens speak the chosen language; emails, restore pages
		// and every other request keep the site language.
		if ( ! $this->on_plugin_screen() ) {
			return $translation;
		}

		if ( 'cartwin' !== $domain ) {
			return $translation;
		}

		$own = $this->own_translation( $context . "\4" . $text );

		return false === $own ? $translation : $own;
	}

	/**
	 * Filters a translated plural string of the plugin's text domain.
	 *
	 * @param string $translation Translation WordPress produced.
	 * @param string $single      Singular form.
	 * @param string $plural      Plural form.
	 * @param int    $number      Count.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function translate_plural( $translation, $single, $plural, $number, $domain ) {
		// Only the plugin's own screens speak the chosen language; emails, restore pages
		// and every other request keep the site language.
		if ( ! $this->on_plugin_screen() ) {
			return $translation;
		}

		if ( 'cartwin' !== $domain ) {
			return $translation;
		}

		return $this->own_plural( $single . "\0" . $plural, $number, $translation );
	}

	/**
	 * Filters a translated plural string that carries a context.
	 *
	 * @param string $translation Translation WordPress produced.
	 * @param string $single      Singular form.
	 * @param string $plural      Plural form.
	 * @param int    $number      Count.
	 * @param string $context     Context.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function translate_plural_with_context( $translation, $single, $plural, $number, $context, $domain ) {
		// Only the plugin's own screens speak the chosen language; emails, restore pages
		// and every other request keep the site language.
		if ( ! $this->on_plugin_screen() ) {
			return $translation;
		}

		if ( 'cartwin' !== $domain ) {
			return $translation;
		}

		return $this->own_plural( $context . "\4" . $single . "\0" . $plural, $number, $translation );
	}

	/**
	 * Adds a "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( CartWin_Admin::url( 'dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'cartwin' ) . '</a>',
			'<a href="' . esc_url( CartWin_Admin::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'cartwin' ) . '</a>',
			'<a href="' . esc_url( CartWin_Admin_Promo::review_url() ) . '" target="_blank" rel="noopener"><span class="cartwin-stars-glyph">&#9733;&#9733;&#9733;&#9733;&#9733;</span> ' . esc_html__( 'Rate it', 'cartwin' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Notice shown when WooCommerce is not active.
	 */
	public function missing_woocommerce_notice() {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'CartWin needs WooCommerce to be installed and active.', 'cartwin' );
		echo '</p></div>';
	}
}
