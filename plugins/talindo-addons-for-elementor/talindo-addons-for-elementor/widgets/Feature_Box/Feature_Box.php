<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feature Box widget — icon box with 8 layout presets, hover flip 3D card option.
 */
class Feature_Box extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-feature-box'; }
	public function get_title(): string {
		return esc_html__( 'Feature Box', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-icon-box'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'feature', 'box', 'icon', 'flip', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/feature-box/'; }
	public function get_script_depends(): array {
		return array( 'xtra-feature-box' ); }
	public function get_style_depends(): array {
		return array( 'xtra-feature-box', 'xtra-base' ); }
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
			'box_preset',
			array(
				'label'   => esc_html__( 'Layout Preset', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'preset-1',
				'options' => array(
					'preset-1' => esc_html__( 'Icon Top — Text Below', 'talindo-addons-for-elementor' ),
					'preset-2' => esc_html__( 'Icon Left — Text Right', 'talindo-addons-for-elementor' ),
					'preset-3' => esc_html__( 'Icon Framed', 'talindo-addons-for-elementor' ),
					'preset-4' => esc_html__( 'Icon Floating', 'talindo-addons-for-elementor' ),
					'preset-5' => esc_html__( 'Card Centered', 'talindo-addons-for-elementor' ),
					'preset-6' => esc_html__( 'Card Bordered', 'talindo-addons-for-elementor' ),
					'preset-7' => esc_html__( 'Minimal Line', 'talindo-addons-for-elementor' ),
					'preset-8' => esc_html__( 'Flip 3D', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'icon',
			array(
				'label'   => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-bolt',
					'library' => 'fa-solid',
				),
			)
		);

		$this->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Feature Title', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'A short description of this feature goes here.', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
				'rows'    => 3,
			)
		);

		// Flip back content (only for preset-8).
		$this->add_control(
			'flip_back_title',
			array(
				'label'       => esc_html__( 'Flip Back Title', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Back Side', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => array( 'box_preset' => 'preset-8' ),
			)
		);

		$this->add_control(
			'flip_back_desc',
			array(
				'label'     => esc_html__( 'Flip Back Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXTAREA,
				'default'   => esc_html__( 'More details shown on the back of the card.', 'talindo-addons-for-elementor' ),
				'rows'      => 3,
				'condition' => array( 'box_preset' => 'preset-8' ),
			)
		);

		$this->add_control(
			'link',
			array(
				'label'     => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::URL,
				'dynamic'   => array( 'active' => true ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();

		// Style.
		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Box Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'text_align',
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
				'default'      => 'center',
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box' => 'text-align: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'        => 'title_typography',
				'selector'    => '{{WRAPPER}} .xtra-feature-box__title',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'        => esc_html__( 'Title Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box__title' => 'color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_control(
			'desc_heading',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'        => 'desc_typography',
				'selector'    => '{{WRAPPER}} .xtra-feature-box__desc',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'desc_color',
			array(
				'label'        => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box__desc' => 'color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_section();

		// Icon style.
		$this->start_controls_section(
			'section_style_icon',
			array(
				'label' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'icon_dimensions_heading',
			array(
				'label' => esc_html__( 'Dimensions', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);

		$this->add_responsive_control(
			'icon_width',
			array(
				'label'       => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem', '%' ),
				'range'       => array(
					'px' => array(
						'min' => 8,
						'max' => 200,
					),
					'em' => array(
						'min' => 0.5,
						'max' => 8,
						'step' => 0.05,
					),
					'rem' => array(
						'min' => 0.5,
						'max' => 8,
						'step' => 0.05,
					),
				),
				'default'     => array(
					'size' => 40,
					'unit' => 'px',
				),
				'selectors'   => array( '{{WRAPPER}} .xtra-feature-box__icon' => 'width: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'icon_height',
			array(
				'label'       => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem', '%' ),
				'range'       => array(
					'px' => array(
						'min' => 8,
						'max' => 200,
					),
					'em' => array(
						'min' => 0.5,
						'max' => 8,
						'step' => 0.05,
					),
					'rem' => array(
						'min' => 0.5,
						'max' => 8,
						'step' => 0.05,
					),
				),
				'default'     => array(
					'size' => 40,
					'unit' => 'px',
				),
				'selectors'   => array( '{{WRAPPER}} .xtra-feature-box__icon' => 'height: {{SIZE}}{{UNIT}}; min-height: {{SIZE}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'       => esc_html__( 'Font Size', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'For icon fonts (e.g. Font Awesome). SVG icons use the width and height above.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem' ),
				'range'       => array(
					'px' => array(
						'min' => 8,
						'max' => 120,
					),
				),
				'default'     => array(
					'size' => 40,
					'unit' => 'px',
				),
				'selectors'   => array( '{{WRAPPER}} .xtra-feature-box__icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->start_controls_tabs( 'icon_tabs' );

		$this->start_controls_tab(
			'icon_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color_tab',
			array(
				'label'        => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '#7C3AED',
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box__icon' => 'color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_control(
			'icon_bg',
			array(
				'label'        => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box__icon-wrap' => 'background-color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'icon_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color_hover',
			array(
				'label'        => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box:hover .xtra-feature-box__icon' => 'color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_control(
			'icon_bg_hover',
			array(
				'label'        => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box:hover .xtra-feature-box__icon-wrap' => 'background-color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'icon_box_size',
			array(
				'label'        => esc_html__( 'Box Size', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px', 'em' ),
				'range'        => array( 'px' => array( 'min' => 40, 'max' => 160 ) ),
				'selectors'    => array(
					'{{WRAPPER}} .xtra-feature-box__icon-wrap' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}};',
				),
				'separator'    => 'before',
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'icon_box_radius',
			array(
				'label'        => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units'   => array( 'px', '%', 'em' ),
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box__icon-wrap' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'icon_spacing',
			array(
				'label'        => esc_html__( 'Bottom Spacing', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px', 'em' ),
				'range'        => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box__icon-wrap' => 'margin-bottom: {{SIZE}}{{UNIT}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_section();

		// Box style.
		$this->start_controls_section(
			'section_style_box',
			array(
				'label' => esc_html__( 'Box', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'box_tabs' );

		$this->start_controls_tab(
			'box_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'        => 'box_bg',
				'types'       => array( 'classic', 'gradient' ),
				'selector'    => '{{WRAPPER}} .xtra-feature-box',
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'box_shadow',
				'selector'    => '{{WRAPPER}} .xtra-feature-box',
				'render_type' => 'ui',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'box_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'        => 'box_bg_hover',
				'types'       => array( 'classic', 'gradient' ),
				'selector'    => '{{WRAPPER}} .xtra-feature-box:hover',
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'box_shadow_hover',
				'selector'    => '{{WRAPPER}} .xtra-feature-box:hover',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'box_hover_transition',
			array(
				'label'        => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 's' ),
				'range'        => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'      => array( 'size' => 0.3, 'unit' => 's' ),
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box' => 'transition: background {{SIZE}}{{UNIT}}, box-shadow {{SIZE}}{{UNIT}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'        => 'box_border',
				'selector'    => '{{WRAPPER}} .xtra-feature-box',
				'separator'   => 'before',
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'box_border_radius',
			array(
				'label'        => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units'   => array( 'px', '%', 'em' ),
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'box_padding',
			array(
				'label'        => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units'   => array( 'px', 'em', '%' ),
				'selectors'    => array( '{{WRAPPER}} .xtra-feature-box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$preset   = sanitize_html_class( $settings['box_preset'] );

		$this->add_render_attribute( 'box', 'class', array( 'xtra-feature-box', 'xtra-feature-box--' . $preset ) );

		if ( ! empty( $settings['link']['url'] ) ) {
			$this->add_link_attributes( 'box', $settings['link'] );
			$tag = 'a';
		} else {
			$tag = 'div';
		}
		?>
		<<?php echo esc_attr( $tag ); ?> <?php $this->print_render_attribute_string( 'box' ); ?>>
			<div class="xtra-feature-box__front">
				<div class="xtra-feature-box__icon-wrap">
					<span class="xtra-feature-box__icon">
						<?php \Elementor\Icons_Manager::render_icon( $settings['icon'], array( 'aria-hidden' => 'true' ) ); ?>
					</span>
				</div>
				<?php if ( ! empty( $settings['title'] ) ) : ?>
					<h3 class="xtra-feature-box__title"><?php echo esc_html( $settings['title'] ); ?></h3>
				<?php endif; ?>
				<?php if ( ! empty( $settings['description'] ) ) : ?>
					<p class="xtra-feature-box__desc"><?php echo esc_html( $settings['description'] ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( 'preset-8' === $settings['box_preset'] ) : ?>
				<div class="xtra-feature-box__back">
					<?php if ( ! empty( $settings['flip_back_title'] ) ) : ?>
						<h3 class="xtra-feature-box__title"><?php echo esc_html( $settings['flip_back_title'] ); ?></h3>
					<?php endif; ?>
					<?php if ( ! empty( $settings['flip_back_desc'] ) ) : ?>
						<p class="xtra-feature-box__desc"><?php echo esc_html( $settings['flip_back_desc'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</<?php echo esc_attr( $tag ); ?>>
		<?php
	}
}
