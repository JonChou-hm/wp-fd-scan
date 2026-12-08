<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Event_Settings {

    /**
     * Default event settings.
     *
     * @return array
     */
    public static function defaults()
    {

        return array(

            // Public Display.
            'show_event_title' =>
                0,

            'show_description' =>
                1,

            'show_room_names' =>
                1,

            'show_reserved_names' =>
                0,

            // Reservation Form.
            'show_phone' =>
                1,

            'require_phone' =>
                1,

            'show_notes' =>
                0,

            // Reservation Rules.
            'require_email_verification' =>
                1,
                
            'allow_cancellation' =>
                1,

            'allow_changes' =>
                0,

        );

    }

    /**
     * Create default settings for an event.
     *
     * @param int $event_id Event ID.
     *
     * @return bool
     */
    public static function create(
        $event_id
    ) {

        $event_id = intval( $event_id );

        if ( ! $event_id || ! EZAU_Event::get( $event_id ) ) {

            return false;

        }

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_event_settings';

        $data =
            self::defaults();

        $data['event_id'] =
            intval(
                $event_id
            );

        $data['created'] =
            current_time(
                'mysql'
            );

        $result =
            $wpdb->insert(
                $table,
                $data
            );

        return false !== $result;

    }

    /**
     * Get settings for an event.
     *
     * @param int $event_id Event ID.
     *
     * @return object
     */
    public static function get(
        $event_id
    ) {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_event_settings';

        $settings =
            $wpdb->get_row(
                $wpdb->prepare(
                    "
                    SELECT *
                    FROM %i
                    WHERE event_id = %d
                    ",
                    $table,
                    $event_id
                )
            );

        if ( $settings ) {

            return $settings;

        }

        return (object)
            self::defaults();

    }
    
    /**
     * Save settings for an event.
     *
     * @param int   $event_id Event ID.
     * @param array $data     Settings data.
     *
     * @return bool
     */
    public static function save(
        $event_id,
        $data
    ) {

        global $wpdb;

        $event_id = intval( $event_id );

        if ( ! $event_id || ! EZAU_Event::get( $event_id ) ) {

            return false;

        }

        $table =
            $wpdb->prefix .
            'ezau_event_settings';

        $settings =
            array_merge(
                self::defaults(),
                $data
            );

        $settings['event_id'] = $event_id;

        $settings['updated'] =
            current_time(
                'mysql'
            );

        $existing =
            $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT event_id FROM %i WHERE event_id = %d",
                    $table,
                    $event_id
                )
            );

        if ( null === $existing ) {

            $settings['created'] =
                current_time(
                    'mysql'
                );

            return false !== $wpdb->insert(
                $table,
                $settings
            );

        }

        unset( $settings['created'] );

        return false !== $wpdb->update(
            $table,
            $settings,
            array(
                'event_id' => $event_id,
            )
        );

    }

    /**
     * Delete settings for an event.
     *
     * @param int $event_id Event ID.
     *
     * @return bool
     */
    public static function delete(
        $event_id
    ) {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_event_settings';

        $result =
            $wpdb->delete(

                $table,

                array(

                    'event_id' => intval(
                        $event_id
                    ),

                )

            );

        return false !== $result;

    }

}
