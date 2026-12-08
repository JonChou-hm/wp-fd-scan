<?php
/**
 * Countdown Widget
 *
 * Elementor widget for countdown timers.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Utils;

/**
 * Class CountdownWidget
 *
 * Countdown timer widget for Elementor.
 */
class CountdownWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-countdown';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Countdown', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-countdown';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'countdown', 'timer', 'clock', 'date', 'time' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_countdown_controls();
		$this->register_display_controls();
		$this->register_expire_controls();
		$this->register_box_style_controls();
		$this->register_content_style_controls();
		$this->register_label_style_controls();
		$this->register_message_style_controls();
	}

	/**
	 * Register countdown settings controls.
	 *
	 * @return void
	 */
	private function register_countdown_controls(): void {
		$this->start_controls_section(
			'section_countdown',
			array(
				'label' => esc_html__( 'Countdown', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'countdown_type',
			array(
				'label'   => esc_html__( 'Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'due_date'  => esc_html__( 'Due Date', 'sweipe-widgets-for-elementor' ),
					'evergreen' => esc_html__( 'Evergreen Timer', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'due_date',
			)
		);

		$this->add_control(
			'due_date',
			array(
				'label'       => esc_html__( 'Due Date', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::DATE_TIME,
				'default'     => gmdate( 'Y-m-d H:i', strtotime( '+1 month' ) + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ),
				/* translators: %s: Time zone. */
				'description' => sprintf( esc_html__( 'Date set according to your timezone: %s.', 'sweipe-widgets-for-elementor' ), Utils::get_timezone_string() ),
				'condition'   => array(
					'countdown_type' => 'due_date',
				),
			)
		);

		$this->add_control(
			'evergreen_hours',
			array(
				'label'       => esc_html__( 'Hours', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 47,
				'min'         => 0,
				'max'         => 999,
				'placeholder' => esc_html__( 'Hours', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'countdown_type' => 'evergreen',
				),
			)
		);

		$this->add_control(
			'evergreen_minutes',
			array(
				'label'       => esc_html__( 'Minutes', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 59,
				'min'         => 0,
				'max'         => 59,
				'placeholder' => esc_html__( 'Minutes', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'countdown_type' => 'evergreen',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register display controls.
	 *
	 * @return void
	 */
	private function register_display_controls(): void {
		$this->start_controls_section(
			'section_display',
			array(
				'label' => esc_html__( 'Display', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_days',
			array(
				'label'        => esc_html__( 'Days', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_hours',
			array(
				'label'        => esc_html__( 'Hours', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_minutes',
			array(
				'label'        => esc_html__( 'Minutes', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_seconds',
			array(
				'label'        => esc_html__( 'Seconds', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_labels',
			array(
				'label'        => esc_html__( 'Show Labels', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'custom_labels',
			array(
				'label'        => esc_html__( 'Custom Labels', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'condition'    => array(
					'show_labels' => 'yes',
				),
			)
		);

		$this->add_control(
			'label_days',
			array(
				'label'       => esc_html__( 'Days Label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Days', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Days', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'show_labels'   => 'yes',
					'custom_labels' => 'yes',
					'show_days'     => 'yes',
				),
			)
		);

		$this->add_control(
			'label_hours',
			array(
				'label'       => esc_html__( 'Hours Label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Hours', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Hours', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'show_labels'   => 'yes',
					'custom_labels' => 'yes',
					'show_hours'    => 'yes',
				),
			)
		);

		$this->add_control(
			'label_minutes',
			array(
				'label'       => esc_html__( 'Minutes Label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Minutes', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Minutes', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'show_labels'   => 'yes',
					'custom_labels' => 'yes',
					'show_minutes'  => 'yes',
				),
			)
		);

		$this->add_control(
			'label_seconds',
			array(
				'label'       => esc_html__( 'Seconds Label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Seconds', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Seconds', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'show_labels'   => 'yes',
					'custom_labels' => 'yes',
					'show_seconds'  => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register expire action controls.
	 *
	 * @return void
	 */
	private function register_expire_controls(): void {
		$this->start_controls_section(
			'section_expire_actions',
			array(
				'label' => esc_html__( 'Expire Actions', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'expire_action',
			array(
				'label'   => esc_html__( 'Action', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'     => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'hide'     => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
					'message'  => esc_html__( 'Show Message', 'sweipe-widgets-for-elementor' ),
					'redirect' => esc_html__( 'Redirect', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'none',
			)
		);

		$this->add_control(
			'expire_message',
			array(
				'label'     => esc_html__( 'Message', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXTAREA,
				'default'   => esc_html__( 'This offer has expired!', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'expire_action' => 'message',
				),
			)
		);

		$this->add_control(
			'expire_redirect_url',
			array(
				'label'       => esc_html__( 'Redirect URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'expire_action' => 'redirect',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register box style controls.
	 *
	 * @return void
	 */
	private function register_box_style_controls(): void {
		$this->start_controls_section(
			'section_box_style',
			array(
				'label' => esc_html__( 'Boxes', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'container_width',
			array(
				'label'      => esc_html__( 'Container Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 1200,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="countdown"]' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'items_per_row',
			array(
				'label'       => esc_html__( 'Items Per Row', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''  => esc_html__( 'Auto (wrap to fit)', 'sweipe-widgets-for-elementor' ),
					'1' => esc_html__( '1 per row', 'sweipe-widgets-for-elementor' ),
					'2' => esc_html__( '2 per row', 'sweipe-widgets-for-elementor' ),
					'3' => esc_html__( '3 per row', 'sweipe-widgets-for-elementor' ),
					'4' => esc_html__( '4 per row', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'Auto lets the boxes keep a minimum width and wrap. A fixed count makes them share the row equally instead — use it when the countdown sits in a narrow column and would otherwise wrap 3 + 1.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'box_min_width',
			array(
				'label'       => esc_html__( 'Box Min Width', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min' => 0,
						'max' => 200,
					),
				),
				'description' => esc_html__( 'Ignored when Items Per Row is set.', 'sweipe-widgets-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} [data-sweipe-widget="countdown"]' => '--sweipe-countdown-min-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'box_align',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start'    => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'        => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'      => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
					'space-between' => array(
						'title' => esc_html__( 'Space Between', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-justify-space-between-h',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="countdown"]' => '--sweipe-countdown-align: {{VALUE}};',
				),
			)
		);

		$this->add_background_control(
			'box_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-item]'
		);

		$this->add_responsive_control(
			'box_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-countdown-item]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_border_control( 'box_border', '[data-countdown-item]' );

		$this->add_border_radius_control(
			'box_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-item]'
		);

		$this->add_box_shadow_control( 'box_shadow', '[data-countdown-item]' );

		$this->add_responsive_control(
			'box_gap',
			array(
				'label'      => esc_html__( 'Gap Between Boxes', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				// No default on purpose. {{WRAPPER}} is multi-class, so a non-empty
				// default here emits gap at (0,3,0) outside any media query and
				// silently beat countdown.css's own 10px/8px reductions on every
				// instance that ever existed — which is the #107 overflow the
				// 480px block was written to fix. The sheet owns the default.
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="countdown"]' => '--sweipe-countdown-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register content style controls.
	 *
	 * @return void
	 */
	private function register_content_style_controls(): void {
		$this->start_controls_section(
			'section_content_style',
			array(
				'label' => esc_html__( 'Numbers', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'number_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-value]'
		);

		$this->add_typography_section(
			'number',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-value]'
		);

		$this->add_control(
			'figure_style',
			array(
				'label'       => esc_html__( 'Figures', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				// Empty so the sheet's tabular-nums stays the default — a
				// non-empty default would emit at (0,3,0) and be unbeatable.
				'default'     => '',
				'options'     => array(
					''       => esc_html__( 'Tabular (default)', 'sweipe-widgets-for-elementor' ),
					'normal' => esc_html__( 'Proportional', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'Tabular figures keep every digit the same width so the numbers do not jitter as they tick.', 'sweipe-widgets-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} [data-countdown-value]' => 'font-variant-numeric: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register label style controls.
	 *
	 * @return void
	 */
	private function register_label_style_controls(): void {
		$this->start_controls_section(
			'section_label_style',
			array(
				'label'     => esc_html__( 'Labels', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_labels' => 'yes',
				),
			)
		);

		$this->add_color_control(
			'label_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-label]'
		);

		$this->add_typography_section(
			'label',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-label]'
		);

		$this->add_responsive_control(
			'label_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-countdown-label]' => 'margin-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register expired-message style controls.
	 *
	 * The message is the one string a marketer is most likely to want styled and
	 * nothing could reach it: countdown.css paints it and no control existed.
	 *
	 * @return void
	 */
	private function register_message_style_controls(): void {
		$this->start_controls_section(
			'section_message_style',
			array(
				'label'     => esc_html__( 'Expired Message', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'expire_action' => 'message',
				),
			)
		);

		$this->add_color_control(
			'message_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-message]'
		);

		$this->add_typography_section(
			'message',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-countdown-message]'
		);

		$this->add_responsive_control(
			'message_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-countdown-message]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Get the countdown end date as timestamp.
	 *
	 * @param array $settings Widget settings.
	 * @return int Timestamp.
	 */
	private function get_countdown_date( array $settings ): int {
		if ( 'evergreen' === $settings['countdown_type'] ) {
			$hours   = absint( $settings['evergreen_hours'] ?? 47 );
			$minutes = absint( $settings['evergreen_minutes'] ?? 59 );
			return time() + ( $hours * HOUR_IN_SECONDS ) + ( $minutes * MINUTE_IN_SECONDS );
		}

		$due_date = $settings['due_date'] ?? '';
		if ( empty( $due_date ) ) {
			return strtotime( '+1 month' );
		}

		return strtotime( $due_date ) - ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$countdown_date = $this->get_countdown_date( $settings );
		$show_labels    = 'yes' === $settings['show_labels'];
		$custom_labels  = 'yes' === $settings['custom_labels'];

		$items = array(
			'days'    => array(
				'show'  => 'yes' === $settings['show_days'],
				'label' => $custom_labels && ! empty( $settings['label_days'] )
					? $settings['label_days']
					: esc_html__( 'Days', 'sweipe-widgets-for-elementor' ),
			),
			'hours'   => array(
				'show'  => 'yes' === $settings['show_hours'],
				'label' => $custom_labels && ! empty( $settings['label_hours'] )
					? $settings['label_hours']
					: esc_html__( 'Hours', 'sweipe-widgets-for-elementor' ),
			),
			'minutes' => array(
				'show'  => 'yes' === $settings['show_minutes'],
				'label' => $custom_labels && ! empty( $settings['label_minutes'] )
					? $settings['label_minutes']
					: esc_html__( 'Minutes', 'sweipe-widgets-for-elementor' ),
			),
			'seconds' => array(
				'show'  => 'yes' === $settings['show_seconds'],
				'label' => $custom_labels && ! empty( $settings['label_seconds'] )
					? $settings['label_seconds']
					: esc_html__( 'Seconds', 'sweipe-widgets-for-elementor' ),
			),
		);

		$data_attrs = array(
			'data-countdown-date="' . esc_attr( gmdate( 'c', $countdown_date ) ) . '"',
			'data-countdown-type="' . esc_attr( $settings['countdown_type'] ) . '"',
			'data-expire-action="' . esc_attr( $settings['expire_action'] ?? 'none' ) . '"',
		);

		if ( 'message' === $settings['expire_action'] && ! empty( $settings['expire_message'] ) ) {
			$data_attrs[] = 'data-expire-message="' . esc_attr( $settings['expire_message'] ) . '"';
		}

		if ( 'redirect' === $settings['expire_action'] && ! empty( $settings['expire_redirect_url']['url'] ) ) {
			$data_attrs[] = 'data-expire-redirect="' . esc_url( $settings['expire_redirect_url']['url'] ) . '"';
		}

		if ( 'evergreen' === $settings['countdown_type'] ) {
			$data_attrs[] = 'data-evergreen-hours="' . absint( $settings['evergreen_hours'] ?? 47 ) . '"';
			$data_attrs[] = 'data-evergreen-minutes="' . absint( $settings['evergreen_minutes'] ?? 59 ) . '"';
		}

		if ( ! empty( $settings['items_per_row'] ) ) {
			$data_attrs[] = 'data-items-per-row="' . esc_attr( $settings['items_per_row'] ) . '"';
		}

		echo wp_kses_post( '<div data-sweipe-widget="countdown" ' . implode( ' ', $data_attrs ) . '>' );
		?>
			<?php foreach ( $items as $key => $item ) : ?>
				<?php if ( $item['show'] ) : ?>
					<div data-countdown-item="<?php echo esc_attr( $key ); ?>">
						<span data-countdown-value>00</span>
						<?php if ( $show_labels ) : ?>
							<span data-countdown-label><?php echo esc_html( $item['label'] ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
			<div data-countdown-message style="display: none;"></div>
		</div>
		<?php
	}
}
