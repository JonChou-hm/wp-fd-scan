<?php
/**
 * Cleanup page template.
 *
 * @package Elevoire_Database_Optimizer
 * @var EDBO_Cleanup_Module[] $modules
 */

defined( 'ABSPATH' ) || exit;

$edbo_revisions_module   = EDBO_Cleanup_Registry::get( 'revisions' );
$edbo_auto_drafts_module = EDBO_Cleanup_Registry::get( 'auto-drafts' );
$edbo_trash_module       = EDBO_Cleanup_Registry::get( 'trash' );

$edbo_module_icons = array(
	'revisions'     => 'dashicons-backup',
	'auto-drafts'   => 'dashicons-edit-page',
	'trash'         => 'dashicons-trash',
	'spam-comments' => 'dashicons-flag',
	'transients'    => 'dashicons-clock',
);
?>
<div class="wrap edbo-wrap">
	<header class="edbo-header">
		<div class="edbo-title-group">
			<h1>
				<span class="dashicons dashicons-trash"></span>
				<?php esc_html_e( 'Database Cleanup Modules', 'elevoire-database-optimizer' ); ?>
			</h1>
			<p class="edbo-subtitle"><?php esc_html_e( 'Safely inspect and prune accumulated revisions, drafts, spam, and transient caches with batched processing.', 'elevoire-database-optimizer' ); ?></p>
		</div>
		<div class="edbo-header-actions">
			<button type="button" class="button button-primary edbo-btn-with-icon" id="edbo-scan-all-btn">
				<span class="dashicons dashicons-search" style="color:#ffffff !important;fill:#ffffff !important;"></span>
				<?php esc_html_e( 'Scan All Modules', 'elevoire-database-optimizer' ); ?>
			</button>
		</div>
	</header>

	<?php require EDBO_PLUGIN_DIR . 'admin/views/partials/nav-tabs.php'; ?>

	<!-- Recommended Backup Notice Card -->
	<div class="edbo-panel" style="background:var(--edbo-primary-light);border-color:#bfdbfe;padding:16px 20px;display:flex;align-items:center;gap:14px;margin-bottom:24px;">
		<span class="dashicons dashicons-shield-alt" style="font-size:28px;width:28px;height:28px;color:var(--edbo-primary);"></span>
		<div>
			<strong style="color:var(--edbo-text-main);display:block;margin-bottom:2px;font-size:14px;">
				<?php esc_html_e( 'Best Practice: Keep a Recent Database Backup', 'elevoire-database-optimizer' ); ?>
			</strong>
			<span style="color:var(--edbo-text-muted);font-size:13px;">
				<?php esc_html_e( 'Database cleanups permanently remove selected data. While this plugin operates through official WordPress core deletion APIs to preserve integrity, having a current backup is always good engineering practice.', 'elevoire-database-optimizer' ); ?>
			</span>
		</div>
	</div>

	<!-- Cleanup Settings Panel -->
	<div class="edbo-panel">
		<div class="edbo-panel-header">
			<h2 class="edbo-panel-title">
				<span class="dashicons dashicons-admin-settings"></span>
				<?php esc_html_e( 'Retention & Pruning Thresholds', 'elevoire-database-optimizer' ); ?>
			</h2>
			<div>
				<button type="button" class="button button-secondary" id="edbo-save-settings"><?php esc_html_e( 'Save Thresholds', 'elevoire-database-optimizer' ); ?></button>
				<span class="edbo-inline-status" id="edbo-settings-status"></span>
			</div>
		</div>

		<div class="edbo-settings-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:20px;">
			<div class="edbo-form-group">
				<label for="edbo-revisions-keep" style="font-weight:600;display:block;margin-bottom:4px;color:var(--edbo-text-main);">
					<?php esc_html_e( 'Revisions to keep per post', 'elevoire-database-optimizer' ); ?>
				</label>
				<p style="font-size:12px;color:var(--edbo-text-muted);margin:0 0 8px 0;">
					<?php esc_html_e( 'Keep the N most recent revisions for each post/page and remove older edits.', 'elevoire-database-optimizer' ); ?>
				</p>
				<input type="number" id="edbo-revisions-keep" min="0" max="50" value="<?php echo esc_attr( $edbo_revisions_module->get_keep_count() ); ?>" class="regular-text" style="max-width:120px;" />
			</div>

			<div class="edbo-form-group">
				<label for="edbo-auto-drafts-age" style="font-weight:600;display:block;margin-bottom:4px;color:var(--edbo-text-main);">
					<?php esc_html_e( 'Auto-draft age threshold (days)', 'elevoire-database-optimizer' ); ?>
				</label>
				<p style="font-size:12px;color:var(--edbo-text-muted);margin:0 0 8px 0;">
					<?php esc_html_e( 'Remove abandoned drafts created by WordPress auto-save older than this.', 'elevoire-database-optimizer' ); ?>
				</p>
				<input type="number" id="edbo-auto-drafts-age" min="0" max="365" value="<?php echo esc_attr( $edbo_auto_drafts_module->get_age_threshold_days() ); ?>" class="regular-text" style="max-width:120px;" />
			</div>

			<div class="edbo-form-group">
				<label for="edbo-trash-age" style="font-weight:600;display:block;margin-bottom:4px;color:var(--edbo-text-main);">
					<?php esc_html_e( 'Trash grace period (days)', 'elevoire-database-optimizer' ); ?>
				</label>
				<p style="font-size:12px;color:var(--edbo-text-muted);margin:0 0 8px 0;">
					<?php esc_html_e( 'Permanently empty items that have been sitting in the trash past this number of days.', 'elevoire-database-optimizer' ); ?>
				</p>
				<input type="number" id="edbo-trash-age" min="0" max="365" value="<?php echo esc_attr( $edbo_trash_module->get_age_threshold_days() ); ?>" class="regular-text" style="max-width:120px;" />
			</div>
		</div>
	</div>

	<!-- Module Cards -->
	<h2 style="font-size:18px;font-weight:600;margin:0 0 16px 0;"><?php esc_html_e( 'Targeted Maintenance Modules', 'elevoire-database-optimizer' ); ?></h2>

	<div class="edbo-modules" id="edbo-modules">
		<?php foreach ( $modules as $edbo_slug => $edbo_module ) : ?>
			<?php $edbo_icon = $edbo_module_icons[ $edbo_slug ] ?? 'dashicons-admin-tools'; ?>
			<div class="edbo-module-card" data-module="<?php echo esc_attr( $edbo_slug ); ?>" data-destructive="<?php echo $edbo_module->is_destructive() ? '1' : '0'; ?>">
				<div class="edbo-module-header">
					<div style="display:flex;align-items:center;gap:8px;">
						<span class="dashicons <?php echo esc_attr( $edbo_icon ); ?>" style="color:var(--edbo-primary);font-size:20px;width:20px;height:20px;"></span>
						<h3><?php echo esc_html( $edbo_module->get_label() ); ?></h3>
					</div>
					<?php if ( $edbo_module->is_destructive() ) : ?>
						<span class="edbo-badge edbo-badge-destructive">
							<span class="dashicons dashicons-warning" style="font-size:12px;width:12px;height:12px;"></span>
							<?php esc_html_e( 'Permanent', 'elevoire-database-optimizer' ); ?>
						</span>
					<?php else : ?>
						<span class="edbo-badge edbo-badge-safe">
							<span class="dashicons dashicons-yes" style="font-size:12px;width:12px;height:12px;"></span>
							<?php esc_html_e( 'Low risk', 'elevoire-database-optimizer' ); ?>
						</span>
					<?php endif; ?>
				</div>

				<p class="edbo-module-description"><?php echo esc_html( $edbo_module->get_description() ); ?></p>

				<div class="edbo-module-result" data-role="result">
					<span class="edbo-module-count" data-role="count"><?php esc_html_e( 'Not scanned yet', 'elevoire-database-optimizer' ); ?></span>
					<span class="edbo-module-size" data-role="size"></span>
				</div>

				<div class="edbo-progress" data-role="progress" hidden>
					<div class="edbo-progress-bar" data-role="progress-bar"></div>
				</div>

				<div class="edbo-module-actions">
					<button type="button" class="button" data-action="scan">
						<span class="dashicons dashicons-search" style="vertical-align:text-top;font-size:14px;width:14px;height:14px;"></span>
						<?php esc_html_e( 'Scan', 'elevoire-database-optimizer' ); ?>
					</button>
					<button type="button" class="button button-primary" data-action="clean" disabled>
						<?php echo $edbo_module->is_destructive() ? esc_html__( 'Clean', 'elevoire-database-optimizer' ) : esc_html__( 'Clear Expired', 'elevoire-database-optimizer' ); ?>
					</button>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</div>
