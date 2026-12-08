<?php
/**
 * Template: Admin System Info
 *
 * @var array<string, mixed> $info System info data.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.
?>
<div class="dsmm-wrap">

	<div class="dsmm-header">
		<div class="dsmm-header__brand">
			<h1 class="dsmm-header__title"><?php esc_html_e( 'System Info', 'devstack-mobile-menu' ); ?></h1>
			<p class="dsmm-header__subtitle"><?php esc_html_e( 'Environment diagnostics for support and troubleshooting.', 'devstack-mobile-menu' ); ?></p>
		</div>
		<div class="dsmm-header__actions">
			<button type="button" id="dsmm-copy-sysinfo" class="dsmm-btn dsmm-btn--ghost">
				<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
				<?php esc_html_e( 'Copy to Clipboard', 'devstack-mobile-menu' ); ?>
			</button>
		</div>
	</div>

	<div class="dsmm-section-grid dsmm-section-grid--2col">

		<!-- Plugin Info -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'Plugin', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<table class="dsmm-sysinfo-table">
					<tbody>
						<tr>
							<th><?php esc_html_e( 'Plugin Version', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['plugin_version'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'DB Version', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['db_version'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Active Since', 'devstack-mobile-menu' ); ?></th>
							<td><?php echo esc_html( $info['activation_date'] ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Active Layout', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['active_layout'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Menu Items', 'devstack-mobile-menu' ); ?></th>
							<td><?php echo esc_html( (string) $info['menu_items_count'] ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Generated CSS Writable', 'devstack-mobile-menu' ); ?></th>
							<td>
								<span class="dsmm-status-badge <?php echo $info['generated_writable'] ? 'dsmm-status-badge--ok' : 'dsmm-status-badge--error'; ?>">
									<?php echo $info['generated_writable'] ? esc_html__( 'Yes', 'devstack-mobile-menu' ) : esc_html__( 'No — fallback to inline style', 'devstack-mobile-menu' ); ?>
								</span>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'WooCommerce', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['woocommerce'] ); ?></code></td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<!-- WordPress -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'WordPress', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<table class="dsmm-sysinfo-table">
					<tbody>
						<tr>
							<th><?php esc_html_e( 'WordPress Version', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['wp_version'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Active Theme', 'devstack-mobile-menu' ); ?></th>
							<td><?php echo esc_html( $info['active_theme'] ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Theme Type', 'devstack-mobile-menu' ); ?></th>
							<td><?php echo esc_html( $info['theme_type'] ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Multisite', 'devstack-mobile-menu' ); ?></th>
							<td><?php echo esc_html( $info['multisite'] ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Permalink Structure', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['permalink_structure'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Site URL', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['site_url'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Locale', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['locale'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'RTL', 'devstack-mobile-menu' ); ?></th>
							<td><?php echo esc_html( $info['rtl'] ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'WP_DEBUG', 'devstack-mobile-menu' ); ?></th>
							<td>
								<span class="dsmm-status-badge <?php echo $info['wp_debug'] ? 'dsmm-status-badge--warn' : 'dsmm-status-badge--ok'; ?>">
									<?php echo $info['wp_debug'] ? esc_html__( 'Enabled', 'devstack-mobile-menu' ) : esc_html__( 'Disabled', 'devstack-mobile-menu' ); ?>
								</span>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<!-- PHP & Server -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'PHP & Server', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<table class="dsmm-sysinfo-table">
					<tbody>
						<tr>
							<th><?php esc_html_e( 'PHP Version', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['php_version'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Memory Limit', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['php_memory_limit'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Max Execution Time', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['php_max_exec'] ); ?>s</code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'MySQL Version', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['mysql_version'] ); ?></code></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Server Software', 'devstack-mobile-menu' ); ?></th>
							<td><code><?php echo esc_html( $info['server_software'] ); ?></code></td>
						</tr>
					</tbody>
				</table>

				<h3 class="dsmm-subsection-title"><?php esc_html_e( 'PHP Extensions', 'devstack-mobile-menu' ); ?></h3>
				<div class="dsmm-ext-grid">
					<?php foreach ( $info['php_extensions'] as $ext => $loaded ) : ?>
						<span class="dsmm-ext-badge <?php echo $loaded ? 'dsmm-ext-badge--ok' : 'dsmm-ext-badge--missing'; ?>">
							<?php echo $loaded ? '✓' : '✗'; ?> <?php echo esc_html( $ext ); ?>
						</span>
					<?php endforeach; ?>
				</div>
			</div>
		</div>

	</div>

	<!-- Raw text area for clipboard copy -->
	<div class="dsmm-card">
		<div class="dsmm-card__header">
			<h2><?php esc_html_e( 'Raw System Info (for support)', 'devstack-mobile-menu' ); ?></h2>
		</div>
		<div class="dsmm-card__body">
			<textarea id="dsmm-raw-sysinfo" class="widefat dsmm-raw-info" rows="14" readonly aria-label="<?php esc_attr_e( 'Raw system info text for copy-paste', 'devstack-mobile-menu' ); ?>">
DS Mobile Menu System Info
Generated: <?php echo esc_html( gmdate( 'Y-m-d H:i:s' ) ); ?>

=== Plugin ===
Plugin Version:       <?php echo esc_html( $info['plugin_version'] ); ?>

DB Version:           <?php echo esc_html( $info['db_version'] ); ?>

Active Layout:        <?php echo esc_html( $info['active_layout'] ); ?>

Menu Items:           <?php echo esc_html( (string) $info['menu_items_count'] ); ?>

Generated CSS Writable: <?php echo $info['generated_writable'] ? 'Yes' : 'No'; ?>

WooCommerce:          <?php echo esc_html( $info['woocommerce'] ); ?>


=== WordPress ===
WP Version:           <?php echo esc_html( $info['wp_version'] ); ?>

Active Theme:         <?php echo esc_html( $info['active_theme'] ); ?>

Theme Type:           <?php echo esc_html( $info['theme_type'] ); ?>

Multisite:            <?php echo esc_html( $info['multisite'] ); ?>

Locale:               <?php echo esc_html( $info['locale'] ); ?>

RTL:                  <?php echo esc_html( $info['rtl'] ); ?>

WP_DEBUG:             <?php echo $info['wp_debug'] ? 'Enabled' : 'Disabled'; ?>


=== PHP & Server ===
PHP Version:          <?php echo esc_html( $info['php_version'] ); ?>

Memory Limit:         <?php echo esc_html( $info['php_memory_limit'] ); ?>

Max Execution:        <?php echo esc_html( $info['php_max_exec'] ); ?>s
MySQL Version:        <?php echo esc_html( $info['mysql_version'] ); ?>

Server:               <?php echo esc_html( $info['server_software'] ); ?>

			</textarea>
		</div>
	</div>

</div><!-- .dsmm-wrap -->

