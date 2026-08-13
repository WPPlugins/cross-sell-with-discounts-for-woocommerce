/* WooCommerce Cross-Sell — Add to cart via AJAX + Fragment refresh + Checkout update */
( function ( $ ) {
	'use strict';

	if ( typeof wccsData === 'undefined' ) {
		return;
	}

	// Optionaler Prefetch-Ausschluss: dynamische WooCommerce-Seiten (Warenkorb,
	// Kasse, Konto) mit rel="nofollow" markieren, damit Flatsomes „Preload pages"
	// (Speculation Rules) sie nicht vorlädt — sonst kann eine vorab geladene,
	// veraltete Warenkorb-Seite ausgeliefert werden. Läuft initial und nach jedem
	// Fragment-Refresh (Mini-Cart-Buttons werden per AJAX neu gerendert).
	if ( wccsData.excludePrefetch && wccsData.prefetchExcludePaths && wccsData.prefetchExcludePaths.length ) {
		var wccsNoPrefetchPaths = wccsData.prefetchExcludePaths;
		var wccsTagNoPrefetch = function () {
			$( 'a[href]' ).each( function () {
				var href = this.getAttribute( 'href' ) || '';
				for ( var i = 0; i < wccsNoPrefetchPaths.length; i++ ) {
					if ( href.indexOf( wccsNoPrefetchPaths[ i ] ) !== -1 ) {
						var rel = this.getAttribute( 'rel' ) || '';
						if ( rel.indexOf( 'nofollow' ) === -1 ) {
							this.setAttribute( 'rel', ( rel + ' nofollow' ).trim() );
						}
						break;
					}
				}
			} );
		};
		wccsTagNoPrefetch();
		$( document.body ).on( 'wc_fragments_refreshed added_to_cart wc_fragments_loaded', wccsTagNoPrefetch );
	}

	// +/- Handler für Menge-Selector
	$( document.body ).on( 'click', '.wccs-qty-minus, .wccs-qty-plus', function ( e ) {
		e.preventDefault();
		var $btn   = $( this );
		var $input = $btn.closest( '.wccs-quantity' ).find( '.wccs-qty-input' );
		if ( ! $input.length ) {
			return;
		}
		var current = parseInt( $input.val(), 10 );
		if ( isNaN( current ) || current < 1 ) {
			current = 1;
		}
		var max = parseInt( $input.attr( 'max' ), 10 );
		var min = parseInt( $input.attr( 'min' ), 10 );
		if ( isNaN( min ) || min < 1 ) {
			min = 1;
		}
		if ( $btn.hasClass( 'wccs-qty-plus' ) ) {
			if ( isNaN( max ) || current < max ) {
				$input.val( current + 1 ).trigger( 'change' );
			}
		} else {
			if ( current > min ) {
				$input.val( current - 1 ).trigger( 'change' );
			}
		}
	} );

	// Manuelle Eingabe validieren
	$( document.body ).on( 'change', '.wccs-qty-input', function () {
		var $input = $( this );
		var val    = parseInt( $input.val(), 10 );
		var min    = parseInt( $input.attr( 'min' ), 10 ) || 1;
		var max    = parseInt( $input.attr( 'max' ), 10 );
		if ( isNaN( val ) || val < min ) {
			val = min;
		}
		if ( ! isNaN( max ) && val > max ) {
			val = max;
		}
		$input.val( val );
	} );

	// Holt einen frischen Add-to-Cart-Nonce (ungecachter AJAX-Request). Wird
	// gebraucht, wenn der ins HTML gebackene Nonce durch Page-Cache veraltet ist.
	function refreshNonce() {
		return $.ajax( {
			type: 'POST',
			url: wccsData.ajaxUrl,
			data: { action: 'wccs_get_nonce' },
			dataType: 'json'
		} ).then( function ( res ) {
			if ( res && res.success && res.data && res.data.nonce ) {
				wccsData.nonce = res.data.nonce;
				return res.data.nonce;
			}
			return $.Deferred().reject();
		} );
	}

	// Erfolgs-Nachbereitung: Karte entfernen, Fragmente/Mini-Cart aktualisieren.
	function finishSuccess( $btn, response ) {
		var $item    = $btn.closest( '.wccs-item' );
		var $section = $item.closest( '.wccs-section' );
		var $wrap    = $item.closest( '.wccs-wrap' );

		$item.slideUp( 180, function () {
			$( this ).remove();
			if ( $section.length && $section.find( '.wccs-item' ).length === 0 ) {
				$section.remove();
			}
			if ( $wrap.length && $wrap.find( '.wccs-item' ).length === 0 ) {
				$wrap.remove();
			}
		} );

		if ( response.fragments ) {
			$.each( response.fragments, function ( key, value ) {
				$( key ).replaceWith( value );
			} );
		}

		if ( response.cart_hash && typeof sessionStorage !== 'undefined' ) {
			sessionStorage.setItem( 'wc_cart_hash', response.cart_hash );
		}

		// Mini-Cart-Widgets aktualisieren
		$( document.body ).trigger( 'wc_fragments_refreshed' );

		// added_to_cart triggern OHNE Button-Referenz — verhindert das
		// automatische Einfügen des „Warenkorb anzeigen"-Links durch WC-Core.
		$( document.body ).trigger( 'added_to_cart', [ response.fragments, response.cart_hash ] );

		// Falls WC-Core oder Flatsome trotzdem einen wc-forward-Link
		// in unsere Item-Karte injiziert hat, wegräumen.
		$( '.wccs-wrap .added_to_cart, .wccs-wrap .wc-forward' ).not( '.wccs-add-to-cart' ).remove();

		// Klassischer Checkout: Bestellübersicht aktualisieren.
		if ( $( 'form.checkout' ).length ) {
			$( document.body ).trigger( 'update_checkout' );
		}

		// Block-Checkout: der Store-API-Cart kennt unser Legacy-Add-to-Cart nicht.
		// Auflösung des Cart-Stores invalidieren → Warenkorb/Summen werden frisch
		// vom Server geladen (inkl. angewandtem Cross-Sell-Rabatt).
		if ( window.wp && wp.data && typeof wp.data.dispatch === 'function' ) {
			try {
				var wccsCartStore = wp.data.dispatch( 'wc/store/cart' );
				if ( wccsCartStore && typeof wccsCartStore.invalidateResolutionForStore === 'function' ) {
					wccsCartStore.invalidateResolutionForStore();
				}
			} catch ( e ) {}
		}
	}

	function addToCart( $btn, productId, quantity, isRetry ) {
		$.ajax( {
			type: 'POST',
			url: wccsData.ajaxUrl,
			data: {
				action: 'wccs_add_to_cart',
				nonce: wccsData.nonce,
				product_id: productId,
				quantity: quantity
			},
			dataType: 'json'
		} )
			.done( function ( response ) {
				if ( ! response ) {
					$btn.removeClass( 'loading' );
					return;
				}

				// Nonce durch Page-Cache veraltet → einmal frisch holen und wiederholen.
				if ( response.success === false && response.data && response.data.code === 'bad_nonce' && ! isRetry ) {
					refreshNonce()
						.done( function () {
							addToCart( $btn, productId, quantity, true );
						} )
						.fail( function () {
							$btn.removeClass( 'loading' );
							window.alert( wccsData.i18nError );
						} );
					return;
				}

				if ( response.success === false ) {
					$btn.removeClass( 'loading' );
					window.alert( response.data && response.data.message ? response.data.message : wccsData.i18nError );
					return;
				}

				finishSuccess( $btn, response );
				$btn.removeClass( 'loading' );
			} )
			.fail( function () {
				$btn.removeClass( 'loading' );
				window.alert( wccsData.i18nError );
			} );
	}

	$( document.body ).on( 'click', '.wccs-add-to-cart', function ( e ) {
		e.preventDefault();

		var $btn = $( this );
		if ( $btn.hasClass( 'loading' ) ) {
			return;
		}

		var productId = parseInt( $btn.data( 'product-id' ), 10 );
		if ( ! productId ) {
			return;
		}

		var $qtyInput = $btn.closest( '.wccs-item' ).find( '.wccs-qty-input' );
		var quantity  = parseInt( $qtyInput.val(), 10 );
		if ( isNaN( quantity ) || quantity < 1 ) {
			quantity = 1;
		}

		$btn.addClass( 'loading' );
		addToCart( $btn, productId, quantity, false );
	} );
} )( jQuery );
