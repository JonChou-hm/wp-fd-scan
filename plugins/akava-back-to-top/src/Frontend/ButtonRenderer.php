<?php
/**
 * Front-end assets, rendering and request-level visibility rules.
 *
 * @package AkavaBackToTop
 */

namespace Akava\BackToTop\Frontend;

use Akava\BackToTop\Config;

defined( 'ABSPATH' ) || exit;

final class ButtonRenderer {

	/** @var bool|null */
	private $render_decision = null;

	const STYLE_HANDLE  = 'akava-btt-front';
	const SCRIPT_HANDLE = 'akava-btt-front';

	/**
	 * Register hooks once.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render' ), 90 );
	}

	/**
	 * Whether this request should contain the button.
	 *
	 * @return bool
	 */
	public function should_render() {
		if ( null !== $this->render_decision ) {
			return $this->render_decision;
		}

		$settings = Config::all();
		$enabled  = ! empty( $settings['enabled'] ) && (
			! empty( $settings['show_desktop'] ) ||
			! empty( $settings['show_tablet'] ) ||
			! empty( $settings['show_mobile'] )
		);

		/**
		 * Filter whether the button is rendered for the current request.
		 *
		 * @param bool  $enabled Current decision.
		 * @param array $settings Runtime settings.
		 */
		$this->render_decision = (bool) apply_filters( 'akava_btt_enabled', $enabled, $settings );
		return $this->render_decision;
	}

