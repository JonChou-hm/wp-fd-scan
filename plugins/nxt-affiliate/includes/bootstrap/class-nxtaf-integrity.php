<?php
/**
 * Free-owned Pro package integrity verification helpers.
 *
 * Remove the development bypass before publishing production builds.
 *
 * @package NXT_Affiliate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pro add-on signature verification public key.
 *
 * Replace this placeholder with the production public key before release.
 */
if ( ! defined( 'NXTAF_PRO_PUBLIC_KEY' ) ) {
	define( 'NXTAF_PRO_PUBLIC_KEY', 'M3ABsDkYjq3d+vr/72ju4CSwE8rd3dG/le7i76Z4Dbk=' );
}

if ( ! function_exists( 'nxtaf_pro_should_bypass_integrity_check' ) ) {
	/**
	 * Whether the Free-owned Pro integrity guard is bypassed.
	 *
	 * @return bool
	 */
	function nxtaf_pro_should_bypass_integrity_check() {
		return defined( 'NXTAF_PRO_INTEGRITY_BYPASS_ACTIVE' ) && true === NXTAF_PRO_INTEGRITY_BYPASS_ACTIVE;
	}
}

if ( ! function_exists( 'nxtaf_get_pro_plugin_basename' ) ) {
	/**
	 * Return the canonical Pro plugin basename.
	 *
	 * @return string
	 */
	function nxtaf_get_pro_plugin_basename() {
		return 'nxt-affiliate-pro/nxt-affiliate-pro.php';
	}
}

if ( ! function_exists( 'nxtaf_get_pro_plugin_file' ) ) {
	/**
	 * Return the absolute Pro main plugin file path.
	 *
	 * @return string
	 */
	function nxtaf_get_pro_plugin_file() {
		return trailingslashit( WP_PLUGIN_DIR ) . nxtaf_get_pro_plugin_basename();
	}
}

if ( ! function_exists( 'nxtaf_get_pro_plugin_dir' ) ) {
	/**
	 * Return the absolute Pro plugin directory path.
	 *
	 * @return string
	 */
	function nxtaf_get_pro_plugin_dir() {
		return trailingslashit( WP_PLUGIN_DIR ) . 'nxt-affiliate-pro/';
	}
}

if ( ! function_exists( 'nxtaf_pro_read_local_file_contents' ) ) {
	/**
	 * Read a local file from disk through WP_Filesystem.
	 *
	 * @param string $file_path Absolute local file path.
	 * @return string|false
	 */
	function nxtaf_pro_read_local_file_contents( $file_path ) {
		$file_path = (string) $file_path;

		if ( '' === $file_path || ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			return false;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		global $wp_filesystem;

		if ( ! ( $wp_filesystem instanceof WP_Filesystem_Base ) ) {
			WP_Filesystem();
		}

		if ( ! ( $wp_filesystem instanceof WP_Filesystem_Base ) ) {
			return false;
		}

		$contents = $wp_filesystem->get_contents( $file_path );

		return is_string( $contents ) ? $contents : false;
	}
}

if ( ! function_exists( 'nxtaf_pro_clear_integrity_block_state' ) ) {
	/**
	 * Clear the stored Pro integrity block state.
	 *
	 * @return void
	 */
	function nxtaf_pro_clear_integrity_block_state() {
		delete_option( 'nxtaf_pro_blocked' );
	}
}

if ( ! function_exists( 'nxtaf_pro_set_integrity_block_state' ) ) {
	/**
	 * Persist Pro integrity failure state.
	 *
	 * @param string $reason Human-readable reason for the block state.
	 * @return void
	 */
	function nxtaf_pro_set_integrity_block_state( $reason ) {
		if ( nxtaf_pro_should_bypass_integrity_check() ) {
			nxtaf_pro_clear_integrity_block_state();
			return;
		}

		update_option(
			'nxtaf_pro_blocked',
			array(
				'reason' => (string) $reason,
				'source' => 'free-integrity-check',
				'time'   => time(),
			),
			false
		);

		if ( ! defined( 'NXTAF_PRO_DISABLED' ) ) {
			define( 'NXTAF_PRO_DISABLED', true );
		}
	}
}

if ( ! function_exists( 'nxtaf_pro_is_integrity_blocked' ) ) {
	/**
	 * Whether Pro is currently blocked by integrity verification.
	 *
	 * @return bool
	 */
	function nxtaf_pro_is_integrity_blocked() {
		if ( nxtaf_pro_should_bypass_integrity_check() ) {
			nxtaf_pro_clear_integrity_block_state();
			return false;
		}

		if ( defined( 'NXTAF_PRO_DISABLED' ) && NXTAF_PRO_DISABLED ) {
			return true;
		}

		$blocked = get_option( 'nxtaf_pro_blocked' );
		if ( ! is_array( $blocked ) || empty( $blocked['time'] ) ) {
			return false;
		}

		if ( ! defined( 'NXTAF_PRO_DISABLED' ) ) {
			define( 'NXTAF_PRO_DISABLED', true );
		}

		return true;
	}
}

if ( ! function_exists( 'nxtaf_pro_get_integrity_block_reason' ) ) {
	/**
	 * Read the current integrity block reason.
	 *
	 * @return string
	 */
	function nxtaf_pro_get_integrity_block_reason() {
		$blocked = get_option( 'nxtaf_pro_blocked' );
		if ( ! is_array( $blocked ) ) {
			return '';
		}

		$reason = isset( $blocked['reason'] ) ? (string) $blocked['reason'] : '';
		return trim( $reason );
	}
}

if ( ! function_exists( 'nxtaf_pro_integrity_block_notice' ) ) {
	/**
	 * Render an admin notice when the Pro package is blocked.
	 *
	 * @return void
	 */
	function nxtaf_pro_integrity_block_notice() {
		if ( nxtaf_pro_should_bypass_integrity_check() || ! current_user_can( 'manage_options' ) || ! nxtaf_pro_is_integrity_blocked() ) {
			return;
		}

		$plugin_data = get_file_data(
			nxtaf_get_pro_plugin_file(),
			array(
				'name' => 'Plugin Name',
				'uri'  => 'Plugin URI',
			),
			'plugin'
		);

		$plugin_name = isset( $plugin_data['name'] ) ? trim( (string) $plugin_data['name'] ) : __( 'NXT Affiliate Pro', 'nxt-affiliate' );
		$plugin_uri  = isset( $plugin_data['uri'] ) ? trim( (string) $plugin_data['uri'] ) : '';

		echo '<div class="notice notice-error"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: Plugin name. */
				__( 'A malfunctioned or corrupted %1$s installation was detected. Please install the original package again.', 'nxt-affiliate' ),
				$plugin_name
			)
		);

		if ( '' !== $plugin_uri ) {
			echo ' ';
			echo '<a class="button button-secondary" href="' . esc_url( $plugin_uri ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $plugin_name ) . '</a>';
		}

		echo '</p></div>';
	}
}

