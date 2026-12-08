<?php
namespace Attic\Admin;

use Attic\Support\Caps;
use Attic\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class ScanPage {

	public static function render(): void {
		if ( ! Caps::current_user_can() ) {
			wp_die( esc_html__( 'You do not have permission to run Attic scans.', 'attic-safe-database-audit' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET param switching between read-only views.
		switch ( sanitize_key( (string) ( $_GET['view'] ?? '' ) ) ) {
			case 'findings':
				self::render_findings();
				break;
			case 'quarantine':
				QuarantinePage::render();
				break;
			case 'settings':
				SettingsPage::render();
				break;
			default:
				self::render_scan();
		}
	}

	/**
	 * Bulk actions from the findings table. Runs on the page's load- hook,
	 * before any admin output, so the redirect afterwards can still be sent.
	 */
	public static function handle_bulk(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET param; the POST below is nonce-checked.
		if ( 'findings' !== sanitize_key( (string) ( $_GET['view'] ?? '' ) ) || ! Caps::current_user_can() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only server variable compared against a literal.
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST'
			&& ( isset( $_POST['action'] ) || isset( $_POST['action2'] ) ) ) {
			// Nonce verified before any form data is read.
			check_admin_referer( 'bulk-findings' );

			// WP_List_Table renders the bulk dropdown twice, as `action` and
			// `action2`; the unused one submits '-1'. Reading only `action`
			// made the bottom dropdown a silent no-op.
			$action  = sanitize_key( wp_unslash( $_POST['action'] ?? '-1' ) );
			$action2 = sanitize_key( wp_unslash( $_POST['action2'] ?? '-1' ) );
			$action  = '-1' !== $action ? $action : $action2;

			if ( 'quarantine' === $action ) {
				$ids = array_map( 'absint', (array) ( $_POST['finding_ids'] ?? [] ) );
				$ids = array_values( array_filter( $ids ) );
				if ( $ids ) {
					$result = \Attic\Quarantine\Quarantine::quarantine_finding_ids(
						$ids,
						sanitize_text_field( wp_unslash( $_POST['note2'] ?? '' ) )
					);
					wp_safe_redirect(
						add_query_arg(
							[
								'page'        => Menu::PAGE_SLUG,
								'view'        => 'findings',
								'scan'        => isset( $_GET['scan'] ) ? absint( wp_unslash( $_GET['scan'] ) ) : null,
								'quarantined' => $result['quarantined'],
								'skipped'     => $result['skipped'],
								'batch'       => $result['batch_id'],
							],
							admin_url( 'tools.php' )
						)
					);
					exit;
				}
			}
		}
	}

	private static function render_findings(): void {
		global $wpdb;

		$table = new FindingsTable();
		$table->prepare_items();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET notice params.
		if ( isset( $_GET['quarantined'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET notice params.
			$count   = absint( wp_unslash( $_GET['quarantined'] ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET notice params.
			$skipped = absint( wp_unslash( $_GET['skipped'] ?? 0 ) );

			$purge_on = gmdate(
				'j F Y',
				time() + Settings::load()->purge_after_days() * DAY_IN_SECONDS
			);

			$message = $count > 0
				? sprintf(
					/* translators: 1: count, 2: date */
					__( 'Quarantined %1$d item(s). Restorable from Quarantine until %2$s.', 'attic-safe-database-audit' ),
					$count,
					$purge_on
				)
				: __( 'Nothing was quarantined.', 'attic-safe-database-audit' );

			// Skips are normal — the item was already gone, or its parent row
			// came back between the scan and the action. Saying so beats an
			// unexplained "0 items".
			if ( $skipped > 0 ) {
				$message .= ' ' . sprintf(
					/* translators: %d: count of skipped items */
					_n(
						'%d item was skipped because it no longer matched the finding (already removed, or restored since the scan).',
						'%d items were skipped because they no longer matched their findings (already removed, or restored since the scan).',
						$skipped,
						'attic-safe-database-audit'
					),
					$skipped
				);
			}

			printf(
				'<div class="notice notice-%1$s"><p>%2$s</p></div>',
				esc_attr( $count > 0 ? 'success' : 'warning' ),
				esc_html( $message )
			);
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Attic — Findings', 'attic-safe-database-audit' ); ?></h1>
			<p>
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . Menu::PAGE_SLUG ) ); ?>">
					<?php esc_html_e( '← Back to scan', 'attic-safe-database-audit' ); ?>
				</a>
				&nbsp;|&nbsp;
				<a href="<?php echo esc_url( \Attic\Admin\QuarantinePage::url() ); ?>">
					<?php esc_html_e( 'Quarantine', 'attic-safe-database-audit' ); ?>
				</a>
			</p>
			<form method="post">
				<input type="hidden" name="page" value="<?php echo esc_attr( Menu::PAGE_SLUG ); ?>" />
				<input type="hidden" name="view" value="findings" />
				<input type="hidden" name="scan" value="<?php echo esc_attr( (string) absint( wp_unslash( $_GET['scan'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET param. ?>" />
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	private static function render_scan(): void {
		$floor = Settings::load()->autoload_size_floor();
		?>
		<div class="wrap attic-wrap">
			<h1><?php esc_html_e( 'Attic — Database Audit', 'attic-safe-database-audit' ); ?></h1>

			<?php self::autoload_chip(); ?>

			<?php self::trend_chart(); ?>

			<div class="attic-card">
				<h2><?php esc_html_e( 'Autoloaded options', 'attic-safe-database-audit' ); ?></h2>
				<p class="attic-muted">
					<?php
					printf(
						/* translators: %s: size threshold in KB */
						esc_html__( 'A read-only scan. Nothing changes until you take an explicit, confirmed action. Flags autoloaded options above %s KB and reports the aggregate against the 800 KB line in Site Health.', 'attic-safe-database-audit' ),
						esc_html( (string) (int) ( $floor / 1024 ) )
					);
					?>
				</p>

				<p>
					<button type="button" class="button button-primary button-hero" id="attic-start-scan">
						<?php esc_html_e( 'Run scan', 'attic-safe-database-audit' ); ?>
					</button>
					&nbsp;
					<a class="button" href="<?php echo esc_url( admin_url( 'tools.php?page=' . Menu::PAGE_SLUG . '&view=findings' ) ); ?>">
						<?php esc_html_e( 'Findings', 'attic-safe-database-audit' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( QuarantinePage::url() ); ?>">
						<?php esc_html_e( 'Quarantine', 'attic-safe-database-audit' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( SettingsPage::url() ); ?>">
						<?php esc_html_e( 'Settings', 'attic-safe-database-audit' ); ?>
					</a>
				</p>

				<div id="attic-progress" class="attic-progress" hidden>
					<div class="attic-progress__bar"><div class="attic-progress__fill"></div></div>
					<p class="attic-progress__label" aria-live="polite"></p>
					<button type="button" class="button attic-stop-scan" id="attic-stop-scan" hidden>
						<?php esc_html_e( 'Stop scan', 'attic-safe-database-audit' ); ?>
					</button>
				</div>

				<div id="attic-log-wrap" class="attic-log-wrap" hidden>
					<div class="attic-log-header">
						<span class="attic-log-title"><?php esc_html_e( 'Scan Log', 'attic-safe-database-audit' ); ?></span>
						<button type="button" class="button attic-log-clear" id="attic-log-clear">
							<?php esc_html_e( 'Clear', 'attic-safe-database-audit' ); ?>
						</button>
					</div>
					<div id="attic-log" class="attic-log" aria-live="polite"></div>
				</div>

				<div id="attic-summary" class="attic-summary" hidden></div>
			</div>

			<?php self::recent_scans(); ?>
		</div>
		<?php
	}

	/**
	 * The headline number: total autoloaded size against Site Health's
	 * 800 KB line — the one figure users already recognize.
	 */
	private static function autoload_chip(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables; latest completed scan only.
		$stats_json = $wpdb->get_var(
			"SELECT stats FROM {$wpdb->prefix}attic_scans WHERE status = 'done' ORDER BY id DESC LIMIT 1"
		);

		$stats = json_decode( (string) $stats_json, true );
		$total = (int) ( $stats['autoload_bloat']['total_bytes'] ?? 0 );
		if ( $total <= 0 ) {
			return;
		}

		$count  = (int) ( $stats['autoload_bloat']['total_count'] ?? 0 );
		$limit  = 800 * 1024;
		$tone   = $total >= $limit ? 'bad' : 'ok';
		$label  = $total >= $limit
			? __( 'over Site Health limit', 'attic-safe-database-audit' )
			: __( 'within Site Health limit', 'attic-safe-database-audit' );

		printf(
			'<div id="attic-summary-chip" class="attic-aggregate" data-total="%1$d" data-count="%2$d">
				<span class="attic-chip attic-chip--%3$s">%4$s</span>
				%5$s
			</div>',
			esc_attr( (string) $total ),
			esc_attr( (string) $count ),
			esc_attr( $tone ),
			esc_html( size_format( $total ) . ' — ' . $label ),
			sprintf(
				/* translators: 1: option count */
				esc_html__( 'autoloaded across %s options on the last scan.', 'attic-safe-database-audit' ),
				esc_html( number_format_i18n( $count ) )
			)
		);
	}

	private static function recent_scans(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables; no core API reaches custom rows.
		$scans = $wpdb->get_results(
			"SELECT id, started_at, finished_at, status FROM {$wpdb->prefix}attic_scans ORDER BY id DESC LIMIT 5"
		);

		if ( ! $scans ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Recent scans', 'attic-safe-database-audit' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Scan', 'attic-safe-database-audit' ); ?></th>
					<th><?php esc_html_e( 'Started', 'attic-safe-database-audit' ); ?></th>
					<th><?php esc_html_e( 'Finished', 'attic-safe-database-audit' ); ?></th>
					<th><?php esc_html_e( 'Status', 'attic-safe-database-audit' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $scans as $scan ) : ?>
				<tr>
					<td>
						<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . Menu::PAGE_SLUG . '&view=findings&scan=' . (int) $scan->id ) ); ?>">
							#<?php echo (int) $scan->id; ?>
						</a>
					</td>
					<td><?php echo esc_html( $scan->started_at ); ?></td>
					<td><?php echo esc_html( $scan->finished_at ?? '—' ); ?></td>
					<td><?php echo esc_html( $scan->status ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render the trend chart for autoload bytes over recent scans.
	 */
	private static function trend_chart(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables; last 10 scans for trend.
		$scans = $wpdb->get_results(
			"SELECT id, finished_at, stats
			FROM {$wpdb->prefix}attic_scans
			WHERE status = 'done'
			ORDER BY id DESC
			LIMIT 10"
		);

		if ( ! $scans || count( $scans ) < 2 ) {
			return;
		}

		$scans = array_reverse( $scans );

		$labels = [];
		$data   = [];
		$counts = [];

		foreach ( $scans as $scan ) {
			$stats = json_decode( (string) $scan->stats, true ) ?? [];
			$bytes = (int) ( $stats['autoload_bloat']['total_bytes'] ?? 0 );
			$count = (int) ( $stats['autoload_bloat']['total_count'] ?? 0 );

			$labels[] = '#' . $scan->id;
			$data[]   = $bytes;
			$counts[] = $count;
		}

		// Calculate trend direction.
		$first = $data[0];
		$last  = end( $data );
		$delta = $last - $first;
		$pct   = $first > 0 ? abs( $delta / $first * 100 ) : 0;

		if ( abs( $delta ) < 1024 ) {
			$trend      = 'stable';
			$trend_icon = '→';
			$trend_text = __( 'Stable', 'attic-safe-database-audit' );
		} elseif ( $delta > 0 ) {
			$trend      = 'up';
			$trend_icon = '↑';
			$trend_text = sprintf(
				/* translators: 1: percentage */
				__( 'Up %1$s%%', 'attic-safe-database-audit' ),
				number_format( $pct, 0 )
			);
		} else {
			$trend      = 'down';
			$trend_icon = '↓';
			$trend_text = sprintf(
				/* translators: 1: percentage */
				__( 'Down %1$s%%', 'attic-safe-database-audit' ),
				number_format( $pct, 0 )
			);
		}

		$chart_data = [
			'labels' => $labels,
			'data'   => $data,
			'counts' => $counts,
		];
		?>
		<div class="attic-trend">
			<div class="attic-trend__header">
				<h2><?php esc_html_e( 'Autoload trend', 'attic-safe-database-audit' ); ?></h2>
				<span class="attic-trend__indicator attic-trend__indicator--<?php echo esc_attr( $trend ); ?>">
					<?php echo esc_html( $trend_icon . ' ' . $trend_text ); ?>
				</span>
			</div>
			<div class="attic-trend__chart-wrap">
				<canvas id="attic-trend-chart" height="200"></canvas>
			</div>
			<div class="attic-trend__actions">
				<button type="button" class="button attic-trend__export-chart" id="attic-export-chart">
					<?php esc_html_e( 'Export chart (PNG)', 'attic-safe-database-audit' ); ?>
				</button>
				<button type="button" class="button attic-trend__export-table" id="attic-export-table">
					<?php esc_html_e( 'Export table (CSV)', 'attic-safe-database-audit' ); ?>
				</button>
			</div>
			<script>
				var AtticChart = <?php echo wp_json_encode( $chart_data ); ?>;
			</script>
		</div>
		<?php
	}
}
