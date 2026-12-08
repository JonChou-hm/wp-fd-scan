<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Stored storage destinations. Non-secret settings are stored as-is; passwords/keys and
 * OAuth tokens are stored encrypted.
 *
 * Destination shape: id, type, name, enabled, keep, settings[], secrets (encrypted), token (encrypted)
 */
final class SWPB_Destinations
{
    public const OPTION = 'swpb_destinations';

    private SWPB_Crypto $crypto;

    public function __construct(SWPB_Crypto $crypto)
    {
        $this->crypto = $crypto;
    }

    /**
     * @return array<string, class-string<SWPB_Storage>>
     */
    public static function types(): array
    {
        return [
            'dropbox' => SWPB_Storage_Dropbox::class,
            'gdrive' => SWPB_Storage_Gdrive::class,
            's3' => SWPB_Storage_S3::class,
            'ftp' => SWPB_Storage_Ftp::class,
            'onedrive' => SWPB_Storage_Onedrive::class,
        ];
    }

    public static function class_for(string $type): ?string
    {
        $types = self::types();
        return $types[$type] ?? null;
    }

    public function all(): array
    {
        wp_cache_delete(self::OPTION, 'options');
        $items = get_option(self::OPTION, []);
        return is_array($items) ? $items : [];
    }

    public function get(string $id): ?array
    {
        $all = $this->all();
        return isset($all[$id]) && is_array($all[$id]) ? $all[$id] : null;
    }

    public function delete(string $id): void
    {
        $all = $this->all();
        unset($all[$id]);
        update_option(self::OPTION, $all, false);
    }

    /**
     * Create or update a destination from form input. Secret fields left empty keep their stored value.
     */
    public function save_from_input(string $id, string $type, array $input): array
    {
        $class = self::class_for($type);
        if ($class === null) {
            throw new SWPB_Exception(esc_html(__('Unknown storage type.', 'seljebackup')));
        }

        $existing = $id !== '' ? $this->get($id) : null;
        if ($existing && $existing['type'] !== $type) {
            $existing = null;
        }

        $dest = $existing ?: [
            'id' => strtolower(wp_generate_password(10, false, false)),
            'type' => $type,
            'settings' => [],
            'secrets' => '',
            'token' => '',
        ];

        $dest['name'] = sanitize_text_field((string)($input['name'] ?? '')) ?: $class::label();
        $dest['enabled'] = !empty($input['enabled']);
        $dest['keep'] = max(0, min(1000, (int)($input['keep'] ?? 10)));

        $secrets = $this->secrets($dest);
        $credentials_changed = false;
        foreach ($class::fields() as $key => $field) {
            $raw = $input['field_' . $key] ?? null;
            switch ($field['type']) {
                case 'secret':
                    $value = trim((string)$raw);
                    if ($value !== '') {
                        if (!SWPB_Crypto::is_available()) {
                            throw new SWPB_Exception(esc_html(__('This server cannot encrypt passwords (sodium/OpenSSL missing), so they cannot be stored safely.', 'seljebackup')));
                        }
                        $credentials_changed = $credentials_changed || ($secrets[$key] ?? '') !== $value;
                        $secrets[$key] = $value;
                    }
                    break;
                case 'checkbox':
                    $dest['settings'][$key] = !empty($raw);
                    break;
                case 'number':
                    $dest['settings'][$key] = (string)max(0, (int)$raw);
                    break;
                case 'select':
                    $value = sanitize_text_field((string)$raw);
                    $dest['settings'][$key] = isset($field['options'][$value]) ? $value : (string)($field['default'] ?? '');
                    break;
                default:
                    $value = trim(sanitize_text_field((string)$raw));
                    if (in_array($key, ['client_id', 'app_key'], true) && ($dest['settings'][$key] ?? '') !== $value) {
                        $credentials_changed = true;
                    }
                    $dest['settings'][$key] = $value;
            }
        }
        $dest['secrets'] = $secrets ? $this->crypto->encrypt_array($secrets) : '';

        // New app credentials invalidate an existing connection.
        if ($existing && $credentials_changed && $class::uses_oauth()) {
            $dest['token'] = '';
        }

        $all = $this->all();
        $all[$dest['id']] = $dest;
        update_option(self::OPTION, $all, false);
        return $dest;
    }

    public function secrets(array $dest): array
    {
        return $this->crypto->decrypt_array((string)($dest['secrets'] ?? ''));
    }

    public function token(array $dest): array
    {
        return $this->crypto->decrypt_array((string)($dest['token'] ?? ''));
    }

    public function set_token(string $id, array $token): void
    {
        $all = $this->all();
        if (!isset($all[$id])) {
            return;
        }
        $all[$id]['token'] = $token ? $this->crypto->encrypt_array($token) : '';
        update_option(self::OPTION, $all, false);
    }

    public function update_settings(string $id, array $values): void
    {
        $all = $this->all();
        if (!isset($all[$id])) {
            return;
        }
        $all[$id]['settings'] = array_merge((array)$all[$id]['settings'], $values);
        update_option(self::OPTION, $all, false);
    }

    public function adapter(array $dest): SWPB_Storage
    {
        $class = self::class_for((string)$dest['type']);
        if ($class === null) {
            throw new SWPB_Exception(esc_html(__('Unknown storage type.', 'seljebackup')));
        }
        return new $class($dest, $this);
    }
}
