<?php
/**
 * Plugin Name: Media Bulk Download
 * Plugin URI: https://wordpress.org/plugins/media-bulk-download-lite/
 * Description: Select media files from the Media Library (List or Grid View) and download them as a single ZIP file.
 * Version:     1.1.5
 * Author: PluginNests
 * Author URI: https://pluginnests.com
 * License: GPLv2 or later
 * Text Domain: media-bulk-download-lite
 * Domain Path: /languages
 * Requires at least: 6.0
 * Tested up to: 7.1
 * Requires PHP: 7.4
 */

defined('ABSPATH') || exit;

/** Unique, collision-safe defines */
define('PLUGINNESTS_MBDL_PATH', plugin_dir_path(__FILE__));
define('PLUGINNESTS_MBDL_URL',  plugin_dir_url(__FILE__));
define('PLUGINNESTS_MBDL_VERSION', '1.1.5');

/** Includes */
require_once PLUGINNESTS_MBDL_PATH . 'includes/zip-handler.php';
require_once PLUGINNESTS_MBDL_PATH . 'includes/helper.php';
require_once PLUGINNESTS_MBDL_PATH . 'includes/settings-page.php';

/**
 * Pro features (preserved folder structure, metadata CSV, no limits) live in the
 * separate "Media Bulk Download Pro" add-on, available from pluginnests.com. When
 * that add-on is installed and licensed it defines mbdl_is_pro_active(); this free
 * plugin only ever checks for it and ships no Pro code of its own.
 */
function mbdl_pro_is_active(): bool {
	// The Pro add-on may expose its state under either name, and older
	// installs stored the licence as an option before any add-on existed.
	// Check every source so a paying customer is never shown the upsell
	// or held to the free-tier limits.
	if ( function_exists( 'mbdl_is_pro_active' ) && mbdl_is_pro_active() ) {
		return true;
	}
	if ( function_exists( 'mbdp_is_pro_active' ) && mbdp_is_pro_active() ) {
		return true;
	}
	if ( get_option( 'mbdl_license_active', false ) || get_option( 'mbdp_license_active', false ) ) {
		return true;
	}
	return false;
}

/**
 * Plugin action links — Settings + Get Pro.
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	$settings = '<a href="' . esc_url( admin_url( 'options-general.php?page=media-bulk-download-settings' ) ) . '">Settings</a>';
	if ( ! mbdl_pro_is_active() ) {
		$pro = '<a href="' . esc_url( 'https://pluginnests.com/media-bulk-download' ) . '" target="_blank" style="color:#d97706;font-weight:700;">&#9733; Get Pro</a>';
		array_unshift( $links, $settings, $pro );
	} else {
		array_unshift( $links, $settings );
	}
	return $links;
} );

/**
 * Admin assets (List + Grid media library)
 */
add_action('admin_enqueue_scripts', function ($hook) {
	if (strpos($hook, 'upload.php') === false) {
		return;
	}

	// Register + enqueue style
	wp_register_style(
		'pluginnests-mbdl-admin',
		PLUGINNESTS_MBDL_URL . 'assets/admin-style.css',
		[],
		PLUGINNESTS_MBDL_VERSION
	);
	wp_enqueue_style('pluginnests-mbdl-admin');

	// Register + enqueue script
	wp_register_script(
		'pluginnests-mbdl-grid',
		PLUGINNESTS_MBDL_URL . 'assets/grid-download.js',
		['media-views'],
		PLUGINNESTS_MBDL_VERSION,
		true
	);

	// Localize endpoint + nonce (AJAX URL must come from PHP)
	wp_localize_script('pluginnests-mbdl-grid', 'PluginnestsMBDL', [
		'ajax_url' => admin_url('admin-ajax.php'),
		'nonce'    => wp_create_nonce('pluginnests_mbdl_download'),
		'is_pro'   => mbdl_pro_is_active(),
	]);

	// Global tiny helper (List-view auto-download, auto-dismiss transient notices, scrub query, persist promo dismissals)
	wp_add_inline_script(
		'pluginnests-mbdl-grid',
		'(function(){try{var u=new URL(window.location.href);var dl=u.searchParams.get("mbdl_download_url");var ok=u.searchParams.get("mbdl_download_success");["pluginnests_mbdl_notice","pluginnests_mbdl_notice_nonce","pluginnests_mbdl_remaining","pluginnests_mbdl_error","mbdl_download_success","mbdl_download_url"].forEach(function(p){u.searchParams.delete(p)});if(window.history&&window.history.replaceState){history.replaceState({}, "", u.toString())}if(ok&&dl){var durl=decodeURIComponent(dl);var base=(durl.split("/").pop()||"media.zip").split("?")[0];var suggested=/\.zip$/i.test(base)?base:"media.zip";var name=window.prompt("Save ZIP as…",suggested);if(name!==null){var a=document.createElement("a");a.href=durl;a.setAttribute("download",name||suggested);document.body.appendChild(a);a.click();a.remove();}}setTimeout(function(){document.querySelectorAll(".mbdl-auto-hide").forEach(function(n){n.remove()})},6000);document.addEventListener("click",function(e){var b=e.target.closest?e.target.closest(".notice-dismiss"):null;if(!b)return;var n=b.closest("[data-mbdl-dismiss]");if(!n)return;var url=n.getAttribute("data-mbdl-dismiss");if(url){fetch(url,{credentials:"same-origin"}).catch(function(){})}});}catch(e){}})();'
	);

	wp_enqueue_script('pluginnests-mbdl-grid');
});

