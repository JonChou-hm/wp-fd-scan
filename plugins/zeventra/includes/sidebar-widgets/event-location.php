<?php
/**
 * Event Search Sidebar Widget
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WP_Widget;

class Event_Location extends WP_Widget {

    public function __construct() {

        parent::__construct(
            'zozo_event_location_widget',
            esc_html__( 'Zeventra – Location Details', 'zeventra' ),
            [
                'description' => esc_html__( 'Shows event location details in sidebar.', 'zeventra' ),
            ]
        );
    }

    public function widget( $args, $instance ) {

        if ( ! is_singular( 'zozo_event' ) ) {
            return;
        }

        $show_thumb     = ! empty( $instance['show_thumb'] );
        $show_state     = ! empty( $instance['show_state'] );
        $show_city      = ! empty( $instance['show_city'] );
        $show_country   = ! empty( $instance['show_country'] );
        $show_latitude  = ! empty( $instance['show_latitude'] );
        $show_longitude = ! empty( $instance['show_longitude'] );
        $show_desc      = ! empty( $instance['show_desc'] );

        $description_words = isset( $instance['description_words'] )
        ? absint( $instance['description_words'] )
        : 30;

        $locations = get_the_terms( get_the_ID(), 'zozo_location' );

        if ( empty( $locations ) || is_wp_error( $locations ) ) {
            return;
        }

        $term = $locations[0];

        $zozo_eb_thumbnail_id = function_exists( 'zozo_eb_get_location_thumbnail_id' )
            ? zozo_eb_get_location_thumbnail_id( $term->term_id )
            : absint( get_term_meta( $term->term_id, 'location_thumbnail', true ) );

        $zozo_eb_state     = get_term_meta( $term->term_id, 'location_state', true );
        $zozo_eb_city      = get_term_meta( $term->term_id, 'location_city', true );
        $zozo_eb_country   = get_term_meta( $term->term_id, 'location_country', true );
        $zozo_eb_latitude  = get_term_meta( $term->term_id, 'location_latitude', true );
        $zozo_eb_longitude = get_term_meta( $term->term_id, 'location_longitude', true );

        echo wp_kses_post( $args['before_widget'] );

        echo wp_kses_post( $args['before_title'] );
        echo esc_html__( 'Location Details', 'zeventra' );
        echo wp_kses_post( $args['after_title'] );

        echo '<div class="zozo-sidebar-location-card">';

            if ( $show_thumb && $zozo_eb_thumbnail_id ) {

                echo '<div class="zozo-location-thumb">';
                echo wp_get_attachment_image( $zozo_eb_thumbnail_id, 'medium_large' );
                echo '</div>';
            }

            echo '<div class="zozo-location-content">';

                $location_link = get_term_link( $term );

                echo '<h3 class="zozo-location-name">';

                if ( ! is_wp_error( $location_link ) ) {
                    echo '<a href="' . esc_url( $location_link ) . '">'
                        . esc_html( $term->name )
                        . '</a>';
                } else {
                    echo esc_html( $term->name );
                }

                echo '</h3>';

                if ( $show_desc && ! empty( $term->description ) ) {

                    $description = wp_trim_words(
                        wp_strip_all_tags( $term->description ),
                        $description_words,
                        '...'
                    );

                    echo '<div class="zozo-location-desc">'
                        . esc_html( $description ) .
                    '</div>';
                }

                echo '<ul class="zozo-location-meta">';

                    if ( $show_state && $zozo_eb_state ) {

                        echo '<li>
                            <span class="meta-icon">
                                <i class="fa-solid fa-map"></i>
                            </span>

                            <div class="meta-content">
                                <span class="meta-label">State</span>
                                <span class="meta-value">'
                                    . esc_html( $zozo_eb_state ) .
                                '</span>
                            </div>
                        </li>';
                    }

                    if ( $show_city && $zozo_eb_city ) {

                        echo '<li>
                            <span class="meta-icon">
                                <i class="fa-solid fa-city"></i>
                            </span>

                            <div class="meta-content">
                                <span class="meta-label">City</span>
                                <span class="meta-value">'
                                    . esc_html( $zozo_eb_city ) .
                                '</span>
                            </div>
                        </li>';
                    }

                    if ( $show_country && $zozo_eb_country ) {

                        echo '<li>
                            <span class="meta-icon">
                                <i class="fa-solid fa-earth-asia"></i>
                            </span>

                            <div class="meta-content">
                                <span class="meta-label">Country</span>
                                <span class="meta-value">'
                                    . esc_html( $zozo_eb_country ) .
                                '</span>
                            </div>
                        </li>';
                    }

                    if ( $show_latitude && $zozo_eb_latitude ) {

                        echo '<li>
                            <span class="meta-icon">
                                <i class="fa-solid fa-location-crosshairs"></i>
                            </span>

                            <div class="meta-content">
                                <span class="meta-label">Latitude</span>
                                <span class="meta-value">'
                                    . esc_html( $zozo_eb_latitude ) .
                                '</span>
                            </div>
                        </li>';
                    }

                    if ( $show_longitude && $zozo_eb_longitude ) {

                        echo '<li>
                            <span class="meta-icon">
                                <i class="fa-solid fa-location-crosshairs"></i>
                            </span>

                            <div class="meta-content">
                                <span class="meta-label">Longitude</span>
                                <span class="meta-value">'
                                    . esc_html( $zozo_eb_longitude ) .
                                '</span>
                            </div>
                        </li>';
                    }

                echo '</ul>';

            echo '</div>';

        echo '</div>';

        echo wp_kses_post( $args['after_widget'] );
    }

    public function form( $instance ) {

        $show_state     = isset( $instance['show_state'] ) ? (bool) $instance['show_state'] : true;
        $show_city      = isset( $instance['show_city'] ) ? (bool) $instance['show_city'] : true;
        $show_country   = isset( $instance['show_country'] ) ? (bool) $instance['show_country'] : true;
        $show_latitude  = isset( $instance['show_latitude'] ) ? (bool) $instance['show_latitude'] : true;
        $show_longitude = isset( $instance['show_longitude'] ) ? (bool) $instance['show_longitude'] : true;
        $show_desc      = isset( $instance['show_desc'] ) ? (bool) $instance['show_desc'] : true;
        ?>

        <p>
            <input type="checkbox"
                name="<?php echo esc_attr( $this->get_field_name( 'show_state' ) ); ?>"
                <?php checked( $show_state ); ?>>
            <label>Show State</label>
        </p>

        <p>
            <input type="checkbox"
                name="<?php echo esc_attr( $this->get_field_name( 'show_city' ) ); ?>"
                <?php checked( $show_city ); ?>>
            <label>Show City</label>
        </p>

        <p>
            <input type="checkbox"
                name="<?php echo esc_attr( $this->get_field_name( 'show_country' ) ); ?>"
                <?php checked( $show_country ); ?>>
            <label>Show Country</label>
        </p>

        <p>
            <input type="checkbox"
                name="<?php echo esc_attr( $this->get_field_name( 'show_latitude' ) ); ?>"
                <?php checked( $show_latitude ); ?>>
            <label>Show Latitude</label>
        </p>

        <p>
            <input type="checkbox"
                name="<?php echo esc_attr( $this->get_field_name( 'show_longitude' ) ); ?>"
                <?php checked( $show_longitude ); ?>>
            <label>Show Longitude</label>
        </p>

        <p>
            <input type="checkbox"
                name="<?php echo esc_attr( $this->get_field_name( 'show_desc' ) ); ?>"
                <?php checked( $show_desc ); ?>>
            <label>Show Description</label>
        </p>

        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'description_words' ) ); ?>">
                <?php esc_html_e( 'Description Words', 'zeventra' ); ?>
            </label>

            <input
                type="number"
                min="1"
                step="1"
                class="widefat"
                id="<?php echo esc_attr( $this->get_field_id( 'description_words' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'description_words' ) ); ?>"
                value="<?php echo esc_attr(
                    isset( $instance['description_words'] )
                        ? absint( $instance['description_words'] )
                        : 30
                ); ?>"
            />

            <small>
                <?php esc_html_e( 'Number of words to display in the description.', 'zeventra' ); ?>
            </small>
        </p>

        <?php
    }

    public function update( $new_instance, $old_instance ) {

        return [
            'show_state'     => ! empty( $new_instance['show_state'] ),
            'show_city'      => ! empty( $new_instance['show_city'] ),
            'show_country'   => ! empty( $new_instance['show_country'] ),
            'show_latitude'  => ! empty( $new_instance['show_latitude'] ),
            'show_longitude' => ! empty( $new_instance['show_longitude'] ),
            'show_desc'      => ! empty( $new_instance['show_desc'] ),
            'description_words' => isset( $new_instance['description_words'] )
                ? max( 1, absint( $new_instance['description_words'] ) )
                : 30,
        ];
    }
}

/**
 * Register the sidebar widget.
 */

add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Event_Location' );
} );