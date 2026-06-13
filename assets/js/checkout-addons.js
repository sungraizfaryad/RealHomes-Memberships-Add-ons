/**
 * Membership checkout: drop an "Optional add-ons" box above the pay button, with an
 * expandable list of what each one includes. Keeps a live total, mirrors the recurring
 * choice, and routes payment through our combined-session AJAX (base + add-ons).
 *
 * No theme edits: we read Inspiry's markup, swap its Stripe button for ours, and hand
 * the resulting session back to its success handler.
 *
 * @package RealHomes_Membership_Addons
 */
( function ( $ ) {
	'use strict';

	var cfg = window.rhmaCheckout;
	if ( ! cfg || ! cfg.addons || ! cfg.addons.length ) {
		return;
	}

	$( function () {
		var container = document.getElementById( 'ims-stripe-payment-btn' );
		var base      = parseFloat( cfg.basePrice ) || 0;
		var $totalCell = $( '.package-order-table tr.total-price td' ).last();

		// Build the box and drop it just above the pay button.
		var $box = buildBox();
		var $btnWrap = $( '.ims-btn-wrap' ).first();
		if ( $btnWrap.length ) {
			$btnWrap.before( $box );
		} else if ( container ) {
			$( container ).before( $box );
		} else {
			$( '#ims-checkout-form' ).append( $box );
		}

		function money( v ) {
			return cfg.currencySymbol + ( parseFloat( v ) || 0 ).toFixed( 2 );
		}

		function buildBox() {
			var $wrap = $( '<div class="rhma-addons-box">' );
			$( '<div class="rhma-addons-title">' ).text( cfg.i18n.addonsHeading ).appendTo( $wrap );
			$( '<div class="rhma-addons-subtitle">' ).text( cfg.i18n.addonsSubtitle ).appendTo( $wrap );

			var $list = $( '<div class="rhma-addons-list">' );

			cfg.addons.forEach( function ( a, idx ) {
				var price = parseFloat( a.price ) || 0;
				var cbId  = 'rhma-cb-' + a.id;
				var hasOpts = a.options && a.options.length;

				var $item = $( '<div class="rhma-addon-item">' )
					.attr( 'data-id', a.id )
					.attr( 'data-price', price );

				var $head = $( '<div class="rhma-addon-head">' );

				var $check = $( '<input type="checkbox" class="rhma-addon-check">' )
					.attr( 'id', cbId )
					.val( a.id );

				var $info = $( '<label class="rhma-addon-info">' ).attr( 'for', cbId );
				$( '<span class="rhma-addon-name">' ).text( a.label ).appendTo( $info );
				$( '<span class="rhma-addon-price">' ).text( money( price ) ).appendTo( $info );

				$head.append( $check ).append( $info );

				if ( hasOpts ) {
					var $toggle = $( '<button type="button" class="rhma-addon-toggle" aria-expanded="false">' )
						.attr( 'aria-controls', 'rhma-body-' + a.id )
						.text( '+' );
					$head.append( $toggle );
				}

				$item.append( $head );

				if ( hasOpts ) {
					var $body = $( '<div class="rhma-addon-body" id="rhma-body-' + a.id + '" hidden>' );
					var $ul = $( '<ul>' );
					a.options.forEach( function ( opt ) {
						$( '<li>' ).text( opt ).appendTo( $ul );
					} );
					$body.append( $ul );
					$item.append( $body );
				}

				$list.append( $item );
			} );

			$wrap.append( $list );
			return $wrap;
		}

		// State helpers.
		function stripeSelected() {
			var $r = $( 'input[name="payment_method"]:checked' );
			return ! $r.length || 'stripe' === $r.val();
		}

		function recurringActive() {
			return !! cfg.canRecur && $( '#ims_recurring' ).is( ':checked' );
		}

		function computeTotal() {
			var total = base;
			$( '.rhma-addon-check:checked' ).each( function () {
				total += parseFloat( $( this ).closest( '.rhma-addon-item' ).attr( 'data-price' ) ) || 0;
			} );
			return total;
		}

		function setTotalText( txt ) {
			var $strong = $totalCell.find( 'strong' );
			if ( $strong.length ) {
				$strong.text( txt );
			} else {
				$totalCell.text( txt );
			}
		}

		function updateUI() {
			// Set the inline styles as well as the class: the box is built at runtime,
			// so WP Rocket's "Remove Unused CSS" can strip the .is-selected rule.
			$( '.rhma-addon-item' ).each( function () {
				var on = $( this ).find( '.rhma-addon-check' ).is( ':checked' );
				$( this ).toggleClass( 'is-selected', on );
				if ( on ) {
					this.style.setProperty( 'border-color', '#374151', 'important' );
					this.style.setProperty( 'background-color', 'rgba(17,24,39,0.04)', 'important' );
				} else {
					this.style.removeProperty( 'border-color' );
					this.style.removeProperty( 'background-color' );
				}
			} );
			var total  = computeTotal();
			var suffix = recurringActive() ? ' ' + cfg.i18n.perPeriod : '';
			setTotalText( money( total ) + suffix );
			$( '.rhma-pay-btn' ).text( cfg.i18n.pay + ' — ' + money( total ) );
		}

		// Add-ons are card-only. Hide and clear them for other payment methods.
		function syncMethod() {
			if ( stripeSelected() ) {
				$box.show();
			} else {
				$( '.rhma-addon-check' ).prop( 'checked', false );
				$box.hide();
			}
			updateUI();
			maybeReplaceButton();
		}

		// Swap Inspiry's native Stripe button for ours.
		function buildPayButton() {
			return $( '<button type="button" class="btn btn-primary rhma-pay-btn">' )
				.text( cfg.i18n.pay )
				.on( 'click', onPay );
		}

		function maybeReplaceButton() {
			if ( ! container || ! stripeSelected() ) {
				return;
			}
			var $c = $( container );
			if ( $c.find( '.stripe-checkout-btn' ).length && ! $c.find( '.rhma-pay-btn' ).length ) {
				$c.empty().append( buildPayButton() );
				updateUI();
			}
		}

		function onPay( e ) {
			e.preventDefault();
			var $btn = $( this );
			if ( $btn.prop( 'disabled' ) ) {
				return;
			}
			if ( ! cfg.publishableKey || 'undefined' === typeof window.Stripe ) {
				window.alert( cfg.i18n.error );
				return;
			}
			$btn.prop( 'disabled', true );

			var ids = $( '.rhma-addon-check:checked' ).map( function () {
				return $( this ).val();
			} ).get();

			$.post( cfg.ajaxUrl, {
				action: 'rhma_create_checkout',
				nonce: cfg.nonce,
				package_id: cfg.packageId,
				addon_ids: ids,
				recurring: recurringActive() ? 1 : 0
			} ).done( function ( res ) {
				if ( res && res.success && res.data && res.data.id ) {
					window.Stripe( cfg.publishableKey )
						.redirectToCheckout( { sessionId: res.data.id } )
						.then( function ( r ) {
							if ( r && r.error ) {
								window.alert( r.error.message || cfg.i18n.error );
								$btn.prop( 'disabled', false );
							}
						} );
				} else {
					window.alert( ( res && res.data && res.data.message ) ? res.data.message : cfg.i18n.error );
					$btn.prop( 'disabled', false );
				}
			} ).fail( function () {
				window.alert( cfg.i18n.error );
				$btn.prop( 'disabled', false );
			} );
		}

		// Events.
		$box.on( 'change', '.rhma-addon-check', updateUI );

		// Expand / collapse the "what's included" details.
		$box.on( 'click', '.rhma-addon-toggle', function () {
			var $t    = $( this );
			var $body = $t.closest( '.rhma-addon-item' ).find( '.rhma-addon-body' );
			var open  = 'true' === $t.attr( 'aria-expanded' );
			$t.attr( 'aria-expanded', open ? 'false' : 'true' ).text( open ? '+' : '−' );
			$body.prop( 'hidden', open );
		} );

		$( document ).on( 'change', '#ims_recurring', updateUI );
		$( '#payment-methods' ).on( 'change', syncMethod );

		// Inspiry re-injects its Stripe button when the method changes; keep overriding.
		if ( container && window.MutationObserver ) {
			new MutationObserver( maybeReplaceButton ).observe( container, { childList: true, subtree: true } );
		}

		// Initial state.
		syncMethod();
		window.setTimeout( maybeReplaceButton, 600 );
	} );
} )( jQuery );
