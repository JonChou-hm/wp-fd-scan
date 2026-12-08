<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dropbox via upload sessions. Uses OAuth with PKCE, so only an App key is needed
 * (no secret), and an "App folder" app can only touch its own folder.
 */
final class SWPB_Storage_Dropbox extends SWPB_Storage_OAuth
{
    private const API = 'https://api.dropboxapi.com/2';
    private const CONTENT = 'https://content.dropboxapi.com/2';

    public static function type(): string
    {
        return 'dropbox';
    }

    public static function label(): string
    {
        return 'Dropbox';
    }

    public static function fields(): array
    {
        return [
            'app_key' => [
                'label' => __('App key', 'seljebackup'),
                'type' => 'text',
                'required' => true,
                'help' => __('From the Settings tab of your app in the Dropbox App Console. The App secret is not needed.', 'seljebackup'),
            ],
            'folder' => [
                'label' => __('Folder inside the app folder', 'seljebackup'),
                'type' => 'text',
                'default' => '{site}',
                'help' => __('Backups are stored in Dropbox/Apps/<App folder name>/<this folder>. {site} is replaced with this site\'s address, so several sites can share one app.', 'seljebackup'),
            ],
        ];
    }

    public static function guide(): array
    {
        return [
            ['heading' => __('1. Create the app', 'seljebackup')],
            __('Go to dropbox.com/developers/apps and click "Create app".', 'seljebackup'),
            __('"Choose an API": select "Scoped access".', 'seljebackup'),
            __('"Choose the type of access you need": select "App folder". seljeBackup can then only reach its own folder, never the rest of your Dropbox.', 'seljebackup'),
            __('"Name your app": any name that is unique on Dropbox, for example "seljeBackup-yourname". Click "Create app". Already have an app from another site? Skip this part and reuse it.', 'seljebackup'),

            ['heading' => __('2. Settings tab (top to bottom)', 'seljebackup')],
            __('Status: leave it at "Development". Only you connect to the app, so you never need "Apply for production".', 'seljebackup'),
            __('Development users: leave it at "Only you".', 'seljebackup'),
            __('Permission type: must say "Scoped App (App Folder)". If it says "Full Dropbox", create a new app and choose "App folder".', 'seljebackup'),
            __('App folder name: the folder your backups go into, under Dropbox → Apps. Change it if you like.', 'seljebackup'),
            __('App key: copy it into the "App key" field in this form. The App secret is not used by seljeBackup; keep it private.', 'seljebackup'),
            __('OAuth 2 → Redirect URIs: paste exactly {redirect} and click "Add". Backing up several sites? Add the redirect URI of every site here and use the same App key on all of them.', 'seljebackup'),
            __('Allow public clients (Implicit Grant & PKCE): must be "Allow" (the default). seljeBackup connects without the App secret, which only works when this is allowed.', 'seljebackup'),
            __('Generated access token, Chooser / Saver / Embedder domains and Webhooks: leave them empty. They are not needed.', 'seljebackup'),

            ['heading' => __('3. Permissions tab', 'seljebackup')],
            __('Tick only files.content.write. Leave everything else as it is (account_info.read is already ticked; if Dropbox ticks related permissions automatically, that is fine).', 'seljebackup'),
            __('Click "Submit" at the bottom of the page. Permissions changed after connecting only take effect after you click "Reconnect" in seljeBackup.', 'seljebackup'),
            __('The Branding and Analytics tabs are optional and not needed.', 'seljebackup'),

            ['heading' => __('4. In this form', 'seljebackup')],
            __('Paste the App key, click "Save", then "Connect" and approve access in Dropbox. Finish with "Test connection".', 'seljebackup'),
        ];
    }

    /**
     * Dropbox refuses http:// redirect URIs except for localhost.
     */
    public static function redirect_warning(string $redirect_uri): string
    {
        $scheme = strtolower((string)wp_parse_url($redirect_uri, PHP_URL_SCHEME));
        $host = strtolower((string)wp_parse_url($redirect_uri, PHP_URL_HOST));
        if ($scheme === 'https' || in_array($host, ['localhost', '127.0.0.1'], true)) {
            return '';
        }
        return __('Dropbox only accepts redirect URIs that start with https:// (except localhost), and this site uses http://. Enable HTTPS for the site first (on a Local test site: SSL → Trust, then change both addresses under Settings → General to https://) and reload this page.', 'seljebackup');
    }

    protected function authorize_endpoint(): string
    {
        return 'https://www.dropbox.com/oauth2/authorize';
    }

    protected function token_endpoint(): string
    {
        return 'https://api.dropboxapi.com/oauth2/token';
    }

    protected function scope(): string
    {
        return '';
    }

    protected function client_id(): string
    {
        return $this->value('app_key');
    }

    protected function client_secret(): string
    {
        return '';
    }

    protected function extra_authorize_params(): array
    {
        return ['token_access_type' => 'offline'];
    }

    public function test(): string
    {
        [$code, , $body] = $this->api('POST', self::API . '/users/get_current_account', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => 'null',
        ]);
        if ($code !== 200) {
            self::throw_api_error(__('Dropbox (step 1 of 3: reading your account)', 'seljebackup'), $code, $body);
        }
        $account = self::json($body);

