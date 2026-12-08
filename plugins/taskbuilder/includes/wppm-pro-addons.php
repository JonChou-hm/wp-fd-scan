<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Single source of truth for every pro add-on: which plugin file activates
 * it, where its extension point normally lives, and the copy used to
 * advertise it when it isn't installed yet.
 */
if ( ! function_exists( 'wppm_get_pro_addons' ) ) {
    function wppm_get_pro_addons() {
        return array(
            'calendar' => array(
                'label'       => __( 'Calendar', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-calendar/taskbuilder-calendar.php',
                'icon'        => 'calendar.svg',
                'placement'   => 'menu',
                'details_url' => 'https://taskbuilder.net/task-calendar/',
                'description' => __( 'Calendar can help to schedule tasks to gain control over your work and keep your day organized.', 'taskbuilder' ),
            ),
            'google_calendar' => array(
                'label'       => __( 'Google Calendar', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-google-calendar-integration/taskbuilder-google-calendar-integration.php',
                'icon'        => 'google-calendar-sync.svg',
                'placement'   => 'menu',
                'details_url' => 'https://taskbuilder.net/google-calendar-integration/',
                'description' => __( 'Google Calendar Integration syncs tasks both ways: assigned tasks appear in each team member\'s own Google Calendar, and new events can become tasks.', 'taskbuilder' ),
            ),
            'email_piping' => array(
                'label'       => __( 'Email Piping', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-email-piping/wppm-email-piping.php',
                'icon'        => 'email-piping.svg',
                'placement'   => 'settings',
                'details_url' => 'https://taskbuilder.net/email-piping/',
                'description' => __( 'Email Piping converts incoming emails directly into actionable tasks within your project management system.', 'taskbuilder' ),
            ),
            'custom_fields' => array(
                'label'       => __( 'Custom Fields', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-custom-field/taskbuildet-custom-field.php',
                'icon'        => 'cf.svg',
                'placement'   => 'menu',
                'details_url' => 'https://taskbuilder.net/custom-fields/',
                'description' => __( 'Custom Fields lets you collect extra information for your tasks and projects beyond the built-in fields.', 'taskbuilder' ),
            ),
            'time_tracker' => array(
                'label'       => __( 'Time Tracker', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-timer/wppm-timer.php',
                'icon'        => 'time-tracker.svg',
                'placement'   => 'none',
                'details_url' => 'https://taskbuilder.net/time-tracker/',
                'description' => __( 'Time Tracker records and tracks the time spent on each individual task, like a stop-watch for a task.', 'taskbuilder' ),
            ),
            'gantt_chart' => array(
                'label'       => __( 'Gantt Chart', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-gantt-chart/wppm-gantt-chart.php',
                'icon'        => 'gantt_chart.svg',
                // Advertised as a locked "Gantt" view tab / view-switch button (wppm_task_view_locked()),
                // not as a toolbar button any more.
                'placement'   => 'view',
                'details_url' => 'https://taskbuilder.net/gantt-chart/',
                'description' => __( 'Gantt Chart helps you visualize upcoming deadlines and keep a bird\'s-eye view of the whole project.', 'taskbuilder' ),
            ),
            'duplicate_project' => array(
                'label'       => __( 'Duplicate Project', 'taskbuilder' ),
                'plugin'      => 'taskbuilder_clone_project/wppm-clone-project.php',
                'icon'        => 'clone_project.svg',
                'placement'   => 'toolbar',
                'details_url' => 'https://taskbuilder.net/duplicate-project/',
                'description' => __( 'Duplicate Project lets you clone an existing project with its tasks and checklists in one click.', 'taskbuilder' ),
            ),
            'reports' => array(
                'label'       => __( 'Reports', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-reports/wppm-reports.php',
                'icon'        => 'reports-icon.svg',
                'placement'   => 'menu',
                'details_url' => 'https://taskbuilder.net/report/',
                'description' => __( 'Reports lets you create detailed project progress reports to view, print, or download as PDF/CSV.', 'taskbuilder' ),
            ),
            'buddypress' => array(
                'label'       => __( 'Buddypress Integration', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-buddypress-integration/taskbuilder-buddypress-integration.php',
                'icon'        => 'user_group.svg',
                'placement'   => 'settings',
                'details_url' => 'https://taskbuilder.net/buddypress/',
                'description' => __( 'Buddypress Integration lets you manage projects by department, giving groups frontend access to their tasks.', 'taskbuilder' ),
            ),
            'woocommerce' => array(
                'label'       => __( 'WooCommerce Integration', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-woocommerce-integration/taskbuilder-woocommerce-integration.php',
                'icon'        => 'taskbuilder_wc.svg',
                'placement'   => 'settings',
                'details_url' => 'https://taskbuilder.net/woocommerce/',
                'description' => __( 'WooCommerce Integration automatically creates a task with order details after an order is received.', 'taskbuilder' ),
            ),
            'due_date_reminder' => array(
                'label'       => __( 'Due Date Reminder', 'taskbuilder' ),
                'plugin'      => 'taskbuilder_due_date_reminder/wppm-due-date-reminder.php',
                'icon'        => 'due_date_reminder_icon.svg',
                'placement'   => 'settings',
                'details_url' => 'https://taskbuilder.net/due-date-reminder/',
                'description' => __( 'Due Date Reminder emails your team before a task\'s due date so deadlines never slip.', 'taskbuilder' ),
            ),
            'users_group' => array(
                'label'       => __( 'Users Group', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-usergroup/taskbuilder-usergrop.php',
                'icon'        => 'user_group.svg',
                'placement'   => 'menu',
                'details_url' => 'https://taskbuilder.net/usergroup/',
                'description' => __( 'Users Group lets you assign groups of users to a project and its tasks, just like individual users.', 'taskbuilder' ),
            ),
            'recurrent_task' => array(
                'label'       => __( 'Recurrent Task', 'taskbuilder' ),
                'plugin'      => 'taskbuilder-recurrent-task/taskbuilder-recurrent-task.php',
                'icon'        => 'recurrent_task.svg',
                'placement'   => 'settings',
                'details_url' => 'https://taskbuilder.net/recurrent-task/',
                'description' => __( 'Recurrent Task automates repeating tasks on daily, weekly, or monthly intervals so nothing is re-entered by hand.', 'taskbuilder' ),
            ),
            'overdue_notifier' => array(
                'label'       => __( 'Overdue Notifier', 'taskbuilder' ),
                'plugin'      => 'taskbuilder_overdue_notifier/wppm-overdue-notifier.php',
                'icon'        => 'overdue.svg',
                'placement'   => 'settings',
                'details_url' => 'https://taskbuilder.net/overdue-notifier/',
                'description' => __( 'Overdue Notifier automatically emails assigned users the moment a task becomes overdue.', 'taskbuilder' ),
            ),
        );
    }
}

if ( ! function_exists( 'wppm_is_pro_addon_active' ) ) {
    function wppm_is_pro_addon_active( $addon_key ) {
        $addons = wppm_get_pro_addons();
        if ( empty( $addons[ $addon_key ]['plugin'] ) ) {
            return true;
        }
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active( $addons[ $addon_key ]['plugin'] );
    }
}

if ( ! function_exists( 'wppm_pro_upgrade_url' ) ) {
    function wppm_pro_upgrade_url() {
        return 'https://taskbuilder.net/pricing/';
    }
}

/**
 * Small gold "Pro" crown icon used in place of a text badge, wherever a
 * locked pro addon is advertised (sidebar menu, settings pills, toolbar
 * buttons, teaser pages). Kept as raw markup so PHP and JS-built strings
 * can share the exact same icon.
 */
if ( ! function_exists( 'wppm_pro_badge_svg' ) ) {
    function wppm_pro_badge_svg( $size = 14 ) {
        $size = (int) $size;
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M3.72019 5.88024L7.50019 8.40025L11.2676 3.12625C11.3508 3.00958 11.4608 2.91448 11.5882 2.84887C11.7156 2.78325 11.8569 2.74902 12.0002 2.74902C12.1435 2.74902 12.2848 2.78325 12.4122 2.84887C12.5396 2.91448 12.6495 3.00958 12.7328 3.12625L16.5002 8.40025L20.2802 5.88024C20.4232 5.78507 20.5906 5.73283 20.7624 5.72971C20.9342 5.72658 21.1033 5.77271 21.2497 5.86262C21.3961 5.95254 21.5137 6.08249 21.5887 6.23713C21.6636 6.39176 21.6927 6.56461 21.6725 6.73525L20.1938 19.3055C20.168 19.5245 20.0628 19.7263 19.898 19.8728C19.7333 20.0193 19.5205 20.1002 19.3001 20.1002H4.70029C4.47985 20.1002 4.26709 20.0193 4.10236 19.8728C3.93762 19.7263 3.83238 19.5245 3.80659 19.3055L2.32789 6.73435C2.30791 6.56378 2.33715 6.39106 2.41215 6.23657C2.48715 6.08208 2.60479 5.95228 2.75117 5.86248C2.89755 5.77268 3.06657 5.72664 3.23828 5.72979C3.40998 5.73293 3.5772 5.78514 3.72019 5.88024ZM12.0002 14.7002C12.4776 14.7002 12.9354 14.5106 13.273 14.173C13.6105 13.8355 13.8002 13.3776 13.8002 12.9002C13.8002 12.4229 13.6105 11.965 13.273 11.6275C12.9354 11.2899 12.4776 11.1002 12.0002 11.1002C11.5228 11.1002 11.065 11.2899 10.7274 11.6275C10.3898 11.965 10.2002 12.4229 10.2002 12.9002C10.2002 13.3776 10.3898 13.8355 10.7274 14.173C11.065 14.5106 11.5228 14.7002 12.0002 14.7002Z" fill="#F6B51E"></path></svg>';
    }
}

/**
 * Pro addons that still need advertising for a given placement
 * ('menu', 'settings', 'toolbar'), keyed the same as wppm_get_pro_addons().
 */
/**
 * Small inline padlock icon, used wherever a locked pro addon needs a lock
 * glyph. Kept as an SVG (rather than a Font Awesome class) because this
 * plugin never enqueues Font Awesome itself - on pages where no other
 * active plugin happens to load it, the "fa-lock" class rendered no glyph
 * at all, leaving only the CSS-drawn circle behind it.
 */
if ( ! function_exists( 'wppm_pro_lock_svg' ) ) {
    function wppm_pro_lock_svg( $size = 14, $color = '#ffffff' ) {
        $size  = (int) $size;
        $color = esc_attr( $color );
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M12 1a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-1V6a5 5 0 0 0-5-5Zm3 8V6a3 3 0 1 0-6 0v3h6Z" fill="' . $color . '"></path></svg>';
    }
}

if ( ! function_exists( 'wppm_get_locked_pro_addons_by_placement' ) ) {
    function wppm_get_locked_pro_addons_by_placement( $placement ) {
        $locked = array();
        foreach ( wppm_get_pro_addons() as $key => $addon ) {
            if ( $addon['placement'] === $placement && ! wppm_is_pro_addon_active( $key ) ) {
                $locked[ $key ] = $addon;
            }
        }
        return $locked;
    }
}

/**
 * Task views provided by Pro add-ons ("gantt" -> Gantt Chart add-on, "calendar" -> Calendar add-on).
 * Each add-on switches its view on with a filter (wppm_task_gantt_view_enabled / wppm_task_calendar_view_enabled);
 * core never shows the view without it.
 */
if ( ! function_exists( 'wppm_task_pro_views' ) ) {
    function wppm_task_pro_views() {
        return array(
            'gantt'    => array( 'addon' => 'gantt_chart', 'filter' => 'wppm_task_gantt_view_enabled', 'icon' => 'dashicons-chart-bar', 'label' => __( 'Gantt', 'taskbuilder' ) ),
            'calendar' => array( 'addon' => 'calendar', 'filter' => 'wppm_task_calendar_view_enabled', 'icon' => 'dashicons-calendar-alt', 'label' => __( 'Calendar', 'taskbuilder' ) ),
        );
    }
}

if ( ! function_exists( 'wppm_task_view_enabled' ) ) {
    function wppm_task_view_enabled( $view ) {
        $views = wppm_task_pro_views();
        return isset( $views[ $view ] ) && (bool) apply_filters( $views[ $view ]['filter'], false );
    }
}

/**
 * True for a page (or an AJAX request made from a page) inside wp-admin. Locked Pro items are only
 * advertised there, never on frontend / BuddyPress pages.
 */
if ( ! function_exists( 'wppm_is_admin_screen_request' ) ) {
    function wppm_is_admin_screen_request() {
        if ( wp_doing_ajax() ) {
            $referer = (string) wp_get_raw_referer();
            return $referer !== '' && strpos( $referer, admin_url() ) === 0;
        }
        return is_admin();
    }
}

/**
 * Show a view as a locked "Pro" item: its add-on is not active, the viewer can buy it (site admin)
 * and the page is in wp-admin. Everyone else simply doesn't see the view.
 */
if ( ! function_exists( 'wppm_task_view_locked' ) ) {
    function wppm_task_view_locked( $view ) {
        $views = wppm_task_pro_views();
        if ( ! isset( $views[ $view ] ) || wppm_task_view_enabled( $view ) ) {
            return false;
        }
        $locked = current_user_can( 'manage_options' ) && wppm_is_admin_screen_request();
        return (bool) apply_filters( 'wppm_task_view_locked', $locked, $view );
    }
}

/**
 * Locked view link (tab or view-switch button) that opens the upgrade page in a new tab.
 * $class: the tab / button class of the place it is printed in (e.g. "wppm-op-tab").
 */
if ( ! function_exists( 'wppm_locked_task_view_html' ) ) {
    function wppm_locked_task_view_html( $view, $class ) {
        $views = wppm_task_pro_views();
        if ( ! isset( $views[ $view ] ) ) {
            return '';
        }
        $v = $views[ $view ];
        /* translators: %s: view name, e.g. Gantt */
        $title = sprintf( __( '%s is a Pro feature. Click to upgrade.', 'taskbuilder' ), $v['label'] );
        return '<a class="' . esc_attr( $class ) . ' wppm-view-locked" href="' . esc_url( wppm_pro_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $title ) . '">'
            . '<span class="dashicons ' . esc_attr( $v['icon'] ) . '" aria-hidden="true"></span>' . esc_html( $v['label'] )
            . '<span class="wppm-view-pro-badge" aria-hidden="true">' . wppm_pro_badge_svg( 12 ) . '</span></a>';
    }
}
