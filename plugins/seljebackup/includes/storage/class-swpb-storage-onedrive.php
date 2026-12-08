<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * OneDrive (personal and work/school) via Microsoft Graph upload sessions.
 */
final class SWPB_Storage_Onedrive extends SWPB_Storage_OAuth
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0/me/drive';

    public static function type(): string
    {
        return 'onedrive';
    }

    public static function label(): string
    {
        return 'OneDrive';
    }

    public static function fields(): array
    {
        return [
            'client_id' => [
                'label' => __('Application (client) ID', 'seljebackup'),
                'type' => 'text',
                'required' => true,
                'help' => __('From the Overview page of your app registration in the Microsoft Entra admin center / Azure portal.', 'seljebackup'),
            ],
            'client_secret' => [
                'label' => __('Client secret (value)', 'seljebackup'),
                'type' => 'secret',
                'required' => true,
                'help' => __('Certificates & secrets → New client secret → copy the "Value" (not the Secret ID). Stored encrypted. Note its expiry date: you must create a new secret and reconnect before it expires.', 'seljebackup'),
            ],
            'tenant' => [
                'label' => __('Account type', 'seljebackup'),
                'type' => 'select',
                'default' => 'common',
                'options' => [
                    'common' => __('Personal and work/school accounts (common)', 'seljebackup'),
                    'consumers' => __('Personal Microsoft accounts only (consumers)', 'seljebackup'),
                    'organizations' => __('Work/school accounts only (organizations)', 'seljebackup'),
                ],
                'help' => __('Must match "Supported account types" in your app registration.', 'seljebackup'),
            ],
            'folder' => [
                'label' => __('Folder path in OneDrive', 'seljebackup'),
                'type' => 'text',
                'default' => 'seljeBackup/{site}',
                'help' => __('Created automatically. {site} is replaced with this site\'s address.', 'seljebackup'),
            ],
        ];
    }

    public static function guide(): array
    {
        return [
            __('Sign in to entra.microsoft.com (or portal.azure.com) with any Microsoft account → App registrations → New registration.', 'seljebackup'),
            __('Name: anything, e.g. "My site backups". Supported account types: "Accounts in any organizational directory and personal Microsoft accounts" (or personal only).', 'seljebackup'),
            __('Redirect URI: platform "Web", value exactly: {redirect}', 'seljebackup'),
            __('After creating: API permissions → Add a permission → Microsoft Graph → Delegated → add "Files.ReadWrite" and "offline_access".', 'seljebackup'),
            __('Certificates & secrets → New client secret (choose the longest expiry) → copy the Value.', 'seljebackup'),
            __('Copy the Application (client) ID from Overview and the secret Value into this form, save, then click "Connect".', 'seljebackup'),
            __('Backing up more sites? Reuse the same app registration: add the redirect URI of every site under Authentication and use the same ID and secret everywhere.', 'seljebackup'),
        ];
    }

    protected function authorize_endpoint(): string
    {
        return 'https://login.microsoftonline.com/' . rawurlencode($this->tenant()) . '/oauth2/v2.0/authorize';
    }

    protected function token_endpoint(): string
    {
        return 'https://login.microsoftonline.com/' . rawurlencode($this->tenant()) . '/oauth2/v2.0/token';
    }

    protected function scope(): string
    {
        return 'offline_access Files.ReadWrite User.Read';
    }

    protected function client_id(): string
    {
        return $this->value('client_id');
    }

    protected function client_secret(): string
    {
        return $this->value('client_secret');
    }

    protected function extra_authorize_params(): array
    {
        return ['response_mode' => 'query', 'prompt' => 'select_account'];
    }

    protected function include_scope_in_token_request(): bool
    {
        return true;
    }

    private function tenant(): string
    {
        $tenant = $this->value('tenant');
        return in_array($tenant, ['common', 'consumers', 'organizations'], true) ? $tenant : 'common';
    }

    public function test(): string
    {
        $this->ensure_folder();
        [$code, , $body] = $this->api('GET', self::GRAPH . '?$select=driveType,owner,quota');
        if ($code !== 200) {
            self::throw_api_error('OneDrive', $code, $body);
        }
        $drive = self::json($body);
        $owner = (string)($drive['owner']['user']['displayName'] ?? '');
        $free = isset($drive['quota']['remaining']) ? ' ' . sprintf(
            /* translators: %s: free space */
            __('(%s free)', 'seljebackup'),
            size_format((int)$drive['quota']['remaining'])
        ) : '';
        return sprintf(
            /* translators: 1: account name, 2: folder path */
            __('Connected to the OneDrive of %1$s. Backups go to "%2$s".', 'seljebackup'),
            $owner,
            $this->folder()
        ) . $free;
    }

    public function upload(string $path, string $name, array &$session, float $deadline): ?array
    {
        $size = self::file_size($path);

        if (empty($session['url'])) {
            $this->ensure_folder();
            $item_path = $this->encode_path($this->folder() . '/' . $name);
            [$code, , $body] = $this->api('POST', self::GRAPH . '/root:/' . $item_path . ':/createUploadSession', [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => (string)wp_json_encode(['item' => ['@microsoft.graph.conflictBehavior' => 'replace']]),
            ]);
            $data = self::json($body);
            if ($code !== 200 || empty($data['uploadUrl'])) {
                self::throw_api_error('OneDrive', $code, $body);
            }
            $session = ['url' => (string)$data['uploadUrl'], 'offset' => 0];
        } elseif (!empty($session['new_tick'])) {
            // The upload URL is pre-authenticated: no Authorization header.
            [$code, , $body] = $this->request('GET', (string)$session['url']);
            if ($code === 404) {
                $session = [];
                return $this->upload($path, $name, $session, $deadline);
            }
            $session['offset'] = self::next_expected(self::json($body), (int)$session['offset']);
        }
        unset($session['new_tick']);

        while (microtime(true) < $deadline) {
            $offset = (int)$session['offset'];
            $chunk = self::read_chunk($path, $offset, self::CHUNK);
            $end = $offset + strlen($chunk) - 1;

            [$code, , $body] = $this->request('PUT', (string)$session['url'], [
                'headers' => [
                    'Content-Range' => 'bytes ' . $offset . '-' . $end . '/' . $size,
                    'Content-Type' => 'application/octet-stream',
                ],
                'body' => $chunk,
            ]);

            if ($code === 200 || $code === 201) {
                $item = self::json($body);
                return ['id' => (string)($item['id'] ?? '')];
            }
            if ($code === 202) {
                $session['offset'] = self::next_expected(self::json($body), $end + 1);
                continue;
            }
            if ($code === 404) {
                $session = [];
                throw new SWPB_Exception(esc_html(__('OneDrive upload session expired; the upload will restart.', 'seljebackup')));
            }
            self::throw_api_error('OneDrive', $code, $body);
        }
        return null;
    }

    public function delete(array $ref): void
    {
        if (empty($ref['id'])) {
            return;
        }
        [$code, , $body] = $this->api('DELETE', self::GRAPH . '/items/' . rawurlencode((string)$ref['id']));
        if ($code !== 204 && $code !== 404) {
            self::throw_api_error('OneDrive', $code, $body);
        }
    }

    /**
     * Create the backup folder (and parents) if needed. Remembered per folder name.
     */
    private function ensure_folder(): void
    {
        $folder = $this->folder();
        if ($folder === '' || (string)($this->dest['settings']['folder_ok'] ?? '') === $folder) {
            return;
        }
        $parent = '';
        foreach (array_filter(explode('/', $folder), 'strlen') as $segment) {
            $current = $parent === '' ? $segment : $parent . '/' . $segment;
            [$code] = $this->api('GET', self::GRAPH . '/root:/' . $this->encode_path($current) . '?$select=id');
            if ($code === 404) {
                $url = $parent === '' ? self::GRAPH . '/root/children' : self::GRAPH . '/root:/' . $this->encode_path($parent) . ':/children';
                [$code, , $body] = $this->api('POST', $url, [
                    'headers' => ['Content-Type' => 'application/json'],
                    'body' => (string)wp_json_encode(['name' => $segment, 'folder' => new stdClass(), '@microsoft.graph.conflictBehavior' => 'fail']),
                ]);
                if ($code !== 201 && $code !== 200 && $code !== 409) {
                    self::throw_api_error('OneDrive', $code, $body);
                }
            } elseif ($code !== 200) {
                throw new SWPB_Exception(esc_html(sprintf(
                    /* translators: %d: HTTP status code */
                    __('OneDrive: could not check the backup folder (HTTP %d).', 'seljebackup'),
                    $code
                )));
            }
            $parent = $current;
        }
        $this->store->update_settings((string)$this->dest['id'], ['folder_ok' => $folder]);
        $this->dest['settings']['folder_ok'] = $folder;
    }

    private function encode_path(string $path): string
    {
        return implode('/', array_map('rawurlencode', array_filter(explode('/', $path), 'strlen')));
    }

    private static function next_expected(array $data, int $fallback): int
    {
        $ranges = (array)($data['nextExpectedRanges'] ?? []);
        if (!empty($ranges[0]) && preg_match('/^(\d+)-/', (string)$ranges[0], $m)) {
            return (int)$m[1];
        }
        return $fallback;
    }
}
