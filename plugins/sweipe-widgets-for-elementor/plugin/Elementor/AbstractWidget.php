<?php
/**
 * Abstract Widget
 *
 * Base class for all Sweipe Elementor widgets.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;

/**
 * Class AbstractWidget
 *
 * Base class for Sweipe Elementor widgets.
 */
abstract class AbstractWidget extends Widget_Base {

	/**
	 * Shared handle for the bundled Embla carousel JS + structural CSS.
	 *
	 * Carousel widgets depend on this single handle instead of a per-widget script.
	 */
	public const CAROUSEL_HANDLE = 'sweipe-embla-carousel';

	/**
	 * Get widget categories.
	 *
	 * @return array<string>
	 */
	public function get_categories(): array {
		return array( ElementorManager::CATEGORY_ID );
	}

	/**
	 * Style dependencies for a carousel widget: its own CSS + shared Embla CSS.
	 *
	 * @return array<string>
	 */
	protected function carousel_style_depends(): array {
		return array( $this->get_css_handle(), self::CAROUSEL_HANDLE );
	}

	/**
	 * Script dependencies for a carousel widget: the shared Embla bundle only.
	 *
	 * @return array<string>
	 */
	protected function carousel_script_depends(): array {
		return array( self::CAROUSEL_HANDLE );
	}

	/**
	 * Shared carousel navigation STYLE controls.
	 *
	 * Emitted inside a widget's existing Navigation style section, after the
	 * arrow/dot colour controls, by every carousel widget — Testimonials,
	 * Reviews, Slides, LoopCarousel and MediaCarousel — because
	 * embla-carousel.css is a single file and these write its tokens.
	 *
	 * The two size controls floor at 44px in the control AND in CSS. A control
	 * minimum on its own is not enough: a demo can still write the CSS by hand,
	 * which is precisely how the 8x8 and 10x10 dots in the current demos got
	 * there.
	 *
	 * @return void
	 */
	protected function add_carousel_nav_style_controls(): void {
		$this->add_responsive_control(
			'arrow_size',
			array(
				'label'      => esc_html__( 'Arrow Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 44,
						'max' => 88,
					),
				),
				'condition'  => array(
					'carousel_arrows' => 'yes',
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' =>
						'--sweipe-carousel-arrow-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'dot_hit_area',
			array(
				'label'       => esc_html__( 'Dot Tap Target', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min' => 44,
						'max' => 72,
					),
				),
				'description' => esc_html__( 'Clickable area per dot. Never below 44px.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'carousel_dots' => 'yes',
				),
				'selectors'   => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-hit: max(44px, {{SIZE}}{{UNIT}});',
				),
			)
		);

