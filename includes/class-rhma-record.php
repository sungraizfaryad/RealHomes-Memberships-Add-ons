<?php
/**
 * Record the add-ons a buyer purchased once Inspiry has granted the membership, and
 * list them back in the dashboard. The theme reads RHMA_Plugin::USER_ADDONS_META to
 * decide what each service grants.
 *
 * @package RealHomes_Membership_Addons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RHMA_Record {

	public function __construct() {
		// Fires after a successful Stripe payment (one-time or subscription), post-grant.
		add_action( 'ims_stripe_simple_payment_success', array( $this, 'record' ), 10, 3 );

		// Surface purchased add-ons in the dashboard without editing the theme.
		add_action( 'realhomes_dashboard_after_content', array( $this, 'render_dashboard_panel' ) );
	}

	/**
	 * Save the buyer's selected add-ons to user meta and onto the receipt.
	 *
	 * @param int $user_id       User ID.
	 * @param int $membership_id Membership (package) ID.
	 * @param int $receipt_id    Receipt post ID.
	 */
	public function record( $user_id, $membership_id, $receipt_id ) {
		$user_id       = intval( $user_id );
		$membership_id = intval( $membership_id );
		$receipt_id    = intval( $receipt_id );

		if ( ! $user_id || ! $membership_id ) {
			return;
		}

		$key       = RHMA_Plugin::transient_key( $user_id, $membership_id );
		$selection = get_transient( $key );
		if ( empty( $selection ) || ! is_array( $selection ) ) {
			return; // nothing selected, or already recorded
		}

		// Append rather than overwrite, so earlier purchases survive.
		$active = get_user_meta( $user_id, RHMA_Plugin::USER_ADDONS_META, true );
		$active = is_array( $active ) ? $active : array();

		$now = current_time( 'mysql' );
		foreach ( $selection as $addon ) {
			$active[] = array(
				'id'           => isset( $addon['id'] ) ? intval( $addon['id'] ) : 0,
				'label'        => isset( $addon['label'] ) ? sanitize_text_field( $addon['label'] ) : '',
				'price'        => isset( $addon['price'] ) ? floatval( $addon['price'] ) : 0,
				'purchased_at' => $now,
				'receipt_id'   => $receipt_id,
			);
		}
		update_user_meta( $user_id, RHMA_Plugin::USER_ADDONS_META, $active );

		// Keep a per-transaction snapshot on the receipt for the record.
		if ( $receipt_id ) {
			update_post_meta( $receipt_id, RHMA_Plugin::RECEIPT_ADDONS_META, $selection );
		}

		delete_transient( $key );
	}

	/**
	 * Show the current user's purchased add-ons in the dashboard.
	 */
	public function render_dashboard_panel() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$active = get_user_meta( get_current_user_id(), RHMA_Plugin::USER_ADDONS_META, true );
		if ( empty( $active ) || ! is_array( $active ) ) {
			return;
		}

		$currency = RHMA_Plugin::currency_symbol( RHMA_Plugin::currency_code() );
		?>
		<div class="rhma-purchased-addons" style="margin-top:24px;padding:20px;border:1px solid #e2e8f0;border-radius:8px;">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Your Add-on Services', 'rh-membership-addons' ); ?></h3>
			<ul style="margin:0;padding-left:18px;">
				<?php foreach ( $active as $addon ) : ?>
					<?php
					$label = isset( $addon['label'] ) ? $addon['label'] : '';
					$price = isset( $addon['price'] ) ? floatval( $addon['price'] ) : 0;
					if ( '' === $label ) {
						continue;
					}
					?>
					<li>
						<strong><?php echo esc_html( $label ); ?></strong>
						<span> — <?php echo esc_html( $currency . number_format_i18n( $price, 2 ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}
}
