<?php
/**
 * Schedule custom post type registration and metabox handlers.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Schedule post type.
 */
class Schedule {

    /**
     * Bootstrap the post type.
     *
     * @return void
     */
    public static function init() {
        new self();
    }

    public function __construct() {

        add_action( 'init', [ $this, 'register_schedule_cpt' ] );

        add_action( 'add_meta_boxes', [ $this, 'register_metaboxes' ] );

        add_action( 'save_post_zozo_schedule', [ $this, 'save_schedule_meta' ] );

        add_filter('post_row_actions',[ $this, 'add_duplicate_schedule_link' ],10,2);

        add_action('admin_action_zozo_duplicate_schedule',[ $this, 'duplicate_schedule' ]);

        add_action('update_option_zozo_eventcalendar',[ $this, 'schedule_flush_rewrite_rules' ],10,3);
        
    }


    public function register_schedule_cpt() {

    $settings = get_option( 'zozo_eventcalendar', [] );

        $schedule_slug = ! empty( $settings['zozo_schedule_rewrite_slug'] )
            ? sanitize_title( $settings['zozo_schedule_rewrite_slug'] )
            : 'schedule';

        $labels = [
            'name'          => __( 'Schedules', 'zeventra' ),
            'singular_name' => __( 'Schedule', 'zeventra' ),
            'menu_name'     => __( 'Schedules', 'zeventra' ),
            'add_new_item'  => __( 'Add New Schedule', 'zeventra' ),
            'edit_item'     => __( 'Edit Schedule', 'zeventra' ),
        ];

        register_post_type( 'zozo_schedule', [
            'labels'        => $labels,
            'public'        => true,
            'show_ui'       => true,
            'rewrite' => [
                'slug'       => $schedule_slug,
                'with_front' => false,
            ],
            'show_in_menu'  => 'edit.php?post_type=zozo_event',
            'supports'      => [ 'title' ],
            'menu_icon'     => 'dashicons-calendar-alt',
        ] );
    }

    public function register_metaboxes() {

        add_meta_box(
            'zozo_schedule_builder',
            __( 'Schedule Builder', 'zeventra' ),
            [ $this, 'render_schedule_metabox' ],
            'zozo_schedule',
            'normal',
            'high'
        );
    }

    public function schedule_flush_rewrite_rules( $option, $old_value, $value ) {

        if ( 'zozo_eventcalendar' !== $option ) {
            return;
        }

        $old_value = is_array( $old_value ) ? $old_value : [];
        $value     = is_array( $value ) ? $value : [];

        $old_slug = ! empty( $old_value['zozo_schedule_rewrite_slug'] )
            ? sanitize_title( $old_value['zozo_schedule_rewrite_slug'] )
            : 'schedule';

        $new_slug = ! empty( $value['zozo_schedule_rewrite_slug'] )
            ? sanitize_title( $value['zozo_schedule_rewrite_slug'] )
            : 'schedule';

        if ( $old_slug !== $new_slug ) {
            flush_rewrite_rules( false );
        }
    }

