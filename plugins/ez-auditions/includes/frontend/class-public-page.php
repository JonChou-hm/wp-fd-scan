<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Public_Page {

    /**
     * Create a reservation page for an event.
     *
     * @param object $event      Event object.
     * @param string $page_title Desired page title.
     *
     * @return int|WP_Error Page ID on success.
     */
    public static function create(
        $event,
        $page_title
    ) {

        if ( empty( $event ) || empty( $event->id ) ) {

            return new WP_Error(
                'invalid_event',
                'Invalid event supplied.'
            );

        }

        $page_title = trim( $page_title );

        if ( empty( $page_title ) ) {

            $page_title = $event->title . ' Auditions';

        }

        $shortcode = sprintf(
            '[ezauditions event_id="%d"]',
            $event->id
        );

        $content = implode(
            "\n\n",
            array(
                //'Welcome to the audition reservation page.',
                //'Please select an available audition time below.',
                $shortcode,
            )
        );

        $page_id = wp_insert_post(

            array(

                'post_title'   => $page_title,

                'post_status'  => 'publish',

                'post_type'    => 'page',

                'post_content' => $content,

            ),

            true

        );

        return $page_id;

    }

}