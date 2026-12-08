<?php
/**
 * Setup Assistant
 *
 * Controls the Setup Assistant workflow.
 *
 * @package EZAuditions
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Setup_Assistant {

    /**
     * Setup Assistant steps.
     *
     * @var array
     */
    protected $steps = array(

        'welcome' => array(

            'title' => 'Welcome',

            'intro' =>
                'Welcome to the Setup Assistant.',

        ),

        'event' => array(

            'title' => 'Event Details',

            'intro' =>
                'These fields identify your event and control if and when auditioners can reserve audition slots.',

        ),

        'rooms' => array(

            'title' => 'Audition Rooms',

            'intro' =>
                'Add the room or rooms where auditions will take place.',

        ),

        'slots' => array(

            'title' => 'Audition Times',

            'intro' =>
                'Create the time slots auditioners will be able to reserve.',

        ),

        'reservation-page' => array(

            'title' => 'Reservation Page',

            'intro' => 'Choose the public page auditioners will use to reserve audition times.',

        ),

        'review' => array(

            'title' => 'Review',

            'intro' =>
                'Review your settings before opening reservations.',

        ),

    );

    /**
     * Get the current step.
     *
     * @return string
     */
    public function get_current_step() {

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
        $step = isset( $_GET['step'] )
            ? sanitize_key(
                wp_unslash(
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter; nonce not applicable.
                    $_GET['step']
                )
            )
            : 'welcome';

        if ( ! isset(
            $this->steps[ $step ]
        ) ) {

            return 'welcome';

        }

        return $step;

    }

    /**
     * Get all steps.
     *
     * @return array
     */
    public function get_steps() {

        return $this->steps;

    }

    /**
     * Get the current step number.
     *
     * The Welcome screen is not counted.
     *
     * @return int
     */
    public function get_step_number() {

        $step = $this->get_current_step();

        if ( 'welcome' === $step ) {

            return 0;

        }

        $steps = array(

            'event',
            'rooms',
            'slots',
            'reservation-page',
            'review',

        );

        return array_search(

            $step,

            $steps,

            true

        ) + 1;

    }

    /**
     * Get total numbered steps.
     *
     * The Welcome screen is not counted.
     *
     * @return int
     */
    public function get_total_steps() {

        return 5;

    }

    /**
     * Get the current step title.
     *
     * @return string
     */
    public function get_step_title() {

        return $this->steps[
            $this->get_current_step()
        ]['title'];

    }

    /**
     * Get the current step introduction.
     *
     * @return string
     */
    public function get_step_intro() {

        return $this->steps[
            $this->get_current_step()
        ]['intro'];

    }

}