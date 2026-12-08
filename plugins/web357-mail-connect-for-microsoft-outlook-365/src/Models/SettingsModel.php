<?php

/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

declare(strict_types=1);

namespace Web357\WP\MicrosoftOutlook365MailConnect\Models;

defined('ABSPATH') || exit;

use Exception;
use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;

class SettingsModel
{
    /**
     * Placeholder returned instead of a stored secret by read endpoints.
     * Never a real value, so it is ignored when submitted back.
     */
    public const SECRET_MASK = '[configured]';

    /**
     * Get plugin settings
     *
     * @return array
     */
    public function getSettings(): array
    {
        return MO365MCEngine::$pluginSettings->settings;
    }

    /**
     * Save plugin settings with validation
     *
     * @param array $inputData
     * @return array
     * @throws Exception
     */
    public function saveSettings(array $inputData): array
    {
        $rules = $this->getValidationRules();
        $allowedParams = $this->filterAllowedParams($inputData, $rules);

        if ($allowedParams === []) {
            throw new Exception('Invalid params: no recognized settings.');
        }

        $allowedParams = $this->sanitizeParams($allowedParams, $rules);
        $allowedParams = $this->discardUnchangedClientSecret($allowedParams);
        $this->assertValidParams($allowedParams, $rules);

        MO365MCEngine::$pluginSettings->updateSettings($allowedParams);
        return MO365MCEngine::$pluginSettings->settings;
    }

    /**
     * Reset settings to defaults
     *
     * @return array
     */
    public function resetSettings(): array
    {
        $defaultSettings = MO365MCEngine::$pluginSettings->getDefaultSettings();

        // Preserve license data if exists
        $licenseData = MO365MCEngine::$pluginSettings->licenseData;

        MO365MCEngine::$pluginSettings->settings = $defaultSettings;
        if (!empty($licenseData['license_key'])) {
            MO365MCEngine::$pluginSettings->settings['licenseData'] = $licenseData;
        }

        delete_option('web357_mail365_settings');
        update_option('web357_mail365_settings', MO365MCEngine::$pluginSettings->settings);

        return MO365MCEngine::$pluginSettings->settings;
    }

    /**
     * Sanitize incoming params values based on hardcoded rules.
     *
     * Runs before validation so only cleaned values are ever checked/stored.
     *
     * @param array $params
     * @param array $rules
     * @return array
     */
    private function sanitizeParams(array $params, array $rules): array
    {
        foreach ($params as $key => $value) {
            if (isset($rules[$key])) {
                $params[$key] = $this->sanitizeValue($value, $rules[$key]);
            }
        }
        return $params;
    }

    /**
     * Keep the stored client secret when the submitted one is empty or the mask placeholder.
     *
     * The settings form never renders the secret and the REST GET masks it, so either
     * value means "unchanged" rather than a new secret.
     *
     * @param array $params
     * @return array
     */
    private function discardUnchangedClientSecret(array $params): array
    {
        $secret = $params['oauth_client_secret'] ?? null;
        if (is_string($secret) && ($secret === '' || $secret === self::SECRET_MASK)) {
            unset($params['oauth_client_secret']);
        }
        return $params;
    }

    /**
     * Sanitize a value (or subform collection) for a specific field rule.
     *
     * @param mixed $value
     * @param array $rule
     * @return mixed
     */
    private function sanitizeValue($value, array $rule)
    {
        $type = $rule['type'] ?? 'text';

        if ($type === 'subform') {
            if (!is_array($value)) {
                return $value;
            }
            $fields = $rule['fields'] ?? [];
            foreach ($value as $groupKey => $groupValue) {
                if (!is_array($groupValue)) {
                    continue;
                }
                foreach ($fields as $fieldKey => $fieldRule) {
                    if (array_key_exists($fieldKey, $groupValue)) {
                        $value[$groupKey][$fieldKey] = $this->sanitizeValue($groupValue[$fieldKey], $fieldRule);
                    }
                }
            }
            return $value;
        }

        if (($rule['multiple'] ?? false) === true) {
            if (!is_array($value)) {
                return $value;
            }
            foreach ($value as $itemKey => $item) {
                $value[$itemKey] = $this->sanitizeScalarValue($item, $rule);
            }
            return $value;
        }

        return $this->sanitizeScalarValue($value, $rule);
    }

    /**
     * Sanitize a scalar value using the WordPress sanitizer named in the rule.
     *
     * @param mixed $value
     * @param array $rule
     * @return mixed
     */
    private function sanitizeScalarValue($value, array $rule)
    {
        if (is_array($value) || is_bool($value)) {
            // Not a sanitizable scalar; let validation reject the shape.
            return $value;
        }

        $valueStr = (string)$value;

        switch ($rule['sanitize'] ?? 'text') {
            case 'email':
                return sanitize_email($valueStr);
            case 'multiline_email':
                return sanitize_textarea_field($valueStr);
            case 'key':
                return sanitize_key($valueStr);
            case 'int':
                return absint($valueStr);
            case 'url':
                return esc_url_raw($valueStr);
            case 'text':
            default:
                return sanitize_text_field($valueStr);
        }
    }

