<?php
/**
 * Nav Menu Widget
 *
 * Elementor widget for displaying WordPress navigation menus with mobile toggle.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

/**
 * Class NavMenuWidget
 *
 * Nav menu widget for Elementor.
 */
class NavMenuWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-nav-menu';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Nav Menu', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-nav-menu';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'nav', 'menu', 'navigation', 'hamburger' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Get available WordPress menus.
	 *
	 * @return array<int|string, string>
	 */
	private function get_available_menus(): array {
		$menus   = wp_get_nav_menus();
		$options = array();

		if ( ! empty( $menus ) ) {
			foreach ( $menus as $menu ) {
				$options[ $menu->term_id ] = $menu->name;
			}
		}

		return $options;
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_menu_content_controls();
		$this->register_mobile_content_controls();
		$this->register_submenu_content_controls();
		$this->register_menu_items_style_controls();
		$this->register_pointer_style_controls();
		$this->register_dropdown_style_controls();
		$this->register_toggle_style_controls();
		$this->register_mobile_menu_style_controls();
	}

	/**
	 * Register menu content controls.
	 *
	 * @return void
	 */
	private function register_menu_content_controls(): void {
		$this->start_controls_section(
			'section_menu',
			array(
				'label' => esc_html__( 'Menu', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$menus = $this->get_available_menus();

		if ( empty( $menus ) ) {
			$this->add_control(
				'menu_notice',
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => '<strong>' . esc_html__( 'No menus found.', 'sweipe-widgets-for-elementor' ) . '</strong><br>' .
						sprintf(
							/* translators: %s: Link to create menu */
							esc_html__( 'Go to the %s to create one.', 'sweipe-widgets-for-elementor' ),
							sprintf(
								'<a href="%s" target="_blank">%s</a>',
								admin_url( 'nav-menus.php?action=edit&menu=0' ),
								esc_html__( 'Menus screen', 'sweipe-widgets-for-elementor' )
							)
						),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
				)
			);
		} else {
			$this->add_control(
				'menu',
				array(
					'label'   => esc_html__( 'Menu', 'sweipe-widgets-for-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'options' => $menus,
					'default' => array_key_first( $menus ),
				)
			);
		}

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'horizontal',
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal', 'sweipe-widgets-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical', 'sweipe-widgets-for-elementor' ),
					'dropdown'   => esc_html__( 'Dropdown', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'    => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'  => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'   => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
					'justify' => array(
						'title' => esc_html__( 'Justify', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-justify',
					),
				),
				'default'   => 'left',
				'condition' => array(
					'layout!' => 'dropdown',
				),
			)
		);

		$this->add_control(
			'pointer',
			array(
				'label'     => esc_html__( 'Pointer', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'underline',
				'options'   => array(
					'none'        => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'underline'   => esc_html__( 'Underline', 'sweipe-widgets-for-elementor' ),
					'overline'    => esc_html__( 'Overline', 'sweipe-widgets-for-elementor' ),
					'double-line' => esc_html__( 'Double Line', 'sweipe-widgets-for-elementor' ),
					'framed'      => esc_html__( 'Framed', 'sweipe-widgets-for-elementor' ),
					'background'  => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'layout!' => 'dropdown',
				),
			)
		);

		$this->add_control(
			'animation',
			array(
				'label'     => esc_html__( 'Animation', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'fade',
				'options'   => array(
					'none'  => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'fade'  => esc_html__( 'Fade', 'sweipe-widgets-for-elementor' ),
					'slide' => esc_html__( 'Slide', 'sweipe-widgets-for-elementor' ),
					'grow'  => esc_html__( 'Grow', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'pointer!' => 'none',
					'layout!'  => 'dropdown',
				),
			)
		);

		$this->add_control(
			'submenu_indicator',
			array(
				'label'            => esc_html__( 'Submenu Indicator', 'sweipe-widgets-for-elementor' ),
				'type'             => Controls_Manager::ICONS,
				'default'          => array(
					'value'   => 'eicon-chevron-down',
					'library' => 'eicons',
				),
				'skin'             => 'inline',
				'label_block'      => false,
				'exclude_inline_options' => array( 'svg' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register mobile menu content controls.
	 *
	 * @return void
	 */
	private function register_mobile_content_controls(): void {
		$this->start_controls_section(
			'section_mobile',
			array(
				'label' => esc_html__( 'Mobile Menu', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'breakpoint',
			array(
				'label'   => esc_html__( 'Breakpoint', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'tablet',
				'options' => array(
					'none'   => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'mobile' => esc_html__( 'Mobile (< 768px)', 'sweipe-widgets-for-elementor' ),
					'tablet' => esc_html__( 'Tablet (< 1024px)', 'sweipe-widgets-for-elementor' ),
					'custom' => esc_html__( 'Custom', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'custom_breakpoint',
			array(
				'label'     => esc_html__( 'Custom Breakpoint (px)', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 1024,
				'min'       => 320,
				'max'       => 2560,
				'condition' => array(
					'breakpoint' => 'custom',
				),
			)
		);

		$this->add_control(
			'toggle_type',
			array(
				'label'     => esc_html__( 'Toggle Type', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'hamburger',
				'options'   => array(
					'hamburger'      => esc_html__( 'Hamburger', 'sweipe-widgets-for-elementor' ),
					'text'           => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
					'hamburger_text' => esc_html__( 'Hamburger + Text', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'breakpoint!' => 'none',
				),
			)
		);

		$this->add_control(
			'toggle_text',
			array(
				'label'     => esc_html__( 'Toggle Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Menu', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'breakpoint!'  => 'none',
					'toggle_type!' => 'hamburger',
				),
			)
		);

		$this->add_responsive_control(
			'toggle_alignment',
			array(
				'label'     => esc_html__( 'Toggle Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'default'   => 'left',
				'condition' => array(
					'breakpoint!' => 'none',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-nav-toggle-wrapper]' => 'justify-content: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'left'   => 'flex-start',
					'center' => 'center',
					'right'  => 'flex-end',
				),
			)
		);

		$this->add_control(
			'full_width_mobile',
			array(
				'label'        => esc_html__( 'Full Width Mobile Menu', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'breakpoint!' => 'none',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register submenu content controls.
	 *
	 * @return void
	 */
	private function register_submenu_content_controls(): void {
		$this->start_controls_section(
			'section_submenu',
			array(
				'label' => esc_html__( 'Submenu', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'submenu_position',
			array(
				'label'     => esc_html__( 'Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'below',
				'options'   => array(
					'below' => esc_html__( 'Below', 'sweipe-widgets-for-elementor' ),
					'side'  => esc_html__( 'Side', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'layout' => 'vertical',
				),
			)
		);

		$this->add_control(
			'submenu_open_on',
			array(
				'label'   => esc_html__( 'Open On', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'hover',
				'options' => array(
					'hover' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
					'click' => esc_html__( 'Click', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'submenu_animation',
			array(
				'label'   => esc_html__( 'Entrance Animation', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'fade',
				'options' => array(
					'none'       => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'fade'       => esc_html__( 'Fade', 'sweipe-widgets-for-elementor' ),
					'slide-down' => esc_html__( 'Slide Down', 'sweipe-widgets-for-elementor' ),
					'slide-left' => esc_html__( 'Slide Left', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register menu items style controls.
	 *
	 * @return void
	 */
	private function register_menu_items_style_controls(): void {
		$this->start_controls_section(
			'section_style_menu_items',
			array(
				'label' => esc_html__( 'Menu Items', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'menu_typography',
				'selector' => '{{WRAPPER}} [data-nav-link]',
			)
		);

		$this->start_controls_tabs( 'menu_item_tabs' );

		// Normal state.
		$this->start_controls_tab(
			'menu_item_normal',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'menu_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-link]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'menu_bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-link]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		// Hover state.
		$this->start_controls_tab(
			'menu_item_hover',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'menu_text_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-link]:hover, {{WRAPPER}} [data-nav-item]:hover > [data-nav-link]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'menu_bg_color_hover',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-link]:hover, {{WRAPPER}} [data-nav-item]:hover > [data-nav-link]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		// Active state.
		$this->start_controls_tab(
			'menu_item_active',
			array(
				'label' => esc_html__( 'Active', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'menu_text_color_active',
			array(
				'label'     => esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-link][data-active], {{WRAPPER}} [data-nav-item][data-current] > [data-nav-link]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'menu_bg_color_active',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-link][data-active], {{WRAPPER}} [data-nav-item][data-current] > [data-nav-link]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'menu_item_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'separator'  => 'before',
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-link]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'menu_item_spacing',
			array(
				'label'      => esc_html__( 'Item Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
					'em' => array(
						'min' => 0,
						'max' => 5,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-menu]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'menu_item_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-link]' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register pointer style controls.
	 *
	 * @return void
	 */
	private function register_pointer_style_controls(): void {
		$this->start_controls_section(
			'section_style_pointer',
			array(
				'label'     => esc_html__( 'Pointer', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'pointer!' => 'none',
					'layout!'  => 'dropdown',
				),
			)
		);

		$this->add_control(
			'pointer_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-link]::before, {{WRAPPER}} [data-nav-link]::after' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} [data-sweipe-widget="nav-menu"][data-pointer="framed"] [data-nav-link]::before' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'pointer_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 10,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="nav-menu"]' => '--nav-pointer-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'pointer_offset',
			array(
				'label'      => esc_html__( 'Offset', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => -20,
						'max' => 20,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="nav-menu"]' => '--nav-pointer-offset: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register dropdown/submenu style controls.
	 *
	 * @return void
	 */
	private function register_dropdown_style_controls(): void {
		$this->start_controls_section(
			'section_style_dropdown',
			array(
				'label' => esc_html__( 'Dropdown', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'dropdown_bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-submenu]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_border_control( 'dropdown_border', '[data-nav-submenu]' );

		$this->add_border_radius_control(
			'dropdown_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-nav-submenu]'
		);

		$this->add_box_shadow_control( 'dropdown_box_shadow', '[data-nav-submenu]' );

		$this->add_responsive_control(
			'dropdown_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 400,
					),
					'em' => array(
						'min' => 5,
						'max' => 25,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-submenu]' => 'min-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'dropdown_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-submenu]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_heading( 'dropdown_items_heading', esc_html__( 'Dropdown Items', 'sweipe-widgets-for-elementor' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'dropdown_typography',
				'selector' => '{{WRAPPER}} [data-nav-submenu] [data-nav-link]',
			)
		);

		$this->start_controls_tabs( 'dropdown_item_tabs' );

		// Normal state.
		$this->start_controls_tab(
			'dropdown_item_normal',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'dropdown_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-submenu] [data-nav-link]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dropdown_item_bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-submenu] [data-nav-link]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		// Hover state.
		$this->start_controls_tab(
			'dropdown_item_hover',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'dropdown_text_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-submenu] [data-nav-link]:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dropdown_item_bg_color_hover',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-submenu] [data-nav-link]:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'dropdown_item_padding',
			array(
				'label'      => esc_html__( 'Item Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'separator'  => 'before',
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-submenu] [data-nav-link]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'dropdown_divider',
			array(
				'label'        => esc_html__( 'Divider', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'dropdown_divider_color',
			array(
				'label'     => esc_html__( 'Divider Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#e5e7eb',
				'condition' => array(
					'dropdown_divider' => 'yes',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-nav-submenu] [data-nav-item]:not(:last-child)' => 'border-bottom: 1px solid {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register toggle style controls.
	 *
	 * @return void
	 */
	private function register_toggle_style_controls(): void {
		$this->start_controls_section(
			'section_style_toggle',
			array(
				'label'     => esc_html__( 'Toggle', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'breakpoint!' => 'none',
				),
			)
		);

		$this->add_responsive_control(
			'toggle_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 16,
						'max' => 60,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 24,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-toggle]' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-hamburger] span' => 'height: calc({{SIZE}}{{UNIT}} / 12);',
				),
			)
		);

		$this->start_controls_tabs( 'toggle_tabs' );

		// Normal state.
		$this->start_controls_tab(
			'toggle_normal',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'toggle_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-toggle]' => 'color: {{VALUE}};',
					'{{WRAPPER}} [data-hamburger] span' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'toggle_bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-toggle]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		// Hover state.
		$this->start_controls_tab(
			'toggle_hover',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'toggle_color_hover',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-toggle]:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} [data-nav-toggle]:hover [data-hamburger] span' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'toggle_bg_color_hover',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-nav-toggle]:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_border_control( 'toggle_border', '[data-nav-toggle]' );

		$this->add_border_radius_control(
			'toggle_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-nav-toggle]'
		);

		$this->add_responsive_control(
			'toggle_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-toggle]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register mobile menu style controls.
	 *
	 * @return void
	 */
	private function register_mobile_menu_style_controls(): void {
		$this->start_controls_section(
			'section_style_mobile_menu',
			array(
				'label'     => esc_html__( 'Mobile Menu', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'breakpoint!' => 'none',
				),
			)
		);

		$this->add_control(
			'mobile_menu_bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="nav-menu"][data-mobile-active] [data-nav-menu]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'mobile_menu_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="nav-menu"][data-mobile-active] [data-nav-menu]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'mobile_item_spacing',
			array(
				'label'      => esc_html__( 'Item Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="nav-menu"][data-mobile-active] [data-nav-menu]' => 'gap: {{SIZE}}{{UNIT}};',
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
		$settings = $this->get_settings_for_display();
		$menus    = $this->get_available_menus();

		if ( empty( $menus ) ) {
			echo '<p>' . esc_html__( 'No menus available.', 'sweipe-widgets-for-elementor' ) . '</p>';
			return;
		}

		$menu_id   = $settings['menu'] ?? array_key_first( $menus );
		$layout    = $settings['layout'] ?? 'horizontal';
		$pointer   = $settings['pointer'] ?? 'underline';
		$animation = $settings['animation'] ?? 'fade';
		$alignment = $settings['alignment'] ?? 'left';

		$breakpoint        = $settings['breakpoint'] ?? 'tablet';
		$custom_breakpoint = $settings['custom_breakpoint'] ?? 1024;
		$toggle_type       = $settings['toggle_type'] ?? 'hamburger';
		$toggle_text       = $settings['toggle_text'] ?? esc_html__( 'Menu', 'sweipe-widgets-for-elementor' );
		$full_width_mobile = 'yes' === ( $settings['full_width_mobile'] ?? 'yes' );

		$submenu_open_on   = $settings['submenu_open_on'] ?? 'hover';
		$submenu_animation = $settings['submenu_animation'] ?? 'fade';
		$submenu_position  = $settings['submenu_position'] ?? 'below';

		$submenu_indicator      = $settings['submenu_indicator'] ?? array();
		$submenu_indicator_html = '';

		if ( ! empty( $submenu_indicator['value'] ) ) {
			if ( is_string( $submenu_indicator['value'] ) && strpos( $submenu_indicator['value'], 'eicon-' ) === 0 ) {
				$submenu_indicator_html = '<i class="' . esc_attr( $submenu_indicator['value'] ) . '"></i>';
			}
		}

		// Calculate actual breakpoint value.
		$breakpoint_value = 0;
		if ( 'mobile' === $breakpoint ) {
			$breakpoint_value = 768;
		} elseif ( 'tablet' === $breakpoint ) {
			$breakpoint_value = 1024;
		} elseif ( 'custom' === $breakpoint ) {
			$breakpoint_value = (int) $custom_breakpoint;
		}

		$nav_config = wp_json_encode(
			array(
				'breakpoint'        => $breakpoint_value,
				'submenuOpenOn'     => $submenu_open_on,
				'submenuAnimation'  => $submenu_animation,
				'fullWidthMobile'   => $full_width_mobile,
			)
		);

		?>
		<nav data-sweipe-widget="nav-menu"
			data-layout="<?php echo esc_attr( $layout ); ?>"
			data-pointer="<?php echo esc_attr( $pointer ); ?>"
			data-animation="<?php echo esc_attr( $animation ); ?>"
			data-alignment="<?php echo esc_attr( $alignment ); ?>"
			data-submenu-position="<?php echo esc_attr( $submenu_position ); ?>"
			data-nav-config="<?php echo esc_attr( $nav_config ); ?>">

			<?php if ( 'none' !== $breakpoint ) : ?>
				<div data-nav-toggle-wrapper>
					<button data-nav-toggle
						aria-label="<?php esc_attr_e( 'Toggle Menu', 'sweipe-widgets-for-elementor' ); ?>"
						aria-expanded="false"
						aria-controls="sweipe-nav-menu-<?php echo esc_attr( $this->get_id() ); ?>">
						<?php if ( 'hamburger' === $toggle_type || 'hamburger_text' === $toggle_type ) : ?>
							<span data-hamburger>
								<span></span>
								<span></span>
								<span></span>
							</span>
						<?php endif; ?>
						<?php if ( 'text' === $toggle_type || 'hamburger_text' === $toggle_type ) : ?>
							<span data-toggle-text><?php echo esc_html( $toggle_text ); ?></span>
						<?php endif; ?>
					</button>
				</div>
			<?php endif; ?>

			<?php
			wp_nav_menu(
				array(
					'menu'            => $menu_id,
					'container'       => false,
					'items_wrap'      => '<ul data-nav-menu role="menubar" id="sweipe-nav-menu-' . esc_attr( $this->get_id() ) . '">%3$s</ul>',
					'depth'           => 3,
					'fallback_cb'     => false,
					'link_before'     => '<span data-nav-link-text>',
					'link_after'      => '</span>' . $submenu_indicator_html,
					'walker'          => new NavMenuWalker(),
				)
			);
			?>
		</nav>
		<?php
	}
}

/**
 * Custom Walker for Nav Menu Widget
 *
 * Adds proper data attributes to menu items.
 */
class NavMenuWalker extends \Walker_Nav_Menu {

	/**
	 * Starts the element output.
	 *
	 * @param string   $output Used to append additional content.
	 * @param \WP_Post $item   Menu item data object.
	 * @param int      $depth  Depth of menu item.
	 * @param object   $args   An object of wp_nav_menu() arguments.
	 * @param int      $id     Current item ID.
	 * @return void
	 */
	public function start_el( &$output, $item, $depth = 0, $args = null, $id = 0 ): void {
		$classes   = empty( $item->classes ) ? array() : (array) $item->classes;
		$has_child = in_array( 'menu-item-has-children', $classes, true );
		$is_current = in_array( 'current-menu-item', $classes, true ) ||
			in_array( 'current-menu-ancestor', $classes, true ) ||
			in_array( 'current-menu-parent', $classes, true );

		$atts = array();
		$atts['data-nav-item'] = '';

		if ( $has_child ) {
			$atts['data-has-submenu'] = '';
			$atts['aria-haspopup']    = 'true';
		}

		if ( $is_current ) {
			$atts['data-current'] = '';
		}

		$atts['class'] = implode( ' ', $classes );
		$atts['id']    = 'menu-item-' . $item->ID;

		$attributes = '';
		foreach ( $atts as $attr => $value ) {
			if ( '' === $value ) {
				$attributes .= ' ' . esc_attr( $attr );
			} else {
				$attributes .= sprintf( ' %s="%s"', esc_attr( $attr ), esc_attr( $value ) );
			}
		}

		$output .= '<li' . $attributes . '>';

		// Build the link.
		$link_atts = array();
		$link_atts['href']          = ! empty( $item->url ) ? $item->url : '#';
		$link_atts['data-nav-link'] = '';

		if ( $is_current ) {
			$link_atts['data-active'] = '';
			$link_atts['aria-current'] = 'page';
		}

		if ( ! empty( $item->target ) ) {
			$link_atts['target'] = $item->target;
		}

		if ( ! empty( $item->xfn ) ) {
			$link_atts['rel'] = $item->xfn;
		}

		if ( ! empty( $item->attr_title ) ) {
			$link_atts['title'] = $item->attr_title;
		}

		$link_attributes = '';
		foreach ( $link_atts as $attr => $value ) {
			if ( '' === $value ) {
				$link_attributes .= ' ' . esc_attr( $attr );
			} else {
				$link_attributes .= sprintf( ' %s="%s"', esc_attr( $attr ), esc_attr( $value ) );
			}
		}

		$title = apply_filters( 'the_title', $item->title, $item->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, applied as Walker_Nav_Menu does.

		// @phpstan-ignore-next-line
		$link_before = $args->link_before ?? '';
		// @phpstan-ignore-next-line
		$link_after = $args->link_after ?? '';

		// Only add indicator if item has children.
		if ( ! $has_child ) {
			// Remove indicator from link_after if no children.
			$link_after = '<span data-nav-link-text>';
			$link_before = '</span>';
		} else {
			// Wrap indicator in span.
			$indicator_html = '';
			if ( strpos( $link_after, '<i class=' ) !== false ) {
				preg_match( '/<i class="[^"]+"><\/i>/', $link_after, $matches );
				if ( ! empty( $matches[0] ) ) {
					$indicator_html = '<span data-submenu-indicator>' . $matches[0] . '</span>';
				}
				$link_after = preg_replace( '/<i class="[^"]+"><\/i>/', '', $link_after );
			}
			$link_after .= $indicator_html;
		}

		$output .= '<a' . $link_attributes . '>' . $link_before . esc_html( $title ) . $link_after . '</a>';
	}

	/**
	 * Starts the list before the elements are added.
	 *
	 * @param string   $output Used to append additional content.
	 * @param int      $depth  Depth of menu item.
	 * @param object   $args   An object of wp_nav_menu() arguments.
	 * @return void
	 */
	public function start_lvl( &$output, $depth = 0, $args = null ): void {
		$output .= '<ul data-nav-submenu role="menu">';
	}

	/**
	 * Ends the list after the elements are added.
	 *
	 * @param string   $output Used to append additional content.
	 * @param int      $depth  Depth of menu item.
	 * @param object   $args   An object of wp_nav_menu() arguments.
	 * @return void
	 */
	public function end_lvl( &$output, $depth = 0, $args = null ): void {
		$output .= '</ul>';
	}

	/**
	 * Ends the element output.
	 *
	 * @param string   $output Used to append additional content.
	 * @param \WP_Post $item   Menu item data object.
	 * @param int      $depth  Depth of menu item.
	 * @param object   $args   An object of wp_nav_menu() arguments.
	 * @return void
	 */
	public function end_el( &$output, $item, $depth = 0, $args = null ): void {
		$output .= '</li>';
	}
}
