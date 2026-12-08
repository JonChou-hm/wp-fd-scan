<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Backups stream multi-gigabyte files with seek/append/resume, which WP_Filesystem does not support. All paths are inside the plugin's protected backup folder or files being backed up.

/**
 * Filesystem locations. Backups live in a folder with an unguessable name that is
 * blocked from web access (.htaccess / web.config / index files). Hosts running nginx
 * ignore .htaccess, which is why the random folder and file names matter.
 */
final class SWPB_Fs
{
    public const OPTION_SUFFIX = 'swpb_dir_suffix';

    public function base_dir(): string
    {
        if (defined('SWPB_BACKUP_DIR') && is_string(SWPB_BACKUP_DIR) && SWPB_BACKUP_DIR !== '') {
            $dir = SWPB_BACKUP_DIR;
        } else {
            $suffix = (string)get_option(self::OPTION_SUFFIX, '');
            if ($suffix === '') {
                $suffix = strtolower(wp_generate_password(12, false, false));
                update_option(self::OPTION_SUFFIX, $suffix, false);
            }
            $dir = WP_CONTENT_DIR . '/seljebackup-' . $suffix;
        }

        $dir = (string)apply_filters('swpb_backup_dir', $dir);
        $dir = self::normalize(untrailingslashit($dir));
        $this->ensure_dir($dir);
        return $dir;
    }

    public function work_dir(): string
    {
        $dir = $this->base_dir() . '/tmp';
        $this->ensure_dir($dir);
        return $dir;
    }

    public function job_dir(string $job_id): string
    {
        $dir = $this->work_dir() . '/' . preg_replace('/[^a-z0-9]/', '', strtolower($job_id));
        $this->ensure_dir($dir);
        return $dir;
    }

    public function ensure_dir(string $dir): void
    {
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        $this->protect($dir);
    }

    public function protect(string $dir): void
    {
        $files = [
            '.htaccess' => "# seljeBackup: deny all web access\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n",
            'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <authorization>\n      <deny users=\"*\" />\n    </authorization>\n  </system.webServer>\n</configuration>\n",
            'index.php' => "<?php\n// Silence is golden.\n",
            'index.html' => '',
        ];
        foreach ($files as $name => $content) {
            $path = $dir . '/' . $name;
            if (!file_exists($path) && is_dir($dir) && wp_is_writable($dir)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                @file_put_contents($path, $content);
            }
        }
    }

    public function rrmdir(string $dir): void
    {
        if ($dir === '' || !is_dir($dir) || strpos(self::normalize($dir), $this->base_dir()) !== 0) {
            return;
        }
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->rrmdir($path);
            } else {
                wp_delete_file($path);
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
        @rmdir($dir);
    }

    public function free_space(string $dir): ?float
    {
        if (!function_exists('disk_free_space')) {
            return null;
        }
        $free = @disk_free_space($dir);
        return $free === false ? null : (float)$free;
    }

    /**
     * Short, filesystem-safe name of this site used in backup file names, e.g. "example-com".
     */
    public static function site_slug(): string
    {
        $host = (string)wp_parse_url(home_url(), PHP_URL_HOST);
        $path = (string)wp_parse_url(home_url(), PHP_URL_PATH);
        $slug = sanitize_title($host . $path);
        return $slug !== '' ? substr($slug, 0, 60) : 'wordpress';
    }

    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        return (string)preg_replace('#/+#', '/', $path);
    }

    /**
     * Resolve a backup file name to its absolute path, refusing anything outside the backup folder.
     */
    public function backup_file_path(string $name): ?string
    {
        if ($name === '' || $name !== basename($name) || strpos($name, '..') !== false) {
            return null;
        }
        $path = $this->base_dir() . '/' . $name;
        return is_file($path) ? $path : null;
    }
}
