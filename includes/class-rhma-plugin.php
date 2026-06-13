<?php
/**
 * Main controller and a few shared helpers.
 *
 * @package RealHomes_Membership_Addons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RHMA_Plugin {

	/** Add-on post type. */
	const ADDON_CPT = 'rh_addon';

	/** rh_addon meta: price (float). */
	const ADDON_PRICE_META = 'rh_addon_price';

	/** rh_addon meta: the "what's included" bullet list (array of strings). */
	const ADDON_OPTIONS_META = 'rh_addon_options';

	/** rh_addon meta: price-change log, each entry [ 'old', 'new', 'at' ]. */
	const ADDON_PRICE_HISTORY_META = 'rh_addon_price_history';

	/** ims_membership meta: attached add-on IDs (array of ints). */
	const ATTACHED_META = 'rh_attached_addons';

	/** User meta: purchased add-ons (read by the theme to grant services). */
	const USER_ADDONS_META = 'rh_active_addons';

	/** ims_receipt meta: per-transaction add-on snapshot. */
	const RECEIPT_ADDONS_META = 'ims_receipt_addons';

	/** @var RHMA_Plugin|null */
	protected static $instance = null;

	/** @var array */
	protected $components = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	protected function __construct() {
		$this->components['cpt']      = new RHMA_Addon_CPT();
		$this->components['attach']   = new RHMA_Attach();
		$this->components['checkout'] = new RHMA_Checkout();
		$this->components['record']   = new RHMA_Record();
	}

	/**
	 * Transient key that carries the buyer's selection across the Stripe redirect.
	 */
	public static function transient_key( $user_id, $membership_id ) {
		return 'rh_addon_sel_' . intval( $user_id ) . '_' . intval( $membership_id );
	}

	/**
	 * A package is recurring when it has a Stripe recurring Price ID.
	 */
	public static function is_recurring_package( $package_id ) {
		$plan_id = get_post_meta( $package_id, 'ims_membership_stripe_plan_id', true );
		return ! empty( $plan_id );
	}

	/**
	 * True for a free one-time package (no possible Stripe charge).
	 */
	public static function is_free_package( $package_id ) {
		if ( self::is_recurring_package( $package_id ) ) {
			return false;
		}
		$price = floatval( get_post_meta( $package_id, 'ims_membership_price', true ) );
		return $price <= 0;
	}

	/**
	 * Add-ons attached to a package as display-ready rows.
	 * Each: [ 'id' => int, 'label' => string, 'price' => float, 'options' => string[] ].
	 *
	 * @param int $package_id Membership post ID.
	 * @return array[]
	 */
	public static function get_addons_for_package( $package_id ) {
		$ids = get_post_meta( $package_id, self::ATTACHED_META, true );
		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return array();
		}

		$addons = array();
		foreach ( $ids as $addon_id ) {
			$addon_id = intval( $addon_id );
			$post     = get_post( $addon_id );
			if ( ! $post || self::ADDON_CPT !== $post->post_type || 'publish' !== $post->post_status ) {
				continue;
			}
			$options  = get_post_meta( $addon_id, self::ADDON_OPTIONS_META, true );
			$addons[] = array(
				'id'      => $addon_id,
				'label'   => get_the_title( $addon_id ),
				'price'   => floatval( get_post_meta( $addon_id, self::ADDON_PRICE_META, true ) ),
				'options' => ( is_array( $options ) ? array_values( $options ) : array() ),
			);
		}
		return $addons;
	}

	/**
	 * Currency symbol for a code, falling back to the code itself.
	 */
	public static function currency_symbol( $code ) {
		$map = array(
			'GBP' => '£',
			'USD' => '$',
			'EUR' => '€',
			'AUD' => 'A$',
			'CAD' => 'C$',
			'AED' => 'AED ',
			'THB' => '฿',
		);
		$code = strtoupper( (string) $code );
		return isset( $map[ $code ] ) ? $map[ $code ] : ( $code ? $code . ' ' : '' );
	}

	/**
	 * Inspiry's configured currency code (defaults to USD).
	 */
	public static function currency_code() {
		$basic = get_option( 'ims_basic_settings' );
		if ( is_array( $basic ) && ! empty( $basic['ims_currency_code'] ) ) {
			return $basic['ims_currency_code'];
		}
		return 'USD';
	}
}
