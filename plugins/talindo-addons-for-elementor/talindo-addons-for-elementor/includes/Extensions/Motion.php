<?php
namespace Xtra\Addons\Extensions;

use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Xtra Motion — one animation engine for EVERY Elementor widget and container.
 *
 * Adds an "Xtra Motion" section to the Advanced tab: scroll-in entrance effects (with
 * optional staggering of inner items), hover / idle effects and a parallax speed.
 * All visual values are CSS custom properties driven by Elementor `selectors`, so the
 * editor preview updates live; the tiny frontend script only toggles classes.
 */
final class Motion extends Extension_Base {

	public static function get_info(): array {
		return array(
			'label'       => esc_html__( 'Xtra Motion', 'talindo-addons-for-elementor' ),
			'description' => esc_html__( 'Scroll animations, hover effects and parallax controls (Advanced tab → Xtra Motion) on every widget and container. About 8 KB, only on pages that use an effect.', 'talindo-addons-for-elementor' ),
		);
	}

	/** Whether the `xtra-motion-js` flag script was already printed on this request. */
	private bool $flag_printed = false;

	public function init(): void {
		// Controls: widgets (shared "common" stack) and containers.
		add_action( 'elementor/element/common/_section_style/after_section_end', array( $this, 'register_controls' ) );
		add_action( 'elementor/element/container/section_layout/after_section_end', array( $this, 'register_controls' ) );

		// Frontend.
		add_action( 'elementor/frontend/widget/before_render', array( $this, 'before_render' ) );
		add_action( 'elementor/frontend/container/before_render', array( $this, 'before_render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_for_page' ), 20 );
		add_action( 'wp_head', array( $this, 'print_head_flag' ), 1 );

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
		$element->start_controls_section(
			'xtra_motion_section',
			array(
				'label' => esc_html__( 'Xtra Motion', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			'xtra_motion_intro',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Scroll animations, hover effects and parallax for any element. Respects the visitor\'s "reduce motion" setting automatically.', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		// ---- Entrance ------------------------------------------------------------------
		$element->add_control(
			'xtra_motion_enter_heading',
			array(
				'label'     => esc_html__( 'Entrance (on scroll)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$element->add_control(
			'xtra_motion_enter',
			array(
				'label'        => esc_html__( 'Effect', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => '',
				'options'      => array(
					''             => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'fade-in'      => esc_html__( 'Fade in', 'talindo-addons-for-elementor' ),
					'fade-up'      => esc_html__( 'Rise up', 'talindo-addons-for-elementor' ),
					'fade-down'    => esc_html__( 'Drop down', 'talindo-addons-for-elementor' ),
					'fade-left'    => esc_html__( 'Slide in from left', 'talindo-addons-for-elementor' ),
					'fade-right'   => esc_html__( 'Slide in from right', 'talindo-addons-for-elementor' ),
					'zoom-in'      => esc_html__( 'Zoom in', 'talindo-addons-for-elementor' ),
					'zoom-out'     => esc_html__( 'Zoom out', 'talindo-addons-for-elementor' ),
					'blur-in'      => esc_html__( 'Blur in', 'talindo-addons-for-elementor' ),
					'rotate-in'    => esc_html__( 'Tilt in', 'talindo-addons-for-elementor' ),
					'reveal-up'    => esc_html__( 'Wipe reveal — upward', 'talindo-addons-for-elementor' ),
					'reveal-left'  => esc_html__( 'Wipe reveal — from left', 'talindo-addons-for-elementor' ),
					'reveal-right' => esc_html__( 'Wipe reveal — from right', 'talindo-addons-for-elementor' ),
					'mask-circle'  => esc_html__( 'Circle reveal', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-enter-',
			)
		);

		$element->add_control(
			'xtra_motion_duration',
			array(
				'label'      => esc_html__( 'Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 2500, 'step' => 50 ) ),
				'default'    => array( 'size' => 700, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-m-dur: {{SIZE}}ms;' ),
				'condition'  => array( 'xtra_motion_enter!' => '' ),
			)
		);

		$element->add_control(
			'xtra_motion_delay',
			array(
				'label'      => esc_html__( 'Delay (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 2500, 'step' => 50 ) ),
				'default'    => array( 'size' => 0, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-m-delay: {{SIZE}}ms;' ),
				'condition'  => array( 'xtra_motion_enter!' => '' ),
			)
		);

		$element->add_control(
			'xtra_motion_distance',
			array(
				'label'      => esc_html__( 'Distance (px)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 240, 'step' => 2 ) ),
				'default'    => array( 'size' => 40, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-m-dist: {{SIZE}}px;' ),
				'condition'  => array( 'xtra_motion_enter' => array( 'fade-up', 'fade-down', 'fade-left', 'fade-right' ) ),
			)
		);

		$element->add_control(
			'xtra_motion_easing',
			array(
				'label'     => esc_html__( 'Easing', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cubic-bezier(.22,1,.36,1)',
				'options'   => array(
					'cubic-bezier(.22,1,.36,1)'    => esc_html__( 'Smooth (recommended)', 'talindo-addons-for-elementor' ),
					'cubic-bezier(.34,1.56,.64,1)' => esc_html__( 'Springy', 'talindo-addons-for-elementor' ),
					'cubic-bezier(.65,0,.35,1)'    => esc_html__( 'Ease in-out', 'talindo-addons-for-elementor' ),
					'ease'                         => esc_html__( 'Ease', 'talindo-addons-for-elementor' ),
					'linear'                       => esc_html__( 'Linear', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}}' => '--xtra-m-ease: {{VALUE}};' ),
				'condition' => array( 'xtra_motion_enter!' => '' ),
			)
		);

		$element->add_control(
			'xtra_motion_stagger',
			array(
				'label'        => esc_html__( 'Stagger inner items', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Animate the cards / list items / slides inside this element one after another instead of the whole block at once.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-stagger-',
				'condition'    => array( 'xtra_motion_enter!' => '' ),
			)
		);

		$element->add_control(
			'xtra_motion_stagger_step',
			array(
				'label'      => esc_html__( 'Stagger step (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 500, 'step' => 10 ) ),
				'default'    => array( 'size' => 90, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-m-step: {{SIZE}}ms;' ),
				'condition'  => array(
					'xtra_motion_enter!'   => '',
					'xtra_motion_stagger'  => 'yes',
				),
			)
		);

		$element->add_control(
			'xtra_motion_replay',
			array(
				'label'        => esc_html__( 'Replay every time it enters the screen', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-replay-',
				'condition'    => array( 'xtra_motion_enter!' => '' ),
			)
		);

		// ---- Hover / idle --------------------------------------------------------------
		$element->add_control(
			'xtra_motion_hover_heading',
			array(
				'label'     => esc_html__( 'Hover & idle effect', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$element->add_control(
			'xtra_motion_hover',
			array(
				'label'        => esc_html__( 'Effect', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => '',
				'options'      => array(
					''       => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'lift'   => esc_html__( 'Lift', 'talindo-addons-for-elementor' ),
					'grow'   => esc_html__( 'Grow', 'talindo-addons-for-elementor' ),
					'shrink' => esc_html__( 'Press in', 'talindo-addons-for-elementor' ),
					'tilt'   => esc_html__( '3D tilt (follows the pointer)', 'talindo-addons-for-elementor' ),
					'glow'   => esc_html__( 'Glow', 'talindo-addons-for-elementor' ),
					'shine'  => esc_html__( 'Shine sweep', 'talindo-addons-for-elementor' ),
					'wobble' => esc_html__( 'Wobble', 'talindo-addons-for-elementor' ),
					'float'  => esc_html__( 'Float (always, gentle loop)', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-hover-',
			)
		);

		$element->add_control(
			'xtra_motion_hover_strength',
			array(
				'label'      => esc_html__( 'Strength', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 5, 'max' => 100, 'step' => 1 ) ),
				'default'    => array( 'size' => 50, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-m-hs: {{SIZE}};' ),
				'condition'  => array( 'xtra_motion_hover!' => '' ),
			)
		);

		$element->add_control(
			'xtra_motion_glow_color',
			array(
				'label'     => esc_html__( 'Glow color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(124,58,237,.55)',
				'selectors' => array( '{{WRAPPER}}' => '--xtra-m-gc: {{VALUE}};' ),
				'condition' => array( 'xtra_motion_hover' => 'glow' ),
			)
		);

		// ---- Parallax ------------------------------------------------------------------
		$element->add_control(
			'xtra_motion_parallax_heading',
			array(
				'label'     => esc_html__( 'Scroll parallax', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$element->add_control(
			'xtra_motion_parallax',
			array(
				'label'        => esc_html__( 'Vertical parallax', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Moves the element slightly against the scroll direction. Use a container rather than combining with hover tilt.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-parallax-',
			)
		);

		$element->add_control(
			'xtra_motion_parallax_speed',
			array(
				'label'      => esc_html__( 'Speed (negative = opposite)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => -100, 'max' => 100, 'step' => 1 ) ),
				'default'    => array( 'size' => 30, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-m-parallax: {{SIZE}};' ),
				'condition'  => array( 'xtra_motion_parallax' => 'yes' ),
			)
		);

		// ---- Accessibility / devices ---------------------------------------------------
		$element->add_control(
			'xtra_motion_mobile_heading',
			array(
				'label'     => esc_html__( 'Devices', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$element->add_control(
			'xtra_motion_no_mobile',
			array(
				'label'        => esc_html__( 'Turn off on mobile', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-motion-nomobile-',
			)
		);

		$element->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Frontend
	// -------------------------------------------------------------------------

	/**
	 * Load the script/style only for elements that actually use Xtra Motion.
	 *
	 * @param \Elementor\Element_Base $element Widget or container being rendered.
	 */
	public function before_render( $element ): void {
		$used = $element->get_settings( 'xtra_motion_enter' )
			|| $element->get_settings( 'xtra_motion_hover' )
			|| 'yes' === $element->get_settings( 'xtra_motion_parallax' );

		if ( $used ) {
			$this->enqueue_assets();
		}

		// Entrance effects on templates that are not the main page (theme-builder header/footer, archives, popups): the head flag
		// was not printed for them, so print it right before the first such element (it runs before that element is painted).
		if ( $element->get_settings( 'xtra_motion_enter' ) && ! $this->flag_printed && ! $this->is_editor_preview() ) {
			$this->flag_printed = true;
			wp_print_inline_script_tag( "document.documentElement.classList.add('xtra-motion-js');" );
		}
	}

	public function enqueue_assets(): void {
		wp_enqueue_style( 'xtra-motion' );
		wp_enqueue_script( 'xtra-motion' );
	}

	/**
	 * On singular pages whose Elementor data uses Xtra Motion, enqueue early so the
	 * stylesheet is in <head> and entrance elements never flash.
	 */
	public function maybe_enqueue_for_page(): void {
		if ( $this->page_uses_motion() ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Tell CSS that JavaScript is available *before first paint* on pages using entrance
	 * effects (elements start hidden only then; without JS everything stays visible).
	 */
	public function print_head_flag(): void {
		if ( ! $this->page_uses_motion() || $this->is_editor_preview() ) {
			return;
		}
		$this->flag_printed = true;
		wp_print_inline_script_tag( "document.documentElement.classList.add('xtra-motion-js');" );
	}

	private function is_editor_preview(): bool {
		return class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode();
	}

	private function page_uses_motion(): bool {
		if ( ! is_singular() ) {
			return false;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return false;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		return is_string( $data ) && false !== strpos( $data, '"xtra_motion_' );
	}
}
