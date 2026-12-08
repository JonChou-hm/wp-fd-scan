<?php
namespace Xtra\Addons\Extensions;

use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Xtra Cursor — a custom mouse cursor for any Elementor widget or container.
 *
 * Adds an "Xtra Cursor" section to the Advanced tab. The cursor appears when the pointer enters
 * the element and is removed when it leaves (put it on the top-level container to make it page-wide).
 * Styles: dot, ring, dot + ring, image / SVG, text label and a blend-mode "difference" variant, with
 * hover states over links and buttons (grow, shrink, hide, label swap, magnetic pull).
 *
 * Visual values are CSS custom properties written by Elementor `selectors`; behaviour is chosen with
 * prefix classes; text and image URLs are emitted as escaped data attributes. One shared cursor node
 * (created by the tiny frontend script) serves every instance. It is never active on touch / coarse
 * pointers, with "reduce motion" enabled, or inside the Elementor editor.
 */
final class Custom_Cursor extends Extension_Base {

	public static function get_info(): array {
		return array(
			'label'       => esc_html__( 'Xtra Cursor', 'talindo-addons-for-elementor' ),
			'description' => esc_html__( 'Custom mouse cursor (dot, ring, image, text label, blend) with hover states for any widget or container (Advanced tab → Xtra Cursor). Disabled automatically on touch devices and for visitors who prefer reduced motion. About 11 KB, only on pages that use it.', 'talindo-addons-for-elementor' ),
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
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	/**
	 * @param \Elementor\Controls_Stack $element Widget "common" stack or container.
	 */
	public function register_controls( $element ): void {
		$on = array( 'xtra_cursor_enable' => 'yes' );

		$element->start_controls_section(
			'xtra_cursor_section',
			array(
				'label' => esc_html__( 'Xtra Cursor', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			'xtra_cursor_intro',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'A custom cursor that appears while the pointer is over this element. Place it on a top-level container to use it across the whole page. It is skipped on touch devices, for "reduce motion" visitors and inside the editor — use Preview or the live page to see it.', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$element->add_control(
			'xtra_cursor_enable',
			array(
				'label'        => esc_html__( 'Custom cursor', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-cursor-',
			)
		);

		$element->add_control(
			'xtra_cursor_chip',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<span style="display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;background:#7c3aed;color:#fff;font-size:11px;font-weight:600;line-height:1.6;">&#9679; ' . esc_html__( 'Cursor is active on the live page', 'talindo-addons-for-elementor' ) . '</span>',
				'content_classes' => 'elementor-descriptor',
				'condition'       => $on,
			)
		);

		// ---- Look ----------------------------------------------------------------------
		$element->add_control(
			'xtra_cursor_style',
			array(
				'label'        => esc_html__( 'Cursor style', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'dot-ring',
				'options'      => array(
					'dot'      => esc_html__( 'Dot', 'talindo-addons-for-elementor' ),
					'ring'     => esc_html__( 'Ring', 'talindo-addons-for-elementor' ),
					'dot-ring' => esc_html__( 'Dot + trailing ring', 'talindo-addons-for-elementor' ),
					'image'    => esc_html__( 'Image / SVG', 'talindo-addons-for-elementor' ),
					'text'     => esc_html__( 'Text label', 'talindo-addons-for-elementor' ),
					'blend'    => esc_html__( 'Blend (inverts what is underneath)', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-cursor-style-',
				'separator'    => 'before',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_image',
			array(
				'label'       => esc_html__( 'Cursor image', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'PNG, SVG or GIF. It is centred on the pointer and shown at the cursor size.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'default'     => array( 'url' => '' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => $on + array( 'xtra_cursor_style' => 'image' ),
			)
		);

		$element->add_control(
			'xtra_cursor_text',
			array(
				'label'       => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'View', 'talindo-addons-for-elementor' ),
				'placeholder' => esc_html__( 'View, Drag, Play…', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => $on + array( 'xtra_cursor_style' => 'text' ),
			)
		);

		$element->add_control(
			'xtra_cursor_dot_size',
			array(
				'label'      => esc_html__( 'Dot size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 3, 'max' => 40, 'step' => 1 ) ),
				'default'    => array( 'size' => 8, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-dot-size: {{SIZE}}px;' ),
				'condition'  => $on + array( 'xtra_cursor_style' => array( 'dot', 'dot-ring' ) ),
			)
		);

		$element->add_control(
			'xtra_cursor_size',
			array(
				'label'      => esc_html__( 'Cursor size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 12, 'max' => 240, 'step' => 1 ) ),
				'default'    => array( 'size' => 40, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-size: {{SIZE}}px;' ),
				'condition'  => $on + array( 'xtra_cursor_style' => array( 'ring', 'dot-ring', 'image', 'text', 'blend' ) ),
			)
		);

		$element->add_control(
			'xtra_cursor_border',
			array(
				'label'      => esc_html__( 'Ring border width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1, 'max' => 12, 'step' => 1 ) ),
				'default'    => array( 'size' => 2, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-border: {{SIZE}}px;' ),
				'condition'  => $on + array( 'xtra_cursor_style' => array( 'ring', 'dot-ring' ) ),
			)
		);

		// ---- Colours -------------------------------------------------------------------
		$element->add_control(
			'xtra_cursor_dot_color',
			array(
				'label'     => esc_html__( 'Dot color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}}' => '--xtra-cur-dot: {{VALUE}};' ),
				'separator' => 'before',
				'condition' => $on + array( 'xtra_cursor_style' => array( 'dot', 'dot-ring' ) ),
			)
		);

		$element->add_control(
			'xtra_cursor_ring_color',
			array(
				'label'       => esc_html__( 'Ring / label background color', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#7c3aed',
				'selectors'   => array( '{{WRAPPER}}' => '--xtra-cur-ring: {{VALUE}};' ),
				'description' => esc_html__( 'Border of the ring, background of the text label and of the hover label.', 'talindo-addons-for-elementor' ),
				'condition'   => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_ring_fill',
			array(
				'label'     => esc_html__( 'Ring fill color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(124,58,237,0.08)',
				'selectors' => array( '{{WRAPPER}}' => '--xtra-cur-ring-bg: {{VALUE}};' ),
				'condition' => $on + array( 'xtra_cursor_style' => array( 'ring', 'dot-ring' ) ),
			)
		);

		$element->add_control(
			'xtra_cursor_blend_color',
			array(
				'label'     => esc_html__( 'Fill color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}}' => '--xtra-cur-blend-fill: {{VALUE}};' ),
				'condition' => $on + array( 'xtra_cursor_style' => 'blend' ),
			)
		);

		$element->add_control(
			'xtra_cursor_text_color',
			array(
				'label'     => esc_html__( 'Label text color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}}' => '--xtra-cur-text: {{VALUE}};' ),
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_font_size',
			array(
				'label'      => esc_html__( 'Label font size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 9, 'max' => 28, 'step' => 1 ) ),
				'default'    => array( 'size' => 13, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-fs: {{SIZE}}px;' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_font_weight',
			array(
				'label'     => esc_html__( 'Label font weight', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '600',
				'options'   => array(
					'400' => esc_html__( 'Regular', 'talindo-addons-for-elementor' ),
					'500' => esc_html__( 'Medium', 'talindo-addons-for-elementor' ),
					'600' => esc_html__( 'Semi-bold', 'talindo-addons-for-elementor' ),
					'700' => esc_html__( 'Bold', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}}' => '--xtra-cur-fw: {{VALUE}};' ),
				'condition' => $on,
			)
		);

		// ---- Behaviour -----------------------------------------------------------------
		$element->add_control(
			'xtra_cursor_opacity',
			array(
				'label'      => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0.1, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 1, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-op: {{SIZE}};' ),
				'separator'  => 'before',
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_blend',
			array(
				'label'       => esc_html__( 'Blend mode', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'How the cursor mixes with the page. "Normal" keeps the plain colors (the Blend style uses Difference).', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'normal',
				'options'     => array(
					'normal'      => esc_html__( 'Normal', 'talindo-addons-for-elementor' ),
					'difference'  => esc_html__( 'Difference', 'talindo-addons-for-elementor' ),
					'exclusion'   => esc_html__( 'Exclusion', 'talindo-addons-for-elementor' ),
					'multiply'    => esc_html__( 'Multiply', 'talindo-addons-for-elementor' ),
					'screen'      => esc_html__( 'Screen', 'talindo-addons-for-elementor' ),
					'overlay'     => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
					'soft-light'  => esc_html__( 'Soft light', 'talindo-addons-for-elementor' ),
					'hard-light'  => esc_html__( 'Hard light', 'talindo-addons-for-elementor' ),
					'color-dodge' => esc_html__( 'Color dodge', 'talindo-addons-for-elementor' ),
					'luminosity'  => esc_html__( 'Luminosity', 'talindo-addons-for-elementor' ),
				),
				'selectors'   => array( '{{WRAPPER}}' => '--xtra-cur-blend: {{VALUE}};' ),
				'condition'   => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_smooth',
			array(
				'label'       => esc_html__( 'Follow smoothing', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( '0 = the ring sticks to the pointer; higher values make it trail behind the dot more lazily.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 95, 'step' => 1 ) ),
				'default'     => array( 'size' => 78, 'unit' => 'px' ),
				'selectors'   => array( '{{WRAPPER}}' => '--xtra-cur-smooth: {{SIZE}};' ),
				'condition'   => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_duration',
			array(
				'label'      => esc_html__( 'State transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 800, 'step' => 10 ) ),
				'default'    => array( 'size' => 250, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-dur: {{SIZE}}ms;' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_hide_native',
			array(
				'label'        => esc_html__( 'Hide the system cursor', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Hides the arrow over this element (not over text fields). Keyboard focus rings are never affected.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'prefix_class' => 'xtra-cursor-hide-',
				'condition'    => $on,
			)
		);

		// ---- Hover states --------------------------------------------------------------
		$element->add_control(
			'xtra_cursor_hover_heading',
			array(
				'label'     => esc_html__( 'Over links & buttons', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_hover',
			array(
				'label'        => esc_html__( 'Hover effect', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'grow',
				'options'      => array(
					''       => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'grow'   => esc_html__( 'Grow', 'talindo-addons-for-elementor' ),
					'shrink' => esc_html__( 'Shrink', 'talindo-addons-for-elementor' ),
					'hide'   => esc_html__( 'Hide', 'talindo-addons-for-elementor' ),
					'label'  => esc_html__( 'Swap to a label', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-cursor-hover-',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_cursor_grow',
			array(
				'label'      => esc_html__( 'Grow scale', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1.1, 'max' => 5, 'step' => 0.1 ) ),
				'default'    => array( 'size' => 1.8, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-grow: {{SIZE}};' ),
				'condition'  => $on + array( 'xtra_cursor_hover' => 'grow' ),
			)
		);

		$element->add_control(
			'xtra_cursor_shrink',
			array(
				'label'      => esc_html__( 'Shrink scale', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0.2, 'max' => 0.95, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.5, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-shrink: {{SIZE}};' ),
				'condition'  => $on + array( 'xtra_cursor_hover' => 'shrink' ),
			)
		);

		$element->add_control(
			'xtra_cursor_hover_text',
			array(
				'label'       => esc_html__( 'Hover label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Click', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => $on + array( 'xtra_cursor_hover' => 'label' ),
			)
		);

		$element->add_control(
			'xtra_cursor_targets',
			array(
				'label'       => esc_html__( 'Extra hover targets (CSS selectors)', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Links, buttons, form buttons and Elementor buttons always count. Add more, comma-separated, e.g. .my-card, .play-icon', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '.my-card, .play-icon',
				'label_block' => true,
				'condition'   => $on + array( 'xtra_cursor_hover!' => '' ),
			)
		);

		$element->add_control(
			'xtra_cursor_magnet',
			array(
				'label'        => esc_html__( 'Magnetic pull', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'The ring is drawn toward the centre of the link or button it is over.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-cursor-magnet-',
				'condition'    => $on + array( 'xtra_cursor_hover!' => '' ),
			)
		);

		$element->add_control(
			'xtra_cursor_magnet_strength',
			array(
				'label'      => esc_html__( 'Pull strength (%)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 5, 'max' => 100, 'step' => 5 ) ),
				'default'    => array( 'size' => 35, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-cur-magnet: {{SIZE}};' ),
				'condition'  => $on + array(
					'xtra_cursor_hover!' => '',
					'xtra_cursor_magnet' => 'yes',
				),
			)
		);

		// ---- Per-element override ------------------------------------------------------
		$element->add_control(
			'xtra_cursor_override_heading',
			array(
				'label'     => esc_html__( 'Override on this element', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$element->add_control(
			'xtra_cursor_override',
			array(
				'label'        => esc_html__( 'Change the cursor over this element', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Needs a parent container (or this element) with Xtra Cursor enabled. While the pointer is over this element, the cursor shows your label / size or hides.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
			)
		);

		$element->add_control(
			'xtra_cursor_override_label',
			array(
				'label'       => esc_html__( 'Cursor label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'Play, Drag, Open…', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => array( 'xtra_cursor_override' => 'yes' ),
			)
		);

		$element->add_control(
			'xtra_cursor_override_scale',
			array(
				'label'       => esc_html__( 'Cursor scale', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Leave empty to use the cursor\'s own hover size.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 0.2, 'max' => 5, 'step' => 0.1 ) ),
				'default'     => array( 'size' => '', 'unit' => 'px' ),
				'condition'   => array( 'xtra_cursor_override' => 'yes' ),
			)
		);

		$element->add_control(
			'xtra_cursor_override_hide',
			array(
				'label'        => esc_html__( 'Hide the cursor over this element', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'condition'    => array( 'xtra_cursor_override' => 'yes' ),
			)
		);

		$element->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Frontend
	// -------------------------------------------------------------------------

	/**
	 * Emit the text / image / selector data and load the assets, only for elements that use Xtra Cursor.
	 *
	 * @param \Elementor\Element_Base $element Widget or container being rendered.
	 */
	public function before_render( $element ): void {
		$scope    = 'yes' === $element->get_settings( 'xtra_cursor_enable' );
		$override = 'yes' === $element->get_settings( 'xtra_cursor_override' );

		if ( ! $scope && ! $override ) {
			return;
		}

		$this->enqueue_assets();
		$settings = $element->get_settings_for_display();

		if ( $scope ) {
			$style = isset( $settings['xtra_cursor_style'] ) ? (string) $settings['xtra_cursor_style'] : 'dot-ring';
			$data  = array();

			if ( 'text' === $style ) {
				$data['data-xtra-cur-text'] = $this->clean_text( $settings['xtra_cursor_text'] ?? '', 40 );
			}
			if ( 'image' === $style && ! empty( $settings['xtra_cursor_image']['url'] ) ) {
				$data['data-xtra-cur-img'] = esc_url_raw( (string) $settings['xtra_cursor_image']['url'] );
			}
			if ( isset( $settings['xtra_cursor_hover'] ) && 'label' === $settings['xtra_cursor_hover'] ) {
				$data['data-xtra-cur-hover-text'] = $this->clean_text( $settings['xtra_cursor_hover_text'] ?? '', 40 );
			}
			if ( ! empty( $settings['xtra_cursor_targets'] ) ) {
				$data['data-xtra-cur-targets'] = $this->clean_text( $settings['xtra_cursor_targets'], 200 );
			}

			foreach ( $data as $name => $value ) {
				if ( '' !== $value ) {
					$element->add_render_attribute( '_wrapper', $name, $value );
				}
			}
		}

		if ( $override ) {
			$label = $this->clean_text( $settings['xtra_cursor_override_label'] ?? '', 40 );
			$scale = isset( $settings['xtra_cursor_override_scale']['size'] ) ? (string) $settings['xtra_cursor_override_scale']['size'] : '';

			$element->add_render_attribute( '_wrapper', 'data-xtra-cursor-hover', '1' );
			if ( '' !== $label ) {
				$element->add_render_attribute( '_wrapper', 'data-xtra-cursor-label', $label );
			}
			if ( '' !== $scale && is_numeric( $scale ) ) {
				$element->add_render_attribute( '_wrapper', 'data-xtra-cursor-scale', (string) max( 0.2, min( 5, (float) $scale ) ) );
			}
			if ( 'yes' === ( $settings['xtra_cursor_override_hide'] ?? '' ) ) {
				$element->add_render_attribute( '_wrapper', 'data-xtra-cursor-hide', '1' );
			}
		}
	}

	public function enqueue_assets(): void {
		wp_enqueue_style( 'xtra-custom-cursor' );
		wp_enqueue_script( 'xtra-custom-cursor' );
	}

	/**
	 * On singular pages whose Elementor data uses Xtra Cursor, enqueue early so the stylesheet is in <head>.
	 */
	public function maybe_enqueue_for_page(): void {
		if ( $this->page_uses_cursor() ) {
			$this->enqueue_assets();
		}
	}

	private function page_uses_cursor(): bool {
		if ( ! is_singular() ) {
			return false;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return false;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		return is_string( $data ) && ( false !== strpos( $data, '"xtra_cursor_enable":"yes"' ) || false !== strpos( $data, '"xtra_cursor_override":"yes"' ) );
	}

	/**
	 * Plain, length-limited text for a data attribute (Elementor escapes it again on output).
	 *
	 * @param mixed $value  Raw setting.
	 * @param int   $length Maximum characters.
	 */
	private function clean_text( $value, int $length ): string {
		$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
	}
}
