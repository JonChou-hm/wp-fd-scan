<?php
/**
 * Confirmation modal component.
 *
 * @package EZ_Auditions
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Confirmation_Modal {

    /**
     * Render a reusable confirmation modal.
     *
     * @param array $args Modal arguments.
     *
     * @return string|null
     */
    public static function render(
        $args
    ) {

        $args = wp_parse_args(

            $args,

            array(

                'id' => '',

                'title' => 'Confirm',

                'message' => '',
                
                'object' => '',

                'details' => '',

                'fields' => '',

                'hidden_inputs' => array(),

                'action' => '',

                'nonce_action' => '',

                'nonce_name' => 'ezau_nonce',

                'submit_label' => 'Confirm',

                'submit_class' => 'button button-primary',

                'cancel_label' => 'Cancel',

                'return' => false,

            )

        );

        if ( $args['return'] ) {

            ob_start();

        }

        EZAU_Modal::start(

            $args['id'],

            $args['title']

        );

        ?>

        <form method="post">

            <?php

            if ( ! empty( $args['action'] ) ) {

                ?>

                <input
                    type="hidden"
                    name="ezau_action"
                    value="<?php
                    echo esc_attr(
                        $args['action']
                    );
                    ?>"
                >

                <?php

            }

            if ( ! empty( $args['nonce_action'] ) ) {

                wp_nonce_field(

                    $args['nonce_action'],

                    $args['nonce_name']

                );

            }

            foreach (

                $args['hidden_inputs'] as $input

            ) {

                ?>

                <input
                    type="hidden"
                    name="<?php
                    echo esc_attr(
                        $input['name']
                    );
                    ?>"
                    value="<?php
                    echo esc_attr(
                        $input['value']
                    );
                    ?>"
                >

                <?php

            }

            if ( ! empty( $args['message'] ) ) {

                ?>

                <p>

                    <?php

                    echo wp_kses_post(
                        $args['message']
                    );

                    ?>

                </p>

                <?php

            }
            
            if ( ! empty( $args['object'] ) ) {

                ?>

                <div class="eza-confirmation-object">

                    <?php

                    echo esc_html(
                        $args['object']
                    );

                    ?>

                </div>

                <?php

            }

            if ( ! empty( $args['details'] ) ) {

                ?>

                <div class="eza-confirmation-details">

                    <?php

                    echo wp_kses_post(
                        $args['details']
                    );

                    ?>

                </div>

                <?php

            }

            if ( ! empty( $args['fields'] ) ) {

                echo wp_kses(
                    $args['fields'],
                    array(
                        'label' => array(),
                        'input' => array(
                            'type' => true,
                            'name' => true,
                            'value' => true,
                            'id' => true,
                            'class' => true,
                            'checked' => true,
                            'disabled' => true,
                        ),
                        'p' => array(
                            'class' => true,
                        ),
                        'strong' => array(),
                        'br' => array(),
                        'span' => array(
                            'class' => true,
                            'tabindex' => true,
                        ),
                    )
                );

            }

            ?>

            <div class="eza-modal-footer">

                <button
                    type="button"
                    class="button eza-modal-cancel"
                >

                    <?php

                    echo esc_html(
                        $args['cancel_label']
                    );

                    ?>

                </button>

                <button
                    type="submit"
                    class="<?php
                    echo esc_attr(
                        $args['submit_class']
                    );
                    ?>"
                >

                    <?php

                    echo esc_html(
                        $args['submit_label']
                    );

                    ?>

                </button>

            </div>

        </form>

        <?php

        EZAU_Modal::end();

        if ( $args['return'] ) {

            return ob_get_clean();

        }

        return null;

    }
}