<?php
/**
 * Event Search Sidebar Widget
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WP_Widget;

class Event_Organizer extends WP_Widget {

    public function __construct() {

        parent::__construct(
            'zozo_event_organizer_widget',
            esc_html__( 'Zeventra – Organizer Details', 'zeventra' ),
            [
                'description' => esc_html__(
                    'Shows organizer details in sidebar.',
                    'zeventra'
                ),
            ]
        );
    }

    public function widget( $args, $instance ) {

        if ( ! is_singular( 'zozo_event' ) ) {
            return;
        }

        /*
         * Display settings.
         */
        $show_image = isset( $instance['show_image'] )
            ? (bool) $instance['show_image']
            : true;

        $show_title = isset( $instance['show_title'] )
            ? (bool) $instance['show_title']
            : true;

        $show_description = isset( $instance['show_description'] )
            ? (bool) $instance['show_description']
            : true;

        $show_designation = isset( $instance['show_designation'] )
            ? (bool) $instance['show_designation']
            : true;

        $show_social = isset( $instance['show_social'] )
            ? (bool) $instance['show_social']
            : true;

        /*
         * Description word limit.
         */
        $description_words = isset( $instance['description_words'] )
            ? absint( $instance['description_words'] )
            : 30;

        if ( $description_words < 1 ) {
            $description_words = 30;
        }

        /*
         * Get organizer.
         */
        $organizers = get_the_terms(
            get_the_ID(),
            'zozo_organizer'
        );

        if ( empty( $organizers ) || is_wp_error( $organizers ) ) {
            return;
        }

        $term = $organizers[0];

        /*
         * Organizer meta.
         */
        $zozo_eb_designation = get_term_meta(
            $term->term_id,
            'organizer_designation',
            true
        );

        $zozo_eb_phone = get_term_meta(
            $term->term_id,
            'organizer_tel',
            true
        );

        $zozo_eb_email = get_term_meta(
            $term->term_id,
            'organizer_email',
            true
        );

        $zozo_eb_page_url = get_term_meta(
            $term->term_id,
            'organizer_page_url',
            true
        );

        $zozo_eb_page_label = get_term_meta(
            $term->term_id,
            'organizer_website_label',
            true
        );

        $zozo_eb_facebook = get_term_meta(
            $term->term_id,
            'organizer_facebook',
            true
        );

        $zozo_eb_instagram = get_term_meta(
            $term->term_id,
            'organizer_instagram',
            true
        );

        $zozo_eb_twitter = get_term_meta(
            $term->term_id,
            'organizer_twitter',
            true
        );

        $zozo_eb_linkedin = get_term_meta(
            $term->term_id,
            'organizer_linkedin',
            true
        );

        $zozo_eb_image_id = get_term_meta(
            $term->term_id,
            'organizer_thumbnail',
            true
        );

        $zozo_eb_image_url = $zozo_eb_image_id
            ? wp_get_attachment_image_url(
                $zozo_eb_image_id,
                'full'
            )
            : '';

        /*
         * Widget wrapper.
         */
        echo wp_kses_post( $args['before_widget'] );

        /*
         * Widget title.
         */
        echo wp_kses_post( $args['before_title'] );

        echo esc_html__(
            'Organizer Details',
            'zeventra'
        );

        echo wp_kses_post( $args['after_title'] );

        echo '<div class="zozo-sidebar-organizer-card">';

        /*
         * Organizer Header.
         */
        echo '<div class="zozo-organizer-head">';

        /*
         * Image.
         */
        if ( $show_image ) {

            echo '<div class="zozo-organizer-thumb">';

            if ( $zozo_eb_image_url ) {
                echo '<img src="' . esc_url( $zozo_eb_image_url ) . '"'
                    . ' alt="' . esc_attr( $term->name ) . '">';
            } else {
                echo '<div class="zozo-organizer-no-image"><i class="fa-solid fa-user-tie"></i></div>';
            }

            echo '</div>';
        }

        /*
         * Organizer information.
         */
        echo '<div class="zozo-organizer-info">';

        /*
         * Organizer title.
         */
        if ( $show_title ) {

            $organizer_link = get_term_link( $term );

            echo '<h3 class="zozo-organizer-name">';

            if ( ! is_wp_error( $organizer_link ) ) {

                echo '<a href="' . esc_url( $organizer_link ) . '">'
                    . esc_html( $term->name )
                    . '</a>';

            } else {

                echo esc_html( $term->name );
            }

            echo '</h3>';
        }

        /*
         * Designation.
         */
        if ( $show_designation && $zozo_eb_designation ) {

            echo '<span class="zozo-organizer-role">'
                . esc_html( $zozo_eb_designation )
                . '</span>';
        }

        echo '</div>';

        echo '</div>';

        /*
         * Description.
         */
        if ( $show_description && ! empty( $term->description ) ) {

            $description = wp_trim_words(
                wp_strip_all_tags( $term->description ),
                $description_words,
                '...'
            );

            echo '<div class="zozo-organizer-desc">'
                . esc_html( $description )
                . '</div>';
        }

        /*
         * Social icons.
         */
        $socials = '';

        if ( $show_social ) {

            if ( $zozo_eb_facebook ) {

                $socials .= '<a href="'
                    . esc_url( $zozo_eb_facebook )
                    . '" target="_blank" rel="noopener noreferrer"'
                    . ' aria-label="Facebook">'
                    . '<i class="fab fa-facebook-f"></i>'
                    . '</a>';
            }

            if ( $zozo_eb_instagram ) {

                $socials .= '<a href="'
                    . esc_url( $zozo_eb_instagram )
                    . '" target="_blank" rel="noopener noreferrer"'
                    . ' aria-label="Instagram">'
                    . '<i class="fab fa-instagram"></i>'
                    . '</a>';
            }

            if ( $zozo_eb_twitter ) {

                $socials .= '<a href="'
                    . esc_url( $zozo_eb_twitter )
                    . '" target="_blank" rel="noopener noreferrer"'
                    . ' aria-label="X / Twitter">'
                    . '<i class="fa-brands fa-x-twitter"></i>'
                    . '</a>';
            }

            if ( $zozo_eb_linkedin ) {

                $socials .= '<a href="'
                    . esc_url( $zozo_eb_linkedin )
                    . '" target="_blank" rel="noopener noreferrer"'
                    . ' aria-label="LinkedIn">'
                    . '<i class="fab fa-linkedin-in"></i>'
                    . '</a>';
            }
        }

            if ( $socials ) {
                echo '<div class="zozo-organizer-socials">';
                echo '<div class="zozo-organizer-label">' . esc_html__( 'Connect With Me:', 'zeventra' ) . '</div>';
                echo '<div class="zozo-organizer-links">' . wp_kses_post( $socials ) . '</div>';
                echo '</div>';
            }

        echo '</div>';

        echo wp_kses_post( $args['after_widget'] );
    }

    /**
     * Widget settings.
     */
    public function form( $instance ) {

        /*
         * Default values.
         */
        $show_image = isset( $instance['show_image'] )
            ? (bool) $instance['show_image']
            : true;

        $show_title = isset( $instance['show_title'] )
            ? (bool) $instance['show_title']
            : true;

        $show_description = isset( $instance['show_description'] )
            ? (bool) $instance['show_description']
            : true;

        $show_designation = isset( $instance['show_designation'] )
            ? (bool) $instance['show_designation']
            : true;

        $show_social = isset( $instance['show_social'] )
            ? (bool) $instance['show_social']
            : true;

        $description_words = isset( $instance['description_words'] )
            ? absint( $instance['description_words'] )
            : 30;

        if ( $description_words < 1 ) {
            $description_words = 30;
        }
        ?>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_image' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_image' ) ); ?>"
                <?php checked( $show_image ); ?>
            >

            <label for="<?php echo esc_attr( $this->get_field_id( 'show_image' ) ); ?>">
                <?php esc_html_e( 'Show Image', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_title' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_title' ) ); ?>"
                <?php checked( $show_title ); ?>
            >

            <label for="<?php echo esc_attr( $this->get_field_id( 'show_title' ) ); ?>">
                <?php esc_html_e( 'Show Title', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_description' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_description' ) ); ?>"
                <?php checked( $show_description ); ?>
            >

            <label for="<?php echo esc_attr( $this->get_field_id( 'show_description' ) ); ?>">
                <?php esc_html_e( 'Show Description', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'description_words' ) ); ?>">
                <?php esc_html_e( 'Description Words', 'zeventra' ); ?>
            </label>

            <input
                type="number"
                class="widefat"
                min="1"
                max="500"
                id="<?php echo esc_attr( $this->get_field_id( 'description_words' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'description_words' ) ); ?>"
                value="<?php echo esc_attr( $description_words ); ?>"
            >
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_designation' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_designation' ) ); ?>"
                <?php checked( $show_designation ); ?>
            >

            <label for="<?php echo esc_attr( $this->get_field_id( 'show_designation' ) ); ?>">
                <?php esc_html_e( 'Show Designation', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_social' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_social' ) ); ?>"
                <?php checked( $show_social ); ?>
            >

            <label for="<?php echo esc_attr( $this->get_field_id( 'show_social' ) ); ?>">
                <?php esc_html_e( 'Show Social Icons', 'zeventra' ); ?>
            </label>
        </p>

        <?php
    }

    /**
     * Save widget settings.
     */
    public function update( $new_instance, $old_instance ) {

        $description_words = isset( $new_instance['description_words'] )
            ? absint( $new_instance['description_words'] )
            : 30;

        if ( $description_words < 1 ) {
            $description_words = 30;
        }

        if ( $description_words > 500 ) {
            $description_words = 500;
        }

        return [
            'show_image'       => ! empty( $new_instance['show_image'] ),
            'show_title'       => ! empty( $new_instance['show_title'] ),
            'show_description' => ! empty( $new_instance['show_description'] ),
            'description_words'=> $description_words,
            'show_designation' => ! empty( $new_instance['show_designation'] ),
            'show_phone'       => ! empty( $new_instance['show_phone'] ),
            'show_email'       => ! empty( $new_instance['show_email'] ),
            'show_website'     => ! empty( $new_instance['show_website'] ),
            'show_social'      => ! empty( $new_instance['show_social'] ),
        ];
    }
}

/**
 * Register the sidebar widget.
 */

add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Event_Organizer' );
} );