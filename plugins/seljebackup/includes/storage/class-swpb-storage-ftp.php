<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Backups stream multi-gigabyte files with seek/append/resume, which WP_Filesystem does not support. All paths are inside the plugin's protected backup folder or files being backed up.

/**
 * FTP / FTPS (explicit TLS). Useful for a NAS at home or another web host.
 * Large files are sent in chunks using REST (resume) so they survive short PHP time limits.
 */
final class SWPB_Storage_Ftp extends SWPB_Storage
{
    public static function type(): string
    {
        return 'ftp';
    }

    public static function label(): string
    {
        return __('FTP / FTPS', 'seljebackup');
    }

    public static function is_supported(): bool
    {
        return function_exists('ftp_connect');
    }

    public static function unsupported_reason(): string
    {
        return __('The PHP FTP extension is not installed on this server.', 'seljebackup');
    }

    public static function fields(): array
    {
        return [
            'host' => [
                'label' => __('Host', 'seljebackup'),
                'type' => 'text',
                'required' => true,
                'placeholder' => 'ftp.example.com',
            ],
            'port' => [
                'label' => __('Port', 'seljebackup'),
                'type' => 'number',
                'default' => '21',
            ],
            'username' => [
                'label' => __('Username', 'seljebackup'),
                'type' => 'text',
                'required' => true,
            ],
            'password' => [
                'label' => __('Password', 'seljebackup'),
                'type' => 'secret',
                'required' => true,
                'help' => __('Stored encrypted.', 'seljebackup'),
            ],
            'folder' => [
                'label' => __('Remote folder', 'seljebackup'),
                'type' => 'text',
                'default' => 'seljebackup/{site}',
                'help' => __('Relative to the FTP user\'s home folder. Created automatically.', 'seljebackup'),
            ],
            'ftps' => [
                'label' => __('Use FTPS (explicit TLS)', 'seljebackup'),
                'type' => 'checkbox',
                'default' => true,
                'help' => __('Encrypts the password and data in transit. Turn off only if your server does not support it.', 'seljebackup'),
            ],
            'passive' => [
                'label' => __('Passive mode', 'seljebackup'),
                'type' => 'checkbox',
                'default' => true,
                'help' => __('Recommended; works through most firewalls.', 'seljebackup'),
            ],
        ];
    }

    public static function guide(): array
    {
        return [
            __('Create an FTP account on the receiving server or NAS, ideally limited to one folder.', 'seljebackup'),
            __('Enter host, username and password, save and click "Test connection".', 'seljebackup'),
            __('Plain FTP sends your password unencrypted — prefer FTPS, or use S3-compatible storage instead.', 'seljebackup'),
        ];
    }

    public function test(): string
    {
        $conn = $this->connect();
        try {
            $this->ensure_folder($conn);
            $tmp = fopen('php://temp', 'w+b');
            fwrite($tmp, 'ok');
            rewind($tmp);
            $probe = $this->remote_path('.seljebackup-test');
            if (!@ftp_fput($conn, $probe, $tmp, FTP_BINARY)) {
                throw new SWPB_Exception(esc_html(__('Connected, but could not write to the remote folder. Check the folder permissions.', 'seljebackup')));
            }
            fclose($tmp);
            @ftp_delete($conn, $probe);
        } finally {
            @ftp_close($conn);
        }
        return sprintf(
            /* translators: %s: remote folder */
            __('Connected. Backups go to "%s".', 'seljebackup'),
            $this->folder()
        );
    }

    public function upload(string $path, string $name, array &$session, float $deadline): ?array
    {
        $size = self::file_size($path);
        $remote = $this->remote_path($name);
        unset($session['new_tick']);

        $conn = $this->connect();
        try {
            if (empty($session['started'])) {
                $this->ensure_folder($conn);
                $session = ['started' => true, 'offset' => 0];
            }

            while ((int)$session['offset'] < $size) {
                if (microtime(true) >= $deadline) {
                    return null;
                }
                $offset = (int)$session['offset'];
                $chunk = self::read_chunk($path, $offset, self::CHUNK);
                $tmp = fopen('php://temp', 'w+b');
                fwrite($tmp, $chunk);
                rewind($tmp);
                // ftp_fput with a start position sends REST + STOR, appending at that offset.
                $ok = @ftp_fput($conn, $remote, $tmp, FTP_BINARY, $offset);
                fclose($tmp);
                if (!$ok) {
                    if ($offset > 0) {
                        // Some servers don't support resuming uploads: fall back to one full upload.
                        $this->upload_whole($conn, $path, $remote);
                        return ['path' => $remote];
                    }
                    throw new SWPB_Exception(esc_html(__('FTP upload failed. Check free space and permissions on the FTP server.', 'seljebackup')));
                }
                $session['offset'] = $offset + strlen($chunk);
            }

            $remote_size = @ftp_size($conn, $remote);
            if ($remote_size >= 0 && $remote_size !== $size) {
                $session = [];
                throw new SWPB_Exception(esc_html(__('The uploaded file size does not match; the FTP upload will restart.', 'seljebackup')));
            }
        } finally {
            @ftp_close($conn);
        }
        return ['path' => $remote];
    }

    public function delete(array $ref): void
    {
        if (empty($ref['path'])) {
            return;
        }
        $conn = $this->connect();
        @ftp_delete($conn, (string)$ref['path']);
        @ftp_close($conn);
    }

    private function upload_whole($conn, string $path, string $remote): void
    {
        $handle = fopen($path, 'rb');
        $ok = $handle && @ftp_fput($conn, $remote, $handle, FTP_BINARY);
        if ($handle) {
            fclose($handle);
        }
        if (!$ok) {
            throw new SWPB_Exception(esc_html(__('FTP upload failed. Check free space and permissions on the FTP server.', 'seljebackup')));
        }
    }

    /**
     * @return resource|\FTP\Connection
     */
    private function connect()
    {
        if (!self::is_supported()) {
            throw new SWPB_Exception(esc_html(self::unsupported_reason()));
        }
        $host = $this->value('host');
        $port = (int)$this->value('port') ?: 21;
        if ($this->flag('ftps')) {
            if (!function_exists('ftp_ssl_connect')) {
                throw new SWPB_Exception(esc_html(__('FTPS is not available in this PHP installation. Turn off FTPS or use another storage type.', 'seljebackup')));
            }
            $conn = @ftp_ssl_connect($host, $port, 20);
        } else {
            $conn = @ftp_connect($host, $port, 20);
        }
        if (!$conn) {
            /* translators: %s: host name */
            throw new SWPB_Exception(esc_html(sprintf(__('Could not connect to the FTP server %s.', 'seljebackup'), $host)));
        }
        if (!@ftp_login($conn, $this->value('username'), $this->value('password'))) {
            @ftp_close($conn);
            throw new SWPB_Exception(esc_html(__('FTP login failed. Check the username and password.', 'seljebackup')));
        }
        @ftp_pasv($conn, $this->flag('passive'));
        return $conn;
    }

    private function ensure_folder($conn): void
    {
        // Paths are relative to the login (home) folder, so always return there.
        $home = (string)@ftp_pwd($conn);
        $path = '';
        foreach (array_filter(explode('/', $this->folder()), 'strlen') as $segment) {
            $path .= ($path === '' ? '' : '/') . $segment;
            if (!@ftp_chdir($conn, $path)) {
                @ftp_mkdir($conn, $path);
            }
            @ftp_chdir($conn, $home);
        }
    }

    private function remote_path(string $name): string
    {
        $folder = $this->folder();
        return ($folder === '' ? '' : $folder . '/') . $name;
    }
}
