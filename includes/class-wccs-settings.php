<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Settings {

	const OPTION_KEY = 'wccs_settings';
	const NONCE_ACTION = 'wccs_save_settings';

	private static $defaults = array(
		'heading'                      => 'You might also like',
		'max_suggestions'              => 4,
		'suggestion_sort'              => 'priority',
		'show_images'                  => 1,
		'link_title'                   => 1,
		'link_image'                   => 1,
		'button_label'                 => 'Add to cart',
		'button_label_variable'        => '',
		'button_icon_url'              => '',
		'button_icon_only'             => 0,
		'button_bg_color'              => '',
		'card_bg_color'                => '',
		'card_border'                  => 'none',
		'card_border_color'            => '',
		'card_border_width'            => '',
		'card_radius'                  => '',
		'image_radius'                 => '',
		'card_font_size'               => '',
		'badge_font_size'              => '',
		'card_shadow'                  => 'none',
		'card_shadow_color'            => '',
		'card_hover_bg_color'          => '',
		'card_hover_border_color'      => '',
		'card_hover_shadow'            => 'none',
		'card_hover_lift'              => 0,
		'card_layout'                  => 'list',
		'slider_control'               => 'bullets',
		'slider_bullet_style'          => 'dots',
		'grid_cols_minicart'           => 2,
		'grid_cols_cart'               => 3,
		'grid_cols_checkout'           => 2,
		'grid_image_ratio'             => '1:1',
		'grid_overlay_style'           => 'blur',
		'grid_panel_color'             => '#000000',
		'grid_panel_opacity'           => 85,
		'show_quantity'                => 1,
		'display_minicart'             => 1,
		'display_cart'                 => 0,
		'display_checkout'             => 1,
		'hide_cart_after_first'        => 0,
		'hide_checkout_after_first'    => 0,
		'hide_wc_cross_sells'          => 0,
		'hide_wc_related'              => 0,
		'woofood_compat'               => 0,
		'exclude_coupons'              => 0,
		'exclude_prefetch_cart'        => 0,
		'exclude_prefetch_checkout'    => 0,
		'exclude_prefetch_account'     => 0,
		'cache_enabled'                => 1,
		'cache_ttl'                    => 43200, // 12 Stunden.
	);

	/** Erlaubte Cache-Lebensdauern (Sekunden) für das Dropdown. */
	const CACHE_TTL_CHOICES = array( 3600, 21600, 43200, 86400 );

	/**
	 * Optionale Pixel-Werte der Karten-Gestaltung (einzige Quelle für Speichern,
	 * Admin-Feld und Frontend-CSS): Key => [ min, max, CSS-Variable, Standard ].
	 * Leer gespeichert = Standard aus cross-sell.css (Fallback der CSS-Variable);
	 * „Standard" ist nur der Platzhalter im Feld ('' = Theme).
	 */
	const STYLE_PX = array(
		'card_border_width' => array( 1, 10, '--wccs-card-bw', 1 ),
		'card_radius'       => array( 0, 40, '--wccs-card-radius', 4 ),
		'image_radius'      => array( 0, 60, '--wccs-img-radius', 3 ),
		'card_font_size'    => array( 10, 24, '--wccs-card-fs', '' ),
		'badge_font_size'   => array( 8, 24, '--wccs-badge-fs', 11 ),
	);

	/**
	 * Schatten-Stufen der Karten (Ruhezustand + Hover): Key => [ Versatz Y, Unschärfe,
	 * Deckkraft ]. 'none' ist keine Stufe (kein Schatten bzw. beim Hover „unverändert").
	 */
	const SHADOWS = array(
		'soft'   => array( 1, 4, 0.10 ),
		'medium' => array( 4, 12, 0.15 ),
		'strong' => array( 8, 24, 0.22 ),
	);

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'maybe_save' ) );
		add_action( 'admin_init', array( $this, 'maybe_flush_cache' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/** Assets nur auf der Cross-Sell-Einstellungsseite laden. */
	public function enqueue_admin( $hook ) {
		if ( 'woocommerce_page_wccs' !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		// filemtime-Versionierung → Cache bricht bei jeder Asset-Änderung automatisch.
		$css_file = WCCS_PATH . 'assets/css/wccs-admin.css';
		$js_file  = WCCS_PATH . 'assets/js/wccs-admin-settings.js';
		$css_ver  = file_exists( $css_file ) ? filemtime( $css_file ) : WCCS_VERSION;
		$js_ver   = file_exists( $js_file ) ? filemtime( $js_file ) : WCCS_VERSION;
		wp_enqueue_style( 'wccs-admin', WCCS_URL . 'assets/css/wccs-admin.css', array(), $css_ver );
		wp_enqueue_script( 'wccs-admin-settings', WCCS_URL . 'assets/js/wccs-admin-settings.js', array( 'jquery', 'wp-color-picker' ), $js_ver, true );
		wp_localize_script( 'wccs-admin-settings', 'wccsSettings', array(
			'chooseIcon' => __( 'Choose icon', 'cross-sell-with-discounts-for-woocommerce' ),
			'apply'      => __( 'Apply', 'cross-sell-with-discounts-for-woocommerce' ),
		) );
	}

	public static function get( $key, $fallback = null ) {
		$opts = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}
		$merged = array_merge( self::$defaults, $opts );
		if ( array_key_exists( $key, $merged ) ) {
			return $merged[ $key ];
		}
		return $fallback;
	}

	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Cross-Sell', 'cross-sell-with-discounts-for-woocommerce' ),
			__( 'Cross-Sell', 'cross-sell-with-discounts-for-woocommerce' ),
			'manage_woocommerce',
			'wccs',
			array( $this, 'render_page' )
		);
	}

	public function maybe_save() {
		if ( ! isset( $_POST['wccs_form_submitted'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( self::NONCE_ACTION );

		// Rohwerte früh generisch bereinigen (map_deep), damit auch der Filter
		// wccs_settings_save nur bereinigte Daten erhält. Einzelne Felder werden unten
		// zusätzlich typgerecht behandelt (esc_url_raw, int).
		$in = isset( $_POST['wccs'] ) && is_array( $_POST['wccs'] )
			? map_deep( wp_unslash( $_POST['wccs'] ), 'sanitize_text_field' )
			: array();

		$new = array(
			'heading'                   => isset( $in['heading'] ) ? sanitize_text_field( $in['heading'] ) : '',
			'max_suggestions'           => isset( $in['max_suggestions'] ) ? max( 1, min( 20, (int) $in['max_suggestions'] ) ) : 4,
			'suggestion_sort'           => in_array( isset( $in['suggestion_sort'] ) ? $in['suggestion_sort'] : '', array( 'priority', 'popularity', 'price_asc', 'price_desc', 'date' ), true ) ? $in['suggestion_sort'] : 'priority',
			'show_images'               => ! empty( $in['show_images'] ) ? 1 : 0,
			'link_title'                => ! empty( $in['link_title'] ) ? 1 : 0,
			'link_image'                => ! empty( $in['link_image'] ) ? 1 : 0,
			'button_label'              => isset( $in['button_label'] ) ? sanitize_text_field( $in['button_label'] ) : '',
			'button_label_variable'     => isset( $in['button_label_variable'] ) ? sanitize_text_field( $in['button_label_variable'] ) : '',
			'button_icon_url'           => isset( $in['button_icon_url'] ) ? esc_url_raw( $in['button_icon_url'] ) : '',
			'button_icon_only'          => ! empty( $in['button_icon_only'] ) ? 1 : 0,
			'button_bg_color'           => isset( $in['button_bg_color'] ) ? (string) sanitize_hex_color( $in['button_bg_color'] ) : '',
			'card_bg_color'             => ( isset( $in['card_bg_color'] ) && sanitize_hex_color( $in['card_bg_color'] ) ) ? sanitize_hex_color( $in['card_bg_color'] ) : '',
			'card_border'               => in_array( isset( $in['card_border'] ) ? $in['card_border'] : '', array( 'none', 'solid', 'dashed', 'dotted' ), true ) ? $in['card_border'] : 'none',
			'card_border_color'         => ( isset( $in['card_border_color'] ) && sanitize_hex_color( $in['card_border_color'] ) ) ? sanitize_hex_color( $in['card_border_color'] ) : '',
			'card_shadow'               => self::pick_shadow( $in, 'card_shadow' ),
			'card_shadow_color'         => isset( $in['card_shadow_color'] ) ? (string) sanitize_hex_color( $in['card_shadow_color'] ) : '',
			'card_hover_bg_color'       => isset( $in['card_hover_bg_color'] ) ? (string) sanitize_hex_color( $in['card_hover_bg_color'] ) : '',
			'card_hover_border_color'   => isset( $in['card_hover_border_color'] ) ? (string) sanitize_hex_color( $in['card_hover_border_color'] ) : '',
			'card_hover_shadow'         => self::pick_shadow( $in, 'card_hover_shadow' ),
			'card_hover_lift'           => ! empty( $in['card_hover_lift'] ) ? 1 : 0,
			'card_layout'               => in_array( isset( $in['card_layout'] ) ? $in['card_layout'] : '', array( 'list', 'slider', 'grid' ), true ) ? $in['card_layout'] : 'list',
			'slider_control'            => in_array( isset( $in['slider_control'] ) ? $in['slider_control'] : '', array( 'bullets', 'arrows', 'both', 'none' ), true ) ? $in['slider_control'] : 'bullets',
			'slider_bullet_style'       => in_array( isset( $in['slider_bullet_style'] ) ? $in['slider_bullet_style'] : '', array( 'dots', 'lines', 'pill' ), true ) ? $in['slider_bullet_style'] : 'dots',
			'grid_cols_minicart'        => in_array( (int) ( isset( $in['grid_cols_minicart'] ) ? $in['grid_cols_minicart'] : 0 ), array( 2, 3 ), true ) ? (int) $in['grid_cols_minicart'] : 2,
			'grid_cols_cart'            => in_array( (int) ( isset( $in['grid_cols_cart'] ) ? $in['grid_cols_cart'] : 0 ), array( 2, 3, 4 ), true ) ? (int) $in['grid_cols_cart'] : 3,
			'grid_cols_checkout'        => in_array( (int) ( isset( $in['grid_cols_checkout'] ) ? $in['grid_cols_checkout'] : 0 ), array( 2, 3 ), true ) ? (int) $in['grid_cols_checkout'] : 2,
			'grid_image_ratio'          => in_array( isset( $in['grid_image_ratio'] ) ? $in['grid_image_ratio'] : '', array( '4:3', '1:1', '3:4' ), true ) ? $in['grid_image_ratio'] : '1:1',
			'grid_overlay_style'        => in_array( isset( $in['grid_overlay_style'] ) ? $in['grid_overlay_style'] : '', array( 'gradient', 'blur', 'panel' ), true ) ? $in['grid_overlay_style'] : 'blur',
			'grid_panel_color'          => ( isset( $in['grid_panel_color'] ) && sanitize_hex_color( $in['grid_panel_color'] ) ) ? sanitize_hex_color( $in['grid_panel_color'] ) : '#000000',
			'grid_panel_opacity'        => isset( $in['grid_panel_opacity'] ) ? max( 0, min( 100, (int) $in['grid_panel_opacity'] ) ) : 85,
			'show_quantity'             => ! empty( $in['show_quantity'] ) ? 1 : 0,
			'display_minicart'          => ! empty( $in['display_minicart'] ) ? 1 : 0,
			'display_cart'              => ! empty( $in['display_cart'] ) ? 1 : 0,
			'display_checkout'          => ! empty( $in['display_checkout'] ) ? 1 : 0,
			'hide_cart_after_first'     => ! empty( $in['hide_cart_after_first'] ) ? 1 : 0,
			'hide_checkout_after_first' => ! empty( $in['hide_checkout_after_first'] ) ? 1 : 0,
			'hide_wc_cross_sells'       => ! empty( $in['hide_wc_cross_sells'] ) ? 1 : 0,
			'hide_wc_related'           => ! empty( $in['hide_wc_related'] ) ? 1 : 0,
			'woofood_compat'            => ! empty( $in['woofood_compat'] ) ? 1 : 0,
			'exclude_coupons'           => ! empty( $in['exclude_coupons'] ) ? 1 : 0,
			'exclude_prefetch_cart'     => ! empty( $in['exclude_prefetch_cart'] ) ? 1 : 0,
			'exclude_prefetch_checkout' => ! empty( $in['exclude_prefetch_checkout'] ) ? 1 : 0,
			'exclude_prefetch_account'  => ! empty( $in['exclude_prefetch_account'] ) ? 1 : 0,
			'cache_enabled'             => ! empty( $in['cache_enabled'] ) ? 1 : 0,
			'cache_ttl'                 => $this->sanitize_cache_ttl( isset( $in['cache_ttl'] ) ? $in['cache_ttl'] : '' ),
		);

		// Optionale Pixel-Werte: leer = Standard, sonst Ganzzahl im erlaubten Bereich.
		foreach ( self::STYLE_PX as $px_key => $px_spec ) {
			$new[ $px_key ] = ( isset( $in[ $px_key ] ) && '' !== trim( (string) $in[ $px_key ] ) )
				? max( $px_spec[0], min( $px_spec[1], (int) $in[ $px_key ] ) )
				: '';
		}

		/**
		 * Schnittstelle für Add-ons (Pro): eigene, bereits bereinigte Settings-Keys
		 * in die Speicherung einhängen (z. B. Rollen-Rabatt-Tabelle). $new erhält die
		 * hinzugefügten Keys, $in ist das rohe (unslashed) Eingabe-Array.
		 */
		$new = apply_filters( 'wccs_settings_save', $new, $in );

		// Bestehende Option als Basis behalten, damit von Add-ons verwaltete Keys
		// (ohne aktives Add-on) nicht verloren gehen; $new überschreibt die eigenen.
		$existing = get_option( self::OPTION_KEY, array() );
		$existing = is_array( $existing ) ? $existing : array();
		update_option( self::OPTION_KEY, array_merge( $existing, $new ) );

		// Einstellungsänderung invalidiert den Cache (neue TTL / Wieder-Aktivierung
		// starten sauber und ohne alte Reste).
		if ( class_exists( 'WCCS_Engine' ) ) {
			WCCS_Engine::bump_cache_version();
		}

		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p></div>';
		} );
	}

	/** Erzwingt Cache-Bust über den „Cache leeren"-Button im Status-Tab. */
	public function maybe_flush_cache() {
		if ( ! isset( $_POST['wccs_flush_cache'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'wccs_flush_cache' );

		if ( class_exists( 'WCCS_Engine' ) ) {
			WCCS_Engine::bump_cache_version();
		}

		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cache cleared. Suggestions will be recalculated on the next request.', 'cross-sell-with-discounts-for-woocommerce' ) . '</p></div>';
		} );
	}

	private function sanitize_cache_ttl( $value ) {
		$ttl = (int) $value;
		return in_array( $ttl, self::CACHE_TTL_CHOICES, true ) ? $ttl : 43200;
	}

	/** Schatten-Stufe aus der Eingabe: gültiger SHADOWS-Key, sonst 'none'. */
	private static function pick_shadow( $in, $key ) {
		$value = isset( $in[ $key ] ) ? (string) $in[ $key ] : '';
		return array_key_exists( $value, self::SHADOWS ) ? $value : 'none';
	}

	/**
	 * Auswahl einer Schatten-Stufe (Ruhezustand oder Hover). Beim Hover bedeutet
	 * 'none' „unverändert" (der Schatten des Ruhezustands bleibt).
	 *
	 * @param string $key   card_shadow | card_hover_shadow.
	 * @param bool   $hover Hover-Variante (andere Beschriftung für 'none').
	 */
	private function render_shadow_select( $key, $hover ) {
		$labels = array(
			'none'   => $hover ? __( 'Unchanged', 'cross-sell-with-discounts-for-woocommerce' ) : __( 'None', 'cross-sell-with-discounts-for-woocommerce' ),
			'soft'   => __( 'Soft', 'cross-sell-with-discounts-for-woocommerce' ),
			'medium' => __( 'Medium', 'cross-sell-with-discounts-for-woocommerce' ),
			'strong' => __( 'Strong', 'cross-sell-with-discounts-for-woocommerce' ),
		);
		$current = (string) self::get( $key );
		?>
		<select id="wccs_<?php echo esc_attr( $key ); ?>" name="wccs[<?php echo esc_attr( $key ); ?>]" class="wccs-shadow-select">
			<?php foreach ( $labels as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Zahlenfeld „… px" für einen Key aus STYLE_PX (Bereich + Platzhalter von dort).
	 *
	 * @param string      $key         Key aus STYLE_PX.
	 * @param string      $aria_label  Optionale Beschriftung, wenn kein eigenes <label> existiert.
	 * @param string|null $placeholder Abweichender Platzhalter (Standard: Standardwert aus STYLE_PX).
	 */
	private function render_px_input( $key, $aria_label = '', $placeholder = null ) {
		$spec  = self::STYLE_PX[ $key ];
		$value = self::get( $key );
		?>
		<span class="wccs-px-field">
			<input type="number" id="wccs_<?php echo esc_attr( $key ); ?>" name="wccs[<?php echo esc_attr( $key ); ?>]"
				   value="<?php echo esc_attr( $value ); ?>" min="<?php echo esc_attr( $spec[0] ); ?>" max="<?php echo esc_attr( $spec[1] ); ?>" step="1"
				   placeholder="<?php echo esc_attr( null === $placeholder ? $spec[3] : $placeholder ); ?>" class="small-text"<?php if ( $aria_label ) : ?> aria-label="<?php echo esc_attr( $aria_label ); ?>"<?php endif; ?> />
			<span class="wccs-px-unit">px</span>
		</span>
		<?php
	}

	/** Menschliche Beschriftung einer TTL-Dauer (Sekunden). */
	public static function ttl_label( $seconds ) {
		$seconds = (int) $seconds;
		$hours   = (int) round( $seconds / HOUR_IN_SECONDS );
		return sprintf(
			/* translators: %d = Anzahl Stunden. */
			_n( '%d hour', '%d hours', $hours, 'cross-sell-with-discounts-for-woocommerce' ),
			$hours
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No permission.', 'cross-sell-with-discounts-for-woocommerce' ) );
		}

		// Reine Tab-Auswahl zur Anzeige (kein Datenzugriff, keine Zustandsänderung).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Cross-Sell', 'cross-sell-with-discounts-for-woocommerce' ) . '</h1>';

		$base = admin_url( 'admin.php?page=wccs' );
		echo '<h2 class="nav-tab-wrapper">';
		printf(
			'<a href="%s" class="nav-tab %s">%s</a>',
			esc_url( add_query_arg( 'tab', 'settings', $base ) ),
			$tab === 'settings' ? 'nav-tab-active' : '',
			esc_html__( 'Settings', 'cross-sell-with-discounts-for-woocommerce' )
		);
		printf(
			'<a href="%s" class="nav-tab %s">%s</a>',
			esc_url( add_query_arg( 'tab', 'status', $base ) ),
			$tab === 'status' ? 'nav-tab-active' : '',
			esc_html__( 'Status', 'cross-sell-with-discounts-for-woocommerce' )
		);
		// „Pro"-Tab immer zeigen: inaktiv = Teaser + ausgegrautes Lizenzfeld,
		// aktiv = echtes Lizenzfeld (vom Pro-Add-on über die Action gerendert).
		printf(
			'<a href="%s" class="nav-tab %s">%s</a>',
			esc_url( add_query_arg( 'tab', 'pro', $base ) ),
			$tab === 'pro' ? 'nav-tab-active' : '',
			esc_html__( 'Pro', 'cross-sell-with-discounts-for-woocommerce' )
		);
		echo '</h2>';

		if ( $tab === 'status' ) {
			$diag = new WCCS_Diagnostics();
			$diag->render_content();
		} elseif ( $tab === 'pro' ) {
			$this->render_pro_tab();
		} else {
			$this->render_settings_form();
		}

		echo '</div>';
	}

	/** Ist das Pro-Add-on aktiv? (lädt seine Rollen-Klasse.) */
	public static function pro_active() {
		return class_exists( 'WCCSP_Roles' );
	}

	/**
	 * „Pro"-Tab. Bei aktivem Add-on rendert Pro hier sein echtes Lizenzfeld
	 * (Action `wccs_render_pro_tab`, eigenes Formular/Speichern). Ohne Add-on zeigt
	 * die Free-Version einen Upsell-Teaser + ein ausgegrautes Lizenz-Vorschaufeld.
	 */
	private function render_pro_tab() {
		$cta_url = 'https://smartpixels.de/cross-sell-with-discounts-for-woocommerce/';
		echo '<div class="wccsp-protab" style="max-width:1290px;margin-top:16px;">';

		if ( self::pro_active() ) {
			/**
			 * Schnittstelle für das Pro-Add-on: Inhalt des „Pro"-Tabs (Lizenzfeld,
			 * Lizenzstatus). Das Add-on speichert eigenständig (eigene Nonce/Option).
			 */
			do_action( 'wccs_render_pro_tab' );
			echo '</div>';
			return;
		}

		// --- Teaser (Add-on nicht aktiv) ---
		?>
		<h2><?php esc_html_e( 'Role-based discounts (Pro)', 'cross-sell-with-discounts-for-woocommerce' ); ?></h2>
		<p class="description"><?php esc_html_e( 'The optional Pro add-on lets you grant individual user roles an extra discount on cross-sell products — perfect for wholesale, members, or staff pricing.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
		<ul style="list-style:disc;padding-left:22px;line-height:1.7;">
			<li><?php esc_html_e( 'A separate discount per user role (e.g. Customer, Wholesale, Shop Manager).', 'cross-sell-with-discounts-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Choose per role how it combines: “Add” on top of the product discount, or “Replace” it.', 'cross-sell-with-discounts-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Optional per-product override of the global role discounts.', 'cross-sell-with-discounts-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Applies only to logged-in users and only while a cross-sell discount is active; guests are unaffected. Highest matching role wins, capped at 100%.', 'cross-sell-with-discounts-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Unlocked with a valid license key; automatic updates included.', 'cross-sell-with-discounts-for-woocommerce' ); ?></li>
		</ul>

		<h2><?php esc_html_e( 'Pro license', 'cross-sell-with-discounts-for-woocommerce' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label><?php esc_html_e( 'License key', 'cross-sell-with-discounts-for-woocommerce' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" value="" placeholder="XXXXXXXX-XXXXXXXX-XXXXXXXX" disabled />
					<p class="description"><?php esc_html_e( 'Available after installing and activating the Pro add-on. Your license key then unlocks every Pro feature and enables automatic updates. 🚀', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
				</td>
			</tr>
		</table>

		<p style="margin-top:16px;">
			<a href="<?php echo esc_url( $cta_url ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Get the Pro add-on', 'cross-sell-with-discounts-for-woocommerce' ); ?>
			</a>
		</p>
		<?php
		echo '</div>';
	}

	private function render_settings_form() {
		$heading                   = (string) self::get( 'heading' );
		$max_suggestions           = (int) self::get( 'max_suggestions' );
		$suggestion_sort           = (string) self::get( 'suggestion_sort' );
		$show_images               = (int) self::get( 'show_images' );
		$link_title                = (int) self::get( 'link_title' );
		$link_image                = (int) self::get( 'link_image' );
		$button_label              = (string) self::get( 'button_label' );
		$button_label_variable     = (string) self::get( 'button_label_variable' );
		$button_icon_url           = (string) self::get( 'button_icon_url' );
		$button_icon_only          = (int) self::get( 'button_icon_only' );
		$button_bg_color           = (string) self::get( 'button_bg_color' );
		$card_bg_color             = (string) self::get( 'card_bg_color' );
		$card_border               = (string) self::get( 'card_border' );
		$card_border_color         = (string) self::get( 'card_border_color' );
		$card_shadow_color         = (string) self::get( 'card_shadow_color' );
		$card_hover_bg_color       = (string) self::get( 'card_hover_bg_color' );
		$card_hover_border_color   = (string) self::get( 'card_hover_border_color' );
		$card_hover_lift           = (int) self::get( 'card_hover_lift' );
		$card_layout               = (string) self::get( 'card_layout' );
		$slider_control            = (string) self::get( 'slider_control' );
		$grid_cols_minicart        = (int) self::get( 'grid_cols_minicart' );
		$grid_cols_cart            = (int) self::get( 'grid_cols_cart' );
		$grid_cols_checkout        = (int) self::get( 'grid_cols_checkout' );
		$grid_image_ratio          = (string) self::get( 'grid_image_ratio' );
		$grid_overlay_style        = (string) self::get( 'grid_overlay_style' );
		$grid_panel_color          = (string) self::get( 'grid_panel_color' );
		$grid_panel_opacity        = (int) self::get( 'grid_panel_opacity' );
		$show_quantity             = (int) self::get( 'show_quantity' );
		$slider_bullet_style       = (string) self::get( 'slider_bullet_style' );
		$display_minicart          = (int) self::get( 'display_minicart' );
		$display_cart              = (int) self::get( 'display_cart' );
		$display_checkout          = (int) self::get( 'display_checkout' );
		$hide_cart_after_first     = (int) self::get( 'hide_cart_after_first' );
		$hide_checkout_after_first = (int) self::get( 'hide_checkout_after_first' );
		$hide_wc_cross_sells       = (int) self::get( 'hide_wc_cross_sells' );
		$hide_wc_related           = (int) self::get( 'hide_wc_related' );
		$woofood_compat            = (int) self::get( 'woofood_compat' );
		$exclude_coupons           = (int) self::get( 'exclude_coupons' );
		$exclude_prefetch_cart     = (int) self::get( 'exclude_prefetch_cart' );
		$exclude_prefetch_checkout = (int) self::get( 'exclude_prefetch_checkout' );
		$exclude_prefetch_account  = (int) self::get( 'exclude_prefetch_account' );
		$cache_enabled             = (int) self::get( 'cache_enabled' );
		$cache_ttl                 = (int) self::get( 'cache_ttl' );

		?>
		<div class="wccs-admin">
		<form method="post" action="">
			<?php wp_nonce_field( self::NONCE_ACTION ); ?>
			<input type="hidden" name="wccs_form_submitted" value="1" />

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">🎨</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( 'Suggestion appearance', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'How each cross-sell suggestion looks in the cart and checkout.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_heading"><?php esc_html_e( 'Heading', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_heading" name="wccs[heading]"
								   value="<?php echo esc_attr( $heading ); ?>" class="wccs-grow"
								   placeholder="<?php esc_attr_e( 'e.g. You might also like', 'cross-sell-with-discounts-for-woocommerce' ); ?>" />
							<p class="wccs-desc"><?php esc_html_e( 'Shown once above all Cross-Sell suggestions (mini-cart, cart page and checkout). Leave empty = no heading.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_max_suggestions"><?php esc_html_e( 'Max. suggestions', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="number" id="wccs_max_suggestions" name="wccs[max_suggestions]"
								   value="<?php echo esc_attr( $max_suggestions ); ?>" min="1" max="20" step="1" style="width:90px;" />
							<p class="wccs-desc"><?php esc_html_e( 'Maximum number of cross-sell suggestions shown in total (across all matching categories and tags). The combined list is sorted, then capped to this number.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_suggestion_sort"><?php esc_html_e( 'Sort suggestions by', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_suggestion_sort" name="wccs[suggestion_sort]">
								<option value="priority" <?php selected( $suggestion_sort, 'priority' ); ?>><?php esc_html_e( 'Priority (per-product setting)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="popularity" <?php selected( $suggestion_sort, 'popularity' ); ?>><?php esc_html_e( 'Popularity (total sales)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="price_asc" <?php selected( $suggestion_sort, 'price_asc' ); ?>><?php esc_html_e( 'Price: low to high', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="price_desc" <?php selected( $suggestion_sort, 'price_desc' ); ?>><?php esc_html_e( 'Price: high to low', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="date" <?php selected( $suggestion_sort, 'date' ); ?>><?php esc_html_e( 'Newest first', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Order of the combined suggestion list. Price uses the regular product price (variable products: the "from" price). The order can change with the cart contents.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Show product image', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[show_images]" value="1" <?php checked( $show_images, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Show the product image in the suggestion card', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Link product title', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[link_title]" value="1" <?php checked( $link_title, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Display the title as a link to the product page', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Disable if the title should be plain text (no click to the product page).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Link product image', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[link_image]" value="1" <?php checked( $link_image, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Display the product image as a link to the product page', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Disable if the image should not be clickable (no click to the product page).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Show quantity selector', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[show_quantity]" value="1" <?php checked( $show_quantity, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Show the quantity (+/-) selector on each suggestion', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Disable to hide the quantity selector; the add-to-cart button then always adds one item. Applies to all layouts.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">🎠</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( 'Layout', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'How the cross-sell suggestions are arranged.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_layout"><?php esc_html_e( 'Card layout', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_card_layout" name="wccs[card_layout]">
								<option value="list" <?php selected( $card_layout, 'list' ); ?>><?php esc_html_e( 'List (stacked)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="slider" <?php selected( $card_layout, 'slider' ); ?>><?php esc_html_e( 'Slider (horizontal, swipeable)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="grid" <?php selected( $card_layout, 'grid' ); ?>><?php esc_html_e( 'Grid (responsive columns)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'List shows the suggestions stacked. Slider shows them in a horizontal, swipeable/draggable row. Grid arranges them in responsive columns (card widths are calculated automatically for each location).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-slider-opt">
						<label class="wccs-flabel" for="wccs_slider_control"><?php esc_html_e( 'Slider control', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_slider_control" name="wccs[slider_control]">
								<option value="bullets" <?php selected( $slider_control, 'bullets' ); ?>><?php esc_html_e( 'Bullets (dots below)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="arrows" <?php selected( $slider_control, 'arrows' ); ?>><?php esc_html_e( 'Arrows (side circles)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="both" <?php selected( $slider_control, 'both' ); ?>><?php esc_html_e( 'Arrows and bullets', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="none" <?php selected( $slider_control, 'none' ); ?>><?php esc_html_e( 'None (swipe/drag only)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Which navigation control the slider shows. Swiping and dragging always work.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-slider-opt wccs-bullet-opt">
						<label class="wccs-flabel" for="wccs_slider_bullet_style"><?php esc_html_e( 'Bullet style', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_slider_bullet_style" name="wccs[slider_bullet_style]">
								<option value="dots" <?php selected( $slider_bullet_style, 'dots' ); ?>><?php esc_html_e( 'Classic dots', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="lines" <?php selected( $slider_bullet_style, 'lines' ); ?>><?php esc_html_e( 'Short lines', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="pill" <?php selected( $slider_bullet_style, 'pill' ); ?>><?php esc_html_e( 'Pill (active expands)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Visual style of the bullet indicators below the slider.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-grid-opt">
						<label class="wccs-flabel" for="wccs_grid_cols_minicart"><?php esc_html_e( 'Max. columns — mini-cart', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_grid_cols_minicart" name="wccs[grid_cols_minicart]">
								<option value="2" <?php selected( $grid_cols_minicart, 2 ); ?>><?php esc_html_e( 'Up to 2 columns', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="3" <?php selected( $grid_cols_minicart, 3 ); ?>><?php esc_html_e( 'Up to 3 columns', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Maximum grid columns in the mini-cart. Fewer suggestions or narrow themes automatically use fewer columns; a single suggestion fills the full width.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-grid-opt">
						<label class="wccs-flabel" for="wccs_grid_cols_cart"><?php esc_html_e( 'Max. columns — cart page', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_grid_cols_cart" name="wccs[grid_cols_cart]">
								<option value="2" <?php selected( $grid_cols_cart, 2 ); ?>><?php esc_html_e( 'Up to 2 columns', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="3" <?php selected( $grid_cols_cart, 3 ); ?>><?php esc_html_e( 'Up to 3 columns', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="4" <?php selected( $grid_cols_cart, 4 ); ?>><?php esc_html_e( 'Up to 4 columns', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Maximum grid columns on the cart page, which is usually the widest area (3–4 columns recommended). The actual number still depends on the available width.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-grid-opt">
						<label class="wccs-flabel" for="wccs_grid_cols_checkout"><?php esc_html_e( 'Max. columns — checkout', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_grid_cols_checkout" name="wccs[grid_cols_checkout]">
								<option value="2" <?php selected( $grid_cols_checkout, 2 ); ?>><?php esc_html_e( 'Up to 2 columns', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="3" <?php selected( $grid_cols_checkout, 3 ); ?>><?php esc_html_e( 'Up to 3 columns', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Maximum grid columns at checkout.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-grid-opt">
						<label class="wccs-flabel" for="wccs_grid_image_ratio"><?php esc_html_e( 'Image format (grid tiles)', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_grid_image_ratio" name="wccs[grid_image_ratio]">
								<option value="4:3" <?php selected( $grid_image_ratio, '4:3' ); ?>><?php esc_html_e( 'Landscape 4:3 (image on top)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="1:1" <?php selected( $grid_image_ratio, '1:1' ); ?>><?php esc_html_e( 'Square 1:1 (image on top)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="3:4" <?php selected( $grid_image_ratio, '3:4' ); ?>><?php esc_html_e( 'Portrait 3:4 (full-tile image, overlaid controls)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Aspect ratio of the product image in the grid tiles. The image is shown edge-to-edge (may be cropped to fill). With 3:4 the image fills the whole tile and the title, price and controls are overlaid on top of it.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-ratio34-opt">
						<label class="wccs-flabel" for="wccs_grid_overlay_style"><?php esc_html_e( 'Overlay style', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_grid_overlay_style" name="wccs[grid_overlay_style]">
								<option value="gradient" <?php selected( $grid_overlay_style, 'gradient' ); ?>><?php esc_html_e( 'Soft gradient — always visible', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="blur" <?php selected( $grid_overlay_style, 'blur' ); ?>><?php esc_html_e( 'Frosted — reveal on hover (recommended)', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								<option value="panel" <?php selected( $grid_overlay_style, 'panel' ); ?>><?php esc_html_e( 'Solid bar — always visible', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'How the title, price and controls stay readable on the full-tile image. "Frosted — reveal on hover" shows just the image, badges and add-to-cart button at rest; on hover a frosted layer plus title, price and quantity appear (on touch devices they stay visible).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-panel-opt">
						<label class="wccs-flabel" for="wccs_grid_panel_color"><?php esc_html_e( 'Solid bar — color', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_grid_panel_color" name="wccs[grid_panel_color]" value="<?php echo esc_attr( $grid_panel_color ); ?>" class="wccs-color-field" data-default-color="#000000" />
							<p class="wccs-desc"><?php esc_html_e( 'Fill color of the solid bar (only for overlay style "Solid bar").', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-panel-opt">
						<label class="wccs-flabel" for="wccs_grid_panel_opacity"><?php esc_html_e( 'Solid bar — opacity (%)', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="number" id="wccs_grid_panel_opacity" name="wccs[grid_panel_opacity]" value="<?php echo esc_attr( $grid_panel_opacity ); ?>" min="0" max="100" step="5" class="small-text" />
							<p class="wccs-desc"><?php esc_html_e( 'Opacity of the solid bar from 0 (fully transparent) to 100 (fully opaque).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">🖌️</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( 'Card style', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'Colors, border, corners, font size, shadow and hover effect of the Cross-Sell suggestion cards.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_bg_color"><?php esc_html_e( 'Card background color', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_card_bg_color" name="wccs[card_bg_color]" value="<?php echo esc_attr( $card_bg_color ); ?>" class="wccs-color-field" data-default-color="" />
							<p class="wccs-desc"><?php esc_html_e( 'Optional. Leave empty for the theme\'s default light card. When set, the text (title, price, struck price, short description) automatically switches to a readable contrast color, and the hover slightly darkens the card.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_border"><?php esc_html_e( 'Card border', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<div class="wccs-inline-fields">
								<select id="wccs_card_border" name="wccs[card_border]">
									<option value="none" <?php selected( $card_border, 'none' ); ?>><?php esc_html_e( 'None', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
									<option value="solid" <?php selected( $card_border, 'solid' ); ?>><?php esc_html_e( 'Solid', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
									<option value="dashed" <?php selected( $card_border, 'dashed' ); ?>><?php esc_html_e( 'Dashed', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
									<option value="dotted" <?php selected( $card_border, 'dotted' ); ?>><?php esc_html_e( 'Dotted', 'cross-sell-with-discounts-for-woocommerce' ); ?></option>
								</select>
								<span class="wccs-border-opt"><?php $this->render_px_input( 'card_border_width', __( 'Border width', 'cross-sell-with-discounts-for-woocommerce' ) ); ?></span>
								<span class="wccs-border-opt"><input type="text" id="wccs_card_border_color" name="wccs[card_border_color]" value="<?php echo esc_attr( $card_border_color ); ?>" class="wccs-color-field" data-default-color="" /></span>
							</div>
							<p class="wccs-desc"><?php esc_html_e( 'Optional border around each suggestion card: type, width (empty = 1 px) and color (empty = a subtle default).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_radius"><?php esc_html_e( 'Card corner radius', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<?php $this->render_px_input( 'card_radius' ); ?>
							<p class="wccs-desc"><?php esc_html_e( 'Rounding of the card corners. 0 = square corners, empty = default (4 px).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_image_radius"><?php esc_html_e( 'Image corner radius', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<?php $this->render_px_input( 'image_radius' ); ?>
							<p class="wccs-desc"><?php esc_html_e( 'Rounding of the product image in the list and slider layout. 0 = square corners, empty = default (3 px); large values make the image round. In the grid layout the edge-to-edge image follows the card corners.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_font_size"><?php esc_html_e( 'Font size', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<?php $this->render_px_input( 'card_font_size', '', __( 'Theme', 'cross-sell-with-discounts-for-woocommerce' ) ); ?>
							<p class="wccs-desc"><?php esc_html_e( 'Base font size of the cards. Title, price, description, quantity and button scale proportionally. Leave empty to use the theme\'s font size.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_badge_font_size"><?php esc_html_e( 'Discount badge font size', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<?php $this->render_px_input( 'badge_font_size' ); ?>
							<p class="wccs-desc"><?php esc_html_e( 'Font size of the discount badge (e.g. "-20%") on the cards, independent of the card font size. The badge padding grows with it. Empty = default (11 px).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_shadow"><?php esc_html_e( 'Shadow', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<?php $this->render_shadow_select( 'card_shadow', false ); ?>
							<p class="wccs-desc"><?php esc_html_e( 'Shadow around the card at rest. Combined with a stronger hover shadow (below), the card appears to lift when the pointer is over it.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field wccs-shadow-opt">
						<label class="wccs-flabel" for="wccs_card_shadow_color"><?php esc_html_e( 'Shadow color', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_card_shadow_color" name="wccs[card_shadow_color]" value="<?php echo esc_attr( $card_shadow_color ); ?>" class="wccs-color-field" data-default-color="" />
							<p class="wccs-desc"><?php esc_html_e( 'Optional. Applies to both shadows (at rest and on hover); the strength comes from the chosen level. Leave empty for a neutral dark shadow.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_hover_bg_color"><?php esc_html_e( 'Hover — background color', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_card_hover_bg_color" name="wccs[card_hover_bg_color]" value="<?php echo esc_attr( $card_hover_bg_color ); ?>" class="wccs-color-field" data-default-color="" />
							<p class="wccs-desc"><?php esc_html_e( 'Optional card background while the pointer is over it. Leave empty to slightly darken the card background. The text switches to a readable contrast color if needed.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_hover_border_color"><?php esc_html_e( 'Hover — border color', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_card_hover_border_color" name="wccs[card_hover_border_color]" value="<?php echo esc_attr( $card_hover_border_color ); ?>" class="wccs-color-field" data-default-color="" />
							<p class="wccs-desc"><?php esc_html_e( 'Optional. Only the color changes on hover; type and width stay as set above. Without a card border, a solid border in the set width appears on hover (the content does not shift).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_card_hover_shadow"><?php esc_html_e( 'Hover — shadow', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<?php $this->render_shadow_select( 'card_hover_shadow', true ); ?>
							<p class="wccs-desc"><?php esc_html_e( 'Shadow while the pointer is over the card. "Unchanged" keeps the shadow from above.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Hover — lift', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[card_hover_lift]" value="1" <?php checked( $card_hover_lift, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Lift the card slightly on hover', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Moves the card up by a few pixels. Hover shadow and lift are only used on devices with a mouse or trackpad; the lift is skipped when the visitor prefers reduced motion. In the slider layout the row gets a little extra space at the top and bottom so shadows are not cut off.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">🛒</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( '"Add to cart" button', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'Label and icon of the add-to-cart button for Cross-Sell suggestions.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_button_label"><?php esc_html_e( 'Button label', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_button_label" name="wccs[button_label]"
								   value="<?php echo esc_attr( $button_label ); ?>" class="wccs-grow"
								   placeholder="<?php esc_attr_e( 'e.g. Add', 'cross-sell-with-discounts-for-woocommerce' ); ?>" />
							<p class="wccs-desc"><?php esc_html_e( 'Leave empty to use the default "Add to cart".', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_button_label_variable"><?php esc_html_e( 'Button label for variable products', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_button_label_variable" name="wccs[button_label_variable]"
								   value="<?php echo esc_attr( $button_label_variable ); ?>" class="wccs-grow"
								   placeholder="<?php esc_attr_e( 'e.g. Choose option', 'cross-sell-with-discounts-for-woocommerce' ); ?>" />
							<p class="wccs-desc"><?php esc_html_e( 'Variable products cannot be added in one click — they show a link to the product page for choosing a variant. Leave empty to use the default "Choose option".', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Button icon', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<input type="hidden" id="wccs_button_icon_url" name="wccs[button_icon_url]"
								   value="<?php echo esc_attr( $button_icon_url ); ?>" />
							<?php $wccs_icon_hidden = $button_icon_url ? '' : ' wccs-hidden'; ?>
							<div class="wccs-icon-preview-wrap" style="margin-bottom:8px;">
								<img src="<?php echo esc_url( $button_icon_url ); ?>"
									 alt="" class="wccs-icon-preview<?php echo esc_attr( $wccs_icon_hidden ); ?>" />
							</div>
							<p>
								<button type="button" class="button wccs-choose-icon"><?php esc_html_e( 'Choose icon', 'cross-sell-with-discounts-for-woocommerce' ); ?></button>
								<button type="button" class="button wccs-remove-icon<?php echo esc_attr( $wccs_icon_hidden ); ?>">
									<?php esc_html_e( 'Remove icon', 'cross-sell-with-discounts-for-woocommerce' ); ?>
								</button>
							</p>
							<p class="wccs-desc"><?php esc_html_e( 'Optional. Shown to the left of the button text.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Show icon only', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[button_icon_only]" value="1" <?php checked( $button_icon_only, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Hide the button text — show only the icon', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Requires a configured icon (above). Applies everywhere — all layouts (list, slider, grid) and all locations (mini-cart, cart page, checkout): off shows the button text, on shows only the icon. In the grid layout the icon button sits inline next to the quantity selector.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_button_bg_color"><?php esc_html_e( 'Button color', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<input type="text" id="wccs_button_bg_color" name="wccs[button_bg_color]"
								   value="<?php echo esc_attr( $button_bg_color ); ?>" class="wccs-color-field"
								   data-default-color="" />
							<p class="wccs-desc"><?php esc_html_e( 'Optional. Leave empty to use your theme\'s button color. When set, the text color adjusts automatically for contrast.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">📍</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( 'Display rules', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'Where suggestions appear and how they are placed.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Where to show suggestions', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<div class="wccs-opts">
								<label class="wccs-switch">
									<input type="checkbox" name="wccs[display_minicart]" value="1" <?php checked( $display_minicart, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Mini-cart (cart preview)', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
								<label class="wccs-switch">
									<input type="checkbox" id="wccs_display_cart" name="wccs[display_cart]" value="1" <?php checked( $display_cart, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Cart page', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
								<label class="wccs-switch">
									<input type="checkbox" id="wccs_display_checkout" name="wccs[display_checkout]" value="1" <?php checked( $display_checkout, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Checkout page', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
							</div>
							<p class="wccs-desc"><?php esc_html_e( 'Each location can be toggled individually. The mini-cart uses the theme hook (the adapter on Flatsome, otherwise the WooCommerce standard); cart and checkout pages work both classic and as a block.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Limit suggestions', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<div class="wccs-opts">
								<label class="wccs-switch">
									<input type="checkbox" class="wccs-hide-after-first" id="wccs_hide_cart_after_first" name="wccs[hide_cart_after_first]" value="1" <?php checked( $hide_cart_after_first, 1 ); ?> <?php disabled( $display_cart, 0 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Show nothing on the cart page if a cross-sell product is already in the cart.', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
								<label class="wccs-switch">
									<input type="checkbox" class="wccs-hide-after-first" id="wccs_hide_checkout_after_first" name="wccs[hide_checkout_after_first]" value="1" <?php checked( $hide_checkout_after_first, 1 ); ?> <?php disabled( $display_checkout, 0 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Show nothing on the checkout page if a cross-sell product is already in the cart.', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
							</div>
							<p class="wccs-desc"><?php esc_html_e( 'Handy when the customer already picked a cross-sell product in the mini-cart and should not be distracted by more offers further down. Affects only the respective page, not the mini-cart. Only selectable if the display for that page is enabled above.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Manual placement', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<p class="wccs-desc" style="margin-top:0;">
								<?php esc_html_e( 'For themes without a suitable mini-cart hook or for free placement (product page, landing page, custom mini-cart) there are two theme-neutral options:', 'cross-sell-with-discounts-for-woocommerce' ); ?>
							</p>
							<ul style="list-style:disc;margin:6px 0 0 20px;">
								<li><code>[wccs_cross_sell]</code> — <?php esc_html_e( 'Shortcode, insertable anywhere (pages, widgets, page builders).', 'cross-sell-with-discounts-for-woocommerce' ); ?></li>
								<li><?php esc_html_e( 'Block "Cross-Sell Suggestions" (WooCommerce category) — insertable in the block editor.', 'cross-sell-with-discounts-for-woocommerce' ); ?></li>
							</ul>
							<p class="wccs-desc"><?php esc_html_e( 'Both show the same suggestions based on the current cart (empty if no trigger product is in the cart).', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'WooCommerce native output', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<div class="wccs-opts">
								<label class="wccs-switch">
									<input type="checkbox" name="wccs[hide_wc_cross_sells]" value="1" <?php checked( $hide_wc_cross_sells, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Hide WooCommerce\'s built-in cross-sells on the cart page.', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
								<label class="wccs-switch">
									<input type="checkbox" name="wccs[hide_wc_related]" value="1" <?php checked( $hide_wc_related, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Hide WooCommerce\'s "Related products" on the single product page.', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
							</div>
							<p class="wccs-desc"><?php esc_html_e( 'Turn off WooCommerce\'s own product suggestions so only your Cross-Sell suggestions are shown. Cross-sells are the block below the cart table; related products appear under the product on its single page. Does not affect the WooCommerce block cart/checkout.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">💸</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( 'Discounts', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'How cross-sell discounts interact with other price reductions.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Coupons', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[exclude_coupons]" value="1" <?php checked( $exclude_coupons, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Do not apply coupons to items that already have a cross-sell discount.', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Off (default): coupons are applied on top of the cross-sell discount. On: discounted items are left out of every coupon type. If only some items of a cart line are discounted (quantity limit), the coupon still applies to the items at the regular price. Requires WooCommerce 8.8 or later.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<?php
			/**
			 * Schnittstelle für Add-ons (Pro): eigene Einstellungs-Sektionen hier ausgeben
			 * (Felder im selben Formular; Speicherung über den Filter wccs_settings_save).
			 * Add-ons rendern idealerweise eine eigene .wccs-card, damit die Optik passt.
			 */
			do_action( 'wccs_settings_sections' );
			?>

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">🔌</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( 'Compatibility', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'Options for specific third-party plugins.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'WooFood compatibility', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[woofood_compat]" value="1" <?php checked( $woofood_compat, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Apply the discount to the already calculated product price (incl. WooFood options) instead of the regular price.', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Only enable if cross-sell products have WooFood extra options. Ensures option surcharges are preserved and the discount still applies. Not needed for simple products without options. Check cart prices after enabling.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<div class="wccs-card">
				<div class="wccs-card-head">
					<i class="wccs-card-ic">⚡</i>
					<div class="wccs-card-title">
						<h3><?php esc_html_e( 'Performance', 'cross-sell-with-discounts-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'Caching and prefetch behaviour of the suggestions.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div class="wccs-card-body">
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Cache Cross-Sell suggestions', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<label class="wccs-switch">
								<input type="checkbox" name="wccs[cache_enabled]" value="1" <?php checked( $cache_enabled, 1 ); ?> />
								<span class="wccs-track"></span>
								<span><?php esc_html_e( 'Cache the result of the suggestion queries (recommended).', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
							</label>
							<p class="wccs-desc"><?php esc_html_e( 'Speeds up rendering of the Cross-Sell suggestions, especially with large product catalogs. The cache refreshes automatically as soon as you save or delete a product, a product category or a product tag. Disable only for debugging.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<label class="wccs-flabel" for="wccs_cache_ttl"><?php esc_html_e( 'Cache lifetime', 'cross-sell-with-discounts-for-woocommerce' ); ?></label>
						<div class="wccs-fctrl">
							<select id="wccs_cache_ttl" name="wccs[cache_ttl]" class="wccs-w-md">
								<?php foreach ( self::CACHE_TTL_CHOICES as $choice ) : ?>
									<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $cache_ttl, $choice ); ?>>
										<?php echo esc_html( self::ttl_label( $choice ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'Safety time limit: after this duration the cache is recalculated at the latest — even without a change. In normal operation the automatic refresh kicks in earlier. Shorter = fresher, but slightly more database load.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
					<div class="wccs-field">
						<span class="wccs-flabel"><?php esc_html_e( 'Exclude from prefetch', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
						<div class="wccs-fctrl">
							<div class="wccs-opts">
								<label class="wccs-switch">
									<input type="checkbox" name="wccs[exclude_prefetch_cart]" value="1" <?php checked( $exclude_prefetch_cart, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Cart page', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
								<label class="wccs-switch">
									<input type="checkbox" name="wccs[exclude_prefetch_checkout]" value="1" <?php checked( $exclude_prefetch_checkout, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'Checkout page', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
								<label class="wccs-switch">
									<input type="checkbox" name="wccs[exclude_prefetch_account]" value="1" <?php checked( $exclude_prefetch_account, 1 ); ?> />
									<span class="wccs-track"></span>
									<span><?php esc_html_e( 'My Account page', 'cross-sell-with-discounts-for-woocommerce' ); ?></span>
								</label>
							</div>
							<p class="wccs-desc"><?php esc_html_e( 'Excludes the selected pages from link prefetching. Use this if you have "Preload pages" (Flatsome) or other preloading features enabled. It ensures users always see the latest content—such as updated shopping carts or cross-sell products—without needing a page reload. Note: This adds rel="nofollow" to the selected links to block preloading.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<p class="submit">
				<button type="submit" name="wccs_save" value="1" class="button button-primary">
					<?php esc_html_e( 'Save settings', 'cross-sell-with-discounts-for-woocommerce' ); ?>
				</button>
			</p>
		</form>
		</div>
		<?php
		// JS (media picker + display-rule sync) is loaded as an asset:
		// assets/js/wccs-admin-settings.js (see enqueue_admin).
	}
}
