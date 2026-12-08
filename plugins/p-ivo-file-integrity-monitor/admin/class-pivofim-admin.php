<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin-only logic: menu registration, AJAX handlers, and data prep. No HTML
 * lives here — every page is rendered by including a file from admin/views/
 * via render_view(), which only ever receives plain data, never objects with
 * behavior. Keep it that way so the views stay swappable without touching
 * this file.
 */
class Pivofim_Admin {

	const NONCE_ACTION = 'pivofim_admin_nonce';

	/** Admin screens (WP_Screen ids) the "changes awaiting review" notice may appear on. */
	const NOTICE_SCREENS = array( 'dashboard', 'plugins' );

	/** User meta key: the newest event id whose notice this user has dismissed. */
	const NOTICE_DISMISSED_META = 'pivofim_notice_dismissed_up_to';

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_pending_notice' ) );

		add_action( 'wp_ajax_pivofim_dismiss_notice', array( __CLASS__, 'ajax_dismiss_notice' ) );
		add_action( 'wp_ajax_pivofim_scan_now', array( __CLASS__, 'ajax_scan_now' ) );
		add_action( 'wp_ajax_pivofim_acknowledge_event', array( __CLASS__, 'ajax_acknowledge_event' ) );
		add_action( 'wp_ajax_pivofim_accept_baseline', array( __CLASS__, 'ajax_accept_baseline' ) );
		add_action( 'wp_ajax_pivofim_bulk_matching', array( __CLASS__, 'ajax_bulk_matching' ) );
	}

	/**
	 * Rows processed per AJAX call for the "matching filter" bulk operations
	 * (select-all-matching acknowledge/accept, and delete-accepted) — the
	 * client loops the call until it reports done, same batching philosophy
	 * as the scan itself, so a 5,000+ row operation never tries to happen in
	 * one request/one transaction.
	 */
	const BULK_MATCHING_BATCH_SIZE = 200;

	public static function register_menu() {
		add_menu_page(
			__( 'P-ivo File Integrity Monitor', 'p-ivo-file-integrity-monitor' ),
			__( 'File Integrity', 'p-ivo-file-integrity-monitor' ),
			'manage_options',
			PIVOFIM_ADMIN_SLUG,
			array( __CLASS__, 'render_dashboard_page' ),
			'dashicons-shield',
			80
		);

		add_submenu_page(
			PIVOFIM_ADMIN_SLUG,
			__( 'P-ivo File Integrity Monitor - Log', 'p-ivo-file-integrity-monitor' ),
			__( 'Log', 'p-ivo-file-integrity-monitor' ),
			'manage_options',
			PIVOFIM_ADMIN_SLUG,
			array( __CLASS__, 'render_dashboard_page' )
		);

		add_submenu_page(
			PIVOFIM_ADMIN_SLUG,
			__( 'P-ivo File Integrity Monitor - Settings', 'p-ivo-file-integrity-monitor' ),
			__( 'Settings', 'p-ivo-file-integrity-monitor' ),
			'manage_options',
			PIVOFIM_SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function enqueue_assets( $hook ) {
		// filemtime(), not PIVOFIM_VERSION: these three files change far
		// more often than the plugin's release version does, and a stale
		// ?ver= means the browser silently keeps serving an old cached copy
		// after every edit — exactly what happened with the progress bar.
		if ( self::get_notice_data() ) {
			wp_enqueue_script( 'pivofim-admin-notice', PIVOFIM_URL . 'admin/assets/admin-notice.js', array(), self::asset_version( 'admin/assets/admin-notice.js' ), true );
			wp_localize_script(
				'pivofim-admin-notice',
				'PivofimNotice',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				)
			);
		}

		if ( false === strpos( (string) $hook, PIVOFIM_ADMIN_SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'pivofim-admin', PIVOFIM_URL . 'admin/assets/admin.css', array(), self::asset_version( 'admin/assets/admin.css' ) );
		wp_enqueue_script( 'pivofim-admin', PIVOFIM_URL . 'admin/assets/admin.js', array(), self::asset_version( 'admin/assets/admin.js' ), true );

		wp_localize_script(
			'pivofim-admin',
			'PivofimAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'i18n'    => array(
					'scanning'              => __( 'Scanning...', 'p-ivo-file-integrity-monitor' ),
					'scanDone'              => __( 'Scan complete.', 'p-ivo-file-integrity-monitor' ),
					'error'                 => __( 'An error occurred.', 'p-ivo-file-integrity-monitor' ),
					'confirm'               => __( "Accept the file's current state as correct?", 'p-ivo-file-integrity-monitor' ),
					'bulkNoSelection'       => __( 'Choose a bulk action and select at least one row.', 'p-ivo-file-integrity-monitor' ),
					// {done}/{total} are replaced in JS, not sprintf placeholders --
					// this string is filled in progressively across many AJAX
					// batches, not printed once from PHP.
					'bulkProcessing'        => __( 'Processing… {done} of {total}.', 'p-ivo-file-integrity-monitor' ),
					'confirmDeleteAccepted' => __( 'Are you sure you want to permanently delete {total} accepted event(s)? This cannot be undone.', 'p-ivo-file-integrity-monitor' ),
					// Same {done}/{total} pattern as bulkProcessing -- filled in
					// per batch as the scan/baseline build progresses. Only used
					// when the AJAX response actually carries processed/total
					// (see Pivofim_Admin::ajax_scan_now()); 'scanning' above remains
					// the fallback for a response that, for any reason, doesn't.
					'scanningProgress'      => __( 'Scanning {done} / {total} files…', 'p-ivo-file-integrity-monitor' ),
				),
			)
		);
	}

	private static function asset_version( $relative_path ) {
		$file = PIVOFIM_DIR . $relative_path;

		return file_exists( $file ) ? (string) filemtime( $file ) : PIVOFIM_VERSION;
	}

	/**
	 * Whether the admin notice about changes awaiting review should appear on
	 * THIS screen for THIS user, and what it should say; null when it should
	 * not appear at all.
	 *
	 * Deliberately narrow: only the main Dashboard and the Plugins screen
	 * (where an admin is already looking at what is installed), never the
	 * plugin's own pages (they show the same information in full) or any other
	 * admin screen. It is dismissible per user, and a dismissal is remembered
	 * against the newest open event at that moment: the notice stays away until
	 * a newer change is detected.
	 */
	private static function get_notice_data() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return null;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, self::NOTICE_SCREENS, true ) ) {
			return null;
		}

		$summary = Pivofim_Database::get_open_summary();
		$open    = $summary ? (int) $summary->total : 0;
		$max_id  = $summary ? (int) $summary->max_id : 0;

		if ( $open < 1 || $max_id <= (int) get_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META, true ) ) {
			return null;
		}

		return array(
			'open_count' => $open,
			'max_id'     => $max_id,
			'log_url'    => admin_url( 'admin.php?page=' . PIVOFIM_ADMIN_SLUG ),
		);
	}

	public static function render_pending_notice() {
		$notice = self::get_notice_data();

		if ( $notice ) {
			self::render_view( 'admin-notice', $notice );
		}
	}

	/**
	 * Remembers, for the current user only, the newest event they have seen
	 * the notice about. The client-sent id is capped at the highest event id
	 * that actually exists, so a crafted request can never silence the notice
	 * for events that have not happened yet.
	 */
	public static function ajax_dismiss_notice() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'p-ivo-file-integrity-monitor' ) ), 403 );
		}

		$seen = isset( $_POST['max_id'] ) ? absint( $_POST['max_id'] ) : 0;
		$seen = min( $seen, Pivofim_Database::get_max_event_id() );

		update_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META, $seen );

		wp_send_json_success();
	}

	public static function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters (page, status tab, search), no state change; capability is checked above.
		$per_page      = 20;
		$paged         = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// No 'status' param at all (a fresh visit to the page) defaults to
		// 'new' -- an admin should land on what needs attention, not an
		// undifferentiated "All" list. The "All" tab itself passes an
		// explicit status=all so it's distinguishable from that default.
		$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'new';
		if ( 'all' === $status_filter ) {
			$status_filter = '';
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$args = array(
			'limit'  => $per_page,
			'offset' => ( $paged - 1 ) * $per_page,
		);

		if ( '' !== $status_filter ) {
			$args['status'] = $status_filter;
		}
		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		$count_args = $args;
		unset( $count_args['limit'], $count_args['offset'] );

		$next_scan = wp_next_scheduled( Pivofim_Cron::SCAN_HOOK );

		// A scan actively running right now (this tab's own loop, another
		// tab, or cron) must disable the button on THIS page load too -- see
		// Pivofim_Scanner::HEARTBEAT_TRANSIENT.
		$scan_in_progress = Pivofim_Scanner::is_scan_in_progress();

		// "Select all N matching" only makes sense with a search active (per
		// spec) — outside a search, the visible page vs. the tab total isn't
		// a distinction worth surfacing UI for. Counted across new+notified
		// specifically, not the raw tab total: those are the only statuses
		// bulk acknowledge/accept can ever touch, so the number shown is what
		// would actually be affected, not an inflated "matches the filter"
		// count that includes rows the action can't reach.
		//
		// Only offered on the New/Notified tabs, not Acknowledged/Accepted/
		// All: this count is always a new+notified count, so showing it on a
		// tab whose visible rows are a different status would let "select all
		// matching" silently act on rows the admin can't even see instead of
		// the ones on screen. Those other tabs still have per-row checkboxes
		// for bulk work — just page-scoped rather than search-wide.
		$search_actionable_total = ( '' !== $search && in_array( $status_filter, array( 'new', 'notified' ), true ) )
			? self::count_actionable_matching( $status_filter, $search )
			: 0;

		// Always computed, not just when the Accepted tab is active: the
		// "Delete accepted events" bulk option (and its confirm-dialog count)
		// needs this regardless of which tab happens to be selected, since
		// the action itself is hard-scoped to status=accepted server-side
		// rather than to whatever tab the admin is currently viewing.
		$accepted_matching_total = Pivofim_Database::count_events(
			'' !== $search ? array( 'status' => 'accepted', 'search' => $search ) : array( 'status' => 'accepted' )
		);

		self::render_view(
			'dashboard',
			array(
				'events'                   => Pivofim_Database::get_events( $args ),
				'total_events'             => Pivofim_Database::count_events( $count_args ),
				'status_counts'            => self::get_status_counts(),
				'per_page'                 => $per_page,
				'paged'                    => $paged,
				'status_filter'            => $status_filter,
				'search'                   => $search,
				'baseline_ready'           => (bool) get_option( 'pivofim_baseline_ready' ),
				'files_tracked'            => Pivofim_Database::count_files(),
				'next_scan'                => $next_scan,
				'scan_in_progress'         => $scan_in_progress,
				'search_actionable_total'  => $search_actionable_total,
				'accepted_matching_total'  => $accepted_matching_total,
				'nonce'                    => wp_create_nonce( self::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Sum of new+notified events matching $search, respecting $status_filter
	 * only when it's already scoped to one of those two (so switching from
	 * the "New" tab to "Notified" doesn't silently widen what "select all
	 * matching" would touch); any other tab (all/acknowledged/accepted)
	 * means "no specific actionable tab selected", so both count.
	 */
	private static function count_actionable_matching( $status_filter, $search ) {
		$statuses = in_array( $status_filter, array( 'new', 'notified' ), true )
			? array( $status_filter )
			: array( 'new', 'notified' );

		$total = 0;

		foreach ( $statuses as $status ) {
			$total += Pivofim_Database::count_events( array( 'status' => $status, 'search' => $search ) );
		}

		return $total;
	}

	/**
	 * One count per filter-tab key, keyed to match the $tabs array in
	 * admin/views/dashboard.php ('' = all). New status values just need a
	 * key added here and in that $tabs array — nothing else assumes a fixed
	 * set of statuses.
	 */
	private static function get_status_counts() {
		return array(
			'new'          => Pivofim_Database::count_events( array( 'status' => 'new' ) ),
			'notified'     => Pivofim_Database::count_events( array( 'status' => 'notified' ) ),
			'acknowledged' => Pivofim_Database::count_events( array( 'status' => 'acknowledged' ) ),
			'accepted'     => Pivofim_Database::count_events( array( 'status' => 'accepted' ) ),
			'all'          => Pivofim_Database::count_events(),
		);
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::render_view( 'settings' );
	}

	private static function render_view( $view, array $vars = array() ) {
		$view_file = PIVOFIM_DIR . 'admin/views/' . $view . '.php';

		if ( ! file_exists( $view_file ) ) {
			return;
		}

		extract( $vars, EXTR_SKIP );
		include $view_file;
	}

	public static function ajax_scan_now() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'p-ivo-file-integrity-monitor' ) ), 403 );
		}

		$baseline_ready = (bool) get_option( 'pivofim_baseline_ready' );

		// Server-side mutex, not just the client's disabled button: two tabs,
		// a rapid double-click landing before the client-side disable takes
		// effect, or a direct AJAX call would otherwise each independently
		// reach Pivofim_Scanner and run a batch concurrently. This is the same
		// Pivofim_Cron::LOCK_KEY transient Pivofim_Cron::run_scan() already guards
		// itself with -- sharing it here means a manual scan and a cron
		// tick can't race each other either, not just two manual clicks.
		if ( get_transient( Pivofim_Cron::LOCK_KEY ) ) {
			wp_send_json_error( array( 'message' => __( 'A scan is already running.', 'p-ivo-file-integrity-monitor' ) ) );
		}

		Pivofim_Cron::acquire_lock();

		try {
			$result = $baseline_ready ? Pivofim_Scanner::run_scan_batch() : Pivofim_Scanner::run_baseline_batch();
		} finally {
			Pivofim_Cron::release_lock();
		}

		// If the page is closed before the cycle ends, nothing else would carry it on until the next
		// automatic scan: leave one pending step behind (moved forward by every further batch).
		if ( $baseline_ready && empty( $result['complete'] ) ) {
			Pivofim_Cron::hand_over_to_cron();
		}

		wp_send_json_success(
			array(
				'mode'           => $baseline_ready ? 'scan' : 'baseline',
				'complete'       => (bool) $result['complete'],
				'baseline_ready' => (bool) get_option( 'pivofim_baseline_ready' ),
				'files_tracked'  => Pivofim_Database::count_files(),
				// New fields, additive only -- 'processed' (offset after this
				// batch) and 'total' (files in the current pass) were already
				// computed internally by Pivofim_Scanner for its own complete/
				// cycle_done decision; exposing them lets the client render a
				// real determinate progress bar instead of an indeterminate
				// sweep, with no change to any field already relied upon above.
				'processed'      => (int) $result['processed'],
				'total'          => (int) $result['total'],
			)
		);
	}

	/**
	 * Normalizes the acknowledge/accept AJAX handlers' event-id input: either
	 * a single event_id (the per-row buttons) or an event_ids[] array (the
	 * bulk action bar) — both funnel into the same array here, so the bulk
	 * path below is just "the same per-event loop, given more than one id."
	 */
	private static function get_event_ids_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- private helper, only called from ajax_acknowledge_event(), ajax_accept_baseline() and ajax_bulk_matching(), each of which runs check_ajax_referer() and a capability check before reaching here.
		if ( isset( $_POST['event_ids'] ) ) {
			$ids = array_map( 'absint', (array) wp_unslash( $_POST['event_ids'] ) );

			return array_values( array_filter( $ids ) );
		}

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $event_id ? array( $event_id ) : array();
	}

	/**
	 * Narrows a client-supplied id list down to only the ids whose CURRENT
	 * status is in $allowed_statuses. New/Notified/Acknowledged/Accepted
	 * rows all share the same row checkbox now, so a bulk action fired from
	 * a mixed-status selection (e.g. checking rows across the "All" tab)
	 * must silently skip ids it doesn't apply to rather than acting on them
	 * — the same "never trust the client for scope" rule already used for
	 * the delete-accepted batch below.
	 */
	private static function filter_ids_by_status( array $ids, array $allowed_statuses ) {
		if ( ! $ids ) {
			return array();
		}

		$events = Pivofim_Database::get_events( array( 'ids' => $ids, 'limit' => count( $ids ) ) );
		$valid  = array();

		foreach ( $events as $event ) {
			if ( in_array( $event->status, $allowed_statuses, true ) ) {
				$valid[] = (int) $event->id;
			}
		}

		return $valid;
	}

	public static function ajax_acknowledge_event() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'p-ivo-file-integrity-monitor' ) ), 403 );
		}

		$event_ids = self::filter_ids_by_status( self::get_event_ids_from_request(), array( 'new', 'notified' ) );

		if ( ! $event_ids ) {
			wp_send_json_error( array( 'message' => __( 'Invalid event.', 'p-ivo-file-integrity-monitor' ) ) );
		}

		foreach ( $event_ids as $event_id ) {
			Pivofim_Database::acknowledge_event( $event_id );
		}

		wp_send_json_success();
	}

	/**
	 * Resolves one or more events by trusting each file's current on-disk
	 * state as the new baseline (Pivofim_Scanner::accept_current_state()), then
	 * closes the event itself — the only place outside Pivofim_Update_Tracker
	 * allowed to touch the baseline, per the "manual confirmation" rule.
	 */
	public static function ajax_accept_baseline() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'p-ivo-file-integrity-monitor' ) ), 403 );
		}

		// Acknowledged is deliberately included: its baseline was never
		// updated, so "accept as correct" stays a valid, meaningful action
		// there (the admin changing their mind) — only Accepted itself is
		// truly redundant to re-accept.
		$event_ids = self::filter_ids_by_status( self::get_event_ids_from_request(), array( 'new', 'notified', 'acknowledged' ) );
		$processed = 0;

		foreach ( $event_ids as $event_id ) {
			$event = Pivofim_Database::get_event( $event_id );

			if ( ! $event ) {
				continue;
			}

			Pivofim_Scanner::accept_current_state( $event->file_path );
			Pivofim_Database::accept_event( $event_id );
			$processed++;
		}

		if ( ! $processed ) {
			wp_send_json_error( array( 'message' => __( 'Invalid event.', 'p-ivo-file-integrity-monitor' ) ) );
		}

		wp_send_json_success();
	}

	/**
	 * "Select all N matching this search" (acknowledge/accept) and "Delete
	 * accepted events" both funnel through here — one batch of
	 * BULK_MATCHING_BATCH_SIZE rows per call, looped client-side until
	 * done, the same batching shape as Pivofim_Scanner's scan cycle. Always
	 * re-queries at offset 0: every row a batch touches leaves the matching
	 * set on its own (acknowledge/accept change its status out of
	 * new/notified; delete removes the row outright), so the next batch's
	 * offset-0 query naturally picks up whatever's left — no separate
	 * offset bookkeeping needed, and no risk of skipping rows a shrinking
	 * offset-based walk could cause.
	 *
	 * 'delete' hard-codes status=accepted here, ignoring whatever the
	 * client's current tab happens to be — never trusting the tab/filter
	 * state to enforce that restriction, since deleting a New/Notified/
	 * Acknowledged event (baseline not yet updated for it) would let the
	 * same file silently go unflagged on the next scan.
	 */
	public static function ajax_bulk_matching() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'p-ivo-file-integrity-monitor' ) ), 403 );
		}

		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		if ( ! in_array( $op, array( 'acknowledge', 'accept', 'delete' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid event.', 'p-ivo-file-integrity-monitor' ) ) );
		}

		if ( 'delete' === $op ) {
			// event_ids present = the admin checked specific rows (partial
			// selection) — delete exactly those and only those. Absent =
			// the pre-existing "nothing checked" shortcut, which still wipes
			// everything matching the current search/tab in batches.
			$event_ids = self::get_event_ids_from_request();

			if ( $event_ids ) {
				$processed = self::process_delete_accepted_batch( '', $event_ids );
				$remaining = 0;
			} else {
				$processed = self::process_delete_accepted_batch( $search );
				$remaining = Pivofim_Database::count_events( '' !== $search ? array( 'status' => 'accepted', 'search' => $search ) : array( 'status' => 'accepted' ) );
			}
		} else {
			$processed = self::process_acknowledge_or_accept_batch( $op, $status, $search );
			$remaining = self::count_actionable_matching( $status, $search );
		}

		wp_send_json_success(
			array(
				'processed' => $processed,
				'remaining' => $remaining,
				'done'      => 0 === $remaining,
			)
		);
	}

	private static function process_acknowledge_or_accept_batch( $op, $status_filter, $search ) {
		$statuses = in_array( $status_filter, array( 'new', 'notified' ), true )
			? array( $status_filter )
			: array( 'new', 'notified' );

		$budget    = self::BULK_MATCHING_BATCH_SIZE;
		$processed = 0;

		foreach ( $statuses as $status ) {
			if ( $budget <= 0 ) {
				break;
			}

			$args = array(
				'status' => $status,
				'limit'  => $budget,
				'offset' => 0,
			);
			if ( '' !== $search ) {
				$args['search'] = $search;
			}

			foreach ( Pivofim_Database::get_events( $args ) as $event ) {
				if ( 'accept' === $op ) {
					Pivofim_Scanner::accept_current_state( $event->file_path );
					Pivofim_Database::accept_event( $event->id );
				} else {
					Pivofim_Database::acknowledge_event( $event->id );
				}

				$processed++;
				$budget--;
			}
		}

		return $processed;
	}

	/**
	 * $event_ids, when given, takes priority over $search: status=accepted
	 * is still enforced unconditionally (re-queried, not trusted from the
	 * client), so an id in the list that isn't actually accepted — a stale
	 * page, a mixed-status "All" tab selection — is silently dropped rather
	 * than deleted.
	 */
	private static function process_delete_accepted_batch( $search, array $event_ids = array() ) {
		$args = array(
			'status' => 'accepted',
			'limit'  => self::BULK_MATCHING_BATCH_SIZE,
			'offset' => 0,
		);

		if ( $event_ids ) {
			$args['ids'] = $event_ids;
		} elseif ( '' !== $search ) {
			$args['search'] = $search;
		}

		$ids = wp_list_pluck( Pivofim_Database::get_events( $args ), 'id' );

		return Pivofim_Database::delete_events( $ids );
	}
}
