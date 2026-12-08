<?php
/**
 * Storyrail Timeline with Slider - Elementor widget.
 *
 * @package Storyrail_Timeline_With_Slider
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Utils;
use Elementor\Widget_Base;

/**
 * Widget class.
 */
class Storyrail_Widget extends Widget_Base {

	/**
	 * Widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'storyrail_timeline';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Storyrail Timeline with Slider', 'storyrail-timeline-with-slider-for-elementor' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-time-line';
	}

	/**
	 * Widget categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'storyrail-elements' );
	}

	/**
	 * Search keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'timeline', 'vertical', 'slider', 'history', 'milestones', 'journey', 'company' );
	}

	/**
	 * Style dependencies.
	 *
	 * @return string[]
	 */
	public function get_style_depends() {
		return array( 'storyrail-timeline' );
	}

	/**
	 * Script dependencies.
	 *
	 * @return string[]
	 */
	public function get_script_depends() {
		return array( 'storyrail-timeline' );
	}

	/**
	 * Color definitions shared by the Light and Dark color tabs.
	 *
	 * Format: key => array( label, light default, dark default ).
	 *
	 * @return array
	 */
	private function color_defs() {
		return array(
			'accent'      => array( esc_html__( 'Accent', 'storyrail-timeline-with-slider-for-elementor' ), '#0aa5e8', '#0aa5e8' ),
			'accent_text' => array( esc_html__( 'Active Text', 'storyrail-timeline-with-slider-for-elementor' ), '#0786bd', '#0aa5e8' ),
			'bg'          => array( esc_html__( 'Section Background', 'storyrail-timeline-with-slider-for-elementor' ), '#ffffff', '#131c2c' ),
			'heading'     => array( esc_html__( 'Headings', 'storyrail-timeline-with-slider-for-elementor' ), '#0f1b2d', '#f1f5f9' ),
			'text'        => array( esc_html__( 'Body Text', 'storyrail-timeline-with-slider-for-elementor' ), '#475569', '#b4c0d0' ),
			'inactive'    => array( esc_html__( 'Inactive Year / Label', 'storyrail-timeline-with-slider-for-elementor' ), '#8493a6', '#7d8ba0' ),
			'rail'        => array( esc_html__( 'Rail & Inactive Dot', 'storyrail-timeline-with-slider-for-elementor' ), '#d5dde6', '#2b384d' ),
			'dot_bg'      => array( esc_html__( 'Dot & Button Background', 'storyrail-timeline-with-slider-for-elementor' ), '#ffffff', '#131c2c' ),
			'panel_bg'    => array( esc_html__( 'Panel Background', 'storyrail-timeline-with-slider-for-elementor' ), '#f1f5f9', '#192438' ),
			'stat_bg'     => array( esc_html__( 'Stat Box Background', 'storyrail-timeline-with-slider-for-elementor' ), '#ffffff', '#131c2c' ),
			'line'        => array( esc_html__( 'Divider & Button Border', 'storyrail-timeline-with-slider-for-elementor' ), '#d5dde6', '#2b384d' ),
		);
	}

	/**
	 * Default timeline items.
	 *
	 * @return array
	 */
	private function default_items() {
		$text = __( 'Describe this milestone: what happened, why it mattered and what came next.', 'storyrail-timeline-with-slider-for-elementor' );

		return array(
			array(
				'year'        => '2006',
				'label'       => __( 'Founded', 'storyrail-timeline-with-slider-for-elementor' ),
				'chip'        => '2006',
				'title'       => __( 'Where it all began', 'storyrail-timeline-with-slider-for-elementor' ),
				'description' => $text,
				'stat_number' => '15+',
				'stat_label'  => __( 'years of experience', 'storyrail-timeline-with-slider-for-elementor' ),
			),
			array(
				'year'        => '2012',
				'label'       => __( 'First milestone', 'storyrail-timeline-with-slider-for-elementor' ),
				'chip'        => '2012',
				'title'       => __( 'Growing the team', 'storyrail-timeline-with-slider-for-elementor' ),
				'description' => $text,
				'stat_number' => '25',
				'stat_label'  => __( 'team members', 'storyrail-timeline-with-slider-for-elementor' ),
			),
			array(
				'year'        => '2018',
				'label'       => __( 'Expansion', 'storyrail-timeline-with-slider-for-elementor' ),
				'chip'        => '2018',
				'title'       => __( 'Reaching new markets', 'storyrail-timeline-with-slider-for-elementor' ),
				'description' => $text,
				'stat_number' => '',
				'stat_label'  => '',
			),
			array(
				'year'        => '2026',
				'label'       => __( 'New horizons', 'storyrail-timeline-with-slider-for-elementor' ),
				'chip'        => '2026',
				'title'       => __( 'What comes next', 'storyrail-timeline-with-slider-for-elementor' ),
				'description' => $text,
				'stat_number' => '',
				'stat_label'  => '',
			),
		);
	}

