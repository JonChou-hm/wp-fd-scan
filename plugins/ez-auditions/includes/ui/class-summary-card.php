<?php
/**
 * UI Component
 *
 * Component ID: SUMMARYCARD-001
 *
 * Standard summary card used throughout the
 * EZ Auditions administration interface.
 *
 * @package EZAuditions
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Summary_Card {

    /**
     * Render a summary card.
     *
     * @param array $args Card arguments.
     */
    public static function render(
        $args
    ) {

        $status = isset(
            $args['status']
        )
            ? $args['status']
            : 'info';

        $heading = isset(
            $args['heading']
        )
            ? $args['heading']
            : '';

        $description = isset(
            $args['description']
        )
            ? $args['description']
            : '';
            
        $primary = isset(
            $args['primary']
        )
            ? (bool) $args['primary']
            : false;
            
        $actions = isset(
            $args['actions']
        )
            ? $args['actions']
            : array();

        ?>

        <div
            class="eza-summary-card eza-summary-card--<?php
            echo esc_attr(
                $status
            );

            if (
                ! empty(
                    $primary
                )
            ) {

                echo ' eza-summary-card--primary';

            }

            ?>"
        >

            <?php

            if ( ! empty( $heading ) ) {

                ?>

                <div class="eza-summary-card-header">

                    <?php

                    self::render_icon(
                        $status
                    );

                    ?>

                    <h4 class="eza-summary-card-heading">

                        <?php
                        echo wp_kses_post(
                            $heading
                        );
                        ?>

                    </h4>

                </div>

                <?php

            }

            if ( ! empty( $description ) ) {

                ?>

                <p class="eza-summary-card-description">

                    <?php
                    echo esc_html(
                        $description
                    );
                    ?>

                </p>

                <?php

            }

            if ( ! empty( $actions ) ) {

                ?>

                <div class="eza-summary-card-actions">

                    <?php

                    foreach ( $actions as $action ) {

                        ?>

                        <a
                            href="<?php
                                echo esc_url(
                                    $action['url']
                                );
                            ?>"
                            class="button button-small"
                            <?php

                            if (
                                ! empty(
                                    $action['target']
                                )
                            ) {

                                echo ' target="' .
                                    esc_attr(
                                        $action['target']
                                    ) .
                                    '"';

                            }

                            ?>
                        >

                            <?php
                            echo esc_html(
                                $action['label']
                            );
                            ?>

                        </a>

                        <?php

                    }

                    ?>

                </div>

                <?php

            }

            ?>

        </div>

        <?php

    }

    /**
     * Render the status icon.
     *
     * @param string $status Status.
     */
    protected static function render_icon(
        $status
    ) {

        switch ( $status ) {

            case 'success':

                $icon = 'yes-alt';

                break;

            case 'warning':

                $icon = 'warning';

                break;

            case 'error':

                $icon = 'dismiss';

                break;

            case 'info':
            default:

                $icon = 'info';

                break;

        }

        ?>

        <span class="dashicons dashicons-<?php
            echo esc_attr(
                $icon
            );
        ?>"></span>

        <?php

    }

}