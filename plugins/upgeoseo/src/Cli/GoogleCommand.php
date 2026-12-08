<?php
/**
 * WP-CLI commands for Google index status.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Cli;

use UPGeoSEO\Admin\GoogleColumn;
use UPGeoSEO\Google\Connect;
use UPGeoSEO\Google\Connection;
use UPGeoSEO\Google\Inventory;
use UPGeoSEO\Google\Plans;
use UPGeoSEO\Google\Sync;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the UPGeoSEO connection and Google index status, syncs, checks a post and disconnects.
 */
final class GoogleCommand {

	/**
	 * Registers `wp upgeoseo google`.
	 */
	public static function register(): void {
		WP_CLI::add_command( 'upgeoseo google', self::class );
	}

	/**
	 * Shows the connection, the counts, the budget and the last sync. Never the site token.
	 *
	 * ## EXAMPLES
	 *
	 *     wp upgeoseo google status
	 *
	 * @subcommand status
	 */
	public function status(): void {
		$view = Connection::public_view();
		if ( empty( $view['connected'] ) ) {
			WP_CLI::log( 'Not connected. Connect in Settings → UPGeoSEO → Connection.' );
			return;
		}
		$cache = Sync::cache();
		$state = Sync::state();
		$site  = $cache['site'];
		WP_CLI::log( sprintf( 'Site ID:    %s', $view['site_id'] ) );
		WP_CLI::log( sprintf( 'Property:   %s', $view['property'] ) );
		WP_CLI::log( sprintf( 'Plan:       %s', '' !== $view['plan'] ? Plans::label( $view['plan'] ) : '—' ) );
		WP_CLI::log( sprintf( 'Status:     %s', $view['status'] ) );
		if ( isset( $site['counts'] ) ) {
			WP_CLI::log(
				vsprintf(
					'Counts:     %d indexed, %d not indexed, %d pending, %d unknown, %d errors',
					array_values( $site['counts'] )
				)
			);
		}
		if ( isset( $site['budget'] ) ) {
			WP_CLI::log( sprintf( 'Budget:     %d of %d inspections used today', $site['budget']['used_today'], $site['budget']['daily_limit'] ) );
		}
		WP_CLI::log( sprintf( 'Last sync:  %s', $state['last_run'] ? gmdate( 'Y-m-d H:i:s', $state['last_run'] ) . ' UTC' : 'never' ) );
		if ( '' !== $state['last_error'] ) {
			WP_CLI::log( sprintf( 'Last error: %s', $state['last_error'] ) );
		}
		WP_CLI::log( sprintf( 'Queued:     %d URLs', count( Inventory::queue() ) ) );
	}

	/**
	 * Pulls the latest statuses, the site summary and events now.
	 *
	 * ## EXAMPLES
	 *
	 *     wp upgeoseo google sync
	 */
	public function sync(): void {
		$result = Sync::run();
		if ( '' !== $result['error'] ) {
			WP_CLI::error( $result['error'] );
		}
		WP_CLI::success( sprintf( '%d statuses stored.', $result['stored'] ) );
	}

	/**
	 * Asks Google, through UPGeoSEO, to inspect one post now.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : A post ID or the post's URL.
	 *
	 * ## EXAMPLES
	 *
	 *     wp upgeoseo google inspect 42
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function inspect( $args ): void {
		$target  = (string) ( $args[0] ?? '' );
		$post_id = ctype_digit( $target ) ? (int) $target : url_to_postid( $target );
		if ( ! $post_id || ! get_post( $post_id ) ) {
			WP_CLI::error( 'No such post.' );
		}
		$outcome = GoogleColumn::check( $post_id );
		if ( in_array( $outcome, array( 'not_tracked', 'not_connected', 'failed' ), true ) ) {
			WP_CLI::error( sprintf( 'Not inspected: %s.', $outcome ) );
		}
		WP_CLI::success( sprintf( 'Post %d: %s.', $post_id, $outcome ) );
	}

	/**
	 * Disconnects the site from UPGeoSEO and removes the cached statuses. IndexNow is not affected.
	 *
	 * ## EXAMPLES
	 *
	 *     wp upgeoseo google disconnect
	 */
	public function disconnect(): void {
		if ( ! Connection::is_connected() ) {
			WP_CLI::log( 'Not connected.' );
			return;
		}
		$outcome = Connect::disconnect();
		WP_CLI::success( $outcome['revoked'] ? 'Disconnected; the token is revoked.' : 'Disconnected locally; the token could not be revoked on UPGeoSEO.' );
	}
}
