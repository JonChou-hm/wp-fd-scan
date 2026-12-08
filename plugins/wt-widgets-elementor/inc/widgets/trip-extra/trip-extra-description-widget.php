<?php
/**
 * This file use to fetch trip extra description using global post.
 *
 * @package WTWidgetsElementor
 */

namespace WTWE\Widgets\Single_Page_Trip_Extra_Description;

/**
 * Trip Extra Description Widget
 *
 * This widget is used to display trip extra description for trips in the WP Travel Elementor Widgets plugin.
 *
 * @uses elementor widget namespace
 */

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

// Security Note : Blocks direct access to the plugin PHP files.
defined( 'ABSPATH' ) || exit;
/**
 * Create class for register widget
 */
if ( ! class_exists( 'WTWE_Trip_Extra_Description' ) ) {
	/**
	 * Class WTWE_Trip_Extra_Description
	 *
	 * This class defines the Trip Extra Description widget for the WP Travel Elementor Widgets plugin.
	 * It extends the Widget_Base class provided by Elementor.
	 *
	 * @package WP_Travel_Elementor_Widgets
	 */
	class WTWE_Trip_Extra_Description extends Widget_Base {
		/**
		 * Constructor for the Trip Extra Description Widget.
		 *
		 * @param array $data Data for the widget.
		 * @param array $args Additional arguments for the widget.
		 */
		public function __construct( $data = array(), $args = array() ) {
			parent::__construct( $data, $args );
		}

		/**
		 * Create widget name.
		 */
		public function get_name() {
			return 'wp-travel-trip-extra-description';
		}
		/**
		 * Create title of trip-extra-description widget name.
		 */
		public function get_title() {
			return esc_html__( 'Trip Extra Description', 'wt-widgets-elementor' );
		}
		/**
		 * Create icon for trip-extra-description widget.
		 */
		public function get_icon() {
			return 'eicon-navigation-horizontal';
		}
		/**
		 * Create category for trip-extra-description widget.
		 */
		public function get_categories() {
			return array( 'wp-travel-extras' );
		}
		/**
		 * Register controls for trip-extra-description widget.
		 */
		public function _register_controls() {

			$this->start_controls_section(
				'section_style',
				array(
					'label' => esc_html__( 'Style', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) ) {
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'content_typography',
						'selector' => '{{WRAPPER}} .wptravel-trip-extra-description-widget',
					)
				);
				$this->add_control(
					'trip_extra_description_color',
					array(
						'label'     => esc_html__( 'Color', 'wt-widgets-elementor' ),
						'type'      => \Elementor\Controls_Manager::COLOR,
						'selectors' => array(
							'{{WRAPPER}} .wptravel-trip-extra-description-widget' => 'color:{{VALUE}}',
						),
					)
				);
				$this->add_control(
					'trip_extra_description_alignment',
					array(
						'label'     => esc_html__( 'Text Alignment', 'wt-widgets-elementor' ),
						'type'      => Controls_Manager::CHOOSE,
						'options'   => array(
							'left'   => array(
								'title' => esc_html__( 'Left', 'wt-widgets-elementor' ),
								'icon'  => 'eicon-text-align-left',
							),
							'center' => array(
								'title' => esc_html__( 'Center', 'wt-widgets-elementor' ),
								'icon'  => 'eicon-text-align-center',
							),
							'right'  => array(
								'title' => esc_html__( 'Right', 'wt-widgets-elementor' ),
								'icon'  => 'eicon-text-align-right',
							),
						),
						'default'   => 'left',
						'selectors' => array(
							'{{WRAPPER}} .wptravel-trip-extra-description-widget' => 'text-align: {{VALUE}};',
						),
					)
				);
				// Add remaining style controls here.
				$this->end_controls_section();
			} else {
				$this->add_control(
					'trip_extra_description_color',
					array(
						'label'     => esc_html__( 'Color', 'wt-widgets-elementor' ),
						'type'      => \Elementor\Controls_Manager::COLOR,
						'selectors' => array(
							'{{WRAPPER}} .wptravel-trip-extra-description-widget' => 'color:{{VALUE}}',
						),
					)
				);
				// Add remaining style controls here.
				$this->end_controls_section();
			}
		}
		/**
		 * Render trip-extra-description widget output on the editor.
		 */
		protected function _content_template() {
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				?>
				<p class="wptravel-trip-extra-description-widget">
					<?php echo esc_html__( 'Contrary to popular belief, Lorem Ipsum is not simply random text.', 'wt-widgets-elementor' ); ?>
				</p>
				<?php
			} else {
				echo esc_html__( 'No Tour Extras Description', 'wt-widgets-elementor' );
			}
		}

		/**
		 * Render trip-extra-description widget output on the frontend.
		 */
		protected function render() {
			// is editor mode?
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				return;
			}

			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			// Check if WP Travel Pro plugin is active.
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) ) {

				// $this->wptravel_widget_trip_extra_description_render();
				echo $this->wptravel_widget_trip_extra_description_render();
			}
		}

		/**
		 * Render the trip extra description widget.
		 *
		 * @return string
		 */
		private function wptravel_widget_trip_extra_description_render() {
			ob_start();

			$post_id = get_the_ID();

			$meta_value = get_post_meta( $post_id, 'wp_travel_tour_extras_metas', true );
			$meta_data  = maybe_unserialize( $meta_value );

			if ( isset( $meta_data['extras_item_description'] ) ) {
				$extras_item_description = $meta_data['extras_item_description'];
			}
			?>

				<p class="wptravel-trip-extra-description-widget">
					<?php
					if ( $extras_item_description ) {
						echo esc_html( $extras_item_description, 'wt-widgets-elementor' );
					} else {
						echo esc_html( 'Contrary to popular belief, Lorem Ipsum is not simply random text. It has roots in a piece of classical Latin literature from 45 BC, making it over 2000 years old.', 'wt-widgets-elementor' );
					}
					?>
				</p>

			<?php
			return ob_get_clean();
		}
	}
}
