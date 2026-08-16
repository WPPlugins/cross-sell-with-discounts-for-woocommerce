<?php
defined( 'ABSPATH' ) || exit;

class WCCS_Category_Settings {

	public function __construct() {
		add_action( 'product_cat_add_form_fields', array( $this, 'add_fields' ) );
		add_action( 'product_cat_edit_form_fields', array( $this, 'edit_fields' ), 10, 2 );
		add_action( 'created_product_cat', array( $this, 'save' ) );
		add_action( 'edited_product_cat', array( $this, 'save' ) );
	}

	public function add_fields() {
		?>
		<?php wp_nonce_field( 'wccs_save_cat', 'wccs_cat_nonce' ); ?>
		<div class="form-field">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( WCCS_Plugin::TERM_META_ENABLED ); ?>" value="1" />
				<?php esc_html_e( 'Enable cross-selling for this category', 'cross-sell-with-discounts-for-woocommerce' ); ?>
			</label>
		</div>
		<div class="form-field">
			<label for="<?php echo esc_attr( WCCS_Plugin::TERM_META_MAX ); ?>">
				<?php esc_html_e( 'Max. suggestions', 'cross-sell-with-discounts-for-woocommerce' ); ?>
			</label>
			<input type="number" name="<?php echo esc_attr( WCCS_Plugin::TERM_META_MAX ); ?>" id="<?php echo esc_attr( WCCS_Plugin::TERM_META_MAX ); ?>" value="3" min="1" max="20" />
		</div>
		<?php
	}

	public function edit_fields( $term ) {
		$enabled = get_term_meta( $term->term_id, WCCS_Plugin::TERM_META_ENABLED, true );
		$max     = get_term_meta( $term->term_id, WCCS_Plugin::TERM_META_MAX, true );
		$max     = $max ? intval( $max ) : 3;
		?>
		<?php wp_nonce_field( 'wccs_save_cat', 'wccs_cat_nonce' ); ?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Cross-Selling', 'cross-sell-with-discounts-for-woocommerce' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( WCCS_Plugin::TERM_META_ENABLED ); ?>" value="1" <?php checked( $enabled, '1' ); ?> />
					<?php esc_html_e( 'Enable for this category', 'cross-sell-with-discounts-for-woocommerce' ); ?>
				</label>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="<?php echo esc_attr( WCCS_Plugin::TERM_META_MAX ); ?>"><?php esc_html_e( 'Max. suggestions', 'cross-sell-with-discounts-for-woocommerce' ); ?></label></th>
			<td>
				<input type="number" name="<?php echo esc_attr( WCCS_Plugin::TERM_META_MAX ); ?>" id="<?php echo esc_attr( WCCS_Plugin::TERM_META_MAX ); ?>" value="<?php echo esc_attr( $max ); ?>" min="1" max="20" />
				<p class="description"><?php esc_html_e( 'Between 1 and 20.', 'cross-sell-with-discounts-for-woocommerce' ); ?></p>
			</td>
		</tr>
		<?php
	}

	public function save( $term_id ) {
		// Nur speichern, wenn UNSER Kategorie-Formular abgeschickt wurde. Ohne diese
		// Prüfung würde jedes andere Term-Update (programmatisch, Import, WooFood,
		// REST) mangels POST-Feldern unsere Cross-Sell-Meta stillschweigend leeren.
		// Der Nonce dient zugleich als CSRF-Schutz.
		if ( ! isset( $_POST['wccs_cat_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wccs_cat_nonce'] ) ), 'wccs_save_cat' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}

		$enabled = ! empty( $_POST[ WCCS_Plugin::TERM_META_ENABLED ] ) ? '1' : '0';
		update_term_meta( $term_id, WCCS_Plugin::TERM_META_ENABLED, $enabled );

		$max = isset( $_POST[ WCCS_Plugin::TERM_META_MAX ] ) ? intval( wp_unslash( $_POST[ WCCS_Plugin::TERM_META_MAX ] ) ) : 3;
		$max = max( 1, min( 20, $max ) );
		update_term_meta( $term_id, WCCS_Plugin::TERM_META_MAX, $max );
	}
}