/**
 * Add bulk action (List view)
 */
add_filter('bulk_actions-upload', function ($actions) {
	$actions['pluginnests_mbdl_download_zip'] = __('Download as ZIP', 'media-bulk-download-lite');
	return $actions;
});

/**
 * Handle bulk action (List view)
 */
add_filter('handle_bulk_actions-upload', function ($redirect_url, $action, $media_ids) {

	if ($action !== 'pluginnests_mbdl_download_zip') {
		return $redirect_url;
	}

	$check = pluginnests_mbdl_user_can_download(count($media_ids));
	if (is_wp_error($check)) {

		$args = [
			'pluginnests_mbdl_notice'       => 1,
			'pluginnests_mbdl_notice_nonce' => wp_create_nonce('pluginnests_mbdl_notice'),
		];

		if ($check->get_error_code() === 'pluginnests_mbdl_cooldown') {
			$args['pluginnests_mbdl_remaining'] = (int) ($check->get_error_data('remaining') ?? 0);
		} else {
			$args['pluginnests_mbdl_error'] = $check->get_error_code();
		}

		return add_query_arg($args, $redirect_url);
	}

	$paths = pluginnests_mbdl_get_files_from_ids($media_ids);

	$zipurl = pluginnests_mbdl_generate_zip($paths, 'media-' . gmdate('Ymd-His') . '.zip', $media_ids);

	if (is_wp_error($zipurl)) {
		return add_query_arg([
			'pluginnests_mbdl_notice'       => 1,
			'pluginnests_mbdl_notice_nonce' => wp_create_nonce('pluginnests_mbdl_notice'),
			'pluginnests_mbdl_error'        => 'zip_error',
		], $redirect_url);
	}

	// Track usage AFTER success
	pluginnests_mbdl_track_usage();

	return add_query_arg([
		'pluginnests_mbdl_notice'       => 1,
		'pluginnests_mbdl_notice_nonce' => wp_create_nonce('pluginnests_mbdl_notice'),
		'mbdl_download_success'         => 1,
		'mbdl_download_url'             => rawurlencode($zipurl),
	], $redirect_url);
}, 10, 3);

/**
 * AJAX for Grid view (Lite)
 */
