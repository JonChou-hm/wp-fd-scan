<?php
namespace Xtra\Addons\Extensions;

use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Xtra Glass Effect — frosted / crystal / liquid / neon / dark glass for EVERY widget and container.
 *
 * Adds an "Xtra Glass" section to the Advanced tab. A preset provides a complete, good-looking base; every
 * control below it is an optional override. All values are CSS custom properties written by Elementor
 * `selectors` (so the editor preview updates live) and consumed by assets/src/extensions/glass-effect/index.scss.
 *
 * The "Liquid" preset adds an SVG displacement-map refraction (Chromium only, feature-detected by the frontend
 * script); the filter markup is printed once per page, and only on pages that use the preset.
 */
final class Glass_Effect extends Extension_Base {

	/** Printed in the footer once, only when a liquid preset is on the page (or in the editor). */
	private bool $needs_svg = false;

	public static function get_info(): array {
		return array(
			'label'       => esc_html__( 'Xtra Glass Effect', 'talindo-addons-for-elementor' ),
			'description' => esc_html__( 'Frosted, crystal, liquid, neon and dark glass styling (Advanced tab → Xtra Glass) for every widget and container, with blur, tint, light and hover controls. Falls back gracefully when the browser or the visitor does not want transparency.', 'talindo-addons-for-elementor' ),
		);
	}