		$this->add_control(
			'dot_shape',
			array(
				'label'                => esc_html__( 'Dot Shape', 'sweipe-widgets-for-elementor' ),
				'type'                 => Controls_Manager::SELECT,
				'default'              => 'circle',
				'options'              => array(
					'circle' => esc_html__( 'Circle', 'sweipe-widgets-for-elementor' ),
					'square' => esc_html__( 'Square', 'sweipe-widgets-for-elementor' ),
					'bar'    => esc_html__( 'Bar', 'sweipe-widgets-for-elementor' ),
				),
				'condition'            => array(
					'carousel_dots' => 'yes',
				),
				'selectors'            => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-radius: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'circle' => '999px',
					'square' => '0',
					'bar'    => '999px',
				),
			)
		);

		$this->add_control(
			'dot_shape_ratio',
			array(
				'label'     => esc_html__( 'Bar Length', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 1,
						'max'  => 6,
						'step' => 0.5,
					),
				),
				'default'   => array(
					'size' => 3,
				),
				'condition' => array(
					'carousel_dots' => 'yes',
					'dot_shape'     => 'bar',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-ratio: {{SIZE}};',
				),
			)
		);

		$this->add_responsive_control(
			'dot_gap',
			array(
				'label'      => esc_html__( 'Dot Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'condition'  => array(
					'carousel_dots' => 'yes',
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'dots_spacing',
			array(
				'label'      => esc_html__( 'Dots Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'condition'  => array(
					'carousel_dots' => 'yes',
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dots-spacing: {{SIZE}}{{UNIT}};',
				),
			)
		);
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe' );
	}

	/**
	 * Get CSS file handle for this widget.
	 *
	 * Strips 'sweipe-' prefix from widget name to match registered handles.
	 * e.g., 'sweipe-posts' becomes 'sweipe-elementor-posts'
	 *
	 * @return string
	 */
	protected function get_css_handle(): string {
		$name = str_replace( 'sweipe-', '', $this->get_name() );
		return 'sweipe-elementor-' . $name;
	}

	/**
	 * Get JS file handle for this widget.
	 *
	 * Strips 'sweipe-' prefix from widget name to match registered handles.
	 *
	 * @return string
	 */
	protected function get_js_handle(): string {
		$name = str_replace( 'sweipe-', '', $this->get_name() );
		return 'sweipe-elementor-' . $name;
	}

	/**
	 * Get style dependencies.
	 *
	 * @return array<string>
	 */
	public function get_style_depends(): array {
		return array( $this->get_css_handle() );
	}

	/**
	 * Add responsive columns control.
	 *
	 * @param string $id      Control ID.
	 * @param string $label   Control label.
	 * @param array  $config  Additional configuration.
	 * @return void
	 */
	protected function add_columns_control( string $id, string $label, array $config = array() ): void {
		$defaults = array(
			'label'          => $label,
			'type'           => Controls_Manager::SELECT,
			'default'        => '3',
			'tablet_default' => '2',
			'mobile_default' => '1',
			'options'        => array(
				'1' => '1',
				'2' => '2',
				'3' => '3',
				'4' => '4',
				'5' => '5',
				'6' => '6',
			),
			'selectors'      => array(
				'{{WRAPPER}} [data-sweipe-widget]' => '--sweipe-widget-columns: {{VALUE}};',
			),
		);

		$this->add_responsive_control( $id, array_merge( $defaults, $config ) );
	}

	/**
	 * Add gap control.
	 *
	 * @param string $id      Control ID.
	 * @param string $label   Control label.
	 * @param array  $config  Additional configuration.
	 * @return void
	 */
	protected function add_gap_control( string $id, string $label, array $config = array() ): void {
		$defaults = array(
			'label'          => $label,
			'type'           => Controls_Manager::SLIDER,
			'size_units'     => array( 'px', 'em', 'rem' ),
			'range'          => array(
				'px' => array(
					'min'  => 0,
					'max'  => 100,
					'step' => 1,
				),
				'em' => array(
					'min'  => 0,
					'max'  => 10,
					'step' => 0.1,
				),
			),
			'default'        => array(
				'unit' => 'px',
				'size' => 20,
			),
			'tablet_default' => array(
				'unit' => 'px',
				'size' => 15,
			),
			'mobile_default' => array(
				'unit' => 'px',
				'size' => 10,
			),
			'selectors'      => array(
				'{{WRAPPER}} [data-sweipe-widget]' => '--sweipe-widget-gap: {{SIZE}}{{UNIT}};',
			),
		);

		$this->add_responsive_control( $id, array_merge( $defaults, $config ) );
	}

	/**
	 * Register the unified Embla carousel behavior controls.
	 *
	 * Renders a single "Carousel" section shared by every carousel widget. The
	 * resulting settings feed get_embla_config() (behavioral JSON) and Elementor
	 * `selectors` (per-view / gap CSS variables consumed by embla-carousel.css).
	 *
	 * @param array $opts {
	 *     Which controls to include + their defaults.
	 *
	 *     @type bool   $per_view         Slides-per-view (responsive). Default true.
	 *     @type bool   $scroll           Slides-to-scroll. Default true.
	 *     @type bool   $align            Alignment. Default true.
	 *     @type bool   $gap              Gap. Default true.
	 *     @type bool   $hero             Hero (fade/speed/Ken Burns) extras. Default false.
	 *     @type string $per_view_default Desktop default for per-view. Default '3'.
	 *     @type string $autoplay_default '' (off) or 'yes'. Default ''.
	 *     @type string $loop_default     '' or 'yes'. Default 'yes'.
	 * }
	 * @return void
	 */
	protected function register_carousel_controls( array $opts = array() ): void {
		$opts = array_merge(
			array(
				'per_view'          => true,
				'scroll'            => true,
				'align'             => true,
				'gap'               => true,
				'hero'              => false,
				'per_view_default'  => '3',
				'autoplay_default'  => '',
				'loop_default'      => 'yes',
				'section_condition' => array(),
			),
			$opts
		);

		$section_args = array(
			'label' => __( 'Carousel', 'sweipe-widgets-for-elementor' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		);
		if ( ! empty( $opts['section_condition'] ) ) {
			$section_args['condition'] = $opts['section_condition'];
		}

		$this->start_controls_section( 'section_carousel', $section_args );

		if ( $opts['per_view'] ) {
			$this->add_responsive_control(
				'slides_per_view',
				array(
					'label'          => __( 'Slides Per View', 'sweipe-widgets-for-elementor' ),
					'type'           => Controls_Manager::SELECT,
					'default'        => $opts['per_view_default'],
					'tablet_default' => '2',
					'mobile_default' => '1',
					'options'        => array(
						'1' => '1',
						'2' => '2',
						'3' => '3',
						'4' => '4',
						'5' => '5',
						'6' => '6',
					),
					'selectors'      => array(
						'{{WRAPPER}} [data-embla]' => '--embla-cols: {{VALUE}};',
					),
				)
			);
		}

		if ( $opts['scroll'] ) {
			$this->add_control(
				'slides_to_scroll',
				array(
					'label'   => __( 'Slides To Scroll', 'sweipe-widgets-for-elementor' ),
					'type'    => Controls_Manager::NUMBER,
					'default' => 1,
					'min'     => 1,
					'max'     => 6,
				)
			);
		}

		if ( $opts['align'] ) {
			$this->add_control(
				'slide_align',
				array(
					'label'   => __( 'Alignment', 'sweipe-widgets-for-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'start',
					'options' => array(
						'start'  => __( 'Start', 'sweipe-widgets-for-elementor' ),
						'center' => __( 'Center', 'sweipe-widgets-for-elementor' ),
						'end'    => __( 'End', 'sweipe-widgets-for-elementor' ),
					),
				)
			);
		}

		if ( $opts['gap'] ) {
			$this->add_gap_control(
				'carousel_gap',
				__( 'Gap', 'sweipe-widgets-for-elementor' ),
				array(
					'selectors' => array(
						'{{WRAPPER}} [data-embla]' => '--embla-gap: {{SIZE}}{{UNIT}};',
					),
				)
			);
		}

		if ( $opts['hero'] ) {
			$this->add_control(
				'hero_transition',
				array(
					'label'   => __( 'Transition', 'sweipe-widgets-for-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'slide',
					'options' => array(
						'slide' => __( 'Slide', 'sweipe-widgets-for-elementor' ),
						'fade'  => __( 'Fade', 'sweipe-widgets-for-elementor' ),
					),
				)
			);

			$this->add_control(
				'hero_speed',
				array(
					'label'       => __( 'Animation Speed', 'sweipe-widgets-for-elementor' ),
					'description' => __( 'Lower is faster (Embla scroll duration).', 'sweipe-widgets-for-elementor' ),
					'type'        => Controls_Manager::SLIDER,
					'range'       => array(
						'px' => array(
							'min'  => 10,
							'max'  => 60,
							'step' => 1,
						),
					),
					'default'     => array(
						'size' => 25,
					),
				)
			);

			$this->add_control(
				'ken_burns',
				array(
					'label'        => __( 'Ken Burns Effect', 'sweipe-widgets-for-elementor' ),
					'type'         => Controls_Manager::SWITCHER,
					'default'      => '',
					'return_value' => 'yes',
				)
			);
		}

		$this->add_control(
			'carousel_loop',
			array(
				'label'        => __( 'Infinite Loop', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => $opts['loop_default'],
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'carousel_drag',
			array(
				'label'        => __( 'Drag / Swipe', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'carousel_autoplay',
			array(
				'label'        => __( 'Autoplay', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => $opts['autoplay_default'],
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'carousel_autoplay_delay',
			array(
				'label'     => __( 'Autoplay Delay (ms)', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 4000,
				'min'       => 1000,
				'max'       => 20000,
				'step'      => 500,
				'condition' => array(
					'carousel_autoplay' => 'yes',
				),
			)
		);

		$this->add_control(
			'carousel_pause_on_hover',
			array(
				'label'        => __( 'Pause On Hover', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'carousel_autoplay' => 'yes',
				),
			)
		);

		$this->add_control(
			'carousel_arrows',
			array(
				'label'        => __( 'Show Arrows', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'carousel_dots',
			array(
				'label'        => __( 'Show Dots', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Build the normalized `data-embla` JSON config from widget settings.
	 *
	 * @param array $settings Elementor settings_for_display.
	 * @param array $opts     Same shape flags as register_carousel_controls()
	 *                        (only 'scroll', 'align', 'hero' are read here).
	 * @return string JSON string for the data-embla attribute.
	 */
	protected function get_embla_config( array $settings, array $opts = array() ): string {
		$config = array(
			'loop'     => 'yes' === ( $settings['carousel_loop'] ?? 'yes' ),
			'drag'     => 'yes' === ( $settings['carousel_drag'] ?? 'yes' ),
			'nav'      => array(
				'arrows' => 'yes' === ( $settings['carousel_arrows'] ?? 'yes' ),
				'dots'   => 'yes' === ( $settings['carousel_dots'] ?? 'yes' ),
			),
			'autoplay' => array(
				'enabled'      => 'yes' === ( $settings['carousel_autoplay'] ?? '' ),
				'delay'        => (int) ( $settings['carousel_autoplay_delay'] ?? 4000 ),
				'pauseOnHover' => 'yes' === ( $settings['carousel_pause_on_hover'] ?? 'yes' ),
			),
		);

		if ( ! empty( $opts['scroll'] ) ) {
			$config['slidesToScroll'] = max( 1, (int) ( $settings['slides_to_scroll'] ?? 1 ) );
		}

		if ( ! empty( $opts['align'] ) ) {
			$config['align'] = $settings['slide_align'] ?? 'start';
		}

		if ( ! empty( $opts['hero'] ) ) {
			$config['fade']           = 'fade' === ( $settings['hero_transition'] ?? 'slide' );
			$config['duration']       = (int) ( $settings['hero_speed']['size'] ?? 25 );
			$config['align']          = 'center';
			$config['slidesToScroll'] = 1;
		}

		return (string) wp_json_encode( $config );
	}

	/**
	 * Render an inline chevron SVG.
	 *
	 * The Elementor icon font (eicons) is not guaranteed to be enqueued on the
	 * frontend, which used to leave carousel arrows as blank filled pills. An
	 * inline SVG inherits `currentColor`, so every existing arrow-colour control
	 * keeps working without depending on a webfont.
	 *
	 * @param string $direction Either `left` or `right`.
	 * @return void
	 */
	protected function render_chevron_icon( string $direction = 'right' ): void {
		$path = 'left' === $direction ? 'M15 18L9 12L15 6' : 'M9 6L15 12L9 18';
		?>
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr( $path ); ?>"></path></svg>
		<?php
	}

	/**
	 * Render the shared arrow buttons + dots container for a carousel.
	 *
	 * @param array $settings Elementor settings_for_display.
	 * @return void
	 */
	protected function render_carousel_nav( array $settings ): void {
		if ( 'yes' === ( $settings['carousel_arrows'] ?? 'yes' ) ) {
			?>
			<button type="button" data-embla-prev aria-label="<?php esc_attr_e( 'Previous', 'sweipe-widgets-for-elementor' ); ?>">
				<?php $this->render_chevron_icon( 'left' ); ?>
			</button>
			<button type="button" data-embla-next aria-label="<?php esc_attr_e( 'Next', 'sweipe-widgets-for-elementor' ); ?>">
				<?php $this->render_chevron_icon( 'right' ); ?>
			</button>
			<?php
		}

		if ( 'yes' === ( $settings['carousel_dots'] ?? 'yes' ) ) {
			echo '<div data-embla-dots></div>';
		}
	}

	/**
	 * Add typography section.
	 *
	 * @param string $section_id Section ID.
	 * @param string $label      Section label.
	 * @param string $selector   CSS selector.
	 * @return void
	 */
	protected function add_typography_section( string $section_id, string $label, string $selector ): void {
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $section_id . '_typography',
				'label'    => $label,
				'selector' => '{{WRAPPER}} ' . $selector,
			)
		);
	}

	/**
	 * Add color control.
	 *
	 * @param string $id       Control ID.
	 * @param string $label    Control label.
	 * @param string $selector CSS selector.
	 * @param string $property CSS property.
	 * @param string $default  Default color.
	 * @return void
	 */
	protected function add_color_control( string $id, string $label, string $selector, string $property = 'color', string $default = '' ): void {
		$this->add_control(
			$id,
			array(
				'label'     => $label,
				'type'      => Controls_Manager::COLOR,
				'default'   => $default,
				'selectors' => array(
					'{{WRAPPER}} ' . $selector => $property . ': {{VALUE}};',
				),
			)
		);
	}

	/**
	 * Add background color control.
	 *
	 * @param string $id       Control ID.
	 * @param string $label    Control label.
	 * @param string $selector CSS selector.
	 * @param string $default  Default color.
	 * @return void
	 */
	protected function add_background_control( string $id, string $label, string $selector, string $default = '' ): void {
		$this->add_color_control( $id, $label, $selector, 'background-color', $default );
	}

	/**
	 * Add padding control.
	 *
	 * @param string $id       Control ID.
	 * @param string $label    Control label.
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function add_padding_control( string $id, string $label, string $selector ): void {
		$this->add_responsive_control(
			$id,
			array(
				'label'      => $label,
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} ' . $selector => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
	}

	/**
	 * Add margin control.
	 *
	 * @param string $id       Control ID.
	 * @param string $label    Control label.
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function add_margin_control( string $id, string $label, string $selector ): void {
		$this->add_responsive_control(
			$id,
			array(
				'label'      => $label,
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} ' . $selector => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
	}

	/**
	 * Add border control.
	 *
	 * @param string $id       Control ID.
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function add_border_control( string $id, string $selector ): void {
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => $id,
				'selector' => '{{WRAPPER}} ' . $selector,
			)
		);
	}

	/**
	 * Add border radius control.
	 *
	 * @param string $id       Control ID.
	 * @param string $label    Control label.
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function add_border_radius_control( string $id, string $label, string $selector ): void {
		$this->add_responsive_control(
			$id,
			array(
				'label'      => $label,
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} ' . $selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
	}

	/**
	 * Add box shadow control.
	 *
	 * @param string $id       Control ID.
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function add_box_shadow_control( string $id, string $selector ): void {
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => $id,
				'selector' => '{{WRAPPER}} ' . $selector,
			)
		);
	}

	/**
	 * Add heading separator.
	 *
	 * @param string $id    Control ID.
	 * @param string $label Heading label.
	 * @return void
	 */
	protected function add_heading( string $id, string $label ): void {
		$this->add_control(
			$id,
			array(
				'label'     => $label,
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
	}

	/**
	 * Get post types for select control.
	 *
	 * @return array<string, string>
	 */
	protected function get_post_types(): array {
		$post_types = get_post_types(
			array(
				'public' => true,
			),
			'objects'
		);

		$options = array();

		foreach ( $post_types as $post_type ) {
			if ( 'attachment' === $post_type->name ) {
				continue;
			}
			$options[ $post_type->name ] = $post_type->label;
		}

		return $options;
	}

	/**
	 * Get taxonomy terms for select control.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array<string, string>
	 */
	protected function get_taxonomy_terms( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);

		$options = array();

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			foreach ( $terms as $term ) {
				$options[ $term->term_id ] = $term->name;
			}
		}

		return $options;
	}

	/**
	 * Allowed HTML for wp_kses() when a widget prints markup it assembled itself.
	 *
	 * The post-content rules plus the two families that list strips: form controls
	 * (the review form) and inline SVG (the static glyphs). Values inside these
	 * fragments are escaped as they are built; running the finished fragment
	 * through kses is the late-escaping pass at the point of output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected static function html_allowed(): array {
		$allowed = wp_kses_allowed_html( 'post' );

		$allowed['form'] = array(
			'action'     => true,
			'method'     => true,
			'name'       => true,
			'id'         => true,
			'class'      => true,
			'novalidate' => true,
			'hidden'     => true,
			'target'     => true,
			'role'       => true,
		);

		$allowed['input'] = array(
			'type'         => true,
			'name'         => true,
			'value'        => true,
			'id'           => true,
			'class'        => true,
			'required'     => true,
			'checked'      => true,
			'disabled'     => true,
			'readonly'     => true,
			'placeholder'  => true,
			'autocomplete' => true,
			'autofocus'    => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'maxlength'    => true,
			'size'         => true,
			'pattern'      => true,
			'accept'       => true,
			'multiple'     => true,
			'inputmode'    => true,
			'dir'          => true,
			'spellcheck'   => true,
			'list'         => true,
			'hidden'       => true,
		);

		$allowed['select'] = array(
			'name'         => true,
			'id'           => true,
			'class'        => true,
			'required'     => true,
			'multiple'     => true,
			'disabled'     => true,
			'size'         => true,
			'autocomplete' => true,
		);

		$allowed['option'] = array(
			'value'    => true,
			'label'    => true,
			'selected' => true,
			'disabled' => true,
			'class'    => true,
		);

		$allowed['optgroup'] = array(
			'label'    => true,
			'disabled' => true,
		);

		$allowed['textarea'] = array_merge(
			$allowed['textarea'] ?? array(),
			array(
				'placeholder' => true,
				'maxlength'   => true,
				'wrap'        => true,
				'required'    => true,
				'readonly'    => true,
			)
		);

		$allowed['bdi']  = array();
		$allowed['data'] = array(
			'value'  => true,
			'class'  => true,
			'id'     => true,
			'data-*' => true,
		);

		/*
		 * The post list carries aria attributes element by element, and wp_kses has no
		 * `aria-*` wildcard (only data-*), so the ones the shared markup uses are merged
		 * into every element here rather than restated per tag.
		 */
		$aria = array(
			'aria-describedby' => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-hidden'      => true,
			'aria-invalid'     => true,
			'aria-required'    => true,
			'aria-live'        => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-current'     => true,
			'aria-pressed'     => true,
			'aria-atomic'      => true,
			'aria-busy'        => true,
			'aria-selected'    => true,
			'aria-disabled'    => true,
			'aria-valuemin'    => true,
			'aria-valuemax'    => true,
			'aria-valuenow'    => true,
			'aria-valuetext'   => true,
			'role'             => true,
		);

		$allowed = array_merge( $allowed, self::svg_allowed() );

		foreach ( $allowed as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( (array) $attributes, $aria );
		}

		return $allowed;
	}

	/**
	 * Allowed SVG elements and attributes for wp_kses().
	 *
	 * Attribute names are lower-cased because that is how wp_kses compares them;
	 * the HTML parser restores the camel-cased SVG names (viewBox) when the page
	 * is parsed, so an inline glyph still scales.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected static function svg_allowed(): array {
		return array(
			'svg'      => array(
				'class'               => true,
				'width'               => true,
				'height'              => true,
				'viewbox'             => true,
				'fill'                => true,
				'stroke'              => true,
				'stroke-width'        => true,
				'stroke-linecap'      => true,
				'stroke-linejoin'     => true,
				'xmlns'               => true,
				'aria-hidden'         => true,
				'aria-label'          => true,
				'role'                => true,
				'focusable'           => true,
				'preserveaspectratio' => true,
			),
			'path'     => array(
				'd'               => true,
				'fill'            => true,
				'fill-rule'       => true,
				'clip-rule'       => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'opacity'         => true,
			),
			'circle'   => array(
				'cx'           => true,
				'cy'           => true,
				'r'            => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
			),
			'ellipse'  => array(
				'cx'           => true,
				'cy'           => true,
				'rx'           => true,
				'ry'           => true,
				'fill'         => true,
				'stroke'       => true,
			),
			'rect'     => array(
				'x'            => true,
				'y'            => true,
				'width'        => true,
				'height'       => true,
				'rx'           => true,
				'ry'           => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
			),
			'line'     => array(
				'x1'              => true,
				'y1'              => true,
				'x2'              => true,
				'y2'              => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
			),
			'polyline' => array(
				'points'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'polygon'  => array(
				'points' => true,
				'fill'   => true,
				'stroke' => true,
			),
			'g'        => array(
				'fill'      => true,
				'stroke'    => true,
				'transform' => true,
				'opacity'   => true,
			),
			'use'      => array(
				'href'   => true,
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
			),
			'defs'     => array(),
			'title'    => array(),
		);
	}
}
