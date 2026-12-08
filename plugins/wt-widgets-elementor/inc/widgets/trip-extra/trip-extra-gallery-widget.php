<?php

/**
 * This file use to fetch trip extra description using global post
 */

namespace WTWE\Widgets\Single_Page_Trip_Extra_Gallery;

/**
 * @uses elementor widget namespace
 */

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

// Security Note : Blocks direct access to the plugin PHP files.
defined( 'ABSPATH' ) || exit;
/**
 * Create class for register widget
 */
if ( ! class_exists( 'WTWE_Trip_Extra_Gallery' ) ) {
	class WTWE_Trip_Extra_Gallery extends Widget_Base {

		public function __construct( $data = array(), $args = array() ) {
			parent::__construct( $data, $args );
		}

		// create widge name
		public function get_name() {
			return 'wp-travel-trip-extra-gallery';
		}
		// create title of trip-extra-gallery widget name
		public function get_title() {
			return esc_html__( 'Trip Extra Gallery', 'wt-widgets-elementor' );
		}
		// set icon
		public function get_icon() {
			return 'eicon-gallery-grid';
		}
		// set widget under the wp-travel category widgets
		public function get_categories() {
			return array( 'wp-travel-extras' );
		}
		// Register and setup control setting for trip extra gallery
		public function _register_controls() {

			
		}
		protected function _content_template() {
		}


		protected function render() {
			// is editor mode?
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				return;
			}

			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			// Check if WP Travel Pro plugin is active
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) ) {

				// $this->wptravel_widget_trip_extra_gallery_render();
				echo $this->wptravel_widget_trip_extra_gallery_render();
			}
		}

		// Function to get and render guide age
		private function wptravel_widget_trip_extra_gallery_render() {
			ob_start();

			$post_id     = get_the_id();
			$gallery_ids = get_post_meta( $post_id, 'wp_travel_extras_gallery_ids', true );

			?>
			<div class="wptravel-trip-extra-gallery-widget wp-tour-extras-detail">
				<?php if ( $gallery_ids ) { ?>
					<?php if ( ! empty( $gallery_ids ) && is_array( $gallery_ids ) ) : ?>
						<div class="wp-tour-extras-detail-slider-wrap">
							<div class="wp-tour-extras-detail-slider">

								<?php
								foreach ( $gallery_ids as $key => $id ) :
									$img_url       = wp_get_attachment_image_url( $id, 'large' );
									$img_url_large = wp_get_attachment_image_url( $id, 'large' );
									?>
									<div>
										<figure class="wp-tour-extras-detail-thumb"><a href="<?php echo esc_url( $img_url_large ); ?>"><img src="<?php echo esc_url( $img_url ); ?>" alt=""></a></figure>
									</div>

								<?php endforeach; ?>

							</div>
							<div class="wp-tour-extras-detail-slider-nav">
								<?php
								foreach ( $gallery_ids as $key => $id ) :
									$img_url = wp_get_attachment_image_url( $id, 'medium' );
									?>
									<div>
										<figure class="wp-tour-extras-detail-thumb"><img src="<?php echo esc_url( $img_url ); ?>" alt=""></figure>
									</div>

								<?php endforeach; ?>
							</div>
						</div>
					<?php endif; ?>
					<?php
				}
				?>
			</div>

			<?php

			return ob_get_clean();
		}
	}
}
