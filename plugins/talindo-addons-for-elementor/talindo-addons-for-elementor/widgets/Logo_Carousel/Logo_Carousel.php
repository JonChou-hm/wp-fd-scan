<?php
namespace Xtra\Addons\Widgets;

use Elementor\Control_Media;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Image_Size;
use Elementor\Repeater;
use Elementor\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logo Carousel — client / partner logos as a static grid, a Swiper carousel or a seamless infinite marquee.
 */
class Logo_Carousel extends \Elementor\Widget_Base {

	/**
	 * Counter that keeps render-attribute keys unique when a logo is output more than once.
	 *
	 * @var int
	 */
	private $seq = 0;

	public function get_name(): string {
		return 'xtra-logo-carousel';
	}

	public function get_title(): string {
		return esc_html__( 'Logo Carousel', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-carousel';
	}

	public function get_categories(): array {
		return array( 'xtra-marketing' );
	}

	public function get_keywords(): array {
		return array( 'logo', 'logos', 'client', 'partner', 'brand', 'carousel', 'marquee', 'grid', 'ticker', 'slider', 'trusted', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/logo-carousel/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-logo-carousel', 'swiper' );
	}

	public function get_style_depends(): array {
		return array( 'swiper', 'xtra-logo-carousel', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function get_default_logos(): array {
		$logos = array();
		for ( $i = 1; $i <= 8; $i++ ) {
			$logos[] = array(
				'image' => array( 'url' => Utils::get_placeholder_image_src() ),
				/* translators: %d: number of the demo brand */
				'alt'   => sprintf( __( 'Brand %d', 'talindo-addons-for-elementor' ), $i ),
			);
		}
		return $logos;
	}

	private function register_content_controls(): void {

		// ---- Logos --------------------------------------------------------
		$this->start_controls_section(
			'section_logos',
			array(
				'label' => esc_html__( 'Logos', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Logo', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array( 'url' => Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'alt',
			array(
				'label'       => esc_html__( 'Alt Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'description' => esc_html__( 'The brand name. Falls back to the media library alt text or title.', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => 'https://example.com',
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'tooltip',
			array(
				'label'       => esc_html__( 'Tooltip / Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'description' => esc_html__( 'Optional. Shown as a native tooltip when hovering the logo.', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'hover_image',
			array(
				'label'       => esc_html__( 'Hover Logo', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'description' => esc_html__( 'Optional. Cross-fades to this image on hover (for example a colored version).', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'logos',
			array(
				'label'       => esc_html__( 'Logos', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => $this->get_default_logos(),
				'title_field' => '<img src="{{ image.url }}" alt="" style="width:28px;height:18px;object-fit:contain;vertical-align:middle;margin-inline-end:8px;background:#f1f1f1;border-radius:2px;"> {{ alt || tooltip }}',
			)
		);

		$this->add_control(
			'gallery',
			array(
				'label'       => esc_html__( 'Bulk Add from Gallery', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::GALLERY,
				'description' => esc_html__( 'Optional. Select many logos at once; they are added after the list above (no links).', 'talindo-addons-for-elementor' ),
				'separator'   => 'before',
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'thumbnail',
				'default'   => 'medium_large',
				'separator' => 'before',
			)
		);

		$this->add_control(
			'lazy_load',
			array(
				'label'        => esc_html__( 'Lazy Load Images', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Adds loading="lazy" and decoding="async". Turn off for logos high on the page (above the fold).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'aria_label',
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Our partners', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Announced by screen readers for the group of logos.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();

		// ---- Layout -------------------------------------------------------
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'carousel',
				'options' => array(
					'grid'     => esc_html__( 'Static grid', 'talindo-addons-for-elementor' ),
					'carousel' => esc_html__( 'Carousel (Swiper)', 'talindo-addons-for-elementor' ),
					'marquee'  => esc_html__( 'Infinite marquee', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => esc_html__( 'Logos per Row', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::NUMBER,
				'min'            => 1,
				'max'            => 12,
				'step'           => 1,
				'default'        => 5,
				'tablet_default' => 4,
				'mobile_default' => 2,
				'selectors'      => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-cols: {{VALUE}};',
				),
				'condition'      => array( 'layout' => array( 'grid', 'carousel' ) ),
			)
		);

		$this->add_responsive_control(
			'marquee_item_width',
			array(
				'label'          => esc_html__( 'Logo Box Width', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px', 'vw' ),
				'range'          => array(
					'px' => array( 'min' => 80, 'max' => 400 ),
					'vw' => array( 'min' => 10, 'max' => 60 ),
				),
				'default'        => array( 'size' => 190, 'unit' => 'px' ),
				'tablet_default' => array( 'size' => 170, 'unit' => 'px' ),
				'mobile_default' => array( 'size' => 140, 'unit' => 'px' ),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-item-w: {{SIZE}}{{UNIT}};',
				),
				'condition'      => array( 'layout' => 'marquee' ),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'          => esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px' ),
				'range'          => array( 'px' => array( 'min' => 0, 'max' => 100 ) ),
				'default'        => array( 'size' => 24, 'unit' => 'px' ),
				'tablet_default' => array( 'size' => 20, 'unit' => 'px' ),
				'mobile_default' => array( 'size' => 12, 'unit' => 'px' ),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'grid_justify',
			array(
				'label'     => esc_html__( 'Alignment (incomplete last row)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'default'   => 'center',
				'toggle'    => false,
				'selectors' => array(
					'{{WRAPPER}} .xtra-logo-carousel__grid' => 'justify-content: {{VALUE}};',
				),
				'condition' => array( 'layout' => 'grid' ),
			)
		);

		$this->end_controls_section();

		// ---- Carousel -----------------------------------------------------
		$this->start_controls_section(
			'section_carousel',
			array(
				'label'     => esc_html__( 'Carousel', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'layout' => 'carousel' ),
			)
		);

		$this->add_control(
			'autoplay',
			array(
				'label'        => esc_html__( 'Autoplay', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Disabled automatically for visitors who prefer reduced motion.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'autoplay_delay',
			array(
				'label'      => esc_html__( 'Autoplay Delay (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 500, 'max' => 10000, 'step' => 100 ) ),
				'default'    => array( 'size' => 2500, 'unit' => 'px' ),
				'condition'  => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'pause_on_hover',
			array(
				'label'        => esc_html__( 'Pause on Hover / Focus', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'show_pause_carousel',
			array(
				'label'        => esc_html__( 'Show Pause Button', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Lets visitors stop moving content (WCAG 2.2.2).', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'loop',
			array(
				'label'        => esc_html__( 'Infinite Loop', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Switched off automatically when there are too few logos to loop.', 'talindo-addons-for-elementor' ),
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'speed',
			array(
				'label'      => esc_html__( 'Transition Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 2000, 'step' => 50 ) ),
				'default'    => array( 'size' => 600, 'unit' => 'px' ),
			)
		);

		$this->add_control(
			'scroll_by',
			array(
				'label'   => esc_html__( 'Move by', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'one',
				'options' => array(
					'one'  => esc_html__( 'One logo', 'talindo-addons-for-elementor' ),
					'page' => esc_html__( 'A full page of logos', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'draggable',
			array(
				'label'        => esc_html__( 'Drag / Swipe', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_arrows',
			array(
				'label'        => esc_html__( 'Arrows', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'arrows_position',
			array(
				'label'     => esc_html__( 'Arrows Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'sides',
				'options'   => array(
					'sides'         => esc_html__( 'On the sides', 'talindo-addons-for-elementor' ),
					'bottom-center' => esc_html__( 'Below, centered', 'talindo-addons-for-elementor' ),
					'bottom-end'    => esc_html__( 'Below, at the end', 'talindo-addons-for-elementor' ),
					'bottom-start'  => esc_html__( 'Below, at the start', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_arrows' => 'yes' ),
			)
		);

		$this->add_control(
			'show_dots',
			array(
				'label'        => esc_html__( 'Dots', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();

		// ---- Marquee ------------------------------------------------------
		$this->start_controls_section(
			'section_marquee',
			array(
				'label'     => esc_html__( 'Marquee', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'layout' => 'marquee' ),
			)
		);

		$this->add_control(
			'marquee_direction',
			array(
				'label'   => esc_html__( 'Direction', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'rtl',
				'options' => array(
					'rtl' => esc_html__( 'Right to left (moves left)', 'talindo-addons-for-elementor' ),
					'ltr' => esc_html__( 'Left to right (moves right)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'marquee_speed',
			array(
				'label'       => esc_html__( 'Speed (px / second)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 10, 'max' => 300, 'step' => 5 ) ),
				'default'     => array( 'size' => 60, 'unit' => 'px' ),
				'description' => esc_html__( 'The speed stays constant however many logos you add.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'marquee_rows',
			array(
				'label'   => esc_html__( 'Rows', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1',
				'options' => array(
					'1' => esc_html__( 'One row', 'talindo-addons-for-elementor' ),
					'2' => esc_html__( 'Two rows (opposite directions)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'marquee_row_mode',
			array(
				'label'       => esc_html__( 'Row Content', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'split',
				'options'     => array(
					'split'  => esc_html__( 'Split logos between the rows', 'talindo-addons-for-elementor' ),
					'repeat' => esc_html__( 'Repeat all logos in both rows', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Repeated rows are hidden from screen readers and skipped by the keyboard.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'marquee_rows' => '2' ),
			)
		);

		$this->add_control(
			'marquee_pause_hover',
			array(
				'label'        => esc_html__( 'Pause on Hover / Focus', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'marquee_fade',
			array(
				'label'        => esc_html__( 'Fade Edges', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_pause_marquee',
			array(
				'label'        => esc_html__( 'Show Pause Button', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Lets visitors stop moving content (WCAG 2.2.2). Reduced-motion visitors get a static, wrapping grid instead.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Style controls
	// -------------------------------------------------------------------------

	private function register_style_controls(): void {

		// ---- Container ----------------------------------------------------
		$this->start_controls_section(
			'section_style_container',
			array(
				'label' => esc_html__( 'Container', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'container_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-logo-carousel',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'selector' => '{{WRAPPER}} .xtra-logo-carousel',
			)
		);

		$this->add_responsive_control(
			'container_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_shadow',
				'selector' => '{{WRAPPER}} .xtra-logo-carousel',
			)
		);

		$this->add_responsive_control(
			'container_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Logo box -----------------------------------------------------
		$this->start_controls_section(
			'section_style_box',
			array(
				'label' => esc_html__( 'Logo Box', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'box_aspect',
			array(
				'label'   => esc_html__( 'Aspect Ratio', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '5 / 3',
				'options' => array(
					'auto'   => esc_html__( 'Auto (follows the logo)', 'talindo-addons-for-elementor' ),
					'1 / 1'  => '1 : 1',
					'4 / 3'  => '4 : 3',
					'3 / 2'  => '3 : 2',
					'5 / 3'  => '5 : 3',
					'2 / 1'  => '2 : 1',
					'5 / 2'  => '5 : 2',
					'3 / 1'  => '3 : 1',
				),
				'description' => esc_html__( 'Equal-size boxes keep a mixed set of logos tidy.', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-logo-carousel__box' => 'aspect-ratio: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'box_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%', 'rem' ),
				'default'    => array(
					'top'      => 18,
					'right'    => 24,
					'bottom'   => 18,
					'left'     => 24,
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'box_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'default'    => array(
					'top'      => 14,
					'right'    => 14,
					'bottom'   => 14,
					'left'     => 14,
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'box_tabs' );

		foreach (
			array(
				'normal' => array( esc_html__( 'Normal', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-logo-carousel__box' ),
				'hover'  => array( esc_html__( 'Hover', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-logo-carousel__box:hover, {{WRAPPER}} .xtra-logo-carousel__box:focus-visible' ),
			) as $state => $def
		) {
			$this->start_controls_tab( 'box_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'box_bg_' . $state,
					'types'    => array( 'classic', 'gradient' ),
					'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
					'selector' => $def[1],
				)
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'box_border_' . $state,
					'selector' => $def[1],
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'box_shadow_' . $state,
					'selector' => $def[1],
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_control(
			'box_hover_heading',
			array(
				'label'     => esc_html__( 'Hover Motion', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'hover_lift',
			array(
				'label'      => esc_html__( 'Lift (px)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 24 ) ),
				'default'    => array( 'size' => 0, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-lift: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'hover_scale',
			array(
				'label'      => esc_html__( 'Scale', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0.9, 'max' => 1.3, 'step' => 0.01 ) ),
				'default'    => array( 'size' => 1, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-scale: {{SIZE}};',
				),
			)
		);

		$this->add_control(
			'box_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1.5, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.3, 'unit' => 's' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-dur: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'focus_color',
			array(
				'label'     => esc_html__( 'Keyboard Focus Ring', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'separator' => 'before',
				'selectors' => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-focus: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Logo image ---------------------------------------------------
		$this->start_controls_section(
			'section_style_image',
			array(
				'label' => esc_html__( 'Logo Image', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'image_height',
			array(
				'label'          => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px', '%', 'em', 'rem' ),
				'range'          => array(
					'px'  => array( 'min' => 10, 'max' => 240 ),
					'%'   => array( 'min' => 10, 'max' => 100 ),
					'em'  => array( 'min' => 1, 'max' => 15 ),
					'rem' => array( 'min' => 1, 'max' => 15 ),
				),
				'default'        => array( 'size' => 48, 'unit' => 'px' ),
				'tablet_default' => array( 'size' => 44, 'unit' => 'px' ),
				'mobile_default' => array( 'size' => 36, 'unit' => 'px' ),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-logo-carousel__img' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_max_width',
			array(
				'label'      => esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%', 'px' ),
				'range'      => array(
					'%'  => array( 'min' => 10, 'max' => 100 ),
					'px' => array( 'min' => 20, 'max' => 400 ),
				),
				'default'    => array( 'size' => 100, 'unit' => '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__img' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'image_fit',
			array(
				'label'     => esc_html__( 'Object Fit', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'contain',
				'options'   => array(
					'contain'    => esc_html__( 'Contain', 'talindo-addons-for-elementor' ),
					'cover'      => esc_html__( 'Cover', 'talindo-addons-for-elementor' ),
					'scale-down' => esc_html__( 'Scale down', 'talindo-addons-for-elementor' ),
					'fill'       => esc_html__( 'Fill', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-logo-carousel__img' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'image_effect_heading',
			array(
				'label'     => esc_html__( 'Grayscale and Opacity', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->start_controls_tabs( 'image_effect_tabs' );

		foreach (
			array(
				'normal' => array( esc_html__( 'Normal', 'talindo-addons-for-elementor' ), '--xtra-lc-gray', '--xtra-lc-op', 100, 0.7 ),
				'hover'  => array( esc_html__( 'Hover', 'talindo-addons-for-elementor' ), '--xtra-lc-gray-h', '--xtra-lc-op-h', 0, 1 ),
			) as $state => $def
		) {
			$this->start_controls_tab( 'image_effect_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_control(
				'image_gray_' . $state,
				array(
					'label'      => esc_html__( 'Grayscale (%)', 'talindo-addons-for-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( '%' ),
					'range'      => array( '%' => array( 'min' => 0, 'max' => 100 ) ),
					'default'    => array( 'size' => $def[3], 'unit' => '%' ),
					'selectors'  => array(
						'{{WRAPPER}} .xtra-logo-carousel' => $def[1] . ': {{SIZE}}%;',
					),
				)
			);

			$this->add_control(
				'image_opacity_' . $state,
				array(
					'label'      => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array( 'px' => array( 'min' => 0.05, 'max' => 1, 'step' => 0.05 ) ),
					'default'    => array( 'size' => $def[4], 'unit' => 'px' ),
					'selectors'  => array(
						'{{WRAPPER}} .xtra-logo-carousel' => $def[2] . ': {{SIZE}};',
					),
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->end_controls_section();

		// ---- Marquee style ------------------------------------------------
		$this->start_controls_section(
			'section_style_marquee',
			array(
				'label'     => esc_html__( 'Marquee', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'marquee' ),
			)
		);

		$this->add_responsive_control(
			'marquee_row_gap',
			array(
				'label'          => esc_html__( 'Space Between Rows', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px' ),
				'range'          => array( 'px' => array( 'min' => 0, 'max' => 100 ) ),
				'default'        => array( 'size' => 20, 'unit' => 'px' ),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-row-gap: {{SIZE}}{{UNIT}};',
				),
				'condition'      => array( 'marquee_rows' => '2' ),
			)
		);

		$this->add_responsive_control(
			'marquee_fade_size',
			array(
				'label'      => esc_html__( 'Edge Fade Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%', 'px' ),
				'range'      => array(
					'%'  => array( 'min' => 1, 'max' => 40 ),
					'px' => array( 'min' => 10, 'max' => 400 ),
				),
				'default'    => array( 'size' => 10, 'unit' => '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-fade: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'marquee_fade' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// ---- Arrows -------------------------------------------------------
		$this->start_controls_section(
			'section_style_arrows',
			array(
				'label'     => esc_html__( 'Arrows', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'layout'      => 'carousel',
					'show_arrows' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_size',
			array(
				'label'      => esc_html__( 'Button Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 80 ) ),
				'default'    => array( 'size' => 44, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__arrow' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 40 ) ),
				'default'    => array( 'size' => 18, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__arrow svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_offset',
			array(
				'label'       => esc_html__( 'Side Offset', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => -80, 'max' => 80 ) ),
				'default'     => array( 'size' => -6, 'unit' => 'px' ),
				'description' => esc_html__( 'Negative values move the arrows outside the logos.', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-logo-carousel' => '--xtra-lc-arrow-offset: {{SIZE}}{{UNIT}};',
				),
				'condition'   => array( 'arrows_position' => 'sides' ),
			)
		);

		$this->start_controls_tabs( 'arrow_tabs' );

		foreach (
			array(
				'normal' => array( esc_html__( 'Normal', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-logo-carousel__arrow', '#111827', '#ffffff' ),
				'hover'  => array( esc_html__( 'Hover', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-logo-carousel__arrow:hover:not(:disabled), {{WRAPPER}} .xtra-logo-carousel__arrow:focus-visible', '#ffffff', '#7c3aed' ),
			) as $state => $def
		) {
			$this->start_controls_tab( 'arrow_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_control(
				'arrow_color_' . $state,
				array(
					'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => $def[2],
					'selectors' => array( $def[1] => 'color: {{VALUE}};' ),
				)
			);

			$this->add_control(
				'arrow_bg_' . $state,
				array(
					'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => $def[3],
					'selectors' => array( $def[1] => 'background-color: {{VALUE}};' ),
				)
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'arrow_border_' . $state,
					'selector' => $def[1],
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'arrow_shadow_' . $state,
					'selector' => $def[1],
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'arrow_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top'      => 50,
					'right'    => 50,
					'bottom'   => 50,
					'left'     => 50,
					'unit'     => '%',
					'isLinked' => true,
				),
				'separator'  => 'before',
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__arrow' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_gap',
			array(
				'label'      => esc_html__( 'Space Between Arrows', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__nav' => 'gap: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'arrows_position!' => 'sides' ),
			)
		);

		$this->add_control(
			'arrow_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.25, 'unit' => 's' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__arrow' => 'transition-duration: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Dots ---------------------------------------------------------
		$this->start_controls_section(
			'section_style_dots',
			array(
				'label'     => esc_html__( 'Dots', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'layout'    => 'carousel',
					'show_dots' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'dot_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 24 ) ),
				'default'    => array( 'size' => 8, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel .swiper-pagination-bullet' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'dot_active_width',
			array(
				'label'      => esc_html__( 'Active Dot Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 60 ) ),
				'default'    => array( 'size' => 22, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel .swiper-pagination-bullet-active' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'dot_gap',
			array(
				'label'      => esc_html__( 'Spacing', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ) ),
				'default'    => array( 'size' => 6, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__dots' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'dot_margin',
			array(
				'label'      => esc_html__( 'Space Above', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'size' => 22, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__dots' => 'margin-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'dot_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#cbd5e1',
				'separator' => 'before',
				'selectors' => array(
					'{{WRAPPER}} .xtra-logo-carousel .swiper-pagination-bullet' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dot_color_active',
			array(
				'label'     => esc_html__( 'Active Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array(
					'{{WRAPPER}} .xtra-logo-carousel .swiper-pagination-bullet-active' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Pause button -------------------------------------------------
		$this->start_controls_section(
			'section_style_pause',
			array(
				'label'      => esc_html__( 'Pause Button', 'talindo-addons-for-elementor' ),
				'tab'        => Controls_Manager::TAB_STYLE,
				'conditions' => array(
					'relation' => 'or',
					'terms'    => array(
						array(
							'name'     => 'show_pause_marquee',
							'operator' => '==',
							'value'    => 'yes',
						),
						array(
							'name'     => 'show_pause_carousel',
							'operator' => '==',
							'value'    => 'yes',
						),
					),
				),
			)
		);

		$this->add_responsive_control(
			'pause_align',
			array(
				'label'     => esc_html__( 'Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'default'   => 'center',
				'toggle'    => false,
				'selectors' => array(
					'{{WRAPPER}} .xtra-logo-carousel__tools' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'pause_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 64 ) ),
				'default'    => array( 'size' => 36, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__pause' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'pause_margin',
			array(
				'label'      => esc_html__( 'Space Above', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'size' => 16, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__tools' => 'margin-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'pause_tabs' );

		foreach (
			array(
				'normal' => array( esc_html__( 'Normal', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-logo-carousel__pause', '#111827', '#e2e8f0' ),
				'hover'  => array( esc_html__( 'Hover', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-logo-carousel__pause:hover, {{WRAPPER}} .xtra-logo-carousel__pause:focus-visible', '#ffffff', '#7c3aed' ),
			) as $state => $def
		) {
			$this->start_controls_tab( 'pause_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_control(
				'pause_color_' . $state,
				array(
					'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => $def[2],
					'selectors' => array( $def[1] => 'color: {{VALUE}};' ),
				)
			);

			$this->add_control(
				'pause_bg_' . $state,
				array(
					'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => $def[3],
					'selectors' => array( $def[1] => 'background-color: {{VALUE}};' ),
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'pause_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top'      => 50,
					'right'    => 50,
					'bottom'   => 50,
					'left'     => 50,
					'unit'     => '%',
					'isLinked' => true,
				),
				'separator'  => 'before',
				'selectors'  => array(
					'{{WRAPPER}} .xtra-logo-carousel__pause' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Active Elementor breakpoints: max-width devices (ascending) and min-width devices.
	 *
	 * @return array{max:array<string,int>,min:array<string,int>}
	 */
	private function get_breakpoint_map(): array {
		$max = array();
		$min = array();

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->breakpoints ) ) {
			foreach ( \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints() as $id => $breakpoint ) {
				if ( 'min' === $breakpoint->get_direction() ) {
					$min[ $id ] = absint( $breakpoint->get_value() );
				} else {
					$max[ $id ] = absint( $breakpoint->get_value() );
				}
			}
		}

		if ( empty( $max ) ) {
			$max = array(
				'mobile' => 767,
				'tablet' => 1024,
			);
		}
		asort( $max );

		return array(
			'max' => $max,
			'min' => $min,
		);
	}

	/**
	 * Resolve a responsive control into [ min-width px => value ] (ascending), applying Elementor's
	 * desktop → tablet → mobile inheritance. Used for Swiper breakpoints.
	 *
	 * Controls that carry CSS `selectors` are not registered on the front end (Elementor optimises them away),
	 * so their defaults are missing from $settings until a visitor-facing value is saved: pass the control
	 * defaults explicitly.
	 *
	 * @param array  $settings Widget settings.
	 * @param string $key      Control id.
	 * @param array  $defaults Control defaults keyed by device ('' = desktop).
	 * @return array<int,float|int>
	 */
	private function get_responsive_map( array $settings, string $key, array $defaults ): array {
		$bps  = $this->get_breakpoint_map();
		$read = static function ( string $device ) use ( $settings, $key, $defaults ) {
			$name  = '' === $device ? $key : $key . '_' . $device;
			$value = array_key_exists( $name, $settings ) ? $settings[ $name ] : ( $defaults[ $device ] ?? '' );
			if ( is_array( $value ) ) {
				$value = $value['size'] ?? '';
			}
			return ( '' === $value || null === $value ) ? '' : (float) $value;
		};

		$desktop = $read( '' );
		$values  = array();
		$prev    = $desktop;

		foreach ( array_reverse( $bps['max'], true ) as $device => $px ) {
			$value            = $read( (string) $device );
			$values[ $device ] = ( '' === $value ) ? $prev : $value;
			$prev             = $values[ $device ];
		}

		$map   = array();
		$start = 0;
		foreach ( $bps['max'] as $device => $px ) {
			$map[ $start ] = $values[ $device ];
			$start         = $px + 1;
		}
		$map[ $start ] = $desktop;

		foreach ( $bps['min'] as $device => $px ) {
			$value       = $read( (string) $device );
			$map[ $px ]  = ( '' === $value ) ? $desktop : $value;
		}

		ksort( $map );

		return $map;
	}

	/**
	 * Merge repeater logos with the optional gallery.
	 */
	private function get_logos( array $settings ): array {
		$logos = ( ! empty( $settings['logos'] ) && is_array( $settings['logos'] ) ) ? $settings['logos'] : array();

		if ( ! empty( $settings['gallery'] ) && is_array( $settings['gallery'] ) ) {
			foreach ( $settings['gallery'] as $image ) {
				if ( empty( $image['id'] ) && empty( $image['url'] ) ) {
					continue;
				}
				$logos[] = array(
					'_id'   => 'g' . ( ! empty( $image['id'] ) ? (int) $image['id'] : md5( (string) $image['url'] ) ),
					'image' => $image,
				);
			}
		}

		return array_values(
			array_filter(
				$logos,
				static function ( $logo ) {
					return ! empty( $logo['image']['url'] ) || ! empty( $logo['image']['id'] );
				}
			)
		);
	}

	/**
	 * Build an <img> with alt, lazy / async attributes and — for attachments — width and height.
	 */
	private function get_image_html( array $image, array $settings, string $alt, string $class, bool $lazy ): string {
		$loading = $lazy ? 'lazy' : 'eager';
		$id      = ! empty( $image['id'] ) ? (int) $image['id'] : 0;

		if ( $id && wp_attachment_is_image( $id ) ) {
			$size = isset( $settings['thumbnail_size'] ) ? (string) $settings['thumbnail_size'] : 'medium_large';

			if ( 'custom' !== $size ) {
				return wp_get_attachment_image(
					$id,
					$size,
					false,
					array(
						'class'    => $class,
						'alt'      => $alt,
						'loading'  => $loading,
						'decoding' => 'async',
					)
				);
			}

			$src = Group_Control_Image_Size::get_attachment_image_src(
				$id,
				'thumbnail',
				array(
					'thumbnail_size'             => 'custom',
					'thumbnail_custom_dimension' => $settings['thumbnail_custom_dimension'] ?? array(),
				)
			);
		} else {
			$src = isset( $image['url'] ) ? (string) $image['url'] : '';
		}

		if ( '' === $src ) {
			return '';
		}

		return sprintf(
			'<img class="%1$s" src="%2$s" alt="%3$s" loading="%4$s" decoding="async" />',
			esc_attr( $class ),
			esc_url( $src ),
			esc_attr( $alt ),
			esc_attr( $loading )
		);
	}

	/**
	 * Accessible name of a logo: custom alt → media alt/title → tooltip → generic.
	 */
	private function get_logo_alt( array $logo, int $index ): string {
		$alt = isset( $logo['alt'] ) ? trim( (string) $logo['alt'] ) : '';

		if ( '' === $alt && ! empty( $logo['image'] ) && is_array( $logo['image'] ) ) {
			$alt = (string) Control_Media::get_image_alt( $logo['image'] );
		}
		if ( '' === $alt && ! empty( $logo['tooltip'] ) ) {
			$alt = trim( (string) $logo['tooltip'] );
		}
		if ( '' === $alt ) {
			/* translators: %d: logo position */
			$alt = sprintf( __( 'Logo %d', 'talindo-addons-for-elementor' ), $index + 1 );
		}

		return $alt;
	}

	/**
	 * Output one logo list item.
	 *
	 * @param array  $logo     Repeater row.
	 * @param int    $index    Position in the full list.
	 * @param array  $settings Widget settings.
	 * @param string $tag_class Extra class for the <li> (e.g. swiper-slide).
	 * @param bool   $hidden   True when this copy must be unreachable (duplicated marquee row).
	 */
	private function render_logo( array $logo, int $index, array $settings, string $tag_class = '', bool $hidden = false ): void {
		++$this->seq;
		$key      = 'logo_' . $this->seq;
		$lazy     = 'yes' === ( $settings['lazy_load'] ?? 'yes' );
		$alt      = $this->get_logo_alt( $logo, $index );
		$has_link = ! empty( $logo['link']['url'] );
		$tooltip  = isset( $logo['tooltip'] ) ? trim( (string) $logo['tooltip'] ) : '';
		$image    = ( ! empty( $logo['image'] ) && is_array( $logo['image'] ) ) ? $logo['image'] : array();
		$hover    = ( ! empty( $logo['hover_image'] ) && is_array( $logo['hover_image'] ) && ( ! empty( $logo['hover_image']['url'] ) || ! empty( $logo['hover_image']['id'] ) ) ) ? $logo['hover_image'] : array();

		$li_classes = array( 'xtra-logo-carousel__item' );
		if ( '' !== $tag_class ) {
			$li_classes[] = $tag_class;
		}
		if ( ! empty( $logo['_id'] ) ) {
			$li_classes[] = 'elementor-repeater-item-' . sanitize_html_class( (string) $logo['_id'] );
		}
		$this->add_render_attribute( $key . '_li', 'class', $li_classes );

		$box_classes = array( 'xtra-logo-carousel__box' );
		if ( ! empty( $hover ) ) {
			$box_classes[] = 'has-hover-image';
		}
		$this->add_render_attribute( $key, 'class', $box_classes );

		if ( '' !== $tooltip ) {
			$this->add_render_attribute( $key, 'title', $tooltip );
		}

		$is_external = false;
		if ( $has_link ) {
			$this->add_link_attributes( $key, $logo['link'] );
			$is_external = ! empty( $logo['link']['is_external'] );
			if ( $is_external ) {
				$this->add_render_attribute( $key, 'rel', 'noopener' );
			}
			if ( $hidden ) {
				$this->add_render_attribute( $key, 'tabindex', '-1' );
			}
		}

		$tag = $has_link ? 'a' : 'div';
		?>
		<li <?php $this->print_render_attribute_string( $key . '_li' ); ?>>
			<<?php echo esc_html( $tag ); ?> <?php $this->print_render_attribute_string( $key ); ?>>
				<span class="xtra-logo-carousel__figure">
					<?php echo $this->get_image_html( $image, $settings, $alt, 'xtra-logo-carousel__img xtra-logo-carousel__img--main', $lazy ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_image_html(). ?>
					<?php if ( ! empty( $hover ) ) : ?>
						<?php echo $this->get_image_html( $hover, $settings, '', 'xtra-logo-carousel__img xtra-logo-carousel__img--hover', $lazy ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_image_html(). ?>
					<?php endif; ?>
				</span>
				<?php if ( $is_external ) : ?>
					<span class="xtra-sr-only"><?php esc_html_e( '(opens in a new tab)', 'talindo-addons-for-elementor' ); ?></span>
				<?php endif; ?>
			</<?php echo esc_html( $tag ); ?>>
		</li>
		<?php
	}

	private function render_pause_button(): void {
		?>
		<div class="xtra-logo-carousel__tools">
			<button type="button" class="xtra-logo-carousel__pause" aria-label="<?php esc_attr_e( 'Pause animation', 'talindo-addons-for-elementor' ); ?>">
				<svg class="xtra-logo-carousel__pause-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
				<svg class="xtra-logo-carousel__play-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M8 5v14l11-7z"/></svg>
			</button>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Render
	// -------------------------------------------------------------------------

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$logos    = $this->get_logos( $settings );

		if ( empty( $logos ) ) {
			return;
		}

		$layout = in_array( $settings['layout'] ?? 'carousel', array( 'grid', 'carousel', 'marquee' ), true ) ? $settings['layout'] : 'carousel';
		$count  = count( $logos );

		$classes = array( 'xtra-logo-carousel', 'xtra-logo-carousel--' . $layout );
		$config  = array(
			'layout' => $layout,
			'labels' => array(
				'pause' => esc_html__( 'Pause animation', 'talindo-addons-for-elementor' ),
				'play'  => esc_html__( 'Play animation', 'talindo-addons-for-elementor' ),
			),
		);

		$show_pause = false;
		$arrows     = false;
		$dots       = false;
		$rows       = 1;
		$row_mode   = 'split';

		if ( 'carousel' === $layout ) {
			$arrows    = 'yes' === ( $settings['show_arrows'] ?? 'yes' );
			$dots      = 'yes' === ( $settings['show_dots'] ?? '' );
			$autoplay  = 'yes' === ( $settings['autoplay'] ?? 'yes' );
			$position  = in_array( $settings['arrows_position'] ?? 'sides', array( 'sides', 'bottom-center', 'bottom-end', 'bottom-start' ), true ) ? $settings['arrows_position'] : 'sides';
			$per_page  = 'page' === ( $settings['scroll_by'] ?? 'one' );
			$view_map  = $this->get_responsive_map( $settings, 'columns', array( '' => 5, 'tablet' => 4, 'mobile' => 2 ) );
			$gap_map   = $this->get_responsive_map( $settings, 'gap', array( '' => 24, 'tablet' => 20, 'mobile' => 12 ) );
			$show_pause = $autoplay && 'yes' === ( $settings['show_pause_carousel'] ?? '' );

			$build = static function ( $cols, $gap ) use ( $per_page ) {
				$cols  = max( 1, min( 12, (int) round( (float) $cols ) ) );
				$entry = array(
					'slidesPerView' => $cols,
					'spaceBetween'  => max( 0, (int) round( (float) $gap ) ),
				);
				if ( $per_page ) {
					$entry['slidesPerGroup'] = $cols;
				}
				return $entry;
			};

			$base        = null;
			$breakpoints = array();
			foreach ( $view_map as $min_width => $cols ) {
				$entry = $build( $cols, $gap_map[ $min_width ] ?? 0 );
				if ( null === $base ) {
					$base = $entry;
				} else {
					$breakpoints[ (string) $min_width ] = $entry;
				}
			}

			$swiper = array_merge(
				$base,
				array(
					'breakpoints'    => (object) $breakpoints,
					'loop'           => 'yes' === ( $settings['loop'] ?? 'yes' ),
					'speed'          => isset( $settings['speed']['size'] ) ? max( 100, absint( $settings['speed']['size'] ) ) : 600,
					'allowTouchMove' => 'yes' === ( $settings['draggable'] ?? 'yes' ),
					'grabCursor'     => 'yes' === ( $settings['draggable'] ?? 'yes' ),
					'watchOverflow'  => true,
					'autoplay'       => $autoplay ? array(
						'delay'                => isset( $settings['autoplay_delay']['size'] ) ? max( 500, absint( $settings['autoplay_delay']['size'] ) ) : 2500,
						'disableOnInteraction' => false,
						'pauseOnMouseEnter'    => 'yes' === ( $settings['pause_on_hover'] ?? 'yes' ),
					) : false,
					'a11y'           => array(
						'enabled'                  => true,
						'prevSlideMessage'         => esc_html__( 'Previous logos', 'talindo-addons-for-elementor' ),
						'nextSlideMessage'         => esc_html__( 'Next logos', 'talindo-addons-for-elementor' ),
						'firstSlideMessage'        => esc_html__( 'This is the first logo', 'talindo-addons-for-elementor' ),
						'lastSlideMessage'         => esc_html__( 'This is the last logo', 'talindo-addons-for-elementor' ),
						'paginationBulletMessage'  => esc_html__( 'Go to logo group {{index}}', 'talindo-addons-for-elementor' ),
						'slideRole'                => 'listitem',
						'slideLabelMessage'        => '',
					),
				)
			);

			$config['swiper'] = $swiper;
			$classes[]        = 'xtra-logo-carousel--arrows-' . $position;
		} elseif ( 'marquee' === $layout ) {
			$rows       = ( '2' === ( $settings['marquee_rows'] ?? '1' ) && $count > 1 ) ? 2 : 1;
			$row_mode   = ( 'repeat' === ( $settings['marquee_row_mode'] ?? 'split' ) ) ? 'repeat' : 'split';
			$direction  = ( 'ltr' === ( $settings['marquee_direction'] ?? 'rtl' ) ) ? 'ltr' : 'rtl';
			$speed      = isset( $settings['marquee_speed']['size'] ) ? max( 5, min( 600, (float) $settings['marquee_speed']['size'] ) ) : 60;
			$show_pause = 'yes' === ( $settings['show_pause_marquee'] ?? '' );

			$config['marquee'] = array(
				'speed'     => $speed,
				'direction' => $direction,
				'rows'      => $rows,
			);

			if ( 'yes' === ( $settings['marquee_pause_hover'] ?? 'yes' ) ) {
				$classes[] = 'xtra-logo-carousel--pause-hover';
			}
			if ( 'yes' === ( $settings['marquee_fade'] ?? 'yes' ) ) {
				$classes[] = 'xtra-logo-carousel--fade';
			}
		}

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'       => $classes,
				'data-config' => wp_json_encode( $config ),
			)
		);
		if ( ! empty( $settings['aria_label'] ) ) {
			$this->add_render_attribute(
				'wrapper',
				array(
					'role'       => 'group',
					'aria-label' => $settings['aria_label'],
				)
			);
		}
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
		<?php
		if ( 'grid' === $layout ) :
			?>
			<ul class="xtra-logo-carousel__grid" role="list">
				<?php
				foreach ( $logos as $index => $logo ) {
					$this->render_logo( $logo, $index, $settings );
				}
				?>
			</ul>
			<?php
		elseif ( 'carousel' === $layout ) :
			?>
			<div class="xtra-logo-carousel__carousel">
				<div class="xtra-logo-carousel__stage">
					<div class="swiper xtra-logo-carousel__swiper">
						<ul class="swiper-wrapper" role="list">
							<?php
							foreach ( $logos as $index => $logo ) {
								$this->render_logo( $logo, $index, $settings, 'swiper-slide' );
							}
							?>
						</ul>
					</div>
					<?php if ( $arrows ) : ?>
						<div class="xtra-logo-carousel__nav">
							<button type="button" class="xtra-logo-carousel__arrow xtra-logo-carousel__arrow--prev" aria-label="<?php esc_attr_e( 'Previous logos', 'talindo-addons-for-elementor' ); ?>">
								<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z"/></svg>
							</button>
							<button type="button" class="xtra-logo-carousel__arrow xtra-logo-carousel__arrow--next" aria-label="<?php esc_attr_e( 'Next logos', 'talindo-addons-for-elementor' ); ?>">
								<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M8.59 16.59 10 18l6-6-6-6-1.41 1.41L13.17 12z"/></svg>
							</button>
						</div>
					<?php endif; ?>
				</div>
				<?php if ( $dots ) : ?>
					<div class="xtra-logo-carousel__dots swiper-pagination"></div>
				<?php endif; ?>
			</div>
			<?php
		else :
			// Marquee: one row (or two). JS clones each .xtra-logo-carousel__set so the track always fills the viewport.
			$all_rows = array();
			if ( 2 === $rows && 'split' === $row_mode ) {
				$all_rows[0] = array();
				$all_rows[1] = array();
				foreach ( $logos as $index => $logo ) {
					$all_rows[ $index % 2 ][ $index ] = $logo;
				}
			} elseif ( 2 === $rows ) {
				$offset      = (int) ceil( $count / 2 );
				$all_rows[0] = $logos;
				$rotated     = array_merge( array_slice( $logos, $offset, null, true ), array_slice( $logos, 0, $offset, true ) );
				$all_rows[1] = $rotated;
			} else {
				$all_rows[0] = $logos;
			}
			?>
			<div class="xtra-logo-carousel__marquee" dir="ltr">
				<?php foreach ( $all_rows as $row_index => $row_logos ) : ?>
					<?php $row_hidden = ( 1 === $row_index && 'repeat' === $row_mode && 2 === $rows ); ?>
					<div class="xtra-logo-carousel__row"<?php echo $row_hidden ? ' aria-hidden="true"' : ''; ?> data-row="<?php echo esc_attr( (string) $row_index ); ?>">
						<ul class="xtra-logo-carousel__set" role="list">
							<?php
							foreach ( $row_logos as $index => $logo ) {
								$this->render_logo( $logo, (int) $index, $settings, '', $row_hidden );
							}
							?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
			<?php
		endif;

		if ( $show_pause ) {
			$this->render_pause_button();
		}
		?>
		</div>
		<?php
	}
}
