<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post Grid widget — advanced query, 10+ card skins, AJAX load-more, filter bar.
 */
class Post_Grid extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-post-grid'; }
	public function get_title(): string {
		return esc_html__( 'Post Grid', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-posts-grid'; }
	public function get_categories(): array {
		return array( 'xtra-dynamic' ); }
	public function get_keywords(): array {
		return array( 'post', 'grid', 'blog', 'query', 'filter', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/post-grid/'; }
	public function get_script_depends(): array {
		return array( 'xtra-post-grid' ); }
	public function get_style_depends(): array {
		return array( 'xtra-post-grid', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return true; }

	/**
	 * Card template — used by render() for the initial page render.
	 * The identical template lives in Plugin::render_post_grid_card() for AJAX responses.
	 */
	public static function output_card( array $settings, string $skin ): void {
		$has_thumb   = 'yes' === $settings['show_thumbnail'] && has_post_thumbnail();
		$has_excerpt = 'yes' === $settings['show_excerpt'];
		$has_meta    = 'yes' === $settings['show_meta'];
		?>
		<article class="xtra-post-card xtra-post-card--<?php echo esc_attr( $skin ); ?>">
			<?php if ( $has_thumb ) : ?>
				<a class="xtra-post-card__thumb-link" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
					<?php the_post_thumbnail( 'large', array( 'class' => 'xtra-post-card__thumb', 'loading' => 'lazy' ) ); ?>
				</a>
			<?php endif; ?>

			<div class="xtra-post-card__body">
				<?php if ( $has_meta ) : ?>
					<div class="xtra-post-card__meta">
						<span class="xtra-post-card__date">
							<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
						</span>
						<span class="xtra-post-card__author"><?php echo esc_html( get_the_author() ); ?></span>
					</div>
				<?php endif; ?>

				<h3 class="xtra-post-card__title">
					<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
				</h3>

				<?php if ( $has_excerpt ) : ?>
					<p class="xtra-post-card__excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 18, '…' ) ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $settings['read_more_text'] ) ) : ?>
					<a class="xtra-post-card__read-more xtra-focusable" href="<?php the_permalink(); ?>">
						<?php echo esc_html( $settings['read_more_text'] ); ?>
					</a>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_query',
			array(
				'label' => esc_html__( 'Query', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'post_type',
			array(
				'label'   => esc_html__( 'Post Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'post',
				'options' => $this->get_post_type_options(),
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => esc_html__( 'Posts Per Page', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 6,
				'min'     => 1,
				'max'     => 48,
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Order By', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'          => esc_html__( 'Date', 'talindo-addons-for-elementor' ),
					'title'         => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
					'modified'      => esc_html__( 'Modified Date', 'talindo-addons-for-elementor' ),
					'comment_count' => esc_html__( 'Comment Count', 'talindo-addons-for-elementor' ),
					'rand'          => esc_html__( 'Random', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => esc_html__( 'Order', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => array(
					'DESC' => esc_html__( 'Descending', 'talindo-addons-for-elementor' ),
					'ASC'  => esc_html__( 'Ascending', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_filter_bar',
			array(
				'label'        => esc_html__( 'Category Filter Bar', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_load_more',
			array(
				'label'        => esc_html__( 'Load More Button', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'card_skin',
			array(
				'label'   => esc_html__( 'Card Skin', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'classic',
				'options' => array(
					'classic'    => esc_html__( 'Classic', 'talindo-addons-for-elementor' ),
					'overlay'    => esc_html__( 'Image Overlay', 'talindo-addons-for-elementor' ),
					'minimal'    => esc_html__( 'Minimal', 'talindo-addons-for-elementor' ),
					'horizontal' => esc_html__( 'Horizontal', 'talindo-addons-for-elementor' ),
					'magazine'   => esc_html__( 'Magazine', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => esc_html__( 'Columns', 'talindo-addons-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::NUMBER,
				'default'        => 3,
				'tablet_default' => 2,
				'mobile_default' => 1,
				'min'            => 1,
				'max'            => 4,
				'selectors'      => array( '{{WRAPPER}} .xtra-post-grid__items' => '--xtra-cols: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'show_thumbnail',
			array(
				'label'        => esc_html__( 'Show Thumbnail', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => esc_html__( 'Show Excerpt', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_meta',
			array(
				'label'        => esc_html__( 'Show Meta (Date / Author)', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'read_more_text',
			array(
				'label'   => esc_html__( 'Read More Text', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Read More', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Cards', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'card_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-post-card',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .xtra-post-card',
			)
		);

		$this->add_control(
			'card_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top'      => 12,
					'right'    => 12,
					'bottom'   => 12,
					'left'     => 12,
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .xtra-post-card',
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Body Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-card__body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'thumbnail_radius',
			array(
				'label'      => esc_html__( 'Thumbnail Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-card__thumb, {{WRAPPER}} .xtra-post-card__thumb img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Typography style.
		$this->start_controls_section(
			'section_style_typography',
			array(
				'label' => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'title_heading',
			array(
				'label' => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .xtra-post-card__title a',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-card__title a' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'title_hover_color',
			array(
				'label'     => esc_html__( 'Hover Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-card__title a:hover' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'meta_heading',
			array(
				'label'     => esc_html__( 'Meta', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'meta_typography',
				'selector' => '{{WRAPPER}} .xtra-post-card__meta',
			)
		);

		$this->add_control(
			'meta_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-card__meta' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'excerpt_heading',
			array(
				'label'     => esc_html__( 'Excerpt', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'excerpt_typography',
				'selector' => '{{WRAPPER}} .xtra-post-card__excerpt',
			)
		);

		$this->add_control(
			'excerpt_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-card__excerpt' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'read_more_heading',
			array(
				'label'     => esc_html__( 'Read More Link', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'read_more_typography',
				'selector' => '{{WRAPPER}} .xtra-post-card__read-more',
			)
		);

		$this->add_control(
			'read_more_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-card__read-more' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'read_more_hover_color',
			array(
				'label'     => esc_html__( 'Hover Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-card__read-more:hover' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();

		// Filter bar style.
		$this->start_controls_section(
			'section_style_filter',
			array(
				'label'     => esc_html__( 'Filter Bar', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_filter' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'filter_typography',
				'selector' => '{{WRAPPER}} .xtra-post-grid__filter-btn',
			)
		);

		$this->start_controls_tabs( 'filter_tabs' );

		$this->start_controls_tab(
			'filter_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'filter_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__filter-btn' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'filter_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__filter-btn' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'filter_tab_active',
			array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'filter_active_text',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__filter-btn.is-active' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'filter_active_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__filter-btn.is-active' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'filter_btn_padding',
			array(
				'label'      => esc_html__( 'Button Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-grid__filter-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'filter_btn_radius',
			array(
				'label'      => esc_html__( 'Button Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-grid__filter-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Load More button style.
		$this->start_controls_section(
			'section_style_load_more',
			array(
				'label'     => esc_html__( 'Load More Button', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'load_more' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'load_more_typography',
				'selector' => '{{WRAPPER}} .xtra-post-grid__load-more',
			)
		);

		$this->start_controls_tabs( 'load_more_tabs' );

		$this->start_controls_tab(
			'load_more_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'load_more_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__load-more' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'load_more_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__load-more' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'load_more_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'load_more_text_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__load-more:hover' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'load_more_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-grid__load-more:hover' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'      => 'load_more_border',
				'selector'  => '{{WRAPPER}} .xtra-post-grid__load-more',
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'load_more_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-grid__load-more' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'load_more_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-grid__load-more' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Render
	// -------------------------------------------------------------------------

	protected function render(): void {
		$settings  = $this->get_settings_for_display();
		$skin      = sanitize_html_class( $settings['card_skin'] );
		// `columns` is a CSS-only control (selectors) — Elementor does not always pass such settings to render().
		$cols      = absint( $settings['columns'] ?? 3 ) ? absint( $settings['columns'] ?? 3 ) : 3;
		$post_type = \Xtra\Addons\Query_Guard::post_type( $settings['post_type'] ?? 'post' );
		$per_page  = \Xtra\Addons\Query_Guard::per_page( $settings['posts_per_page'] ?? 6 );
		$orderby   = \Xtra\Addons\Query_Guard::orderby( $settings['orderby'] ?? 'date' );
		$order     = \Xtra\Addons\Query_Guard::order( $settings['order'] ?? 'DESC' );
		$taxonomy  = \Xtra\Addons\Query_Guard::taxonomy( $this->get_post_taxonomy( $post_type ), $post_type );

		$args = array(
			'post_type'      => $post_type,
			'posts_per_page' => $per_page,
			'orderby'        => $orderby,
			'order'          => $order,
			'post_status'    => 'publish',
			'has_password'   => false,
		);

		$query = new \WP_Query( $args );

		// Data stored on wrapper so the JS handler can pass it back in AJAX requests.
		$query_data = wp_json_encode(
			array(
				'post_type'      => $post_type,
				'posts_per_page' => $per_page,
				'orderby'        => $orderby,
				'order'          => $order,
				'card_skin'      => $skin,
				'show_thumbnail' => $settings['show_thumbnail'],
				'show_excerpt'   => $settings['show_excerpt'],
				'show_meta'      => $settings['show_meta'],
				'read_more_text' => sanitize_text_field( $settings['read_more_text'] ),
				'taxonomy'       => $taxonomy,
			)
		);

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'      => array( 'xtra-post-grid', 'xtra-post-grid--' . $skin ),
				'data-cols'  => esc_attr( $cols ),
				'data-skin'  => esc_attr( $skin ),
				'data-query' => $query_data,
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php if ( 'yes' === $settings['show_filter_bar'] ) : ?>
				<div class="xtra-post-grid__filter">
					<button class="xtra-post-grid__filter-btn is-active" data-cat="all">
						<?php esc_html_e( 'All', 'talindo-addons-for-elementor' ); ?>
					</button>
					<?php
					$terms = get_terms(
						array(
							'taxonomy'   => $taxonomy,
							'hide_empty' => true,
						)
					);
					if ( ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) :
							?>
							<button class="xtra-post-grid__filter-btn" data-cat="<?php echo esc_attr( $term->slug ); ?>">
								<?php echo esc_html( $term->name ); ?>
							</button>
						<?php endforeach;
					}
					?>
				</div>
			<?php endif; ?>

			<div class="xtra-post-grid__items">
				<?php
				if ( $query->have_posts() ) :
					while ( $query->have_posts() ) :
						$query->the_post();
						self::output_card( $settings, $skin );
					endwhile;
					wp_reset_postdata();
				else :
					?>
					<p class="xtra-post-grid__empty"><?php esc_html_e( 'No posts found.', 'talindo-addons-for-elementor' ); ?></p>
					<?php
				endif;
				?>
			</div>

			<?php if ( 'yes' === $settings['show_load_more'] && $query->max_num_pages > 1 ) : ?>
				<div class="xtra-post-grid__load-more-wrap">
					<button
						class="xtra-post-grid__load-more xtra-focusable"
						data-page="1"
						data-max="<?php echo esc_attr( $query->max_num_pages ); ?>"
					>
						<?php esc_html_e( 'Load More', 'talindo-addons-for-elementor' ); ?>
					</button>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Return registered public post types as select options.
	 *
	 * @return array<string, string>
	 */
	private function get_post_type_options(): array {
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$options    = array();
		foreach ( $post_types as $pt ) {
			if ( in_array( $pt->name, \Xtra\Addons\Query_Guard::BLOCKED_TYPES, true ) ) {
				continue;
			}
			$options[ $pt->name ] = esc_html( $pt->label );
		}
		return $options;
	}

	/**
	 * Resolve the primary hierarchical taxonomy for a given post type.
	 * Falls back to 'category' for the default `post` type.
	 *
	 * @param string $post_type Post type slug.
	 * @return string Taxonomy slug.
	 */
	private function get_post_taxonomy( string $post_type ): string {
		if ( 'post' === $post_type ) {
			return 'category';
		}

		$taxonomies = get_object_taxonomies( $post_type, 'objects' );

		foreach ( $taxonomies as $taxonomy ) {
			if ( $taxonomy->hierarchical && $taxonomy->show_ui ) {
				return $taxonomy->name;
			}
		}

		// Fallback: first available taxonomy.
		$names = array_keys( $taxonomies );
		return $names[0] ?? 'category';
	}
}