	/**
	 * Register all controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_content_controls();
		$this->register_settings_controls();
		$this->register_style_container_controls();
		$this->register_style_color_controls();
		$this->register_style_header_controls();
		$this->register_style_timeline_controls();
		$this->register_style_panel_controls();
		$this->register_style_stat_controls();
		$this->register_style_nav_controls();
	}

	/* ------------------------------------------------------------------
	 * CONTENT TAB
	 * ---------------------------------------------------------------- */

	/**
	 * Content: header + timeline items.
	 *
	 * @return void
	 */
	private function register_content_controls() {

		// Header.
		$this->start_controls_section(
			'section_header',
			array(
				'label' => esc_html__( 'Header', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_header',
			array(
				'label'        => esc_html__( 'Show Header', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'storyrail-timeline-with-slider-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'storyrail-timeline-with-slider-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'eyebrow_text',
			array(
				'label'       => esc_html__( 'Eyebrow Text', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Since 2006', 'storyrail-timeline-with-slider-for-elementor' ),
				'placeholder' => esc_html__( 'Since 2006', 'storyrail-timeline-with-slider-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'show_header' => 'yes' ),
			)
		);

		$this->add_control(
			'heading_text',
			array(
				'label'       => esc_html__( 'Heading', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Our Journey', 'storyrail-timeline-with-slider-for-elementor' ),
				'placeholder' => esc_html__( 'Our Journey', 'storyrail-timeline-with-slider-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'show_header' => 'yes' ),
			)
		);

		$this->add_control(
			'heading_tag',
			array(
				'label'     => esc_html__( 'Heading HTML Tag', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'h2',
				'options'   => array(
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
					'p'    => 'p',
				),
				'condition' => array( 'show_header' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'header_align',
			array(
				'label'     => esc_html__( 'Alignment', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'storyrail-timeline-with-slider-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'storyrail-timeline-with-slider-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'storyrail-timeline-with-slider-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array(
					'{{WRAPPER}} .storyrail__head' => 'text-align: {{VALUE}};',
				),
				'condition' => array( 'show_header' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// Timeline items.
		$this->start_controls_section(
			'section_items',
			array(
				'label' => esc_html__( 'Timeline Items', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'year',
			array(
				'label'       => esc_html__( 'Year (on timeline)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '2020',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'label',
			array(
				'label'       => esc_html__( 'Short Label (on timeline)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Milestone', 'storyrail-timeline-with-slider-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'chip',
			array(
				'label'       => esc_html__( 'Date Chip (in panel)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '1 January 2020',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Panel Title', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Milestone title', 'storyrail-timeline-with-slider-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'rows'    => 6,
				'default' => esc_html__( 'Describe this milestone.', 'storyrail-timeline-with-slider-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'stat_number',
			array(
				'label'       => esc_html__( 'Highlight Number', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => esc_html__( 'e.g. 15+ (leave empty to hide)', 'storyrail-timeline-with-slider-for-elementor' ),
				'label_block' => true,
				'separator'   => 'before',
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'stat_label',
			array(
				'label'       => esc_html__( 'Highlight Label', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => esc_html__( 'e.g. years of experience', 'storyrail-timeline-with-slider-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'         => esc_html__( 'Milestones', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'          => Controls_Manager::REPEATER,
				'fields'        => $repeater->get_controls(),
				'default'       => $this->default_items(),
				'title_field'   => '{{ year }} — {{ label }}',
				'prevent_empty' => true,
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------
	 * CONTENT TAB: BEHAVIOUR SETTINGS
	 * ---------------------------------------------------------------- */

	/**
	 * Content: behaviour settings.
	 *
	 * @return void
	 */
	private function register_settings_controls() {

		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Settings', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'       => esc_html__( 'Timeline Layout', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'horizontal',
				'options'     => array(
					'horizontal' => esc_html__( 'Horizontal (timeline above content)', 'storyrail-timeline-with-slider-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical (timeline beside content)', 'storyrail-timeline-with-slider-for-elementor' ),
				),
				'description' => esc_html__( 'Both layouts become a vertical accordion on mobile.', 'storyrail-timeline-with-slider-for-elementor' ),
			)
		);

		$this->add_control(
			'start_index',
			array(
				'label'       => esc_html__( 'Start At Item #', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'step'        => 1,
				'default'     => 1,
				'description' => esc_html__( 'Which milestone is open when the page loads.', 'storyrail-timeline-with-slider-for-elementor' ),
			)
		);

		$this->add_control(
			'show_counter',
			array(
				'label'        => esc_html__( 'Show Counter', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'counter_format',
			array(
				'label'       => esc_html__( 'Counter Format', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '{current} / {total}',
				'description' => esc_html__( 'Use {current} and {total} as placeholders.', 'storyrail-timeline-with-slider-for-elementor' ),
				'condition'   => array( 'show_counter' => 'yes' ),
			)
		);

		$this->add_control(
			'show_ghost',
			array(
				'label'        => esc_html__( 'Show Large Background Year', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_nav',
			array(
				'label'        => esc_html__( 'Show Prev / Next Buttons', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'prev_label',
			array(
				'label'     => esc_html__( 'Previous Button (Screen Reader Text)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Previous milestone', 'storyrail-timeline-with-slider-for-elementor' ),
				'condition' => array( 'show_nav' => 'yes' ),
			)
		);

		$this->add_control(
			'next_label',
			array(
				'label'     => esc_html__( 'Next Button (Screen Reader Text)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Next milestone', 'storyrail-timeline-with-slider-for-elementor' ),
				'condition' => array( 'show_nav' => 'yes' ),
			)
		);

		$this->add_control(
			'keyboard',
			array(
				'label'        => esc_html__( 'Keyboard Arrow Navigation', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'animate_panel',
			array(
				'label'        => esc_html__( 'Panel Entrance Animation', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'autoplay',
			array(
				'label'        => esc_html__( 'Autoplay', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
				'description'  => esc_html__( 'Autoplay is disabled inside the Elementor editor and stops after the visitor interacts.', 'storyrail-timeline-with-slider-for-elementor' ),
			)
		);

		$this->add_control(
			'autoplay_speed',
			array(
				'label'     => esc_html__( 'Autoplay Speed (ms)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1500,
				'step'      => 100,
				'default'   => 5000,
				'condition' => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'pause_hover',
			array(
				'label'        => esc_html__( 'Pause On Hover', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'heading_responsive',
			array(
				'label'     => esc_html__( 'Responsive Behaviour', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'tablet_breakpoint',
			array(
				'label'       => esc_html__( 'Tablet Layout Up To (px)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 320,
				'max'         => 1600,
				'default'     => 860,
				'description' => esc_html__( 'At or below this width a compact layout is used.', 'storyrail-timeline-with-slider-for-elementor' ),
			)
		);

		$this->add_control(
			'mobile_breakpoint',
			array(
				'label'       => esc_html__( 'Mobile Accordion Up To (px)', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 320,
				'max'         => 1200,
				'default'     => 640,
				'description' => esc_html__( 'At or below this width the timeline becomes a vertical accordion.', 'storyrail-timeline-with-slider-for-elementor' ),
			)
		);

		$this->add_control(
			'mobile_collapsible',
			array(
				'label'        => esc_html__( 'Mobile: Tap Open Item To Collapse', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'mobile_scroll',
			array(
				'label'        => esc_html__( 'Mobile: Scroll Item Into View', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'auto_dark',
			array(
				'label'        => esc_html__( 'Auto Dark Mode', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
				'description'  => esc_html__( 'Use the Dark colors (Style tab) when the visitor’s device prefers a dark color scheme.', 'storyrail-timeline-with-slider-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------
	 * STYLE TAB
	 * ---------------------------------------------------------------- */

	/**
	 * Style: container.
	 *
	 * @return void
	 */
	private function register_style_container_controls() {

		$this->start_controls_section(
			'style_container',
			array(
				'label' => esc_html__( 'Container', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'container_width',
			array(
				'label'      => esc_html__( 'Max Width', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 320,
						'max' => 1800,
					),
					'%'  => array(
						'min' => 30,
						'max' => 100,
					),
					'vw' => array(
						'min' => 30,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_padding',
			array(
				'label'      => esc_html__( 'Padding', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'selector' => '{{WRAPPER}} .storyrail',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_shadow',
				'selector' => '{{WRAPPER}} .storyrail',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: colors (Light / Dark tabs).
	 *
	 * @return void
	 */
	private function register_style_color_controls() {

		$this->start_controls_section(
			'style_colors',
			array(
				'label' => esc_html__( 'Colors', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'color_tabs' );

		foreach ( array(
			'l' => esc_html__( 'Light', 'storyrail-timeline-with-slider-for-elementor' ),
			'd' => esc_html__( 'Dark', 'storyrail-timeline-with-slider-for-elementor' ),
		) as $mode => $mode_label ) {

			$this->start_controls_tab(
				'color_tab_' . $mode,
				array( 'label' => $mode_label )
			);

			foreach ( $this->color_defs() as $key => $def ) {
				$this->add_control(
					$mode . '_' . $key,
					array(
						'label'     => $def[0],
						'type'      => Controls_Manager::COLOR,
						'default'   => ( 'l' === $mode ) ? $def[1] : $def[2],
						'selectors' => array(
							'{{WRAPPER}} .storyrail' => '--storyrail-' . $mode . '-' . str_replace( '_', '-', $key ) . ': {{VALUE}};',
						),
					)
				);
			}

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();
		$this->end_controls_section();
	}

	/**
	 * Style: header.
	 *
	 * @return void
	 */
	private function register_style_header_controls() {

		$this->start_controls_section(
			'style_header',
			array(
				'label'     => esc_html__( 'Header', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_header' => 'yes' ),
			)
		);

		$this->add_control(
			'heading_eyebrow_style',
			array(
				'label' => esc_html__( 'Eyebrow', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'  => Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'eyebrow_typography',
				'selector' => '{{WRAPPER}} .storyrail__eyebrow',
			)
		);

		$this->add_responsive_control(
			'eyebrow_padding',
			array(
				'label'      => esc_html__( 'Padding', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__eyebrow' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'eyebrow_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__eyebrow' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'heading_title_style',
			array(
				'label'     => esc_html__( 'Heading', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'heading_typography',
				'selector' => '{{WRAPPER}} .storyrail__heading',
			)
		);

		$this->add_responsive_control(
			'header_spacing',
			array(
				'label'      => esc_html__( 'Space Below Header', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 120,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__head' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: timeline track.
	 *
	 * @return void
	 */
	private function register_style_timeline_controls() {

		$this->start_controls_section(
			'style_timeline',
			array(
				'label' => esc_html__( 'Timeline', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'dot_size',
			array(
				'label'      => esc_html__( 'Dot Size', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 14,
						'max' => 56,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => '--storyrail-dot: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'rail_thickness',
			array(
				'label'      => esc_html__( 'Rail Thickness', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 14,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => '--storyrail-rail: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'active_scale',
			array(
				'label'     => esc_html__( 'Active Dot Scale', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 1,
						'max'  => 2,
						'step' => 0.05,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .storyrail' => '--storyrail-scale: {{SIZE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'      => 'year_typography',
				'label'     => esc_html__( 'Year Typography', 'storyrail-timeline-with-slider-for-elementor' ),
				'selector'  => '{{WRAPPER}} .storyrail__yr',
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'label'    => esc_html__( 'Label Typography', 'storyrail-timeline-with-slider-for-elementor' ),
				'selector' => '{{WRAPPER}} .storyrail__nm',
			)
		);

		$this->add_responsive_control(
			'track_width',
			array(
				'label'      => esc_html__( 'Timeline Column Width', 'storyrail-timeline-with-slider-for-elementor' ),
				'condition'  => array( 'layout' => 'vertical' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 160,
						'max' => 480,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => '--storyrail-track-w: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'track_spacing',
			array(
				'label'      => esc_html__( 'Gap Between Timeline & Panel', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__layout' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: content panel.
	 *
	 * @return void
	 */
	private function register_style_panel_controls() {

		$this->start_controls_section(
			'style_panel',
			array(
				'label' => esc_html__( 'Content Panel', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'panel_padding',
			array(
				'label'      => esc_html__( 'Padding', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__panel' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'panel_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__panel' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'panel_border',
				'selector' => '{{WRAPPER}} .storyrail__panel',
			)
		);

		$this->add_responsive_control(
			'panel_gap',
			array(
				'label'      => esc_html__( 'Gap Between Text & Highlight', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__panel' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'heading_chip_style',
			array(
				'label'     => esc_html__( 'Date Chip', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'chip_typography',
				'selector' => '{{WRAPPER}} .storyrail__chip',
			)
		);

		$this->add_control(
			'heading_ptitle_style',
			array(
				'label'     => esc_html__( 'Title', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'panel_title_tag',
			array(
				'label'   => esc_html__( 'Title HTML Tag', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'h3',
				'options' => array(
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
					'p'    => 'p',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'ptitle_typography',
				'selector' => '{{WRAPPER}} .storyrail__ttl',
			)
		);

		$this->add_control(
			'heading_text_style',
			array(
				'label'     => esc_html__( 'Description', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'text_typography',
				'selector' => '{{WRAPPER}} .storyrail__txt',
			)
		);

		$this->add_responsive_control(
			'text_max_width',
			array(
				'label'      => esc_html__( 'Text Max Width', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'ch', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 1400,
					),
					'ch' => array(
						'min' => 20,
						'max' => 140,
					),
					'%'  => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__txt' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'heading_ghost_style',
			array(
				'label'     => esc_html__( 'Background Year', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'show_ghost' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'ghost_size',
			array(
				'label'      => esc_html__( 'Font Size', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 400,
					),
					'vw' => array(
						'min' => 4,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__ghost' => 'font-size: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'show_ghost' => 'yes' ),
			)
		);

		$this->add_control(
			'ghost_opacity',
			array(
				'label'     => esc_html__( 'Opacity', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 0,
						'max'  => 0.4,
						'step' => 0.005,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .storyrail__ghost' => 'opacity: {{SIZE}};',
				),
				'condition' => array( 'show_ghost' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: highlight (stat) box.
	 *
	 * @return void
	 */
	private function register_style_stat_controls() {

		$this->start_controls_section(
			'style_stat',
			array(
				'label' => esc_html__( 'Highlight Box', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'stat_min_width',
			array(
				'label'      => esc_html__( 'Min Width', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 80,
						'max' => 500,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__stat' => 'min-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'stat_padding',
			array(
				'label'      => esc_html__( 'Padding', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__stat' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'stat_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__stat' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'stat_border',
				'selector' => '{{WRAPPER}} .storyrail__stat',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'stat_shadow',
				'selector' => '{{WRAPPER}} .storyrail__stat',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'      => 'stat_num_typography',
				'label'     => esc_html__( 'Number Typography', 'storyrail-timeline-with-slider-for-elementor' ),
				'selector'  => '{{WRAPPER}} .storyrail__stat-num',
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'stat_lbl_typography',
				'label'    => esc_html__( 'Label Typography', 'storyrail-timeline-with-slider-for-elementor' ),
				'selector' => '{{WRAPPER}} .storyrail__stat-lbl',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: footer (counter + navigation buttons).
	 *
	 * @return void
	 */
	private function register_style_nav_controls() {

		$this->start_controls_section(
			'style_nav',
			array(
				'label' => esc_html__( 'Counter & Buttons', 'storyrail-timeline-with-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'      => 'counter_typography',
				'label'     => esc_html__( 'Counter Typography', 'storyrail-timeline-with-slider-for-elementor' ),
				'selector'  => '{{WRAPPER}} .storyrail__count',
				'condition' => array( 'show_counter' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'btn_size',
			array(
				'label'      => esc_html__( 'Button Size', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 80,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => '--storyrail-btn: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'show_nav' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'btn_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => '--storyrail-btn-icon: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'show_nav' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Button Border Radius', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
					'%'  => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail' => '--storyrail-btn-radius: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'show_nav' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'foot_padding_top',
			array(
				'label'      => esc_html__( 'Footer Top Padding', 'storyrail-timeline-with-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .storyrail__foot' => 'padding-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------
	 * RENDER
	 * ---------------------------------------------------------------- */

	/**
	 * Print an inline SVG arrow.
	 *
	 * @param string $dir Either "prev" or "next".
	 * @return void
	 */
	private function render_arrow( $dir ) {
		$path = ( 'prev' === $dir )
			? 'M19 12H5M12 19l-7-7 7-7'
			: 'M5 12h14M12 5l7 7-7 7';

		echo '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . esc_attr( $path ) . '"/></svg>';
	}

	/**
	 * Render the widget output on the front end.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$items    = ! empty( $settings['items'] ) ? array_values( $settings['items'] ) : array();

		if ( empty( $items ) ) {
			return;
		}

		$count = count( $items );
		$start = max( 1, (int) $settings['start_index'] );
		$start = min( $start, $count ) - 1;
		$uid   = 'storyrail-' . $this->get_id();

		$show_counter = 'yes' === $settings['show_counter'];
		$show_nav     = 'yes' === $settings['show_nav'];
		$show_ghost   = 'yes' === $settings['show_ghost'];
		$show_foot    = $show_counter || $show_nav;
		$autoplay     = 'yes' === $settings['autoplay'];
		$counter_fmt  = '' !== $settings['counter_format'] ? $settings['counter_format'] : '{current} / {total}';

		$show_header = 'yes' === $settings['show_header'];
		$has_heading = $show_header && '' !== $settings['heading_text'];
		$heading_tag = Utils::validate_html_tag( $settings['heading_tag'] );
		$title_tag   = Utils::validate_html_tag( $settings['panel_title_tag'] );

		$config = array(
			'start'        => $start,
			'autoplay'     => $autoplay,
			'speed'        => max( 1500, (int) $settings['autoplay_speed'] ),
			'pauseHover'   => 'yes' === $settings['pause_hover'],
			'keyboard'     => 'yes' === $settings['keyboard'],
			'animate'      => 'yes' === $settings['animate_panel'],
			'tabletBp'     => max( 320, (int) $settings['tablet_breakpoint'] ),
			'mobileBp'     => max( 320, (int) $settings['mobile_breakpoint'] ),
			'collapsible'  => 'yes' === $settings['mobile_collapsible'],
			'mobileScroll' => 'yes' === $settings['mobile_scroll'],
		);

		$layout  = ( isset( $settings['layout'] ) && 'vertical' === $settings['layout'] ) ? 'vertical' : 'horizontal';
		$classes = array( 'storyrail', 'storyrail--' . $layout );
		if ( 'yes' === $settings['auto_dark'] ) {
			$classes[] = 'storyrail--auto-dark';
		}

		$wrap_attributes = array(
			'class'          => $classes,
			'id'             => $uid,
			'data-storyrail' => wp_json_encode( $config ),
		);

		if ( $has_heading ) {
			$wrap_attributes['aria-labelledby'] = $uid . '-title';
		} else {
			$wrap_attributes['aria-label'] = __( 'Timeline', 'storyrail-timeline-with-slider-for-elementor' );
		}

		$this->add_render_attribute( 'wrap', $wrap_attributes );
		?>
		<section <?php $this->print_render_attribute_string( 'wrap' ); ?>>

			<?php if ( $show_header && ( '' !== $settings['eyebrow_text'] || '' !== $settings['heading_text'] ) ) : ?>
				<div class="storyrail__head">
					<?php if ( '' !== $settings['eyebrow_text'] ) : ?>
						<span class="storyrail__eyebrow"><?php echo esc_html( $settings['eyebrow_text'] ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $settings['heading_text'] ) : ?>
						<<?php echo esc_attr( $heading_tag ); ?> class="storyrail__heading" id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( $settings['heading_text'] ); ?></<?php echo esc_attr( $heading_tag ); ?>>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="storyrail__layout">

				<div class="storyrail__track">
					<?php foreach ( $items as $i => $item ) : ?>
						<?php
						$item_class = 'storyrail__item' . ( $i < $start ? ' is-done' : '' );
						$node_class = 'storyrail__node';
						if ( $i < $start ) {
							$node_class .= ' is-done';
						} elseif ( $i === $start ) {
							$node_class .= ' is-on';
						}
						?>
						<div class="<?php echo esc_attr( $item_class ); ?>" data-index="<?php echo esc_attr( $i ); ?>">
							<button type="button" class="<?php echo esc_attr( $node_class ); ?>" aria-controls="<?php echo esc_attr( $uid . '-panel-' . $i ); ?>" aria-expanded="<?php echo ( $i === $start ) ? 'true' : 'false'; ?>"<?php echo ( $i === $start ) ? ' aria-current="step"' : ''; ?>>
								<span class="storyrail__dot"></span>
								<span class="storyrail__text">
									<span class="storyrail__yr"><?php echo esc_html( $item['year'] ); ?></span>
									<span class="storyrail__nm"><?php echo esc_html( $item['label'] ); ?></span>
								</span>
							</button>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="storyrail__panels">
					<?php foreach ( $items as $i => $item ) : ?>
						<?php
						$has_stat    = '' !== trim( (string) $item['stat_number'] );
						$panel_class = 'storyrail__panel' . ( $has_stat ? '' : ' storyrail__panel--no-stat' );
						$counter     = str_replace(
							array( '{current}', '{total}' ),
							array( (string) ( $i + 1 ), (string) $count ),
							$counter_fmt
						);
						?>
						<article class="<?php echo esc_attr( $panel_class ); ?>" id="<?php echo esc_attr( $uid . '-panel-' . $i ); ?>" data-index="<?php echo esc_attr( $i ); ?>" aria-live="<?php echo $autoplay ? 'off' : 'polite'; ?>"<?php echo ( $i !== $start ) ? ' hidden' : ''; ?>>

							<?php if ( $show_ghost ) : ?>
								<div class="storyrail__ghost" aria-hidden="true"><?php echo esc_html( $item['year'] ); ?></div>
							<?php endif; ?>

							<div class="storyrail__body">
								<?php if ( '' !== $item['chip'] ) : ?>
									<span class="storyrail__chip"><?php echo esc_html( $item['chip'] ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $item['title'] ) : ?>
									<<?php echo esc_attr( $title_tag ); ?> class="storyrail__ttl"><?php echo esc_html( $item['title'] ); ?></<?php echo esc_attr( $title_tag ); ?>>
								<?php endif; ?>
								<?php if ( '' !== $item['description'] ) : ?>
									<div class="storyrail__txt"><?php echo wp_kses_post( $item['description'] ); ?></div>
								<?php endif; ?>
							</div>

							<?php if ( $has_stat ) : ?>
								<div class="storyrail__stat">
									<b class="storyrail__stat-num"><?php echo esc_html( $item['stat_number'] ); ?></b>
									<span class="storyrail__stat-lbl"><?php echo esc_html( $item['stat_label'] ); ?></span>
								</div>
							<?php endif; ?>

							<?php if ( $show_foot ) : ?>
								<div class="storyrail__foot">
									<?php if ( $show_counter ) : ?>
										<span class="storyrail__count"><?php echo esc_html( $counter ); ?></span>
									<?php endif; ?>
									<?php if ( $show_nav ) : ?>
										<div class="storyrail__nav">
											<button type="button" class="storyrail__btn storyrail__prev" aria-label="<?php echo esc_attr( $settings['prev_label'] ); ?>"<?php echo ( 0 === $i ) ? ' disabled' : ''; ?>>
												<?php $this->render_arrow( 'prev' ); ?>
											</button>
											<button type="button" class="storyrail__btn storyrail__next" aria-label="<?php echo esc_attr( $settings['next_label'] ); ?>"<?php echo ( $i === $count - 1 ) ? ' disabled' : ''; ?>>
												<?php $this->render_arrow( 'next' ); ?>
											</button>
										</div>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>

			</div>
		</section>
		<?php
	}
}
