<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Reservation Page validator.
 *
 * Validates the Reservation Page associated
 * with an audition event.
 */
class EZAU_Reservation_Page_Validator {

    /**
     * Validate an event's Reservation Page.
     *
     * @param object $event Event object.
     * @return EZAU_Validation_Report
     */
    public static function validate(
        $event
    ) {

        $report =
            new EZAU_Validation_Report();

        if (
            ! self::check_configuration(
                $event,
                $report
            )
        ) {

            return $report;

        }

        $page = self::check_page_exists(
            $event,
            $report
        );

        if ( ! $page ) {

            return $report;

        }

        self::check_page_status(
            $page,
            $report
        );

        $shortcodes =
            self::get_shortcodes(
                $page
            );

        self::check_shortcode_exists(
            $shortcodes,
            $report
        );

        self::check_shortcode_count(
            $shortcodes,
            $report
        );

        self::check_shortcode_event(
            $event,
            $shortcodes,
            $report
        );

        return $report;

    }

    /**
     * Check whether a Reservation Page
     * has been configured.
     *
     * @param object               $event
     * @param EZAU_Validation_Report $report
     * @return bool
     */
    private static function check_configuration(
        $event,
        $report
    ) {

        if (
            empty(
                $event->public_page_id
            )
        ) {

            $report->error(

                'reservation_page_missing',

                'No Reservation Page has been configured for this event.',

                'Open "Manage Reservation Page" and create or select a Reservation Page.'

            );

            return false;

        }

        $report->pass(

            'reservation_page_configured',

            'A Reservation Page has been configured.'

        );

        return true;

    }

    /**
     * Check whether the Reservation Page exists.
     *
     * @param object               $event
     * @param EZAU_Validation_Report $report
     * @return WP_Post|false
     */
    private static function check_page_exists(
        $event,
        $report
    ) {

        $page = get_post(
            $event->public_page_id
        );

        if ( ! $page ) {

            $report->error(

                'reservation_page_not_found',

                'The associated WordPress page could not be found.',

                'Select another Reservation Page or create a new one.'

            );

            return false;

        }

        $report->pass(

            'reservation_page_exists',

            'The associated WordPress page exists.'

        );

        return $page;

    }

    /**
     * Check the WordPress status of the Reservation Page.
     *
     * @param WP_Post              $page
     * @param EZAU_Validation_Report $report
     */
    private static function check_page_status(
        $page,
        $report
    ) {

        $status = get_post_status(
            $page
        );

        switch ( $status ) {

            case 'publish':

                $report->pass(

                    'reservation_page_published',

                    'The Reservation Page is published.'

                );

                break;

            case 'draft':

                $report->warning(

                    'reservation_page_draft',

                    'The Reservation Page is currently a draft.',

                    'Publish the page when you are ready for auditioners to access it.'

                );

                break;

            case 'pending':

                $report->warning(

                    'reservation_page_pending',

                    'The Reservation Page is pending review.',

                    'Publish the page before opening reservations.'

                );

                break;

            case 'private':

                $report->warning(

                    'reservation_page_private',

                    'The Reservation Page is private.',

                    'Make the page public before opening reservations.'

                );

                break;

            case 'trash':

                $report->error(

                    'reservation_page_trash',

                    'The Reservation Page is in the Trash.',

                    'Restore the page or associate a different Reservation Page.'

                );

                break;

            default:

                $report->info(

                    'reservation_page_status',

                    sprintf(
                        'The Reservation Page status is "%s".',
                        $status
                    )

                );

                break;

        }

    }

    /**
     * Find all EZ Auditions shortcodes
     * on the Reservation Page.
     *
     * @param WP_Post $page
     * @return array
     */
    private static function get_shortcodes(
        $page
    ) {

        $results = array();

        preg_match_all(
            '/' . get_shortcode_regex() . '/',
            $page->post_content,
            $matches,
            PREG_SET_ORDER
        );

        foreach ( $matches as $match ) {

            if (
                'ezauditions' !==
                $match[2]
            ) {

                continue;

            }

            $results[] = array(

                'shortcode' => $match[0],

                'attributes' => shortcode_parse_atts(
                    $match[3]
                ),

            );

        }

        return $results;

    }

