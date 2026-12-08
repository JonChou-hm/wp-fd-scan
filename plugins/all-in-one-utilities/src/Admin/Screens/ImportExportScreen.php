<?php
/**
 * Import/Export tab of the Tools screen.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Screens;

use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the export/import forms on the Tools screen's "Import/Export"
 * tab (formerly a submenu page of its own). Actual processing happens in
 * Admin\ImportExport via admin-post.php.
 */
final class ImportExportScreen {

	public const TAB = 'import-export';

	/**
	 * Settings.
	 *
	 * @var SettingsRegistry
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 */
	public function __construct( SettingsRegistry $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Render the tab.
	 *
	 * @return void
	 */
	public function render(): void {

		$notice = get_transient( 'aiou_import_export_notice_' . get_current_user_id() );
		delete_transient( 'aiou_import_export_notice_' . get_current_user_id() );

		// Free's own Settings screen first, then any add-on's page.
		$groups = array( __( 'Settings', 'all-in-one-utilities' ) => array() );
		foreach ( $this->settings->get_tabs() as $tab_id => $tab ) {
			$group                       = 'default' === $tab['page'] ? __( 'Settings', 'all-in-one-utilities' ) : ( 'woo' === $tab['page'] ? __( 'WooCommerce', 'all-in-one-utilities' ) : ucwords( (string) $tab['page'] ) );
			$groups[ $group ][ $tab_id ] = $tab['label'];
		}
		$groups = array_filter( $groups );

		?>
		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> inline"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
		<?php endif; ?>

		<section class="aiou-settings-section aiou-tools__section" aria-labelledby="aiou-export-title">
			<h2 id="aiou-export-title"><?php esc_html_e( 'Export settings', 'all-in-one-utilities' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Download the chosen settings tabs as a JSON file, to keep as a backup or import on another site.', 'all-in-one-utilities' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="aiou_export_settings" />
				<input type="hidden" name="aiou_export_choose" value="1" />
				<?php wp_nonce_field( 'aiou_export_settings' ); ?>

				<div class="aiou-list__toolbar">
					<label class="aiou-list__check-all">
						<input type="checkbox" data-aiou-check-all="aiou_export_tabs[]" checked />
						<?php esc_html_e( 'Select all', 'all-in-one-utilities' ); ?>
					</label>
				</div>

				<?php foreach ( $groups as $group => $tabs ) : ?>
					<div class="aiou-list__group">
						<h3 class="aiou-list__group-title"><?php echo esc_html( (string) $group ); ?></h3>
						<div class="aiou-list__grid">
							<?php foreach ( $tabs as $tab_id => $tab ) : ?>
								<label class="aiou-list__tick">
									<input type="checkbox" name="aiou_export_tabs[]" value="<?php echo esc_attr( $tab_id ); ?>" checked />
									<span><?php echo esc_html( $tab ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endforeach; ?>

				<div class="aiou-list__footer">
					<button type="submit" class="aiou-btn">
						<span class="dashicons dashicons-download" aria-hidden="true"></span>
						<?php esc_html_e( 'Download export file', 'all-in-one-utilities' ); ?>
					</button>
				</div>
			</form>
		</section>

		<section class="aiou-settings-section aiou-tools__section" aria-labelledby="aiou-import-title">
			<h2 id="aiou-import-title"><?php esc_html_e( 'Import settings', 'all-in-one-utilities' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Import a JSON file exported from this plugin. Only the tabs in the file are changed; their current settings are overwritten.', 'all-in-one-utilities' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="aiou-list__row aiou-list__row--plain aiou-confirm-form" data-confirm-message="<?php esc_attr_e( 'Overwrite the settings of every tab in this file?', 'all-in-one-utilities' ); ?>">
				<input type="hidden" name="action" value="aiou_import_settings" />
				<?php wp_nonce_field( 'aiou_import_settings' ); ?>
				<span class="aiou-list__info">
					<label class="screen-reader-text" for="aiou-import-file"><?php esc_html_e( 'Export file', 'all-in-one-utilities' ); ?></label>
					<input type="file" id="aiou-import-file" name="aiou_import_file" accept="application/json,.json" required class="aiou-file" />
				</span>
				<span class="aiou-list__action">
					<button type="submit" class="aiou-btn">
						<span class="dashicons dashicons-upload" aria-hidden="true"></span>
						<?php esc_html_e( 'Import', 'all-in-one-utilities' ); ?>
					</button>
				</span>
			</form>
		</section>

		<?php
		/**
		 * Fires after the Import/Export tab's sections (Pro adds Presets).
		 */
		do_action( 'aiou_import_export_cards' );
	}
}
