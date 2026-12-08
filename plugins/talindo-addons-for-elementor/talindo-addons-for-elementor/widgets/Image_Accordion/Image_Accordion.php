<?php
namespace Xtra\Addons\Widgets;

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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image Accordion — expanding image panels (horizontal / vertical) with hover, click or both triggers,
 * autoplay, Ken Burns zoom, animated content reveal and a keyboard / screen-reader friendly structure.
 */
class Image_Accordion extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-image-accordion';
	}

	public function get_title(): string {
		return esc_html__( 'Image Accordion', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-accordion';
	}

	public function get_categories(): array {
		return array( 'xtra-creative' );
	}

	public function get_keywords(): array {
		return array( 'image', 'accordion', 'expand', 'panel', 'gallery', 'slider', 'hover', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/image-accordion/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-image-accordion' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-image-accordion', 'xtra-base' );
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

	/**
	 * Default demo items (placeholder images only — never external URLs).
	 */
	private function get_default_items(): array {
		$placeholder = array( 'url' => Utils::get_placeholder_image_src() );

		return array(
			array(
				'image'         => $placeholder,
				'tag'           => esc_html__( 'Featured', 'talindo-addons-for-elementor' ),
				'title'         => esc_html__( 'Discover the Mountains', 'talindo-addons-for-elementor' ),
				'description'   => esc_html__( 'Breathtaking trails, crisp air and unforgettable sunrises above the clouds.', 'talindo-addons-for-elementor' ),
				'button_text'   => esc_html__( 'Explore', 'talindo-addons-for-elementor' ),
				'overlay_color' => '#1e1b4b',
			),
			array(
				'image'         => $placeholder,
				'tag'           => esc_html__( 'Popular', 'talindo-addons-for-elementor' ),
				'title'         => esc_html__( 'Ocean Escapes', 'talindo-addons-for-elementor' ),
				'description'   => esc_html__( 'Turquoise water, quiet bays and slow days by the sea.', 'talindo-addons-for-elementor' ),
				'button_text'   => esc_html__( 'Explore', 'talindo-addons-for-elementor' ),
				'overlay_color' => '#0c4a6e',
			),
			array(
				'image'         => $placeholder,
				'tag'           => esc_html__( 'New', 'talindo-addons-for-elementor' ),
				'title'         => esc_html__( 'Forest Retreats', 'talindo-addons-for-elementor' ),
				'description'   => esc_html__( 'Disconnect in the green. Cabins, campfires and starry nights.', 'talindo-addons-for-elementor' ),
				'button_text'   => esc_html__( 'Explore', 'talindo-addons-for-elementor' ),
				'overlay_color' => '#064e3b',
			),
			array(
				'image'         => $placeholder,
				'tag'           => esc_html__( 'Trending', 'talindo-addons-for-elementor' ),
				'title'         => esc_html__( 'City Lights', 'talindo-addons-for-elementor' ),
				'description'   => esc_html__( 'Food, culture and rooftop views in the cities that never sleep.', 'talindo-addons-for-elementor' ),
				'button_text'   => esc_html__( 'Explore', 'talindo-addons-for-elementor' ),
				'overlay_color' => '#4a044e',
			),
			array(
				'image'         => $placeholder,
				'tag'           => esc_html__( 'Classic', 'talindo-addons-for-elementor' ),
				'title'         => esc_html__( 'Desert Roads', 'talindo-addons-for-elementor' ),
				'description'   => esc_html__( 'Golden dunes and endless horizons made for the open road.', 'talindo-addons-for-elementor' ),
				'button_text'   => esc_html__( 'Explore', 'talindo-addons-for-elementor' ),
				'overlay_color' => '#7c2d12',
			),
		);
	}

	private function register_content_controls(): void {

		// ---- Items --------------------------------------------------------
		$this->start_controls_section(
			'section_items',
			array(
				'label' => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array( 'url' => Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Item title', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'rows'    => 3,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'tag',
			array(
				'label'       => esc_html__( 'Tag / Badge', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label'       => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::ICONS,
				'skin'        => 'inline',
				'label_block' => false,
				'description' => esc_html__( 'Optional. Shown on collapsed panels (icon mode) and above the title when expanded.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'button_text',
			array(
				'label'       => esc_html__( 'Button Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'separator'   => 'before',
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Button Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => 'https://example.com',
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'overlay_color',
			array(
				'label'       => esc_html__( 'Overlay Color', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'separator'   => 'before',
				'description' => esc_html__( 'Overrides the global overlay color for this panel.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Panels', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => $this->get_default_items(),
				'title_field' => '{{ title }}',
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'    => 'thumbnail',
				'default' => 'large',
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'   => esc_html__( 'Title HTML Tag', 'talindo-addons-for-elementor' ),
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

		$this->add_control(
			'aria_label',
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Image accordion', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Announced by screen readers for the whole group of panels.', 'talindo-addons-for-elementor' ),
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
			'orientation',
			array(
				'label'   => esc_html__( 'Orientation', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'horizontal',
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal (panels side by side)', 'talindo-addons-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical (panels stacked)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'height',
			array(
				'label'      => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh', 'em', 'rem' ),
				'range'      => array(
					'px'  => array( 'min' => 150, 'max' => 1000 ),
					'vh'  => array( 'min' => 20, 'max' => 100 ),
					'em'  => array( 'min' => 10, 'max' => 60 ),
					'rem' => array( 'min' => 10, 'max' => 60 ),
				),
				'default'       => array( 'size' => 480, 'unit' => 'px' ),
				'tablet_default' => array( 'size' => 420, 'unit' => 'px' ),
				'mobile_default' => array( 'size' => 380, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'expanded_grow',
			array(
				'label'       => esc_html__( 'Expanded Panel Size', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 1, 'max' => 12, 'step' => 0.5 ) ),
				'default'     => array( 'size' => 5, 'unit' => 'px' ),
				'description' => esc_html__( 'Relative size (flex-grow) of the open panel compared with the closed ones. 5 = five times larger.', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-grow-open: {{SIZE}};',
				),
			)
		);

		$this->add_responsive_control(
			'collapsed_grow',
			array(
				'label'       => esc_html__( 'Collapsed Panel Size', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 0.2, 'max' => 4, 'step' => 0.1 ) ),
				'default'     => array( 'size' => 1, 'unit' => 'px' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-grow-closed: {{SIZE}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_valign',
			array(
				'label'     => esc_html__( 'Content Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'center' => array(
						'title' => esc_html__( 'Middle', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'end'    => array(
						'title' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'default'   => 'end',
				'toggle'    => false,
				'separator' => 'before',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__content' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_halign',
			array(
				'label'     => esc_html__( 'Content Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end'    => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'start',
				'toggle'    => false,
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__content' => 'align-items: {{VALUE}};',
					'{{WRAPPER}} .xtra-image-accordion__inner'   => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Behavior -----------------------------------------------------
		$this->start_controls_section(
			'section_behavior',
			array(
				'label' => esc_html__( 'Behavior', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'       => esc_html__( 'Expand Trigger', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'hover',
				'options'     => array(
					'hover' => esc_html__( 'Hover (and focus)', 'talindo-addons-for-elementor' ),
					'click' => esc_html__( 'Click / tap', 'talindo-addons-for-elementor' ),
					'both'  => esc_html__( 'Hover and click', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Touch devices always open a panel on tap. Keyboard users can always use Enter or Space.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'active_item',
			array(
				'label'       => esc_html__( 'Active Panel on Load', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 1,
				'min'         => 0,
				'step'        => 1,
				'description' => esc_html__( 'Position of the panel that is open by default (1 = first). Use 0 for none.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'collapsible',
			array(
				'label'        => esc_html__( 'Click Active Panel to Close', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'trigger!' => 'hover' ),
			)
		);

		$this->add_control(
			'reset_on_leave',
			array(
				'label'        => esc_html__( 'Reset When Pointer Leaves', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Go back to the default active panel when the mouse leaves the accordion.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'trigger!' => 'click' ),
			)
		);

		$this->add_control(
			'mobile_behavior',
			array(
				'label'     => esc_html__( 'Small Screens', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'keep',
				'options'   => array(
					'keep'  => esc_html__( 'Keep the accordion layout', 'talindo-addons-for-elementor' ),
					'stack' => esc_html__( 'Stack vertically (tap to expand)', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'stack_at',
			array(
				'label'     => esc_html__( 'Stack At', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'mobile',
				'options'   => array(
					'mobile' => esc_html__( 'Mobile and below', 'talindo-addons-for-elementor' ),
					'tablet' => esc_html__( 'Tablet and below', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'mobile_behavior' => 'stack' ),
			)
		);

		$this->add_control(
			'stack_collapsed_height',
			array(
				'label'      => esc_html__( 'Stacked Closed Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 40, 'max' => 300 ),
					'vh' => array( 'min' => 5, 'max' => 40 ),
				),
				'default'    => array( 'size' => 84, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-stack-closed: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'mobile_behavior' => 'stack' ),
			)
		);

		$this->add_control(
			'stack_expanded_height',
			array(
				'label'      => esc_html__( 'Stacked Open Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 150, 'max' => 800 ),
					'vh' => array( 'min' => 20, 'max' => 100 ),
				),
				'default'    => array( 'size' => 360, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-stack-open: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'mobile_behavior' => 'stack' ),
			)
		);

		$this->end_controls_section();

		// ---- Collapsed ----------------------------------------------------
		$this->start_controls_section(
			'section_collapsed',
			array(
				'label' => esc_html__( 'Collapsed Panels', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'collapsed_display',
			array(
				'label'       => esc_html__( 'Show on Closed Panels', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'title-rotated',
				'options'     => array(
					'title-rotated' => esc_html__( 'Rotated title (vertical text)', 'talindo-addons-for-elementor' ),
					'title'         => esc_html__( 'Title (horizontal)', 'talindo-addons-for-elementor' ),
					'icon'          => esc_html__( 'Icon only', 'talindo-addons-for-elementor' ),
					'number'        => esc_html__( 'Number only', 'talindo-addons-for-elementor' ),
					'none'          => esc_html__( 'Nothing', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Rotated text turns horizontal automatically in vertical orientation and in the stacked mobile layout. A panel without an icon falls back to its number.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'collapsed_show_number',
			array(
				'label'        => esc_html__( 'Show Number', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'collapsed_display' => array( 'title-rotated', 'title' ) ),
			)
		);

		$this->add_control(
			'collapsed_show_icon',
			array(
				'label'        => esc_html__( 'Show Icon', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'collapsed_display' => array( 'title-rotated', 'title' ) ),
			)
		);

		$this->add_control(
			'collapsed_flip',
			array(
				'label'        => esc_html__( 'Read Bottom to Top', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'collapsed_display' => 'title-rotated' ),
			)
		);

		$this->add_responsive_control(
			'collapsed_align',
			array(
				'label'     => esc_html__( 'Label Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'end'    => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'default'   => 'center',
				'toggle'    => false,
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__collapsed' => 'justify-content: {{VALUE}};',
				),
				'condition' => array( 'collapsed_display!' => 'none' ),
			)
		);

		$this->end_controls_section();

		// ---- Content ------------------------------------------------------
		$this->start_controls_section(
			'section_content_options',
			array(
				'label' => esc_html__( 'Panel Content', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$toggles = array(
			'show_icon'        => array( esc_html__( 'Show Icon', 'talindo-addons-for-elementor' ), 'yes' ),
			'show_tag'         => array( esc_html__( 'Show Tag', 'talindo-addons-for-elementor' ), 'yes' ),
			'show_title'       => array( esc_html__( 'Show Title', 'talindo-addons-for-elementor' ), 'yes' ),
			'show_description' => array( esc_html__( 'Show Description', 'talindo-addons-for-elementor' ), 'yes' ),
			'show_button'      => array( esc_html__( 'Show Button', 'talindo-addons-for-elementor' ), 'yes' ),
		);
		foreach ( $toggles as $id => $def ) {
			$this->add_control(
				$id,
				array(
					'label'        => $def[0],
					'type'         => Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => $def[1],
				)
			);
		}

		$this->add_control(
			'button_icon',
			array(
				'label'     => esc_html__( 'Button Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'skin'      => 'inline',
				'default'   => array(
					'value'   => 'fas fa-arrow-right',
					'library' => 'fa-solid',
				),
				'condition' => array( 'show_button' => 'yes' ),
			)
		);

		$this->add_control(
			'xtra_reveal',
			array(
				'label'     => esc_html__( 'Reveal Animation', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'fade-up',
				'options'   => array(
					'fade-up' => esc_html__( 'Fade up', 'talindo-addons-for-elementor' ),
					'fade'    => esc_html__( 'Fade', 'talindo-addons-for-elementor' ),
					'slide'   => esc_html__( 'Slide in from the side', 'talindo-addons-for-elementor' ),
					'zoom'    => esc_html__( 'Zoom in', 'talindo-addons-for-elementor' ),
					'none'    => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'xtra_reveal_delay',
			array(
				'label'      => esc_html__( 'Reveal Delay (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 1500, 'step' => 50 ) ),
				'default'    => array( 'size' => 250, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-reveal-delay: {{SIZE}}ms;',
				),
				'condition'  => array( 'xtra_reveal!' => 'none' ),
			)
		);

		$this->add_control(
			'xtra_reveal_duration',
			array(
				'label'      => esc_html__( 'Reveal Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 2000, 'step' => 50 ) ),
				'default'    => array( 'size' => 500, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-reveal-dur: {{SIZE}}ms;',
				),
				'condition'  => array( 'xtra_reveal!' => 'none' ),
			)
		);

		$this->add_control(
			'xtra_reveal_stagger',
			array(
				'label'        => esc_html__( 'Stagger Elements', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'xtra_reveal!' => 'none' ),
			)
		);

		$this->end_controls_section();

		// ---- Autoplay -----------------------------------------------------
		$this->start_controls_section(
			'section_autoplay',
			array(
				'label' => esc_html__( 'Autoplay', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'autoplay',
			array(
				'label'        => esc_html__( 'Autoplay', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Cycles through the panels. Stops automatically for visitors who prefer reduced motion and is paused in the editor.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'autoplay_delay',
			array(
				'label'      => esc_html__( 'Time per Panel (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1500, 'max' => 15000, 'step' => 250 ) ),
				'default'    => array( 'size' => 5000, 'unit' => 'px' ),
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
			'stop_on_interaction',
			array(
				'label'        => esc_html__( 'Stop After a Click or Key Press', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'show_pause_button',
			array(
				'label'        => esc_html__( 'Show Pause Button', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Recommended: lets visitors stop moving content (WCAG 2.2.2).', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'show_progress',
			array(
				'label'        => esc_html__( 'Show Progress Bar', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'autoplay' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Style controls
	// -------------------------------------------------------------------------

	/**
	 * Heading + typography + colour (+ optional hover colour) for one text element.
	 */
	private function add_text_style( string $id, string $label, string $selector, array $args = array() ): void {
		$args = wp_parse_args(
			$args,
			array(
				'color'   => '',
				'heading' => true,
			)
		);

		if ( $args['heading'] ) {
			$this->add_control(
				$id . '_heading',
				array(
					'label'     => $label,
					'type'      => Controls_Manager::HEADING,
					'separator' => 'before',
				)
			);
		}

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $id . '_typography',
				'selector' => $selector,
			)
		);

		$color = array(
			'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( $selector => 'color: {{VALUE}};' ),
		);
		if ( '' !== $args['color'] ) {
			$color['default'] = $args['color'];
		}
		$this->add_control( $id . '_color', $color );
	}

	private function register_style_controls(): void {

		// ---- Panels -------------------------------------------------------
		$this->start_controls_section(
			'section_style_items',
			array(
				'label' => esc_html__( 'Panels', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'item_gap',
			array(
				'label'      => esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'default'    => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'default'    => array(
					'top'      => 18,
					'right'    => 18,
					'bottom'   => 18,
					'left'     => 18,
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'item_bg',
				'label'     => esc_html__( 'Panel Background (behind image)', 'talindo-addons-for-elementor' ),
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => '{{WRAPPER}} .xtra-image-accordion__item',
				'separator' => 'before',
			)
		);

		$this->start_controls_tabs( 'item_state_tabs' );

		foreach (
			array(
				'normal' => array( esc_html__( 'Normal', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-image-accordion__item' ),
				'hover'  => array( esc_html__( 'Hover', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-image-accordion__item:hover' ),
				'active' => array( esc_html__( 'Active', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-image-accordion__item.is-active' ),
			) as $state => $def
		) {
			$this->start_controls_tab( 'item_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_group_control(
				Group_Control_Border::get_type(),
				array(
					'name'     => 'item_border_' . $state,
					'selector' => $def[1],
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'item_shadow_' . $state,
					'selector' => $def[1],
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_control(
			'transition_heading',
			array(
				'label'     => esc_html__( 'Transitions', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'transition_duration',
			array(
				'label'      => esc_html__( 'Expand Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 2, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.7, 'unit' => 's' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-dur: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'transition_easing',
			array(
				'label'     => esc_html__( 'Easing', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'smooth',
				'options'   => array(
					'smooth'  => esc_html__( 'Smooth (ease out)', 'talindo-addons-for-elementor' ),
					'ease'    => esc_html__( 'Ease', 'talindo-addons-for-elementor' ),
					'inout'   => esc_html__( 'Ease in-out', 'talindo-addons-for-elementor' ),
					'linear'  => esc_html__( 'Linear', 'talindo-addons-for-elementor' ),
					'bounce'  => esc_html__( 'Slight bounce', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'smooth' => 'cubic-bezier(0.22, 1, 0.36, 1)',
					'ease'   => 'ease',
					'inout'  => 'cubic-bezier(0.65, 0, 0.35, 1)',
					'linear' => 'linear',
					'bounce' => 'cubic-bezier(0.34, 1.3, 0.64, 1)',
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-ease: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'focus_color',
			array(
				'label'     => esc_html__( 'Keyboard Focus Ring', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'separator' => 'before',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-focus: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Image --------------------------------------------------------
		$this->start_controls_section(
			'section_style_image',
			array(
				'label' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'image_fit',
			array(
				'label'     => esc_html__( 'Fit', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'      => esc_html__( 'Cover', 'talindo-addons-for-elementor' ),
					'contain'    => esc_html__( 'Contain', 'talindo-addons-for-elementor' ),
					'fill'       => esc_html__( 'Fill', 'talindo-addons-for-elementor' ),
					'scale-down' => esc_html__( 'Scale down', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__img' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_position',
			array(
				'label'     => esc_html__( 'Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'center center',
				'options'   => array(
					'center center' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
					'center top'    => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'center bottom' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'left center'   => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right center'  => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'left top'      => esc_html__( 'Top left', 'talindo-addons-for-elementor' ),
					'right top'     => esc_html__( 'Top right', 'talindo-addons-for-elementor' ),
					'left bottom'   => esc_html__( 'Bottom left', 'talindo-addons-for-elementor' ),
					'right bottom'  => esc_html__( 'Bottom right', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__img' => 'object-position: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'kenburns',
			array(
				'label'        => esc_html__( 'Ken Burns Zoom on Active', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'A slow, subtle zoom on the open panel. Disabled for visitors who prefer reduced motion.', 'talindo-addons-for-elementor' ),
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'kenburns_scale',
			array(
				'label'      => esc_html__( 'Zoom Amount', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1.01, 'max' => 1.5, 'step' => 0.01 ) ),
				'default'    => array( 'size' => 1.1, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-kb-scale: {{SIZE}};',
				),
				'condition'  => array( 'kenburns' => 'yes' ),
			)
		);

		$this->add_control(
			'kenburns_duration',
			array(
				'label'      => esc_html__( 'Zoom Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 1, 'max' => 20, 'step' => 0.5 ) ),
				'default'    => array( 'size' => 8, 'unit' => 's' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-kb-dur: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'kenburns' => 'yes' ),
			)
		);

		$this->add_control(
			'kenburns_origin',
			array(
				'label'     => esc_html__( 'Zoom Origin', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'center center',
				'options'   => array(
					'center center' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
					'center top'    => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'center bottom' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'left center'   => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right center'  => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-kb-origin: {{VALUE}};',
				),
				'condition' => array( 'kenburns' => 'yes' ),
			)
		);

		$this->add_control(
			'image_filter_heading',
			array(
				'label'     => esc_html__( 'Image Filters', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->start_controls_tabs( 'image_filter_tabs' );

		foreach (
			array(
				'normal' => array( esc_html__( 'Closed', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-image-accordion__img' ),
				'hover'  => array( esc_html__( 'Hover', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-image-accordion__item:hover .xtra-image-accordion__img' ),
				'active' => array( esc_html__( 'Active', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-image-accordion__item.is-active .xtra-image-accordion__img' ),
			) as $state => $def
		) {
			$this->start_controls_tab( 'image_filter_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_group_control(
				Group_Control_Css_Filter::get_type(),
				array(
					'name'     => 'image_filter_' . $state,
					'selector' => $def[1],
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->end_controls_section();

		// ---- Overlay ------------------------------------------------------
		$this->start_controls_section(
			'section_style_overlay',
			array(
				'label' => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'overlay_type',
			array(
				'label'   => esc_html__( 'Type', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'fade',
				'options' => array(
					'fade'   => esc_html__( 'Fade from bottom (gradient)', 'talindo-addons-for-elementor' ),
					'top'    => esc_html__( 'Fade from top (gradient)', 'talindo-addons-for-elementor' ),
					'solid'  => esc_html__( 'Solid color', 'talindo-addons-for-elementor' ),
					'custom' => esc_html__( 'Custom background', 'talindo-addons-for-elementor' ),
					'none'   => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'overlay_color',
			array(
				'label'       => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#0b1020',
				'description' => esc_html__( 'Each panel can override this in the Items repeater.', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-ov: {{VALUE}};',
				),
				'condition'   => array( 'overlay_type' => array( 'fade', 'top', 'solid' ) ),
			)
		);

		$this->add_control(
			'overlay_fade_size',
			array(
				'label'      => esc_html__( 'Gradient Size (%)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array( '%' => array( 'min' => 20, 'max' => 100 ) ),
				'default'    => array( 'size' => 80, 'unit' => '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion' => '--xtra-ia-fade: {{SIZE}}%;',
				),
				'condition'  => array( 'overlay_type' => array( 'fade', 'top' ) ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'overlay_custom',
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => '{{WRAPPER}} .xtra-image-accordion__overlay',
				'condition' => array( 'overlay_type' => 'custom' ),
			)
		);

		$this->add_control(
			'overlay_opacity_heading',
			array(
				'label'     => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'overlay_type!' => 'none' ),
			)
		);

		$this->start_controls_tabs(
			'overlay_tabs',
			array( 'condition' => array( 'overlay_type!' => 'none' ) )
		);

		foreach (
			array(
				'closed' => array( esc_html__( 'Closed', 'talindo-addons-for-elementor' ), '--xtra-ia-ov-o', 0.75 ),
				'hover'  => array( esc_html__( 'Hover', 'talindo-addons-for-elementor' ), '--xtra-ia-ov-o-hover', 0.9 ),
				'active' => array( esc_html__( 'Active', 'talindo-addons-for-elementor' ), '--xtra-ia-ov-o-active', 1 ),
			) as $state => $def
		) {
			$this->start_controls_tab( 'overlay_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_control(
				'overlay_opacity_' . $state,
				array(
					'label'      => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array( 'px' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
					'default'    => array( 'size' => $def[2], 'unit' => 'px' ),
					'selectors'  => array(
						'{{WRAPPER}} .xtra-image-accordion' => $def[1] . ': {{SIZE}};',
					),
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->end_controls_section();

		// ---- Content box --------------------------------------------------
		$this->start_controls_section(
			'section_style_content',
			array(
				'label' => esc_html__( 'Content Box', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'content_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%', 'rem' ),
				'default'    => array(
					'top'      => 28,
					'right'    => 28,
					'bottom'   => 28,
					'left'     => 28,
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__content' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_min_width',
			array(
				'label'       => esc_html__( 'Minimum Width', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%', 'vw' ),
				'range'       => array(
					'px' => array( 'min' => 0, 'max' => 800 ),
					'%'  => array( 'min' => 0, 'max' => 100 ),
					'vw' => array( 'min' => 0, 'max' => 100 ),
				),
				'default'     => array( 'size' => 260, 'unit' => 'px' ),
				'description' => esc_html__( 'Keeps text from re-wrapping while a panel is still growing.', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-image-accordion__inner' => 'min-width: min({{SIZE}}{{UNIT}}, 100%);',
				),
			)
		);

		$this->add_responsive_control(
			'content_max_width',
			array(
				'label'      => esc_html__( 'Maximum Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array( 'min' => 100, 'max' => 1200 ),
					'%'  => array( 'min' => 10, 'max' => 100 ),
					'vw' => array( 'min' => 10, 'max' => 100 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__inner' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_gap',
			array(
				'label'      => esc_html__( 'Space Between Elements', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__inner' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'content_bg',
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => '{{WRAPPER}} .xtra-image-accordion__inner',
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'content_border',
				'selector' => '{{WRAPPER}} .xtra-image-accordion__inner',
			)
		);

		$this->add_responsive_control(
			'content_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__inner' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'content_shadow',
				'selector' => '{{WRAPPER}} .xtra-image-accordion__inner',
			)
		);

		$this->add_responsive_control(
			'content_inner_padding',
			array(
				'label'      => esc_html__( 'Inner Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'description' => esc_html__( 'Use together with a background to create a floating card.', 'talindo-addons-for-elementor' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__inner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'content_blur',
			array(
				'label'      => esc_html__( 'Backdrop Blur (px)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__inner' => 'backdrop-filter: blur({{SIZE}}{{UNIT}}); -webkit-backdrop-filter: blur({{SIZE}}{{UNIT}});',
				),
			)
		);

		$this->end_controls_section();

		// ---- Collapsed label ---------------------------------------------
		$this->start_controls_section(
			'section_style_collapsed',
			array(
				'label'     => esc_html__( 'Collapsed Label', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'collapsed_display!' => 'none' ),
			)
		);

		$this->add_text_style(
			'collapsed_title',
			esc_html__( 'Title', 'talindo-addons-for-elementor' ),
			'{{WRAPPER}} .xtra-image-accordion__collapsed-title',
			array(
				'color'   => '#ffffff',
				'heading' => false,
			)
		);

		$this->add_text_style(
			'collapsed_number',
			esc_html__( 'Number', 'talindo-addons-for-elementor' ),
			'{{WRAPPER}} .xtra-image-accordion__collapsed-number',
			array( 'color' => 'rgba(255,255,255,0.8)' )
		);

		$this->add_control(
			'collapsed_icon_heading',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'collapsed_icon_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 80 ) ),
				'default'    => array( 'size' => 26, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__collapsed-icon' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-image-accordion__collapsed-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'collapsed_icon_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__collapsed-icon' => 'color: {{VALUE}};',
					'{{WRAPPER}} .xtra-image-accordion__collapsed-icon svg' => 'fill: currentColor;',
				),
			)
		);

		$this->add_responsive_control(
			'collapsed_gap',
			array(
				'label'      => esc_html__( 'Space Between Elements', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'default'    => array( 'size' => 14, 'unit' => 'px' ),
				'separator'  => 'before',
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__collapsed' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'collapsed_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'default'    => array(
					'top'      => 18,
					'right'    => 18,
					'bottom'   => 18,
					'left'     => 18,
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__collapsed' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Tag ----------------------------------------------------------
		$this->start_controls_section(
			'section_style_tag',
			array(
				'label'     => esc_html__( 'Tag / Badge', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_tag' => 'yes' ),
			)
		);

		$this->add_text_style(
			'tag',
			esc_html__( 'Tag', 'talindo-addons-for-elementor' ),
			'{{WRAPPER}} .xtra-image-accordion__tag',
			array(
				'color'   => '#ffffff',
				'heading' => false,
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'tag_bg',
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => '{{WRAPPER}} .xtra-image-accordion__tag',
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'tag_border',
				'selector' => '{{WRAPPER}} .xtra-image-accordion__tag',
			)
		);

		$this->add_responsive_control(
			'tag_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__tag' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'tag_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__tag' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Icon (content) ----------------------------------------------
		$this->start_controls_section(
			'section_style_icon',
			array(
				'label'     => esc_html__( 'Content Icon', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_icon' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 100 ) ),
				'default'    => array( 'size' => 28, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__icon' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-image-accordion__icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'icon_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__icon' => 'color: {{VALUE}};',
					'{{WRAPPER}} .xtra-image-accordion__icon svg' => 'fill: currentColor;',
				),
			)
		);

		$this->add_control(
			'icon_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__icon' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'icon_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__icon' => 'padding: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'icon_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 60 ),
					'%'  => array( 'min' => 0, 'max' => 50 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__icon' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Title --------------------------------------------------------
		$this->start_controls_section(
			'section_style_title',
			array(
				'label'     => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_text_style(
			'title',
			esc_html__( 'Title', 'talindo-addons-for-elementor' ),
			'{{WRAPPER}} .xtra-image-accordion__title',
			array(
				'color'   => '#ffffff',
				'heading' => false,
			)
		);

		$this->add_group_control(
			Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => 'title_text_shadow',
				'selector' => '{{WRAPPER}} .xtra-image-accordion__title',
			)
		);

		$this->add_responsive_control(
			'title_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__title' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Description --------------------------------------------------
		$this->start_controls_section(
			'section_style_description',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_description' => 'yes' ),
			)
		);

		$this->add_text_style(
			'desc',
			esc_html__( 'Description', 'talindo-addons-for-elementor' ),
			'{{WRAPPER}} .xtra-image-accordion__desc',
			array(
				'color'   => 'rgba(255,255,255,0.88)',
				'heading' => false,
			)
		);

		$this->add_group_control(
			Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => 'desc_text_shadow',
				'selector' => '{{WRAPPER}} .xtra-image-accordion__desc',
			)
		);

		$this->add_responsive_control(
			'desc_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__desc' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// ---- Button -------------------------------------------------------
		$this->start_controls_section(
			'section_style_button',
			array(
				'label'     => esc_html__( 'Button', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_button' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'button_typography',
				'selector' => '{{WRAPPER}} .xtra-image-accordion__button',
			)
		);

		$this->start_controls_tabs( 'button_tabs' );

		foreach (
			array(
				'normal' => array(
					esc_html__( 'Normal', 'talindo-addons-for-elementor' ),
					'{{WRAPPER}} .xtra-image-accordion__button',
					'#111827',
					'#ffffff',
				),
				'hover'  => array(
					esc_html__( 'Hover', 'talindo-addons-for-elementor' ),
					'{{WRAPPER}} .xtra-image-accordion__button:hover, {{WRAPPER}} .xtra-image-accordion__button:focus-visible',
					'#ffffff',
					'#7c3aed',
				),
			) as $state => $def
		) {
			$this->start_controls_tab( 'button_tab_' . $state, array( 'label' => $def[0] ) );

			$this->add_control(
				'button_color_' . $state,
				array(
					'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'default'   => $def[2],
					'selectors' => array( $def[1] => 'color: {{VALUE}};' ),
				)
			);

			$this->add_control(
				'button_bg_' . $state,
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
					'name'     => 'button_border_' . $state,
					'selector' => $def[1],
				)
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => 'button_shadow_' . $state,
					'selector' => $def[1],
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'button_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'separator'  => 'before',
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__button' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__button' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 6, 'max' => 40 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__button-icon' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-image-accordion__button-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'button_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.25, 'unit' => 's' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__button' => 'transition-duration: {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		// ---- Autoplay UI --------------------------------------------------
		$this->start_controls_section(
			'section_style_autoplay',
			array(
				'label'     => esc_html__( 'Autoplay Controls', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'progress_heading',
			array(
				'label'     => esc_html__( 'Progress Bar', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'condition' => array( 'show_progress' => 'yes' ),
			)
		);

		$this->add_control(
			'progress_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__progress-bar' => 'background-color: {{VALUE}};',
				),
				'condition' => array( 'show_progress' => 'yes' ),
			)
		);

		$this->add_control(
			'progress_track',
			array(
				'label'     => esc_html__( 'Track Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(255,255,255,0.25)',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__progress' => 'background-color: {{VALUE}};',
				),
				'condition' => array( 'show_progress' => 'yes' ),
			)
		);

		$this->add_control(
			'progress_height',
			array(
				'label'      => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1, 'max' => 12 ) ),
				'default'    => array( 'size' => 3, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-image-accordion__progress' => 'height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'show_progress' => 'yes' ),
			)
		);

		$this->add_control(
			'pause_heading',
			array(
				'label'     => esc_html__( 'Pause Button', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'show_pause_button' => 'yes' ),
			)
		);

		$this->add_control(
			'pause_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__pause' => 'color: {{VALUE}};',
				),
				'condition' => array( 'show_pause_button' => 'yes' ),
			)
		);

		$this->add_control(
			'pause_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(15,23,42,0.65)',
				'selectors' => array(
					'{{WRAPPER}} .xtra-image-accordion__pause' => 'background-color: {{VALUE}};',
				),
				'condition' => array( 'show_pause_button' => 'yes' ),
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
					'{{WRAPPER}} .xtra-image-accordion__pause' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'show_pause_button' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Render
	// -------------------------------------------------------------------------

	/**
	 * Decorative panel image (alt is empty: the panel title carries the meaning).
	 */
	private function get_image_html( array $image, array $settings ): string {
		$class = 'xtra-image-accordion__img';

		if ( ! empty( $image['id'] ) && wp_attachment_is_image( (int) $image['id'] ) ) {
			$size = isset( $settings['thumbnail_size'] ) ? (string) $settings['thumbnail_size'] : 'large';

			if ( 'custom' !== $size ) {
				return wp_get_attachment_image(
					(int) $image['id'],
					$size,
					false,
					array(
						'class'    => $class,
						'alt'      => '',
						'decoding' => 'async',
					)
				);
			}

			$src = Group_Control_Image_Size::get_attachment_image_src(
				(int) $image['id'],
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
			'<img class="%1$s" src="%2$s" alt="" loading="lazy" decoding="async" />',
			esc_attr( $class ),
			esc_url( $src )
		);
	}

	/**
	 * Allow-list a CSS color (hex, rgb[a], hsl[a], var(), keyword) for use inside a style attribute.
	 */
	private function sanitize_css_color( $value ): string {
		$value = trim( (string) $value );

		if ( preg_match( '/^(#[0-9a-fA-F]{3,8}|(rgb|hsl)a?\(\s*[0-9.,%\s\/deg]+\)|var\(\s*--[a-zA-Z0-9_-]+\s*\)|[a-zA-Z]{3,20})$/', $value ) ) {
			return $value;
		}

		return '';
	}

	/**
	 * Breakpoint (px) at/below which the stacked layout applies.
	 */
	private function get_stack_breakpoint( string $device ): int {
		$fallback = 'tablet' === $device ? 1024 : 767;

		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->breakpoints ) ) {
			return $fallback;
		}

		$breakpoints = \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints();
		if ( isset( $breakpoints[ $device ] ) ) {
			return absint( $breakpoints[ $device ]->get_value() );
		}

		return $fallback;
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$items    = ( ! empty( $settings['items'] ) && is_array( $settings['items'] ) ) ? $settings['items'] : array();

		if ( empty( $items ) ) {
			return;
		}

		$orientation = ( isset( $settings['orientation'] ) && 'vertical' === $settings['orientation'] ) ? 'vertical' : 'horizontal';
		$trigger     = in_array( $settings['trigger'] ?? 'hover', array( 'hover', 'click', 'both' ), true ) ? $settings['trigger'] : 'hover';
		$reveal      = in_array( $settings['xtra_reveal'] ?? 'fade-up', array( 'fade-up', 'fade', 'slide', 'zoom', 'none' ), true ) ? $settings['xtra_reveal'] : 'fade-up';
		$collapsed   = in_array( $settings['collapsed_display'] ?? 'title-rotated', array( 'title-rotated', 'title', 'icon', 'number', 'none' ), true ) ? $settings['collapsed_display'] : 'title-rotated';
		$overlay     = in_array( $settings['overlay_type'] ?? 'fade', array( 'fade', 'top', 'solid', 'custom', 'none' ), true ) ? $settings['overlay_type'] : 'fade';
		$mobile      = ( isset( $settings['mobile_behavior'] ) && 'stack' === $settings['mobile_behavior'] ) ? 'stack' : 'keep';
		$stack_at    = ( isset( $settings['stack_at'] ) && 'tablet' === $settings['stack_at'] ) ? 'tablet' : 'mobile';
		$autoplay    = 'yes' === ( $settings['autoplay'] ?? '' );
		$delay       = isset( $settings['autoplay_delay']['size'] ) ? max( 1500, min( 60000, absint( $settings['autoplay_delay']['size'] ) ) ) : 5000;
		$count       = count( $items );
		$active      = isset( $settings['active_item'] ) ? absint( $settings['active_item'] ) - 1 : 0;
		$active      = ( $active >= 0 && $active < $count ) ? $active : -1;
		$show_pause  = $autoplay && 'yes' === ( $settings['show_pause_button'] ?? 'yes' );
		$show_prog   = $autoplay && 'yes' === ( $settings['show_progress'] ?? 'yes' );
		$title_tag   = Utils::validate_html_tag( $settings['title_tag'] ?? 'h3' );
		$uid         = wp_unique_id( 'xtra-ia-' );
		$title_modes = in_array( $collapsed, array( 'title-rotated', 'title' ), true );

		$classes = array(
			'xtra-image-accordion',
			'xtra-image-accordion--' . $orientation,
			'xtra-image-accordion--trigger-' . $trigger,
			'xtra-image-accordion--reveal-' . $reveal,
			'xtra-image-accordion--collapsed-' . $collapsed,
			'xtra-image-accordion--overlay-' . $overlay,
			'xtra-image-accordion--mobile-' . $mobile,
		);
		if ( 'yes' === ( $settings['kenburns'] ?? '' ) ) {
			$classes[] = 'xtra-image-accordion--kenburns';
		}
		if ( 'yes' === ( $settings['collapsed_flip'] ?? '' ) ) {
			$classes[] = 'xtra-image-accordion--flip';
		}
		if ( 'yes' === ( $settings['xtra_reveal_stagger'] ?? '' ) ) {
			$classes[] = 'xtra-image-accordion--stagger';
		}

		$config = array(
			'trigger'           => $trigger,
			'collapsible'       => 'yes' === ( $settings['collapsible'] ?? '' ),
			'resetOnLeave'      => 'yes' === ( $settings['reset_on_leave'] ?? '' ),
			'defaultIndex'      => $active,
			'autoplay'          => $autoplay,
			'delay'             => $delay,
			'pauseOnHover'      => 'yes' === ( $settings['pause_on_hover'] ?? 'yes' ),
			'stopOnInteraction' => 'yes' === ( $settings['stop_on_interaction'] ?? 'yes' ),
			'orientation'       => $orientation,
			'stack'             => 'stack' === $mobile,
			'stackBreakpoint'   => $this->get_stack_breakpoint( $stack_at ),
			'labelPause'        => esc_html__( 'Pause autoplay', 'talindo-addons-for-elementor' ),
			'labelPlay'         => esc_html__( 'Start autoplay', 'talindo-addons-for-elementor' ),
		);

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'       => $classes,
				'role'        => 'group',
				'aria-label'  => ! empty( $settings['aria_label'] ) ? $settings['aria_label'] : esc_html__( 'Image accordion', 'talindo-addons-for-elementor' ),
				'data-config' => wp_json_encode( $config ),
				'style'       => '--xtra-ia-delay: ' . $delay . 'ms;',
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
		<?php
		foreach ( $items as $index => $item ) {
			$item_key   = 'item_' . $index;
			$is_active  = ( $index === $active );
			$item_title = isset( $item['title'] ) ? (string) $item['title'] : '';
			$label      = '' !== $item_title ? $item_title : sprintf(
				/* translators: %d: panel position */
				__( 'Panel %d', 'talindo-addons-for-elementor' ),
				$index + 1
			);
			$toggle_id  = $uid . '-t' . $index;
			$content_id = $uid . '-c' . $index;
			$has_icon   = ! empty( $item['icon']['value'] );
			$number     = sprintf( '%02d', $index + 1 );

			$item_classes = array(
				'xtra-image-accordion__item',
				'elementor-repeater-item-' . ( ! empty( $item['_id'] ) ? sanitize_html_class( (string) $item['_id'] ) : 'i' . $index ),
			);
			if ( $is_active ) {
				$item_classes[] = 'is-active';
			}
			$this->add_render_attribute( $item_key, 'class', $item_classes );

			// Per-panel overlay color travels as a custom property on the panel itself (works without generated CSS).
			$item_color = $this->sanitize_css_color( $item['overlay_color'] ?? '' );
			if ( '' !== $item_color ) {
				$this->add_render_attribute( $item_key, 'style', '--xtra-ia-ov: ' . $item_color . ';' );
			}

			// Collapsed label parts.
			$show_c_icon   = ( 'icon' === $collapsed && $has_icon ) || ( $title_modes && 'yes' === ( $settings['collapsed_show_icon'] ?? '' ) && $has_icon );
			$show_c_number = ( 'number' === $collapsed ) || ( 'icon' === $collapsed && ! $has_icon ) || ( $title_modes && 'yes' === ( $settings['collapsed_show_number'] ?? '' ) );
			$show_c_title  = $title_modes && '' !== $item_title;

			// Content parts.
			$show_icon   = 'yes' === ( $settings['show_icon'] ?? 'yes' ) && $has_icon;
			$show_tag    = 'yes' === ( $settings['show_tag'] ?? 'yes' ) && ! empty( $item['tag'] );
			$show_title  = 'yes' === ( $settings['show_title'] ?? 'yes' ) && '' !== $item_title;
			$show_desc   = 'yes' === ( $settings['show_description'] ?? 'yes' ) && ! empty( $item['description'] );
			$show_button = 'yes' === ( $settings['show_button'] ?? 'yes' ) && ! empty( $item['button_text'] );
			$has_content = $show_icon || $show_tag || $show_title || $show_desc || $show_button;

			$button_key = 'button_' . $index;
			if ( $show_button ) {
				$this->add_render_attribute( $button_key, 'class', array( 'xtra-image-accordion__button', 'xtra-focusable' ) );
				if ( ! empty( $item['link']['url'] ) ) {
					$this->add_link_attributes( $button_key, $item['link'] );
				}
			}
			?>
			<div <?php $this->print_render_attribute_string( $item_key ); ?>>
				<div class="xtra-image-accordion__media">
					<?php echo $this->get_image_html( isset( $item['image'] ) && is_array( $item['image'] ) ? $item['image'] : array(), $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_image_html(). ?>
				</div>
				<?php if ( 'none' !== $overlay ) : ?>
					<span class="xtra-image-accordion__overlay" aria-hidden="true"></span>
				<?php endif; ?>

				<button type="button" class="xtra-image-accordion__toggle" id="<?php echo esc_attr( $toggle_id ); ?>" aria-expanded="<?php echo $is_active ? 'true' : 'false'; ?>"<?php echo $has_content ? ' aria-controls="' . esc_attr( $content_id ) . '"' : ''; ?>>
					<span class="xtra-sr-only"><?php echo esc_html( $label ); ?></span>
				</button>

				<?php if ( 'none' !== $collapsed && ( $show_c_icon || $show_c_number || $show_c_title ) ) : ?>
					<div class="xtra-image-accordion__collapsed" aria-hidden="true">
						<?php if ( $show_c_icon ) : ?>
							<span class="xtra-image-accordion__collapsed-icon"><?php Icons_Manager::render_icon( $item['icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
						<?php endif; ?>
						<?php if ( $show_c_number ) : ?>
							<span class="xtra-image-accordion__collapsed-number"><?php echo esc_html( $number ); ?></span>
						<?php endif; ?>
						<?php if ( $show_c_title ) : ?>
							<span class="xtra-image-accordion__collapsed-title"><?php echo esc_html( $item_title ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $has_content ) : ?>
					<div class="xtra-image-accordion__content" id="<?php echo esc_attr( $content_id ); ?>" role="region" aria-labelledby="<?php echo esc_attr( $toggle_id ); ?>">
						<div class="xtra-image-accordion__inner">
							<?php if ( $show_icon ) : ?>
								<span class="xtra-image-accordion__icon"><?php Icons_Manager::render_icon( $item['icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
							<?php endif; ?>
							<?php if ( $show_tag ) : ?>
								<span class="xtra-image-accordion__tag"><?php echo esc_html( $item['tag'] ); ?></span>
							<?php endif; ?>
							<?php if ( $show_title ) : ?>
								<<?php echo esc_html( $title_tag ); ?> class="xtra-image-accordion__title"><?php echo esc_html( $item_title ); ?></<?php echo esc_html( $title_tag ); ?>>
							<?php endif; ?>
							<?php if ( $show_desc ) : ?>
								<p class="xtra-image-accordion__desc"><?php echo wp_kses_post( $item['description'] ); ?></p>
							<?php endif; ?>
							<?php if ( $show_button ) : ?>
								<div class="xtra-image-accordion__action">
									<a <?php $this->print_render_attribute_string( $button_key ); ?>>
										<span class="xtra-image-accordion__button-text"><?php echo esc_html( $item['button_text'] ); ?></span>
										<?php if ( ! empty( $settings['button_icon']['value'] ) ) : ?>
											<span class="xtra-image-accordion__button-icon"><?php Icons_Manager::render_icon( $settings['button_icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
										<?php endif; ?>
									</a>
								</div>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( $show_prog ) : ?>
					<span class="xtra-image-accordion__progress" aria-hidden="true"><span class="xtra-image-accordion__progress-bar"></span></span>
				<?php endif; ?>
			</div>
			<?php
		}

		if ( $show_pause ) :
			?>
			<button type="button" class="xtra-image-accordion__pause" aria-label="<?php esc_attr_e( 'Pause autoplay', 'talindo-addons-for-elementor' ); ?>">
				<svg class="xtra-image-accordion__pause-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
				<svg class="xtra-image-accordion__play-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M8 5v14l11-7z"/></svg>
			</button>
			<?php
		endif;
		?>
		</div>
		<?php
	}
}
