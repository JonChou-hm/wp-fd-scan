<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Card {

    /**
     * Start a card.
     *
     * @param string $title     Optional card title.
     * @param string $help_text Optional help tip.
     */
    public static function start(
        $title = '',
        $help_text = ''
    ) {

        ?>

        <div class="eza-card">

            <?php

            if ( ! empty( $title ) ) {

                ?>

                <h2 class="eza-card__title">

                    <span class="eza-card__title-text">

                        <?php

                        echo esc_html(
                            $title
                        );

                        ?>

                    </span>

                    <?php

                    if ( ! empty( $help_text ) ) {

                        EZAU_UI::help_tip(
                            $help_text
                        );

                    }

                    ?>

                </h2>

                <?php

            }

    }

    /**
     * End a card.
     */
    public static function end() {

        ?>

        </div>

        <?php

    }

}