	/**
	 * Load small local assets only when the feature is enabled.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->should_render() ) {
			return;
		}

		$settings = Config::all();

		wp_enqueue_style(
			self::STYLE_HANDLE,
			AKAVA_BTT_URL . 'assets/css/front.css',
			array(),
			AKAVA_BTT_VERSION
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			AKAVA_BTT_URL . 'assets/js/front.js',
			array(),
			AKAVA_BTT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_add_inline_style( self::STYLE_HANDLE, $this->responsive_css( $settings ) );
		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.AkavaBttFront=' . wp_json_encode(
				array(
					'avoidSelectors' => $this->avoid_selectors( $settings ),
					'modalSelectors' => $this->modal_selectors(),
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Render the button with isolated attributes and custom properties.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! $this->should_render() ) {
			return;
		}

		$settings       = Config::all();
		$top_label      = '' !== $settings['button_label'] ? $settings['button_label'] : __( 'Back to top', 'akava-back-to-top' );
		$return_enabled = ! empty( $settings['return_point_enabled'] ) && '' !== $settings['return_label'];
		$return_label   = $return_enabled ? $settings['return_label'] : '';
		$preview        = $this->is_elementor_preview();
		$style          = $this->style_attribute( $settings );
		$classes        = 'akava-btt';
		$classes       .= $preview ? ' akava-btt--preview akava-btt--ready akava-btt--visible' : '';
		?>
		<button
			type="button"
			id="akava-btt-button"
			class="<?php echo esc_attr( $classes ); ?>"
			style="<?php echo esc_attr( $style ); ?>"
			data-position-desktop="<?php echo esc_attr( $settings['desktop_position'] ); ?>"
			data-position-tablet="<?php echo esc_attr( $settings['tablet_position'] ); ?>"
			data-position-mobile="<?php echo esc_attr( $settings['mobile_position'] ); ?>"
			data-mobile-breakpoint="<?php echo esc_attr( (string) $settings['mobile_breakpoint'] ); ?>"
			data-tablet-breakpoint="<?php echo esc_attr( (string) $settings['tablet_breakpoint'] ); ?>"
			data-style="<?php echo esc_attr( $settings['button_style'] ); ?>"
			data-shape="<?php echo esc_attr( $settings['button_shape'] ); ?>"
			data-threshold="<?php echo esc_attr( (string) $settings['show_threshold'] ); ?>"
			data-duration="<?php echo esc_attr( (string) $settings['scroll_duration'] ); ?>"
			data-visibility="<?php echo esc_attr( $settings['visibility_mode'] ); ?>"
			data-progress="<?php echo esc_attr( $settings['show_progress'] ? '1' : '0' ); ?>"
			data-progress-scope="<?php echo esc_attr( $settings['progress_scope'] ); ?>"
			data-progress-selector="<?php echo esc_attr( $settings['progress_selector'] ); ?>"
			data-hide-short="<?php echo esc_attr( $settings['hide_on_short_pages'] ? '1' : '0' ); ?>"
			data-return-enabled="<?php echo esc_attr( $return_enabled ? '1' : '0' ); ?>"
			data-return-label="<?php echo esc_attr( $return_label ); ?>"
			data-smart-dock="<?php echo esc_attr( $settings['smart_dock_enabled'] ? '1' : '0' ); ?>"
			data-dock-gap="<?php echo esc_attr( (string) $settings['smart_dock_gap'] ); ?>"
			data-dock-opposite="<?php echo esc_attr( $settings['smart_dock_opposite_side'] ? '1' : '0' ); ?>"
			data-preview="<?php echo esc_attr( $preview ? '1' : '0' ); ?>"
			data-state="top"
			aria-label="<?php echo esc_attr( $top_label ); ?>"
			aria-hidden="true"
			tabindex="-1"
		>
			<span class="akava-btt__motion" aria-hidden="true">
				<span class="akava-btt__surface"></span>
				<span class="akava-btt__icon akava-btt__icon--top">
					<?php echo Icon::render( $settings['icon_type'], $settings['custom_icon_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built-in SVG or escaped attachment URL. ?>
				</span>
				<?php if ( $return_enabled ) : ?>
					<span class="akava-btt__icon akava-btt__icon--return">
						<?php echo Icon::render_return(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG only. ?>
					</span>
				<?php endif; ?>
				<?php if ( $settings['show_progress'] ) : ?>
					<?php $this->render_progress(); ?>
				<?php endif; ?>
			</span>
			<?php if ( $settings['show_tooltip'] ) : ?>
				<span class="akava-btt__tooltip" aria-hidden="true" dir="auto"><?php echo esc_html( $top_label ); ?></span>
			<?php endif; ?>
			<?php if ( $return_enabled ) : ?>
				<span class="akava-btt__return-cue" aria-hidden="true"><span dir="auto"><?php echo esc_html( $return_label ); ?></span></span>
			<?php endif; ?>
			<span class="akava-btt__status" aria-live="polite" aria-atomic="true"></span>
		</button>
		<?php
	}

	/**
	 * Render shape-aware progress paths with a normalized path length.
	 *
	 * @return void
	 */
	private function render_progress() {
		?>
		<svg class="akava-btt__progress color" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
			<g class="akava-btt__progress-shape akava-btt__progress-shape--circle">
				<circle class="akava-btt__progress-track" cx="24" cy="24" r="20" />
				<circle class="akava-btt__progress-value" cx="24" cy="24" r="20" />
			</g>
			<g class="akava-btt__progress-shape akava-btt__progress-shape--rounded">
				<path class="akava-btt__progress-track" d="M44 24 V34 A10 10 0 0 1 34 44 H14 A10 10 0 0 1 4 34 V14 A10 10 0 0 1 14 4 H34 A10 10 0 0 1 44 14 V24 Z" />
				<path class="akava-btt__progress-value" d="M44 24 V34 A10 10 0 0 1 34 44 H14 A10 10 0 0 1 4 34 V14 A10 10 0 0 1 14 4 H34 A10 10 0 0 1 44 14 V24 Z" />
			</g>
			<g class="akava-btt__progress-shape akava-btt__progress-shape--square">
				<path class="akava-btt__progress-track" d="M44 24 V41 A3 3 0 0 1 41 44 H7 A3 3 0 0 1 4 41 V7 A3 3 0 0 1 7 4 H41 A3 3 0 0 1 44 7 V24 Z" />
				<path class="akava-btt__progress-value" d="M44 24 V41 A3 3 0 0 1 41 44 H7 A3 3 0 0 1 4 41 V7 A3 3 0 0 1 7 4 H41 A3 3 0 0 1 44 7 V24 Z" />
			</g>
		</svg>
		<?php
	}

