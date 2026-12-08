<?php
/**
 * UI Component
 *
 * Component ID: ACTIONBAR-001
 *
 * Standard form action bar used throughout the
 * EZ Auditions administration interface.
 *
 * @package EZAuditions
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Action_Bar {

    /**
     * Render an action bar.
     *
     * @param array $primary_action
     * @param array $secondary_actions
     */
    public static function render(
        $primary_action,
        $secondary_actions = array()
    ) {

        ?>

        <div class="eza-action-bar">

            <div class="eza-action-bar__secondary">

                <?php

                foreach (
                    $secondary_actions as $action
                ) {

                    self::render_link(
                        $action
                    );

                }

                ?>

            </div>

            <div class="eza-action-bar__primary">

                <?php

                self::render_button(
                    $primary_action
                );

                ?>

            </div>

        </div>

        <?php

    }

    /**
     * Render the primary action.
     *
     * If a URL is supplied, render it as a button
     * link. Otherwise, render a submit button.
     *
     * @param array $action
     */
    protected static function render_button(
        $action
    ) {

        $label = isset(
            $action['label']
        )
            ? $action['label']
            : 'Save';

        $style = isset(
            $action['style']
        )
            ? $action['style']
            : 'primary';

        switch ( $style ) {

            case 'secondary':

                $class = 'button';

                break;

            case 'link':

                $class = 'button-link';

                break;

            case 'danger':

                $class = 'button button-link-delete';

                break;

            case 'primary':
            default:

                $class = 'button button-primary';

                break;

        }

        if ( isset( $action['class'] ) ) {

            $class .= ' ' . $action['class'];

        }

        $disabled = ! empty(
            $action['disabled']
        );

        if ( ! empty( $action['url'] ) ) {

            if ( $disabled ) {

                ?>

                <span
                    class="<?php
                    echo esc_attr(
                        $class
                    );
                    ?> disabled"
                    aria-disabled="true"
                >

                    <?php
                    echo esc_html(
                        $label
                    );
                    ?>

                </span>

                <?php

                return;

            }

            ?>

            <a
                href="<?php
                echo esc_url(
                    $action['url']
                );
                ?>"
                class="<?php
                echo esc_attr(
                    $class
                );
                ?>"
            >

                <?php
                echo esc_html(
                    $label
                );
                ?>

            </a>

            <?php

            return;

        }

        ?>

        <button
            type="submit"
            class="<?php
                echo esc_attr(
                    $class
                );
            ?>"
            <?php disabled(
                $disabled
            ); ?>
        >

            <?php
            echo esc_html(
                $label
            );
            ?>

        </button>

        <?php

    }

    /**
     * Render a secondary action.
     *
     * @param array $action
     */
    protected static function render_link(
        $action
    ) {

        $label = isset(
            $action['label']
        )
            ? $action['label']
            : '';

        $url = isset(
            $action['url']
        )
            ? $action['url']
            : '#';

        $style = isset(
            $action['style']
        )
            ? $action['style']
            : 'secondary';

        switch ( $style ) {

            case 'primary':

                $class = 'button button-primary';

                break;

            case 'link':

                $class = 'button-link';

                break;

            case 'danger':

                $class = 'button button-link-delete';

                break;

            case 'secondary':
            default:

                $class = 'button';

                break;

        }

        if ( isset( $action['class'] ) ) {

            $class .= ' ' . $action['class'];

        }

        $disabled = ! empty(
            $action['disabled']
        );

        if ( $disabled ) {

            ?>

            <span
                class="<?php
                echo esc_attr(
                    $class
                );
                ?> disabled"
                aria-disabled="true"
            >

                <?php
                echo esc_html(
                    $label
                );
                ?>

            </span>

            <?php

            return;

        }

        ?>

        <a
            href="<?php
                echo esc_url(
                    $url
                );
            ?>"
            class="<?php
                echo esc_attr(
                    $class
                );
            ?>"
        >

            <?php
            echo esc_html(
                $label
            );
            ?>

        </a>

        <?php

    }

}