	public function init(): void {
		// Controls: widgets (shared "common" stack) and containers.
		add_action( 'elementor/element/common/_section_style/after_section_end', array( $this, 'register_controls' ) );
		add_action( 'elementor/element/container/section_layout/after_section_end', array( $this, 'register_controls' ) );

		// Frontend.
		add_action( 'elementor/frontend/widget/before_render', array( $this, 'before_render' ) );
		add_action( 'elementor/frontend/container/before_render', array( $this, 'before_render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_for_page' ), 20 );
		add_action( 'wp_footer', array( $this, 'print_svg_defs' ), 20 );

		// Editor preview.
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	/**
	 * @param \Elementor\Controls_Stack $element Widget "common" stack or container.
	 */
	public function register_controls( $element ): void {
		$on    = array( 'xtra_glass_enable' => 'yes' );
		$hover = array(
			'xtra_glass_enable' => 'yes',
			'xtra_glass_hover'  => 'yes',
		);

		$element->start_controls_section(
			'xtra_glass_section',
			array(
				'label' => esc_html__( 'Xtra Glass', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			'xtra_glass_intro',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Glass needs something colourful behind it: put the element over an image, gradient or colour. Leave the element\'s own Background empty — the glass supplies the tint. Do not nest one glass element inside another.', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$element->add_control(
			'xtra_glass_enable',
			array(
				'label'        => esc_html__( 'Glass effect', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-glass-',
				'render_type'  => 'template',
			)
		);

		$element->add_control(
			'xtra_glass_preset',
			array(
				'label'        => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'frosted',
				'options'      => array(
					'frosted' => esc_html__( 'Frosted glass', 'talindo-addons-for-elementor' ),
					'crystal' => esc_html__( 'Crystal clear', 'talindo-addons-for-elementor' ),
					'liquid'  => esc_html__( 'Liquid glass (refraction)', 'talindo-addons-for-elementor' ),
					'neon'    => esc_html__( 'Neon glass', 'talindo-addons-for-elementor' ),
					'dark'    => esc_html__( 'Dark glass', 'talindo-addons-for-elementor' ),
					'custom'  => esc_html__( 'Custom (neutral base)', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-glass-preset-',
				'render_type'  => 'template',
				'condition'    => $on,
			)
		);

		// Readable-text suggestions per preset (colour contrast is the #1 glass pitfall).
		$notes = array(
			'frosted' => esc_html__( 'Suggested text colour: dark slate #0F172A on bright or photographic backgrounds, or white #FFFFFF when the backdrop is dark.', 'talindo-addons-for-elementor' ),
			'crystal' => esc_html__( 'Suggested text colour: white #FFFFFF over photos and dark backdrops, #0B1220 over light ones. Crystal is very clear, so check the contrast of your text.', 'talindo-addons-for-elementor' ),
			'liquid'  => esc_html__( 'Suggested text colour: white #FFFFFF over vivid or dark backdrops. The refraction shows in Chrome and Edge only; other browsers show a clean blur. It is the most demanding style — use it on a few elements.', 'talindo-addons-for-elementor' ),
			'neon'    => esc_html__( 'Suggested text colour: soft white #F5F3FF. Works best on a dark page or a deep gradient background.', 'talindo-addons-for-elementor' ),
			'dark'    => esc_html__( 'Suggested text colour: #F8FAFC (near white). Works over images and light backdrops alike.', 'talindo-addons-for-elementor' ),
			'custom'  => esc_html__( 'A neutral light-glass base: adjust every value below. Pick a text colour with at least 4.5:1 contrast against the tinted result.', 'talindo-addons-for-elementor' ),
		);
		foreach ( $notes as $preset => $text ) {
			$element->add_control(
				'xtra_glass_note_' . $preset,
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => $text,
					'content_classes' => 'elementor-descriptor',
					'condition'       => array(
						'xtra_glass_enable' => 'yes',
						'xtra_glass_preset' => $preset,
					),
				)
			);
		}

		$element->add_control(
			'xtra_glass_refraction',
			array(
				'label'        => esc_html__( 'Refraction strength', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'medium',
				'options'      => array(
					'subtle' => esc_html__( 'Subtle', 'talindo-addons-for-elementor' ),
					'medium' => esc_html__( 'Medium', 'talindo-addons-for-elementor' ),
					'strong' => esc_html__( 'Strong', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-glass-refract-',
				'condition'    => array(
					'xtra_glass_enable' => 'yes',
					'xtra_glass_preset' => 'liquid',
				),
			)
		);

		$element->add_control(
			'xtra_glass_lite_mobile',
			array(
				'label'        => esc_html__( 'Lighter effect on mobile', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Caps the blur at 10px and drops the refraction on small screens: smoother scrolling on phones.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'prefix_class' => 'xtra-glass-lite-',
				'condition'    => $on,
			)
		);

		$overrides = esc_html__( 'Leave empty to use the style\'s value.', 'talindo-addons-for-elementor' );

		// ---- Blur & light ---------------------------------------------------------------------
		$element->add_control(
			'xtra_glass_blur_heading',
			array(
				'label'     => esc_html__( 'Blur & light', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_responsive_control(
			'xtra_glass_blur',
			array(
				'label'       => esc_html__( 'Blur', 'talindo-addons-for-elementor' ),
				'description' => $overrides . ' ' . esc_html__( 'Keep it under 30px: large blurs are expensive on slow devices.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min'  => 0,
						'max'  => 60,
						'step' => 1,
					),
				),
				'selectors'   => array( '{{WRAPPER}}' => '--xtra-g-blur: {{SIZE}}{{UNIT}};' ),
				'condition'   => $on,
			)
		);

		$element->add_control(
			'xtra_glass_saturate',
			array(
				'label'      => esc_html__( 'Saturation', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 50,
						'max'  => 300,
						'step' => 5,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-sat: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_glass_brightness',
			array(
				'label'      => esc_html__( 'Brightness', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 40,
						'max'  => 160,
						'step' => 5,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-bri: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		// ---- Tint -----------------------------------------------------------------------------
		$element->add_control(
			'xtra_glass_tint_heading',
			array(
				'label'     => esc_html__( 'Tint', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_tint',
			array(
				'label'     => esc_html__( 'Tint colour', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'alpha'     => false,
				'selectors' => array( '{{WRAPPER}}' => '--xtra-g-tint-c: {{VALUE}};' ),
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_tint_opacity',
			array(
				'label'      => esc_html__( 'Tint opacity', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 0,
						'max'  => 90,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-tint-o: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		// ---- Border & corners -----------------------------------------------------------------
		$element->add_control(
			'xtra_glass_border_heading',
			array(
				'label'     => esc_html__( 'Border & corners', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_border_width',
			array(
				'label'      => esc_html__( 'Border width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 8,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-bw: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_glass_border_color',
			array(
				'label'     => esc_html__( 'Border colour', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}}' => '--xtra-g-bc: {{VALUE}};' ),
				'condition' => $on,
			)
		);

		$element->add_responsive_control(
			'xtra_glass_radius',
			array(
				'label'       => esc_html__( 'Corner radius', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Optional shortcut. The element\'s own border radius (Advanced / Style tab) takes priority when set.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::DIMENSIONS,
				'size_units'  => array( 'px', '%', 'em', 'rem' ),
				'selectors'   => array( '{{WRAPPER}}' => '--xtra-g-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'condition'   => $on,
			)
		);

		// ---- Light & shadow -------------------------------------------------------------------
		$element->add_control(
			'xtra_glass_light_heading',
			array(
				'label'     => esc_html__( 'Light & shadow', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_hl_color',
			array(
				'label'       => esc_html__( 'Inner highlight colour', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'The bright rim along the top edge that makes glass look thick.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'selectors'   => array( '{{WRAPPER}}' => '--xtra-g-hl: {{VALUE}};' ),
				'condition'   => $on,
			)
		);

		$element->add_control(
			'xtra_glass_hl_size',
			array(
				'label'      => esc_html__( 'Inner highlight size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 6,
						'step' => 0.5,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-hl-size: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_glass_glow_color',
			array(
				'label'     => esc_html__( 'Inner glow colour', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}}' => '--xtra-g-glow-c: {{VALUE}};' ),
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_glow_size',
			array(
				'label'      => esc_html__( 'Inner glow size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 80,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-glow: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_glass_shadow_color',
			array(
				'label'     => esc_html__( 'Shadow colour', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}}' => '--xtra-g-sh-c: {{VALUE}};' ),
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_shadow_blur',
			array(
				'label'      => esc_html__( 'Shadow blur', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 120,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-sh-b: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_glass_shadow_y',
			array(
				'label'      => esc_html__( 'Shadow offset (vertical)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => -40,
						'max'  => 80,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-sh-y: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		// ---- Texture --------------------------------------------------------------------------
		$element->add_control(
			'xtra_glass_texture_heading',
			array(
				'label'     => esc_html__( 'Texture', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_noise',
			array(
				'label'        => esc_html__( 'Frosted grain', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'A very fine noise texture (inline, no image request) for a more tactile frosted surface.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-glass-noise-',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_glass_grain',
			array(
				'label'        => esc_html__( 'Grain strength', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'medium',
				'options'      => array(
					'subtle' => esc_html__( 'Subtle', 'talindo-addons-for-elementor' ),
					'medium' => esc_html__( 'Medium', 'talindo-addons-for-elementor' ),
					'strong' => esc_html__( 'Strong', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-glass-grain-',
				'condition'    => array(
					'xtra_glass_enable' => 'yes',
					'xtra_glass_noise'  => 'yes',
				),
			)
		);

		// ---- Hover ----------------------------------------------------------------------------
		$element->add_control(
			'xtra_glass_hover_heading',
			array(
				'label'     => esc_html__( 'Hover', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_hover',
			array(
				'label'        => esc_html__( 'Intensify on hover / focus', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Left at its defaults the glass gets a little blurrier, more saturated and more tinted.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-glass-hover-',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_glass_hover_blur',
			array(
				'label'      => esc_html__( 'Blur on hover', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 60,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-h-blur: {{SIZE}}{{UNIT}};' ),
				'condition'  => $hover,
			)
		);

		$element->add_control(
			'xtra_glass_hover_opacity',
			array(
				'label'      => esc_html__( 'Tint opacity on hover', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 0,
						'max'  => 90,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-h-o: {{SIZE}}{{UNIT}};' ),
				'condition'  => $hover,
			)
		);

		$element->add_control(
			'xtra_glass_hover_border',
			array(
				'label'     => esc_html__( 'Border colour on hover', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}}' => '--xtra-g-h-bc: {{VALUE}};' ),
				'condition' => $hover,
			)
		);

		$element->add_control(
			'xtra_glass_hover_duration',
			array(
				'label'      => esc_html__( 'Transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1500,
						'step' => 50,
					),
				),
				'default'    => array(
					'size' => 300,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-g-dur: {{SIZE}}ms;' ),
				'condition'  => $hover,
			)
		);

		// ---- Accessibility / fallback ---------------------------------------------------------
		$element->add_control(
			'xtra_glass_fallback_heading',
			array(
				'label'     => esc_html__( 'Fallback', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_glass_fallback_opacity',
			array(
				'label'       => esc_html__( 'Solid tint opacity', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Used instead of the blur when the browser has no backdrop-filter or the visitor asked for reduced transparency or more contrast. Higher = easier to read.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( '%' ),
				'range'       => array(
					'%' => array(
						'min'  => 40,
						'max'  => 100,
						'step' => 1,
					),
				),
				'selectors'   => array( '{{WRAPPER}}' => '--xtra-g-fb-o: {{SIZE}}{{UNIT}};' ),
				'condition'   => $on,
			)
		);

		$element->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Frontend
	// -------------------------------------------------------------------------

	/**
	 * Load the stylesheet for elements that use glass; the script only for the liquid preset.
	 *
	 * @param \Elementor\Element_Base $element Widget or container being rendered.
	 */
	public function before_render( $element ): void {
		if ( 'yes' !== $element->get_settings( 'xtra_glass_enable' ) ) {
			return;
		}

		wp_enqueue_style( 'xtra-glass-effect' );

		if ( 'liquid' === $element->get_settings( 'xtra_glass_preset' ) ) {
			$this->needs_svg = true;
			wp_enqueue_script( 'xtra-glass-effect' );
		}
	}

	public function enqueue_assets(): void {
		wp_enqueue_style( 'xtra-glass-effect' );
		wp_enqueue_script( 'xtra-glass-effect' );

		// In the editor the preset can change live, so the filter markup must already be there.
		$this->needs_svg = true;
	}

	/**
	 * On singular pages whose Elementor data uses glass, enqueue early so the stylesheet is in <head>.
	 */
	public function maybe_enqueue_for_page(): void {
		if ( ! $this->page_data_has( '"xtra_glass_enable":"yes"' ) ) {
			return;
		}

		wp_enqueue_style( 'xtra-glass-effect' );

		if ( $this->page_data_has( '"xtra_glass_preset":"liquid"' ) ) {
			wp_enqueue_script( 'xtra-glass-effect' );
			$this->needs_svg = true;
		}
	}

	/**
	 * The refraction filters used by the liquid preset: three strengths, referenced from CSS as
	 * url(#xtra-glass-liquid-sm|md|lg). Zero-size and hidden from assistive technology. Printed once.
	 */
	public function print_svg_defs(): void {
		if ( ! $this->needs_svg ) {
			return;
		}
		$this->needs_svg = false;
		?>
<svg class="xtra-glass-defs" width="0" height="0" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
	<defs>
		<filter id="xtra-glass-liquid-sm" x="0%" y="0%" width="100%" height="100%" color-interpolation-filters="sRGB">
			<feTurbulence type="fractalNoise" baseFrequency="0.010 0.015" numOctaves="2" seed="4" result="noise" />
			<feGaussianBlur in="noise" stdDeviation="3" result="soft" />
			<feDisplacementMap in="SourceGraphic" in2="soft" scale="22" xChannelSelector="R" yChannelSelector="G" />
		</filter>
		<filter id="xtra-glass-liquid-md" x="0%" y="0%" width="100%" height="100%" color-interpolation-filters="sRGB">
			<feTurbulence type="fractalNoise" baseFrequency="0.010 0.015" numOctaves="2" seed="4" result="noise" />
			<feGaussianBlur in="noise" stdDeviation="3" result="soft" />
			<feDisplacementMap in="SourceGraphic" in2="soft" scale="46" xChannelSelector="R" yChannelSelector="G" />
		</filter>
		<filter id="xtra-glass-liquid-lg" x="0%" y="0%" width="100%" height="100%" color-interpolation-filters="sRGB">
			<feTurbulence type="fractalNoise" baseFrequency="0.010 0.015" numOctaves="2" seed="4" result="noise" />
			<feGaussianBlur in="noise" stdDeviation="3" result="soft" />
			<feDisplacementMap in="SourceGraphic" in2="soft" scale="80" xChannelSelector="R" yChannelSelector="G" />
		</filter>
	</defs>
</svg>
		<?php
	}

	/**
	 * Whether the queried singular page's Elementor data contains a string.
	 *
	 * @param string $needle JSON fragment, e.g. `"xtra_glass_enable":"yes"`.
	 */
	private function page_data_has( string $needle ): bool {
		if ( ! is_singular() ) {
			return false;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return false;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		return is_string( $data ) && false !== strpos( $data, $needle );
	}
}
