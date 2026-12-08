<?php
/**
 * UI Facade
 *
 * Provides a simple public API for rendering
 * reusable UI components throughout EZ Auditions.
 *
 * @package EZAuditions
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_UI {

    /**
     * Render a standard page header.
     *
     * @param string $title
     * @param string $description
     * @param array  $actions
     */
    public static function page_header(
        $title,
        $description = '',
        $actions = array()
    ) {

        EZAU_Page_Header::render(
            $title,
            $description,
            $actions
        );

    }

    /**
     * Render a standard action bar.
     *
     * @param string $primary_label
     * @param array  $secondary_actions
     */
    public static function action_bar(
        $primary_label,
        $secondary_actions = array()
    ) {

        EZAU_Action_Bar::render(
            $primary_label,
            $secondary_actions
        );

    }

    /**
     * Render a success notice.
     *
     * @param string $message
     */
    public static function notice_success(
        $message
    ) {

        EZAU_Notices::success(
            $message
        );

    }

    /**
     * Render an information notice.
     *
     * @param string $message
     */
    public static function notice_info(
        $message
    ) {

        EZAU_Notices::info(
            $message
        );

    }

    /**
     * Render a warning notice.
     *
     * @param string $message
     */
    public static function notice_warning(
        $message
    ) {

        EZAU_Notices::warning(
            $message
        );

    }

    /**
     * Render an error notice.
     *
     * @param string $message
     */
    public static function notice_error(
        $message
    ) {

        EZAU_Notices::error(
            $message
        );

    }
    
    /**
     * Render a help tip.
     *
     * @param string $text Help text.
     */
    public static function help_tip(
        $text
    ) {

        ?>

        <span
            class="eza-help-tip"
            tabindex="0"
        >

            <span
                class="dashicons dashicons-info-outline"
            ></span>

            <span
                class="eza-help-tip__content"
            >

                <?php
                echo wp_kses_post(
                    $text
                );
                ?>

            </span>

        </span>

        <?php

    }
    
    public static function schedule_summary(
        $event_id,
        $args = array()
    ) {

        EZAU_Schedule_Summary::render(
            $event_id,
            $args
        );

    }
    
    /**
     * Render a summary card.
     *
     * @param array $args Card arguments.
     */
    public static function summary_card(
        $args
    ) {

        EZAU_Summary_Card::render(
            $args
        );

    }
    
    /**
     * Render a metric card.
     *
     * @param array $args Card arguments.
     */
    public static function metric_card(
        $args
    ) {

        EZAU_Metric_Card::render(
            $args
        );

    }
    
    public static function all_rooms_ready(
        $event_id
    ) {

        return EZAU_Schedule_Summary::all_rooms_ready(
            $event_id
        );

    }

    public static function has_schedule(
        $event_id
    ) {

        return EZAU_Schedule_Summary::has_schedule(
            $event_id
        );

    }
    
    /**
     * Open a constrained form container.
     */
    public static function form_container_start() {

        ?>

        <div class="eza-form-container">

        <?php

    }

    /**
     * Close a constrained form container.
     */
    public static function form_container_end() {

        ?>

        </div>

        <?php

    }
    
    /**
     * Start a modal dialog.
     *
     * @param string $id    Modal ID.
     * @param string $title Modal title.
     */
    public static function modal_start(
        $id,
        $title
    ) {

        EZAU_Modal::start(
            $id,
            $title
        );

    }
    
    /**
     * End a modal dialog.
     */
    public static function modal_end() {

        EZAU_Modal::end();

    }
    
    /**
     * Render a reusable confirmation modal.
     *
     * @param array $args Modal arguments.
     *
     * @return string|null
     */
    public static function confirmation_modal(
        $args
    ) {

        return EZAU_Confirmation_Modal::render(
            $args
        );

    }
    
    /**
     * Render an activity icon.
     *
     * @param string $type Activity type.
     */
    public static function activity_icon(
        $type
    ) {

        EZAU_Activity_Icon::render(
            $type
        );

    }

}