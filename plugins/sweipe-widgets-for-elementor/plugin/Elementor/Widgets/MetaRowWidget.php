<?php
/**
 * Meta Row Widget
 *
 * A single line of small facts: a dotted "meta" row (2 JUL 2026 · 4 MIN READ ·
 * STRATEGY) or a "spec bar" of label + value pairs divided by hairlines.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Render\MetaRowRenderer;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class MetaRowWidget
 */
class MetaRowWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-meta-row';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Meta Row', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-post-info';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'meta', 'spec', 'facts', 'caption', 'label' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Meta Row', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'style',
			array(
				'label'   => esc_html__( 'Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'meta'    => esc_html__( 'Dotted meta line', 'sweipe-widgets-for-elementor' ),
					'specbar' => esc_html__( 'Spec bar (label + value)', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'meta',
			)
		);

		$repeater = new Repeater();
		$repeater->add_control(
			'label',
			array(
				'label'   => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Est.', 'sweipe-widgets-for-elementor' ),
			)
		);
		$repeater->add_control(
			'value',
			array(
				'label'       => esc_html__( 'Value', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '2008',
				'description' => esc_html__( 'Spec bar only — the dotted line shows the label alone.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'tone',
			array(
				'label'       => esc_html__( 'Tone', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''         => esc_html__( 'Inherit', 'sweipe-widgets-for-elementor' ),
					'positive' => esc_html__( 'Positive', 'sweipe-widgets-for-elementor' ),
					'negative' => esc_html__( 'Negative', 'sweipe-widgets-for-elementor' ),
					'muted'    => esc_html__( 'Muted', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'Spec bar only — tints this item\'s VALUE, so a rate strip can carry its own up/down colours.', 'sweipe-widgets-for-elementor' ),
			)
		);

		/* #549. A spec bar is one row of `label value` cells divided by hairlines, and
		 * the cell is 22/32 padded. Put three of those in a six-column split and the
		 * cell is ~210px wide with 64px of it padding, so "Fares tracked 51 routes"
		 * breaks mid-value. The demo's only ways out were a CSS rule (forbidden) or
		 * shorter copy (the copy was right). Two options instead: STACKED puts the
		 * value under its label so a cell is as wide as its longest word, and the
		 * cell padding is a control rather than a literal only a token could reach. */
		$this->add_control(
			'item_layout',
			array(
				'label'       => esc_html__( 'Cell layout', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'inline',
				'options'     => array(
					'inline'  => esc_html__( 'Label and value on one line', 'sweipe-widgets-for-elementor' ),
					'stacked' => esc_html__( 'Value under the label', 'sweipe-widgets-for-elementor' ),
				),
				'condition'   => array( 'style' => 'specbar' ),
				'description' => esc_html__( 'Spec bar only. Stack the pair when the bar sits in a narrow column.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Items', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ label }}} {{{ value }}}',
				'default'     => array(
					array( 'label' => 'Est.', 'value' => '2008' ),
					array( 'label' => 'Offices', 'value' => 'London · Chicago' ),
					array( 'label' => 'Partners', 'value' => '4' ),
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Type', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control( 'color', esc_html__( 'Color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="meta-row"]' );
		$this->add_typography_section( 'text', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="meta-row"]' );

		$this->add_responsive_control(
			'cell_padding',
			array(
				'label'      => esc_html__( 'Cell padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'condition'  => array( 'style' => 'specbar' ),
				'selectors'  => array(
					'{{WRAPPER}} .sd-specbar' => '--sweipe-specbar-pad-block: {{TOP}}{{UNIT}}; --sweipe-specbar-pad-inline: {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render(): void {
		echo MetaRowRenderer::render( $this->get_settings_for_display() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
	}
}