    public function add_duplicate_schedule_link( $actions, $post ) {

        if ( 'zozo_schedule' !== $post->post_type ) {
            return $actions;
        }

        $url = wp_nonce_url(
            admin_url(
                'admin.php?action=zozo_duplicate_schedule&post=' . $post->ID
            ),
            'zozo_duplicate_schedule_' . $post->ID
        );

        $actions['zozo_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'zeventra' ) . '</a>';

        return $actions;
    }

    public function duplicate_schedule() {

        if ( ! isset( $_GET['post'] ) ) {
            wp_die( esc_html__( 'No schedule found.', 'zeventra' ) );
        }

        $post_id = absint( $_GET['post'] );

        if (
            ! isset( $_GET['_wpnonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash( $_GET['_wpnonce'] )
                ),
                'zozo_duplicate_schedule_' . $post_id
            )
        ) {
            wp_die( esc_html__( 'Invalid nonce.', 'zeventra' ) );
        }

        $post = get_post( $post_id );

        if ( ! $post ) {
            wp_die( esc_html__( 'Schedule not found.', 'zeventra' ) );
        }

        $new_post_id = wp_insert_post([
            'post_title'   => $post->post_title . ' Copy',
            'post_status'  => 'draft',
            'post_type'    => 'zozo_schedule',
            'post_content' => $post->post_content,
        ]);

        if ( is_wp_error( $new_post_id ) ) {
            wp_die( esc_html__( 'Schedule duplication failed.', 'zeventra' ) );
        }

        $meta = get_post_meta( $post_id );

        if ( ! empty( $meta ) ) {

            foreach ( $meta as $meta_key => $meta_values ) {

                foreach ( $meta_values as $meta_value ) {

                    add_post_meta(
                        $new_post_id,
                        $meta_key,
                        maybe_unserialize( $meta_value )
                    );
                }
            }
        }

        wp_safe_redirect(
            admin_url(
                'post.php?action=edit&post=' . $new_post_id
            )
        );

        exit;
    }

    public function render_schedule_metabox( $post ) {

        wp_nonce_field(
            'zozo_save_schedule_meta',
            'zozo_schedule_nonce'
        );

        $event_id = get_post_meta(
            $post->ID,
            '_zozo_schedule_event',
            true
        );

        $days = get_post_meta(
            $post->ID,
            '_zozo_schedule_days',
            true
        );

        if ( ! is_array( $days ) ) {
            $days = [];
        }

        $events = get_posts([
            'post_type'      => 'zozo_event',
            'posts_per_page' => -1,
        ]);

        $speakers = get_terms([
            'taxonomy'   => 'zozo_speaker',
            'hide_empty' => false,
        ]);

        ?>
        <?php
        $layout_type = get_post_meta(
            $post->ID,
            '_zozo_schedule_layout',
            true
        );

        if ( empty( $layout_type ) ) {
            $layout_type = 'tabs';
        }
        ?>

        <tr>

            <th>
                <?php esc_html_e( 'Schedule Layout', 'zeventra' ); ?>
            </th>

            <td>

                <select name="zozo_schedule_layout">

                    <option
                        value="tabs"
                        <?php selected( $layout_type, 'tabs' ); ?>
                    >
                        <?php esc_html_e( 'Tabs Layout', 'zeventra' ); ?>
                    </option>

                    <option
                        value="list"
                        <?php selected( $layout_type, 'list' ); ?>
                    >
                        <?php esc_html_e( 'List Layout', 'zeventra' ); ?>
                    </option>

                    <option
                        value="slider"
                        <?php selected( $layout_type, 'slider' ); ?>
                    >
                        <?php esc_html_e( 'Slider Layout', 'zeventra' ); ?>
                    </option>

                </select>

            </td>

        </tr>

        <table class="form-table">

            <tr>

                <th>
                    <?php esc_html_e( 'Select Event', 'zeventra' ); ?>
                </th>

                <td>

                    <select name="zozo_schedule_event">

                        <option value="">
                            <?php esc_html_e( 'Select Event', 'zeventra' ); ?>
                        </option>

                        <?php foreach ( $events as $event ) : ?>

                            <option
                                value="<?php echo esc_attr( $event->ID ); ?>"
                                <?php selected( $event_id, $event->ID ); ?>
                            >
                                <?php echo esc_html( $event->post_title ); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </td>

            </tr>

        </table>

        <hr>

        <div id="zozo-days-wrapper">

            <?php

            if ( ! empty( $days ) ) :

                foreach ( $days as $day_index => $day ) :

                    $day_title = $day['day_title'] ?? '';
                    $day_date  = $day['day_date'] ?? '';
                    $sessions  = $day['sessions'] ?? [];

                    ?>

                    <div class="zozo-day-box">

                        <div class="zozo-day-header">

                            <h3 class="zozo-day-title">
                                <?php echo ! empty( $day_title ) ? esc_html( $day_title ) : 'Day'; ?>
                            </h3>

                            <span class="zozo-day-toggle"></span>

                        </div>

                        <div class="zozo-day-content">

                            <div class="zozo-row">

                                <div class="zozo-col">

                                    <label>
                                        <?php esc_html_e( 'Day Title', 'zeventra' ); ?>
                                    </label>

                                    <input
                                        type="text"
                                        name="zozo_days[<?php echo esc_attr( $day_index ); ?>][day_title]"
                                        value="<?php echo esc_attr( $day_title ); ?>"
                                    >

                                </div>

                                <div class="zozo-col">

                                    <label>
                                        <?php esc_html_e( 'Day Date', 'zeventra' ); ?>
                                    </label>

                                    <input
                                        type="date"
                                        name="zozo_days[<?php echo esc_attr( $day_index ); ?>][day_date]"
                                        value="<?php echo esc_attr( $day_date ); ?>"
                                    >

                                </div>

                            </div>


                            <div class="zozo-sessions-wrapper">

                                <?php if ( ! empty( $sessions ) ) : ?>

                                    <?php foreach ( $sessions as $session_index => $session ) : ?>

                                        <?php
                                        $title           = $session['title'] ?? '';
                                        $start_time      = $session['start_time'] ?? '';
                                        $end_time        = $session['end_time'] ?? '';
                                        $location        = $session['location'] ?? '';
                                        $description     = $session['description'] ?? '';
                                        $session_speakers = $session['speakers'] ?? [];
                                        ?>

                                        <div class="zozo-session-box">

                                            <div class="zozo-session-header">

                                                <strong class="zozo-session-title">
                                                    <?php echo ! empty( $title ) ? esc_html( $title ) : 'Session'; ?>
                                                </strong>

                                                <span class="zozo-session-toggle"></span>

                                            </div>


                                            <div class="zozo-session-content">

                                                <div class="zozo-row">

                                                    <div class="zozo-col">

                                                        <label>
                                                            <?php esc_html_e( 'Session Title', 'zeventra' ); ?>
                                                        </label>

                                                        <input
                                                            type="text"
                                                            name="zozo_days[<?php echo esc_attr( $day_index ); ?>][sessions][<?php echo esc_attr( $session_index ); ?>][title]"
                                                            value="<?php echo esc_attr( $title ); ?>"
                                                        >

                                                    </div>

                                                </div>


                                                <div class="zozo-row">

                                                    <div class="zozo-col">

                                                        <label>
                                                            <?php esc_html_e( 'Start Time', 'zeventra' ); ?>
                                                        </label>

                                                        <input
                                                            type="time"
                                                            name="zozo_days[<?php echo esc_attr( $day_index ); ?>][sessions][<?php echo esc_attr( $session_index ); ?>][start_time]"
                                                            value="<?php echo esc_attr( $start_time ); ?>"
                                                        >

                                                    </div>


                                                    <div class="zozo-col">

                                                        <label>
                                                            <?php esc_html_e( 'End Time', 'zeventra' ); ?>
                                                        </label>

                                                        <input
                                                            type="time"
                                                            name="zozo_days[<?php echo esc_attr( $day_index ); ?>][sessions][<?php echo esc_attr( $session_index ); ?>][end_time]"
                                                            value="<?php echo esc_attr( $end_time ); ?>"
                                                        >

                                                    </div>

                                                </div>


                                                <div class="zozo-row">

                                                    <div class="zozo-col">

                                                        <label>
                                                            <?php esc_html_e( 'Speakers', 'zeventra' ); ?>
                                                        </label>

                                                        <select
                                                            class="zozo-speaker-select"
                                                            multiple
                                                            name="zozo_days[<?php echo esc_attr( $day_index ); ?>][sessions][<?php echo esc_attr( $session_index ); ?>][speakers][]"
                                                        >

                                                            <?php foreach ( $speakers as $speaker ) : ?>

                                                                <option
                                                                    value="<?php echo esc_attr( $speaker->term_id ); ?>"
                                                                    <?php selected(
                                                                        in_array(
                                                                            $speaker->term_id,
                                                                            $session_speakers,
                                                                            true
                                                                        )
                                                                    ); ?>
                                                                >
                                                                    <?php echo esc_html( $speaker->name ); ?>
                                                                </option>

                                                            <?php endforeach; ?>

                                                        </select>

                                                    </div>

                                                </div>


                                                <div class="zozo-row">

                                                    <div class="zozo-col">

                                                        <label>
                                                            <?php esc_html_e( 'Location', 'zeventra' ); ?>
                                                        </label>

                                                        <input
                                                            type="text"
                                                            name="zozo_days[<?php echo esc_attr( $day_index ); ?>][sessions][<?php echo esc_attr( $session_index ); ?>][location]"
                                                            value="<?php echo esc_attr( $location ); ?>"
                                                        >

                                                    </div>

                                                </div>


                                                <div class="zozo-row">

                                                    <div class="zozo-col">

                                                        <label>
                                                            <?php esc_html_e( 'Description', 'zeventra' ); ?>
                                                        </label>

                                                        <textarea
                                                            class="sche-description"
                                                            rows="5"
                                                            name="zozo_days[<?php echo esc_attr( $day_index ); ?>][sessions][<?php echo esc_attr( $session_index ); ?>][description]"
                                                        ><?php echo esc_textarea( $description ); ?></textarea>

                                                    </div>

                                                </div>


                                                <button
                                                    type="button"
                                                    class="button zozo-remove-session"
                                                >
                                                    <?php esc_html_e( 'Remove Session', 'zeventra' ); ?>
                                                </button>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </div>


                            <div class="zozo-day-actions">

                                <button
                                    type="button"
                                    class="button button-primary zozo-add-session"
                                >
                                    <?php esc_html_e( 'Add Session', 'zeventra' ); ?>
                                </button>

                                <button
                                    type="button"
                                    class="button zozo-remove-day"
                                >
                                    <?php esc_html_e( 'Remove Day', 'zeventra' ); ?>
                                </button>

                            </div>

                        </div>

                    </div>

                    <?php

                endforeach;

            endif;

            ?>

        </div>

        <button
            type="button"
            class="button button-primary"
            id="zozo-add-day"
        >
            Add Day
        </button>

        <?php
    }

    public function save_schedule_meta( $post_id ) {

        if (
            ! isset( $_POST['zozo_schedule_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash( $_POST['zozo_schedule_nonce'] )
                ),
                'zozo_save_schedule_meta'
            )
        ) {
            return;
        }

        if (
            defined( 'DOING_AUTOSAVE' ) &&
            DOING_AUTOSAVE
        ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        update_post_meta(
            $post_id,
            '_zozo_schedule_event',
            absint(
                wp_unslash(
                    $_POST['zozo_schedule_event'] ?? ''
                )
            )
        );

        update_post_meta(
            $post_id,
            '_zozo_schedule_layout',
            sanitize_text_field(
                wp_unslash(
                    $_POST['zozo_schedule_layout'] ?? 'tabs'
                )
            )
        );

        $clean_days = [];

        if ( isset( $_POST['zozo_days'] ) ) {

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array data sanitized below.
            $zozo_days = wp_unslash( $_POST['zozo_days'] );

            if ( is_array( $zozo_days ) ) {

                foreach ( $zozo_days as $day ) {

                    $clean_sessions = [];

                    if (
                        isset( $day['sessions'] ) &&
                        is_array( $day['sessions'] )
                    ) {

                        foreach ( $day['sessions'] as $session ) {

                            $clean_sessions[] = [

                                'title' => sanitize_text_field(
                                    $session['title'] ?? ''
                                ),

                                'start_time' => sanitize_text_field(
                                    $session['start_time'] ?? ''
                                ),

                                'end_time' => sanitize_text_field(
                                    $session['end_time'] ?? ''
                                ),

                                'location' => sanitize_text_field(
                                    $session['location'] ?? ''
                                ),

                                'description' => sanitize_textarea_field(
                                    $session['description'] ?? ''
                                ),

                                'speakers' => isset( $session['speakers'] )
                                    ? array_map(
                                        'absint',
                                        (array) $session['speakers']
                                    )
                                    : [],
                            ];
                        }
                    }

                    $clean_days[] = [

                        'day_title' => sanitize_text_field(
                            $day['day_title'] ?? ''
                        ),

                        'day_date' => sanitize_text_field(
                            $day['day_date'] ?? ''
                        ),

                        'sessions' => $clean_sessions,
                    ];
                }
            }
        }

        update_post_meta(
            $post_id,
            '_zozo_schedule_days',
            $clean_days
        );
    }
}

Schedule::init();