        // Write access check: upload and delete a tiny file.
        $probe = $this->remote_path('seljebackup-test.txt');
        [$code, , $body] = $this->api('POST', self::CONTENT . '/files/upload', [
            'headers' => [
                'Content-Type' => 'application/octet-stream',
                'Dropbox-API-Arg' => self::api_arg(['path' => $probe, 'mode' => 'overwrite', 'mute' => true]),
            ],
            'body' => 'ok',
        ]);
        if ($code !== 200) {
            self::throw_api_error(__('Dropbox (step 2 of 3: uploading a test file)', 'seljebackup'), $code, $body);
        }
        try {
            $this->delete(['path' => $probe]);
        } catch (SWPB_Exception $e) {
            throw new SWPB_Exception(esc_html(__('Step 3 of 3 (deleting the test file) failed:', 'seljebackup') . ' ' . SWPB_Exception::text($e)));
        }

        return sprintf(
            /* translators: 1: account name, 2: folder */
            __('Connected as %1$s. Backups go to Apps/<app name>%2$s.', 'seljebackup'),
            (string)($account['name']['display_name'] ?? ''),
            $this->remote_path('')
        );
    }

    public function upload(string $path, string $name, array &$session, float $deadline): ?array
    {
        $size = self::file_size($path);
        $target = $this->remote_path($name);
        unset($session['new_tick']);

        if ($size <= self::CHUNK) {
            [$code, , $body] = $this->api('POST', self::CONTENT . '/files/upload', [
                'headers' => [
                    'Content-Type' => 'application/octet-stream',
                    'Dropbox-API-Arg' => self::api_arg(['path' => $target, 'mode' => 'overwrite', 'mute' => true]),
                ],
                'body' => self::read_chunk($path, 0, $size),
            ]);
            if ($code !== 200) {
                self::throw_api_error('Dropbox', $code, $body);
            }
            return ['path' => (string)(self::json($body)['id'] ?? $target)];
        }

        while (microtime(true) < $deadline) {
            $offset = (int)($session['offset'] ?? 0);
            $chunk = self::read_chunk($path, $offset, self::CHUNK);
            $is_last = $offset + strlen($chunk) >= $size;

            if (empty($session['id'])) {
                [$code, , $body] = $this->api('POST', self::CONTENT . '/files/upload_session/start', [
                    'headers' => [
                        'Content-Type' => 'application/octet-stream',
                        'Dropbox-API-Arg' => self::api_arg(['close' => false]),
                    ],
                    'body' => $chunk,
                ]);
                $data = self::json($body);
                if ($code !== 200 || empty($data['session_id'])) {
                    self::throw_api_error('Dropbox', $code, $body);
                }
                $session = ['id' => (string)$data['session_id'], 'offset' => strlen($chunk)];
                continue;
            }

            $cursor = ['session_id' => (string)$session['id'], 'offset' => $offset];
            if ($is_last) {
                [$code, , $body] = $this->api('POST', self::CONTENT . '/files/upload_session/finish', [
                    'headers' => [
                        'Content-Type' => 'application/octet-stream',
                        'Dropbox-API-Arg' => self::api_arg([
                            'cursor' => $cursor,
                            'commit' => ['path' => $target, 'mode' => 'overwrite', 'mute' => true],
                        ]),
                    ],
                    'body' => $chunk,
                ]);
                if ($code === 200) {
                    return ['path' => (string)(self::json($body)['id'] ?? $target)];
                }
            } else {
                [$code, , $body] = $this->api('POST', self::CONTENT . '/files/upload_session/append_v2', [
                    'headers' => [
                        'Content-Type' => 'application/octet-stream',
                        'Dropbox-API-Arg' => self::api_arg(['cursor' => $cursor, 'close' => false]),
                    ],
                    'body' => $chunk,
                ]);
                if ($code === 200) {
                    $session['offset'] = $offset + strlen($chunk);
                    continue;
                }
            }

            // Dropbox tells us the correct offset if we got out of sync (e.g. after a crash).
            $error = self::json($body);
            $correct = $error['error']['correct_offset'] ?? ($error['error']['lookup_failed']['correct_offset'] ?? null);
            if ($code === 409 && $correct !== null) {
                $session['offset'] = (int)$correct;
                continue;
            }
            if ($code === 409 && strpos($body, 'not_found') !== false) {
                $session = [];
                throw new SWPB_Exception(esc_html(__('Dropbox upload session expired; the upload will restart.', 'seljebackup')));
            }
            self::throw_api_error('Dropbox', $code, $body);
        }
        return null;
    }

    public function delete(array $ref): void
    {
        if (empty($ref['path'])) {
            return;
        }
        [$code, , $body] = $this->api('POST', self::API . '/files/delete_v2', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => (string)wp_json_encode(['path' => (string)$ref['path']]),
        ]);
        if ($code !== 200 && !($code === 409 && strpos($body, 'not_found') !== false)) {
            self::throw_api_error('Dropbox', $code, $body);
        }
    }

    private function remote_path(string $name): string
    {
        $folder = $this->folder();
        $path = '/' . ($folder === '' ? '' : $folder . '/') . $name;
        return rtrim($path, '/');
    }

    /**
     * JSON for the Dropbox-API-Arg header: must be plain ASCII (non-ASCII and 0x7F escaped as \uXXXX).
     */
    private static function api_arg(array $arg): string
    {
        $json = (string)wp_json_encode($arg, JSON_UNESCAPED_SLASHES);
        return str_replace("\x7f", '\u007f', $json);
    }
}
