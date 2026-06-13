<?php
/**
 * Attach add-ons to a membership package through Inspiry's existing metabox hooks.
 *
 * @package RealHomes_Membership_Addons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RHMA_Attach {

	public function __construct() {
		add_action( 'ims_membership_add_meta_box', array( $this, 'render_checklist' ) );
		add_action( 'ims_membership_after_save_meta_values', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
	}

	/**
	 * Select2 + init, membership edit screen only.
	 */
	public function admin_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'ims_membership' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'rhma-select2', RHMA_URL . 'assets/vendor/select2/select2.css', array(), '4.0.10' );
		wp_enqueue_script( 'rhma-select2', RHMA_URL . 'assets/vendor/select2/select2.min.js', array( 'jquery' ), '4.0.10', true );
		wp_enqueue_style( 'rhma-admin', RHMA_URL . 'assets/css/admin.css', array( 'rhma-select2' ), RHMA_VERSION );
		wp_enqueue_script( 'rhma-admin-attach', RHMA_URL . 'assets/js/admin-attach.js', array( 'jquery', 'rhma-select2' ), RHMA_VERSION, true );
		wp_localize_script(
			'rhma-admin-attach',
			'rhmaAttach',
			array( 'placeholder' => __( 'Search add-ons…', 'rh-membership-addons' ) )
		);
	}

	/**
	 * Render the "Add-ons offered with this package" row. Fires inside Inspiry's
	 * membership settings table, just before the closing tag.
	 *
	 * @param int $membership_id Membership (package) post ID.
	 */
	public function render_checklist( $membership_id ) {
		$attached = get_post_meta( $membership_id, RHMA_Plugin::ATTACHED_META, true );
		$attached = is_array( $attached ) ? array_map( 'intval', $attached ) : array();

		$addons = get_posts(
			array(
				'post_type'        => RHMA_Plugin::ADDON_CPT,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		$currency = RHMA_Plugin::currency_symbol( RHMA_Plugin::currency_code() );
		?>
		<tr valign="top" class="rhma-attach-row">
			<th scope="row" valign="top">
				<label><?php esc_html_e( 'Add-ons offered with this package', 'rh-membership-addons' ); ?></label>
			</th>
			<td>
				<?php wp_nonce_field( 'rhma_attach_save', 'rhma_attach_nonce' ); ?>
				<input type="hidden" name="rhma_attach_present" value="1" />
				<?php if ( empty( $addons ) ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to create an add-on */
							esc_html__( 'No add-ons yet. %s to offer optional paid services with this package.', 'rh-membership-addons' ),
							'<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . RHMA_Plugin::ADDON_CPT ) ) . '">' . esc_html__( 'Create an add-on', 'rh-membership-addons' ) . '</a>'
						);
						?>
					</p>
				<?php else : ?>
					<select name="rhma_attached_addons[]" id="rhma-attached-addons" class="rhma-attach-select" multiple size="<?php echo esc_attr( min( max( count( $addons ), 4 ), 12 ) ); ?>">
						<?php foreach ( $addons as $addon ) : ?>
							<?php $price = floatval( get_post_meta( $addon->ID, RHMA_Plugin::ADDON_PRICE_META, true ) ); ?>
							<option value="<?php echo esc_attr( $addon->ID ); ?>" <?php selected( in_array( (int) $addon->ID, $attached, true ) ); ?>>
								<?php echo esc_html( get_the_title( $addon->ID ) . ' — ' . $currency . number_format_i18n( $price, 2 ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Search and click to add one or more. Selected add-ons appear as optional extras on this package\'s checkout. Add-ons match the package\'s billing: one-time package = one-time add-on; recurring package = recurring add-on.', 'rh-membership-addons' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save the attached add-on IDs. Runs inside Inspiry's save routine, after its own
	 * nonce and capability checks, so we re-check our own nonce and the edit cap.
	 *
	 * @param int $membership_id Membership (package) post ID. (First arg is Inspiry's meta array, unused.)
	 */
	public function save( $ims_meta_value, $membership_id ) {
		if ( empty( $_POST['rhma_attach_present'] ) ) {
			return;
		}
		if ( ! isset( $_POST['rhma_attach_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rhma_attach_nonce'] ) ), 'rhma_attach_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $membership_id ) ) {
			return;
		}

		$ids = array();
		if ( isset( $_POST['rhma_attached_addons'] ) && is_array( $_POST['rhma_attached_addons'] ) ) {
			foreach ( wp_unslash( $_POST['rhma_attached_addons'] ) as $id ) {
				$id = intval( $id );
				if ( $id > 0 && RHMA_Plugin::ADDON_CPT === get_post_type( $id ) ) {
					$ids[] = $id;
				}
			}
		}
		$ids = array_values( array_unique( $ids ) );

		update_post_meta( $membership_id, RHMA_Plugin::ATTACHED_META, $ids );
	}
}
