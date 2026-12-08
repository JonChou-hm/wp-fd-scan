<?php
/**
 * State-changing admin requests: scan controls, row/bulk actions, reset, AJAX ticks.
 *
 * Every handler checks the capability and a nonce before doing anything.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Cron\Scheduler;
use Linkastra\BrokenLinkScanner\Jobs\JobManager;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin request handlers.
 */
final class Actions {

	/** Action name for admin-post.php. */
	const POST_ACTION = 'linkastra_bls_action';

	/** AJAX action name. */
	const AJAX_ACTION = 'linkastra_bls_tick';

	/** Nonce action for AJAX. */
	const AJAX_NONCE = 'linkastra_bls_ajax';

	/** List-table bulk nonce action (WP_List_Table uses "bulk-{plural}"). */
	const BULK_NONCE = 'bulk-linkastra-results';

	/** Scan-level actions (one nonce each: "linkastra_bls_{do}"). */
	const SCAN_ACTIONS = array( 'start', 'pause', 'resume', 'cancel', 'recheck_broken', 'recheck_unverified', 'reset' );

	/** Per-URL actions (nonce "linkastra_bls_{do}_{url_id}"). */
	const URL_ACTIONS = array( 'recheck_url', 'ignore_url', 'unignore_url' );

	/** Bulk actions. */
	const BULK_ACTIONS = array( 'recheck', 'ignore', 'unignore', 'export' );

	/** Action name for CSV downloads via admin-post.php. */
	const EXPORT_ACTION = 'linkastra_bls_export';

	/** Nonce action for CSV downloads. */
	const EXPORT_NONCE = 'linkastra_bls_export';

	/** Longest AJAX batch, seconds (keeps requests well under proxy timeouts). */
	const AJAX_MAX_SECONDS = 15;

	/** How long one AJAX call keeps starting request-free batches, seconds. */
	const AJAX_LOOP_SECONDS = 6;

	/**
	 * Job manager.
	 *
	 * @var JobManager
	 */
	private $jobs;

	/**
	 * Constructor.
	 *
	 * @param JobManager|null $jobs Job manager.
	 */
	public function __construct( $jobs = null ) {
		$this->jobs = $jobs ? $jobs : new JobManager();
	}

