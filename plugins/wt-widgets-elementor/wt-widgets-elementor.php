<?php
/**
 * Plugin Name: WT Widgets for Elementor
 * Plugin URI:
 * Description: The WT Widgets for Elementor Plugin seamlessly integrates with WP Travel, offering widgets for trip search, filters, sliders, and more. It empowers users to enhance their travel websites built with Elementor, creating visually appealing interfaces with comprehensive functionality. It's the perfect solution for building attractive and user-friendly travel websites.
 * Version: 1.4.9
 * Author: WP Travel
 * Author URI: https://wptravel.io/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 7.1
 * Elementor tested up to: 3.30
 *
 * Text Domain: wt-widgets-elementor
 * Domain Path: /i18n/languages/
 *
 * @package WTWidgetsElementor
 * @category Addon
 * @author WP Travel
 */

namespace WTWE;

use WTWE\Helper\WTWE_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WTWE_PLUGIN_FILE', __FILE__ );
define( 'WTWE_ABSPATH', __DIR__ . '/' );
define( 'WTWE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WTWE_PLUGIN_PATH', untrailingslashit( plugin_dir_path( __FILE__ ) ) );
define( 'WTWE_VERSION', '1.0.0' );
define( 'WTWE_API_VERSION', 'v1' );
define( 'WTWE_PLUGIN_URL', trailingslashit( plugins_url( '/', __FILE__ ) ) );
define( 'WTWE_TEXT_DOMAIN', 'wt-widgets-elementor' );
define( 'WTWE_MINIMUM_WPTRAVEL_VERSION', '7.3.0' );
define( 'WTWE_MINIMUM_ELEMENTOR_VERSION', '3.15.0' );