add_action('wp_ajax_pluginnests_mbdl_grid_download', 'pluginnests_mbdl_ajax_grid_download');
function pluginnests_mbdl_ajax_grid_download() {

	// Cap + nonce
	if ( ! current_user_can('upload_files') ) {
		wp_send_json_error(['message' => __('Permission denied.', 'media-bulk-download-lite')]);
	}
	if ( ! isset($_GET['mbdl_nonce']) || ! wp_verify_nonce( sanitize_text_field( wp_unslash($_GET['mbdl_nonce']) ), 'pluginnests_mbdl_download' ) ) {
		wp_send_json_error(['message' => __('Security check failed.', 'media-bulk-download-lite')]);
	}

	// Sanitize → validate IDs
	$raw = isset($_GET['media_ids']) ? sanitize_text_field( wp_unslash($_GET['media_ids']) ) : '';
	$raw = preg_replace('/[^0-9,]/', '', $raw);
	$ids = array_filter( array_map('absint', array_filter( explode(',', $raw) ) ) );

	if (empty($ids)) {
		wp_send_json_error(['message' => __('No media IDs provided.', 'media-bulk-download-lite')]);
	}

	// Limits (bypassed for Pro)
	$check = pluginnests_mbdl_user_can_download(count($ids));
	if (is_wp_error($check)) {
	if ($check->get_error_code() === 'pluginnests_mbdl_cooldown') {
		/* translators: %s: a human friendly duration like "2 minutes" */
		$msg = sprintf(__('Please wait %s before creating another ZIP.', 'media-bulk-download-lite'), __('1 minute', 'media-bulk-download-lite'));
		wp_send_json_error([
			'code'    => 'pluginnests_mbdl_cooldown',
			'message' => $msg,
		]);
	}
	wp_send_json_error(['message' => $check->get_error_message()]);
    }

	// Build ZIP
	$paths = pluginnests_mbdl_get_files_from_ids($ids);

	$zipurl = pluginnests_mbdl_generate_zip($paths, 'media-' . gmdate('Ymd-His') . '.zip', array_values($ids));
	if (is_wp_error($zipurl)) {
		wp_send_json_error(['message' => $zipurl->get_error_message()]);
	}

	// Track usage AFTER success
	pluginnests_mbdl_track_usage();

	wp_send_json_success(['url' => esc_url_raw($zipurl)]);
}

/**
 * Operation notices on the media library screen
 */
