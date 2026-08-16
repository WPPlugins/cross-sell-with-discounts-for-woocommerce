<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Engine {

	/** Option, die die aktuelle Cache-Generation hält. Hochzählen = alles invalidieren. */
	const CACHE_VERSION_OPTION = 'wccs_cache_version';

	// ---------------------------------------------------------------------
	// Cache-Schicht (F5). Die teuren Meta-Abfragen hängen NUR von Produkt-/
	// Kategorie-Einstellungen ab (nicht vom Warenkorb) → sicher cachebar.
	// Invalidierung über einen Versions-Zähler: Bei jeder relevanten Änderung
	// wird die Version erhöht, wodurch alle alten Transient-Keys ins Leere
	// laufen (und per TTL von selbst verfallen). Lagerbestand/Kaufbarkeit sind
	// NICHT Teil des Caches — die werden beim Rendern ohnehin frisch geprüft.
	// ---------------------------------------------------------------------

	private static function cache_enabled() {
		return (bool) WCCS_Settings::get( 'cache_enabled' );
	}

	private static function cache_ttl() {
		$ttl = (int) WCCS_Settings::get( 'cache_ttl' );
		return $ttl > 0 ? $ttl : 12 * HOUR_IN_SECONDS;
	}

	public static function cache_version() {
		return (int) get_option( self::CACHE_VERSION_OPTION, 1 );
	}

	/** Invalidiert den gesamten Cross-Sell-Cache (Versions-Sprung). */
	public static function bump_cache_version() {
		update_option( self::CACHE_VERSION_OPTION, self::cache_version() + 1, false );
	}

	/** Bump nur, wenn ein Produkt betroffen ist (für generische Post-Hooks). */
	public static function maybe_bump_for_post( $post_id ) {
		if ( 'product' === get_post_type( $post_id ) ) {
			self::bump_cache_version();
		}
	}

	private static function cache_key( $suffix ) {
		return 'wccs_c' . self::cache_version() . '_' . $suffix;
	}

	public static function get_cart_category_ids() {
		$ids = array();
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $ids;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			// Cross-Sell arbeitet auf Produktebene — auch bei Variationen zählt die
			// Kategorie des Elternprodukts (product_id), nicht die Variation.
			$pid = (int) $item['product_id'];
			$terms = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $tid ) {
					$ids[ (int) $tid ] = true;
					foreach ( get_ancestors( (int) $tid, 'product_cat' ) as $anc ) {
						$ids[ (int) $anc ] = true;
					}
				}
			}
		}
		return array_keys( $ids );
	}

	public static function get_cart_product_ids() {
		$ids = array();
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $ids;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$ids[] = (int) $item['product_id'];
		}
		return array_unique( $ids );
	}

	public static function get_active_categories() {
		// Gecacht wird die geordnete Liste der Term-IDs (spart meta_query + usort).
		// Die WP_Term-Objekte werden anschließend über get_term() rehydriert — das
		// ist bereits durch WordPress' Objekt-Cache günstig und hält Namensänderungen
		// aktuell (zusätzlich bricht ein Kategorie-Edit die Version ohnehin).
		$key = self::cache_enabled() ? self::cache_key( 'active_cat_ids' ) : '';
		$ids = false;

		if ( $key ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				$ids = $cached;
			}
		}

		if ( false === $ids ) {
			$terms = get_terms( array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
				// Kleiner, gecachter Term-Scan (aktive Trigger-Kategorien).
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query' => array(
					array(
						'key'   => WCCS_Plugin::TERM_META_ENABLED,
						'value' => '1',
					),
				),
			) );

			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				$ids = array();
			} else {
				usort( $terms, function ( $a, $b ) {
					$oa = (int) get_term_meta( $a->term_id, 'order', true );
					$ob = (int) get_term_meta( $b->term_id, 'order', true );
					if ( $oa === $ob ) {
						return strcmp( $a->name, $b->name );
					}
					return $oa < $ob ? -1 : 1;
				} );
				$ids = array_map( function ( $t ) {
					return (int) $t->term_id;
				}, $terms );
			}

			if ( $key ) {
				set_transient( $key, $ids, self::cache_ttl() );
			}
		}

		$out = array();
		foreach ( $ids as $tid ) {
			$term = get_term( (int) $tid, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$out[] = $term;
			}
		}
		return $out;
	}

	public static function get_cross_sell_products_for_category( $cat_id ) {
		$cat_id = (int) $cat_id;

		// Kandidatenliste hängt nur an Produkt-Metas → cachebar. Der teure Teil
		// (posts_per_page=-1 + LIKE-Meta-Query) läuft so nur einmal pro Generation.
		$key = self::cache_enabled() ? self::cache_key( 'xs_cat_' . $cat_id ) : '';
		if ( $key ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$query = new WP_Query( array(
			'post_type'      => 'product',
			// Durch META_ENABLED='yes' auf die (kleine, kuratierte) Menge freigeschalteter
			// Cross-Sell-Produkte begrenzt und als Transient gecacht — ein festes Limit
			// würde Produkte fälschlich abschneiden, daher bewusst -1.
			// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => WCCS_Plugin::META_ENABLED,
					'value' => 'yes',
				),
				array(
					'key'     => WCCS_Plugin::META_TARGET_CAT,
					'value'   => sprintf( ':%d;', (int) $cat_id ),
					'compare' => 'LIKE',
				),
			),
		) );

		$ids = array();
		foreach ( $query->posts as $pid ) {
			$targets = get_post_meta( $pid, WCCS_Plugin::META_TARGET_CAT, true );
			if ( is_array( $targets ) && in_array( (int) $cat_id, array_map( 'intval', $targets ), true ) ) {
				$ids[] = (int) $pid;
			}
		}

		if ( $key ) {
			set_transient( $key, $ids, self::cache_ttl() );
		}
		return $ids;
	}

	/**
	 * Kategorie-IDs (inkl. Elternkategorien) für eine gegebene Produkt-Liste.
	 * Reine Funktion — liest keinen Cart, damit sie auch für Simulationen taugt.
	 */
	public static function category_ids_from_products( array $product_ids ) {
		$ids = array();
		foreach ( $product_ids as $pid ) {
			$terms = wp_get_post_terms( (int) $pid, 'product_cat', array( 'fields' => 'ids' ) );
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $tid ) {
				$ids[ (int) $tid ] = true;
				foreach ( get_ancestors( (int) $tid, 'product_cat' ) as $anc ) {
					$ids[ (int) $anc ] = true;
				}
			}
		}
		return array_keys( $ids );
	}

	public static function build_sections() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return array();
		}
		return self::build_sections_for_products( self::get_cart_product_ids() );
	}

	/**
	 * Baut die Vorschlags-Abschnitte für eine gegebene Produkt-Liste — OHNE den
	 * echten Warenkorb anzufassen. Basis für build_sections() (Frontend) und die
	 * Admin-Diagnose-Vorschau (Simulation), die früher fälschlich empty_cart() rief.
	 */
	public static function build_sections_for_products( array $product_ids ) {
		$sections = array();

		$cart_product_ids = array_values( array_unique( array_map( 'intval', $product_ids ) ) );
		if ( empty( $cart_product_ids ) ) {
			return $sections;
		}

		$cart_cat_ids = self::category_ids_from_products( $cart_product_ids );
		if ( empty( $cart_cat_ids ) ) {
			return $sections;
		}

		$categories = self::get_active_categories();
		$already_shown = array();

		foreach ( $categories as $cat ) {
			$cat_id = (int) $cat->term_id;

			if ( ! in_array( $cat_id, $cart_cat_ids, true ) ) {
				continue;
			}

			$max = (int) get_term_meta( $cat_id, WCCS_Plugin::TERM_META_MAX, true );
			$max = $max > 0 ? min( 20, $max ) : 3;

			$candidates = self::get_cross_sell_products_for_category( $cat_id );

			$candidates = array_values( array_filter( $candidates, function ( $pid ) use ( $cart_product_ids, $already_shown ) {
				if ( in_array( (int) $pid, $cart_product_ids, true ) ) {
					return false;
				}
				if ( in_array( (int) $pid, $already_shown, true ) ) {
					return false;
				}
				$product = wc_get_product( $pid );
				if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
					return false;
				}
				return true;
			} ) );

			usort( $candidates, function ( $a, $b ) {
				$pa = (int) get_post_meta( $a, WCCS_Plugin::META_PRIORITY, true );
				$pb = (int) get_post_meta( $b, WCCS_Plugin::META_PRIORITY, true );
				if ( $pa === $pb ) {
					return 0;
				}
				return $pa < $pb ? 1 : -1;
			} );

			$candidates = array_slice( $candidates, 0, $max );

			if ( empty( $candidates ) ) {
				continue;
			}

			$already_shown = array_merge( $already_shown, $candidates );

			$sections[] = array(
				'category_id' => $cat_id,
				'product_ids' => $candidates,
			);
		}

		return $sections;
	}

	/**
	 * Request-Level-Memo: Kategorie-ID (inkl. Elternkategorien) → [ product_id => true ]
	 * der Warenkorb-Produkte, die diese Kategorie beisteuern. Einmal pro Request
	 * gebaut; erlaubt die Trigger-Prüfung je Produkt ohne erneuten Cart-Durchlauf.
	 */
	private static $cart_cat_map = null;

	/** Memo verwerfen (bei Cart-Neuberechnung / geleertem Warenkorb). */
	public static function flush_cart_memo() {
		self::$cart_cat_map = null;
	}

	private static function cart_category_map() {
		if ( null !== self::$cart_cat_map ) {
			return self::$cart_cat_map;
		}
		$map = array();
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				$pid   = (int) $item['product_id'];
				$terms = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
				if ( ! is_array( $terms ) ) {
					continue;
				}
				$cats = array();
				foreach ( array_map( 'intval', $terms ) as $tid ) {
					$cats[ $tid ] = true;
					foreach ( get_ancestors( $tid, 'product_cat' ) as $anc ) {
						$cats[ (int) $anc ] = true;
					}
				}
				foreach ( array_keys( $cats ) as $c ) {
					$map[ $c ][ $pid ] = true;
				}
			}
		}
		self::$cart_cat_map = $map;
		return $map;
	}

	/**
	 * Liegt ein ANDERES Produkt im Warenkorb, dessen (Eltern-)Kategorie in
	 * $targets fällt? Self-Ausschluss bleibt erhalten (ein Produkt triggert sich
	 * nicht selbst).
	 */
	private static function trigger_present_for( $product_id, array $targets ) {
		$map = self::cart_category_map();
		foreach ( $targets as $t ) {
			if ( empty( $map[ $t ] ) ) {
				continue;
			}
			foreach ( array_keys( $map[ $t ] ) as $contrib_pid ) {
				if ( (int) $contrib_pid !== (int) $product_id ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function get_discount_for_product( $product_id ) {
		$product_id = (int) $product_id;

		if ( get_post_meta( $product_id, WCCS_Plugin::META_ENABLED, true ) !== 'yes' ) {
			return 0.0;
		}

		$targets = get_post_meta( $product_id, WCCS_Plugin::META_TARGET_CAT, true );
		if ( ! is_array( $targets ) || empty( $targets ) ) {
			return 0.0;
		}
		$targets = array_map( 'intval', $targets );

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0.0;
		}

		if ( ! self::trigger_present_for( $product_id, $targets ) ) {
			return 0.0;
		}

		// Produkt-Rabatt (kann 0 sein — Add-ons dürfen dennoch einen Rabatt setzen).
		$raw         = get_post_meta( $product_id, WCCS_Plugin::META_DISCOUNT, true );
		$product_pct = ( '' === $raw || null === $raw ) ? 0.0 : max( 0.0, floatval( $raw ) );

		/**
		 * Schnittstelle für Add-ons (Pro): effektiver Cross-Sell-Rabatt (%) vor der
		 * Deckelung auf 100 %. Der Filter feuert für alle qualifizierten Produkte
		 * (Trigger vorhanden) — auch bei Produkt-Rabatt 0, damit ein Add-on einen
		 * eigenen Rabatt setzen kann. Das Pro-Add-on „Rollen-Rabatt" hängt sich hier ein.
		 *
		 * @param float $effective   Basiswert = Produkt-Rabatt.
		 * @param int   $product_id  Produkt-ID.
		 * @param float $product_pct Roher Produkt-Rabatt (%).
		 */
		$effective = (float) apply_filters( 'wccs_effective_discount', $product_pct, $product_id, $product_pct );

		return min( 100.0, max( 0.0, $effective ) );
	}
}
