<?php

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

if ( ! isset( $form_data ) ) {

    $form_data = array();

}

?>

        <table class="form-table">

            <tr>

                <th>

                    <label for="name">

                        Room Name

                        <?php

                        EZAU_UI::help_tip(
                            'Give each room a descriptive name.<br><br><strong>Examples:</strong>• Choir Room<br>• Band Room<br>• Dance Studio A<br>• Theater Main Stage'
                        );

                        ?>

                    </label>

                </th>

                <td>

                    <input
                        type="text"
                        id="name"
                        name="name"
                        class="regular-text"
                        value="<?php
                        echo esc_attr(
                            $form_data['name'] ?? ''
                        );
                        ?>"
                    >

                </td>

            </tr>

            <tr>

                <th>

                    <label for="description">

                        Description
                        
                        <?php

                        EZAU_UI::help_tip(
                            'Provide a description for this room to help auditioners find it (e.g., 3rd floor of the building, last door on the left)'
                        );

                        ?>
                    </label>

                </th>

                <td>

                    <textarea
                        id="description"
                        name="description"
                        rows="2"
                        cols="60"
                    ><?php
                    echo esc_textarea(
                        $form_data['description'] ?? ''
                    );
                    ?></textarea>

  
                </td>

            </tr>

        </table>