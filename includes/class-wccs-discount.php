<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Discount {

	public function __construct() {
		// Im WooFood-Kompatibilitätsmodus mit hoher Priorität laufen, damit wir NACH
		// WooFood greifen und dessen bereits gesetzten Options-Preis als Basis sehen.
		$prio = WCCS_Settings::get( 'woofood_compat' ) ? 1000 : 20;
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_discounts' ), $prio, 1 );
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'restore_prices_after_load' ), 999 );
		// Request-Level-Trigger-Memo der Engine bei geleertem Warenkorb verwerfen.
		add_action( 'woocommerce_cart_emptied', array( 'WCCS_Engine', 'flush_cart_memo' ) );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'display_price_with_strikethrough' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'display_subtotal_with_strikethrough' ), 10, 3 );
		// Mini-Cart: bei Teilrabatt bringt die Preis-Anzeige ihre Mengen selbst mit
		// („2 × … / 1 × …") — das vorangestellte „3 ×" würde sonst falsch multiplizieren.
		add_filter( 'woocommerce_widget_cart_item_quantity', array( $this, 'display_mini_cart_quantity' ), 10, 3 );

		// Bestellung: Rabatt je Position festhalten (klassischer UND Block-Checkout rufen
		// create_order_line_items auf) und überall anzeigen (Admin, E-Mail, Konto).
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'store_order_item_meta' ), 10, 3 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'format_order_item_meta' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_raw_order_item_meta' ) );

		// Option: Gutscheine nicht auf Cross-Sell-rabattierte Stück anwenden (WC 8.8+).
		add_filter( 'woocommerce_coupon_get_items_to_apply', array( $this, 'exclude_discounted_from_coupons' ), 10, 2 );
	}

	/** Rabattierter Stückpreis, auf die Shop-Dezimalstellen gerundet. */
	public static function discounted_unit( $original, $pct ) {
		return round( (float) $original * ( 1 - (float) $pct / 100 ), wc_get_price_decimals() );
	}

	/**
	 * Stückpreis einer Warenkorbzeile, in der nur $dqty von $qty Stück rabattiert
	 * sind (Mischpreis bei Mengenbegrenzung). Sind alle Stück rabattiert, ist das der
	 * gerundete rabattierte Stückpreis. Der Mischpreis bleibt bewusst UNGERUNDET:
	 * WooCommerce rechnet Preis × Menge vor dem Runden, so ergibt die Zeilensumme
	 * centgenau $dqty × rabattiert + Rest × Original.
	 */
	public static function line_unit_price( $original, $pct, $qty, $dqty ) {
		$qty  = max( 1, (int) $qty );
		$dqty = max( 0, min( $qty, (int) $dqty ) );
		$unit = self::discounted_unit( $original, $pct );
		if ( $dqty === $qty ) {
			return $unit;
		}
		return ( $dqty * $unit + ( $qty - $dqty ) * (float) $original ) / $qty;
	}

	/**
	 * Cross-Sell-Rabatt einer Warenkorbzeile ODER Bestellposition (beide tragen dieselben
	 * Meta-Schlüssel). Zeilen ohne Stückzahl-Meta (aus Versionen vor der Mengen-
	 * begrenzung) gelten als voll rabattiert.
	 *
	 * @param array|WC_Order_Item_Product $line Warenkorbzeile oder Bestellposition.
	 * @return array|null { pct, original, qty, dqty } oder null ohne Cross-Sell-Rabatt.
	 */
	private static function discount_info( $line ) {
		$keys = array( WCCS_Plugin::CART_META_APPLIED_DISCOUNT, WCCS_Plugin::CART_META_ORIGINAL_PRICE, WCCS_Plugin::CART_META_DISCOUNTED_QTY );
		if ( $line instanceof WC_Order_Item_Product ) {
			list( $pct, $original, $dqty ) = array_map( function ( $k ) use ( $line ) {
				return $line->get_meta( $k, true );
			}, $keys );
			$qty = $line->get_quantity();
		} elseif ( is_array( $line ) ) {
			list( $pct, $original, $dqty ) = array_map( function ( $k ) use ( $line ) {
				return isset( $line[ $k ] ) ? $line[ $k ] : '';
			}, $keys );
			$qty = isset( $line['quantity'] ) ? $line['quantity'] : 1;
		} else {
			return null;
		}

		$pct      = (float) $pct;
		$original = (float) $original;
		// Sanity-Checks — kaputte Session-/Meta-Daten dürfen nichts beschädigen.
		if ( $pct <= 0 || $pct > 100 || $original <= 0 ) {
			return null;
		}
		$qty = max( 1, (int) $qty );
		return array(
			'pct'      => $pct,
			'original' => $original,
			'qty'      => $qty,
			'dqty'     => ( '' === $dqty || null === $dqty ) ? $qty : max( 0, min( $qty, (int) $dqty ) ),
		);
	}

	/**
	 * Setzt gespeicherte Rabatt-Preise auf den frisch aus der Session geladenen
	 * Product-Instanzen. Läuft EINMAL nach komplett geladenem Cart — vermeidet
	 * Race-Bedingungen mit anderen Plugins, die pro-Item filtern.
	 */
	public function restore_prices_after_load( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			$info = self::discount_info( $cart_item );
			if ( ! $info || self::discounted_unit( $info['original'], $info['pct'] ) <= 0 ) {
				continue;
			}
			if ( isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ) {
				$cart_item['data']->set_price( self::line_unit_price( $info['original'], $info['pct'], $info['qty'], $info['dqty'] ) );
			}
		}
	}

	public function apply_discounts( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		// Trigger-Memo frisch aufbauen — der Warenkorb kann sich seit dem letzten
		// Durchlauf geändert haben (Menge, Coupon, Add-to-Cart).
		WCCS_Engine::flush_cart_memo();

		$compat = (bool) WCCS_Settings::get( 'woofood_compat' );
		// Verbleibende rabattierbare Stück je Produkt (null = unbegrenzt). Mehrere Zeilen
		// desselben Produkts (Varianten, WooFood-Optionen) teilen sich das Budget in
		// Warenkorb-Reihenfolge.
		$budget = array();

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$product_id = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
			if ( ! $product_id ) {
				continue;
			}

			$discount_pct = (float) WCCS_Engine::get_discount_for_product( $product_id );
			$discount_pct = max( 0, min( 100, $discount_pct ) );
			$qty          = max( 1, (int) $cart_item['quantity'] );

			$discounted_qty = 0;
			if ( $discount_pct > 0 ) {
				if ( ! array_key_exists( $product_id, $budget ) ) {
					$budget[ $product_id ] = WCCS_Engine::discount_qty_limit( $product_id );
				}
				if ( null === $budget[ $product_id ] ) {
					$discounted_qty = $qty;
				} else {
					$discounted_qty         = min( $qty, $budget[ $product_id ] );
					$budget[ $product_id ] -= $discounted_qty;
				}
			}

			$has_meta = isset( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] )
				&& floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] ) > 0;

			if ( $discounted_qty > 0 ) {
				// Original-Preis nur EINMAL erfassen und in Meta halten — nie den bereits
				// rabattierten Preis erneut als Basis nehmen (verhindert Kaskaden-Rabatt).
				if ( $has_meta ) {
					$original = floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] );
				} elseif ( $compat ) {
					// WooFood-Modus: bereits berechneten Preis inkl. Optionen als Basis.
					$original = floatval( $product->get_price() );
				} else {
					// Basis = der günstigere aus regulärem und aktivem Preis, damit ein
					// aktiver Sale-Preis nicht durch den Cross-Sell-Rabatt überschritten wird
					// (sonst könnte der „rabattierte" Preis über dem Sale-Preis liegen).
					$active   = floatval( $product->get_price() );
					$reg      = $product->get_regular_price();
					$regular  = floatval( $reg !== '' ? $reg : $active );
					$original = ( $active > 0 && $active < $regular ) ? $active : $regular;
				}

				if ( $original <= 0 ) {
					continue;
				}

				if ( self::discounted_unit( $original, $discount_pct ) > 0 ) {
					$product->set_price( self::line_unit_price( $original, $discount_pct, $qty, $discounted_qty ) );
					$cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] = $discount_pct;
					$cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_ORIGINAL_PRICE ]   = $original;
					$cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_DISCOUNTED_QTY ]   = $discounted_qty;
				}
			} elseif ( $has_meta ) {
				// Kein Rabatt mehr (Trigger entfernt oder Mengen-Budget aufgebraucht), aber
				// DIESEN Artikel hatten wir rabattiert → auf gespeichertes Original zurück-
				// setzen und Meta räumen. Fremd-Artikel ohne unsere Meta fassen wir bewusst
				// NICHT an, damit Sale-Preise und WooFood-Options-Preise unangetastet bleiben.
				$product->set_price( floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] ) );
				unset( $cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] );
				unset( $cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] );
				unset( $cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_DISCOUNTED_QTY ] );
			}
		}
	}

	public function display_price_with_strikethrough( $price_html, $cart_item, $cart_item_key ) {
		// Preise direkt aus Meta rechnen — unabhängig vom Product-Objekt, dessen Preis
		// zwischen Requests auf den DB-Wert zurückspringen kann.
		$info = self::discount_info( $cart_item );
		if ( ! $info ) {
			return $price_html;
		}
		$discounted = sprintf(
			'<del>%s</del> <ins>%s</ins> <span class="wccs-badge">-%s%%</span>',
			wc_price( $info['original'] ),
			wc_price( self::discounted_unit( $info['original'], $info['pct'] ) ),
			self::format_pct( $info['pct'] )
		);

		if ( $info['dqty'] >= $info['qty'] ) {
			return '<span class="wccs-price">' . $discounted . '</span>';
		}

		// Teilrabatt: zwei exakte Zeilen statt eines gerundeten Durchschnittspreises
		// (3 × Ø-Preis ginge um einen Cent nicht auf).
		return sprintf(
			'<span class="wccs-price wccs-price--split"><span class="wccs-split-line">%1$d &times; %2$s</span><span class="wccs-split-line">%3$d &times; %4$s</span></span>',
			$info['dqty'],
			$discounted,
			$info['qty'] - $info['dqty'],
			wc_price( $info['original'] )
		);
	}

	/**
	 * Mini-Cart-Mengenzeile: bei Teilrabatt nur die Preis-Aufschlüsselung (mit eigenen
	 * Mengen) statt „Menge × Preis". Hat das Theme hier ein Mengenfeld, bleibt dessen
	 * Ausgabe unangetastet.
	 */
	public function display_mini_cart_quantity( $html, $cart_item, $cart_item_key ) {
		$info = self::discount_info( $cart_item );
		if ( ! $info || $info['dqty'] >= $info['qty'] || false !== stripos( (string) $html, '<input' ) ) {
			return $html;
		}
		return '<span class="quantity">' . $this->display_price_with_strikethrough( '', $cart_item, $cart_item_key ) . '</span>';
	}

	public function display_subtotal_with_strikethrough( $subtotal_html, $cart_item, $cart_item_key ) {
		$info = self::discount_info( $cart_item );
		if ( ! $info ) {
			return $subtotal_html;
		}
		$line_total = round(
			self::line_unit_price( $info['original'], $info['pct'], $info['qty'], $info['dqty'] ) * $info['qty'],
			wc_get_price_decimals()
		);

		return sprintf(
			'<span class="wccs-subtotal"><del>%s</del> <ins>%s</ins></span>',
			wc_price( $info['original'] * $info['qty'] ),
			wc_price( $line_total )
		);
	}

	/**
	 * Rabatt-Daten der Warenkorbzeile an die Bestellposition übernehmen (gleiche,
	 * versteckte Meta-Schlüssel wie im Warenkorb).
	 */
	public function store_order_item_meta( $item, $cart_item_key, $values ) {
		$info = self::discount_info( $values );
		if ( ! $info || $info['dqty'] <= 0 || ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$item->add_meta_data( WCCS_Plugin::CART_META_APPLIED_DISCOUNT, $info['pct'], true );
		$item->add_meta_data( WCCS_Plugin::CART_META_ORIGINAL_PRICE, $info['original'], true );
		$item->add_meta_data( WCCS_Plugin::CART_META_DISCOUNTED_QTY, $info['dqty'], true );
	}

	/**
	 * Lesbare Zeile an der Bestellposition: „Cross-Sell-Rabatt: -10%" bzw. bei
	 * Teilrabatt „-10% auf 2 von 4". Erscheint in Admin, E-Mails und Kundenkonto.
	 */
	public function format_order_item_meta( $formatted_meta, $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return $formatted_meta;
		}
		$info = self::discount_info( $item );
		if ( ! $info || $info['dqty'] <= 0 ) {
			return $formatted_meta;
		}
		$value = ( $info['dqty'] < $info['qty'] )
			? sprintf(
				/* translators: 1: discount percentage (number), 2: number of discounted items, 3: quantity of the order line. */
				__( '-%1$s%% on %2$d of %3$d', 'cross-sell-with-discounts-for-woocommerce' ),
				self::format_pct( $info['pct'] ),
				$info['dqty'],
				$info['qty']
			)
			: '-' . self::format_pct( $info['pct'] ) . '%';

		$formatted_meta['wccs_discount'] = (object) array(
			'key'           => 'wccs_discount',
			'value'         => $value,
			'display_key'   => __( 'Cross-sell discount', 'cross-sell-with-discounts-for-woocommerce' ),
			'display_value' => esc_html( $value ),
		);
		return $formatted_meta;
	}

	/** Rohe Rabatt-Meta im Admin ausblenden (die lesbare Zeile kommt aus format_order_item_meta). */
	public function hide_raw_order_item_meta( $hidden ) {
		$hidden[] = WCCS_Plugin::CART_META_APPLIED_DISCOUNT;
		$hidden[] = WCCS_Plugin::CART_META_ORIGINAL_PRICE;
		$hidden[] = WCCS_Plugin::CART_META_DISCOUNTED_QTY;
		return $hidden;
	}

	/**
	 * Option „Gutscheine nicht auf Cross-Sell-rabattierte Artikel": nimmt die
	 * rabattierten Stück aus der Gutschein-Berechnung (alle Gutschein-Typen). Bei
	 * Teilrabatt bleibt der Gutschein für die Normalpreis-Stück der Zeile erhalten.
	 * Greift im Warenkorb und bei der Neuberechnung einer Bestellung im Admin.
	 */
	public function exclude_discounted_from_coupons( $items, $coupon ) {
		if ( ! WCCS_Settings::get( 'exclude_coupons' ) ) {
			return $items;
		}
		$out = array();
		foreach ( (array) $items as $item ) {
			$info = isset( $item->object ) ? self::discount_info( $item->object ) : null;
			if ( ! $info || $info['dqty'] <= 0 ) {
				$out[] = $item;
				continue;
			}
			$rest = (int) $item->quantity - $info['dqty'];
			if ( $rest <= 0 ) {
				continue; // Ganze Zeile cross-sell-rabattiert → kein Gutschein.
			}
			// $item ist bereits ein Klon (WC_Discounts) — nur die Normalpreis-Stück
			// bleiben übrig: Menge und Zeilenpreis (in Cent) entsprechend kürzen.
			$item->quantity = $rest;
			$item->price    = wc_add_number_precision( $info['original'] * $rest );
			$out[]          = $item;
		}
		return $out;
	}

	private static function format_pct( $pct ) {
		if ( floor( $pct ) == $pct ) {
			return (string) intval( $pct );
		}
		return rtrim( rtrim( number_format( $pct, 2, '.', '' ), '0' ), '.' );
	}
}
