<?php
/**
 * Switches Widget
 *
 * A column of labelled switches — "Floor lamp", "Warm white scene", "Email me
 * about restocks". Each one is a real `role="switch"` button that the visitor
 * can throw, that answers the keyboard, and that (optionally) remembers where
 * it was left.
 *
 * #543. This exists because a switch is STATE, and the demo layer cannot
 * express state: `wp_kses_post()` strips `aria-checked` and `aria-pressed`, so
 * a hand-written switch can only ever be a PICTURE of one. A control that
 * carries state has to be a widget.
 *
 * The widget owns no colour of its own beyond the theme's tokens; the style
 * controls write `--sweipe-switch-*` on the wrapper and the CSS reads them.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Render\SwitchesRenderer;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class SwitchesWidget
 */
class SwitchesWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-switches';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Switches', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-toggle';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'switch', 'switches', 'toggle', 'on', 'off', 'control', 'smart home' );
	}

	/**
	 * Scripts. Every switch needs one — the state lives in the browser.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Register controls.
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
			'section_switches',
			array(
				'label' => esc_html__( 'Switches', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'group_label',
			array(
				'label'       => esc_html__( 'Group label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Names the set for a screen reader and prints above it. Leave it empty on a set that already sits under a heading.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'switch_label',
			array(
				'label'   => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Floor lamp', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'switch_meta',
			array(
				'label'       => esc_html__( 'Detail', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'A second line under the label — "Living room", "3 bulbs".', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'switch_on',
			array(
				'label'        => esc_html__( 'On to begin with', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$repeater->add_control(
			'switch_disabled',
			array(
				'label'        => esc_html__( 'Unavailable', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'The switch is shown, dimmed, and refuses the throw — a device that is offline, a setting the plan does not include.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'switch_key',
			array(
				'label'       => esc_html__( 'Key', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'The name this switch reports in its change event, and the name it remembers itself under. Defaults to the label.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'switches',
			array(
				'label'       => esc_html__( 'Switches', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ switch_label }}}',
				'default'     => array(
					array(
						'switch_label' => esc_html__( 'Floor lamp', 'sweipe-widgets-for-elementor' ),
						'switch_on'    => 'yes',
					),
					array(
						'switch_label' => esc_html__( 'Warm white scene', 'sweipe-widgets-for-elementor' ),
					),
				),
			)
		);

		$this->add_control(
			'remember',
			array(
				'label'        => esc_html__( 'Remember the position', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Keeps each switch where the visitor left it, in this browser only. Turn it off for a set that should open the same way every time.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'storage_key',
			array(
				'label'       => esc_html__( 'Memory name', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Two sets sharing this name stay in step with each other. Defaults to this widget alone.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'remember' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style section — every control writes a `--sweipe-switch-*` token.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Switch', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$selector = '{{WRAPPER}} [data-sweipe-widget="switches"]';

		$this->add_responsive_control(
			'row_gap',
			array(
				'label'      => esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( $selector => '--sweipe-switch-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'row_background',
			array(
				'label'     => esc_html__( 'Row background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-switch-row-bg: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'row_color',
			array(
				'label'     => esc_html__( 'Label colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-switch-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'meta_color',
			array(
				'label'     => esc_html__( 'Detail colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-switch-meta-color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'row_radius',
			array(
				'label'      => esc_html__( 'Row radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( $selector => '--sweipe-switch-row-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'row_padding',
			array(
				'label'      => esc_html__( 'Row padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'selectors'  => array(
					$selector => '--sweipe-switch-row-pad: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'track_off',
			array(
				'label'     => esc_html__( 'Track — off', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-switch-track-off: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'track_on',
			array(
				'label'     => esc_html__( 'Track — on', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-switch-track-on: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'knob_color',
			array(
				'label'     => esc_html__( 'Knob', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-switch-knob: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'track_width',
			array(
				'label'      => esc_html__( 'Track width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 36, 'max' => 80 ) ),
				'selectors'  => array( $selector => '--sweipe-switch-track-w: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'track_height',
			array(
				'label'      => esc_html__( 'Track height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 48 ) ),
				'selectors'  => array( $selector => '--sweipe-switch-track-h: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_typography_section( 'switch_text', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="switches"] .sweipe-switch__label' );

		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render(): void {
		echo SwitchesRenderer::render( $this->get_settings_for_display(), array(), (string) $this->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
	}
}
