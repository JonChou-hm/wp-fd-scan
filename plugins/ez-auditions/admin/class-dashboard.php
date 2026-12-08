<?php
/**
 * Dashboard controller.
 *
 * @package EZ_Auditions
 */

if ( ! defined( 'ABSPATH' ) ) {

    exit;

}

class EZAU_Dashboard {
    
    /**
     * Constructor.
     */
    public function __construct() {

    }
    
    /**
     * Render the Dashboard.
     */
    public function render() {
        
        ?>

        <div class="wrap">

            <h1>Dashboard</h1>

            <div class="eza-dashboard">

                <?php

                $this->render_dashboard_summary();

                ?>

                <div class="eza-dashboard-layout">

                    <div class="eza-dashboard-main">

                        <?php

                        $this->render_dashboard_activity();

                        ?>

                        <div class="eza-dashboard-spacer"></div>

                        <?php

                        $this->render_recent_activity();

                        ?>

                    </div>

                    <div class="eza-dashboard-sidebar">

                        <?php

                        $this->render_dashboard_workflow();

                        ?>

                    </div>

                </div>

            </div>

        </div>

        <?php

    }
    
    /**
     * Render the dashboard overview.
     */
    public function render_dashboard_summary() {

        $events =
            EZAU_Event::get_all();

        $event_count =
            count(
                $events
            );

        $ready = 0;

        $attention = 0;

        foreach (
            $events as $event
        ) {

            $health =
                EZAU_Event_Health::get(
                    $event
                );

            if (
                $health['ready']
            ) {

                $ready++;

            } else {

                $attention++;

            }

        }

        $reservations =
            EZAU_Reservation::count_active();

        ?>

        <div class="eza-dashboard-metrics">

            <?php

            EZAU_UI::metric_card(

                array(

                    'label' => 'Total Events',

                    'value' => $event_count,

                    'url' => admin_url(
                        'admin.php?page=eza-events'
                    ),

                )

            );

            EZAU_UI::metric_card(

                array(

                    'label' => 'Events Ready',

                    'value' => $ready,

                    'color' => 'success',
                    
                    'url' => admin_url(
                        'admin.php?page=eza-events'
                    ),

                )

            );

            EZAU_UI::metric_card(

                array(

                    'label' => 'Events Needing Attention',

                    'value' => $attention,

                    'color' => 'warning',
                    
                    'url' => admin_url(
                        'admin.php?page=eza-events'
                    ),

                )

            );

            EZAU_UI::metric_card(

                array(

                    'label' => 'Reservations',

                    'value' => $reservations,

                )

            );

            ?>

        </div>

        <?php

    }
    
    /**
     * Render events needing attention.
     */
    public function render_dashboard_activity() {

        $events =
            EZAU_Event::get_all();

        if ( empty( $events ) ) {

            EZAU_UI::summary_card(

                array(

                    'status' => 'info',

                    'heading' => 'No Events Yet',

                    'description' =>
                        'Create an audition event to get started.',

                    'actions' => array(

                        array(

                            'label' => 'Create Event',

                            'url' => admin_url(
                                'admin.php?page=eza-setup-assistant'
                            ),

                        ),

                    ),

                )

            );

            return;

        }

        ?>

        <h2>

            Events Needing Attention

        </h2>

        <?php

        $found = false;

        foreach (
            $events as $event
        ) {

            $health =
                EZAU_Event_Health::get(
                    $event
                );

            if (
                $health['ready']
            ) {

                continue;

            }

            $found = true;

            $issue =
                $health['primary_issue'];

            EZAU_UI::summary_card(

                array(

                    'status' => 'warning',

                    'heading' => $event->title,

                    'description' => $issue['message'],

                    'actions' => array(

                        array(

                            'label' => 'Manage Event',

                            'url' => admin_url(

                                'admin.php?page=eza-events'
                                . '&action=edit'
                                . '&id=' . $event->id

                            ),

                        ),

                    ),

                )

            );

            echo '<br>';

        }

        if ( ! $found ) {

            EZAU_UI::summary_card(

                array(

                    'status' => 'success',

                    'heading' => 'All Events Ready',

                    'description' =>
                        'All events are healthy and ready for reservations.',

                )

            );

        }

    }
    
