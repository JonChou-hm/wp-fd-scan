<?php
if (! defined('ABSPATH')) { exit; }
?>
<details class="maildroppa-box" id="maildroppa-standard-form">
    <summary><?php echo esc_html__('Create standard form', 'maildroppa'); ?></summary>
    <div class="maildroppa-box__body">
        <p><?php echo esc_html__('Creates an inactive form with your default topic and signup flow. Review and activate it in Maildroppa.', 'maildroppa'); ?></p>
        <form id="maildroppa-standard-form-create">
            <label for="maildroppa-standard-form-name"><?php echo esc_html__('Name', 'maildroppa'); ?></label>
            <input id="maildroppa-standard-form-name" name="name" type="text" maxlength="80" required />
            <button class="button" type="submit"><?php echo esc_html__('Create standard form', 'maildroppa'); ?></button>
        </form>
        <p data-standard-form-result role="status"></p>
        <a data-standard-form-link hidden target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Review form in Maildroppa', 'maildroppa'); ?></a>
    </div>
</details>
<details class="maildroppa-box" id="maildroppa-website-signups">
    <summary><?php echo esc_html__('Signups from this website', 'maildroppa'); ?></summary>
    <div class="maildroppa-box__body">
        <p><?php echo esc_html__('Register current forms to count future signups. Update sources after form changes. Earlier and unattributed signups are excluded.', 'maildroppa'); ?></p>
        <p><?php echo esc_html__('Copied embeds keep their source attribution.', 'maildroppa'); ?></p>
        <button class="button" type="button" data-signup-sources><?php echo esc_html__('Update signup sources', 'maildroppa'); ?></button>
        <label><?php echo esc_html__('Period', 'maildroppa'); ?>
            <select data-signup-days><option value="7"><?php echo esc_html__('Last 7 days', 'maildroppa'); ?></option><option value="30"><?php echo esc_html__('Last 30 days', 'maildroppa'); ?></option></select>
        </label>
        <button class="button" type="button" data-signup-refresh><?php echo esc_html__('Refresh', 'maildroppa'); ?></button>
        <p data-signup-status role="status"></p>
        <p data-signup-counts></p>
        <p class="description"><?php echo esc_html__('Confirmed signup attempts are not the same as new contacts.', 'maildroppa'); ?></p>
        <table class="widefat striped">
            <thead><tr><th><?php echo esc_html__('Date', 'maildroppa'); ?></th><th><?php echo esc_html__('Email', 'maildroppa'); ?></th><th><?php echo esc_html__('Source', 'maildroppa'); ?></th><th><?php echo esc_html__('Status', 'maildroppa'); ?></th></tr></thead>
            <tbody data-signup-rows></tbody>
        </table>
        <p><button class="button" type="button" data-signup-previous disabled><?php echo esc_html__('Previous', 'maildroppa'); ?></button> <button class="button" type="button" data-signup-next disabled><?php echo esc_html__('Next', 'maildroppa'); ?></button></p>
    </div>
</details>
