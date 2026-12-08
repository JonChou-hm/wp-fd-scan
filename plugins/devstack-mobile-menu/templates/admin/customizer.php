<?php
/**
 * Template: Admin Appearance / Customizer
 *
 * @var array<string, mixed> $style_settings Current style settings.
 * @var array<string, mixed> $general        Current general settings.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

use DSMobileMenu\Admin\Customizer;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.

$font_families   = Customizer::get_font_families();
$shadow_presets  = Customizer::get_shadow_presets();
$easing_options  = Customizer::get_easing_options();
$border_styles   = Customizer::get_border_styles();

/**
 * Helper: return a sanitized setting value with a fallback.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Fallback value.
 * @return mixed
 */
$s = static fn( string $key, $default = '' ) => $style_settings[ $key ] ?? $default;
?>
<div class="dsmm-wrap">

	<div class="dsmm-header">
		<div class="dsmm-header__brand">
			<h1 class="dsmm-header__title"><?php esc_html_e( 'Appearance', 'devstack-mobile-menu' ); ?></h1>
			<p class="dsmm-header__subtitle"><?php esc_html_e( 'Customise colours, typography, spacing, and effects.', 'devstack-mobile-menu' ); ?></p>
		</div>
		<div class="dsmm-header__actions">
			<button type="button" id="dsmm-save-style" class="dsmm-btn dsmm-btn--primary">
				<span class="dashicons dashicons-saved" aria-hidden="true"></span>
				<?php esc_html_e( 'Save & Generate CSS', 'devstack-mobile-menu' ); ?>
			</button>
			<span class="dsmm-save-status" aria-live="polite"></span>
		</div>
	</div>

	<div class="dsmm-customizer-layout">

		<!-- Settings Panels -->
		<form id="dsmm-style-form" class="dsmm-form dsmm-customizer-form">
			<?php wp_nonce_field( 'dsmm_admin_nonce', 'dsmm_nonce' ); ?>

			<!-- ===================== COLOURS ===================== -->
			<div class="dsmm-card">
				<div class="dsmm-card__header dsmm-card__header--collapsible" data-collapse="colours">
					<h2><?php esc_html_e( 'Colours', 'devstack-mobile-menu' ); ?></h2>
					<span class="dsmm-collapse-icon dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
				</div>
				<div class="dsmm-card__body dsmm-collapse-body" id="dsmm-collapse-colours">
					<div class="dsmm-color-grid">

						<div class="dsmm-field">
							<label for="dsmm-primary-color"><?php esc_html_e( 'Primary / Active Colour', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-primary-color" name="primary_color" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'primary_color', '#4F46E5' ) ); ?>"
								data-default-color="#4F46E5">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-secondary-color"><?php esc_html_e( 'Secondary / Gradient Colour', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-secondary-color" name="secondary_color" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'secondary_color', '#7C3AED' ) ); ?>"
								data-default-color="#7C3AED">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-bg-color"><?php esc_html_e( 'Background Colour', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-bg-color" name="background_color" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'background_color', '#FFFFFF' ) ); ?>"
								data-default-color="#FFFFFF">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-text-color"><?php esc_html_e( 'Active Icon / Text Colour', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-text-color" name="active_color" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'active_color', '#4F46E5' ) ); ?>"
								data-default-color="#4F46E5">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-inactive-color"><?php esc_html_e( 'Inactive Icon / Text Colour', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-inactive-color" name="inactive_color" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'inactive_color', '#9CA3AF' ) ); ?>"
								data-default-color="#9CA3AF">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-border-color"><?php esc_html_e( 'Border Colour', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-border-color" name="border_color" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'border_color', '#E5E7EB' ) ); ?>"
								data-default-color="#E5E7EB">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-badge-bg"><?php esc_html_e( 'Badge Background', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-badge-bg" name="badge_bg" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'badge_bg', '#EF4444' ) ); ?>"
								data-default-color="#EF4444">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-badge-color"><?php esc_html_e( 'Badge Text Colour', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-badge-color" name="badge_color" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'badge_color', '#FFFFFF' ) ); ?>"
								data-default-color="#FFFFFF">
						</div>

					</div>

					<h3 class="dsmm-subsection-title"><?php esc_html_e( 'Dark Mode Overrides', 'devstack-mobile-menu' ); ?></h3>
					<p class="dsmm-help"><?php esc_html_e( 'Applied automatically when the visitor\'s OS is in dark mode (prefers-color-scheme: dark).', 'devstack-mobile-menu' ); ?></p>
					<div class="dsmm-color-grid">
						<div class="dsmm-field">
							<label for="dsmm-dark-bg"><?php esc_html_e( 'Dark — Background', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-dark-bg" name="dark_bg" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'dark_bg', '#1F2937' ) ); ?>"
								data-default-color="#1F2937">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-dark-primary"><?php esc_html_e( 'Dark — Primary / Active', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-dark-primary" name="dark_primary" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'dark_primary', '#6366F1' ) ); ?>"
								data-default-color="#6366F1">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-dark-text"><?php esc_html_e( 'Dark — Text', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-dark-text" name="dark_text" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'dark_text', '#F9FAFB' ) ); ?>"
								data-default-color="#F9FAFB">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-dark-border"><?php esc_html_e( 'Dark — Border', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-dark-border" name="dark_border" class="dsmm-color-picker"
								value="<?php echo esc_attr( $s( 'dark_border', '#374151' ) ); ?>"
								data-default-color="#374151">
						</div>
					</div>
				</div>
			</div>

			<!-- ===================== TYPOGRAPHY ===================== -->
			<div class="dsmm-card">
				<div class="dsmm-card__header dsmm-card__header--collapsible" data-collapse="typography">
					<h2><?php esc_html_e( 'Typography', 'devstack-mobile-menu' ); ?></h2>
					<span class="dsmm-collapse-icon dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
				</div>
				<div class="dsmm-card__body dsmm-collapse-body" id="dsmm-collapse-typography">
					<div class="dsmm-field-row">
						<div class="dsmm-field">
							<label for="dsmm-font-family"><?php esc_html_e( 'Font Family', 'devstack-mobile-menu' ); ?></label>
							<select id="dsmm-font-family" name="font_family" class="widefat">
								<?php foreach ( $font_families as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s( 'font_family', 'inherit' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="dsmm-field">
							<label for="dsmm-font-weight"><?php esc_html_e( 'Font Weight', 'devstack-mobile-menu' ); ?></label>
							<select id="dsmm-font-weight" name="font_weight" class="widefat">
								<?php
								$weights = array( '300' => 'Light (300)', '400' => 'Regular (400)', '500' => 'Medium (500)', '600' => 'SemiBold (600)', '700' => 'Bold (700)' );
								foreach ( $weights as $val => $lbl ) :
									?>
									<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $s( 'font_weight', '500' ), $val ); ?>><?php echo esc_html( $lbl ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
					<div class="dsmm-field-row">
						<div class="dsmm-field">
							<label for="dsmm-font-size"><?php esc_html_e( 'Label Font Size (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-font-size" name="font_size" class="small-text" min="8" max="18" value="<?php echo esc_attr( (string) $s( 'font_size', 11 ) ); ?>">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-icon-size"><?php esc_html_e( 'Default Icon Size (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-icon-size" name="icon_size" class="small-text" min="16" max="48" value="<?php echo esc_attr( (string) $s( 'icon_size', 24 ) ); ?>">
						</div>
					</div>
				</div>
			</div>

			<!-- ===================== SPACING & SHAPE ===================== -->
			<div class="dsmm-card">
				<div class="dsmm-card__header dsmm-card__header--collapsible" data-collapse="spacing">
					<h2><?php esc_html_e( 'Spacing & Shape', 'devstack-mobile-menu' ); ?></h2>
					<span class="dsmm-collapse-icon dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
				</div>
				<div class="dsmm-card__body dsmm-collapse-body" id="dsmm-collapse-spacing">
					<div class="dsmm-field-row">
						<div class="dsmm-field">
							<label for="dsmm-nav-height"><?php esc_html_e( 'Nav Height (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-nav-height" name="nav_height" class="small-text" min="48" max="100" value="<?php echo esc_attr( (string) $s( 'nav_height', 64 ) ); ?>">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-border-radius"><?php esc_html_e( 'Border Radius (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-border-radius" name="border_radius" class="small-text" min="0" max="40" value="<?php echo esc_attr( (string) $s( 'border_radius', 0 ) ); ?>">
						</div>
					</div>
					<div class="dsmm-field-row">
						<div class="dsmm-field">
							<label for="dsmm-padding-x"><?php esc_html_e( 'Horizontal Padding (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-padding-x" name="padding_x" class="small-text" min="0" max="32" value="<?php echo esc_attr( (string) $s( 'padding_x', 8 ) ); ?>">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-padding-y"><?php esc_html_e( 'Vertical Padding (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-padding-y" name="padding_y" class="small-text" min="0" max="32" value="<?php echo esc_attr( (string) $s( 'padding_y', 8 ) ); ?>">
						</div>
					</div>
					<div class="dsmm-field-row">
						<div class="dsmm-field">
							<label for="dsmm-border-width"><?php esc_html_e( 'Border Width (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-border-width" name="border_width" class="small-text" min="0" max="4" value="<?php echo esc_attr( (string) $s( 'border_width', 1 ) ); ?>">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-border-style"><?php esc_html_e( 'Border Style', 'devstack-mobile-menu' ); ?></label>
							<select id="dsmm-border-style" name="border_style" class="widefat">
								<?php foreach ( $border_styles as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s( 'border_style', 'solid' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
				</div>
			</div>

			<!-- ===================== EFFECTS ===================== -->
			<div class="dsmm-card">
				<div class="dsmm-card__header dsmm-card__header--collapsible" data-collapse="effects">
					<h2><?php esc_html_e( 'Effects', 'devstack-mobile-menu' ); ?></h2>
					<span class="dsmm-collapse-icon dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
				</div>
				<div class="dsmm-card__body dsmm-collapse-body" id="dsmm-collapse-effects">
					<div class="dsmm-field">
						<label for="dsmm-shadow"><?php esc_html_e( 'Box Shadow', 'devstack-mobile-menu' ); ?></label>
						<select id="dsmm-shadow-preset" class="widefat" aria-label="<?php esc_attr_e( 'Shadow preset', 'devstack-mobile-menu' ); ?>">
							<?php foreach ( $shadow_presets as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" id="dsmm-shadow" name="shadow" class="widefat" style="margin-top:6px;"
							value="<?php echo esc_attr( $s( 'shadow', '0 -2px 20px rgba(0,0,0,0.08)' ) ); ?>"
							placeholder="0 -2px 20px rgba(0,0,0,0.08)">
					</div>

					<div class="dsmm-field-row">
						<div class="dsmm-field">
							<label for="dsmm-blur"><?php esc_html_e( 'Glass Blur (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-blur" name="blur" class="small-text" min="0" max="40" value="<?php echo esc_attr( (string) $s( 'blur', 12 ) ); ?>">
							<p class="dsmm-help"><?php esc_html_e( 'Used by the Glassmorphism layout.', 'devstack-mobile-menu' ); ?></p>
						</div>
						<div class="dsmm-field">
							<label for="dsmm-bg-opacity"><?php esc_html_e( 'Background Opacity', 'devstack-mobile-menu' ); ?></label>
							<input type="range" id="dsmm-bg-opacity" name="background_opacity" min="0" max="1" step="0.05"
								value="<?php echo esc_attr( (string) $s( 'background_opacity', 1 ) ); ?>"
								class="dsmm-range" aria-valuemin="0" aria-valuemax="1">
							<output for="dsmm-bg-opacity" id="dsmm-bg-opacity-val"><?php echo esc_html( (string) $s( 'background_opacity', 1 ) ); ?></output>
						</div>
					</div>

					<div class="dsmm-field-row">
						<div class="dsmm-field">
							<label for="dsmm-transition-duration"><?php esc_html_e( 'Transition Duration', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-transition-duration" name="transition_duration" class="widefat"
								value="<?php echo esc_attr( $s( 'transition_duration', '0.2s' ) ); ?>"
								placeholder="0.2s">
						</div>
						<div class="dsmm-field">
							<label for="dsmm-transition-easing"><?php esc_html_e( 'Transition Easing', 'devstack-mobile-menu' ); ?></label>
							<select id="dsmm-transition-easing" name="transition_easing" class="widefat">
								<?php foreach ( $easing_options as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s( 'transition_easing', 'ease' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>

					<div class="dsmm-toggle-row">
						<label class="dsmm-toggle">
							<input type="checkbox" name="safe_area_support" id="dsmm-safe-area" value="1" <?php checked( (bool) $s( 'safe_area_support', true ) ); ?>>
							<span class="dsmm-toggle__slider"></span>
						</label>
						<div>
							<strong><?php esc_html_e( 'Safe Area Support (iPhone Notch)', 'devstack-mobile-menu' ); ?></strong>
							<p class="dsmm-help"><?php esc_html_e( 'Adds env(safe-area-inset-bottom) padding so the menu clears the iPhone home indicator.', 'devstack-mobile-menu' ); ?></p>
						</div>
					</div>
				</div>
			</div>

		</form>

		<!-- Live Preview Panel -->
		<div class="dsmm-card dsmm-preview-card" aria-live="polite" aria-label="<?php esc_attr_e( 'Live preview of mobile navigation bar', 'devstack-mobile-menu' ); ?>">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'Live Preview', 'devstack-mobile-menu' ); ?></h2>
				<div class="dsmm-preview-mode-toggle">
					<button type="button" class="dsmm-preview-mode dsmm-preview-mode--active" data-mode="light" aria-label="<?php esc_attr_e( 'Light mode preview', 'devstack-mobile-menu' ); ?>"><?php esc_html_e( '☀️ Light', 'devstack-mobile-menu' ); ?></button>
					<button type="button" class="dsmm-preview-mode" data-mode="dark" aria-label="<?php esc_attr_e( 'Dark mode preview', 'devstack-mobile-menu' ); ?>"><?php esc_html_e( '🌙 Dark', 'devstack-mobile-menu' ); ?></button>
				</div>
			</div>
			<div class="dsmm-card__body">
				<div class="dsmm-phone-mockup" aria-hidden="true">
					<div class="dsmm-phone-mockup__screen">
						<div class="dsmm-phone-mockup__content">
							<div class="dsmm-phone-content-placeholder"></div>
						</div>
						<div class="dsmm-preview-nav" id="dsmm-preview-nav">
							<div class="dsmm-preview-nav__inner">
								<?php
								$preview_items = array(
									array( 'dashicons-admin-home', __( 'Home', 'devstack-mobile-menu' ), true ),
									array( 'dashicons-search', __( 'Search', 'devstack-mobile-menu' ), false ),
									array( 'dashicons-format-aside', __( 'Blog', 'devstack-mobile-menu' ), false ),
									array( 'dashicons-email', __( 'Contact', 'devstack-mobile-menu' ), false ),
									array( 'dashicons-admin-users', __( 'Account', 'devstack-mobile-menu' ), false ),
								);
								foreach ( $preview_items as $pi ) :
									?>
									<div class="dsmm-preview-item <?php echo $pi[2] ? 'dsmm-preview-item--active' : ''; ?>">
										<span class="dashicons <?php echo esc_attr( $pi[0] ); ?>" aria-hidden="true"></span>
										<span class="dsmm-preview-label"><?php echo esc_html( $pi[1] ); ?></span>
									</div>
									<?php
								endforeach;
								?>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>

	</div><!-- .dsmm-customizer-layout -->

</div><!-- .dsmm-wrap -->