	/**
	 * Register handlers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::POST_ACTION, array( $this, 'handle_post' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'handle_ajax' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export' ) );
	}

	/**
	 * CSV download URL for the given filters (nonce included).
	 *
	 * @param array $filters Filters from ResultFilters::from_request().
	 * @param bool  $all     Ignore filters and export every row of the report.
	 * @return string Unescaped URL.
	 */
	public static function export_url( array $filters, $all = false ) {
		$args = array_merge(
			array( 'action' => self::EXPORT_ACTION ),
			$all ? array() : ResultFilters::to_query( $filters )
		);

		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::EXPORT_NONCE );
	}

	/**
	 * Download the current view (or everything) as CSV (admin-post handler).
	 *
	 * @return void
	 */
	public function handle_export() {
		if ( ! current_user_can( AdminPage::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'linkastra-broken-link-scanner' ), 403 );
		}

		check_admin_referer( self::EXPORT_NONCE );

		$this->send_csv( ResultFilters::from_request(), array() );
	}

	/**
	 * Stream a CSV download and end the request.
	 *
	 * @param array $filters Filters.
	 * @param int[] $url_ids Only these URLs (bulk "Export selected"); empty = all matching.
	 * @return void
	 */
	public function send_csv( array $filters, array $url_ids ) {
		$job_id = Status::report_job_id();

		if ( ! $job_id ) {
			wp_die( esc_html__( 'There are no scan results to export yet.', 'linkastra-broken-link-scanner' ), 404 );
		}

		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}

		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . \Linkastra\BrokenLinkScanner\Export\CsvExporter::filename( $filters['tab'], array() !== $url_ids ) . '"' );
			header( 'X-Content-Type-Options: nosniff' );
		}

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Response stream.

		( new \Linkastra\BrokenLinkScanner\Export\CsvExporter() )->write(
			$out,
			array_merge(
				$filters,
				array(
					'job_id'  => $job_id,
					'url_ids' => $url_ids,
				)
			)
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Response stream.

		/**
		 * Filters whether the request ends after a CSV download (tests turn this off).
		 *
		 * @param bool $exit Default true.
		 */
		if ( apply_filters( 'linkastra_bls_exit_after_export', true ) ) {
			exit;
		}
	}

	/**
	 * URL to trigger a scan-level or per-URL action (nonce included).
	 *
	 * @param string $command     Action.
	 * @param int    $url_id URL ID for per-URL actions.
	 * @return string Unescaped URL.
	 */
	public static function url( $command, $url_id = 0 ) {
		$args = array(
			'action' => self::POST_ACTION,
			'do'     => $command,
		);

		if ( $url_id ) {
			$args['url_id'] = (int) $url_id;
		}

		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::nonce_action( $command, $url_id ) );
	}

	/**
	 * Nonce action for an action.
	 *
	 * @param string $command     Action.
	 * @param int    $url_id URL ID.
	 * @return string
	 */
	public static function nonce_action( $command, $url_id = 0 ) {
		return 'linkastra_bls_' . $command . ( $url_id ? '_' . (int) $url_id : '' );
	}

	/**
	 * Handle an admin-post request.
	 *
	 * @return void
	 */
	public function handle_post() {
		if ( ! current_user_can( AdminPage::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'linkastra-broken-link-scanner' ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below per action.
		$command = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$url_id  = isset( $_REQUEST['url_id'] ) ? \Linkastra\BrokenLinkScanner\Support\Ids::one( sanitize_text_field( wp_unslash( $_REQUEST['url_id'] ) ) ) : 0;
		// phpcs:enable

		if ( in_array( $command, self::URL_ACTIONS, true ) && $url_id ) {
			check_admin_referer( self::nonce_action( $command, $url_id ) );
			$result = $this->run_url_action( $command, array( $url_id ) );
		} elseif ( in_array( $command, self::SCAN_ACTIONS, true ) ) {
			check_admin_referer( self::nonce_action( $command ) );
			$confirmed = ! empty( $_POST['confirm'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified on the line above.
			$result    = $this->run_scan_action( $command, $confirmed );
		} else {
			wp_die( esc_html__( 'Unknown action.', 'linkastra-broken-link-scanner' ), 400 );
		}

		$this->redirect( $result );
	}

	/**
	 * Run a scan-level action.
	 *
	 * @param string $command        Action.
	 * @param bool   $confirmed Whether the confirmation box was ticked (reset).
	 * @return array{0:string, 1:int} Notice code and count.
	 */
	public function run_scan_action( $command, $confirmed = false ) {
		Status::flush();

		switch ( $command ) {
			case 'start':
				$r = $this->jobs->start( 'manual' );
				Scheduler::kick();
				return array( $r['created'] ? 'started' : 'already_running', 0 );

			case 'pause':
				return array( $this->jobs->pause() ? 'paused' : 'nothing_to_pause', 0 );

			case 'resume':
				$ok = $this->jobs->resume();
				if ( $ok ) {
					Scheduler::kick();
				}
				return array( $ok ? 'resumed' : 'nothing_to_resume', 0 );

			case 'cancel':
				return array( $this->jobs->cancel() ? 'cancelled' : 'nothing_to_cancel', 0 );

			case 'recheck_broken':
				$n = $this->jobs->recheck_statuses( array( 'broken' ) );
				Scheduler::kick();
				return array( 'rechecking', $n );

			case 'recheck_unverified':
				$n = $this->jobs->recheck_statuses( array( 'unverified', 'server_error' ) );
				Scheduler::kick();
				return array( 'rechecking', $n );

			case 'reset':
				if ( ! $confirmed ) {
					return array( 'reset_unconfirmed', 0 );
				}
				return array( $this->jobs->reset_all() ? 'reset' : 'reset_while_active', 0 );
		}//end switch

		return array( '', 0 );
	}

	/**
	 * Run a per-URL or bulk action.
	 *
	 * @param string $command      recheck_url|ignore_url|unignore_url (or bulk recheck|ignore|unignore).
	 * @param int[]  $url_ids URL IDs.
	 * @return array{0:string, 1:int}
	 */
	public function run_url_action( $command, array $url_ids ) {
		$ids = \Linkastra\BrokenLinkScanner\Support\Ids::many( $url_ids );

		if ( array() === $ids ) {
			return array( 'none_selected', 0 );
		}

		Status::flush();

		switch ( preg_replace( '/_url$/', '', $command ) ) {
			case 'recheck':
				$n = $this->jobs->recheck_urls( $ids );
				Scheduler::kick();
				return array( 'rechecking', $n );

			case 'ignore':
				return array( 'ignored', $this->jobs->set_ignored( $ids, true ) );

			case 'unignore':
				$n = $this->jobs->set_ignored( $ids, false );
				if ( $n ) {
					Scheduler::kick();
				}
				return array( 'unignored', $n );
		}

		return array( '', 0 );
	}

	/**
	 * Process a results-table bulk action (runs on load-{screen}, before output).
	 *
	 * @return void
	 */
	public function maybe_bulk() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified before acting.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '-1';
		if ( '-1' === $action || '' === $action ) {
			$action = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '-1';
		}

		if ( ! in_array( $action, self::BULK_ACTIONS, true ) ) {
			return;
		}

		if ( ! current_user_can( AdminPage::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'linkastra-broken-link-scanner' ), 403 );
		}

		check_admin_referer( self::BULK_NONCE );

		$ids = isset( $_REQUEST['url'] ) ? \Linkastra\BrokenLinkScanner\Support\Ids::many( array_map( 'sanitize_text_field', wp_unslash( (array) $_REQUEST['url'] ) ) ) : array();
		// phpcs:enable

		if ( 'export' === $action ) {
			if ( array() === $ids ) {
				$this->redirect( array( 'none_selected', 0 ), true );
			}
			$this->send_csv( ResultFilters::from_request(), $ids );
			return;
		}

		$this->redirect( $this->run_url_action( $action, $ids ), true );
	}

	/**
	 * AJAX: run one short batch (if there is work) and return the status snapshot.
	 *
	 * Lets scans progress while the screen is open, even when WP-Cron is slow or disabled.
	 * The lease prevents overlap with cron, CLI or another open tab.
	 *
	 * @return void
	 */
	public function handle_ajax() {
		if ( ! check_ajax_referer( self::AJAX_NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the page.', 'linkastra-broken-link-scanner' ) ), 403 );
		}

		if ( ! current_user_can( AdminPage::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'linkastra-broken-link-scanner' ) ), 403 );
		}

		$run  = ! empty( $_POST['run'] );
		$tick = null;

		if ( $run && ( $this->jobs->active() || ( new \Linkastra\BrokenLinkScanner\Reports\ReportRepository() )->due_count() > 0 ) ) {
			$seconds = min( self::AJAX_MAX_SECONDS, (int) Settings::get( 'batch_seconds' ) );
			$started = microtime( true );
			$changed = false;

			// Batches that only read content or check own-site links inside WordPress send no request
			// to other websites, so several can run in one call. A batch that did contact other sites
			// ends the call: the next one comes with the next poll, which keeps the per-site limit polite.
			do {
				$tick    = Scheduler::on_run_batch( null, array( 'seconds' => $seconds ) );
				$changed = $changed || $tick['posts'] || $tick['urls'] || 'completed' === $tick['status'];
				$more    = 'running' === $tick['status'] && empty( $tick['requests'] ) && ( $tick['posts'] || $tick['urls'] );
			} while ( $more && microtime( true ) - $started < self::AJAX_LOOP_SECONDS );

			if ( $changed ) {
				Status::flush();
			}
		}

		$status = Status::snapshot();

		// More work if a scan is active, or due links are being processed.
		$processed      = $tick && ( $tick['posts'] || $tick['urls'] || 'locked' === $tick['status'] );
		$status['work'] = $status['active'] || ( $status['due'] > 0 && ( null === $tick || $processed ) );
		$status['tick'] = $tick ? $tick['status'] : '';

		wp_send_json_success( $status );
	}

	/**
	 * Redirect back to the screen with a notice code.
	 *
	 * @param array{0:string, 1:int} $result Notice code and count.
	 * @param bool                   $bulk   Strip list-table action args.
	 * @return void
	 */
	private function redirect( array $result, $bulk = false ) {
		$fallback = add_query_arg( 'page', AdminPage::SLUG, admin_url( 'tools.php' ) );
		$back     = wp_get_referer();
		$back     = $back ? $back : $fallback;
		$back     = remove_query_arg( array( 'linkastra_notice', 'linkastra_n', 'action', 'action2', 'url', '_wpnonce', '_wp_http_referer' ), $back );

		if ( $bulk ) {
			$back = remove_query_arg( array( 'paged' ), $back );
		}

		$back = add_query_arg(
			array(
				'linkastra_notice' => $result[0],
				'linkastra_n'      => (int) $result[1],
			),
			$back
		);

		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Translated message for a notice code (unknown codes → '').
	 *
	 * @param string $code  Notice code.
	 * @param int    $count Count.
	 * @return array{0:string, 1:string} Message and type (success|warning|info).
	 */
	public static function notice( $code, $count ) {
		$n = number_format_i18n( (int) $count );

		$map = array(
			'started'            => array( __( 'Scan started. It runs in the background; progress updates here while this page is open.', 'linkastra-broken-link-scanner' ), 'success' ),
			'already_running'    => array( __( 'A scan is already in progress.', 'linkastra-broken-link-scanner' ), 'info' ),
			'paused'             => array( __( 'Scan paused.', 'linkastra-broken-link-scanner' ), 'success' ),
			'resumed'            => array( __( 'Scan resumed.', 'linkastra-broken-link-scanner' ), 'success' ),
			'cancelled'          => array( __( 'Scan cancelled. The report still shows the last completed scan.', 'linkastra-broken-link-scanner' ), 'success' ),
			'nothing_to_pause'   => array( __( 'There is no running scan to pause.', 'linkastra-broken-link-scanner' ), 'warning' ),
			'nothing_to_resume'  => array( __( 'There is no paused scan to resume.', 'linkastra-broken-link-scanner' ), 'warning' ),
			'nothing_to_cancel'  => array( __( 'There is no scan to cancel.', 'linkastra-broken-link-scanner' ), 'warning' ),
			/* translators: %s: number of links. */
			'rechecking'         => array( sprintf( _n( '%s link will be rechecked shortly.', '%s links will be rechecked shortly.', (int) $count, 'linkastra-broken-link-scanner' ), $n ), 'success' ),
			/* translators: %s: number of links. */
			'ignored'            => array( sprintf( _n( '%s link ignored. It will not be checked or counted.', '%s links ignored. They will not be checked or counted.', (int) $count, 'linkastra-broken-link-scanner' ), $n ), 'success' ),
			/* translators: %s: number of links. */
			'unignored'          => array( sprintf( _n( '%s link is no longer ignored and will be rechecked.', '%s links are no longer ignored and will be rechecked.', (int) $count, 'linkastra-broken-link-scanner' ), $n ), 'success' ),
			'none_selected'      => array( __( 'No links were selected.', 'linkastra-broken-link-scanner' ), 'warning' ),
			'reset'              => array( __( 'All scan results were deleted. Your settings were kept.', 'linkastra-broken-link-scanner' ), 'success' ),
			'reset_unconfirmed'  => array( __( 'Nothing was deleted. Tick the confirmation box to reset all results.', 'linkastra-broken-link-scanner' ), 'warning' ),
			'reset_while_active' => array( __( 'Nothing was deleted: cancel the running scan first.', 'linkastra-broken-link-scanner' ), 'warning' ),
		);

		return isset( $map[ $code ] ) ? $map[ $code ] : array( '', 'info' );
	}
}
