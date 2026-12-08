<?php
/**
 * "Settings backup": a restorable snapshot of the whole configuration — the plugin's own settings,
 * every courier's credentials and options, cash-on-delivery settings and the delivery methods in the
 * shipping zones. The same data Import/Export sends to a file, kept on the BulCommerce backup server
 * instead, so a mistake (a bad import, a wrong setting, deleting a courier's credentials by accident)
 * has something to fall back on with one click — even if the site's own database is the thing that
 * broke.
 *
 * Nothing is automatic: a snapshot is taken only when the merchant presses "Back up now" here. The
 * server keeps at most 3 per site and drops the oldest itself. Works the same for the free and the
 * paid edition (see ConfigBackupClient — the site is identified by its own token, not a licence key).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

final class SettingsBackup {

	public function register(): void {
		add_action( 'admin_post_bulcom_backup_now', array( $this, 'backup_now' ) );
		add_action( 'admin_post_bulcom_backup_restore', array( $this, 'restore' ) );
		add_action( 'admin_post_bulcom_backup_delete', array( $this, 'delete' ) );
	}

	public function backup_now(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_backup_now' );
		$result = ConfigBackupClient::upload();
		AdminApp::notice( $result['ok'] ? 'success' : 'error', $result['ok'] ? __( 'Backup taken.', 'bulcommerce' ) : $result['error'] );
		wp_safe_redirect( AddonsPage::settings_url( 'backup' ) );
		exit;
	}

	public function restore(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_backup_restore' );
		$id  = sanitize_text_field( wp_unslash( (string) ( $_POST['id'] ?? '' ) ) );
		$got = '' !== $id ? ConfigBackupClient::get_backup( $id ) : array( 'ok' => false, 'error' => __( 'That backup no longer exists.', 'bulcommerce' ) );
		if ( ! $got['ok'] ) {
			AdminApp::notice( 'error', $got['error'] );
			wp_safe_redirect( AddonsPage::settings_url( 'backup' ) );
			exit;
		}
		$data    = $got['settings'];
		$options = ImportExport::apply_options( is_array( $data['options'] ?? null ) ? $data['options'] : array() );
		$methods = ImportExport::apply_zones( is_array( $data['zones'] ?? null ) ? $data['zones'] : array() );
		\BulCommerce\Settings::bump_cache_version();
		/* translators: 1: settings groups restored, 2: delivery methods restored */
		AdminApp::notice( 'success', sprintf( __( 'Restored: %1$d settings groups and %2$d delivery methods. Check the couriers and the checkout to confirm everything came back.', 'bulcommerce' ), $options, $methods ) );
		wp_safe_redirect( AddonsPage::settings_url( 'backup' ) );
		exit;
	}

	public function delete(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_backup_delete' );
		$id = sanitize_text_field( wp_unslash( (string) ( $_POST['id'] ?? '' ) ) );
		if ( '' !== $id ) {
			$result = ConfigBackupClient::delete_backup( $id );
			if ( ! $result['ok'] ) {
				AdminApp::notice( 'error', $result['error'] );
			}
		}
		wp_safe_redirect( AddonsPage::settings_url( 'backup' ) );
		exit;
	}

	/* ------------------------------------------------------------------ settings screen */

	public static function render(): void {
		// Backups live on the BulCommerce server, tied to the site's network key. A free site activates
		// a free account to get one; a Pro site already has one (its licence). No key → connect first.
		if ( ! \BulCommerce\Account\FreeLicense::has_network_key() ) {
			\BulCommerce\Account\FreeLicense::render_connect( __( 'Backups of your settings are kept on the BulCommerce server, so you must connect this site first.', 'bulcommerce' ) );
			return;
		}
		$list = ConfigBackupClient::list_backups();
		?>
		<?php \BulCommerce\Account\FreeLicense::render_status_line(); ?>
		<p class="bulcom-muted" style="margin-bottom:4px"><?php echo esc_html( ConfigBackupClient::identity_label() ); ?></p>
		<?php if ( ! $list['ok'] ) : ?>
			<div class="bulcom-alert"><p style="margin:0"><?php echo esc_html( $list['error'] ); ?></p></div>
		<?php else : ?>
			<p class="bulcom-muted">
				<?php
				$last = $list['backups'][0]['at'] ?? 0;
				echo $last
					/* translators: %s: date and time */
					? esc_html( sprintf( __( 'Last backup: %s.', 'bulcommerce' ), wp_date( 'd.m.Y H:i', $last ) ) )
					: esc_html__( 'No backup yet.', 'bulcommerce' );
				?>
				<?php esc_html_e( 'Up to 3 are kept on the backup server; press "Back up now" whenever you want one.', 'bulcommerce' ); ?>
			</p>
		<?php endif; ?>

		<div class="bulcom-savebar" style="margin-top:10px">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bulcom_backup_now' ); ?>
				<input type="hidden" name="action" value="bulcom_backup_now">
				<button class="bulcom-btn"><?php echo Icon::svg( 'download', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'Back up now', 'bulcommerce' ); ?></button>
			</form>
			<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( AddonsPage::settings_url( 'import_export' ) ); ?>"><?php esc_html_e( 'Import / Export a file instead', 'bulcommerce' ); ?></a>
		</div>

		<?php if ( $list['ok'] && $list['backups'] ) : ?>
			<div class="bulcom-addon-rows" style="margin-top:16px">
				<?php foreach ( $list['backups'] as $backup ) : ?>
					<div class="bulcom-logo-row">
						<span class="bulcom-logo-row__thumb" aria-hidden="true"><?php echo Icon::svg( 'clock', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<span class="bulcom-logo-row__text">
							<strong><?php echo esc_html( $backup['at'] ? wp_date( 'd.m.Y H:i', $backup['at'] ) : __( 'unknown date', 'bulcommerce' ) ); ?></strong>
							<?php
							if ( '' !== $backup['label'] ) :
								?>
								<span><?php echo esc_html( $backup['label'] ); ?></span><?php endif; ?>
							<?php
							if ( '' !== ( $backup['owner'] ?? '' ) ) :
								?>
								<span><?php echo esc_html( $backup['owner'] ); ?></span><?php endif; ?>
						</span>
						<span style="display:flex;gap:8px;margin-left:auto">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Restore this backup? Current settings for what it contains will be overwritten.', 'bulcommerce' ) ); ?>');">
								<?php wp_nonce_field( 'bulcom_backup_restore' ); ?>
								<input type="hidden" name="action" value="bulcom_backup_restore">
								<input type="hidden" name="id" value="<?php echo esc_attr( $backup['id'] ); ?>">
								<button class="bulcom-btn bulcom-btn--small"><?php esc_html_e( 'Restore', 'bulcommerce' ); ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this backup?', 'bulcommerce' ) ); ?>');">
								<?php wp_nonce_field( 'bulcom_backup_delete' ); ?>
								<input type="hidden" name="action" value="bulcom_backup_delete">
								<input type="hidden" name="id" value="<?php echo esc_attr( $backup['id'] ); ?>">
								<button class="bulcom-btn bulcom-btn--ghost bulcom-btn--small"><?php esc_html_e( 'Delete', 'bulcommerce' ); ?></button>
							</form>
						</span>
					</div>
				<?php endforeach; ?>
			</div>
			<span class="bulcom-muted" style="margin-top:10px;display:block"><?php esc_html_e( 'A restore merges over what is here now - a field this backup does not have (added since) is left as it is.', 'bulcommerce' ); ?></span>
		<?php endif; ?>
		<?php
	}
}
