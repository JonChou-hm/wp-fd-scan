<?php
/**
 * Testimonials Widget
 *
 * Elementor widget for displaying testimonials in a carousel.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class TestimonialsWidget
 *
 * Testimonials carousel widget for Elementor.
 */
class TestimonialsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-testimonials';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Testimonials', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-testimonial-carousel';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'testimonials', 'carousel', 'slider', 'reviews' );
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
				'autoplay_default' => 'yes',
				'loop_default'     => 'yes',
			)
		);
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
				'label'   => esc_html__( 'Number of Testimonials', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 6,
				'min'     => 1,
				'max'     => 50,
			)
		);

		$this->add_control(
			'categories',
			array(
				'label'       => esc_html__( 'Categories', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_taxonomy_terms( 'sweipe_testimonials_categories' ),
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
					'date'  => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
					'title' => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
					'rand'  => esc_html__( 'Random', 'sweipe-widgets-for-elementor' ),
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
			'show_avatar',
			array(
				'label'        => esc_html__( 'Show Avatar', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_name',
			array(
				'label'        => esc_html__( 'Show Name', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_rating',
			array(
				'label'        => esc_html__( 'Show Rating', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_quote_icon',
			array(
				'label'        => esc_html__( 'Show Quote Icon', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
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
			'[data-testimonial-item]'
		);

		$this->add_padding_control(
			'card_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-item]'
		);

		$this->add_border_control( 'card_border', '[data-testimonial-item]' );

		$this->add_border_radius_control(
			'card_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-item]'
		);

		$this->add_box_shadow_control( 'card_box_shadow', '[data-testimonial-item]' );

		$this->end_controls_section();

		// Quote Icon Style Section.
		$this->start_controls_section(
			'section_quote_style',
			array(
				'label'     => esc_html__( 'Quote Icon', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_quote_icon' => 'yes',
				),
			)
		);

		$this->add_control(
			'quote_icon_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-testimonial-quote]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'quote_icon_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-testimonial-quote]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Content Style Section.
		$this->start_controls_section(
			'section_content_style',
			array(
				'label' => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'content',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-content]'
		);

		$this->add_color_control(
			'content_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-content]'
		);

		$this->add_margin_control(
			'content_margin',
			esc_html__( 'Margin', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-content]'
		);

		$this->end_controls_section();

		// Avatar Style Section.
		$this->start_controls_section(
			'section_avatar_style',
			array(
				'label'     => esc_html__( 'Avatar', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_avatar' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'avatar_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 150,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 60,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-testimonial-avatar] img' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_border_radius_control(
			'avatar_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-avatar] img'
		);

		$this->end_controls_section();

		// Name Style Section.
		$this->start_controls_section(
			'section_name_style',
			array(
				'label'     => esc_html__( 'Name', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_name' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'name',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-name]'
		);

		$this->add_color_control(
			'name_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-testimonial-name]'
		);

		$this->end_controls_section();

		// Rating Style Section.
		$this->start_controls_section(
			'section_rating_style',
			array(
				'label'     => esc_html__( 'Rating', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_rating' => 'yes',
				),
			)
		);

		$this->add_control(
			'rating_color',
			array(
				'label'     => esc_html__( 'Star Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				// Round-12 (#195), same lesson as #185: a control DEFAULT is written into
				// Elementor's per-element CSS, which prints after every stylesheet — so a
				// default here permanently out-ranks `--sweipe-wc-rating-color` /
				// `--sweipe-wc-star-empty` and the token can never reach the stars. The
				// stylesheet defaults (testimonials.css) are the defaults now; this control
				// only speaks when a user actually picks a colour.
				'selectors' => array(
					'{{WRAPPER}} [data-testimonial-rating] [data-star-filled]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'rating_empty_color',
			array(
				'label'     => esc_html__( 'Empty Star Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				// #195: was '#ddd' — 1.13:1, and the reason every demo's testimonial stars
				// looked identical regardless of palette. See the note above.
				'selectors' => array(
					'{{WRAPPER}} [data-testimonial-rating] [data-star-empty]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'rating_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-testimonial-rating]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Navigation Style Section.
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
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'color: {{VALUE}};',
				),
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'arrow_bg_color',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		$this->add_heading( 'dots_heading', esc_html__( 'Dots', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'dot_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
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

		$args = array(
			'post_type'              => 'sweipe_testimonials',
			'posts_per_page'         => max( 1, min( 50, absint( $settings['posts_per_page'] ) ) ),
			'orderby'                => $settings['orderby'],
			'order'                  => $settings['order'],
			'post_status'            => 'publish',
			'no_found_rows'          => true,
			// render_testimonial_item reads _sweipe_testimonial_rating per post; keep meta primed.
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);

		if ( ! empty( $settings['categories'] ) ) {
			$args['tax_query']              = array(
				array(
					'taxonomy' => 'sweipe_testimonials_categories',
					'field'    => 'term_id',
					'terms'    => array_map( 'absint', (array) $settings['categories'] ),
				),
			);
			$args['update_post_term_cache'] = true;
		}

		$query = new \WP_Query( $args );

		if ( ! $query->have_posts() ) {
			echo '<p>' . esc_html__( 'No testimonials found.', 'sweipe-widgets-for-elementor' ) . '</p>';
			return;
		}

		$slide_count = $query->post_count;
		?>
		<div data-sweipe-widget="testimonials" data-embla="
		<?php
		echo esc_attr(
			$this->get_embla_config(
				$settings,
				array(
					'scroll' => true,
					'align'  => true,
				)
			)
		);
		?>
															">
			<div data-embla-viewport>
				<div data-embla-container>
					<?php
					while ( $query->have_posts() ) {
						$query->the_post();
						$this->render_testimonial_item( $settings );
					}
					wp_reset_postdata();
					?>
				</div>
			</div>

			<?php
			if ( $slide_count > 1 ) {
				$this->render_carousel_nav( $settings );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render a single testimonial item.
	 *
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_testimonial_item( array $settings ): void {
		$rating = get_post_meta( get_the_ID(), '_sweipe_testimonial_rating', true );
		$rating = $rating ? (int) $rating : 5;
		?>
		<div data-embla-slide data-testimonial-item>
			<?php if ( 'yes' === $settings['show_quote_icon'] ) : ?>
				<div data-testimonial-quote>
					<svg viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor">
						<path d="M6 17h3l2-4V7H5v6h3zm8 0h3l2-4V7h-6v6h3z"/>
					</svg>
				</div>
			<?php endif; ?>

			<div data-testimonial-content>
				<?php the_content(); ?>
			</div>

			<?php if ( 'yes' === $settings['show_rating'] ) : ?>
				<div data-testimonial-rating>
					<?php
					for ( $i = 1; $i <= 5; $i++ ) {
						if ( $i <= $rating ) {
							echo '<span data-star-filled>&#9733;</span>';
						} else {
							echo '<span data-star-empty>&#9733;</span>';
						}
					}
					?>
				</div>
			<?php endif; ?>

			<div data-testimonial-author>
				<?php if ( 'yes' === $settings['show_avatar'] && has_post_thumbnail() ) : ?>
					<div data-testimonial-avatar>
						<?php the_post_thumbnail( 'thumbnail' ); ?>
					</div>
				<?php endif; ?>

				<?php if ( 'yes' === $settings['show_name'] ) : ?>
					<div data-testimonial-name><?php the_title(); ?></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
