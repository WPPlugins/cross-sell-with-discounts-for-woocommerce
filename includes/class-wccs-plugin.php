<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Plugin {

	const META_ENABLED    = '_wccs_enabled';
	const META_DISCOUNT   = '_wccs_discount';
	const META_TARGET_CAT = '_wccs_target_categories';
	const META_PRIORITY   = '_wccs_priority';
	const META_SHORT_DESC = '_wccs_short_desc';

	// Mengenbegrenzung des Cross-Sell-Rabatts je Produkt und Bestellung. Modus:
	// '' = unbegrenzt (Standard), 'fixed' = feste Höchstmenge (META_QTY_MAX); Add-ons
	// ergänzen weitere Modi über die Filter `wccs_qty_limit_modes` und
	// `wccs_discount_qty_limit`.
	const META_QTY_MODE = '_wccs_qty_limit_mode';
	const META_QTY_MAX  = '_wccs_qty_limit';

	// @deprecated seit 1.15.0 — Kategorien triggern jetzt implizit (wie Tags): die
	// Ziel-Kategorie am Produkt genügt, ein separates „aktiv"-Häkchen pro Kategorie
	// entfällt. Konstante bleibt nur für Rückwärtskompatibilität; nicht mehr gelesen.
	const TERM_META_ENABLED  = 'wccs_enabled';
	// @deprecated seit 1.15.0 — das Vorschlags-Limit ist jetzt global
	// (Settings: max_suggestions), nicht mehr pro Kategorie. Konstante bleibt nur
	// für Rückwärtskompatibilität; wird von der Engine nicht mehr gelesen.
	const TERM_META_MAX      = 'wccs_max_items';

	const CART_META_APPLIED_DISCOUNT = '_wccs_applied_discount';
	const CART_META_ORIGINAL_PRICE   = '_wccs_original_price';
	const CART_META_DISCOUNTED_QTY   = '_wccs_discounted_qty';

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

	/**
	 * OrderFood-Adapter: Soll die Karte das Produktfenster von OrderFood öffnen?
	 * Ja, wenn OrderFood aktiv ist, sein Produktfenster eingeschaltet ist, das
	 * Produkt Add-on-Gruppen hat (z. B. „Welches Wasser?") und das Fenster es zeigen
	 * kann (laut OrderFood: veröffentlicht, einfach oder variabel). Ohne Auswahl
	 * würde OrderFood das Hinzufügen ablehnen; das Fenster zeigt Add-ons, Varianten
	 * und Menge und legt das Produkt selbst in den Warenkorb. Ohne OrderFood: false.
	 *
	 * @param WC_Product $product
	 * @return bool
	 */
	public static function opens_orderfood_window( WC_Product $product ) {
		$open = function_exists( 'orderfood_product_window_enabled' )
			&& function_exists( 'orderfood_product_has_addons' )
			&& function_exists( 'orderfood_product_window_product' )
			&& orderfood_product_window_enabled()
			&& orderfood_product_has_addons( $product )
			&& orderfood_product_window_product( $product->get_id() );
		/**
		 * Filtert, ob eine Vorschlagskarte das OrderFood-Produktfenster öffnet.
		 *
		 * @param bool       $open
		 * @param WC_Product $product
		 */
		return (bool) apply_filters( 'wccs_opens_orderfood_window', $open, $product );
	}

	public function init() {
		new WCCS_Settings();
		new WCCS_Product_Settings();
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

		// Upgrade-Notice zusätzlich in der Plugin-Übersicht (plugins.php) zeigen — Core
		// rendert sie sonst nur unter „Dashboard → Aktualisierungen".
		add_action( 'in_plugin_update_message-' . plugin_basename( WCCS_FILE ), array( $this, 'plugin_update_message' ), 10, 2 );
	}

	/**
	 * Hängt die wp.org-Upgrade-Notice an die Update-Zeile auf der Plugins-Seite an.
	 * WordPress rendert `upgrade_notice` von Haus aus nur unter „Aktualisierungen"
	 * (update-core.php); hier wird sie zusätzlich inline auf plugins.php sichtbar.
	 *
	 * @param array  $plugin_data Plugin-Header-Daten (ungenutzt).
	 * @param object $response    Update-Objekt aus dem update_plugins-Transient.
	 */
	public function plugin_update_message( $plugin_data, $response ) {
		self::echo_upgrade_notice( $response );
	}

	/**
	 * Gibt die Upgrade-Notice als hervorgehobene Zeile aus (für den Core-Hook
	 * in_plugin_update_message-{plugin} auf plugins.php). Von Free UND Pro genutzt,
	 * damit der Ausgabe-/Escaping-Code nur einmal existiert.
	 *
	 * @param object $response Update-Objekt aus dem update_plugins-Transient.
	 */
	public static function echo_upgrade_notice( $response ) {
		if ( ! empty( $response->upgrade_notice ) ) {
			echo ' <strong style="display:block;margin-top:.4em;color:#e1ad44;">'
				. esc_html( wp_strip_all_tags( $response->upgrade_notice ) )
				. '</strong>';
		}
	}

	public function enqueue_assets() {
		if ( ! function_exists( 'is_woocommerce' ) ) {
			return;
		}

		// Asset-Version = Datei-Änderungszeit (filemtime), damit jede Aktualisierung der
		// CSS/JS den Browser-Cache automatisch bricht (kein manuelles Version-Bumpen für
		// reine Style-/Script-Änderungen nötig). Fallback: Plugin-Version.
		$wccs_css_file = WCCS_PATH . 'assets/css/cross-sell.css';
		$wccs_js_file  = WCCS_PATH . 'assets/js/cross-sell.js';
		$wccs_css_ver  = file_exists( $wccs_css_file ) ? filemtime( $wccs_css_file ) : WCCS_VERSION;
		$wccs_js_ver   = file_exists( $wccs_js_file ) ? filemtime( $wccs_js_file ) : WCCS_VERSION;

		wp_enqueue_style(
			'wccs-style',
			WCCS_URL . 'assets/css/cross-sell.css',
			array(),
			$wccs_css_ver
		);

		// Optionale Button-Hintergrundfarbe (leer = Theme-Standard). Ist ein Wert
		// gesetzt, überschreibt ein kleines Inline-CSS Hintergrund + Rahmen, wählt eine
		// kontrastierende Textfarbe (schwarz/weiß) und dunkelt den Hover leicht ab.
		$wccs_btn_bg = sanitize_hex_color( (string) WCCS_Settings::get( 'button_bg_color' ) );
		if ( $wccs_btn_bg ) {
			$wccs_btn_txt   = self::contrast_color( $wccs_btn_bg );
			$wccs_btn_hover = self::darken_color( $wccs_btn_bg, 12 );
			wp_add_inline_style( 'wccs-style', sprintf(
				'.wccs-wrap .wccs-item .wccs-add-to-cart{background-color:%1$s;background-image:none;border-color:%1$s;color:%2$s;}'
				. '.wccs-wrap .wccs-item .wccs-add-to-cart:hover,.wccs-wrap .wccs-item .wccs-add-to-cart:focus{background-color:%3$s;border-color:%3$s;color:%2$s;}',
				$wccs_btn_bg,
				$wccs_btn_txt,
				$wccs_btn_hover
			) );
		}

		// Optionale Karten-Gestaltung („Kartenstil") als kleines Inline-CSS.
		$wccs_card_css = self::card_style_css();
		if ( '' !== $wccs_card_css ) {
			wp_add_inline_style( 'wccs-style', $wccs_card_css );
		}

		wp_enqueue_script(
			'wccs-script',
			WCCS_URL . 'assets/js/cross-sell.js',
			array( 'jquery', 'wc-add-to-cart' ),
			$wccs_js_ver,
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

	/** Hover-Anheben der Karte in Pixeln (Schalter „Hover — anheben"). */
	const HOVER_LIFT_PX = 3;

	/**
	 * Inline-CSS aus „Kartenstil": Hintergrund (+ Kontrast-Text), Kontur, Pixel-Werte,
	 * Schatten und Hover. Leer, solange nichts eingestellt ist → Standard-Look aus
	 * cross-sell.css. Die 3:4-Overlay-Modi behalten ihre Textfarben (dort !important).
	 */
	private static function card_style_css() {
		$item  = '.wccs-wrap .wccs-item';
		$hover = $item . ':hover';
		$css   = '';

		// Hintergrund + automatische Kontrast-Textfarbe. Hover: eigene Farbe oder, bei
		// gesetzter Kartenfarbe, dieselbe leicht abgedunkelt.
		$bg       = sanitize_hex_color( (string) WCCS_Settings::get( 'card_bg_color' ) );
		$hover_bg = sanitize_hex_color( (string) WCCS_Settings::get( 'card_hover_bg_color' ) );
		if ( $bg ) {
			$css .= sprintf( '%1$s{background-color:%2$s;}', $item, $bg ) . self::card_text_css( $item, self::contrast_color( $bg ) );
		}
		if ( $hover_bg ) {
			$css .= sprintf( '%1$s{background-color:%2$s;}', $hover, $hover_bg );
			// Text nur umschalten, wenn sich der Kontrast gegenüber dem Ruhezustand
			// ändert (ohne Kartenfarbe gilt die dunkle Theme-Schrift als Ausgangslage).
			$hover_txt = self::contrast_color( $hover_bg );
			if ( $hover_txt !== ( $bg ? self::contrast_color( $bg ) : '#111111' ) ) {
				$css .= self::card_text_css( $hover, $hover_txt );
			}
		} elseif ( $bg ) {
			$css .= sprintf( '%1$s{background-color:%2$s;}', $hover, self::darken_color( $bg, 8 ) );
		}

		// Kontur: Art + Stärke (--wccs-card-bw, Standard 1px) + Farbe; Hover ändert nur
		// die Farbe. Ohne Konturfarbe ein dezenter Default aus der Karten-Kontrastfarbe
		// bzw. neutral bei Standard-Karte.
		$type     = (string) WCCS_Settings::get( 'card_border' );
		$hover_bc = sanitize_hex_color( (string) WCCS_Settings::get( 'card_hover_border_color' ) );
		$bcol     = '';
		if ( in_array( $type, array( 'solid', 'dashed', 'dotted' ), true ) ) {
			$bcol = sanitize_hex_color( (string) WCCS_Settings::get( 'card_border_color' ) );
			if ( ! $bcol ) {
				list( $r, $g, $b ) = $bg ? self::hex_to_rgb( self::contrast_color( $bg ) ) : array( 0, 0, 0 );
				$bcol = sprintf( 'rgba(%1$d,%2$d,%3$d,%4$.2F)', $r, $g, $b, $bg ? 0.32 : 0.16 );
			}
		} elseif ( $hover_bc ) {
			// Keine Kontur im Ruhezustand, aber eine Hover-Farbe: unsichtbare Kontur in
			// gleicher Stärke vorhalten, damit der Inhalt beim Hover nicht springt.
			$type = 'solid';
			$bcol = 'transparent';
		}
		if ( '' !== $bcol ) {
			$css .= sprintf( '%1$s{border:var(--wccs-card-bw,1px) %2$s %3$s;}', $item, $type, $bcol );
			if ( $hover_bc ) {
				$css .= sprintf( '%1$s{border-color:%2$s;}', $hover, $hover_bc );
			}
		}

		// Optionale Pixel-Werte (Konturstärke, Ecken, Bild-Ecken, Schriftgrößen) als
		// CSS-Variablen; cross-sell.css nutzt sie mit dem bisherigen Wert als Fallback.
		$vars = '';
		foreach ( WCCS_Settings::STYLE_PX as $key => $spec ) {
			$px = WCCS_Settings::get( $key );
			if ( '' !== $px && null !== $px ) {
				$vars .= sprintf( '%1$s:%2$dpx;', $spec[2], (int) $px );
			}
		}
		if ( '' !== $vars ) {
			$css .= '.wccs-wrap{' . $vars . '}';
		}
		// Schriftgröße nur bei gesetztem Wert: sonst bleibt eine Theme-Vorgabe für
		// Listenelemente (die Karten sind <li>) unverändert wirksam. Alle Texte der
		// Karte sind in em angelegt und skalieren dadurch mit.
		if ( '' !== (string) WCCS_Settings::get( 'card_font_size' ) ) {
			$css .= $item . '{font-size:var(--wccs-card-fs);}';
		}

		// Schatten (Ruhezustand + Hover, gemeinsame Farbe) und Anheben. Hover-Effekte
		// nur bei Maus/Trackpad (kein „klebender" Hover auf Touch), Anheben zusätzlich
		// nur ohne Wunsch nach reduzierter Bewegung.
		$shadow_hex = sanitize_hex_color( (string) WCCS_Settings::get( 'card_shadow_color' ) );
		list( $sr, $sg, $sb ) = self::hex_to_rgb( $shadow_hex ? $shadow_hex : '#000000' );
		$hover_fx    = '';
		$room_top    = 0; // Platz, den Schatten/Anheben in der Slider-Reihe brauchen.
		$room_bottom = 0;
		foreach ( array( 'card_shadow' => $item, 'card_hover_shadow' => $hover ) as $key => $selector ) {
			$level = (string) WCCS_Settings::get( $key );
			if ( ! array_key_exists( $level, WCCS_Settings::SHADOWS ) ) {
				continue;
			}
			list( $y, $blur, $alpha ) = WCCS_Settings::SHADOWS[ $level ];
			$rule = sprintf( '%1$s{box-shadow:0 %2$dpx %3$dpx rgba(%4$d,%5$d,%6$d,%7$.2F);}', $selector, $y, $blur, $sr, $sg, $sb, $alpha );
			if ( 'card_shadow' === $key ) {
				$css .= $rule;
			} else {
				$hover_fx .= $rule;
			}
			$room_top    = max( $room_top, $blur - $y );
			$room_bottom = max( $room_bottom, $blur + $y );
		}
		if ( '' !== $hover_fx ) {
			$css .= '@media (hover:hover){' . $hover_fx . '}';
		}
		if ( (int) WCCS_Settings::get( 'card_hover_lift' ) ) {
			$css      .= sprintf( '@media (hover:hover) and (prefers-reduced-motion:no-preference){%1$s{transform:translateY(-%2$dpx);}}', $hover, self::HOVER_LIFT_PX );
			$room_top += self::HOVER_LIFT_PX;
		}
		// Die Slider-Reihe schneidet oben/unten ab (overflow) → dort Platz schaffen.
		if ( $room_top || $room_bottom ) {
			$css .= sprintf( '.wccs-layout-slider .wccs-items{padding-top:%1$dpx;padding-bottom:%2$dpx;}', $room_top, $room_bottom );
		}

		return $css;
	}

	/**
	 * Textfarben der Karte für einen Selektor: Titel/Preis in der Kontrastfarbe,
	 * Beschreibung/Streichpreis gedämpft (72 %).
	 */
	private static function card_text_css( $scope, $txt ) {
		list( $r, $g, $b ) = self::hex_to_rgb( $txt );
		$strong = array( ' .wccs-item-title', ' .wccs-item-price', ' .wccs-item-price ins', ' .wccs-item-price .woocommerce-Price-amount', ' .wccs-item-price bdi' );
		$muted  = array( ' .wccs-item-desc', ' .wccs-item-price del', ' .wccs-item-price del .woocommerce-Price-amount', ' .wccs-item-price del bdi' );
		return sprintf(
			'%1$s{color:%2$s;}%3$s{color:rgba(%4$d,%5$d,%6$d,0.72);}',
			$scope . implode( ',' . $scope, $strong ),
			$txt,
			$scope . implode( ',' . $scope, $muted ),
			$r,
			$g,
			$b
		);
	}

	/** Hex (#rgb oder #rrggbb) → array( r, g, b ). */
	/** Hex-Farbe → [r,g,b]. public: auch vom Pro-Add-on genutzt (kein Duplikat). */
	public static function hex_to_rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return array(
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	/** Kontrastierende Textfarbe (dunkel/hell) zur Hintergrundfarbe. public: von Pro mitgenutzt. */
	public static function contrast_color( $hex ) {
		list( $r, $g, $b ) = self::hex_to_rgb( $hex );
		$luminance = ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 255;
		return $luminance > 0.6 ? '#111111' : '#ffffff';
	}

	/** Dunkelt eine Hex-Farbe um $percent Prozent ab. */
	private static function darken_color( $hex, $percent ) {
		list( $r, $g, $b ) = self::hex_to_rgb( $hex );
		$f = max( 0, 1 - ( (float) $percent / 100 ) );
		return sprintf( '#%02x%02x%02x', (int) round( $r * $f ), (int) round( $g * $f ), (int) round( $b * $f ) );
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
