<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google Drive via the Drive v3 resumable upload API.
 *
 * Uses the narrow "drive.file" scope: the plugin can only see files it created itself,
 * which is ideal for backups and is a non-sensitive scope (no Google security review).
 */
final class SWPB_Storage_Gdrive extends SWPB_Storage_OAuth
{
    private const API = 'https://www.googleapis.com/drive/v3';
    private const UPLOAD_API = 'https://www.googleapis.com/upload/drive/v3/files';

    public static function type(): string
    {
        return 'gdrive';
    }

    public static function label(): string
    {
        return 'Google Drive';
    }

    public static function fields(): array
    {
        return [
            'client_id' => [
                'label' => __('Client ID', 'seljebackup'),
                'type' => 'text',
                'required' => true,
                'help' => __('From Google Cloud Console → APIs & Services → Credentials → OAuth 2.0 Client IDs.', 'seljebackup'),
            ],
            'client_secret' => [
                'label' => __('Client secret', 'seljebackup'),
                'type' => 'secret',
                'required' => true,
                'help' => __('Shown next to the Client ID. Stored encrypted.', 'seljebackup'),
            ],
            'folder' => [
                'label' => __('Folder name in Google Drive', 'seljebackup'),
                'type' => 'text',
                'default' => 'seljeBackup - {site}',
                'help' => __('Created automatically in the root of your Drive. {site} is replaced with this site\'s address.', 'seljebackup'),
            ],
        ];
    }

    public static function guide(): array
    {
        return [
            __('Go to console.cloud.google.com and create a project (or pick an existing one).', 'seljebackup'),
            __('APIs & Services → Library: search for "Google Drive API" and click Enable.', 'seljebackup'),
            __('APIs & Services → OAuth consent screen (Google Auth Platform): choose "External", fill in an app name and your email. Under Data access / Scopes add ".../auth/drive.file".', 'seljebackup'),
            __('IMPORTANT: under Audience, click "Publish app" (status "In production"). Apps left in "Testing" lose access after 7 days, which would stop your scheduled backups. drive.file is a non-sensitive scope, so no Google review is needed.', 'seljebackup'),
            __('APIs & Services → Credentials → Create credentials → OAuth client ID → type "Web application".', 'seljebackup'),
            __('Under "Authorized redirect URIs" add exactly: {redirect}', 'seljebackup'),
            __('Copy the Client ID and Client secret into this form, save, then click "Connect".', 'seljebackup'),
            __('Backing up more sites? Reuse the same Google project and OAuth client: add the redirect URI of every site under Authorized redirect URIs and use the same Client ID and secret everywhere.', 'seljebackup'),
        ];
    }

