<?php
/**
 * UI Component
 *
 * Component ID: METRICCARD-001
 *
 * Standard metric card used throughout the
 * EZ Auditions administration interface.
 *
 * @package EZAuditions
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Metric_Card {

    /**
     * Render a metric card.
     *
     * @param array $args Card arguments.
     */
    public static function render(
        $args
    ) {

        $label = isset(
            $args['label']
        )
            ? $args['label']
            : '';

        $value = isset(
            $args['value']
        )
            ? $args['value']
            : 0;

        $color = isset(
            $args['color']
        )
            ? $args['color']
            : '#2271b1';

        switch ( $color ) {

            case 'success':

                $color = '#46b450';

                break;

            case 'warning':

                $color = '#dba617';

                break;

            case 'error':

                $color = '#d63638';

                break;

            case 'info':

                $color = '#2271b1';

                break;

        }

        $url = isset(
            $args['url']
        )
            ? $args['url']
            : '';

        $classes = array(
            'eza-metric-card',
        );

        if ( ! empty( $url ) ) {

            $classes[] =
                'eza-metric-card--clickable';

        }

        $tag = empty( $url )
            ? 'div'
            : 'a';

        ?>

        <<?php
            echo esc_html(
                $tag
            );
        ?>

            class="<?php
                echo esc_attr(
                    implode(
                        ' ',
                        $classes
                    )
                );
            ?>"

            <?php

            if ( ! empty( $url ) ) {

                ?>

                href="<?php
                    echo esc_url(
                        $url
                    );
                ?>"

                <?php

            }

            ?>

            style="
                --eza-metric-color: <?php
                    echo esc_attr(
                        $color
                    );
                ?>;
            "

        >

            <div class="eza-metric-card-value">

                <?php

                echo esc_html(
                    $value
                );

                ?>

            </div>

            <div class="eza-metric-card-label">

                <?php

                echo esc_html(
                    $label
                );

                ?>

            </div>

        </<?php
            echo esc_html(
                $tag
            );
        ?>>

        <?php

    }

}