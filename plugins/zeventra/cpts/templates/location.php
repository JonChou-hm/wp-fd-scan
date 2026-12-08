<?php
/**
 * Location Template
 *
 * @package Zeventra
 * @since 1.0.0
 */

use Zeventra\Helper;
use Zeventra\Frontend\Templates;

if (!defined('ABSPATH')) {
    exit;  // Exit if accessed directly.
}

get_header();

if (function_exists('zozo_event_custom_title_section')) {
    zozo_event_custom_title_section();
}

$zozo_event_header_left_class = 'col-lg-12';
$zozo_event_header_right_class = '';
$zozo_event_has_thumb = false;
    
$zozo_event_term_id = get_queried_object_id();

$zozo_event_helper = new Helper();

/**
 * Normalize location section visibility from the multicheck option.
 *
 * @param mixed $raw Saved option.
 * @return array
 */
$zozo_eb_normalize_location_sections = static function ( $raw ) {
	$defaults = array(
		'title',
		'description',
		'image',
		'city',
		'state',
		'country',
		'google_map',
		'events',
		'navigation',
	);

	if ( empty( $raw ) || ! is_array( $raw ) || isset( $raw['enabled'] ) ) {
		return $defaults;
	}

	$sections = array();
	foreach ( $raw as $key ) {
		if ( is_string( $key ) && '' !== $key ) {
			$sections[] = $key;
		}
	}

	$sections = array_values( array_unique( $sections ) );

	return ! empty( $sections ) ? $sections : $defaults;
};

$zozo_event_layout_width = $zozo_event_helper->get_options( 'zozo_location_layout_width', 'boxed' );
$zozo_event_enable_location_items = $zozo_eb_normalize_location_sections(
	$zozo_event_helper->get_options(
		'zozo_location_section_order',
		array(
			'title',
			'description',
			'image',
			'city',
			'state',
			'country',
			'google_map',
			'events',
			'navigation',
		)
	)
);
$zozo_event_sidebar_layout = $zozo_event_helper->get_options( 'zozo_loc_sidebar_alignment', 'none' );

$zozo_event_thumbnail    = get_term_meta( $zozo_event_term_id, 'location_thumbnail', true );

if ( $zozo_event_helper->find_in_array( 'image', $zozo_event_enable_location_items ) ) {
    if ( $zozo_event_thumbnail && ! empty( $zozo_event_thumbnail ) ) {
        $zozo_event_header_left_class = 'col-lg-7 location-content-wrapper';
        $zozo_event_header_right_class = 'col-lg-5 location-thumb-wrapper';
        $zozo_event_has_thumb = true;
    }
}

$zozo_event_city = get_term_meta( $zozo_event_term_id, 'location_city', true );
$zozo_event_state = get_term_meta( $zozo_event_term_id, 'location_state', true );
$zozo_event_country = get_term_meta( $zozo_event_term_id, 'location_country', true );
$zozo_event_latitude = get_term_meta( $zozo_event_term_id, 'location_latitude', true );
$zozo_event_longitude = get_term_meta( $zozo_event_term_id, 'location_longitude', true );

$zozo_event_layout_width_class = $zozo_event_layout_width === 'boxed' ? 'container' : 'container-fluid';
$zozo_event_row_class = $zozo_event_sidebar_layout === 'none' ? 'no-sidebar' : $zozo_event_sidebar_layout . '-sidebar';
$zozo_event_content_side_class = 'col-lg-12';
$zozo_event_sidebar_side_class = 'col-lg-4';

if ( $zozo_event_sidebar_layout !== 'none' ) {
    $zozo_event_content_side_class = ( $zozo_event_sidebar_layout == 'both' ) ? 'col-lg-6' : 'col-lg-8';
    $zozo_event_sidebar_side_class = ( $zozo_event_sidebar_layout == 'both' ) ? 'col-lg-3' : 'col-lg-4';
}

$zozo_event_right_sidebar = $zozo_event_helper->get_options( 'zozo_loc_sidebar_right_widgets', 'none' );
$zozo_event_left_sidebar = $zozo_event_helper->get_options( 'zozo_loc_sidebar_left_widgets', 'none' );
$zozo_event_event_title = $zozo_event_helper->get_options( 'zozo_loc_events_title', 'Events at this Location' );

