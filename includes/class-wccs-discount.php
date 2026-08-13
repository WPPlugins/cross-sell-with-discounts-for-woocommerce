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
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;

		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( empty( $cart_item[ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] ) ) {
				continue;
			}
			if ( empty( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] ) ) {
				continue;
			}

			$original = floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] );
			$pct      = floatval( $cart_item[ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] );

			// Sanity-Checks — kaputte Session-Daten dürfen den Cart nicht beschädigen.
			if ( $original <= 0 || $pct <= 0 || $pct > 100 ) {
				continue;
			}

			$new = round( $original * ( 1 - $pct / 100 ), $decimals );
			if ( $new <= 0 ) {
				continue;
			}

			if ( isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ) {
				$cart_item['data']->set_price( $new );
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

		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		$compat   = (bool) WCCS_Settings::get( 'woofood_compat' );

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

			$has_meta = isset( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] )
				&& floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] ) > 0;

			if ( $discount_pct > 0 ) {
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

				$new_price = round( $original * ( 1 - ( $discount_pct / 100 ) ), $decimals );
				if ( $new_price > 0 ) {
					$product->set_price( $new_price );
					$cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] = $discount_pct;
					$cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_ORIGINAL_PRICE ]   = $original;
				}
			} elseif ( $has_meta ) {
				// Kein Rabatt mehr (Trigger entfernt), aber DIESEN Artikel hatten wir
				// rabattiert → auf gespeichertes Original zurücksetzen und Meta räumen.
				// Fremd-Artikel ohne unsere Meta fassen wir bewusst NICHT an, damit
				// Sale-Preise und WooFood-Options-Preise unangetastet bleiben.
				$product->set_price( floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] ) );
				unset( $cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] );
				unset( $cart->cart_contents[ $cart_item_key ][ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] );
			}
		}
	}

	public function display_price_with_strikethrough( $price_html, $cart_item, $cart_item_key ) {
		if ( empty( $cart_item[ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] ) ) {
			return $price_html;
		}
		if ( empty( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] ) ) {
			return $price_html;
		}
		$original = floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] );
		$pct      = floatval( $cart_item[ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] );
		// Reduzierten Preis direkt aus Meta rechnen — unabhängig vom Product-Objekt,
		// dessen Preis zwischen Requests auf DB-Wert zurückspringen kann.
		$new      = round( $original * ( 1 - $pct / 100 ), wc_get_price_decimals() );

		return sprintf(
			'<span class="wccs-price"><del>%s</del> <ins>%s</ins> <span class="wccs-badge">-%s%%</span></span>',
			wc_price( $original ),
			wc_price( $new ),
			$this->format_pct( $pct )
		);
	}

	public function display_subtotal_with_strikethrough( $subtotal_html, $cart_item, $cart_item_key ) {
		if ( empty( $cart_item[ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] ) ) {
			return $subtotal_html;
		}
		if ( empty( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] ) ) {
			return $subtotal_html;
		}
		$original_unit = floatval( $cart_item[ WCCS_Plugin::CART_META_ORIGINAL_PRICE ] );
		$qty           = intval( $cart_item['quantity'] );
		$pct           = floatval( $cart_item[ WCCS_Plugin::CART_META_APPLIED_DISCOUNT ] );
		$new_unit      = round( $original_unit * ( 1 - $pct / 100 ), wc_get_price_decimals() );

		return sprintf(
			'<span class="wccs-subtotal"><del>%s</del> <ins>%s</ins></span>',
			wc_price( $original_unit * $qty ),
			wc_price( $new_unit * $qty )
		);
	}

	private function format_pct( $pct ) {
		if ( floor( $pct ) == $pct ) {
			return (string) intval( $pct );
		}
		return rtrim( rtrim( number_format( $pct, 2, '.', '' ), '0' ), '.' );
	}
}