    /**
     * Validate incoming params values based on hardcoded rules.
     *
     * Unknown keys are ignored.
     *
     * @param array $params
     * @param array $rules
     * @return void
     * @throws Exception
     */
    private function assertValidParams(array $params, array $rules): void
    {
        foreach ($params as $key => $value) {
            if (isset($rules[$key])) {
                $this->validateValue($key, $value, $rules[$key]);
            }
        }
    }

    /**
     * Validate a value (or subform collection) for a specific field.
     *
     * @param string $key
     * @param mixed $value
     * @param array $rule
     * @param string $path
     * @return void
     * @throws Exception
     */
    private function validateValue(string $key, $value, array $rule, string $path = ''): void
    {
        $label = $path === '' ? $key : $path . $key;
        $type = $rule['type'] ?? 'text';

        if ($type === 'subform') {
            if (!is_array($value)) {
                throw new Exception(esc_html($label . ': Invalid param type: expected array.'));
            }
            $fields = $rule['fields'] ?? [];
            foreach ($value as $groupKey => $groupValue) {
                if (!is_array($groupValue)) {
                    throw new Exception(esc_html($label . '.' . $groupKey . ': Invalid param type: expected array.'));
                }
                foreach ($fields as $fieldKey => $fieldRule) {
                    if (array_key_exists($fieldKey, $groupValue)) {
                        $this->validateValue($fieldKey, $groupValue[$fieldKey], $fieldRule, $label . '.' . $groupKey . '.');
                    }
                }
            }
            return;
        }

        if (($rule['multiple'] ?? false) === true) {
            if ($value === '' || $value === null) {
                return;
            }
            if (!is_array($value)) {
                throw new Exception(esc_html($label . ': Invalid param type: expected array.'));
            }
            foreach ($value as $item) {
                $this->validateScalarValue($label, $item, $rule);
            }
            return;
        }

        $this->validateScalarValue($label, $value, $rule);
    }

    /**
     * Validate a scalar value against a field rule.
     *
     * @param string $label
     * @param mixed $value
     * @param array $rule
     * @return void
     * @throws Exception
     */
    private function validateScalarValue(string $label, $value, array $rule): void
    {
        if (is_array($value)) {
            throw new Exception(esc_html($label . ': Invalid param type: expected scalar.'));
        }

        $type = $rule['type'] ?? 'text';
        $valueStr = is_bool($value) ? ($value ? '1' : '0') : (string)$value;

        if ($type === 'list' || $type === 'radio') {
            $allowed = $rule['options'] ?? [];
            if ($allowed !== [] && !in_array($valueStr, $allowed, true)) {
                throw new Exception(esc_html($label . ': Invalid param value.'));
            }
            return;
        }

        if ($type === 'number' || $type === 'integer') {
            if (!is_numeric($valueStr)) {
                throw new Exception(esc_html($label . ': Invalid param value: expected number.'));
            }
            if ($type === 'integer' && filter_var($valueStr, FILTER_VALIDATE_INT) === false) {
                throw new Exception(esc_html($label . ': Invalid param value: expected integer.'));
            }
            $num = (float)$valueStr;
            if (isset($rule['min']) && $num < $rule['min']) {
                throw new Exception(esc_html($label . ': Invalid param value: below minimum.'));
            }
            if (isset($rule['max']) && $num > $rule['max']) {
                throw new Exception(esc_html($label . ': Invalid param value: above maximum.'));
            }
            return;
        }

        if (!empty($rule['pattern'])) {
            $pattern = (string)$rule['pattern'];
            if ($this->isInvalidPattern($pattern)) {
                throw new Exception(esc_html('Invalid validation pattern for ' . $label . '.'));
            }
            if (!preg_match($pattern, $valueStr)) {
                throw new Exception(esc_html($label . ': Invalid param value: pattern mismatch.'));
            }
        }
    }

    /**
     * Return hardcoded validation rules for settings values.
     *
     * @return array
     */
    private function getValidationRules(): array
    {
        // OAuth tokens, expiry and connected email are intentionally not listed: only
        // OAuthService writes them (via PluginSettings::updateSettings()), never a form or REST request.
        return [
            'oauth_application_id' => ['type' => 'text', 'sanitize' => 'text'],
            'oauth_client_secret' => ['type' => 'text', 'sanitize' => 'text'],
            'oauth_tenant_id' => ['type' => 'text', 'sanitize' => 'text'],
            
        ];
    }

    /**
     * Filter incoming params to only allowed keys.
     *
     * @param array $params
     * @param array $rules
     * @return array
     */
    private function filterAllowedParams(array $params, array $rules): array
    {
        return array_intersect_key($params, $rules);
    }

    /**
     * Check whether a regex pattern is invalid.
     *
     * @param string $pattern
     * @return bool
     */
    private function isInvalidPattern(string $pattern): bool
    {
        return @preg_match($pattern, '') === false;
    }
}