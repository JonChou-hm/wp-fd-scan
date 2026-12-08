<?php
/**
 * Event Search Sidebar Widget
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WP_Widget;
use Zeventra_EB_Booking_Functions;

class Event_Speaker extends WP_Widget {

    public function __construct() {

        parent::__construct(
            'zozo_event_speakers_widget',
            esc_html__( 'Zeventra – Speakers', 'zeventra' ),
            [
                'description' => esc_html__(
                    'Shows event speakers in sidebar.',
                    'zeventra'
                ),
            ]
        );
    }

    public function widget( $args, $instance ) {

        if ( ! is_singular( 'zozo_event' ) ) {
            return;
        }

        $speakers = get_the_terms(
            get_the_ID(),
            'zozo_speaker'
        );

        if ( empty( $speakers ) || is_wp_error( $speakers ) ) {
            return;
        }

        echo wp_kses_post( $args['before_widget'] );

        echo wp_kses_post( $args['before_title'] );
        echo esc_html__( 'Speakers', 'zeventra' );
        echo wp_kses_post( $args['after_title'] );

        echo '<div class="zozo-sidebar-speakers">';

        foreach ( $speakers as $speaker ) {

            $speaker_image = get_term_meta(
                $speaker->term_id,
                'speaker_thumbnail',
                true
            );

            $speaker_designation = get_term_meta(
                $speaker->term_id,
                'speaker_designation',
                true
            );

            $speaker_languages = get_term_meta( $speaker->term_id, 'speaker_languages', true );
            
            echo '<div class="zozo-sidebar-speaker-card">';

                echo '<div class="zozo-sidebar-speaker-thumb">';

                    if ( $speaker_image ) {

                        echo wp_get_attachment_image(
                            $speaker_image,
                            'thumbnail',
                            false,
                            [
                                'loading' => 'lazy',
                                'alt'     => $speaker->name,
                            ]
                        );

                    } else {

                        echo '<div class="zozo-speaker-no-image"><i class="fa-solid fa-microphone-lines"></i></div>';
                    }

                echo '</div>';

                echo '<div class="zozo-sidebar-speaker-content">';

                    $speaker_link = get_term_link( $speaker );

                    echo '<h4 class="zozo-sidebar-speaker-name">';
                    
                    if ( ! is_wp_error( $speaker_link ) ) {
                        echo '<a href="' . esc_url( $speaker_link ) . '">'
                            . esc_html( $speaker->name ) .
                        '</a>';
                    } else {
                        echo esc_html( $speaker->name );
                    }
                    
                    echo '</h4>';

                    if ( $speaker_designation ) {

                        echo '<span class="zozo-sidebar-speaker-designation">'
                            . esc_html( $speaker_designation ) .
                        '</span>';
                    }

                    if ( ! empty( $speaker_languages ) ) {
                        $speaker_languages = explode( ',', $speaker_languages );
                        echo '<div class="zozo-sidebar-speaker-languages">';
                            foreach ( $speaker_languages as $language ) {
                                echo '<span class="zozo-sidebar-speaker-language">' . esc_html( $language ) . '</span>';
                            }
                        echo '</div>';
                    }

                echo '</div>';

            echo '</div>';
        }

        echo '</div>';

        echo wp_kses_post( $args['after_widget'] );
    }

    public function form( $instance ) {

        echo '<p>';
        esc_html_e(
            'This widget automatically displays event speakers.',
            'zeventra'
        );
        echo '</p>';
    }

    public function update( $new_instance, $old_instance ) {
        return [];
    }
}

/**
 * Register the sidebar widget.
 */

add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Event_Speaker' );
} );