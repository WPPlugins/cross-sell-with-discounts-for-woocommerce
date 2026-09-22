<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Diagnostics {

	public function render_content() {
		echo '<p style="margin-top:16px;">' . esc_html__( 'This page helps you check why suggestions are (not) shown on the frontend.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p>';

		$this->section_environment();
		$this->section_products();
		$this->section_triggers();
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
			echo esc_html__( 'Open a product, go to the "Cross-Selling" tab, tick the checkbox and select at least one target category or tag.', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p>';
			return;
		}

		// Eine „Ziel-…"-Spalte je Trigger-Taxonomie (Kategorien immer, Tags sobald Pro
		// die Taxonomie registriert). meta-Key kommt aus der Trigger-Konfiguration.
		$tax_labels = array(
			'product_cat' => 'Ziel-Kategorien',
			'product_tag' => 'Ziel-Tags',
		);
		$tax_cols = array();
		foreach ( WCCS_Engine::trigger_taxonomies() as $tax => $cfg ) {
			$tax_cols[ $tax ] = $cfg['target_meta'];
		}

		echo '<table class="widefat striped" style="max-width:1000px;"><thead><tr>';
		echo '<th>ID</th><th>Produkt</th><th>Rabatt</th><th>Priorität</th>';
		foreach ( $tax_cols as $tax => $meta ) {
			$label = isset( $tax_labels[ $tax ] ) ? $tax_labels[ $tax ] : ( 'Ziel: ' . $tax );
			echo '<th>' . esc_html( $label ) . '</th>';
		}
		echo '<th>Kaufbar?</th>';
		echo '</tr></thead><tbody>';

		foreach ( $query->posts as $pid ) {
			$product     = wc_get_product( $pid );
			$discount    = get_post_meta( $pid, WCCS_Plugin::META_DISCOUNT, true );
			$priority    = get_post_meta( $pid, WCCS_Plugin::META_PRIORITY, true );
			$purchasable = $product && $product->is_purchasable() && $product->is_in_stock();

			// Ziel-Term-Namen je Taxonomie sammeln (Zelle leer → neutrales „—").
			$cells   = array();
			$has_any = false;
			foreach ( $tax_cols as $tax => $meta ) {
				$targets = get_post_meta( $pid, $meta, true );
				$targets = is_array( $targets ) ? $targets : array();
				$names   = array();
				foreach ( $targets as $tid ) {
					$t = get_term( (int) $tid, $tax );
					if ( $t && ! is_wp_error( $t ) ) {
						$names[] = $t->name;
					}
				}
				if ( $names ) {
					$has_any = true;
				}
				$cells[] = $names ? esc_html( implode( ', ', $names ) ) : '<span style="color:#999;">—</span>';
			}

			// Warnung nur, wenn das Produkt GAR KEINE Ziele hat (triggert nie).
			$name_html = $product ? esc_html( $product->get_name() ) : '—';
			if ( ! $has_any ) {
				$name_html .= ' <span style="color:#c62828;">(' . esc_html__( 'no targets!', 'cross-sell-with-discounts-for-woocommerce' ) . ')</span>';
			}

			echo '<tr>';
			// $name_html + $cells sind bereits escaped (esc_html + statische Spans).
			printf(
				'<td>%d</td><td>%s</td><td>%s%%</td><td>%d</td>',
				(int) $pid,
				$name_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( $discount === '' ? '0' : $discount ),
				(int) $priority
			);
			foreach ( $cells as $cell ) {
				echo '<td>' . $cell . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '<td>' . ( $purchasable ? '<span style="color:#2e7d32;">✓</span>' : '<span style="color:#c62828;">✗</span>' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private function section_triggers() {
		echo '<h2>' . esc_html__( '3. Trigger terms (categories &amp; tags)', 'cross-sell-with-discounts-for-woocommerce' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A cross-sell product is suggested (and its discount applies) as soon as the cart contains a product from one of its target categories or target tags. No separate activation of the category or tag is required.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p>';

		// Alle freigeschalteten Cross-Sell-Produkte einmal holen. Reine Admin-Diagnose
		// (selten aufgerufen, kein Frontend-Hot-Path) — die Meta-Abfrage über ALLE
		// Cross-Sell-Produkte ist hier gewollt.
		$enabled = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Admin-Diagnose braucht alle Cross-Sell-Produkte.
			'posts_per_page' => -1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-Diagnose, keine Frontend-Abfrage.
			'meta_query'     => array(
				array(
					'key'   => WCCS_Plugin::META_ENABLED,
					'value' => 'yes',
				),
			),
		) );

		if ( empty( $enabled ) ) {
			echo '<p style="color:#c62828;"><strong>' . esc_html__( 'No product is enabled as a cross-sell.', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'Open a product → "Cross-Selling" tab → tick "Use as cross-sell" and select target categories and/or tags.', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p>';
			return;
		}

		$labels = array(
			'product_cat' => __( 'Categories', 'cross-sell-with-discounts-for-woocommerce' ),
			'product_tag' => __( 'Tags', 'cross-sell-with-discounts-for-woocommerce' ),
		);

		foreach ( WCCS_Engine::trigger_taxonomies() as $tax => $cfg ) {
			// Trigger-Term-ID → Namen der Cross-Sell-Produkte, die ihn als Ziel nennen.
			$map = array();
			foreach ( $enabled as $pid ) {
				$targets = get_post_meta( $pid, $cfg['target_meta'], true );
				if ( ! is_array( $targets ) ) {
					continue;
				}
				$product = wc_get_product( $pid );
				$pname   = $product ? $product->get_name() : ( '#' . (int) $pid );
				foreach ( array_map( 'intval', $targets ) as $tid ) {
					$map[ $tid ][] = $pname;
				}
			}

			$tax_obj = get_taxonomy( $tax );
			$heading = isset( $labels[ $tax ] ) ? $labels[ $tax ] : ( $tax_obj ? $tax_obj->labels->name : $tax );
			echo '<h3>' . esc_html( $heading ) . '</h3>';

			if ( empty( $map ) ) {
				echo '<p style="color:#c62828;">' . esc_html__( 'No cross-sell product targets a term of this type yet.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p>';
				continue;
			}

			ksort( $map );
			echo '<table class="widefat striped" style="max-width:1000px;"><thead><tr>';
			echo '<th>ID</th><th>' . esc_html( $heading ) . '</th><th>' . esc_html__( 'Cross-sell products triggered', 'cross-sell-with-discounts-for-woocommerce' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $map as $tid => $names ) {
				$term  = get_term( (int) $tid, $tax );
				$tname = ( $term && ! is_wp_error( $term ) ) ? $term->name : ( '#' . (int) $tid );
				$names = array_values( array_unique( $names ) );
				printf(
					'<tr><td>%d</td><td>%s</td><td>%s</td></tr>',
					(int) $tid,
					esc_html( $tname ),
					esc_html( implode( ', ', $names ) )
				);
			}
			echo '</tbody></table>';
		}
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

		// Tags im Warenkorb (nur relevant, wenn ein Add-on Tag-Trigger registriert hat).
		$cart_tags = WCCS_Engine::term_ids_from_products( 'product_tag', $sim_product_ids, false );
		if ( ! empty( $cart_tags ) ) {
			$tag_names = array();
			foreach ( $cart_tags as $tid ) {
				$t = get_term( $tid, 'product_tag' );
				if ( $t && ! is_wp_error( $t ) ) {
					$tag_names[] = $t->name;
				}
			}
			echo '<p><strong>' . esc_html__( 'Tags in the cart:', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
			echo esc_html( implode( ', ', $tag_names ) ) . '</p>';
		}

		$ids = WCCS_Engine::build_suggestion_ids_for_products( $sim_product_ids );

		if ( empty( $ids ) ) {
			echo '<p style="color:#c62828;"><strong>' . esc_html__( 'The engine returns 0 suggestions.', 'cross-sell-with-discounts-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'Possible causes: no category enabled, no product has a matching target category or tag, or all candidates are already in the cart.', 'cross-sell-with-discounts-for-woocommerce' );
			echo '</p>';
			return;
		}

		$sort  = (string) WCCS_Settings::get( 'suggestion_sort' );
		$max   = (int) WCCS_Settings::get( 'max_suggestions' );
		/* translators: 1: sort mode, 2: max number of suggestions. */
		echo '<p style="color:#2e7d32;"><strong>' . esc_html( sprintf( __( 'The engine would suggest the following products (sorted by "%1$s", capped at %2$d):', 'cross-sell-with-discounts-for-woocommerce' ), $sort, $max ) ) . '</strong></p>';
		echo '<div style="margin:8px 0;padding:8px;background:#f4f4f4;border-left:3px solid #2e7d32;">';
		$prod_names = array();
		foreach ( $ids as $pid ) {
			$p = wc_get_product( $pid );
			if ( $p ) {
				$prod_names[] = $p->get_name();
			}
		}
		echo esc_html( implode( ' · ', $prod_names ) );
		echo '</div>';
	}
}
