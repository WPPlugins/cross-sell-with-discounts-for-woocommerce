/* Cross-Sell with Discounts — settings page: media picker + display-rule sync. */
( function ( $ ) {
	$( function () {
		var l10n = window.wccsSettings || {};

		// Button color picker (optional background color).
		if ( $.fn.wpColorPicker ) {
			$( '.wccs-color-field' ).wpColorPicker();
		}

		// Button icon media picker.
		var frame;
		$( '.wccs-choose-icon' ).on( 'click', function ( e ) {
			e.preventDefault();
			if ( frame ) {
				frame.open();
				return;
			}
			frame = wp.media( {
				title: l10n.chooseIcon || '',
				button: { text: l10n.apply || '' },
				library: { type: 'image' },
				multiple: false
			} );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				$( '#wccs_button_icon_url' ).val( att.url );
				$( '.wccs-icon-preview' ).attr( 'src', att.url ).removeClass( 'wccs-hidden' );
				$( '.wccs-remove-icon' ).removeClass( 'wccs-hidden' );
			} );
			frame.open();
		} );
		$( '.wccs-remove-icon' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '#wccs_button_icon_url' ).val( '' );
			$( '.wccs-icon-preview' ).addClass( 'wccs-hidden' );
			$( this ).addClass( 'wccs-hidden' );
		} );

		// Per-page "limit" sub-option is only usable while the page display is on.
		// When off, disable it (value is preserved, just not submitted).
		function wccsSyncHide( displayId, hideId ) {
			var on = $( displayId ).is( ':checked' );
			$( hideId ).prop( 'disabled', ! on ).closest( 'label' ).css( 'opacity', on ? '' : '0.5' );
		}
		function wccsBindHide( displayId, hideId ) {
			$( displayId ).on( 'change', function () {
				wccsSyncHide( displayId, hideId );
			} );
			wccsSyncHide( displayId, hideId );
		}
		wccsBindHide( '#wccs_display_cart', '#wccs_hide_cart_after_first' );
		wccsBindHide( '#wccs_display_checkout', '#wccs_hide_checkout_after_first' );

		// Slider sub-options are only relevant for the Slider layout; the bullet-style
		// row additionally only when the chosen control shows bullets.
		function wccsSyncLayout() {
			var layout   = $( '#wccs_card_layout' ).val();
			var isSlider = 'slider' === layout;
			var isGrid   = 'grid' === layout;
			var control  = $( '#wccs_slider_control' ).val();
			var hasBullets = ( 'bullets' === control || 'both' === control );
			// „Overlay style" gilt nur fürs 3:4-Format; die Panel-Felder nur zusätzlich
			// bei Overlay „Solid bar".
			var is34     = isGrid && '3:4' === $( '#wccs_grid_image_ratio' ).val();
			var isPanel  = is34 && 'panel' === $( '#wccs_grid_overlay_style' ).val();
			$( '.wccs-slider-opt' ).toggle( isSlider );
			$( '.wccs-bullet-opt' ).toggle( isSlider && hasBullets );
			$( '.wccs-grid-opt' ).toggle( isGrid );
			$( '.wccs-ratio34-opt' ).toggle( is34 );
			$( '.wccs-panel-opt' ).toggle( isPanel );
		}
		$( '#wccs_card_layout, #wccs_slider_control, #wccs_grid_overlay_style, #wccs_grid_image_ratio' ).on( 'change', wccsSyncLayout );
		wccsSyncLayout();

		// Border width + color only matter when a border type is chosen.
		function wccsSyncBorder() {
			$( '.wccs-border-opt' ).toggle( 'none' !== $( '#wccs_card_border' ).val() );
		}
		$( '#wccs_card_border' ).on( 'change', wccsSyncBorder );
		wccsSyncBorder();

		// Shadow color only matters when at least one shadow level is chosen.
		function wccsSyncShadow() {
			var any = $( '.wccs-shadow-select' ).filter( function () {
				return 'none' !== $( this ).val();
			} ).length > 0;
			$( '.wccs-shadow-opt' ).toggle( any );
		}
		$( '.wccs-shadow-select' ).on( 'change', wccsSyncShadow );
		wccsSyncShadow();
	} );
} )( jQuery );