if ( ! function_exists( 'nxtaf_run_integrity_check' ) ) {
	/**
	 * Verify the installed Pro package against its signed manifest.
	 *
	 * @return void
	 */
	function nxtaf_run_integrity_check() {
		if ( nxtaf_pro_should_bypass_integrity_check() ) {
			nxtaf_pro_clear_integrity_block_state();
			return;
		}

		if ( ! nxtaf_is_pro_active() ) {
			nxtaf_pro_clear_integrity_block_state();
			return;
		}

		$pro_dir        = nxtaf_get_pro_plugin_dir();
		$normalized_dir = trailingslashit( wp_normalize_path( $pro_dir ) );

		if ( ! is_dir( $pro_dir ) ) {
			nxtaf_pro_clear_integrity_block_state();
			return;
		}

		$manifest_path = $pro_dir . 'manifest.json';
		$sig_path      = $pro_dir . 'manifest.sig';

		if ( ! is_file( $manifest_path ) || ! is_file( $sig_path ) ) {
			nxtaf_pro_set_integrity_block_state( 'Missing manifest or signature.' );
			return;
		}

		$manifest_json = nxtaf_pro_read_local_file_contents( $manifest_path );
		$sig_text      = nxtaf_pro_read_local_file_contents( $sig_path );

		if ( false === $manifest_json || false === $sig_text ) {
			nxtaf_pro_set_integrity_block_state( 'Unable to read manifest or signature.' );
			return;
		}

		if ( ! function_exists( 'sodium_base642bin' ) || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			nxtaf_pro_set_integrity_block_state( 'Sodium not available on server.' );
			return;
		}

		$signature = '';
		try {
			$signature = sodium_base642bin( trim( $sig_text ), SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( Exception $exception ) {
			$signature = '';
		}

		if ( '' === $signature ) {
			nxtaf_pro_set_integrity_block_state( 'Invalid manifest signature format.' );
			return;
		}

		$public_key = '';
		try {
			$public_key = sodium_base642bin( NXTAF_PRO_PUBLIC_KEY, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( Exception $exception ) {
			$public_key = '';
		}

		if ( '' === $public_key || 32 !== strlen( $public_key ) ) {
			nxtaf_pro_set_integrity_block_state( 'Invalid public key.' );
			return;
		}

		if ( ! sodium_crypto_sign_verify_detached( $signature, $manifest_json, $public_key ) ) {
			nxtaf_pro_set_integrity_block_state( ' ' );
			return;
		}

		$manifest = json_decode( $manifest_json, true );
		if ( ! is_array( $manifest ) || empty( $manifest['files'] ) || ! is_array( $manifest['files'] ) || empty( $manifest['tree_hash'] ) ) {
			nxtaf_pro_set_integrity_block_state( 'Invalid manifest content.' );
			return;
		}

		foreach ( $manifest['files'] as $relative_path => $expected_hash ) {
			$relative_path = ltrim( (string) $relative_path, '/\\' );
			$full_path     = wp_normalize_path( $pro_dir . $relative_path );

			if ( 0 !== strpos( $full_path, $normalized_dir ) ) {
				nxtaf_pro_set_integrity_block_state( 'Invalid manifest path entry.' );
				return;
			}

			if ( ! is_file( $full_path ) ) {
				nxtaf_pro_set_integrity_block_state( 'Missing file from manifest: ' . $relative_path );
				return;
			}

			$expected_hash = strtolower( trim( (string) $expected_hash ) );
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_hash ) ) {
				nxtaf_pro_set_integrity_block_state( 'Invalid manifest file hash entry.' );
				return;
			}

			$actual_hash = hash_file( 'sha256', $full_path );
			if ( ! is_string( $actual_hash ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $actual_hash ) ) {
				nxtaf_pro_set_integrity_block_state( 'Unable to compute file hash: ' . $relative_path );
				return;
			}

			if ( ! hash_equals( $expected_hash, strtolower( $actual_hash ) ) ) {
				nxtaf_pro_set_integrity_block_state( 'File hash mismatch: ' . $relative_path );
				return;
			}
		}

		$hashes = array_values( $manifest['files'] );
		sort( $hashes, SORT_STRING );

		$expected_tree_hash = strtolower( trim( (string) $manifest['tree_hash'] ) );
		$actual_tree_hash   = hash( 'sha256', implode( '', $hashes ) );

		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_tree_hash ) || ! hash_equals( $expected_tree_hash, $actual_tree_hash ) ) {
			nxtaf_pro_set_integrity_block_state( 'Tree hash mismatch.' );
			return;
		}

		nxtaf_pro_clear_integrity_block_state();

		if ( ! defined( 'NXTAF_PRO_VERIFIED' ) ) {
			define( 'NXTAF_PRO_VERIFIED', true );
		}
	}
}

