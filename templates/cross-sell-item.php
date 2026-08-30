<?php
/**
 * Cross-sell item template.
 * Override by copying to: your-theme/cross-sell-with-discounts-for-woocommerce/cross-sell-item.php
 *
 * @var WC_Product $product
 * @var string     $context
 * @var float      $discount_pct
 * @var float      $regular
 * @var float      $discounted
 */
defined( 'ABSPATH' ) || exit;

$wccs_show_image     = (bool) WCCS_Settings::get( 'show_images' );
$wccs_link_title     = (bool) WCCS_Settings::get( 'link_title' );
$wccs_link_image     = (bool) WCCS_Settings::get( 'link_image' );
$wccs_btn_label      = trim( (string) WCCS_Settings::get( 'button_label' ) );
$wccs_btn_label      = $wccs_btn_label !== '' ? $wccs_btn_label : __( 'Add to cart', 'cross-sell-with-discounts-for-woocommerce' );
$wccs_btn_icon       = (string) WCCS_Settings::get( 'button_icon_url' );
$wccs_btn_icon_only  = (bool) WCCS_Settings::get( 'button_icon_only' ) && $wccs_btn_icon !== '';
$wccs_show_qty       = (bool) WCCS_Settings::get( 'show_quantity' );

$wccs_short_desc = get_post_meta( $product->get_id(), WCCS_Plugin::META_SHORT_DESC, true );

// Max-Menge vorab berechnen (kein Methodenaufruf im echo → sauber escapebar).
$wccs_stock_max = ( $product->managing_stock() && ! $product->backorders_allowed() ) ? (string) $product->get_stock_quantity() : '';

$wccs_item_classes = array( 'wccs-item' );
if ( ! $wccs_show_image ) {
	$wccs_item_classes[] = 'wccs-item--no-image';
}
if ( $wccs_btn_icon_only ) {
	$wccs_item_classes[] = 'wccs-item--icon-only-btn';
}
?>
<li class="<?php echo esc_attr( implode( ' ', $wccs_item_classes ) ); ?>" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
	<?php
	/**
	 * Innerhalb der Vorschlagskarte (oben). Einhängepunkt für Add-ons — z. B. der
	 * Pro-Info-Badge in der oberen rechten Ecke.
	 *
	 * @param int    $product_id
	 * @param string $context
	 * @param float  $discount_pct
	 */
	do_action( 'wccs_item_badge', $product->get_id(), $context, $discount_pct );
	?>
	<?php if ( $wccs_show_image ) : ?>
		<?php if ( $wccs_link_image ) : ?>
			<a href="<?php echo esc_url( $product->get_permalink() ); ?>" class="wccs-item-image" aria-label="<?php echo esc_attr( $product->get_name() ); ?>">
		<?php else : ?>
			<div class="wccs-item-image wccs-item-image--plain">
		<?php endif; ?>
			<?php echo wp_kses_post( $product->get_image( 'woocommerce_thumbnail' ) ); ?>
			<?php if ( $discount_pct > 0 ) : ?>
				<span class="wccs-badge">-<?php echo esc_html( intval( $discount_pct ) === (int) $discount_pct ? intval( $discount_pct ) : $discount_pct ); ?>%</span>
			<?php endif; ?>
		<?php if ( $wccs_link_image ) : ?></a><?php else : ?></div><?php endif; ?>
	<?php elseif ( $discount_pct > 0 ) : ?>
		<span class="wccs-badge wccs-badge--floating">-<?php echo esc_html( intval( $discount_pct ) === (int) $discount_pct ? intval( $discount_pct ) : $discount_pct ); ?>%</span>
	<?php endif; ?>

	<div class="wccs-item-body">
		<?php if ( $wccs_link_title ) : ?>
			<a class="wccs-item-title" href="<?php echo esc_url( $product->get_permalink() ); ?>">
				<?php echo esc_html( $product->get_name() ); ?>
			</a>
		<?php else : ?>
			<span class="wccs-item-title wccs-item-title--plain">
				<?php echo esc_html( $product->get_name() ); ?>
			</span>
		<?php endif; ?>

		<?php if ( ! empty( $wccs_short_desc ) ) : ?>
			<div class="wccs-item-desc"><?php echo esc_html( $wccs_short_desc ); ?></div>
		<?php endif; ?>

		<div class="wccs-item-price">
			<?php if ( $discount_pct > 0 && $discounted < $regular ) : ?>
				<del><?php echo wp_kses_post( wc_price( $regular ) ); ?></del>
				<ins><?php echo wp_kses_post( wc_price( $discounted ) ); ?></ins>
			<?php else : ?>
				<?php echo wp_kses_post( wc_price( $regular ) ); ?>
			<?php endif; ?>
		</div>
	</div>

	<div class="wccs-actions">
		<?php if ( $wccs_show_qty ) : ?>
		<div class="wccs-quantity">
			<input type="button" value="-" class="wccs-qty-minus" tabindex="-1" aria-label="<?php esc_attr_e( 'Decrease quantity', 'cross-sell-with-discounts-for-woocommerce' ); ?>" />
			<input type="number"
				   class="wccs-qty-input"
				   step="1"
				   min="1"
				   max="<?php echo esc_attr( $wccs_stock_max ); ?>"
				   value="1"
				   size="4"
				   inputmode="numeric"
				   aria-label="<?php esc_attr_e( 'Quantity', 'cross-sell-with-discounts-for-woocommerce' ); ?>" />
			<input type="button" value="+" class="wccs-qty-plus" tabindex="-1" aria-label="<?php esc_attr_e( 'Increase quantity', 'cross-sell-with-discounts-for-woocommerce' ); ?>" />
		</div>
		<?php endif; ?>

		<button type="button"
				class="button wccs-add-to-cart<?php echo $wccs_btn_icon_only ? esc_attr( ' wccs-add-to-cart--icon-only' ) : ''; ?>"
				data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
				aria-label="<?php echo esc_attr( $wccs_btn_label ); ?>">
			<?php if ( $wccs_btn_icon !== '' ) : ?>
				<img class="wccs-btn-icon" src="<?php echo esc_url( $wccs_btn_icon ); ?>" alt="" />
			<?php endif; ?>
			<?php if ( ! $wccs_btn_icon_only ) : ?>
				<span class="wccs-btn-label"><?php echo esc_html( $wccs_btn_label ); ?></span>
			<?php endif; ?>
		</button>
	</div>
</li>