$zozo_event_enable_nav = $zozo_event_helper->find_in_array( 'navigation', $zozo_event_enable_location_items );
$zozo_event_show_events = $zozo_event_helper->find_in_array( 'events', $zozo_event_enable_location_items );

$zozo_event_prev = $zozo_event_helper->get_adjacent_term( $zozo_event_term_id, 'zozo_location', false );
$zozo_event_next = $zozo_event_helper->get_adjacent_term( $zozo_event_term_id, 'zozo_location', true );

?>

<div class="zozo-event-content zozo-location-content">
    <div class="location-content-inner">
        <div class="<?php echo esc_attr( $zozo_event_layout_width_class ); ?>">
            <div class="main-content-wrapper">
                <div class="location-header-wrapper">
                    <div class="row gy-4">
                        <div class="<?php echo esc_attr( $zozo_event_header_left_class ); ?>">
                            <div class="location-header-content">
                                <?php if ( $zozo_event_helper->find_in_array( 'title', $zozo_event_enable_location_items ) ): ?>
                                    <h3 class="location-title"><?php echo wp_kses_post( get_term_field( 'name', $zozo_event_term_id ) ); ?></h3>
                                    <?php if ( $zozo_event_helper->find_in_array( 'description', $zozo_event_enable_location_items ) ): ?>
                                        <div class="location-description">
                                            <?php echo wp_kses_post( get_term_field( 'description', $zozo_event_term_id ) ); ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <div class="location-details-table-wrapper">
                                    <table class="location-details-table">
                                        <tbody>
                                            <?php if ( $zozo_event_helper->find_in_array( 'city', $zozo_event_enable_location_items ) && ! empty( $zozo_event_city ) ): ?>
                                                <tr>
                                                    <td><?php esc_html_e( 'City : ', 'zeventra' ); ?></td>
                                                    <td><?php echo esc_html( $zozo_event_city ); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ( $zozo_event_helper->find_in_array( 'state', $zozo_event_enable_location_items ) && ! empty( $zozo_event_state ) ): ?>
                                                <tr>
                                                    <td><?php esc_html_e( 'State : ', 'zeventra' ); ?></td>
                                                    <td><?php echo esc_html( $zozo_event_state ); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ( $zozo_event_helper->find_in_array( 'country', $zozo_event_enable_location_items ) && ! empty( $zozo_event_country ) ): ?>
                                                <tr>
                                                    <td><?php esc_html_e( 'Country : ', 'zeventra' ); ?></td>
                                                    <td><?php echo esc_html( $zozo_event_country ); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <?php if ( $zozo_event_has_thumb ): ?>
                            <div class="<?php echo esc_attr( $zozo_event_header_right_class ); ?>">
                                <?php echo wp_get_attachment_image( $zozo_event_thumbnail, 'full', false, array( 'class' => 'img-fluid location-thumb' ) ); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="location-content-row row <?php echo esc_attr( $zozo_event_row_class ); ?>">
                    <?php if ( $zozo_event_sidebar_layout == 'left' || $zozo_event_sidebar_layout == 'both' ) : ?>
                        <div class="location-left-sidebar zozo-event-sidebar event-left-sidebar <?php echo esc_attr( $zozo_event_sidebar_side_class ); ?>">
                            <?php if ( $zozo_event_left_sidebar !== 'none' ) : ?>
                                <?php dynamic_sidebar( $zozo_event_left_sidebar ); ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="location-content-content-side <?php echo esc_attr( $zozo_event_content_side_class ); ?>">
                        <div class="location-content-wrapper-inner">
                            <div class="location-content-inner-content">
                                <?php
								$zozo_eb_map_coords = function_exists( 'zozo_eb_get_valid_map_coordinates' )
									? zozo_eb_get_valid_map_coordinates( $zozo_event_latitude, $zozo_event_longitude )
									: null;
								if (
									$zozo_event_helper->find_in_array( 'google_map', $zozo_event_enable_location_items )
									&& is_array( $zozo_eb_map_coords )
									&& class_exists( 'Zeventra_EB_Single_Map' )
								) :
									$zozo_eb_map_event_limit = (int) $zozo_event_helper->get_options( 'zozo_location_events_limit', 6 );
									?>
                                    <div class="location-gmap-wrapper">
                                        <div class="location-gmap-inner">
                                            <div class="location-gmap-map">
												<?php
												Zeventra_EB_Single_Map::render_for_location(
													(int) $zozo_event_term_id,
													$zozo_eb_map_coords,
													550,
													max( 6, $zozo_eb_map_event_limit )
												);
												?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ( $zozo_event_show_events ) : ?>
                            <section class="zozo-location-events org-swiper">
                                <h2><?php echo esc_html( $zozo_event_event_title ); ?></h2>

								<?php
								$zozo_ec_layout  = $zozo_event_helper->get_options( 'zozo_location_events_layout', 'grid' );
								$zozo_ec_limit   = (int) $zozo_event_helper->get_options( 'zozo_location_events_limit', 6 );
								$zozo_ec_columns = (int) $zozo_event_helper->get_options( 'zozo_location_grid_columns', 2 );

								// Keep slider options available for existing frontend scripts.
								$zozo_ec_autoplay           = $zozo_event_helper->get_options( 'zozo_location_slider_autoplay' );
								$zozo_ec_autoplay_delay     = $zozo_event_helper->get_options( 'zozo_location_slider_autoplay_delay', 3300 );
								$zozo_ec_slider_effect      = $zozo_event_helper->get_options( 'zozo_location_slider_effect', 'coverflow' );
								$zozo_ec_pause_on_hover     = $zozo_event_helper->get_options( 'zozo_location_slider_pause_on_hover' );
								$zozo_ec_autoplay_direction = $zozo_event_helper->get_options( 'zozo_location_slider_autoplay_direction', 'next' );

								global $zozo_shortcode_location_term;
								$term = $zozo_shortcode_location_term ?: get_queried_object();

								Templates::render_archive_events(
									array(
										'context'    => 'location',
										'layout'     => $zozo_ec_layout,
										'columns'    => $zozo_ec_columns,
										'query_args' => array(
											'post_type'      => 'zozo_event',
											'posts_per_page' => $zozo_ec_limit,
											// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required for location term filter.
											'tax_query'      => array(
												array(
													'taxonomy' => 'zozo_location',
													'field'    => 'slug',
													'terms'    => $term->slug,
												),
											),
										),
									)
								);
								?>

                            </section>
                            <?php endif; ?>
                        </div>
                        <?php if ( $zozo_event_enable_nav ) : ?>
                            <div class="location-footer-wrapper">
                                <div class="location-footer-inner">
                                <div class="location-post-navigation event-post-navigation">
                                    <div class="event-post-previous">
                                        <?php
                                        if ( $zozo_event_prev instanceof \WP_Term ) :
                                            $zozo_event_prev_link = get_term_link( $zozo_event_prev );
                                            if ( ! is_wp_error( $zozo_event_prev_link ) ) :
                                        ?>
                                            <a href="<?php echo esc_url( $zozo_event_prev_link ); ?>" class="event-post-previous-link">
                                                <i class="fa-solid fa-chevron-left"></i>
                                                <?php echo esc_html( $zozo_event_prev->name ); ?>
                                            </a>
                                        <?php
                                            endif;
                                        endif;
                                        ?>
                                    </div>
                                    <div class="event-post-next">
                                        <?php
                                        if ( $zozo_event_next instanceof \WP_Term ) :
                                            $zozo_event_next_link = get_term_link( $zozo_event_next );
                                            if ( ! is_wp_error( $zozo_event_next_link ) ) :
                                        ?>
                                            <a href="<?php echo esc_url( $zozo_event_next_link ); ?>" class="event-post-next-link">
                                                <?php echo esc_html( $zozo_event_next->name ); ?>
                                                <i class="fa-solid fa-chevron-right"></i>
                                            </a>
                                        <?php
                                            endif;
                                        endif;
                                        ?>
                                    </div>
                                </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ( $zozo_event_sidebar_layout == 'right' || $zozo_event_sidebar_layout == 'both' ) : ?>
                        <div class="organizer-right-sidebar zozo-event-sidebar event-right-sidebar <?php echo esc_attr( $zozo_event_sidebar_side_class ); ?>">
                            <?php if ( $zozo_event_right_sidebar !== 'none' ) : ?>
                                <?php dynamic_sidebar( $zozo_event_right_sidebar ); ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
get_footer();
