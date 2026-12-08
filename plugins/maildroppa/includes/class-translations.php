<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Translations
{
    public static function register_script(string $handle, string $relativePath): void
    {
        $languagePack = WP_LANG_DIR . '/plugins/maildroppa-' . determine_locale() . '-' . md5($relativePath) . '.json';
        wp_set_script_translations($handle, 'maildroppa', is_file($languagePack) ? '' : MAILDROPPA_PLUGIN_DIR . 'languages');
    }

    /**
     * @param array<string,int|string> $replacements
     */
    public static function text(string $key, array $replacements = []): string
    {
        $message = self::message($key);

        foreach ($replacements as $replacementKey => $replacementValue) {
            $message = str_replace('{' . $replacementKey . '}', (string) $replacementValue, $message);
        }

        return $message;
    }

    private static function message(string $key): string
    {
        return match ($key) {
            'apiKeyInvalid' => __('This API key is invalid.', 'maildroppa'),
            'apiKeyMissing' => __('API key is missing. Configure the Maildroppa API key first.', 'maildroppa'),
            'apiKeyNotValidated' => __('Connect Maildroppa with a valid API key first.', 'maildroppa'),
            'apiKeyRequired' => __('Paste an API key first.', 'maildroppa'),
            'defaultEmailFieldMissing' => __('The default Maildroppa email field is missing. Load field types first.', 'maildroppa'),
            'globalSignupFormIdsInvalid' => __('Global Maildroppa form IDs must be provided as a list.', 'maildroppa'),
            'globalSignupFormPlacementInvalid' => __('Only active popup and slider forms can be placed globally on this WordPress site.', 'maildroppa'),
            'hostedSignupFormContractUnsupported' => __('Maildroppa returned an unsupported signup-form contract. Update the plugin before placing these forms in WordPress.', 'maildroppa'),
            'invalidRestNonce' => __('Invalid REST nonce.', 'maildroppa'),
            'missingCapability' => __('Missing capability.', 'maildroppa'),
            'nativeSignupFieldInvalid' => __('The selected field is not part of the current Maildroppa source form.', 'maildroppa'),
            'nativeSignupSourceContractUnsupported' => __('The inline Maildroppa form uses a field or privacy-agreement contract that this plugin does not support. Update the plugin before using this source form.', 'maildroppa'),
            'nativeSignupSourceFormTypeInvalid' => __('Theme-styled forms can only use inline Maildroppa forms as their source.', 'maildroppa'),
            'internalFieldFormConflict' => __('This field is still used in the signup forms below. Remove it from these forms before hiding it. For published pages, also publish the updated version or unpublish the page.', 'maildroppa'),
            'requestFailed' => __('Request failed.', 'maildroppa'),
            'supportMessageTooShort' => __('Message must be longer than 50 characters.', 'maildroppa'),
            'supportNameRequired' => __('Your name is required for a support request.', 'maildroppa'),
            'validEmailRequired' => __('A valid email is required.', 'maildroppa'),
            'validSupportEmailRequired' => __('A valid email address is required for a support request.', 'maildroppa'),
            'wordpressSignupFieldRequired' => __('Please fill out "{fieldLabel}".', 'maildroppa'),
            'wordpressSignupFormMissing' => __('This theme-styled form could not be found.', 'maildroppa'),
            'wordpressSignupFormNameRequired' => __('Form name is required.', 'maildroppa'),
            'wordpressSignupSourceFormMissing' => __('The selected Maildroppa form could not be found.', 'maildroppa'),
            'wordpressSignupSourceFormRequired' => __('Choose a Maildroppa form first.', 'maildroppa'),
            'wordpressSignupSourceFormUnavailable' => __('The selected Maildroppa form could not be loaded.', 'maildroppa'),
            'wordpressSignupSuccessMessage' => __('Please check your inbox to confirm your subscription.', 'maildroppa'),
            default => $key,
        };
    }
}
