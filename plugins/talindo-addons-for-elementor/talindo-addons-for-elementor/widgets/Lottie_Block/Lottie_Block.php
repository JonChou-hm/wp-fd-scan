<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lottie Block widget — JSON animation player with scroll, hover and click triggers.
 */
class Lottie_Block extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-lottie-block'; }
	public function get_title(): string { return esc_html__( 'Lottie Block', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-lottie'; }
	public function get_categories(): array { return array( 'xtra-creative' ); }
	public function get_keywords(): array { return array( 'lottie', 'animation', 'json', 'motion', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/lottie-block/'; }
	public function get_script_depends(): array { return array( 'xtra-lottie-block', 'xtra-lottie' ); }
	public function get_style_depends(): array { return array( 'xtra-lottie-block', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		// ── Source ─────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_source',
			array(
				'label' => esc_html__( 'Lottie Animation', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'source_type',
			array(
				'label'   => esc_html__( 'Source', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'url',
				'options' => array(
					'url'  => esc_html__( 'External URL', 'talindo-addons-for-elementor' ),
					'file' => esc_html__( 'Media Library (JSON)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'source_url',
			array(
				'label'       => esc_html__( 'Animation JSON URL', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://assets.lottiefiles.com/packages/lf20_xyz.json',
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'source_type' => 'url' ),
			)
		);

		$this->add_control(
			'source_file',
			array(
				'label'      => esc_html__( 'JSON File', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::MEDIA,
				'media_type' => 'application/json',
				'condition'  => array( 'source_type' => 'file' ),
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'   => esc_html__( 'Trigger', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'autoplay',
				'options' => array(
					'autoplay' => esc_html__( 'Autoplay', 'talindo-addons-for-elementor' ),
					'viewport' => esc_html__( 'Enter Viewport', 'talindo-addons-for-elementor' ),
					'hover'    => esc_html__( 'On Hover', 'talindo-addons-for-elementor' ),
					'click'    => esc_html__( 'On Click', 'talindo-addons-for-elementor' ),
					'scroll'   => esc_html__( 'Scroll-linked', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'loop',
			array(
				'label'        => esc_html__( 'Loop', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'trigger!' => 'scroll' ),
			)
		);

		$this->add_control(
			'loop_count',
			array(
				'label'     => esc_html__( 'Loop Count (0 = infinite)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 0,
				'min'       => 0,
				'max'       => 99,
				'condition' => array( 'loop' => 'yes', 'trigger!' => 'scroll' ),
			)
		);

		$this->add_control(
			'speed',
			array(
				'label'   => esc_html__( 'Speed', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SLIDER,
				'default' => array( 'size' => 1 ),
				'range'   => array( 'px' => array( 'min' => 0.1, 'max' => 5, 'step' => 0.1 ) ),
				'condition' => array( 'trigger!' => 'scroll' ),
			)
		);

		$this->add_control(
			'direction',
			array(
				'label'   => esc_html__( 'Direction', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'forward',
				'options' => array(
					'forward'  => esc_html__( 'Forward', 'talindo-addons-for-elementor' ),
					'backward' => esc_html__( 'Backward', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'trigger!' => 'scroll' ),
			)
		);

		$this->end_controls_section();

		// ── Layout ─────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_responsive_control(
			'width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array( 'min' => 50, 'max' => 1200 ),
					'%'  => array( 'min' => 10, 'max' => 100 ),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-lottie-block__player' => 'width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),   'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),  'icon' => 'eicon-text-align-right' ),
				),
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-lottie-block' => 'text-align: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		// ── Player ─────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Player', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'opacity',
			array(
				'label'     => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 1, 'step' => 0.01 ) ),
				'default'   => array( 'size' => 1 ),
				'selectors' => array( '{{WRAPPER}} .xtra-lottie-block__player' => 'opacity: {{SIZE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'player_bg',
				'label'    => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-lottie-block__player',
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			)
		);

		$this->add_responsive_control(
			'player_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-lottie-block__player' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-lottie-block__player' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; overflow: hidden;' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'player_border',
				'selector' => '{{WRAPPER}} .xtra-lottie-block__player',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'player_shadow',
				'selector' => '{{WRAPPER}} .xtra-lottie-block__player',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Css_Filter::get_type(),
			array(
				'name'      => 'css_filter',
				'selector'  => '{{WRAPPER}} .xtra-lottie-block__player',
				'separator' => 'before',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$src = '';
		if ( 'url' === $settings['source_type'] && ! empty( $settings['source_url']['url'] ) ) {
			$src = esc_url( $settings['source_url']['url'] );
		} elseif ( 'file' === $settings['source_type'] && ! empty( $settings['source_file']['url'] ) ) {
			$src = esc_url( $settings['source_file']['url'] );
		}

		$loop      = ( 'yes' === $settings['loop'] ) ? 'true' : 'false';
		$loop_count = absint( $settings['loop_count'] ?? 0 );
		$speed     = ! empty( $settings['speed']['size'] ) ? (float) $settings['speed']['size'] : 1;
		$direction = ( 'backward' === $settings['direction'] ) ? -1 : 1;
		$trigger   = esc_attr( $settings['trigger'] ?? 'autoplay' );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'          => 'xtra-lottie-block',
				'data-src'       => $src,
				'data-loop'      => $loop,
				'data-loop-count'=> $loop_count,
				'data-speed'     => $speed,
				'data-direction' => $direction,
				'data-trigger'   => $trigger,
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-lottie-block__player"></div>
		</div>
		<?php
	}
}
