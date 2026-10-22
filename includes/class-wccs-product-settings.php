<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Product_Settings {

	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/** Assets nur im Produkt-Editor laden (Cross-Selling-Tab). */
	public function enqueue_admin() {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}
		wp_enqueue_style( 'wccs-admin', WCCS_URL . 'assets/css/wccs-admin.css', array(), WCCS_VERSION );
		wp_enqueue_script( 'wccs-admin-product', WCCS_URL . 'assets/js/wccs-admin-product.js', array( 'jquery' ), WCCS_VERSION, true );
		wp_localize_script( 'wccs-admin-product', 'wccsProduct', array(
			'targetSelect' => WCCS_Plugin::META_TARGET_CAT,
			'qtyMode'      => WCCS_Plugin::META_QTY_MODE,
			'qtyMax'       => WCCS_Plugin::META_QTY_MAX,
		) );
	}

	/**
	 * Modi der Mengenbegrenzung (Schlüssel => Label). Single Source für das Admin-
	 * Select und die Validierung beim Speichern; Add-ons ergänzen Modi per Filter.
	 *
	 * @return array<string,string>
	 */
	public static function qty_limit_modes() {
		return (array) apply_filters( 'wccs_qty_limit_modes', array(
			''      => __( 'Unlimited', 'cross-sell-with-discounts-for-woocommerce' ),
			'fixed' => __( 'Fixed maximum per order', 'cross-sell-with-discounts-for-woocommerce' ),
		) );
	}

	public function add_tab( $tabs ) {
		$tabs['wccs_cross_sell'] = array(
			'label'    => __( 'Cross-Selling', 'cross-sell-with-discounts-for-woocommerce' ),
			'target'   => 'wccs_cross_sell_data',
			'class'    => array(),
			'priority' => 65,
		);
		return $tabs;
	}

	public function render_panel() {
		global $post;

		$enabled    = get_post_meta( $post->ID, WCCS_Plugin::META_ENABLED, true ) === 'yes';
		$discount   = get_post_meta( $post->ID, WCCS_Plugin::META_DISCOUNT, true );
		$priority   = get_post_meta( $post->ID, WCCS_Plugin::META_PRIORITY, true );
		$short_desc = get_post_meta( $post->ID, WCCS_Plugin::META_SHORT_DESC, true );
		$qty_mode   = (string) get_post_meta( $post->ID, WCCS_Plugin::META_QTY_MODE, true );
		$qty_max    = get_post_meta( $post->ID, WCCS_Plugin::META_QTY_MAX, true );
		$target_ids = get_post_meta( $post->ID, WCCS_Plugin::META_TARGET_CAT, true );
		$target_ids = is_array( $target_ids ) ? array_map( 'intval', $target_ids ) : array();


		$categories = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'orderby'    => 'name',
		) );

		// CSS für diesen Tab wird als Asset geladen: assets/css/wccs-admin.css (enqueue_admin).
		?>
		<div id="wccs_cross_sell_data" class="panel woocommerce_options_panel">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox( array(
					'id'          => WCCS_Plugin::META_ENABLED,
					'label'       => __( 'Use as cross-sell', 'cross-sell-with-discounts-for-woocommerce' ),
					'description' => __( 'This product can appear as a Cross-Sell suggestion in the mini-cart, on the cart page and at checkout.', 'cross-sell-with-discounts-for-woocommerce' ),
					'value'       => $enabled ? 'yes' : 'no',
				) );

				woocommerce_wp_text_input( array(
					'id'                => WCCS_Plugin::META_DISCOUNT,
					'label'             => __( 'Discount in %', 'cross-sell-with-discounts-for-woocommerce' ),
					'description'       => __( 'Optional. Applies automatically while a product from one of the target categories is in the cart.', 'cross-sell-with-discounts-for-woocommerce' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'value'             => $discount,
					'custom_attributes' => array( 'step' => '0.01', 'min' => '0', 'max' => '100' ),
				) );

				woocommerce_wp_select( array(
					'id'          => WCCS_Plugin::META_QTY_MODE,
					'label'       => __( 'Discounted quantity', 'cross-sell-with-discounts-for-woocommerce' ),
					'description' => __( 'How many items of this product get the cross-sell discount per order. Additional items are charged at the regular price.', 'cross-sell-with-discounts-for-woocommerce' ),
					'desc_tip'    => true,
					'value'       => $qty_mode,
					'options'     => self::qty_limit_modes(),
				) );

				woocommerce_wp_text_input( array(
					'id'                => WCCS_Plugin::META_QTY_MAX,
					'label'             => __( 'Maximum quantity', 'cross-sell-with-discounts-for-woocommerce' ),
					'description'       => __( 'Maximum number of discounted items per order.', 'cross-sell-with-discounts-for-woocommerce' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'value'             => $qty_max,
					'placeholder'       => '1',
					'custom_attributes' => array( 'step' => '1', 'min' => '1' ),
				) );

				woocommerce_wp_text_input( array(
					'id'                => WCCS_Plugin::META_PRIORITY,
					'label'             => __( 'Priority', 'cross-sell-with-discounts-for-woocommerce' ),
					'description'       => __( 'Higher number = higher up in the suggestion list. Default: 0.', 'cross-sell-with-discounts-for-woocommerce' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'value'             => $priority,
					'custom_attributes' => array( 'step' => '1' ),
				) );

				woocommerce_wp_textarea_input( array(
					'id'          => WCCS_Plugin::META_SHORT_DESC,
					'label'       => __( 'Short description', 'cross-sell-with-discounts-for-woocommerce' ),
					'description' => __( 'Optional. Shown in the suggestion card below the title. Leave empty to hide it.', 'cross-sell-with-discounts-for-woocommerce' ),
					'desc_tip'    => true,
					'value'       => $short_desc,
					'rows'        => 2,
				) );
				?>
			</div>

			<div class="options_group">
				<p class="form-field wccs-target-field _wccs_target_categories_field">
					<label for="<?php echo esc_attr( WCCS_Plugin::META_TARGET_CAT ); ?>">
						<?php esc_html_e( 'Show in categories', 'cross-sell-with-discounts-for-woocommerce' ); ?>
					</label>
					<?php if ( is_wp_error( $categories ) || empty( $categories ) ) : ?>
						<em style="margin-left:12px;"><?php esc_html_e( 'No product categories available.', 'cross-sell-with-discounts-for-woocommerce' ); ?></em>
					<?php else : ?>
						<select
							multiple="multiple"
							name="<?php echo esc_attr( WCCS_Plugin::META_TARGET_CAT ); ?>[]"
							id="<?php echo esc_attr( WCCS_Plugin::META_TARGET_CAT ); ?>"
							class="wc-enhanced-select"
							data-placeholder="<?php esc_attr_e( 'Select categories …', 'cross-sell-with-discounts-for-woocommerce' ); ?>"
						>
							<?php foreach ( $categories as $cat ) : ?>
								<option
									value="<?php echo esc_attr( $cat->term_id ); ?>"
									<?php selected( in_array( (int) $cat->term_id, $target_ids, true ) ); ?>
								>
									<?php echo esc_html( $cat->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>
					<span class="description">
						<?php esc_html_e( 'As soon as a customer has a product from one of the selected categories in the cart, this product is shown as a suggestion.', 'cross-sell-with-discounts-for-woocommerce' ); ?>
					</span>
				</p>
			</div>

			<?php
			/**
			 * Schnittstelle fuer Add-ons (Pro): eigene Felder im Cross-Selling-Tab
			 * ausgeben; Speicherung ueber die Action `wccs_product_save`. Das Pro-Add-on
			 * "Rollen-Rabatt" (Produkt-Override) haengt sich hier ein.
			 */
			do_action( 'wccs_product_panel', $post );
			// JS (select2-Init) wird als Asset geladen: assets/js/wccs-admin-product.js.
			?>
		</div>
		<?php
	}

	public function save( $post_id ) {
		// WooCommerce prüft die Produkt-Meta-Nonce, bevor dieser Hook feuert; wir
		// verifizieren sie hier zusätzlich explizit (erwartet von Plugin Check und
		// robuster gegen Direktaufrufe).
		if ( ! isset( $_POST['woocommerce_meta_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
			return;
		}

		$enabled = isset( $_POST[ WCCS_Plugin::META_ENABLED ] ) ? 'yes' : 'no';
		update_post_meta( $post_id, WCCS_Plugin::META_ENABLED, $enabled );

		$discount = isset( $_POST[ WCCS_Plugin::META_DISCOUNT ] ) ? sanitize_text_field( wp_unslash( $_POST[ WCCS_Plugin::META_DISCOUNT ] ) ) : '';
		$discount = ( '' === $discount ) ? '' : max( 0, min( 100, floatval( $discount ) ) );
		update_post_meta( $post_id, WCCS_Plugin::META_DISCOUNT, $discount );

		$qty_mode = isset( $_POST[ WCCS_Plugin::META_QTY_MODE ] ) ? sanitize_key( wp_unslash( $_POST[ WCCS_Plugin::META_QTY_MODE ] ) ) : '';
		$qty_mode = array_key_exists( $qty_mode, self::qty_limit_modes() ) ? $qty_mode : '';
		update_post_meta( $post_id, WCCS_Plugin::META_QTY_MODE, $qty_mode );

		$qty_max = isset( $_POST[ WCCS_Plugin::META_QTY_MAX ] ) ? absint( wp_unslash( $_POST[ WCCS_Plugin::META_QTY_MAX ] ) ) : 0;
		update_post_meta( $post_id, WCCS_Plugin::META_QTY_MAX, max( 1, $qty_max ) );

		$priority = isset( $_POST[ WCCS_Plugin::META_PRIORITY ] ) ? intval( wp_unslash( $_POST[ WCCS_Plugin::META_PRIORITY ] ) ) : 0;
		update_post_meta( $post_id, WCCS_Plugin::META_PRIORITY, $priority );

		$short_desc = isset( $_POST[ WCCS_Plugin::META_SHORT_DESC ] )
			? sanitize_textarea_field( wp_unslash( $_POST[ WCCS_Plugin::META_SHORT_DESC ] ) )
			: '';
		update_post_meta( $post_id, WCCS_Plugin::META_SHORT_DESC, $short_desc );

		$targets = isset( $_POST[ WCCS_Plugin::META_TARGET_CAT ] ) && is_array( $_POST[ WCCS_Plugin::META_TARGET_CAT ] )
			? array_map( 'intval', wp_unslash( $_POST[ WCCS_Plugin::META_TARGET_CAT ] ) )
			: array();
		$targets = array_values( array_unique( array_filter( $targets ) ) );
		update_post_meta( $post_id, WCCS_Plugin::META_TARGET_CAT, $targets );


		/**
		 * Schnittstelle fuer Add-ons (Pro): eigene Produkt-Meta speichern. Laeuft im
		 * WooCommerce-Produkt-Save-Kontext (Nonce/Capability bereits geprueft).
		 */
		do_action( 'wccs_product_save', $post_id );
	}
}
