<?php
/**
 * Template: Admin Visibility Settings
 *
 * @var array<string, mixed>  $visibility_rules Current visibility rules.
 * @var \WP_Post[]            $all_pages        All published pages.
 * @var array<string, string> $all_roles        All WordPress user roles.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.
$v = static fn( string $key, $default = false ) => $visibility_rules[ $key ] ?? $default;
?>
<div class="dsmm-wrap">

	<div class="dsmm-header">
		<div class="dsmm-header__brand">
			<h1 class="dsmm-header__title"><?php esc_html_e( 'Visibility', 'devstack-mobile-menu' ); ?></h1>
			<p class="dsmm-header__subtitle"><?php esc_html_e( 'Control where and for whom the mobile menu appears.', 'devstack-mobile-menu' ); ?></p>
		</div>
		<div class="dsmm-header__actions">
			<button type="button" id="dsmm-save-visibility" class="dsmm-btn dsmm-btn--primary">
				<span class="dashicons dashicons-saved" aria-hidden="true"></span>
				<?php esc_html_e( 'Save Visibility', 'devstack-mobile-menu' ); ?>
			</button>
			<span class="dsmm-save-status" aria-live="polite"></span>
		</div>
	</div>

	<form id="dsmm-visibility-form" class="dsmm-form">
		<?php wp_nonce_field( 'dsmm_admin_nonce', 'dsmm_nonce' ); ?>

		<!-- Device -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'Device Visibility', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<p class="dsmm-help"><?php esc_html_e( 'Device detection uses CSS media queries only — no user-agent sniffing. Breakpoints determine the cut-off widths.', 'devstack-mobile-menu' ); ?></p>

				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="hide_on_scroll" id="dsmm-hide-scroll" value="1" <?php checked( (bool) $v( 'hide_on_scroll', true ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<div>
						<strong><?php esc_html_e( 'Hide on Scroll Down', 'devstack-mobile-menu' ); ?></strong>
						<p class="dsmm-help"><?php esc_html_e( 'Automatically hide the menu when scrolling down to give more reading space, and show it when scrolling up.', 'devstack-mobile-menu' ); ?></p>
					</div>
				</div>

				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="hide_on_desktop" id="dsmm-hide-desktop" value="1" <?php checked( (bool) $v( 'hide_on_desktop', true ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<div>
						<strong><?php esc_html_e( 'Hide on Desktop', 'devstack-mobile-menu' ); ?></strong>
						<p class="dsmm-help"><?php esc_html_e( 'Recommended. Hides the menu at the desktop breakpoint.', 'devstack-mobile-menu' ); ?></p>
					</div>
				</div>

				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="hide_on_tablet" id="dsmm-hide-tablet" value="1" <?php checked( (bool) $v( 'hide_on_tablet', false ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<div>
						<strong><?php esc_html_e( 'Hide on Tablet', 'devstack-mobile-menu' ); ?></strong>
						<p class="dsmm-help"><?php esc_html_e( 'Hide between the tablet and desktop breakpoints.', 'devstack-mobile-menu' ); ?></p>
					</div>
				</div>

				<div class="dsmm-field-row dsmm-field-row--mt">
					<div class="dsmm-field">
						<label for="dsmm-desktop-bp"><?php esc_html_e( 'Desktop Breakpoint (px)', 'devstack-mobile-menu' ); ?></label>
						<input type="number" id="dsmm-desktop-bp" name="desktop_breakpoint" class="small-text"
							min="600" max="1920" value="<?php echo esc_attr( (string) $v( 'desktop_breakpoint', 1024 ) ); ?>">
					</div>
					<div class="dsmm-field">
						<label for="dsmm-tablet-bp"><?php esc_html_e( 'Tablet Breakpoint (px)', 'devstack-mobile-menu' ); ?></label>
						<input type="number" id="dsmm-tablet-bp" name="tablet_breakpoint" class="small-text"
							min="320" max="1024" value="<?php echo esc_attr( (string) $v( 'tablet_breakpoint', 768 ) ); ?>">
					</div>
				</div>
			</div>
		</div>

		<!-- Login State -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'Login State', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="show_logged_in" id="dsmm-logged-in" value="1" <?php checked( (bool) $v( 'show_logged_in', true ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<div>
						<strong><?php esc_html_e( 'Show to Logged-In Users', 'devstack-mobile-menu' ); ?></strong>
					</div>
				</div>
				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="show_logged_out" id="dsmm-logged-out" value="1" <?php checked( (bool) $v( 'show_logged_out', true ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<div>
						<strong><?php esc_html_e( 'Show to Logged-Out Visitors', 'devstack-mobile-menu' ); ?></strong>
					</div>
				</div>
			</div>
		</div>

		<!-- User Roles -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'User Roles', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<p class="dsmm-help"><?php esc_html_e( 'Leave all unchecked to show the menu to users of any role. Check specific roles to restrict.', 'devstack-mobile-menu' ); ?></p>
				<div class="dsmm-checkbox-grid">
					<?php
					$saved_roles = (array) $v( 'user_roles', array() );
					foreach ( $all_roles as $role_key => $role_name ) :
						?>
						<label class="dsmm-checkbox-label">
							<input type="checkbox" name="user_roles[]"
								value="<?php echo esc_attr( $role_key ); ?>"
								<?php checked( in_array( $role_key, $saved_roles, true ) ); ?>>
							<?php echo esc_html( $role_name ); ?>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
		</div>

		<!-- Page Conditions -->
		<div class="dsmm-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'Page Conditions', 'devstack-mobile-menu' ); ?></h2>
			</div>
			<div class="dsmm-card__body">
				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="show_on_404" value="1" <?php checked( (bool) $v( 'show_on_404', true ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<strong><?php esc_html_e( 'Show on 404 Pages', 'devstack-mobile-menu' ); ?></strong>
				</div>
				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="show_on_search" value="1" <?php checked( (bool) $v( 'show_on_search', true ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<strong><?php esc_html_e( 'Show on Search Results', 'devstack-mobile-menu' ); ?></strong>
				</div>
				<div class="dsmm-toggle-row">
					<label class="dsmm-toggle">
						<input type="checkbox" name="show_on_archive" value="1" <?php checked( (bool) $v( 'show_on_archive', true ) ); ?>>
						<span class="dsmm-toggle__slider"></span>
					</label>
					<strong><?php esc_html_e( 'Show on Archive Pages', 'devstack-mobile-menu' ); ?></strong>
				</div>

				<hr class="dsmm-divider">

				<div class="dsmm-field">
					<label><?php esc_html_e( 'Hide on Specific Pages', 'devstack-mobile-menu' ); ?></label>
					<p class="dsmm-help"><?php esc_html_e( 'Select pages where the menu should not appear.', 'devstack-mobile-menu' ); ?></p>
					<div class="dsmm-page-select-grid">
						<?php
						$saved_hide = array_map( 'intval', (array) $v( 'hide_on_pages', array() ) );
						foreach ( $all_pages as $page ) :
							?>
							<label class="dsmm-checkbox-label">
								<input type="checkbox" name="hide_on_pages[]"
									value="<?php echo esc_attr( (string) $page->ID ); ?>"
									<?php checked( in_array( $page->ID, $saved_hide, true ) ); ?>>
								<?php echo esc_html( $page->post_title ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>

	</form>

</div><!-- .dsmm-wrap -->

