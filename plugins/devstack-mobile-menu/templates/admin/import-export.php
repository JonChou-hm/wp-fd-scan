<?php
/**
 * Template: Admin Import & Export
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="dsmm-wrap">

	<div class="dsmm-header">
		<div class="dsmm-header__brand">
			<h1 class="dsmm-header__title"><?php esc_html_e( 'Import & Export', 'devstack-mobile-menu' ); ?></h1>
			<p class="dsmm-header__subtitle"><?php esc_html_e( 'Back up or transfer all DS Mobile Menu settings between sites.', 'devstack-mobile-menu' ); ?></p>
		</div>
	</div>

	<div class="dsmm-section-grid dsmm-section-grid--2col">

		<!-- Export -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2>
					<span class="dashicons dashicons-upload" aria-hidden="true"></span>
					<?php esc_html_e( 'Export Settings', 'devstack-mobile-menu' ); ?>
				</h2>
			</div>
			<div class="dsmm-card__body">
				<p><?php esc_html_e( 'Download all plugin settings as a JSON file. You can import this file on any other WordPress installation with DS Mobile Menu.', 'devstack-mobile-menu' ); ?></p>
				<div class="dsmm-ie-info">
					<p><strong><?php esc_html_e( 'What is exported:', 'devstack-mobile-menu' ); ?></strong></p>
					<ul>
						<li><?php esc_html_e( 'All menu items', 'devstack-mobile-menu' ); ?></li>
						<li><?php esc_html_e( 'Active layout', 'devstack-mobile-menu' ); ?></li>
						<li><?php esc_html_e( 'Appearance settings', 'devstack-mobile-menu' ); ?></li>
						<li><?php esc_html_e( 'Visibility rules', 'devstack-mobile-menu' ); ?></li>
						<li><?php esc_html_e( 'General settings', 'devstack-mobile-menu' ); ?></li>
						<li><?php esc_html_e( 'WooCommerce settings', 'devstack-mobile-menu' ); ?></li>
					</ul>
				</div>
				<button type="button" id="dsmm-export-btn" class="dsmm-btn dsmm-btn--primary">
					<span class="dashicons dashicons-download" aria-hidden="true"></span>
					<?php esc_html_e( 'Download Export File', 'devstack-mobile-menu' ); ?>
				</button>
				<span class="dsmm-save-status" aria-live="polite"></span>
			</div>
		</div>

		<!-- Import -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2>
					<span class="dashicons dashicons-download" aria-hidden="true"></span>
					<?php esc_html_e( 'Import Settings', 'devstack-mobile-menu' ); ?>
				</h2>
			</div>
			<div class="dsmm-card__body">
				<p><?php esc_html_e( 'Paste or upload a previously exported JSON file to restore all settings. Existing settings will be overwritten.', 'devstack-mobile-menu' ); ?></p>

				<div class="dsmm-ie-drop-zone" id="dsmm-drop-zone" aria-label="<?php esc_attr_e( 'Drop your JSON file here or click to select', 'devstack-mobile-menu' ); ?>">
					<span class="dashicons dashicons-upload" aria-hidden="true"></span>
					<p><?php esc_html_e( 'Drop JSON file here or click to select', 'devstack-mobile-menu' ); ?></p>
					<input type="file" id="dsmm-import-file" accept=".json,application/json" class="dsmm-file-input" aria-label="<?php esc_attr_e( 'Select JSON settings file', 'devstack-mobile-menu' ); ?>">
				</div>

				<div class="dsmm-field" style="margin-top:16px;">
					<label for="dsmm-import-json"><?php esc_html_e( 'Or paste JSON directly:', 'devstack-mobile-menu' ); ?></label>
					<textarea id="dsmm-import-json" class="widefat dsmm-json-paste" rows="8" placeholder='{ "_plugin": "devstack-mobile-menu", ... }'></textarea>
				</div>

				<button type="button" id="dsmm-import-btn" class="dsmm-btn dsmm-btn--primary">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<?php esc_html_e( 'Import Settings', 'devstack-mobile-menu' ); ?>
				</button>
				<span class="dsmm-save-status" id="dsmm-import-status" aria-live="polite"></span>
			</div>
		</div>

	</div>

	<!-- Danger Zone -->
	<div class="dsmm-card dsmm-card--danger">
		<div class="dsmm-card__header">
			<h2>
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<?php esc_html_e( 'Reset All Settings', 'devstack-mobile-menu' ); ?>
			</h2>
		</div>
		<div class="dsmm-card__body">
			<p><?php esc_html_e( 'This will permanently delete all DS Mobile Menu settings and restore the plugin to its default state. This action cannot be undone.', 'devstack-mobile-menu' ); ?></p>
			<button type="button" id="dsmm-reset-btn" class="dsmm-btn dsmm-btn--danger">
				<span class="dashicons dashicons-trash" aria-hidden="true"></span>
				<?php esc_html_e( 'Reset to Defaults', 'devstack-mobile-menu' ); ?>
			</button>
			<span class="dsmm-save-status" id="dsmm-reset-status" aria-live="polite"></span>
		</div>
	</div>

</div><!-- .dsmm-wrap -->

