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

	// Hinzugefügte Karte entfernen (leere Sektion/Wrapper mit) und den Slider neu aufbauen.
	function removeItem( $item ) {
		var $section = $item.closest( '.wccs-section' );
		var $wrap    = $item.closest( '.wccs-wrap' );
		var slider   = $item.closest( '.wccs-slider' )[ 0 ]; // vor dem Entfernen erfassen

		$item.slideUp( 180, function () {
			$( this ).remove();
			if ( $section.length && $section.find( '.wccs-item' ).length === 0 ) {
				$section.remove();
			}
			if ( $wrap.length && $wrap.find( '.wccs-item' ).length === 0 ) {
				$wrap.remove();
			}
			// Slider neu aufbauen: Bullet-Anzahl + „letzte Karte volle Breite". Im
			// Checkout bleibt das Slider-DOM bestehen (Init-Guard würde sonst greifen);
			// auf der Warenkorbseite wird der Slider per Fragment ersetzt → nicht mehr im
			// DOM → übersprungen (die neue Instanz initialisiert sich selbst).
			if ( slider && typeof slider.__wccsRebuild === 'function' && document.body.contains( slider ) ) {
				slider.__wccsRebuild();
			}
		} );
	}

	// Nach jedem Hinzufügen: Bestellübersicht im klassischen Checkout und den
	// Block-Warenkorb aktualisieren.
	function refreshCheckout() {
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

	// Erfolgs-Nachbereitung: Karte entfernen, Fragmente/Mini-Cart aktualisieren.
	function finishSuccess( $btn, response ) {
		removeItem( $btn.closest( '.wccs-item' ) );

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

		refreshCheckout();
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
		// Auswahlpflichtige Produkte (variabel/gruppiert/extern) rendern statt des
		// AJAX-Buttons einen echten Link zur Produktseite. Der teilt sich die
		// .wccs-add-to-cart-Klasse (fürs Styling), darf aber NICHT abgefangen
		// werden — normale Navigation zur Produktseite zulassen. Ebenso Karten mit
		// OrderFood-Add-ons: deren Link öffnet OrderFoods Produktfenster.
		if ( $( this ).is( '.wccs-select-options, .wccs-open-window' ) ) {
			return;
		}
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

	// OrderFood-Produktfenster (Karten mit Add-ons, .wccs-open-window): OrderFood
	// öffnet das Fenster selbst über [data-orderfood-product] und legt das Produkt in
	// den Warenkorb. Es meldet das mit adding_to_cart (Formulardaten inkl. product_id)
	// und danach added_to_cart/removed_from_cart mit den Fragmenten und seinem
	// Fenster-Button. Kommt beides für das Produkt dieser Karte, wie beim eigenen
	// Hinzufügen nachbereiten (Fragmente hat OrderFood schon eingesetzt).
	var wccsWindowItem = null, wccsWindowAdding = false;
	$( document.body ).on( 'click', '.wccs-open-window', function () {
		wccsWindowItem   = $( this ).closest( '.wccs-item' );
		wccsWindowAdding = false;
	} );
	$( document.body ).on( 'adding_to_cart', function ( e, $button, data ) {
		var pid = 0;
		$.each( Array.isArray( data ) ? data : [], function ( i, field ) {
			if ( field && 'product_id' === field.name ) {
				pid = parseInt( field.value, 10 );
			}
		} );
		wccsWindowAdding = !! ( wccsWindowItem && pid && pid === parseInt( wccsWindowItem.data( 'product-id' ), 10 ) );
	} );
	$( document.body ).on( 'added_to_cart removed_from_cart', function ( e, fragments, hash, $button ) {
		// Nur die Erfolgsmeldung aus dem Fenster zählt (eine Mini-Cart-Entfernung kommt ohne Button).
		if ( ! wccsWindowAdding || ! $button || ! $( $button ).closest( '#orderfood-product-window' ).length ) {
			return;
		}
		var $item = wccsWindowItem;
		wccsWindowAdding = false;
		wccsWindowItem   = null;
		removeItem( $item );
		refreshCheckout();
		// Klassische Warenkorb-Seite: WooCommerce lädt die Tabelle bei added_to_cart
		// selbst neu. Meldet OrderFood removed_from_cart (Einstellung „Mini-Warenkorb
		// öffnen" aus), den Neuaufbau hier anstoßen.
		if ( 'added_to_cart' !== e.type && $( '.woocommerce-cart-form' ).length ) {
			$( document.body ).trigger( 'wc_update_cart' );
		}
	} );

	/* ---------------------------------------------------------------------
	 * Slider-Layout (card_layout = slider)
	 * Horizontale, wisch-/ziehbare Karten-Reihe. Steuerung optional per
	 * Pfeilen (seitliche Kreise) und/oder Bullets (Punkte darunter). Wisch/
	 * Drag funktioniert immer. Wird initial und nach jedem Mini-Cart-Fragment-
	 * Refresh neu aufgesetzt (der Mini-Cart wird per AJAX komplett neu gerendert).
	 * ------------------------------------------------------------------- */
	function wccsScrollLeftFor( track, item ) {
		return item.getBoundingClientRect().left - track.getBoundingClientRect().left + track.scrollLeft;
	}

	function wccsInitSlider( slider ) {
		if ( slider.getAttribute( 'data-wccs-slider-init' ) === '1' ) {
			return;
		}
		slider.setAttribute( 'data-wccs-slider-init', '1' );

		var track = slider.querySelector( '.wccs-items' );
		if ( ! track ) {
			return;
		}
		var items   = track.querySelectorAll( '.wccs-item' );
		var prevBtn = slider.querySelector( '.wccs-slider-prev' );
		var nextBtn = slider.querySelector( '.wccs-slider-next' );
		var bulletsBox = slider.nextElementSibling && slider.nextElementSibling.classList.contains( 'wccs-slider-bullets' )
			? slider.nextElementSibling
			: null;

		// Schrittweite = Abstand der ersten beiden Karten (inkl. Gap); Fallback: Kartenbreite.
		function stepWidth() {
			if ( items.length > 1 ) {
				return Math.round( items[ 1 ].getBoundingClientRect().left - items[ 0 ].getBoundingClientRect().left );
			}
			return items.length ? Math.round( items[ 0 ].getBoundingClientRect().width ) : track.clientWidth;
		}

		function isScrollable() {
			return track.scrollWidth - track.clientWidth > 2;
		}

		var bullets = [];

		// (Neu-)Aufbau des vom Karten-Bestand abhängigen Zustands: aktuelle Karten lesen,
		// Bullets erzeugen (ein Punkt pro Karte) und „nur noch eine Karte" auf volle Breite.
		// Idempotent — läuft bei Init UND nach dem Entfernen einer Karte erneut (Checkout:
		// das Slider-DOM bleibt bestehen, siehe finishSuccess). Bullets bewusst NICHT an
		// isScrollable() koppeln (Mini-Cart oft Breite 0 beim Init) — Sichtbarkeit macht
		// updateControls().
		function rebuild() {
			items = track.querySelectorAll( '.wccs-item' );

			bullets = [];
			if ( bulletsBox ) {
				bulletsBox.innerHTML = '';
				if ( items.length > 1 ) {
					for ( var b = 0; b < items.length; b++ ) {
						var dot = document.createElement( 'button' );
						dot.type = 'button';
						dot.className = 'wccs-bullet' + ( b === 0 ? ' is-active' : '' );
						dot.setAttribute( 'aria-label', String( b + 1 ) );
						( function ( idx ) {
							dot.addEventListener( 'click', function () {
								track.scrollTo( { left: wccsScrollLeftFor( track, items[ idx ] ), behavior: 'smooth' } );
							} );
						} )( b );
						bulletsBox.appendChild( dot );
						bullets.push( dot );
					}
				}
			}

			// Nur noch eine Karte übrig → auf volle Breite (dezente Animation via doppeltes rAF).
			if ( items.length === 1 ) {
				window.requestAnimationFrame( function () {
					window.requestAnimationFrame( function () {
						track.classList.add( 'wccs-single' );
					} );
				} );
			} else {
				track.classList.remove( 'wccs-single' );
			}

			updateControls();
		}
		slider.__wccsRebuild = rebuild;

		function activeIndex() {
			var step = stepWidth() || 1;
			var idx  = Math.round( track.scrollLeft / step );
			if ( idx < 0 ) { idx = 0; }
			if ( idx > items.length - 1 ) { idx = items.length - 1; }
			return idx;
		}

		function updateControls() {
			// clientWidth 0 = Container (noch) versteckt → Zustand nicht neu bewerten,
			// sonst würden Bullets/Pfeile fälschlich als „nicht scrollbar" ausgeblendet.
			// Beim Öffnen feuert der ResizeObserver und ruft updateControls erneut.
			if ( track.clientWidth === 0 ) {
				return;
			}
			var scrollable = isScrollable();
			if ( bulletsBox ) {
				bulletsBox.style.display = ( scrollable && bullets.length ) ? '' : 'none';
			}
			if ( prevBtn ) {
				prevBtn.classList.toggle( 'is-disabled', ! scrollable || track.scrollLeft <= 2 );
			}
			if ( nextBtn ) {
				nextBtn.classList.toggle( 'is-disabled', ! scrollable || track.scrollLeft >= ( track.scrollWidth - track.clientWidth - 2 ) );
			}
			if ( bullets.length ) {
				var active = activeIndex();
				for ( var i = 0; i < bullets.length; i++ ) {
					bullets[ i ].classList.toggle( 'is-active', i === active );
				}
			}
		}

		if ( prevBtn ) {
			prevBtn.addEventListener( 'click', function () {
				track.scrollBy( { left: -stepWidth(), behavior: 'smooth' } );
			} );
		}
		if ( nextBtn ) {
			nextBtn.addEventListener( 'click', function () {
				track.scrollBy( { left: stepWidth(), behavior: 'smooth' } );
			} );
		}

		// Scroll-Sync (throttled per rAF).
		var ticking = false;
		track.addEventListener( 'scroll', function () {
			if ( ticking ) { return; }
			ticking = true;
			window.requestAnimationFrame( function () {
				updateControls();
				ticking = false;
			} );
		}, { passive: true } );

		// Drag-to-scroll via Pointer Events, NUR für die Maus. Finger und Stift scrollen
		// die Reihe nativ (overflow-x), und der Browser unterdrückt nach einem Wischen
		// selbst den Klick. Liefe die Logik auch bei Touch, würde ein Wischen (oder ein
		// leicht verwackelter Tipp > 4 px) die Klick-Sperre scharf schalten, ohne dass
		// ein Klick folgt → der nächste Tipp auf „Hinzufügen" würde verschluckt.
		// Bewegung > Schwelle unterdrückt den darauffolgenden Klick (sonst würde ein
		// Zieh-Ende einen Link/Button auslösen).
		var dragging = false, moved = false, startX = 0, startScroll = 0;
		track.addEventListener( 'pointerdown', function ( e ) {
			if ( 'mouse' !== e.pointerType || 0 !== e.button ) { return; }
			dragging = true;
			moved = false;
			startX = e.clientX;
			startScroll = track.scrollLeft;
		} );
		track.addEventListener( 'pointermove', function ( e ) {
			if ( ! dragging ) { return; }
			var dx = e.clientX - startX;
			if ( Math.abs( dx ) > 4 ) {
				if ( ! moved ) {
					moved = true;
					track.classList.add( 'wccs-dragging' );
					if ( track.setPointerCapture ) {
						try { track.setPointerCapture( e.pointerId ); } catch ( err ) {}
					}
				}
				track.scrollLeft = startScroll - dx;
			}
		} );
		function endDrag() {
			if ( ! dragging ) { return; }
			dragging = false;
			if ( moved ) {
				// Klick nach echtem Drag unterdrücken — nur den unmittelbar folgenden
				// (er kommt im selben Event-Durchlauf wie pointerup). Endet der Drag ohne
				// Klick (Maus verlässt die Reihe), löst sich die Sperre gleich wieder,
				// statt den nächsten echten Klick zu schlucken.
				var kill = function ( ev ) {
					ev.preventDefault();
					ev.stopPropagation();
				};
				track.addEventListener( 'click', kill, true );
				window.setTimeout( function () {
					track.removeEventListener( 'click', kill, true );
				}, 0 );
			}
			track.classList.remove( 'wccs-dragging' );
		}
		track.addEventListener( 'pointerup', endDrag );
		track.addEventListener( 'pointercancel', endDrag );
		track.addEventListener( 'pointerleave', endDrag );
		// Natives Bild-/Link-Ziehen (Geisterbild) unterbinden: es würde das Drag-to-
		// scroll per pointercancel abbrechen, der Slider bliebe stehen und das
		// Produktbild „wanderte" mit dem Mauszeiger mit.
		track.addEventListener( 'dragstart', function ( e ) {
			e.preventDefault();
		} );
		// Ebenso keine Textmarkierung, solange gezogen wird (startet sonst schon vor
		// der 4-px-Schwelle). Eingabefelder (Menge) bleiben markierbar.
		track.addEventListener( 'selectstart', function ( e ) {
			var el = 3 === e.target.nodeType ? e.target.parentNode : e.target;
			if ( dragging && ! ( el && el.closest && el.closest( 'input, textarea' ) ) ) {
				e.preventDefault();
			}
		} );

		// Der Mini-Cart wird oft versteckt (Breite 0) initialisiert und erst beim
		// Öffnen sichtbar. Ein ResizeObserver auf dem Track feuert bei 0→Breite (und
		// bei Fensteränderung) → dann Zustand (Bullet-Sichtbarkeit/aktiv, Pfeile) neu
		// berechnen. So erscheinen Bullets zuverlässig, auch nach Reload.
		if ( typeof window.ResizeObserver === 'function' ) {
			var ro = new window.ResizeObserver( function () {
				window.requestAnimationFrame( updateControls );
			} );
			ro.observe( track );
		}

		// Erst-Aufbau (Bullets, Voll-Breite, Controls). rebuild() ist idempotent und läuft
		// nach dem Entfernen einer Karte erneut (finishSuccess) — dann stimmen Bullet-Anzahl
		// und „letzte Karte volle Breite" auch im Checkout, wo das DOM bestehen bleibt.
		rebuild();
	}

	function wccsInitSliders() {
		var sliders = document.querySelectorAll( '.wccs-layout-slider .wccs-slider' );
		for ( var i = 0; i < sliders.length; i++ ) {
			wccsInitSlider( sliders[ i ] );
		}
	}

	$( wccsInitSliders );

	/* ---------------------------------------------------------------------
	 * Grid-Layout (card_layout = grid)
	 * Ein reines CSS-auto-fit-Grid kollabiert in Containern mit „unbestimmter"
	 * Breite (manche Theme-Mini-Cart-Dropdowns) auf 1 Spalte. Deshalb misst JS die
	 * verfügbare Breite und entscheidet die Spaltenzahl selbst:
	 *   - passen >= 2 Karten -> Klassen .wccs-grid-on + .wccs-grid-cols-N (Kacheln)
	 *   - sonst -> keine Klasse -> horizontale „stacked"-Karten (sicherer Fallback)
	 * Neu berechnet bei Größenänderung (ResizeObserver) und nach Fragment-Refresh.
	 * ------------------------------------------------------------------- */
	var WCCS_GRID_GAP = 10;
	var WCCS_GRID_MIN = 128; // Mindest-Kachelbreite für eine weitere Spalte.

	function wccsLayoutGrid( wrap ) {
		var maxCols = parseInt( getComputedStyle( wrap ).getPropertyValue( '--wccs-cols' ), 10 );
		if ( ! ( maxCols >= 2 ) ) { maxCols = 2; }
		if ( maxCols > 4 ) { maxCols = 4; }
		// wrap ist per CSS auf 100% gestreckt und hat keinen horizontalen Innenabstand
		// → clientWidth = tatsächlich verfügbare Breite (0, solange versteckt).
		var avail = wrap.clientWidth;
		var n = Math.floor( ( avail + WCCS_GRID_GAP ) / ( WCCS_GRID_MIN + WCCS_GRID_GAP ) );
		if ( n < 1 ) { n = 1; }
		if ( n > maxCols ) { n = maxCols; }

		// Nur bei echter Änderung umschalten (verhindert ResizeObserver-Schleifen).
		if ( wrap.__wccsGridN === n ) { return; }
		wrap.__wccsGridN = n;

		wrap.classList.remove( 'wccs-grid-on', 'wccs-grid-cols-2', 'wccs-grid-cols-3', 'wccs-grid-cols-4' );
		if ( n >= 2 ) {
			wrap.classList.add( 'wccs-grid-on', 'wccs-grid-cols-' + n );
		}

		if ( ! wrap.__wccsGridRO && typeof window.ResizeObserver === 'function' ) {
			var ticking = false;
			wrap.__wccsGridRO = new window.ResizeObserver( function () {
				if ( ticking ) { return; }
				ticking = true;
				window.requestAnimationFrame( function () {
					ticking = false;
					wccsLayoutGrid( wrap );
				} );
			} );
			wrap.__wccsGridRO.observe( wrap );
		}
	}

	function wccsInitGrids() {
		var grids = document.querySelectorAll( '.wccs-layout-grid' );
		for ( var i = 0; i < grids.length; i++ ) {
			wccsLayoutGrid( grids[ i ] );
		}
	}

	$( wccsInitGrids );

	$( document.body ).on( 'wc_fragments_refreshed added_to_cart wc_fragments_loaded updated_wc_div updated_checkout', function () {
		// Der Mini-Cart/Checkout wird per AJAX neu gerendert → neue DOM-Knoten
		// (ohne Init-Flag) neu aufsetzen.
		wccsInitSliders();
		wccsInitGrids();
	} );
} )( jQuery );
