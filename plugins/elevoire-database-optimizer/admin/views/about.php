<?php
/**
 * About page template.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap edbo-wrap">
	<header class="edbo-header">
		<div class="edbo-title-group">
			<h1>
				<span class="dashicons dashicons-info"></span>
				<?php esc_html_e( 'About Elevoire Database Optimizer', 'elevoire-database-optimizer' ); ?>
			</h1>
			<p class="edbo-subtitle"><?php esc_html_e( 'A high-integrity database maintenance tool designed with privacy, safety, and performance as core tenets.', 'elevoire-database-optimizer' ); ?></p>
		</div>
	</header>

	<?php require EDBO_PLUGIN_DIR . 'admin/views/partials/nav-tabs.php'; ?>

	<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(360px, 1fr));gap:24px;margin-bottom:28px;">
		<!-- Philosophy & Architecture -->
		<div class="edbo-panel" style="margin-bottom:0;">
			<div class="edbo-panel-header">
				<h2 class="edbo-panel-title">
					<span class="dashicons dashicons-shield"></span>
					<?php esc_html_e( 'Core Safety Principles', 'elevoire-database-optimizer' ); ?>
				</h2>
			</div>
			<div style="display:flex;flex-direction:column;gap:14px;font-size:13px;color:var(--edbo-text-muted);line-height:1.6;">
				<div style="display:flex;gap:10px;">
					<span class="dashicons dashicons-yes" style="color:var(--edbo-success);font-size:20px;width:20px;height:20px;"></span>
					<div>
						<strong style="color:var(--edbo-text-main);display:block;"><?php esc_html_e( 'Official WordPress Deletion APIs', 'elevoire-database-optimizer' ); ?></strong>
						<?php esc_html_e( 'The plugin uses wp_delete_post(), wp_delete_post_revision(), and wp_delete_comment() so hooks fire, object caches invalidate, and metadata is never orphaned.', 'elevoire-database-optimizer' ); ?>
					</div>
				</div>
				<div style="display:flex;gap:10px;">
					<span class="dashicons dashicons-yes" style="color:var(--edbo-success);font-size:20px;width:20px;height:20px;"></span>
					<div>
						<strong style="color:var(--edbo-text-main);display:block;"><?php esc_html_e( 'Trash Meta-Time Protection', 'elevoire-database-optimizer' ); ?></strong>
						<?php esc_html_e( 'Trash grace periods inspect _wp_trash_meta_time instead of creation dates, ensuring recently trashed older posts are never accidentally purged.', 'elevoire-database-optimizer' ); ?>
					</div>
				</div>
				<div style="display:flex;gap:10px;">
					<span class="dashicons dashicons-yes" style="color:var(--edbo-success);font-size:20px;width:20px;height:20px;"></span>
					<div>
						<strong style="color:var(--edbo-text-main);display:block;"><?php esc_html_e( 'Zero Telemetry & Local Only', 'elevoire-database-optimizer' ); ?></strong>
						<?php esc_html_e( 'Runs 100% locally on your server. No remote network calls, tracking, telemetry, or external scripts.', 'elevoire-database-optimizer' ); ?>
					</div>
				</div>
				<div style="display:flex;gap:10px;">
					<span class="dashicons dashicons-yes" style="color:var(--edbo-success);font-size:20px;width:20px;height:20px;"></span>
					<div>
						<strong style="color:var(--edbo-text-main);display:block;"><?php esc_html_e( 'Batch Processing & Circuit Breakers', 'elevoire-database-optimizer' ); ?></strong>
						<?php esc_html_e( 'Batched processing prevents timeout or memory exhaustion, with client and server circuit-breakers preventing runaway requests.', 'elevoire-database-optimizer' ); ?>
					</div>
				</div>
			</div>
		</div>

		<!-- Pro Teaser Card -->
		<div class="edbo-panel" style="margin-bottom:0;background:linear-gradient(to bottom, #ffffff, #fbfdff);">
			<div class="edbo-panel-header">
				<h2 class="edbo-panel-title">
					<span class="dashicons dashicons-star-filled" style="color:#eab308;"></span>
					<?php esc_html_e( 'Elevoire Database Optimizer Pro', 'elevoire-database-optimizer' ); ?>
				</h2>
				<span class="edbo-badge edbo-badge-core"><?php esc_html_e( 'Roadmap', 'elevoire-database-optimizer' ); ?></span>
			</div>
			<p style="font-size:13px;color:var(--edbo-text-muted);margin:0 0 16px 0;">
				<?php esc_html_e( 'Planned future capabilities for high-scale installations. The free version remains complete and fully functional without artificial limits.', 'elevoire-database-optimizer' ); ?>
			</p>
			<ul style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:10px;font-size:13px;">
				<li style="display:flex;align-items:center;gap:8px;">
					<span class="dashicons dashicons-arrow-right-alt2" style="color:var(--edbo-primary);font-size:16px;width:16px;height:16px;"></span>
					<span><?php esc_html_e( 'Automated rule-based cleanup triggers', 'elevoire-database-optimizer' ); ?></span>
				</li>
				<li style="display:flex;align-items:center;gap:8px;">
					<span class="dashicons dashicons-arrow-right-alt2" style="color:var(--edbo-primary);font-size:16px;width:16px;height:16px;"></span>
					<span><?php esc_html_e( 'Historical database growth charts & storage trends', 'elevoire-database-optimizer' ); ?></span>
				</li>
				<li style="display:flex;align-items:center;gap:8px;">
					<span class="dashicons dashicons-arrow-right-alt2" style="color:var(--edbo-primary);font-size:16px;width:16px;height:16px;"></span>
					<span><?php esc_html_e( 'WooCommerce-specific cleanup (sessions, orphaned order items)', 'elevoire-database-optimizer' ); ?></span>
				</li>
				<li style="display:flex;align-items:center;gap:8px;">
					<span class="dashicons dashicons-arrow-right-alt2" style="color:var(--edbo-primary);font-size:16px;width:16px;height:16px;"></span>
					<span><?php esc_html_e( 'Deep orphaned metadata scanner (posts, terms, users)', 'elevoire-database-optimizer' ); ?></span>
				</li>
				<li style="display:flex;align-items:center;gap:8px;">
					<span class="dashicons dashicons-arrow-right-alt2" style="color:var(--edbo-primary);font-size:16px;width:16px;height:16px;"></span>
					<span><?php esc_html_e( 'Exportable optimization audit reports (CSV/PDF)', 'elevoire-database-optimizer' ); ?></span>
				</li>
			</ul>
		</div>
	</div>

	<!-- System & Environment Details Panel -->
	<div class="edbo-panel">
		<div class="edbo-panel-header">
			<h2 class="edbo-panel-title">
				<span class="dashicons dashicons-admin-generic"></span>
				<?php esc_html_e( 'System & Environment Details', 'elevoire-database-optimizer' ); ?>
			</h2>
		</div>
		<?php
		global $wpdb;
		?>
		<table class="edbo-table">
			<tbody>
				<tr>
					<th style="width:220px;text-align:left;"><?php esc_html_e( 'Plugin Version', 'elevoire-database-optimizer' ); ?></th>
					<td><code><?php echo esc_html( EDBO_VERSION ); ?></code></td>
				</tr>
				<tr>
					<th style="text-align:left;"><?php esc_html_e( 'Database Engine / Version', 'elevoire-database-optimizer' ); ?></th>
					<td><?php echo esc_html( $wpdb->db_server_info() ); ?></td>
				</tr>
				<tr>
					<th style="text-align:left;"><?php esc_html_e( 'Database Name & Prefix', 'elevoire-database-optimizer' ); ?></th>
					<td><code><?php echo esc_html( DB_NAME . ' (' . $wpdb->prefix . ')' ); ?></code></td>
				</tr>
				<tr>
					<th style="text-align:left;"><?php esc_html_e( 'External Object Cache', 'elevoire-database-optimizer' ); ?></th>
					<td>
						<?php if ( wp_using_ext_object_cache() ) : ?>
							<span class="edbo-badge edbo-badge-safe"><?php esc_html_e( 'Active (Redis/Memcached)', 'elevoire-database-optimizer' ); ?></span>
						<?php else : ?>
							<span class="edbo-badge edbo-badge-core"><?php esc_html_e( 'Not active (Default DB options)', 'elevoire-database-optimizer' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th style="text-align:left;"><?php esc_html_e( 'Author & Support', 'elevoire-database-optimizer' ); ?></th>
					<td><a href="https://elevoire.com/" target="_blank" rel="noopener noreferrer">Elevoire (elevoire.com)</a></td>
				</tr>
			</tbody>
		</table>
	</div>
</div>
