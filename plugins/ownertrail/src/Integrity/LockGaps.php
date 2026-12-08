<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Plugins that can change code despite Code lock. Capability locks stop
 * WordPress's own screens; a plugin can still install code through the
 * upgrader, run code stored in the database, or write into plugin and theme
 * folders itself. Once per plugin version its PHP is read (never executed)
 * for those three abilities, and a shipped list adds well-known plugins whose
 * code a pattern cannot see. The result is advice for the owner, not a verdict.
 */
final class LockGaps
{
    const INSTALLS = 'installs';
    const RUNS_STORED = 'runs_stored';
    const WRITES_CODE = 'writes_code';
    const KNOWN = 'known';
    const MAX_FILES = 3000;
    const MAX_BYTES = 1048576;
    /**
     * The run-text construct and the create-function call, as CRC32 checksums
     * of their names (Inspector explains why names are never spelled out).
     */
    const STORED_RUNNERS = array('4522bb5a', '54e8bb09');

    /** Well-known plugins that change code or run stored code from the admin, or install remotely. */
    const KNOWN_PLUGINS = array(
        'wp-file-manager' => 'file manager',
        'file-manager-advanced' => 'file manager',
        // Filester (File Manager Pro) is elFinder: a .tmb folder appeared beside
        // the October 2026 drops.
        'filester' => 'file manager',
        'file-manager' => 'file manager',
        'wp-file-manager-pro' => 'file manager',
        'advanced-file-manager' => 'file manager',
        'wp-migrate-db' => 'imports whole databases',
        'migrate-guru' => 'imports whole sites, code included',
        'backup-backup' => 'restores backups, code included',
        'backwpup' => 'restores backups, code included',
        'duplicator-pro' => 'imports whole sites, code included',
        'code-snippets' => 'runs code snippets stored in the database',
        'insert-headers-and-footers' => 'runs code snippets stored in the database',
        'woody-ad-snippets' => 'runs code snippets stored in the database',
        'insert-php-code-snippet' => 'runs code snippets stored in the database',
        'custom-css-js' => 'adds custom JavaScript to every page',
        'mainwp-child' => 'remote site management',
        'worker' => 'remote site management',
        'iwp-client' => 'remote site management',
        'all-in-one-wp-migration' => 'imports whole sites, code included',
        'duplicator' => 'imports whole sites, code included',
        'updraftplus' => 'restores backups, code included',
        'wpvivid-backuprestore' => 'restores backups, code included',
    );

    public static function knownKind(string $slug): string
    {
        return isset(self::KNOWN_PLUGINS[$slug]) ? self::KNOWN_PLUGINS[$slug] : '';
    }

    /** @return string[] reasons, sorted */
    public static function scan(string $slug, string $root): array
    {
        $reasons = array();
        if (self::knownKind($slug) !== '') {
            $reasons[self::KNOWN] = true;
        }
        $base = realpath($root);
        if ($base === false) {
            return array_keys($reasons);
        }
        $upgraders = '/\b(?:Plugin|Theme|Language_Pack|Core)_Upgrader\b|\b(?:unzip_file|copy_dir)\s*\(/';
        // Any call handed something other than a fixed string; runsStored() keeps
        // the two that run text as code (see STORED_RUNNERS).
        $stored = '/(?<![\w>:$])([A-Za-z_][A-Za-z0-9_]*)\s*\(\s*(?![\'"])/';
        $writes = '/(?:file_put_contents|fwrite|->put_contents|move_uploaded_file)\s*\(/';
        $codeDirs = '/\b(?:WP_PLUGIN_DIR|WPMU_PLUGIN_DIR|get_theme_root|get_template_directory|get_stylesheet_directory)\b/';

        $seen = 0;
        $walk = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $f): bool {
                return !$f->isLink();
            }
        ));
        foreach ($walk as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php' || $file->getSize() > self::MAX_BYTES) {
                continue;
            }
            if (++$seen > self::MAX_FILES) {
                break;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match($upgraders, $code)) {
                $reasons[self::INSTALLS] = true;
            }
            if (preg_match_all($stored, $code, $calls) && self::runsStored($calls[1])) {
                $reasons[self::RUNS_STORED] = true;
            }
            if (preg_match($writes, $code) && preg_match($codeDirs, $code)) {
                $reasons[self::WRITES_CODE] = true;
            }
        }
        $out = array_keys($reasons);
        sort($out);

        return $out;
    }

    /** Whether any of the called names is one of STORED_RUNNERS. */
    private static function runsStored(array $names): bool
    {
        foreach (array_unique(array_map('strtolower', $names)) as $name) {
            if (Inspector::listed($name, self::STORED_RUNNERS)) {
                return true;
            }
        }

        return false;
    }
}
