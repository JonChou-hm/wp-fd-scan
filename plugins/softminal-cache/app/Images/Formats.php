<?php

namespace SoftminalCache\App\Images;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WebP and AVIF copies of library images. A copy sits next to its original with the format added
 * to the name (`photo.jpg` → `photo.jpg.webp`), so the original is never touched and removing a
 * copy never needs a lookup. A copy is kept only when it is smaller than the original.
 */
final class Formats
{
    /** Formats we can make, with their mime types, best first. */
    const MIME = ['avif' => 'image/avif', 'webp' => 'image/webp'];

    /** Originals we convert. GIFs may be animated and SVGs are already small. */
    const SOURCES = ['jpg', 'jpeg', 'png'];

    const QUALITIES = [70, 76, 82, 88, 92];

    /**
     * Attachment meta listing the copies this plugin wrote (paths relative to the uploads folder). Uninstall
     * deletes only these: other plugins (ImageCraft) use the same `photo.jpg.webp` names for their own copies.
     */
    const OWN_META = '_softminal_cache_copies';

    /**
     * What this server can make.
     *
     * @return array{webp: bool, avif: bool}
     */
    public static function supported(): array
    {
        $found = ['webp' => false, 'avif' => false];
        foreach (self::MIME as $format => $mime) {
            $found[$format] = (bool) wp_image_editor_supports(['mime_type' => $mime]);
        }

        return $found;
    }

    /** Where the copy of a file in this format lives. */
    public static function sibling(string $file, string $format): string
    {
        return $file . '.' . $format;
    }

    /** Whether a file name is one we convert. */
    public static function eligible(string $file): bool
    {
        return in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::SOURCES, true);
    }

    /**
     * Make the copy of one file. True when a smaller copy now exists.
     *
     * Only files inside the uploads folder are touched.
     */
    public static function convert(string $file, string $format, int $quality, int $attachmentId = 0): bool
    {
        if (!isset(self::MIME[$format]) || !self::eligible($file) || !self::inUploads($file)) {
            return false;
        }

        $target = self::sibling($file, $format);
        if (is_file($target)) {
            return true;
        }

        $editor = wp_get_image_editor($file);
        if (is_wp_error($editor)) {
            return false;
        }
        // Core resets the quality when the output format changes, so hold it through the filter too.
        $hold = static fn(): int => $quality;
        add_filter('wp_editor_set_quality', $hold, PHP_INT_MAX);
        $editor->set_quality($quality);
        $saved = $editor->save($target . '.tmp', self::MIME[$format]);
        remove_filter('wp_editor_set_quality', $hold, PHP_INT_MAX);
        if (is_wp_error($saved) || empty($saved['path']) || !is_file($saved['path'])) {
            return false;
        }

        $smaller = (int) filesize($saved['path']) < (int) filesize($file);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic move of a file we just wrote beside its original
        if (!$smaller || !rename($saved['path'], $target)) {
            wp_delete_file($saved['path']);

            return false;
        }
        Stats::add($format, (int) filesize($file), (int) filesize($target));
        if ($attachmentId > 0) {
            self::rememberOwn($attachmentId, $target);
        }

        return true;
    }

    /**
     * Make copies for an uploaded image and all its sizes.
     *
     * @param array<string, mixed> $meta Attachment metadata.
     * @param list<string>         $formats
     * @return array<string, mixed> The metadata, unchanged.
     */
    public static function convertUpload(array $meta, int $attachmentId, array $formats, int $quality): array
    {
        $mime = (string) get_post_mime_type($attachmentId);
        if (($mime !== 'image/jpeg' && $mime !== 'image/png') || $formats === []) {
            return $meta;
        }
        foreach (self::files($meta, $attachmentId) as $file) {
            foreach ($formats as $format) {
                self::convert($file, $format, $quality, $attachmentId);
            }
        }

        return $meta;
    }

    /** Remove an attachment's copies before other plugins (ShortPixel) delete them first, so the stats stay right. */
    public static function deleteAttachment(int $attachmentId): void
    {
        $meta = wp_get_attachment_metadata($attachmentId);
        foreach (self::files(is_array($meta) ? $meta : [], $attachmentId) as $file) {
            self::deleteCopies($file);
        }
    }

    /**
     * When WordPress deletes an image file, delete our copies of it too.
     *
     * @param string $file Path WordPress is about to delete.
     * @return string The same path.
     */
    public static function deleteCopies($file)
    {
        $file = (string) $file;
        if (self::eligible($file) && self::inUploads($file)) {
            foreach (array_keys(self::MIME) as $format) {
                $copy = self::sibling($file, $format);
                if (is_file($copy)) {
                    Stats::remove($format, (int) filesize($file), (int) filesize($copy));
                    wp_delete_file($copy);
                }
            }
        }

        return $file;
    }

    /**
     * Every file of an attachment: the full size, the unscaled original and each generated size.
     *
     * @param array<string, mixed> $meta
     * @return list<string>
     */
    public static function files(array $meta, int $attachmentId): array
    {
        $full = get_attached_file($attachmentId);
        if (!is_string($full) || $full === '') {
            return [];
        }
        $dir   = dirname($full);
        $files = [$full];
        if (!empty($meta['original_image']) && is_string($meta['original_image'])) {
            $files[] = $dir . '/' . wp_basename($meta['original_image']);
        }
        $sizes = isset($meta['sizes']) && is_array($meta['sizes']) ? $meta['sizes'] : [];
        foreach ($sizes as $size) {
            if (is_array($size) && !empty($size['file']) && is_string($size['file'])) {
                $files[] = $dir . '/' . wp_basename($size['file']);
            }
        }

        return array_values(array_unique($files));
    }

    /** Delete the copies we made (listed in OWN_META), never another plugin's same-named ones; used when the plugin is removed. */
    public static function removeAllCopies(): void
    {
        global $wpdb;

        $uploads = wp_get_upload_dir();
        $base    = empty($uploads['basedir']) ? false : realpath((string) $uploads['basedir']);
        if ($base !== false && is_dir($base)) {
            $pattern = '/\.(?:' . implode('|', self::SOURCES) . ')\.(?:' . implode('|', array_keys(self::MIME)) . ')$/i';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall: one read of our own meta key across every attachment
            $paths = (array) $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::OWN_META));
            foreach ($paths as $relative) {
                $file = realpath($base . '/' . ltrim((string) $relative, '/'));
                // Only a copy we listed, still inside the uploads folder and still named like one of ours.
                if ($file !== false && strpos($file, $base . DIRECTORY_SEPARATOR) === 0 && is_file($file) && !is_link($file) && preg_match($pattern, basename($file)) === 1) {
                    wp_delete_file($file);
                }
            }
        }
        delete_metadata('post', 0, self::OWN_META, '', true);
    }

    /** Note on the attachment that this copy was written by us (see OWN_META). */
    private static function rememberOwn(int $attachmentId, string $copy): void
    {
        $uploads = wp_get_upload_dir();
        $base    = empty($uploads['basedir']) ? '' : (string) realpath((string) $uploads['basedir']);
        $real    = (string) realpath($copy);
        if ($base === '' || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
            return;
        }
        add_post_meta($attachmentId, self::OWN_META, substr($real, strlen($base) + 1));
    }

    private static function inUploads(string $file): bool
    {
        $uploads = wp_get_upload_dir();
        $base    = empty($uploads['basedir']) ? false : realpath((string) $uploads['basedir']);
        $real    = realpath($file);
        if ($base === false || $real === false) {
            return false;
        }

        return strpos($real, rtrim($base, '/\\') . DIRECTORY_SEPARATOR) === 0;
    }
}
