<?php
if (! defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables belong to the contact-form editor callback.
wp_nonce_field('maildroppa_contact_form_' . $form->id(), 'maildroppa_nonce');
?>
<h2><?php echo esc_html__('Newsletter signup', 'maildroppa'); ?></h2>
<p><?php echo esc_html__('Add [maildroppa_optin] to the Form tab. The checkbox is optional. Only successfully sent contact messages can start double opt-in using your Maildroppa default signup flow. Demo mode and skipped email delivery are not supported.', 'maildroppa'); ?></p>
<p><a href="<?php echo esc_url(\Maildroppa\Plugin\Admin::settings_tab_url('wordpress-users')); ?>"><?php echo esc_html__('Delivery status', 'maildroppa'); ?></a></p>
<p class="description"><?php echo esc_html__('Contact Form 7 forwards only agreed, mapped signup fields, topics and consent after successful contact delivery. Signup payloads expire after 24 hours or eight attempts; successful deliveries are removed. Failed delivery records retain email addresses for 30 days. Cleanup requires WP-Cron.', 'maildroppa'); ?></p>
<input type="hidden" name="maildroppa_signup[enabled]" value="0">
<p><label><input type="checkbox" name="maildroppa_signup[enabled]" value="1" <?php checked($configuration !== []); ?>> <?php echo esc_html__('Enable newsletter signup', 'maildroppa'); ?></label></p>
<p><label><?php echo esc_html__('Consent text', 'maildroppa'); ?><br><textarea class="large-text" name="maildroppa_signup[consent]" rows="3"><?php echo esc_textarea($configuration['consent'] ?? ''); ?></textarea></label></p>
<fieldset><legend><?php echo esc_html__('Subscription topics', 'maildroppa'); ?></legend>
<?php foreach ($availableTopics as $topic) : ?>
    <?php if ($topic['status'] !== 'ACTIVE') continue; ?>
    <label><input type="checkbox" name="maildroppa_signup[topics][]" value="<?php echo esc_attr($topic['id']); ?>" <?php checked(in_array($topic['id'], array_column($configuration['topics'] ?? [], 'id'), true)); ?>> <?php echo esc_html($topic['label']); ?></label><br>
<?php endforeach; ?>
</fieldset>
<h3><?php echo esc_html__('Field mapping', 'maildroppa'); ?></h3>
<p><?php echo esc_html__('Only mapped fields are sent. Message text and attachments are excluded. Choice labels must match the Maildroppa options.', 'maildroppa'); ?></p>
<?php foreach ($tags as $tag) : ?>
<p><label><?php echo esc_html($tag->name); ?> <select name="maildroppa_signup[mapping][<?php echo esc_attr($tag->name); ?>]">
    <option value=""><?php echo esc_html__('Do not send', 'maildroppa'); ?></option>
    <?php foreach ($definitions as $field) : ?>
        <?php
        if (! $field['active'] || $field['internal'] || ! \Maildroppa\Plugin\Contact_Form_Signups::can_map($tag, $field)) continue;
        $reference = $field;
        $key = $reference['type'] === 'BUILT_IN' ? strtolower($reference['builtInField']) : $reference['fieldId'];
        ?>
        <option value="<?php echo esc_attr($key); ?>" <?php selected($configuration['mapping'][$tag->name]['target'] ?? '', $key); ?>><?php echo esc_html($field['label']); ?></option>
    <?php endforeach; ?>
</select></label></p>
<?php endforeach; ?>
