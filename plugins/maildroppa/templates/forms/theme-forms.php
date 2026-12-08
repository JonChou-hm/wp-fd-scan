<?php
if (! defined('ABSPATH')) {
    exit;
}
?>
    <div class="maildroppa-forms-intro">
        <p><?php echo esc_html__('Simple forms that look like the rest of your site. Your theme styles them; fields, privacy text and thank-you message come from a Maildroppa inline form.', 'maildroppa'); ?></p>
        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-wordpress-form')); ?>">
            <?php echo esc_html__('Add theme-styled form', 'maildroppa'); ?>
        </a>
    </div>

    <div id="maildroppa-wordpress-forms-result" class="maildroppa-result" aria-live="polite"></div>

    <table class="wp-list-table widefat fixed striped maildroppa-theme-forms-table">
        <thead>
            <tr>
                <th scope="col" class="column-primary"><?php echo esc_html__('Name', 'maildroppa'); ?></th>
                <th scope="col" class="column-source"><?php echo esc_html__('Based on', 'maildroppa'); ?></th>
                <th scope="col" class="column-shortcode"><?php echo esc_html__('Shortcode', 'maildroppa'); ?></th>
                <th scope="col" class="column-updated"><?php echo esc_html__('Last updated', 'maildroppa'); ?></th>
            </tr>
        </thead>
        <tbody id="maildroppa-wordpress-forms-table-body">
            <tr>
                <td colspan="4"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td>
            </tr>
        </tbody>
    </table>
