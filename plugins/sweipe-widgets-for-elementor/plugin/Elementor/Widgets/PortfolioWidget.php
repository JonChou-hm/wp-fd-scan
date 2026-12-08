<?php
/**
 * Portfolio Widget
 *
 * Elementor widget for displaying portfolio items in a filterable grid.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class PortfolioWidget
 *
 * Portfolio grid widget for Elementor.
 */
class PortfolioWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-portfolio';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Portfolio', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-gallery-grid';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'portfolio', 'gallery', 'grid', 'projects', 'work' );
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
		$this->register_layout_controls();
		$this->register_style_controls();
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
				'label' => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => esc_html__( 'Number of Items', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 9,
				'min'     => 1,
				'max'     => 100,
			)
		);

		$this->add_control(
			'categories',
			array(
				'label'       => esc_html__( 'Categories', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_taxonomy_terms( 'sweipe_portfolio_categories' ),
				'description' => esc_html__( 'Leave empty to show all.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Order By', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'       => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
					'title'      => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
					'rand'       => esc_html__( 'Random', 'sweipe-widgets-for-elementor' ),
					'menu_order' => esc_html__( 'Menu Order', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => esc_html__( 'Order', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => array(
					'ASC'  => esc_html__( 'Ascending', 'sweipe-widgets-for-elementor' ),
					'DESC' => esc_html__( 'Descending', 'sweipe-widgets-for-elementor' ),
				),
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
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'filter_all_text',
			array(
				'label'     => esc_html__( '"All" Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'All', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_filter' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_title',
			array(
				'label'        => esc_html__( 'Show Title', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_category',
			array(
				'label'        => esc_html__( 'Show Category', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'link_to',
			array(
				'label'   => esc_html__( 'Link To', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'single',
				'options' => array(
					'none'   => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'single' => esc_html__( 'Single Page', 'sweipe-widgets-for-elementor' ),
					'image'  => esc_html__( 'Full Image (Lightbox)', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register layout controls.
	 *
	 * @return void
	 */
	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_columns_control(
			'columns',
			esc_html__( 'Columns', 'sweipe-widgets-for-elementor' )
		);

		$this->add_gap_control(
			'gap',
			esc_html__( 'Gap', 'sweipe-widgets-for-elementor' )
		);

		$this->add_control(
			'image_ratio',
			array(
				'label'     => esc_html__( 'Image Ratio', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '1-1',
				'options'   => array(
					'1-1'   => '1:1',
					'4-3'   => '4:3',
					'16-9'  => '16:9',
					'3-4'   => '3:4',
					'auto'  => esc_html__( 'Original', 'sweipe-widgets-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} [data-portfolio-image]' => '--sweipe-widget-image-ratio: var(--sweipe-ratio-{{VALUE}});',
				),
			)
		);

		$this->add_control(
			'overlay_style',
			array(
				'label'   => esc_html__( 'Overlay Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'fade',
				'options' => array(
					'none'      => esc_html__( 'None (Always Visible)', 'sweipe-widgets-for-elementor' ),
					'fade'      => esc_html__( 'Fade', 'sweipe-widgets-for-elementor' ),
					'slide-up'  => esc_html__( 'Slide Up', 'sweipe-widgets-for-elementor' ),
					'zoom'      => esc_html__( 'Zoom', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'caption_position',
			array(
				'label'       => esc_html__( 'Caption Position', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'below-on-touch',
				'description' => esc_html__( 'Hover overlays hide the title and category on touch devices. "Below on touch" keeps the overlay on desktop and moves the caption under the image on tablet and phone.', 'sweipe-widgets-for-elementor' ),
				'options'     => array(
					'overlay'        => esc_html__( 'Overlay', 'sweipe-widgets-for-elementor' ),
					'below'          => esc_html__( 'Below Image', 'sweipe-widgets-for-elementor' ),
					'below-on-touch' => esc_html__( 'Below on Touch (default)', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'filter_layout',
			array(
				'label'     => esc_html__( 'Filter Bar Layout', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'wrap',
				'options'   => array(
					'wrap'   => esc_html__( 'Wrap to Multiple Lines', 'sweipe-widgets-for-elementor' ),
					'scroll' => esc_html__( 'Scroll Horizontally', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'show_filter' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register style controls.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		// Filter Bar Style Section.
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

		$this->add_typography_section(
			'filter',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-filter-button]'
		);

		$this->add_control(
			'filter_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'filter_active_color',
			array(
				'label'     => esc_html__( 'Active Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button][data-active]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'filter_bg_color',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'filter_active_bg_color',
			array(
				'label'     => esc_html__( 'Active Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-filter-button][data-active]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'filter_gap',
			array(
				'label'      => esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-filter-bar]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'filter_margin',
			array(
				'label'      => esc_html__( 'Margin Bottom', 'sweipe-widgets-for-elementor' ),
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
					'{{WRAPPER}} [data-filter-bar]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Item Style Section.
		$this->start_controls_section(
			'section_item_style',
			array(
				'label' => esc_html__( 'Item', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_border_radius_control(
			'item_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-portfolio-item]'
		);

		$this->add_box_shadow_control( 'item_box_shadow', '[data-portfolio-item]' );

		$this->end_controls_section();

		// Overlay Style Section.
		$this->start_controls_section(
			'section_overlay_style',
			array(
				'label' => esc_html__( 'Overlay', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'overlay_color',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.7)',
				'selectors' => array(
					'{{WRAPPER}} [data-portfolio-overlay]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_padding_control(
			'overlay_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-portfolio-overlay]'
		);

		$this->end_controls_section();

		// Title Style Section.
		$this->start_controls_section(
			'section_title_style',
			array(
				'label'     => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_title' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-portfolio-title]'
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-portfolio-title]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_margin_control(
			'title_margin',
			esc_html__( 'Margin', 'sweipe-widgets-for-elementor' ),
			'[data-portfolio-title]'
		);

		$this->end_controls_section();

		// Category Style Section.
		$this->start_controls_section(
			'section_category_style',
			array(
				'label'     => esc_html__( 'Category', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_category' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'category',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-portfolio-category]'
		);

		$this->add_control(
			'category_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(255, 255, 255, 0.8)',
				'selectors' => array(
					'{{WRAPPER}} [data-portfolio-category]' => 'color: {{VALUE}};',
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

		$args = array(
			'post_type'              => 'sweipe_portfolio',
			'posts_per_page'         => max( 1, min( 50, absint( $settings['posts_per_page'] ) ) ),
			'orderby'                => $settings['orderby'],
			'order'                  => $settings['order'],
			'post_status'            => 'publish',
			// Pagination metadata isn't rendered, skip SQL_CALC_FOUND_ROWS.
			'no_found_rows'          => true,
			// Term cache stays primed — render_portfolio_item / get_filter_categories
			// both call get_the_terms() per post and rely on the cache being warm.
			'update_post_term_cache' => true,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
		);

		if ( ! empty( $settings['categories'] ) ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'sweipe_portfolio_categories',
					'field'    => 'term_id',
					'terms'    => array_map( 'absint', (array) $settings['categories'] ),
				),
			);
		}

		$query = new \WP_Query( $args );

		if ( ! $query->have_posts() ) {
			echo '<p>' . esc_html__( 'No portfolio items found.', 'sweipe-widgets-for-elementor' ) . '</p>';
			return;
		}

		// Prime the object term cache for every post in the result set in one query, instead of
		// running one SELECT per post inside the get_the_terms() calls in get_filter_categories
		// + render_portfolio_item. With the default WP_Query priming this is mostly redundant
		// (above we kept update_post_term_cache=true), but invoking it explicitly here makes the
		// intent obvious and is a no-op when the cache is already warm.
		if ( ! empty( $query->posts ) ) {
			update_object_term_cache( wp_list_pluck( $query->posts, 'ID' ), 'sweipe_portfolio' );
		}

		// Get all categories for filter bar.
		$filter_categories = $this->get_filter_categories( $query, $settings );

		$overlay_style = $settings['overlay_style'];

		$caption_position = isset( $settings['caption_position'] ) && '' !== $settings['caption_position']
			? $settings['caption_position']
			: 'below-on-touch';
		$filter_layout    = isset( $settings['filter_layout'] ) && '' !== $settings['filter_layout']
			? $settings['filter_layout']
			: 'wrap';

		?>
		<div data-sweipe-widget="portfolio" data-overlay-style="<?php echo esc_attr( $overlay_style ); ?>" data-caption-position="<?php echo esc_attr( $caption_position ); ?>">
			<?php if ( 'yes' === $settings['show_filter'] && ! empty( $filter_categories ) ) : ?>
				<div data-filter-bar data-filter-layout="<?php echo esc_attr( $filter_layout ); ?>">
					<button data-filter-button data-filter="*" data-active>
						<?php echo esc_html( $settings['filter_all_text'] ); ?>
					</button>
					<?php foreach ( $filter_categories as $category ) : ?>
						<button data-filter-button data-filter="<?php echo esc_attr( $category->slug ); ?>">
							<?php echo esc_html( $category->name ); ?>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div data-portfolio-grid>
				<?php
				while ( $query->have_posts() ) {
					$query->the_post();
					$this->render_portfolio_item( $settings );
				}
				wp_reset_postdata();
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Get filter categories from query results.
	 *
	 * @param \WP_Query $query    The query object.
	 * @param array     $settings Widget settings.
	 * @return array
	 */
	private function get_filter_categories( \WP_Query $query, array $settings ): array {
		$category_ids = array();

		while ( $query->have_posts() ) {
			$query->the_post();
			$terms = get_the_terms( get_the_ID(), 'sweipe_portfolio_categories' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$category_ids[ $term->term_id ] = $term;
				}
			}
		}
		$query->rewind_posts();

		return array_values( $category_ids );
	}

	/**
	 * Render a single portfolio item.
	 *
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_portfolio_item( array $settings ): void {
		$terms      = get_the_terms( get_the_ID(), 'sweipe_portfolio_categories' );
		$term_slugs = array();
		$term_names = array();

		if ( $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$term_slugs[] = $term->slug;
				$term_names[] = $term->name;
			}
		}

		$link_url = '';
		if ( 'single' === $settings['link_to'] ) {
			$link_url = get_the_permalink();
		} elseif ( 'image' === $settings['link_to'] && has_post_thumbnail() ) {
			$link_url = get_the_post_thumbnail_url( get_the_ID(), 'full' );
		}

		?>
		<div data-portfolio-item data-categories="<?php echo esc_attr( implode( ' ', $term_slugs ) ); ?>">
			<?php if ( $link_url && 'none' !== $settings['link_to'] ) : ?>
				<a href="<?php echo esc_url( $link_url ); ?>" <?php echo 'image' === $settings['link_to'] ? 'data-lightbox' : ''; ?>>
			<?php endif; ?>

			<div data-portfolio-image>
				<?php
				if ( has_post_thumbnail() ) {
					the_post_thumbnail( 'large' );
				}
				?>
			</div>

			<?php if ( 'yes' === $settings['show_title'] || 'yes' === $settings['show_category'] ) : ?>
				<div data-portfolio-overlay>
					<div data-portfolio-content>
						<?php if ( 'yes' === $settings['show_title'] ) : ?>
							<h3 data-portfolio-title><?php the_title(); ?></h3>
						<?php endif; ?>

						<?php if ( 'yes' === $settings['show_category'] && ! empty( $term_names ) ) : ?>
							<div data-portfolio-category><?php echo esc_html( implode( ', ', $term_names ) ); ?></div>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $link_url && 'none' !== $settings['link_to'] ) : ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
	}
}
