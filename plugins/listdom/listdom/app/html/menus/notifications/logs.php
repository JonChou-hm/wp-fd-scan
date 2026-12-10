<?php
// no direct access
defined('ABSPATH') || die();

/** @var LSD_Notifications_Logs $this */
$hooks = LSD_Notifications::get_notification_hooks();
$format = get_option('date_format') . ' ' . get_option('time_format');
$labels = ['to' => esc_html__('To', 'listdom'), 'cc' => esc_html__('CC', 'listdom'), 'bcc' => esc_html__('BCC', 'listdom')];
?>
<div id="lsd-ptype-header" class="wrap about-wrap lsd-wrap wui">
    <?php LSD_Menus::header(esc_html__('Notifications', 'listdom'), admin_url('edit.php?post_type=' . LSD_Base::PTYPE_NOTIFICATION), LSD_Notifications_Logs::tabs(true)); ?>
</div>

<div class="wrap lsd-wrap wui lsd-mx-0 lsd-notification-logs">
    <div class="lsd-admin-main-wrapper">
        <div class="lsd-admin-wrapper lsd-admin-box-white lsd-admin-sections">
            <div class="lsd-admin-section-heading">
                <h2 class="lsd-admin-title lsd-my-0"><?php esc_html_e('Logs', 'listdom'); ?></h2>
                <p class="lsd-admin-description lsd-my-0"><?php esc_html_e('Send history for email notifications. Sent means the mail transport accepted the send request; inbox delivery is not tracked.', 'listdom'); ?></p>
            </div>
            <div class="lsd-notification-logs-table">
                <table class="lsd-admin-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('Timestamp', 'listdom'); ?></th>
                            <th scope="col"><?php esc_html_e('Notification / Event', 'listdom'); ?></th>
                            <th scope="col"><?php esc_html_e('Recipient', 'listdom'); ?></th>
                            <th scope="col"><?php esc_html_e('Outcome', 'listdom'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$logs): ?>
                            <tr>
                                <td colspan="4"><?php esc_html_e('No notification sends recorded yet. New send attempts will appear here.', 'listdom'); ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><time datetime="<?php echo esc_attr(str_replace(' ', 'T', $log->created_at) . 'Z'); ?>"><?php echo esc_html(get_date_from_gmt($log->created_at, $format)); ?></time></td>
                                    <td>
                                        <strong><?php echo esc_html($log->subject); ?></strong>
                                        <?php if ($log->event !== ''): ?>
                                            <div><?php echo esc_html($hooks[$log->event] ?? $log->event); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php $recipients = json_decode($log->recipients, true); ?>
                                        <?php foreach ($labels as $type => $label): ?>
                                            <?php if (!empty($recipients[$type])): ?>
                                                <div><strong><?php echo esc_html($label); ?>:</strong> <?php echo esc_html(implode(', ', $recipients[$type])); ?></div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </td>
                                    <td><?php echo $log->outcome === 'sent' ? esc_html__('Sent', 'listdom') : esc_html__('Failed', 'listdom'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1): ?>
                <nav class="tablenav" aria-label="<?php esc_attr_e('Notification logs pagination', 'listdom'); ?>">
                    <div class="tablenav-pages">
                        <?php echo wp_kses_post(paginate_links([
                            'base' => add_query_arg('paged', '%#%', admin_url('admin.php?page=' . LSD_Notifications_Logs::SLUG)),
                            'format' => '',
                            'current' => $page,
                            'total' => $pages,
                            'prev_text' => esc_html__('Previous', 'listdom'),
                            'next_text' => esc_html__('Next', 'listdom'),
                        ])); ?>
                    </div>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</div>
