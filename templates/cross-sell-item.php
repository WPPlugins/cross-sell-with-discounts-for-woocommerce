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
 * @var int|null   $discount_qty_limit Max. rabattierte Stückzahl (null = unbegrenzt).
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

// Produkte, die vor dem Warenkorb eine Auswahl brauchen (variabel, gruppiert,
// extern) lassen sich nicht per Ein-Klick / AJAX hinzufügen — WooCommerce
// braucht dafür eine variation_id + Attribute. Für diese zeigen wir statt des
// „In den Warenkorb"-Buttons einen „Optionen wählen"-Link zur Produktseite.
// Erkennung wie im WooCommerce-Shop-Loop: direkt kaufbar nur, wenn purchasable,
// auf Lager UND AJAX-Add unterstützt (einfache Produkte inkl. WooFood-Extras).
$wccs_needs_options = ! ( $product->is_purchasable() && $product->is_in_stock() && $product->supports( 'ajax_add_to_cart' ) );

// OrderFood-Adapter: Produkte mit Add-on-Auswahl (auch einfache) bekommen ebenfalls
// den „Wähle Option"-Link, statt ohne Auswahl hinzugefügt zu werden.
$wccs_addons = WCCS_Plugin::has_addon_choice( $product );

// Eigener Standard-Button-Text (EN „Choose option" / DE „Wähle Option"), bzw. der
// im Admin gesetzte eigene Text für variable Produkte, falls hinterlegt.
$wccs_var_label     = trim( (string) WCCS_Settings::get( 'button_label_variable' ) );
$wccs_choose_default = '' !== $wccs_var_label
	? $wccs_var_label
	: _x( 'Choose option', 'variable product add-to-cart button', 'cross-sell-with-discounts-for-woocommerce' );
if ( $product->is_type( 'variable' ) || $wccs_addons ) {
	$wccs_select_label = $wccs_choose_default;
} else {
	// Gruppiert/extern: WooCommerces passender, lokalisierter Text (z. B. „View products").
	$wccs_select_label = trim( (string) $product->add_to_cart_text() );
	if ( '' === $wccs_select_label ) {
		$wccs_select_label = $wccs_choose_default;
	}
}

