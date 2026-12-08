<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\SettingsProviderRegistry;

if (!defined('ABSPATH')) {
    exit;
}

final class Settings
{
    public const MAX_IMPORT_BYTES = 524288;
    private static string $lastImportError = '';

    /**
     * Portable historical data names, retained even without optional providers.
     * This allowlist contains no optional defaults, validators or service calls.
      * @return array<mixed>
*/
    private static function portable_keys(): array
    {
        return [
            'aist_company_name',
            'aist_company_description',
            'aist_company_email',
            'aist_company_phone',
            'aist_company_address',
            'aist_include_products_limit',
            'aist_include_posts_limit',
            'aist_batch_size',
            'aist_generation_mode',
            'aist_detector_enabled',
            'aist_security_monitor_enabled',
            'aist_security_log_enabled',
            'aist_security_monitor_retention_days',
            'aist_security_monitor_max_events',
            'aist_sitemap_urls_per_file',
            'aist_gsc_enabled',
            'aist_gsc_property',
            'aist_bing_site_url',
            'aist_schema_mode',
            'aist_schema_types',
            'aist_schema_prevent_duplicates',
            'aist_schema_logo_url',
            'aist_schema_same_as',
            'aist_schema_street_address',
            'aist_schema_address_locality',
            'aist_schema_address_region',
            'aist_schema_postal_code',
            'aist_schema_address_country',
            'aist_schema_price_range',
            'aist_schema_book_post_types',
            'aist_ai_visibility_enabled',
            'aist_ai_visibility_max_items',
            'aist_ai_visibility_source_max_age_days',
            'aist_ai_visibility_history_limit',
        ];
    }

