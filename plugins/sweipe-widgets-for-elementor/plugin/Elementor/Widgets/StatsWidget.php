<?php
/**
 * Stats Widget
 *
 * A row of big numbers with their labels — the rep counter, the assets figure,
 * the "97% said" claim. This promotes `el_stat_big()` from the demo library
 * (demos/lib/design.php) into a real widget: until now a stat was a container
 * plus two heading widgets, which meant every demo restated the same type ramp
 * and no buyer could place one.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Render\StatsRenderer;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class StatsWidget
 */
class StatsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-stats';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Stats', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-number-field';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'stats', 'number', 'counter', 'figure', 'metric', 'kpi' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	/**
	 * Content section.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_stats',
			array(
				'label' => esc_html__( 'Stats', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'value',
			array(
				'label'       => esc_html__( 'Value', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '10 yr',
				'description' => esc_html__( 'Spaces inside a value are kept unbreakable, so "10 yr" never splits over two lines.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'label',
			array(
				'label'   => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'In practice', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'accent',
			array(
				'label'       => esc_html__( 'Accent colour', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '',
				'description' => esc_html__( 'Paints this one value. Left empty it follows the group.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'stats',
			array(
				'label'       => esc_html__( 'Stats', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ value }}} — {{{ label }}}',
				'default'     => array(
					array(
						'value' => '1.2M',
						'label' => esc_html__( 'Learners', 'sweipe-widgets-for-elementor' ),
					),
					array(
						'value' => '97%',
						'label' => esc_html__( 'Would recommend', 'sweipe-widgets-for-elementor' ),
					),
					array(
						'value' => '24/7',
						'label' => esc_html__( 'Support', 'sweipe-widgets-for-elementor' ),
					),
				),
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'     => esc_html__( 'Columns', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '3',
				'options'   => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="stats"]' => '--sweipe-stats-columns: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dividers',
			array(
				'label'        => esc_html__( 'Dividers between stats', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'mono',
			array(
				'label'        => esc_html__( 'Monospaced, tabular figures', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Figures line up in a column and stop jittering as they change. The ledger and dashboard treatment.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'align',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'default'   => 'left',
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="stats"]' => '--sweipe-stats-align: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'label_position',
			array(
				'label'   => esc_html__( 'Label position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'below',
				'options' => array(
					'below' => esc_html__( 'Below the value', 'sweipe-widgets-for-elementor' ),
					'above' => esc_html__( 'Above the value', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style section.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Stats', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$selector = '{{WRAPPER}} [data-sweipe-widget="stats"]';

		$this->add_responsive_control(
			'value_size',
			array(
				'label'      => esc_html__( 'Value size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 160 ) ),
				'selectors'  => array( $selector => '--sweipe-stats-value-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'value_color',
			array(
				'label'     => esc_html__( 'Value colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-stats-value-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Label colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-stats-label-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'divider_color',
			array(
				'label'     => esc_html__( 'Divider colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-stats-divider-color: {{VALUE}};' ),
				'condition' => array( 'dividers' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 96 ) ),
				'selectors'  => array( $selector => '--sweipe-stats-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_typography_section( 'value_text', esc_html__( 'Value typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="stats"] .sweipe-stat__value' );
		$this->add_typography_section( 'label_text', esc_html__( 'Label typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="stats"] .sweipe-stat__label' );

		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render(): void {
		echo StatsRenderer::render( $this->get_settings_for_display() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
	}
}
