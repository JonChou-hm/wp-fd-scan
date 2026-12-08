<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Form_Helpers {

    /**
     * Render JavaScript that formats phone numbers.
     *
     * @param string $selector CSS selector for the phone field.
     */

    /**
     * Sanitize submitted form data before validation or temporary storage.
     *
     * @param array $data Raw submitted form data.
     * @return array Sanitized form data.
     */
    public static function sanitize_post_data( $data ) {

        if ( ! is_array( $data ) ) {
            return array();
        }

        $textarea_fields = array(
            'description',
            'notes',
        );

        $email_fields = array(
            'email',
        );

        $url_fields = array(
            'url',
            'public_page_url',
        );

        $key_fields = array(
            'reservation_page_mode',
            'status',
            'style_mode',
        );

        $integer_fields = array(
            'id',
            'event_id',
            'room_id',
            'slot_id',
            'reservation_id',
            'public_page_id',
            'duration',
            'duration_minutes',
            'break_every',
            'break_length',
        );

        $sanitized = array();

        foreach ( $data as $key => $value ) {

            $key = sanitize_key( $key );

            if ( is_array( $value ) ) {
                $sanitized[ $key ] = self::sanitize_post_data( $value );
                continue;
            }

            if ( in_array( $key, $email_fields, true ) ) {
                $sanitized[ $key ] = sanitize_email( wp_unslash( $value ) );
            } elseif ( in_array( $key, $url_fields, true ) ) {
                $sanitized[ $key ] = esc_url_raw( wp_unslash( $value ) );
            } elseif ( in_array( $key, $textarea_fields, true ) ) {
                $sanitized[ $key ] = sanitize_textarea_field( wp_unslash( $value ) );
            } elseif ( in_array( $key, $key_fields, true ) ) {
                $sanitized[ $key ] = sanitize_key( wp_unslash( $value ) );
            } elseif ( in_array( $key, $integer_fields, true ) ) {
                $sanitized[ $key ] = absint( wp_unslash( $value ) );
            } else {
                $sanitized[ $key ] = sanitize_text_field( wp_unslash( $value ) );
            }

        }

        return $sanitized;

    }

    public static function render_phone_formatter(
        $selector = '#phone'
    ) {

        // Phone formatting is handled by the enqueued admin/public scripts.

    }
    
    public static function render_slot_preview_script() {

        // Slot preview behavior is handled by the enqueued admin script.

    }

/**
 * Render a time dropdown.
 *
 * @param string $name       Field name.
 * @param string $selected   Selected value (HH:MM).
 * @param array  $attributes Additional HTML attributes.
 * @param int    $interval   Minutes between options.
 */
public static function time_dropdown(
    $name,
    $selected = '',
    $attributes = array(),
    $interval = 5
) {

    $id = $attributes['id'] ?? $name;

    unset( $attributes['id'] );

    $attr = '';

    foreach ( $attributes as $key => $value ) {

        if ( is_bool( $value ) ) {

            if ( $value ) {
                $attr .= ' ' . esc_attr( $key );
            }

        } else {

            $attr .= sprintf(
                ' %s="%s"',
                esc_attr( $key ),
                esc_attr( $value )
            );

        }

    }

    ?>

    <select
        name="<?php echo esc_attr( $name ); ?>"
        id="<?php echo esc_attr( $id ); ?>"
        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each attribute is escaped individually when $attr is constructed.
        echo $attr; ?>
    >

        <?php

        $sections = array(
            'Early Morning' => array( 0, 5 ),
            'Morning'       => array( 6, 11 ),
            'Afternoon'     => array( 12, 16 ),
            'Evening'       => array( 17, 20 ),
            'Night'         => array( 21, 23 ),
        );

        foreach ( $sections as $label => $range ) {

            ?>

            <option disabled>
                ───── <?php echo esc_html( $label ); ?> ─────
            </option>

            <?php

            for (
                $hour = $range[0];
                $hour <= $range[1];
                $hour++
            ) {

                for (
                    $minute = 0;
                    $minute < 60;
                    $minute += $interval
                ) {

                    $value = sprintf(
                        '%02d:%02d',
                        $hour,
                        $minute
                    );

                    $time = DateTimeImmutable::createFromFormat(
                        '!H:i',
                        $value,
                        wp_timezone()
                    );

                    $display = false !== $time
                        ? wp_date( 'g:i A', $time->getTimestamp() )
                        : $value;

                    ?>

                    <option
                        value="<?php echo esc_attr( $value ); ?>"
                        <?php selected( $selected, $value ); ?>
                    >
                        <?php echo esc_html( $display ); ?>
                    </option>

                    <?php

                }

            }

        }

        ?>

    </select>

    <?php

}

    /**
     * Render a date/time field.
     *
     * Posts a single YYYY-MM-DDTHH:MM value while presenting
     * separate Date and Time controls.
     *
     * @param string $name  Field name.
     * @param string $value Current value.
     * @param array  $args  Additional options.
     */
    public static function date_time_field(
        $name,
        $value = '',
        $args = array()
    ) {

        $date = '';
        $time = '';

        $required = ! empty(
            $args['required']
        );

        $disabled = ! empty(
            $args['disabled']
        );

        if ( ! empty( $value ) ) {

            $datetime = EZAU_Date_Time::parse( $value );

            if ( false !== $datetime ) {

                $timestamp = $datetime->getTimestamp();

                $date = wp_date(
                    'Y-m-d',
                    $timestamp
                );

                $time = wp_date(
                    'H:i',
                    $timestamp
                );

            }

        }

        ?>

        <div
            style="
                display:flex;
                gap:12px;
                align-items:center;
                flex-wrap:wrap;
            "
        >

            <input
                type="date"
                id="<?php echo esc_attr( $name ); ?>_date"
                value="<?php echo esc_attr( $date ); ?>"
                <?php

                if ( $required ) {

                    echo ' required';

                }

                if ( $disabled ) {

                    echo ' disabled';

                }

                ?>
            >

            <?php

            self::time_dropdown(

                $name . '_time',

                $time,

                array(

                    'id' => $name . '_time',

                    'required' => $required,

                    'disabled' => $disabled,

                )

            );

            ?>

            <input
                type="hidden"
                id="<?php echo esc_attr( $name ); ?>"
                name="<?php echo esc_attr( $name ); ?>"
                value="<?php echo esc_attr( $value ); ?>"
                class="eza-datetime-hidden"
                data-eza-hidden-datetime="1"
                data-eza-date-id="<?php echo esc_attr( $name . '_date' ); ?>"
                data-eza-time-id="<?php echo esc_attr( $name . '_time' ); ?>"
            >

        </div>



        <?php

    }
    
    /**
     * Render a form action bar.
     *
     * @param string $submit_text Submit button text.
     * @param array  $actions     Additional action buttons.
     */
    public static function render_form_action_bar(
        $submit_text,
        $actions = array()
    ) {

        ?>

        <div class="eza-form-actions">

            <?php

            submit_button(
                $submit_text,
                'primary',
                'submit',
                false
            );

            foreach ( $actions as $action ) {

                ?>

                <a
                    href="<?php echo esc_url(
                        $action['url']
                    ); ?>"
                    class="<?php echo esc_attr(
                        $action['class'] ?? 'button'
                    ); ?>"
                    <?php
                    if ( ! empty( $action['onclick'] ) ) {
                        echo 'onclick="' .
                            esc_attr(
                                $action['onclick']
                            ) .
                            '"';
                    }
                    ?>
                >
                    <?php echo esc_html(
                        $action['label']
                    ); ?>
                </a>

                <?php

            }

            ?>

        </div>

        <?php

    }

}