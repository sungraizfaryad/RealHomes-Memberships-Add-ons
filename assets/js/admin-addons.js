/**
 * Add-on edit screen: repeater for the "What's included" option lines.
 *
 * @package RealHomes_Membership_Addons
 */
( function () {
	'use strict';

	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	ready( function () {
		var wrap = document.getElementById( 'rhma-options-wrap' );
		if ( ! wrap ) {
			return;
		}
		var addBtn = document.querySelector( '.rhma-option-add' );

		function makeRow() {
			var row = document.createElement( 'div' );
			row.className = 'rhma-option-row';

			var input = document.createElement( 'input' );
			input.type = 'text';
			input.name = 'rhma_addon_options[]';
			input.className = 'regular-text';

			var remove = document.createElement( 'button' );
			remove.type = 'button';
			remove.className = 'button rhma-option-remove';
			remove.textContent = '×';

			row.appendChild( input );
			row.appendChild( remove );
			return row;
		}

		if ( addBtn ) {
			addBtn.addEventListener( 'click', function () {
				wrap.appendChild( makeRow() );
			} );
		}

		// Delegated remove (keep at least one row present).
		wrap.addEventListener( 'click', function ( e ) {
			if ( ! e.target.classList.contains( 'rhma-option-remove' ) ) {
				return;
			}
			e.preventDefault();
			var rows = wrap.querySelectorAll( '.rhma-option-row' );
			if ( rows.length > 1 ) {
				e.target.closest( '.rhma-option-row' ).remove();
			} else {
				var input = e.target.closest( '.rhma-option-row' ).querySelector( 'input' );
				if ( input ) {
					input.value = '';
				}
			}
		} );
	} );
} )();
