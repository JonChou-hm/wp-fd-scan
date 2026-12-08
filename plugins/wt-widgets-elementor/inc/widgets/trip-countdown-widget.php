<?php

/**
 * Trip Countdown class.
 *
 * @category   Class
 * @package    WTWidgetsElementor
 * @author     WP Travel
 * @license    https://opensource.org/licenses/GPL-2.0 GPL-2.0-only
 * @since      1.0.0
 * php version 7.4
 */

namespace WTWE\Widgets\Single_Page_Trip_Countdown;

use WP_Travel_Helpers_Trip_Dates;
use Elementor\Widget_Base;
use Elementor\Controls_Manager;


// Security Note: Blocks direct access to the plugin PHP files.
defined('ABSPATH') || exit;

/**
 * Trip Tabs widget class.
 *
 * @since 1.0.0
 */
if (! class_exists('WTWE_Trip_Countdown')) {
	class WTWE_Trip_Countdown extends Widget_Base
	{

		/**
		 * Class constructor.
		 *
		 * @param array $data Widget data.
		 * @param array $args Widget arguments.
		 */
		public function __construct($data = array(), $args = null)
		{
			parent::__construct($data, $args);
			$prefixed = defined(WP_DEBUG) ? '.min' : '';
			wp_register_style('trip-countdown', plugins_url('assets/css/trip-countdown' . $prefixed . '.css', WTWE_PLUGIN_FILE), array());
			wp_register_script('trips-countdown-script', plugins_url('assets/js/trip-countdown' . $prefixed . '.js', WTWE_PLUGIN_FILE));
		}


		/**
		 * Retrieve the widget name.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return string Widget name
		 */
		public function get_name()
		{
			return 'wp-travel-trip-countdown';
		}

		/**
		 * Retrieve the widget title.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return string Widget title
		 */
		public function get_title()
		{
			return esc_html__('Trip Date Countdown', 'wt-widgets-elementor');
		}

		/**
		 * Retrieve the widget icon.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return string Widget icon
		 */
		public function get_icon()
		{
			return 'eicon-counter';
		}

		/**
		 * Retrieve the list of categories the widget belongs to.
		 *
		 * Used to determine where to display the widget in the editor.
		 *
		 * Note that currently Elementor supports only one category.
		 * When multiple categories passed, Elementor uses the first one.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return array Widget categories.
		 */
		public function get_categories()
		{
			return array('wp-travel-single');
		}

		/**
		 * Enqueue styles.
		 */
		public function get_style_depends()
		{
			return array('trip-countdown');
		}

		/**
		 * Enqueue the scripts that the widget depends on.
		 *
		 * @since 1.0.0
		 *
		 * @access public
		 *
		 * @return array dependency scripts.
		 */
		public function get_script_depends()
		{
			return array('trips-countdown-script');
		}

		/**
		 * Register the widget controls.
		 *
		 * Adds different input fields to allow the user to change and bookize the widget settings.
		 *
		 * @since 1.0.0
		 *
		 * @access protected
		 */
		protected function _register_controls()
		{
			$this->start_controls_section(
				'content_section',
				array(
					'label' => __('Content', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_control(
				'trip_countdown_label',
				[
					'label' => esc_html__('Countdown Label', 'wt-widgets-elementor'),
					'type' => Controls_Manager::TEXT,
					'default' => esc_html__('Next Tour Starts In:', 'wt-widgets-elementor'),
					'label_block' => true,
				]
			);

			$this->end_controls_section();

			// Style Tab Section for Countdown Label
			$this->start_controls_section(
				'style_section_countdown_label',
				[
					'label' => __('Countdown Label', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				]
			);

			// Text Color
			$this->add_control(
				'countdown_label_color',
				[
					'label'     => __('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .wptravel-tour-date-countdown .title' => 'color: {{VALUE}};',
					],
				]
			);

			// Typography
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				[
					'name'     => 'countdown_label_typography',
					'selector' => '{{WRAPPER}} .wptravel-tour-date-countdown span.title',
				]
			);


			$this->end_controls_section();

			$this->start_controls_section(
				'style_section_countdown_counter',
				[
					'label' => __('Countdown Counter', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				]
			);

			$this->add_control(
				'countdown_counter_bg_color',
				[
					'label'     => __('Counter Background', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .wptravel-tour-date-countdown .time-unit' => 'background: {{VALUE}};',
					],
				]
			);

			$this->add_control(
				'countdown_counter_number_color',
				[
					'label'     => __('Counter Number Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .wptravel-tour-date-countdown .time-unit .time-number' => 'color: {{VALUE}};',
					],
				]
			);

			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				[	
					'label'    => __( 'Countdown Number Typography', 'wt-widgets-elementor' ),
					'name'     => 'countdown_number_typography',
					'selector' => '{{WRAPPER}} .wptravel-tour-date-countdown .time-unit .time-number',
				]
			);

			$this->add_control(
				'countdown_counter_text_color',
				[
					'label'     => __('Counter Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .wptravel-tour-date-countdown .time-unit .time-label' => 'color: {{VALUE}};',
					],
				]
			);

			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				[	
					'label'    => __( 'Countdown Text Typography', 'wt-widgets-elementor' ),
					'name'     => 'countdown_text_typography',
					'selector' => '{{WRAPPER}} .wptravel-tour-date-countdown .time-unit .time-label',
				]
			);

			// Padding
			$this->add_responsive_control(
				'countdown_counter_padding',
				[
					'label'      => __('Counter Padding', 'wt-widgets-elementor'),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => ['px', '%', 'em'],
					'selectors'  => [
						'{{WRAPPER}} .wptravel-tour-date-countdown .time-unit' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					],
				]
			);

			$this->end_controls_section();

		}

		/**
		 * Render the widget output on the frontend.
		 *
		 * Written in PHP and used to generate the final HTML.
		 *
		 * @since 1.0.0
		 *
		 * @access protected
		 */
		protected function render()
		{
			if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
				return;
			}

			$settings = $this->get_settings_for_display();
			$trip_countdown_custom_label = !empty($settings['trip_countdown_label']) ? sanitize_text_field($settings['trip_countdown_label']) : __('Next Tour Starts In:', 'wt-widgets-elementor');

			$trip_id  = get_the_ID();

			if (! empty($trip_id) && $trip_id > 0) {
				$fixed_departure = WP_Travel_Helpers_Trip_Dates::is_fixed_departure($trip_id);
				$dates           = wptravel_get_fixed_departure_date($trip_id);

				// Convert string data of $dates to an array
				$dates_array = array_filter(array_map('trim', explode("\n", $dates)));
				$now_ts = current_time('timestamp');
				$future_dates = [];

				foreach ($dates_array as $date_str) {
					$ts = strtotime($date_str);
					if ($ts !== false && $ts > $now_ts) {
						$future_dates[$ts] = $date_str;
					}
				}

				// Sort by timestamp ascending
				ksort($future_dates);

				$target_date = !empty($future_dates) ? reset($future_dates) : null;

				if ($target_date):
?>
					<div class="wptravel-tour-date-countdown" style="margin-top: 20px">
						<span class="title"><?php echo esc_html($trip_countdown_custom_label); ?></span>
						<div class="tour-date-countdown" data-date="<?php echo esc_attr(date_i18n('Y-m-d', strtotime($target_date))); ?>">
							<div class="time-unit"><span class="time-number" id="days">00</span><span class="time-label">Days</span></div>
							<div class="time-unit"><span class="time-number" id="hours">00</span><span class="time-label">Hours</span></div>
							<div class="time-unit"><span class="time-number" id="minutes">00</span><span class="time-label">Minutes</span></div>
							<div class="time-unit"><span class="time-number" id="seconds">00</span><span class="time-label">Seconds</span></div>
						</div>
					</div>
					<script>
						document.addEventListener('DOMContentLoaded', function() {
							const countdown = document.querySelector(".tour-date-countdown");
							if (!countdown) return;

							const launchDateStr = countdown.getAttribute("data-date");
							const launchDate = new Date(launchDateStr + "T23:59:59");

							function updateCountdown() {
								const now = new Date();
								const distance = launchDate.getTime() - now.getTime();

								if (distance <= 0) {
									const countdownEl = document.querySelector(".wptravel-tour-date-countdown");
									if (countdownEl) countdownEl.style.display = "none";
									return;
								}

								const days = Math.floor(distance / (1000 * 60 * 60 * 24));
								const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
								const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
								const seconds = Math.floor((distance % (1000 * 60)) / 1000);

								document.getElementById("days").textContent = days.toString().padStart(2, "0");
								document.getElementById("hours").textContent = hours.toString().padStart(2, "0");
								document.getElementById("minutes").textContent = minutes.toString().padStart(2, "0");
								document.getElementById("seconds").textContent = seconds.toString().padStart(2, "0");
							}

							updateCountdown();
							setInterval(updateCountdown, 1000);
						});
					</script>
				<?php endif; ?>
			<?php
			}
		}

		protected function _content_template()
		{
			?>
			<#
				view.addInlineEditingAttributes( 'title' , 'none' );
				#>
				<div class="wptravel-tour-date-countdown" style="margin-top: 20px">
					<span class="title"><?php echo esc_html__('Next Tour Starts In:', 'wp-travel'); ?></span>
					<div class="tour-date-countdown" data-date="2025-12-31">
						<div class="time-unit"><span class="time-number" id="days">00</span><span class="time-label">Days</span></div>
						<div class="time-unit"><span class="time-number" id="hours">00</span><span class="time-label">Hours</span></div>
						<div class="time-unit"><span class="time-number" id="minutes">00</span><span class="time-label">Minutes</span></div>
						<div class="time-unit"><span class="time-number" id="seconds">00</span><span class="time-label">Seconds</span></div>
					</div>
				</div>
	<?php
		}
	}
}
