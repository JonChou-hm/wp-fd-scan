<?php
/** Explicit, resumable, additive Fixed Income migration. Never deletes legacy rows. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CBAH_Migration {
	const STATE = 'cbah_fi_migration_v185_state';
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
		add_action( 'admin_post_cbah_fi_migrate_batch', array( $this, 'process' ) );
		add_action( 'admin_post_cbah_fi_restore_hidden', array( $this, 'restore_hidden' ) );
	}
	public function menu() {
		add_submenu_page( 'cbah-research-hub', __( 'Fixed Income Migration', 'spindle-market-research' ), __( 'Data Migration', 'spindle-market-research' ), 'manage_options', 'cbah-fi-migration', array( $this, 'screen' ) );
	}
	public function screen() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) ); }
		$state    = wp_parse_args( get_option( self::STATE, array() ), array( 'page' => 1, 'processed' => 0, 'created' => 0, 'linked' => 0, 'done' => false ) );
		$hidden   = $this->count_hidden_instruments();
		$restored = isset( $_GET['cbah_restored'] ) ? absint( wp_unslash( $_GET['cbah_restored'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice.
		require CBAH_PLUGIN_PATH . 'views/admin-migration.php';
	}

	public function process() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) ); }
		check_admin_referer( 'cbah_fi_migrate_batch' );
		$lock = 'cbah_fi_v185_batch_lock';
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			$old = (int) get_option( $lock, 0 );
			if ( time() - $old < 180 ) { wp_safe_redirect( admin_url( 'admin.php?page=cbah-fi-migration' ) ); exit; }
			delete_option( $lock );
			if ( ! add_option( $lock, time(), '', 'no' ) ) { wp_safe_redirect( admin_url( 'admin.php?page=cbah-fi-migration' ) ); exit; }
		}
		try {
			$state = get_option( self::STATE, array( 'page' => 1, 'processed' => 0, 'created' => 0, 'linked' => 0, 'done' => false ) );
			if ( empty( $state['done'] ) ) {
				unset( $state['error'] ); // A failed batch is retryable, without resetting the cursor.
				$reports = get_posts( array( 'post_type' => 'cbah_market_report', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'fields' => 'ids', 'posts_per_page' => 25, 'paged' => max( 1, (int) $state['page'] ), 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true ) );
				foreach ( $reports as $report_id ) {
					if ( ! $this->process_report( $report_id, $state ) ) { break; }
					$state['processed']++;
				}
				if ( empty( $state['error'] ) ) {
					$state['page']++;
					if ( count( $reports ) < 25 ) { $state['done'] = true; update_option( 'cbah_fixed_income_migrated', 1, false ); }
				}
				update_option( self::STATE, $state, false );
			}
		} finally {
			delete_option( $lock );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=cbah-fi-migration' ) ); exit;
	}
	/**
	 * Query arguments for instruments flagged as duplicates by earlier builds
	 * that have not been reviewed yet.
	 */
	private function hidden_query_args( $limit ) {
		return array(
			'post_type'      => 'cbah_fixed_income',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => $limit,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array( 'key' => '_cbah_duplicate_of', 'compare' => 'EXISTS' ),
				array( 'key' => '_cbah_duplicate_reviewed', 'compare' => 'NOT EXISTS' ),
			),
		);
	}

	private function count_hidden_instruments() {
		$query = new WP_Query( $this->hidden_query_args( 1 ) );
		return (int) $query->found_posts;
	}

	/**
	 * Reviews up to 100 hidden instruments. Entries with a different file link or
	 * post day become visible again; exact duplicates stay hidden and are marked as
	 * reviewed so they are not examined twice.
	 */
	public function restore_hidden() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) ); }
		check_admin_referer( 'cbah_fi_restore_hidden' );
		$args     = $this->hidden_query_args( 100 );
		$args['no_found_rows'] = true;
		$ids      = get_posts( $args );
		$restored = 0;
		foreach ( $ids as $id ) {
			$canonical = absint( get_post_meta( $id, '_cbah_duplicate_of', true ) );
			$identical = false;
			if ( $canonical && get_post( $canonical ) ) {
				$same_link = (string) get_post_meta( $id, 'action_link', true ) === (string) get_post_meta( $canonical, 'action_link', true );
				$same_day  = substr( (string) get_post_field( 'post_date', $id ), 0, 10 ) === substr( (string) get_post_field( 'post_date', $canonical ), 0, 10 );
				$identical = $same_link && $same_day;
			}
			if ( $identical ) {
				update_post_meta( $id, '_cbah_duplicate_reviewed', 1 );
			} else {
				delete_post_meta( $id, '_cbah_duplicate_of' );
				$restored++;
			}
		}
		update_option( 'cbah_list_cache_ver', (string) microtime( true ), false );
		wp_safe_redirect( add_query_arg( 'cbah_restored', $restored, admin_url( 'admin.php?page=cbah-fi-migration' ) ) );
		exit;
	}

	/** Synchronize only the explicit edited report without a full database scan. */
	public static function sync_native_report( $report_id ) {
		if ( ! current_user_can( 'edit_post', $report_id ) ) { return; }
		$rows = cbah_get_field( 'fixed_income', $report_id );
		if ( ! is_array( $rows ) ) { return; }
		$source = get_post( $report_id );
		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) || empty( $row['tenor'] ) ) { continue; }
			$sync_id = ! empty( $row['legacy_sync_id'] ) ? sanitize_text_field( $row['legacy_sync_id'] ) : wp_generate_uuid4();
			$query = array( 'post_type' => 'cbah_fixed_income', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => true );
			$found = ! empty( $row['legacy_sync_id'] ) ? get_posts( $query + array( 'meta_key' => '_cbah_legacy_sync_id', 'meta_value' => $sync_id ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin-only, one-off migration lookup by sync ID; limited to one post.
			if ( ! $found ) {
				$possible = get_posts( $query + array( 'meta_query' => array( array( 'key' => '_cbah_legacy_source_report', 'value' => $report_id ), array( 'key' => '_cbah_legacy_source_row', 'value' => $index ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only migration lookup by source report/row; limited to one post.
				if ( $possible && ( '' === (string) get_post_meta( $possible[0], '_cbah_legacy_sync_id', true ) || $sync_id === (string) get_post_meta( $possible[0], '_cbah_legacy_sync_id', true ) ) ) { $found = $possible; }
			}
			$id = $found ? (int) $found[0] : wp_insert_post( array( 'post_type' => 'cbah_fixed_income', 'post_status' => 'publish', 'post_title' => sanitize_text_field( $row['tenor'] ), 'post_date' => $source->post_date, 'post_date_gmt' => $source->post_date_gmt ), true );
			if ( is_wp_error( $id ) || ! $id ) { continue; }
			foreach ( array( 'fi_type' => isset( $row['fi_type'] ) && 'Bills' === $row['fi_type'] ? 'Bills' : 'Bonds', 'tenor' => sanitize_text_field( $row['tenor'] ), 'action_link' => esc_url_raw( isset( $row['action_link'] ) ? $row['action_link'] : '' ) ) as $key => $value ) { update_post_meta( $id, $key, $value ); }
			update_post_meta( $report_id, 'fixed_income_' . $index . '_legacy_sync_id', $sync_id );
			update_post_meta( $id, '_cbah_legacy_sync_id', $sync_id );
			update_post_meta( $id, '_cbah_legacy_source_report', (int) $report_id );
			update_post_meta( $id, '_cbah_legacy_source_row', (int) $index );
		}
	}

	/** Propagate dedicated edits only to a matching legacy source row. */
	public static function sync_native_instrument( $instrument_id ) {
		$report_id = absint( get_post_meta( $instrument_id, '_cbah_legacy_source_report', true ) );
		$index_raw = get_post_meta( $instrument_id, '_cbah_legacy_source_row', true );
		if ( ! $report_id || '' === (string) $index_raw || ! current_user_can( 'edit_post', $report_id ) ) { return; }
		$index = absint( $index_raw );
		$rows = cbah_get_field( 'fixed_income', $report_id );
		if ( ! is_array( $rows ) || ! isset( $rows[ $index ] ) ) { return; }
		$expected_id = sanitize_text_field( get_post_meta( $instrument_id, '_cbah_legacy_sync_id', true ) );
		$actual_id = isset( $rows[ $index ]['legacy_sync_id'] ) ? sanitize_text_field( $rows[ $index ]['legacy_sync_id'] ) : '';
		if ( $actual_id && $expected_id && $actual_id !== $expected_id ) { return; }
		foreach ( array( 'fi_type', 'tenor', 'action_link' ) as $field ) {
			$value = get_post_meta( $instrument_id, $field, true );
			update_post_meta( $report_id, 'fixed_income_' . $index . '_' . $field, $value );
		}
	}

	private function process_report( $report_id, &$state ) {
		$rows = cbah_get_field( 'fixed_income', $report_id );
		if ( ! is_array( $rows ) ) { return true; }
		$report = get_post( $report_id );
		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) || empty( $row['tenor'] ) ) { continue; }
			$tenor = sanitize_text_field( $row['tenor'] );
			$type = isset( $row['fi_type'] ) && 'Bills' === $row['fi_type'] ? 'Bills' : 'Bonds';
			$link = isset( $row['action_link'] ) ? esc_url_raw( $row['action_link'] ) : '';
			$sync_id = ! empty( $row['legacy_sync_id'] ) ? sanitize_text_field( $row['legacy_sync_id'] ) : '';
			$query = array( 'post_type' => 'cbah_fixed_income', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => true );
			$found = array();
			if ( $sync_id ) { $found = get_posts( $query + array( 'meta_key' => '_cbah_legacy_sync_id', 'meta_value' => $sync_id ) ); } // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin-only, one-off migration lookup by sync ID; limited to one post.
			if ( ! $found ) {
				$possible = get_posts( $query + array( 'meta_query' => array( 'relation' => 'AND', array( 'key' => '_cbah_legacy_source_report', 'value' => (int) $report_id ), array( 'key' => '_cbah_legacy_source_row', 'value' => (int) $index ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only migration lookup by source report/row; limited to one post.
				if ( $possible ) {
					$existing_sync_id = (string) get_post_meta( (int) $possible[0], '_cbah_legacy_sync_id', true );
					// A row can move. Never overwrite another instrument's identity or link simply by its previous position.
					if ( '' === $existing_sync_id || ( '' !== $sync_id && hash_equals( $existing_sync_id, $sync_id ) ) ) {
						$found = $possible;
					}
				}
			}
			if ( $found ) {
				$id = (int) $found[0];
				$state['linked']++;
			} else {
				$id = wp_insert_post( array( 'post_type' => 'cbah_fixed_income', 'post_status' => 'publish', 'post_title' => $tenor, 'post_date' => $report->post_date, 'post_date_gmt' => $report->post_date_gmt ), true );
				if ( is_wp_error( $id ) || ! $id ) { $state['error'] = __( 'Unable to create an instrument; operation stopped without removing legacy data.', 'spindle-market-research' ); return false; }
				$state['created']++;
			}
			// Never overwrite the values of an existing instrument: it may have newer independent edits.
			if ( ! $found ) {
				foreach ( array( 'fi_type' => $type, 'tenor' => $tenor, 'action_link' => $link ) as $key => $value ) { update_post_meta( $id, $key, $value ); }
			}
			if ( ! $sync_id ) {
				// Prefer the linked instrument identity when backfilling an older row.
				$existing_sync_id = (string) get_post_meta( $id, '_cbah_legacy_sync_id', true );
				$sync_id = '' !== $existing_sync_id ? $existing_sync_id : wp_generate_uuid4();
				update_post_meta( $report_id, 'fixed_income_' . $index . '_legacy_sync_id', $sync_id );
			}
			update_post_meta( $id, '_cbah_legacy_sync_id', $sync_id );
			update_post_meta( $id, '_cbah_legacy_source_report', (int) $report_id );
			update_post_meta( $id, '_cbah_legacy_source_row', (int) $index );
		}
		return true;
	}
}
