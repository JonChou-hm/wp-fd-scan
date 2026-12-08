<?php
/**
 * Elementor Widget Integration
 *
 * Provides a native Elementor widget for the Neuroon Search.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'neuroon_search';
	}

	public function get_title() {
		return __( 'Neuroon Search', 'neuroon-search' );
	}

	public function get_icon() {
		return 'eicon-search';
	}

	public function get_categories() {
		return array( 'neuroon', 'woocommerce-elements', 'general' );
	}

	public function get_keywords() {
		return array( 'search', 'neuroon', 'woocommerce', 'products', 'semantic', 'ai' );
	}

	protected function register_controls() {

		// Content Section - Appearance
		$this->start_controls_section(
			'section_appearance',
			array(
				'label' => __( 'Appearance', 'neuroon-search' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'theme',
			array(
				'label'   => __( 'Theme', 'neuroon-search' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'  => __( 'Auto (follows system)', 'neuroon-search' ),
					'light' => __( 'Light', 'neuroon-search' ),
					'dark'  => __( 'Dark', 'neuroon-search' ),
				),
			)
		);

		$this->add_control(
			'locale',
			array(
				'label'   => __( 'Language', 'neuroon-search' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto' => __( 'Auto (site language)', 'neuroon-search' ),
					'es'   => __( 'Spanish', 'neuroon-search' ),
					'en'   => __( 'English', 'neuroon-search' ),
				),
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'neuroon-search' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'full',
				'options' => array(
					'full'    => __( 'Full', 'neuroon-search' ),
					'compact' => __( 'Compact', 'neuroon-search' ),
					'minimal' => __( 'Minimal', 'neuroon-search' ),
					'icon'    => __( 'Icon', 'neuroon-search' ),
				),
			)
		);

		$this->add_control(
			'placeholder',
			array(
				'label'       => __( 'Placeholder Text', 'neuroon-search' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Search products...', 'neuroon-search' ),
			)
		);

		$this->add_control(
			'primary_color',
			array(
				'label'   => __( 'Primary Color', 'neuroon-search' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => '#0891b2',
			)
		);

		$this->end_controls_section();

		// Content Section - Features
		$this->start_controls_section(
			'section_features',
			array(
				'label' => __( 'Features', 'neuroon-search' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_suggestions',
			array(
				'label'        => __( 'Show Suggestions', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_filters',
			array(
				'label'        => __( 'Show Filters', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_voice',
			array(
				'label'        => __( 'Voice Search', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_image',
			array(
				'label'        => __( 'Image Search', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_ai',
			array(
				'label'        => __( 'AI Assistant', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_comparison',
			array(
				'label'        => __( 'Product Comparison', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		// Content Section - Display
		$this->start_controls_section(
			'section_display',
			array(
				'label' => __( 'Display', 'neuroon-search' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'results_per_page',
			array(
				'label'   => __( 'Results per Page', 'neuroon-search' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 50,
				'default' => 20,
			)
		);

		$this->add_control(
			'show_prices',
			array(
				'label'        => __( 'Show Prices', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_brands',
			array(
				'label'        => __( 'Show Brands', 'neuroon-search' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'neuroon-search' ),
				'label_off'    => __( 'No', 'neuroon-search' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		// =========================================
		// TAB_STYLE - Container Style
		// =========================================
		$this->start_controls_section(
			'section_style_container',
			array(
				'label' => __( 'Container', 'neuroon-search' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'container_padding',
			array(
				'label'      => __( 'Padding', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_margin',
			array(
				'label'      => __( 'Margin', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'container_background',
			array(
				'label'     => __( 'Background Color', 'neuroon-search' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .neuroon-widget-wrapper' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'label'    => __( 'Border', 'neuroon-search' ),
				'selector' => '{{WRAPPER}} .neuroon-widget-wrapper',
			)
		);

		$this->add_responsive_control(
			'container_border_radius',
			array(
				'label'      => __( 'Border Radius', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_box_shadow',
				'label'    => __( 'Box Shadow', 'neuroon-search' ),
				'selector' => '{{WRAPPER}} .neuroon-widget-wrapper',
			)
		);

		$this->end_controls_section();

		// =========================================
		// TAB_STYLE - Search Input Style
		// =========================================
		$this->start_controls_section(
			'section_style_input',
			array(
				'label' => __( 'Search Input', 'neuroon-search' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'input_typography',
				'label'    => __( 'Typography', 'neuroon-search' ),
				'selector' => '{{WRAPPER}} .neuroon-widget-wrapper input[type="text"], {{WRAPPER}} .neuroon-widget-wrapper textarea',
			)
		);

		$this->add_control(
			'input_text_color',
			array(
				'label'     => __( 'Text Color', 'neuroon-search' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .neuroon-widget-wrapper input[type="text"], {{WRAPPER}} .neuroon-widget-wrapper textarea' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'input_placeholder_color',
			array(
				'label'     => __( 'Placeholder Color', 'neuroon-search' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .neuroon-widget-wrapper input::placeholder, {{WRAPPER}} .neuroon-widget-wrapper textarea::placeholder' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'input_background',
			array(
				'label'     => __( 'Background Color', 'neuroon-search' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .neuroon-widget-wrapper input[type="text"], {{WRAPPER}} .neuroon-widget-wrapper textarea' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'input_border',
				'label'    => __( 'Border', 'neuroon-search' ),
				'selector' => '{{WRAPPER}} .neuroon-widget-wrapper input[type="text"], {{WRAPPER}} .neuroon-widget-wrapper textarea',
			)
		);

		$this->add_responsive_control(
			'input_border_radius',
			array(
				'label'      => __( 'Border Radius', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper input[type="text"], {{WRAPPER}} .neuroon-widget-wrapper textarea' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'input_padding',
			array(
				'label'      => __( 'Padding', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper input[type="text"], {{WRAPPER}} .neuroon-widget-wrapper textarea' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// =========================================
		// TAB_STYLE - Buttons Style
		// =========================================
		$this->start_controls_section(
			'section_style_buttons',
			array(
				'label' => __( 'Buttons', 'neuroon-search' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'button_icon_color',
			array(
				'label'     => __( 'Icon Color', 'neuroon-search' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .neuroon-widget-wrapper button svg' => 'color: {{VALUE}}; fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_icon_hover_color',
			array(
				'label'     => __( 'Icon Hover Color', 'neuroon-search' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .neuroon-widget-wrapper button:hover svg' => 'color: {{VALUE}}; fill: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_size',
			array(
				'label'      => __( 'Button Size', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 64,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper button' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// =========================================
		// TAB_STYLE - Responsive / Width
		// =========================================
		$this->start_controls_section(
			'section_style_responsive',
			array(
				'label' => __( 'Width & Layout', 'neuroon-search' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'widget_width',
			array(
				'label'      => __( 'Width', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 1200,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
					'vw' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => '%',
					'size' => 100,
				),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'widget_max_width',
			array(
				'label'      => __( 'Max Width', 'neuroon-search' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 1600,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .neuroon-widget-wrapper' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'widget_alignment',
			array(
				'label'     => __( 'Alignment', 'neuroon-search' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => __( 'Left', 'neuroon-search' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => __( 'Center', 'neuroon-search' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => __( 'Right', 'neuroon-search' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'flex-start',
				'selectors' => array(
					'{{WRAPPER}}' => 'display: flex; justify-content: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();

		$atts = array(
			'theme'            => $settings['theme'],
			'locale'           => $settings['locale'],
			'layout'           => $settings['layout'],
			'placeholder'      => $settings['placeholder'],
			'primary_color'    => $settings['primary_color'],
			'results_per_page' => $settings['results_per_page'],
			'show_suggestions' => 'yes' === $settings['show_suggestions'],
			'show_filters'     => 'yes' === $settings['show_filters'],
			'show_voice'       => 'yes' === $settings['show_voice'],
			'show_image'       => 'yes' === $settings['show_image'],
			'show_ai'          => 'yes' === $settings['show_ai'],
			'show_comparison'  => 'yes' === $settings['show_comparison'],
			'show_prices'      => 'yes' === $settings['show_prices'],
			'show_brands'      => 'yes' === $settings['show_brands'],
		);

		// Widget_Manager already generates .neuroon-widget-wrapper div
		// Elementor style controls target {{WRAPPER}} .neuroon-widget-wrapper
		echo wp_kses( Neuroon_Widget_Manager::render( $atts ), Neuroon_Widget_Manager::get_allowed_html() );
	}

	protected function content_template() {
		?>
		<div class="neuroon-elementor-placeholder">
			<div class="neuroon-elementor-icon">
				<i class="eicon-search"></i>
			</div>
			<div class="neuroon-elementor-title"><?php esc_html_e( 'Neuroon Search', 'neuroon-search' ); ?></div>
			<div class="neuroon-elementor-description">
				<?php esc_html_e( 'Semantic search widget will appear here on the frontend.', 'neuroon-search' ); ?>
			</div>
			<div class="neuroon-elementor-settings">
				<span><?php esc_html_e( 'Theme:', 'neuroon-search' ); ?> {{ settings.theme }}</span>
				<span> | </span>
				<span><?php esc_html_e( 'Layout:', 'neuroon-search' ); ?> {{ settings.layout }}</span>
			</div>
		</div>
		<?php
	}

	public function get_style_depends() {
		if ( ! wp_style_is( 'neuroon-elementor-placeholder', 'registered' ) ) {
			wp_register_style(
				'neuroon-elementor-placeholder',
				NEUROON_PLUGIN_URL . 'assets/css/elementor-placeholder.css',
				array(),
				NEUROON_VERSION
			);
		}
		return array( 'neuroon-elementor-placeholder' );
	}
}
