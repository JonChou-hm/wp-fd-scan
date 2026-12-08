<?php
/**
 * Plugin Name:       BitSplit Media Delivery
 * Description:        Stop serving ready-to-download media files. Add friction to direct downloads, hotlinking, and generic scraping.
 * Version:           1.3.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            frolpaxa
 * Author URI:        https://github.com/frolpaxa
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       bitsplit-media-delivery
 *
 * @package BitSplit_WP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switch from another installed BitSplit package before this file declares the
 * shared functions and classes. This avoids duplicate declarations while one
 * installed package replaces another.
 */
if ( defined( 'BITSPLIT_WP_VERSION' ) ) {
	$bitsplit_wp_activating_plugin = plugin_basename( __FILE__ );
	add_action( 'activate_' . $bitsplit_wp_activating_plugin, 'bitsplit_wp_begin_version_switch', 1 );
	add_action(
		'activate_' . $bitsplit_wp_activating_plugin,
		static function () use ( $bitsplit_wp_activating_plugin ) {
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$active_plugins = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$active_plugins = array_merge(
					$active_plugins,
					array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
				);
			}

			foreach ( array_unique( $active_plugins ) as $active_plugin ) {
				if ( $bitsplit_wp_activating_plugin === $active_plugin ) {
					continue;
				}

				$active_file = WP_PLUGIN_DIR . '/' . $active_plugin;
				if ( ! is_file( $active_file ) ) {
					continue;
				}

				$plugin_data = get_plugin_data( $active_file, false, false );
				if ( 'bitsplit-media-delivery' !== $plugin_data['TextDomain'] ) {
					continue;
				}

				deactivate_plugins( $active_plugin, false, is_plugin_active_for_network( $active_plugin ) );
			}
		},
		2
	);
} else {

// phpcs:disable WordPress.Security.NonceVerification -- Admin mutations verify nonces before calling redirect helpers; GET parameters below only render status notices.

define( 'BITSPLIT_WP_VERSION', '1.3.0' );
define( 'BITSPLIT_WP_CAP', 'manage_options' );

/** Mark the current activation as a switch from another BitSplit package. */
function bitsplit_wp_begin_version_switch() {
	$GLOBALS['bitsplit_wp_version_switching'] = true;
	update_option( 'bitsplit_version_switch_pending', '1', false );
}

require_once plugin_dir_path( __FILE__ ) . 'includes/class-bitsplit.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-bitsplit-media.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-bitsplit-secure.php';

/**
 * Restore protected media and remove plugin-owned data during uninstall.
 */
function bitsplit_wp_uninstall_cleanup() {
	BitSplit_Media::restore_all();

	delete_option( 'bitsplit_media_protect' );
	delete_option( 'bitsplit_media_mode' );
	delete_option( 'bitsplit_storage_mode' );
	delete_option( 'bitsplit_raw_storage_migrated' );
	delete_option( 'bitsplit_access_mode' );
	delete_option( 'bitsplit_version_switch_pending' );
	delete_transient( 'bitsplit_deny_status' );
	delete_post_meta_by_key( '_bitsplit_private' );
	delete_post_meta_by_key( '_bitsplit_media' );

	$upload   = wp_upload_dir();
	$priv_dir = trailingslashit( $upload['basedir'] ) . 'bitsplit-private';
	if ( ! is_dir( $priv_dir ) ) {
		return;
	}

	// phpcs:disable WordPress.WP.AlternativeFunctions -- Removes plugin-owned private storage only.
	foreach ( array( 'manifest.json' ) as $filename ) {
		$path = trailingslashit( $priv_dir ) . $filename;
		if ( file_exists( $path ) ) {
			@unlink( $path );
		}
	}
	$remaining = glob( trailingslashit( $priv_dir ) . '*' );
	if ( empty( $remaining ) ) {
		@rmdir( $priv_dir );
	}
	// phpcs:enable WordPress.WP.AlternativeFunctions
}
register_uninstall_hook( __FILE__, 'bitsplit_wp_uninstall_cleanup' );

BitSplit_Media::init();
BitSplit_Secure::init();

/**
 * Restore media on a real deactivation, but preserve it while another installed
 * BitSplit package is activated in the same request.
 */
function bitsplit_wp_deactivate() {
	if ( ! empty( $GLOBALS['bitsplit_wp_version_switching'] ) ) {
		return;
	}
	BitSplit_Media::restore_all();
}
register_deactivation_hook( __FILE__, 'bitsplit_wp_deactivate' );

/** Apply the enabled protection policy after an installation switch. */
function bitsplit_wp_finish_version_switch() {
	if ( '1' !== get_option( 'bitsplit_version_switch_pending', '0' ) ) {
		return;
	}
	if ( BitSplit_Media::enabled() ) {
		BitSplit_Media::protect_all_existing();
	}
	delete_option( 'bitsplit_version_switch_pending' );
}
add_action( 'admin_init', 'bitsplit_wp_finish_version_switch' );

/**
 * Register the admin page under Tools.
 */
function bitsplit_wp_admin_menu() {
	add_management_page(
		__( 'BitSplit', 'bitsplit-media-delivery' ),
		__( 'BitSplit', 'bitsplit-media-delivery' ),
		BITSPLIT_WP_CAP,
		'bitsplit-media-delivery',
		'bitsplit_wp_render_page'
	);
}
add_action( 'admin_menu', 'bitsplit_wp_admin_menu' );

/**
 * Load styles for the BitSplit settings page only.
 *
 * @param string $hook_suffix The current admin page hook suffix.
 */
function bitsplit_wp_enqueue_admin_assets( $hook_suffix ) {
	if ( 'tools_page_bitsplit-media-delivery' !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style(
		'bitsplit-media-delivery-admin',
		plugin_dir_url( __FILE__ ) . 'assets/bitsplit-admin.css',
		array(),
		BITSPLIT_WP_VERSION
	);

	wp_enqueue_script(
		'bitsplit-media-delivery-admin',
		plugin_dir_url( __FILE__ ) . 'assets/bitsplit-admin.js',
		array(),
		BITSPLIT_WP_VERSION,
		true
	);
	wp_localize_script(
		'bitsplit-media-delivery-admin',
		'bitsplitAdminMessages',
		array(
			'on'   => __( 'Turn protection ON? Existing supported media will be moved into private storage. Continue?', 'bitsplit-media-delivery' ),
			'off'  => __( 'Turn protection OFF and restore every file to its normal public location?', 'bitsplit-media-delivery' ),
			'mode' => __( 'Re-process all protected media into the new storage mode?', 'bitsplit-media-delivery' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'bitsplit_wp_enqueue_admin_assets' );

/**
 * Handle encode/decode POST requests early (before headers are sent), so we
 * can stream a file download when the operation succeeds.
 */
function bitsplit_wp_handle_actions() {
	if ( ! isset( $_POST['bitsplit_action'] ) ) {
		return;
	}
	if ( ! current_user_can( BITSPLIT_WP_CAP ) ) {
		wp_die( esc_html__( 'You do not have permission to use BitSplit.', 'bitsplit-media-delivery' ) );
	}

	$action = sanitize_key( wp_unslash( $_POST['bitsplit_action'] ) );

	if ( 'settings' === $action ) {
		check_admin_referer( 'bitsplit_settings' );
		$was_on   = BitSplit_Media::enabled();
		$now_on   = ! empty( $_POST['bitsplit_media_protect'] );
		$now_access = ( isset( $_POST['bitsplit_access_mode'] ) && 'logged_in' === $_POST['bitsplit_access_mode'] ) ? 'logged_in' : 'public';

		// Front delivery bitsplit-encodes on the fly, so GMP is required either way.
		if ( $now_on && ! BitSplit::is_supported() ) {
			bitsplit_wp_redirect_notice( 'nogmp' );
		}
		update_option( BitSplit_Media::OPTION, $now_on ? '1' : '0' );
		update_option( BitSplit_Media::STORAGE_OPTION, 'encode' );
		update_option( BitSplit_Secure::ACCESS_OPTION, $now_access );
		if ( $now_on && ! $was_on ) {
			bitsplit_wp_redirect_count( 'protected', BitSplit_Media::protect_all_existing() );
		} elseif ( ! $now_on && $was_on ) {
			bitsplit_wp_redirect_count( 'restored', BitSplit_Media::restore_all() );
		}
		bitsplit_wp_redirect_notice( 'saved' );
	} elseif ( 'export_backup' === $action ) {
		check_admin_referer( 'bitsplit_backup' );
		bitsplit_wp_stream_download( 'bitsplit-manifest.json', 'application/json', BitSplit_Media::export_manifest() );
	} elseif ( 'import_backup' === $action ) {
		check_admin_referer( 'bitsplit_backup' );
		$data = null;
		$upload_size = isset( $_FILES['bitsplit_manifest']['size'] ) ? (int) $_FILES['bitsplit_manifest']['size'] : 0;
		$upload_tmp  = ! empty( $_FILES['bitsplit_manifest']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['bitsplit_manifest']['tmp_name'] ) ) : '';
		if ( $upload_size > 0 && $upload_size <= 5 * MB_IN_BYTES && $upload_tmp && is_uploaded_file( $upload_tmp ) ) {
			$json = file_get_contents( $upload_tmp );
			$data = json_decode( $json, true );
		}
		if ( ! is_array( $data ) ) {
			bitsplit_wp_redirect_notice( 'badbackup' );
		}
		$r = BitSplit_Media::rebuild_from_manifest( $data );
		bitsplit_wp_redirect_count( 'rebuilt', $r['restored'], $r );
	}
}
add_action( 'admin_init', 'bitsplit_wp_handle_actions' );

/**
 * Redirect back to the plugin page with a notice code.
 */
function bitsplit_wp_redirect_notice( $code ) {
	$args = array(
		'page'            => 'bitsplit-media-delivery',
		'bitsplit_notice' => $code,
	);
	if ( ! empty( $_POST['bitsplit_tab'] ) ) {
		$args['tab'] = sanitize_key( wp_unslash( $_POST['bitsplit_tab'] ) );
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
	exit;
}

/**
 * Redirect back with a notice code plus a count (and optional extra numbers).
 */
function bitsplit_wp_redirect_count( $code, $count, $extra = array() ) {
	$args = array(
		'page'            => 'bitsplit-media-delivery',
		'bitsplit_notice' => $code,
		'bitsplit_count'  => (int) $count,
	);
	if ( isset( $extra['missing'] ) ) {
		$args['bitsplit_missing'] = (int) $extra['missing'];
	}
	if ( isset( $extra['mismatched'] ) ) {
		$args['bitsplit_mismatched'] = (int) $extra['mismatched'];
	}
	if ( ! empty( $_POST['bitsplit_tab'] ) ) {
		$args['tab'] = sanitize_key( wp_unslash( $_POST['bitsplit_tab'] ) );
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
	exit;
}

/**
 * Send a byte string to the browser as a download and stop.
 */
function bitsplit_wp_stream_download( $filename, $mime, $data ) {
	nocache_headers();
	header( 'Content-Type: ' . $mime );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'Content-Length: ' . strlen( $data ) );
	header( 'X-Content-Type-Options: nosniff' );
	echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary payload.
	exit;
}

/**
 * Render the admin page (two panels: Split and Restore).
 */
function bitsplit_wp_render_page() {
	if ( ! current_user_can( BITSPLIT_WP_CAP ) ) {
		return;
	}
	$notice = isset( $_GET['bitsplit_notice'] ) ? sanitize_key( wp_unslash( $_GET['bitsplit_notice'] ) ) : '';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'BitSplit', 'bitsplit-media-delivery' ); ?></h1>
		<p class="description">
			<?php esc_html_e( 'Stop serving ready-to-download media files.', 'bitsplit-media-delivery' ); ?>
		</p>
		<?php bitsplit_wp_render_notice( $notice ); ?>

		<?php if ( ! BitSplit::is_supported() ) : ?>
			<div class="notice notice-error"><p>
				<?php esc_html_e( 'The PHP GMP extension is required and is not installed. Ask your host to enable php-gmp.', 'bitsplit-media-delivery' ); ?>
			</p></div>
		<?php endif; ?>

		<?php
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'protect';
		if ( ! in_array( $tab, array( 'protect', 'backup' ), true ) ) {
			$tab = 'protect';
		}
		?>
		<h2 class="nav-tab-wrapper" style="margin-top:1em;">
			<a href="<?php echo esc_url( admin_url( 'tools.php?page=bitsplit-media-delivery&tab=protect' ) ); ?>" class="nav-tab <?php echo 'protect' === $tab ? 'nav-tab-active' : ''; ?>">
				<?php esc_html_e( 'Media delivery', 'bitsplit-media-delivery' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'tools.php?page=bitsplit-media-delivery&tab=backup' ) ); ?>" class="nav-tab <?php echo 'backup' === $tab ? 'nav-tab-active' : ''; ?>">
				<?php esc_html_e( 'Backup &amp; recovery', 'bitsplit-media-delivery' ); ?>
			</a>
		</h2>

		<?php if ( 'protect' === $tab ) : ?>
		<?php
		$enabled      = BitSplit_Media::enabled();
		$counts       = BitSplit_Media::protected_count();
		$storage_mode = BitSplit_Media::storage_mode();
		$access_mode  = BitSplit_Secure::access_mode();
		?>
		<div class="card" style="max-width:944px;margin-top:24px;">
			<h2><?php esc_html_e( 'Stop serving ready-to-download files', 'bitsplit-media-delivery' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'When enabled, public URLs serve incomplete blocks and the browser reconstructs media through a short-lived session. This deters direct downloads, hotlinking, and generic scraping; it is not encryption or DRM.', 'bitsplit-media-delivery' ); ?>
			</p>

			<?php if ( $enabled ) : ?>
				<p>
					<span class="dashicons dashicons-shield" style="color:#2271b1;vertical-align:middle;"></span>
					<?php
					printf(
						/* translators: 1: protected count, 2: total count */
						esc_html__( 'Split delivery is ON - %1$d of %2$d media files processed.', 'bitsplit-media-delivery' ),
						(int) $counts['protected'],
						(int) $counts['total']
					);
					?>
				</p>
			<?php else : ?>
				<div class="notice notice-warning inline" style="margin:12px 0;padding:10px 12px;">
					<p style="margin:.3em 0;"><strong><?php esc_html_e( 'Before you turn this on - please read:', 'bitsplit-media-delivery' ); ?></strong></p>
					<ul style="margin:.3em 0 .3em 1.4em;list-style:disc;">
						<li><?php esc_html_e( 'Existing supported attachments are converted to private block storage and the originals leave the public uploads folder.', 'bitsplit-media-delivery' ); ?></li>
						<li><?php esc_html_e( 'Originals are converted to incomplete blocks; the plugin does not write web-server configuration files.', 'bitsplit-media-delivery' ); ?></li>
						<li><?php esc_html_e( 'Export a backup afterwards and keep it somewhere safe. Requires the PHP GMP extension. You can turn protection off at any time to restore all files.', 'bitsplit-media-delivery' ); ?></li>
					</ul>
				</div>
			<?php endif; ?>

			<form id="bitsplit-settings-form" method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=bitsplit-media-delivery' ) ); ?>" data-was-on="<?php echo $enabled ? '1' : '0'; ?>">
				<?php wp_nonce_field( 'bitsplit_settings' ); ?>
				<input type="hidden" name="bitsplit_action" value="settings" />
				<input type="hidden" name="bitsplit_tab" value="protect" />
				<label>
					<input type="checkbox" name="bitsplit_media_protect" value="1" <?php checked( $enabled ); ?> />
					<strong><?php esc_html_e( 'Enable split media delivery', 'bitsplit-media-delivery' ); ?></strong>
				</label>

				<h3 style="margin:1em 0 .3em;"><?php esc_html_e( 'How originals are stored', 'bitsplit-media-delivery' ); ?></h3>
				<p><?php esc_html_e( 'Each original is stored as an incomplete BitSplit block, with reconstruction data in WordPress post metadata. No web-server configuration is required.', 'bitsplit-media-delivery' ); ?></p>

				<h3 style="margin:1em 0 .3em;"><?php esc_html_e( 'Who may reconstruct media', 'bitsplit-media-delivery' ); ?></h3>
				<p>
					<label style="display:block;margin-bottom:.5em;">
						<input type="radio" name="bitsplit_access_mode" value="public" <?php checked( 'public', $access_mode ); ?> />
						<strong><?php esc_html_e( 'Public visitors', 'bitsplit-media-delivery' ); ?></strong> -
						<?php esc_html_e( 'adds friction to downloading but allows any visitor to reconstruct media in the browser.', 'bitsplit-media-delivery' ); ?>
					</label>
					<label style="display:block;">
						<input type="radio" name="bitsplit_access_mode" value="logged_in" <?php checked( 'logged_in', $access_mode ); ?> />
						<strong><?php esc_html_e( 'Logged-in users only', 'bitsplit-media-delivery' ); ?></strong> -
						<?php esc_html_e( 'anonymous visitors cannot obtain reconstruction data or block bytes.', 'bitsplit-media-delivery' ); ?>
					</label>
				</p>
				<p class="description">
					<?php esc_html_e( 'Insert media normally or with [bitsplit id="ID"]. Gutenberg images, galleries, featured images, and wp-image-ID markup are routed automatically. A determined viewer can still automate the reconstruction flow or capture rendered content.', 'bitsplit-media-delivery' ); ?>
				</p>
				<p><?php submit_button( __( 'Save', 'bitsplit-media-delivery' ), 'primary', 'submit', false ); ?></p>
			</form>
		</div>
		<?php endif; ?>

		<?php if ( 'backup' === $tab ) : ?>
		<div class="card" style="max-width:944px;margin-top:24px;">
			<section class="bitsplit-backup" aria-labelledby="bitsplit-backup-title">
				<div class="bitsplit-backup__header">
					<span class="dashicons dashicons-database-export bitsplit-backup__header-icon" aria-hidden="true"></span>
					<div>
						<h3 id="bitsplit-backup-title"><?php esc_html_e( 'Backup &amp; recovery', 'bitsplit-media-delivery' ); ?></h3>
						<p>
							<?php esc_html_e( 'The map linking each private file to its attachment lives in the WordPress database (in "Encode blocks" mode it also holds the keys). Export a backup .json and keep it somewhere safe. If part of the database is lost, restore it from that backup - each file is verified against its stored hash.', 'bitsplit-media-delivery' ); ?>
						</p>
					</div>
				</div>
				<form class="bitsplit-backup__form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'tools.php?page=bitsplit-media-delivery' ) ); ?>">
					<?php wp_nonce_field( 'bitsplit_backup' ); ?>
					<input type="hidden" name="bitsplit_tab" value="backup" />
					<div class="bitsplit-backup__actions">
						<div class="bitsplit-backup__action bitsplit-backup__action--export">
							<span class="dashicons dashicons-download bitsplit-backup__action-icon" aria-hidden="true"></span>
							<div class="bitsplit-backup__action-content">
								<h4><?php esc_html_e( 'Export backup (.json)', 'bitsplit-media-delivery' ); ?></h4>
								<p><?php esc_html_e( 'Download a copy of the mapping before making changes or updating your site.', 'bitsplit-media-delivery' ); ?></p>
								<button type="submit" name="bitsplit_action" value="export_backup" class="button button-primary"><?php esc_html_e( 'Export backup (.json)', 'bitsplit-media-delivery' ); ?></button>
							</div>
						</div>
						<div class="bitsplit-backup__action bitsplit-backup__action--restore">
							<span class="dashicons dashicons-upload bitsplit-backup__action-icon" aria-hidden="true"></span>
							<div class="bitsplit-backup__action-content">
								<h4><?php esc_html_e( 'Restore from backup', 'bitsplit-media-delivery' ); ?></h4>
								<p><?php esc_html_e( 'Choose a previously exported .json file to restore the mapping.', 'bitsplit-media-delivery' ); ?></p>
								<div class="bitsplit-backup__restore-controls">
									<label class="screen-reader-text" for="bitsplit-manifest"><?php esc_html_e( 'Backup file', 'bitsplit-media-delivery' ); ?></label>
									<input id="bitsplit-manifest" class="bitsplit-backup__file" type="file" name="bitsplit_manifest" accept="application/json,.json" />
									<button type="submit" name="bitsplit_action" value="import_backup" class="button"><?php esc_html_e( 'Restore from backup', 'bitsplit-media-delivery' ); ?></button>
								</div>
							</div>
						</div>
					</div>
					<div class="bitsplit-backup__notice">
						<span class="dashicons dashicons-lock" aria-hidden="true"></span>
						<p><?php esc_html_e( 'Keep the backup private. In "Encode blocks" mode it contains the keys - anyone with both the backup and the block files could reconstruct your media.', 'bitsplit-media-delivery' ); ?></p>
					</div>
				</form>
			</section>
		</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Print an admin notice for a given result code.
 */
function bitsplit_wp_render_notice( $code ) {
	if ( '' === $code ) {
		return;
	}
	$messages = array(
		'saved'     => array( 'success', __( 'Settings saved.', 'bitsplit-media-delivery' ) ),
		'rechecked' => array( 'success', __( 'Re-checked the private folder.', 'bitsplit-media-delivery' ) ),
		'badbackup' => array( 'error', __( 'The backup file is not valid JSON.', 'bitsplit-media-delivery' ) ),
		'nogmp'     => array( 'error', __( 'Protection needs the PHP GMP extension, which is not available. Ask your host to enable php-gmp.', 'bitsplit-media-delivery' ) ),
	);
	$count = isset( $_GET['bitsplit_count'] ) ? absint( $_GET['bitsplit_count'] ) : 0;
	if ( 'protected' === $code ) {
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html( sprintf( /* translators: %d: number of files */ _n( 'Protected %d existing file.', 'Protected %d existing files.', $count, 'bitsplit-media-delivery' ), $count ) )
		);
		return;
	}
	if ( 'restored' === $code ) {
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html( sprintf( /* translators: %d: number of files */ _n( 'Restored %d file to normal.', 'Restored %d files to normal.', $count, 'bitsplit-media-delivery' ), $count ) )
		);
		return;
	}
	if ( 'rebuilt' === $code ) {
		$missing    = isset( $_GET['bitsplit_missing'] ) ? absint( $_GET['bitsplit_missing'] ) : 0;
		$mismatched = isset( $_GET['bitsplit_mismatched'] ) ? absint( $_GET['bitsplit_mismatched'] ) : 0;
		$msg        = sprintf( /* translators: %d: number of attachments */ _n( 'Rebuilt mapping for %d attachment.', 'Rebuilt mapping for %d attachments.', $count, 'bitsplit-media-delivery' ), $count );
		if ( $missing ) {
			$msg .= ' ' . sprintf( /* translators: %d: number of missing files */ __( '%d file(s) referenced in the manifest are missing on disk.', 'bitsplit-media-delivery' ), $missing );
		}
		if ( $mismatched ) {
			$msg .= ' ' . sprintf( /* translators: %d: number of mismatched files */ __( '%d file(s) failed the hash check (possible corruption).', 'bitsplit-media-delivery' ), $mismatched );
		}
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			( $missing || $mismatched ) ? 'warning' : 'success',
			esc_html( $msg )
		);
		return;
	}
	if ( ! isset( $messages[ $code ] ) ) {
		return;
	}
	list( $type, $text ) = $messages[ $code ];
	printf(
		'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
		esc_attr( $type ),
		esc_html( $text )
	);
}

} // END PACKAGE_SWITCH_GUARD_WRAPPER.
