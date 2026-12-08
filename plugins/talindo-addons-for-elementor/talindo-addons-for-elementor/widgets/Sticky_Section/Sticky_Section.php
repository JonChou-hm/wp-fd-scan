<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sticky Section widget — sticky content block with configurable offset and device breakpoints.
 */
class Sticky_Section extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-sticky-section'; }
	public function get_title(): string { return esc_html__( 'Sticky Section', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-anchor'; }
	public function get_categories(): array { return array( 'xtra-general' ); }
	public function get_keywords(): array { return array( 'sticky', 'fixed', 'scroll', 'nav', 'header', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/sticky-section/'; }
	public function get_script_depends(): array { return array( 'xtra-sticky-section' ); }
	public function get_style_depends(): array { return array( 'xtra-sticky-section', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_sticky_controls();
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
			'content',
			array(
				'label'   => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::WYSIWYG,
				'default' => '<p>' . esc_html__( 'This section will stick as you scroll.', 'talindo-addons-for-elementor' ) . '</p>',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->end_controls_section();
	}

	private function register_sticky_controls(): void {

		$this->start_controls_section(
			'section_sticky',
			array(
				'label' => esc_html__( 'Sticky Settings', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'sticky_on',
			array(
				'label'   => esc_html__( 'Sticky On', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT2,
				'multiple'=> true,
				'default' => array( 'desktop', 'tablet' ),
				'options' => array(
					'desktop' => esc_html__( 'Desktop', 'talindo-addons-for-elementor' ),
					'tablet'  => esc_html__( 'Tablet', 'talindo-addons-for-elementor' ),
					'mobile'  => esc_html__( 'Mobile', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'top_offset',
			array(
				'label'      => esc_html__( 'Top Offset (px)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::NUMBER,
				'default'    => 0,
				'min'        => 0,
				'max'        => 500,
			)
		);

		$this->add_control(
			'transition_duration',
			array(
				'label'   => esc_html__( 'Transition Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 300,
				'min'     => 0,
				'max'     => 2000,
			)
		);

		$this->add_control(
			'z_index',
			array(
				'label'   => esc_html__( 'Z-Index', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 100,
				'min'     => 1,
				'max'     => 9999,
			)
		);

		$this->add_control(
			'add_shadow_when_stuck',
			array(
				'label'        => esc_html__( 'Add Shadow when Stuck', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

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
				'name'     => 'normal_bg',
				'label'    => esc_html__( 'Normal Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-sticky-section',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'stuck_bg',
				'label'    => esc_html__( 'Stuck Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-sticky-section.is-stuck',
			)
		);

		$this->add_responsive_control(
			'padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-sticky-section' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'stuck_shadow',
				'label'    => esc_html__( 'Stuck Shadow', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-sticky-section.is-stuck',
			)
		);

		$this->add_responsive_control(
			'stuck_padding',
			array(
				'label'      => esc_html__( 'Stuck Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-sticky-section.is-stuck' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'stuck_border',
				'label'    => esc_html__( 'Stuck Border', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-sticky-section.is-stuck',
			)
		);

		$this->add_control(
			'stuck_transition',
			array(
				'label'     => esc_html__( 'Transition Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 1000, 'step' => 50 ) ),
				'default'   => array( 'size' => 300 ),
				'selectors' => array( '{{WRAPPER}} .xtra-sticky-section' => 'transition-duration: {{SIZE}}ms;' ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$sticky_on = isset( $settings['sticky_on'] ) && is_array( $settings['sticky_on'] )
			? array_map( 'sanitize_key', $settings['sticky_on'] )
			: array( 'desktop', 'tablet' );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'          => 'xtra-sticky-section',
				'data-sticky-on' => esc_attr( implode( ',', $sticky_on ) ),
				'data-offset'    => absint( $settings['top_offset'] ?? 0 ),
				'data-duration'  => absint( $settings['transition_duration'] ?? 300 ),
				'data-z-index'   => absint( $settings['z_index'] ?? 100 ),
				'data-shadow'    => ( 'yes' === ( $settings['add_shadow_when_stuck'] ?? 'yes' ) ) ? '1' : '0',
				'style'          => '--xtra-sticky-top:' . absint( $settings['top_offset'] ?? 0 ) . 'px;--xtra-sticky-z:' . absint( $settings['z_index'] ?? 100 ) . ';',
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php echo wp_kses_post( $settings['content'] ?? '' ); ?>
		</div>
		<?php
	}
}
