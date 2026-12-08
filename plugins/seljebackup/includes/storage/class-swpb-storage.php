<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Backups stream multi-gigabyte files with seek/append/resume, which WP_Filesystem does not support. All paths are inside the plugin's protected backup folder or files being backed up.

/**
 * Base class for a storage destination (Google Drive, S3, FTP, …).
 *
 * Uploads are chunked and resumable: upload() sends as many chunks as fit before
 * $deadline, keeps its position in $session (persisted by the runner between requests)
 * and returns a "ref" array once the file is complete. The ref is what delete() needs later.
 */
abstract class SWPB_Storage
{
    /** 10 MiB: a multiple of 320 KiB (OneDrive) and 256 KiB (Google), above S3's 5 MiB minimum. */
    public const CHUNK = 10485760;

    protected array $dest;
    protected SWPB_Destinations $store;

    public function __construct(array $dest, SWPB_Destinations $store)
    {
        $this->dest = $dest;
        $this->store = $store;
    }

    abstract public static function type(): string;

    abstract public static function label(): string;

    /**
     * Form fields: key => [label, type (text|secret|checkbox|number), default, help, required, placeholder]
     */
    abstract public static function fields(): array;

    /**
     * Step-by-step setup guide shown next to the form (plain strings, may contain the {redirect} placeholder).
     */
    abstract public static function guide(): array;

    /**
     * Warning to show above the setup guide when this site's redirect URI will be refused
     * by the provider. Empty when there is no problem.
     */
    public static function redirect_warning(string $redirect_uri): string
    {
        return '';
    }

    public static function is_supported(): bool
    {
        return true;
    }

    public static function unsupported_reason(): string
    {
        return '';
    }

    public static function uses_oauth(): bool
    {
        return false;
    }

    /**
     * True when the destination has everything needed to upload.
     */
    public function is_ready(): bool
    {
        foreach (static::fields() as $key => $field) {
            if (!empty($field['required']) && $this->value($key) === '') {
                return false;
            }
        }
        return true;
    }

    /**
     * Check the connection and permissions. Returns a short success message or throws SWPB_Exception.
     */
    abstract public function test(): string;

    abstract public function upload(string $path, string $name, array &$session, float $deadline): ?array;

    abstract public function delete(array $ref): void;

    /**
     * Setting or secret value by field key.
     */
    protected function value(string $key): string
    {
        $fields = static::fields();
        if (isset($fields[$key]) && $fields[$key]['type'] === 'secret') {
            $secrets = $this->store->secrets($this->dest);
            return trim((string)($secrets[$key] ?? ''));
        }
        return trim((string)($this->dest['settings'][$key] ?? ($fields[$key]['default'] ?? '')));
    }

    protected function flag(string $key): bool
    {
        $fields = static::fields();
        $value = $this->dest['settings'][$key] ?? ($fields[$key]['default'] ?? false);
        return !empty($value);
    }

    /**
     * Folder setting with the {site} placeholder resolved, without leading/trailing slashes.
     */
    protected function folder(): string
    {
        $folder = str_replace('{site}', SWPB_Fs::site_slug(), $this->value('folder'));
        $folder = trim(SWPB_Fs::normalize($folder), '/');
        return $folder;
    }

    /**
     * HTTP request that throws on transport errors. Returns [code, headers (lowercase keys), body].
     */
    protected function request(string $method, string $url, array $args = []): array
    {
        $args = array_merge([
            'method' => $method,
            'timeout' => 120,
            'redirection' => 0,
            'user-agent' => 'seljeBackup/' . SWPB_PLUGIN_VERSION . '; ' . home_url(),
        ], $args);

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            /* translators: %s: error message */
            throw new SWPB_Exception(esc_html(sprintf(__('Network error: %s', 'seljebackup'), $response->get_error_message())));
        }

        $headers = [];
        $raw_headers = wp_remote_retrieve_headers($response);
        if (is_array($raw_headers) || $raw_headers instanceof Traversable) {
            foreach ($raw_headers as $key => $value) {
                $headers[strtolower((string)$key)] = is_array($value) ? implode(', ', $value) : (string)$value;
            }
        }

        return [(int)wp_remote_retrieve_response_code($response), $headers, (string)wp_remote_retrieve_body($response)];
    }

    protected static function json(string $body): array
    {
        $data = json_decode($body, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Throw a readable error built from an API response.
     */
    protected static function throw_api_error(string $service, int $code, string $body): void
    {
        $data = self::json($body);
        $detail = '';

        // Dropbox: a permission (scope) the app was not given.
        if (($data['error']['.tag'] ?? '') === 'missing_scope') {
            throw new SWPB_Exception(esc_html(sprintf(
                /* translators: 1: service name, 2: permission name */
                __('%1$s: the app is missing the permission "%2$s". Tick it on the Permissions tab of your app, click Submit, then click "Reconnect" here.', 'seljebackup'),
                $service,
                (string)($data['error']['required_scope'] ?? '?')
            )));
        }

        if (isset($data['error']['message'])) {
            $detail = (string)$data['error']['message'];
        } elseif (isset($data['error_description'])) {
            $detail = (string)$data['error_description'];
        } elseif (isset($data['error_summary'])) {
            // Dropbox: the summary is often cut short ("other/..."), so add the full error object.
            $detail = (string)$data['error_summary'];
            if (isset($data['error'])) {
                $detail .= ' ' . (string)wp_json_encode($data['error'], JSON_UNESCAPED_SLASHES);
            }
            if (isset($data['user_message']['text'])) {
                $detail .= ' — ' . (string)$data['user_message']['text'];
            }
        } elseif (isset($data['error']) && is_string($data['error'])) {
            $detail = $data['error'];
        } elseif (preg_match('#<Message>(.*?)</Message>#s', $body, $m)) {
            $detail = $m[1];
        } else {
            $detail = wp_strip_all_tags(substr($body, 0, 200));
        }

        $hint = '';
        if ($code === 401) {
            $hint = ' ' . __('The connection has expired or was revoked — click "Connect" again.', 'seljebackup');
        } elseif ($code === 403) {
            $hint = ' ' . __('Access denied — check the permissions of the app/keys.', 'seljebackup');
        } elseif ($code === 507 || stripos($detail, 'quota') !== false || stripos($detail, 'insufficient') !== false) {
            $hint = ' ' . __('The storage may be full.', 'seljebackup');
        }

        /* translators: 1: service name, 2: HTTP status, 3: error detail */
        throw new SWPB_Exception(esc_html(trim(sprintf(__('%1$s returned HTTP %2$d: %3$s', 'seljebackup'), $service, $code, $detail) . $hint)));
    }

    protected static function read_chunk(string $path, int $offset, int $length): string
    {
        $handle = fopen($path, 'rb');
        if (!$handle) {
            throw new SWPB_Exception(esc_html(__('Could not read the backup file for upload.', 'seljebackup')));
        }
        fseek($handle, $offset);
        $data = (string)fread($handle, $length);
        fclose($handle);
        return $data;
    }

    protected static function file_size(string $path): int
    {
        clearstatcache(true, $path);
        return (int)filesize($path);
    }
}
