<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Diagnostics {

	public function render_content() {
		echo '<p style="margin-top:16px;">' . esc_html__( 'This page helps you check why suggestions are (not) shown on the frontend.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p>';

		$this->section_environment();
		$this->section_products();
		$this->section_categories();
		$this->section_engine_preview();
		$this->section_cache();
	}

	private function section_cache() {
		$enabled = (bool) WCCS_Settings::get( 'cache_enabled' );
		$ttl     = (int) WCCS_Settings::get( 'cache_ttl' );
		$version = WCCS_Engine::cache_version();

		echo '<h2>' . esc_html__( '5. Cache', 'cross-sell-with-discounts-for-woocommerce' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:800px;"><tbody>';
		printf(
			'<tr><th>%s</th><td>%s</td></tr>',
			esc_html__( 'Cache', 'cross-sell-with-discounts-for-woocommerce' ),
			$enabled
				? '<span style="color:#2e7d32;">✓ ' . esc_html__( 'Active', 'cross-sell-with-discounts-for-woocommerce' ) . '</span>'
				: '<span style="color:#c62828;">' . esc_html__( 'Off', 'cross-sell-with-discounts-for-woocommerce' ) . '</span>'
		);
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Lifetime', 'cross-sell-with-discounts-for-woocommerce' ), esc_html( WCCS_Settings::ttl_label( $ttl ) ) );
		printf( '<tr><th>%s</th><td>%d</td></tr>', esc_html__( 'Cache generation', 'cross-sell-with-discounts-for-woocommerce' ), (int) $version );
		echo '</tbody></table>';

		echo '<form method="post" style="margin-top:12px;">';
		wp_nonce_field( 'wccs_flush_cache' );
		echo '<input type="hidden" name="wccs_flush_cache" value="1" />';
		echo '<button type="submit" class="button">' . esc_html__( 'Clear cache now', 'cross-sell-with-discounts-for-woocommerce' ) . '</button>';
		echo ' <span class="description">' . esc_html__( 'Forces the suggestions to be recalculated on the next request. Only needed if suggestions ever appear outdated.', 'cross-sell-with-discounts-for-woocommerce' ) . '</span>';
		echo '</form>';
	}

	private function section_environment() {
		$theme       = wp_get_theme();
		$theme_name  = $theme->get( 'Name' );
		$theme_ver   = $theme->get( 'Version' );
		$is_flatsome = WCCS_Plugin::is_flatsome();

		echo '<h2>' . esc_html__( '1. Environment', 'cross-sell-with-discounts-for-woocommerce' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:800px;"><tbody>';
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'WooCommerce version', 'cross-sell-with-discounts-for-woocommerce' ), esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : '—' ) );
		printf( '<tr><th>%s</th><td>%s (%s)</td></tr>', esc_html__( 'Active theme', 'cross-sell-with-discounts-for-woocommerce' ), esc_html( $theme_name ), esc_html( $theme_ver ) );
		printf(
			'<tr><th>%s</th><td>%s</td></tr>',
			esc_html__( 'Mini-cart integration', 'cross-sell-with-discounts-for-woocommerce' ),
			$is_flatsome
				? '<span style="color:#2e7d32;">✓ ' . esc_html__( 'Flatsome adapter active', 'cross-sell-with-discounts-for-woocommerce' ) . '</span>'
				: '<span style="color:#2e7d32;">✓ ' . esc_html__( 'WooCommerce standard hook', 'cross-sell-with-discounts-for-woocommerce' ) . '</span> <span style="color:#666;">' . esc_html__( '(theme-neutral; for themes without a standard mini-cart use the shortcode [wccs_cross_sell] or the block)', 'cross-sell-with-discounts-for-woocommerce' ) . '</span>'
		);
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Plugin version', 'cross-sell-with-discounts-for-woocommerce' ), esc_html( WCCS_VERSION ) );
		echo '</tbody></table>';
	}

	private function section_products() {
		$query = new WP_Query( array(
			'post_type'      => 'product',
			// Admin-Statusseite: durch META_ENABLED='yes' auf die kleine Menge
			// freigeschalteter Cross-Sell-Produkte begrenzt (Diagnose-Auflistung).
			// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				array(
					'key'   => WCCS_Plugin::META_ENABLED,
					'value' => 'yes',
				),
			),
		) );

		echo '<h2>' . esc_html__( '2. Products marked as cross-sell', 'cross-sell-with-discounts-for-woocommerce' ) . '</h2>';

		if ( empty( $query->posts ) ) {
			echo '<p style="color:#c62828;"><strong>' . esc_html__( 'No product is marked as cross-sell.', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'Open a product, go to the "Cross-Selling" tab, tick the checkbox and select at least one target category.', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p>';
			return;
		}

		echo '<table class="widefat striped" style="max-width:1000px;"><thead><tr>';
		echo '<th>ID</th><th>Produkt</th><th>Rabatt</th><th>Priorität</th><th>Ziel-Kategorien</th><th>Kaufbar?</th>';
		echo '</tr></thead><tbody>';
		foreach ( $query->posts as $pid ) {
			$product  = wc_get_product( $pid );
			$discount = get_post_meta( $pid, WCCS_Plugin::META_DISCOUNT, true );
			$priority = get_post_meta( $pid, WCCS_Plugin::META_PRIORITY, true );
			$targets  = get_post_meta( $pid, WCCS_Plugin::META_TARGET_CAT, true );
			$targets  = is_array( $targets ) ? $targets : array();

			$target_names = array();
			foreach ( $targets as $tid ) {
				$t = get_term( (int) $tid, 'product_cat' );
				if ( $t && ! is_wp_error( $t ) ) {
					$target_names[] = $t->name;
				}
			}

			$purchasable = $product && $product->is_purchasable() && $product->is_in_stock();

			printf(
				'<tr><td>%d</td><td>%s</td><td>%s%%</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				(int) $pid,
				$product ? esc_html( $product->get_name() ) : '—',
				esc_html( $discount === '' ? '0' : $discount ),
				(int) $priority,
				$target_names ? esc_html( implode( ', ', $target_names ) ) : '<span style="color:#c62828;">' . esc_html__( 'none!', 'cross-sell-with-discounts-for-woocommerce' ) . '</span>',
				$purchasable ? '<span style="color:#2e7d32;">✓</span>' : '<span style="color:#c62828;">✗</span>'
			);
		}
		echo '</tbody></table>';
	}

	private function section_categories() {
		$active = WCCS_Engine::get_active_categories();

		echo '<h2>' . esc_html__( '3. Enabled categories', 'cross-sell-with-discounts-for-woocommerce' ) . '</h2>';

		if ( empty( $active ) ) {
			echo '<p style="color:#c62828;"><strong>' . esc_html__( 'No category has cross-selling enabled.', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'Open Products → Categories, edit e.g. "Drinks", and tick "Enable cross-selling".', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p>';
			return;
		}

		echo '<table class="widefat striped" style="max-width:1000px;"><thead><tr>';
		echo '<th>ID</th><th>Kategorie</th><th>Max</th><th>Cross-Sell-Produkte für diese Kategorie</th>';
		echo '</tr></thead><tbody>';
		foreach ( $active as $cat ) {
			$max       = (int) get_term_meta( $cat->term_id, WCCS_Plugin::TERM_META_MAX, true );
			$product_ids = WCCS_Engine::get_cross_sell_products_for_category( $cat->term_id );
			$names = array();
			foreach ( $product_ids as $pid ) {
				$p = wc_get_product( $pid );
				if ( $p ) {
					$names[] = $p->get_name();
				}
			}

			printf(
				'<tr><td>%d</td><td>%s</td><td>%d</td><td>%s</td></tr>',
				(int) $cat->term_id,
				esc_html( $cat->name ),
				(int) ( $max ? $max : 3 ),
				$names ? esc_html( implode( ', ', $names ) ) : '<span style="color:#c62828;">' . esc_html__( 'no products assigned', 'cross-sell-with-discounts-for-woocommerce' ) . '</span>'
			);
		}
		echo '</tbody></table>';
	}

	private function section_engine_preview() {
		echo '<h2>' . esc_html__( '4. Engine preview', 'cross-sell-with-discounts-for-woocommerce' ) . '</h2>';

		// Read-only-Vorschau auf der Admin-Statusseite: rein anzeigend, ändert keine
		// Daten, nur eine Produkt-ID zum Simulieren. Kein Nonce nötig (GET-Filter).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$simulate_id = isset( $_GET['wccs_sim'] ) ? absint( wp_unslash( $_GET['wccs_sim'] ) ) : 0;

		echo '<form method="get" style="margin:10px 0;padding:10px;background:#fafafa;border:1px solid #e1e1e1;">';
		echo '<input type="hidden" name="page" value="wccs" />';
		echo '<input type="hidden" name="tab" value="status" />';
		echo '<label><strong>' . esc_html__( 'Simulate cart with product:', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
		echo '<select name="wccs_sim" style="min-width:250px;">';
		echo '<option value="0">' . esc_html__( '— (simulate nothing)', 'cross-sell-with-discounts-for-woocommerce' ) . '</option>';
		$all_products = get_posts( array(
			'post_type'      => 'product',
			'posts_per_page' => 100,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		foreach ( $all_products as $p ) {
			printf(
				'<option value="%d" %s>%s (ID %d)</option>',
				(int) $p->ID,
				selected( $simulate_id, $p->ID, false ),
				esc_html( $p->post_title ),
				(int) $p->ID
			);
		}
		echo '</select> ';
		echo '<button class="button">' . esc_html__( 'Simulate', 'cross-sell-with-discounts-for-woocommerce' ) . '</button>';
		echo '</label>';
		echo '<p class="description" style="margin-top:6px;">' . esc_html__( 'Simulates a cart with the selected product and shows what the engine would output. Useful because there is normally no cart in the admin.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p>';
		echo '</form>';

		if ( ! function_exists( 'WC' ) ) {
			echo '<p>' . esc_html__( 'WooCommerce not available.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p>';
			return;
		}

		// WICHTIG: Simulation läuft rein rechnerisch über eine Produkt-Liste —
		// NIE den echten Warenkorb verändern (früher: empty_cart() + add_to_cart()).
		if ( $simulate_id > 0 ) {
			$sim_product_ids = array( $simulate_id );
		} else {
			$sim_product_ids = ( WC()->cart ) ? WCCS_Engine::get_cart_product_ids() : array();
		}

		echo '<p><strong>' . esc_html__( 'Cart (current/simulated):', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
		if ( empty( $sim_product_ids ) ) {
			echo esc_html__( 'empty. Select a product above and click "Simulate".', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p>';
			return;
		}

		$cart_names = array();
		foreach ( $sim_product_ids as $pid ) {
			$p = wc_get_product( $pid );
			if ( $p ) {
				$cart_names[] = $p->get_name();
			}
		}
		echo esc_html( implode( ', ', $cart_names ) ) . '</p>';

		$cart_cats = WCCS_Engine::category_ids_from_products( $sim_product_ids );
		$cat_names = array();
		foreach ( $cart_cats as $tid ) {
			$t = get_term( $tid, 'product_cat' );
			if ( $t && ! is_wp_error( $t ) ) {
				$cat_names[] = $t->name;
			}
		}
		echo '<p><strong>' . esc_html__( 'Categories in the cart (incl. parent categories):', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
		echo esc_html( implode( ', ', $cat_names ) ) . '</p>';

		$sections = WCCS_Engine::build_sections_for_products( $sim_product_ids );

		if ( empty( $sections ) ) {
			echo '<p style="color:#c62828;"><strong>' . esc_html__( 'The engine returns 0 sections.', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'Possible causes: no category enabled, no product has a matching target category, or all candidates are already in the cart.', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p>';
			return;
		}

		echo '<p style="color:#2e7d32;"><strong>' . esc_html__( 'The engine would suggest the following products (grouped by trigger category):', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong></p>';
		foreach ( $sections as $s ) {
			$cat = get_term( (int) $s['category_id'], 'product_cat' );
			$cat_label = ( $cat && ! is_wp_error( $cat ) ) ? $cat->name : ( '#' . (int) $s['category_id'] );
			echo '<div style="margin:8px 0;padding:8px;background:#f4f4f4;border-left:3px solid #2e7d32;">';
			echo '<strong>' . esc_html( $cat_label ) . '</strong><br>';
			$prod_names = array();
			foreach ( $s['product_ids'] as $pid ) {
				$p = wc_get_product( $pid );
				if ( $p ) {
					$prod_names[] = $p->get_name();
				}
			}
			echo esc_html( implode( ' · ', $prod_names ) );
			echo '</div>';
		}
	}
}
