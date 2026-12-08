<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stat Card widget — big number with trend indicator, icon, and sparkline chart.
 */
class Stat_Card extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-stat-card'; }
	public function get_title(): string { return esc_html__( 'Stat Card', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-counter'; }
	public function get_categories(): array { return array( 'xtra-general' ); }
	public function get_keywords(): array { return array( 'stat', 'card', 'counter', 'kpi', 'metric', 'chart', 'trend', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/stat-card/'; }
	public function get_script_depends(): array { return array( 'xtra-stat-card' ); }
	public function get_style_depends(): array { return array( 'xtra-stat-card', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_value',
			array(
				'label' => esc_html__( 'Value', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'number',
			array(
				'label'   => esc_html__( 'Number', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 12580,
				'step'    => 'any',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'decimals',
			array(
				'label'       => esc_html__( 'Decimal Places', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 6,
				'placeholder' => esc_html__( 'Auto (from the number)', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Leave empty to use the decimals typed in the number (4.9 shows 4.9, 99.9 shows 99.9).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'prefix',
			array(
				'label'   => esc_html__( 'Prefix', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'suffix',
			array(
				'label'   => esc_html__( 'Suffix', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '+',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'number_format',
			array(
				'label'       => esc_html__( 'Thousands Separator', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Always the same on every visitor device; it does not depend on the browser language. With the dot separator the decimal mark becomes a comma.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => 'none',
				'options' => array(
					'none'  => esc_html__( 'None (12580)', 'talindo-addons-for-elementor' ),
					'comma' => esc_html__( 'Comma (12,580)', 'talindo-addons-for-elementor' ),
					'dot'   => esc_html__( 'Dot (12.580)', 'talindo-addons-for-elementor' ),
					'space' => esc_html__( 'Space (12 580)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'label',
			array(
				'label'       => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Total Users', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'description',
			array(
				'label'       => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'animate',
			array(
				'label'        => esc_html__( 'Animate Count Up', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'duration',
			array(
				'label'     => esc_html__( 'Animation Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 1500,
				'min'       => 200,
				'max'       => 6000,
				'condition' => array( 'animate' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// ── Trend ──────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_trend',
			array(
				'label' => esc_html__( 'Trend Indicator', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_trend',
			array(
				'label'        => esc_html__( 'Show Trend', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'trend_direction',
			array(
				'label'     => esc_html__( 'Direction', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'up',
				'options'   => array(
					'up'      => esc_html__( '↑ Up', 'talindo-addons-for-elementor' ),
					'down'    => esc_html__( '↓ Down', 'talindo-addons-for-elementor' ),
					'neutral' => esc_html__( '→ Neutral', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_trend' => 'yes' ),
			)
		);

		$this->add_control(
			'trend_value',
			array(
				'label'     => esc_html__( 'Trend Value', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '12%',
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'show_trend' => 'yes' ),
			)
		);

		$this->add_control(
			'trend_label',
			array(
				'label'     => esc_html__( 'Trend Label', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => esc_html__( 'vs last month', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'show_trend' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// ── Icon ───────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_icon',
			array(
				'label' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_icon',
			array(
				'label'        => esc_html__( 'Show Icon', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::ICONS,
				'default'   => array( 'value' => 'fas fa-users', 'library' => 'fa-solid' ),
				'condition' => array( 'show_icon' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// ── Sparkline ──────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_sparkline',
			array(
				'label' => esc_html__( 'Sparkline Chart', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_sparkline',
			array(
				'label'        => esc_html__( 'Show Sparkline', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'sparkline_data',
			array(
				'label'       => esc_html__( 'Data Points (comma-separated)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '30,45,28,65,72,58,80,95,70,88',
				'label_block' => true,
				'condition'   => array( 'show_sparkline' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => esc_html__( 'Card', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'card_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-stat-card',
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '24', 'right' => '24', 'bottom' => '24', 'left' => '24', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-stat-card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'card_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '16', 'right' => '16', 'bottom' => '16', 'left' => '16', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-stat-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'card_border', 'selector' => '{{WRAPPER}} .xtra-stat-card' )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'card_shadow', 'selector' => '{{WRAPPER}} .xtra-stat-card' )
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_number',
			array(
				'label' => esc_html__( 'Number', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'number_typography', 'selector' => '{{WRAPPER}} .xtra-stat-card__number' )
		);

		$this->add_control(
			'number_color',
			array(
				'label'     => esc_html__( 'Number Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__number' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'label_typography', 'selector' => '{{WRAPPER}} .xtra-stat-card__label' )
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Label Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__label' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'prefix_color',
			array(
				'label'     => esc_html__( 'Prefix / Suffix Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-stat-card__prefix' => 'color: {{VALUE}};',
					'{{WRAPPER}} .xtra-stat-card__suffix' => 'color: {{VALUE}};',
				),
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'desc_typography',
				'label'    => esc_html__( 'Description Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-stat-card__desc',
				'separator'=> 'before',
			)
		);

		$this->add_control(
			'desc_color',
			array(
				'label'     => esc_html__( 'Description Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__desc' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Icon ───────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_icon' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'size' => 24 ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 80 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-stat-card__icon'     => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-stat-card__icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'icon_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-stat-card__icon'     => 'color: {{VALUE}};',
					'{{WRAPPER}} .xtra-stat-card__icon svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'icon_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#f3f4f6',
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__icon' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'icon_box_size',
			array(
				'label'      => esc_html__( 'Box Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'default'    => array( 'size' => 40 ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 80 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-stat-card__icon' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'icon_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '8', 'right' => '8', 'bottom' => '8', 'left' => '8', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-stat-card__icon' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// ── Trend Badge ────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_trend',
			array(
				'label'     => esc_html__( 'Trend Badge', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_trend' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'trend_typography', 'selector' => '{{WRAPPER}} .xtra-stat-card__trend' )
		);

		$this->add_control(
			'trend_up_color',
			array(
				'label'     => esc_html__( 'Up Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#059669',
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__trend--up' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'trend_up_bg',
			array(
				'label'     => esc_html__( 'Up Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#d1fae5',
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__trend--up' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'trend_down_color',
			array(
				'label'     => esc_html__( 'Down Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#dc2626',
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__trend--down' => 'color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'trend_down_bg',
			array(
				'label'     => esc_html__( 'Down Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#fee2e2',
				'selectors' => array( '{{WRAPPER}} .xtra-stat-card__trend--down' => 'background: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Sparkline ──────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_sparkline',
			array(
				'label'     => esc_html__( 'Sparkline', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_sparkline' => 'yes' ),
			)
		);

		$this->add_control(
			'sparkline_color',
			array(
				'label'     => esc_html__( 'Line Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array(
					'{{WRAPPER}} .xtra-stat-card__sparkline' => '--xtra-spark-color: {{VALUE}}; color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'sparkline_height',
			array(
				'label'      => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'default'    => array( 'size' => 40 ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 120 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-stat-card__sparkline-wrap' => 'height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Decimal places: explicit control value, otherwise inferred from the typed number (max 6).
	 *
	 * @param mixed  $explicit Control value ('' = auto).
	 * @param string $raw      Raw number as typed.
	 */
	private static function resolve_decimals( $explicit, string $raw ): int {
		if ( '' !== (string) $explicit && is_numeric( $explicit ) ) {
			return max( 0, min( 6, (int) $explicit ) );
		}
		$pos = strpos( $raw, '.' );
		return false === $pos ? 0 : min( 6, strlen( rtrim( substr( $raw, $pos + 1 ), '0' ) ) );
	}

	/**
	 * Locale independent number formatting (mirrors formatNumber() in index.js).
	 *
	 * @param float  $value    Number.
	 * @param int    $decimals Decimal places.
	 * @param string $format   none|comma|dot|space.
	 */
	private static function format_number( float $value, int $decimals, string $format ): string {
		$marks = array(
			'comma' => array( ',', '.' ),
			'dot'   => array( '.', ',' ),
			'space' => array( "\u{00A0}", '.' ),
		);
		$m     = $marks[ $format ] ?? array( '', '.' );
		return number_format( $value, $decimals, $m[1], $m[0] );
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$raw      = (string) ( $settings['number'] ?? '' );
		$target   = is_numeric( $raw ) ? (float) $raw : 0.0;
		$decimals = self::resolve_decimals( $settings['decimals'] ?? '', $raw );
		$format   = in_array( (string) ( $settings['number_format'] ?? '' ), array( 'comma', 'dot', 'space' ), true ) ? (string) $settings['number_format'] : 'none';

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'          => 'xtra-stat-card',
				'data-number'    => (string) $target,
				'data-decimals'  => (string) $decimals,
				'data-format'    => $format,
				'data-animate'   => ( 'yes' === ( $settings['animate'] ?? '' ) ) ? '1' : '0',
				'data-duration'  => (string) absint( $settings['duration'] ?? 1500 ),
				'data-sparkline' => (string) ( $settings['sparkline_data'] ?? '' ),
			)
		);

		$trend_class = 'xtra-stat-card__trend--' . esc_attr( $settings['trend_direction'] ?? 'up' );
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-stat-card__header">
				<?php if ( 'yes' === ( $settings['show_icon'] ?? '' ) ) : ?>
				<span class="xtra-stat-card__icon">
					<?php \Elementor\Icons_Manager::render_icon( $settings['icon'], array( 'aria-hidden' => 'true' ) ); ?>
				</span>
				<?php endif; ?>
				<?php if ( 'yes' === ( $settings['show_trend'] ?? '' ) ) : ?>
				<span class="xtra-stat-card__trend <?php echo esc_attr( $trend_class ); ?>">
					<span class="xtra-stat-card__trend-value"><?php echo esc_html( $settings['trend_value'] ?? '0%' ); ?></span>
					<?php if ( ! empty( $settings['trend_label'] ) ) : ?>
					<span class="xtra-stat-card__trend-label"><?php echo esc_html( $settings['trend_label'] ); ?></span>
					<?php endif; ?>
				</span>
				<?php endif; ?>
			</div>

			<div class="xtra-stat-card__body">
				<p class="xtra-stat-card__number">
					<?php if ( ! empty( $settings['prefix'] ) ) : ?><span class="xtra-stat-card__prefix"><?php echo esc_html( $settings['prefix'] ); ?></span><?php endif; ?>
					<span class="xtra-stat-card__count"><?php echo esc_html( self::format_number( $target, $decimals, $format ) ); ?></span>
					<?php if ( ! empty( $settings['suffix'] ) ) : ?><span class="xtra-stat-card__suffix"><?php echo esc_html( $settings['suffix'] ); ?></span><?php endif; ?>
				</p>
				<p class="xtra-stat-card__label"><?php echo esc_html( $settings['label'] ?? '' ); ?></p>
				<?php if ( ! empty( $settings['description'] ) ) : ?>
				<p class="xtra-stat-card__desc"><?php echo esc_html( $settings['description'] ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( 'yes' === ( $settings['show_sparkline'] ?? '' ) && ! empty( $settings['sparkline_data'] ) ) : ?>
			<div class="xtra-stat-card__sparkline-wrap">
				<svg class="xtra-stat-card__sparkline" aria-hidden="true"></svg>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
