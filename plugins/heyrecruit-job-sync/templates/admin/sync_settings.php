<?php defined('ABSPATH') || exit; ?>
<?php
// Mit Plugin-Praefix: load_template() bindet die Datei in eine Funktion ein,
// Plugin Check kann das aber nicht sehen und behandelt die Variablen als global.
$heyrecruit_job_sync_status = $args['status'];
$heyrecruit_job_sync_last_run = $heyrecruit_job_sync_status['lastRun'];
$heyrecruit_job_sync_date_format = get_option('date_format') . ' ' . get_option('time_format');
?>
<div class="wrap">

    <h1><?php echo esc_html__('Job Sync', 'heyrecruit-job-sync'); ?></h1>

    <?php if (!empty($args['notice']['message'])): ?>
        <div class="notice notice-<?php echo esc_attr($args['notice']['type']); ?>">
            <p><?php echo esc_html($args['notice']['message']); ?></p>
        </div>
    <?php endif; ?>

    <h2><?php echo esc_html__('Status', 'heyrecruit-job-sync'); ?></h2>

    <?php if ($heyrecruit_job_sync_status['wpCronDisabled']): ?>
        <div class="notice notice-warning inline">
            <p><?php echo esc_html__('WP-Cron is switched off. Without a server cron pointing at wp-cron.php the synchronisation never runs.', 'heyrecruit-job-sync'); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($heyrecruit_job_sync_last_run['unreachable']): ?>
        <div class="notice notice-error inline">
            <p><?php echo esc_html__('The last run could not reach the Heyrecruit API. Nothing was taken offline.', 'heyrecruit-job-sync'); ?></p>
        </div>
    <?php endif; ?>

    <table class="widefat striped">
        <tbody>
        <tr>
            <th scope="row"><?php echo esc_html__('Last run', 'heyrecruit-job-sync'); ?></th>
            <td>
                <?php echo $heyrecruit_job_sync_status['hasRun']
                    ? esc_html(wp_date($heyrecruit_job_sync_date_format, $heyrecruit_job_sync_last_run['finishedAt']))
                    : esc_html__('never', 'heyrecruit-job-sync'); ?>
            </td>
        </tr>
        <?php if ($heyrecruit_job_sync_status['hasRun']): ?>
            <tr>
                <th scope="row"><?php echo esc_html__('Result', 'heyrecruit-job-sync'); ?></th>
                <td>
                    <?php echo esc_html(sprintf(
                    /* translators: 1: created, 2: updated, 3: taken offline, 4: failed */
                        __('%1$d created, %2$d updated, %3$d taken offline, %4$d failed', 'heyrecruit-job-sync'),
                        $heyrecruit_job_sync_last_run['created'],
                        $heyrecruit_job_sync_last_run['updated'],
                        $heyrecruit_job_sync_last_run['retired'],
                        $heyrecruit_job_sync_last_run['failed']
                    )); ?>
                </td>
            </tr>
        <?php endif; ?>
        <tr>
            <th scope="row"><?php echo esc_html__('Still pending', 'heyrecruit-job-sync'); ?></th>
            <td><?php echo esc_html((string)$heyrecruit_job_sync_status['pending']); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Next scheduled run', 'heyrecruit-job-sync'); ?></th>
            <td>
                <?php echo $heyrecruit_job_sync_status['nextRun'] > 0
                    ? esc_html(wp_date($heyrecruit_job_sync_date_format, $heyrecruit_job_sync_status['nextRun']))
                    : esc_html__('not scheduled', 'heyrecruit-job-sync'); ?>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Jobs in WordPress', 'heyrecruit-job-sync'); ?></th>
            <td>
                <?php echo esc_html(sprintf(
                /* translators: 1: published job pages, 2: job pages saved as draft */
                    __('%1$d published, %2$d draft', 'heyrecruit-job-sync'),
                    $heyrecruit_job_sync_status['postCounts']['publish'],
                    $heyrecruit_job_sync_status['postCounts']['draft']
                )); ?>
            </td>
        </tr>
        </tbody>
    </table>

    <h2><?php echo esc_html__('Recommended server cron', 'heyrecruit-job-sync'); ?></h2>
    <p>
        <?php echo esc_html__('WP-Cron only fires when someone opens the site. On a career page with little traffic the synchronisation runs irregularly - a real cron on the server does not.', 'heyrecruit-job-sync'); ?>
    </p>
    <p><code><?php echo esc_html($heyrecruit_job_sync_status['serverCronCommand']); ?></code></p>

    <form method="POST" action="<?php echo esc_url(admin_url('admin.php?page=' . $args['settingId'])); ?>">
        <?php wp_nonce_field($args['nonceAction'], $args['nonceName']); ?>
        <p class="submit">
            <button type="submit" name="hr_sync_action" value="preview" class="button">
                <?php echo esc_html__('Preview without writing', 'heyrecruit-job-sync'); ?>
            </button>
            <button type="submit" name="hr_sync_action" value="run" class="button button-primary">
                <?php echo esc_html__('Synchronise now', 'heyrecruit-job-sync'); ?>
            </button>
        </p>
    </form>

</div>
