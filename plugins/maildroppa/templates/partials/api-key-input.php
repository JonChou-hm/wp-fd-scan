<?php
/**
 * API key field with a show/hide toggle, shared by the Get started page and Settings › Connection.
 *
 * @var string $apiKeyPlaceholder
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
?>
<span class="maildroppa-key-input">
    <input
        id="maildroppa_api_key"
        type="password"
        name="<?php echo esc_attr(\Maildroppa\Plugin\Settings::OPTION_KEY); ?>[api_key]"
        value=""
        placeholder="<?php echo esc_attr($apiKeyPlaceholder); ?>"
        class="code"
        autocomplete="new-password"
        autocapitalize="off"
        autocorrect="off"
        spellcheck="false"
        data-lpignore="true"
        data-1p-ignore="true"
        required="required"
    />
    <button
        type="button"
        class="button button-secondary maildroppa-key-input__toggle"
        id="maildroppa_toggle_api_key_visibility"
        aria-controls="maildroppa_api_key"
        aria-label="<?php echo esc_attr__('Show API key', 'maildroppa'); ?>"
    >
        <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
    </button>
</span>
