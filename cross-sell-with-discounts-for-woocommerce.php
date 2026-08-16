<?php
/**
 * Plugin Name: Cross-Sell with Discounts for WooCommerce
 * Plugin URI:  https://smartpixels.de/cross-sell-with-discounts-for-woocommerce/
 * Description: Category-based cross-sell suggestions with an optional discount and badge in the mini-cart, cart, and checkout. Theme-neutral, with optional adapters for Flatsome and WooFood.
 * Version:     1.13.2
 * Author:      SmartPixels
 * Author URI:  https://smartpixels.de/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cross-sell-with-discounts-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 10.9
 */

defined( 'ABSPATH' ) || exit;

define( 'WCCS_VERSION', '1.13.2' );
define( 'WCCS_FILE', __FILE__ );
define( 'WCCS_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCCS_URL', plugin_dir_url( __FILE__ ) );

// HPOS (High-Performance Order Storage) — Kompatibilität deklarieren. Das Plugin
// greift nur auf Cart/Produkte/Terms zu (keine direkten Order-CRUD-Zugriffe),
// ist also faktisch kompatibel; hier nur die formale Deklaration für WooCommerce.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WCCS_FILE, true );
	}
} );

add_action( 'plugins_loaded', 'wccs_bootstrap', 20 );

function wccs_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Cross-Sell with Discounts requires an active WooCommerce plugin.', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p></div>';
		} );
		return;
	}

	// Kein load_plugin_textdomain nötig: WordPress lädt die Übersetzungen für wp.org-
	// Plugins automatisch „just in time" (gebündelte .mo in /languages via Domain-Path-
	// Header sowie Sprachpakete von translate.wordpress.org).

	require_once WCCS_PATH . 'includes/class-wccs-plugin.php';
	require_once WCCS_PATH . 'includes/class-wccs-settings.php';
	require_once WCCS_PATH . 'includes/class-wccs-product-settings.php';
	require_once WCCS_PATH . 'includes/class-wccs-category-settings.php';
	require_once WCCS_PATH . 'includes/class-wccs-engine.php';
	require_once WCCS_PATH . 'includes/class-wccs-discount.php';
	require_once WCCS_PATH . 'includes/class-wccs-display.php';
	require_once WCCS_PATH . 'includes/class-wccs-diagnostics.php';

	WCCS_Plugin::instance()->init();
}

// „Einstellungen"-Link in der Plugin-Übersicht (neben „Deaktivieren").
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wccs_action_links' );
function wccs_action_links( $links ) {
	$settings = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'admin.php?page=wccs' ) ),
		esc_html__( 'Settings', 'cross-sell-with-discounts-for-woocommerce' )
	);
	array_unshift( $links, $settings );
	return $links;
}

register_activation_hook( __FILE__, 'wccs_on_activate' );
function wccs_on_activate() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html__( 'Please install and activate WooCommerce first.', 'cross-sell-with-discounts-for-woocommerce' ),
			esc_html__( 'Plugin activation aborted', 'cross-sell-with-discounts-for-woocommerce' ),
			array( 'back_link' => true )
		);
	}
}