	/**
	 * Build safe custom properties from sanitized settings.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private function style_attribute( array $settings ) {
		if ( 'theme' === $settings['color_source'] ) {
			$background_start = 'var(--wp--preset--color--primary, var(--e-global-color-primary, #2563eb))';
			$background_end   = 'var(--wp--preset--color--secondary, var(--e-global-color-secondary, #1d4ed8))';
			$icon             = 'var(--wp--preset--color--base, #ffffff)';
			$progress         = 'var(--wp--preset--color--accent, var(--e-global-color-accent, #93c5fd))';
		} else {
			$background_start = $settings['bg_color_start'];
			$background_end   = $settings['bg_color_end'];
			$icon             = $settings['icon_color'];
			$progress         = $settings['progress_color'];
		}

		$properties = array(
			'--akava-btt-z-index:' . (int) $settings['z_index'],
			'--akava-btt-bg-start:' . $background_start,
			'--akava-btt-bg-end:' . $background_end,
			'--akava-btt-icon:' . $icon,
			'--akava-btt-progress:' . $progress,
			'--akava-btt-border:' . $settings['border_color'],
			'--akava-btt-border-width:' . (int) $settings['border_width'] . 'px',
			'--akava-btt-shadow:' . ( $settings['shadow_enabled'] ? '1' : '0' ),
			'--akava-btt-hover:' . ( $settings['hover_animation'] ? '1' : '0' ),
		);

		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
			$properties[] = '--akava-btt-' . $device . '-size:' . (int) $settings[ $device . '_button_size' ] . 'px';
			$properties[] = '--akava-btt-' . $device . '-icon-size:' . (int) $settings[ $device . '_icon_size' ] . 'px';
			$properties[] = '--akava-btt-' . $device . '-offset-inline:' . (int) $settings[ $device . '_offset_inline' ] . 'px';
			$properties[] = '--akava-btt-' . $device . '-offset-block:' . (int) $settings[ $device . '_offset_block' ] . 'px';
		}

		return implode( ';', $properties ) . ';';
	}

	/**
	 * Generate mutually exclusive desktop, tablet and mobile layout rules.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private function responsive_css( array $settings ) {
		$mobile = (int) $settings['mobile_breakpoint'];
		$tablet = (int) $settings['tablet_breakpoint'];

		$profiles = array(
			'desktop' => array(
				'query' => '@media (min-width:' . ( $tablet + 1 ) . 'px)',
				'show'  => ! empty( $settings['show_desktop'] ),
			),
			'tablet' => array(
				'query' => '@media (min-width:' . ( $mobile + 1 ) . 'px) and (max-width:' . $tablet . 'px)',
				'show'  => ! empty( $settings['show_tablet'] ),
			),
			'mobile' => array(
				'query' => '@media (max-width:' . $mobile . 'px)',
				'show'  => ! empty( $settings['show_mobile'] ),
			),
		);

		$css = '';
		foreach ( $profiles as $device => $profile ) {
			$position = $settings[ $device . '_position' ];
			$css     .= $profile['query'] . '{';
			$css     .= '.akava-btt{';
			$css     .= 'inline-size:var(--akava-btt-' . $device . '-size);';
			$css     .= 'block-size:var(--akava-btt-' . $device . '-size);';
			$css     .= '--akava-btt-current-size:var(--akava-btt-' . $device . '-size);';
			$css     .= '--akava-btt-current-icon-size:var(--akava-btt-' . $device . '-icon-size);';
			$css     .= 'inset-block-start:auto;inset-block-end:auto;inset-inline-start:auto;inset-inline-end:auto;';
			if ( ! $profile['show'] ) {
				$css .= 'display:none;';
			}
			$css .= $this->position_declarations( $position, $device );
			$css .= '}';
			$css .= '.akava-btt__tooltip{inset-block-start:auto;inset-block-end:auto;inset-inline-start:auto;inset-inline-end:auto;';
			$css .= $this->tooltip_declarations( $position );
			$css .= '}';
			$css .= '.akava-btt__return-cue{inset-block-start:50%;inset-block-end:auto;inset-inline-start:auto;inset-inline-end:auto;';
			$css .= $this->return_cue_declarations( $position );
			$css .= '}';
			$css .= '}';
		}

		return $css;
	}

	/**
	 * Build logical inset declarations for one device profile.
	 *
	 * @param string $position Position.
	 * @param string $device Device key.
	 * @return string
	 */
	private function position_declarations( $position, $device ) {
		$block_var  = 'var(--akava-btt-' . $device . '-offset-block)';
		$inline_var = 'var(--akava-btt-' . $device . '-offset-inline)';
		$parts      = explode( '-', $position );
		$vertical   = isset( $parts[0] ) ? $parts[0] : 'bottom';
		$side       = isset( $parts[1] ) ? $parts[1] : 'end';
		$css        = '';

		if ( 'top' === $vertical ) {
			$css .= 'inset-block-start:calc(max(' . $block_var . ',env(safe-area-inset-top)) + var(--akava-btt-admin-bar-offset,0px));';
		} else {
			$css .= 'inset-block-end:max(' . $block_var . ',env(safe-area-inset-bottom));';
		}

		if ( 'start' === $side ) {
			$css .= 'inset-inline-start:max(' . $inline_var . ',var(--akava-btt-safe-start));';
		} else {
			$css .= 'inset-inline-end:max(' . $inline_var . ',var(--akava-btt-safe-end));';
		}

		return $css;
	}