add_action('admin_notices', function () {
	// Gate notices behind nonce to avoid "GET without nonce" concerns
    $notice = filter_input(INPUT_GET, 'pluginnests_mbdl_notice', FILTER_SANITIZE_NUMBER_INT);
    if ( ! $notice ) {
        return;
    }
    $nonce = isset($_GET['pluginnests_mbdl_notice_nonce'])
        ? sanitize_text_field( wp_unslash($_GET['pluginnests_mbdl_notice_nonce']) )
        : '';
    if ( ! wp_verify_nonce($nonce, 'pluginnests_mbdl_notice') ) {
        return;
    }

    $err       = filter_input(INPUT_GET, 'pluginnests_mbdl_error', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $remaining = filter_input(INPUT_GET, 'pluginnests_mbdl_remaining', FILTER_SANITIZE_NUMBER_INT);
    $success   = filter_input(INPUT_GET, 'mbdl_download_success', FILTER_SANITIZE_NUMBER_INT);
    $zip_url   = filter_input(INPUT_GET, 'mbdl_download_url', FILTER_SANITIZE_URL);

    if ($err === 'pluginnests_mbdl_limit_exceeded') {
        echo '<div class="notice notice-warning is-dismissible mbdl-notice mbdl-auto-hide"><p><strong>Media Bulk Download:</strong> '
           . esc_html__('Max 20 files per ZIP on the free plan. ', 'media-bulk-download-lite')
           . '<a href="' . esc_url( admin_url('options-general.php?page=media-bulk-download-settings') ) . '">'
           . esc_html__('Upgrade to Pro for unlimited files.', 'media-bulk-download-lite') . '</a></p></div>';
    } elseif ($err === 'pluginnests_mbdl_daily_limit') {
        echo '<div class="notice notice-warning is-dismissible mbdl-notice mbdl-auto-hide"><p><strong>Media Bulk Download:</strong> '
           . esc_html__('Daily limit reached (Lite plan). ', 'media-bulk-download-lite')
           . '<a href="' . esc_url( admin_url('options-general.php?page=media-bulk-download-settings') ) . '">'
           . esc_html__('Upgrade to Pro for unlimited downloads.', 'media-bulk-download-lite') . '</a></p></div>';
    }

    // Cooldown notice
    if ( $remaining !== null && $remaining !== false ) {
	    $msg = sprintf(
		/* translators: %s: a human-friendly duration like "1 minute" */
		esc_html__( 'Please wait %s before creating another ZIP.', 'media-bulk-download-lite' ),
		esc_html__( '1 minute', 'media-bulk-download-lite' )
	    );

	    echo '<div class="notice notice-warning is-dismissible mbdl-notice mbdl-auto-hide"><p><strong>Media Bulk Download:</strong> '
	   . esc_html( $msg ) .
	   '</p></div>';
    }

    if ($success && $zip_url) {
        $url = esc_url_raw($zip_url);
        echo '<div class="notice notice-success is-dismissible mbdl-notice"><p><strong>Media Bulk Download:</strong> '
           . esc_html__('ZIP ready. ', 'media-bulk-download-lite') . ' <a href="' . esc_url($url) . '">'
           . esc_html__('Click here to download your file.', 'media-bulk-download-lite') . '</a></p></div>';
    }
});

/**
 * Sale notice — shown on the Media Library screen only, dismissible for 7 days.
 * Skipped entirely when Pro is active.
 */
add_action('admin_notices', function () {
	if ( mbdl_pro_is_active() ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || $screen->id !== 'upload' ) {
		return;
	}

	// Never sell Pro to someone who already bought it. The Pro add-on defines
	// mbdp_is_pro_active(); mbdl_pro_is_active() is this plugin's own guarded
	// wrapper. Without this, paying customers kept seeing the upsell.
	if ( function_exists( 'mbdl_pro_is_active' ) && mbdl_pro_is_active() ) {
		return;
	}

	$dismissed_until = (int) get_user_meta( get_current_user_id(), 'mbdl_sale_notice_dismissed', true );
	if ( $dismissed_until && time() < $dismissed_until ) {
		return;
	}

	$upgrade_url  = admin_url( 'options-general.php?page=media-bulk-download-settings' );
	$dismiss_url  = wp_nonce_url(
		admin_url( 'admin-post.php?action=mbdl_dismiss_sale_notice' ),
		'mbdl_dismiss_sale_notice'
	);
	?>
	<div class="notice notice-info is-dismissible mbdl-notice" data-mbdl-dismiss="<?php echo esc_url( $dismiss_url ); ?>" style="border-left-color:#16a34a;padding-right:38px;">
		<p>
			<strong>Media Bulk Download Pro — Launch Sale:</strong>
			Remove all limits (unlimited files, unlimited ZIPs) for just <strong>$29/year</strong>.
			<a href="<?php echo esc_url( $upgrade_url ); ?>" style="color:#16a34a;font-weight:700;">Get Pro &rarr;</a>
			&nbsp;&nbsp;
			<a href="<?php echo esc_url( $dismiss_url ); ?>" style="color:#94a3b8;font-size:12px;">Dismiss</a>
		</p>
	</div>
	<?php
} );


/** Handle sale notice dismissal */
add_action( 'admin_post_mbdl_dismiss_sale_notice', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Forbidden', 403 );
	}
	check_admin_referer( 'mbdl_dismiss_sale_notice' );
	update_user_meta( get_current_user_id(), 'mbdl_sale_notice_dismissed', time() + ( 7 * DAY_IN_SECONDS ) );
	wp_safe_redirect( admin_url( 'upload.php' ) );
	exit;
} );

