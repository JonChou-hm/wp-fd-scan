<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Control_Media;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Css_Filter;
use Elementor\Group_Control_Image_Size;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Repeater;
use Elementor\Utils;

/**
 * Hotspot widget — image with pulsing markers that open accessible popovers (hover / click),
 * collision-aware placement (flip + shift, arrow follows), per-device positions and click-to-place in the editor.
 */
class Hotspot extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-hotspot';
	}

	public function get_title(): string {
		return esc_html__( 'Hotspot', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-image-hotspot';
	}

	public function get_categories(): array {
		return array( 'xtra-creative' );
	}

	public function get_keywords(): array {
		return array( 'hotspot', 'image', 'pin', 'marker', 'tooltip', 'popover', 'annotation', 'interactive', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/hotspot/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-hotspot' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-hotspot', 'xtra-base' );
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
		$this->register_image_controls();
		$this->register_hotspot_controls();
		$this->register_behavior_controls();
	}

	private function register_image_controls(): void {
		$this->start_controls_section(
			'section_image',
			array(
				'label' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Choose Image', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array( 'url' => Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'image',
				'default'   => 'large',
				'separator' => 'none',
			)
		);

		$this->add_control(
			'aria_label',
			array(
				'label'       => esc_html__( 'Region Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Interactive image with hotspots', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Announced by screen readers for the whole image area.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'editor_click_place',
			array(
				'label'        => esc_html__( 'Click Image to Place (editor)', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Editor only: open a hotspot in the list below, then click on the image in the preview to set its X / Y position (current device only).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_hotspot_controls(): void {
		$this->start_controls_section(
			'section_hotspots',
			array(
				'label' => esc_html__( 'Hotspots', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->start_controls_tabs( 'hs_tabs' );

		// --- Marker tab.
		$repeater->start_controls_tab(
			'hs_tab_marker',
			array( 'label' => esc_html__( 'Marker', 'talindo-addons-for-elementor' ) )
		);

		$repeater->add_control(
			'hs_label',
			array(
				'label'       => esc_html__( 'Name', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Hotspot', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Used as the accessible name of the marker and as the row title.', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_responsive_control(
			'pos_x',
			array(
				'label'      => esc_html__( 'Position X (%)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 0,
						'max'  => 100,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'size' => 50,
					'unit' => '%',
				),
				'selectors'  => array(
					'{{WRAPPER}} {{CURRENT_ITEM}}' => '--xtra-hs-x: {{SIZE}}%;',
				),
			)
		);

		$repeater->add_responsive_control(
			'pos_y',
			array(
				'label'      => esc_html__( 'Position Y (%)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 0,
						'max'  => 100,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'size' => 50,
					'unit' => '%',
				),
				'selectors'  => array(
					'{{WRAPPER}} {{CURRENT_ITEM}}' => '--xtra-hs-y: {{SIZE}}%;',
				),
			)
		);

		$repeater->add_control(
			'hs_marker_type',
			array(
				'label'   => esc_html__( 'Marker Type', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'default',
				'options' => array(
					'default' => esc_html__( 'Default (from Behavior)', 'talindo-addons-for-elementor' ),
					'dot'     => esc_html__( 'Pulsing dot', 'talindo-addons-for-elementor' ),
					'icon'    => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
					'number'  => esc_html__( 'Number', 'talindo-addons-for-elementor' ),
					'text'    => esc_html__( 'Text label', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'hs_icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'condition' => array( 'hs_marker_type' => 'icon' ),
			)
		);

		$repeater->add_control(
			'hs_text',
			array(
				'label'       => esc_html__( 'Marker Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'description' => esc_html__( 'Text label, or a custom number (leave empty to number automatically).', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'hs_marker_type' => array( 'text', 'number' ) ),
			)
		);

		$repeater->add_control(
			'hs_marker_bg',
			array(
				'label'     => esc_html__( 'Marker Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} {{CURRENT_ITEM}}' => '--xtra-hs-item-bg: {{VALUE}};',
				),
			)
		);

		$repeater->add_control(
			'hs_marker_color',
			array(
				'label'     => esc_html__( 'Icon / Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} {{CURRENT_ITEM}}' => '--xtra-hs-item-color: {{VALUE}};',
				),
			)
		);

		$repeater->add_responsive_control(
			'hs_hide',
			array(
				'label'        => esc_html__( 'Hide Hotspot', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Hide', 'talindo-addons-for-elementor' ),
				'label_off'    => esc_html__( 'Show', 'talindo-addons-for-elementor' ),
				'return_value' => 'none',
				'description'  => esc_html__( 'Tip: switch to the mobile view and hide hotspots that do not fit small screens.', 'talindo-addons-for-elementor' ),
				'selectors'    => array(
					'{{WRAPPER}} {{CURRENT_ITEM}}' => 'display: {{VALUE}};',
				),
			)
		);

		$repeater->end_controls_tab();

		// --- Popover tab.
		$repeater->start_controls_tab(
			'hs_tab_popover',
			array( 'label' => esc_html__( 'Popover', 'talindo-addons-for-elementor' ) )
		);

		$repeater->add_control(
			'hs_action',
			array(
				'label'   => esc_html__( 'On Activate', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'popover',
				'options' => array(
					'popover' => esc_html__( 'Open popover', 'talindo-addons-for-elementor' ),
					'link'    => esc_html__( 'Go to link (no popover)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'hs_link',
			array(
				'label'       => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'hs_action' => 'link' ),
			)
		);

		$repeater->add_control(
			'pop_title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'hs_action' => 'popover' ),
			)
		);

		$repeater->add_control(
			'pop_text',
			array(
				'label'     => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::WYSIWYG,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'hs_action' => 'popover' ),
			)
		);

		$repeater->add_control(
			'pop_image',
			array(
				'label'     => esc_html__( 'Image (optional)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::MEDIA,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'hs_action' => 'popover' ),
			)
		);

		$repeater->add_control(
			'pop_btn_text',
			array(
				'label'     => esc_html__( 'Button Text (optional)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'hs_action' => 'popover' ),
			)
		);

		$repeater->add_control(
			'pop_btn_link',
			array(
				'label'       => esc_html__( 'Button Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => array(
					'hs_action'     => 'popover',
					'pop_btn_text!' => '',
				),
			)
		);

		$repeater->add_control(
			'hs_placement',
			array(
				'label'     => esc_html__( 'Popover Placement', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'default',
				'options'   => array(
					'default' => esc_html__( 'Default (from Behavior)', 'talindo-addons-for-elementor' ),
					'auto'    => esc_html__( 'Auto', 'talindo-addons-for-elementor' ),
					'top'     => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'bottom'  => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'left'    => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right'   => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'hs_action' => 'popover' ),
			)
		);

		$repeater->add_control(
			'hs_always',
			array(
				'label'        => esc_html__( 'Always Visible', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'description'  => esc_html__( 'Keep this popover open all the time (it is not closed by other hotspots, outside clicks or Esc).', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'hs_action' => 'popover' ),
			)
		);

		$repeater->end_controls_tab();
		$repeater->end_controls_tabs();

		$this->add_control(
			'hotspots',
			array(
				'label'       => esc_html__( 'Hotspots', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'hs_label'     => esc_html__( 'Smart design', 'talindo-addons-for-elementor' ),
						'pos_x'        => array(
							'size' => 26,
							'unit' => '%',
						),
						'pos_y'        => array(
							'size' => 34,
							'unit' => '%',
						),
						'pop_title'    => esc_html__( 'Smart design', 'talindo-addons-for-elementor' ),
						'pop_text'     => esc_html__( 'Hover or tap a marker to reveal details. Every hotspot has its own title, text, image and button.', 'talindo-addons-for-elementor' ),
					),
					array(
						'hs_label'     => esc_html__( 'Responsive everywhere', 'talindo-addons-for-elementor' ),
						'pos_x'        => array(
							'size' => 66,
							'unit' => '%',
						),
						'pos_y'        => array(
							'size' => 46,
							'unit' => '%',
						),
						'pop_title'    => esc_html__( 'Responsive everywhere', 'talindo-addons-for-elementor' ),
						'pop_text'     => esc_html__( 'Override the X / Y position per device so every marker always lands on the right spot.', 'talindo-addons-for-elementor' ),
					),
					array(
						'hs_label'     => esc_html__( 'Accessible by default', 'talindo-addons-for-elementor' ),
						'pos_x'        => array(
							'size' => 42,
							'unit' => '%',
						),
						'pos_y'        => array(
							'size' => 74,
							'unit' => '%',
						),
						'pop_title'    => esc_html__( 'Accessible by default', 'talindo-addons-for-elementor' ),
						'pop_text'     => esc_html__( 'Markers are real buttons: keyboard focusable, announced by screen readers and closed with Esc.', 'talindo-addons-for-elementor' ),
					),
				),
				'title_field' => '{{ typeof hs_label !== "undefined" ? hs_label : "" }} ({{ typeof pos_x !== "undefined" && pos_x ? pos_x.size : "" }}% / {{ typeof pos_y !== "undefined" && pos_y ? pos_y.size : "" }}%)',
			)
		);

		$this->end_controls_section();
	}

	private function register_behavior_controls(): void {
		$this->start_controls_section(
			'section_behavior',
			array(
				'label' => esc_html__( 'Behavior', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'marker_default_type',
			array(
				'label'   => esc_html__( 'Default Marker', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'icon',
				'options' => array(
					'dot'    => esc_html__( 'Pulsing dot', 'talindo-addons-for-elementor' ),
					'icon'   => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
					'number' => esc_html__( 'Number', 'talindo-addons-for-elementor' ),
					'text'   => esc_html__( 'Text label', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'marker_default_icon',
			array(
				'label'     => esc_html__( 'Default Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-plus',
					'library' => 'fa-solid',
				),
				'condition' => array( 'marker_default_type' => 'icon' ),
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'       => esc_html__( 'Open Popover On', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'hover',
				'options'     => array(
					'hover' => esc_html__( 'Hover (click on touch screens)', 'talindo-addons-for-elementor' ),
					'click' => esc_html__( 'Click / tap', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'On touch devices (no hover) the popover always opens on tap. Keyboard users open it with Enter / Space (or focus in hover mode).', 'talindo-addons-for-elementor' ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'placement',
			array(
				'label'       => esc_html__( 'Popover Placement', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'top',
				'options'     => array(
					'top'    => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'left'   => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right'  => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'auto'   => esc_html__( 'Auto (best fit)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'The popover flips to the opposite side and shifts when there is not enough room; its arrow keeps pointing at the marker.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'boundary',
			array(
				'label'   => esc_html__( 'Keep Popover Inside', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'image',
				'options' => array(
					'image'    => esc_html__( 'The image', 'talindo-addons-for-elementor' ),
					'viewport' => esc_html__( 'The browser window', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'popover_animation',
			array(
				'label'   => esc_html__( 'Open / Close Animation', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'scale',
				'options' => array(
					'fade'  => esc_html__( 'Fade', 'talindo-addons-for-elementor' ),
					'scale' => esc_html__( 'Scale', 'talindo-addons-for-elementor' ),
					'slide' => esc_html__( 'Slide', 'talindo-addons-for-elementor' ),
					'pop'   => esc_html__( 'Pop (bounce)', 'talindo-addons-for-elementor' ),
					'none'  => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'single_open',
			array(
				'label'        => esc_html__( 'Only One Open at a Time', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'close_outside',
			array(
				'label'        => esc_html__( 'Close on Outside Click', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Esc always closes the open popover.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'always_mobile',
			array(
				'label'        => esc_html__( 'Always-visible Popovers on Mobile', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Off: hotspots marked "Always Visible" behave like normal hotspots on phones (the small image would be cluttered).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'hide_all',
			array(
				'label'        => esc_html__( 'Hide All Hotspots', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Hide', 'talindo-addons-for-elementor' ),
				'label_off'    => esc_html__( 'Show', 'talindo-addons-for-elementor' ),
				'return_value' => 'none',
				'description'  => esc_html__( 'Show only the image on a device (use the per-hotspot switch to hide individual markers).', 'talindo-addons-for-elementor' ),
				'selectors'    => array(
					'{{WRAPPER}} .xtra-hotspot__point' => 'display: {{VALUE}};',
				),
				'separator'    => 'before',
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * Style tab
	 * ------------------------------------------------------------------- */

	private function register_style_controls(): void {
		$this->style_image();
		$this->style_marker();
		$this->style_pulse();
		$this->style_popover();
		$this->style_title();
		$this->style_text();
		$this->style_popover_image();
		$this->style_button();
	}

	private function style_image(): void {
		$this->start_controls_section(
			'section_style_image',
			array(
				'label' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'image_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%', 'px', 'vw' ),
				'range'      => array(
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
					'px' => array(
						'min' => 120,
						'max' => 1600,
					),
					'vw' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'default'    => array(
					'size' => 100,
					'unit' => '%',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'default'   => 'center',
				'selectors_dictionary' => array(
					'left'   => 'margin-inline-start: 0; margin-inline-end: auto;',
					'center' => 'margin-inline-start: auto; margin-inline-end: auto;',
					'right'  => 'margin-inline-start: auto; margin-inline-end: 0;',
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot' => '{{VALUE}}',
				),
			)
		);

		$this->add_responsive_control(
			'image_ratio',
			array(
				'label'       => esc_html__( 'Aspect Ratio', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''     => esc_html__( 'Original', 'talindo-addons-for-elementor' ),
					'1/1'  => '1:1',
					'4/3'  => '4:3',
					'3/2'  => '3:2',
					'16/9' => '16:9',
					'21/9' => '21:9',
					'3/4'  => '3:4',
					'9/16' => '9:16',
				),
				'description' => esc_html__( 'Crop the image (cover). Hotspot positions are relative to what is visible.', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-hotspot__stage > img' => 'aspect-ratio: {{VALUE}}; object-fit: cover;',
				),
			)
		);

		$this->add_responsive_control(
			'image_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__stage > img, {{WRAPPER}} .xtra-hotspot__overlay' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'image_border',
				'selector' => '{{WRAPPER}} .xtra-hotspot__stage > img',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'image_shadow',
				'selector' => '{{WRAPPER}} .xtra-hotspot__stage > img',
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'image_css_filter',
				'selector' => '{{WRAPPER}} .xtra-hotspot__stage > img',
			)
		);

		$this->add_control(
			'overlay_heading',
			array(
				'label'     => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'overlay_mode',
			array(
				'label'   => esc_html__( 'Show Overlay', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'open',
				'options' => array(
					'none'   => esc_html__( 'Never', 'talindo-addons-for-elementor' ),
					'always' => esc_html__( 'Always', 'talindo-addons-for-elementor' ),
					'open'   => esc_html__( 'While a popover is open (dim image)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'overlay_bg',
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => '{{WRAPPER}} .xtra-hotspot__overlay',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => 'rgba(15, 23, 42, 0.45)' ),
				),
				'condition' => array( 'overlay_mode!' => 'none' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_marker(): void {
		$this->start_controls_section(
			'section_style_marker',
			array(
				'label' => esc_html__( 'Marker', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'marker_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px'  => array(
						'min' => 12,
						'max' => 120,
					),
					'em'  => array(
						'min'  => 0.8,
						'max'  => 8,
						'step' => 0.1,
					),
					'rem' => array(
						'min'  => 0.8,
						'max'  => 8,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'size' => 36,
					'unit' => 'px',
				),
				'tablet_default' => array(
					'size' => 32,
					'unit' => 'px',
				),
				'mobile_default' => array(
					'size' => 30,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'marker_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px'  => array(
						'min' => 6,
						'max' => 80,
					),
					'em'  => array(
						'min'  => 0.3,
						'max'  => 4,
						'step' => 0.05,
					),
					'rem' => array(
						'min'  => 0.3,
						'max'  => 4,
						'step' => 0.05,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__marker-icon' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'marker_typography',
				'label'          => esc_html__( 'Number / Text Typography', 'talindo-addons-for-elementor' ),
				'selector'       => '{{WRAPPER}} .xtra-hotspot__marker-text',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array(
						'default' => array(
							'unit' => 'px',
							'size' => 14,
						),
					),
					'font_weight' => array( 'default' => '700' ),
				),
			)
		);

		$this->start_controls_tabs( 'marker_tabs' );

		$this->start_controls_tab(
			'marker_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'marker_color',
			array(
				'label'     => esc_html__( 'Icon / Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-bg: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'marker_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'marker_color_hover',
			array(
				'label'     => esc_html__( 'Icon / Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__marker:hover, {{WRAPPER}} .xtra-hotspot__marker:focus-visible' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__marker:hover, {{WRAPPER}} .xtra-hotspot__marker:focus-visible' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__marker:hover, {{WRAPPER}} .xtra-hotspot__marker:focus-visible' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_scale_hover',
			array(
				'label'      => esc_html__( 'Scale', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.8,
						'max'  => 1.6,
						'step' => 0.05,
					),
				),
				'default'    => array( 'size' => 1.1 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-scale-hover: {{SIZE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'marker_tab_active',
			array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'marker_color_active',
			array(
				'label'     => esc_html__( 'Icon / Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__point.is-open .xtra-hotspot__marker' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_bg_active',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__point.is-open .xtra-hotspot__marker' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_border_color_active',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__point.is-open .xtra-hotspot__marker' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_rotate_active',
			array(
				'label'      => esc_html__( 'Rotate (deg)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'deg' ),
				'range'      => array(
					'deg' => array(
						'min' => 0,
						'max' => 180,
					),
				),
				'default'    => array(
					'size' => 45,
					'unit' => 'deg',
				),
				'description' => esc_html__( 'Handy for a plus icon that turns into a close (x) icon while open.', 'talindo-addons-for-elementor' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-rotate-open: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'marker_border',
				'selector'  => '{{WRAPPER}} .xtra-hotspot__marker',
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'marker_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__marker' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'marker_text_padding',
			array(
				'label'      => esc_html__( 'Text Marker Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__marker--text' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'marker_shadow',
				'selector' => '{{WRAPPER}} .xtra-hotspot__marker',
			)
		);

		$this->add_control(
			'marker_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.25,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__marker' => 'transition-duration: {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function style_pulse(): void {
		$this->start_controls_section(
			'section_style_pulse',
			array(
				'label' => esc_html__( 'Pulse Ring', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'pulse',
			array(
				'label'        => esc_html__( 'Pulse Animation', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Disabled automatically for visitors who prefer reduced motion (a soft static halo is shown instead).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'pulse_color',
			array(
				'label'     => esc_html__( 'Ring Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-pulse-color: {{VALUE}};',
				),
				'description' => esc_html__( 'Defaults to the marker color.', 'talindo-addons-for-elementor' ),
				'condition' => array( 'pulse' => 'yes' ),
			)
		);

		$this->add_control(
			'pulse_scale',
			array(
				'label'      => esc_html__( 'Ring Size (x marker)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 1.2,
						'max'  => 4,
						'step' => 0.1,
					),
				),
				'default'    => array( 'size' => 2.1 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-pulse-scale: {{SIZE}};',
				),
				'condition'  => array( 'pulse' => 'yes' ),
			)
		);

		$this->add_control(
			'pulse_opacity',
			array(
				'label'      => esc_html__( 'Ring Opacity', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'    => array( 'size' => 0.55 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-pulse-opacity: {{SIZE}};',
				),
				'condition'  => array( 'pulse' => 'yes' ),
			)
		);

		$this->add_control(
			'pulse_duration',
			array(
				'label'      => esc_html__( 'Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0.6,
						'max'  => 6,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'size' => 2,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot' => '--xtra-hs-pulse-duration: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'pulse' => 'yes' ),
			)
		);

		$this->add_control(
			'pulse_stop_open',
			array(
				'label'        => esc_html__( 'Stop While Open', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'pulse' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_popover(): void {
		$this->start_controls_section(
			'section_style_popover',
			array(
				'label' => esc_html__( 'Popover', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'popover_width',
			array(
				'label'          => esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px', 'em', 'rem', 'vw' ),
				'range'          => array(
					'px'  => array(
						'min' => 120,
						'max' => 700,
					),
					'em'  => array(
						'min' => 8,
						'max' => 40,
					),
					'rem' => array(
						'min' => 8,
						'max' => 40,
					),
					'vw'  => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'default'        => array(
					'size' => 280,
					'unit' => 'px',
				),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-hotspot__popover' => 'max-width: min({{SIZE}}{{UNIT}}, calc(100vw - 24px));',
				),
			)
		);

		$this->add_responsive_control(
			'popover_offset',
			array(
				'label'      => esc_html__( 'Distance from Marker', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'default'    => array(
					'size' => 14,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__popover' => '--xtra-hs-offset: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'popover_bg',
				'types'          => array( 'classic' ),
				'exclude'        => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'       => '{{WRAPPER}} .xtra-hotspot__popover',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#ffffff' ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'popover_border',
				'selector' => '{{WRAPPER}} .xtra-hotspot__popover',
			)
		);

		$this->add_responsive_control(
			'popover_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'default'    => array(
					'top'      => '12',
					'right'    => '12',
					'bottom'   => '12',
					'left'     => '12',
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__popover' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'           => 'popover_shadow',
				'selector'       => '{{WRAPPER}} .xtra-hotspot__popover',
				'fields_options' => array(
					'box_shadow_type' => array( 'default' => 'yes' ),
					'box_shadow'      => array(
						'default' => array(
							'horizontal' => 0,
							'vertical'   => 12,
							'blur'       => 32,
							'spread'     => -4,
							'color'      => 'rgba(15, 23, 42, 0.28)',
						),
					),
				),
			)
		);

		$this->add_responsive_control(
			'popover_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'default'    => array(
					'top'      => '16',
					'right'    => '18',
					'bottom'   => '16',
					'left'     => '18',
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__popover' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'popover_align',
			array(
				'label'     => esc_html__( 'Text Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors_dictionary' => array(
					'left'   => 'text-align: left; --xtra-hs-btn-align: flex-start;',
					'center' => 'text-align: center; --xtra-hs-btn-align: center;',
					'right'  => 'text-align: right; --xtra-hs-btn-align: flex-end;',
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__popover' => '{{VALUE}}',
				),
			)
		);

		$this->add_responsive_control(
			'popover_gap',
			array(
				'label'      => esc_html__( 'Content Spacing', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
					'em' => array(
						'min'  => 0,
						'max'  => 3,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'size' => 8,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__body' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'show_arrow',
			array(
				'label'        => esc_html__( 'Show Arrow', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'arrow_size',
			array(
				'label'      => esc_html__( 'Arrow Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 4,
						'max' => 24,
					),
				),
				'default'    => array(
					'size' => 12,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__popover' => '--xtra-hs-arrow: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'show_arrow' => 'yes' ),
			)
		);

		$this->add_control(
			'anim_duration',
			array(
				'label'      => esc_html__( 'Animation Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0.05,
						'max'  => 1.2,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.25,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__popover' => '--xtra-hs-anim: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'popover_animation!' => 'none' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function style_title(): void {
		$this->start_controls_section(
			'section_style_title',
			array(
				'label' => esc_html__( 'Popover Title', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'title_typography',
				'selector'       => '{{WRAPPER}} .xtra-hotspot__title',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array(
						'default' => array(
							'unit' => 'px',
							'size' => 17,
						),
					),
					'font_weight' => array( 'default' => '700' ),
					'line_height' => array(
						'default' => array(
							'unit' => 'em',
							'size' => 1.3,
						),
					),
				),
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#0f172a',
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_text(): void {
		$this->start_controls_section(
			'section_style_text',
			array(
				'label' => esc_html__( 'Popover Text', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'text_typography',
				'selector'       => '{{WRAPPER}} .xtra-hotspot__text',
				'fields_options' => array(
					'typography' => array( 'default' => 'custom' ),
					'font_size'  => array(
						'default' => array(
							'unit' => 'px',
							'size' => 14,
						),
					),
					'line_height' => array(
						'default' => array(
							'unit' => 'em',
							'size' => 1.55,
						),
					),
				),
			)
		);

		$this->add_control(
			'text_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#475569',
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__text' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'text_link_color',
			array(
				'label'     => esc_html__( 'Link Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__text a' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_popover_image(): void {
		$this->start_controls_section(
			'section_style_popover_image',
			array(
				'label' => esc_html__( 'Popover Image', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'pop_image_height',
			array(
				'label'      => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 40,
						'max' => 400,
					),
					'em' => array(
						'min'  => 3,
						'max'  => 25,
						'step' => 0.5,
					),
				),
				'default'    => array(
					'size' => 140,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__pop-img' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'pop_image_fit',
			array(
				'label'     => esc_html__( 'Object Fit', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'   => esc_html__( 'Cover', 'talindo-addons-for-elementor' ),
					'contain' => esc_html__( 'Contain', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__pop-img' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'pop_image_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'default'    => array(
					'top'      => '8',
					'right'    => '8',
					'bottom'   => '8',
					'left'     => '8',
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__pop-img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_button(): void {
		$this->start_controls_section(
			'section_style_button',
			array(
				'label' => esc_html__( 'Popover Button', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'btn_typography',
				'selector'       => '{{WRAPPER}} .xtra-hotspot__btn',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array(
						'default' => array(
							'unit' => 'px',
							'size' => 13,
						),
					),
					'font_weight' => array( 'default' => '600' ),
				),
			)
		);

		$this->start_controls_tabs( 'btn_tabs' );

		$this->start_controls_tab(
			'btn_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__btn' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__btn' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'btn_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__btn:hover, {{WRAPPER}} .xtra-hotspot__btn:focus-visible' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__btn:hover, {{WRAPPER}} .xtra-hotspot__btn:focus-visible' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-hotspot__btn:hover, {{WRAPPER}} .xtra-hotspot__btn:focus-visible' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'btn_border',
				'selector'  => '{{WRAPPER}} .xtra-hotspot__btn',
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'btn_shadow',
				'selector' => '{{WRAPPER}} .xtra-hotspot__btn',
			)
		);

		$this->add_control(
			'btn_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.2,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-hotspot__btn' => 'transition-duration: {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * Render
	 * ------------------------------------------------------------------- */

	/**
	 * Print the marker content (icon / number / text) and return nothing.
	 *
	 * @param string $type     Marker type: dot|icon|number|text.
	 * @param array  $item     Repeater item.
	 * @param array  $settings Widget settings.
	 * @param int    $number   1-based hotspot number.
	 */
	private function render_marker_inner( string $type, array $item, array $settings, int $number ): void {
		if ( 'icon' === $type ) {
			$icon = ( ! empty( $item['hs_icon']['value'] ) ) ? $item['hs_icon'] : ( isset( $settings['marker_default_icon'] ) ? $settings['marker_default_icon'] : array() );

			echo '<span class="xtra-hotspot__marker-icon" aria-hidden="true">';
			if ( ! empty( $icon['value'] ) ) {
				Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
			}
			echo '</span>';
		} elseif ( 'number' === $type ) {
			$text = ( isset( $item['hs_text'] ) && '' !== trim( (string) $item['hs_text'] ) ) ? $item['hs_text'] : (string) $number;
			echo '<span class="xtra-hotspot__marker-text">' . esc_html( $text ) . '</span>';
		} elseif ( 'text' === $type ) {
			echo '<span class="xtra-hotspot__marker-text">' . esc_html( isset( $item['hs_text'] ) ? $item['hs_text'] : '' ) . '</span>';
		}
	}

	/**
	 * Print one hotspot (marker + popover).
	 *
	 * @param array $item     Repeater item.
	 * @param int   $index    0-based index.
	 * @param array $settings Widget settings.
	 */
	private function render_hotspot( array $item, int $index, array $settings ): void {
		$number = $index + 1;
		// Items created through the API / defaults may have no _id: never emit the bare "elementor-repeater-item-" token.
		$id     = ! empty( $item['_id'] ) ? sanitize_html_class( $item['_id'] ) : 'i' . $index;
		$action = ( isset( $item['hs_action'] ) && 'link' === $item['hs_action'] ) ? 'link' : 'popover';

		$default_type = in_array( $settings['marker_default_type'], array( 'dot', 'icon', 'number', 'text' ), true ) ? $settings['marker_default_type'] : 'icon';
		$type         = isset( $item['hs_marker_type'] ) ? $item['hs_marker_type'] : 'default';
		$type         = in_array( $type, array( 'dot', 'icon', 'number', 'text' ), true ) ? $type : $default_type;

		$placement = isset( $item['hs_placement'] ) ? $item['hs_placement'] : 'default';
		$placement = in_array( $placement, array( 'auto', 'top', 'bottom', 'left', 'right' ), true ) ? $placement : '';

		$label = isset( $item['hs_label'] ) ? trim( (string) $item['hs_label'] ) : '';
		if ( '' === $label && ! empty( $item['pop_title'] ) ) {
			$label = trim( (string) $item['pop_title'] );
		}

		$visible_text = '';
		if ( 'number' === $type ) {
			$visible_text = ( isset( $item['hs_text'] ) && '' !== trim( (string) $item['hs_text'] ) ) ? trim( (string) $item['hs_text'] ) : (string) $number;
		} elseif ( 'text' === $type ) {
			$visible_text = isset( $item['hs_text'] ) ? trim( (string) $item['hs_text'] ) : '';
		}

		// Accessible name. Visible text must be part of the name (WCAG 2.5.3 Label in Name).
		if ( '' !== $visible_text ) {
			$aria_label = ( '' !== $label ) ? $visible_text . ': ' . $label : '';
		} else {
			/* translators: %d: hotspot number */
			$aria_label = ( '' !== $label ) ? $label : sprintf( __( 'Hotspot %d', 'talindo-addons-for-elementor' ), $number );
		}

		$pop_id = 'xtra-hs-' . $this->get_id() . '-' . $index;

		$point_key  = 'point_' . $index;
		$marker_key = 'marker_' . $index;
		$pop_key    = 'pop_' . $index;

		$always = ( 'popover' === $action && isset( $item['hs_always'] ) && 'yes' === $item['hs_always'] );

		$point_classes = array(
			'xtra-hotspot__point',
			'xtra-hotspot__point--' . $type,
			'elementor-repeater-item-' . $id,
		);

		// Fallback position (desktop value) as inline variables: the responsive controls write --xtra-hs-x / --xtra-hs-y into the
		// stylesheet, which wins; this keeps the marker in place when that stylesheet has no rule for the item (e.g. API-built pages).
		$fx = isset( $item['pos_x']['size'] ) ? max( 0, min( 100, (float) $item['pos_x']['size'] ) ) : 50;
		$fy = isset( $item['pos_y']['size'] ) ? max( 0, min( 100, (float) $item['pos_y']['size'] ) ) : 50;

		$this->add_render_attribute( $point_key, 'class', $point_classes );
		$this->add_render_attribute( $point_key, 'data-index', (string) $index );
		$this->add_render_attribute( $point_key, 'style', '--xtra-hs-fx:' . $fx . '%;--xtra-hs-fy:' . $fy . '%;' );

		if ( $always ) {
			$this->add_render_attribute( $point_key, 'data-always', '1' );
		}

		if ( '' !== $placement ) {
			$this->add_render_attribute( $point_key, 'data-placement', $placement );
		}

		$this->add_render_attribute(
			$marker_key,
			array(
				'class' => array( 'xtra-hotspot__marker', 'xtra-hotspot__marker--' . $type, 'xtra-focusable' ),
			)
		);

		if ( '' !== $aria_label ) {
			$this->add_render_attribute( $marker_key, 'aria-label', $aria_label );
		}

		// Popover content.
		$title    = ( 'popover' === $action && isset( $item['pop_title'] ) ) ? trim( (string) $item['pop_title'] ) : '';
		$text     = ( 'popover' === $action && isset( $item['pop_text'] ) ) ? (string) $item['pop_text'] : '';
		$btn_text = ( 'popover' === $action && isset( $item['pop_btn_text'] ) ) ? trim( (string) $item['pop_btn_text'] ) : '';
		$btn_link = ( 'popover' === $action && ! empty( $item['pop_btn_link']['url'] ) ) ? $item['pop_btn_link'] : array();
		$has_btn  = ( '' !== $btn_text && ! empty( $btn_link ) );
		$img_url  = '';
		$img_alt  = '';

		if ( 'popover' === $action && ! empty( $item['pop_image'] ) ) {
			$img_id = isset( $item['pop_image']['id'] ) ? (int) $item['pop_image']['id'] : 0;

			if ( $img_id ) {
				$img_url = (string) wp_get_attachment_image_url( $img_id, 'medium_large' );
			}

			if ( '' === $img_url && ! empty( $item['pop_image']['url'] ) ) {
				$img_url = $item['pop_image']['url'];
			}

			$img_alt = Control_Media::get_image_alt( $item['pop_image'] );
		}

		$has_content = ( '' !== $title || '' !== trim( wp_strip_all_tags( $text ) ) || '' !== $img_url || $has_btn );

		if ( 'link' === $action ) {
			$link = ( ! empty( $item['hs_link']['url'] ) ) ? $item['hs_link'] : array();

			if ( $link ) {
				$this->add_link_attributes( $marker_key, $link );
			}
			?>
			<div <?php $this->print_render_attribute_string( $point_key ); ?>>
				<span class="xtra-hotspot__pulse" aria-hidden="true"></span>
				<<?php echo $link ? 'a' : 'span'; ?> <?php $this->print_render_attribute_string( $marker_key ); ?>>
					<?php $this->render_marker_inner( $type, $item, $settings, $number ); ?>
				</<?php echo $link ? 'a' : 'span'; ?>>
			</div>
			<?php
			return;
		}

		// Popover hotspot.
		$this->add_render_attribute( $marker_key, 'type', 'button' );

		if ( $has_content ) {
			$this->add_render_attribute(
				$marker_key,
				array(
					'aria-expanded' => $always ? 'true' : 'false',
					'aria-controls' => $pop_id,
				)
			);

			$is_tooltip = ( 'hover' === $settings['trigger'] && ! $has_btn );

			$this->add_render_attribute(
				$pop_key,
				array(
					'class' => 'xtra-hotspot__popover',
					'id'    => $pop_id,
					'role'  => $is_tooltip ? 'tooltip' : 'dialog',
				)
			);

			if ( $is_tooltip ) {
				$this->add_render_attribute( $marker_key, 'aria-describedby', $pop_id );
			} else {
				$this->add_render_attribute( $marker_key, 'aria-haspopup', 'dialog' );

				if ( '' !== $title ) {
					$this->add_render_attribute( $pop_key, 'aria-labelledby', $pop_id . '-title' );
				} elseif ( '' !== $aria_label ) {
					$this->add_render_attribute( $pop_key, 'aria-label', $aria_label );
				}

				$this->add_render_attribute( $pop_key, 'tabindex', '-1' );
			}

			if ( $has_btn ) {
				$this->add_link_attributes( 'btn_' . $index, $btn_link );
				$this->add_render_attribute( 'btn_' . $index, 'class', array( 'xtra-hotspot__btn', 'xtra-focusable' ) );
			}
		}
		?>
		<div <?php $this->print_render_attribute_string( $point_key ); ?>>
			<span class="xtra-hotspot__pulse" aria-hidden="true"></span>
			<button <?php $this->print_render_attribute_string( $marker_key ); ?>>
				<?php $this->render_marker_inner( $type, $item, $settings, $number ); ?>
			</button>
			<?php if ( $has_content ) : ?>
				<div <?php $this->print_render_attribute_string( $pop_key ); ?>>
					<span class="xtra-hotspot__arrow" aria-hidden="true"></span>
					<div class="xtra-hotspot__body">
						<?php if ( '' !== $img_url ) : ?>
							<img class="xtra-hotspot__pop-img" src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $img_alt ); ?>" loading="lazy" decoding="async">
						<?php endif; ?>
						<?php if ( '' !== $title ) : ?>
							<div class="xtra-hotspot__title" id="<?php echo esc_attr( $pop_id . '-title' ); ?>"><?php echo esc_html( $title ); ?></div>
						<?php endif; ?>
						<?php if ( '' !== trim( wp_strip_all_tags( $text ) ) ) : ?>
							<div class="xtra-hotspot__text"><?php echo wp_kses_post( $this->parse_text_editor( $text ) ); ?></div>
						<?php endif; ?>
						<?php if ( $has_btn ) : ?>
							<a <?php $this->print_render_attribute_string( 'btn_' . $index ); ?>><?php echo esc_html( $btn_text ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$items    = ( ! empty( $settings['hotspots'] ) && is_array( $settings['hotspots'] ) ) ? array_values( $settings['hotspots'] ) : array();

		$trigger    = ( 'click' === $settings['trigger'] ) ? 'click' : 'hover';
		$placement  = in_array( $settings['placement'], array( 'top', 'bottom', 'left', 'right', 'auto' ), true ) ? $settings['placement'] : 'top';
		$boundary   = ( 'viewport' === $settings['boundary'] ) ? 'viewport' : 'image';
		$animation  = in_array( $settings['popover_animation'], array( 'fade', 'scale', 'slide', 'pop', 'none' ), true ) ? $settings['popover_animation'] : 'scale';
		$overlay    = in_array( $settings['overlay_mode'], array( 'none', 'always', 'open' ), true ) ? $settings['overlay_mode'] : 'open';
		$is_edit    = \Elementor\Plugin::$instance->editor->is_edit_mode();

		$classes = array(
			'xtra-hotspot',
			'xtra-hotspot--anim-' . $animation,
			'xtra-hotspot--overlay-' . $overlay,
		);

		if ( 'yes' === $settings['pulse'] ) {
			$classes[] = 'xtra-hotspot--pulse';
		}

		if ( 'yes' === $settings['pulse_stop_open'] ) {
			$classes[] = 'xtra-hotspot--pulse-stop-open';
		}

		if ( 'yes' === $settings['show_arrow'] ) {
			$classes[] = 'xtra-hotspot--arrow';
		}

		$this->add_render_attribute(
			'root',
			array(
				'class'              => $classes,
				'role'               => 'group',
				'data-trigger'       => $trigger,
				'data-placement'     => $placement,
				'data-boundary'      => $boundary,
				'data-single'        => ( 'yes' === $settings['single_open'] ) ? '1' : '0',
				'data-outside'       => ( 'yes' === $settings['close_outside'] ) ? '1' : '0',
				'data-always-mobile' => ( 'yes' === $settings['always_mobile'] ) ? '1' : '0',
			)
		);

		if ( $is_edit && 'yes' === $settings['editor_click_place'] ) {
			$this->add_render_attribute( 'root', 'data-editor-place', '1' );
		}

		if ( ! empty( $settings['aria_label'] ) ) {
			$this->add_render_attribute( 'root', 'aria-label', $settings['aria_label'] );
		}
		?>
		<div <?php $this->print_render_attribute_string( 'root' ); ?>>
			<div class="xtra-hotspot__stage">
				<?php
				if ( ! empty( $settings['image']['url'] ) || ! empty( $settings['image']['id'] ) ) {
					echo Group_Control_Image_Size::get_attachment_image_html( $settings, 'image', 'image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>
				<?php if ( 'none' !== $overlay ) : ?>
					<span class="xtra-hotspot__overlay" aria-hidden="true"></span>
				<?php endif; ?>
				<?php
				foreach ( $items as $index => $item ) {
					$this->render_hotspot( $item, (int) $index, $settings );
				}
				?>
			</div>
		</div>
		<?php
	}
}