	/**
	 * Keep the tooltip inside the nearest logical corner.
	 *
	 * @param string $position Position.
	 * @return string
	 */
	private function tooltip_declarations( $position ) {
		$parts    = explode( '-', $position );
		$vertical = isset( $parts[0] ) ? $parts[0] : 'bottom';
		$side     = isset( $parts[1] ) ? $parts[1] : 'end';
		$css      = 'top' === $vertical ? 'inset-block-start:calc(100% + 10px);' : 'inset-block-end:calc(100% + 10px);';
		$css     .= 'start' === $side ? 'inset-inline-start:0;' : 'inset-inline-end:0;';
		return $css;
	}

	/**
	 * Place the ReturnPoint cue toward the page interior.
	 *
	 * @param string $position Position.
	 * @return string
	 */
	private function return_cue_declarations( $position ) {
		$parts = explode( '-', $position );
		$side  = isset( $parts[1] ) ? $parts[1] : 'end';
		return 'start' === $side ? 'inset-inline-start:calc(100% + 10px);' : 'inset-inline-end:calc(100% + 10px);';
	}

	/**
	 * Conservative built-in collision targets plus administrator selectors.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private function avoid_selectors( array $settings ) {
		$selectors = array(
			'.akava-btt-avoid',
			'[data-akava-btt-avoid]',
			'.joinchat',
			'#joinchat',
			'.buttonizer',
			'#buttonizer',
			'[id^="buttonizer-"]',
			'.buttonizer-button',
			'.buttonizer-group',
			'.buttonizer-container',
			'.ht-ctc',
			'.qlwapp',
			'.chaty-widget',
			'#tidio-chat',
			'.crisp-client',
			'.intercom-lightweight-app',
			'#intercom-container',
			'.fb_dialog',
			'.getbutton',
			'.get-button',
			'.call-now-button',
			'.floating-wpp',
			'.wa__btn_popup',
			'.tawk-min-container',
			'.woot-widget-holder',
			'.pojo-a11y-toolbar-toggle',
			'.cky-consent-container',
			'.cky-btn-revisit-wrapper',
			'#cookie-notice',
			'.cmplz-cookiebanner',
			'.wpfront-notification-bar',
			'.grecaptcha-badge',
		);

		$custom = array_filter( array_map( 'trim', explode( "\n", (string) $settings['smart_dock_selectors'] ) ) );
		$selectors = array_merge( $selectors, $custom );

		/**
		 * Filter SmartDock collision selectors.
		 *
		 * @param array $selectors CSS selectors.
		 * @param array $settings Runtime settings.
		 */
		$selectors = apply_filters( 'akava_btt_avoid_selectors', $selectors, $settings );
		$selectors = is_array( $selectors ) ? $selectors : array();
		$selectors = array_filter(
			array_map(
				static function ( $selector ) {
					return is_scalar( $selector ) ? trim( (string) $selector ) : '';
				},
				$selectors
			)
		);

		return array_values( array_unique( array_slice( $selectors, 0, 48 ) ) );
	}

	/**
	 * Visible modal surfaces suspend background navigation for accessibility.
	 *
	 * @return array
	 */
	private function modal_selectors() {
		return array(
			'dialog[open]',
			'[role="dialog"][aria-modal="true"]',
			'.elementor-popup-modal',
			'.pum-overlay.pum-active',
			'.mfp-wrap',
			'.fancybox__container',
			'.fancybox-container',
			'.tingle-modal--visible',
		);
	}

	/**
	 * Detect Elementor preview without assuming Elementor is installed.
	 *
	 * @return bool
	 */
	private function is_elementor_preview() {
		if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
			return false;
		}

		try {
			$plugin = \Elementor\Plugin::$instance;
			return isset( $plugin->preview ) && method_exists( $plugin->preview, 'is_preview_mode' ) && $plugin->preview->is_preview_mode();
		} catch ( \Throwable $exception ) {
			return false;
		}
	}
}
