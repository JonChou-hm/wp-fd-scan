<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Smart Tabs widget — horizontal/vertical/accordion in one widget, icon+badge on tabs, URL hash linking.
 */
class Smart_Tabs extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-smart-tabs'; }
	public function get_title(): string {
		return esc_html__( 'Smart Tabs', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-tabs'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'tabs', 'accordion', 'toggle', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/smart-tabs/'; }
	public function get_script_depends(): array {
		return array( 'xtra-smart-tabs' ); }
	public function get_style_depends(): array {
		return array( 'xtra-smart-tabs', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Tabs', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'tabs_type',
			array(
				'label'   => esc_html__( 'Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'horizontal',
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal', 'talindo-addons-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical', 'talindo-addons-for-elementor' ),
					'accordion'  => esc_html__( 'Accordion', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'hash_linking',
			array(
				'label'        => esc_html__( 'URL Hash Linking', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Allow linking directly to a tab via URL hash.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'tab_title',
			array(
				'label'   => esc_html__( 'Tab Title', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Tab', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'tab_icon',
			array(
				'label' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);

		$repeater->add_control(
			'tab_badge',
			array(
				'label'       => esc_html__( 'Badge', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'e.g. New', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'tab_content',
			array(
				'label'   => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::WYSIWYG,
				'default' => esc_html__( 'Tab content goes here.', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'tabs',
			array(
				'label'       => esc_html__( 'Tab Items', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'tab_title'   => esc_html__( 'Tab One', 'talindo-addons-for-elementor' ),
						'tab_content' => esc_html__( 'Content for tab one.', 'talindo-addons-for-elementor' ),
					),
					array(
						'tab_title'   => esc_html__( 'Tab Two', 'talindo-addons-for-elementor' ),
						'tab_content' => esc_html__( 'Content for tab two.', 'talindo-addons-for-elementor' ),
					),
					array(
						'tab_title'   => esc_html__( 'Tab Three', 'talindo-addons-for-elementor' ),
						'tab_content' => esc_html__( 'Content for tab three.', 'talindo-addons-for-elementor' ),
					),
				),
				'title_field' => '{{ tab_title }}',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Tabs Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'nav_bar_bg',
				'label'    => esc_html__( 'Nav Bar Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-smart-tabs__nav',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'nav_bar_border',
				'selector' => '{{WRAPPER}} .xtra-smart-tabs__nav',
			)
		);

		$this->add_control(
			'nav_line_color',
			array(
				'label'     => esc_html__( 'Nav Line Color', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'The rule under the tab row (beside it in the vertical layout).', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#E5E7EB',
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs' => '--xtra-tabs-line-color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'nav_line_width',
			array(
				'label'      => esc_html__( 'Nav Line Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 10 ) ),
				'default'    => array(
					'size' => 2,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs' => '--xtra-tabs-line-w: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'tab_indicator_width',
			array(
				'label'       => esc_html__( 'Active Indicator Thickness', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Leave empty to match the nav line width (minimum 2px).', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 10 ) ),
				'selectors'   => array( '{{WRAPPER}} .xtra-smart-tabs' => '--xtra-tabs-ind-w: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'tab_icon_size',
			array(
				'label'      => esc_html__( 'Tab Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array( 'min' => 8, 'max' => 64 ),
					'em' => array( 'min' => 0.5, 'max' => 4, 'step' => 0.1 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-smart-tabs__tab-icon'     => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-smart-tabs__tab-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'nav_bar_radius',
			array(
				'label'      => esc_html__( 'Nav Bar Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__nav' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'nav_padding',
			array(
				'label'      => esc_html__( 'Nav Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__nav' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'separator'  => 'after',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'tab_typography',
				'selector' => '{{WRAPPER}} .xtra-smart-tabs__nav-item',
			)
		);

		$this->start_controls_tabs( 'tab_item_tabs' );

		$this->start_controls_tab(
			'tab_item_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'tab_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'tab_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_item_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'tab_text_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item:hover' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'tab_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item:hover' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_item_active',
			array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'active_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array(
					'{{WRAPPER}} .xtra-smart-tabs__nav-item.is-active' => 'color: {{VALUE}}; border-color: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'tab_bg_active',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item.is-active' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'tab_padding',
			array(
				'label'      => esc_html__( 'Tab Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'tab_radius',
			array(
				'label'      => esc_html__( 'Tab Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_control(
			'tab_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.25, 'unit' => 's' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__nav-item' => 'transition: all {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Badge style.
		$this->start_controls_section(
			'section_style_badge',
			array(
				'label' => esc_html__( 'Tab Badge', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'badge_typography',
				'selector' => '{{WRAPPER}} .xtra-smart-tabs__badge',
			)
		);

		$this->add_control(
			'badge_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__badge' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'badge_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__badge' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'badge_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__badge' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'badge_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__badge' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Content panel style.
		$this->start_controls_section(
			'section_style_content',
			array(
				'label' => esc_html__( 'Content Panel', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'panel_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-smart-tabs__content',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'panel_border',
				'selector' => '{{WRAPPER}} .xtra-smart-tabs__content',
			)
		);

		$this->add_responsive_control(
			'panel_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__content' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'panel_shadow',
				'selector' => '{{WRAPPER}} .xtra-smart-tabs__content',
			)
		);

		$this->add_responsive_control(
			'panel_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-tabs__panel' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'      => 'content_typography',
				'label'     => esc_html__( 'Content Typography', 'talindo-addons-for-elementor' ),
				'selector'  => '{{WRAPPER}} .xtra-smart-tabs__panel',
				'separator' => 'before',
			)
		);

		$this->add_control(
			'content_color',
			array(
				'label'     => esc_html__( 'Content Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-smart-tabs__panel' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings  = $this->get_settings_for_display();
		$type      = sanitize_html_class( $settings['tabs_type'] );
		$hash_link = 'yes' === $settings['hash_linking'];
		$widget_id = $this->get_id();

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'          => array( 'xtra-smart-tabs', 'xtra-smart-tabs--' . $type ),
				'data-type'      => esc_attr( $type ),
				'data-hash'      => $hash_link ? 'yes' : 'no',
				'data-widget-id' => esc_attr( $widget_id ),
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-smart-tabs__nav" role="tablist">
				<?php
				foreach ( $settings['tabs'] as $index => $tab ) :
					$tab_id   = 'xtra-tab-' . $widget_id . '-' . $index;
					$is_first = 0 === $index;
					?>
					<button
						class="xtra-smart-tabs__nav-item<?php echo $is_first ? ' is-active' : ''; ?>"
						role="tab"
						aria-selected="<?php echo $is_first ? 'true' : 'false'; ?>"
						aria-controls="<?php echo esc_attr( $tab_id ); ?>"
						data-tab="<?php echo esc_attr( $index ); ?>"
						<?php if ( $hash_link && ! empty( $tab['tab_title'] ) ) : ?>
							data-hash="<?php echo esc_attr( sanitize_title( $tab['tab_title'] ) ); ?>"
						<?php endif; ?>
					>
						<?php if ( ! empty( $tab['tab_icon']['value'] ) ) : ?>
							<span class="xtra-smart-tabs__tab-icon">
								<?php \Elementor\Icons_Manager::render_icon( $tab['tab_icon'], array( 'aria-hidden' => 'true' ) ); ?>
							</span>
						<?php endif; ?>
						<?php echo esc_html( $tab['tab_title'] ); ?>
						<?php if ( ! empty( $tab['tab_badge'] ) ) : ?>
							<span class="xtra-smart-tabs__badge"><?php echo esc_html( $tab['tab_badge'] ); ?></span>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>

			<div class="xtra-smart-tabs__content">
				<?php
				foreach ( $settings['tabs'] as $index => $tab ) :
					$tab_id   = 'xtra-tab-' . $widget_id . '-' . $index;
					$is_first = 0 === $index;
					?>
					<div
						id="<?php echo esc_attr( $tab_id ); ?>"
						class="xtra-smart-tabs__panel<?php echo $is_first ? ' is-active' : ''; ?>"
						role="tabpanel"
						aria-labelledby="<?php echo esc_attr( $tab_id ); ?>"
						<?php
						if ( ! $is_first ) :
							?>
							hidden<?php endif; ?>
					>
						<?php echo wp_kses_post( $tab['tab_content'] ); ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
