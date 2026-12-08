<?php

if (!defined('ABSPATH')) {
    exit;
}

function clatree_render_logs_tab() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $log = get_option(CLATREE_OPT_EVENT_LOG, []);
    ?>
    <div class="clatree-diagnostics">
        <h2><?php esc_html_e('Diagnostic info', 'clatree-connector'); ?></h2>
        <textarea id="clatree-diagnostic-info" class="large-text code" rows="10" readonly><?php
            echo esc_textarea(clatree_get_diagnostic_info());
        ?></textarea>
        <p>
            <button type="button" class="button"
                    data-clatree-copy="clatree-diagnostic-info"
                    data-clatree-feedback="clatree-diagnostic-copy-feedback">
                <?php esc_html_e('Copy to clipboard', 'clatree-connector'); ?>
            </button>
            <span id="clatree-diagnostic-copy-feedback" class="clatree-copy-feedback"></span>
        </p>
    </div>

    <div class="clatree-events">
        <h2><?php esc_html_e('Recent activity', 'clatree-connector'); ?></h2>
        <p class="description">
            <?php
            printf(
                /* translators: %d: how many events are kept */
                esc_html__('The last %d events recorded on this site.', 'clatree-connector'),
                (int) CLATREE_MAX_LOG_ENTRIES
            );
            ?>
        </p>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Time', 'clatree-connector'); ?></th>
                    <th><?php esc_html_e('Severity', 'clatree-connector'); ?></th>
                    <th><?php esc_html_e('Event', 'clatree-connector'); ?></th>
                    <th><?php esc_html_e('Details', 'clatree-connector'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($log)) : ?>
                    <tr>
                        <td colspan="4"><?php esc_html_e('Nothing recorded yet.', 'clatree-connector'); ?></td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($log as $entry) : ?>
                        <tr>
                            <td><?php echo esc_html($entry['timestamp']); ?></td>
                            <td><?php echo esc_html(isset($entry['severity']) ? $entry['severity'] : 'info'); ?></td>
                            <td><?php echo esc_html($entry['type']); ?></td>
                            <td><code><?php echo esc_html(wp_json_encode($entry['details'])); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (!empty($log)) : ?>
            <textarea id="clatree-event-log" class="clatree-log-offscreen" readonly aria-hidden="true" tabindex="-1"><?php
                echo esc_textarea(clatree_event_log_as_text($log));
            ?></textarea>

            <p>
                <button type="button" class="button"
                        data-clatree-copy="clatree-event-log"
                        data-clatree-feedback="clatree-log-copy-feedback">
                    <?php esc_html_e('Copy to clipboard', 'clatree-connector'); ?>
                </button>
                <span id="clatree-log-copy-feedback" class="clatree-copy-feedback"></span>
            </p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                  onsubmit="return confirm('<?php echo esc_js(__('Clear the activity recorded on this site? Nothing already sent to Clatree is affected.', 'clatree-connector')); ?>');">
                <?php wp_nonce_field('clatree_clear_logs'); ?>
                <input type="hidden" name="action" value="clatree_clear_logs">
                <?php submit_button(__('Clear activity', 'clatree-connector'), 'delete', 'submit', false); ?>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

function clatree_event_log_as_text(array $log) {
    $lines = ['Clatree activity', '-----------------------------------'];

    foreach ($log as $entry) {
        $lines[] = sprintf(
            '%s  %s  %s  %s',
            $entry['timestamp'],
            isset($entry['severity']) ? $entry['severity'] : 'info',
            $entry['type'],
            wp_json_encode($entry['details'])
        );
    }

    return implode("\n", $lines);
}
