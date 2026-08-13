/* Cross-Sell with Discounts — product editor: init the target-categories select2. */
( function ( $ ) {
	$( function () {
		var cfg = window.wccsProduct || {};
		if ( ! cfg.targetSelect ) {
			return;
		}
		var $sel = $( '#' + cfg.targetSelect );
		if ( ! $sel.length ) {
			return;
		}
		if ( $.fn.selectWoo ) {
			$sel.selectWoo();
		} else if ( $.fn.select2 ) {
			$sel.select2();
		}
	} );
} )( jQuery );
