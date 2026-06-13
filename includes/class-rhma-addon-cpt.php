<?php
/**
 * The rh_addon post type: the library of add-on services (title + bullets + price).
 *
 * @package RealHomes_Membership_Addons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RHMA_Addon_CPT {

	public function __construct() {
		add_action( 'init', array( $this, 'register_cpt' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . RHMA_Plugin::ADDON_CPT, array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );

		// Hang "Add-ons" under the Memberships menu. Late priority because Inspiry
		// rebuilds its own submenu and would otherwise drop ours.
		add_action( 'admin_menu', array( $this, 'register_submenu' ), 100 );
		add_filter( 'parent_file', array( $this, 'highlight_parent_menu' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_submenu' ) );
	}

	public function register_submenu() {
		add_submenu_page(
			'inspiry_memberships', // Inspiry's Memberships top-level slug.
			__( 'Membership Add-ons', 'rh-membership-addons' ),
			__( 'Add-ons', 'rh-membership-addons' ),
			'manage_options',
			'edit.php?post_type=' . RHMA_Plugin::ADDON_CPT
		);
	}

	/**
	 * Keep the Memberships parent menu open on add-on screens.
	 */
	public function highlight_parent_menu( $parent_file ) {
		$screen = get_current_screen();
		if ( $screen && RHMA_Plugin::ADDON_CPT === $screen->post_type ) {
			return 'inspiry_memberships';
		}
		return $parent_file;
	}

	/**
	 * Keep the "Add-ons" item highlighted on add-on screens.
	 */
	public function highlight_submenu( $submenu_file ) {
		$screen = get_current_screen();
		if ( $screen && RHMA_Plugin::ADDON_CPT === $screen->post_type ) {
			return 'edit.php?post_type=' . RHMA_Plugin::ADDON_CPT;
		}
		return $submenu_file;
	}

	/**
	 * Register the rh_addon post type. Admin-only: managing add-ons means setting
	 * prices, so every capability is mapped to manage_options.
	 */
	public function register_cpt() {
		$labels = array(
			'name'               => __( 'Membership Add-ons', 'rh-membership-addons' ),
			'singular_name'      => __( 'Add-on', 'rh-membership-addons' ),
			'add_new'            => __( 'Add New', 'rh-membership-addons' ),
			'add_new_item'       => __( 'Add New Add-on', 'rh-membership-addons' ),
			'edit_item'          => __( 'Edit Add-on', 'rh-membership-addons' ),
			'new_item'           => __( 'New Add-on', 'rh-membership-addons' ),
			'view_item'          => __( 'View Add-on', 'rh-membership-addons' ),
			'search_items'       => __( 'Search Add-ons', 'rh-membership-addons' ),
			'not_found'          => __( 'No add-ons found', 'rh-membership-addons' ),
			'not_found_in_trash' => __( 'No add-ons found in Trash', 'rh-membership-addons' ),
			'all_items'          => __( 'Add-ons', 'rh-membership-addons' ),
			'menu_name'          => __( 'Add-ons', 'rh-membership-addons' ),
		);

		register_post_type(
			RHMA_Plugin::ADDON_CPT,
			array(
				'labels'              => $labels,
				'public'              => false,
				'show_ui'             => true,
				// We add our own submenu under Memberships, so no auto menu entry.
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'read'                   => 'manage_options',
					'edit_posts'             => 'manage_options',
					'edit_others_posts'      => 'manage_options',
					'edit_published_posts'   => 'manage_options',
					'edit_private_posts'     => 'manage_options',
					'publish_posts'          => 'manage_options',
					'read_private_posts'     => 'manage_options',
					'delete_posts'           => 'manage_options',
					'delete_others_posts'    => 'manage_options',
					'delete_published_posts' => 'manage_options',
					'delete_private_posts'   => 'manage_options',
					'create_posts'           => 'manage_options',
				),
			)
		);
	}

	public function add_meta_box() {
		add_meta_box(
			'rhma_addon_details',
			__( 'Add-on Details', 'rh-membership-addons' ),
			array( $this, 'render' ),
			RHMA_Plugin::ADDON_CPT,
			'normal',
			'high'
		);
	}

	/**
	 * Metabox: price (always editable) + the bullet repeater.
	 *
	 * @param WP_Post $post Current add-on.
	 */
	public function render( $post ) {
		wp_nonce_field( 'rhma_addon_save', 'rhma_addon_nonce' );

		$price   = floatval( get_post_meta( $post->ID, RHMA_Plugin::ADDON_PRICE_META, true ) );
		$options = get_post_meta( $post->ID, RHMA_Plugin::ADDON_OPTIONS_META, true );
		if ( ! is_array( $options ) || empty( $options ) ) {
			$options = array( '' ); // Start with one empty row.
		}
		$currency = RHMA_Plugin::currency_symbol( RHMA_Plugin::currency_code() );
		?>
		<table class="form-table rhma-addon-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="rhma_addon_price"><?php esc_html_e( 'Price', 'rh-membership-addons' ); ?></label>
				</th>
				<td>
					<span class="rhma-price-prefix"><?php echo esc_html( $currency ); ?></span>
					<input type="number" step="0.01" min="0" name="rhma_addon_price" id="rhma_addon_price" value="<?php echo esc_attr( $price ); ?>" />
					<p class="description"><?php esc_html_e( 'If you change this price later:', 'rh-membership-addons' ); ?></p>
					<ul class="description rhma-price-notes">
						<li><?php esc_html_e( 'For a one time membership, the new price is used on the next purchase.', 'rh-membership-addons' ); ?></li>
						<li><?php esc_html_e( 'For a recurring membership, the new price only applies to customers who subscribe after the change.', 'rh-membership-addons' ); ?></li>
						<li><?php esc_html_e( 'Customers already on a recurring membership keep their original price for the membership and its add-ons. Your change does not affect them.', 'rh-membership-addons' ); ?></li>
					</ul>
					<?php
					$history = get_post_meta( $post->ID, RHMA_Plugin::ADDON_PRICE_HISTORY_META, true );
					if ( is_array( $history ) && ! empty( $history ) ) :
						$date_fmt = get_option( 'date_format' ) . ', ' . get_option( 'time_format' );
						?>
						<p class="description" style="margin-top:14px;"><strong><?php esc_html_e( 'Price history', 'rh-membership-addons' ); ?></strong></p>
						<ul class="description rhma-price-history">
							<?php foreach ( array_reverse( $history ) as $h ) : ?>
								<li>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: date and time, 2: old price, 3: new price */
											__( '%1$s: %2$s to %3$s', 'rh-membership-addons' ),
											mysql2date( $date_fmt, $h['at'] ),
											$currency . number_format_i18n( floatval( $h['old'] ), 2 ),
											$currency . number_format_i18n( floatval( $h['new'] ), 2 )
										)
									);
									?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label><?php esc_html_e( 'What\'s included', 'rh-membership-addons' ); ?></label>
				</th>
				<td>
					<div id="rhma-options-wrap" class="rhma-options-wrap">
						<?php foreach ( $options as $opt ) : ?>
							<div class="rhma-option-row">
								<input type="text" name="rhma_addon_options[]" value="<?php echo esc_attr( $opt ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Featured listing placement', 'rh-membership-addons' ); ?>" />
								<button type="button" class="button rhma-option-remove" aria-label="<?php esc_attr_e( 'Remove', 'rh-membership-addons' ); ?>">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button rhma-option-add"><?php esc_html_e( '+ Add line', 'rh-membership-addons' ); ?></button>
					<p class="description"><?php esc_html_e( 'Bullet points describing the service. Shown to buyers on the checkout.', 'rh-membership-addons' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save price + bullets, logging the change when the price actually moves.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['rhma_addon_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rhma_addon_nonce'] ) ), 'rhma_addon_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$new_price = isset( $_POST['rhma_addon_price'] ) ? floatval( wp_unslash( $_POST['rhma_addon_price'] ) ) : 0;
		$old_price = get_post_meta( $post_id, RHMA_Plugin::ADDON_PRICE_META, true );

		// Record the change, but only when a price existed before and it really changed.
		if ( '' !== $old_price && floatval( $old_price ) !== $new_price ) {
			$history   = get_post_meta( $post_id, RHMA_Plugin::ADDON_PRICE_HISTORY_META, true );
			$history   = is_array( $history ) ? $history : array();
			$history[] = array(
				'old' => floatval( $old_price ),
				'new' => $new_price,
				'at'  => current_time( 'mysql' ),
			);
			update_post_meta( $post_id, RHMA_Plugin::ADDON_PRICE_HISTORY_META, $history );
		}

		update_post_meta( $post_id, RHMA_Plugin::ADDON_PRICE_META, $new_price );

		$options = array();
		if ( isset( $_POST['rhma_addon_options'] ) && is_array( $_POST['rhma_addon_options'] ) ) {
			foreach ( wp_unslash( $_POST['rhma_addon_options'] ) as $opt ) {
				$opt = sanitize_text_field( $opt );
				if ( '' !== $opt ) {
					$options[] = $opt;
				}
			}
		}
		update_post_meta( $post_id, RHMA_Plugin::ADDON_OPTIONS_META, $options );
	}

	/**
	 * Repeater JS/CSS, add-on edit screen only.
	 */
	public function admin_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || RHMA_Plugin::ADDON_CPT !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'rhma-admin', RHMA_URL . 'assets/css/admin.css', array(), RHMA_VERSION );
		wp_enqueue_script( 'rhma-admin', RHMA_URL . 'assets/js/admin-addons.js', array(), RHMA_VERSION, true );
	}
}
