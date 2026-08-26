<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Settings {

	const OPTION_KEY = 'wccs_settings';
	const NONCE_ACTION = 'wccs_save_settings';

	private static $defaults = array(
		'heading'                      => 'You might also like',
		'show_images'                  => 1,
		'link_title'                   => 1,
		'link_image'                   => 1,
		'button_label'                 => 'Add to cart',
		'button_icon_url'              => '',
		'button_icon_only'             => 0,
		'button_bg_color'              => '',
		'card_layout'                  => 'list',
		'slider_control'               => 'bullets',
		'slider_bullet_style'          => 'dots',
		'display_minicart'             => 1,
		'display_cart'                 => 0,
		'display_checkout'             => 1,
		'hide_cart_after_first'        => 0,
		'hide_checkout_after_first'    => 0,
		'woofood_compat'               => 0,
		'exclude_prefetch_cart'        => 0,
		'exclude_prefetch_checkout'    => 0,
		'exclude_prefetch_account'     => 0,
		'cache_enabled'                => 1,
		'cache_ttl'                    => 43200, // 12 Stunden.
	);

	/** Erlaubte Cache-Lebensdauern (Sekunden) für das Dropdown. */
	const CACHE_TTL_CHOICES = array( 3600, 21600, 43200, 86400 );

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
		wp_enqueue_style( 'wccs-admin', WCCS_URL . 'assets/css/wccs-admin.css', array(), WCCS_VERSION );
		wp_enqueue_script( 'wccs-admin-settings', WCCS_URL . 'assets/js/wccs-admin-settings.js', array( 'jquery', 'wp-color-picker' ), WCCS_VERSION, true );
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
			'show_images'               => ! empty( $in['show_images'] ) ? 1 : 0,
			'link_title'                => ! empty( $in['link_title'] ) ? 1 : 0,
			'link_image'                => ! empty( $in['link_image'] ) ? 1 : 0,
			'button_label'              => isset( $in['button_label'] ) ? sanitize_text_field( $in['button_label'] ) : '',
			'button_icon_url'           => isset( $in['button_icon_url'] ) ? esc_url_raw( $in['button_icon_url'] ) : '',
			'button_icon_only'          => ! empty( $in['button_icon_only'] ) ? 1 : 0,
			'button_bg_color'           => isset( $in['button_bg_color'] ) ? (string) sanitize_hex_color( $in['button_bg_color'] ) : '',
			'card_layout'               => in_array( isset( $in['card_layout'] ) ? $in['card_layout'] : '', array( 'list', 'slider' ), true ) ? $in['card_layout'] : 'list',
			'slider_control'            => in_array( isset( $in['slider_control'] ) ? $in['slider_control'] : '', array( 'bullets', 'arrows', 'both', 'none' ), true ) ? $in['slider_control'] : 'bullets',
			'slider_bullet_style'       => in_array( isset( $in['slider_bullet_style'] ) ? $in['slider_bullet_style'] : '', array( 'dots', 'lines', 'pill' ), true ) ? $in['slider_bullet_style'] : 'dots',
			'display_minicart'          => ! empty( $in['display_minicart'] ) ? 1 : 0,
			'display_cart'              => ! empty( $in['display_cart'] ) ? 1 : 0,
			'display_checkout'          => ! empty( $in['display_checkout'] ) ? 1 : 0,
			'hide_cart_after_first'     => ! empty( $in['hide_cart_after_first'] ) ? 1 : 0,
			'hide_checkout_after_first' => ! empty( $in['hide_checkout_after_first'] ) ? 1 : 0,
			'woofood_compat'            => ! empty( $in['woofood_compat'] ) ? 1 : 0,
			'exclude_prefetch_cart'     => ! empty( $in['exclude_prefetch_cart'] ) ? 1 : 0,
			'exclude_prefetch_checkout' => ! empty( $in['exclude_prefetch_checkout'] ) ? 1 : 0,
			'exclude_prefetch_account'  => ! empty( $in['exclude_prefetch_account'] ) ? 1 : 0,
			'cache_enabled'             => ! empty( $in['cache_enabled'] ) ? 1 : 0,
			'cache_ttl'                 => $this->sanitize_cache_ttl( isset( $in['cache_ttl'] ) ? $in['cache_ttl'] : '' ),
		);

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
		$show_images               = (int) self::get( 'show_images' );
		$link_title                = (int) self::get( 'link_title' );
		$link_image                = (int) self::get( 'link_image' );
		$button_label              = (string) self::get( 'button_label' );
		$button_icon_url           = (string) self::get( 'button_icon_url' );
		$button_icon_only          = (int) self::get( 'button_icon_only' );
		$button_bg_color           = (string) self::get( 'button_bg_color' );
		$card_layout               = (string) self::get( 'card_layout' );
		$slider_control            = (string) self::get( 'slider_control' );
		$slider_bullet_style       = (string) self::get( 'slider_bullet_style' );
		$display_minicart          = (int) self::get( 'display_minicart' );
		$display_cart              = (int) self::get( 'display_cart' );
		$display_checkout          = (int) self::get( 'display_checkout' );
		$hide_cart_after_first     = (int) self::get( 'hide_cart_after_first' );
		$hide_checkout_after_first = (int) self::get( 'hide_checkout_after_first' );
		$woofood_compat            = (int) self::get( 'woofood_compat' );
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
							<p class="wccs-desc"><?php esc_html_e( 'Shown once above all cross-sell suggestions (mini-cart and checkout). Leave empty = no heading.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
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
							</select>
							<p class="wccs-desc"><?php esc_html_e( 'List shows the suggestions stacked. Slider shows them in a horizontal, swipeable/draggable row.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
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
							<p class="wccs-desc"><?php esc_html_e( 'Requires a configured icon.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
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
							<p class="wccs-desc"><?php esc_html_e( 'Speeds up rendering in the mini-cart and checkout, especially with large product catalogs. The cache refreshes automatically as soon as you save or delete a product or a cross-sell category. Disable only for debugging.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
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
