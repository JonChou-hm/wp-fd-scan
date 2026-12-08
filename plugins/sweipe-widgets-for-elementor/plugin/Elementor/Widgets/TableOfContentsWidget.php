<?php
/**
 * Table of Contents Widget
 *
 * Elementor widget for auto-generated table of contents.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\HtmlTag;
use Elementor\Controls_Manager;

/**
 * Class TableOfContentsWidget
 *
 * Table of Contents widget for Elementor.
 */
class TableOfContentsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-table-of-contents';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Table of Contents', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-table-of-contents';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'table of contents', 'toc', 'navigation', 'headings', 'index' );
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
		$this->register_settings_controls();
		$this->register_box_style_controls();
		$this->register_header_style_controls();
		$this->register_list_style_controls();
	}

	/**
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Table of Contents', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Table of Contents', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'   => esc_html__( 'Title HTML Tag', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
				),
				'default' => 'h4',
			)
		);

		$this->add_control(
			'include_headings',
			array(
				'label'       => esc_html__( 'Include Headings', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => array(
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'h5' => 'H5',
					'h6' => 'H6',
				),
				'default'     => array( 'h2', 'h3' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'container',
			array(
				'label'       => esc_html__( 'Container', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'body'   => esc_html__( 'Body', 'sweipe-widgets-for-elementor' ),
					'main'   => esc_html__( 'Main Content', 'sweipe-widgets-for-elementor' ),
					'custom' => esc_html__( 'Custom Selector', 'sweipe-widgets-for-elementor' ),
				),
				'default'     => 'main',
				'description' => esc_html__( 'Where to search for headings.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'custom_container',
			array(
				'label'       => esc_html__( 'Custom Selector', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '.my-content',
				'condition'   => array(
					'container' => 'custom',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register settings controls.
	 *
	 * @return void
	 */
	private function register_settings_controls(): void {
		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Settings', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'marker_type',
			array(
				'label'   => esc_html__( 'Marker', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'numbers' => esc_html__( 'Numbers', 'sweipe-widgets-for-elementor' ),
					'bullets' => esc_html__( 'Bullets', 'sweipe-widgets-for-elementor' ),
					'none'    => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'numbers',
			)
		);

		$this->add_control(
			'hierarchical',
			array(
				'label'        => esc_html__( 'Hierarchical View', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Show headings in a nested structure.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'collapsible',
			array(
				'label'        => esc_html__( 'Collapsible', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'collapsed_default',
			array(
				'label'        => esc_html__( 'Start Collapsed', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array(
					'collapsible' => 'yes',
				),
			)
		);

		$this->add_control(
			'minimize_on',
			array(
				'label'   => esc_html__( 'Minimize On', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'   => esc_html__( 'Never', 'sweipe-widgets-for-elementor' ),
					'tablet' => esc_html__( 'Tablet & Mobile', 'sweipe-widgets-for-elementor' ),
					'mobile' => esc_html__( 'Mobile Only', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'mobile',
			)
		);

		$this->add_control(
			'sticky',
			array(
				'label'        => esc_html__( 'Sticky', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Make TOC sticky while scrolling.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'sticky_offset',
			array(
				'label'      => esc_html__( 'Sticky Offset', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 200,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="table-of-contents"][data-sticky="true"]' => 'top: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'sticky' => 'yes',
				),
			)
		);

		$this->add_control(
			'scroll_offset',
			array(
				'label'       => esc_html__( 'Scroll Offset (px)', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 100,
				'min'         => 0,
				'max'         => 500,
				'description' => esc_html__( 'Offset when scrolling to headings.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register box style controls.
	 *
	 * @return void
	 */
	private function register_box_style_controls(): void {
		$this->start_controls_section(
			'section_box_style',
			array(
				'label' => esc_html__( 'Box', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'box_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="table-of-contents"]'
		);

		$this->add_padding_control(
			'box_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="table-of-contents"]'
		);

		$this->add_border_control( 'box_border', '[data-sweipe-widget="table-of-contents"]' );

		$this->add_border_radius_control(
			'box_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="table-of-contents"]'
		);

		$this->add_box_shadow_control( 'box_shadow', '[data-sweipe-widget="table-of-contents"]' );

		$this->add_responsive_control(
			'min_height',
			array(
				'label'      => esc_html__( 'Min Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 500,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="table-of-contents"]' => 'min-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'max_height',
			array(
				'label'      => esc_html__( 'Max Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 1000,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-toc-body]' => 'max-height: {{SIZE}}{{UNIT}}; overflow-y: auto;',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register header style controls.
	 *
	 * @return void
	 */
	private function register_header_style_controls(): void {
		$this->start_controls_section(
			'section_header_style',
			array(
				'label' => esc_html__( 'Header', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'header_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-toc-header]',
			'color',
			'#111111'
		);

		$this->add_typography_section(
			'header',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-toc-header]'
		);

		$this->add_responsive_control(
			'header_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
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
					'size' => 15,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-toc-header]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'header_separator',
			array(
				'label'        => esc_html__( 'Separator', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'separator_color',
			array(
				'label'     => esc_html__( 'Separator Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#e5e5e5',
				'selectors' => array(
					'{{WRAPPER}} [data-toc-header]' => 'border-bottom-color: {{VALUE}};',
				),
				'condition' => array(
					'header_separator' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register list style controls.
	 *
	 * @return void
	 */
	private function register_list_style_controls(): void {
		$this->start_controls_section(
			'section_list_style',
			array(
				'label' => esc_html__( 'List', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'list_item',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-toc-item] a'
		);

		$this->add_responsive_control(
			'item_spacing',
			array(
				'label'      => esc_html__( 'Item Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-toc-item]' => 'padding-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'indent',
			array(
				'label'      => esc_html__( 'Indent', 'sweipe-widgets-for-elementor' ),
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
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-toc-list] [data-toc-list]' => 'padding-left: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'list_tabs' );

		$this->start_controls_tab(
			'list_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'item_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#666666',
				'selectors' => array(
					'{{WRAPPER}} [data-toc-item] a' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'list_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'item_hover_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-toc-item] a:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'list_active_tab',
			array(
				'label' => esc_html__( 'Active', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'item_active_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-toc-item].active > a' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_heading( 'marker_heading', esc_html__( 'Marker', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'marker_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#999999',
				'selectors' => array(
					'{{WRAPPER}} [data-toc-list]' => '--toc-marker-color: {{VALUE}};',
				),
			)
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

		$title            = $settings['title'] ?? '';
		$title_tag        = HtmlTag::validate( $settings['title_tag'] ?? 'h4', 'h4' );
		$include_headings = $settings['include_headings'] ?? array( 'h2', 'h3' );
		$container        = $settings['container'] ?? 'main';
		$custom_container = $settings['custom_container'] ?? '';
		$marker_type      = $settings['marker_type'] ?? 'numbers';
		$hierarchical     = 'yes' === $settings['hierarchical'];
		$collapsible      = 'yes' === $settings['collapsible'];
		$collapsed        = 'yes' === $settings['collapsed_default'];
		$minimize_on      = $settings['minimize_on'] ?? 'mobile';
		$sticky           = 'yes' === $settings['sticky'];
		$scroll_offset    = $settings['scroll_offset'] ?? 100;
		$show_separator   = 'yes' === $settings['header_separator'];

		// Determine container selector.
		$container_selector = 'body';
		if ( 'main' === $container ) {
			$container_selector = 'main, .site-main, .entry-content, article';
		} elseif ( 'custom' === $container && ! empty( $custom_container ) ) {
			$container_selector = $custom_container;
		}

		$config = array(
			'headings'     => $include_headings,
			'container'    => $container_selector,
			'hierarchical' => $hierarchical,
			'scrollOffset' => intval( $scroll_offset ),
		);

		?>
		<div data-sweipe-widget="table-of-contents"
			data-toc-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>"
			data-marker="<?php echo esc_attr( $marker_type ); ?>"
			<?php if ( $sticky ) : ?>
				data-sticky="true"
			<?php endif; ?>
			<?php if ( $collapsible ) : ?>
				data-collapsible="true"
			<?php endif; ?>
			<?php if ( $collapsed ) : ?>
				data-collapsed="true"
			<?php endif; ?>
			<?php if ( 'none' !== $minimize_on ) : ?>
				data-minimize="<?php echo esc_attr( $minimize_on ); ?>"
			<?php endif; ?>
		>
			<?php if ( ! empty( $title ) || $collapsible ) : ?>
				<div data-toc-header
					<?php if ( $show_separator ) : ?>
						data-separator="true"
					<?php endif; ?>
				>
					<?php if ( ! empty( $title ) ) : ?>
						<<?php echo esc_attr( $title_tag ); ?> data-toc-title>
							<?php echo esc_html( $title ); ?>
						</<?php echo esc_attr( $title_tag ); ?>>
					<?php endif; ?>

					<?php if ( $collapsible ) : ?>
						<button data-toc-toggle aria-expanded="<?php echo $collapsed ? 'false' : 'true'; ?>" aria-label="<?php esc_attr_e( 'Toggle table of contents', 'sweipe-widgets-for-elementor' ); ?>">
							<svg data-toc-icon viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
								<path d="M6 9l6 6 6-6"/>
							</svg>
						</button>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div data-toc-body>
				<nav data-toc-nav aria-label="<?php esc_attr_e( 'Table of Contents', 'sweipe-widgets-for-elementor' ); ?>">
					<ul data-toc-list>
						<!-- Items populated by JavaScript -->
					</ul>
				</nav>
				<p data-toc-empty style="display: none;">
					<?php esc_html_e( 'No headings found on this page.', 'sweipe-widgets-for-elementor' ); ?>
				</p>
			</div>
		</div>
		<?php
	}
}