if ( ! class_exists( 'WTWE\WTWidgets' ) ) {
	/**
	 * Main WT Widgets for Elementor Class (singleton).
	 *
	 * @since 1.0
	 */
	final class WTWidgets {

		/**
		 * WT Widgets for Elementor version.
		 *
		 * @var string
		 */
		public $version = '1.4.8';
		/**
		 * WT Widgets for Elementor API version.
		 *
		 * @var string
		 */
		public $api_version = 'v1';

		/**
		 * The single instance of the class.
		 *
		 * @var WTWidgets
		 * @since 1.0.0
		 */
		protected static $instance = null;

		/**
		 * The text domain name of WT Widgets for Elementor.
		 *
		 * @package WTWidgetsElementor
		 * @since 1.0.0
		 */
		protected $text_domain_name = 'wt-widgets-elementor';

		/**
		 * Main WTWidgets Instance.
		 * Ensures only one instance of WTWidgets is loaded or can be loaded.
		 *
		 * @since 1.0.0
		 * @static
		 * @return WTWidgets - Main instance.
		 */
		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}
		/**
		 * WTWidgets Constructor.
		 *
		 * @since 1.0.0
		 */
		public function __construct() {
			$this->define_constants();
			$this->includes();
			$this->init_hooks();
		}

		/**
		 * Create Init function
		 *
		 * All Hook List For all function
		 */
		public function init_hooks() {
			add_action( 'plugins_loaded', array( $this, 'load_plugin_textdomain' ) );
			add_action( 'elementor/frontend/after_register_styles', array( $this, 'register_widget_styles' ) );
			add_action( 'elementor/frontend/after_enqueue_styles', array( $this, 'enqueue_widget_styles' ) );

			// add_action( 'elementor/editor/before_enqueue_styles', array( $this, 'register_widget_scripts' ) );
			// add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'enqueue_widget_scripts' ) );
			add_action( 'elementor/editor/localize_settings', array( $this, 'wtwe_editor_localize' ) );

			add_action('init', function () {
				add_action('wp_ajax_trip_load_more', array( $this, 'wptravel_handle_trip_load_more_grid' ));
				add_action('wp_ajax_nopriv_trip_load_more', array( $this, 'wptravel_handle_trip_load_more_grid' ));
			});

			add_action('wp_enqueue_scripts', function() {
				wp_enqueue_script('trip-load-more', plugins_url( 'assets/js/trip-load-more.js', WTWE_PLUGIN_FILE ), ['jquery'], '1.0', true);
				wp_localize_script('trip-load-more', 'trip_ajax', [
					'ajaxurl' => admin_url('admin-ajax.php'),
					'nonce'   => wp_create_nonce('trip_load_more_nonce'),
				]);
			});

		}

		public function wptravel_handle_trip_load_more_grid() {
			check_ajax_referer('trip_load_more_nonce', 'nonce');


			$settings = ( $_POST['settings'] );

			$args = [
				'post_type'      => 'itineraries',
				'post_status'    => 'publish',
				'posts_per_page' => intval($_POST['posts_per_page']),
				'offset'         => intval($_POST['offset']),
				'orderby'        => isset( $settings['content_type_sorting_orderby'] ) ? sanitize_text_field($settings['content_type_sorting_orderby']) : 'date',
				'order'          => isset( $settings['content_type_sorting_order'] ) ? sanitize_text_field($settings['content_type_sorting_order']) : 'ASC',
			];
			
			// Add taxonomy filtering if needed
			if (!empty($_POST['content_type']) && !empty($_POST['query_term'])) {
				$args['tax_query'] = [
					[
						'taxonomy' => sanitize_text_field($_POST['content_type']),
						'field'    => 'term_id',
						'terms'    => explode(',', sanitize_text_field($_POST['query_term'])),
					],
				];
			}

			$query = new \WP_Query($args);
		
			if ($query->have_posts()) {


				ob_start();
				while ($query->have_posts()) {
					$query->the_post();

					$trip_id                          = get_the_ID();
					$args                             = $args_regular = array('trip_id' => $trip_id);
					$trip_price                       = \WP_Travel_Helpers_Pricings::get_price($args);
					$args_regular                     = $args;
					$args_regular['is_regular_price'] = true;
					$regular_price                    = \WP_Travel_Helpers_Pricings::get_price($args_regular);
					$enable_sale                      = \WP_Travel_Helpers_Trips::is_sale_enabled(
						array(
							'trip_id' => $trip_id,
							'from_price_sale_enable' => true,
						)
					);
					$is_fixed_departure               = \WP_Travel_Helpers_Trip_Dates::is_fixed_departure($trip_id);
					$group_size = wptravel_get_group_size($trip_id);
					
					if( $_POST['type'] == 'grid' ){
						if ($settings['trips_type_design_grid'] == 'design-1') :
							wptravel_get_template_part('v2/content', 'archive-itineraries');
						endif;
						if ($settings['trips_type_design_grid'] == 'design-2') :
						?>
							<div class="wtwe-trips-by-type">
								<div class="wtwe-trips-by-type-img-container 
											<?php
											if ($settings['show_image'] != 'yes') {
												echo 'wtwe-hidden';
											}
											?>
									">
									<a href="<?php esc_url(the_permalink($trip_id)); ?>" class="wtwe-trips-by-type-link">
										<?php echo wp_kses_post(wptravel_get_post_thumbnail($trip_id, 'wp_travel_thumbnail')); ?>
										<?php
										if ($trip_price > 0 && $regular_price > $trip_price) {
											$save = (1 - ((float) $trip_price / (float) $regular_price)) * 100;
											$save = number_format($save, 2, '.', ',');
											if ($settings['show_trip_minimal_badge'] == 'yes') {
										?>
												<div class="wtwe-trips-by-type-discount 
													<?php
													if ($settings['show_trip_sale_badge'] != 'yes') {
														echo 'wtwe-hidden';
													}
													?>
											">
													<?php echo esc_html($settings['minimal_badge_custom_text']); ?>
												</div>
											<?php } else { ?>
												<div class="wtwe-trips-by-type-discount 
													<?php
													if ($settings['show_trip_sale_badge'] != 'yes') {
														echo 'wtwe-hidden';
													}
													?>
											">
													<?php echo esc_html($save) . esc_html__('% off', 'wt-widgets-elementor'); ?>
												</div>
										<?php
											}
										}
										?>
									</a>
								</div>
								<div class="wtwe-trips-by-type-body 
											<?php
											if ($settings['show_body'] != 'yes') {
												echo 'wtwe-hidden';
											}
											?>
									">
									<div class="wtwe-trips-by-type-inner-body">
										<div class="wtwe-trips-by-type-header">
											<div class="wtwe-trips-by-type-inner-header">
												<div class="wtwe-trips-by-type-title-container 
													<?php
													if ($settings['show_trip_title'] != 'yes') {
														echo 'wtwe-hidden';
													}
													?>
													">
													
														<h2 class="wtwe-trips-by-type-grid-title"><a href="<?php esc_url(the_permalink($trip_id)); ?>" class="wtwe-trips-by-type-link"><?php the_title(); ?> </a></h2>
												
												</div>
												<?php if ($settings['show_trip_rating'] == 'yes'): ?>
												<div class="wtwe-trips-by-type-grid-trip-rating">
													<i class="<?php echo esc_attr($settings['trip_rating_icon']['value']); ?> <?php
																																if ($settings['show_trip_rating_icon'] != 'yes') {
																																	echo 'wtwe-hidden';
																																}
																																?>
														" style="font-size:<?php echo esc_html($settings['trip_rating_icon_size']['size']) . esc_html($settings['trip_rating_icon_size']['unit']); ?>; color:<?php echo esc_html($settings['trip_rating_icon_color']); ?>;"></i>
													<?php
													echo esc_html(wptravel_get_average_rating($trip_id));
													if ($settings['show_trip_max_rating']) {
														echo '/5';
													}
													?>
												</div>
												<?php endif; ?>
											</div>
											<div class="wtwe-trips-by-type-trip-category 
												<?php
												if ($settings['show_tags'] != 'yes') {
													echo 'wtwe-hidden';
												}
												?>
												">
												<?php
												$trip_type_list = get_the_terms($trip_id, 'itinerary_types', true);

												if (is_array($trip_type_list) && count($trip_type_list) > 0) {
												?>
													<?php
													foreach ($trip_type_list as $tax) {
														$term_link = get_term_link($tax);
														if (! is_wp_error($term_link)) {
															echo '<a href="' . esc_url($term_link) . '" class="wtwe-trips-by-type-grid-trip-tag">' . esc_html($tax->name) . '</a>';
														} else {
															echo '<span class="wtwe-trips-by-type-grid-trip-tag">' . esc_html($tax->name) . '</span>';
														}
													?>

												<?php
													}
												}
												?>
											</div>
										</div>
										<div class="wtwe-trips-by-type-content 
											<?php
											if ($settings['show_excerpt'] != 'yes') {
												echo 'wtwe-hidden';
											}
											?>
											">
											<div class="wtwe-trips-by-type-excerpt">
												<?php
												// esc_html( the_excerpt() );
												$excerpt_length  = ! empty($settings['trip_exerpt_length']) ? $settings['trip_exerpt_length'] : 25;
												$content         = get_the_excerpt($trip_id);
												$trimmed_content = wp_trim_words($content, $excerpt_length, '...');
												?>
												<p>
													<?php echo esc_html($trimmed_content); ?>

												</p>
											</div>
										</div>
									</div>
									<div class="wtwe-trips-by-type-footer">
										<?php if ($settings['show_trip_details'] == 'yes') { ?>
											<div class="wtwe-trips-by-type-details">
												<div class="wtwe-trips-by-type-pax">
													<i class="fa fa-user wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_pax_icon_color']); ?>;"></i>
													<div class="wtwe-trips-by-type-details-value">
														<?php echo esc_html(wptravel_get_group_size($trip_id)); ?>
													</div>
												</div>
												<div class="wtwe-trips-by-type-datetime">
													<?php if ($is_fixed_departure) { ?>
														<i class="fa fa-calendar wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
														<div class="wtwe-trips-by-type-details-value">
															<?php echo wp_kses_post(wptravel_get_fixed_departure_date($trip_id)); ?>
														</div>
													<?php } else { ?>
														<i class="fa fa-clock wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
														<div class="wtwe-trips-by-type-details-value">
															<?php echo wp_kses_post(wp_travel_get_trip_durations($trip_id)); ?>
														</div>
													<?php } ?>
												</div>
											</div>
										<?php } ?>

										<?php if ($trip_price > 0) { ?>
											<div class="wtwe-trips-by-type-pricing">
												<div class="wtwe-trips-by-type-pricing-text 
													<?php
													if ($settings['show_price_label'] != 'yes') {
														echo 'wtwe-hidden';
													}
													?>
													">
													<?php echo esc_html($settings['price_label']); ?>
												</div>
												<div class="wtwe-trips-by-type-price ">
													<?php if (isset($regular_price) && $regular_price > $trip_price) { ?>
														<del class="wtwe-trips-by-type-sale-price">
															<?php echo wp_kses_post(wptravel_get_formated_price_currency($regular_price)); ?>
														</del>

														<div class="wtwe-trips-by-type-regular-price">
															<?php echo wp_kses_post(wptravel_get_formated_price_currency($trip_price)); ?>
														</div>
													<?php
													} else {
													?>
														<div class="wtwe-trips-by-type-regular-price">
															<?php echo wp_kses_post(wptravel_get_formated_price_currency($trip_price)); ?>
														</div>
													<?php } ?>
												</div>
											</div>
										<?php } ?>
									</div>
								</div>
							</div>
						<?php
						endif;

						if ($settings['trips_type_design_grid'] == 'design-3') :
						?>
							<div class="wptravel-widget-trip-card">
								<div class="wptravel-widget-trip-card-img-container <?php if ($settings['show_image'] != 'yes') {
																						echo 'wtwe-hidden';
																					} ?> ">
									<a href="<?php echo esc_url(get_permalink($trip_id)); ?>">
										<?php echo wp_kses_post(wptravel_get_post_thumbnail($trip_id, 'wp_travel_thumbnail')); ?>
									</a>
									<div class="wptravel-widget-img-overlay-base">
										<div class="wptravel-widget-img-overlay">
											<?php if (get_post_meta($trip_id, 'is_featured_trip', true) == 'yes') : ?>
												<div class="wptravel-widget-trip-featured">
													<i class="fas fa-crown"></i> <?php esc_html_e("Featured", "wt-widgets-elementor"); ?>
												</div>
											<?php endif; ?>
										</div>

										<div class="wptravel-widget-trip-meta-container <?php if ($settings['show_meta_design_two'] != 'yes') {
																							echo 'wtwe-hidden';
																						} ?>">
											<?php
											$location_terms = get_the_terms($trip_id, 'travel_locations');
											if ($location_terms && !is_wp_error($location_terms)) {
												$location = $location_terms[0];
											?>
												<div class="wptravel-widget-trip-meta wptravel-widget-trip-location <?php if ($settings['show_trip_meta_location_design_three'] != 'yes') {
																														echo 'wtwe-hidden';
																													} ?>">
													<i class="fas fa-map-marker-alt"></i>
													<a href="<?php echo esc_url(get_term_link($location)); ?>">
														<?php echo esc_html($location->name); ?>
													</a>
												</div>
											<?php } ?>

											<div class="wptravel-widget-trip-meta wptravel-widget-trip-duration <?php if ($settings['show_trip_meta_duration_design_three'] != 'yes') {
																													echo 'wtwe-hidden';
																												} ?>">
												<i class="<?php echo $is_fixed_departure ? 'far fa-calendar-alt' : 'far fa-clock'; ?>"></i>
												<?php echo $is_fixed_departure ? wptravel_get_fixed_departure_date($trip_id) : wp_travel_get_trip_durations($trip_id); ?>
											</div>

											<?php if ($group_size) : ?>
												<div class="wptravel-widget-trip-meta wptravel-widget-trip-group-size <?php if ($settings['show_trip_meta_pax_design_three'] != 'yes') {
																															echo 'wtwe-hidden';
																														} ?>">
													<i class="fas fa-users"></i> <?php echo ($group_size < 999) ? esc_html($group_size) : esc_html__('No Size Limit', 'wt-widgets-elementor'); ?>
												</div>
											<?php endif; ?>
										</div>

									</div>
								</div>
								<div class="wptravel-widget-card-body <?php if ($settings['show_body'] != 'yes') {
																			echo 'wtwe-hidden';
																		} ?>">
									<div class="wptravel-widgets-card-body-header">
										<h3 class="wptravel-widget-card-title <?php if ($settings['show_trip_title'] != 'yes') {
																					echo 'wtwe-hidden';
																				} ?>">
											<a href="<?php echo esc_url(get_permalink($trip_id)); ?>"><?php the_title(); ?></a>
										</h3>
										<?php do_action('wp_travel_after_archive_title', $trip_id); ?>
									</div>

									<div class="wptravel-widget-trip-excerpt <?php if ($settings['show_trip_excerpt_design_three'] != 'yes') {
																					echo 'wtwe-hidden';
																				} ?>">
										<?php echo esc_html(wp_trim_words(get_the_excerpt(), 25, '...')); ?>
									</div>

									<div class="wptravel-widget-card-footer">
										<div class="wptravel-widget-footer-left">
											<div class="wptravel-widget-trip-rating <?php if ($settings['show_trip_rating_design_three'] != 'yes') {
																						echo 'wtwe-hidden';
																					} ?>">
												<?php echo wptravel_single_trip_rating($trip_id); ?>
											</div>
											<div class="wptravel-widget-trip-explore">
												<a href="<?php echo esc_url(get_permalink($trip_id)); ?>">
													<button class="wptravel-widget-explore-btn"><?php esc_html_e('Explore', 'wt-widgets-elementor'); ?></button>
												</a>
											</div>
										</div>
										<div class="wptravel-widget-footer-right">
											<?php if ($enable_sale && $regular_price > $trip_price) : ?>
												<div class="wptravel-widget-trip-offer <?php if ($settings['show_trip_save_price_design_three'] != 'yes') {
																							echo 'wtwe-hidden';
																						} ?>">
													<?php
													$save = (1 - ((int) $trip_price / (int) $regular_price)) * 100;
													echo sprintf(esc_html__('Save %s%%', 'wt-widgets-elementor'), number_format($save, 2, '.', ','));
													?>
												</div>

												<div class="wptravel-widget-trip-original-price">
													<del><?php echo wptravel_get_formated_price_currency($regular_price); ?></del>
												</div>
												<div class="wptravel-widget-trip-offer-price"><?php echo wptravel_get_formated_price_currency($trip_price); ?></div>
											<?php else : ?>
												<div class="wptravel-widget-trip-offer-price">
													<?php echo wptravel_get_formated_price_currency($regular_price); ?>
												</div>
											<?php endif; ?>
										</div>
									</div>
								</div>
							</div>
						<?php
						endif;

						if ($settings['trips_type_design_grid'] == 'design-4') :
						?>
							<div class="wptravel-widget-trip-card">
								<div class="wptravel-widget-trip-card-img-container <?php if ($settings['show_image'] != 'yes') {
																						echo 'wtwe-hidden';
																					} ?>">
									<a href="<?php echo esc_url(get_permalink($trip_id)); ?>">
										<?php echo wp_kses_post(wptravel_get_post_thumbnail($trip_id, 'wp_travel_thumbnail')); ?>
									</a>
									<div class="wptravel-widget-img-overlay-base">
										<div class="wptravel-widget-img-overlay">
											<?php if (get_post_meta($trip_id, 'is_featured_trip', true) == 'yes') : ?>
												<div class="wptravel-widget-trip-featured">
													<i class="fas fa-crown"></i> <?php esc_html_e("Featured", "wt-widgets-elementor"); ?>
												</div>
											<?php endif; ?>
										</div>
									</div>
								</div>
								<div class="wptravel-widget-card-body">
									<div class="wptravel-widgets-card-body-header">
										<h3 class="wptravel-widget-card-title">
											<a href="<?php echo esc_url(get_permalink($trip_id)); ?>"><?php the_title(); ?></a>
										</h3>
										<?php do_action('wp_travel_after_archive_title', $trip_id); ?>
									</div>

									<div class="wptravel-widget-trip-excerpt <?php
										if ($settings['show_excerpt'] != 'yes') {
											echo 'wtwe-hidden';
										}
										?>">
										<?php echo esc_html(wp_trim_words(get_the_excerpt() . '...' , 25, '...')); ?>
									</div>

									<div class="wptravel-widget-trip-meta-container">

										<div class="wptravel-widget-trip-meta wptravel-widget-trip-duration">
											<i class="<?php echo $is_fixed_departure ? 'far fa-calendar-alt' : 'far fa-clock'; ?>"></i>
											<?php echo $is_fixed_departure ? wptravel_get_fixed_departure_date($trip_id) : wp_travel_get_trip_durations($trip_id); ?>
										</div>

										<?php
										$location_terms = get_the_terms($trip_id, 'travel_locations');
										if ($location_terms && !is_wp_error($location_terms)) {
											$location = $location_terms[0];
										?>

											<?php if ($group_size) : ?>
												<div class="wptravel-widget-trip-meta wptravel-widget-trip-group-size">
													<i class="fas fa-users"></i> <?php echo ($group_size < 999) ? esc_html($group_size) : esc_html__('No Size Limit', 'wt-widgets-elementor'); ?>
												</div>
											<?php endif; ?>
											<div class="wptravel-widget-trip-meta wptravel-widget-trip-location">
												<i class="fas fa-map-marker-alt"></i>
												<a href="<?php echo esc_url(get_term_link($location)); ?>">
													<?php echo esc_html($location->name); ?>
												</a>
											</div>
										<?php } ?>


									</div>
									<div class="wptravel-widget-line-breaker"></div>

									<div class="wptravel-widget-card-footer">
										<div class="wptravel-widget-footer-left">
											<div class="wtwe-trips-by-type-grid-trip-rating <?php if ($settings['show_trip_rating_design_three'] != 'yes') {
																						echo 'wtwe-hidden';
																					} ?>">
												<i class="<?php echo esc_attr($settings['trip_rating_icon']['value']); ?>" style="font-size:<?php echo esc_html($settings['trip_rating_icon_size']['size']) . esc_html($settings['trip_rating_icon_size']['unit']); ?>; color:<?php echo esc_html($settings['trip_rating_icon_color']); ?>;"></i>
												<?php
												echo esc_html(wptravel_get_average_rating($trip_id));
												if ($settings['show_trip_max_rating']) {
													echo '/5';
												}
												?>
											</div>

										</div>
										<div class="wptravel-widget-footer-right">
											<?php if ($enable_sale && $regular_price > $trip_price) : ?>
												<div class="wptravel-widget-trip-offer <?php if ($settings['show_trip_save_price_design_three'] != 'yes') {
																							echo 'wtwe-hidden';
																						} ?>">
													<?php
													$save = (1 - ((int) $trip_price / (int) $regular_price)) * 100;
													echo sprintf(esc_html__('Save %s%%', 'wt-widgets-elementor'), number_format($save, 2, '.', ','));
													?>
												</div>

												<div class="wptravel-widget-trip-original-price">
													<del><?php echo wptravel_get_formated_price_currency($regular_price); ?></del>
												</div>
												<div class="wptravel-widget-trip-offer-price"><?php echo wptravel_get_formated_price_currency($trip_price); ?></div>
											<?php else : ?>
												<div class="wptravel-widget-trip-offer-price">
													<?php echo wptravel_get_formated_price_currency($regular_price); ?>
												</div>
											<?php endif; ?>
										</div>
									</div>
								</div>
							</div>
						<?php
						endif;
					}

					if( $_POST['type'] == 'list' ){ 
						if( $settings['trips_type_design'] == 'design-1' ){
							wptravel_get_template_part( 'v2/content', 'archive-itineraries' );
						}
			
						if( $settings['trips_type_design'] == 'design-2' ):
						?>
							<div class="wtwe-trips-by-type">
								<div class="wtwe-trips-by-type-img-container 
								<?php
								if ( $settings['show_image'] != 'yes' ) {
									echo 'wtwe-hidden';}
								?>
								">
									<a href="<?php esc_url( the_permalink( $trip_id ) ); ?>" class="wtwe-trips-by-type-link">
										<?php echo wp_kses_post( wptravel_get_post_thumbnail( $trip_id, 'wp_travel_thumbnail' ) ); ?>
										<?php
										if ( $trip_price > 0 && $regular_price > $trip_price ) {
											$save = ( 1 - ( (float) $trip_price / (float) $regular_price ) ) * 100;
											$save = number_format( $save, 2, '.', ',' );
											if ( $settings['show_trip_minimal_badge'] == 'yes' ) {
												?>
												<div class="wtwe-trips-by-type-discount 
												<?php
												if ( $settings['show_trip_sale_badge'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<?php echo esc_html( $settings['minimal_badge_custom_text'] ); ?>
												</div>
											<?php } else { ?>
												<div class="wtwe-trips-by-type-discount 
												<?php
												if ( $settings['show_trip_sale_badge'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<?php echo esc_html( $save ) . '% off'; ?>
												</div>
												<?php
											}
										}
										?>
									</a>
								</div>
								<div class="wtwe-trips-by-type-body 
								<?php
								if ( $settings['show_body'] != 'yes' ) {
									echo 'wtwe-hidden';}
								?>
								">
									<div class="wtwe-trips-by-type-inner-body">
										<div class="wtwe-trips-by-type-header">
											<div class="wtwe-trips-by-type-inner-header">
												<div class="wtwe-trips-by-type-title-container 
												<?php
												if ( $settings['show_trip_title'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<a href="<?php esc_url( the_permalink( $trip_id ) ); ?>" class="wtwe-trips-by-type-link">
														<h2 class="wtwe-trips-by-type-list-title"><?php esc_html( the_title() ); ?></h2>
													</a>
												</div>
												<div class="wtwe-trips-by-type-list-trip-rating 
												<?php
												if ( $settings['show_trip_rating'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												">
													<i class="<?php echo esc_attr( $settings['trip_rating_icon']['value'] ); ?> <?php
													if ( $settings['show_trip_rating_icon'] != 'yes' ) {
														echo 'wtwe-hidden';}
													?>
													" style="font-size:<?php echo esc_html( $settings['trip_rating_icon_size']['size'] ) . esc_html( $settings['trip_rating_icon_size']['unit'] ); ?>; color:<?php echo esc_html( $settings['trip_rating_icon_color'] ); ?>;"></i>
													<?php
													echo esc_html( wptravel_get_average_rating( $trip_id ) );
													if ( $settings['show_trip_max_rating'] ) {
														echo '/5';
													}
													?>
												</div>
											</div>
											<div class="wtwe-trips-by-type-trip-category 
											<?php
											if ( $settings['show_tags'] != 'yes' ) {
												echo 'wtwe-hidden';}
											?>
											">
												<?php
												$trip_type_list = get_the_terms( $trip_id, 'itinerary_types', true );

												if ( is_array( $trip_type_list ) && count( $trip_type_list ) > 0 ) {
													?>
													<?php
													foreach ( $trip_type_list as $tax ) {
														$term_link = get_term_link( $tax );
														if ( ! is_wp_error( $term_link ) ) {
															echo '<a href="' . esc_url( $term_link ) . '" class="wtwe-trips-by-type-list-trip-tag">' . esc_html( $tax->name ) . '</a>';
														} else {
															echo '<span class="wtwe-trips-by-type-list-trip-tag">' . esc_html( $tax->name ) . '</span>';
														}
														?>

														<?php
													}
												}
												?>
											</div>
										</div>
										<div class="wtwe-trips-by-type-content 
										<?php
										if ( $settings['show_excerpt'] != 'yes' ) {
											echo 'wtwe-hidden';}
										?>
										">
											<div class="wtwe-trips-by-type-excerpt">
												<?php
												// esc_html( the_excerpt() );
												$excerpt_length  = ! empty( $settings['trip_exerpt_length'] ) ? $settings['trip_exerpt_length'] : 25;
												$content         = get_the_excerpt( $trip_id );
												$trimmed_content = wp_trim_words( $content, $excerpt_length, '...' );
												?>
												<p>
													<?php echo esc_html( $trimmed_content ); ?>

												</p>
											</div>
										</div>
									</div>
									<div class="wtwe-trips-by-type-footer">
										<?php if ( $settings['show_trip_details'] == 'yes' ) { ?>
											<div class="wtwe-trips-by-type-details">
												<div class="wtwe-trips-by-type-pax">
													<i class="fa fa-user wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html( $settings['trip_details_pax_icon_color'] ); ?>;"></i>
													<div class="wtwe-trips-by-type-details-value">
														<?php echo esc_html( wptravel_get_group_size( $trip_id ) ); ?>
													</div>
												</div>
												<div class="wtwe-trips-by-type-datetime">
													<?php if ( $is_fixed_departure ) { ?>
														<i class="fa fa-calendar wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html( $settings['trip_details_duration_icon_color'] ); ?>;"></i>
														<div class="wtwe-trips-by-type-details-value">
															<?php echo wp_kses_post( wptravel_get_fixed_departure_date( $trip_id ) ); ?>
														</div>
													<?php } else { ?>
														<i class="fa fa-clock wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html( $settings['trip_details_duration_icon_color'] ); ?>;"></i>
														<div class="wtwe-trips-by-type-details-value">
															<?php echo wp_kses_post( wp_travel_get_trip_durations( $trip_id ) ); ?>
														</div>
													<?php } ?>
												</div>
											</div>
										<?php } ?>

										<?php if ( $trip_price > 0 && $settings['show_price_label'] == 'yes' ) { ?>
											<div class="wtwe-trips-by-type-pricing">
												<div class="wtwe-trips-by-type-pricing-text 
												<?php
												if ( $settings['show_price_label'] != 'yes' ) {
													echo 'wtwe-hidden';}
												?>
												<?php
												if ( $settings['card_price_position'] == 'row-reverse' ) {
													echo esc_html( 'wtwe-price-left' );}
												?>
">
													<?php echo esc_html( $settings['price_label'] ); ?>
												</div>
												<div class="wtwe-trips-by-type-price 
												<?php
												if ( $settings['card_price_position'] == 'row-reverse' ) {
													echo esc_html( 'wtwe-price-left' );}
												?>
												">
													<?php if ( isset( $regular_price ) && $regular_price > $trip_price ) { ?>
														<del class="wtwe-trips-by-type-sale-price">
															<?php echo wp_kses_post( wptravel_get_formated_price_currency( $regular_price ) ); ?>
														</del>

														<div class="wtwe-trips-by-type-regular-price">
															<?php echo wp_kses_post( wptravel_get_formated_price_currency( $trip_price ) ); ?>
														</div>
														<?php
													} else {
														?>
														<div class="wtwe-trips-by-type-regular-price">
															<?php echo wp_kses_post( wptravel_get_formated_price_currency( $trip_price ) ); ?>
														</div>
													<?php } ?>
												</div>
											</div>
										<?php } ?>
									</div>
								</div>
							</div>
						<?php endif;
			
					}
					
				
					
				}
			
				wp_reset_postdata();
				echo ob_get_clean();
			}
			
			wp_die();
		}

		public function prefix_enable_trip_content() {
			return true;
		}

		public function register_widget_styles() {
			$prefixed = defined( WP_DEBUG ) ? '.min' : '';
			wp_register_style( 'wtwe-main', plugins_url( 'assets/css/wtwe-main' . $prefixed . '.css', WTWE_PLUGIN_FILE ), array() );
		}

		/**
		 * Enqueues the main stylesheet for the widget.
		 *
		 * This function registers and enqueues the 'wtwe-main' stylesheet
		 * to ensure that the widget's styles are properly loaded.
		 *
		 * @return void
		 */
		public function enqueue_widget_styles() {
			wp_enqueue_style( 'wtwe-main' );
		}

		/**
		 * Define plugins constant
		 *
		 * @return plugin paths, url, version etc
		 */
		public function define_constants() {
		}
		/**
		 * WT Widgets for Elementor file includes
		 */
		public function includes() {

			require_once WTWE_ABSPATH . 'inc/breadcrumb-class.php';

			add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
			add_action( 'elementor/elements/categories_registered', array( $this, 'wtwe_add_elementor_widget_categories' ) );
		}
		/**
		 * Define constant if not already set.
		 *
		 * @param  string $name  Name of constant.
		 * @param  string $value Value of constant.
		 * @return void ( define name and value )
		 */
		public static function define( $name, $value ) {
			if ( ! defined( $name ) ) {
				define( $name, $value ); // phpcs:ignore
			}
		}
		/**
		 * Load Localization files.
		 *
		 * Note: the first-loaded translation file overrides any following ones if the same translation is present.
		 *
		 * Locales found in:
		 *      - WP_LANG_DIR/wt-widgets-elementor/wtwe-LOCALE.mo
		 *      - WP_LANG_DIR/plugins/wtwe-LOCALE.mo
		 */
		public function load_plugin_textdomain() {
			$locale = is_admin() && function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
			$locale = apply_filters( 'wtwe_plugin_locale', $locale, 'wt-widgets-elementor' ); // phpcs:ignore
			unload_textdomain( WTWE_TEXT_DOMAIN );
			load_textdomain( WTWE_TEXT_DOMAIN, WP_LANG_DIR . '/wtwe/wtwe-' . $locale . '.mo' );
			load_plugin_textdomain( WTWE_TEXT_DOMAIN, false, dirname( plugin_basename( __FILE__ ) ) . '/i18n/languages' );
		}

		/**
		 * Include custom elementor widgets here.
		 */
		public function get_elementor_widget_files() {

			/**
			 * Require all the widget files once before register
			 */
			require_once WTWE_ABSPATH . 'inc/widgets/trip-downloads.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-video-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/breadcrumb-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/add-to-cart-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/book-button-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/category-trips-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/featured-trips-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-maps-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/hero-slider-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/icon-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-rating-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-meta-type-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/related-trips-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-booking-date-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-code-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-booking-count-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-excerpt-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-exclude-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-facts-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-faq-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-include-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-offers-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-outline-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-overview-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-price-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-review-lists-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-review-form-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-tabs-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-wishlist-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trips-by-type-grid-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trips-by-type-list-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trips-search-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-gallery-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trips-filter-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-enquiry-widget.php';
			// require_once WTWE_ABSPATH . 'inc/widgets/slider-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-button-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-pickup-location-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-custom-content-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-guide-lists-widget.php';

			// Travel Guide.
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-image-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-age-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-city-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-biography-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-code-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-contact-number-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-country-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-email-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-featured-trip-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-fullname-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-gender-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-join-year-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-language-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-review-form-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-review-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-short-description-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-slogan-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/travel-guide/guide-social-links-widget.php';

			// Trip Extras.
			require_once WTWE_ABSPATH . 'inc/widgets/trip-extra/trip-extra-description-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-extra/trip-extra-price-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-extra/trip-extra-gallery-widget.php';

			require_once WTWE_ABSPATH . 'inc/widgets/trip-countdown-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-booking-close-countdown-widget.php';
			require_once WTWE_ABSPATH . 'inc/widgets/trip-whatsapp-enquiry-widget.php';


			// Helper.
			require_once WTWE_ABSPATH . 'inc/helper.php';
		}

		public function register_widgets( $widgets_manager ) {
			$this->get_elementor_widget_files();

			/**
			 * Register WT Widgets
			 */
			$widgets_manager->register( new Widgets\WTWE_Trip_video() );
			$widgets_manager->register( new Widgets\WTWE_Breadcrumb() );
			$widgets_manager->register( new Widgets\WTWE_Trips_By_Type_Grid() );
			$widgets_manager->register( new Widgets\WTWE_Trips_By_Type_List() );
			$widgets_manager->register( new Widgets\WTWE_Trips_Search() );
			$widgets_manager->register( new Widgets\WTWE_Featured_Trips() );
			$widgets_manager->register( new Widgets\WTWE_Hero_Slider() );
			$widgets_manager->register( new Widgets\WTWE_Icon_Holder() );
			$widgets_manager->register( new Widgets\WTWE_Category_Trips() );
			$widgets_manager->register( new Widgets\WTWE_Trip_Filter() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Downloads\WTWE_Trip_Downloads() );
			$widgets_manager->register( new Widgets\Single_Page_Add_To_Cart\WTWE_Add_To_Cart() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Tabs\WTWE_Trip_Tabs() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Meta_Type\Trip_Meta_Type() );
			$widgets_manager->register( new Widgets\Single_Page_Meta_Trip_Rating\WTWE_Meta_Trip_Rating() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Maps\WTWE_Trip_Maps() );
			$widgets_manager->register( new Widgets\Single_Page_Related_Trips\WTWE_Related_Trips() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_FAQ\WTWE_Trip_FAQ() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Book_Button\WTWE_Book_Button() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Overview\WTWE_Trip_Overviews() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Outline\WTWE_Trip_Outline() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Include\WTWE_Trip_Include() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Excerpt\WTWE_Trip_Excerpt() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Price\WTWE_Trip_Price() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Exclude\WTWE_Trip_Exclude() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Wishlist\WTWE_Trip_Wishlist() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Code\WTWE_Trip_Code() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Code\WTWE_Trip_Booking_Count() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Offers\WTWE_Trip_Offers() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Booking_Date\WTWE_Trip_Booking_Date() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Review_List\WTWE_Trip_Review_List() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Review_Form\WTWE_Trip_Review_Form() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Enquiry\WTWE_Trip_Enquiry() );
			$widgets_manager->register( new Widgets\Single_page_Trip_Facts\WTWE_Trip_Facts() );
			$widgets_manager->register( new Widgets\Single_page_Trip_Gallery\WTWE_Trip_Gallery() );
			$widgets_manager->register( new Widgets\Single_page_Trip_Button\WTWE_Trip_Button() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Pickup_Location\WTWE_Trip_Pickup_Location() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Custom_Content\WTWE_Trip_Custom_Content() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Guide_Lists\WTWE_Trip_Guide_Lists() );

			// Travel Guide.
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Image\WTWE_Guide_Image() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Age\WTWE_Guide_Age() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_City\WTWE_Guide_City() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Biography\WTWE_Guide_Biography() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Code\WTWE_Guide_Code() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Contact_Number\WTWE_Guide_Contact_Number() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Country\WTWE_Guide_Country() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Email\WTWE_Guide_Email() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Featured_Trip\WTWE_Guide_Featured_Trip() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Fullname\WTWE_Guide_Fullname() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Gender\WTWE_Guide_Gender() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Join_Year\WTWE_Guide_Join_Year() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Language\WTWE_Guide_Language() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Review_Form\WTWE_Guide_Review_Form() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Review\WTWE_Guide_Review() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Short_Description\WTWE_Guide_Short_Description() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Slogan\WTWE_Guide_Slogan() );
			$widgets_manager->register( new Widgets\Travel_Guide\Single_Travel_Guide_Social_Links\WTWE_Guide_Social_Links() );

			// Trip Extras
			$widgets_manager->register( new Widgets\Single_Page_Trip_Extra_Description\WTWE_Trip_Extra_Description() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Extra_Price\WTWE_Trip_Extra_Price() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Extra_Gallery\WTWE_Trip_Extra_Gallery() );

			$widgets_manager->register( new Widgets\Single_Page_Trip_Countdown\WTWE_Trip_Countdown() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Booking_Close_Countdown\WTWE_Trip_Booking_Close_Countdown() );
			$widgets_manager->register( new Widgets\Single_Page_Trip_Whatsapp_Button\WTWE_Trip_Whatsapp_Button() );

		}

		/**
		 * Register new elementor Widget categories.
		 *
		 * @access public
		 * @since 1.0.0
		 */
		public function wtwe_add_elementor_widget_categories( $elements_manager ) {
			$elements_manager->add_category(
				'wp-travel',
				array(
					'title' => esc_html__( 'WP Travel', 'wt-widgets-elementor' ),
					'icon'  => 'fa fa-plug',
				)
			);
			$elements_manager->add_category(
				'wp-travel-single',
				array(
					'title' => esc_html__( 'Single - WP Travel', 'wt-widgets-elementor' ),
					'icon'  => 'fa fa-plug',
				)
			);
			$elements_manager->add_category(
				'wp-travel-extras',
				array(
					'title' => esc_html__( 'WP Travel - Trip Extras', 'wt-widgets-elementor' ),
					'icon'  => 'fa fa-plug',
				)
			);
			$elements_manager->add_category(
				'wp-travel-guide',
				array(
					'title' => esc_html__( 'WP Travel Guide', 'wt-widgets-elementor' ),
					'icon'  => 'fa fa-plug',
				)
			);
		}
		/**
		 * localize data for elementor editor
		 */
		public function wtwe_editor_localize( $args ) {
			$trip_data = WTWE_Helper::wtwe_get_trip_itinerary();
			$args['wp_travel_featured_trips'] = WTWE_Helper::wtwe_get_wp_travel_featured_trips();
			$args['wp_travel_trips_by_type']  = WTWE_Helper::wtwe_get_wp_travel_trips_by_type();
			$args['wp_travel_category_trips'] = WTWE_Helper::wtwe_get_wp_travel_category_trips();

			return $args;
		}
	}

	/**
	 * Initialize the plugin
	 *
	 * @since 1.0.0
	 */
	add_action(
		'plugins_loaded',
		function () {
			if ( ! defined( 'WP_TRAVEL_VERSION' ) || version_compare( WP_TRAVEL_VERSION, WTWE_MINIMUM_WPTRAVEL_VERSION, '<' ) ) {
				$dependencies[] = '<a class="thickbox open-plugin-details-modal" href="' . admin_url( 'plugin-install.php' ) . '?tab=plugin-information&plugin=wp-travel&TB_iframe=true&width=640&height=500" target="__blank">WP Travel</a>';
			}

			if ( ! class_exists( '\Elementor\Plugin' ) || version_compare( ELEMENTOR_VERSION, WTWE_MINIMUM_ELEMENTOR_VERSION, '<' ) ) {
				$dependencies[] = '<a class="thickbox open-plugin-details-modal" href="' . admin_url( 'plugin-install.php' ) . '?tab=plugin-information&plugin=elementor&TB_iframe=true&width=640&height=500" target="__blank">Elementor</a>';
			}

			if ( ! empty( $dependencies ) ) {
				add_action(
					'admin_notices',
					function () use ( $dependencies ) {
						echo wp_kses_post(
							sprintf(
								'<div class="error"><p><strong>WT Widgets for Elementor</strong>'
								. __( ' requires the latest version of ', 'wt-widgets-elementor' )
								. implode( ' and ', $dependencies )

								. __( ' plugin to work.', 'wt-widgets-elementor' )
								. '</p></div>'
							)
						);
					}
				);
				return;
			}

			/**
			 * Main instance of WTWidgets
			 *
			 * Returns the main instance of WTWidgets to prevent the need to use globals.
			 *
			 * @since  1.0
			 * @return WTWidgets
			 */
			WTWidgets::instance();
		}
	);
}