if ( ! function_exists( 'nxtaf_maybe_run_integrity_check_once' ) ) {
	/**
	 * Run the Pro integrity check once per short transient window.
	 *
	 * @return void
	 */
	function nxtaf_maybe_run_integrity_check_once() {
		if ( nxtaf_pro_should_bypass_integrity_check() ) {
			nxtaf_pro_clear_integrity_block_state();
			return;
		}

		if ( ! nxtaf_is_pro_active() ) {
			nxtaf_pro_clear_integrity_block_state();
			return;
		}

		if ( get_transient( 'nxtaf_pro_integrity_guard' ) ) {
			return;
		}

		set_transient( 'nxtaf_pro_integrity_guard', 1, MINUTE_IN_SECONDS );
		nxtaf_run_integrity_check();
	}
}

if ( ! function_exists( 'nxtaf_pro_integrity_ensure_schedule' ) ) {
	/**
	 * Ensure the periodic Pro integrity check is scheduled.
	 *
	 * @return void
	 */
	function nxtaf_pro_integrity_ensure_schedule() {
		if ( ! wp_next_scheduled( 'nxtaf_pro_integrity_daily' ) ) {
			wp_schedule_event( time(), 'daily', 'nxtaf_pro_integrity_daily' );
		}
	}
}

if ( ! function_exists( 'nxtaf_pro_integrity_activate' ) ) {
	/**
	 * Activate Pro integrity scheduling from Free.
	 *
	 * @return void
	 */
	function nxtaf_pro_integrity_activate() {
		nxtaf_pro_integrity_ensure_schedule();
		nxtaf_run_integrity_check();
	}
}

if ( ! function_exists( 'nxtaf_pro_integrity_deactivate' ) ) {
	/**
	 * Clear Free-owned Pro integrity schedules.
	 *
	 * @return void
	 */
	function nxtaf_pro_integrity_deactivate() {
		delete_transient( 'nxtaf_pro_integrity_guard' );
		wp_clear_scheduled_hook( 'nxtaf_pro_integrity_daily' );
	}
}

add_action( 'plugins_loaded', 'nxtaf_pro_integrity_ensure_schedule', 1 );
add_action( 'plugins_loaded', 'nxtaf_maybe_run_integrity_check_once', 1 );
add_action( 'nxtaf_pro_integrity_daily', 'nxtaf_run_integrity_check' );
add_action( 'admin_notices', 'nxtaf_pro_integrity_block_notice' );

if ( defined( 'NXTAF_FILE' ) ) {
	register_activation_hook( NXTAF_FILE, 'nxtaf_pro_integrity_activate' );
	register_deactivation_hook( NXTAF_FILE, 'nxtaf_pro_integrity_deactivate' );
}
