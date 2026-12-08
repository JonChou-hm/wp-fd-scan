<?php
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

$currentUser = wp_get_current_user();
$supportName = $currentUser->display_name !== '' ? $currentUser->display_name : $currentUser->user_login;
?>
<div class="wrap maildroppa-admin-wrap" data-maildroppa-page="help">
    <h1 class="wp-heading-inline"><?php echo esc_html__('Help', 'maildroppa'); ?></h1>
    <hr class="wp-header-end" />

    <form id="maildroppa-support-form" class="maildroppa-box maildroppa-support-form maildroppa-narrow">
        <div class="maildroppa-box__header">
            <div class="maildroppa-settings-heading">
                <h2 class="maildroppa-box__title"><?php echo esc_html__('Contact Maildroppa support', 'maildroppa'); ?></h2>
                <p class="maildroppa-box__intro"><?php echo esc_html__('We reply by email to the address below.', 'maildroppa'); ?></p>
            </div>
        </div>

        <div class="maildroppa-box__body">
            <div class="maildroppa-support-form__fields">
                <p class="maildroppa-support-form__field">
                    <label for="maildroppa-support-name"><?php echo esc_html__('Your name', 'maildroppa'); ?></label>
                    <input type="text" id="maildroppa-support-name" name="name" value="<?php echo esc_attr($supportName); ?>" autocomplete="name" required />
                </p>

                <p class="maildroppa-support-form__field">
                    <label for="maildroppa-support-email"><?php echo esc_html__('Reply to', 'maildroppa'); ?></label>
                    <input type="email" id="maildroppa-support-email" name="email" value="<?php echo esc_attr($currentUser->user_email); ?>" autocomplete="email" required />
                </p>

                <p class="maildroppa-support-form__field maildroppa-support-form__field--wide">
                    <label for="maildroppa-support-message"><?php echo esc_html__('How can we help?', 'maildroppa'); ?></label>
                    <textarea
                        id="maildroppa-support-message"
                        name="message"
                        rows="8"
                        placeholder="<?php echo esc_attr__('What happened, and what did you expect? The more detail, the faster we can help.', 'maildroppa'); ?>"
                        aria-describedby="maildroppa-support-length-hint"
                        required
                    ></textarea>
                    <span id="maildroppa-support-length-hint" class="maildroppa-support-form__counter"><?php echo esc_html(strtr(__('Minimum 51 characters · currently {count}', 'maildroppa'), ['{count}' => '0'])); ?></span>
                </p>
            </div>
            <p><label><input type="checkbox" name="includeTechnicalDetails" checked /> <?php echo esc_html__('Include technical details', 'maildroppa'); ?></label></p>
            <details><summary><?php echo esc_html__('Technical details', 'maildroppa'); ?></summary>
                <p><?php echo esc_html__('Plugin, WordPress and PHP versions, cron settings and the last observed run, and API-key validation status. No API key or subscriber data.', 'maildroppa'); ?></p>
                <pre><?php echo esc_html(\Maildroppa\Plugin\System_Details::text($this->settings)); ?></pre>
            </details>
            <div class="maildroppa-result" data-role="result" aria-live="polite"></div>
        </div>

        <div class="maildroppa-box__footer">
            <button type="submit" class="button button-primary"><?php echo esc_html__('Send message', 'maildroppa'); ?></button>
        </div>
    </form>

    <section class="maildroppa-box maildroppa-narrow">
        <div class="maildroppa-box__body">
            <h2><?php echo esc_html__('Quick answers', 'maildroppa'); ?></h2>
            <details><summary><?php echo esc_html__('How do I connect my account?', 'maildroppa'); ?></summary><p><?php echo esc_html__('Create an API key in Maildroppa and paste it into Connection settings. The connection is checked before the key is saved.', 'maildroppa'); ?></p><a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-settings')); ?>"><?php echo esc_html__('Connection', 'maildroppa'); ?></a></details>
            <details><summary><?php echo esc_html__('How do I place a form?', 'maildroppa'); ?></summary><p><?php echo esc_html__('Open Signup Forms and use the placement instructions for a block or shortcode. Popups and slide-ins are enabled explicitly for the whole site.', 'maildroppa'); ?></p><a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-forms')); ?>"><?php echo esc_html__('Signup Forms', 'maildroppa'); ?></a></details>
            <details><summary><?php echo esc_html__('Why is a subscriber not confirmed?', 'maildroppa'); ?></summary><p><?php echo esc_html__('A person using double opt-in must follow the confirmation link in their email. Saving a subscriber as Pending does not send a confirmation email.', 'maildroppa'); ?></p></details>
            <details><summary><?php echo esc_html__('When does an RSS newsletter send?', 'maildroppa'); ?></summary><p><?php echo esc_html__('The newsletter must be active. Its schedule and approval mode determine when an issue can be released. The first issue requires manual approval.', 'maildroppa'); ?></p><a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-rss-newsletters')); ?>"><?php echo esc_html__('RSS Newsletters', 'maildroppa'); ?></a></details>
            <details><summary><?php echo esc_html__('What happens when I uninstall?', 'maildroppa'); ?></summary><p><?php echo esc_html__('Review Data settings before uninstalling. Disconnecting or deleting the WordPress plugin does not delete your Maildroppa account.', 'maildroppa'); ?></p><a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-settings&tab=data')); ?>"><?php echo esc_html__('Data', 'maildroppa'); ?></a></details>
        </div>
    </section>

    <section class="maildroppa-box maildroppa-narrow" aria-labelledby="maildroppa-affiliate-title">
        <div class="maildroppa-box__body">
            <h2 class="maildroppa-box__title" id="maildroppa-affiliate-title"><?php echo esc_html__('Recommend Maildroppa', 'maildroppa'); ?></h2>
            <p><?php echo esc_html__('Do you recommend Maildroppa to your clients or network? Learn more about our affiliate program and participation terms.', 'maildroppa'); ?></p>
            <a class="maildroppa-external-link" href="<?php echo esc_url($affiliateUrl); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo esc_html__('Explore the affiliate program', 'maildroppa'); ?>
                <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
            </a>
        </div>
    </section>
</div>
