<?php
/**
 * Generic modal component.
 *
 * @package EZ_Auditions
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Modal {

    /**
     * Start a modal dialog.
     *
     * @param string $id    Modal ID.
     * @param string $title Modal title.
     */
    public static function start(
        $id,
        $title
    ) {

        ?>

        <div
            id="<?php echo esc_attr( $id ); ?>"
            class="eza-modal"
            style="display:none;"
        >

            <div class="eza-modal-overlay"></div>

            <div class="eza-modal-window">

                <div class="eza-modal-header">

                    <h2>

                        <?php

                        echo esc_html(
                            $title
                        );

                        ?>

                    </h2>

                    <button
                        type="button"
                        class="eza-modal-close"
                        aria-label="Close"
                    >

                        &times;

                    </button>

                </div>

                <div class="eza-modal-body">

        <?php

    }

    /**
     * End a modal dialog.
     */
    public static function end() {

        ?>

                </div>

            </div>

        </div>

        <?php

    }

}