// Preis-HTML für auswahlpflichtige Produkte. Bei variablen Produkten den
// niedrigsten Variantenpreis mit vorangestelltem „ab" (WooCommerces eigener,
// lokalisierter From-Text) — nicht nur die günstigste Variante ohne Hinweis.
// Bei gruppierten/externen Produkten der WooCommerce-Standard-Preis-HTML.
$wccs_options_price_html = '';
if ( $wccs_needs_options ) {
	if ( $product->is_type( 'variable' ) ) {
		$wccs_var_prices = $product->get_variation_prices( true );
		$wccs_min_price  = ! empty( $wccs_var_prices['price'] ) ? min( $wccs_var_prices['price'] ) : '';
		$wccs_max_price  = ! empty( $wccs_var_prices['price'] ) ? max( $wccs_var_prices['price'] ) : '';
		if ( '' !== $wccs_min_price && $wccs_min_price !== $wccs_max_price ) {
			// Preise unterscheiden sich → eigener, übersetzbarer Präfix
			// (EN „from" / DE „ab") + niedrigster Preis.
			$wccs_options_price_html = '<span class="wccs-price-from">'
				. esc_html_x( 'from', 'variable product price prefix', 'cross-sell-with-discounts-for-woocommerce' )
				. '</span> ' . wc_price( $wccs_min_price );
		} elseif ( '' !== $wccs_min_price ) {
			// Alle Varianten gleich teuer → nur der Preis, kein „ab".
			$wccs_options_price_html = wc_price( $wccs_min_price );
		} else {
			$wccs_options_price_html = $product->get_price_html();
		}
	} else {
		$wccs_options_price_html = $product->get_price_html();
	}
}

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
			<?php
			// Mini-Cart-Drawer-Thumbnails sind beim Öffnen sofort sichtbar → kein Lazy-Loading.
			// Ohne loading="eager" + decoding="sync" flackern die Bilder beim zweiten
			// Fragment-Refresh des Warenkorbs (WooCommerce bzw. Theme/Fremd-Plugins rendern
			// den Mini-Cart nach dem Add ein zweites Mal neu; re-eingefügte Lazy-Bilder
			// bleiben dabei einen Frame leer und „blinken"). wp_kses_post entfernt das
			// decoding-Attribut, daher die post-Allowlist gezielt um `decoding` erweitern.
			// Protokoll `data` erlauben: Lazy-Load-Themes (z. B. Flatsome) setzen als src
			// einen data:image/svg-Platzhalter. Ohne `data` macht wp_kses daraus eine
			// relative URL (404), und bearbeitet das Theme den Seiteninhalt noch einmal
			// (Warenkorb-Seite), überschreibt es dabei das echte Bild in data-src.
			// Lazy-Load-Plugins/Themes ausnehmen (skip-lazy: gängige Konvention, ux-skip-lazy:
			// Flatsome-Adapter): Die Bilder sollen sofort laden, und nach einem Neuaufbau der
			// Warenkorb-Tabelle aktiviert Flatsome neu eingesetzte Lazy-Bilder nicht → grau.
			$wccs_img_class = 'attachment-woocommerce_thumbnail size-woocommerce_thumbnail skip-lazy' . ( WCCS_Plugin::is_flatsome() ? ' ux-skip-lazy' : '' );
			$wccs_img_allowed = wp_kses_allowed_html( 'post' );
			if ( isset( $wccs_img_allowed['img'] ) ) {
				$wccs_img_allowed['img']['decoding'] = true;
			}
			echo wp_kses(
				$product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'eager', 'decoding' => 'sync', 'class' => $wccs_img_class ) ),
				$wccs_img_allowed,
				array_merge( wp_allowed_protocols(), array( 'data' ) )
			);
			?>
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
			<?php if ( $wccs_needs_options ) : ?>
				<?php // Variable/gruppierte Produkte haben keinen Einzelpreis — „ab {niedrigster Preis}" statt eines irreführenden „0,00 €". ?>
				<?php echo wp_kses_post( $wccs_options_price_html ); ?>
			<?php elseif ( $discount_pct > 0 && $discounted < $regular ) : ?>
				<del><?php echo wp_kses_post( wc_price( $regular ) ); ?></del>
				<ins><?php echo wp_kses_post( wc_price( $discounted ) ); ?></ins>
				<?php if ( isset( $discount_qty_limit ) && null !== $discount_qty_limit && $discount_qty_limit > 0 ) : ?>
					<span class="wccs-qty-note">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: maximum number of items that get the cross-sell discount. */
								_n( 'Discount on up to %d item', 'Discount on up to %d items', $discount_qty_limit, 'cross-sell-with-discounts-for-woocommerce' ),
								$discount_qty_limit
							)
						);
						?>
					</span>
				<?php endif; ?>
			<?php else : ?>
				<?php echo wp_kses_post( wc_price( $regular ) ); ?>
			<?php endif; ?>
		</div>
	</div>

	<div class="wccs-actions">
		<?php if ( $wccs_needs_options || $wccs_addons ) : ?>
		<?php
		// Variable/gruppierte/externe Produkte und Produkte mit Add-on-Auswahl: Link zur Produktseite zur
		// Varianten-/Optionsauswahl (kein Ein-Klick-Hinzufügen möglich). Add-on-Produkte tragen data-wccs-addons,
		// damit Add-ons (Pro) sie von Varianten unterscheiden.
		$wccs_link_attrs = $wccs_addons ? array( 'data-wccs-addons' => '1' ) : array();
		/**
		 * Zusätzliche Attribute für den „Wähle Option"-Link einer Vorschlagskarte
		 * (z. B. data-orderfood-product, damit OrderFood sein Produktfenster öffnet).
		 *
		 * @param array      $wccs_link_attrs Name => Wert.
		 * @param WC_Product $product
		 */
		$wccs_link_attrs = (array) apply_filters( 'wccs_select_options_attrs', $wccs_link_attrs, $product );
		?>
		<a class="button wccs-add-to-cart wccs-select-options"
		   href="<?php echo esc_url( $product->get_permalink() ); ?>"<?php foreach ( $wccs_link_attrs as $wccs_attr => $wccs_val ) : ?> <?php echo esc_attr( preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $wccs_attr ) ) ); ?>="<?php echo esc_attr( $wccs_val ); ?>"<?php endforeach; ?>>
			<?php if ( $wccs_btn_icon !== '' ) : ?>
				<img class="wccs-btn-icon" src="<?php echo esc_url( $wccs_btn_icon ); ?>" alt="" />
			<?php endif; ?>
			<span class="wccs-btn-label"><?php echo esc_html( $wccs_select_label ); ?></span>
		</a>
		<?php else : ?>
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
		<?php endif; ?>
	</div>
</li>
