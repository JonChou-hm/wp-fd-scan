<?php
if (! defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
$setupState = get_option('maildroppa_setup_state', []);
$setupStep = $setupState['step'] ?? 'form';
$setupSteps = [
    'form' => __('Choose a form', 'maildroppa'),
    'placement' => __('Place it on your website', 'maildroppa'),
    'test' => __('Test a signup', 'maildroppa'),
    'extras' => __('Optional next steps', 'maildroppa'),
];
$setupForms = $this->hostedSignupForms->all();
$setupForm = null;
foreach ($setupForms as $candidate) {
    if ($candidate['id'] === ($setupState['formId'] ?? '')) {
        $setupForm = $candidate;
    }
}
?>
<section class="maildroppa-box maildroppa-setup-guide" aria-label="<?php echo esc_attr__('Setup assistant', 'maildroppa'); ?>">
    <h2><?php echo esc_html__('Setup assistant', 'maildroppa'); ?></h2>
    <?php if (! $this->setup_pending()) : ?>
        <p><?php echo esc_html__('Connect a form, publish it and check your first confirmed signup. Your progress is saved so you can continue later.', 'maildroppa'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="maildroppa_setup_complete" />
            <?php wp_nonce_field('maildroppa_setup_complete'); ?>
            <button class="button" name="setupCommand" value="start"><?php echo esc_html__('Open setup assistant', 'maildroppa'); ?></button>
        </form>
    <?php else : ?>
        <p><?php echo esc_html__('Account connected', 'maildroppa'); ?> ✓</p>
        <ol>
            <?php foreach ($setupSteps as $stepKey => $stepLabel) : ?>
                <li<?php echo $stepKey === $setupStep ? ' aria-current="step"' : ''; ?>><?php echo esc_html($stepLabel); ?></li>
            <?php endforeach; ?>
        </ol>
        <h3><?php echo esc_html($setupSteps[$setupStep]); ?></h3>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="maildroppa_setup_complete" />
            <?php wp_nonce_field('maildroppa_setup_complete'); ?>
            <?php if ($setupStep === 'form') : ?>
                <p><?php echo esc_html__('Create and activate a signup form in Maildroppa, including its consent text and confirmation email. Then refresh the list below and choose your form here.', 'maildroppa'); ?></p>
                <p><a href="<?php echo esc_url($appFormsUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Create form in Maildroppa', 'maildroppa'); ?></a></p>
                <label for="maildroppa-setup-form"><?php echo esc_html__('Signup form', 'maildroppa'); ?></label>
                <select id="maildroppa-setup-form" name="setupFormId" required>
                    <option value=""><?php echo esc_html__('Choose a form', 'maildroppa'); ?></option>
                    <?php foreach ($setupForms as $candidate) : ?>
                        <?php if ($candidate['status'] === 'ACTIVE') : ?>
                            <option value="<?php echo esc_attr($candidate['id']); ?>" <?php selected($setupState['formId'] ?? '', $candidate['id']); ?>><?php echo esc_html($candidate['name']); ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            <?php elseif ($setupStep === 'placement') : ?>
                <?php if ($setupForm !== null) : ?>
                    <p><strong><?php echo esc_html($setupForm['name']); ?></strong></p>
                    <?php if ($setupForm['type'] === 'INLINE') : ?>
                        <p><?php echo esc_html__('Edit a page or post, add the Maildroppa Form block and choose this form. You can also copy its shortcode from the form list below into a Shortcode block or widget. Save or publish the page.', 'maildroppa'); ?></p>
                        <p><?php echo esc_html__('For a form that uses your theme styling, open the Theme-styled forms tab, create a form linked to this Maildroppa form and use its block or shortcode instead.', 'maildroppa'); ?></p>
                        <a href="<?php echo esc_url(admin_url('edit.php?post_type=page')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Pages', 'maildroppa'); ?></a>
                    <?php elseif (in_array($setupForm['type'], ['POPUP', 'SLIDER'], true)) : ?>
                        <p><?php echo esc_html__('Enable this form for the website in the form list below. Its display rules are managed in Maildroppa. Open your website as a visitor to check when it appears.', 'maildroppa'); ?></p>
                    <?php else : ?>
                        <p><?php echo esc_html__('This landing page has its own link. Copy it from the form list below and add it to a website button or menu.', 'maildroppa'); ?></p>
                    <?php endif; ?>
                <?php else : ?>
                    <p><?php echo esc_html__('The selected form is no longer available. Go back and choose an active form.', 'maildroppa'); ?></p>
                <?php endif; ?>
                <p><label><input type="checkbox" name="setupConfirmed" value="1" required /> <?php echo esc_html__('I have published the form or its link on my website.', 'maildroppa'); ?></label></p>
            <?php elseif ($setupStep === 'test') : ?>
                <p><?php echo esc_html__('Open the published form as a visitor and sign up with an email address you control. Open the confirmation email and follow its link. Then find that address in Subscribers and check that its status is Confirmed.', 'maildroppa'); ?></p>
                <p><a href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Open website', 'maildroppa'); ?></a> · <a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Subscribers', 'maildroppa'); ?></a></p>
                <p><?php echo esc_html__('A preview never submits a signup. If the message is missing, check your spam folder and the confirmation email settings in Maildroppa. Pending means the email address has not been confirmed yet.', 'maildroppa'); ?></p>
                <p><label><input type="checkbox" name="setupConfirmed" value="1" required /> <?php echo esc_html__('I checked that my test signup is Confirmed.', 'maildroppa'); ?></label></p>
                <p class="description"><?php echo esc_html__('This check is confirmed by you; the assistant does not send emails or verify delivery automatically.', 'maildroppa'); ?></p>
            <?php else : ?>
                <p><?php echo esc_html__('Your form setup is complete. You can now collect subscribers. These features are optional and stay off until you configure them.', 'maildroppa'); ?></p>
                <ul>
                    <li><a href="<?php echo esc_url(admin_url('admin.php?page=maildroppa-rss-newsletters')); ?>"><?php echo esc_html__('RSS Newsletters', 'maildroppa'); ?></a> — <?php echo esc_html__('Turn new blog posts into newsletters. Choose a verified sender and subscription topic, preview the content and approve the first issue.', 'maildroppa'); ?></li>
                    <li><a href="<?php echo esc_url(\Maildroppa\Plugin\Admin::settings_tab_url('wordpress-users')); ?>"><?php echo esc_html__('WordPress users', 'maildroppa'); ?></a> — <?php echo esc_html__('Configure which WordPress events to share with Maildroppa. Creating a WordPress user does not itself grant newsletter consent.', 'maildroppa'); ?></li>
                </ul>
            <?php endif; ?>
            <p class="maildroppa-setup-guide__actions">
                <?php if ($setupStep !== 'form') : ?>
                    <button class="button" name="setupCommand" value="back" formnovalidate><?php echo esc_html__('Back', 'maildroppa'); ?></button>
                <?php endif; ?>
                <button class="button button-primary" name="setupCommand" value="next" <?php disabled($setupStep === 'placement' && $setupForm === null); ?>><?php echo $setupStep === 'extras' ? esc_html__('Finish setup', 'maildroppa') : esc_html__('Continue', 'maildroppa'); ?></button>
                <button class="button" name="setupCommand" value="later" formnovalidate><?php echo esc_html__('Continue later', 'maildroppa'); ?></button>
            </p>
        </form>
    <?php endif; ?>
</section>
