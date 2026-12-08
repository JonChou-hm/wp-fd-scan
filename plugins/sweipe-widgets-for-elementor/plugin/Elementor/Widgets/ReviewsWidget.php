<?php
/**
 * Reviews Widget
 *
 * Elementor widget for displaying customer reviews with star ratings.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Utils;

/**
 * Class ReviewsWidget
 *
 * Reviews widget for Elementor.
 */
class ReviewsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-reviews';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Reviews', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-review';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'reviews', 'rating', 'stars', 'testimonial' );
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
		$this->register_layout_controls();
		$this->register_carousel_controls(
			array(
				'per_view'          => false,
				'gap'               => false,
				'scroll'            => true,
				'align'             => true,
				'autoplay_default'  => '',
				'loop_default'      => 'yes',
				'section_condition' => array(
					'layout' => 'carousel',
				),
			)
		);
		$this->register_card_style_controls();
		$this->register_image_style_controls();
		$this->register_stars_style_controls();
		$this->register_content_style_controls();
		$this->register_source_style_controls();
		$this->register_navigation_style_controls();
	}

	/**
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_reviews',
			array(
				'label' => esc_html__( 'Reviews', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		// 3f: the rows can be the comments on a page — each with a rating, a headline and the
		// visit as comment meta — with the average, a five-row meter distribution, the external
		// sources and a "Write a review" sheet around them.
		$this->add_control( 'source', array( 'label' => esc_html__( 'Source', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::SELECT, 'default' => 'manual', 'options' => array( 'manual' => esc_html__( 'Reviews below', 'sweipe-widgets-for-elementor' ), 'comments' => esc_html__( 'Comments on a page (guest reviews)', 'sweipe-widgets-for-elementor' ) ) ) );
		$this->add_control( 'comments_page', array( 'label' => esc_html__( 'Page id (0 = the reviews page, else this page)', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::NUMBER, 'default' => 0, 'min' => 0, 'condition' => array( 'source' => 'comments' ) ) );
		$this->add_control( 'comments_limit', array( 'label' => esc_html__( 'Limit (0 = all)', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::NUMBER, 'default' => 0, 'min' => 0, 'condition' => array( 'source' => 'comments' ) ) );
		$this->add_control( 'show_summary', array( 'label' => esc_html__( 'Summary card (average, distribution)', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => array( 'source' => 'comments' ) ) );
		$this->add_control( 'show_form', array( 'label' => esc_html__( '"Write a review" sheet', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => array( 'source' => 'comments', 'show_summary' => 'yes' ) ) );
		$this->add_control( 'show_avatars', array( 'label' => esc_html__( 'Avatars (Gravatar)', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '', 'condition' => array( 'source' => 'comments' ) ) );

		$sources = new Repeater();
		$sources->add_control( 'name', array( 'label' => esc_html__( 'Name', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::TEXT, 'default' => 'Google' ) );
		$sources->add_control( 'value', array( 'label' => esc_html__( 'Rating', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::TEXT, 'default' => '4.7' ) );
		$sources->add_control( 'count', array( 'label' => esc_html__( 'Count', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::TEXT, 'default' => '251' ) );
		$sources->add_control( 'url', array( 'label' => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::URL, 'default' => array( 'url' => '' ) ) );
		$this->add_control( 'sources', array( 'label' => esc_html__( 'External sources', 'sweipe-widgets-for-elementor' ), 'type' => Controls_Manager::REPEATER, 'fields' => $sources->get_controls(), 'default' => array(), 'title_field' => '{{{ name }}} · {{{ value }}}', 'condition' => array( 'source' => 'comments', 'show_summary' => 'yes' ) ) );

		foreach ( array( 'verified' => esc_html__( 'Verified badge', 'sweipe-widgets-for-elementor' ), 'visit' => esc_html__( 'Visit label', 'sweipe-widgets-for-elementor' ), 'reply' => esc_html__( 'Reply label', 'sweipe-widgets-for-elementor' ), 'open' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ), 'form_title' => esc_html__( 'Sheet title', 'sweipe-widgets-for-elementor' ), 'sources' => esc_html__( 'Sources heading', 'sweipe-widgets-for-elementor' ) ) as $key => $label ) {
			$this->add_control( 'label_' . $key, array( 'label' => $label, 'type' => Controls_Manager::TEXT, 'default' => \MobiusStudio\SweipeWidgets\Restaurant\Reviews::labels()[ $key ], 'condition' => array( 'source' => 'comments' ) ) );
		}

		$repeater = new Repeater();

		$repeater->add_control(
			'reviewer_image',
			array(
				'label'   => esc_html__( 'Reviewer Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => Utils::get_placeholder_image_src(),
				),
			)
		);

		$repeater->add_control(
			'reviewer_name',
			array(
				'label'       => esc_html__( 'Reviewer Name', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'John Doe', 'sweipe-widgets-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'reviewer_title',
			array(
				'label'       => esc_html__( 'Reviewer Title/Position', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'CEO at Company', 'sweipe-widgets-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'rating',
			array(
				'label'   => esc_html__( 'Rating', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '5',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
				),
			)
		);

		$repeater->add_control(
			'review_content',
			array(
				'label'       => esc_html__( 'Review Content', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => esc_html__( 'This is an amazing product! I highly recommend it to everyone. The quality is outstanding and the service is excellent.', 'sweipe-widgets-for-elementor' ),
				'label_block' => true,
				'rows'        => 5,
			)
		);

		$repeater->add_control(
			'review_date',
			array(
				'label'       => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Jan 15, 2025', 'sweipe-widgets-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'review_source',
			array(
				'label'   => esc_html__( 'Source', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'google',
				'options' => array(
					'none'       => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'google'     => esc_html__( 'Google', 'sweipe-widgets-for-elementor' ),
					'yelp'       => esc_html__( 'Yelp', 'sweipe-widgets-for-elementor' ),
					'facebook'   => esc_html__( 'Facebook', 'sweipe-widgets-for-elementor' ),
					'custom'     => esc_html__( 'Custom', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'source_url',
			array(
				'label'       => esc_html__( 'Source URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'review_source!' => 'none',
				),
			)
		);

		$this->add_control(
			'reviews',
			array(
				'label'       => esc_html__( 'Reviews', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'reviewer_name'  => esc_html__( 'John Doe', 'sweipe-widgets-for-elementor' ),
						'reviewer_title' => esc_html__( 'CEO at TechCorp', 'sweipe-widgets-for-elementor' ),
						'rating'         => '5',
						'review_content' => esc_html__( 'Absolutely fantastic service! The team went above and beyond to meet our needs. I would highly recommend them to anyone looking for quality and reliability.', 'sweipe-widgets-for-elementor' ),
						'review_date'    => esc_html__( 'Jan 15, 2025', 'sweipe-widgets-for-elementor' ),
						'review_source'  => 'google',
					),
					array(
						'reviewer_name'  => esc_html__( 'Jane Smith', 'sweipe-widgets-for-elementor' ),
						'reviewer_title' => esc_html__( 'Marketing Director', 'sweipe-widgets-for-elementor' ),
						'rating'         => '5',
						'review_content' => esc_html__( 'Outstanding experience from start to finish. The attention to detail and customer support exceeded all my expectations.', 'sweipe-widgets-for-elementor' ),
						'review_date'    => esc_html__( 'Jan 10, 2025', 'sweipe-widgets-for-elementor' ),
						'review_source'  => 'facebook',
					),
					array(
						'reviewer_name'  => esc_html__( 'Mike Johnson', 'sweipe-widgets-for-elementor' ),
						'reviewer_title' => esc_html__( 'Small Business Owner', 'sweipe-widgets-for-elementor' ),
						'rating'         => '4',
						'review_content' => esc_html__( 'Great product and excellent value for money. The team was responsive and helpful throughout the entire process.', 'sweipe-widgets-for-elementor' ),
						'review_date'    => esc_html__( 'Jan 5, 2025', 'sweipe-widgets-for-elementor' ),
						'review_source'  => 'yelp',
					),
				),
				'title_field' => '{{{ reviewer_name }}}',
				'condition'   => array( 'source' => 'manual' ),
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

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => array(
					'grid'     => esc_html__( 'Grid', 'sweipe-widgets-for-elementor' ),
					'carousel' => esc_html__( 'Carousel', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		// Drives both the grid columns and the carousel slides-per-view (--embla-cols).
		$this->add_columns_control(
			'columns',
			esc_html__( 'Columns', 'sweipe-widgets-for-elementor' ),
			array(
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="reviews"]' => '--reviews-columns: {{VALUE}}; --embla-cols: {{VALUE}};',
				),
			)
		);

		$this->add_gap_control(
			'gap',
			esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
			array(
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="reviews"]' => '--reviews-gap: {{SIZE}}{{UNIT}}; --embla-gap: {{SIZE}}{{UNIT}};',
				),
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
			'show_date',
			array(
				'label'        => esc_html__( 'Show Date', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_source',
			array(
				'label'        => esc_html__( 'Show Source', 'sweipe-widgets-for-elementor' ),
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
	 * Register card style controls.
	 *
	 * @return void
	 */
	private function register_card_style_controls(): void {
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
			'[data-review-card]'
		);

		$this->add_padding_control(
			'card_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-review-card]'
		);

		$this->add_border_control( 'card_border', '[data-review-card]' );

		$this->add_border_radius_control(
			'card_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-review-card]'
		);

		$this->add_box_shadow_control( 'card_box_shadow', '[data-review-card]' );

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

		$this->add_responsive_control(
			'image_size',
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
					'{{WRAPPER}} [data-review-image]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
					'%'  => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => '%',
					'size' => 50,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-review-image]' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_spacing',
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
					'size' => 12,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-review-header]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register stars style controls.
	 *
	 * @return void
	 */
	private function register_stars_style_controls(): void {
		$this->start_controls_section(
			'section_stars_style',
			array(
				'label'     => esc_html__( 'Stars', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_rating' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'stars_size',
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
				'default'    => array(
					'unit' => 'px',
					'size' => 16,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-review-rating]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'stars_filled_color',
			array(
				'label'     => esc_html__( 'Filled Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffc107',
				'selectors' => array(
					'{{WRAPPER}} [data-star-filled]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'stars_empty_color',
			array(
				'label'     => esc_html__( 'Empty Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#e0e0e0',
				'selectors' => array(
					'{{WRAPPER}} [data-star-empty]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'stars_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 20,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 2,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-review-rating]' => 'gap: {{SIZE}}{{UNIT}};',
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

		// Name styles.
		$this->add_heading( 'name_heading', esc_html__( 'Name', 'sweipe-widgets-for-elementor' ) );

		$this->add_typography_section(
			'name',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-review-name]'
		);

		$this->add_color_control(
			'name_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-review-name]'
		);

		// Title styles.
		$this->add_heading( 'title_heading', esc_html__( 'Title/Position', 'sweipe-widgets-for-elementor' ) );

		$this->add_typography_section(
			'title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-review-title]'
		);

		$this->add_color_control(
			'title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-review-title]'
		);

		// Content styles.
		$this->add_heading( 'content_heading', esc_html__( 'Review Content', 'sweipe-widgets-for-elementor' ) );

		$this->add_typography_section(
			'content',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-review-content]'
		);

		$this->add_color_control(
			'content_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-review-content]'
		);

		// Date styles.
		$this->add_heading( 'date_heading', esc_html__( 'Date', 'sweipe-widgets-for-elementor' ) );

		$this->add_typography_section(
			'date',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-review-date]'
		);

		$this->add_color_control(
			'date_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-review-date]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register source style controls.
	 *
	 * @return void
	 */
	private function register_source_style_controls(): void {
		$this->start_controls_section(
			'section_source_style',
			array(
				'label'     => esc_html__( 'Source', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_source' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'source_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 40,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 16,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-review-source] i, {{WRAPPER}} [data-review-source] svg' => 'font-size: {{SIZE}}{{UNIT}}; width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'source_icon_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-review-source] i, {{WRAPPER}} [data-review-source] svg' => 'color: {{VALUE}}; fill: {{VALUE}};',
				),
			)
		);

		$this->add_color_control(
			'source_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-review-source]'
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
					'layout' => 'carousel',
				),
			)
		);

		// Arrows heading.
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
				'default'   => 'rgba(0, 0, 0, 0.5)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		// Dots heading.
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
				'default'   => 'rgba(0, 0, 0, 0.3)',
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
				'default'   => '',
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

		$reviews = $settings['reviews'] ?? array();
		$layout  = $settings['layout'] ?? 'grid';

		if ( 'comments' === ( $settings['source'] ?? 'manual' ) ) {
			$this->render_comments( $settings, (string) $layout );
			return;
		}

		if ( empty( $reviews ) ) {
			return;
		}

		if ( 'carousel' === $layout ) {
			$this->render_carousel( $reviews, $settings );
			return;
		}

		?>
		<div data-sweipe-widget="reviews" data-layout="grid">
			<div data-reviews-grid>
				<?php foreach ( $reviews as $index => $review ) : ?>
					<?php $this->render_review_card( $review, $settings, $index ); ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The comments source: summary aside + the cards + the sheet form (3f).
	 *
	 * @param array  $settings Settings.
	 * @param string $layout   grid|carousel.
	 * @return void
	 */
	private function render_comments( array $settings, string $layout ): void {
		$reviews_class = \MobiusStudio\SweipeWidgets\Restaurant\Reviews::class;
		$page          = $reviews_class::page_id( (int) ( $settings['comments_page'] ?? 0 ) );
		$labels        = array();

		foreach ( array( 'verified', 'visit', 'reply', 'open', 'form_title', 'sources' ) as $key ) {
			if ( '' !== trim( (string) ( $settings[ 'label_' . $key ] ?? '' ) ) ) {
				$labels[ $key ] = (string) $settings[ 'label_' . $key ];
			}
		}

		$reviews = array();

		foreach ( $reviews_class::items( $page, (int) ( $settings['comments_limit'] ?? 0 ) ) as $r ) {
			$reviews[] = array(
				'reviewer_image' => array( 'url' => 'yes' === ( $settings['show_avatars'] ?? '' ) ? $r['avatar'] : '' ),
				'reviewer_name'  => $r['author'],
				'reviewer_title' => '',
				'rating'         => $r['rating'],
				'review_content' => $r['text'],
				'review_date'    => $r['date_label'],
				'review_source'  => 'none',
				'source_url'     => array( 'url' => '' ),
				'headline'       => $r['title'],
				'visit'          => $r['visit'],
				'verified'       => $r['verified'],
				'reply'          => $r['reply'],
				'labels'         => $labels,
			);
		}

		$reviews_class::enqueue();
		$summary = 'yes' === ( $settings['show_summary'] ?? 'yes' );
		$form    = $summary && 'yes' === ( $settings['show_form'] ?? 'yes' );
		$sources = array();

		foreach ( (array) ( $settings['sources'] ?? array() ) as $src ) {
			$sources[] = array( 'name' => (string) ( $src['name'] ?? '' ), 'value' => (string) ( $src['value'] ?? '' ), 'count' => (string) ( $src['count'] ?? '' ), 'url' => (string) ( $src['url']['url'] ?? '' ) );
		}

		echo '<div class="sweipe-reviews" data-sweipe-component="reviews" data-source="comments" data-page="' . (int) $page . '">';
		echo wp_kses( $reviews_class::thanks( $labels ), self::html_allowed() );
		echo '<div class="sweipe-reviews__layout' . ( $summary ? '' : ' sweipe-reviews__layout--plain' ) . '">';

		if ( $summary ) {
			echo wp_kses( '<aside class="sweipe-reviews__aside">' . $reviews_class::summary_markup( array( 'page' => $page, 'sources' => $sources, 'form' => $form, 'labels' => $labels ) ) . '</aside>', self::html_allowed() );
		}

		echo '<div class="sweipe-reviews__main">';

		if ( empty( $reviews ) ) {
			echo '<p class="sweipe-reviews__empty">' . esc_html__( 'No reviews yet — be the first.', 'sweipe-widgets-for-elementor' ) . '</p>';
		} elseif ( 'carousel' === $layout ) {
			$this->render_carousel( $reviews, $settings );
		} else {
			echo '<div data-sweipe-widget="reviews" data-layout="grid"><div data-reviews-grid>';

			foreach ( $reviews as $index => $review ) {
				$this->render_review_card( $review, $settings, (int) $index );
			}

			echo '</div></div>';
		}

		echo '</div></div>';

		if ( $form ) {
			echo wp_kses( $reviews_class::form( $page, $labels ), self::html_allowed() );
		}

		echo '</div>';
	}

	/**
	 * Render the carousel layout (Embla).
	 *
	 * @param array $reviews  Review items.
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_carousel( array $reviews, array $settings ): void {
		$carousel_opts = array(
			'scroll' => true,
			'align'  => true,
		);
		?>
		<div data-sweipe-widget="reviews" data-layout="carousel" data-embla="<?php echo esc_attr( $this->get_embla_config( $settings, $carousel_opts ) ); ?>">
			<div data-embla-viewport>
				<div data-embla-container>
					<?php foreach ( $reviews as $index => $review ) : ?>
						<div data-embla-slide>
							<?php $this->render_review_card( $review, $settings, $index ); ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<?php
			if ( count( $reviews ) > 1 ) {
				$this->render_carousel_nav( $settings );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render a single review card.
	 *
	 * @param array $review   Review data.
	 * @param array $settings Widget settings.
	 * @param int   $index    Review index.
	 * @return void
	 */
	private function render_review_card( array $review, array $settings, int $index ): void {
		$reviewer_image = $review['reviewer_image']['url'] ?? '';
		$reviewer_name  = $review['reviewer_name'] ?? '';
		$reviewer_title = $review['reviewer_title'] ?? '';
		$rating         = (int) ( $review['rating'] ?? 5 );
		$content        = $review['review_content'] ?? '';
		$date           = $review['review_date'] ?? '';
		$source         = $review['review_source'] ?? 'none';
		$source_url     = $review['source_url']['url'] ?? '';
		$is_external    = ! empty( $review['source_url']['is_external'] );
		$nofollow       = ! empty( $review['source_url']['nofollow'] );

		$show_rating = 'yes' === $settings['show_rating'];
		$show_date   = 'yes' === $settings['show_date'];
		$show_source = 'yes' === $settings['show_source'];
		$headline    = (string) ( $review['headline'] ?? '' );
		$visit       = (string) ( $review['visit'] ?? '' );
		$reply       = is_array( $review['reply'] ?? null ) ? $review['reply'] : null;
		$labels      = array_merge( \MobiusStudio\SweipeWidgets\Restaurant\Reviews::labels(), (array) ( $review['labels'] ?? array() ) );
		?>
		<div data-review-card>
			<div data-review-header>
				<?php if ( $reviewer_image ) : ?>
					<img data-review-image
						src="<?php echo esc_url( $reviewer_image ); ?>"
						alt="<?php echo esc_attr( $reviewer_name ); ?>"
						loading="<?php echo 0 === $index ? 'eager' : 'lazy'; ?>" />
				<?php endif; ?>

				<div data-review-meta>
					<?php if ( $reviewer_name ) : ?>
						<h4 data-review-name><?php echo esc_html( $reviewer_name ); ?></h4>
					<?php endif; ?>

					<?php if ( $reviewer_title ) : ?>
						<span data-review-title><?php echo esc_html( $reviewer_title ); ?></span>
					<?php endif; ?>

					<?php if ( ! empty( $review['verified'] ) ) : ?>
						<span class="sweipe-chip sweipe-chip--tonal sweipe-chip--xs" data-review-verified><?php echo wp_kses( \MobiusStudio\SweipeWidgets\Restaurant\Reviews::check_icon(), self::svg_allowed() ); ?><span class="sweipe-chip__label"><?php echo esc_html( $labels['verified'] ); ?></span></span>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $show_rating ) : ?>
				<div data-review-rating data-rating="<?php echo esc_attr( $rating ); ?>">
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

			<?php if ( '' !== $headline ) : ?>
				<h5 data-review-headline><?php echo esc_html( $headline ); ?></h5>
			<?php endif; ?>

			<?php if ( $content ) : ?>
				<p data-review-content><?php echo esc_html( $content ); ?></p>
			<?php endif; ?>

			<?php if ( '' !== $visit ) : ?>
				<p data-review-visit><?php echo esc_html( $labels['visit'] . ': ' . $visit ); ?></p>
			<?php endif; ?>

			<?php if ( $reply ) : ?>
				<div data-review-reply><p data-review-reply-label><?php echo esc_html( $labels['reply'] ); ?></p><p data-review-reply-text><?php echo esc_html( (string) $reply['text'] ); ?></p></div>
			<?php endif; ?>

			<?php if ( ( $show_date && $date ) || ( $show_source && 'none' !== $source ) ) : ?>
				<div data-review-footer>
					<?php if ( $show_date && $date ) : ?>
						<span data-review-date><?php echo esc_html( $date ); ?></span>
					<?php endif; ?>

					<?php if ( $show_source && 'none' !== $source ) : ?>
						<?php $this->render_source( $source, $source_url, $is_external, $nofollow ); ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render source badge.
	 *
	 * @param string $source      Source type.
	 * @param string $source_url  Source URL.
	 * @param bool   $is_external Whether link is external.
	 * @param bool   $nofollow    Whether to add nofollow.
	 * @return void
	 */
	private function render_source( string $source, string $source_url, bool $is_external, bool $nofollow ): void {
		$source_icons = array(
			'google'     => 'fab fa-google',
			'yelp'       => 'fab fa-yelp',
			'facebook'   => 'fab fa-facebook',
			'custom'     => 'fas fa-link',
		);

		$source_names = array(
			'google'     => __( 'Google', 'sweipe-widgets-for-elementor' ),
			'yelp'       => __( 'Yelp', 'sweipe-widgets-for-elementor' ),
			'facebook'   => __( 'Facebook', 'sweipe-widgets-for-elementor' ),
			'custom'     => __( 'Verified', 'sweipe-widgets-for-elementor' ),
		);

		$icon_class = $source_icons[ $source ] ?? 'fas fa-link';
		$name       = $source_names[ $source ] ?? '';

		$tag        = $source_url ? 'a' : 'span';
		$attributes = '';

		if ( $source_url ) {
			$attributes .= ' href="' . esc_url( $source_url ) . '"';
			if ( $is_external ) {
				$attributes .= ' target="_blank"';
			}
			if ( $nofollow ) {
				$attributes .= ' rel="nofollow"';
			}
		}
		echo wp_kses( '<' . esc_html( $tag ) . ' data-review-source data-source="' . esc_attr( $source ) . '"' . $attributes . '>', self::html_allowed() );
		?>
			<i class="<?php echo esc_attr( $icon_class ); ?>" aria-hidden="true"></i>
			<?php echo esc_html( $name ); ?>
		</<?php echo esc_html( $tag ); ?>>
		<?php
	}
}
