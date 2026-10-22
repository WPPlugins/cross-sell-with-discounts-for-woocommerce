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

	/**
	 * Trigger-Taxonomien und ihre Konfiguration. Free triggert nur über
	 * Produktkategorien; Add-ons (Pro) hängen sich hier ein (z. B. Produkt-Tags).
	 *
	 * Konfig je Taxonomie:
	 *  - target_meta  : Produkt-Meta-Key mit der Ziel-Term-Liste (serialisiertes int[]).
	 *  - hierarchical : true = Eltern-Terme mitzählen (Kategorien), false = flach (Tags).
	 *  - gated        : optional; true = nur als Trigger „aktivierte" Terme (via Filter
	 *                   wccs_active_terms). Standardmäßig NICHT gesetzt → implizit: die
	 *                   Zuordnung am Produkt (Ziel-Kategorie/-Tag) genügt, ohne dass der
	 *                   Term separat aktiviert werden muss (konsistent für Kat + Tags).
	 *
	 * @return array<string,array>
	 */
	public static function trigger_taxonomies() {
		$config = array(
			'product_cat' => array(
				'target_meta'  => WCCS_Plugin::META_TARGET_CAT,
				'hierarchical' => true,
			),
		);
		return (array) apply_filters( 'wccs_trigger_taxonomies', $config );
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

	/** Rückwärtskompatibler Wrapper (Produktkategorie). */
	public static function get_cross_sell_products_for_category( $cat_id ) {
		return self::get_cross_sell_products_for_term( 'product_cat', (int) $cat_id, WCCS_Plugin::META_TARGET_CAT );
	}

	/**
	 * Freigeschaltete Cross-Sell-Produkte, die einen bestimmten Trigger-Term (einer
	 * beliebigen Trigger-Taxonomie) in ihrer Ziel-Liste nennen.
	 *
	 * @param string $taxonomy    z. B. 'product_cat' oder 'product_tag'.
	 * @param int    $term_id     Trigger-Term.
	 * @param string $target_meta Produkt-Meta-Key mit der Ziel-Term-Liste (int[]).
	 * @return int[]
	 */
	public static function get_cross_sell_products_for_term( $taxonomy, $term_id, $target_meta ) {
		$term_id = (int) $term_id;

		// Kandidatenliste hängt nur an Produkt-Metas → cachebar. Der teure Teil
		// (posts_per_page=-1 + LIKE-Meta-Query) läuft so nur einmal pro Generation.
		$key = self::cache_enabled() ? self::cache_key( 'xs_' . $taxonomy . '_' . $term_id ) : '';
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
					'key'     => $target_meta,
					'value'   => sprintf( ':%d;', $term_id ),
					'compare' => 'LIKE',
				),
			),
		) );

		$ids = array();
		foreach ( $query->posts as $pid ) {
			$targets = get_post_meta( $pid, $target_meta, true );
			if ( is_array( $targets ) && in_array( $term_id, array_map( 'intval', $targets ), true ) ) {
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
		return self::term_ids_from_products( 'product_cat', $product_ids, true );
	}

	/**
	 * Term-IDs einer Taxonomie für eine Produkt-Liste. Reine Funktion (kein Cart) →
	 * auch für Simulationen nutzbar. Bei $with_ancestors werden Eltern-Terme (nur bei
	 * hierarchischen Taxonomien wie product_cat sinnvoll) mit aufgenommen.
	 */
	public static function term_ids_from_products( $taxonomy, array $product_ids, $with_ancestors = false ) {
		$ids = array();
		foreach ( $product_ids as $pid ) {
			$terms = wp_get_post_terms( (int) $pid, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $tid ) {
				$ids[ (int) $tid ] = true;
				if ( $with_ancestors ) {
					foreach ( get_ancestors( (int) $tid, $taxonomy ) as $anc ) {
						$ids[ (int) $anc ] = true;
					}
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
		$ids = self::build_suggestion_ids_for_products( $product_ids );
		if ( empty( $ids ) ) {
			return array();
		}
		// Das Display führt ohnehin zu EINER Liste zusammen → eine Section genügt.
		return array( array( 'product_ids' => $ids ) );
	}

	/**
	 * Ermittelt die finale, sortierte und gekappte Vorschlags-Produktliste für eine
	 * gegebene (simulierte) Warenkorb-Produktliste. Trigger über ALLE registrierten
	 * Trigger-Taxonomien (Kategorie, per Add-on z. B. Tags) — Union mit Dedup.
	 *
	 * @param int[] $product_ids Warenkorb-Produkt-IDs.
	 * @return int[] Sortierte, gekappte Vorschlags-IDs.
	 */
	public static function build_suggestion_ids_for_products( array $product_ids ) {
		$cart_product_ids = array_values( array_unique( array_map( 'intval', $product_ids ) ) );
		if ( empty( $cart_product_ids ) ) {
			return array();
		}

		// 1) Kandidaten über alle Trigger-Taxonomien sammeln (Union).
		$candidates = array();
		foreach ( self::trigger_taxonomies() as $taxonomy => $cfg ) {
			$term_ids = self::trigger_term_ids_in_cart_for( $taxonomy, $cfg, $cart_product_ids );
			foreach ( $term_ids as $term_id ) {
				foreach ( self::get_cross_sell_products_for_term( $taxonomy, $term_id, $cfg['target_meta'] ) as $pid ) {
					$candidates[ (int) $pid ] = true; // Dedup über den Key.
				}
			}
		}
		$candidates = array_keys( $candidates );
		if ( empty( $candidates ) ) {
			return array();
		}

		// 2) Filter: nicht im Warenkorb, kaufbar, vorrätig (frisch, nicht gecacht).
		$candidates = array_values( array_filter( $candidates, function ( $pid ) use ( $cart_product_ids ) {
			if ( in_array( (int) $pid, $cart_product_ids, true ) ) {
				return false;
			}
			$product = wc_get_product( $pid );
			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return false;
			}
			/**
			 * Erweiterungspunkt für Add-ons (Pro): einzelne Kandidaten aus der
			 * Vorschlagsliste entfernen (z. B. zeit- oder rollenbasierte Sichtbarkeit).
			 * true = anzeigen, false = ausblenden. Ausgeblendete Produkte belegen keinen
			 * Slot — die anschließende Kappung füllt mit den nächsten Kandidaten auf.
			 *
			 * @param bool $suggestable Standard true.
			 * @param int  $pid         Produkt-ID des Kandidaten.
			 */
			return (bool) apply_filters( 'wccs_is_suggestable', true, (int) $pid );
		} ) );
		if ( empty( $candidates ) ) {
			return array();
		}

		// 3) Global sortieren + 4) global kappen.
		$candidates = self::sort_candidates( $candidates, (string) WCCS_Settings::get( 'suggestion_sort' ) );

		$max = (int) WCCS_Settings::get( 'max_suggestions' );
		$max = $max > 0 ? $max : 4;

		return array_slice( $candidates, 0, $max );
	}

	/**
	 * Trigger-Terme einer Taxonomie, die im (simulierten) Warenkorb vorkommen.
	 * - gated (Kategorien): nur als Trigger aktivierte Terme, Schnittmenge mit dem Cart.
	 * - ungated (Tags): alle Cart-Terme dieser Taxonomie (implizite Aktivierung).
	 *
	 * @return int[]
	 */
	private static function trigger_term_ids_in_cart_for( $taxonomy, array $cfg, array $cart_product_ids ) {
		$with_ancestors = ! empty( $cfg['hierarchical'] );
		$cart_terms     = self::term_ids_from_products( $taxonomy, $cart_product_ids, $with_ancestors );
		if ( empty( $cart_terms ) ) {
			return array();
		}

		// Implizit (Standard): jeder am Produkt zugeordnete Term triggert → alle
		// Cart-Terme sind gültige Trigger. Optional kann ein Add-on eine Taxonomie
		// „gaten" (gated=true) und die aktiven Terme über den Filter wccs_active_terms
		// beisteuern.
		if ( empty( $cfg['gated'] ) ) {
			return $cart_terms;
		}

		$active = array();
		foreach ( self::get_active_terms( $taxonomy ) as $tid ) {
			$active[ (int) $tid ] = true;
		}
		return array_values( array_filter( $cart_terms, function ( $tid ) use ( $active ) {
			return isset( $active[ (int) $tid ] );
		} ) );
	}

	/**
	 * Als Trigger aktivierte Term-IDs einer „gated" Taxonomie — nur relevant, wenn ein
	 * Add-on eine Taxonomie mit gated=true registriert; die aktiven Terme kommen dann
	 * über den Filter. Ohne Filter (Standard) ist jede Taxonomie implizit.
	 *
	 * @return int[]
	 */
	public static function get_active_terms( $taxonomy ) {
		return array_map( 'intval', (array) apply_filters( 'wccs_active_terms', array(), $taxonomy ) );
	}

	/**
	 * Sortiert Kandidaten-IDs nach dem gewählten Modus. Am Request gerechnet (nicht
	 * gecacht), damit Preis/Verkaufszahlen/Datum stets frisch einfließen.
	 *
	 * @param int[]  $ids
	 * @param string $mode priority|popularity|price_asc|price_desc|date
	 * @return int[]
	 */
	public static function sort_candidates( array $ids, $mode ) {
		$keyed = array();
		foreach ( $ids as $pid ) {
			$pid = (int) $pid;
			switch ( $mode ) {
				case 'popularity':
					$sort = (float) get_post_meta( $pid, 'total_sales', true );
					break;
				case 'price_asc':
				case 'price_desc':
					$product = wc_get_product( $pid );
					$sort    = $product ? (float) $product->get_price() : 0.0;
					break;
				case 'date':
					$sort = (float) get_post_time( 'U', true, $pid );
					break;
				case 'priority':
				default:
					$sort = (float) get_post_meta( $pid, WCCS_Plugin::META_PRIORITY, true );
					break;
			}
			$keyed[] = array( 'id' => $pid, 'sort' => $sort );
		}

		$asc = ( 'price_asc' === $mode );
		usort( $keyed, function ( $a, $b ) use ( $asc ) {
			if ( $a['sort'] === $b['sort'] ) {
				return $a['id'] <=> $b['id']; // stabiler Tie-Break.
			}
			if ( $asc ) {
				return $a['sort'] < $b['sort'] ? -1 : 1;
			}
			return $a['sort'] > $b['sort'] ? -1 : 1; // Default: absteigend.
		} );

		return array_map( function ( $row ) {
			return $row['id'];
		}, $keyed );
	}

	/**
	 * Request-Level-Memo je Taxonomie: Term-ID (inkl. Eltern-Terme bei hierarchischen
	 * Taxonomien) → [ product_id => Menge ] der Warenkorb-Produkte, die diesen Term
	 * beisteuern (Menge = Summe aller Warenkorbzeilen dieses Produkts). Einmal pro
	 * Request gebaut; erlaubt Trigger-Prüfung und Trigger-Menge je Produkt ohne
	 * erneuten Cart-Durchlauf.
	 */
	private static $cart_term_maps = array();

	/** Memo verwerfen (bei Cart-Neuberechnung / geleertem Warenkorb). */
	public static function flush_cart_memo() {
		self::$cart_term_maps = array();
	}

	/**
	 * Term→Produkte-Map des Warenkorbs für eine Taxonomie (memoisiert je Taxonomie).
	 *
	 * @return array<int,array<int,int>>
	 */
	private static function cart_term_map( $taxonomy, $with_ancestors ) {
		if ( isset( self::$cart_term_maps[ $taxonomy ] ) ) {
			return self::$cart_term_maps[ $taxonomy ];
		}
		$map = array();
		if ( function_exists( 'WC' ) && WC()->cart ) {
			// Mengen je Produkt bündeln (mehrere Zeilen, z. B. Varianten, zählen zusammen).
			$qty_by_pid = array();
			foreach ( WC()->cart->get_cart() as $item ) {
				$pid                = (int) $item['product_id'];
				$qty_by_pid[ $pid ] = ( isset( $qty_by_pid[ $pid ] ) ? $qty_by_pid[ $pid ] : 0 ) + (int) $item['quantity'];
			}
			foreach ( $qty_by_pid as $pid => $qty ) {
				$terms = wp_get_post_terms( $pid, $taxonomy, array( 'fields' => 'ids' ) );
				if ( ! is_array( $terms ) ) {
					continue;
				}
				$collected = array();
				foreach ( array_map( 'intval', $terms ) as $tid ) {
					$collected[ $tid ] = true;
					if ( $with_ancestors ) {
						foreach ( get_ancestors( $tid, $taxonomy ) as $anc ) {
							$collected[ (int) $anc ] = true;
						}
					}
				}
				foreach ( array_keys( $collected ) as $t ) {
					$map[ $t ][ $pid ] = (int) $qty;
				}
			}
		}
		self::$cart_term_maps[ $taxonomy ] = $map;
		return $map;
	}

	/**
	 * Trigger-Produkte im Warenkorb für ein Produkt: alle ANDEREN Warenkorb-Produkte,
	 * deren (Eltern-)Term in einer Ziel-Liste des Produkts liegt — über ALLE
	 * Trigger-Taxonomien, jedes Produkt nur einmal (auch wenn es über mehrere Terme
	 * passt). Self-Ausschluss: ein Produkt triggert sich nicht selbst.
	 *
	 * @param int  $product_id Produkt-ID.
	 * @param bool $first_only Nach dem ersten Treffer abbrechen (reine Anwesenheitsprüfung).
	 * @return array<int,int> product_id => Menge.
	 */
	private static function trigger_contributors( $product_id, $first_only = false ) {
		$product_id = (int) $product_id;
		$found      = array();
		foreach ( self::trigger_taxonomies() as $taxonomy => $cfg ) {
			$targets = get_post_meta( $product_id, $cfg['target_meta'], true );
			if ( ! is_array( $targets ) || empty( $targets ) ) {
				continue;
			}
			$map = self::cart_term_map( $taxonomy, ! empty( $cfg['hierarchical'] ) );
			foreach ( array_map( 'intval', $targets ) as $t ) {
				if ( empty( $map[ $t ] ) ) {
					continue;
				}
				foreach ( $map[ $t ] as $contrib_pid => $qty ) {
					if ( (int) $contrib_pid === $product_id ) {
						continue;
					}
					$found[ (int) $contrib_pid ] = (int) $qty;
					if ( $first_only ) {
						return $found;
					}
				}
			}
		}
		return $found;
	}

	/** Liegt mindestens ein Trigger-Produkt für dieses Produkt im Warenkorb? */
	private static function trigger_present_for( $product_id ) {
		return ! empty( self::trigger_contributors( $product_id, true ) );
	}

	/**
	 * Stückzahl der Trigger-Artikel für dieses Produkt im Warenkorb (Summe der Mengen,
	 * jedes Trigger-Produkt einmal gezählt). Grundlage für Add-ons, die die rabattierte
	 * Menge an die Trigger-Menge koppeln.
	 */
	public static function trigger_quantity_for( $product_id ) {
		return (int) array_sum( self::trigger_contributors( $product_id ) );
	}

	/**
	 * Höchstzahl der Stück dieses Produkts, die pro Bestellung den Cross-Sell-Rabatt
	 * erhalten. null = unbegrenzt (Standard); weitere Stück kosten den Normalpreis.
	 */
	public static function discount_qty_limit( $product_id ) {
		$product_id = (int) $product_id;
		$mode       = (string) get_post_meta( $product_id, WCCS_Plugin::META_QTY_MODE, true );
		$limit      = null;
		if ( 'fixed' === $mode ) {
			$limit = max( 1, absint( get_post_meta( $product_id, WCCS_Plugin::META_QTY_MAX, true ) ) );
		}

		/**
		 * Schnittstelle für Add-ons (Pro): Höchstmenge für weitere Modi liefern (z. B.
		 * 'trigger' = an die Trigger-Menge gekoppelt). Ein Modus ohne Add-on (z. B. Pro
		 * deaktiviert) bleibt null = unbegrenzt.
		 *
		 * @param int|null $limit      Höchstmenge oder null (unbegrenzt).
		 * @param int      $product_id Produkt-ID.
		 * @param string   $mode       Gespeicherter Modus.
		 */
		$limit = apply_filters( 'wccs_discount_qty_limit', $limit, $product_id, $mode );
		return null === $limit ? null : max( 0, (int) $limit );
	}

	public static function get_discount_for_product( $product_id ) {
		$product_id = (int) $product_id;

		if ( get_post_meta( $product_id, WCCS_Plugin::META_ENABLED, true ) !== 'yes' ) {
			return 0.0;
		}

		// Hat das Produkt überhaupt Ziel-Terme (über irgendeine Trigger-Taxonomie)?
		$has_targets = false;
		foreach ( self::trigger_taxonomies() as $cfg ) {
			$t = get_post_meta( $product_id, $cfg['target_meta'], true );
			if ( is_array( $t ) && ! empty( $t ) ) {
				$has_targets = true;
				break;
			}
		}
		if ( ! $has_targets ) {
			return 0.0;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0.0;
		}

		if ( ! self::trigger_present_for( $product_id ) ) {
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