    protected function authorize_endpoint(): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected function token_endpoint(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function scope(): string
    {
        return 'https://www.googleapis.com/auth/drive.file';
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
        return [
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
        ];
    }

    public function test(): string
    {
        $this->folder_id();
        [$code, , $body] = $this->api('GET', self::API . '/about?fields=user(emailAddress),storageQuota(limit,usage)');
        if ($code !== 200) {
            self::throw_api_error('Google Drive', $code, $body);
        }
        $about = self::json($body);
        $email = (string)($about['user']['emailAddress'] ?? '');
        $free = '';
        if (!empty($about['storageQuota']['limit'])) {
            $free = ' ' . sprintf(
                /* translators: %s: free space */
                __('(%s free)', 'seljebackup'),
                size_format((int)$about['storageQuota']['limit'] - (int)($about['storageQuota']['usage'] ?? 0))
            );
        }
        return sprintf(
            /* translators: 1: Google account email, 2: folder name */
            __('Connected as %1$s. Backups go to the folder "%2$s".', 'seljebackup'),
            $email,
            $this->folder()
        ) . $free;
    }

    public function upload(string $path, string $name, array &$session, float $deadline): ?array
    {
        $size = self::file_size($path);

        if (empty($session['url'])) {
            $meta = (string)wp_json_encode(['name' => $name, 'parents' => [$this->folder_id()]]);
            [$code, $headers, $body] = $this->api('POST', self::UPLOAD_API . '?uploadType=resumable&fields=id,name,size', [
                'headers' => [
                    'Content-Type' => 'application/json; charset=UTF-8',
                    'X-Upload-Content-Type' => 'application/octet-stream',
                    'X-Upload-Content-Length' => (string)$size,
                ],
                'body' => $meta,
            ]);
            if ($code !== 200 || empty($headers['location'])) {
                self::throw_api_error('Google Drive', $code, $body);
            }
            $session = ['url' => $headers['location'], 'offset' => 0];
        } elseif (!empty($session['new_tick'])) {
            // Resuming in a new request: ask Google how much it already has.
            [$code, $headers, $body] = $this->api('PUT', (string)$session['url'], [
                'headers' => ['Content-Range' => 'bytes */' . $size, 'Content-Length' => '0'],
                'body' => '',
            ]);
            if ($code === 200 || $code === 201) {
                return ['id' => (string)(self::json($body)['id'] ?? '')];
            }
            if ($code === 404 || $code === 410) {
                $session = [];
                return $this->upload($path, $name, $session, $deadline);
            }
            $session['offset'] = self::range_end($headers);
        }
        unset($session['new_tick']);

        while (microtime(true) < $deadline) {
            $offset = (int)$session['offset'];
            $chunk = self::read_chunk($path, $offset, self::CHUNK);
            $end = $offset + strlen($chunk) - 1;

            [$code, $headers, $body] = $this->api('PUT', (string)$session['url'], [
                'headers' => [
                    'Content-Range' => $size === 0 ? 'bytes */0' : 'bytes ' . $offset . '-' . $end . '/' . $size,
                    'Content-Type' => 'application/octet-stream',
                ],
                'body' => $chunk,
            ]);

            if ($code === 200 || $code === 201) {
                $file = self::json($body);
                return ['id' => (string)($file['id'] ?? '')];
            }
            if ($code === 308) {
                $session['offset'] = self::range_end($headers);
                continue;
            }
            if ($code === 404 || $code === 410) {
                $session = []; // upload session expired (they last about a week): start over
                throw new SWPB_Exception(esc_html(__('Google Drive upload session expired; the upload will restart.', 'seljebackup')));
            }
            self::throw_api_error('Google Drive', $code, $body);
        }
        return null;
    }

    public function delete(array $ref): void
    {
        if (empty($ref['id'])) {
            return;
        }
        [$code, , $body] = $this->api('DELETE', self::API . '/files/' . rawurlencode((string)$ref['id']));
        if ($code !== 204 && $code !== 200 && $code !== 404) {
            self::throw_api_error('Google Drive', $code, $body);
        }
    }

    /**
     * Find or create the backup folder. With drive.file we only ever see folders we created.
     */
    private function folder_id(): string
    {
        $name = $this->folder();
        $cached = (string)($this->dest['settings']['folder_id'] ?? '');
        $cached_name = (string)($this->dest['settings']['folder_id_name'] ?? '');
        if ($cached !== '' && $cached_name === $name) {
            [$code, , $body] = $this->api('GET', self::API . '/files/' . rawurlencode($cached) . '?fields=id,trashed');
            $info = self::json($body);
            if ($code === 200 && empty($info['trashed'])) {
                return $cached;
            }
        }

        $query = sprintf("name = '%s' and mimeType = 'application/vnd.google-apps.folder' and trashed = false", str_replace(["\\", "'"], ["\\\\", "\\'"], $name));
        [$code, , $body] = $this->api('GET', self::API . '/files?' . http_build_query(['q' => $query, 'fields' => 'files(id,name)', 'spaces' => 'drive'], '', '&', PHP_QUERY_RFC3986));
        if ($code !== 200) {
            self::throw_api_error('Google Drive', $code, $body);
        }
        $files = (array)(self::json($body)['files'] ?? []);
        if (!empty($files[0]['id'])) {
            $id = (string)$files[0]['id'];
        } else {
            [$code, , $body] = $this->api('POST', self::API . '/files?fields=id', [
                'headers' => ['Content-Type' => 'application/json; charset=UTF-8'],
                'body' => (string)wp_json_encode(['name' => $name, 'mimeType' => 'application/vnd.google-apps.folder']),
            ]);
            if ($code !== 200) {
                self::throw_api_error('Google Drive', $code, $body);
            }
            $id = (string)(self::json($body)['id'] ?? '');
        }

        $this->store->update_settings((string)$this->dest['id'], ['folder_id' => $id, 'folder_id_name' => $name]);
        $this->dest['settings']['folder_id'] = $id;
        $this->dest['settings']['folder_id_name'] = $name;
        return $id;
    }

    private static function range_end(array $headers): int
    {
        if (!empty($headers['range']) && preg_match('/bytes=0-(\d+)/', $headers['range'], $m)) {
            return (int)$m[1] + 1;
        }
        return 0;
    }
}
