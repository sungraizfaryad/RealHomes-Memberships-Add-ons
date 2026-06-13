/**
 * Membership edit screen: turn the "Add-ons offered with this package" multi-select
 * into a searchable, click-to-add Select2 control (no Ctrl/Cmd-hold needed).
 *
 * @package RealHomes_Membership_Addons
 */
( function ( $ ) {
	'use strict';

	$( function () {
		var $sel = $( '#rhma-attached-addons' );
		if ( ! $sel.length || ! $.fn.select2 ) {
			return;
		}
		$sel.select2( {
			width: '480px',
			placeholder: ( window.rhmaAttach && window.rhmaAttach.placeholder ) ? window.rhmaAttach.placeholder : 'Search add-ons…',
			closeOnSelect: false
		} );
	} );
} )( jQuery );