    /**
     * Render recent activity.
     */
    public function render_recent_activity() {

        $activities =
            EZAU_Activity::recent( 25 );

        ?>

        <div class="eza-dashboard-activity">

            <h2>

                Recent Activity

            </h2>

            <table class="widefat">

                <thead>

                    <tr>

                        <th style="width:100px;">

                            Date / Time

                        </th>

                        <th style="width:120px;">

                            Source

                        </th>

                        <th style="width:160px;">

                            Event

                        </th>

                        <th>

                            Activity

                        </th>

                    </tr>

                </thead>

            </table>

            <div class="eza-dashboard-scroll">

                <table class="widefat striped">

                    <tbody>

                    <?php

                    if ( empty( $activities ) ) {

                        ?>

                        <tr>

                            <td colspan="4">

                                No activity has been recorded yet.

                            </td>

                        </tr>

                        <?php

                    } else {

                        foreach ( $activities as $activity ) {

                            $user =
                                get_userdata(
                                    $activity->user_id
                                );

                            $user_name =
                                $user
                                    ? $user->display_name
                                    : 'Website Visitor';

                            $event = null;

                            if ( $activity->event_id ) {

                                $event =
                                    EZAU_Event::get(
                                        $activity->event_id
                                    );

                            }

                            ?>

                            <tr>

                                <td
                                    style="
                                        width:100px;
                                        white-space:nowrap;
                                    "
                                >

                                    <?php

                                    echo esc_html(
                                        mysql2date(
                                            'M j, g:i A',
                                            $activity->activity_time
                                        )
                                    );

                                    ?>

                                </td>

                                <td
                                    style="
                                        width:120px;
                                        white-space:nowrap;
                                    "
                                >

                                    <?php

                                    echo esc_html(
                                        $user_name
                                    );

                                    ?>

                                </td>

                                <td
                                    style="
                                        width:160px;
                                        white-space:nowrap;
                                    "
                                >

                                    <?php

                                    if ( $event ) {

                                        ?>

                                        <a
                                            href="<?php

                                                echo esc_url(

                                                    admin_url(

                                                        'admin.php?page=eza-events'
                                                        . '&action=edit'
                                                        . '&id=' . $event->id

                                                    )

                                                );

                                            ?>"
                                        >

                                            <?php

                                            echo esc_html(
                                                $event->title
                                            );

                                            ?>

                                        </a>

                                        <?php

                                    } elseif ( ! empty( $activity->event_name ) ) {

                                        echo esc_html(
                                            $activity->event_name
                                        );

                                    } else {

                                        echo '&mdash;';

                                    }

                                    ?>

                                </td>

                                <td>

                                    <?php

                                    EZAU_UI::activity_icon(
                                        $activity->activity_type
                                    );

                                    echo esc_html(
                                        $activity->description
                                    );

                                    ?>

                                </td>

                            </tr>

                            <?php

                        }

                    }

                    ?>

                    </tbody>

                </table>

            </div>

        </div>

        <?php

    }
    
    /**
     * Render quick actions.
     */
    public function render_dashboard_workflow() {

        ?>

        <h2>

            Quick Actions

        </h2>

        <div class="eza-dashboard-actions">
            
            <a
                href="<?php
                    echo esc_url(
                        admin_url(
                            'admin.php?page=eza-setup-assistant'
                        )
                    );
                ?>"
                class="button button-primary eza-dashboard-action"
            >

                Setup Assistant

            </a>

            <a
                href="<?php
                    echo esc_url(
                        admin_url(
                            'admin.php?page=eza-event-new'
                        )
                    );
                ?>"
                class="button eza-dashboard-action"
            >

                New Event

            </a>

            <a
                href="<?php
                    echo esc_url(
                        admin_url(
                            'admin.php?page=eza-events'
                        )
                    );
                ?>"
                class="button eza-dashboard-action"
            >

                Manage Events

            </a>
            
            <a
                href="<?php
                    echo esc_url(
                        admin_url(
                            'admin.php?page=eza-settings'
                        )
                    );
                ?>"
                class="button eza-dashboard-action"
            >

                Settings

            </a>

        </div>

        <?php

    }

}