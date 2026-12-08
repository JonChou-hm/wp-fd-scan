<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing Table widget — comparison column highlight, animated badge, feature icon list, monthly/yearly toggle.
 */
class Pricing_Table extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-pricing-table'; }
	public function get_title(): string {
		return esc_html__( 'Pricing Table', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-price-table'; }
	public function get_categories(): array {
		return array( 'xtra-marketing' ); }
	public function get_keywords(): array {
		return array( 'pricing', 'plan', 'table', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/pricing-table/'; }
	public function get_script_depends(): array {
		return array( 'xtra-pricing-table' ); }
	public function get_style_depends(): array {
		return array( 'xtra-pricing-table', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Pricing', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'plan_name',
			array(
				'label'   => esc_html__( 'Plan Name', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Pro Plan', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'badge_text',
			array(
				'label'       => esc_html__( 'Badge', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Popular', 'talindo-addons-for-elementor' ),
				'placeholder' => esc_html__( 'e.g. Best Value', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'is_featured',
			array(
				'label'        => esc_html__( 'Featured / Highlighted', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'billing_group',
			array(
				'label'       => esc_html__( 'Billing Switch Group', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => 'billing',
				'placeholder' => 'billing',
				'description' => esc_html__( 'Put a Content Switcher anywhere on the page and give it this same Group ID: its first state shows the monthly price, any other state shows the yearly price, on every Pricing Table that shares the ID (no custom code). Leave empty to never react to a switcher.', 'talindo-addons-for-elementor' ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'price_monthly',
			array(
				'label'   => esc_html__( 'Monthly Price', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '29',
			)
		);

		$this->add_control(
			'price_yearly',
			array(
				'label'   => esc_html__( 'Yearly Price', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '19',
			)
		);

		$this->add_control(
			'currency',
			array(
				'label'   => esc_html__( 'Currency Symbol', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '$',
			)
		);

		$this->add_control(
			'period_monthly',
			array(
				'label'   => esc_html__( 'Monthly Period Label', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( '/mo', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'period_yearly',
			array(
				'label'   => esc_html__( 'Yearly Period Label', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( '/mo, billed yearly', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater = new \Elementor\Repeater();
		$repeater->add_control(
			'feature_text',
			array(
				'label'   => esc_html__( 'Feature', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Feature item', 'talindo-addons-for-elementor' ),
			)
		);
		$repeater->add_control(
			'feature_included',
			array(
				'label'        => esc_html__( 'Included', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'features',
			array(
				'label'       => esc_html__( 'Features', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'feature_text'     => esc_html__( '10 Projects', 'talindo-addons-for-elementor' ),
						'feature_included' => 'yes',
					),
					array(
						'feature_text'     => esc_html__( '50 GB Storage', 'talindo-addons-for-elementor' ),
						'feature_included' => 'yes',
					),
					array(
						'feature_text'     => esc_html__( 'Priority Support', 'talindo-addons-for-elementor' ),
						'feature_included' => 'yes',
					),
					array(
						'feature_text'     => esc_html__( 'White Label', 'talindo-addons-for-elementor' ),
						'feature_included' => '',
					),
				),
				'title_field' => '{{ feature_text }}',
			)
		);

		$this->add_control(
			'btn_text',
			array(
				'label'     => esc_html__( 'Button Text', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => esc_html__( 'Get Started', 'talindo-addons-for-elementor' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'btn_url',
			array(
				'label'   => esc_html__( 'Button URL', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
				'default' => array( 'url' => '#' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => esc_html__( 'Accent Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array(
					'{{WRAPPER}} .xtra-pricing--featured'   => 'border-color: {{VALUE}}',
					'{{WRAPPER}} .xtra-pricing__badge'      => 'background-color: {{VALUE}}',
					'{{WRAPPER}} .xtra-pricing__btn'        => 'background-color: {{VALUE}}',
					'{{WRAPPER}} .xtra-pricing__price-wrap' => 'color: {{VALUE}}',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'      => 'card_bg',
				'types'     => array( 'classic', 'gradient' ),
				'selector'  => '{{WRAPPER}} .xtra-pricing',
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .xtra-pricing',
			)
		);

		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-pricing' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .xtra-pricing',
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-pricing' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Typography style.
		$this->start_controls_section(
			'section_style_typography',
			array(
				'label' => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'plan_name_heading',
			array(
				'label' => esc_html__( 'Plan Name', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'plan_typography',
				'selector' => '{{WRAPPER}} .xtra-pricing__name',
			)
		);

		$this->add_control(
			'plan_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__name' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'price_heading',
			array(
				'label'     => esc_html__( 'Price', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'price_typography',
				'selector' => '{{WRAPPER}} .xtra-pricing__amount',
			)
		);

		$this->add_control(
			'price_color',
			array(
				'label'     => esc_html__( 'Amount Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__amount' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'currency_color',
			array(
				'label'     => esc_html__( 'Currency Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__currency' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'period_heading',
			array(
				'label'     => esc_html__( 'Period', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'period_typography',
				'selector' => '{{WRAPPER}} .xtra-pricing__period',
			)
		);

		$this->add_control(
			'period_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__period' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'feature_heading',
			array(
				'label'     => esc_html__( 'Feature List', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'feature_typography',
				'selector' => '{{WRAPPER}} .xtra-pricing__feature',
			)
		);

		$this->add_control(
			'feature_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__feature' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'feature_icon_inc_color',
			array(
				'label'     => esc_html__( 'Included Icon Color (✓)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#10B981',
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__feature:not(.xtra-pricing__feature--excluded) .xtra-pricing__feature-icon' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'feature_icon_exc_color',
			array(
				'label'     => esc_html__( 'Excluded Icon Color (✗)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#9CA3AF',
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__feature--excluded .xtra-pricing__feature-icon' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();

		// Badge style.
		$this->start_controls_section(
			'section_style_badge',
			array(
				'label' => esc_html__( 'Featured Badge', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'badge_typography',
				'selector' => '{{WRAPPER}} .xtra-pricing__badge',
			)
		);

		$this->add_control(
			'badge_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__badge' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'badge_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-pricing__badge' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'badge_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-pricing__badge' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Button style.
		$this->start_controls_section(
			'section_style_btn',
			array(
				'label' => esc_html__( 'Button', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'btn_typography',
				'selector' => '{{WRAPPER}} .xtra-pricing__btn',
			)
		);

		$this->start_controls_tabs( 'btn_tabs' );

		$this->start_controls_tab(
			'btn_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__btn' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'btn_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__btn:hover' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'btn_text_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-pricing__btn:hover' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'      => 'btn_border',
				'selector'  => '{{WRAPPER}} .xtra-pricing__btn',
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-pricing__btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-pricing__btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_control(
			'btn_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.3, 'unit' => 's' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-pricing__btn' => 'transition: all {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings    = $this->get_settings_for_display();
		$is_featured = 'yes' === $settings['is_featured'];
		$widget_id   = $this->get_id();

		$this->add_render_attribute( 'card', 'class', array( 'xtra-pricing', $is_featured ? 'xtra-pricing--featured' : '' ) );

		// Billing sync: the Content Switcher with this Group ID drives the monthly/yearly price (see index.js).
		$billing_group = sanitize_key( (string) ( $settings['billing_group'] ?? '' ) );
		if ( '' !== $billing_group ) {
			$this->add_render_attribute( 'card', 'data-billing-group', $billing_group );
		}

		if ( ! empty( $settings['btn_url']['url'] ) ) {
			$this->add_link_attributes( 'btn', $settings['btn_url'] );
		}
		$this->add_render_attribute( 'btn', 'class', 'xtra-pricing__btn xtra-focusable' );
		?>
		<div <?php $this->print_render_attribute_string( 'card' ); ?>>
			<?php if ( ! empty( $settings['badge_text'] ) && $is_featured ) : ?>
				<div class="xtra-pricing__badge"><?php echo esc_html( $settings['badge_text'] ); ?></div>
			<?php endif; ?>

			<div class="xtra-pricing__header">
				<h3 class="xtra-pricing__name"><?php echo esc_html( $settings['plan_name'] ); ?></h3>
			</div>

			<div class="xtra-pricing__price-wrap">
				<span class="xtra-pricing__currency"><?php echo esc_html( $settings['currency'] ); ?></span>
				<span class="xtra-pricing__amount xtra-pricing__amount--monthly"><?php echo esc_html( $settings['price_monthly'] ); ?></span>
				<span class="xtra-pricing__amount xtra-pricing__amount--yearly" hidden><?php echo esc_html( $settings['price_yearly'] ); ?></span>
				<span class="xtra-pricing__period xtra-pricing__period--monthly"><?php echo esc_html( $settings['period_monthly'] ); ?></span>
				<span class="xtra-pricing__period xtra-pricing__period--yearly" hidden><?php echo esc_html( $settings['period_yearly'] ); ?></span>
			</div>

			<ul class="xtra-pricing__features">
				<?php
				foreach ( $settings['features'] as $feature ) :
					$included = 'yes' === $feature['feature_included'];
					?>
					<li class="xtra-pricing__feature<?php echo $included ? '' : ' xtra-pricing__feature--excluded'; ?>">
						<span class="xtra-pricing__feature-icon" aria-hidden="true"><?php echo $included ? '✓' : '✗'; ?></span>
						<?php echo esc_html( $feature['feature_text'] ); ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<a <?php $this->print_render_attribute_string( 'btn' ); ?>><?php echo esc_html( $settings['btn_text'] ); ?></a>
		</div>
		<?php
	}
}