    /**
     * Check whether the Reservation Page
     * contains an EZ Auditions shortcode.
     *
     * @param array                $shortcodes
     * @param EZAU_Validation_Report $report
     */
    private static function check_shortcode_exists(
        $shortcodes,
        $report
    ) {

        if ( ! empty( $shortcodes ) ) {

            $report->pass(

                'reservation_page_shortcode_exists',

                'The Reservation Page contains the necessary shortcode.'

            );

            return;

        }

        $report->error(

            'reservation_page_shortcode_missing',

            'No EZ Auditions shortcode was found on the Reservation Page.',

            'Edit the page and insert the EZ Auditions shortcode, or recreate the Reservation Page.'

        );

    }
    
    /**
     * Check the number of EZ Auditions
     * shortcodes on the Reservation Page.
     *
     * @param array                $shortcodes
     * @param EZAU_Validation_Report $report
     */
    private static function check_shortcode_count(
        $shortcodes,
        $report
    ) {

        $count = count(
            $shortcodes
        );

        if ( 0 === $count ) {

            return;

        }

        if ( 1 === $count ) {

            $report->pass(

                'reservation_page_shortcode_count',

                'Exactly one EZ Auditions shortcode was found.'

            );

            return;

        }

        $report->error(

            'reservation_page_multiple_shortcodes',

            sprintf(

                '%d EZ Auditions shortcodes were found on the Reservation Page.',

                $count

            ),

            'Remove all but one EZ Auditions shortcode.'

        );

    }

    /**
     * Check whether the Reservation Page
     * references the correct Event.
     *
     * @param object               $event
     * @param array                $shortcodes
     * @param EZAU_Validation_Report $report
     */
    private static function check_shortcode_event(
        $event,
        $shortcodes,
        $report
    ) {

        if ( 1 !== count( $shortcodes ) ) {

            return;

        }

        $attributes =
            $shortcodes[0]['attributes'];

        $expected_event_id = intval(
            $event->id
        );

        $actual_event_id =
            isset(
                $attributes['event_id']
            )
                ? intval(
                    $attributes['event_id']
                )
                : 0;

        if (
            $expected_event_id ===
            $actual_event_id
        ) {

            $report->pass(

                'reservation_page_event',

                'The Reservation Page references this Event.'

            );

            return;

        }

        $report->error(

            'reservation_page_wrong_event',

            sprintf(

                'The Reservation Page references Event #%d instead of Event #%d.',

                $actual_event_id,

                $expected_event_id

            ),

            sprintf(

                'Replace the shortcode with [ezauditions event_id="%d"].',

                $expected_event_id

            )

        );

    }
    
    /**
     * Build a summary suitable for Event Health.
     *
     * @param object $event Event object.
     *
     * @return array
     */
    public static function summarize(
        $event
    ) {

        $report = self::validate(
            $event
        );

        $page_title = '';

        if (
            ! empty(
                $event->public_page_id
            )
        ) {

            $page = get_post(
                $event->public_page_id
            );

            if ( $page ) {

                $page_title =
                    $page->post_title;

            }

        }

        if (
            $report->has_errors()
        ) {

            $message =
                'Reservation Page requires attention.';

            $errors =
                $report->get_errors();

            if (
                ! empty(
                    $errors
                )
            ) {

                $message =
                    reset(
                        $errors
                    )['message'];

            }

            return array(

                'status'  => 'error',

                'heading' => 'Reservation Page',

                'message' => $message,

            );

        }

        if (
            $report->has_warnings()
        ) {

            $message =
                'Reservation Page requires attention.';

            $warnings =
                $report->get_warnings();

            if (
                ! empty(
                    $warnings
                )
            ) {

                $message =
                    reset(
                        $warnings
                    )['message'];

            }

            return array(

                'status'  => 'warning',

                'heading' => 'Reservation Page',

                'message' => $message,

            );

        }

        return array(

            'status'  => 'success',

            'heading' => 'Reservation Page',

            'message' => sprintf(

                'Public Reservation Page configured: %s.',

                $page_title

            ),

        );

    }
    
}