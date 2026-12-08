<?php
/**
 * Import and export.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles Rank Pro SEO settings/data portability.
 */
final class Import_Export {
	/**
	 * Handle export/import.
	 *
	 * @return void
	 */
	public static function handle_actions(): void {
		if ( empty( $_POST['rank_pro_seo_import_export_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import or export SEO data.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_import_export' );
		$action = sanitize_key( wp_unslash( $_POST['rank_pro_seo_import_export_action'] ) );

		if ( 'export' === $action ) {
			$payload = array(
				'version'  => RANK_PRO_SEO_VERSION,
				'created'  => gmdate( DATE_W3C ),
				'options'  => get_option( 'rank_pro_seo_options', array() ),
			);
			nocache_headers();
			header( 'Content-Type: application/json' );
			header( 'Content-Disposition: attachment; filename=rank-pro-seo-export.json' );
			echo wp_json_encode( $payload, JSON_PRETTY_PRINT );
			exit;
		}

		if ( 'import' === $action && ! empty( $_FILES['rank_pro_seo_import_file']['tmp_name'] ) ) {
			$file = $_FILES['rank_pro_seo_import_file'];
			if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
				return;
			}
			$body = file_get_contents( $file['tmp_name'] );
			$data = json_decode( (string) $body, true );
			if ( is_array( $data ) && isset( $data['options'] ) && is_array( $data['options'] ) ) {
				update_option( 'rank_pro_seo_options_backup_' . time(), get_option( 'rank_pro_seo_options', array() ), false );
				update_option( 'rank_pro_seo_options', self::sanitize_options( $data['options'] ), false );
			}
			wp_safe_redirect( add_query_arg( 'rank_pro_seo_saved', '1', wp_get_referer() ?: admin_url( 'admin.php?page=rank-pro-seo-import-export' ) ) );
			exit;
		}
	}

	/**
	 * Render screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		?>
		<div class="rank-pro-seo-grid-2">
			<form method="post" class="rank-pro-seo-panel">
				<?php wp_nonce_field( 'rank_pro_seo_import_export' ); ?>
				<input type="hidden" name="rank_pro_seo_import_export_action" value="export" />
				<h2><?php esc_html_e( 'Export Settings', 'rank-pro-seo' ); ?></h2>
				<p><?php esc_html_e( 'Download Rank Pro SEO settings as a JSON file.', 'rank-pro-seo' ); ?></p>
				<?php submit_button( __( 'Download Export', 'rank-pro-seo' ) ); ?>
			</form>
			<form method="post" enctype="multipart/form-data" class="rank-pro-seo-panel">
				<?php wp_nonce_field( 'rank_pro_seo_import_export' ); ?>
				<input type="hidden" name="rank_pro_seo_import_export_action" value="import" />
				<h2><?php esc_html_e( 'Import Settings', 'rank-pro-seo' ); ?></h2>
				<p><?php esc_html_e( 'A backup of current settings is saved before import.', 'rank-pro-seo' ); ?></p>
				<input type="file" name="rank_pro_seo_import_file" accept="application/json" required />
				<?php submit_button( __( 'Import JSON', 'rank-pro-seo' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Sanitize imported settings.
	 *
	 * @param array<string,mixed> $options Options.
	 * @return array<string,mixed>
	 */
	private static function sanitize_options( array $options ): array {
		$clean = array();
		foreach ( $options as $key => $value ) {
			$key = sanitize_key( $key );
			if ( is_array( $value ) ) {
				$clean[ $key ] = map_deep( $value, 'sanitize_text_field' );
			} else {
				$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}
}
