<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Css_Filter;
use Elementor\Group_Control_Image_Size;
use Elementor\Group_Control_Text_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Repeater;
use Elementor\Utils;

/**
 * Marquee widget — seamless infinite ticker (text, icons, logos, badges, HTML) with 1-3 rows,
 * scroll-velocity boost, edge fade, big/outline type helpers and a WCAG 2.2.2 pause control.
 *
 * The animation is a pure CSS keyframe animation (compositor only) driven by CSS variables; the JS handler only
 * measures, clones the item set so the track always overfills the viewport, and tunes playbackRate.
 */
class Marquee extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-marquee';
	}

	public function get_title(): string {
		return esc_html__( 'Marquee', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-slider-push';
	}

	public function get_categories(): array {
		return array( 'xtra-creative' );
	}

	public function get_keywords(): array {
		return array( 'marquee', 'ticker', 'scroll', 'infinite', 'logos', 'text', 'slider', 'loop', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/marquee/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-marquee' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-marquee', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	/* ---------------------------------------------------------------------
	 * Content tab
	 * ------------------------------------------------------------------- */

	private function register_content_controls(): void {
		$this->register_items_controls();
		$this->register_motion_controls();
		$this->register_separator_controls();
		$this->register_access_controls();
	}

	private function register_items_controls(): void {
		$this->start_controls_section(
			'section_items',
			array(
				'label' => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'item_type',
			array(
				'label'   => esc_html__( 'Type', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'text',
				'options' => array(
					'text'  => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
					'icon'  => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
					'image' => esc_html__( 'Image / Logo', 'talindo-addons-for-elementor' ),
					'badge' => esc_html__( 'Badge / Pill', 'talindo-addons-for-elementor' ),
					'html'  => esc_html__( 'HTML Snippet', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'item_text',
			array(
				'label'       => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Marquee text', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'item_type' => array( 'text', 'badge' ) ),
			)
		);

		$repeater->add_control(
			'item_icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-star',
					'library' => 'fa-solid',
				),
				'condition' => array( 'item_type' => 'icon' ),
			)
		);

		$repeater->add_control(
			'item_image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::MEDIA,
				'default'   => array( 'url' => Utils::get_placeholder_image_src() ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'item_type' => 'image' ),
			)
		);

		$repeater->add_control(
			'item_html',
			array(
				'label'       => esc_html__( 'HTML', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 5,
				'default'     => '<strong>HTML</strong> snippet',
				'description' => esc_html__( 'Basic HTML is allowed (scripts are removed). Avoid links inside when the item itself has a link.', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'item_type' => 'html' ),
			)
		);

		$repeater->add_control(
			'item_label',
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'description' => esc_html__( 'Read by screen readers for icon-only items (e.g. "Verified"). Images use their alt text.', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'item_type' => array( 'icon', 'image' ) ),
			)
		);

		$repeater->add_control(
			'item_link',
			array(
				'label'       => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'separator'   => 'before',
			)
		);

		$repeater->add_control(
			'item_row',
			array(
				'label'       => esc_html__( 'Row', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '1',
				'options'     => array(
					'1' => esc_html__( 'Row 1', 'talindo-addons-for-elementor' ),
					'2' => esc_html__( 'Row 2', 'talindo-addons-for-elementor' ),
					'3' => esc_html__( 'Row 3', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Only used when "Rows Content" is set to "Manual".', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'item_color',
			array(
				'label'     => esc_html__( 'Custom Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__item{{CURRENT_ITEM}}' => 'color: {{VALUE}};',
				),
			)
		);

		$repeater->add_control(
			'item_badge_bg',
			array(
				'label'     => esc_html__( 'Badge Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} {{CURRENT_ITEM}} .xtra-marquee__badge' => 'background-color: {{VALUE}};',
				),
				'condition' => array( 'item_type' => 'badge' ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'item_type' => 'text',
						'item_text' => esc_html__( 'Design that moves', 'talindo-addons-for-elementor' ),
					),
					array(
						'item_type' => 'text',
						'item_text' => esc_html__( 'Free for everyone', 'talindo-addons-for-elementor' ),
					),
					array(
						'item_type' => 'badge',
						'item_text' => esc_html__( '100% Free', 'talindo-addons-for-elementor' ),
					),
					array(
						'item_type' => 'text',
						'item_text' => esc_html__( 'Built for Elementor', 'talindo-addons-for-elementor' ),
					),
					array(
						'item_type' => 'text',
						'item_text' => esc_html__( 'Fast by default', 'talindo-addons-for-elementor' ),
					),
				),
				'title_field' => '{{ item_type }}: {{ ( typeof item_text !== "undefined" && item_text ) || ( typeof item_label !== "undefined" && item_label ) || "" }}',
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'item_img',
				'default'   => 'medium',
				'separator' => 'before',
				'label'     => esc_html__( 'Image Size (image items)', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_motion_controls(): void {
		$this->start_controls_section(
			'section_motion',
			array(
				'label' => esc_html__( 'Layout & Motion', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'direction',
			array(
				'label'   => esc_html__( 'Direction', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'left',
				'options' => array(
					'left'  => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'up'    => esc_html__( 'Up (vertical)', 'talindo-addons-for-elementor' ),
					'down'  => esc_html__( 'Down (vertical)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'vertical_height',
			array(
				'label'      => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 120,
						'max' => 1200,
					),
					'vh' => array(
						'min' => 10,
						'max' => 100,
					),
					'em' => array(
						'min' => 5,
						'max' => 60,
					),
				),
				'default'    => array(
					'size' => 420,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__viewport' => 'height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'direction' => array( 'up', 'down' ) ),
			)
		);

		$this->add_responsive_control(
			'speed',
			array(
				'label'          => esc_html__( 'Speed (px / second)', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px' ),
				'range'          => array(
					'px' => array(
						'min'  => 10,
						'max'  => 600,
						'step' => 5,
					),
				),
				'default'        => array( 'size' => 90 ),
				'tablet_default' => array( 'size' => 70 ),
				'mobile_default' => array( 'size' => 50 ),
				'description'    => esc_html__( 'Constant speed regardless of how many items there are. Set a lower value on tablet / mobile.', 'talindo-addons-for-elementor' ),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-marquee' => '--xtra-mq-speed: {{SIZE}};',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'          => esc_html__( 'Gap Between Items', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px', 'em', 'rem', 'vw' ),
				'range'          => array(
					'px'  => array(
						'min' => 0,
						'max' => 200,
					),
					'em'  => array(
						'min' => 0,
						'max' => 10,
						'step' => 0.1,
					),
					'rem' => array(
						'min' => 0,
						'max' => 10,
						'step' => 0.1,
					),
					'vw'  => array(
						'min' => 0,
						'max' => 20,
						'step' => 0.5,
					),
				),
				'default'        => array(
					'size' => 48,
					'unit' => 'px',
				),
				'tablet_default' => array(
					'size' => 36,
					'unit' => 'px',
				),
				'mobile_default' => array(
					'size' => 28,
					'unit' => 'px',
				),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-marquee' => '--xtra-mq-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'rows',
			array(
				'label'       => esc_html__( 'Rows', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'When the direction is vertical, rows become columns.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '2',
				'options'     => array(
					'1' => esc_html__( '1 row', 'talindo-addons-for-elementor' ),
					'2' => esc_html__( '2 rows', 'talindo-addons-for-elementor' ),
					'3' => esc_html__( '3 rows', 'talindo-addons-for-elementor' ),
				),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'rows_content',
			array(
				'label'     => esc_html__( 'Rows Content', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'repeat',
				'options'   => array(
					'repeat' => esc_html__( 'Same items in every row', 'talindo-addons-for-elementor' ),
					'split'  => esc_html__( 'Split items across rows', 'talindo-addons-for-elementor' ),
					'manual' => esc_html__( 'Manual (Row set per item)', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'rows!' => '1' ),
			)
		);

		$this->add_control(
			'rows_stagger',
			array(
				'label'        => esc_html__( 'Stagger Row Start', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Each row starts at a different item so rows do not look identical.', 'talindo-addons-for-elementor' ),
				'condition'    => array(
					'rows!'        => '1',
					'rows_content' => 'repeat',
				),
			)
		);

		$this->add_control(
			'alternate_direction',
			array(
				'label'        => esc_html__( 'Alternate Direction', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'rows!' => '1' ),
			)
		);

		$this->add_control(
			'row_2_speed',
			array(
				'label'      => esc_html__( 'Row 2 Speed Multiplier', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.2,
						'max'  => 3,
						'step' => 0.05,
					),
				),
				'default'    => array( 'size' => 0.8 ),
				'condition'  => array( 'rows' => array( '2', '3' ) ),
			)
		);

		$this->add_control(
			'row_3_speed',
			array(
				'label'      => esc_html__( 'Row 3 Speed Multiplier', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.2,
						'max'  => 3,
						'step' => 0.05,
					),
				),
				'default'    => array( 'size' => 1.2 ),
				'condition'  => array( 'rows' => '3' ),
			)
		);

		$this->add_control(
			'hover_behavior',
			array(
				'label'     => esc_html__( 'On Hover', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'pause',
				'options'   => array(
					'pause' => esc_html__( 'Pause', 'talindo-addons-for-elementor' ),
					'slow'  => esc_html__( 'Slow down', 'talindo-addons-for-elementor' ),
					'none'  => esc_html__( 'Keep moving', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'hover_slow_speed',
			array(
				'label'      => esc_html__( 'Speed on Hover (%)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min' => 5,
						'max' => 90,
					),
				),
				'default'    => array(
					'size' => 25,
					'unit' => '%',
				),
				'condition'  => array( 'hover_behavior' => 'slow' ),
			)
		);

		$this->add_control(
			'pause_on_focus',
			array(
				'label'        => esc_html__( 'Pause on Keyboard Focus', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Pauses while a linked item inside the marquee has keyboard focus.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'scroll_boost',
			array(
				'label'        => esc_html__( 'Scroll Velocity Boost', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'The marquee reacts to page scrolling: it speeds up, and can reverse, with the scroll direction.', 'talindo-addons-for-elementor' ),
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'scroll_boost_mode',
			array(
				'label'     => esc_html__( 'Boost Behaviour', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'speed',
				'options'   => array(
					'speed'   => esc_html__( 'Speed up on any scroll', 'talindo-addons-for-elementor' ),
					'reverse' => esc_html__( 'Speed up, reverse when scrolling up', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'scroll_boost' => 'yes' ),
			)
		);

		$this->add_control(
			'scroll_boost_strength',
			array(
				'label'      => esc_html__( 'Boost Strength', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 1,
						'max'  => 10,
						'step' => 0.5,
					),
				),
				'default'    => array( 'size' => 4 ),
				'condition'  => array( 'scroll_boost' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_separator_controls(): void {
		$this->start_controls_section(
			'section_separator',
			array(
				'label' => esc_html__( 'Separators', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'separator_type',
			array(
				'label'   => esc_html__( 'Separator', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'star',
				'options' => array(
					'none'    => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'dot'     => esc_html__( 'Dot', 'talindo-addons-for-elementor' ),
					'star'    => esc_html__( 'Sparkle star', 'talindo-addons-for-elementor' ),
					'diamond' => esc_html__( 'Diamond', 'talindo-addons-for-elementor' ),
					'icon'    => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
					'text'    => esc_html__( 'Custom text', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'separator_icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-asterisk',
					'library' => 'fa-solid',
				),
				'condition' => array( 'separator_type' => 'icon' ),
			)
		);

		$this->add_control(
			'separator_text',
			array(
				'label'     => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '/',
				'condition' => array( 'separator_type' => 'text' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_access_controls(): void {
		$this->start_controls_section(
			'section_access',
			array(
				'label' => esc_html__( 'Accessibility & Controls', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'aria_label',
			array(
				'label'       => esc_html__( 'Region Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Scrolling highlights', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Announced by screen readers. Duplicated (looping) content is hidden from assistive technology automatically.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'show_pause_button',
			array(
				'label'        => esc_html__( 'Show Pause Button', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Lets visitors stop the motion (WCAG 2.2.2 Pause, Stop, Hide). Recommended for moving content that lasts longer than 5 seconds.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'pause_button_position',
			array(
				'label'     => esc_html__( 'Button Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'top-end',
				'options'   => array(
					'top-end'      => esc_html__( 'Top end', 'talindo-addons-for-elementor' ),
					'top-start'    => esc_html__( 'Top start', 'talindo-addons-for-elementor' ),
					'bottom-end'   => esc_html__( 'Bottom end', 'talindo-addons-for-elementor' ),
					'bottom-start' => esc_html__( 'Bottom start', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_pause_button' => 'yes' ),
			)
		);

		$this->add_control(
			'pause_label',
			array(
				'label'       => esc_html__( 'Pause Button Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Pause scrolling', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => array( 'show_pause_button' => 'yes' ),
			)
		);

		$this->add_control(
			'play_label',
			array(
				'label'       => esc_html__( 'Play Button Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Resume scrolling', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => array( 'show_pause_button' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * Style tab
	 * ------------------------------------------------------------------- */

	private function register_style_controls(): void {
		$this->style_container();
		$this->style_track();
		$this->style_text();
		$this->style_items();
		$this->style_icon();
		$this->style_image();
		$this->style_badge();
		$this->style_html();
		$this->style_separator();
		$this->style_mask();
		$this->style_pause_button();
	}

	private function style_container(): void {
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
				'selector' => '{{WRAPPER}} .xtra-marquee',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'selector' => '{{WRAPPER}} .xtra-marquee',
			)
		);

		$this->add_responsive_control(
			'container_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_shadow',
				'selector' => '{{WRAPPER}} .xtra-marquee',
			)
		);

		$this->add_responsive_control(
			'container_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'default'    => array(
					'top'      => '24',
					'right'    => '0',
					'bottom'   => '24',
					'left'     => '0',
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_track(): void {
		$this->start_controls_section(
			'section_style_track',
			array(
				'label' => esc_html__( 'Track & Rows', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'row_gap',
			array(
				'label'          => esc_html__( 'Row Gap', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px', 'em', 'rem' ),
				'range'          => array(
					'px'  => array(
						'min' => 0,
						'max' => 120,
					),
					'em'  => array(
						'min' => 0,
						'max' => 8,
						'step' => 0.1,
					),
					'rem' => array(
						'min' => 0,
						'max' => 8,
						'step' => 0.1,
					),
				),
				'default'        => array(
					'size' => 12,
					'unit' => 'px',
				),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-marquee__viewport' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_align',
			array(
				'label'     => esc_html__( 'Item Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'center',
				'options'   => array(
					'flex-start' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
					'center'     => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
					'flex-end'   => esc_html__( 'End', 'talindo-addons-for-elementor' ),
					'baseline'   => esc_html__( 'Baseline', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__group, {{WRAPPER}} .xtra-marquee__entry' => 'align-items: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'track_padding',
			array(
				'label'      => esc_html__( 'Track Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__viewport' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'track_bg',
				'label'    => esc_html__( 'Track Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-marquee__viewport',
			)
		);

		$this->end_controls_section();
	}

	private function style_text(): void {
		$this->start_controls_section(
			'section_style_text',
			array(
				'label' => esc_html__( 'Text (Big Type)', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'text_typography',
				'selector'       => '{{WRAPPER}} .xtra-marquee__group',
				'fields_options' => array(
					'typography'     => array( 'default' => 'custom' ),
					'font_size'      => array(
						'default'        => array(
							'unit' => 'px',
							'size' => 72,
						),
						'tablet_default' => array(
							'unit' => 'px',
							'size' => 52,
						),
						'mobile_default' => array(
							'unit' => 'px',
							'size' => 38,
						),
						'size_units'     => array( 'px', 'em', 'rem', 'vw' ),
					),
					'font_weight'    => array( 'default' => '800' ),
					'text_transform' => array( 'default' => 'uppercase' ),
					'line_height'    => array(
						'default' => array(
							'unit' => 'em',
							'size' => 1.1,
						),
					),
					'letter_spacing' => array(
						'default' => array(
							'unit' => 'em',
							'size' => -0.02,
						),
					),
				),
			)
		);

		$this->add_control(
			'text_style',
			array(
				'label'     => esc_html__( 'Text Style', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'alternate',
				'options'   => array(
					'solid'     => esc_html__( 'Solid', 'talindo-addons-for-elementor' ),
					'outline'   => esc_html__( 'Outline (stroke only)', 'talindo-addons-for-elementor' ),
					'alternate' => esc_html__( 'Alternate solid / outline', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'outline_width',
			array(
				'label'      => esc_html__( 'Outline Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.5,
						'max'  => 10,
						'step' => 0.5,
					),
				),
				'default'    => array(
					'size' => 2,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee' => '--xtra-mq-stroke-w: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'text_style!' => 'solid' ),
			)
		);

		$this->add_control(
			'outline_hover_fill',
			array(
				'label'        => esc_html__( 'Fill Outline on Hover (linked items)', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'text_style!' => 'solid' ),
			)
		);

		$this->start_controls_tabs( 'text_color_tabs' );

		$this->start_controls_tab(
			'text_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__item' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'outline_color',
			array(
				'label'     => esc_html__( 'Outline Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee' => '--xtra-mq-stroke-c: {{VALUE}};',
				),
				'condition' => array( 'text_style!' => 'solid' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'text_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'text_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover, {{WRAPPER}} a.xtra-marquee__item:focus-visible' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'outline_color_hover',
			array(
				'label'     => esc_html__( 'Outline Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover .xtra-marquee__text, {{WRAPPER}} a.xtra-marquee__item:focus-visible .xtra-marquee__text' => '-webkit-text-stroke-color: {{VALUE}};',
				),
				'condition' => array( 'text_style!' => 'solid' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'text_skew',
			array(
				'label'      => esc_html__( 'Skew (italic effect)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'deg' ),
				'range'      => array(
					'deg' => array(
						'min' => -30,
						'max' => 30,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__item' => 'transform: skewX({{SIZE}}{{UNIT}});',
				),
				'separator'  => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => 'text_shadow',
				'selector' => '{{WRAPPER}} .xtra-marquee__text',
			)
		);

		$this->end_controls_section();
	}

	private function style_items(): void {
		$this->start_controls_section(
			'section_style_items',
			array(
				'label' => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'item_tabs' );

		$this->start_controls_tab(
			'item_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'item_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-marquee__item',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'item_border',
				'selector' => '{{WRAPPER}} .xtra-marquee__item',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'item_shadow',
				'selector' => '{{WRAPPER}} .xtra-marquee__item',
			)
		);

		$this->add_control(
			'item_opacity',
			array(
				'label'      => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__item' => 'opacity: {{SIZE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'item_tab_hover',
			array( 'label' => esc_html__( 'Hover (linked)', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'item_bg_hover',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} a.xtra-marquee__item:hover, {{WRAPPER}} a.xtra-marquee__item:focus-visible',
			)
		);

		$this->add_control(
			'item_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover, {{WRAPPER}} a.xtra-marquee__item:focus-visible' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'item_shadow_hover',
				'selector' => '{{WRAPPER}} a.xtra-marquee__item:hover, {{WRAPPER}} a.xtra-marquee__item:focus-visible',
			)
		);

		$this->add_control(
			'item_opacity_hover',
			array(
				'label'      => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover, {{WRAPPER}} a.xtra-marquee__item:focus-visible' => 'opacity: {{SIZE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'item_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'item_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'item_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1.5,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.3,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__item, {{WRAPPER}} .xtra-marquee__text, {{WRAPPER}} .xtra-marquee__img' => 'transition-duration: {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function style_icon(): void {
		$this->start_controls_section(
			'section_style_icon',
			array(
				'label' => esc_html__( 'Icon Items', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px'  => array(
						'min' => 8,
						'max' => 300,
					),
					'em'  => array(
						'min'  => 0.2,
						'max'  => 5,
						'step' => 0.05,
					),
					'rem' => array(
						'min'  => 0.2,
						'max'  => 8,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.8,
					'unit' => 'em',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__icon' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'icon_tabs' );

		$this->start_controls_tab(
			'icon_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__icon' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'icon_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__icon' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'icon_tab_hover',
			array( 'label' => esc_html__( 'Hover (linked)', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover .xtra-marquee__icon, {{WRAPPER}} a.xtra-marquee__item:focus-visible .xtra-marquee__icon' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'icon_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover .xtra-marquee__icon, {{WRAPPER}} a.xtra-marquee__item:focus-visible .xtra-marquee__icon' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'icon_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__icon' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'icon_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__icon' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_image(): void {
		$this->start_controls_section(
			'section_style_image',
			array(
				'label' => esc_html__( 'Image / Logo Items', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'image_height',
			array(
				'label'          => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px', 'em', 'rem', 'vw' ),
				'range'          => array(
					'px'  => array(
						'min' => 12,
						'max' => 500,
					),
					'em'  => array(
						'min'  => 0.5,
						'max'  => 10,
						'step' => 0.1,
					),
					'rem' => array(
						'min'  => 0.5,
						'max'  => 20,
						'step' => 0.1,
					),
					'vw'  => array(
						'min'  => 1,
						'max'  => 40,
						'step' => 0.5,
					),
				),
				'default'        => array(
					'size' => 72,
					'unit' => 'px',
				),
				'tablet_default' => array(
					'size' => 56,
					'unit' => 'px',
				),
				'mobile_default' => array(
					'size' => 44,
					'unit' => 'px',
				),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-marquee__item--image img' => 'height: {{SIZE}}{{UNIT}};',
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
					'contain' => esc_html__( 'Contain', 'talindo-addons-for-elementor' ),
					'cover'   => esc_html__( 'Cover', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__item--image img' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_width',
			array(
				'label'      => esc_html__( 'Width (optional)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 800,
					),
				),
				'description' => esc_html__( 'Leave empty to keep each image proportional. Set a width to get uniform logo cells.', 'talindo-addons-for-elementor' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__item--image img' => 'width: {{SIZE}}{{UNIT}};',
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
					'{{WRAPPER}} .xtra-marquee__item--image img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'image_border',
				'selector' => '{{WRAPPER}} .xtra-marquee__item--image img',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'image_shadow',
				'selector' => '{{WRAPPER}} .xtra-marquee__item--image img',
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'image_css_filter',
				'label'    => esc_html__( 'CSS Filter (grayscale logos...)', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-marquee__item--image img',
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'image_css_filter_hover',
				'label'    => esc_html__( 'CSS Filter on Hover', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} a.xtra-marquee__item--image:hover img, {{WRAPPER}} a.xtra-marquee__item--image:focus-visible img',
			)
		);

		$this->end_controls_section();
	}

	private function style_badge(): void {
		$this->start_controls_section(
			'section_style_badge',
			array(
				'label' => esc_html__( 'Badge / Pill Items', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'badge_typography',
				'selector'       => '{{WRAPPER}} .xtra-marquee__badge',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array(
						'default' => array(
							'unit' => 'px',
							'size' => 16,
						),
					),
					'font_weight' => array( 'default' => '700' ),
				),
			)
		);

		$this->start_controls_tabs( 'badge_tabs' );

		$this->start_controls_tab(
			'badge_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'badge_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__badge' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'badge_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__badge' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'badge_tab_hover',
			array( 'label' => esc_html__( 'Hover (linked)', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'badge_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover .xtra-marquee__badge, {{WRAPPER}} a.xtra-marquee__item:focus-visible .xtra-marquee__badge' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'badge_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover .xtra-marquee__badge, {{WRAPPER}} a.xtra-marquee__item:focus-visible .xtra-marquee__badge' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'badge_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} a.xtra-marquee__item:hover .xtra-marquee__badge, {{WRAPPER}} a.xtra-marquee__item:focus-visible .xtra-marquee__badge' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'badge_border',
				'selector'  => '{{WRAPPER}} .xtra-marquee__badge',
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'badge_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__badge' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'badge_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__badge' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'badge_shadow',
				'selector' => '{{WRAPPER}} .xtra-marquee__badge',
			)
		);

		$this->end_controls_section();
	}

	private function style_html(): void {
		$this->start_controls_section(
			'section_style_html',
			array(
				'label' => esc_html__( 'HTML Snippet Items', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'html_typography',
				'selector'       => '{{WRAPPER}} .xtra-marquee__html',
				'fields_options' => array(
					'typography' => array( 'default' => 'custom' ),
					'font_size'  => array(
						'default' => array(
							'unit' => 'px',
							'size' => 24,
						),
					),
				),
			)
		);

		$this->add_control(
			'html_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__html' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_separator(): void {
		$this->start_controls_section(
			'section_style_separator',
			array(
				'label'     => esc_html__( 'Separators', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'separator_type!' => 'none' ),
			)
		);

		$this->add_control(
			'separator_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__sep' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'separator_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px'  => array(
						'min' => 4,
						'max' => 200,
					),
					'em'  => array(
						'min'  => 0.1,
						'max'  => 3,
						'step' => 0.05,
					),
					'rem' => array(
						'min'  => 0.1,
						'max'  => 6,
						'step' => 0.05,
					),
				),
				'description' => esc_html__( 'Leave empty for an automatic size relative to the text.', 'talindo-addons-for-elementor' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee' => '--xtra-mq-sep-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'separator_opacity',
			array(
				'label'      => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__sep' => 'opacity: {{SIZE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'      => 'separator_typography',
				'label'     => esc_html__( 'Typography (custom text)', 'talindo-addons-for-elementor' ),
				'selector'  => '{{WRAPPER}} .xtra-marquee__sep--text',
				'condition' => array( 'separator_type' => 'text' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_mask(): void {
		$this->start_controls_section(
			'section_style_mask',
			array(
				'label' => esc_html__( 'Edge Fade', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'mask',
			array(
				'label'        => esc_html__( 'Fade Out Edges', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Soft fade at the start and end of the track (CSS mask, works on any background).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'mask_size',
			array(
				'label'          => esc_html__( 'Fade Size', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( '%', 'px', 'vw' ),
				'range'          => array(
					'%'  => array(
						'min' => 0,
						'max' => 45,
					),
					'px' => array(
						'min' => 0,
						'max' => 400,
					),
					'vw' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'default'        => array(
					'size' => 12,
					'unit' => '%',
				),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-marquee' => '--xtra-mq-mask: {{SIZE}}{{UNIT}};',
				),
				'condition'      => array( 'mask' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_pause_button(): void {
		$this->start_controls_section(
			'section_style_pause',
			array(
				'label'     => esc_html__( 'Pause Button', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_pause_button' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'pause_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 80,
					),
				),
				'default'    => array(
					'size' => 40,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__toggle' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'pause_offset',
			array(
				'label'      => esc_html__( 'Offset', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'default'    => array(
					'size' => 8,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee' => '--xtra-mq-toggle-offset: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'pause_tabs' );

		$this->start_controls_tab(
			'pause_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'pause_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__toggle' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'pause_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__toggle' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'pause_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'pause_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__toggle:hover, {{WRAPPER}} .xtra-marquee__toggle:focus-visible' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'pause_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-marquee__toggle:hover, {{WRAPPER}} .xtra-marquee__toggle:focus-visible' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'pause_border',
				'selector'  => '{{WRAPPER}} .xtra-marquee__toggle',
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'pause_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-marquee__toggle' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'pause_shadow',
				'selector' => '{{WRAPPER}} .xtra-marquee__toggle',
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * Render
	 * ------------------------------------------------------------------- */

	/**
	 * Return the items of each row, according to the rows / rows-content settings.
	 *
	 * @param array $items    Repeater items.
	 * @param int   $rows     Number of rows (1-3).
	 * @param string $mode    repeat|split|manual.
	 * @param bool  $stagger  Rotate the start of each repeated row.
	 * @return array<int, array> List of rows, each a list of items (empty rows removed).
	 */
	private function build_rows( array $items, int $rows, string $mode, bool $stagger ): array {
		$count = count( $items );
		$out   = array();

		if ( $count < 1 ) {
			return $out;
		}

		if ( 1 === $rows ) {
			return array( $items );
		}

		for ( $r = 0; $r < $rows; $r++ ) {
			$out[ $r ] = array();
		}

		if ( 'split' === $mode ) {
			foreach ( array_values( $items ) as $i => $item ) {
				$out[ $i % $rows ][] = $item;
			}
		} elseif ( 'manual' === $mode ) {
			foreach ( $items as $item ) {
				$target = isset( $item['item_row'] ) ? (int) $item['item_row'] : 1;
				$target = max( 1, min( $rows, $target ) ) - 1;

				$out[ $target ][] = $item;
			}
		} else {
			for ( $r = 0; $r < $rows; $r++ ) {
				$shift = $stagger ? (int) floor( $count * $r / $rows ) : 0;

				$out[ $r ] = array_merge( array_slice( $items, $shift ), array_slice( $items, 0, $shift ) );
			}
		}

		$out = array_values(
			array_filter(
				$out,
				static function ( $row ) {
					return ! empty( $row );
				}
			)
		);

		return $out ? $out : array( $items );
	}

	/**
	 * Print one separator.
	 *
	 * @param string $type     Separator type.
	 * @param array  $settings Widget settings.
	 */
	private function render_separator( string $type, array $settings ): void {
		if ( 'none' === $type ) {
			return;
		}

		echo '<span class="xtra-marquee__sep xtra-marquee__sep--' . esc_attr( $type ) . '" aria-hidden="true">';

		if ( 'icon' === $type && ! empty( $settings['separator_icon']['value'] ) ) {
			Icons_Manager::render_icon( $settings['separator_icon'], array( 'aria-hidden' => 'true' ) );
		} elseif ( 'text' === $type ) {
			echo esc_html( $settings['separator_text'] );
		}

		echo '</span>';
	}

	/**
	 * Print one list entry (item + separator).
	 *
	 * @param array  $item     Repeater item.
	 * @param string $key      Unique render-attribute key.
	 * @param bool   $outline  Whether a text item is outlined.
	 * @param bool   $hidden   Whether this copy is hidden from AT (duplicate).
	 * @param string $sep_type Separator type.
	 * @param array  $settings Widget settings.
	 */
	private function render_entry( array $item, string $key, bool $outline, bool $hidden, string $sep_type, array $settings ): void {
		$type = isset( $item['item_type'] ) ? $item['item_type'] : 'text';
		$type = in_array( $type, array( 'text', 'icon', 'image', 'badge', 'html' ), true ) ? $type : 'text';

		$link   = ( ! empty( $item['item_link']['url'] ) ) ? $item['item_link'] : array();
		$is_a   = ! empty( $link );
		$tag    = $is_a ? 'a' : ( 'html' === $type ? 'div' : 'span' );
		$id     = ! empty( $item['_id'] ) ? sanitize_html_class( $item['_id'] ) : 'x' . sanitize_html_class( $key );
		$label  = isset( $item['item_label'] ) ? trim( (string) $item['item_label'] ) : '';
		$classes = array(
			'xtra-marquee__item',
			'xtra-marquee__item--' . $type,
			'elementor-repeater-item-' . $id,
		);

		if ( $is_a ) {
			$classes[] = 'xtra-focusable';
		}

		$this->add_render_attribute( $key, 'class', $classes );

		if ( $is_a ) {
			$this->add_link_attributes( $key, $link );

			if ( $hidden ) {
				$this->add_render_attribute( $key, 'tabindex', '-1' );
			}

			if ( 'image' === $type && '' !== $label ) {
				$this->add_render_attribute( $key, 'aria-label', $label );
			}
		}

		if ( 'icon' === $type && '' !== $label && ! $is_a ) {
			$this->add_render_attribute( $key, 'role', 'img' );
		}

		if ( 'icon' === $type && '' !== $label ) {
			$this->add_render_attribute( $key, 'aria-label', $label );
		}

		?>
		<li class="xtra-marquee__entry"<?php echo $hidden ? ' aria-hidden="true" inert' : ''; ?>>
			<<?php echo esc_html( $tag ); ?> <?php $this->print_render_attribute_string( $key ); ?>>
				<?php
				if ( 'text' === $type ) {
					?>
					<span class="xtra-marquee__text<?php echo $outline ? ' xtra-marquee__text--outline' : ''; ?>"><?php echo esc_html( isset( $item['item_text'] ) ? $item['item_text'] : '' ); ?></span>
					<?php
				} elseif ( 'badge' === $type ) {
					?>
					<span class="xtra-marquee__badge"><?php echo esc_html( isset( $item['item_text'] ) ? $item['item_text'] : '' ); ?></span>
					<?php
				} elseif ( 'icon' === $type ) {
					?>
					<span class="xtra-marquee__icon" aria-hidden="true">
						<?php
						if ( ! empty( $item['item_icon']['value'] ) ) {
							Icons_Manager::render_icon( $item['item_icon'], array( 'aria-hidden' => 'true' ) );
						}
						?>
					</span>
					<?php
				} elseif ( 'image' === $type ) {
					$image = array(
						'id'  => isset( $item['item_image']['id'] ) ? $item['item_image']['id'] : '',
						'url' => isset( $item['item_image']['url'] ) ? $item['item_image']['url'] : '',
					);

					if ( '' !== $image['url'] || '' !== $image['id'] ) {
						$img_settings = array(
							'item_img'                   => $image,
							'item_img_size'              => isset( $settings['item_img_size'] ) ? $settings['item_img_size'] : 'medium',
							'item_img_custom_dimension'  => isset( $settings['item_img_custom_dimension'] ) ? $settings['item_img_custom_dimension'] : '',
						);

						echo Group_Control_Image_Size::get_attachment_image_html( $img_settings, 'item_img', 'item_img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
				} elseif ( 'html' === $type ) {
					?>
					<div class="xtra-marquee__html"><?php echo wp_kses_post( isset( $item['item_html'] ) ? $item['item_html'] : '' ); ?></div>
					<?php
				}
				?>
			</<?php echo esc_html( $tag ); ?>>
			<?php $this->render_separator( $sep_type, $settings ); ?>
		</li>
		<?php
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$items    = ( ! empty( $settings['items'] ) && is_array( $settings['items'] ) ) ? array_values( $settings['items'] ) : array();

		if ( ! $items ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="xtra-marquee__empty">' . esc_html__( 'Add items to the marquee.', 'talindo-addons-for-elementor' ) . '</p>';
			}
			return;
		}

		$direction  = in_array( $settings['direction'], array( 'left', 'right', 'up', 'down' ), true ) ? $settings['direction'] : 'left';
		$vertical   = in_array( $direction, array( 'up', 'down' ), true );
		$rows_count = max( 1, min( 3, (int) $settings['rows'] ) );
		$rows_mode  = in_array( $settings['rows_content'], array( 'repeat', 'split', 'manual' ), true ) ? $settings['rows_content'] : 'repeat';
		$stagger    = 'yes' === $settings['rows_stagger'];
		$alternate  = 'yes' === $settings['alternate_direction'] && $rows_count > 1;
		$sep_type   = in_array( $settings['separator_type'], array( 'none', 'dot', 'star', 'diamond', 'icon', 'text' ), true ) ? $settings['separator_type'] : 'none';
		$text_style = in_array( $settings['text_style'], array( 'solid', 'outline', 'alternate' ), true ) ? $settings['text_style'] : 'solid';
		$hover      = in_array( $settings['hover_behavior'], array( 'pause', 'slow', 'none' ), true ) ? $settings['hover_behavior'] : 'pause';
		$boost      = 'yes' === $settings['scroll_boost'];
		$boost_mode = ( 'reverse' === $settings['scroll_boost_mode'] ) ? 'reverse' : 'speed';
		$strength   = isset( $settings['scroll_boost_strength']['size'] ) ? (float) $settings['scroll_boost_strength']['size'] : 4;
		$slow       = isset( $settings['hover_slow_speed']['size'] ) ? (float) $settings['hover_slow_speed']['size'] : 25;
		$show_btn   = 'yes' === $settings['show_pause_button'];
		$btn_pos    = in_array( $settings['pause_button_position'], array( 'top-end', 'top-start', 'bottom-end', 'bottom-start' ), true ) ? $settings['pause_button_position'] : 'top-end';
		$mults      = array(
			1.0,
			isset( $settings['row_2_speed']['size'] ) ? (float) $settings['row_2_speed']['size'] : 0.8,
			isset( $settings['row_3_speed']['size'] ) ? (float) $settings['row_3_speed']['size'] : 1.2,
		);

		$rows = $this->build_rows( $items, $rows_count, $rows_mode, $stagger );

		$root_classes = array(
			'xtra-marquee',
			$vertical ? 'xtra-marquee--vertical' : 'xtra-marquee--horizontal',
			'xtra-marquee--hover-' . $hover,
		);

		if ( 'yes' === $settings['mask'] ) {
			$root_classes[] = 'xtra-marquee--mask';
		}

		if ( 'yes' === $settings['pause_on_focus'] ) {
			$root_classes[] = 'xtra-marquee--pause-focus';
		}

		if ( 'yes' === $settings['outline_hover_fill'] ) {
			$root_classes[] = 'xtra-marquee--outline-hover-fill';
		}

		$this->add_render_attribute(
			'root',
			array(
				'class'                => $root_classes,
				'role'                 => 'group',
				'aria-roledescription' => 'marquee',
				'data-vertical'        => $vertical ? '1' : '0',
				'data-hover'           => $hover,
				'data-hover-speed'     => (string) max( 5, min( 90, $slow ) ),
				'data-boost'           => $boost ? '1' : '0',
				'data-boost-mode'      => $boost_mode,
				'data-boost-strength'  => (string) max( 1, min( 10, $strength ) ),
			)
		);

		if ( ! empty( $settings['aria_label'] ) ) {
			$this->add_render_attribute( 'root', 'aria-label', $settings['aria_label'] );
		}

		$base_reverse = in_array( $direction, array( 'right', 'down' ), true );
		?>
		<div <?php $this->print_render_attribute_string( 'root' ); ?>>
			<?php if ( $show_btn ) : ?>
				<button type="button" class="xtra-marquee__toggle xtra-marquee__toggle--<?php echo esc_attr( $btn_pos ); ?> xtra-focusable" aria-label="<?php echo esc_attr( $settings['pause_label'] ); ?>" data-label-pause="<?php echo esc_attr( $settings['pause_label'] ); ?>" data-label-play="<?php echo esc_attr( $settings['play_label'] ); ?>">
					<span class="xtra-marquee__toggle-icon" aria-hidden="true"></span>
				</button>
			<?php endif; ?>
			<div class="xtra-marquee__viewport">
				<?php
				foreach ( $rows as $row_index => $row_items ) :
					$is_dup   = ( 'repeat' === $rows_mode && $row_index > 0 );
					$reverse  = ( $alternate && 1 === $row_index % 2 ) ? ! $base_reverse : $base_reverse;
					$mult     = max( 0.1, min( 5, isset( $mults[ $row_index ] ) ? $mults[ $row_index ] : 1.0 ) );
					$row_key  = 'row_' . $row_index;
					$row_cls  = array( 'xtra-marquee__row' );
					$text_no  = 0;
					$texts    = 0;

					if ( $reverse ) {
						$row_cls[] = 'xtra-marquee__row--reverse';
					}

					foreach ( $row_items as $row_item ) {
						if ( isset( $row_item['item_type'] ) && 'text' === $row_item['item_type'] ) {
							++$texts;
						}
					}

					// With an odd number of text items "alternate" would put two identical styles side by side at the loop point: render the set twice.
					$passes = ( 'alternate' === $text_style && 1 === $texts % 2 ) ? 2 : 1;

					$this->add_render_attribute(
						$row_key,
						array(
							'class'            => $row_cls,
							'data-speed-mult'  => (string) $mult,
						)
					);

					if ( $is_dup ) {
						$this->add_render_attribute(
							$row_key,
							array(
								'aria-hidden' => 'true',
								'inert'       => '',
							)
						);
					}
					?>
					<div <?php $this->print_render_attribute_string( $row_key ); ?>>
						<div class="xtra-marquee__track">
							<ul class="xtra-marquee__group" role="list">
								<?php
								for ( $pass = 0; $pass < $passes; $pass++ ) {
									foreach ( $row_items as $i => $row_item ) {
										$outline = false;
										$is_text = isset( $row_item['item_type'] ) && 'text' === $row_item['item_type'];

										if ( $is_text ) {
											$outline = ( 'outline' === $text_style ) || ( 'alternate' === $text_style && 1 === $text_no % 2 );
											++$text_no;
										}

										$this->render_entry( $row_item, 'item_' . $row_index . '_' . $pass . '_' . $i, $outline, $is_dup || $pass > 0, $sep_type, $settings );
									}
								}
								?>
							</ul>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