/**
 * Download counter + "Download by Month" bar on Media Library screen.
 */
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || $screen->id !== 'upload' ) {
		return;
	}

	/**
	 * Allow an add-on to take over quick download entirely.
	 *
	 * This bar builds the whole archive in ONE blocking request, with no
	 * progress bar and no way to recover if PHP times out. The Pro add-on has a
	 * chunked job system that does the same work with progress and resumption,
	 * so when Pro is active it switches this off and routes users there instead.
	 *
	 * @param bool $show Whether to render the quick download bar.
	 */
	if ( ! apply_filters( 'pluginnests_mbdl_show_quick_download', true ) ) {
		return;
	}

	$total = (int) get_option( 'mbdl_total_downloads', 0 );

	// Build month options from existing media (cached for 1 hour)
	$months_raw = wp_cache_get( 'mbdl_media_months' );
	if ( false === $months_raw ) {
		global $wpdb;
		$months_raw = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT DATE_FORMAT(post_date, '%Y-%m') AS ym, DATE_FORMAT(post_date, '%M %Y') AS label
			 FROM {$wpdb->posts}
			 WHERE post_type = 'attachment' AND post_status = 'inherit'
			 ORDER BY ym DESC"
		);
		wp_cache_set( 'mbdl_media_months', $months_raw, '', HOUR_IN_SECONDS );
	}
	?>
	<div class="mbdl-toolbar" style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;background:#f0f6ff;border:1px solid #dbeafe;border-radius:8px;padding:10px 16px;margin-bottom:10px;">
		<div style="display:flex;align-items:center;gap:6px;font-size:13px;color:#1e40af;font-weight:600;">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#1e40af" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
			<?php if ( $total > 0 ) : ?>
				<?php echo esc_html( number_format_i18n( $total ) ); ?> ZIPs created with Media Bulk Download
			<?php else : ?>
				Media Bulk Download — ready to use
			<?php endif; ?>
		</div>
		<div style="margin-left:auto;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
			<label style="font-size:12px;color:#64748b;font-weight:500;white-space:nowrap;">Quick download:</label>
			<select id="mbdl-type-select" style="font-size:12px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:4px;">
				<option value="">By file type…</option>
				<option value="image">All Images</option>
				<option value="video">All Videos</option>
				<option value="application/pdf">All PDFs</option>
				<option value="audio">All Audio</option>
				<option value="application">All Documents</option>
			</select>
			<button id="mbdl-type-download" class="button button-small" style="font-size:12px;" disabled>Download Type</button>
			<span style="color:#cbd5e1;">|</span>
			<select id="mbdl-month-select" style="font-size:12px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:4px;">
				<option value="">By month…</option>
				<?php foreach ( (array) $months_raw as $m ) : ?>
					<option value="<?php echo esc_attr( $m->ym ); ?>"><?php echo esc_html( $m->label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button id="mbdl-month-download" class="button button-small" style="font-size:12px;" disabled>Download Month</button>
		</div>
	</div>
	<script>
	(function(){
		function mbdlFetch(action, params, btn, label) {
			btn.disabled = true;
			btn.textContent = 'Preparing…';
			var url = PluginnestsMBDL.ajax_url + '?action=' + action + '&mbdl_nonce=' + PluginnestsMBDL.nonce + '&' + params;

			/* The archive is built in ONE request. When PHP hits max_execution_time
			   the connection dies without ever sending JSON, so this promise never
			   settles and the button sat on "Preparing…" indefinitely - a customer
			   watched it for hours. Bound the wait and say what to do instead. */
			var ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
			var timedOut = false;
			var waited = 0;

			function finish() {
				clearTimeout(timer);
				clearInterval(tick);
				btn.textContent = label;
				btn.disabled = false;
			}

			var timer = setTimeout(function () {
				timedOut = true;
				if (ctrl) { ctrl.abort(); }
				finish();
				alert('This is taking longer than the server allows, so the download was stopped.'
					+ '\n\nThis usually means the selection is too large to package in one go. '
					+ 'Please use Bulk select in the Media Library and download in smaller batches.');
			}, 180000);

			/* Show the wait climbing so it never looks frozen. */
			var tick = setInterval(function () {
				waited += 10;
				btn.textContent = 'Preparing… ' + waited + 's';
			}, 10000);

			fetch(url, ctrl ? { signal: ctrl.signal } : undefined).then(function (r) {
				return r.json();
			}).then(function (res) {
				finish();
				if (res.success && res.data.url) {
					var a = document.createElement('a');
					a.href = res.data.url;
					a.download = '';
					document.body.appendChild(a);
					a.click();
					a.remove();
				} else {
					alert(res.data && res.data.message ? res.data.message : 'Download failed.');
				}
			}).catch(function () {
				if (timedOut) { return; } /* the timer already reported and reset */
				finish();
				alert('Download failed. Please try again.');
			});
		}

		/* Download by month */
		var mSel = document.getElementById('mbdl-month-select');
		var mBtn = document.getElementById('mbdl-month-download');
		if (mSel && mBtn) {
			mSel.addEventListener('change', function(){ mBtn.disabled = !mSel.value; });
			mBtn.addEventListener('click', function(){
				if (!mSel.value) return;
				mbdlFetch('pluginnests_mbdl_month_download', 'month=' + encodeURIComponent(mSel.value), mBtn, 'Download Month');
			});
		}

		/* Download by file type */
		var tSel = document.getElementById('mbdl-type-select');
		var tBtn = document.getElementById('mbdl-type-download');
		if (tSel && tBtn) {
			tSel.addEventListener('change', function(){ tBtn.disabled = !tSel.value; });
			tBtn.addEventListener('click', function(){
				if (!tSel.value) return;
				mbdlFetch('pluginnests_mbdl_type_download', 'mime_type=' + encodeURIComponent(tSel.value), tBtn, 'Download Type');
			});
		}


	})();
	</script>
	<?php
} );

