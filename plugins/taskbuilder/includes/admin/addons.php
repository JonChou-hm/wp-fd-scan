<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $wppmfunction;
if ( ! function_exists( 'is_plugin_active' ) ) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$wppm_purchase_url = 'https://taskbuilder.net/pricing/';
$wppm_pro_addon_plugins = array(
    'calendar'          => 'taskbuilder-calendar/taskbuilder-calendar.php',
    'email_piping'      => 'taskbuilder-email-piping/wppm-email-piping.php',
    'custom_fields'     => 'taskbuilder-custom-field/taskbuildet-custom-field.php',
    'time_tracker'      => 'taskbuilder-timer/wppm-timer.php',
    'gantt_chart'       => 'taskbuilder-gantt-chart/wppm-gantt-chart.php',
    'duplicate_project' => 'taskbuilder_clone_project/wppm-clone-project.php',
    'reports'           => 'taskbuilder-reports/wppm-reports.php',
    'buddypress'        => 'taskbuilder-buddypress-integration/taskbuilder-buddypress-integration.php',
    'woocommerce'       => 'taskbuilder-woocommerce-integration/taskbuilder-woocommerce-integration.php',
    'due_date_reminder' => 'taskbuilder_due_date_reminder/wppm-due-date-reminder.php',
    'users_group'       => 'taskbuilder-usergroup/taskbuilder-usergrop.php',
    'recurrent_task'    => 'taskbuilder-recurrent-task/taskbuilder-recurrent-task.php',
    'overdue_notifier'  => 'taskbuilder_overdue_notifier/wppm-overdue-notifier.php',
    'google_calendar'   => 'taskbuilder-google-calendar-integration/taskbuilder-google-calendar-integration.php',
);
?>
<?php
$wppm_pf_total  = count( $wppm_pro_addon_plugins );
$wppm_pf_active = 0;
foreach ( $wppm_pro_addon_plugins as $wppm_pf_plugin ) {
    if ( is_plugin_active( $wppm_pf_plugin ) ) {
        $wppm_pf_active++;
    }
}
$wppm_pf_available = $wppm_pf_total - $wppm_pf_active;
?>
<div class="wppm_bootstrap wppm-pf-shell">
    <!-- <div class="row"> -->
        <div>
            <div class="wppm-pf-header">
                <div class="wppm-pf-header-text">
                    <h3 class="wppm-pf-title"><span class="wppm-pf-title-icon" aria-hidden="true"><span class="dashicons dashicons-admin-plugins"></span></span><?php esc_html_e('Addons','taskbuilder');?></h3>
                    <p class="wppm-pf-subtitle"><?php echo esc_html_e('Addons are available as shown below:','taskbuilder');?></p>
                </div>
                <div class="wppm-pf-header-actions">
                    <span class="wppm-pf-count"><strong><?php echo esc_html( $wppm_pf_active ); ?></strong> / <?php echo esc_html( $wppm_pf_total ); ?> <?php esc_html_e('Active','taskbuilder'); ?></span>
                    <a href="https://taskbuilder.net/support/" class="btn btn-info wppm-help-site-link"><span class="dashicons dashicons-sos"></span><?php esc_html_e('Need Help? Click Here!','taskbuilder');?></a>
                </div>
            </div>
            <?php if ( $wppm_pf_available > 0 ) { ?>
            <div class="wppm-pf-hero">
                <span class="wppm-pf-hero-icon" aria-hidden="true"><?php echo wppm_pro_badge_svg( 26 ); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?></span>
                <div class="wppm-pf-hero-text">
                    <strong><?php esc_html_e('Unlock every add-on with Taskbuilder Pro','taskbuilder'); ?></strong>
                    <span><?php esc_html_e('Calendar, Gantt chart, reports, time tracking, email piping and more in one plan.','taskbuilder'); ?></span>
                </div>
                <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pf-hero-btn"><?php esc_html_e('Upgrade to Pro','taskbuilder'); ?><span class="dashicons dashicons-arrow-right-alt"></span></a>
            </div>
            <?php } ?>
            <div class="wppm-pf-filters" role="group" aria-label="<?php esc_attr_e('Addons','taskbuilder'); ?>">
                <button type="button" class="wppm-pf-filter is-active" data-filter="all" aria-pressed="true"><?php esc_html_e('All','taskbuilder'); ?> <span><?php echo esc_html( $wppm_pf_total ); ?></span></button>
                <button type="button" class="wppm-pf-filter" data-filter="active" aria-pressed="false"><?php esc_html_e('Active','taskbuilder'); ?> <span><?php echo esc_html( $wppm_pf_active ); ?></span></button>
                <button type="button" class="wppm-pf-filter" data-filter="available" aria-pressed="false"><?php esc_html_e('Available','taskbuilder'); ?> <span><?php echo esc_html( $wppm_pf_available ); ?></span></button>
            </div>
            <div class="pricing-flex" data-filter="all">
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['calendar'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div class="pheader">
                        <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/calendar.svg'); ?>"><?php echo esc_html_e('Calendar','taskbuilder');?></h3>
                    </div>
                    <div class="pbody">
                        <div class="addon-container">
                            <i class="fas fa-arrow-right"></i>
                            <div class="addon-details">
                                <?php 
                                echo esc_html_e('Calendar can help to schedule tasks to gain control over your work.
                                The use of task calendar  is the main reason that keeps your day organized and supercharge your level of productivity.','taskbuilder');?>
                            </div>
                        </div>
                    </div>
                    <div class="pfooter">
                        <div class="purchase_addon">
                            <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                        </div>
                        <div>
                            <a href="https://taskbuilder.net/task-calendar/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['email_piping'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/email-piping.svg'); ?>"><?php echo esc_html_e('Email Piping','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                    <?php 
                                    echo esc_html_e('Email Piping can help to create task from incoming email.
                                    The use of Email Piping is to convert incoming emails directly into actionable tasks within your project management system.','taskbuilder');?>
                                </div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/email-piping/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['custom_fields'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cf.svg'); ?>"><?php echo esc_html_e('Custom Fields','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                    <?php echo esc_html_e('Custom Fields extension allows you to collect extra information for your tasks and projects. The Custom Fields extension is a very important tool for gathering accurate details on all your tasks and projects.','taskbuilder');?>
                                </div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/custom-fields/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['time_tracker'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/time-tracker.svg'); ?>"> <?php echo esc_html_e('Time Tracker','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                    <?php echo esc_html_e('Time Tracker add-on will help you to record and track the time spent on each individual task. We have designed this like a stop-watch for a task.','taskbuilder');?>
                                    </div>
                                </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/time-tracker/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['gantt_chart'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/gantt_chart.svg'); ?>"><?php echo esc_html_e('Gantt Chart','taskbuilder');?> </h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                    <?php echo esc_html_e('Gantt Chart add-on effectively time manage your tasks and visualize upcoming deadlines for any project. Projects planners also use Gantt charts to maintain a bird&rsquo;s eye view of projects.','taskbuilder');?>
                                </div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/gantt-chart/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['duplicate_project'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/clone_project.svg'); ?>"> <?php echo esc_html_e('Duplicate Project','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('Duplicate Project extention allows you to clone existing project and you will get same project with(tasks+checklists).','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/duplicate-project/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['reports'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/reports-icon.svg'); ?>"> <?php echo esc_html_e('Reports','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('Report extention allows you to create detailed project progress reports to view, print or download as a PDF or in CSV. Also, you can download report in csv format.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/report/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['buddypress'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/user_group.svg'); ?>"> <?php echo esc_html_e('Buddypress Integration','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('Buddypress extention allows you to create and manage projects in departments. This gives the group access to manage the project,tasks from frontend.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/buddypress/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['woocommerce'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/taskbuilder_wc.svg'); ?>"> <?php echo esc_html_e('WooCommerce Integration','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('WooCommerce extention allows you to automatically create task after order received. You can set task fields in setting. In task description you can set order details like product qty,price, total etc.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/woocommerce/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['due_date_reminder'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/due_date_reminder_icon.svg'); ?>"> <?php echo esc_html_e('Due Date Reminder','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('Due date reminder are super helpful for keeping your team on track to hit deadlines. Email notification will send to customer before due date of task.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/due-date-reminder/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['users_group'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/user_group.svg'); ?>"> <?php echo esc_html_e('Users Group','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('Using usergroup add-on you can assign group of users to project and those group assign to project can be assign to tasks of project. You can create groups of users to whom you can assign projects and tasks to just like individual user.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/usergroup/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['recurrent_task'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/recurrent_task.svg'); ?>"> <?php echo esc_html_e('Recurrent Task','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('Recurring tasks are automated task entries that repeat at defined intervals—daily, weekly, monthly. They eliminate the need to manually re-enter routine tasks, keeping workflows smooth and consistent.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/recurrent-task/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['google_calendar'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/google-calendar-sync.svg'); ?>" alt=""> <?php esc_html_e('Google Calendar','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php esc_html_e('Two-way sync with Google Calendar. Each team member connects their own Google account and sees their assigned tasks in a "Taskbuilder" calendar. New events, or events starting with #task, become tasks, and edits in Google update the task.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/google-calendar-integration/" target="__blank" type="button" class="btn btn-success"><?php esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $wppm_addon_locked = ! is_plugin_active( $wppm_pro_addon_plugins['overdue_notifier'] ); ?>
                <div class="pricing-widget<?php echo $wppm_addon_locked ? ' wppm-addon-locked' : ''; ?>">
                    <?php if ( ! $wppm_addon_locked ) : ?><span class="wppm-pf-active"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Active','taskbuilder'); ?></span><?php endif; ?>
                    <?php if ( $wppm_addon_locked ) : ?>
                    <a href="<?php echo esc_url( $wppm_purchase_url ); ?>" target="_blank" rel="noopener noreferrer" class="wppm-pro-badge-corner-lg" title="<?php esc_attr_e( 'This is a Pro feature. Click to upgrade.', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg( 20 ); ?></a>
                    <?php endif; ?>
                    <div>
                        <div class="pheader">
                            <h3 class="title"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/overdue.svg'); ?>"> <?php echo esc_html_e('Overdue Notifier','taskbuilder');?></h3>
                        </div>
                        <div class="pbody">
                            <div class="addon-container">
                                <i class="fas fa-arrow-right"></i>
                                <div class="addon-details">
                                <?php echo esc_html_e('Overdue Notifier is a feature that automatically sends email notifications when a task becomes overdue. This will helps keep team members or assigned users aware of their pending or overdue responsibilities.','taskbuilder');?></div>
                            </div>
                        </div>
                        <div class="pfooter">
                            <div class="purchase_addon">
                                <a href="https://taskbuilder.net/pricing/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('Purchase','taskbuilder');?></a>
                            </div>
                            <div>
                                <a href="https://taskbuilder.net/overdue-notifier/" target="__blank" type="button" class="btn btn-success"><?php echo esc_html_e('View Details','taskbuilder');?></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <!-- </div> -->
<script>
jQuery(function($){
    $('.wppm-pf-shell .wppm-pf-filter').on('click', function(){
        var f = $(this).data('filter');
        $(this).addClass('is-active').attr('aria-pressed', 'true')
            .siblings().removeClass('is-active').attr('aria-pressed', 'false');
        $('.wppm-pf-shell .pricing-flex').attr('data-filter', f);
    });
});
</script>
</div>