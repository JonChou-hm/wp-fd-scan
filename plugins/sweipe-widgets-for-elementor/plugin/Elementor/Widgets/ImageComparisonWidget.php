<?php
/**
 * Image Comparison Widget
 *
 * Elementor widget for before/after image comparison with slider.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class ImageComparisonWidget
 *
 * Image comparison widget for Elementor.
 */
class ImageComparisonWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-image-comparison';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Image Comparison', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-image-before-after';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'image', 'comparison', 'before', 'after', 'slider' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_labels_controls();
		$this->register_slider_controls();
		$this->register_container_style_controls();
		$this->register_handle_style_controls();
		$this->register_labels_style_controls();
	}

	/**
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_images',
			array(
				'label' => esc_html__( 'Images', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'before_image',
			array(
				'label'   => esc_html__( 'Before Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => \Elementor\Utils::get_placeholder_image_src(),
				),
			)
		);

		$this->add_control(
			'after_image',
			array(
				'label'   => esc_html__( 'After Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => \Elementor\Utils::get_placeholder_image_src(),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register labels controls.
	 *
	 * @return void
	 */
	private function register_labels_controls(): void {
		$this->start_controls_section(
			'section_labels',
			array(
				'label' => esc_html__( 'Labels', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_labels',
			array(
				'label'        => esc_html__( 'Show Labels', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'before_label',
			array(
				'label'     => esc_html__( 'Before Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Before', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_labels' => 'yes',
				),
			)
		);

		$this->add_control(
			'after_label',
			array(
				'label'     => esc_html__( 'After Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'After', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_labels' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register slider controls.
	 *
	 * @return void
	 */
	private function register_slider_controls(): void {
		$this->start_controls_section(
			'section_slider',
			array(
				'label' => esc_html__( 'Slider Settings', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'initial_position',
			array(
				'label'   => esc_html__( 'Initial Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SLIDER,
				'range'   => array(
					'px' => array(
						'min'  => 0,
						'max'  => 100,
						'step' => 1,
					),
				),
				'default' => array(
					'size' => 50,
				),
			)
		);

		$this->add_control(
			'orientation',
			array(
				'label'   => esc_html__( 'Orientation', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal', 'sweipe-widgets-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'horizontal',
			)
		);

		$this->add_control(
			'handle_style',
			array(
				'label'   => esc_html__( 'Handle Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'circle' => esc_html__( 'Circle', 'sweipe-widgets-for-elementor' ),
					'line'   => esc_html__( 'Line', 'sweipe-widgets-for-elementor' ),
					'arrows' => esc_html__( 'Arrows', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'circle',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register container style controls.
	 *
	 * @return void
	 */
	private function register_container_style_controls(): void {
		$this->start_controls_section(
			'section_container_style',
			array(
				'label' => esc_html__( 'Container', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_border_radius_control(
			'container_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-comparison-container]'
		);

		$this->add_box_shadow_control( 'container_shadow', '[data-comparison-container]' );

		$this->end_controls_section();
	}

	/**
	 * Register handle style controls.
	 *
	 * @return void
	 */
	private function register_handle_style_controls(): void {
		$this->start_controls_section(
			'section_handle_style',
			array(
				'label' => esc_html__( 'Handle', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'handle_color',
			array(
				'label'     => esc_html__( 'Handle Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-comparison-handle]' => '--handle-color: {{VALUE}};',
					'{{WRAPPER}} [data-handle-line]'       => 'background-color: {{VALUE}};',
					'{{WRAPPER}} [data-handle-icon]'       => 'background-color: {{VALUE}};',
					'{{WRAPPER}} [data-handle-icon] svg'   => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'handle_icon_color',
			array(
				'label'     => esc_html__( 'Handle Icon Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#000000',
				'selectors' => array(
					'{{WRAPPER}} [data-handle-icon] svg' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'handle_size',
			array(
				'label'      => esc_html__( 'Handle Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 80,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 48,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-handle-icon]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'handle_line_width',
			array(
				'label'      => esc_html__( 'Line Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 10,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 3,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="image-comparison"][data-orientation="horizontal"] [data-handle-line]' => 'width: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-sweipe-widget="image-comparison"][data-orientation="vertical"] [data-handle-line]' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register labels style controls.
	 *
	 * @return void
	 */
	private function register_labels_style_controls(): void {
		$this->start_controls_section(
			'section_labels_style',
			array(
				'label'     => esc_html__( 'Labels', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_labels' => 'yes',
				),
			)
		);

		$this->add_control(
			'label_overlay_color',
			array(
				'label'       => esc_html__( 'Overlay Color', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				// Round-11 (#185): no default. A default is written into the page CSS by
				// Elementor and used to pin the label to a 50% scrim, which is not an
				// AA-safe background over an arbitrary photograph. Left empty, the label
				// falls back to --sweipe-compare-label-bg (a solid rgba(0,0,0,.72) pill),
				// which a theme or demo can override from wp_head.
				'default'     => '',
				'description' => esc_html__( 'Leave empty to use the theme token --sweipe-compare-label-bg (a solid pill that keeps the label readable over any image).', 'sweipe-widgets-for-elementor' ),
				'selectors' => array(
					'{{WRAPPER}} [data-comparison-label]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_color_control(
			'label_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-comparison-label]',
			'color',
			''
		);

		$this->add_typography_section(
			'label',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-comparison-label]'
		);

		$this->add_responsive_control(
			'label_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array(
					'top'    => 8,
					'right'  => 16,
					'bottom' => 8,
					'left'   => 16,
					'unit'   => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-comparison-label]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_border_radius_control(
			'label_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-comparison-label]'
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$before_image    = $settings['before_image']['url'] ?? '';
		$after_image     = $settings['after_image']['url'] ?? '';
		$before_label    = $settings['before_label'] ?? esc_html__( 'Before', 'sweipe-widgets-for-elementor' );
		$after_label     = $settings['after_label'] ?? esc_html__( 'After', 'sweipe-widgets-for-elementor' );
		$show_labels     = 'yes' === $settings['show_labels'];
		$initial_pos     = $settings['initial_position']['size'] ?? 50;
		$orientation     = $settings['orientation'] ?? 'horizontal';
		$handle_style    = $settings['handle_style'] ?? 'circle';
		$is_horizontal   = 'horizontal' === $orientation;

		// Calculate clip-path based on orientation and initial position.
		$clip_path = $is_horizontal
			? 'inset(0 ' . ( 100 - $initial_pos ) . '% 0 0)'
			: 'inset(0 0 ' . ( 100 - $initial_pos ) . '% 0)';

		// Handle position style.
		$handle_pos = $is_horizontal
			? 'left: ' . $initial_pos . '%'
			: 'top: ' . $initial_pos . '%';

		?>
		<div data-sweipe-widget="image-comparison"
			data-orientation="<?php echo esc_attr( $orientation ); ?>"
			data-handle-style="<?php echo esc_attr( $handle_style ); ?>"
			data-initial-position="<?php echo esc_attr( $initial_pos ); ?>"
			role="img"
			aria-label="<?php echo esc_attr__( 'Image comparison slider', 'sweipe-widgets-for-elementor' ); ?>">
			<div data-comparison-container>
				<div data-comparison-before style="clip-path: <?php echo esc_attr( $clip_path ); ?>;">
					<?php if ( $before_image ) : ?>
						<img src="<?php echo esc_url( $before_image ); ?>"
							alt="<?php echo esc_attr( $before_label ); ?>"
							draggable="false" />
					<?php endif; ?>
					<?php if ( $show_labels && $before_label ) : ?>
						<span data-comparison-label="before"><?php echo esc_html( $before_label ); ?></span>
					<?php endif; ?>
				</div>
				<div data-comparison-after>
					<?php if ( $after_image ) : ?>
						<img src="<?php echo esc_url( $after_image ); ?>"
							alt="<?php echo esc_attr( $after_label ); ?>"
							draggable="false" />
					<?php endif; ?>
					<?php if ( $show_labels && $after_label ) : ?>
						<span data-comparison-label="after"><?php echo esc_html( $after_label ); ?></span>
					<?php endif; ?>
				</div>
				<div data-comparison-handle
					style="<?php echo esc_attr( $handle_pos ); ?>;"
					role="slider"
					aria-label="<?php echo esc_attr__( 'Comparison slider handle', 'sweipe-widgets-for-elementor' ); ?>"
					aria-valuenow="<?php echo esc_attr( $initial_pos ); ?>"
					aria-valuemin="0"
					aria-valuemax="100"
					tabindex="0">
					<div data-handle-line></div>
					<div data-handle-icon>
						<?php $this->render_handle_icon( $handle_style, $is_horizontal ); ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render handle icon based on style.
	 *
	 * @param string $style         Handle style.
	 * @param bool   $is_horizontal Whether orientation is horizontal.
	 * @return void
	 */
	private function render_handle_icon( string $style, bool $is_horizontal ): void {
		switch ( $style ) {
			case 'arrows':
				if ( $is_horizontal ) {
					?>
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M18 8l4 4-4 4"/>
						<path d="M6 8l-4 4 4 4"/>
					</svg>
					<?php
				} else {
					?>
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M8 6l4-4 4 4"/>
						<path d="M8 18l4 4 4-4"/>
					</svg>
					<?php
				}
				break;

			case 'line':
				// No icon for line style.
				break;

			case 'circle':
			default:
				if ( $is_horizontal ) {
					?>
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M15 18l-6-6 6-6"/>
						<path d="M9 18l6-6-6-6"/>
					</svg>
					<?php
				} else {
					?>
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M18 15l-6-6-6 6"/>
						<path d="M18 9l-6 6-6-6"/>
					</svg>
					<?php
				}
				break;
		}
	}
}
