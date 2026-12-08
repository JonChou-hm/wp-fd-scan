<?php
namespace Attic\Multisite;

use Attic\Admin\Menu;
use Attic\Support\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Multisite network admin support.
 *
 * Shows the latest per-site scan results across the network and drives a
 * network scan one site per request.
 *
 * Attic's tables are per-site, so every read here has to be done in the
 * target site's context. Building table names by hand
 * ("{$base_prefix}{$blog_id}_attic_scans") is wrong for the main site, whose
 * tables carry no numeric segment at all, and it silently queries missing
 * tables on any site that has never scanned. switch_to_blog() gives $wpdb
 * the right prefix for free, so that is what this class uses.
 */
final class NetworkAdmin {

	public const CAPABILITY = 'manage_network_options';

	public static function init(): void {
		if ( ! is_multisite() ) {
			return;
		}

		add_action( 'network_admin_menu', [ self::class, 'register_menu' ] );
		add_action( 'wp_ajax_attic_network_scan', [ self::class, 'ajax_scan' ] );
	}

	public static function register_menu(): void {
		add_submenu_page(
			'settings.php',
			__( 'Attic — Network Audit', 'attic-safe-database-audit' ),
			__( 'Attic', 'attic-safe-database-audit' ),
			self::CAPABILITY,
			'attic-network',
			[ self::class, 'render_page' ]
		);
	}

	/** @return int[] Blog ids of every live site in the network. */
	private static function site_ids(): array {
		return array_map(
			'intval',
			get_sites( [
				'spam'     => 0,
				'deleted'  => 0,
				'archived' => 0,
				'number'   => 0,
				'fields'   => 'ids',
			] )
		);
	}

