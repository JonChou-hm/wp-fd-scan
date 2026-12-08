<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CTA Banner widget — full-width/card/inline modes, urgency timer option.
 */
class Cta_Banner extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-cta-banner'; }
	public function get_title(): string {
		return esc_html__( 'CTA Banner', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-call-to-action'; }
	public function get_categories(): array {
		return array( 'xtra-marketing' ); }
	public function get_keywords(): array {
		return array( 'cta', 'banner', 'call to action', 'button', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/cta-banner/'; }
	public function get_script_depends(): array {
		return array( 'xtra-cta-banner' ); }
	public function get_style_depends(): array {
		return array( 'xtra-cta-banner', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'banner_mode',
			array(
				'label'   => esc_html__( 'Banner Mode', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'card',
				'options' => array(
					'full-width' => esc_html__( 'Full Width', 'talindo-addons-for-elementor' ),
					'card'       => esc_html__( 'Card', 'talindo-addons-for-elementor' ),
					'inline'     => esc_html__( 'Inline', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'heading',
			array(
				'label'       => esc_html__( 'Heading', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Ready to Get Started?', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Join thousands of happy users. Start your free trial today.', 'talindo-addons-for-elementor' ),
				'rows'    => 3,
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'primary_btn_text',
			array(
				'label'     => esc_html__( 'Primary Button', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => esc_html__( 'Get Started Free', 'talindo-addons-for-elementor' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'primary_btn_url',
			array(
				'label'   => esc_html__( 'Primary URL', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
				'default' => array( 'url' => '#' ),
			)
		);

		$this->add_control(
			'secondary_btn_text',
			array(
				'label'   => esc_html__( 'Secondary Button (optional)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'secondary_btn_url',
			array(
				'label'   => esc_html__( 'Secondary URL', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'background_image',
			array(
				'label'     => esc_html__( 'Background Image', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'separator' => 'before',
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

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'           => 'banner_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-cta-banner',
				'fields_options' => array(
					'background' => array( 'default' => 'gradient' ),
					'color'      => array( 'default' => '#7C3AED' ),
					'color_b'    => array( 'default' => '#EC4899' ),
				),
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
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
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__body' => 'text-align: {{VALUE}}; align-items: {{VALUE === "center" ? "center" : ( "right" === "{{VALUE}}" ? "flex-end" : "flex-start" )}}' ),
			)
		);

		$this->add_control(
			'heading_color',
			array(
				'label'     => esc_html__( 'Heading Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__heading' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'heading_typography',
				'selector' => '{{WRAPPER}} .xtra-cta-banner__heading',
			)
		);

		$this->add_control(
			'desc_heading_ctrl',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'desc_typography',
				'selector' => '{{WRAPPER}} .xtra-cta-banner__desc',
			)
		);

		$this->add_control(
			'desc_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(255,255,255,0.85)',
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__desc' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();

		// Banner container style.
		$this->start_controls_section(
			'section_style_banner',
			array(
				'label' => esc_html__( 'Banner', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'banner_border',
				'selector' => '{{WRAPPER}} .xtra-cta-banner',
			)
		);

		$this->add_responsive_control(
			'banner_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cta-banner' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; overflow: hidden;' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'banner_shadow',
				'selector' => '{{WRAPPER}} .xtra-cta-banner',
			)
		);

		$this->add_responsive_control(
			'banner_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cta-banner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Buttons style.
		$this->start_controls_section(
			'section_style_buttons',
			array(
				'label' => esc_html__( 'Buttons', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'btn_typography',
				'selector' => '{{WRAPPER}} .xtra-cta-banner__btn',
			)
		);

		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cta-banner__btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cta-banner__btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_control(
			'primary_btn_heading',
			array(
				'label'     => esc_html__( 'Primary Button', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->start_controls_tabs( 'primary_btn_tabs' );

		$this->start_controls_tab(
			'primary_btn_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'primary_btn_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--primary' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'primary_btn_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--primary' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'primary_btn_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'primary_btn_text_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--primary:hover' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'primary_btn_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--primary:hover' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_control(
			'secondary_btn_heading',
			array(
				'label'     => esc_html__( 'Secondary Button', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->start_controls_tabs( 'secondary_btn_tabs' );

		$this->start_controls_tab(
			'secondary_btn_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'secondary_btn_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--secondary' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'secondary_btn_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--secondary' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'secondary_btn_border',
				'selector' => '{{WRAPPER}} .xtra-cta-banner__btn--secondary',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'secondary_btn_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'secondary_btn_text_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--secondary:hover' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'secondary_btn_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cta-banner__btn--secondary:hover' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_control(
			'btn_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.3, 'unit' => 's' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cta-banner__btn' => 'transition: all {{SIZE}}{{UNIT}}' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$mode     = sanitize_html_class( $settings['banner_mode'] );

		$bg_img_style = '';
		$bg_url = \Xtra\Addons\Css::url( $settings['background_image']['url'] ?? '' );
		if ( '' !== $bg_url ) {
			$bg_img_style = 'background-image:' . $bg_url;
		}

		$this->add_render_attribute(
			'banner',
			array(
				'class' => array( 'xtra-cta-banner', 'xtra-cta-banner--' . $mode ),
				'style' => $bg_img_style,
			)
		);

		if ( ! empty( $settings['primary_btn_url']['url'] ) ) {
			$this->add_link_attributes( 'primary_btn', $settings['primary_btn_url'] );
		}
		$this->add_render_attribute( 'primary_btn', 'class', 'xtra-cta-banner__btn xtra-cta-banner__btn--primary xtra-focusable' );

		if ( ! empty( $settings['secondary_btn_url']['url'] ) ) {
			$this->add_link_attributes( 'secondary_btn', $settings['secondary_btn_url'] );
		}
		$this->add_render_attribute( 'secondary_btn', 'class', 'xtra-cta-banner__btn xtra-cta-banner__btn--secondary xtra-focusable' );
		?>
		<div <?php $this->print_render_attribute_string( 'banner' ); ?>>
			<div class="xtra-cta-banner__body">
				<?php if ( ! empty( $settings['heading'] ) ) : ?>
					<h2 class="xtra-cta-banner__heading"><?php echo esc_html( $settings['heading'] ); ?></h2>
				<?php endif; ?>

				<?php if ( ! empty( $settings['description'] ) ) : ?>
					<p class="xtra-cta-banner__desc"><?php echo esc_html( $settings['description'] ); ?></p>
				<?php endif; ?>

				<div class="xtra-cta-banner__actions">
					<?php if ( ! empty( $settings['primary_btn_text'] ) ) : ?>
						<a <?php $this->print_render_attribute_string( 'primary_btn' ); ?>>
							<?php echo esc_html( $settings['primary_btn_text'] ); ?>
						</a>
					<?php endif; ?>

					<?php if ( ! empty( $settings['secondary_btn_text'] ) ) : ?>
						<a <?php $this->print_render_attribute_string( 'secondary_btn' ); ?>>
							<?php echo esc_html( $settings['secondary_btn_text'] ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
