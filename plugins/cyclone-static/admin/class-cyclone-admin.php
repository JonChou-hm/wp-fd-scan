<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin UI: menus, settings, and AJAX handlers.
 */
class Cyclone_Admin {

	public static function init(): void {
		add_action( 'admin_menu',              [ __CLASS__, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts',   [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'admin_enqueue_scripts',   [ __CLASS__, 'enqueue_deactivation_assets' ] );
		add_action( 'admin_notices',           [ __CLASS__, 'admin_notices' ] );
		add_action( 'admin_footer-plugins.php', [ __CLASS__, 'deactivation_modal' ] );

		// AJAX handlers
		$actions = [
			'cyclone_generate_all',
			'cyclone_discover_sitemap',
			'cyclone_clear_all',
			'cyclone_process_now',
			'cyclone_toggle_enabled',
			'cyclone_regenerate_url',
			'cyclone_delete_url',
			'cyclone_save_settings',
			'cyclone_get_status',
		];
		foreach ( $actions as $action ) {
			add_action( "wp_ajax_{$action}", [ __CLASS__, $action ] );
		}

	}

	// -------------------------------------------------------------------------
	// Menu registration
	// -------------------------------------------------------------------------

	public static function register_menu(): void {
		add_menu_page(
			__( 'Cyclone Static', 'cyclone-static' ),
			__( 'Cyclone Static', 'cyclone-static' ),
			'manage_options',
			'cyclone-static',
			[ __CLASS__, 'page_dashboard' ],
			CYCLONE_PLUGIN_URL . 'assets/menu-icon.svg',
			81
		);
		add_submenu_page(
			'cyclone-static',
			__( 'Dashboard — Cyclone Static', 'cyclone-static' ),
			__( 'Dashboard', 'cyclone-static' ),
			'manage_options',
			'cyclone-static',
			[ __CLASS__, 'page_dashboard' ]
		);
		add_submenu_page(
			'cyclone-static',
			__( 'Posts & Pages — Cyclone Static', 'cyclone-static' ),
			__( 'Posts & Pages', 'cyclone-static' ),
			'manage_options',
			'cyclone-static-pages',
			[ __CLASS__, 'page_pages' ]
		);
		add_submenu_page(
			'cyclone-static',
			__( 'Settings — Cyclone Static', 'cyclone-static' ),
			__( 'Settings', 'cyclone-static' ),
			'manage_options',
			'cyclone-static-settings',
			[ __CLASS__, 'page_settings' ]
		);
		add_submenu_page(
			'cyclone-static',
			'',
			'<span style="color:#7dc7ff;">&#9642; ' . esc_html__( 'Documentation', 'cyclone-static' ) . '</span>',
			'manage_options',
			'https://kryptonmediagroup.com'
		);
	}

	// -------------------------------------------------------------------------
	// Page renderers
	// -------------------------------------------------------------------------

	public static function page_dashboard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'cyclone-static' ) );
		}
		include CYCLONE_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	public static function page_pages(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'cyclone-static' ) );
		}

		// Handle bulk actions submitted via form POST
		if ( isset( $_POST['action'], $_POST['url'], $_POST['_wpnonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'cyclone_bulk_action' ) ) {
				$action = sanitize_text_field( wp_unslash( $_POST['action'] ) );
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_unslash and esc_url_raw applied via array_map; PHPCS cannot trace through callbacks
				$urls   = array_map( 'esc_url_raw', array_map( 'wp_unslash', (array) $_POST['url'] ) );
				foreach ( $urls as $url ) {
					if ( $action === 'regenerate' ) {
						Cyclone_Queue::enqueue( $url, null, 2 );
					} elseif ( $action === 'delete' ) {
						Cyclone_Generator::delete_file( $url );
					}
				}
				add_action( 'admin_notices', function() use ( $action, $urls ) {
					$count = count( $urls );
					if ( $action === 'regenerate' ) {
						/* translators: %d: number of URLs queued for regeneration */
						$msg = sprintf( _n( 'Queued %d URL for regeneration.', 'Queued %d URL(s) for regeneration.', $count, 'cyclone-static' ), $count );
					} else {
						/* translators: %d: number of cache entries deleted */
						$msg = sprintf( _n( 'Deleted cache for %d URL.', 'Deleted cache for %d URL(s).', $count, 'cyclone-static' ), $count );
					}
					echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
				} );
			}
		}

		include CYCLONE_PLUGIN_DIR . 'admin/views/pages-list.php';
	}

	public static function page_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'cyclone-static' ) );
		}

		include CYCLONE_PLUGIN_DIR . 'admin/views/settings.php';
	}

	// -------------------------------------------------------------------------
	// Asset enqueuing
	// -------------------------------------------------------------------------

	public static function enqueue_assets( string $hook ): void {
		if ( strpos( $hook, 'cyclone-static' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'cyclone-admin',
			CYCLONE_PLUGIN_URL . 'assets/admin.css',
			[],
			filemtime( CYCLONE_PLUGIN_DIR . 'assets/admin.css' )
		);

		wp_enqueue_script(
			'cyclone-admin',
			CYCLONE_PLUGIN_URL . 'assets/admin.js',
			[ 'jquery' ],
			filemtime( CYCLONE_PLUGIN_DIR . 'assets/admin.js' ),
			true
		);

		wp_localize_script( 'cyclone-admin', 'CycloneAdmin', [
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'cyclone_ajax' ),
		] );

		// Collapsible-section toggle logic for the Settings page.
		// Attached here so no inline <script> tags appear in the view template.
		wp_add_inline_script( 'cyclone-admin', '
(function () {
	function initToggle(toggleId, guideId) {
		var btn = document.getElementById(toggleId);
		if (!btn) return;
		btn.addEventListener("click", function () {
			var guide = document.getElementById(guideId);
			var expanded = this.getAttribute("aria-expanded") === "true";
			guide.style.display = expanded ? "none" : "block";
			this.setAttribute("aria-expanded", expanded ? "false" : "true");
			this.textContent = (expanded ? "\u25BA " : "\u25BC ") + this.dataset.label;
		});
	}
	initToggle("cyclone-nginx-toggle", "cyclone-nginx-guide");
	initToggle("cyclone-w3tc-toggle",  "cyclone-w3tc-guide");
}());
' );
	}

	public static function enqueue_deactivation_assets( string $hook ): void {
		if ( $hook !== 'plugins.php' ) {
			return;
		}
		wp_register_script( 'cyclone-deactivate', false, [], CYCLONE_VERSION, true );
		wp_enqueue_script( 'cyclone-deactivate' );
		wp_localize_script( 'cyclone-deactivate', 'CycloneDeactivate', [
			'pluginRow' => plugin_basename( CYCLONE_PLUGIN_FILE ),
		] );
		wp_add_inline_script( 'cyclone-deactivate', '
document.addEventListener("DOMContentLoaded", function () {
	var overlay   = document.getElementById("cyclone-deactivate-overlay");
	if (!overlay) return;
	var btnKeep   = document.getElementById("cyclone-deactivate-keep");
	var btnDelete = document.getElementById("cyclone-deactivate-delete");
	var btnCancel = document.getElementById("cyclone-deactivate-cancel");
	var row = document.querySelector("tr[data-plugin=\"" + CycloneDeactivate.pluginRow + "\"]");
	if (!row) return;
	var link = row.querySelector(".deactivate a");
	if (!link) return;
	var href = link.href;
	link.addEventListener("click", function (e) {
		e.preventDefault();
		overlay.style.display = "flex";
		btnKeep.focus();
	});
	btnKeep.addEventListener("click", function () {
		window.location.href = href + "&cyclone_cache_action=keep";
	});
	btnDelete.addEventListener("click", function () {
		window.location.href = href + "&cyclone_cache_action=delete";
	});
	btnCancel.addEventListener("click", function () {
		overlay.style.display = "none";
		link.focus();
	});
	overlay.addEventListener("click", function (e) {
		if (e.target === overlay) {
			overlay.style.display = "none";
			link.focus();
		}
	});
	document.addEventListener("keydown", function (e) {
		if (e.key === "Escape" && overlay.style.display === "flex") {
			overlay.style.display = "none";
			link.focus();
		}
	});
});
' );
	}

	// -------------------------------------------------------------------------
	// Admin notices
	// -------------------------------------------------------------------------

	public static function admin_notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'cyclone' ) === false ) {
			return;
		}

		if ( ! Cyclone_Htaccess::is_file_writable() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Cyclone Static', 'cyclone-static' ) . ':</strong> '
				. esc_html( get_home_path() . '.htaccess' )
				. ' ' . esc_html__( 'is not writable. Static serving rules cannot be installed. Please make the file writable and then deactivate/reactivate the plugin.', 'cyclone-static' ) . '</p></div>';
		}

		if ( Cyclone_Options::is_enabled() && ! Cyclone_Htaccess::block_exists() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Cyclone Static', 'cyclone-static' ) . ':</strong> '
				. esc_html__( '.htaccess rules are missing.', 'cyclone-static' ) . ' '
				. '<a href="' . esc_url( admin_url( 'admin.php?page=cyclone-static&action=reinstall_htaccess&_wpnonce=' . wp_create_nonce( 'cyclone_reinstall_htaccess' ) ) ) . '">' . esc_html__( 'Click here to reinstall them.', 'cyclone-static' ) . '</a></p></div>';
		}

		// Handle reinstall htaccess action
		if ( isset( $_GET['action'], $_GET['_wpnonce'] )
			&& $_GET['action'] === 'reinstall_htaccess'
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cyclone_reinstall_htaccess' )
			&& current_user_can( 'manage_options' )
		) {
			if ( Cyclone_Htaccess::write_rules() ) {
				echo '<div class="notice notice-success"><p><strong>' . esc_html__( 'Cyclone Static', 'cyclone-static' ) . ':</strong> ' . esc_html__( '.htaccess rules reinstalled.', 'cyclone-static' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Cyclone Static', 'cyclone-static' ) . ':</strong> ' . esc_html__( 'Could not write .htaccess rules.', 'cyclone-static' ) . '</p></div>';
			}
		}

		// Legacy cache migration notice — shown after upgrading to v1.1.29, which moved
		// the default cache location from wp-content/cyclone-static to the uploads directory.
		$legacy_dir   = WP_CONTENT_DIR . '/' . CYCLONE_CACHE_DEFAULT_SUBDIR;
		$current_cache = Cyclone_Options::get_cache_dir();
		if ( $legacy_dir !== $current_cache
			&& is_dir( $legacy_dir )
			&& ! get_option( 'cyclone_legacy_cache_dismissed' )
		) {
			// Handle delete action
			if ( isset( $_GET['action'], $_GET['_wpnonce'] )
				&& $_GET['action'] === 'cyclone_delete_legacy_cache'
				&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cyclone_delete_legacy_cache' )
				&& current_user_can( 'manage_options' )
			) {
				self::delete_legacy_cache( $legacy_dir );
				update_option( 'cyclone_legacy_cache_dismissed', true, false );
				echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Cyclone Static', 'cyclone-static' ) . ':</strong> ' . esc_html__( 'Legacy cache directory deleted.', 'cyclone-static' ) . '</p></div>';
			} elseif ( isset( $_GET['action'], $_GET['_wpnonce'] )
				&& $_GET['action'] === 'cyclone_dismiss_legacy_cache'
				&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cyclone_dismiss_legacy_cache' )
				&& current_user_can( 'manage_options' )
			) {
				// Handle dismiss action
				update_option( 'cyclone_legacy_cache_dismissed', true, false );
			} else {
				$delete_url  = admin_url( 'admin.php?page=cyclone-static&action=cyclone_delete_legacy_cache&_wpnonce=' . wp_create_nonce( 'cyclone_delete_legacy_cache' ) );
				$dismiss_url = admin_url( 'admin.php?page=cyclone-static&action=cyclone_dismiss_legacy_cache&_wpnonce=' . wp_create_nonce( 'cyclone_dismiss_legacy_cache' ) );
				echo '<div class="notice notice-warning"><p>'
					. '<strong>' . esc_html__( 'Cyclone Static', 'cyclone-static' ) . ':</strong> '
					. sprintf(
						/* translators: %s: path to the old cache directory */
						wp_kses( __( 'After upgrading to v1.1.29, cached files are now stored in the uploads directory. Your old cache directory (<code>%s</code>) is no longer used and can be safely deleted.', 'cyclone-static' ), [ 'code' => [] ] ),
						esc_html( $legacy_dir )
					)
					. ' &nbsp;<a href="' . esc_url( $delete_url ) . '" class="button button-small">' . esc_html__( 'Delete old files', 'cyclone-static' ) . '</a>'
					. ' &nbsp;<a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'cyclone-static' ) . '</a>'
					. '</p></div>';
			}
		}
	}

	private static function delete_legacy_cache( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing our own legacy cache subdirectory
				@rmdir( $item->getRealPath() );
			} else {
				wp_delete_file( $item->getRealPath() );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing our own legacy cache subdirectory
		@rmdir( $dir );
	}

	// -------------------------------------------------------------------------
	// AJAX handlers — all require manage_options + nonce
	// -------------------------------------------------------------------------

	private static function ajax_check(): void {
		check_ajax_referer( 'cyclone_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized', 'cyclone-static' ), 403 );
		}
	}

	public static function cyclone_generate_all(): void {
		self::ajax_check();
		$count = Cyclone_Generator::generate_all();
		wp_send_json_success( [
			/* translators: %d: number of URLs queued */
			'message' => sprintf( __( 'Queued %d URL(s) for generation. Processing via background cron.', 'cyclone-static' ), $count ),
			'count'   => $count,
		] );
	}

	public static function cyclone_discover_sitemap(): void {
		self::ajax_check();
		// Allow extra time — large sites have many sub-sitemaps to fetch
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- intentional; large sitemap discovery needs extra time
		@set_time_limit( 300 );
		$result = Cyclone_Generator::discover_from_sitemap();
		$msg    = sprintf(
			/* translators: 1: number of URLs, 2: number of sitemaps */
			__( 'Discovered %1$d URL(s) from %2$d sitemap(s). Processing via background cron.', 'cyclone-static' ),
			$result['enqueued'],
			$result['sitemaps_read']
		);
		if ( ! empty( $result['errors'] ) ) {
			$msg .= ' ' . __( 'Warnings:', 'cyclone-static' ) . ' ' . implode( '; ', $result['errors'] );
		}
		wp_send_json_success( array_merge( $result, [ 'message' => $msg ] ) );
	}

	public static function cyclone_clear_all(): void {
		self::ajax_check();
		Cyclone_Generator::delete_all();
		Cyclone_Queue::purge();
		Cyclone_Stats::clear_log();
		wp_send_json_success( [ 'message' => __( 'All cached files and queued items have been removed.', 'cyclone-static' ) ] );
	}

	public static function cyclone_process_now(): void {
		self::ajax_check();
		$result = Cyclone_Cron::process_batch( (int) Cyclone_Options::get( 'cron_batch_size', 5 ) );
		wp_send_json_success( array_merge( $result, [
			'message' => sprintf(
				/* translators: 1: processed count, 2: succeeded count, 3: failed count */
				__( 'Processed %1$d item(s): %2$d succeeded, %3$d failed.', 'cyclone-static' ),
				$result['processed'],
				$result['succeeded'],
				$result['failed']
			),
		] ) );
	}

	public static function cyclone_toggle_enabled(): void {
		self::ajax_check();
		$enabled = ! Cyclone_Options::is_enabled();
		Cyclone_Options::set( 'enabled', $enabled );

		if ( $enabled ) {
			Cyclone_Htaccess::write_rules();
		} else {
			Cyclone_Htaccess::remove_rules();
		}

		wp_send_json_success( [
			'enabled' => $enabled,
			'message' => $enabled ? __( 'Static caching enabled.', 'cyclone-static' ) : __( 'Static caching disabled. .htaccess rules removed.', 'cyclone-static' ),
		] );
	}

	public static function cyclone_regenerate_url(): void {
		self::ajax_check();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by ajax_check(); esc_url_raw sanitizes
		$url = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) );
		if ( empty( $url ) ) {
			wp_send_json_error( __( 'No URL provided.', 'cyclone-static' ) );
		}
		Cyclone_Queue::enqueue( $url, null, 1 );
		/* translators: %s: URL that was queued */
		wp_send_json_success( [ 'message' => sprintf( __( 'Queued for regeneration: %s', 'cyclone-static' ), $url ) ] );
	}

	public static function cyclone_delete_url(): void {
		self::ajax_check();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by ajax_check(); esc_url_raw sanitizes
		$url = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) );
		if ( empty( $url ) ) {
			wp_send_json_error( __( 'No URL provided.', 'cyclone-static' ) );
		}
		$deleted = Cyclone_Generator::delete_file( $url );
		wp_send_json_success( [
			/* translators: %s: URL whose cache was deleted */
			'message' => $deleted ? sprintf( __( 'Deleted cache for: %s', 'cyclone-static' ), $url ) : sprintf( __( 'No cached file found for: %s', 'cyclone-static' ), $url ),
			'deleted' => $deleted,
		] );
	}

	public static function cyclone_save_settings(): void {
		self::ajax_check();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by ajax_check() above
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash applied where string; (int) cast sanitizes numerics
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- (int) cast is effective sanitization for numeric fields

		$data = [
			'enabled'             => ! empty( $_POST['enabled'] ),
			'cron_interval'       => max( 30, (int) ( $_POST['cron_interval'] ?? 60 ) ),
			'cron_batch_size'     => max( 1, min( 50, (int) ( $_POST['cron_batch_size'] ?? 2 ) ) ),
			'cron_throttle_ms'    => max( 0, min( 5000, (int) ( $_POST['cron_throttle_ms'] ?? 500 ) ) ),
			'include_categories'  => ! empty( $_POST['include_categories'] ),
			'include_tags'        => ! empty( $_POST['include_tags'] ),
			'block_xmlrpc'        => ! empty( $_POST['block_xmlrpc'] ),
			'force_http_loopback' => ! empty( $_POST['force_http_loopback'] ),
			'loopback_url'        => esc_url_raw( wp_unslash( $_POST['loopback_url'] ?? '' ) ),
			'disk_warn_pct'       => max( 1, min( 99, (int) ( $_POST['disk_warn_pct']     ?? 20 ) ) ),
			'disk_critical_pct'   => max( 1, min( 99, (int) ( $_POST['disk_critical_pct'] ?? 10 ) ) ),
		];

		// Excluded patterns: one per line, sanitize each
		$raw      = wp_unslash( $_POST['excluded_patterns'] ?? '' );
		$patterns = array_filter( array_map( 'sanitize_text_field', explode( "\n", $raw ) ) );
		$data['excluded_patterns'] = array_values( $patterns );

		// Cache directory: must be an absolute path under the uploads directory or empty
		$cache_dir = sanitize_text_field( wp_unslash( $_POST['cache_dir'] ?? '' ) );
		if ( $cache_dir !== '' ) {
			$cache_dir   = rtrim( $cache_dir, '/\\' );
			$upload_base = wp_upload_dir()['basedir'];
			if ( ! str_starts_with( $cache_dir, $upload_base ) ) {
				wp_send_json_error( __( 'Cache directory must be inside the uploads directory.', 'cyclone-static' ) );
			}
		}
		$data['cache_dir'] = $cache_dir;

		// phpcs:enable WordPress.Security.NonceVerification.Missing
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		Cyclone_Options::set_all( $data );

		// Rewrite .htaccess with updated rules
		Cyclone_Htaccess::write_rules();

		// Reschedule cron with new interval
		Cyclone_Cron::reschedule();

		wp_send_json_success( [ 'message' => __( 'Settings saved.', 'cyclone-static' ) ] );
	}

	public static function cyclone_get_status(): void {
		self::ajax_check();
		$stats = Cyclone_Stats::get_stats();
		wp_send_json_success( [
			'enabled'       => Cyclone_Options::is_enabled(),
			'htaccess_ok'   => Cyclone_Htaccess::block_exists(),
			'total_files'   => $stats['total_files'],
			'total_size'    => Cyclone_Stats::format_bytes( (int) $stats['total_bytes'] ),
			/* translators: %s: human-readable time difference */
			'newest'        => $stats['newest_mtime'] ? sprintf( __( '%s ago', 'cyclone-static' ), human_time_diff( $stats['newest_mtime'] ) ) : __( 'Never', 'cyclone-static' ),
			'queue_pending' => Cyclone_Queue::count_pending(),
			'queue_failed'  => Cyclone_Queue::count_failed(),
		] );
	}

	// -------------------------------------------------------------------------
	// Deactivation modal — shown on the Plugins page so users can choose what
	// to do with their cache files before the plugin is deactivated.
	// -------------------------------------------------------------------------

	public static function deactivation_modal(): void {
		$stats      = Cyclone_Stats::get_stats();
		$file_count = (int) $stats['total_files'];

		// No cached files — no need to ask.
		if ( $file_count === 0 ) {
			return;
		}

		$cache_dir  = Cyclone_Options::get_cache_dir();
		$size       = Cyclone_Stats::format_bytes( (int) $stats['total_bytes'] );
		$plugin_row = plugin_basename( CYCLONE_PLUGIN_FILE );
		?>
		<div id="cyclone-deactivate-overlay" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.65);z-index:100000;align-items:center;justify-content:center;">
			<div role="dialog" aria-modal="true" aria-labelledby="cyclone-deactivate-title" style="background:#fff;border-radius:4px;padding:28px 32px;max-width:500px;width:90%;box-shadow:0 6px 32px rgba(0,0,0,0.35);">
				<h2 id="cyclone-deactivate-title" style="margin:0 0 12px;"><?php esc_html_e( 'Deactivate Cyclone Static', 'cyclone-static' ); ?></h2>
				<p style="margin:0 0 12px;"><?php esc_html_e( 'What should happen to your cached static files?', 'cyclone-static' ); ?></p>
				<table style="font-size:13px;margin-bottom:16px;border-collapse:collapse;">
					<tr>
						<td style="padding:2px 12px 2px 0;color:#666;"><?php esc_html_e( 'Location', 'cyclone-static' ); ?></td>
						<td><code><?php echo esc_html( $cache_dir ); ?></code></td>
					</tr>
					<tr>
						<td style="padding:2px 12px 2px 0;color:#666;"><?php esc_html_e( 'Cached files', 'cyclone-static' ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $file_count ) . ' ' . _n( 'file', 'files', $file_count, 'cyclone-static' ) . ', ' . $size ); ?></td>
					</tr>
				</table>
				<p style="margin:0 0 20px;color:#555;"><?php esc_html_e( 'If you plan to reactivate, keep your files — they will be served immediately upon reactivation.', 'cyclone-static' ); ?></p>
				<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
					<button id="cyclone-deactivate-keep" class="button button-primary"><?php esc_html_e( 'Keep cache files', 'cyclone-static' ); ?></button>
					<button id="cyclone-deactivate-delete" class="button" style="border-color:#b32d2e;color:#b32d2e;"><?php esc_html_e( 'Delete cache files', 'cyclone-static' ); ?></button>
					<button id="cyclone-deactivate-cancel" class="button-link" style="margin-left:auto;"><?php esc_html_e( 'Cancel', 'cyclone-static' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}
}
