<?php
/**
 * Share Buttons Widget
 *
 * Elementor widget for social sharing buttons.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Render\ShareButtonsRenderer;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class ShareButtonsWidget
 *
 * Share buttons widget for Elementor.
 */
class ShareButtonsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-share-buttons';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Share Buttons', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-share';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'share', 'social', 'facebook', 'twitter', 'linkedin' );
	}


	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_layout_style_controls();
		$this->register_button_style_controls();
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
				'label' => esc_html__( 'Share Buttons', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$network_options = array();
		foreach ( ShareButtonsRenderer::networks() as $key => $network ) {
			$network_options[ $key ] = $network['label'];
		}

		$repeater = new Repeater();

		$repeater->add_control(
			'network',
			array(
				'label'   => esc_html__( 'Network', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $network_options,
				'default' => 'facebook',
			)
		);

		$repeater->add_control(
			'custom_label',
			array(
				'label'       => esc_html__( 'Custom Label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'Leave empty to use default', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'networks',
			array(
				'label'       => esc_html__( 'Networks', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'network' => 'facebook' ),
					array( 'network' => 'twitter' ),
					array( 'network' => 'linkedin' ),
					array( 'network' => 'pinterest' ),
				),
				'title_field' => '{{{ network.charAt(0).toUpperCase() + network.slice(1) }}}',
			)
		);

		$this->add_control(
			'view',
			array(
				'label'   => esc_html__( 'View', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'icon-text' => esc_html__( 'Icon & Text', 'sweipe-widgets-for-elementor' ),
					'icon'      => esc_html__( 'Icon Only', 'sweipe-widgets-for-elementor' ),
					'text'      => esc_html__( 'Text Only', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'icon-text',
			)
		);

		$this->add_control(
			'skin',
			array(
				'label'   => esc_html__( 'Skin', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'solid'    => esc_html__( 'Solid', 'sweipe-widgets-for-elementor' ),
					'flat'     => esc_html__( 'Flat', 'sweipe-widgets-for-elementor' ),
					'framed'   => esc_html__( 'Framed', 'sweipe-widgets-for-elementor' ),
					'gradient' => esc_html__( 'Gradient', 'sweipe-widgets-for-elementor' ),
					'minimal'  => esc_html__( 'Minimal', 'sweipe-widgets-for-elementor' ),
					'boxed'    => esc_html__( 'Boxed', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'solid',
			)
		);

		$this->add_control(
			'shape',
			array(
				'label'   => esc_html__( 'Shape', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'square'  => esc_html__( 'Square', 'sweipe-widgets-for-elementor' ),
					'rounded' => esc_html__( 'Rounded', 'sweipe-widgets-for-elementor' ),
					'circle'  => esc_html__( 'Circle', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'rounded',
			)
		);

		$this->add_control(
			'use_custom_url',
			array(
				'label'        => esc_html__( 'Custom URL', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'custom_url',
			array(
				'label'       => esc_html__( 'URL to Share', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'use_custom_url' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register layout style controls.
	 *
	 * @return void
	 */
	private function register_layout_style_controls(): void {
		$this->start_controls_section(
			'section_layout_style',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="share-buttons"]' => 'justify-content: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'left'   => 'flex-start',
					'center' => 'center',
					'right'  => 'flex-end',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="share-buttons"]' => 'gap: {{SIZE}}{{UNIT}};',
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

		$this->add_control(
			'color_source',
			array(
				'label'   => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'official' => esc_html__( 'Official Colors', 'sweipe-widgets-for-elementor' ),
					'custom'   => esc_html__( 'Custom', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'official',
			)
		);

		$this->add_control(
			'custom_primary_color',
			array(
				'label'     => esc_html__( 'Primary Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'condition' => array(
					'color_source' => 'custom',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-share-button]' => '--share-primary-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'custom_secondary_color',
			array(
				'label'     => esc_html__( 'Secondary Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'condition' => array(
					'color_source' => 'custom',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-share-button]' => '--share-secondary-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 18,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-share-button] svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_size',
			array(
				'label'      => esc_html__( 'Button Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 80,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 40,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-share-button][data-view="icon"]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'view' => 'icon',
				),
			)
		);

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-share-button]'
		);

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-share-button]:not([data-view="icon"])'
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		echo ShareButtonsRenderer::render( $this->get_settings_for_display() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
	}
}