    /**
     * @return array<mixed>
     */
    private static function core_keys(): array
    {
        return [
            'aist_company_name',
            'aist_company_description',
            'aist_company_email',
            'aist_company_phone',
            'aist_company_address',
            'aist_include_products_limit',
            'aist_include_posts_limit',
            'aist_batch_size',
            'aist_generation_mode',
            'aist_detector_enabled',
            'aist_sitemap_urls_per_file',
            'aist_gsc_enabled',
            'aist_gsc_property',
            'aist_bing_site_url',
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function keys(): array
    {
        $core = self::core_keys();
        return array_values(array_filter(self::portable_keys(), static function (string $key) use ($core): bool {
            return in_array($key, $core, true) || SettingsProviderRegistry::has($key);
        }));
    }

    /**
     * @return array<mixed>
     */
    public static function export(): array
    {
        $data = [];
        $activeKeys = self::keys();
        $missing = new \stdClass();
        foreach (self::portable_keys() as $key) {
            if (in_array($key, $activeKeys, true)) {
                $data[$key] = get_option($key, self::default_value($key));
                continue;
            }

            // Existing optional data remains exportable without loading its service.
            // Missing optional values must not acquire defaults in the Core package.
            $stored = get_option($key, $missing);
            if ($stored !== $missing) {
                $data[$key] = $stored;
            }
        }

        return [
            'plugin' => 'P-I-R-@-T™ Tools – AI Discovery Toolkit',
            'version' => AIST_VERSION,
            'exported_at' => current_time('mysql'),
            'site' => home_url('/'),
            'settings' => $data,
        ];
    }

    public static function last_import_error(): string
    {
        return self::$lastImportError;
    }

    /**
     * Validate and sanitize the complete import before the first option write.
      * @param array<mixed> $payload
 * @return array<mixed>|null
*/
    public static function validate_import_payload(array $payload): ?array
    {
        self::$lastImportError = '';
        if (!isset($payload['settings']) || !is_array($payload['settings'])) {
            self::$lastImportError = 'missing_settings';
            return null;
        }

        $unknown = array_diff(array_keys($payload['settings']), self::keys());
        if ($unknown !== []) {
            self::$lastImportError = 'unknown_keys';
            return null;
        }

        $sanitized = [];
        foreach ($payload['settings'] as $key => $value) {
            if (!is_string($key) || !in_array($key, self::keys(), true)) {
                self::$lastImportError = 'invalid_key';
                return null;
            }
            $result = self::sanitize_import_value($key, $value);
            if (!$result['ok']) {
                self::$lastImportError = 'invalid_value_' . sanitize_key($key);
                return null;
            }
            $sanitized[$key] = $result['value'];
        }

        return $sanitized;
    }

    /**
     * @param array<mixed> $payload
     */
    public static function import(array $payload): bool
    {
        $sanitized = self::validate_import_payload($payload);
        if (!is_array($sanitized)) {
            return false;
        }

        // All values have been validated; only now may persistent writes start.
        foreach ($sanitized as $key => $value) {
            update_option($key, $value, false);
        }

        Generator::reschedule();
        return true;
    }

    /**
     * @return mixed
     */
    private static function default_value(string $key)
    {
        if (!in_array($key, self::core_keys(), true) && SettingsProviderRegistry::has($key)) {
            return SettingsProviderRegistry::default_value($key);
        }
        return match ($key) {
            'aist_include_products_limit' => 200,
            'aist_include_posts_limit' => 100,
            'aist_batch_size' => 100,
            'aist_generation_mode' => 'manual',
            'aist_detector_enabled', 'aist_gsc_enabled' => 0,
            'aist_sitemap_urls_per_file' => 5000,
            'aist_gsc_property', 'aist_bing_site_url' => home_url('/'),
            default => '',
        };
    }

    /**
     * @param mixed $value
     * @return array<mixed>
     */
    private static function sanitize_import_value(string $key, $value): array
    {
        if (!in_array($key, self::core_keys(), true) && SettingsProviderRegistry::has($key)) {
            return SettingsProviderRegistry::sanitize($key, $value);
        }
        if ($value === null) {
            $value = self::default_value($key);
        }
        $fail = static fn(): array => ['ok' => false, 'value' => null];
        $ok = static fn($clean): array => ['ok' => true, 'value' => $clean];
        $scalar = static fn($candidate): bool => is_scalar($candidate) || $candidate === null;
        $limitedText = static function ($candidate, int $max, bool $textarea = false) use ($fail, $ok, $scalar): array {
            if (!$scalar($candidate)) return $fail();
            $clean = $textarea ? sanitize_textarea_field((string)$candidate) : sanitize_text_field((string)$candidate);
            if (strlen($clean) > $max) return $fail();
            return $ok($clean);
        };
        $boundedInt = static function ($candidate, int $min, int $max) use ($fail, $ok, $scalar): array {
            if (!$scalar($candidate) || is_bool($candidate)) return $fail();
            $raw = trim((string)$candidate);
            if ($raw === '' || !preg_match('/^-?\d+$/', $raw)) return $fail();
            $number = (int)$raw;
            if ($number < $min || $number > $max) return $fail();
            return $ok($number);
        };
        $checkbox = static function ($candidate) use ($fail, $ok, $scalar): array {
            if (!$scalar($candidate)) return $fail();
            $raw = (string)$candidate;
            if (!in_array($raw, ['0', '1'], true)) return $fail();
            return $ok((int)$raw);
        };

        return match ($key) {
            'aist_company_name' => $limitedText($value, 200),
            'aist_company_description' => $limitedText($value, 5000, true),
            'aist_company_phone' => $limitedText($value, 100),
            'aist_company_address' => $limitedText($value, 2000, true),
            'aist_company_email' => self::sanitize_email_import($value, $fail, $ok, $scalar),
            'aist_include_products_limit', 'aist_include_posts_limit' => $boundedInt($value, 0, 1000000),
            'aist_batch_size' => $boundedInt($value, 25, 500),
            'aist_sitemap_urls_per_file' => $boundedInt($value, 500, 50000),
            'aist_generation_mode' => self::sanitize_enum_import($value, ['manual', 'daily', 'weekly', 'monthly'], $fail, $ok, $scalar),
            'aist_detector_enabled', 'aist_gsc_enabled' => $checkbox($value),
            'aist_gsc_property' => self::sanitize_property_import($value, $fail, $ok, $scalar),
            'aist_bing_site_url' => self::sanitize_url_import($value, $fail, $ok, $scalar),
            default => $fail(),
        };
    }

    /**
     * @param mixed $value
     * @return array<mixed>
     */
    private static function sanitize_email_import($value, callable $fail, callable $ok, callable $scalar): array
    {
        if (!$scalar($value)) return $fail();
        $raw = trim((string)$value);
        if ($raw === '') return $ok('');
        $clean = sanitize_email($raw);
        return $clean !== '' && is_email($clean) ? $ok($clean) : $fail();
    }

    /**
     * @param array<mixed> $allowed
     * @param mixed $value
     * @return array<mixed>
     */
    private static function sanitize_enum_import($value, array $allowed, callable $fail, callable $ok, callable $scalar): array
    {
        if (!$scalar($value)) return $fail();
        $clean = sanitize_key((string)$value);
        return in_array($clean, $allowed, true) ? $ok($clean) : $fail();
    }

    /**
     * @param mixed $value
     * @return array<mixed>
     */
    private static function sanitize_url_import($value, callable $fail, callable $ok, callable $scalar): array
    {
        if (!$scalar($value)) return $fail();
        $raw = trim((string)$value);
        if ($raw === '') return $ok('');
        if (strlen($raw) > 2048) return $fail();
        $clean = esc_url_raw($raw, ['http', 'https']);
        return $clean !== '' ? $ok($clean) : $fail();
    }

    /**
     * @param mixed $value
     * @return array<mixed>
     */
    private static function sanitize_property_import($value, callable $fail, callable $ok, callable $scalar): array
    {
        if (!$scalar($value)) return $fail();
        $raw = trim((string)$value);
        if ($raw === '') return $ok('');
        if (strlen($raw) > 2048) return $fail();
        $clean = SubmissionCenter::sanitize_property($raw);
        return $clean !== '' ? $ok($clean) : $fail();
    }



}
