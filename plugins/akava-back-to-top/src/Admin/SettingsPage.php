<?php
/**
 * Accessible settings screen with a live, DOM-driven preview.
 *
 * @package AkavaBackToTop
 */

namespace Akava\BackToTop\Admin;

use Akava\BackToTop\Config;
use Akava\BackToTop\Frontend\Icon;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	/**
	 * Render the complete settings screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			return;
		}

		$settings = Config::all();
		$icon_url = '';
		if ( $settings['custom_icon_id'] ) {
			$icon_url = wp_get_attachment_image_url( $settings['custom_icon_id'], 'thumbnail' );
			$icon_url = $icon_url ? $icon_url : wp_get_attachment_url( $settings['custom_icon_id'] );
		}
		?>
		<div class="wrap akava-btt-admin" dir="<?php echo esc_attr( is_rtl() ? 'rtl' : 'ltr' ); ?>">
			<h1 class="akava-btt-admin__page-title"><?php esc_html_e( 'AKAVA ScrollTop settings', 'akava-back-to-top' ); ?></h1>

			<?php settings_errors( Config::OPTION ); ?>
			<?php if ( isset( $_GET['akava-btt'] ) && 'reset' === sanitize_key( wp_unslash( $_GET['akava-btt'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings were reset to defaults.', 'akava-back-to-top' ); ?></p></div>
			<?php endif; ?>

			<header class="akava-btt-admin__hero">
				<div>
					<p class="akava-btt-admin__eyebrow">AKAVA ScrollTop</p>
					<p class="akava-btt-admin__hero-title"><?php esc_html_e( 'Back to Top navigation with reading progress', 'akava-back-to-top' ); ?></p>
					<p><?php esc_html_e( 'A fast, accessible scroll-to-top button that remembers the reading place, follows RTL layouts and works around chat buttons, cookie banners and sticky controls.', 'akava-back-to-top' ); ?></p>

					<?php if ( Admin::should_show_review_prompt() ) : ?>
						<section class="akava-btt-review-prompt" aria-labelledby="akava-btt-review-prompt-title">
							<div class="akava-btt-review-prompt__copy">
								<strong id="akava-btt-review-prompt-title"><?php esc_html_e( 'Finding AKAVA ScrollTop useful?', 'akava-back-to-top' ); ?></strong>
								<span><?php esc_html_e( 'A short WordPress.org review helps other site owners find it. No pressure.', 'akava-back-to-top' ); ?></span>
							</div>
							<div class="akava-btt-review-prompt__actions">
								<a class="button button-primary" href="<?php echo esc_url( Config::REVIEW_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'akava-back-to-top' ); ?></a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="akava_btt_review_prompt" />
									<?php wp_nonce_field( 'akava_btt_review_prompt' ); ?>
									<button type="submit" name="choice" value="later" class="akava-btt-review-prompt__link"><?php esc_html_e( 'Maybe later', 'akava-back-to-top' ); ?></button>
									<button type="submit" name="choice" value="dismiss" class="akava-btt-review-prompt__link"><?php esc_html_e( 'Do not show again', 'akava-back-to-top' ); ?></button>
								</form>
							</div>
						</section>
					<?php endif; ?>
				</div>
				<span class="akava-btt-admin__version"><?php echo esc_html( 'v' . AKAVA_BTT_VERSION ); ?></span>
			</header>

			<form id="akava-btt-settings-form" method="post" action="options.php">
				<?php settings_fields( Config::SETTINGS_GROUP ); ?>
				<div class="akava-btt-admin__layout">
					<main class="akava-btt-admin__main">
						<?php $this->render_behaviour_card( $settings ); ?>
						<?php $this->render_position_card( $settings ); ?>
						<?php $this->render_design_card( $settings, $icon_url ); ?>
						<?php $this->render_advanced_card( $settings ); ?>
					</main>

					<aside class="akava-btt-admin__sidebar">
						<section class="akava-btt-card akava-btt-preview-card" aria-labelledby="akava-btt-preview-title">
							<div class="akava-btt-card__heading">
								<div>
									<h2 id="akava-btt-preview-title"><?php esc_html_e( 'Live preview', 'akava-back-to-top' ); ?></h2>
									<p><?php esc_html_e( 'Check every device and both button states before saving.', 'akava-back-to-top' ); ?></p>
								</div>
								<?php $this->render_device_switch( 'preview' ); ?>
								<?php $this->render_preview_state_switch(); ?>
							</div>
							<div id="akava-btt-preview" class="akava-btt-preview" data-device="desktop">
								<div class="akava-btt-preview__page" aria-hidden="true">
									<span class="akava-btt-preview__line akava-btt-preview__line--title"></span>
									<span class="akava-btt-preview__line"></span>
									<span class="akava-btt-preview__line"></span>
									<span class="akava-btt-preview__line akava-btt-preview__line--short"></span>
								</div>
								<div id="akava-btt-preview-button" class="akava-btt-preview-button" data-state="top" aria-hidden="true">
									<span class="akava-btt-preview-button__motion">
										<span class="akava-btt-preview-button__icon akava-btt-preview-button__icon--top"><?php echo Icon::render( $settings['icon_type'], $settings['custom_icon_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built-in SVG or escaped attachment URL. ?></span>
										<span class="akava-btt-preview-button__icon akava-btt-preview-button__icon--return"><?php echo Icon::render_return(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG only. ?></span>
										<?php $this->render_preview_progress(); ?>
									</span>
									<span class="akava-btt-preview-button__tooltip" dir="auto"><?php echo esc_html( $settings['button_label'] ?: __( 'Back to top', 'akava-back-to-top' ) ); ?></span>
									<span class="akava-btt-preview-button__return-cue"><span dir="auto"><?php echo esc_html( $settings['return_label'] ); ?></span></span>
								</div>
							</div>
							<p id="akava-btt-preview-status" class="screen-reader-text" aria-live="polite"></p>
						</section>

						<div class="akava-btt-admin__actions">
							<?php submit_button( __( 'Save settings', 'akava-back-to-top' ), 'primary large', 'submit', false ); ?>
							<button type="submit" class="button button-secondary" form="akava-btt-reset-form"><?php esc_html_e( 'Reset defaults', 'akava-back-to-top' ); ?></button>
						</div>
						<p class="akava-btt-admin__privacy-note"><?php esc_html_e( 'No tracking, cookies, telemetry, external fonts, or automatic third-party requests.', 'akava-back-to-top' ); ?></p>
					</aside>
				</div>
			</form>

			<form id="akava-btt-reset-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="akava_btt_reset_settings" />
				<?php wp_nonce_field( 'akava_btt_reset_settings' ); ?>
			</form>

			<footer class="akava-btt-admin__footer">
				<span><?php esc_html_e( 'Developed by', 'akava-back-to-top' ); ?> <a href="<?php echo esc_url( Config::DEVELOPER_URL ); ?>" target="_blank" rel="noopener noreferrer">AKAVA</a></span>
				<span class="akava-btt-admin__footer-separator" aria-hidden="true">•</span>
				<a href="<?php echo esc_url( Config::DOCUMENTATION_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'akava-back-to-top' ); ?></a>
			</footer>
		</div>
		<?php
	}

	/**
	 * Render behaviour settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_behaviour_card( array $settings ) {
		?>
		<section class="akava-btt-card" aria-labelledby="akava-btt-behaviour-title">
			<div class="akava-btt-card__heading">
				<div><span class="akava-btt-card__step">01</span><h2 id="akava-btt-behaviour-title"><?php esc_html_e( 'Behaviour & ReturnPoint', 'akava-back-to-top' ); ?></h2></div>
				<p><?php esc_html_e( 'Control visibility, scrolling and the optional return-to-reading-place action.', 'akava-back-to-top' ); ?></p>
			</div>
			<div class="akava-btt-fields">
				<?php $this->toggle( 'enabled', __( 'Enable button', 'akava-back-to-top' ), __( 'Render the button on the public site.', 'akava-back-to-top' ), $settings['enabled'] ); ?>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Visibility mode', 'akava-back-to-top' ); ?></span><select name="akava_btt_options[visibility_mode]"><option value="threshold" <?php selected( $settings['visibility_mode'], 'threshold' ); ?>><?php esc_html_e( 'Always after threshold', 'akava-back-to-top' ); ?></option><option value="scroll-up" <?php selected( $settings['visibility_mode'], 'scroll-up' ); ?>><?php esc_html_e( 'Smart: only while scrolling up', 'akava-back-to-top' ); ?></option></select><small><?php esc_html_e( 'ReturnPoint remains available at the top even when scroll-up mode is selected.', 'akava-back-to-top' ); ?></small></label>
				<fieldset class="akava-btt-device-visibility akava-btt-field--wide"><legend><?php esc_html_e( 'Show button on', 'akava-back-to-top' ); ?></legend><div><?php $this->toggle( 'show_desktop', __( 'Desktop', 'akava-back-to-top' ), __( 'Above the tablet breakpoint.', 'akava-back-to-top' ), $settings['show_desktop'] ); ?><?php $this->toggle( 'show_tablet', __( 'Tablet', 'akava-back-to-top' ), __( 'Between the mobile and tablet breakpoints.', 'akava-back-to-top' ), $settings['show_tablet'] ); ?><?php $this->toggle( 'show_mobile', __( 'Mobile', 'akava-back-to-top' ), __( 'At or below the mobile breakpoint.', 'akava-back-to-top' ), $settings['show_mobile'] ); ?></div></fieldset>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Show after', 'akava-back-to-top' ); ?></span><input type="number" name="akava_btt_options[show_threshold]" value="<?php echo esc_attr( $settings['show_threshold'] ); ?>" min="0" max="5000" inputmode="numeric" /><small><?php esc_html_e( 'Pixels scrolled from the top.', 'akava-back-to-top' ); ?></small></label>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Scroll duration', 'akava-back-to-top' ); ?></span><input type="range" class="akava-btt-range" name="akava_btt_options[scroll_duration]" value="<?php echo esc_attr( $settings['scroll_duration'] ); ?>" min="0" max="1500" step="10" data-unit="ms" /><output><?php echo esc_html( $settings['scroll_duration'] . ' ms' ); ?></output></label>
				<?php $this->toggle( 'show_progress', __( 'ContentProgress', 'akava-back-to-top' ), __( 'Measure progress through useful content instead of counting the footer and surrounding interface.', 'akava-back-to-top' ), $settings['show_progress'] ); ?>
				<div class="akava-btt-progress-scope akava-btt-field--wide" data-progress-settings>
					<label class="akava-btt-field"><span><?php esc_html_e( 'Progress source', 'akava-back-to-top' ); ?></span><select name="akava_btt_options[progress_scope]"><option value="auto" <?php selected( $settings['progress_scope'], 'auto' ); ?>><?php esc_html_e( 'Detect main content automatically', 'akava-back-to-top' ); ?></option><option value="page" <?php selected( $settings['progress_scope'], 'page' ); ?>><?php esc_html_e( 'Whole page', 'akava-back-to-top' ); ?></option><option value="custom" <?php selected( $settings['progress_scope'], 'custom' ); ?>><?php esc_html_e( 'Custom content selector', 'akava-back-to-top' ); ?></option></select><small><?php esc_html_e( 'Automatic mode prefers an explicit data-akava-btt-progress-scope element, then chooses the strongest main-content container and falls back safely to the page.', 'akava-back-to-top' ); ?></small></label>
					<label class="akava-btt-field" data-progress-custom <?php if ( 'custom' !== $settings['progress_scope'] ) : ?>hidden<?php endif; ?>><span><?php esc_html_e( 'Content selector', 'akava-back-to-top' ); ?></span><input type="text" name="akava_btt_options[progress_selector]" value="<?php echo esc_attr( $settings['progress_selector'] ); ?>" maxlength="160" spellcheck="false" placeholder="main .entry-content" /><small><?php esc_html_e( 'Use one stable CSS selector. You can also add data-akava-btt-progress-scope directly to the preferred content wrapper.', 'akava-back-to-top' ); ?></small></label>
				</div>
				<?php $this->toggle( 'hide_on_short_pages', __( 'Hide on short pages', 'akava-back-to-top' ), __( 'Do not show a useless button when the page barely scrolls.', 'akava-back-to-top' ), $settings['hide_on_short_pages'] ); ?>

				<div class="akava-btt-feature akava-btt-field--wide" data-return-point-settings>
					<div class="akava-btt-feature__intro">
						<div><strong><?php esc_html_e( 'ReturnPoint', 'akava-back-to-top' ); ?></strong><span><?php esc_html_e( 'One click goes to the top. The next click returns to the exact reading area, even after images change the page height.', 'akava-back-to-top' ); ?></span></div>
						<?php $this->toggle( 'return_point_enabled', __( 'Enable ReturnPoint', 'akava-back-to-top' ), __( 'Stores the point only in memory for the current page view.', 'akava-back-to-top' ), $settings['return_point_enabled'] ); ?>
					</div>
					<label class="akava-btt-field akava-btt-feature__label"><span><?php esc_html_e( 'Return action label', 'akava-back-to-top' ); ?></span><input type="text" dir="auto" name="akava_btt_options[return_label]" value="<?php echo esc_attr( $settings['return_label'] ); ?>" maxlength="64" placeholder="<?php esc_attr_e( 'Write this in the language of your site', 'akava-back-to-top' ); ?>" /><small><?php esc_html_e( 'Required when ReturnPoint is enabled. It becomes the screen-reader label, tooltip and compact two-line cue. The full accessible text is preserved even when the visible cue is clamped.', 'akava-back-to-top' ); ?></small></label>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Render independent responsive position profiles and SmartDock.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_position_card( array $settings ) {
		$devices = array(
			'desktop' => __( 'Desktop', 'akava-back-to-top' ),
			'tablet'  => __( 'Tablet', 'akava-back-to-top' ),
			'mobile'  => __( 'Mobile', 'akava-back-to-top' ),
		);
		?>
		<section class="akava-btt-card" aria-labelledby="akava-btt-position-title">
			<div class="akava-btt-card__heading"><div><span class="akava-btt-card__step">02</span><h2 id="akava-btt-position-title"><?php esc_html_e( 'Responsive position & SmartDock', 'akava-back-to-top' ); ?></h2></div><p><?php esc_html_e( 'Each device range has its own geometry. SmartDock protects the chosen area from other fixed controls.', 'akava-back-to-top' ); ?></p></div>
			<?php $this->render_device_switch( 'settings' ); ?>
			<div class="akava-btt-device-panels">
				<?php foreach ( $devices as $device => $label ) : ?>
					<section class="akava-btt-device-panel" data-device-panel="<?php echo esc_attr( $device ); ?>" <?php if ( 'desktop' !== $device ) : ?>hidden<?php endif; ?> aria-label="<?php echo esc_attr( $label ); ?>">
						<?php $this->render_device_profile( $device, $settings ); ?>
					</section>
				<?php endforeach; ?>
			</div>

			<div class="akava-btt-feature akava-btt-smart-dock">
				<div class="akava-btt-feature__intro">
					<div><strong><?php esc_html_e( 'SmartDock collision protection', 'akava-back-to-top' ); ?></strong><span><?php esc_html_e( 'The button moves above or around visible sticky widgets. It is not hidden merely because JoinChat, Buttonizer, a cookie bar or mobile toolbar exists.', 'akava-back-to-top' ); ?></span></div>
					<?php $this->toggle( 'smart_dock_enabled', __( 'Enable SmartDock', 'akava-back-to-top' ), __( 'Uses cached elements, ResizeObserver and throttled geometry checks.', 'akava-back-to-top' ), $settings['smart_dock_enabled'] ); ?>
				</div>
				<div class="akava-btt-fields akava-btt-smart-dock__fields" data-smart-dock-settings>
					<label class="akava-btt-field"><span><?php esc_html_e( 'Safety gap', 'akava-back-to-top' ); ?></span><input type="range" class="akava-btt-range" name="akava_btt_options[smart_dock_gap]" value="<?php echo esc_attr( $settings['smart_dock_gap'] ); ?>" min="4" max="48" data-unit="px" /><output><?php echo esc_html( $settings['smart_dock_gap'] . ' px' ); ?></output></label>
					<?php $this->toggle( 'smart_dock_opposite_side', __( 'Allow opposite-side fallback', 'akava-back-to-top' ), __( 'Used only when the configured side has no usable free space.', 'akava-back-to-top' ), $settings['smart_dock_opposite_side'] ); ?>
					<label class="akava-btt-field akava-btt-field--wide"><span><?php esc_html_e( 'Additional elements to avoid', 'akava-back-to-top' ); ?></span><textarea name="akava_btt_options[smart_dock_selectors]" rows="5" spellcheck="false" placeholder=".mobile-sticky-bar&#10;#support-widget&#10;[data-floating-control]"><?php echo esc_textarea( $settings['smart_dock_selectors'] ); ?></textarea><small><?php esc_html_e( 'One CSS selector per line. Add .akava-btt-avoid directly to a custom element, or .akava-btt-ignore to exclude a matched wrapper. Full-screen modal dialogs suspend background navigation because their focus context must remain isolated.', 'akava-back-to-top' ); ?></small></label>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Render one responsive profile.
	 *
	 * @param string $device Device key.
	 * @param array  $settings Settings.
	 * @return void
	 */
	private function render_device_profile( $device, array $settings ) {
		$positions = array(
			'top-start'    => __( 'Top start', 'akava-back-to-top' ),
			'top-end'      => __( 'Top end', 'akava-back-to-top' ),
			'bottom-start' => __( 'Bottom start', 'akava-back-to-top' ),
			'bottom-end'   => __( 'Bottom end', 'akava-back-to-top' ),
		);
		$name = 'akava_btt_options[' . $device . '_position]';
		?>
		<fieldset class="akava-btt-position-grid"><legend class="screen-reader-text"><?php esc_html_e( 'Button position', 'akava-back-to-top' ); ?></legend>
			<?php foreach ( $positions as $value => $label ) : ?>
				<label class="akava-btt-position" data-position-option="<?php echo esc_attr( $value ); ?>"><input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings[ $device . '_position' ], $value ); ?> /><span class="akava-btt-position__map"><i></i></span><strong><?php echo esc_html( $label ); ?></strong></label>
			<?php endforeach; ?>
		</fieldset>
		<div class="akava-btt-fields akava-btt-fields--profile">
			<label class="akava-btt-field"><span><?php esc_html_e( 'Inline offset', 'akava-back-to-top' ); ?></span><input type="number" name="akava_btt_options[<?php echo esc_attr( $device ); ?>_offset_inline]" value="<?php echo esc_attr( $settings[ $device . '_offset_inline' ] ); ?>" min="0" max="240" /><small><?php esc_html_e( 'Distance from the logical start or end edge.', 'akava-back-to-top' ); ?></small></label>
			<label class="akava-btt-field"><span><?php esc_html_e( 'Block offset', 'akava-back-to-top' ); ?></span><input type="number" name="akava_btt_options[<?php echo esc_attr( $device ); ?>_offset_block]" value="<?php echo esc_attr( $settings[ $device . '_offset_block' ] ); ?>" min="0" max="240" /><small><?php esc_html_e( 'Distance from the top or bottom edge.', 'akava-back-to-top' ); ?></small></label>
			<label class="akava-btt-field"><span><?php esc_html_e( 'Button size', 'akava-back-to-top' ); ?></span><input type="range" class="akava-btt-range" name="akava_btt_options[<?php echo esc_attr( $device ); ?>_button_size]" value="<?php echo esc_attr( $settings[ $device . '_button_size' ] ); ?>" min="44" max="96" data-unit="px" /><output><?php echo esc_html( $settings[ $device . '_button_size' ] . ' px' ); ?></output></label>
			<label class="akava-btt-field"><span><?php esc_html_e( 'Icon size', 'akava-back-to-top' ); ?></span><input type="range" class="akava-btt-range" name="akava_btt_options[<?php echo esc_attr( $device ); ?>_icon_size]" value="<?php echo esc_attr( $settings[ $device . '_icon_size' ] ); ?>" min="14" max="44" data-unit="px" /><output><?php echo esc_html( $settings[ $device . '_icon_size' ] . ' px' ); ?></output></label>
		</div>
		<?php
	}

	/**
	 * Render design settings.
	 *
	 * @param array        $settings Settings.
	 * @param string|false $icon_url Icon URL.
	 * @return void
	 */
	private function render_design_card( array $settings, $icon_url ) {
		?>
		<section class="akava-btt-card" aria-labelledby="akava-btt-design-title">
			<div class="akava-btt-card__heading"><div><span class="akava-btt-card__step">03</span><h2 id="akava-btt-design-title"><?php esc_html_e( 'Design & icons', 'akava-back-to-top' ); ?></h2></div><p><?php esc_html_e( 'Ten bundled icons, a separate ReturnPoint symbol, shape-aware progress and no icon library.', 'akava-back-to-top' ); ?></p></div>
			<div class="akava-btt-fields">
				<label class="akava-btt-field"><span><?php esc_html_e( 'Style', 'akava-back-to-top' ); ?></span><select name="akava_btt_options[button_style]"><option value="gradient" <?php selected( $settings['button_style'], 'gradient' ); ?>><?php esc_html_e( 'Gradient', 'akava-back-to-top' ); ?></option><option value="solid" <?php selected( $settings['button_style'], 'solid' ); ?>><?php esc_html_e( 'Solid', 'akava-back-to-top' ); ?></option><option value="glass" <?php selected( $settings['button_style'], 'glass' ); ?>><?php esc_html_e( 'Glass', 'akava-back-to-top' ); ?></option><option value="outline" <?php selected( $settings['button_style'], 'outline' ); ?>><?php esc_html_e( 'Outline', 'akava-back-to-top' ); ?></option></select></label>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Shape', 'akava-back-to-top' ); ?></span><select name="akava_btt_options[button_shape]"><option value="circle" <?php selected( $settings['button_shape'], 'circle' ); ?>><?php esc_html_e( 'Circle', 'akava-back-to-top' ); ?></option><option value="square" <?php selected( $settings['button_shape'], 'square' ); ?>><?php esc_html_e( 'Square', 'akava-back-to-top' ); ?></option><option value="rounded" <?php selected( $settings['button_shape'], 'rounded' ); ?>><?php esc_html_e( 'Rounded square', 'akava-back-to-top' ); ?></option></select></label>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Colour source', 'akava-back-to-top' ); ?></span><select name="akava_btt_options[color_source]" id="akava-btt-color-source"><option value="custom" <?php selected( $settings['color_source'], 'custom' ); ?>><?php esc_html_e( 'Custom colours', 'akava-back-to-top' ); ?></option><option value="theme" <?php selected( $settings['color_source'], 'theme' ); ?>><?php esc_html_e( 'WordPress / Elementor global colours', 'akava-back-to-top' ); ?></option></select><small><?php esc_html_e( 'Theme mode follows common WordPress preset and Elementor global colour variables.', 'akava-back-to-top' ); ?></small></label>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Button label', 'akava-back-to-top' ); ?></span><input type="text" dir="auto" name="akava_btt_options[button_label]" value="<?php echo esc_attr( $settings['button_label'] ); ?>" maxlength="80" placeholder="<?php esc_attr_e( 'Back to top', 'akava-back-to-top' ); ?>" /><small><?php esc_html_e( 'Used by screen readers and the optional tooltip.', 'akava-back-to-top' ); ?></small></label>

				<fieldset class="akava-btt-icon-grid akava-btt-field--wide"><legend><?php esc_html_e( 'Icon', 'akava-back-to-top' ); ?></legend>
					<?php foreach ( Icon::choices() as $value => $label ) : ?>
						<label class="akava-btt-icon-choice"><input type="radio" name="akava_btt_options[icon_type]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['icon_type'], $value ); ?> /><span class="akava-btt-icon-choice__icon"><?php echo Icon::render( $value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG only. ?></span><strong><?php echo esc_html( $label ); ?></strong></label>
					<?php endforeach; ?>
					<label class="akava-btt-icon-choice"><input type="radio" name="akava_btt_options[icon_type]" value="custom" <?php checked( $settings['icon_type'], 'custom' ); ?> /><span class="akava-btt-icon-choice__icon"><?php if ( $icon_url ) : ?><img src="<?php echo esc_url( $icon_url ); ?>" alt="" /><?php else : ?><span aria-hidden="true">+</span><?php endif; ?></span><strong><?php esc_html_e( 'Custom', 'akava-back-to-top' ); ?></strong></label>
				</fieldset>

				<div class="akava-btt-field akava-btt-field--wide" id="akava-btt-custom-icon-field" <?php if ( 'custom' !== $settings['icon_type'] ) : ?>hidden<?php endif; ?>><span><?php esc_html_e( 'Custom image', 'akava-back-to-top' ); ?></span><div class="akava-btt-media"><input type="hidden" id="akava-btt-custom-icon-id" name="akava_btt_options[custom_icon_id]" value="<?php echo esc_attr( $settings['custom_icon_id'] ); ?>" /><span id="akava-btt-custom-icon-preview" class="akava-btt-media__preview"><?php if ( $icon_url ) : ?><img src="<?php echo esc_url( $icon_url ); ?>" alt="" /><?php endif; ?></span><button type="button" class="button" id="akava-btt-choose-icon"><?php esc_html_e( 'Choose image', 'akava-back-to-top' ); ?></button><button type="button" class="button-link-delete" id="akava-btt-remove-icon" <?php if ( ! $icon_url ) : ?>hidden<?php endif; ?>><?php esc_html_e( 'Remove', 'akava-back-to-top' ); ?></button></div><small><?php esc_html_e( 'Uses image types already allowed by your WordPress media library, including SVG when SVG upload support is enabled.', 'akava-back-to-top' ); ?></small></div>
				<div class="akava-btt-colors" data-custom-colours <?php if ( 'theme' === $settings['color_source'] ) : ?>hidden<?php endif; ?>>
					<?php $this->color( 'bg_color_start', __( 'Primary colour', 'akava-back-to-top' ), $settings['bg_color_start'] ); ?>
					<?php $this->color( 'bg_color_end', __( 'Gradient colour', 'akava-back-to-top' ), $settings['bg_color_end'] ); ?>
					<?php $this->color( 'icon_color', __( 'Icon colour', 'akava-back-to-top' ), $settings['icon_color'] ); ?>
					<?php $this->color( 'progress_color', __( 'Progress colour', 'akava-back-to-top' ), $settings['progress_color'] ); ?>
					<?php $this->color( 'border_color', __( 'Border colour', 'akava-back-to-top' ), $settings['border_color'] ); ?>
				</div>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Border width', 'akava-back-to-top' ); ?></span><input type="range" class="akava-btt-range" name="akava_btt_options[border_width]" value="<?php echo esc_attr( $settings['border_width'] ); ?>" min="0" max="8" data-unit="px" /><output><?php echo esc_html( $settings['border_width'] . ' px' ); ?></output></label>
				<?php $this->toggle( 'shadow_enabled', __( 'Soft shadow', 'akava-back-to-top' ), __( 'Adds depth without loading another visual asset.', 'akava-back-to-top' ), $settings['shadow_enabled'] ); ?>
				<?php $this->toggle( 'hover_animation', __( 'Hover lift', 'akava-back-to-top' ), __( 'Moves the complete visual unit, including the progress outline.', 'akava-back-to-top' ), $settings['hover_animation'] ); ?>
				<?php $this->toggle( 'show_tooltip', __( 'Visible tooltip', 'akava-back-to-top' ), __( 'Shows the current accessible action on hover and keyboard focus.', 'akava-back-to-top' ), $settings['show_tooltip'] ); ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Render advanced settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function render_advanced_card( array $settings ) {
		?>
		<section class="akava-btt-card" aria-labelledby="akava-btt-advanced-title">
			<div class="akava-btt-card__heading"><div><span class="akava-btt-card__step">04</span><h2 id="akava-btt-advanced-title"><?php esc_html_e( 'Advanced', 'akava-back-to-top' ); ?></h2></div><p><?php esc_html_e( 'Breakpoints define the three independent responsive profiles.', 'akava-back-to-top' ); ?></p></div>
			<div class="akava-btt-fields akava-btt-fields--compact">
				<label class="akava-btt-field"><span><?php esc_html_e( 'Mobile breakpoint', 'akava-back-to-top' ); ?></span><input type="number" name="akava_btt_options[mobile_breakpoint]" value="<?php echo esc_attr( $settings['mobile_breakpoint'] ); ?>" min="320" max="1024" /><small><?php esc_html_e( 'Mobile applies at or below this width.', 'akava-back-to-top' ); ?></small></label>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Tablet breakpoint', 'akava-back-to-top' ); ?></span><input type="number" name="akava_btt_options[tablet_breakpoint]" value="<?php echo esc_attr( $settings['tablet_breakpoint'] ); ?>" min="600" max="1600" /><small><?php esc_html_e( 'Desktop starts above this width.', 'akava-back-to-top' ); ?></small></label>
				<label class="akava-btt-field"><span><?php esc_html_e( 'Z-index', 'akava-back-to-top' ); ?></span><input type="number" name="akava_btt_options[z_index]" value="<?php echo esc_attr( $settings['z_index'] ); ?>" min="1" max="2147483000" /><small><?php esc_html_e( 'SmartDock solves geometry; z-index controls only stacking order.', 'akava-back-to-top' ); ?></small></label>
				<?php $this->toggle( 'delete_on_uninstall', __( 'Delete settings on uninstall', 'akava-back-to-top' ), __( 'Off by default, so an accidental removal does not erase your setup.', 'akava-back-to-top' ), $settings['delete_on_uninstall'] ); ?>
			</div>
			<div class="akava-btt-hooks"><strong><?php esc_html_e( 'Developer filters', 'akava-back-to-top' ); ?></strong><code>akava_btt_enabled</code><code>akava_btt_options</code><code>akava_btt_allow_image_attachment</code><code>akava_btt_avoid_selectors</code></div>
			<details class="akava-btt-developer-reference">
				<summary><?php esc_html_e( 'Developer reference', 'akava-back-to-top' ); ?></summary>
				<div>
					<p><?php esc_html_e( 'Use .akava-btt-avoid on a floating control that SmartDock must avoid, .akava-btt-ignore on a matched wrapper that should be ignored, data-akava-btt-progress-scope on the preferred reading container, and data-akava-btt-focus-target on the element that should receive focus after keyboard navigation to the top.', 'akava-back-to-top' ); ?></p>
					<dl>
						<dt><code>akava_btt_enabled</code></dt><dd><?php esc_html_e( 'Conditionally render the button for the current request.', 'akava-back-to-top' ); ?></dd>
						<dt><code>akava_btt_options</code></dt><dd><?php esc_html_e( 'Adjust normalized runtime settings without changing the saved option.', 'akava-back-to-top' ); ?></dd>
						<dt><code>akava_btt_allow_image_attachment</code></dt><dd><?php esc_html_e( 'Allow or reject an existing Media Library image as the custom icon.', 'akava-back-to-top' ); ?></dd>
						<dt><code>akava_btt_avoid_selectors</code></dt><dd><?php esc_html_e( 'Extend or reduce the selectors used by SmartDock collision detection.', 'akava-back-to-top' ); ?></dd>
					</dl>
					<p><a href="<?php echo esc_url( Config::DOCUMENTATION_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open full documentation', 'akava-back-to-top' ); ?></a></p>
				</div>
			</details>
		</section>
		<?php
	}

	/**
	 * Render synchronized device controls.
	 *
	 * @param string $context Unique context.
	 * @return void
	 */
	private function render_device_switch( $context ) {
		$devices = array(
			'desktop' => __( 'Desktop', 'akava-back-to-top' ),
			'tablet'  => __( 'Tablet', 'akava-back-to-top' ),
			'mobile'  => __( 'Mobile', 'akava-back-to-top' ),
		);
		?>
		<div class="akava-btt-device-switch" role="group" aria-label="<?php esc_attr_e( 'Device profile', 'akava-back-to-top' ); ?>" data-device-switch-group="<?php echo esc_attr( $context ); ?>">
			<?php foreach ( $devices as $device => $label ) : ?>
				<?php
				$is_active   = 'desktop' === $device;
				$button_class = 'akava-btt-device-switch__button' . ( $is_active ? ' is-active' : '' );
				?>
				<button type="button" class="<?php echo esc_attr( $button_class ); ?>" data-akava-device="<?php echo esc_attr( $device ); ?>" aria-pressed="<?php echo esc_attr( $is_active ? 'true' : 'false' ); ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render preview state controls.
	 *
	 * @return void
	 */
	private function render_preview_state_switch() {
		?>
		<div class="akava-btt-state-switch" role="group" aria-label="<?php esc_attr_e( 'Preview action', 'akava-back-to-top' ); ?>">
			<button type="button" class="akava-btt-state-switch__button is-active" data-akava-preview-state="top" aria-pressed="true"><?php esc_html_e( 'To top', 'akava-back-to-top' ); ?></button>
			<button type="button" class="akava-btt-state-switch__button" data-akava-preview-state="return" aria-pressed="false"><?php esc_html_e( 'ReturnPoint', 'akava-back-to-top' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Render shape-aware preview progress.
	 *
	 * @return void
	 */
	private function render_preview_progress() {
		?>
		<svg class="akava-btt-preview-button__progress color" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" focusable="false">
			<g class="akava-btt-preview-button__progress-shape akava-btt-preview-button__progress-shape--circle">
				<circle class="akava-btt-preview-button__progress-track" cx="24" cy="24" r="20" />
				<circle class="akava-btt-preview-button__progress-value" cx="24" cy="24" r="20" />
			</g>
			<g class="akava-btt-preview-button__progress-shape akava-btt-preview-button__progress-shape--rounded">
				<path class="akava-btt-preview-button__progress-track" d="M44 24 V34 A10 10 0 0 1 34 44 H14 A10 10 0 0 1 4 34 V14 A10 10 0 0 1 14 4 H34 A10 10 0 0 1 44 14 V24 Z" />
				<path class="akava-btt-preview-button__progress-value" d="M44 24 V34 A10 10 0 0 1 34 44 H14 A10 10 0 0 1 4 34 V14 A10 10 0 0 1 14 4 H34 A10 10 0 0 1 44 14 V24 Z" />
			</g>
			<g class="akava-btt-preview-button__progress-shape akava-btt-preview-button__progress-shape--square">
				<path class="akava-btt-preview-button__progress-track" d="M44 24 V41 A3 3 0 0 1 41 44 H7 A3 3 0 0 1 4 41 V7 A3 3 0 0 1 7 4 H41 A3 3 0 0 1 44 7 V24 Z" />
				<path class="akava-btt-preview-button__progress-value" d="M44 24 V41 A3 3 0 0 1 41 44 H7 A3 3 0 0 1 4 41 V7 A3 3 0 0 1 7 4 H41 A3 3 0 0 1 44 7 V24 Z" />
			</g>
		</svg>
		<?php
	}

	/**
	 * Render a labelled toggle.
	 *
	 * @param string $key Key.
	 * @param string $label Label.
	 * @param string $description Description.
	 * @param bool   $checked Checked.
	 * @return void
	 */
	private function toggle( $key, $label, $description, $checked ) {
		?>
		<label class="akava-btt-toggle"><span><strong><?php echo esc_html( $label ); ?></strong><small><?php echo esc_html( $description ); ?></small></span><input type="checkbox" name="akava_btt_options[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?> /><i aria-hidden="true"></i></label>
		<?php
	}

	/**
	 * Render a colour control.
	 *
	 * @param string $key Key.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return void
	 */
	private function color( $key, $label, $value ) {
		?>
		<label class="akava-btt-color"><span><?php echo esc_html( $label ); ?></span><input type="color" name="akava_btt_options[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" /></label>
		<?php
	}
}
