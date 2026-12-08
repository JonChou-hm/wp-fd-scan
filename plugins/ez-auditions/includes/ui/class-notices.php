<?php
/**
 * UI Component
 *
 * Component ID: NOTICE-001
 *
 * Standard WordPress admin notices.
 *
 * @package EZAuditions
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Notices {

    /**
     * Success notice.
     *
     * @param string $message
     */
    public static function success(
        $message
    ) {

        self::render(
            'success',
            $message
        );

    }

    /**
     * Information notice.
     *
     * @param string $message
     */
    public static function info(
        $message
    ) {

        self::render(
            'info',
            $message
        );

    }

    /**
     * Warning notice.
     *
     * @param string $message
     */
    public static function warning(
        $message
    ) {

        self::render(
            'warning',
            $message
        );

    }

    /**
     * Error notice.
     *
     * @param string $message
     */
    public static function error(
        $message
    ) {

        self::render(
            'error',
            $message
        );

    }

    /**
     * Render notice.
     *
     * @param string $type
     * @param string $message
     */
    protected static function render(
        $type,
        $message
    ) {

        $class = 'notice';

        switch ( $type ) {

            case 'success':

                $class .= ' notice-success';
                break;

            case 'warning':

                $class .= ' notice-warning';
                break;

            case 'error':

                $class .= ' notice-error';
                break;

            default:

                $class .= ' notice-info';
                break;

        }

        $class .= ' is-dismissible';

        ?>

        <div class="<?php
            echo esc_attr(
                $class
            );
        ?>">

            <p>

                <?php
                echo esc_html(
                    $message
                );
                ?>

            </p>

        </div>

        <?php

    }

}