/**
 * AJAX: Download all media from a specific month.
 */
add_action( 'wp_ajax_pluginnests_mbdl_month_download', function () {
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error( [ 'message' => 'Permission denied.' ] );
	}
	if ( ! isset( $_GET['mbdl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['mbdl_nonce'] ) ), 'pluginnests_mbdl_download' ) ) {
		wp_send_json_error( [ 'message' => 'Security check failed.' ] );
	}

	$month = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';
	if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
		wp_send_json_error( [ 'message' => 'Invalid month.' ] );
	}

	$parts = explode( '-', $month );
	$query = new WP_Query( [
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'year'           => (int) $parts[0],
		'monthnum'       => (int) $parts[1],
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'date',
		'order'          => 'DESC',
	] );
	$ids = $query->posts;

	if ( empty( $ids ) ) {
		wp_send_json_error( [ 'message' => 'No media found for this month.' ] );
	}

	// Check limits for free users
	$check = pluginnests_mbdl_user_can_download( count( $ids ) );
	if ( is_wp_error( $check ) ) {
		wp_send_json_error( [ 'message' => $check->get_error_message() ] );
	}

	// Quick download builds the whole archive in one request; give it room,
	// and say so plainly if the selection is too large to finish.
	$ready = pluginnests_mbdl_prepare_bulk_run( count( $ids ) );
	if ( is_wp_error( $ready ) ) {
		wp_send_json_error( [ 'message' => $ready->get_error_message() ] );
	}

	// A file count under the ceiling can still be far too large to finish: a
	// few dozen large PDFs time out where a few hundred thumbnails would not.
	// Check the bytes too, and refuse with a clear message rather than dying
	// mid-request and leaving the button stuck on "Preparing..." forever.
	$fits = pluginnests_mbdl_check_bulk_size( $ids );
	if ( is_wp_error( $fits ) ) {
		wp_send_json_error( array( 'message' => $fits->get_error_message() ) );
	}

	$paths = pluginnests_mbdl_get_files_from_ids( $ids );

	$zipurl = pluginnests_mbdl_generate_zip( $paths, 'media-' . $month . '.zip', array_values( $ids ) );
	if ( is_wp_error( $zipurl ) ) {
		wp_send_json_error( [ 'message' => $zipurl->get_error_message() ] );
	}

	pluginnests_mbdl_track_usage();
	wp_send_json_success( [ 'url' => esc_url_raw( $zipurl ) ] );
} );

/**
 * AJAX: Download all media of a specific file type.
 */
