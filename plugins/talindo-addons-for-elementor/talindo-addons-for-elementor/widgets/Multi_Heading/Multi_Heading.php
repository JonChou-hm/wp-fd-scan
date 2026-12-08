<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Multi Heading widget — per-word color, gradient text, SVG highlight shapes, sub-heading.
 */
class Multi_Heading extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-multi-heading';
	}

	public function get_title(): string {
		return esc_html__( 'Multi Heading', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-heading';
	}

	public function get_categories(): array {
		return array( 'xtra-general' );
	}

	public function get_keywords(): array {
		return array( 'heading', 'title', 'gradient', 'highlight', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/multi-heading/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-multi-heading' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-multi-heading', 'xtra-base' );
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

	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'before_text',
			array(
				'label'       => esc_html__( 'Before Highlighted Text', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Build', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'highlighted_text',
			array(
				'label'       => esc_html__( 'Highlighted Text', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Beautiful', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'after_text',
			array(
				'label'       => esc_html__( 'After Highlighted Text', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Websites', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'sub_heading',
			array(
				'label'       => esc_html__( 'Sub Heading', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'A short supporting line goes here', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'show_sub_heading',
			array(
				'label'        => esc_html__( 'Show Sub Heading', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'heading_tag',
			array(
				'label'     => esc_html__( 'HTML Tag', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'h2',
				'options'   => array(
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
				'separator' => 'before',
			)
		);

		$this->add_control(
			'highlight_style',
			array(
				'label'   => esc_html__( 'Highlight Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'gradient',
				'options' => array(
					'gradient'  => esc_html__( 'Gradient Color', 'talindo-addons-for-elementor' ),
					'solid'     => esc_html__( 'Solid Color', 'talindo-addons-for-elementor' ),
					'underline' => esc_html__( 'SVG Underline', 'talindo-addons-for-elementor' ),
					'circle'    => esc_html__( 'SVG Circle', 'talindo-addons-for-elementor' ),
					'box'       => esc_html__( 'SVG Box', 'talindo-addons-for-elementor' ),
					'marker'    => esc_html__( 'Marker / Highlight', 'talindo-addons-for-elementor' ),
					'scribble'  => esc_html__( 'Scribble', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {
		// Heading style.
		$this->start_controls_section(
			'section_style_heading',
			array(
				'label' => esc_html__( 'Heading', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'heading_align',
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
				// No forced default: the text follows the writing direction (left in LTR, right in RTL) until a side is picked.
				'selectors' => array( '{{WRAPPER}} .xtra-multi-heading' => 'text-align: {{VALUE}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'heading_typography',
				'selector' => '{{WRAPPER}} .xtra-multi-heading__title',
			)
		);

		$this->add_control(
			'heading_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-multi-heading__title' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'before_text_color',
			array(
				'label'     => esc_html__( 'Before Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-multi-heading__before' => 'color: {{VALUE}}' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'after_text_color',
			array(
				'label'     => esc_html__( 'After Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-multi-heading__after' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'heading_spacing',
			array(
				'label'      => esc_html__( 'Bottom Spacing', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-multi-heading__title' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		// Wrapper style.
		$this->start_controls_section(
			'section_style_wrapper',
			array(
				'label' => esc_html__( 'Wrapper', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'wrapper_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-multi-heading',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'wrapper_border',
				'selector' => '{{WRAPPER}} .xtra-multi-heading',
			)
		);

		$this->add_responsive_control(
			'wrapper_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-multi-heading' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'wrapper_shadow',
				'selector' => '{{WRAPPER}} .xtra-multi-heading',
			)
		);

		$this->add_responsive_control(
			'wrapper_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-multi-heading' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Highlighted text style.
		$this->start_controls_section(
			'section_style_highlight',
			array(
				'label' => esc_html__( 'Highlighted Text', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'highlight_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array(
					'{{WRAPPER}} .xtra-multi-heading__highlight--solid'    => 'color: {{VALUE}}',
					'{{WRAPPER}} .xtra-multi-heading__highlight--marker'   => '--xtra-marker-color: {{VALUE}}',
					'{{WRAPPER}} .xtra-multi-heading__highlight--underline svg path' => 'stroke: {{VALUE}}',
					'{{WRAPPER}} .xtra-multi-heading__highlight--circle svg path'    => 'stroke: {{VALUE}}',
					'{{WRAPPER}} .xtra-multi-heading__highlight--box svg path'       => 'stroke: {{VALUE}}',
					'{{WRAPPER}} .xtra-multi-heading__highlight--scribble svg path'  => 'stroke: {{VALUE}}',
				),
				'condition' => array( 'highlight_style!' => 'gradient' ),
			)
		);

		$this->add_control(
			'highlight_gradient_from',
			array(
				'label'     => esc_html__( 'Gradient From', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array( '{{WRAPPER}} .xtra-multi-heading__highlight--gradient' => '--xtra-grad-from: {{VALUE}}' ),
				'condition' => array( 'highlight_style' => 'gradient' ),
			)
		);

		$this->add_control(
			'highlight_gradient_to',
			array(
				'label'     => esc_html__( 'Gradient To', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#EC4899',
				'selectors' => array( '{{WRAPPER}} .xtra-multi-heading__highlight--gradient' => '--xtra-grad-to: {{VALUE}}' ),
				'condition' => array( 'highlight_style' => 'gradient' ),
			)
		);

		$this->add_responsive_control(
			'svg_stroke_width',
			array(
				'label'      => esc_html__( 'Stroke Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1, 'max' => 8 ) ),
				'default'    => array( 'size' => 3 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-multi-heading__svg path' => 'stroke-width: {{SIZE}}',
					'{{WRAPPER}} .xtra-multi-heading__svg ellipse' => 'stroke-width: {{SIZE}}',
					'{{WRAPPER}} .xtra-multi-heading__svg rect' => 'stroke-width: {{SIZE}}',
				),
				'condition'  => array( 'highlight_style' => array( 'underline', 'circle', 'box', 'scribble' ) ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		// Sub heading style.
		$this->start_controls_section(
			'section_style_sub',
			array(
				'label'     => esc_html__( 'Sub Heading', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_sub_heading' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'sub_typography',
				'selector' => '{{WRAPPER}} .xtra-multi-heading__sub',
			)
		);

		$this->add_control(
			'sub_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-multi-heading__sub' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'sub_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'default'    => array(
					'size' => 12,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-multi-heading__sub' => 'margin-top: {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$tag             = in_array( $settings['heading_tag'], array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ), true )
			? $settings['heading_tag'] : 'h2';
		$highlight_style = sanitize_html_class( $settings['highlight_style'] );

		$this->add_render_attribute( 'wrapper', 'class', 'xtra-multi-heading' );
		$this->add_render_attribute( 'title', 'class', 'xtra-multi-heading__title' );
		$this->add_render_attribute( 'highlight', 'class', array( 'xtra-multi-heading__highlight', 'xtra-multi-heading__highlight--' . $highlight_style ) );
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<<?php echo esc_attr( $tag ); ?> <?php $this->print_render_attribute_string( 'title' ); ?>>
				<?php if ( ! empty( $settings['before_text'] ) ) : ?>
					<span class="xtra-multi-heading__before"><?php echo esc_html( $settings['before_text'] ); ?> </span>
				<?php endif; ?>

				<?php if ( ! empty( $settings['highlighted_text'] ) ) : ?>
					<span <?php $this->print_render_attribute_string( 'highlight' ); ?>>
						<?php echo esc_html( $settings['highlighted_text'] ); ?>
						<?php $this->render_svg_shape( $highlight_style ); ?>
					</span>
				<?php endif; ?>

				<?php if ( ! empty( $settings['after_text'] ) ) : ?>
					<span class="xtra-multi-heading__after"> <?php echo esc_html( $settings['after_text'] ); ?></span>
				<?php endif; ?>
			</<?php echo esc_attr( $tag ); ?>>

			<?php if ( 'yes' === $settings['show_sub_heading'] && ! empty( $settings['sub_heading'] ) ) : ?>
				<p class="xtra-multi-heading__sub"><?php echo esc_html( $settings['sub_heading'] ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render inline SVG shape for highlight styles.
	 *
	 * @param string $style Highlight style slug.
	 */
	private function render_svg_shape( string $style ): void {
		$shapes = array(
			'underline' => '<svg class="xtra-multi-heading__svg" viewBox="0 0 200 12" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none" aria-hidden="true"><path d="M2 10 Q100 2 198 10" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round"/></svg>',
			'circle'    => '<svg class="xtra-multi-heading__svg xtra-multi-heading__svg--circle" viewBox="0 0 220 70" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none" aria-hidden="true"><ellipse cx="110" cy="35" rx="107" ry="32" stroke="currentColor" stroke-width="3" fill="none"/></svg>',
			'box'       => '<svg class="xtra-multi-heading__svg xtra-multi-heading__svg--box" viewBox="0 0 220 70" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none" aria-hidden="true"><rect x="3" y="3" width="214" height="64" rx="6" stroke="currentColor" stroke-width="3" fill="none"/></svg>',
			'scribble'  => '<svg class="xtra-multi-heading__svg" viewBox="0 0 200 16" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none" aria-hidden="true"><path d="M2 8 C30 2, 70 14, 100 8 S170 2, 198 8" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round"/></svg>',
		);

		if ( isset( $shapes[ $style ] ) ) {
			echo $shapes[ $style ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG strings
		}
	}
}
