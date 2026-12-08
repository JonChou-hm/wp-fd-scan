<?php
/**
 * UI Component
 *
 * Component ID: HEADER-001
 *
 * Standard page header used throughout the
 * EZ Auditions administration interface.
 *
 * @package EZAuditions
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Page_Header {

    /**
     * Render a page header.
     *
     * @param string $title
     * @param string $description
     * @param array  $actions
     * @param array  $badges
     */
    public static function render(
        $title,
        $description = '',
        $actions = array(),
        $badges = array()
    ) {

        ?>

        <div class="eza-page-header">

            <div class="eza-page-header__content">

                <?php

                self::render_title(
                    $title
                );

                if ( ! empty( $actions ) ) {

                    self::render_actions(
                        $actions
                    );

                }

                if ( ! empty( $description ) ) {

                    self::render_description(
                        $description
                    );

                }

                if ( ! empty( $badges ) ) {

                    self::render_badges(
                        $badges
                    );

                }

                ?>

            </div>

        </div>

        <?php

    }
    
    /**
     * Render the page title.
     *
     * @param string $title
     * @param array  $action
     */
    protected static function render_title(
        $title
    ) {

        ?>

        <h1 class="eza-page-header__title">

            <?php

            echo esc_html(
                $title
            );

            ?>

        </h1>

        <?php

    }
    /**
     * Render the page description.
     *
     * @param string $description
     */
    protected static function render_description(
        $description
    ) {

        ?>

        <p class="eza-page-header__description">

            <?php
            echo esc_html(
                $description
            );
            ?>

        </p>

        <?php

    }

    /**
     * Render page badges.
     *
     * Reserved for future use.
     *
     * @param array $badges
     */
    protected static function render_badges(
        $badges
    ) {

        ?>

        <div class="eza-page-header__badges">

            <?php

            foreach (
                $badges as $badge
            ) {

                ?>

                <span
                    class="eza-page-header__badge"
                >

                    <?php
                    echo esc_html(
                        $badge
                    );
                    ?>

                </span>

                <?php

            }

            ?>

        </div>

        <?php

    }

    /**
     * Render page actions.
     *
     * @param array $actions
     */
    protected static function render_actions(
        $actions
    ) {

        ?>

        <div class="eza-page-header__actions">

            <?php

            foreach (
                $actions as $action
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

                $class = isset(
                    $action['class']
                )
                    ? $action['class']
                    : 'page-title-action';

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

            ?>

        </div>

        <?php

    }

}