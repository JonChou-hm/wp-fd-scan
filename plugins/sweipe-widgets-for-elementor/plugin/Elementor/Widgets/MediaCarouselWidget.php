<?php
/**
 * Media Carousel Widget
 *
 * Elementor widget for image/video carousels.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class MediaCarouselWidget
 *
 * Media carousel widget for Elementor.
 */
class MediaCarouselWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-media-carousel';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Media Carousel', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-media-carousel';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'media', 'carousel', 'slider', 'gallery' );
	}

	/**
	 * Get script dependencies (shared Embla bundle).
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
		$this->register_content_controls();
		$this->register_carousel_controls(
			array(
				'per_view'         => true,
				'scroll'           => true,
				'align'            => true,
				'gap'              => true,
				'per_view_default' => '3',
				'autoplay_default' => '',
				'loop_default'     => 'yes',
			)
		);
		$this->register_slides_style_controls();
		$this->register_navigation_style_controls();
		$this->register_dots_style_controls();
	}

	/**
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_gallery',
			array(
				'label' => esc_html__( 'Gallery', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'gallery',
			array(
				'label'   => esc_html__( 'Add Images', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::GALLERY,
				'default' => array(),
			)
		);

		$this->add_control(
			'link_to',
			array(
				'label'   => esc_html__( 'Link To', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'   => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'media'  => esc_html__( 'Media File', 'sweipe-widgets-for-elementor' ),
					'custom' => esc_html__( 'Custom URL', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'none',
			)
		);

		$this->add_control(
			'custom_link',
			array(
				'label'       => esc_html__( 'Custom Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'link_to' => 'custom',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register slides style controls.
	 *
	 * @return void
	 */
	private function register_slides_style_controls(): void {
		$this->start_controls_section(
			'section_slides_style',
			array(
				'label' => esc_html__( 'Slides', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'slide_height',
			array(
				'label'      => esc_html__( 'Slide Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 800,
					),
					'vh' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 300,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="media-carousel"]' => '--carousel-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'slide_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-slide]' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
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
				'label'     => esc_html__( 'Navigation', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		$this->start_controls_tabs( 'arrow_tabs' );

		$this->start_controls_tab(
			'arrow_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'arrow_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.5)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'arrow_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'arrow_hover_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev]:hover, {{WRAPPER}} [data-embla-next]:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_hover_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.8)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev]:hover, {{WRAPPER}} [data-embla-next]:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	/**
	 * Register dots style controls.
	 *
	 * @return void
	 */
	private function register_dots_style_controls(): void {
		$this->start_controls_section(
			'section_dots_style',
			array(
				'label'     => esc_html__( 'Dots', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'carousel_dots' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'dot_size',
			array(
				'label'      => esc_html__( 'Dot Size', 'sweipe-widgets-for-elementor' ),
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
			)
		);

		$this->add_control(
			'dot_color',
			array(
				'label'     => esc_html__( 'Dot Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.3)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dot_active_color',
			array(
				'label'     => esc_html__( 'Active Dot Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-active-bg: {{VALUE}};',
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

		$gallery     = $settings['gallery'] ?? array();
		$link_to     = $settings['link_to'] ?? 'none';
		$custom_link = $settings['custom_link'] ?? array();

		if ( empty( $gallery ) ) {
			return;
		}

		$carousel_opts = array(
			'scroll' => true,
			'align'  => true,
		);
		?>
		<div data-sweipe-widget="media-carousel" data-embla="<?php echo esc_attr( $this->get_embla_config( $settings, $carousel_opts ) ); ?>">

			<div data-embla-viewport>
				<div data-embla-container>
					<?php foreach ( $gallery as $index => $image ) : ?>
						<?php
						$image_url = $image['url'] ?? '';
						$image_id  = $image['id'] ?? 0;
						$image_alt = '';
						$full_url  = $image_url;

						if ( $image_id ) {
							$image_alt  = get_post_meta( $image_id, '_wp_attachment_image_alt', true );
							$full_image = wp_get_attachment_image_src( $image_id, 'full' );
							if ( $full_image ) {
								$full_url = $full_image[0];
							}
						}
						?>
						<div data-embla-slide>
							<?php if ( 'media' === $link_to ) : ?>
								<a href="<?php echo esc_url( $full_url ); ?>"
									data-lightbox="sweipe-carousel-<?php echo esc_attr( $this->get_id() ); ?>"
									title="<?php echo esc_attr( $image_alt ); ?>">
							<?php elseif ( 'custom' === $link_to && ! empty( $custom_link['url'] ) ) : ?>
								<a href="<?php echo esc_url( $custom_link['url'] ); ?>"
									<?php if ( ! empty( $custom_link['is_external'] ) ) : ?>
										target="_blank"
									<?php endif; ?>
									<?php if ( ! empty( $custom_link['nofollow'] ) ) : ?>
										rel="nofollow"
									<?php endif; ?>
								>
							<?php endif; ?>

							<?php if ( $image_url ) : ?>
								<img src="<?php echo esc_url( $image_url ); ?>"
									alt="<?php echo esc_attr( $image_alt ); ?>"
									loading="<?php echo 0 === $index ? 'eager' : 'lazy'; ?>" />
							<?php endif; ?>

							<?php if ( 'media' === $link_to || ( 'custom' === $link_to && ! empty( $custom_link['url'] ) ) ) : ?>
								</a>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<?php
			if ( count( $gallery ) > 1 ) {
				$this->render_carousel_nav( $settings );
			}
			?>
		</div>
		<?php
	}
}