add_action( 'wp_ajax_pluginnests_mbdl_type_download', function () {
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error( [ 'message' => 'Permission denied.' ] );
	}
	if ( ! isset( $_GET['mbdl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['mbdl_nonce'] ) ), 'pluginnests_mbdl_download' ) ) {
		wp_send_json_error( [ 'message' => 'Security check failed.' ] );
	}

	$mime_type = isset( $_GET['mime_type'] ) ? sanitize_text_field( wp_unslash( $_GET['mime_type'] ) ) : '';
	if ( ! $mime_type ) {
		wp_send_json_error( [ 'message' => 'Invalid file type.' ] );
	}

	// Map short types to MIME type prefix
	$allowed_types = [ 'image', 'video', 'audio', 'application/pdf', 'application' ];
	if ( ! in_array( $mime_type, $allowed_types, true ) ) {
		wp_send_json_error( [ 'message' => 'Invalid file type.' ] );
	}

	$query = new WP_Query( [
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => $mime_type,
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'date',
		'order'          => 'DESC',
	] );
	$ids = $query->posts;

	if ( empty( $ids ) ) {
		wp_send_json_error( [ 'message' => 'No files found for this type.' ] );
	}

	$check = pluginnests_mbdl_user_can_download( count( $ids ) );
	if ( is_wp_error( $check ) ) {
		wp_send_json_error( [ 'message' => $check->get_error_message() ] );
	}

	// Quick download builds the whole archive in one request; give it room,
	// and say so plainly if the selection is too large to finish.
	$ready = pluginnests_mbdl_prepare_bulk_run( count( $ids ) );
	if ( is_wp_error( $ready ) ) {
		wp_send_json_error( [ 'message' => $ready->get_error_message() ] );
	}

	// A file count under the ceiling can still be far too large to finish: a
	// few dozen large PDFs time out where a few hundred thumbnails would not.
	// Check the bytes too, and refuse with a clear message rather than dying
	// mid-request and leaving the button stuck on "Preparing..." forever.
	$fits = pluginnests_mbdl_check_bulk_size( $ids );
	if ( is_wp_error( $fits ) ) {
		wp_send_json_error( array( 'message' => $fits->get_error_message() ) );
	}

	$paths = pluginnests_mbdl_get_files_from_ids( $ids );

	$type_slug = str_replace( '/', '-', $mime_type );
	$zipurl = pluginnests_mbdl_generate_zip( $paths, 'media-' . $type_slug . '-' . gmdate( 'Ymd' ) . '.zip', array_values( $ids ) );
	if ( is_wp_error( $zipurl ) ) {
		wp_send_json_error( [ 'message' => $zipurl->get_error_message() ] );
	}

	pluginnests_mbdl_track_usage();
	wp_send_json_success( [ 'url' => esc_url_raw( $zipurl ) ] );
} );

/**
 * Review nudge — shows on Media Library after 7 days of plugin activation.
 * Dismissible for 7 days.
 */
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || $screen->id !== 'upload' ) {
		return;
	}

	$review_dismissed_until = (int) get_user_meta( get_current_user_id(), 'mbdl_review_dismissed', true );
	if ( $review_dismissed_until && time() < $review_dismissed_until ) {
		return;
	}

	$installed = get_option( 'mbdl_installed_at' );
	if ( ! $installed ) {
		update_option( 'mbdl_installed_at', time(), false );
		return;
	}

	if ( time() - (int) $installed < 7 * DAY_IN_SECONDS ) {
		return;
	}

	// Ask only people the plugin has actually worked for. A bare 7-day timer
	// also prompts users who never completed a download - or who hit a limit
	// and gave up - which reads as nagging and earns nothing. Two successful
	// ZIPs means they have just seen it do its job.
	if ( (int) get_option( 'mbdl_total_downloads', 0 ) < 2 ) {
		return;
	}

	$dismiss_url = wp_nonce_url(
		admin_url( 'admin-post.php?action=mbdl_dismiss_review' ),
		'mbdl_dismiss_review'
	);
	?>
	<div class="notice notice-info is-dismissible mbdl-notice" data-mbdl-dismiss="<?php echo esc_url( $dismiss_url ); ?>" style="border-left-color:#2563eb;">
		<p>
			<strong>Enjoying Media Bulk Download?</strong>
			A quick review on WordPress.org helps other users find the plugin — it only takes 30 seconds.
			<a href="https://wordpress.org/support/plugin/media-bulk-download-lite/reviews/#new-post" target="_blank" style="color:#2563eb;font-weight:700;">Leave a review &rarr;</a>
			&nbsp;&nbsp;
			<a href="<?php echo esc_url( $dismiss_url ); ?>" style="color:#94a3b8;font-size:12px;">Dismiss</a>
		</p>
	</div>
	<?php
} );

/** Handle review notice dismissal */
add_action( 'admin_post_mbdl_dismiss_review', function () {
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_die( 'Forbidden', 403 );
	}
	check_admin_referer( 'mbdl_dismiss_review' );
	update_user_meta( get_current_user_id(), 'mbdl_review_dismissed', time() + ( 7 * DAY_IN_SECONDS ) );
	wp_safe_redirect( admin_url( 'upload.php' ) );
	exit;
} );
