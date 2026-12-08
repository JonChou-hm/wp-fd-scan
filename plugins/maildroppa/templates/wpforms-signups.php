<?php
if (! defined('ABSPATH')) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are scoped to the WPForms editor callback.
?>
<div class="wpforms-panel-content-section-title">Maildroppa</div>
<p><?php echo esc_html__('Only successful submissions with newsletter consent start double opt-in.', 'maildroppa'); ?></p>
<p><a href="<?php echo esc_url(\Maildroppa\Plugin\Admin::settings_tab_url('wordpress-users')); ?>"><?php echo esc_html__('Delivery status', 'maildroppa'); ?></a></p>
<input type="hidden" name="settings[maildroppa_signup][nonce]" value="<?php echo esc_attr(wp_create_nonce('maildroppa_wpforms_' . $formId)); ?>">
<input type="hidden" name="settings[maildroppa_signup][enabled]" value="0">
<div class="wpforms-panel-field"><label><input type="checkbox" name="settings[maildroppa_signup][enabled]" value="1" <?php checked($configuration !== []); ?>> <?php echo esc_html__('Enable newsletter signup', 'maildroppa'); ?></label></div>
<div class="wpforms-panel-field"><label for="maildroppa-wpforms-consent"><?php echo esc_html__('Consent text', 'maildroppa'); ?></label><textarea id="maildroppa-wpforms-consent" name="settings[maildroppa_signup][consent]" rows="3"><?php echo esc_textarea($configuration['consent'] ?? ''); ?></textarea></div>
<fieldset class="wpforms-panel-field"><legend><?php echo esc_html__('Subscription topics', 'maildroppa'); ?></legend>
<?php foreach ($availableTopics as $topic) : ?>
    <?php if ($topic['status'] !== 'ACTIVE') continue; ?>
    <label><input type="checkbox" name="settings[maildroppa_signup][topics][]" value="<?php echo esc_attr($topic['id']); ?>" <?php checked(in_array($topic['id'], array_column($configuration['topics'] ?? [], 'id'), true)); ?>> <?php echo esc_html($topic['label']); ?></label><br>
<?php endforeach; ?>
</fieldset>
<h3><?php echo esc_html__('Field mapping', 'maildroppa'); ?></h3>
<p><?php echo esc_html__('Only mapped fields are sent. Message text and attachments are excluded. Choice labels must match the Maildroppa options.', 'maildroppa'); ?></p>
<?php foreach ($inputs as $source => $input) : ?>
<div class="wpforms-panel-field"><label for="maildroppa-wpforms-field-<?php echo esc_attr((string) $source); ?>"><?php echo esc_html($input['label']); ?></label>
<select id="maildroppa-wpforms-field-<?php echo esc_attr((string) $source); ?>" name="settings[maildroppa_signup][mapping][<?php echo esc_attr((string) $source); ?>]">
    <option value=""><?php echo esc_html__('Do not send', 'maildroppa'); ?></option>
    <?php foreach ($definitions as $field) : ?>
        <?php
        if (! $field['active'] || $field['internal'] || ! \Maildroppa\Plugin\WPForms_Signups::can_map($input, $field)) continue;
        $key = $field['type'] === 'BUILT_IN' ? strtolower($field['builtInField']) : $field['fieldId'];
        ?>
        <option value="<?php echo esc_attr($key); ?>" <?php selected($configuration['mapping'][$source]['target'] ?? '', $key); ?>><?php echo esc_html($field['label']); ?></option>
    <?php endforeach; ?>
</select></div>
<?php endforeach; ?>
