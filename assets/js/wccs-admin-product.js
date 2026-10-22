/* Cross-Sell with Discounts — product editor: target-categories select2 + quantity-limit toggle. */
( function ( $ ) {
	$( function () {
		var cfg = window.wccsProduct || {};

		if ( cfg.targetSelect ) {
			var $sel = $( '#' + cfg.targetSelect );
			if ( $sel.length ) {
				if ( $.fn.selectWoo ) {
					$sel.selectWoo();
				} else if ( $.fn.select2 ) {
					$sel.select2();
				}
			}
		}

		// "Maximum quantity" only matters for the fixed-maximum mode.
		if ( cfg.qtyMode && cfg.qtyMax ) {
			var $mode = $( '#' + cfg.qtyMode );
			var $max  = $( '.' + cfg.qtyMax + '_field' );
			if ( $mode.length && $max.length ) {
				var sync = function () {
					$max.toggle( 'fixed' === $mode.val() );
				};
				$mode.on( 'change', sync );
				sync();
			}
		}
	} );
} )( jQuery );
