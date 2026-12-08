<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Support;

if (!defined('ABSPATH')) { exit; }

/**
 * Central filesystem boundary for the plugin.
 *
 * Native streams are intentionally retained behind this boundary where WordPress'
 * Filesystem API cannot provide locking, incremental writes or bounded-memory
 * streaming for very large XML/CSV/HTML outputs.
 */
final class Filesystem
{
    private static function isWritable(string $path): bool
    {
        if ($path === '' || !function_exists('wp_is_writable')) { return false; }
        return (bool) wp_is_writable($path);
    }

    private static function writableParent(string $path): bool
    {
        if ($path === '') { return false; }
        $parent = dirname($path);
        return is_dir($parent) && self::isWritable($parent);
    }

    private static function isAllowedMemoryStream(string $filename): bool
    {
        return $filename === 'php://memory' || str_starts_with($filename, 'php://temp');
    }

    /** @return resource|false */
    public static function open(string $filename, string $mode)
    {
        $filename = trim($filename);
        $mode = trim($mode);
        if ($filename === '' || !preg_match('/^[rwaxc][bt+]*$/i', $mode)) { return false; }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $filename)) {
            if (!self::isAllowedMemoryStream($filename)) { return false; }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Controlled in-memory stream for bounded exports.
            return SafeCall::invoke(static fn() => fopen($filename, $mode), false);
        }

        $operation = strtolower($mode[0]);
		if ( ( 'r' !== $operation || str_contains( $mode, '+' ) )
			&& ! Helpers::private_storage_write_allowed( $filename ) ) {
			return false;
		}
        $exists = file_exists($filename) || is_link($filename);
        if ($operation === 'r') {
            if (!$exists || !is_file($filename) || !is_readable($filename)) { return false; }
            if (str_contains($mode, '+') && !self::isWritable($filename)) { return false; }
        } else {
            if ($operation === 'x' && $exists) { return false; }
            if ($exists) {
                if (!is_file($filename) || is_link($filename) || !self::isWritable($filename)) { return false; }
            } elseif (!self::writableParent($filename)) {
                return false;
            }
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Central stream boundary required for locks and bounded-memory output.
        return SafeCall::invoke(static fn() => fopen($filename, $mode), false);
    }

    /** @param resource $stream */
    public static function close($stream): bool
    {
        if (!is_resource($stream)) { return false; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with the controlled stream boundary above.
        return (bool) SafeCall::invoke(static fn() => fclose($stream), false);
    }

    /**
     * @param resource $stream
     * @return int|false
     */
    public static function write($stream, string $data)
    {
        if (!is_resource($stream)) { return false; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Incremental writes prevent loading large exports into memory.
        return SafeCall::invoke(static fn() => fwrite($stream, $data), false);
    }

    /**
     * @param resource $stream
     * @return string|false
     */
    public static function read($stream, int $length)
    {
        if (!is_resource($stream) || $length < 1) { return false; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded reads are used for large files.
        return SafeCall::invoke(static fn() => fread($stream, $length), false);
    }

    /** @param resource $stream */
    public static function lock($stream, int $operation): bool
    {
        if (!is_resource($stream)) { return false; }
        $allowed = [LOCK_SH, LOCK_EX, LOCK_UN, LOCK_SH | LOCK_NB, LOCK_EX | LOCK_NB, LOCK_UN | LOCK_NB];
        if (!in_array($operation, $allowed, true)) { return false; }
        return (bool) SafeCall::invoke(static fn() => flock($stream, $operation), false);
    }

    /** @return int|false */
    public static function writeFile(string $filename, string $data, int $flags = 0)
    {
        $filename = trim($filename);
        if ($filename === '' || is_dir($filename) || is_link($filename)) { return false; }
		if ( ! Helpers::private_storage_write_allowed( $filename, $data ) ) { return false; }
        if (file_exists($filename)) {
            if (!is_file($filename) || !self::isWritable($filename)) { return false; }
        } elseif (!self::writableParent($filename)) {
            return false;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Central locked local-file boundary.
        return SafeCall::invoke(static fn() => file_put_contents($filename, $data, $flags), false);
    }

    /** @return string|false */
    public static function readFile(string $filename)
    {
        $filename = trim($filename);
        if ($filename === '' || !is_file($filename) || !is_readable($filename)) { return false; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Central bounded local-file boundary.
        return SafeCall::invoke(static fn() => file_get_contents($filename), false);
    }

    public static function copy(string $source, string $destination): bool
    {
        $source = trim($source);
        $destination = trim($destination);
        if ($source === '' || $destination === '' || !is_file($source) || !is_readable($source)) { return false; }
        if (is_dir($destination) || is_link($destination)) { return false; }
		if ( ! Helpers::private_storage_write_allowed( $destination ) ) {
			return false;
		}
        if (file_exists($destination)) {
            if (!self::isWritable($destination)) { return false; }
        } elseif (!self::writableParent($destination)) {
            return false;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Central local-file compatibility boundary.
        return (bool) SafeCall::invoke(static fn() => copy($source, $destination), false);
	}

	/**
	 * Atomically publish staged bytes without replacing an existing file.
	 *
	 * @param string $stage Complete staged file in the same directory.
	 * @param string $target Destination pathname.
	 * @return bool
	 */
	public static function publish_exclusive( string $stage, string $target ): bool {
		if ( $stage === $target || dirname( $stage ) !== dirname( $target )
			|| ! is_file( $stage ) || is_link( $stage ) || file_exists( $target ) || is_link( $target )
			|| ! Helpers::private_storage_write_allowed( $stage )
			|| ! Helpers::private_storage_write_allowed( $target ) ) {
			return false; }
		$stat = lstat( $stage );
		if ( ! is_array( $stat ) || 1 !== ( $stat['nlink'] ?? 0 ) ) {
			return false; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_link, WordPress.PHP.NoSilencedErrors.Discouraged -- Native same-directory hard link is atomic and never replaces an existing pathname; WP_Filesystem move cannot guarantee that property.
		return (bool) SafeCall::invoke( static fn() => @link( $stage, $target ), false );
    }

    /** @return int|false */
    public static function modifiedTime(string $path)
    {
        $path = trim($path);
        if ($path === '' || (!file_exists($path) && !is_link($path))) { return false; }
        return SafeCall::invoke(static fn() => filemtime($path), false);
    }

    /** @return string|false */
    public static function hashFile(string $algorithm, string $filename)
    {
        $algorithm = strtolower(trim($algorithm));
        $filename = trim($filename);
        if ($algorithm === '' || !in_array($algorithm, hash_algos(), true)) { return false; }
        if ($filename === '' || !is_file($filename) || !is_readable($filename)) { return false; }
        return SafeCall::invoke(static fn() => hash_file($algorithm, $filename), false);
    }

    /** @return int|false */
    public static function fileSize(string $path)
    {
        $path = trim($path);
        if ($path === '' || !is_file($path) || !is_readable($path)) { return false; }
        return SafeCall::invoke(static fn() => filesize($path), false);
    }

    /** @return array<int,string>|false */
    public static function scanDirectory(string $directory)
    {
        $directory = trim($directory);
        if ($directory === '' || !is_dir($directory) || !is_readable($directory)) { return false; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- Central verified-directory boundary.
        return SafeCall::invoke(static fn() => scandir($directory), false);
    }

    /** @return array<int,string> */
    public static function glob(string $pattern, int $flags = 0): array
    {
        $pattern = trim($pattern);
        if ($pattern === '') { return []; }
        $matches = SafeCall::invoke(static fn() => glob($pattern, $flags), false);
        return is_array($matches) ? $matches : [];
    }

    public static function delete(string $path): bool
    {
        $path = trim($path);
        if ($path === '' || (!is_file($path) && !is_link($path))) { return false; }
        if ( ! Helpers::private_storage_write_allowed( $path ) ) { return false; }
        if (is_link($path)) {
            if (!self::writableParent($path)) { return false; }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Symlink deletion must not follow the target.
            $deleted = (bool) SafeCall::invoke(static fn() => unlink($path), false);
            clearstatcache(true, $path);
            return $deleted && !is_link($path);
        }
        if (function_exists('wp_delete_file')) {
            wp_delete_file($path);
            clearstatcache(true, $path);
            return !file_exists($path);
        }
        if (!self::writableParent($path)) { return false; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local fallback when WordPress deletion is unavailable.
        $deleted = (bool) SafeCall::invoke(static fn() => unlink($path), false);
        clearstatcache(true, $path);
        return $deleted && !file_exists($path);
    }

    public static function move(string $source, string $destination, bool $overwrite = true): bool
    {
        $source = trim($source);
        $destination = trim($destination);
        if ($source === '' || $destination === '' || (!file_exists($source) && !is_link($source))) { return false; }
        if (!self::writableParent($destination)) { return false; }
		if ( ! Helpers::private_storage_write_allowed( $destination ) ) {
			return false;
		}
		if ( is_link( $source ) || is_link( $destination )
			|| ( is_dir( $source ) && is_file( $destination ) ) ) {
			return false;
		}
		if ( ! $overwrite && ( file_exists( $destination ) || is_link( $destination ) ) ) {
            return false;
		}
		if ( $overwrite && is_file( $destination ) ) {
			// Native atomic replacement: a failed rename leaves the prior bytes intact.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Native atomic replacement prevents partial or deleted audit history.
			return (bool) SafeCall::invoke( static fn() => rename( $source, $destination ), false );
        }
        if (!function_exists('WP_Filesystem') && defined('ABSPATH')) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
        if (function_exists('WP_Filesystem')) {
            global $wp_filesystem;
            if (!$wp_filesystem) { WP_Filesystem(); }
            if ($wp_filesystem && $wp_filesystem->move($source, $destination, $overwrite)) { return true; }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic local fallback when the configured WP transport cannot move an existing local stream file.
        return (bool) SafeCall::invoke(static fn() => rename($source, $destination), false);
    }

    public static function removeDir(string $path): bool
    {
        $path = trim($path);
        if ($path === '' || !is_dir($path) || is_link($path) || !self::writableParent($path)) { return false; }
        if ( ! Helpers::private_storage_write_allowed( $path ) ) { return false; }
        $items = self::scanDirectory($path);
        if (!is_array($items) || array_diff($items, ['.', '..']) !== []) { return false; }
        if (!function_exists('WP_Filesystem') && defined('ABSPATH')) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
        if (function_exists('WP_Filesystem')) {
            global $wp_filesystem;
            if (!$wp_filesystem) { WP_Filesystem(); }
            if ($wp_filesystem && $wp_filesystem->rmdir($path, false)) { return true; }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty-directory local fallback.
        return (bool) SafeCall::invoke(static fn() => rmdir($path), false);
    }

    public static function publicRootPath(string $filename): string
    {
        $allowed = ['llms.txt','llms-full.txt','robots.txt','ai-sitemap.xml','ai-index.xml','ai-feed.json','ai-products.xml','ai-categories.xml','ai-pages.xml','ai-posts.xml','ai-faq.xml'];
        $filename = sanitize_file_name($filename);
        if (!in_array($filename, $allowed, true)) { return ''; }
		// A public URL can be outside the WordPress core ABSPATH.
		$root = self::publicHomePath();
		return '' !== $root ? $root . $filename : '';
    }

    /**
     * Resolve the physical public-home directory for a root verification file.
     * get_home_path() handles the common case where WordPress core lives in a
     * subdirectory while home_url() points at the public document root.
     */
    private static function publicHomePath(): string
    {
        $root = '';

        if (!function_exists('get_home_path') && defined('ABSPATH')) {
            $fileApi = trailingslashit(ABSPATH) . 'wp-admin/includes/file.php';
            if (is_file($fileApi)) {
                require_once $fileApi;
            }
        }

        if (function_exists('get_home_path')) {
            $candidate = (string) get_home_path();
            if ($candidate !== '') {
                $root = $candidate;
            }
        }

		// Fail closed when WordPress cannot determine the site's home.
		// ABSPATH can point at a different directory on subdirectory installs.

        $root = wp_normalize_path($root);
        return $root !== '' ? trailingslashit($root) : '';
    }

    /**
     * Return a physical path only for a syntactically valid IndexNow key file.
     * The strict filename allow-list keeps arbitrary root-file writes disabled.
     */
    public static function indexNowRootPath(string $filename): string
    {
        $filename = sanitize_file_name($filename);
        if (!preg_match('/^[A-Za-z0-9-]{8,128}\.txt$/D', $filename)) {
            return '';
        }

        $root = self::publicHomePath();
        if ($root === '') {
            return '';
        }

        return $root . $filename;
    }

    /**
     * IndexNow ownership verification requires a real public key file. Unlike
     * discovery files, this write is therefore intentionally independent of the
     * optional physical-root-files mode.
     */
    /**
     * Legacy public ABI. FREE serves IndexNow verification via a WP rewrite;
     * never create or overwrite arbitrary root files for this purpose.
     */
    public static function writeIndexNowKeyFile(string $filename, string $content): bool
    {
        return false;
    }

    /**
     * Keep the API but disallow physical discovery files in WP.org FREE.
     */
    public static function physicalRootWritesEnabled(): bool
    {
        return false;
    }

    public static function writeAtomic(string $target, string $content): bool
    {
        if ($target === '') { return false; }
        $tmp = $target . '.tmp-' . wp_generate_password(8, false, false);
        if (self::writeFile($tmp, $content, LOCK_EX) === false) { self::delete($tmp); return false; }
        if (self::move($tmp, $target, true)) { return true; }
        self::delete($tmp);
        return false;
    }
}
