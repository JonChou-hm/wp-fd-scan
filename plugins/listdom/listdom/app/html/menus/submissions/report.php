<?php
// no direct access
defined('ABSPATH') || die();

/** @var WP_Post $report */
/** @var LSD_PTypes_Report $this */

// Reporter
$name = get_post_meta($report->ID, '_lsd_report_name', true);
$email = get_post_meta($report->ID, '_lsd_report_email', true);
$phone = get_post_meta($report->ID, '_lsd_report_phone', true);

// Report Status & Consent
$resolved = get_post_meta($report->ID, '_lsd_report_resolved', true);
$consent = get_post_meta($report->ID, '_lsd_report_consent_log', true);
$actions = $this->actions([], $report);
?>
<div class="lsd-metabox lsd-p-3">
    <table class="form-table">
        <tr>
            <th scope="row"><?php esc_html_e('Source', 'listdom'); ?></th>
            <td><?php echo esc_html($this->source($report->ID)); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Reported content', 'listdom'); ?></th>
            <td><?php $this->column('lsd_target', $report->ID); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Name', 'listdom'); ?></th>
            <td><?php echo esc_html($name); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Email', 'listdom'); ?></th>
            <td><?php echo esc_html($email); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Phone', 'listdom'); ?></th>
            <td><?php echo esc_html($phone); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Message', 'listdom'); ?></th>
            <td><?php echo nl2br(esc_html($report->post_content)); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Status', 'listdom'); ?></th>
            <td>
                <?php echo esc_html($resolved ? __('Resolved', 'listdom') : __('Open', 'listdom')); ?>
                <?php echo wp_kses_post(implode(' ', $actions)); ?>
            </td>
        </tr>
        <?php if (is_array($consent) && $consent): ?>
        <tr>
            <th scope="row"><?php esc_html_e('Privacy consent', 'listdom'); ?></th>
            <td><?php echo esc_html(LSD_Privacy::format_consent_export_value($consent)); ?></td>
        </tr>
        <?php endif; ?>
    </table>
</div>
