<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Progress Bars widget — horizontal/circular/semicircle, striped/solid, multiple bars layout.
 */
class Progress_Bars extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-progress-bars'; }
	public function get_title(): string {
		return esc_html__( 'Progress Bars', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-skill-bar'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'progress', 'bar', 'skill', 'circle', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/progress-bars/'; }
	public function get_script_depends(): array {
		return array( 'xtra-progress-bars' ); }
	public function get_style_depends(): array {
		return array( 'xtra-progress-bars', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Progress Bars', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'bar_style',
			array(
				'label'   => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'horizontal',
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal', 'talindo-addons-for-elementor' ),
					'striped'    => esc_html__( 'Striped', 'talindo-addons-for-elementor' ),
					'circle'     => esc_html__( 'Circular', 'talindo-addons-for-elementor' ),
					'semicircle' => esc_html__( 'Semi-Circle', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'bar_title',
			array(
				'label'   => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Skill', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'bar_value',
			array(
				'label'   => esc_html__( 'Percentage (%)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 75,
				'min'     => 0,
				'max'     => 100,
			)
		);

		$repeater->add_control(
			'bar_color',
			array(
				'label'   => esc_html__( 'Bar Color', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => '#7C3AED',
			)
		);

		$this->add_control(
			'bars',
			array(
				'label'       => esc_html__( 'Bars', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'bar_title' => esc_html__( 'HTML / CSS', 'talindo-addons-for-elementor' ),
						'bar_value' => 90,
						'bar_color' => '#7C3AED',
					),
					array(
						'bar_title' => esc_html__( 'JavaScript', 'talindo-addons-for-elementor' ),
						'bar_value' => 80,
						'bar_color' => '#EC4899',
					),
					array(
						'bar_title' => esc_html__( 'PHP', 'talindo-addons-for-elementor' ),
						'bar_value' => 70,
						'bar_color' => '#F59E0B',
					),
				),
				'title_field' => '{{ bar_title }} — {{ bar_value }}%',
			)
		);

		$this->add_control(
			'duration',
			array(
				'label'   => esc_html__( 'Animation Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 1500,
				'min'     => 300,
				'max'     => 5000,
				'step'    => 100,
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
			'track_color',
			array(
				'label'     => esc_html__( 'Track Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#E5E7EB',
				'selectors' => array( '{{WRAPPER}} .xtra-progress-bar__track' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'bar_height',
			array(
				'label'      => esc_html__( 'Bar Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 40 ) ),
				'default'    => array( 'size' => 12 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-progress-bar__track' => 'height: {{SIZE}}{{UNIT}}',
					'{{WRAPPER}} .xtra-progress-bar__fill'  => 'height: {{SIZE}}{{UNIT}}',
				),
				'condition'  => array( 'bar_style' => array( 'horizontal', 'striped' ) ),
			)
		);

		$this->add_responsive_control(
			'bar_radius',
			array(
				'label'      => esc_html__( 'Bar / Track Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ) ),
				'default'    => array( 'size' => 99, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-progress-bar__track' => 'border-radius: {{SIZE}}{{UNIT}}',
					'{{WRAPPER}} .xtra-progress-bar__fill'  => 'border-radius: {{SIZE}}{{UNIT}}',
				),
			)
		);

		$this->add_responsive_control(
			'bar_item_spacing',
			array(
				'label'      => esc_html__( 'Item Spacing', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'default'    => array( 'size' => 20 ),
				'selectors'  => array( '{{WRAPPER}} .xtra-progress-bar__item + .xtra-progress-bar__item' => 'margin-top: {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->add_control(
			'label_heading',
			array(
				'label'     => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'selector' => '{{WRAPPER}} .xtra-progress-bar__label',
			)
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-progress-bar__label' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'label_value_color',
			array(
				'label'     => esc_html__( 'Value Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-progress-bar__value' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();

		// Circular mode style.
		$this->start_controls_section(
			'section_style_circular',
			array(
				'label'     => esc_html__( 'Circular', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'bar_style' => array( 'circular', 'semicircle' ) ),
			)
		);

		$this->add_responsive_control(
			'circle_size',
			array(
				'label'      => esc_html__( 'Circle Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 80, 'max' => 300 ) ),
				'default'    => array( 'size' => 120 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-progress-bar__svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}',
				),
			)
		);

		$this->add_control(
			'circle_track_color',
			array(
				'label'     => esc_html__( 'Track Circle Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#E5E7EB',
				'selectors' => array( '{{WRAPPER}} .xtra-progress-bar__track-circle' => 'stroke: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'circle_stroke_width',
			array(
				'label'      => esc_html__( 'Stroke Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 2, 'max' => 20 ) ),
				'default'    => array( 'size' => 10 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-progress-bar__track-circle' => 'stroke-width: {{SIZE}}',
					'{{WRAPPER}} .xtra-progress-bar__fill-circle'  => 'stroke-width: {{SIZE}}',
				),
			)
		);

		$this->add_control(
			'percent_heading',
			array(
				'label'     => esc_html__( 'Percentage Text', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'percent_typography',
				'selector' => '{{WRAPPER}} .xtra-progress-bar__percent',
			)
		);

		$this->add_control(
			'percent_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-progress-bar__percent' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings  = $this->get_settings_for_display();
		$bar_style = sanitize_html_class( $settings['bar_style'] );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'         => array( 'xtra-progress-bars', 'xtra-progress-bars--' . $bar_style ),
				'data-duration' => absint( $settings['duration'] ),
				'data-style'    => esc_attr( $bar_style ),
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php
			foreach ( $settings['bars'] as $index => $bar ) :
				$value = min( 100, max( 0, (int) $bar['bar_value'] ) );
				$color = sanitize_hex_color( $bar['bar_color'] ) ? sanitize_hex_color( $bar['bar_color'] ) : '#7C3AED';
				?>
				<div class="xtra-progress-bar elementor-repeater-item-<?php echo esc_attr( $bar['_id'] ); ?>">
					<?php if ( 'circle' === $bar_style || 'semicircle' === $bar_style ) : ?>
						<div class="xtra-progress-bar__circle-wrap" data-value="<?php echo esc_attr( $value ); ?>" data-color="<?php echo esc_attr( $color ); ?>">
							<svg viewBox="0 0 120 120" class="xtra-progress-bar__svg" aria-hidden="true">
								<circle class="xtra-progress-bar__track-circle" cx="60" cy="60" r="54" fill="none" stroke="#E5E7EB" stroke-width="10"/>
								<circle class="xtra-progress-bar__fill-circle" cx="60" cy="60" r="54" fill="none"
									stroke="<?php echo esc_attr( $color ); ?>"
									stroke-width="10"
									stroke-dasharray="339.3"
									stroke-dashoffset="339.3"
									stroke-linecap="round"
									transform="rotate(-90 60 60)"
								/>
							</svg>
							<span class="xtra-progress-bar__percent"><?php echo esc_html( $value ); ?>%</span>
						</div>
					<?php else : ?>
						<div class="xtra-progress-bar__header">
							<span class="xtra-progress-bar__label"><?php echo esc_html( $bar['bar_title'] ); ?></span>
							<span class="xtra-progress-bar__value"><?php echo esc_html( $value ); ?>%</span>
						</div>
						<div class="xtra-progress-bar__track">
							<div
								class="xtra-progress-bar__fill"
								data-value="<?php echo esc_attr( $value ); ?>"
								style="background-color: <?php echo esc_attr( $color ); ?>; width: 0%"
							></div>
						</div>
					<?php endif; ?>
					<?php if ( in_array( $bar_style, array( 'circle', 'semicircle' ), true ) && ! empty( $bar['bar_title'] ) ) : ?>
						<p class="xtra-progress-bar__label"><?php echo esc_html( $bar['bar_title'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
