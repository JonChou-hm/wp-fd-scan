<?php
/**
 * Slides Widget
 *
 * Elementor widget for content sliders/carousels.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class SlidesWidget
 *
 * Slides widget for Elementor.
 */
class SlidesWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-slides';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Slides', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-slides';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'slides', 'slider', 'carousel', 'hero', 'banner' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return $this->carousel_script_depends();
	}

	/**
	 * Get style dependencies (widget CSS + shared Embla structure CSS).
	 *
	 * @return array<string>
	 */
	public function get_style_depends(): array {
		return $this->carousel_style_depends();
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_slides_controls();
		$this->register_carousel_controls(
			array(
				'per_view'         => false,
				'scroll'           => false,
				'align'            => false,
				'gap'              => false,
				'hero'             => true,
				'autoplay_default' => 'yes',
				'loop_default'     => 'yes',
			)
		);
		$this->register_slide_style_controls();
		$this->register_content_style_controls();
		$this->register_navigation_style_controls();
	}

	/**
	 * Register slides controls.
	 *
	 * @return void
	 */
	private function register_slides_controls(): void {
		$this->start_controls_section(
			'section_slides',
			array(
				'label' => esc_html__( 'Slides', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'background_image',
			array(
				'label'   => esc_html__( 'Background Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => \Elementor\Utils::get_placeholder_image_src(),
				),
			)
		);

		$repeater->add_control(
			'background_overlay',
			array(
				'label'   => esc_html__( 'Background Overlay', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::COLOR,
				'default' => 'rgba(0, 0, 0, 0.4)',
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Slide Title', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Slide description goes here. Add compelling text that encourages visitors to take action.', 'sweipe-widgets-for-elementor' ),
				'rows'    => 4,
			)
		);

		$repeater->add_control(
			'button_text',
			array(
				'label'   => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Learn More', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'button_link',
			array(
				'label'       => esc_html__( 'Button Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'content_position',
			array(
				'label'   => esc_html__( 'Content Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'top-left'      => esc_html__( 'Top Left', 'sweipe-widgets-for-elementor' ),
					'top-center'    => esc_html__( 'Top Center', 'sweipe-widgets-for-elementor' ),
					'top-right'     => esc_html__( 'Top Right', 'sweipe-widgets-for-elementor' ),
					'center-left'   => esc_html__( 'Center Left', 'sweipe-widgets-for-elementor' ),
					'center-center' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
					'center-right'  => esc_html__( 'Center Right', 'sweipe-widgets-for-elementor' ),
					'bottom-left'   => esc_html__( 'Bottom Left', 'sweipe-widgets-for-elementor' ),
					'bottom-center' => esc_html__( 'Bottom Center', 'sweipe-widgets-for-elementor' ),
					'bottom-right'  => esc_html__( 'Bottom Right', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'center-center',
			)
		);

		$this->add_control(
			'slides',
			array(
				'label'       => esc_html__( 'Slides', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'title'       => esc_html__( 'Welcome to Our Website', 'sweipe-widgets-for-elementor' ),
						'description' => esc_html__( 'We create amazing digital experiences that help your business grow.', 'sweipe-widgets-for-elementor' ),
						'button_text' => esc_html__( 'Get Started', 'sweipe-widgets-for-elementor' ),
					),
					array(
						'title'       => esc_html__( 'Professional Services', 'sweipe-widgets-for-elementor' ),
						'description' => esc_html__( 'Our team of experts is ready to help you achieve your goals.', 'sweipe-widgets-for-elementor' ),
						'button_text' => esc_html__( 'Learn More', 'sweipe-widgets-for-elementor' ),
					),
					array(
						'title'       => esc_html__( 'Contact Us Today', 'sweipe-widgets-for-elementor' ),
						'description' => esc_html__( 'Ready to start your next project? Let\'s talk about your ideas.', 'sweipe-widgets-for-elementor' ),
						'button_text' => esc_html__( 'Contact', 'sweipe-widgets-for-elementor' ),
					),
				),
				'title_field' => '{{{ title }}}',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register slide style controls.
	 *
	 * @return void
	 */
	private function register_slide_style_controls(): void {
		$this->start_controls_section(
			'section_slide_style',
			array(
				'label' => esc_html__( 'Slides', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'slider_height',
			array(
				'label'      => esc_html__( 'Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 1000,
					),
					'vh' => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 500,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="slides"]' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'background_size',
			array(
				'label'     => esc_html__( 'Background Size', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'cover'   => esc_html__( 'Cover', 'sweipe-widgets-for-elementor' ),
					'contain' => esc_html__( 'Contain', 'sweipe-widgets-for-elementor' ),
					'auto'    => esc_html__( 'Auto', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => 'cover',
				'selectors' => array(
					'{{WRAPPER}} [data-slide-background] img' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'background_position',
			array(
				'label'     => esc_html__( 'Background Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'center center' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
					'top center'    => esc_html__( 'Top', 'sweipe-widgets-for-elementor' ),
					'bottom center' => esc_html__( 'Bottom', 'sweipe-widgets-for-elementor' ),
					'left center'   => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
					'right center'  => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => 'center center',
				'selectors' => array(
					'{{WRAPPER}} [data-slide-background] img' => 'object-position: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register content style controls.
	 *
	 * @return void
	 */
	private function register_content_style_controls(): void {
		$this->start_controls_section(
			'section_content_style',
			array(
				'label' => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'content_max_width',
			array(
				'label'      => esc_html__( 'Content Max Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 1200,
					),
					'%'  => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 700,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-slide-content]' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_padding_control(
			'content_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-slide-content]'
		);

		$this->add_heading( 'title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-slide-title]',
			'color',
			'#ffffff'
		);

		$this->add_typography_section(
			'title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-slide-title]'
		);

		$this->add_responsive_control(
			'title_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-slide-title]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_heading( 'description_heading', esc_html__( 'Description', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'description_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-slide-description]',
			'color',
			'rgba(255, 255, 255, 0.9)'
		);

		$this->add_typography_section(
			'description',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-slide-description]'
		);

		$this->add_responsive_control(
			'description_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 30,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-slide-description]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_heading( 'button_heading', esc_html__( 'Button', 'sweipe-widgets-for-elementor' ) );

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#000000',
				'selectors' => array(
					'{{WRAPPER}} [data-slide-button]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-slide-button]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_hover_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-slide-button]:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_hover_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-slide-button]:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-slide-button]'
		);

		$this->add_responsive_control(
			'button_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'separator'  => 'before',
				'default'    => array(
					'top'    => 14,
					'right'  => 32,
					'bottom' => 14,
					'left'   => 32,
					'unit'   => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-slide-button]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-slide-button]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register navigation style controls.
	 *
	 * @return void
	 */
	private function register_navigation_style_controls(): void {
		$this->start_controls_section(
			'section_navigation_style',
			array(
				'label' => esc_html__( 'Navigation', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_heading( 'arrows_heading', esc_html__( 'Arrows', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'arrow_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'color: {{VALUE}};',
				),
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'arrow_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.3)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		$this->add_heading( 'dots_heading', esc_html__( 'Dots', 'sweipe-widgets-for-elementor' ) );

		$this->add_responsive_control(
			'dot_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 6,
						'max' => 20,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-size: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'carousel_dots' => 'yes',
				),
			)
		);

		$this->add_control(
			'dot_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(255, 255, 255, 0.5)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-bg: {{VALUE}};',
				),
				'condition' => array(
					'carousel_dots' => 'yes',
				),
			)
		);

		$this->add_control(
			'dot_active_color',
			array(
				'label'     => esc_html__( 'Active Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-active-bg: {{VALUE}};',
				),
				'condition' => array(
					'carousel_dots' => 'yes',
				),
			)
		);

		// Shared carousel nav style controls (arrow size, dot tap target, shape,
		// gap, spacing) — they write embla-carousel.css tokens, so they belong to
		// every carousel widget, not to this one.
		$this->add_carousel_nav_style_controls();

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$slides    = $settings['slides'] ?? array();
		$ken_burns = 'yes' === ( $settings['ken_burns'] ?? '' );

		if ( empty( $slides ) ) {
			return;
		}

		$carousel_opts = array( 'hero' => true );
		?>
		<div data-sweipe-widget="slides"
			data-embla="<?php echo esc_attr( $this->get_embla_config( $settings, $carousel_opts ) ); ?>"
			<?php if ( $ken_burns ) : ?>
				data-ken-burns="true"
			<?php endif; ?>
		>
			<div data-embla-viewport>
				<div data-embla-container>
					<?php foreach ( $slides as $index => $slide ) : ?>
						<?php
						$bg_image    = $slide['background_image']['url'] ?? '';
						$bg_overlay  = $slide['background_overlay'] ?? 'rgba(0, 0, 0, 0.4)';
						$position    = $slide['content_position'] ?? 'center-center';
						$button_link = $slide['button_link'] ?? array();
						?>
						<div data-embla-slide data-position="<?php echo esc_attr( $position ); ?>">
							<div data-slide-background>
								<?php if ( $bg_image ) : ?>
									<img src="<?php echo esc_url( $bg_image ); ?>"
										alt="<?php echo esc_attr( $slide['title'] ?? '' ); ?>"
										loading="<?php echo 0 === $index ? 'eager' : 'lazy'; ?>" />
								<?php endif; ?>
								<div data-slide-overlay style="background-color: <?php echo esc_attr( $bg_overlay ); ?>;"></div>
							</div>

							<div data-slide-content>
								<?php if ( ! empty( $slide['title'] ) ) : ?>
									<h2 data-slide-title><?php echo esc_html( $slide['title'] ); ?></h2>
								<?php endif; ?>

								<?php if ( ! empty( $slide['description'] ) ) : ?>
									<p data-slide-description><?php echo esc_html( $slide['description'] ); ?></p>
								<?php endif; ?>

								<?php if ( ! empty( $slide['button_text'] ) ) : ?>
									<?php if ( ! empty( $button_link['url'] ) ) : ?>
										<a href="<?php echo esc_url( $button_link['url'] ); ?>"
											data-slide-button
											<?php if ( ! empty( $button_link['is_external'] ) ) : ?>
												target="_blank"
											<?php endif; ?>
											<?php if ( ! empty( $button_link['nofollow'] ) ) : ?>
												rel="nofollow"
											<?php endif; ?>
										>
											<?php echo esc_html( $slide['button_text'] ); ?>
										</a>
									<?php else : ?>
										<span data-slide-button><?php echo esc_html( $slide['button_text'] ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<?php
			if ( count( $slides ) > 1 ) {
				$this->render_carousel_nav( $settings );
			}
			?>
		</div>
		<?php
	}
}
