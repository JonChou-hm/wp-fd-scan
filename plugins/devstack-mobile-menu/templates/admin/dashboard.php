<?php
/**
 * Template: Admin Dashboard
 *
 * @var array<string, mixed> $stats Plugin overview stats.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.
$layout_labels = array(
	'minimal'       => __( 'Minimal', 'devstack-mobile-menu' ),
	'modern'        => __( 'Modern', 'devstack-mobile-menu' ),
	'glassmorphism' => __( 'Glassmorphism', 'devstack-mobile-menu' ),
	'floating'      => __( 'Floating', 'devstack-mobile-menu' ),
	'center-fab'    => __( 'Center FAB', 'devstack-mobile-menu' ),
	'premium-app'   => __( 'Premium App', 'devstack-mobile-menu' ),
);

$active_layout_label = $layout_labels[ $stats['active_layout'] ] ?? esc_html( $stats['active_layout'] );
?>
<div class="dsmm-wrap">

	<!-- Header -->
	<div class="dsmm-header">
		<div class="dsmm-header__brand">
			<svg class="dsmm-header__logo" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<rect width="36" height="36" rx="10" fill="url(#dsmm-grad)"/>
				<rect x="6" y="22" width="24" height="8" rx="4" fill="white" opacity="0.95"/>
				<circle cx="11" cy="26" r="1.8" fill="url(#dsmm-grad)"/>
				<circle cx="18" cy="26" r="1.8" fill="url(#dsmm-grad)"/>
				<circle cx="25" cy="26" r="1.8" fill="url(#dsmm-grad)"/>
				<rect x="9" y="6" width="18" height="12" rx="3" fill="white" opacity="0.4"/>
				<defs>
					<linearGradient id="dsmm-grad" x1="0" y1="0" x2="36" y2="36" gradientUnits="userSpaceOnUse">
						<stop stop-color="#4F46E5"/>
						<stop offset="1" stop-color="#7C3AED"/>
					</linearGradient>
				</defs>
			</svg>
			<div>
				<h1 class="dsmm-header__title"><?php esc_html_e( 'DS Mobile Menu', 'devstack-mobile-menu' ); ?></h1>
				<p class="dsmm-header__subtitle">
					<?php
					printf(
						/* translators: %s: plugin version */
						esc_html__( 'Version %s — Premium Mobile Navigation', 'devstack-mobile-menu' ),
						esc_html( DSMM_VERSION )
					);
					?>
				</p>
			</div>
		</div>
		<div class="dsmm-header__actions">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=devstack-mobile-menu-builder' ) ); ?>" class="dsmm-btn dsmm-btn--primary">
				<span class="dashicons dashicons-plus-alt2"></span>
				<?php esc_html_e( 'Add Menu Items', 'devstack-mobile-menu' ); ?>
			</a>
		</div>
	</div>

	<!-- Status Banner -->
	<div class="dsmm-status-banner <?php echo $stats['plugin_enabled'] ? 'dsmm-status-banner--active' : 'dsmm-status-banner--inactive'; ?>">
		<span class="dsmm-status-dot"></span>
		<?php if ( $stats['plugin_enabled'] ) : ?>
			<?php esc_html_e( 'Plugin is active and rendering on your site.', 'devstack-mobile-menu' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'Plugin is currently disabled. Enable it in General Settings.', 'devstack-mobile-menu' ); ?>
		<?php endif; ?>
	</div>

	<!-- Stats Grid -->
	<div class="dsmm-stats-grid">
		<div class="dsmm-stat-card">
			<div class="dsmm-stat-card__icon dsmm-stat-card__icon--purple">
				<span class="dashicons dashicons-menu-alt"></span>
			</div>
			<div class="dsmm-stat-card__body">
				<div class="dsmm-stat-card__value"><?php echo esc_html( (string) $stats['enabled_items'] ); ?></div>
				<div class="dsmm-stat-card__label"><?php esc_html_e( 'Active Items', 'devstack-mobile-menu' ); ?></div>
			</div>
		</div>

		<div class="dsmm-stat-card">
			<div class="dsmm-stat-card__icon dsmm-stat-card__icon--blue">
				<span class="dashicons dashicons-layout"></span>
			</div>
			<div class="dsmm-stat-card__body">
				<div class="dsmm-stat-card__value"><?php echo esc_html( $active_layout_label ); ?></div>
				<div class="dsmm-stat-card__label"><?php esc_html_e( 'Active Layout', 'devstack-mobile-menu' ); ?></div>
			</div>
		</div>

		<div class="dsmm-stat-card">
			<div class="dsmm-stat-card__icon <?php echo $stats['woo_active'] ? 'dsmm-stat-card__icon--green' : 'dsmm-stat-card__icon--gray'; ?>">
				<span class="dashicons dashicons-cart"></span>
			</div>
			<div class="dsmm-stat-card__body">
				<div class="dsmm-stat-card__value">
					<?php echo $stats['woo_active'] ? esc_html__( 'Connected', 'devstack-mobile-menu' ) : esc_html__( 'Not Active', 'devstack-mobile-menu' ); ?>
				</div>
				<div class="dsmm-stat-card__label"><?php esc_html_e( 'WooCommerce', 'devstack-mobile-menu' ); ?></div>
			</div>
		</div>

		<div class="dsmm-stat-card">
			<div class="dsmm-stat-card__icon dsmm-stat-card__icon--amber">
				<span class="dashicons dashicons-calendar-alt"></span>
			</div>
			<div class="dsmm-stat-card__body">
				<div class="dsmm-stat-card__value"><?php echo esc_html( substr( (string) $stats['activation_date'], 0, 10 ) ); ?></div>
				<div class="dsmm-stat-card__label"><?php esc_html_e( 'Active Since', 'devstack-mobile-menu' ); ?></div>
			</div>
		</div>
	</div>

	<!-- Quick Links -->
	<div class="dsmm-section-grid">
		<!-- Quick Navigation -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'Quick Navigation', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body dsmm-quicklinks">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=devstack-mobile-menu-builder' ) ); ?>" class="dsmm-quicklink">
					<span class="dashicons dashicons-editor-ul"></span>
					<span><?php esc_html_e( 'Menu Builder', 'devstack-mobile-menu' ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=devstack-mobile-menu-appearance' ) ); ?>" class="dsmm-quicklink">
					<span class="dashicons dashicons-art"></span>
					<span><?php esc_html_e( 'Appearance', 'devstack-mobile-menu' ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=devstack-mobile-menu-layouts' ) ); ?>" class="dsmm-quicklink">
					<span class="dashicons dashicons-layout"></span>
					<span><?php esc_html_e( 'Layouts', 'devstack-mobile-menu' ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=devstack-mobile-menu-visibility' ) ); ?>" class="dsmm-quicklink">
					<span class="dashicons dashicons-visibility"></span>
					<span><?php esc_html_e( 'Visibility', 'devstack-mobile-menu' ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=devstack-mobile-menu-import-export' ) ); ?>" class="dsmm-quicklink">
					<span class="dashicons dashicons-database-import"></span>
					<span><?php esc_html_e( 'Import / Export', 'devstack-mobile-menu' ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=devstack-mobile-menu-system-info' ) ); ?>" class="dsmm-quicklink">
					<span class="dashicons dashicons-info-outline"></span>
					<span><?php esc_html_e( 'System Info', 'devstack-mobile-menu' ); ?></span>
				</a>
			</div>
		</div>

		<!-- General Settings Toggle -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'General Settings', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<?php
				$general = (array) get_option( 'dsmm_general_settings', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
				?>
				<form id="dsmm-general-form" class="dsmm-form">
					<?php wp_nonce_field( 'dsmm_admin_nonce', 'dsmm_nonce' ); ?>

					<div class="dsmm-toggle-row">
						<label class="dsmm-toggle">
							<input type="checkbox" name="enable_plugin" value="1" id="dsmm-enable-plugin"
								<?php checked( ! isset( $general['enable_plugin'] ) || $general['enable_plugin'] ); ?>>
							<span class="dsmm-toggle__slider"></span>
						</label>
						<div>
							<strong><?php esc_html_e( 'Enable Plugin', 'devstack-mobile-menu' ); ?></strong>
							<p class="dsmm-help"><?php esc_html_e( 'Display the mobile navigation bar on the front end.', 'devstack-mobile-menu' ); ?></p>
						</div>
					</div>

					<div class="dsmm-toggle-row">
						<label class="dsmm-toggle">
							<input type="checkbox" name="enable_font_awesome" value="1" id="dsmm-enable-fa"
								<?php checked( ! empty( $general['enable_font_awesome'] ) ); ?>>
							<span class="dsmm-toggle__slider"></span>
						</label>
						<div>
							<strong><?php esc_html_e( 'Enable Font Awesome', 'devstack-mobile-menu' ); ?></strong>
							<p class="dsmm-help"><?php esc_html_e( 'Load self-hosted Font Awesome icons. Requires FA files in assets/fonts/fontawesome/.', 'devstack-mobile-menu' ); ?></p>
						</div>
					</div>

					<div class="dsmm-toggle-row">
						<label class="dsmm-toggle">
							<input type="checkbox" name="debug_mode" value="1" id="dsmm-debug"
								<?php checked( ! empty( $general['debug_mode'] ) ); ?>>
							<span class="dsmm-toggle__slider"></span>
						</label>
						<div>
							<strong><?php esc_html_e( 'Debug Mode', 'devstack-mobile-menu' ); ?></strong>
							<p class="dsmm-help"><?php esc_html_e( 'Show additional diagnostic info in System Info.', 'devstack-mobile-menu' ); ?></p>
						</div>
					</div>

					<div class="dsmm-toggle-row">
						<label class="dsmm-toggle">
							<input type="checkbox" name="delete_data_on_uninstall" value="1" id="dsmm-delete-data"
								<?php checked( ! empty( $general['delete_data_on_uninstall'] ) ); ?>>
							<span class="dsmm-toggle__slider"></span>
						</label>
						<div>
							<strong><?php esc_html_e( 'Delete Data on Uninstall', 'devstack-mobile-menu' ); ?></strong>
							<p class="dsmm-help"><?php esc_html_e( 'Remove all plugin data when the plugin is deleted.', 'devstack-mobile-menu' ); ?></p>
						</div>
					</div>

					<div class="dsmm-form__actions">
						<button type="submit" class="dsmm-btn dsmm-btn--primary" data-action="dsmm_save_general">
							<?php esc_html_e( 'Save General Settings', 'devstack-mobile-menu' ); ?>
						</button>
						<span class="dsmm-save-status" aria-live="polite"></span>
					</div>
				</form>
			</div>
		</div>
	</div>

</div><!-- .dsmm-wrap -->

