<?php
/**
 * Posts Widget
 *
 * Elementor widget for displaying posts in a grid layout.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\HtmlTag;
use MobiusStudio\SweipeWidgets\Elementor\Services\ViewablePostType;
use Elementor\Controls_Manager;

/**
 * Class PostsWidget
 *
 * Posts grid widget for Elementor.
 */
class PostsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-posts';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Posts', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-posts-grid';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'posts', 'blog', 'grid', 'articles' );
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
			'post_type',
			array(
				'label'   => esc_html__( 'Post Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'post',
				'options' => $this->get_post_types(),
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => esc_html__( 'Posts Per Page', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 6,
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
				'options'     => $this->get_taxonomy_terms( 'category' ),
				'description' => esc_html__( 'Leave empty to show all categories.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Order By', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'          => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
					'title'         => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
					'rand'          => esc_html__( 'Random', 'sweipe-widgets-for-elementor' ),
					'comment_count' => esc_html__( 'Comment Count', 'sweipe-widgets-for-elementor' ),
					'modified'      => esc_html__( 'Modified Date', 'sweipe-widgets-for-elementor' ),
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
			'show_image',
			array(
				'label'        => esc_html__( 'Show Image', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'image_ratio',
			array(
				'label'     => esc_html__( 'Image Ratio', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '16-9',
				'options'   => array(
					'1-1'   => '1:1',
					'4-3'   => '4:3',
					'4-5'   => '4:5',
					'16-9'  => '16:9',
					'21-9'  => '21:9',
					'3-4'   => '3:4',
					'9-16'  => '9:16',
				),
				/* #412 (CR-travel-8). Two things were wrong here and only one of them was the
				 * missing 4:5 — the ratio the family locks three of the ten sibling-flavour demos'
				 * blog cards to.
				 *
				 * The other is that `var(--sweipe-ratio-{{VALUE}})` has NO FALLBACK, so an
				 * unlisted value is not a default: it is an undefined custom property, an
				 * invalid `padding-bottom`, and an image box that collapses to zero height.
				 * fm-travel's first build shipped a blog teaser with no photographs and no
				 * console error. A missing value must degrade to the widget's own default, not
				 * to nothing — the sibling of #410's whole class, one layer down in CSS. */
				'selectors' => array(
					'{{WRAPPER}} [data-post-image]' => '--sweipe-widget-image-ratio: var(--sweipe-ratio-{{VALUE}}, var(--sweipe-ratio-16-9, 56.25%));',
				),
				'condition' => array(
					'show_image' => 'yes',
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
			'title_tag',
			array(
				'label'     => esc_html__( 'Title Tag', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'h3',
				'options'   => array(
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
				),
				'condition' => array(
					'show_title' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => esc_html__( 'Show Excerpt', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'excerpt_length',
			array(
				'label'     => esc_html__( 'Excerpt Length', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 20,
				'min'       => 1,
				'max'       => 100,
				'condition' => array(
					'show_excerpt' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_meta',
			array(
				'label'        => esc_html__( 'Show Meta', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'meta_items',
			array(
				'label'       => esc_html__( 'Meta Items', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'default'     => array( 'date', 'author' ),
				'options'     => array(
					'date'     => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
					'author'   => esc_html__( 'Author', 'sweipe-widgets-for-elementor' ),
					'comments' => esc_html__( 'Comments', 'sweipe-widgets-for-elementor' ),
					'category' => esc_html__( 'Category', 'sweipe-widgets-for-elementor' ),
				),
				'condition'   => array(
					'show_meta' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_read_more',
			array(
				'label'        => esc_html__( 'Show Read More', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'read_more_text',
			array(
				'label'     => esc_html__( 'Read More Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Read More', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_read_more' => 'yes',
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
		// Card Style Section.
		$this->start_controls_section(
			'section_card_style',
			array(
				'label' => esc_html__( 'Card', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'card_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-post-item]'
		);

		/* #412 (CR-travel-5). The label said "Padding" on a section called "Card" and the
		 * selector was `[data-post-content]` — the copy block BELOW the image, not the card. It
		 * is not mistargeted: all three sibling-flavour demos that set it pass a zero top precisely
		 * so the image stays flush to the card edge, which is what padding the CONTENT means and
		 * what padding the ITEM would have destroyed. Retargeting it would have silently changed
		 * three shipped demos to fix a name.
		 *
		 * So the name is fixed, not the target — and the capability that really was missing gets
		 * its own control below: there was no way to inset a Posts card as a whole. */
		$this->add_padding_control(
			'card_padding',
			esc_html__( 'Content padding', 'sweipe-widgets-for-elementor' ),
			'[data-post-content]'
		);

		$this->add_padding_control(
			'card_inset',
			esc_html__( 'Card padding', 'sweipe-widgets-for-elementor' ),
			'[data-post-item]'
		);

		$this->add_border_control( 'card_border', '[data-post-item]' );

		$this->add_border_radius_control(
			'card_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-post-item]'
		);

		$this->add_box_shadow_control( 'card_box_shadow', '[data-post-item]' );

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
			'[data-post-title]'
		);

		$this->add_color_control(
			'title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-post-title]'
		);

		$this->add_color_control(
			'title_hover_color',
			esc_html__( 'Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-post-title]:hover'
		);

		$this->add_margin_control(
			'title_margin',
			esc_html__( 'Margin', 'sweipe-widgets-for-elementor' ),
			'[data-post-title]'
		);

		$this->end_controls_section();

		// Excerpt Style Section.
		$this->start_controls_section(
			'section_excerpt_style',
			array(
				'label'     => esc_html__( 'Excerpt', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_excerpt' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'excerpt',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-post-excerpt]'
		);

		$this->add_color_control(
			'excerpt_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-post-excerpt]'
		);

		$this->add_margin_control(
			'excerpt_margin',
			esc_html__( 'Margin', 'sweipe-widgets-for-elementor' ),
			'[data-post-excerpt]'
		);

		$this->end_controls_section();

		// Meta Style Section.
		$this->start_controls_section(
			'section_meta_style',
			array(
				'label'     => esc_html__( 'Meta', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_meta' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'meta',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-post-meta]'
		);

		$this->add_color_control(
			'meta_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-post-meta]'
		);

		$this->add_margin_control(
			'meta_margin',
			esc_html__( 'Margin', 'sweipe-widgets-for-elementor' ),
			'[data-post-meta]'
		);

		$this->end_controls_section();

		// Read More Style Section.
		$this->start_controls_section(
			'section_read_more_style',
			array(
				'label'     => esc_html__( 'Read More', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_read_more' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'read_more',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-post-read-more]'
		);

		$this->add_color_control(
			'read_more_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-post-read-more]'
		);

		$this->add_color_control(
			'read_more_hover_color',
			esc_html__( 'Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-post-read-more]:hover'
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
			'post_type'              => ViewablePostType::resolve( $settings['post_type'] ?? 'post' ),
			'posts_per_page'         => max( 1, min( 50, absint( $settings['posts_per_page'] ) ) ),
			'orderby'                => $settings['orderby'],
			'order'                  => $settings['order'],
			'post_status'            => 'publish',
			// This widget renders titles + excerpts; pagination metadata isn't used, so skip
			// SQL_CALC_FOUND_ROWS. Term cache is not used by render — drop it. Meta cache stays
			// (post meta is read by the_post_thumbnail() / featured image filters).
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);

		if ( ! empty( $settings['categories'] ) ) {
			$args['category__in']          = array_map( 'absint', (array) $settings['categories'] );
			$args['update_post_term_cache'] = true; // Categories are about to be queried by name in the loop.
		}

		$query = new \WP_Query( $args );

		if ( ! $query->have_posts() ) {
			echo '<p>' . esc_html__( 'No posts found.', 'sweipe-widgets-for-elementor' ) . '</p>';
			return;
		}

		?>
		<div data-sweipe-widget="posts">
			<?php
			while ( $query->have_posts() ) {
				$query->the_post();
				$this->render_post_item( $settings );
			}
			wp_reset_postdata();
			?>
		</div>
		<?php
	}

	/**
	 * Render a single post item.
	 *
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_post_item( array $settings ): void {
		$title_tag = HtmlTag::validate( $settings['title_tag'] ?? 'h3', 'h3' );
		?>
		<article data-post-item>
			<?php if ( 'yes' === $settings['show_image'] && has_post_thumbnail() ) : ?>
				<a href="<?php the_permalink(); ?>" data-post-image>
					<?php the_post_thumbnail( 'large' ); ?>
				</a>
			<?php endif; ?>

			<div data-post-content>
				<?php if ( 'yes' === $settings['show_meta'] && ! empty( $settings['meta_items'] ) ) : ?>
					<div data-post-meta>
						<?php $this->render_meta( $settings['meta_items'] ); ?>
					</div>
				<?php endif; ?>

				<?php if ( 'yes' === $settings['show_title'] ) : ?>
					<<?php echo esc_attr( $title_tag ); ?> data-post-title>
						<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
					</<?php echo esc_attr( $title_tag ); ?>>
				<?php endif; ?>

				<?php if ( 'yes' === $settings['show_excerpt'] ) : ?>
					<div data-post-excerpt>
						<?php echo esc_html( wp_trim_words( get_the_excerpt(), $settings['excerpt_length'], '...' ) ); ?>
					</div>
				<?php endif; ?>

				<?php if ( 'yes' === $settings['show_read_more'] ) : ?>
					<?php // #607: the post title rides along for assistive tech, or three cards make three links that all just say "Read more". ?>
					<a href="<?php the_permalink(); ?>" data-post-read-more>
						<?php echo esc_html( $settings['read_more_text'] ); ?><span class="screen-reader-text"><?php echo esc_html( ' ' . wp_strip_all_tags( get_the_title() ) ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}

	/**
	 * Render post meta items.
	 *
	 * @param array $meta_items Meta items to render.
	 * @return void
	 */
	private function render_meta( array $meta_items ): void {
		$output = array();

		foreach ( $meta_items as $item ) {
			switch ( $item ) {
				case 'date':
					$output[] = '<span data-meta-date>' . esc_html( get_the_date() ) . '</span>';
					break;
				case 'author':
					$output[] = '<span data-meta-author>' . esc_html( get_the_author() ) . '</span>';
					break;
				case 'comments':
					$output[] = '<span data-meta-comments>' . esc_html( get_comments_number() ) . ' ' . esc_html__( 'Comments', 'sweipe-widgets-for-elementor' ) . '</span>';
					break;
				case 'category':
					$categories = get_the_category();
					if ( ! empty( $categories ) ) {
						$cat_names  = array_map(
							function ( $cat ) {
								return $cat->name;
							},
							$categories
						);
						$output[]   = '<span data-meta-category>' . esc_html( implode( ', ', $cat_names ) ) . '</span>';
					}
					break;
			}
		}

		echo wp_kses_post( implode( '<span data-meta-separator></span>', $output ) );
	}
}
