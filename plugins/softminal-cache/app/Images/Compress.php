<?php

namespace SoftminalCache\App\Images;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Makes library images smaller on this server (GD or Imagick through WordPress's image editor):
 * saves JPEG and PNG files again at a chosen quality, and shrinks pictures larger than a chosen
 * longest side. Off until turned on.
 *
 * The file the page uses is replaced, so before the first change every file is copied to
 * `{uploads}/softminal-cache-originals/{same path}`; "Restore originals" puts those back. The copy
 * is made once, so it is always the file as it was before this plugin touched it. A new file is
 * kept only when it is clearly smaller (or was resized). Per attachment, post meta lists what was
 * changed, the sizes before and after, and the attachment's old dimensions.
 *
 * @phpstan-type Options array{compress: bool, resize: bool, max: int, quality: int}
 * @phpstan-type FileRecord array{c: bool, r: bool, orig: int, new: int, kept: bool}
 * @phpstan-type Record array{file: string, files: array<string, FileRecord>, meta: array<string, mixed>}
 */
final class Compress
{
    /** Attachment meta with the record of what was changed. */
    const META = '_softminal_cache_compressed';

    /** Totals for "Saved so far": files changed, bytes before, bytes now. */
    const STATS_OPTION = 'softminal_cache_compress_stats';

    /** Folder inside uploads (per site on a network, because each site has its own uploads folder). */
    const BACKUP_DIR = 'softminal-cache-originals';

    /** Longest sides a person can choose. 2560 is the limit WordPress itself scales big uploads to. */
    const MAX_SIDES = [1280, 1600, 1920, 2048, 2560];

    /** A file saved again must be at least this much smaller (percent) to replace the original. */
    const MIN_SAVING = 5;

    public function init(): void
    {
        add_action(CompressBulk::TICK_HOOK, [CompressBulk::class, 'tick']);
        // The backups go with the image they belong to, whatever is switched on now.
        add_action('delete_attachment', static fn($id) => self::deleteAttachment((int) $id), 1);

        $options = self::options();
        if (($options['compress'] || $options['resize']) && Compat::overlaps('image-compress') === null) {
            // Before the WebP/AVIF copies (priority 20), so they are made from the smaller file.
            add_filter('wp_generate_attachment_metadata', static fn($meta, $id) => is_array($meta) ? self::onUpload($meta, (int) $id) : $meta, 10, 2);
        }
    }

    // ---------------------------------------------------------------------------------------
    // Plain functions (no WordPress)
    // ---------------------------------------------------------------------------------------

    /**
     * The size a picture should be shrunk to so its longest side is at most $max, or null when it fits.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function fit(int $width, int $height, int $max): ?array
    {
        if ($width <= 0 || $height <= 0 || $max <= 0 || max($width, $height) <= $max) {
            return null;
        }
        $ratio = $max / max($width, $height);

        return [max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio))];
    }

    /** Whether a newly saved file should replace the old one. */
    public static function worthKeeping(int $before, int $after, bool $resized): bool
    {
        if ($after <= 0 || $before <= 0) {
            return false;
        }
        if ($resized) {
            return $after < $before;
        }

        return $after <= $before * (100 - self::MIN_SAVING) / 100;
    }

    /**
     * The cleaned settings this feature reads from the Images module.
     *
     * @param array<string, mixed> $images
     * @return Options
     */
    public static function optionsFrom(array $images): array
    {
        $max     = (int) ($images['max_side'] ?? 2560);
        $quality = (int) ($images['compress_quality'] ?? 82);

        return [
            'compress' => !empty($images['compress']),
            'resize'   => !empty($images['resize']),
            'max'      => in_array($max, self::MAX_SIDES, true) ? $max : 2560,
            'quality'  => in_array($quality, Formats::QUALITIES, true) ? $quality : 82,
        ];
    }

    /**
     * Clean a stored record.
     *
     * @param mixed $value
     * @return Record
     */
    public static function record($value): array
    {
        $value  = is_array($value) ? $value : [];
        $files  = [];
        foreach (isset($value['files']) && is_array($value['files']) ? $value['files'] : [] as $rel => $file) {
            if (!is_array($file) || !is_string($rel) || $rel === '' || strpos($rel, '..') !== false) {
                continue;
            }
            $files[$rel] = [
                'c'    => !empty($file['c']),
                'r'    => !empty($file['r']),
                'orig' => max(0, (int) ($file['orig'] ?? 0)),
                'new'  => max(0, (int) ($file['new'] ?? 0)),
                'kept' => !empty($file['kept']),
            ];
        }

        return [
            'file'  => isset($value['file']) && is_string($value['file']) ? $value['file'] : '',
            'files' => $files,
            'meta'  => isset($value['meta']) && is_array($value['meta']) ? $value['meta'] : [],
        ];
    }

    // ---------------------------------------------------------------------------------------
    // WordPress side
    // ---------------------------------------------------------------------------------------

    /** @return Options */
    public static function options(): array
    {
        $settings = Config::get();

        return self::optionsFrom((array) ($settings['modules']['images'] ?? []));
    }

    /** Whether this server can edit JPEG images at all (GD or Imagick). */
    public static function supported(): bool
    {
        return (bool) wp_image_editor_supports(['mime_type' => 'image/jpeg']);
    }

    /**
     * New upload: make it smaller before WordPress saves its metadata.
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public static function onUpload(array $meta, int $attachmentId): array
    {
        $mime = (string) get_post_mime_type($attachmentId);
        if ($mime !== 'image/jpeg' && $mime !== 'image/png') {
            return $meta;
        }
        $changed = self::process($attachmentId, $meta, self::options(), false);

        return $changed ?? $meta;
    }

    /**
     * Compress and/or resize every file of one attachment. Returns the new metadata when something
     * changed (the caller saves it), or null.
     *
     * @param array<string, mixed> $meta
     * @param Options              $options
     * @param bool                 $remakeCopies Make the WebP/AVIF copies again for changed files (not on upload: that runs next anyway).
     * @return array<string, mixed>|null
     */
    public static function process(int $attachmentId, array $meta, array $options, bool $remakeCopies): ?array
    {
        if (!$options['compress'] && !$options['resize']) {
            return null;
        }
        $base = self::uploadsBase();
        if ($base === null) {
            return null;
        }
        $record  = self::record(get_post_meta($attachmentId, self::META, true));
        $full    = (string) get_attached_file($attachmentId);
        $changed = [];

        foreach (self::files($meta, $attachmentId) as $file) {
            $rel = self::relative($file, $base);
            if ($rel === null) {
                continue;
            }
            $result = self::processFile($file, $rel, $base, $options, $record['files'][$rel] ?? null);
            if ($result === null) {
                continue;
            }
            [$entry, $size] = $result;
            if ($size !== null && $record['meta'] === []) {
                // The first change to this attachment: remember its dimensions as they were, once.
                $record['meta'] = self::dimensions($meta);
                $record['file'] = (string) ($meta['file'] ?? '');
            }
            self::count($record['files'][$rel] ?? null, $entry);
            $record['files'][$rel] = $entry;
            if ($size !== null) {
                $changed[$file] = $size;
            }
        }

        if ($record['files'] === []) {
            return null;
        }
        if ($record['file'] === '') {
            $record['file'] = (string) ($meta['file'] ?? '');
        }
        update_post_meta($attachmentId, self::META, $record);
        if ($changed === []) {
            return null;
        }

        $meta = self::applySizes($meta, $full, $changed);
        if ($remakeCopies) {
            $formats = Bulk::formats();
            $quality = (int) (Config::get()['modules']['images']['quality'] ?? 82);
            foreach (array_keys($changed) as $file) {
                foreach ($formats as $format) {
                    Formats::convert((string) $file, $format, $quality, $attachmentId);
                }
            }
        }

        return $meta;
    }

    /**
     * Put the original files of one attachment back and forget the record. True when it had one.
     *
     * @param bool $remakeCopies Make the WebP/AVIF copies again from the originals.
     */
    public static function restore(int $attachmentId, bool $remakeCopies = true): bool
    {
        $stored = get_post_meta($attachmentId, self::META, true);
        if ($stored === '' || $stored === false) {
            return false;
        }
        $record = self::record($stored);
        $base   = self::uploadsBase();
        $back   = [];
        if ($base !== null) {
            foreach ($record['files'] as $rel => $entry) {
                if (!$entry['kept']) {
                    continue;
                }
                $file   = $base . '/' . $rel;
                $backup = self::backupPath($base, $rel);
                if (!is_file($backup) || is_link($backup)) {
                    continue;
                }
                Formats::deleteCopies($file);
                $tmp = $file . '.smc-restore';
                // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic swap of the original back into place
                if (copy($backup, $tmp) && rename($tmp, $file)) {
                    wp_delete_file($backup);
                    $back[] = $file;
                } elseif (is_file($tmp)) {
                    wp_delete_file($tmp);
                }
            }
        }
        self::uncount($record);
        delete_post_meta($attachmentId, self::META);

        // Old dimensions come back only if the image was not edited (cropped, rotated) since.
        $meta = wp_get_attachment_metadata($attachmentId);
        if (is_array($meta) && $record['meta'] !== [] && (string) ($meta['file'] ?? '') === $record['file']) {
            wp_update_attachment_metadata($attachmentId, self::withDimensions($meta, $record['meta']));
        }
        if ($remakeCopies && $back !== []) {
            $formats = Bulk::formats();
            $quality = (int) (Config::get()['modules']['images']['quality'] ?? 82);
            foreach ($back as $file) {
                foreach ($formats as $format) {
                    Formats::convert($file, $format, $quality, $attachmentId);
                }
            }
        }

        return true;
    }

    /** An attachment is being deleted: its backups go too. */
    public static function deleteAttachment(int $attachmentId): void
    {
        $stored = get_post_meta($attachmentId, self::META, true);
        if ($stored === '' || $stored === false) {
            return;
        }
        $record = self::record($stored);
        $base   = self::uploadsBase();
        if ($base !== null) {
            foreach (array_keys($record['files']) as $rel) {
                $backup = self::backupPath($base, $rel);
                if (is_file($backup) && !is_link($backup)) {
                    wp_delete_file($backup);
                }
            }
        }
        self::uncount($record);
    }

    /**
     * "Saved so far" for compression.
     *
     * @return array{files: int, saved: int, percent: int}
     */
    public static function summary(): array
    {
        $totals = self::totals();
        $saved  = max(0, $totals['orig'] - $totals['new']);

        return [
            'files'   => $totals['files'],
            'saved'   => $saved,
            'percent' => $totals['orig'] > 0 ? (int) round($saved / $totals['orig'] * 100) : 0,
        ];
    }

    /**
     * Uninstall: first delete originals whose image is gone, then forget the records (the totals are in
     * Install::OPTIONS). Originals of images that still exist stay, so they can never be lost (see
     * docs/decisions.md).
     */
    public static function removeData(): void
    {
        self::pruneOrphanBackups();
        delete_metadata('post', 0, self::META, '', true);
    }

    /**
     * Delete kept originals that no record points to any more: their image was deleted while this plugin
     * was inactive (the delete hook did not run), so they must not stay public. Runs on activation and
     * uninstall. Returns how many files were deleted.
     */
    public static function pruneOrphanBackups(): int
    {
        $base = (string) wp_get_upload_dir()['basedir'];
        $root = $base . '/' . self::BACKUP_DIR;
        if ($base === '' || !is_dir($root)) {
            return 0;
        }

        $known = [];
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Uninstall and activation only
        foreach (get_posts(['post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => self::META, 'no_found_rows' => true]) as $id) {
            $record = self::record(get_post_meta((int) $id, self::META, true));
            foreach (array_keys($record['files']) as $rel) {
                $known[ltrim((string) $rel, '/')] = true;
            }
        }

        self::guardFolder($root);
        $deleted = 0;
        $files   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->isLink()) {
                continue;
            }
            $rel = ltrim(substr($file->getPathname(), strlen($root)), '/');
            if (in_array($rel, ['index.php', '.htaccess'], true) || isset($known[$rel])) {
                continue;
            }
            wp_delete_file($file->getPathname());
            ++$deleted;
        }

        return $deleted;
    }

    /** Where the original of a file inside uploads is kept. */
    public static function backupPath(string $base, string $relative): string
    {
        return $base . '/' . self::BACKUP_DIR . '/' . ltrim($relative, '/');
    }

    /**
     * One file: resize and/or save again, keep a backup, swap it in.
     *
     * @param Options         $options
     * @param FileRecord|null $previous
     * @return array{0: FileRecord, 1: array{0: int, 1: int}|null}|null The new record entry and the new pixel size when the file changed.
     */
    private static function processFile(string $file, string $rel, string $base, array $options, ?array $previous): ?array
    {
        if (!Formats::eligible($file) || !is_file($file) || is_link($file)) {
            return null;
        }
        $size = wp_getimagesize($file);
        if (!is_array($size) || empty($size[0]) || empty($size[1])) {
            return null;
        }
        $target   = $options['resize'] ? self::fit((int) $size[0], (int) $size[1], $options['max']) : null;
        $compress = $options['compress'] && !($previous['c'] ?? false);
        if ($target === null && !$compress) {
            return null;
        }

        $before = (int) filesize($file);
        $editor = wp_get_image_editor($file);
        if (is_wp_error($editor)) {
            return null;
        }
        // GD drops the EXIF orientation when it saves, so turn the pixels the right way first.
        $editor->maybe_exif_rotate();
        if ($target !== null) {
            $resized = $editor->resize($options['max'], $options['max'], false);
            if (is_wp_error($resized)) {
                return null;
            }
        }
        $quality = $options['quality'];
        $hold    = static fn(): int => $quality;
        add_filter('wp_editor_set_quality', $hold, PHP_INT_MAX);
        $editor->set_quality($quality);
        $ext   = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        $mime  = $ext === 'png' ? 'image/png' : 'image/jpeg';
        $saved = $editor->save(dirname($file) . '/' . pathinfo($file, PATHINFO_FILENAME) . '.smc-tmp.' . $ext, $mime);
        remove_filter('wp_editor_set_quality', $hold, PHP_INT_MAX);
        if (is_wp_error($saved) || empty($saved['path']) || !is_file($saved['path'])) {
            return null;
        }
        $tmp   = (string) $saved['path'];
        $after = (int) filesize($tmp);
        $entry = [
            'c'    => ($previous['c'] ?? false) || $options['compress'],
            'r'    => ($previous['r'] ?? false) || $target !== null,
            'orig' => $previous['orig'] ?? $before,
            'new'  => $previous['new'] ?? $before,
            'kept' => $previous['kept'] ?? false,
        ];

        if (!self::worthKeeping($before, $after, $target !== null) || !self::backup($file, $rel, $base)) {
            wp_delete_file($tmp);

            return [$entry, null]; // Looked at: nothing to gain, so a later run skips it.
        }
        Formats::deleteCopies($file); // The old copies were made from the old file.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic swap of a file we just wrote beside the original
        if (!rename($tmp, $file)) {
            wp_delete_file($tmp);

            return null;
        }
        clearstatcache(true, $file);
        $entry['new']  = (int) filesize($file);
        $entry['kept'] = true;

        return [$entry, [(int) $saved['width'], (int) $saved['height']]];
    }

    /** index.php and a deny-all .htaccess in the originals folder: originals are for Restore only (Nginx: see the readme). */
    private static function guardFolder(string $root): void
    {
        if (!file_exists($root . '/index.php')) {
            @file_put_contents($root . '/index.php', "<?php\n// Silence is golden.\n"); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Best effort, so the folder cannot be listed
        }
        if (!file_exists($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n"); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Best effort, like index.php
        }
    }

    /** Copy the file to the originals folder, unless an earlier copy is there (that one is the real original). */
    private static function backup(string $file, string $rel, string $base): bool
    {
        $backup = self::backupPath($base, $rel);
        if (is_file($backup)) {
            return true;
        }
        if (!wp_mkdir_p(dirname($backup))) {
            return false;
        }
        self::guardFolder($base . '/' . self::BACKUP_DIR);
        if (!copy($file, $backup)) {
            return false;
        }
        clearstatcache(true, $backup);
        if ((int) filesize($backup) !== (int) filesize($file)) {
            wp_delete_file($backup);

            return false;
        }

        return true;
    }

    /**
     * The files worth touching: the full size and every generated size. WordPress's own unscaled
     * original (`original_image`) is left alone, it is already a backup.
     *
     * @param array<string, mixed> $meta
     * @return list<string>
     */
    private static function files(array $meta, int $attachmentId): array
    {
        $original = !empty($meta['original_image']) && is_string($meta['original_image']) ? wp_basename($meta['original_image']) : '';
        $files    = [];
        foreach (Formats::files($meta, $attachmentId) as $file) {
            if ($original === '' || wp_basename($file) !== $original) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /** The path below uploads, or null for a file outside it or inside the originals folder. */
    private static function relative(string $file, string $base): ?string
    {
        $real = realpath($file);
        if ($real === false || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($base) + 1));
        if (strpos($rel, self::BACKUP_DIR . '/') === 0) {
            return null;
        }

        return $rel;
    }

    private static function uploadsBase(): ?string
    {
        $uploads = wp_get_upload_dir();
        $base    = empty($uploads['basedir']) ? false : realpath((string) $uploads['basedir']);

        return $base === false ? null : rtrim($base, '/\\');
    }

    /**
     * The dimensions in the metadata, to put back on restore.
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private static function dimensions(array $meta): array
    {
        $keep = ['width' => (int) ($meta['width'] ?? 0), 'height' => (int) ($meta['height'] ?? 0), 'filesize' => (int) ($meta['filesize'] ?? 0), 'sizes' => []];
        foreach (isset($meta['sizes']) && is_array($meta['sizes']) ? $meta['sizes'] : [] as $name => $size) {
            if (is_array($size)) {
                $keep['sizes'][(string) $name] = ['width' => (int) ($size['width'] ?? 0), 'height' => (int) ($size['height'] ?? 0), 'filesize' => (int) ($size['filesize'] ?? 0)];
            }
        }

        return $keep;
    }

    /**
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $old
     * @return array<string, mixed>
     */
    private static function withDimensions(array $meta, array $old): array
    {
        foreach (['width', 'height', 'filesize'] as $key) {
            if (!empty($old[$key])) {
                $meta[$key] = (int) $old[$key];
            }
        }
        $sizes = isset($old['sizes']) && is_array($old['sizes']) ? $old['sizes'] : [];
        foreach (isset($meta['sizes']) && is_array($meta['sizes']) ? $meta['sizes'] : [] as $name => $size) {
            if (is_array($size) && isset($sizes[$name]) && is_array($sizes[$name])) {
                foreach (['width', 'height', 'filesize'] as $key) {
                    if (!empty($sizes[$name][$key])) {
                        $meta['sizes'][$name][$key] = (int) $sizes[$name][$key];
                    }
                }
            }
        }

        return $meta;
    }

    /**
     * Write the new pixel sizes and file sizes into the metadata.
     *
     * @param array<string, mixed>                $meta
     * @param array<string, array{0: int, 1: int}> $changed File path => new width and height.
     * @return array<string, mixed>
     */
    private static function applySizes(array $meta, string $full, array $changed): array
    {
        foreach ($changed as $file => [$width, $height]) {
            $file  = (string) $file;
            $bytes = (int) filesize($file);
            if (wp_basename($file) === wp_basename($full)) {
                if ($width > 0 && $height > 0) {
                    $meta['width']  = $width;
                    $meta['height'] = $height;
                }
                $meta['filesize'] = $bytes;
                continue;
            }
            foreach (isset($meta['sizes']) && is_array($meta['sizes']) ? $meta['sizes'] : [] as $name => $size) {
                if (is_array($size) && isset($size['file']) && wp_basename((string) $size['file']) === wp_basename($file)) {
                    if ($width > 0 && $height > 0) {
                        $meta['sizes'][$name]['width']  = $width;
                        $meta['sizes'][$name]['height'] = $height;
                    }
                    $meta['sizes'][$name]['filesize'] = $bytes;
                }
            }
        }

        return $meta;
    }

    /**
     * @param FileRecord|null $previous
     * @param FileRecord      $now
     */
    private static function count(?array $previous, array $now): void
    {
        $was = $previous !== null && $previous['kept'];
        if (!$now['kept'] || ($was && $previous['new'] === $now['new'])) {
            return;
        }
        $totals = self::totals();
        if ($was) {
            $totals['new'] += $now['new'] - $previous['new'];
        } else {
            ++$totals['files'];
            $totals['orig'] += $now['orig'];
            $totals['new']  += $now['new'];
        }
        self::saveTotals($totals);
    }

    /** @param Record $record */
    private static function uncount(array $record): void
    {
        $totals = self::totals();
        foreach ($record['files'] as $entry) {
            if ($entry['kept']) {
                $totals['files'] = max(0, $totals['files'] - 1);
                $totals['orig']  = max(0, $totals['orig'] - $entry['orig']);
                $totals['new']   = max(0, $totals['new'] - $entry['new']);
            }
        }
        self::saveTotals($totals);
    }

    /** @return array{files: int, orig: int, new: int} */
    private static function totals(): array
    {
        $stored = get_option(self::STATS_OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return ['files' => max(0, (int) ($stored['files'] ?? 0)), 'orig' => max(0, (int) ($stored['orig'] ?? 0)), 'new' => max(0, (int) ($stored['new'] ?? 0))];
    }

    /** @param array{files: int, orig: int, new: int} $totals */
    private static function saveTotals(array $totals): void
    {
        update_option(self::STATS_OPTION, $totals, false);
    }
}
