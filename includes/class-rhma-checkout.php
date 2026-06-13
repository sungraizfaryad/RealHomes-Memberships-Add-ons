<?php
/**
 * Checkout: show the add-on picker on the membership checkout, and build a combined
 * Stripe Checkout Session (base + selected add-ons) that hands off to Inspiry's grant flow.
 *
 * @package RealHomes_Membership_Addons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RHMA_Checkout {

	/** AJAX action that builds the combined Stripe session. */
	const AJAX_ACTION = 'rhma_create_checkout';

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'create_checkout' ) );
	}

	/**
	 * Returns the package ID if we're on the membership checkout view, else 0.
	 */
	protected function current_checkout_package() {
		if ( is_admin() ) {
			return 0;
		}
		$module    = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : '';
		$submodule = isset( $_GET['submodule'] ) ? sanitize_key( wp_unslash( $_GET['submodule'] ) ) : '';
		$package   = isset( $_GET['package_id'] ) ? intval( $_GET['package_id'] ) : 0;

		if ( 'membership' === $module && 'checkout' === $submodule && $package > 0 ) {
			return $package;
		}
		return 0;
	}

	/**
	 * Load the checkout script + data, but only when the package actually offers add-ons.
	 */
	public function enqueue() {
		$package_id = $this->current_checkout_package();
		if ( ! $package_id ) {
			return;
		}
		if ( RHMA_Plugin::ADDON_CPT === get_post_type( $package_id ) ) {
			return; // not an add-on post
		}
		if ( 'ims_membership' !== get_post_type( $package_id ) ) {
			return;
		}
		// Free packages use Inspiry's free-subscribe path, no Stripe involved.
		if ( RHMA_Plugin::is_free_package( $package_id ) ) {
			return;
		}

		$addons = RHMA_Plugin::get_addons_for_package( $package_id );
		if ( empty( $addons ) ) {
			return;
		}

		$stripe_settings = get_option( 'ims_stripe_settings' );
		$publishable     = is_array( $stripe_settings ) && ! empty( $stripe_settings['ims_stripe_publishable'] ) ? $stripe_settings['ims_stripe_publishable'] : '';

		$addons_payload = array();
		foreach ( $addons as $a ) {
			$addons_payload[] = array(
				'id'      => $a['id'],
				'label'   => $a['label'],
				'price'   => $a['price'],
				'options' => $a['options'],
			);
		}

		wp_enqueue_script( 'rhma-checkout', RHMA_URL . 'assets/js/checkout-addons.js', array( 'jquery' ), RHMA_VERSION, true );
		wp_enqueue_style( 'rhma-checkout', RHMA_URL . 'assets/css/checkout.css', array(), RHMA_VERSION );

		wp_localize_script(
			'rhma-checkout',
			'rhmaCheckout',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'rhma_checkout' ),
				'packageId'      => $package_id,
				'addons'         => $addons_payload,
				'basePrice'      => floatval( get_post_meta( $package_id, 'ims_membership_price', true ) ),
				'currencySymbol' => RHMA_Plugin::currency_symbol( RHMA_Plugin::currency_code() ),
				// Whether the package can be bought recurring at all. The live state is
				// the #ims_recurring checkbox, which the script reads on the fly.
				'canRecur'       => RHMA_Plugin::is_recurring_package( $package_id ),
				'publishableKey' => $publishable,
				'i18n'           => array(
					'addonsHeading'  => __( 'Enhance your membership', 'rh-membership-addons' ),
					'addonsSubtitle' => __( 'Optional add-ons — tap + to see what each includes.', 'rh-membership-addons' ),
					'pay'            => __( 'Proceed to payment', 'rh-membership-addons' ),
					'perPeriod'      => __( '(per renewal)', 'rh-membership-addons' ),
					'error'          => __( 'Could not start checkout. Please try again.', 'rh-membership-addons' ),
				),
			)
		);
	}

	/**
	 * AJAX: build the combined Stripe Checkout Session and return its id.
	 */
	public function create_checkout() {
		if ( ! check_ajax_referer( 'rhma_checkout', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh and try again.', 'rh-membership-addons' ) ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please log in to continue.', 'rh-membership-addons' ) ) );
		}

		$user_id    = get_current_user_id();
		$package_id = isset( $_POST['package_id'] ) ? intval( $_POST['package_id'] ) : 0;

		if ( ! $package_id || 'ims_membership' !== get_post_type( $package_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid package.', 'rh-membership-addons' ) ) );
		}
		if ( RHMA_Plugin::is_free_package( $package_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This package does not support paid checkout.', 'rh-membership-addons' ) ) );
		}

		// Only honour add-ons that are genuinely attached to this package, and take
		// the price from the server side rather than trusting the request.
		$attached     = RHMA_Plugin::get_addons_for_package( $package_id );
		$attached_map = array();
		foreach ( $attached as $a ) {
			$attached_map[ (int) $a['id'] ] = $a;
		}

		$selected_ids = array();
		if ( isset( $_POST['addon_ids'] ) && is_array( $_POST['addon_ids'] ) ) {
			foreach ( wp_unslash( $_POST['addon_ids'] ) as $id ) {
				$id = intval( $id );
				if ( isset( $attached_map[ $id ] ) ) {
					$selected_ids[ $id ] = $attached_map[ $id ];
				}
			}
		}

		$stripe_settings = get_option( 'ims_stripe_settings' );
		$secret          = is_array( $stripe_settings ) && ! empty( $stripe_settings['ims_stripe_secret'] ) ? $stripe_settings['ims_stripe_secret'] : '';
		if ( empty( $secret ) ) {
			wp_send_json_error( array( 'message' => __( 'Stripe is not configured.', 'rh-membership-addons' ) ) );
		}
		if ( ! class_exists( '\Stripe\Stripe' ) || ! class_exists( '\Stripe\Checkout\Session' ) ) {
			wp_send_json_error( array( 'message' => __( 'Payment library unavailable.', 'rh-membership-addons' ) ) );
		}

		$currency = RHMA_Plugin::currency_code();

		// Recurring is the buyer's #ims_recurring choice, and only valid when the
		// package has a Stripe recurring Price ID. Same rule Inspiry uses.
		$wants_recurring = ! empty( $_POST['recurring'] );
		$plan_id         = get_post_meta( $package_id, 'ims_membership_stripe_plan_id', true );
		$recurring       = $wants_recurring && ! empty( $plan_id );

		$recurring_interval = array();
		$snapshot           = array();

		try {
			\Stripe\Stripe::setApiKey( $secret );

			$line_items = array();

			// Base line item.
			if ( $recurring ) {
				$line_items[]       = array(
					'price'    => $plan_id,
					'quantity' => 1,
				);
				$recurring_interval = $this->resolve_recurring_interval( $package_id, $plan_id );
			} else {
				$line_items[] = array(
					'price_data' => array(
						'currency'     => $currency,
						'unit_amount'  => $this->base_unit_amount( $package_id ),
						'product_data' => array( 'name' => get_the_title( $package_id ) ),
					),
					'quantity'   => 1,
				);
			}

			// Add-on line items. When recurring, they renew with the membership.
			foreach ( $selected_ids as $id => $a ) {
				$price_data = array(
					'currency'     => $currency,
					'unit_amount'  => (int) round( floatval( $a['price'] ) * 100 ),
					'product_data' => array( 'name' => $a['label'] ),
				);
				if ( $recurring ) {
					$price_data['recurring'] = $recurring_interval;
				}
				$line_items[] = array(
					'price_data' => $price_data,
					'quantity'   => 1,
				);
				$snapshot[]   = array(
					'id'    => (int) $id,
					'label' => $a['label'],
					'price' => floatval( $a['price'] ),
				);
			}

			// Build the same success/cancel URLs Inspiry uses so its handler picks up.
			$membership_url = realhomes_get_dashboard_page_url( 'membership' );
			$membership_url = add_query_arg( array( 'mid' => $package_id ), $membership_url );
			$success_url    = add_query_arg( array( 'membership_payment' => 'success' ), $membership_url );
			$cancel_url     = add_query_arg( array( 'membership_payment' => 'cancel' ), $membership_url );

			$session = \Stripe\Checkout\Session::create(
				array(
					'payment_method_types' => array( 'card' ),
					'line_items'           => $line_items,
					'mode'                 => $recurring ? 'subscription' : 'payment',
					'success_url'          => $success_url,
					'cancel_url'           => $cancel_url,
				)
			);

			// Inspiry's success handler reads this meta; the transient carries our selection.
			update_post_meta( $package_id, 'realhomes_stripe_session_id', $session->id );
			set_transient( RHMA_Plugin::transient_key( $user_id, $package_id ), $snapshot, HOUR_IN_SECONDS );

			wp_send_json_success( array( 'id' => $session->id ) );
		} catch ( \Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'RHMA checkout error: ' . $e->getMessage() );
			}
			wp_send_json_error( array( 'message' => __( 'Could not start checkout. Please try again.', 'rh-membership-addons' ) ) );
		}
	}

	/**
	 * One-time base amount in cents, upgrade adjustment included. Kept identical to
	 * Inspiry's own calculation (intval and all) so the base price matches.
	 *
	 * @param int $package_id Membership post ID.
	 * @return int
	 */
	protected function base_unit_amount( $package_id ) {
		$amount = intval( get_post_meta( $package_id, 'ims_membership_price', true ) ) * 100;

		$adjustment = 0;
		if ( class_exists( 'IMS_Helper_Functions' ) && method_exists( 'IMS_Helper_Functions', 'get_price_adjustment_wrt_current_package' ) ) {
			$adjustment = floatval( IMS_Helper_Functions::get_price_adjustment_wrt_current_package( $package_id ) );
		}
		if ( $adjustment > 0 && ( $adjustment ) < $amount ) {
			$amount -= intval( $adjustment ) * 100;
		}
		return max( 0, $amount );
	}

	/**
	 * Interval the add-ons should recur on so they line up with the membership.
	 * Prefer the real Stripe Price; fall back to the package's billing period.
	 *
	 * @param int    $package_id Membership post ID.
	 * @param string $plan_id    Stripe Price ID of the package.
	 * @return array { 'interval' => string, 'interval_count' => int }
	 */
	protected function resolve_recurring_interval( $package_id, $plan_id ) {
		if ( ! empty( $plan_id ) && class_exists( '\Stripe\Price' ) ) {
			try {
				$price = \Stripe\Price::retrieve( $plan_id );
				if ( ! empty( $price->recurring ) && ! empty( $price->recurring->interval ) ) {
					return array(
						'interval'       => $price->recurring->interval,
						'interval_count' => ! empty( $price->recurring->interval_count ) ? intval( $price->recurring->interval_count ) : 1,
					);
				}
			} catch ( \Exception $e ) {
				// Fall through to the WP-derived interval below.
			}
		}

		$unit  = get_post_meta( $package_id, 'ims_membership_duration_unit', true );
		$count = intval( get_post_meta( $package_id, 'ims_membership_duration', true ) );
		$map   = array(
			'days'   => 'day',
			'weeks'  => 'week',
			'months' => 'month',
			'years'  => 'year',
		);
		return array(
			'interval'       => isset( $map[ $unit ] ) ? $map[ $unit ] : 'month',
			'interval_count' => $count > 0 ? $count : 1,
		);
	}
}
