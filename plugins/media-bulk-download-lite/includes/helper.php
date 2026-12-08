<?php
defined('ABSPATH') || exit;

/** MM:SS formatter */
function pluginnests_mbdl_format_mmss( $seconds ) {
	$seconds = max(0, (int) $seconds);
	$m = (int) floor($seconds / 60);
	$s = $seconds % 60;
	/* MM:SS formatter */
	return sprintf('%d:%02d', $m, $s);
}

/**
 * Limits + capability checks
 * - 20 files/ZIP (Lite)
 * - 10 ZIPs/day
 * - 1 minute cooldown
 * Returns true or WP_Error( code, message, [ 'remaining' => seconds ] )
 */
function pluginnests_mbdl_user_can_download( $count = 1 ) {
	if ( ! current_user_can('upload_files') ) {
		return new WP_Error('pluginnests_mbdl_cap', __('You are not allowed to download files.', 'media-bulk-download-lite'));
	}

	// Pro license: skip all Lite limits.
	if ( function_exists('mbdl_is_pro_active') && mbdl_is_pro_active() ) {
		return true;
	}

	// Per-ZIP cap (Lite)
	if ( $count > 20 ) {
		return new WP_Error('pluginnests_mbdl_limit_exceeded', __('You can download up to 20 media files at a time in the free version. Upgrade to Pro for unlimited.', 'media-bulk-download-lite'));
	}

	$user_id  = get_current_user_id();
    $cooldown = (int) apply_filters('pluginnests_mbdl_cooldown_seconds', 60);
    $last     = (int) get_user_meta($user_id, 'pluginnests_mbdl_last_download', true);

    if ($last) {
	    $elapsed   = time() - $last;
	    $remaining = (int) ceil($cooldown - $elapsed);
	if ($remaining > 0) {
		/* translators: %s: a human friendly duration like "1 minute" */
		$msg = sprintf(__('Please wait %s before creating another ZIP.', 'media-bulk-download-lite'), __('1 minute', 'media-bulk-download-lite'));
		// we keep remaining in error data (not used for UI anymore) for possible future use
		return new WP_Error('pluginnests_mbdl_cooldown', $msg, ['remaining' => max(1, $remaining)]);
	}
    }

	$today = gmdate('Y-m-d');
	$data  = get_user_meta($user_id, 'pluginnests_mbdl_daily_count', true);
	if ( ! is_array($data) || ($data['date'] ?? '') !== $today ) {
		$data = ['date' => $today, 'count' => 0];
	}
	$daily_limit = (int) apply_filters('pluginnests_mbdl_daily_limit', 10);
	if ((int) $data['count'] >= $daily_limit) {
		return new WP_Error('pluginnests_mbdl_daily_limit', __('Daily download limit reached in Lite version.', 'media-bulk-download-lite'));
	}

	return true;
}

/** Track successful ZIP creation */
function pluginnests_mbdl_track_usage() {
	// Global download counter (all users, free + pro)
	$total = (int) get_option( 'mbdl_total_downloads', 0 );
	update_option( 'mbdl_total_downloads', $total + 1, false );

	if ( function_exists('mbdl_is_pro_active') && mbdl_is_pro_active() ) {
		return;
	}
	$user_id = get_current_user_id();
	update_user_meta($user_id, 'pluginnests_mbdl_last_download', time());

	$today = gmdate('Y-m-d');
	$data  = get_user_meta($user_id, 'pluginnests_mbdl_daily_count', true);
	if ( ! is_array($data) || ($data['date'] ?? '') !== $today ) {
		$data = ['date' => $today, 'count' => 0];
	}
	$data['count']++;
	update_user_meta($user_id, 'pluginnests_mbdl_daily_count', $data);
}

/**
 * Give a Quick-download request room to finish, and refuse up front when it
 * clearly cannot.
 *
 * Quick download (by month / by file type) builds the whole archive in one
 * request. On a large library PHP hits max_execution_time part-way through
 * ZipArchive::close(), the request dies, and the UI sits on "preparing"
 * forever because nothing ever comes back.
 *
 * Rather than fail silently, this raises the ceiling where the host allows it
 * and otherwise tells the user to use Bulk select instead — a clear
 * instruction beats an indefinite spinner.
 *
 * @param int $count Number of attachments about to be zipped.
 * @return true|WP_Error
 */
function pluginnests_mbdl_prepare_bulk_run( $count ) {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	@ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.IniSet.memory_limit_Blacklisted

	$ceiling = (int) apply_filters( 'pluginnests_mbdl_quick_download_max_files', 400 );

	if ( $count > $ceiling ) {
		return new WP_Error(
			'pluginnests_mbdl_too_many',
			sprintf(
				/* translators: 1: number of files found, 2: the maximum this feature can handle in one go */
				__( 'This selection has %1$d files, which is more than Quick download can package in one go (limit %2$d). Please use Bulk select in the Media Library and download in smaller batches.', 'media-bulk-download-lite' ),
				$count,
				$ceiling
			)
		);
	}

	return true;
}

/**
 * Total size of a set of attachments, in bytes.
 *
 * The file-count ceiling alone was not enough: "All Documents" on a site with
 * large PDFs passes a 400-file check comfortably and still cannot be packaged
 * in one request. A customer selected documents and watched "Preparing..."
 * for hours, because the request died on max_execution_time and nothing on
 * the page could recover from it.
 *
 * @param int[] $ids Attachment IDs.
 * @return int Total bytes (0 when unknown).
 */
function pluginnests_mbdl_total_bytes( array $ids ) {
	$bytes = 0;
	foreach ( $ids as $id ) {
		$path = get_attached_file( (int) $id );
		if ( $path && @file_exists( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$bytes += (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
	return $bytes;
}

/**
 * Refuse a quick download whose total size cannot realistically finish.
 *
 * @param int[] $ids Attachment IDs.
 * @return true|WP_Error
 */
function pluginnests_mbdl_check_bulk_size( array $ids ) {
	/**
	 * Above this many bytes a single-request build will usually time out on
	 * shared hosting. Filterable for hosts that can handle more.
	 */
	$max = (int) apply_filters( 'pluginnests_mbdl_quick_download_max_bytes', 300 * MB_IN_BYTES );

	$bytes = pluginnests_mbdl_total_bytes( $ids );
	if ( $bytes > $max ) {
		return new WP_Error(
			'pluginnests_mbdl_too_big',
			sprintf(
				/* translators: 1: size of the selection, 2: the maximum size */
				__( 'This selection is %1$s, which is larger than Quick download can package in one go (limit %2$s). Please use Bulk select in the Media Library and download in smaller batches.', 'media-bulk-download-lite' ),
				size_format( $bytes ),
				size_format( $max )
			)
		);
	}

	return true;
}

/** Resolve file paths from attachment IDs */
function pluginnests_mbdl_get_files_from_ids( $ids ) {
	$paths = [];
	foreach ((array) $ids as $id) {
		$path = get_attached_file($id);
		if ($path && file_exists($path)) {
			$paths[] = $path;
		}
	}
	return $paths;
}
