<?php
namespace Xtra\Addons\Extensions;

use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Xtra Particles — animated particle backgrounds for any Elementor container (and widget).
 *
 * Adds an "Xtra Particles" section to the Advanced tab. A tiny self-written canvas renderer (no library)
 * draws network / snow / bubbles / stars / confetti / floating-shapes effects behind (or over) the
 * element's content. All settings are prefix classes and CSS custom properties written by Elementor, so the
 * editor preview reads them live; the frontend script only reads them and animates. The canvas is
 * decorative (aria-hidden), pauses off-screen and in hidden tabs, and draws a single static frame for
 * visitors who prefer reduced motion.
 */
final class Particles extends Extension_Base {

	public static function get_info(): array {
		return array(
			'label'       => esc_html__( 'Xtra Particles', 'talindo-addons-for-elementor' ),
			'description' => esc_html__( 'Animated particle backgrounds (network, snow, bubbles, stars, confetti, floating shapes) with pointer interaction for containers and widgets (Advanced tab → Xtra Particles). Canvas based, pauses off-screen, respects reduced motion. Decorative only — keep text contrast high. About 13 KB, only on pages that use it.', 'talindo-addons-for-elementor' ),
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

		// Editor preview: the script must be present so toggling the switch works without a reload.
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	/**
	 * Slider helper (all numeric values are written as CSS custom properties).
	 *
	 * @param string               $css_var CSS custom property name.
	 * @param string               $label Control label.
	 * @param array<string, mixed> $range min / max / step.
	 * @param float|int            $value Default.
	 * @param array<string, mixed> $extra Extra control arguments (condition, description…).
	 * @param string               $unit  Suffix written after {{SIZE}}.
	 * @return array<string, mixed>
	 */
	private function slider( string $css_var, string $label, array $range, $value, array $extra = array(), string $unit = '' ): array {
		return array_merge(
			array(
				'label'      => $label,
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => $range ),
				'default'    => array( 'size' => $value, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}}' => $css_var . ': {{SIZE}}' . $unit . ';' ),
			),
			$extra
		);
	}

