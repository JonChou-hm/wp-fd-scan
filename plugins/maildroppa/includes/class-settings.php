<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Settings
{
    private const DEFAULT_CUSTOMER_LOCALE = '';

    private const API_KEY_ENCRYPTION_CIPHER = 'aes-256-gcm';

    private const API_KEY_ENCRYPTION_PREFIX = 'maildroppa-key:v2:';

    private const API_KEY_ENCRYPTION_TAG_BYTES = 16;

    private const API_KEY_VALIDATION_PREFIX = 'maildroppa-key-validation:v2:';

    public const ENCRYPTION_KEY_OPTION = 'maildroppa_encryption_key_v1';

    public const OPTION_KEY = 'maildroppa_options';

    public const GLOBAL_FORMS_KEY = 'maildroppa_global_forms';

    public const UNINSTALL_CLEANUP_OPTION = 'maildroppa_uninstall_cleanup';

    /**
     * Supported Maildroppa account notification locales; these are not UI catalog filenames.
     *
     * @var string[]
     */
    private const CUSTOMER_LOCALES = [
        'ar',
        'he_IL',
        'sq_AL',
        'bg_BG',
        'es_ES',
        'hr_HR',
        'cs_CZ',
        'da_DK',
        'nl_BE',
        'nl_NL',
        'en_AU',
        'en_CA',
        'en_IN',
        'en_IE',
        'en_MT',
        'en_NZ',
        'en_PH',
        'en_SG',
        'en_ZA',
        'en_GB',
        'en_US',
        'et_EE',
        'fi_FI',
        'fr_BE',
        'fr_CA',
        'fr_FR',
        'fr_LU',
        'fr_CH',
        'de_AT',
        'de_DE',
        'de_LU',
        'de_CH',
        'el_CY',
        'el_GR',
        'hu_HU',
        'is_IS',
        'id_ID',
        'it_IT',
        'it_CH',
        'ja_JP',
        'ko_KR',
        'lv_LV',
        'lt_LT',
        'mk_MK',
        'ms_MY',
        'nb_NO',
        'pl_PL',
        'pt_BR',
        'pt_PT',
        'ro_RO',
        'sr_BA',
        'sr_ME',
        'sr_RS',
        'sk_SK',
        'sl_SI',
        'es_AR',
        'es_BO',
        'es_CL',
        'es_CO',
        'es_CR',
        'es_DO',
        'es_EC',
        'es_SV',
        'es_GT',
        'es_HN',
        'es_MX',
        'es_NI',
        'es_PA',
        'es_PY',
        'es_PE',
        'es_PR',
        'es_US',
        'es_UY',
        'es_VE',
        'sv_SE',
        'th_TH',
        'tr_TR',
        'uk_UA',
        'vi_VN',
    ];

    /**
     * @var array<string,string>
     */
    private const CUSTOMER_LOCALE_DEFAULTS = [
        'ar' => 'ar',
        'bg' => 'bg_BG',
        'cs' => 'cs_CZ',
        'da' => 'da_DK',
        'de' => 'de_DE',
        'el' => 'el_GR',
        'en' => 'en_GB',
        'es' => 'es_ES',
        'et' => 'et_EE',
        'fi' => 'fi_FI',
        'fr' => 'fr_FR',
        'he' => 'he_IL',
        'hr' => 'hr_HR',
        'hu' => 'hu_HU',
        'id' => 'id_ID',
        'is' => 'is_IS',
        'it' => 'it_IT',
        'ja' => 'ja_JP',
        'ko' => 'ko_KR',
        'lt' => 'lt_LT',
        'lv' => 'lv_LV',
        'mk' => 'mk_MK',
        'ms' => 'ms_MY',
        'nb' => 'nb_NO',
        'nl' => 'nl_NL',
        'pl' => 'pl_PL',
        'pt' => 'pt_PT',
        'ro' => 'ro_RO',
        'sk' => 'sk_SK',
        'sl' => 'sl_SI',
        'sq' => 'sq_AL',
        'sr' => 'sr_RS',
        'sv' => 'sv_SE',
        'th' => 'th_TH',
        'tr' => 'tr_TR',
        'uk' => 'uk_UA',
        'vi' => 'vi_VN',
    ];

    /**
     * @var array<string,string>
     */
    private const CUSTOMER_LOCALE_ALIASES = [
        'in' => 'id',
        'no' => 'nb',
    ];

    /**
     * @return array{api_key:string,api_key_validation:string,debug:int,locale:string}
     */
    public function all(): array
    {
        $stored = get_option(self::OPTION_KEY, []);

        if (! is_array($stored)) {
            $stored = [];
        }

        return [
            'account_identity' => isset($stored['account_identity']) ? (string) $stored['account_identity'] : '',
            'api_key'      => $this->stored_api_key($stored),
            'api_key_validation' => isset($stored['api_key_validation'])
                ? (string) $stored['api_key_validation']
                : '',
            'debug'        => empty($stored['debug']) ? 0 : 1,
            'locale'       => $this->sanitize_locale(
                array_key_exists('locale', $stored) ? (string) $stored['locale'] : self::DEFAULT_CUSTOMER_LOCALE
            ),
        ];
    }

    /**
     * @return string[]
     */
    public function get_global_form_ids(): array
    {
        $stored = get_option(self::GLOBAL_FORMS_KEY, []);

        if (! is_array($stored)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', array_filter($stored, 'is_string'))));
    }

    /**
     * @param string[] $formIds
     */
    public function set_global_form_ids(array $formIds): void
    {
        $clean = array_values(array_unique(array_filter(array_map(
            static fn ($id): string => sanitize_text_field(trim((string) $id)),
            $formIds
        ))));

        update_option(self::GLOBAL_FORMS_KEY, $clean);
    }

    public function register(): void
    {
        register_setting('maildroppa_settings_group', self::OPTION_KEY, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
            'default'           => [],
            'show_in_rest'      => false,
        ]);

        // Own group so the uninstall choice can be saved without submitting (or having) an API key.
        register_setting('maildroppa_uninstall_group', self::UNINSTALL_CLEANUP_OPTION, [
            'type'              => 'boolean',
            'sanitize_callback' => [$this, 'sanitize_uninstall_cleanup'],
            'default'           => false,
            'show_in_rest'      => false,
        ]);
    }

    /**
     * @param mixed $value
     */
    public function sanitize_uninstall_cleanup($value): bool
    {
        $cleanupRequested = ! empty($value);

        if (! $cleanupRequested) {
            return false;
        }

        $subscriptions = get_option(Account_Webhook_Subscriptions::OPTION_KEY, []);
        $reconciliationItems = get_option(Account_Webhook_Subscriptions::RECONCILIATION_OPTION_KEY, []);

        if ((is_array($subscriptions) && $subscriptions !== [])
            || (is_array($reconciliationItems) && $reconciliationItems !== [])) {
            add_settings_error(
                self::UNINSTALL_CLEANUP_OPTION,
                'maildroppa_disconnect_webhooks_first',
                __('Disable and reconcile all Maildroppa account webhooks before enabling complete uninstall cleanup.', 'maildroppa'),
                'error'
            );

            return false;
        }

        return true;
    }

    public function remove_data_on_uninstall(): bool
    {
        return (bool) get_option(self::UNINSTALL_CLEANUP_OPTION, false);
    }

    /**
     * @param mixed $input
     * @return array{api_key:string,api_key_validation:string,debug:int,locale:string}
     */
    public function sanitize($input): array
    {
        $existing = $this->all();
        $stored = get_option(self::OPTION_KEY, []);
        $stored = is_array($stored) ? $stored : [];

        if (! self::encryption_key_is_valid()) {
            add_settings_error(self::OPTION_KEY, 'maildroppa_encryption_key_invalid',
                __('Restore or reset the damaged encryption key first, then connect again.', 'maildroppa'), 'error');
            return $stored;
        }

        if (! is_array($input)) {
            add_settings_error(
                self::OPTION_KEY,
                'maildroppa_settings_invalid_type',
                __('Maildroppa settings must be submitted as fields.', 'maildroppa'),
                'error'
            );

            return $this->storage_payload(
                $existing['api_key'],
                $existing['api_key_validation'],
                $existing['debug'],
                $existing['locale']
            );
        }

        if (array_key_exists('api_key', $input) && (! is_string($input['api_key']) || preg_match('/[\x00-\x1F\x7F]/', $input['api_key']) === 1)) {
            add_settings_error(
                self::OPTION_KEY,
                'maildroppa_api_key_invalid_type',
                __('API key must be a string.', 'maildroppa'),
                'error'
            );

            return $this->storage_payload(
                $existing['api_key'],
                $existing['api_key_validation'],
                $existing['debug'],
                $existing['locale']
            );
        }

        $apiKeyTouched = ! empty($input['api_key_touched']);
        $submittedApiKey = array_key_exists('api_key', $input) ? $input['api_key'] : '';
        $apiKey = $submittedApiKey;
        $apiKeyValidation = $existing['api_key_validation'];
        $accountIdentity = $existing['account_identity'];

        if (! empty($input['clear_api_key'])) {
            $apiKey = '';
            $apiKeyValidation = '';
        } elseif ($apiKey === '' && ! $apiKeyTouched) {
            $apiKey = $existing['api_key'];
        } elseif ($apiKey === '') {
            $apiKeyValidation = '';
        }

        if (array_key_exists('locale', $input) && ! is_string($input['locale'])) {
            add_settings_error(self::OPTION_KEY, 'maildroppa_locale_invalid', __('Locale must be a string.', 'maildroppa'), 'error');
            return $this->storage_payload($existing['api_key'], $existing['api_key_validation'], $existing['debug'], $existing['locale']);
        }
        $locale = isset($input['locale']) ? $this->sanitize_locale($input['locale']) : $existing['locale'];
        $debug  = array_key_exists('debug', $input) ? (empty($input['debug']) ? 0 : 1) : $existing['debug'];

        if (
            empty($input['clear_api_key'])
            && $submittedApiKey !== ''
        ) {
            $apiKeyConnectionResult = $this->api_key_connection_result($apiKey);

            if (empty($apiKeyConnectionResult['ok'])) {
                add_settings_error(
                    self::OPTION_KEY,
                    'maildroppa_api_key_invalid',
                    $this->invalid_api_key_message($apiKeyConnectionResult),
                    'error'
                );

                return $this->storage_payload(
                    $existing['api_key'],
                    $existing['api_key_validation'],
                    $debug,
                    $locale
                );
            }

            $apiKeyValidation = $this->api_key_validation($apiKey);
            $accountIdentity = $apiKeyConnectionResult['accountIdentity'];
        }

        if (! $apiKeyTouched && empty($input['clear_api_key']) && $this->stored_api_key_is_unreadable($stored)) {
            return [
                'account_identity'   => $existing['account_identity'],
                'api_key'            => (string) $stored['api_key'],
                'api_key_validation' => isset($stored['api_key_validation']) ? (string) $stored['api_key_validation'] : '',
                'debug'              => $debug === 1 ? 1 : 0,
                'locale'             => $this->sanitize_locale($locale),
            ];
        }

        return $this->storage_payload($apiKey, $apiKeyValidation, $debug, $locale, $accountIdentity);
    }

    public function get_api_key(): string
    {
        return $this->all()['api_key'];
    }

    /**
     * @return array<string,mixed>
     */
    public function connect_api_key(string $apiKey): array
    {
        if (! self::encryption_key_is_valid()) {
            return $this->account_connection_error(409, __('Restore or reset the damaged encryption key first, then connect again.', 'maildroppa'));
        }
        $connectionResult = $this->api_key_connection_result($apiKey);

        if (empty($connectionResult['ok'])) {
            return $connectionResult;
        }

        $current = $this->all();

        $this->persist_settings(
            $apiKey,
            $this->api_key_validation($apiKey),
            $current['debug'],
            $current['locale'],
            $connectionResult['accountIdentity']
        );

        return $connectionResult;
    }

    public function clear_api_key(): void
    {
        $current = $this->all();

        $this->persist_settings('', '', $current['debug'], $current['locale']);
        delete_option('maildroppa_connected_account');
    }

    public function has_api_key(): bool
    {
        $stored = get_option(self::OPTION_KEY, []);

        return is_array($stored) && isset($stored['api_key']) && (string) $stored['api_key'] !== '';
    }

    public function has_unreadable_api_key(): bool
    {
        $stored = get_option(self::OPTION_KEY, []);

        return is_array($stored) && $this->stored_api_key_is_unreadable($stored);
    }

    public function has_valid_api_key(): bool
    {
        if (! self::encryption_key_is_valid()) {
            return false;
        }
        $current = $this->all();

        if ($current['api_key'] === '' || $current['api_key_validation'] === '' || $current['account_identity'] === '') {
            return false;
        }

        return hash_equals(
            $this->api_key_validation($current['api_key']),
            $current['api_key_validation']
        );
    }

    public function invalidate_api_key(): void
    {
        $current = $this->all();

        $this->persist_settings(
            $current['api_key'],
            '',
            $current['debug'],
            $current['locale']
        );
    }

    public function debug_enabled(): bool
    {
        return $this->all()['debug'] === 1;
    }

    public function get_customer_locale(): string
    {
        return $this->all()['locale'];
    }

    public function set_customer_locale(string $locale): string
    {
        $current = $this->all();
        $cleanLocale = $this->sanitize_locale($locale);

        $stored = get_option(self::OPTION_KEY, []);
        if (is_array($stored) && $this->stored_api_key_is_unreadable($stored)) {
            $stored['locale'] = $cleanLocale;
            $stored['debug'] = $current['debug'];
            update_option(self::OPTION_KEY, $stored);

            return $cleanLocale;
        }

        $this->persist_settings(
            $current['api_key'],
            $current['api_key_validation'],
            $current['debug'],
            $cleanLocale
        );

        return $cleanLocale;
    }

    /**
     * @return string[]
     */
    public function customer_locale_options(): array
    {
        return self::CUSTOMER_LOCALES;
    }

    public function masked_api_key(): string
    {
        if ($this->has_unreadable_api_key()) {
            return '********';
        }

        $key = $this->get_api_key();

        if ($key === '') {
            return '';
        }

        if (strlen($key) <= 8) {
            return str_repeat('*', strlen($key));
        }

        return substr($key, 0, 4) . str_repeat('*', strlen($key) - 8) . substr($key, -4);
    }

    public function get_api_base_url(): string
    {
        $url = '';

        if (defined('MAILDROPPA_API_BASE_URL') && is_string(MAILDROPPA_API_BASE_URL)) {
            $url = MAILDROPPA_API_BASE_URL;
        }

        if ($url === '') {
            $env = getenv('MAILDROPPA_API_BASE_URL');
            if (is_string($env)) {
                $url = $env;
            }
        }

        if ($url === '') {
            $url = (string) apply_filters('maildroppa_api_base_url', 'https://api.maildroppa.com');
        }

        if ($url === '') {
            $url = 'https://api.maildroppa.com';
        }

        return untrailingslashit($url);
    }

    public function get_public_form_base_url(): string
    {
        $url = '';

        if (defined('MAILDROPPA_PUBLIC_FORM_BASE_URL') && is_string(MAILDROPPA_PUBLIC_FORM_BASE_URL)) {
            $url = MAILDROPPA_PUBLIC_FORM_BASE_URL;
        }

        if ($url === '') {
            $env = getenv('MAILDROPPA_PUBLIC_FORM_BASE_URL');
            if (is_string($env)) {
                $url = $env;
            }
        }

        if ($url === '') {
            $url = (string) apply_filters('maildroppa_public_form_base_url', 'https://form.maildroppa.com');
        }

        if ($url === '') {
            $url = 'https://form.maildroppa.com';
        }

        return untrailingslashit($url);
    }

    public function get_app_base_url(): string
    {
        $url = '';

        if (defined('MAILDROPPA_APP_BASE_URL') && is_string(MAILDROPPA_APP_BASE_URL)) {
            $url = MAILDROPPA_APP_BASE_URL;
        }

        if ($url === '') {
            $env = getenv('MAILDROPPA_APP_BASE_URL');
            if (is_string($env)) {
                $url = $env;
            }
        }

        if ($url === '') {
            $url = (string) apply_filters('maildroppa_app_base_url', 'https://app.maildroppa.com');
        }

        if ($url === '') {
            $url = 'https://app.maildroppa.com';
        }

        return untrailingslashit($url);
    }

    public function get_public_form_loader_url(): string
    {
        $defaultUrl = $this->get_public_form_base_url() . '/md-form-loader.js';
        $url = (string) apply_filters('maildroppa_public_form_loader_url', $defaultUrl);

        if ($url === '') {
            $url = $defaultUrl;
        }

        return $url;
    }

    public static function ensure_defaults(): void
    {
        self::ensure_encryption_key();

        $settings = new self();
        $current  = get_option(self::OPTION_KEY, null);

        if (! is_array($current)) {
            add_option(self::OPTION_KEY, $settings->storage_payload('', '', 0, self::DEFAULT_CUSTOMER_LOCALE));
        }
    }

    public static function encryption_available(): bool
    {
        return function_exists('openssl_cipher_iv_length')
            && function_exists('openssl_encrypt')
            && function_exists('openssl_decrypt');
    }

    public static function encryption_key_is_valid(): bool
    {
        $encodedKey = get_option(self::ENCRYPTION_KEY_OPTION, '');
        if (! is_string($encodedKey)) {
            return false;
        }
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Validate stored installation key material.
        $key = base64_decode($encodedKey, true);
        return is_string($key) && strlen($key) === 32;
    }

    public function reset_damaged_encryption_key(): void
    {
        if (self::encryption_key_is_valid()) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded by REST; escaped by the admin renderer.
            throw new \UnexpectedValueException(__('The encryption key is intact. It does not need to be reset.', 'maildroppa'));
        }
        if (get_option(WooCommerce_Connection::OPTION_KEY, []) !== []) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded by REST; escaped by the admin renderer.
            throw new \UnexpectedValueException(__('The local encryption key is missing or damaged. Your forms, queued events and encrypted credentials have been preserved. Restore the original key from a backup to recover existing credentials.', 'maildroppa'));
        }
        if (get_option(Account_Webhook_Subscriptions::OPTION_KEY, []) !== []
            || get_option(Account_Webhook_Subscriptions::RECONCILIATION_OPTION_KEY, []) !== []) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded by REST; escaped by the admin renderer.
            throw new \UnexpectedValueException(__('Restore the original encryption key from a backup. Account webhooks still depend on it, so it cannot be replaced here.', 'maildroppa'));
        }
        $this->ensure_encryption_available();
        $current = $this->all();
        // The administrator explicitly discards only the unusable API credential; account ownership stays bound.
        $this->persist_settings('', '', $current['debug'], $current['locale']);
        delete_option('maildroppa_connected_account');
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Store new random installation key material after explicit recovery.
        $encodedKey = base64_encode(random_bytes(32));
        update_option(self::ENCRYPTION_KEY_OPTION, $encodedKey, false);
        if (get_option(self::ENCRYPTION_KEY_OPTION) !== $encodedKey) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded by REST; escaped by the admin renderer.
            throw new \RuntimeException(__('The replacement encryption key could not be stored.', 'maildroppa'));
        }
    }

    public static function site_encryption_key(): string
    {
        $encodedKey = get_option(self::ENCRYPTION_KEY_OPTION, '');

        if (! is_string($encodedKey) || $encodedKey === '') {
            throw new \RuntimeException('Maildroppa encryption key is missing. Reconnect Maildroppa from the plugin settings.');
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Base64 decodes random installation key material.
        $key = base64_decode($encodedKey, true);

        if (! is_string($key) || strlen($key) !== 32) {
            throw new \RuntimeException('Maildroppa encryption key is invalid. Reconnect Maildroppa from the plugin settings.');
        }

        return $key;
    }

    private static function ensure_encryption_key(): void
    {
        if (! self::encryption_available()) {
            return;
        }

        $storedKey = get_option(self::ENCRYPTION_KEY_OPTION, null);
        if ($storedKey !== null
            || (new self())->has_api_key()
            || get_option(Account_Webhook_Subscriptions::OPTION_KEY, []) !== []
            || get_option(Account_Webhook_Subscriptions::RECONCILIATION_OPTION_KEY, []) !== []) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Base64 transports random installation key material in a WordPress option.
        add_option(self::ENCRYPTION_KEY_OPTION, base64_encode(random_bytes(32)), '', false);
    }

    /**
     * @param array<string,mixed> $stored
     */
    private function stored_api_key(array $stored): string
    {
        $storedApiKey = isset($stored['api_key']) ? (string) $stored['api_key'] : '';

        if ($storedApiKey === '') {
            return '';
        }

        if (! str_starts_with($storedApiKey, 'maildroppa-key:v')) {
            return $storedApiKey;
        }

        if (! $this->api_key_is_encrypted($storedApiKey) || ! self::encryption_key_is_valid()) {
            return '';
        }

        $decrypted = $this->decrypt_api_key($storedApiKey);

        if ($decrypted === '') {
            return '';
        }

        $normalizedApiKey = $decrypted;

        while ($this->encrypted_storage_api_key($normalizedApiKey)) {
            $normalizedApiKey = $this->decrypt_api_key($normalizedApiKey);
        }

        return $normalizedApiKey;
    }

    /**
     * @param array<string,mixed> $stored
     */
    private function stored_api_key_is_unreadable(array $stored): bool
    {
        $storedApiKey = isset($stored['api_key']) ? (string) $stored['api_key'] : '';

        return $storedApiKey !== ''
            && str_starts_with($storedApiKey, 'maildroppa-key:v')
            && $this->stored_api_key($stored) === '';
    }

    /**
     * @return array{api_key:string,api_key_validation:string,debug:int,locale:string}
     */
    private function storage_payload(string $apiKey, string $apiKeyValidation, int $debug, string $locale, ?string $accountIdentity = null): array
    {
        return [
            'account_identity' => $accountIdentity ?? $this->account_identity(),
            'api_key' => $this->storage_api_key_value($apiKey),
            'api_key_validation' => $apiKey === '' ? '' : $apiKeyValidation,
            'debug'   => $debug === 1 ? 1 : 0,
            'locale'  => $this->sanitize_locale($locale),
        ];
    }

    private function api_key_is_encrypted(string $apiKey): bool
    {
        return str_starts_with($apiKey, self::API_KEY_ENCRYPTION_PREFIX);
    }

    private function encrypted_storage_api_key(string $apiKey): bool
    {
        return $this->api_key_is_encrypted($apiKey) && $this->decrypt_api_key($apiKey) !== '';
    }

    private function storage_api_key_value(string $apiKey): string
    {
        if ($apiKey === '') {
            return '';
        }

        if ($this->encrypted_storage_api_key($apiKey)) {
            return $apiKey;
        }

        return $this->encrypt_api_key($apiKey);
    }

    private function encrypt_api_key(string $apiKey): string
    {
        $this->ensure_encryption_available();
        $ivLength = openssl_cipher_iv_length(self::API_KEY_ENCRYPTION_CIPHER);

        if (! is_int($ivLength) || $ivLength < 1) {
            throw new \RuntimeException('Maildroppa API key encryption is not available on this server.');
        }

        $initializationVector = random_bytes($ivLength);
        $authenticationTag = '';
        $encryptedApiKey = openssl_encrypt(
            $apiKey,
            self::API_KEY_ENCRYPTION_CIPHER,
            $this->api_key_encryption_key(),
            OPENSSL_RAW_DATA,
            $initializationVector,
            $authenticationTag,
            '',
            self::API_KEY_ENCRYPTION_TAG_BYTES
        );

        if (! is_string($encryptedApiKey) || strlen($authenticationTag) !== self::API_KEY_ENCRYPTION_TAG_BYTES) {
            throw new \RuntimeException('Maildroppa API key encryption failed.');
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Base64 transports authenticated ciphertext in a WordPress option.
        return self::API_KEY_ENCRYPTION_PREFIX . base64_encode($initializationVector . $authenticationTag . $encryptedApiKey);
    }

    private function decrypt_api_key(string $storedApiKey): string
    {
        if (! self::encryption_available()) {
            return '';
        }

        $encodedPayload = substr($storedApiKey, strlen(self::API_KEY_ENCRYPTION_PREFIX));
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Base64 decodes authenticated ciphertext from a WordPress option.
        $payload = base64_decode($encodedPayload, true);

        if (! is_string($payload)) {
            return '';
        }

        $ivLength = openssl_cipher_iv_length(self::API_KEY_ENCRYPTION_CIPHER);

        if (! is_int($ivLength) || $ivLength < 1) {
            return '';
        }

        $minimumPayloadLength = $ivLength + self::API_KEY_ENCRYPTION_TAG_BYTES + 1;

        if (strlen($payload) < $minimumPayloadLength) {
            return '';
        }

        $initializationVector = substr($payload, 0, $ivLength);
        $authenticationTag = substr($payload, $ivLength, self::API_KEY_ENCRYPTION_TAG_BYTES);
        $encryptedApiKey = substr($payload, $ivLength + self::API_KEY_ENCRYPTION_TAG_BYTES);
        $decryptedApiKey = openssl_decrypt(
            $encryptedApiKey,
            self::API_KEY_ENCRYPTION_CIPHER,
            $this->api_key_encryption_key(),
            OPENSSL_RAW_DATA,
            $initializationVector,
            $authenticationTag
        );

        return is_string($decryptedApiKey) ? $decryptedApiKey : '';
    }

    private function api_key_encryption_key(): string
    {
        return self::site_encryption_key();
    }

    private function api_key_validation(string $apiKey): string
    {
        return self::API_KEY_VALIDATION_PREFIX . hash_hmac(
            'sha256',
            $this->get_api_base_url() . "\0" . $apiKey,
            self::site_encryption_key()
        );
    }

    private function ensure_encryption_available(): void
    {
        if (! self::encryption_available()) {
            throw new \RuntimeException('Maildroppa requires the PHP OpenSSL extension to protect API keys and webhook secrets.');
        }
    }

    private function persist_settings(string $apiKey, string $apiKeyValidation, int $debug, string $locale, ?string $accountIdentity = null): void
    {
        $this->persist_storage_payload($this->storage_payload($apiKey, $apiKeyValidation, $debug, $locale, $accountIdentity));
    }

    /**
     * @param array{api_key:string,api_key_validation:string,debug:int,locale:string} $payload
     */
    private function persist_storage_payload(array $payload): void
    {
        $sanitizeFilter = [$this, 'sanitize'];
        $sanitizeFilterRemoved = remove_filter('sanitize_option_' . self::OPTION_KEY, $sanitizeFilter);

        update_option(self::OPTION_KEY, $payload);

        if ($sanitizeFilterRemoved) {
            add_filter('sanitize_option_' . self::OPTION_KEY, $sanitizeFilter);
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function account_identity(): string
    {
        $stored = get_option(self::OPTION_KEY, []);
        return is_array($stored) && isset($stored['account_identity']) ? (string) $stored['account_identity'] : '';
    }

    public function has_account_data(): bool
    {
        if ($this->account_identity() === '' && $this->get_api_key() === '') {
            return false;
        }
        global $wpdb;
        WordPress_Event_Deliveries::ensure_installed();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Account changes must include every outstanding local delivery.
        $deliveryCount = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . 'maildroppa_event_deliveries'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Account-bound configurations include trashed forms and an inactive Contact Form 7 plugin.
        $contactFormCount = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE meta_key IN (%s, %s)', $wpdb->postmeta, Contact_Form_Signups::META_KEY, WPForms_Signups::META_KEY));
        return $deliveryCount > 0
            || get_option(self::GLOBAL_FORMS_KEY, []) !== []
            || get_option(Form_Display_Rules::OPTION_KEY, []) !== []
            || $contactFormCount > 0
            || get_option(WordPress_Signup_Forms::OPTION_KEY, []) !== []
            || get_option(Account_Webhook_Subscriptions::OPTION_KEY, []) !== []
            || get_option(Account_Webhook_Subscriptions::RECONCILIATION_OPTION_KEY, []) !== []
            || get_option(WooCommerce_Connection::OPTION_KEY, []) !== []
            || get_option(WooCommerce_Signups::OPTION_KEY, []) !== []
            || (new WordPress_User_Event_Settings())->all()['events'] !== [];
    }

    /** @return array{nativeForms:int,globalForms:int,displayRules:int,contactForms:int,deliveries:int,webhooks:int} */
    public function local_account_data_counts(): array
    {
        global $wpdb;
        WordPress_Event_Deliveries::ensure_installed();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only counts for the explicit local-removal confirmation.
        $deliveries = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . 'maildroppa_event_deliveries'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Include configurations of trashed contact forms too.
        $contactForms = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE meta_key IN (%s, %s)', $wpdb->postmeta, Contact_Form_Signups::META_KEY, WPForms_Signups::META_KEY));
        return [
            'nativeForms' => count(get_option(WordPress_Signup_Forms::OPTION_KEY, [])),
            'globalForms' => count($this->get_global_form_ids()),
            'displayRules' => count(get_option(Form_Display_Rules::OPTION_KEY, [])),
            'contactForms' => $contactForms,
            'deliveries' => $deliveries,
            'webhooks' => count(get_option(Account_Webhook_Subscriptions::OPTION_KEY, [])),
        ];
    }

    /**
     * Removes the previous account's local data after an explicit confirmation, without contacting Maildroppa.
     * Remote webhook subscriptions are not revoked; remove them in Maildroppa to stop delivery attempts.
     *
     * @return array{nativeForms:int,globalForms:int,deliveries:int,webhookSubscriptions:int}
     */
    public function discard_local_account_data(): array
    {
        global $wpdb;
        WordPress_Event_Deliveries::ensure_installed();

        WooCommerce_Checkouts::revoke_access();
        $nativeForms = get_option(WordPress_Signup_Forms::OPTION_KEY, []);
        $webhookSubscriptions = get_option(Account_Webhook_Subscriptions::OPTION_KEY, []);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Explicitly confirmed removal of the previous account's queue.
        $deliveries = $wpdb->query($wpdb->prepare('DELETE FROM %i', $wpdb->prefix . 'maildroppa_event_deliveries'));
        if ($deliveries === false) {
            throw new \RuntimeException('Maildroppa event deliveries could not be removed.');
        }
        $removed = [
            'nativeForms'          => is_array($nativeForms) ? count($nativeForms) : 0,
            'globalForms'          => count($this->get_global_form_ids()),
            'deliveries'           => $deliveries,
            'webhookSubscriptions' => is_array($webhookSubscriptions) ? count($webhookSubscriptions) : 0,
        ];

        foreach ([
            WordPress_Signup_Forms::OPTION_KEY,
            self::GLOBAL_FORMS_KEY,
            Form_Display_Rules::OPTION_KEY,
            Website_Signups::OPTION_KEY,
            WordPress_User_Event_Settings::OPTION_KEY,
            WordPress_User_Events::UNDELIVERED_EVENT_OPTION_KEY,
            Account_Webhook_Subscriptions::OPTION_KEY,
            Account_Webhook_Subscriptions::RECONCILIATION_OPTION_KEY,
            Hosted_Signup_Forms::CACHE_OPTION_KEY,
            WooCommerce_Connection::OPTION_KEY,
            WooCommerce_Signups::OPTION_KEY,
        ] as $optionName) {
            delete_option($optionName);
        }

        delete_post_meta_by_key(Contact_Form_Signups::META_KEY);
        delete_post_meta_by_key(WPForms_Signups::META_KEY);
        wp_clear_scheduled_hook(WooCommerce_Connection::CRON_HOOK);

        $stored = get_option(self::OPTION_KEY, []);
        if (is_array($stored)) {
            $stored['account_identity'] = '';
            $this->persist_storage_payload($stored);
        }

        return $removed;
    }

    /** @return array<string,mixed> */
    private function account_connection_error(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'data' => null, 'error' => ['message' => $message, 'validationErrors' => []]];
    }

    /** @return array<string,mixed> */
    private function api_key_connection_result(string $apiKey): array
    {
        $apiClient = new Api_Client($this);

        $result = $apiClient->connection_test_with_api_key($apiKey);
        if (empty($result['ok'])) {
            return $result;
        }
        $account = $apiClient->account_with_api_key($apiKey);
        if (empty($account['ok'])) {
            return $account;
        }
        $accountId = $account['data']['accountId'] ?? null;
        if (! is_string($accountId) || ! wp_is_uuid($accountId)) {
            return $this->account_connection_error(502, __('Maildroppa did not return a valid account identity.', 'maildroppa'));
        }
        $identity = hash('sha256', $this->get_api_base_url() . "\n" . $accountId);
        $previousIdentity = $this->account_identity();
        if ($previousIdentity === '' && $this->get_api_key() !== '' && $this->has_account_data()) {
            // Identify existing configuration through its original key, never through the candidate key.
            $previousAccount = $apiClient->account_with_api_key($this->get_api_key());
            if (! empty($previousAccount['ok']) && ($previousAccount['data']['accountId'] ?? null) === $accountId) {
                $previousIdentity = $identity;
            }
        }
        if ($identity !== $previousIdentity && ($previousIdentity !== '' || $this->get_api_key() !== '') && $this->has_account_data()) {
            return $this->account_connection_error(409, __('This site still has forms, events or webhooks belonging to its previous Maildroppa account. Reconnect that account to remove its forms, disable its integrations, and deliver or delete its queued events before switching accounts.', 'maildroppa'));
        }
        if ($identity !== $previousIdentity || $this->get_api_key() === '') {
            update_option('maildroppa_connected_account', ['identity' => $identity, 'connectedAt' => gmdate('c')], false);
        }
        $result['accountIdentity'] = $identity;
        return $result;
    }

    /**
     * @param array<string,mixed> $apiKeyConnectionResult
     */
    private function invalid_api_key_message(array $apiKeyConnectionResult): string
    {
        $status = isset($apiKeyConnectionResult['status']) ? (int) $apiKeyConnectionResult['status'] : 0;

        return match (true) {
            $status === 401 => Translations::text('apiKeyInvalid'),
            $status === 409 || $status === 428 => (string) $apiKeyConnectionResult['error']['message'],
            $status === 403 => __('The API key does not have permission to connect this site.', 'maildroppa'),
            $status === 429 => __('Maildroppa temporarily rate-limited the connection check. Try again in a moment.', 'maildroppa'),
            $status >= 500  => __('Maildroppa could not be reached. The existing connection was not changed.', 'maildroppa'),
            default         => Translations::text('requestFailed'),
        };
    }

    private function sanitize_locale(string $locale): string
    {
        $clean = $this->normalize_wordpress_locale_input($locale);

        if ($clean === '') {
            return '';
        }

        if (in_array($clean, self::CUSTOMER_LOCALES, true)) {
            return $clean;
        }

        $parts = explode('_', $clean);
        $language = $parts[0] ?? '';

        if ($language === '') {
            return '';
        }

        if (isset(self::CUSTOMER_LOCALE_DEFAULTS[$language])) {
            return self::CUSTOMER_LOCALE_DEFAULTS[$language];
        }

        foreach (self::CUSTOMER_LOCALES as $customerLocale) {
            if (strtolower(explode('_', $customerLocale)[0]) === $language) {
                return $customerLocale;
            }
        }

        return '';
    }

    private function normalize_wordpress_locale_input(string $locale): string
    {
        $clean = str_replace('-', '_', sanitize_text_field(trim($locale)));

        if ($clean === '') {
            return '';
        }

        $parts    = explode('_', $clean);
        $language = strtolower($parts[0] ?? '');
        $region   = strtoupper($parts[1] ?? '');

        if ($language === '') {
            return '';
        }

        if (isset(self::CUSTOMER_LOCALE_ALIASES[$language])) {
            $language = self::CUSTOMER_LOCALE_ALIASES[$language];
        }

        if ($region === '') {
            return $language;
        }

        return $language . '_' . $region;
    }
}
