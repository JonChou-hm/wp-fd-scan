<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! isset( $event ) ) {

    return;

}

$page = null;

$has_shortcode = false;

if (
    $event->public_page_id
) {

    $page = get_post(
        $event->public_page_id
    );

    if ( $page ) {

        $has_shortcode = has_shortcode(
            $page->post_content,
            'ezauditions'
        );

    }

}

$page_option = 'create';

/*
 * Once a Reservation Page exists,
 * the "Use Existing Page" option
 * should always be selected.
 */
if (
    ! empty(
        $event->public_page_id
    )
) {

    $page_option = 'existing';

} elseif (
    'later' ===
    $event->reservation_page_mode
) {

    $page_option = 'later';

}

$current_page_title = '';

$current_page_status = '';

if ( $page ) {

    $current_page_title = get_the_title(
        $page
    );

    $current_page_status = ucfirst(
        get_post_status(
            $page
        )
    );

}

?>

    <input
        type="hidden"
        id="eza-original-page-id"
        value="<?php
        echo esc_attr(
            $event->public_page_id
        );
        ?>"
    >

    <input
        type="hidden"
        id="eza-original-page-title"
        value="<?php
        echo esc_attr(
        $current_page_title
        );

        ?>"
    >

        <div
            id="eza-card-create"
            class="eza-select-card <?php echo $page_option === 'create' ? 'active' : ''; ?>"
        >

            <label class="eza-select-card-header">

                <input
                    type="radio"
                    name="reservation_page_mode"
                    value="create"
                    <?php checked(
                        $page_option,
                        'create'
                    ); ?>
                >

                <span class="eza-select-card-title">

                    Create a New Reservation Page

                </span>

                <span class="eza-select-card-badge">

                    Recommended

                </span>

            </label>

            <div class="eza-select-card-body">

                <p class="description">

                    EZ Auditions will automatically create a new
                    WordPress page, insert the reservation shortcode,
                    publish it, and connect it to this event.

                </p>

                <div class="eza-form-field">

                    <label for="new_page_title">

                        Page Title
                        
                        <?php
                        
                        EZAU_UI::help_tip(
                            'Give your Reservation Page a relevant title. A new Wordpress page with this title will be created automatically.'
                        );

                        ?>

                    </label>

                    <input
                        type="text"
                        id="new_page_title"
                        name="new_page_title"
                        value=""
                    >

                </div>

            </div>

        </div>

        <div
            id="eza-card-existing"
            class="eza-select-card <?php echo $page_option === 'existing' ? 'active' : ''; ?>"
        >

            <label class="eza-select-card-header">

                <input
                    type="radio"
                    name="reservation_page_mode"
                    value="existing"
                    <?php checked(
                        $page_option,
                        'existing'
                    ); ?>
                >

                <span class="eza-select-card-title">

                    Use an Existing Page

                </span>

            </label>

            <div class="eza-select-card-body">

                <p class="description">

                    Select an existing WordPress page that auditioners
                    will visit to reserve audition times.

                </p>

                <div class="eza-form-field">

                    <label for="public_page_id">

                        Reservation Page

                        <?php

                        EZAU_UI::help_tip(
                            'Choose an existing page on your site where auditioners will visit to reserve audition times. The page should contain the appropriate <code>[ezauditions]</code> shortcode for this event.'
                        );

                        ?>

                    </label>

                    <select
                        id="public_page_id"
                        name="public_page_id"
                    >

                        <option value="0">

                            -- Select Page --

                        </option>

                        <?php

                        foreach ( get_pages() as $page_item ) {

                            ?>

                            <option
                                value="<?php echo esc_attr(
                                    $page_item->ID
                                ); ?>"
                                <?php selected(
                                    $event->public_page_id,
                                    $page_item->ID
                                ); ?>
                            >

                                <?php

                                echo esc_html(
                                    $page_item->post_title
                                );

                                ?>

                            </option>

                            <?php

                        }

                        ?>

                    </select>

                </div>

                <div class="eza-form-field">

                    <label>

                        Embed This Shortcode

                        <?php

                        EZAU_UI::help_tip(
                            'The public reservation page must contain this shortcode for EZ Auditions to display available audition times. Copy and paste it into the page selected above.'
                        );

                        ?>

                    </label>

                    <?php

                    $shortcode = sprintf(
                        '[ezauditions event_id="%d"]',
                        $event->id
                    );

                    ?>

                    <div class="eza-copy-shortcode">

                        <input
                            type="text"
                            id="eza-shortcode"
                            class="regular-text code"
                            readonly
                            value="<?php echo esc_attr(
                                $shortcode
                            ); ?>"
                        >

                        <button
                            type="button"
                            class="button"
                            id="eza-copy-shortcode"
                        >

                            📋 Copy

                        </button>

                    </div>

                </div>

            </div>

        </div>
        <div
            id="eza-card-later"
            class="eza-select-card <?php echo $page_option === 'later' ? 'active' : ''; ?>"
        >

            <label class="eza-select-card-header">

                <input
                    type="radio"
                    name="reservation_page_mode"
                    value="later"
                    <?php checked(
                        $page_option,
                        'later'
                    ); ?>
                >

                <span class="eza-select-card-title">

                    I'll Configure This Later

                </span>

            </label>

            <div class="eza-select-card-body">

                <p class="description">

                    You can create or associate a reservation page later
                    from the Event editor without affecting the rest of
                    your setup.

                </p>

            </div>

        </div>