	/**
	 * Has this site ever been set up by Attic? A site that has not scanned
	 * has no tables, and querying them logs database errors.
	 */
	private static function has_tables(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection; there is no core API for it.
		return (bool) $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'attic_scans' ) )
		);
	}

	public static function render_page(): void {
		if ( ! is_multisite() || ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Permission denied.', 'attic-safe-database-audit' ) );
		}

		$sites = self::get_sites_with_scans();
		?>
		<div class="wrap attic-wrap">
			<h1><?php esc_html_e( 'Attic — Network Audit', 'attic-safe-database-audit' ); ?></h1>

			<div class="attic-network-actions">
				<button type="button" class="button button-primary" id="attic-network-scan"
					data-sites="<?php echo esc_attr( (string) count( $sites ) ); ?>">
					<?php esc_html_e( 'Run network scan', 'attic-safe-database-audit' ); ?>
				</button>
				<p class="description">
					<?php esc_html_e( 'Scans each site in the network, one site per request. Findings are stored per-site. Leave this page open until it finishes.', 'attic-safe-database-audit' ); ?>
				</p>
			</div>

			<div id="attic-network-progress" class="attic-progress" hidden>
				<div class="attic-progress__bar"><div class="attic-progress__fill"></div></div>
				<p class="attic-progress__label" aria-live="polite"></p>
			</div>

			<h2><?php esc_html_e( 'Site overview', 'attic-safe-database-audit' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Site', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Last scan', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Findings', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Autoload', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Status', 'attic-safe-database-audit' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $sites ) : ?>
					<tr>
						<td colspan="5"><?php esc_html_e( 'No sites found.', 'attic-safe-database-audit' ); ?></td>
					</tr>
				<?php endif; ?>
				<?php foreach ( $sites as $site ) : ?>
					<tr>
						<td>
							<strong><?php echo esc_html( $site['name'] ); ?></strong>
							<br><small><?php echo esc_html( $site['domain'] ); ?></small>
						</td>
						<td>
							<?php if ( $site['scanned'] ) : ?>
								<a href="<?php echo esc_url( $site['findings_url'] ); ?>">
									<?php echo esc_html( $site['last_scan_date'] ); ?>
								</a>
							<?php else : ?>
								<em><?php esc_html_e( 'never scanned', 'attic-safe-database-audit' ); ?></em>
							<?php endif; ?>
						</td>
						<td><?php echo $site['scanned'] ? (int) $site['findings_count'] : '—'; ?></td>
						<td><?php echo esc_html( $site['autoload_size'] ); ?></td>
						<td>
							<?php if ( $site['scanned'] ) : ?>
								<span class="attic-chip attic-chip--<?php echo esc_attr( $site['tone'] ); ?>">
									<?php echo esc_html( $site['status_label'] ); ?>
								</span>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Aggregated totals', 'attic-safe-database-audit' ); ?></h2>
			<?php self::render_totals( $sites ); ?>
		</div>
		<?php
	}

	/**
	 * Latest scan data for every site, read in each site's own context.
	 *
	 * @return array<int,array>
	 */
	private static function get_sites_with_scans(): array {
		global $wpdb;

		$sites = [];

		foreach ( self::site_ids() as $blog_id ) {
			switch_to_blog( $blog_id );

			$scanned        = self::has_tables();
			$bytes          = 0;
			$count          = 0;
			$findings_count = 0;
			$finished_at    = '';
			$scan_id        = 0;

			if ( $scanned ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables in the switched site's context; latest scan only.
				$scan = $wpdb->get_row(
					"SELECT id, finished_at, stats FROM {$wpdb->prefix}attic_scans
					WHERE status = 'done' ORDER BY id DESC LIMIT 1"
				);

				if ( $scan ) {
					$stats       = json_decode( (string) $scan->stats, true );
					$stats       = is_array( $stats ) ? $stats : [];
					$bytes       = (int) ( $stats['autoload_bloat']['total_bytes'] ?? 0 );
					$count       = (int) ( $stats['autoload_bloat']['total_count'] ?? 0 );
					$finished_at = (string) $scan->finished_at;
					$scan_id     = (int) $scan->id;

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; open findings for this site.
					$findings_count = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COUNT(*) FROM {$wpdb->prefix}attic_findings
							WHERE state = 'open' AND scan_id = %d",
							$scan_id
						)
					);
				} else {
					$scanned = false;
				}
			}

			$limit = 800 * 1024;

			$sites[] = [
				'blog_id'        => $blog_id,
				'name'           => (string) get_bloginfo( 'name' ),
				'domain'         => (string) home_url( '/' ),
				'scanned'        => $scanned,
				'last_scan_date' => $finished_at ?: '—',
				'findings_url'   => admin_url( 'tools.php?page=' . Menu::PAGE_SLUG . '&view=findings&scan=' . $scan_id ),
				'findings_count' => $findings_count,
				'autoload_bytes' => $bytes,
				'autoload_count' => $count,
				'autoload_size'  => $bytes > 0 ? size_format( $bytes ) : '—',
				'tone'           => $bytes >= $limit ? 'bad' : 'ok',
				'status_label'   => $bytes >= $limit
					? __( 'Over limit', 'attic-safe-database-audit' )
					: __( 'OK', 'attic-safe-database-audit' ),
			];

			restore_current_blog();
		}

		return $sites;
	}

	/**
	 * @param array<int,array> $sites
	 */
	private static function render_totals( array $sites ): void {
		$total_bytes    = 0;
		$total_options  = 0;
		$total_findings = 0;
		$scanned_sites  = 0;

		foreach ( $sites as $site ) {
			if ( empty( $site['scanned'] ) ) {
				continue;
			}
			++$scanned_sites;
			$total_bytes    += (int) $site['autoload_bytes'];
			$total_options  += (int) $site['autoload_count'];
			$total_findings += (int) $site['findings_count'];
		}

		$limit = 800 * 1024;
		?>
		<div class="attic-aggregate">
			<span class="attic-chip attic-chip--<?php echo esc_attr( $total_bytes >= $limit ? 'bad' : 'ok' ); ?>">
				<?php echo esc_html( size_format( $total_bytes ) ); ?>
			</span>
			<?php
			printf(
				/* translators: 1: option count, 2: scanned site count, 3: findings count */
				esc_html__( 'autoloaded across %1$s options on %2$s scanned site(s), %3$s open findings.', 'attic-safe-database-audit' ),
				esc_html( number_format_i18n( $total_options ) ),
				esc_html( number_format_i18n( $scanned_sites ) ),
				esc_html( number_format_i18n( $total_findings ) )
			);
			?>
		</div>
		<?php
	}

	/**
	 * Scan ONE site per request and report where the caller should resume.
	 *
	 * The previous version looped every site to completion inside a single
	 * AJAX request, which cannot finish on any real network before PHP's
	 * execution limit kills it.
	 */
	public static function ajax_scan(): void {
		check_ajax_referer( 'attic_admin', 'nonce' );

		if ( ! is_multisite() || ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
		}

		$site_ids = self::site_ids();
		if ( ! $site_ids ) {
			wp_send_json_error( [ 'message' => 'no_sites' ], 404 );
		}

		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;

		if ( $index >= count( $site_ids ) ) {
			wp_send_json_success( [
				'done'    => true,
				'index'   => count( $site_ids ),
				'total'   => count( $site_ids ),
			] );
		}

		$blog_id = $site_ids[ $index ];

		switch_to_blog( $blog_id );

		// A site that has never run Attic has no tables yet.
		Schema::init();

		$scan_id = \Attic\Scan\Scanner::run_to_completion();
		$name    = (string) get_bloginfo( 'name' );

		restore_current_blog();

		wp_send_json_success( [
			'done'      => $index + 1 >= count( $site_ids ),
			'index'     => $index + 1,
			'total'     => count( $site_ids ),
			'blog_id'   => $blog_id,
			'site_name' => $name,
			'scan_id'   => $scan_id,
			'completed' => $scan_id > 0,
		] );
	}
}
