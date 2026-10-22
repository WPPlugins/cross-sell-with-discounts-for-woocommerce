<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Display {

	private $rendered_mini_cart = false;
	private $rendered           = array(); // Pro-Kontext-Guard (cart, checkout).

	public function __construct() {
		// Mini-Cart — theme-neutraler Default: der WooCommerce-Standard-Hook des
		// Mini-Cart-Widgets. Funktioniert mit jedem Theme, das den Standard-Mini-Cart
		// nutzt (Storefront, Astra, Kadence …).
		add_action( 'woocommerce_widget_shopping_cart_before_buttons', array( $this, 'render_mini_cart' ), 5 );
		add_action( 'woocommerce_before_mini_cart', array( $this, 'reset_mini_cart_flag' ) );

		// Mini-Cart-Thumbnails der Warenkorb-Zeilen sofort (eager) laden statt lazy.
		// WooCommerce rendert den Mini-Cart nach dem Add-to-Cart ein zweites Mal neu
		// (Fragment-Refresh); re-eingefügte Lazy-Bilder bleiben dabei einen Frame leer
		// und „blinken". Nur auf den Mini-Cart begrenzt (an/aus um dessen Rendering),
		// damit die normale Warenkorb-Seite unberührt bleibt.
		add_action( 'woocommerce_before_mini_cart', array( $this, 'enable_eager_mini_cart_thumbs' ), 1 );
		add_action( 'woocommerce_after_mini_cart', array( $this, 'disable_eager_mini_cart_thumbs' ), 99 );

		// Flatsome-Adapter: dessen eigener Mini-Cart-Hook nur bei aktivem Flatsome —
		// identisches Verhalten wie bisher, aber ohne andere Themes zu belasten.
		if ( WCCS_Plugin::is_flatsome() ) {
			add_action( 'flatsome_after_mini_cart_contents', array( $this, 'render_mini_cart' ), 20 );
		}

		// Theme-neutrale Einfügepunkte für Mini-Carts/Seiten ohne passenden Hook.
		add_shortcode( 'wccs_cross_sell', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor' ) );

		// Optional: WooCommerces eigene Produktvorschläge abschalten, damit nur unsere
		// Cross-Sell-Vorschläge erscheinen. Entfernen auf 'wp' (Frontend, nach dem
		// Registrieren der WC-Template-Hooks, aber vor dem Template-Output).
		add_action( 'wp', array( $this, 'maybe_hide_wc_native_suggestions' ) );

		// Warenkorb-Seite (klassisch) — unter der Warenkorb-Tabelle.
		add_action( 'woocommerce_after_cart_table', array( $this, 'render_cart' ) );

		// Klassischer (Shortcode-)Checkout.
		add_action( 'woocommerce_review_order_before_payment', array( $this, 'render_checkout' ) );

		// Block-Warenkorb & Block-Checkout: die klassischen Hooks feuern dort nicht
		// (React-gerendert). Wir hängen die Vorschläge per render_block NACH dem
		// jeweiligen Block an — als Geschwister-Element außerhalb von Reacts Wurzel,
		// damit sie Hydration/Re-Renders überstehen. Klassik- und Block-Pfad schließen
		// sich je Seite aus; zusätzlich schützt der Pro-Kontext-Guard vor Doppelausgabe.
		add_filter( 'render_block', array( $this, 'append_to_wc_block' ), 10, 2 );

		add_action( 'wc_ajax_wccs_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
		add_action( 'wp_ajax_wccs_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_wccs_add_to_cart', array( $this, 'ajax_add_to_cart' ) );

		add_action( 'wp_ajax_wccs_get_nonce', array( $this, 'ajax_get_nonce' ) );
		add_action( 'wp_ajax_nopriv_wccs_get_nonce', array( $this, 'ajax_get_nonce' ) );
	}

	/**
	 * Schaltet WooCommerces native Produktvorschläge ab, wenn in den Einstellungen aktiviert:
	 * - „Cross-Sells" (Block unter der Warenkorb-Tabelle) via woocommerce_cross_sell_display
	 * - „Ähnliche Produkte" (unter der Produkt-Einzelseite) via woocommerce_output_related_products
	 * So bleiben nur die eigenen Cross-Sell-Vorschläge sichtbar. Betrifft die klassischen
	 * Templates; der WooCommerce-Block-Warenkorb/-Checkout rendert diese Blöcke nicht über
	 * diese Hooks und ist davon nicht betroffen.
	 */
	public function maybe_hide_wc_native_suggestions() {
		if ( is_admin() ) {
			return;
		}
		if ( (int) WCCS_Settings::get( 'hide_wc_cross_sells' ) ) {
			// remove_action deckt den WooCommerce-Standard-Hook ab; der Datenfilter greift
			// zusätzlich, wenn ein Theme (z. B. Flatsome) woocommerce_cross_sell_display()
			// direkt im Cart-Template aufruft statt über woocommerce_cart_collaterals.
			remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
			add_filter( 'woocommerce_cart_crosssell_ids', '__return_empty_array', 999 );
		}
		if ( (int) WCCS_Settings::get( 'hide_wc_related' ) ) {
			// Standard-Hook entfernen; Datenfilter als Absicherung für Themes, die
			// woocommerce_output_related_products() direkt aufrufen.
			remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
			add_filter( 'woocommerce_related_products', '__return_empty_array', 999 );
		}
	}

	/** Filter für eager Mini-Cart-Thumbnails aktivieren (nur während des Mini-Cart-Renderings). */
	public function enable_eager_mini_cart_thumbs() {
		add_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'eager_cart_item_thumbnail' ), 20 );
	}

	/** Filter nach dem Mini-Cart wieder entfernen, damit die Warenkorb-Seite unberührt bleibt. */
	public function disable_eager_mini_cart_thumbs() {
		remove_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'eager_cart_item_thumbnail' ), 20 );
	}

	/**
	 * Setzt bei Warenkorb-Zeilen-Thumbnails im Mini-Cart loading=eager + decoding=sync,
	 * damit die Bilder beim zweiten Fragment-Refresh nicht kurz leer aufblitzen.
	 *
	 * @param string $thumbnail Bild-HTML.
	 * @return string
	 */
	public function eager_cart_item_thumbnail( $thumbnail ) {
		if ( false === stripos( $thumbnail, '<img' ) ) {
			return $thumbnail;
		}
		// loading: vorhandenen Wert auf eager setzen, sonst hinzufügen.
		if ( preg_match( '/\sloading=([\'"]).*?\1/i', $thumbnail ) ) {
			$thumbnail = preg_replace( '/\sloading=([\'"]).*?\1/i', ' loading="eager"', $thumbnail, 1 );
		} else {
			$thumbnail = preg_replace( '/<img\b/i', '<img loading="eager"', $thumbnail, 1 );
		}
		// decoding: vorhandenen Wert auf sync setzen, sonst hinzufügen.
		if ( preg_match( '/\sdecoding=([\'"]).*?\1/i', $thumbnail ) ) {
			$thumbnail = preg_replace( '/\sdecoding=([\'"]).*?\1/i', ' decoding="sync"', $thumbnail, 1 );
		} else {
			$thumbnail = preg_replace( '/<img\b/i', '<img decoding="sync"', $thumbnail, 1 );
		}
		return $thumbnail;
	}

	/**
	 * Liefert einen frischen Add-to-Cart-Nonce. Nötig, weil der ins HTML gebackene
	 * Nonce bei aktivem Page-Cache (z. B. WP Fastest Cache) veralten kann. Dieser
	 * Endpoint ist ein dynamischer AJAX-Request und wird selbst nicht gecacht.
	 */
	public function ajax_get_nonce() {
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'wccs_add_to_cart' ) ) );
	}

	public function reset_mini_cart_flag() {
		$this->rendered_mini_cart = false;
	}

	public function render_mini_cart() {
		if ( $this->rendered_mini_cart || ! WCCS_Settings::get( 'display_minicart' ) ) {
			return;
		}
		$this->rendered_mini_cart = true;
		$this->render_sections( 'mini-cart' );
	}

	/**
	 * Theme-neutraler Einfügepunkt: [wccs_cross_sell]. Gibt die Vorschläge
	 * anhand des aktuellen Warenkorbs zurück (leer, wenn nichts passt) — nutzbar auf
	 * der Warenkorb-/Produktseite oder in Themes ohne passenden Mini-Cart-Hook.
	 */
	public function shortcode( $atts ) {
		return $this->sections_html( 'shortcode' );
	}

	/** Dynamischer Block (serverseitig gerendert) mit demselben Output. */
	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			'wccs/suggestions',
			array(
				'api_version'     => 2,
				'category'        => 'woocommerce',
				'render_callback' => array( $this, 'render_block_output' ),
			)
		);
	}

	public function render_block_output( $attrs = array(), $content = '' ) {
		return $this->sections_html( 'block' );
	}

	/** Registriert den Block im Editor (ohne Build-Schritt, per Inline-Skript). */
	public function enqueue_block_editor() {
		if ( ! wp_script_is( 'wp-blocks', 'registered' ) ) {
			return;
		}
		wp_register_script( 'wccs-block', '', array( 'wp-blocks', 'wp-element', 'wp-i18n' ), WCCS_VERSION, true );
		wp_enqueue_script( 'wccs-block' );

		$label   = __( 'Cross-Sell Suggestions', 'cross-sell-with-discounts-for-woocommerce' );
		$hint    = __( 'Cross-Sell suggestions — shown on the frontend based on the current cart.', 'cross-sell-with-discounts-for-woocommerce' );
		$js = 'wp.blocks.registerBlockType("wccs/suggestions",{'
			. 'title:' . wp_json_encode( $label ) . ','
			. 'icon:"cart",category:"woocommerce",'
			. 'edit:function(){return wp.element.createElement("div",{style:{padding:"12px",border:"1px dashed #b5bcc2",borderRadius:"4px",color:"#50575e"}},' . wp_json_encode( $hint ) . ');},'
			. 'save:function(){return null;}'
			. '});';
		wp_add_inline_script( 'wccs-block', $js );
	}

	public function render_cart() {
		echo $this->context_sections_html( 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- intern escaped.
	}

	public function render_checkout() {
		echo $this->context_sections_html( 'checkout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- intern escaped.
	}

	/**
	 * Hängt die Vorschläge an den render_block-Output des Warenkorb- bzw. Checkout-
	 * Blocks an (Block-Themes/Block-Seiten). Feuert einmal für den äußeren Block;
	 * alle anderen Blöcke laufen früh durch den Guard.
	 */
	public function append_to_wc_block( $block_content, $block ) {
		if ( empty( $block['blockName'] ) ) {
			return $block_content;
		}
		if ( 'woocommerce/cart' === $block['blockName'] ) {
			return $block_content . $this->context_sections_html( 'cart' );
		}
		if ( 'woocommerce/checkout' === $block['blockName'] ) {
			return $block_content . $this->context_sections_html( 'checkout' );
		}
		return $block_content;
	}

	/**
	 * Vorschlags-Markup für Warenkorb- oder Checkout-Seite als String — gemeinsame
	 * Basis für klassischen und Block-Pfad. Respektiert den Ort-Schalter
	 * (display_cart/display_checkout) und die je Seite eigene Einschränk-Option
	 * (hide_cart_after_first / hide_checkout_after_first) und gibt dank Pro-Kontext-
	 * Guard pro Request nur EINMAL etwas aus.
	 */
	private function context_sections_html( $context ) {
		if ( 'cart' === $context ) {
			$display_key = 'display_cart';
			$hide_key    = 'hide_cart_after_first';
		} else {
			$display_key = 'display_checkout';
			$hide_key    = 'hide_checkout_after_first';
		}
		if ( ! WCCS_Settings::get( $display_key ) ) {
			return '';
		}
		if ( ! empty( $this->rendered[ $context ] ) ) {
			return '';
		}
		if ( WCCS_Settings::get( $hide_key ) && $this->cart_contains_cross_sell_product() ) {
			return '';
		}
		$html = $this->sections_html( $context );
		if ( '' === $html ) {
			return '';
		}
		$this->rendered[ $context ] = true;
		return $html;
	}

	private function cart_contains_cross_sell_product() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$pid = (int) $item['product_id'];
			if ( get_post_meta( $pid, WCCS_Plugin::META_ENABLED, true ) === 'yes' ) {
				return true;
			}
		}
		return false;
	}

	private function render_sections( $context ) {
		echo $this->sections_html( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- intern escaped.
	}

	private function sections_html( $context ) {
		$sections = WCCS_Engine::build_sections();
		if ( empty( $sections ) ) {
			return '';
		}

		// Alle Vorschläge in EINE Liste zusammenführen (Produkte sind über die
		// Kategorien hinweg bereits dedupliziert). Eine globale Überschrift statt
		// pro-Kategorie-Überschriften.
		$product_ids = array();
		foreach ( $sections as $section ) {
			foreach ( $section['product_ids'] as $pid ) {
				$product_ids[] = $pid;
			}
		}
		if ( empty( $product_ids ) ) {
			return '';
		}

		$heading = trim( (string) WCCS_Settings::get( 'heading' ) );

		// Layout: 'list' (gestapelt) oder 'slider' (horizontal, wischbar). Beim Slider
		// bestimmt die Steuerung, ob Pfeile (seitliche Kreise) und/oder Bullets (Punkte
		// darunter) gezeigt werden; die Bullet-Punkte werden per JS erzeugt.
		$layout         = (string) WCCS_Settings::get( 'card_layout' );
		$is_slider      = ( 'slider' === $layout );
		$is_grid        = ( 'grid' === $layout );
		$slider_control = (string) WCCS_Settings::get( 'slider_control' );
		$bullet_style   = (string) WCCS_Settings::get( 'slider_bullet_style' );
		$show_arrows    = $is_slider && in_array( $slider_control, array( 'arrows', 'both' ), true );
		$show_bullets   = $is_slider && in_array( $slider_control, array( 'bullets', 'both' ), true );

		// Grid-Layout: maximale Spaltenzahl je Anzeigeort (Mini-Cart/Warenkorb/Checkout).
		// Wird als Inline-Variable --wccs-cols ausgegeben; die eigentliche Spaltenzahl
		// berechnet das CSS responsiv aus der tatsächlichen Container-Breite.
		$style_decls  = '';
		$grid_classes = '';
		if ( $is_grid ) {
			$cols_map = array(
				'mini-cart' => (int) WCCS_Settings::get( 'grid_cols_minicart' ),
				'cart'      => (int) WCCS_Settings::get( 'grid_cols_cart' ),
				'checkout'  => (int) WCCS_Settings::get( 'grid_cols_checkout' ),
			);
			// Andere Kontexte (Shortcode/Block) nutzen den Warenkorb-Wert (meist breit).
			$cols = isset( $cols_map[ $context ] ) ? $cols_map[ $context ] : (int) WCCS_Settings::get( 'grid_cols_cart' );
			$cols = in_array( $cols, array( 2, 3, 4 ), true ) ? $cols : 2;
			$style_decls = '--wccs-cols:' . $cols . ';';

			// Bildformat der Kachel-Karten (nur im aktiven Kachel-Grid wirksam):
			// 4:3 / 1:1 = Bild oben; 3:4 = bildfüllende Karte mit überlagerten Elementen.
			$ratio_map    = array( '4:3' => ' wccs-gridimg-43', '1:1' => ' wccs-gridimg-11', '3:4' => ' wccs-gridimg-34' );
			$ratio        = (string) WCCS_Settings::get( 'grid_image_ratio' );
			$grid_classes = isset( $ratio_map[ $ratio ] ) ? $ratio_map[ $ratio ] : ' wccs-gridimg-11';

			// Kontrast-Stil des 3:4-Overlays (Soft-Verlauf / Frosted-Blur / Solid-Balken).
			$ov            = (string) WCCS_Settings::get( 'grid_overlay_style' );
			$ov            = in_array( $ov, array( 'gradient', 'blur', 'panel' ), true ) ? $ov : 'blur';
			$grid_classes .= ' wccs-ov-' . $ov;

			// Solid-Balken: Farbe + Transparenz als CSS-Variablen ausgeben; die Text-
			// farbe automatisch nach Helligkeit der Flächenfarbe wählen (hell/dunkel).
			if ( 'panel' === $ov ) {
				$phex = sanitize_hex_color( (string) WCCS_Settings::get( 'grid_panel_color' ) );
				if ( ! $phex ) {
					$phex = '#000000';
				}
				$pop = max( 0, min( 100, (int) WCCS_Settings::get( 'grid_panel_opacity' ) ) );
				$hh  = ltrim( $phex, '#' );
				if ( 3 === strlen( $hh ) ) {
					$hh = $hh[0] . $hh[0] . $hh[1] . $hh[1] . $hh[2] . $hh[2];
				}
				$pr    = hexdec( substr( $hh, 0, 2 ) );
				$pg    = hexdec( substr( $hh, 2, 2 ) );
				$pb    = hexdec( substr( $hh, 4, 2 ) );
				$lum   = ( 0.2126 * $pr + 0.7152 * $pg + 0.0722 * $pb ) / 255;
				$ptext = $lum > 0.6 ? '#111111' : '#ffffff';
				$style_decls .= sprintf( '--wccs-panel-bg:rgba(%d,%d,%d,%.2F);--wccs-panel-text:%s;', $pr, $pg, $pb, $pop / 100, $ptext );
			}
		}

		ob_start();
		echo '<div class="wccs-wrap wccs-layout-' . esc_attr( $layout ) . ' wccs-context-' . esc_attr( $context ) . esc_attr( $grid_classes ) . '"';
		if ( '' !== $style_decls ) {
			echo ' style="' . esc_attr( $style_decls ) . '"';
		}
		echo '>';
		echo '<div class="wccs-section">';
		echo '<div class="wccs-heading-row">';
		if ( '' !== $heading ) {
			echo '<h4 class="wccs-heading">' . esc_html( $heading ) . '</h4>';
		}
		/**
		 * Nach der Überschrift der Vorschlagsliste (vor den Karten). Einhängepunkt für
		 * Add-ons — z. B. der Pro-Info-Badge neben der Überschrift. Sitzt in einer
		 * Flex-Zeile mit der Überschrift, damit Add-ons inline daneben rendern können.
		 *
		 * @param string $context     Anzeigekontext (mini-cart/cart/checkout).
		 * @param int[]  $product_ids Angezeigte Vorschlagsprodukte.
		 */
		do_action( 'wccs_after_heading', $context, $product_ids );
		echo '</div>';

		if ( $is_slider ) {
			echo '<div class="wccs-slider" data-control="' . esc_attr( $slider_control ) . '">';
			if ( $show_arrows ) {
				echo '<button type="button" class="wccs-slider-arrow wccs-slider-prev" aria-label="' . esc_attr__( 'Previous suggestions', 'cross-sell-with-discounts-for-woocommerce' ) . '"><span aria-hidden="true">&lsaquo;</span></button>';
			}
			echo '<ul class="wccs-items">';
			foreach ( $product_ids as $pid ) {
				$this->render_item( $pid, $context );
			}
			echo '</ul>';
			if ( $show_arrows ) {
				echo '<button type="button" class="wccs-slider-arrow wccs-slider-next" aria-label="' . esc_attr__( 'More suggestions', 'cross-sell-with-discounts-for-woocommerce' ) . '"><span aria-hidden="true">&rsaquo;</span></button>';
			}
			echo '</div>';
			if ( $show_bullets ) {
				echo '<div class="wccs-slider-bullets wccs-bullets-' . esc_attr( $bullet_style ) . '" aria-hidden="true"></div>';
			}
		} else {
			echo '<ul class="wccs-items">';
			foreach ( $product_ids as $pid ) {
				$this->render_item( $pid, $context );
			}
			echo '</ul>';
		}

		echo '</div>';
		echo '</div>';
		return ob_get_clean();
	}

	private function render_item( $product_id, $context ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$template = WCCS_PATH . 'templates/cross-sell-item.php';
		$override = locate_template( array( 'cross-sell-with-discounts-for-woocommerce/cross-sell-item.php' ) );
		if ( $override ) {
			$template = $override;
		}

		// Effektiver Rabatt für den aktuellen Nutzer (inkl. Rollen-Rabatt) — die Karte
		// wird nur mit vorhandenem Trigger gerendert, daher liefert get_discount_for_product
		// hier den Wert, der beim Hinzufügen tatsächlich greift.
		$discount_pct = floatval( WCCS_Engine::get_discount_for_product( $product_id ) );
		// Ausgangspreis = günstigerer aus regulärem und aktivem Preis (wie in
		// apply_discounts), damit ein aktiver Sale-Preis korrekt durchgestrichen
		// und der Rabatt darauf gerechnet wird — nicht auf den regulären Preis.
		$active     = floatval( $product->get_price() );
		$reg        = $product->get_regular_price();
		$regular    = floatval( $reg !== '' ? $reg : $active );
		$regular    = ( $active > 0 && $active < $regular ) ? $active : $regular;
		$discounted = $discount_pct > 0 ? WCCS_Discount::discounted_unit( $regular, $discount_pct ) : $regular;
		// Höchstmenge mit Rabatt (null = unbegrenzt). Vorgeschlagene Produkte liegen noch
		// nicht im Warenkorb, daher steht das volle Budget zur Verfügung.
		$discount_qty_limit = $discount_pct > 0 ? WCCS_Engine::discount_qty_limit( $product_id ) : null;

		// Die Template-Variablen stehen bereits im lokalen Scope — kein extract()
		// nötig (von Plugin Check verboten). Für das Template verfügbar:
		// $product, $context, $discount_pct, $regular, $discounted, $discount_qty_limit.
		include $template;
	}

	public function ajax_add_to_cart() {
		// Nonce nicht hart abbrechen lassen: bei Ablauf (Page-Cache) signalisieren
		// wir 'bad_nonce', damit das JS einen frischen Nonce holen und wiederholen kann.
		if ( ! check_ajax_referer( 'wccs_add_to_cart', 'nonce', false ) ) {
			wp_send_json_error( array(
				'code'    => 'bad_nonce',
				'message' => __( 'Session expired. Please try again.', 'cross-sell-with-discounts-for-woocommerce' ),
			) );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$quantity   = isset( $_POST['quantity'] ) ? max( 1, absint( wp_unslash( $_POST['quantity'] ) ) ) : 1;

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'cross-sell-with-discounts-for-woocommerce' ) ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			wp_send_json_error( array( 'message' => __( 'Product not available.', 'cross-sell-with-discounts-for-woocommerce' ) ) );
		}

		$added = WC()->cart->add_to_cart( $product_id, $quantity );
		if ( ! $added ) {
			wp_send_json_error( array( 'message' => __( 'Could not be added to the cart.', 'cross-sell-with-discounts-for-woocommerce' ) ) );
		}

		WC_AJAX::get_refreshed_fragments();
	}
}