	/**
	 * @param \Elementor\Controls_Stack $element Widget "common" stack or container.
	 */
	public function register_controls( $element ): void {
		$on = array( 'xtra_particles_enable' => 'yes' );

		$element->start_controls_section(
			'xtra_particles_section',
			array(
				'label' => esc_html__( 'Xtra Particles', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			'xtra_particles_intro',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Animated particles drawn behind the content of this element. Purely decorative: they are hidden from screen readers and never receive focus or clicks. Keep particles subtle (low opacity) behind text so contrast stays readable.', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$element->add_control(
			'xtra_particles_enable',
			array(
				'label'        => esc_html__( 'Particles', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-particles-',
			)
		);

		$element->add_control(
			'xtra_particles_preset',
			array(
				'label'        => esc_html__( 'Effect', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'network',
				'options'      => array(
					'network'  => esc_html__( 'Network (dots + links)', 'talindo-addons-for-elementor' ),
					'snow'     => esc_html__( 'Snow', 'talindo-addons-for-elementor' ),
					'bubbles'  => esc_html__( 'Bubbles', 'talindo-addons-for-elementor' ),
					'stars'    => esc_html__( 'Stars (twinkle)', 'talindo-addons-for-elementor' ),
					'confetti' => esc_html__( 'Confetti', 'talindo-addons-for-elementor' ),
					'shapes'   => esc_html__( 'Floating shapes', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-preset-',
				'separator'    => 'before',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_particles_layer',
			array(
				'label'        => esc_html__( 'Layer', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Behind keeps the content on top. Over the content suits snow and confetti — clicks still go through.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'behind',
				'options'      => array(
					'behind' => esc_html__( 'Behind the content', 'talindo-addons-for-elementor' ),
					'above'  => esc_html__( 'Over the content', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-layer-',
				'condition'    => $on,
			)
		);

		// ---- Amount --------------------------------------------------------------------
		$element->add_control(
			'xtra_particles_amount_heading',
			array(
				'label'     => esc_html__( 'Amount & size', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_particles_amount',
			array(
				'label'        => esc_html__( 'Amount based on', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'density',
				'options'      => array(
					'density' => esc_html__( 'Container area (density)', 'talindo-addons-for-elementor' ),
					'count'   => esc_html__( 'Fixed number', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-amount-',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_particles_density',
			$this->slider(
				'--xtra-pt-density',
				esc_html__( 'Density (per 10,000 px²)', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.1, 'max' => 5, 'step' => 0.1 ),
				0.8,
				array(
					'description' => esc_html__( 'About 0.8 gives ~80 particles on a 1400 × 700 px hero.', 'talindo-addons-for-elementor' ),
					'condition'   => $on + array( 'xtra_particles_amount' => 'density' ),
				)
			)
		);

		$element->add_control(
			'xtra_particles_count',
			$this->slider(
				'--xtra-pt-count',
				esc_html__( 'Number of particles', 'talindo-addons-for-elementor' ),
				array( 'min' => 5, 'max' => 300, 'step' => 1 ),
				80,
				array( 'condition' => $on + array( 'xtra_particles_amount' => 'count' ) )
			)
		);

		$element->add_control(
			'xtra_particles_mobile',
			$this->slider(
				'--xtra-pt-mobile',
				esc_html__( 'Amount on mobile (%)', 'talindo-addons-for-elementor' ),
				array( 'min' => 10, 'max' => 100, 'step' => 5 ),
				50,
				array(
					'description' => esc_html__( 'Fewer particles on screens narrower than 768 px keep phones fast.', 'talindo-addons-for-elementor' ),
					'condition'   => $on,
				)
			)
		);

		$element->add_control(
			'xtra_particles_size_min',
			$this->slider(
				'--xtra-pt-smin',
				esc_html__( 'Smallest size', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.5, 'max' => 40, 'step' => 0.5 ),
				2,
				array(
					'description' => esc_html__( 'Relative size — each effect scales it (bubbles and shapes draw larger than dots).', 'talindo-addons-for-elementor' ),
					'condition'   => $on,
				)
			)
		);

		$element->add_control(
			'xtra_particles_size_max',
			$this->slider(
				'--xtra-pt-smax',
				esc_html__( 'Largest size', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.5, 'max' => 40, 'step' => 0.5 ),
				6,
				array( 'condition' => $on )
			)
		);

		$element->add_control(
			'xtra_particles_opacity_min',
			$this->slider(
				'--xtra-pt-omin',
				esc_html__( 'Lowest opacity', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.05, 'max' => 1, 'step' => 0.05 ),
				0.3,
				array( 'condition' => $on )
			)
		);

		$element->add_control(
			'xtra_particles_opacity_max',
			$this->slider(
				'--xtra-pt-omax',
				esc_html__( 'Highest opacity', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.05, 'max' => 1, 'step' => 0.05 ),
				0.8,
				array( 'condition' => $on )
			)
		);

		// ---- Motion --------------------------------------------------------------------
		$element->add_control(
			'xtra_particles_motion_heading',
			array(
				'label'     => esc_html__( 'Movement', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_particles_speed',
			$this->slider(
				'--xtra-pt-speed',
				esc_html__( 'Speed', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.1, 'max' => 6, 'step' => 0.1 ),
				1,
				array( 'condition' => $on )
			)
		);

		$element->add_control(
			'xtra_particles_direction',
			array(
				'label'        => esc_html__( 'Direction', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'auto',
				'options'      => array(
					'auto'  => esc_html__( 'Automatic (best for the effect)', 'talindo-addons-for-elementor' ),
					'free'  => esc_html__( 'Any direction', 'talindo-addons-for-elementor' ),
					'up'    => esc_html__( 'Up', 'talindo-addons-for-elementor' ),
					'down'  => esc_html__( 'Down', 'talindo-addons-for-elementor' ),
					'left'  => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-dir-',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_particles_shape',
			array(
				'label'        => esc_html__( 'Shape', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'mixed',
				'options'      => array(
					'mixed'    => esc_html__( 'Mixed (circles, squares, triangles)', 'talindo-addons-for-elementor' ),
					'circle'   => esc_html__( 'Circles', 'talindo-addons-for-elementor' ),
					'square'   => esc_html__( 'Squares', 'talindo-addons-for-elementor' ),
					'triangle' => esc_html__( 'Triangles', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-shape-',
				'condition'    => $on + array( 'xtra_particles_preset' => 'shapes' ),
			)
		);

		$element->add_control(
			'xtra_particles_fill',
			array(
				'label'        => esc_html__( 'Shape style', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'fill',
				'options'      => array(
					'fill'    => esc_html__( 'Filled', 'talindo-addons-for-elementor' ),
					'outline' => esc_html__( 'Outline', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-fill-',
				'condition'    => $on + array( 'xtra_particles_preset' => 'shapes' ),
			)
		);

		// ---- Colors --------------------------------------------------------------------
		$element->add_control(
			'xtra_particles_colors_heading',
			array(
				'label'     => esc_html__( 'Colors', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_particles_color_count',
			array(
				'label'        => esc_html__( 'Number of colors', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Each particle picks one of the colors at random.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => '3',
				'options'      => array(
					'1' => esc_html__( 'One', 'talindo-addons-for-elementor' ),
					'2' => esc_html__( 'Two', 'talindo-addons-for-elementor' ),
					'3' => esc_html__( 'Three', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-cc-',
				'condition'    => $on,
			)
		);

		$defaults = array(
			1 => '#8b5cf6',
			2 => '#22d3ee',
			3 => '#f472b6',
		);
		foreach ( $defaults as $i => $default ) {
			$element->add_control(
				'xtra_particles_color_' . $i,
				array(
					/* translators: %d: color number (1-3) */
					'label'     => sprintf( esc_html__( 'Color %d', 'talindo-addons-for-elementor' ), $i ),
					'type'      => Controls_Manager::COLOR,
					'default'   => $default,
					'selectors' => array( '{{WRAPPER}}' => '--xtra-pt-c' . $i . ': {{VALUE}};' ),
					'condition' => $on + ( 1 === $i ? array() : array( 'xtra_particles_color_count' => 2 === $i ? array( '2', '3' ) : '3' ) ),
				)
			);
		}

		// ---- Network links -------------------------------------------------------------
		$link_visible = array(
			array(
				'name'     => 'xtra_particles_enable',
				'operator' => '==',
				'value'    => 'yes',
			),
			array(
				'relation' => 'or',
				'terms'    => array(
					array(
						'name'     => 'xtra_particles_preset',
						'operator' => '==',
						'value'    => 'network',
					),
					array(
						'name'     => 'xtra_particles_mouse',
						'operator' => '==',
						'value'    => 'grab',
					),
				),
			),
		);

		$element->add_control(
			'xtra_particles_links_heading',
			array(
				'label'      => esc_html__( 'Links', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::HEADING,
				'separator'  => 'before',
				'conditions' => array(
					'relation' => 'and',
					'terms'    => $link_visible,
				),
			)
		);

		$element->add_control(
			'xtra_particles_link_distance',
			$this->slider(
				'--xtra-pt-ld',
				esc_html__( 'Link distance', 'talindo-addons-for-elementor' ),
				array( 'min' => 30, 'max' => 300, 'step' => 5 ),
				120,
				array( 'condition' => $on + array( 'xtra_particles_preset' => 'network' ) )
			)
		);

		$element->add_control(
			'xtra_particles_link_width',
			$this->slider(
				'--xtra-pt-lw',
				esc_html__( 'Link width', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.5, 'max' => 5, 'step' => 0.5 ),
				1,
				array(
					'conditions' => array(
						'relation' => 'and',
						'terms'    => $link_visible,
					),
				)
			)
		);

		$element->add_control(
			'xtra_particles_link_opacity',
			$this->slider(
				'--xtra-pt-lo',
				esc_html__( 'Link opacity', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.05, 'max' => 1, 'step' => 0.05 ),
				0.4,
				array(
					'conditions' => array(
						'relation' => 'and',
						'terms'    => $link_visible,
					),
				)
			)
		);

		$element->add_control(
			'xtra_particles_link_color',
			array(
				'label'      => esc_html__( 'Link color', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::COLOR,
				'default'    => '#8b5cf6',
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-pt-lc: {{VALUE}};' ),
				'conditions' => array(
					'relation' => 'and',
					'terms'    => $link_visible,
				),
			)
		);

		// ---- Interaction ---------------------------------------------------------------
		$element->add_control(
			'xtra_particles_mouse_heading',
			array(
				'label'     => esc_html__( 'Pointer interaction', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_particles_mouse',
			array(
				'label'        => esc_html__( 'On hover', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Only for mouse users; touch and "reduce motion" visitors get no interaction.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'none',
				'options'      => array(
					'none'    => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'repel'   => esc_html__( 'Repel (push away)', 'talindo-addons-for-elementor' ),
					'attract' => esc_html__( 'Attract (pull in)', 'talindo-addons-for-elementor' ),
					'grab'    => esc_html__( 'Grab (links to the pointer)', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-mouse-',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_particles_mouse_radius',
			$this->slider(
				'--xtra-pt-mr',
				esc_html__( 'Interaction radius', 'talindo-addons-for-elementor' ),
				array( 'min' => 40, 'max' => 400, 'step' => 10 ),
				140,
				array( 'condition' => $on + array( 'xtra_particles_mouse!' => 'none' ) )
			)
		);

		$element->add_control(
			'xtra_particles_mouse_strength',
			$this->slider(
				'--xtra-pt-ms',
				esc_html__( 'Interaction strength', 'talindo-addons-for-elementor' ),
				array( 'min' => 0.2, 'max' => 3, 'step' => 0.1 ),
				1,
				array( 'condition' => $on + array( 'xtra_particles_mouse' => array( 'repel', 'attract' ) ) )
			)
		);

		// ---- Performance ---------------------------------------------------------------
		$element->add_control(
			'xtra_particles_perf_heading',
			array(
				'label'     => esc_html__( 'Performance', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_particles_fps',
			array(
				'label'        => esc_html__( 'Frame rate', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Animation also pauses automatically when off-screen or when the tab is hidden.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => '60',
				'options'      => array(
					'60' => esc_html__( '60 fps (smoothest)', 'talindo-addons-for-elementor' ),
					'30' => esc_html__( '30 fps (lighter on the CPU)', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-particles-fps-',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_particles_no_mobile',
			array(
				'label'        => esc_html__( 'Turn off on mobile', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-particles-nomobile-',
				'condition'    => $on,
			)
		);

		$element->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Frontend
	// -------------------------------------------------------------------------

	/**
	 * Load the script/style only for elements that actually use Xtra Particles.
	 *
	 * @param \Elementor\Element_Base $element Widget or container being rendered.
	 */
	public function before_render( $element ): void {
		if ( 'yes' === $element->get_settings( 'xtra_particles_enable' ) ) {
			$this->enqueue_assets();
		}
	}

	public function enqueue_assets(): void {
		wp_enqueue_style( 'xtra-particles' );
		wp_enqueue_script( 'xtra-particles' );
	}

	/**
	 * On singular pages whose Elementor data uses Xtra Particles, enqueue early so the stylesheet is in <head>.
	 */
	public function maybe_enqueue_for_page(): void {
		if ( $this->page_uses_particles() ) {
			$this->enqueue_assets();
		}
	}

	private function page_uses_particles(): bool {
		if ( ! is_singular() ) {
			return false;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return false;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		return is_string( $data ) && false !== strpos( $data, '"xtra_particles_enable":"yes"' );
	}
}
