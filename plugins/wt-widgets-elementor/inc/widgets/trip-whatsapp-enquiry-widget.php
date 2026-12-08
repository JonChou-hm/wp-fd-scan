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

namespace WTWE\Widgets\Single_Page_Trip_Whatsapp_Button;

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
if (! class_exists('WTWE_Trip_Whatsapp_Button')) {
	class WTWE_Trip_Whatsapp_Button extends Widget_Base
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
			wp_register_style('trip-whatsapp-enquiry-button', plugins_url('assets/css/trip-whatsapp-enquiry-button' . $prefixed . '.css', WTWE_PLUGIN_FILE), array());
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
			return 'wp-travel-trip-whatsapp-enquiry-button';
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
			return esc_html__('Trip WhatsApp Enquiry Button', 'wt-widgets-elementor');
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
			return array('trip-whatsapp-enquiry-button');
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
			return array('trips-whatsapp-enquiry-script');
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
				'trip_Whatsapp_Button_label',
				[
					'label' => esc_html__('Button Label', 'wt-widgets-elementor'),
					'type' => Controls_Manager::TEXT,
					'default' => esc_html__('Send Message', 'wt-widgets-elementor'),
					'label_block' => true,
				]
			);

			$this->end_controls_section();

			// Style Tab Section for Countdown Label
			$this->start_controls_section(
				'style_section_wnatsapp_enquiry_style',
				[
					'label' => __('Countdown Label', 'wt-widgets-elementor'),
					'tab'   => Controls_Manager::TAB_STYLE,
				]
			);

			// Text Color
			$this->add_control(
				'wnatsapp_enquiry_icon_color',
				[
					'label'     => __('Icon Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .wp-travel-message-whatsapp-widget i' => 'color: {{VALUE}};',
					],
				]
			);

			// Text Color
			$this->add_control(
				'wnatsapp_enquiry_text_color',
				[
					'label'     => __('Text Color', 'wt-widgets-elementor'),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} .wp-travel-message-whatsapp-widget .label' => 'color: {{VALUE}};',
					],
				]
			);

			// Typography
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				[
					'name'     => 'wnatsapp_enquiry_text_typography',
					'selector' => '{{WRAPPER}} .wp-travel-message-whatsapp-widget .label',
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
			$trip_Whatsapp_Button_custom_label = !empty($settings['trip_Whatsapp_Button_label']) ? sanitize_text_field($settings['trip_Whatsapp_Button_label']) : __('Send Message', 'wt-widgets-elementor');

			$wp_travel_settings = wptravel_get_settings();
			$trip_id  = get_the_ID();

			$trip_name = get_the_title( );
			$trip_link = get_permalink( );

			$raw_message = sprintf(
				$wp_travel_settings['whatsapp_initial_message'] . "\n%s - %s",
				$trip_name,
				$trip_link
			);

			// Apply filter so developers can modify it
			$message = apply_filters( 'wptravel_whatsapp_message', $raw_message, $trip_id, $trip_name, $trip_link, $wp_travel_settings,  );

			// Encode for WhatsApp URL
			$encoded_message = urlencode( $message );

			// Filterable WhatsApp number
			$phone_number = $wp_travel_settings['whatsapp_number'];

			// Final WhatsApp link
			$whatsapp_link = apply_filters(
				'wp_travel_trip_whatsapp_link',
				"https://api.whatsapp.com/send/?phone={$phone_number}&text={$encoded_message}&type=phone_number&app_absent=0"
			);


			?>
				<a id="wp-travel-send-message-whatsapp" class="wp-travel-message-whatsapp-widget" data-effect="mfp-move-from-top" href="<?php echo $whatsapp_link ?>" target="_blank">
					<span class="wp-travel-booking-enquiry-message">
						<span class="wp-travel-whatsapp-icon">
							<i class="fab fa-whatsapp"></i>
						</span>
						<span class="label">
							<?php echo esc_html( $trip_Whatsapp_Button_custom_label ); ?>
						</span>
					</span>
				</a>
			<?php
		}

		protected function _content_template()
		{
			?>
			 <#
            var buttonLabel = settings.trip_Whatsapp_Button_label;
            #>
				<a id="wp-travel-send-message-whatsapp" class="wp-travel-message-whatsapp-widget" data-effect="mfp-move-from-top" href="#" target="_blank">
					<span class="wp-travel-booking-enquiry-message">
						<span class="wp-travel-whatsapp-icon">
							<i class="fab fa-whatsapp"></i>
						</span>
						<span class="label">
							 {{{ buttonLabel }}}
						</span>
					</span>
				</a>
	<?php
		}
	}
}
