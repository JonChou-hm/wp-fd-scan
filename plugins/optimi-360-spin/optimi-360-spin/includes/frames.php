<?php
/**
 * The frames on this website (contract 4.2; woo-product-page-360 6):
 *
 *   uploads/optimi-360-spin/index.php                          (empty, in every folder)
 *   uploads/optimi-360-spin/<product id>/<folder>.partial/     while fetching
 *   uploads/optimi-360-spin/<product id>/<folder>/0000.webp ... 0071.webp, spin.json
 *
 * <folder> is the plugin's own random 12 characters: unguessable, and a new
 * result is a new folder, so files never change and cache forever. Frames are
 * never Media Library attachments. Product meta holds RELATIVE paths only
 * (`<product id>/<folder>`); URLs are built at render time from
 * wp_upload_dir(), so a domain change, http -> https, a staging copy or a
 * restore keeps working.
 *
 * A folder is renamed from .partial only when every file is there and its
 * sha256 matches the list: a half-fetched spin is never rendered.
 */

defined('ABSPATH') || exit;

const OPTIMI_360_SPIN_DIRNAME     = 'optimi-360-spin';
const OPTIMI_360_SPIN_TRASH       = 'optimi_360_spin_trash';   // [ ['path' => rel, 'after' => time], ... ]
const OPTIMI_360_SPIN_GRACE_DAYS  = 14;                         // an old folder goes this long after it was replaced

// Hard caps on what the app may send us, so a broken or hostile answer can never fill the shop's
// disk. They mirror the app manifest limits (`frames` 72, `frame_px` 960) with room to spare, so a
// change on the app side needs no plugin update; a list above them is refused, nothing is fetched.
const OPTIMI_360_SPIN_FRAMES_MAX       = 360;                    // frames in one result
const OPTIMI_360_SPIN_FILE_BYTES_MAX   = 4 * 1024 * 1024;        // one listed file (a frame, spin.json, labels.json)
const OPTIMI_360_SPIN_DOWNLOAD_MAX     = 8 * 1024 * 1024;        // any one answer whose size we don't know

/** The absolute root, created with its index.php when $create. '' when uploads are not writable. */
function optimi_360_spin_frames_root(bool $create = false): string
{
    $uploads = wp_upload_dir(null, false);
    if (!empty($uploads['error']) || empty($uploads['basedir'])) {
        return '';
    }
    $root = trailingslashit((string) $uploads['basedir']) . OPTIMI_360_SPIN_DIRNAME;
    if ($create) {
        optimi_360_spin_make_dir($root);
    }

    return $root;
}

/** The public base URL of the root, from this request's upload URL (never stored). */
function optimi_360_spin_frames_url(): string
{
    $uploads = wp_upload_dir(null, false);

    return trailingslashit((string) ($uploads['baseurl'] ?? '')) . OPTIMI_360_SPIN_DIRNAME;
}

/** mkdir with an empty index.php, so a directory listing never shows the folder. */
function optimi_360_spin_make_dir(string $dir): bool
{
    if (!is_dir($dir) && !wp_mkdir_p($dir)) {
        return false;
    }
    $index = $dir . '/index.php';
    if (!is_file($index)) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an empty guard file inside our own uploads folder.
        @file_put_contents($index, "<?php\n// Silence is golden.\n");
    }

    return true;
}

/** A new random folder name, 12 lower-case letters and digits. */
function optimi_360_spin_folder_new(): string
{
    return strtolower(wp_generate_password(12, false, false));
}

/** Is this a relative frames path we wrote: "<digits>/<12 chars>" (with an optional .partial)? */
function optimi_360_spin_rel_ok($rel): bool
{
    return is_string($rel) && preg_match('#^[0-9]{1,20}/[a-z0-9]{12}(\.partial)?$#', $rel) === 1;
}

/** The absolute path of a relative frames path; '' when it is not ours. */
function optimi_360_spin_abs(string $rel): string
{
    $root = optimi_360_spin_frames_root();

    return $root !== '' && optimi_360_spin_rel_ok($rel) ? $root . '/' . $rel : '';
}

/** A WebP file: RIFF....WEBP at its start. */
function optimi_360_spin_is_webp(string $path): bool
{
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 12 bytes of a file we just wrote.
    $head = @file_get_contents($path, false, null, 0, 12);

    return is_string($head) && strlen($head) === 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP';
}

/** Does the file have the size and sha256 the status answer listed? A frame (.webp) must have a sha256. */
function optimi_360_spin_file_ok(string $path, int $bytes, string $sha256): bool
{
    if (!is_file($path) || ($bytes > 0 && (int) filesize($path) !== $bytes)) {
        return false;
    }

    if ($sha256 === '') {
        return !str_ends_with($path, '.webp');   // a frame without its sha256 is never accepted
    }

    return hash_equals(strtolower($sha256), (string) hash_file('sha256', $path));
}

/**
 * The manifest a finished folder carries (contract 4.1), read and checked:
 * version 1, generated, 72 frames listed n 0..71 with names NNNN.webp.
 * Null when it is not usable.
 */
function optimi_360_spin_manifest_read(string $dir): ?array
{
    $file = $dir . '/spin.json';
    if (!is_file($file)) {
        return null;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own manifest on disk.
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data) || (int) ($data['version'] ?? 0) !== 1) {
        return null;
    }

    return $data;
}

