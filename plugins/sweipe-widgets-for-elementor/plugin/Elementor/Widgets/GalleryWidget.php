<?php
/**
 * Gallery Widget
 *
 * Elementor widget for image galleries with filtering.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class GalleryWidget
 *
 * Gallery widget for Elementor.
 */
class GalleryWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-gallery';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Gallery', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-gallery-masonry';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'gallery', 'images', 'photos', 'masonry', 'lightbox' );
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
		$this->register_filter_controls();
		$this->register_layout_style_controls();
		$this->register_image_style_controls();
		$this->register_overlay_style_controls();
		$this->register_filter_style_controls();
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

		$repeater = new Repeater();

		$repeater->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => \Elementor\Utils::get_placeholder_image_src(),
				),
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => '',
				'rows'    => 3,
			)
		);

		$repeater->add_control(
			'category',
			array(
				'label'       => esc_html__( 'Category', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Used for filtering. Comma-separate for multiple categories.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Custom Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'gallery_items',
			array(
				'label'       => esc_html__( 'Gallery Items', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'title'    => esc_html__( 'Image 1', 'sweipe-widgets-for-elementor' ),
						'category' => 'nature',
					),
					array(
						'title'    => esc_html__( 'Image 2', 'sweipe-widgets-for-elementor' ),
						'category' => 'architecture',
					),
					array(
						'title'    => esc_html__( 'Image 3', 'sweipe-widgets-for-elementor' ),
						'category' => 'nature',
					),
				),
				'title_field' => '{{{ title || "Image" }}}',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'grid'      => esc_html__( 'Grid', 'sweipe-widgets-for-elementor' ),
					'masonry'   => esc_html__( 'Masonry', 'sweipe-widgets-for-elementor' ),
					'justified' => esc_html__( 'Justified', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'grid',
			)
		);

		$this->add_control(
			'link_to',
			array(
				'label'   => esc_html__( 'Link To', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'     => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'file'     => esc_html__( 'Media File (Lightbox)', 'sweipe-widgets-for-elementor' ),
					'custom'   => esc_html__( 'Custom Link', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'file',
			)
		);

		$this->add_control(
			'aspect_ratio',
			array(
				'label'     => esc_html__( 'Aspect Ratio', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'1/1'   => esc_html__( '1:1 Square', 'sweipe-widgets-for-elementor' ),
					'4/3'   => esc_html__( '4:3', 'sweipe-widgets-for-elementor' ),
					'3/2'   => esc_html__( '3:2', 'sweipe-widgets-for-elementor' ),
					'16/9'  => esc_html__( '16:9', 'sweipe-widgets-for-elementor' ),
					'9/16'  => esc_html__( '9:16 Portrait', 'sweipe-widgets-for-elementor' ),
					'auto'  => esc_html__( 'Auto', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => '1/1',
				'condition' => array(
					'layout!' => 'masonry',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register filter controls.
	 *
	 * @return void
	 */
	private function register_filter_controls(): void {
		$this->start_controls_section(
			'section_filter',
			array(
				'label' => esc_html__( 'Filter Bar', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_filter',
			array(
				'label'        => esc_html__( 'Show Filter Bar', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'all_label',
			array(
				'label'     => esc_html__( '"All" Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'All', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_filter' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'filter_alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array(
					// A token, not the property: the per-page rule is (0,4,0) and used to beat the
					// phone fold's `safe center` (0,1,0), clipping the first chip once it scrolls.
					'{{WRAPPER}} [data-gallery-filter]' => '--sweipe-gallery-align: {{VALUE}};',
				),
				'condition' => array(
					'show_filter' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register layout style controls.
	 *
	 * @return void
	 */
	private function register_layout_style_controls(): void {
		$this->start_controls_section(
			'section_layout_style',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_columns_control(
			'columns',
			esc_html__( 'Columns', 'sweipe-widgets-for-elementor' ),
			array(
				'default'        => '3',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'selectors'      => array(
					'{{WRAPPER}} [data-gallery-grid]' => '--gallery-columns: {{VALUE}};',
				),
			)
		);

		$this->add_gap_control(
			'gap',
			esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
			array(
				'selectors' => array(
					'{{WRAPPER}} [data-gallery-grid]' => '--gallery-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register image style controls.
	 *
	 * @return void
	 */
	private function register_image_style_controls(): void {
		$this->start_controls_section(
			'section_image_style',
			array(
				'label' => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_border_control( 'image_border', '[data-gallery-item]' );

		$this->add_border_radius_control(
			'image_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-gallery-item]'
		);

		$this->add_box_shadow_control( 'image_shadow', '[data-gallery-item]' );

		$this->add_control(
			'image_hover_effect',
			array(
				'label'   => esc_html__( 'Hover Effect', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'     => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'zoom-in'  => esc_html__( 'Zoom In', 'sweipe-widgets-for-elementor' ),
					'zoom-out' => esc_html__( 'Zoom Out', 'sweipe-widgets-for-elementor' ),
					'grayscale' => esc_html__( 'Grayscale', 'sweipe-widgets-for-elementor' ),
					'blur'     => esc_html__( 'Blur', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'zoom-in',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register overlay style controls.
	 *
	 * @return void
	 */
	private function register_overlay_style_controls(): void {
		$this->start_controls_section(
			'section_overlay_style',
			array(
				'label' => esc_html__( 'Overlay', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'show_overlay',
			array(
				'label'        => esc_html__( 'Show Overlay', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'overlay_color',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.6)',
				'selectors' => array(
					'{{WRAPPER}} [data-gallery-overlay]' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'show_overlay' => 'yes',
				),
			)
		);

		$this->add_heading( 'overlay_title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'overlay_title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-gallery-title]',
			'color',
			'#ffffff'
		);

		$this->add_typography_section(
			'overlay_title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-gallery-title]'
		);

		$this->add_heading( 'overlay_desc_heading', esc_html__( 'Description', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'overlay_desc_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-gallery-description]',
			'color',
			'rgba(255, 255, 255, 0.8)'
		);

		$this->add_typography_section(
			'overlay_desc',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-gallery-description]'
		);

		$this->add_heading( 'lightbox_icon_heading', esc_html__( 'Lightbox Icon', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'show_lightbox_icon',
			array(
				'label'        => esc_html__( 'Show Icon', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'show_overlay' => 'yes',
					'link_to'      => 'file',
				),
			)
		);

		$this->add_responsive_control(
			'lightbox_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 16,
						'max' => 64,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 32,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-gallery-icon]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'show_overlay'      => 'yes',
					'show_lightbox_icon' => 'yes',
					'link_to'           => 'file',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register filter style controls.
	 *
	 * @return void
	 */
	private function register_filter_style_controls(): void {
		$this->start_controls_section(
			'section_filter_style',
			array(
				'label'     => esc_html__( 'Filter Bar', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_filter' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'filter_spacing',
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
					'{{WRAPPER}} [data-gallery-filter]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'filter_gap',
			array(
				'label'      => esc_html__( 'Button Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-gallery-filter]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_typography_section(
			'filter_button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-filter-button]'
		);

		$this->start_controls_tabs( 'filter_tabs' );

		$this->start_controls_tab(
			'filter_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'filter_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'filter_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'filter_active_tab',
			array(
				'label' => esc_html__( 'Active', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'filter_active_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button].active' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'filter_active_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button].active' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'filter_button_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'separator'  => 'before',
				// No default: the base sheet carries 8/20 desktop and 6/14 on the phone fold,
				// and any value set here arrives as a token that still beats them.
				'selectors'  => array(
					'{{WRAPPER}} [data-filter-button]' => '--sweipe-gallery-btn-pad: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_border_radius_control(
			'filter_button_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-filter-button]'
		);

		$this->end_controls_section();
	}

	/**
	 * Get unique categories from gallery items.
	 *
	 * @param array $items Gallery items.
	 * @return array<string>
	 */
	private function get_categories_( array $items ): array {
		$categories = array();

		foreach ( $items as $item ) {
			if ( empty( $item['category'] ) ) {
				continue;
			}

			$item_categories = array_map( 'trim', explode( ',', $item['category'] ) );

			foreach ( $item_categories as $category ) {
				$slug = sanitize_title( $category );
				if ( ! isset( $categories[ $slug ] ) ) {
					$categories[ $slug ] = $category;
				}
			}
		}

		return $categories;
	}

	/**
	 * Get item filter classes.
	 *
	 * @param string $category_string Comma-separated categories.
	 * @return string
	 */
	private function get_item_filter_classes( string $category_string ): string {
		if ( empty( $category_string ) ) {
			return '';
		}

		$categories = array_map( 'trim', explode( ',', $category_string ) );
		$classes    = array();

		foreach ( $categories as $category ) {
			$classes[] = sanitize_title( $category );
		}

		return implode( ' ', $classes );
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$items        = $settings['gallery_items'] ?? array();
		$layout       = $settings['layout'] ?? 'grid';
		$link_to      = $settings['link_to'] ?? 'file';
		$aspect_ratio = $settings['aspect_ratio'] ?? '1/1';
		$show_filter  = 'yes' === $settings['show_filter'];
		$show_overlay = 'yes' === $settings['show_overlay'];
		$show_icon    = 'yes' === $settings['show_lightbox_icon'] && 'file' === $link_to;
		$hover_effect = $settings['image_hover_effect'] ?? 'zoom-in';

		$categories = $this->get_categories_( $items );

		?>
		<div data-sweipe-widget="gallery" data-layout="<?php echo esc_attr( $layout ); ?>">
			<?php if ( $show_filter && ! empty( $categories ) ) : ?>
				<div data-gallery-filter>
					<button data-filter-button class="active" data-filter="all">
						<?php echo esc_html( $settings['all_label'] ?? 'All' ); ?>
					</button>
					<?php foreach ( $categories as $slug => $label ) : ?>
						<button data-filter-button data-filter="<?php echo esc_attr( $slug ); ?>">
							<?php echo esc_html( $label ); ?>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div data-gallery-grid
				<?php if ( 'masonry' !== $layout && 'auto' !== $aspect_ratio ) : ?>
					style="--gallery-aspect-ratio: <?php echo esc_attr( $aspect_ratio ); ?>;"
				<?php endif; ?>
			>
				<?php foreach ( $items as $item ) : ?>
					<?php
					$image_url     = $item['image']['url'] ?? '';
					$image_id      = $item['image']['id'] ?? 0;
					$title         = $item['title'] ?? '';
					$description   = $item['description'] ?? '';
					$filter_class  = $this->get_item_filter_classes( $item['category'] ?? '' );
					$custom_link   = $item['link'] ?? array();
					$has_link      = ( 'file' === $link_to && $image_url ) ||
									( 'custom' === $link_to && ! empty( $custom_link['url'] ) );

					// Get full-size image URL for lightbox.
					$lightbox_url = $image_url;
					if ( $image_id ) {
						$full_image = wp_get_attachment_image_src( $image_id, 'full' );
						if ( $full_image ) {
							$lightbox_url = $full_image[0];
						}
					}
					?>
					<div data-gallery-item
						data-hover="<?php echo esc_attr( $hover_effect ); ?>"
						<?php if ( $filter_class ) : ?>
							data-categories="<?php echo esc_attr( $filter_class ); ?>"
						<?php endif; ?>
					>
						<?php if ( $has_link ) : ?>
							<?php if ( 'file' === $link_to ) : ?>
								<a href="<?php echo esc_url( $lightbox_url ); ?>"
									data-gallery-link
									data-lightbox="sweipe-gallery-<?php echo esc_attr( $this->get_id() ); ?>"
									title="<?php echo esc_attr( $title ); ?>">
							<?php else : ?>
								<a href="<?php echo esc_url( $custom_link['url'] ); ?>"
									data-gallery-link
									<?php if ( ! empty( $custom_link['is_external'] ) ) : ?>
										target="_blank"
									<?php endif; ?>
									<?php if ( ! empty( $custom_link['nofollow'] ) ) : ?>
										rel="nofollow"
									<?php endif; ?>
								>
							<?php endif; ?>
						<?php endif; ?>

						<div data-gallery-image>
							<?php if ( $image_url ) : ?>
								<img src="<?php echo esc_url( $image_url ); ?>"
									alt="<?php echo esc_attr( $title ); ?>"
									loading="lazy" />
							<?php endif; ?>
						</div>

						<?php if ( $show_overlay && ( $title || $description || $show_icon ) ) : ?>
							<div data-gallery-overlay>
								<div data-gallery-content>
									<?php if ( $show_icon && 'file' === $link_to ) : ?>
										<span data-gallery-icon aria-hidden="true">
											<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
												<path d="M15 3h6v6M14 10l6.16-6.16M9 21H3v-6M10 14l-6.16 6.16"/>
											</svg>
										</span>
									<?php endif; ?>
									<?php if ( $title ) : ?>
										<span data-gallery-title><?php echo esc_html( $title ); ?></span>
									<?php endif; ?>
									<?php if ( $description ) : ?>
										<span data-gallery-description><?php echo esc_html( $description ); ?></span>
									<?php endif; ?>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( $has_link ) : ?>
							</a>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
