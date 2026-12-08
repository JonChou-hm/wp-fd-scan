<?php
/**
 * Call to Action Widget
 *
 * Elementor widget for call to action boxes.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Render\CallToActionRenderer;
use MobiusStudio\SweipeWidgets\Elementor\Services\HtmlTag;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Image_Size;
use Elementor\Utils;

/**
 * Class CallToActionWidget
 *
 * Call to action widget for Elementor.
 */
class CallToActionWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-call-to-action';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Call to Action', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-call-to-action';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'cta', 'call to action', 'banner', 'promo' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_image_controls();
		$this->register_content_controls();
		$this->register_button_controls();
		$this->register_ribbon_controls();
		$this->register_box_style_controls();
		$this->register_overlay_style_controls();
		$this->register_content_style_controls();
		$this->register_button_style_controls();
		$this->register_ribbon_style_controls();
	}

	/**
	 * Register image controls.
	 *
	 * @return void
	 */
	private function register_image_controls(): void {
		$this->start_controls_section(
			'section_image',
			array(
				'label' => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Choose Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => Utils::get_placeholder_image_src(),
				),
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
			'hover_effect',
			array(
				'label'   => esc_html__( 'Hover Effect', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'       => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'zoom-in'    => esc_html__( 'Zoom In', 'sweipe-widgets-for-elementor' ),
					'zoom-out'   => esc_html__( 'Zoom Out', 'sweipe-widgets-for-elementor' ),
					'slide-left' => esc_html__( 'Slide Left', 'sweipe-widgets-for-elementor' ),
					'slide-up'   => esc_html__( 'Slide Up', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'zoom-in',
			)
		);

		$this->end_controls_section();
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
			'title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'This is the heading', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'   => esc_html__( 'Title HTML Tag', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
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
				'default' => 'h3',
			)
		);

		$this->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis.', 'sweipe-widgets-for-elementor' ),
				'rows'    => 4,
			)
		);

		$this->add_control(
			'content_position',
			array(
				'label'   => esc_html__( 'Content Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'top-left'      => esc_html__( 'Top Left', 'sweipe-widgets-for-elementor' ),
					'top-center'    => esc_html__( 'Top Center', 'sweipe-widgets-for-elementor' ),
					'top-right'     => esc_html__( 'Top Right', 'sweipe-widgets-for-elementor' ),
					'center-left'   => esc_html__( 'Center Left', 'sweipe-widgets-for-elementor' ),
					'center-center' => esc_html__( 'Center Center', 'sweipe-widgets-for-elementor' ),
					'center-right'  => esc_html__( 'Center Right', 'sweipe-widgets-for-elementor' ),
					'bottom-left'   => esc_html__( 'Bottom Left', 'sweipe-widgets-for-elementor' ),
					'bottom-center' => esc_html__( 'Bottom Center', 'sweipe-widgets-for-elementor' ),
					'bottom-right'  => esc_html__( 'Bottom Right', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'center-center',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register button controls.
	 *
	 * @return void
	 */
	private function register_button_controls(): void {
		$this->start_controls_section(
			'section_button',
			array(
				'label' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'   => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Click Here', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_link',
			array(
				'label'       => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'default'     => array(
					'url' => '#',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register ribbon controls.
	 *
	 * @return void
	 */
	private function register_ribbon_controls(): void {
		$this->start_controls_section(
			'section_ribbon',
			array(
				'label' => esc_html__( 'Ribbon', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_ribbon',
			array(
				'label'        => esc_html__( 'Show Ribbon', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'ribbon_text',
			array(
				'label'     => esc_html__( 'Ribbon Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Popular', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_ribbon' => 'yes',
				),
			)
		);

		$this->add_control(
			'ribbon_position',
			array(
				'label'     => esc_html__( 'Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'left'  => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
					'right' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => 'right',
				'condition' => array(
					'show_ribbon' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register box style controls.
	 *
	 * @return void
	 */
	private function register_box_style_controls(): void {
		$this->start_controls_section(
			'section_box_style',
			array(
				'label' => esc_html__( 'Box', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'min_height',
			array(
				'label'      => esc_html__( 'Min Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 800,
					),
					'vh' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 350,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="call-to-action"]' => 'min-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_border_control( 'box_border', '[data-sweipe-widget="call-to-action"]' );

		$this->add_border_radius_control(
			'box_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="call-to-action"]'
		);

		$this->add_box_shadow_control( 'box_shadow', '[data-sweipe-widget="call-to-action"]' );

		$this->end_controls_section();
	}

	/**
	 * Register overlay style controls.
	 *
	 * @return void
	 */
	private function register_overlay_style_controls(): void {
		$this->start_controls_section(
			'section_overlay_style',
			array(
				'label' => esc_html__( 'Overlay', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'overlay_tabs' );

		$this->start_controls_tab(
			'overlay_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'overlay_color',
			array(
				'label'     => esc_html__( 'Overlay Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.5)',
				'selectors' => array(
					'{{WRAPPER}} [data-cta-overlay]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'overlay_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'overlay_hover_color',
			array(
				'label'     => esc_html__( 'Overlay Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.7)',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="call-to-action"]:hover [data-cta-overlay]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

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

		$this->add_padding_control(
			'content_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-cta-content]'
		);

		$this->add_heading( 'title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-cta-title]',
			'color',
			'#ffffff'
		);

		$this->add_typography_section(
			'title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-cta-title]'
		);

		$this->add_responsive_control(
			'title_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-cta-title]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_heading( 'description_heading', esc_html__( 'Description', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'description_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-cta-description]',
			'color',
			'rgba(255, 255, 255, 0.9)'
		);

		$this->add_typography_section(
			'description',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-cta-description]'
		);

		$this->add_responsive_control(
			'description_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-cta-description]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register button style controls.
	 *
	 * @return void
	 */
	private function register_button_style_controls(): void {
		$this->start_controls_section(
			'section_button_style',
			array(
				'label' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-cta-button]'
		);

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-cta-button]',
			'color',
			'#ffffff'
		);

		$this->add_background_control(
			'button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-cta-button]'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_hover_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-cta-button]:hover'
		);

		$this->add_background_control(
			'button_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-cta-button]:hover'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-cta-button]'
		);

		$this->add_border_control( 'button_border', '[data-cta-button]' );

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-cta-button]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register ribbon style controls.
	 *
	 * @return void
	 */
	private function register_ribbon_style_controls(): void {
		$this->start_controls_section(
			'section_ribbon_style',
			array(
				'label'     => esc_html__( 'Ribbon', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_ribbon' => 'yes',
				),
			)
		);

		$this->add_color_control(
			'ribbon_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-cta-ribbon]',
			'color',
			'#ffffff'
		);

		$this->add_background_control(
			'ribbon_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-cta-ribbon]'
		);

		$this->add_typography_section(
			'ribbon',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-cta-ribbon]'
		);

		$this->add_responsive_control(
			'ribbon_distance',
			array(
				'label'      => esc_html__( 'Distance', 'sweipe-widgets-for-elementor' ),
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
					'{{WRAPPER}} [data-cta-ribbon][data-ribbon-position="right"]' => 'right: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-cta-ribbon][data-ribbon-position="left"]' => 'left: {{SIZE}}{{UNIT}};',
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
		echo CallToActionRenderer::render( $this->get_settings_for_display() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
	}
}