/** The facts the viewer needs, from a usable manifest: frames, px, poster, front. */
function optimi_360_spin_manifest_viewer(array $manifest): ?array
{
    $frames = (int) ($manifest['frames'] ?? 0);
    $files  = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
    if ($frames < 8 || $frames > OPTIMI_360_SPIN_FRAMES_MAX || count($files) !== $frames) {
        return null;
    }
    $front = 0;
    foreach ((array) ($manifest['anchors'] ?? []) as $anchor) {
        if (is_array($anchor) && ($anchor['view'] ?? null) === 'front') {
            $front = max(0, min($frames - 1, (int) ($anchor['frame'] ?? 0)));
        }
    }
    $px = max(1, (int) ($manifest['px'] ?? 960));

    return [
        'n'      => $frames,
        'poster' => max(0, min($frames - 1, (int) ($manifest['poster']['frame'] ?? $front))),
        'front'  => $front,
        'w'      => $px,
        'h'      => $px,
    ];
}

/** "0005.webp" for frame 5. */
function optimi_360_spin_frame_name(int $n): string
{
    return sprintf('%04d.webp', $n);
}

/** Rename <folder>.partial to <folder> in one step. */
function optimi_360_spin_folder_finish(string $partialRel): ?string
{
    $from = optimi_360_spin_abs($partialRel);
    $rel  = (string) preg_replace('/\.partial$/', '', $partialRel);
    $to   = optimi_360_spin_abs($rel);
    if ($from === '' || $to === '' || !is_dir($from)) {
        return null;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- one atomic step inside our own uploads folder.
    return @rename($from, $to) ? $rel : null;
}

/** Put a folder on the trash list: deleted after the grace period by the sweep, booked for its time. */
function optimi_360_spin_folder_trash(string $rel, int $days = OPTIMI_360_SPIN_GRACE_DAYS): void
{
    if (!optimi_360_spin_rel_ok($rel)) {
        return;
    }
    $trash   = get_option(OPTIMI_360_SPIN_TRASH, []);
    $trash   = is_array($trash) ? $trash : [];
    $after   = time() + $days * DAY_IN_SECONDS;
    $trash[] = ['path' => $rel, 'after' => $after];
    update_option(OPTIMI_360_SPIN_TRASH, $trash, false);
    optimi_360_spin_sweep_book($after);
}

/** One sweep event, at the earliest time asked: kept when one is booked by then already. */
function optimi_360_spin_sweep_book(int $at): void
{
    $next = wp_next_scheduled(OPTIMI_360_SPIN_SWEEP_HOOK);
    if ($next !== false && $next <= $at) {
        return;
    }
    wp_clear_scheduled_hook(OPTIMI_360_SPIN_SWEEP_HOOK);
    wp_schedule_single_event(max(time(), $at), OPTIMI_360_SPIN_SWEEP_HOOK);
}

/** The sweep for the earliest entry of the trash list, or nothing when the list is empty (activation, the upgrade). */
function optimi_360_spin_sweep_book_from_list(): void
{
    $trash = get_option(OPTIMI_360_SPIN_TRASH, []);
    $times = is_array($trash) ? array_map(static fn ($r): int => is_array($r) ? (int) ($r['after'] ?? 0) : 0, $trash) : [];
    if ($times !== []) {
        optimi_360_spin_sweep_book(min($times));
    }
}

/** Delete a folder of ours now: only inside the root, never through a symlink. */
function optimi_360_spin_folder_delete(string $rel): void
{
    $dir  = optimi_360_spin_abs($rel);
    $root = optimi_360_spin_frames_root();
    if ($dir === '' || !is_dir($dir) || is_link($dir) || !str_starts_with((string) realpath($dir), (string) realpath($root))) {
        return;
    }
    foreach ((array) glob($dir . '/*') as $file) {
        if (is_file($file) && !is_link($file)) {
            wp_delete_file($file);
        }
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own, now empty, folder.
    @rmdir($dir);
}

/** The sweep: folders whose grace period passed, unless a product still points at them; then the next sweep, or none. */
function optimi_360_spin_trash_sweep(): void
{
    $trash = get_option(OPTIMI_360_SPIN_TRASH, []);
    if (!is_array($trash) || $trash === []) {
        return;
    }
    $keep = [];
    foreach ($trash as $row) {
        $rel = is_array($row) ? (string) ($row['path'] ?? '') : '';
        if (!optimi_360_spin_rel_ok($rel)) {
            continue;
        }
        if ((int) ($row['after'] ?? 0) > time()) {
            $keep[] = $row;
            continue;
        }
        $productId = (int) strtok($rel, '/');
        $live      = get_post_meta($productId, OPTIMI_360_SPIN_SPIN_META, true);
        if (is_array($live) && ($live['path'] ?? '') === $rel) {
            continue;   // in use again (a restore of the same folder): never delete
        }
        optimi_360_spin_folder_delete($rel);
    }
    update_option(OPTIMI_360_SPIN_TRASH, $keep, false);
    optimi_360_spin_sweep_book_from_list();   // the earliest remaining `after`, or nothing
}
