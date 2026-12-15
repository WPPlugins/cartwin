<?php
/**
 * Plugin Name:       CartWin – Abandoned Cart Recovery for WooCommerce
 * Description:       Turn abandoned carts into winning checkouts. Bring shoppers back with scheduled recovery emails, SMS and WhatsApp follow-ups, a rule engine, per-cart coupons, tracking and reports — all free, in a classic WordPress admin interface.
 * Version:           1.0.7
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            CartWin
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cartwin
 * Requires Plugins:  woocommerce
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

define( 'CARTWIN_VERSION', '1.0.7' );
define( 'CARTWIN_FILE', __FILE__ );
define( 'CARTWIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'CARTWIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CARTWIN_BASENAME', plugin_basename( __FILE__ ) );

require_once CARTWIN_PATH . 'includes/class-cartwin-plugin.php';

register_activation_hook( __FILE__, array( 'CartWin_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CartWin_Install', 'deactivate' ) );

CartWin_Plugin::instance();
