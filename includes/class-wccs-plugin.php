<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Plugin {

	const META_ENABLED    = '_wccs_enabled';
	const META_DISCOUNT   = '_wccs_discount';
	const META_TARGET_CAT = '_wccs_target_categories';
	const META_PRIORITY   = '_wccs_priority';
	const META_SHORT_DESC = '_wccs_short_desc';

	const TERM_META_ENABLED  = 'wccs_enabled';
	const TERM_META_MAX      = 'wccs_max_items';

	const CART_META_APPLIED_DISCOUNT = '_wccs_applied_discount';
	const CART_META_ORIGINAL_PRICE   = '_wccs_original_price';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Ist Flatsome das aktive Theme (auch als Parent bei einem Child-Theme)?
	 * Basis für den Flatsome-Kompatibilitäts-Adapter — der Kern läuft theme-neutral.
	 */
	public static function is_flatsome() {
		return 'flatsome' === strtolower( (string) wp_get_theme()->get_template() );
	}

	public function init() {
		new WCCS_Settings();
		new WCCS_Product_Settings();
		new WCCS_Category_Settings();
		new WCCS_Discount();
		new WCCS_Display();

		// Flatsome-Adapter: nur bei aktivem Flatsome dessen native Mini-Cart-
		// Cross-Sells abschalten. Andere Themes bleiben unberührt.
		if ( self::is_flatsome() ) {
			add_filter( 'flatsome_mini_cart_cross_sells_total', '__return_zero' );
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 999 );

		// Cache-Invalidierung (F5): jede Änderung an Produkten oder Cross-Sell-
		// Kategorien setzt die Cache-Generation eins hoch. Produkt-Speichern deckt
		// auch unsere Meta ab (läuft im selben Request). Bestandsänderungen sind
		// bewusst NICHT dabei — Verfügbarkeit wird beim Rendern frisch geprüft.
		add_action( 'save_post_product', array( 'WCCS_Engine', 'bump_cache_version' ) );
		add_action( 'woocommerce_update_product', array( 'WCCS_Engine', 'bump_cache_version' ) );
		add_action( 'woocommerce_new_product', array( 'WCCS_Engine', 'bump_cache_version' ) );
		add_action( 'trashed_post', array( 'WCCS_Engine', 'maybe_bump_for_post' ) );
		add_action( 'untrashed_post', array( 'WCCS_Engine', 'maybe_bump_for_post' ) );
		add_action( 'deleted_post', array( 'WCCS_Engine', 'maybe_bump_for_post' ) );
		add_action( 'created_product_cat', array( 'WCCS_Engine', 'bump_cache_version' ) );
		add_action( 'edited_product_cat', array( 'WCCS_Engine', 'bump_cache_version' ) );
		add_action( 'delete_product_cat', array( 'WCCS_Engine', 'bump_cache_version' ) );
	}

	public function enqueue_assets() {
		if ( ! function_exists( 'is_woocommerce' ) ) {
			return;
		}

		wp_enqueue_style(
			'wccs-style',
			WCCS_URL . 'assets/css/cross-sell.css',
			array(),
			WCCS_VERSION
		);

		wp_enqueue_script(
			'wccs-script',
			WCCS_URL . 'assets/js/cross-sell.js',
			array( 'jquery', 'wc-add-to-cart' ),
			WCCS_VERSION,
			true
		);

		$prefetch_paths   = $this->dynamic_page_paths();
		$exclude_prefetch = ! empty( $prefetch_paths );

		wp_localize_script( 'wccs-script', 'wccsData', array(
			'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
			'nonce'                => wp_create_nonce( 'wccs_add_to_cart' ),
			'i18nError'            => __( 'Error while adding. Please try again.', 'cross-sell-with-discounts-for-woocommerce' ),
			'excludePrefetch'      => $exclude_prefetch,
			'prefetchExcludePaths' => $prefetch_paths,
		) );
	}

	/**
	 * Pfade der dynamischen WooCommerce-Seiten (Warenkorb, Kasse, Mein-Konto) —
	 * sprachunabhängig aus WooCommerce ermittelt, nicht hartkodiert. Für den
	 * optionalen Prefetch-Ausschluss (siehe cross-sell.js).
	 */
	private function dynamic_page_paths() {
		$paths = array();
		if ( ! function_exists( 'wc_get_cart_url' ) ) {
			return $paths;
		}
		// Nur die einzeln aktivierten Seiten aufnehmen.
		$map = array(
			'exclude_prefetch_cart'     => wc_get_cart_url(),
			'exclude_prefetch_checkout' => wc_get_checkout_url(),
			'exclude_prefetch_account'  => wc_get_page_permalink( 'myaccount' ),
		);
		foreach ( $map as $setting => $url ) {
			if ( ! WCCS_Settings::get( $setting ) || ! $url ) {
				continue;
			}
			$path = wp_parse_url( $url, PHP_URL_PATH );
			$path = $path ? untrailingslashit( $path ) : '';
			// Leere oder Root-Pfade überspringen — sonst würde man alles ausschließen.
			if ( '' !== $path && '/' !== $path && ! in_array( $path, $paths, true ) ) {
				$paths[] = $path;
			}
		}
		return $paths;
	}
}
