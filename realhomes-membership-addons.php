<?php
/**
 * Plugin Name: RealHomes Memberships Add-ons
 * Plugin URI:  https://github.com/sungraizfaryad/RealHomes-Memberships-Add-ons
 * Description: Sell optional paid add-on services alongside RealHomes (Inspiry) membership packages. Buyers pick add-ons at checkout and pay for the membership plus the add-ons in a single Stripe payment. What each service actually grants the seller is left to the theme.
 * Version:     1.0.0
 * Author:      Sungraiz Faryad
 * Author URI:  https://github.com/sungraizfaryad
 * Text Domain: rh-membership-addons
 * Requires PHP: 7.2
 *
 * A companion plugin for RealHomes Memberships. It does not touch that plugin's
 * files; it hooks into the actions it already exposes and reuses its Stripe success
 * handler by writing the session id to the realhomes_stripe_session_id post meta.
 *
 * @package RealHomes_Membership_Addons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RHMA_VERSION', '1.0.0' );
define( 'RHMA_FILE', __FILE__ );
define( 'RHMA_DIR', plugin_dir_path( __FILE__ ) );
define( 'RHMA_URL', plugin_dir_url( __FILE__ ) );
define( 'RHMA_BASENAME', plugin_basename( __FILE__ ) );

// The plugin we depend on.
define( 'RHMA_REQUIRED_PLUGIN', 'inspiry-memberships/inspiry-memberships.php' );

// Don't let the plugin activate without RealHomes Memberships present.
register_activation_hook(
	__FILE__,
	function () {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( ! is_plugin_active( RHMA_REQUIRED_PLUGIN ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die(
				esc_html__( 'RealHomes Memberships Add-ons requires the "RealHomes Memberships" plugin to be installed and active.', 'rh-membership-addons' ),
				esc_html__( 'Plugin dependency missing', 'rh-membership-addons' ),
				array( 'back_link' => true )
			);
		}
	}
);

// Deactivate gracefully if the required plugin is later disabled.
add_action(
	'admin_init',
	function () {
		if ( ! class_exists( 'IMS_Helper_Functions' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_plugin_active( RHMA_BASENAME ) ) {
				deactivate_plugins( RHMA_BASENAME );
				add_action(
					'admin_notices',
					function () {
						echo '<div class="notice notice-error"><p>'
							. esc_html__( 'RealHomes Memberships Add-ons was deactivated because the required "RealHomes Memberships" plugin is not active.', 'rh-membership-addons' )
							. '</p></div>';
					}
				);
				if ( isset( $_GET['activate'] ) ) {
					unset( $_GET['activate'] );
				}
			}
		}
	}
);

// Boot on priority 20 so RealHomes Memberships has already loaded.
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'IMS_Helper_Functions' ) ) {
			return;
		}

		require_once RHMA_DIR . 'includes/class-rhma-plugin.php';
		require_once RHMA_DIR . 'includes/class-rhma-addon-cpt.php';
		require_once RHMA_DIR . 'includes/class-rhma-attach.php';
		require_once RHMA_DIR . 'includes/class-rhma-checkout.php';
		require_once RHMA_DIR . 'includes/class-rhma-record.php';

		RHMA_Plugin::instance();
	},
	20
);
