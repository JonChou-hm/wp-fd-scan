<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ============================================================================
 * FREEMIUS — WordPress.org build
 * ============================================================================
 *
 * This is the free, WordPress.org-hosted build. It contains no Pro-gated
 * code at all (see the wp.org "Trialware" guidelines — plugins may not ship
 * restricted functionality behind a license check). The paid version with
 * Stripe/Mailchimp lives in a separate codebase sold directly via Freemius
 * checkout, never distributed through this listing.
 *
 * The Freemius SDK is still included here because that's Freemius's own
 * approved monetization pattern for wp.org plugins: it can show upgrade
 * prompts pointing to the separately-sold Pro product, without any of this
 * plugin's own shipped code being disabled or restricted.
 */

if ( ! defined( 'PETALFORMS_FS_PLUGIN_ID' ) ) {
	define( 'PETALFORMS_FS_PLUGIN_ID', '39447' );
}
if ( ! defined( 'PETALFORMS_FS_PUBLIC_KEY' ) ) {
	define( 'PETALFORMS_FS_PUBLIC_KEY', 'pk_36cc5b7d7d938e550e7c6c0181c5d' );
}

/**
 * Uninstall cleanup — hooked to Freemius's 'after_uninstall' action instead
 * of a standalone uninstall.php file, per Freemius's own SDK Integration
 * guidance: only one uninstall handler can run, and a plain uninstall.php
 * would block Freemius from reporting the uninstall event (and any user
 * feedback survey) back to its server first.
 */
if ( ! function_exists( 'petalforms_uninstall_cleanup' ) ) {
	function petalforms_uninstall_cleanup() {
		$options = get_option( 'petalforms_settings', array() );

		if ( ! empty( $options['delete_data_on_uninstall'] ) ) {
			global $wpdb;
			$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'petalforms_entries' );
			$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'petalforms_forms' );
			delete_option( 'petalforms_settings' );
			delete_option( 'petalforms_db_version' );
			delete_option( 'petalforms_installed_at' );
			delete_metadata( 'user', 0, 'petalforms_review_state', '', true );
		}
	}
}

if ( ! function_exists( 'petalforms_fs' ) ) {

	/**
	 * @return object|null The Freemius instance, or null if the SDK hasn't
	 *                      been installed into /vendor/freemius/ yet.
	 */
	function petalforms_fs() {
		global $petalforms_fs;

		if ( ! isset( $petalforms_fs ) ) {
			$sdk_start = PETALFORMS_PLUGIN_DIR . 'vendor/freemius/start.php';

			if ( ! file_exists( $sdk_start ) ) {
				$petalforms_fs = null;
				return $petalforms_fs;
			}

			require_once $sdk_start;

			$petalforms_fs = fs_dynamic_init(
				array(
					'id'               => PETALFORMS_FS_PLUGIN_ID,
					'slug'             => 'quickforms', // Must match the slug already registered in the Freemius dashboard for this product (id 39447) — rename there first if you want this to say 'petal-forms'.
					'type'             => 'plugin',
					'public_key'       => PETALFORMS_FS_PUBLIC_KEY,
					'is_premium'       => defined( 'PETALFORMS_IS_PREMIUM_BUILD' ) ? PETALFORMS_IS_PREMIUM_BUILD : false,
					'premium_suffix'   => 'Pro',
					'has_addons'       => false,
					'has_paid_plans'   => true,
					'is_org_compliant' => true,
					'menu'             => array(
						'slug'    => 'petalforms', // Attach Freemius's pages under our own top-level admin menu.
						'account' => true, // Self-service license management, and where a manually-issued license key gets activated.
						'support' => false,
						'contact' => true,
					),
				)
			);
		}

		return $petalforms_fs;
	}

	$petalforms_fs_sdk_path = PETALFORMS_PLUGIN_DIR . 'vendor/freemius/start.php';
	if ( file_exists( $petalforms_fs_sdk_path ) ) {
		$petalforms_fs_instance = petalforms_fs();
		do_action( 'petalforms_fs_loaded' );

		if ( $petalforms_fs_instance ) {
			$petalforms_fs_instance->add_action( 'after_uninstall', 'petalforms_uninstall_cleanup' );
		}
	}
}

