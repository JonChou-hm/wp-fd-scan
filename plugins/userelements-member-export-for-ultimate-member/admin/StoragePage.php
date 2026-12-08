<?php
/**
 * Storage settings admin page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_Storage_Page {

	/**
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = isset( $_GET['umef_notice'] ) ? sanitize_key( wp_unslash( $_GET['umef_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Export Storage', 'userelements-member-export-for-ultimate-member' ); ?></h1>
			<p class="description" style="max-width:720px;">
				<?php esc_html_e( 'Finished CSV exports download in your browser and can be kept on the local disk. Amazon S3 cloud storage is available in UM Export Pro.', 'userelements-member-export-for-ultimate-member' ); ?>
			</p>

			<?php if ( $notice === 'storage_saved' ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Storage settings saved.', 'userelements-member-export-for-ultimate-member' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $notice === 'storage_s3_pro' ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php echo wp_kses_post( sprintf(
					/* translators: %s: upgrade URL */
					__( 'Amazon S3 is included with <a href="%s" target="_blank" rel="noopener noreferrer">UM Export Pro</a>.', 'userelements-member-export-for-ultimate-member' ),
					esc_url( UMEF_UPGRADE_URL )
				) ); ?></p></div>
			<?php endif; ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Storage provider', 'userelements-member-export-for-ultimate-member' ); ?></th>
					<td>
						<p><strong><?php esc_html_e( 'Local disk (default)', 'userelements-member-export-for-ultimate-member' ); ?></strong></p>
						<p class="description"><?php esc_html_e( 'Export files download in the browser. Optional secure token links can serve files from your uploads directory.', 'userelements-member-export-for-ultimate-member' ); ?></p>
					</td>
				</tr>
			</table>

			<div class="um-pro-teaser" style="max-width:720px;margin-top:24px;">
				<div>
					<strong><?php esc_html_e( 'Amazon S3', 'userelements-member-export-for-ultimate-member' ); ?><span class="um-pro-badge"><?php esc_html_e( 'Pro', 'userelements-member-export-for-ultimate-member' ); ?></span></strong>
					<p><?php esc_html_e( 'Upload finished exports to your S3 bucket with private signed URLs, optional CloudFront / CDN domain, connection testing, and local cleanup after upload.', 'userelements-member-export-for-ultimate-member' ); ?></p>
				</div>
				<a href="<?php echo esc_url( UMEF_UPGRADE_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Upgrade to Pro', 'userelements-member-export-for-ultimate-member' ); ?></a>
			</div>
		</div>
		<?php
	}
}
