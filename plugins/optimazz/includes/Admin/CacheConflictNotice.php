<?php
/**
 * Site-wide notice when another plugin owns advanced-cache.php while the
 * Optimazz page cache is switched on — so the admin learns that page caching
 * is not actually running, wherever they are in wp-admin, with one-click fixes.
 *
 * @package Optimazz
 */

namespace Optimazz\Admin;

use Optimazz\Core\Settings;
use Optimazz\Modules\Cache\Dropin;
use Optimazz\Modules\Cache\Manager;

defined( 'ABSPATH' ) || exit;

class CacheConflictNotice {

	/**
	 * User meta holding the fingerprint of the drop-in the user dismissed.
	 */
	const DISMISS_META = 'optimazz_conflict_dismissed';

	/**
	 * @var Settings
	 */
	private $settings;

	/**
	 * @param Settings $settings Settings service.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_optimazz_conflict_takeover', array( $this, 'do_takeover' ) );
		add_action( 'admin_post_optimazz_conflict_deactivate', array( $this, 'do_deactivate' ) );
		add_action( 'admin_post_optimazz_conflict_dismiss', array( $this, 'do_dismiss' ) );
	}

	/**
	 * Fingerprint of the current drop-in, so a dismissal only hides THIS
	 * conflict — if a different plugin later takes the file, it shows again.
	 *
	 * @return string
	 */
	private function fingerprint() {
		return md5( (string) @file_get_contents( Dropin::DROPIN_PATH, false, null, 0, 2048 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
	}

	/**
	 * @return void
	 */
	public function render() {
		if ( is_multisite() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cache = $this->settings->for_module( 'cache' );
		if ( empty( $cache['enabled'] ) ) {
			return; // Optimazz page cache is off — letting another plugin cache is fine.
		}

		// Result of a button click (set by our own nonce-verified redirect).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
		$result = isset( $_GET['optimazz_conflict'] ) ? sanitize_key( wp_unslash( $_GET['optimazz_conflict'] ) ) : '';
		if ( 'ok' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p><strong>Optimazz:</strong> '
				. esc_html__( 'Optimazz is now handling page caching.', 'optimazz' ) . '</p></div>';
		} elseif ( 'failed' === $result ) {
			echo '<div class="notice notice-error is-dismissible"><p><strong>Optimazz:</strong> '
				. esc_html__( 'Could not replace advanced-cache.php. Make the wp-content folder and wp-config.php writable, then try again.', 'optimazz' ) . '</p></div>';
		}

		$owner = Dropin::conflict_owner();
		if ( null === $owner ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISS_META, true ) === $this->fingerprint() ) {
			return;
		}

		$name = '' !== $owner['name'] ? $owner['name'] : __( 'Another plugin', 'optimazz' );

		$takeover = wp_nonce_url( admin_url( 'admin-post.php?action=optimazz_conflict_takeover' ), 'optimazz_conflict_takeover' );
		$dismiss  = wp_nonce_url( admin_url( 'admin-post.php?action=optimazz_conflict_dismiss' ), 'optimazz_conflict_dismiss' );

		echo '<div class="notice notice-warning"><p><strong>Optimazz:</strong> ';
		printf(
			/* translators: %s: name of the other caching plugin, e.g. "WP Rocket". */
			esc_html__( '%s is controlling page caching (advanced-cache.php), so the Optimazz page cache is not active. Use one caching plugin at a time.', 'optimazz' ),
			'<strong>' . esc_html( $name ) . '</strong>'
		);
		echo '</p><p>';
		if ( '' !== $owner['file'] ) {
			$deactivate = wp_nonce_url(
				add_query_arg( 'plugin', rawurlencode( $owner['file'] ), admin_url( 'admin-post.php?action=optimazz_conflict_deactivate' ) ),
				'optimazz_conflict_deactivate'
			);
			/* translators: %s: name of the other caching plugin. */
			$label = sprintf( __( 'Deactivate %s and use Optimazz', 'optimazz' ), $name );
			echo '<a class="button button-primary" href="' . esc_url( $deactivate ) . '">' . esc_html( $label ) . '</a> ';
			echo '<a class="button" href="' . esc_url( $takeover ) . '">' . esc_html__( 'Use Optimazz for caching', 'optimazz' ) . '</a> ';
		} else {
			echo '<a class="button button-primary" href="' . esc_url( $takeover ) . '">' . esc_html__( 'Use Optimazz for caching', 'optimazz' ) . '</a> ';
		}
		echo '<a class="button-link" style="margin-left:8px" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Keep the other plugin (hide this)', 'optimazz' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Verify capability + nonce and return where to go back to.
	 *
	 * @param string $action Nonce action.
	 * @return string
	 */
	private function guard( $action ) {
		// Multisite: never take over the shared drop-in or (network-)deactivate
		// another plugin from a site — the same rule as the REST endpoints.
		if ( ! \Optimazz\Core\Settings::server_features_allowed() || ! current_user_can( 'manage_options' ) || ! check_admin_referer( $action ) ) {
			wp_die( esc_html__( 'Not allowed.', 'optimazz' ) );
		}
		$back = wp_get_referer() ? wp_get_referer() : admin_url();
		return remove_query_arg( 'optimazz_conflict', $back );
	}

	/**
	 * Replace the other plugin's drop-in with ours.
	 *
	 * @return void
	 */
	public function do_takeover() {
		$back = $this->guard( 'optimazz_conflict_takeover' );
		$ok   = Dropin::take_over();
		if ( $ok ) {
			Manager::purge_and_rewarm();
		}
		wp_safe_redirect( add_query_arg( 'optimazz_conflict', $ok ? 'ok' : 'failed', $back ) );
		exit;
	}

	/**
	 * Deactivate the owning cache plugin (known cache plugins only), then take over.
	 *
	 * @return void
	 */
	public function do_deactivate() {
		$back   = $this->guard( 'optimazz_conflict_deactivate' );
		$plugin = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in guard().
		if ( '' === $plugin || '' === Dropin::known_cache_plugin_name( $plugin ) ) {
			wp_die( esc_html__( 'Not allowed.', 'optimazz' ) );
		}
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins( $plugin );
		$ok = Dropin::take_over(); // Reclaim the drop-in the other plugin left behind.
		if ( $ok ) {
			Manager::purge_and_rewarm();
		}
		wp_safe_redirect( add_query_arg( 'optimazz_conflict', $ok ? 'ok' : 'failed', $back ) );
		exit;
	}

	/**
	 * Hide the notice for this user until a different drop-in appears.
	 *
	 * @return void
	 */
	public function do_dismiss() {
		$back = $this->guard( 'optimazz_conflict_dismiss' );
		update_user_meta( get_current_user_id(), self::DISMISS_META, $this->fingerprint() );
		wp_safe_redirect( $back );
		exit;
	}
}
