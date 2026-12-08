<?php
namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

/** New Arrkhive files only. Never relocates existing Media Library content. */
final class PrivateLocalFiles
{
    public const META = '_arrkhive_private_local';
    public const ACTION = 'arrkhive_memory_file';
    public const MAX_BYTES = 33554432;
    private static array $publicUploadsRoots = [];
    private static array $pendingDeletion = [];

    public static function registerHooks(): void
    {
        add_action('template_redirect', [self::class, 'blockAttachmentPage'], 0);
        add_action('pre_get_posts', [self::class, 'hidePrivateFromMediaQuery']);
        add_filter('ajax_query_attachments_args', [self::class, 'hidePrivateFromMediaArgs']);
        add_filter('rest_attachment_query', [self::class, 'hidePrivateFromMediaArgs']);
        add_filter('rest_pre_dispatch', [self::class, 'guardRestItem'], 100, 3);
        add_action('delete_attachment', [self::class, 'rememberDeletion']);
        add_action('deleted_post', [self::class, 'finishDeletion']);
        add_action('wp_ajax_' . self::ACTION, [self::class, 'handle']);
        add_action('wp_ajax_nopriv_' . self::ACTION, [self::class, 'handle']);
        add_filter('wp_get_attachment_url', [self::class, 'attachmentUrl'], 100, 2);
        add_filter('image_downsize', [self::class, 'imageDownsize'], 100, 3);
        add_filter('wp_calculate_image_srcset', [self::class, 'srcset'], 100, 5);
        add_filter('wp_get_original_image_url', [self::class, 'originalUrl'], 100, 2);
    }

    /** Private catalogue files are not public attachment pages or general Media Library results. */
    public static function blockAttachmentPage(): void
    {
        if (is_attachment() && self::isPrivate((int)get_queried_object_id())) {
            wp_die(esc_html__('File unavailable.', 'arrkhive-memory'), '', ['response'=>404]);
        }
    }

    public static function hidePrivateFromMediaArgs(array $args): array
    {
        $existing=$args['meta_query']??[];
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required privacy exclusion from WordPress Media queries; ordinary media remain visible.
        $args['meta_query']=['relation'=>'AND', ['relation'=>'OR', ['key'=>self::META,'compare'=>'NOT EXISTS'], ['key'=>self::META,'value'=>'1','compare'=>'!=']]];
        if ($existing) $args['meta_query'][]=$existing;
        return $args;
    }

    public static function hidePrivateFromMediaQuery(\WP_Query $query): void
    {
        if (! $query->is_main_query()) return;
        $type=$query->get('post_type');
        if ($query->is_attachment() || $type==='attachment' || $type==='any' || (is_array($type)&&in_array('attachment',$type,true))) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Preserve the existing main query while excluding private attachment metadata.
            $args=self::hidePrivateFromMediaArgs(['meta_query'=>$query->get('meta_query')]);
            $query->set('meta_query',$args['meta_query']);
        }
    }

    public static function guardRestItem($result, $server, \WP_REST_Request $request)
    {
        if (preg_match('~^/wp/v2/media/([1-9][0-9]*)/?$~D',$request->get_route(),$matches)) {
            $id=(int)$matches[1];
            if (self::isPrivate($id) && ! self::canRead(self::recordId($id),$id)) return new \WP_Error('arrkhive_memory_private',__('File unavailable.','arrkhive-memory'),['status'=>403]);
        }
        return $result;
    }

    public static function root()
    {
        $root = ProtectedUploads::forWrite();
        return $root === '' ? self::error() : $root;
    }

    /** Compatibility for authorised reads of already-stored files only, never a write destination. */
    private static function legacyRoot()
    {
        if (is_multisite()) return self::error();
        $configured = defined('ARRKHIVE_PRIVATE_LOCAL_DIR') ? ARRKHIVE_PRIVATE_LOCAL_DIR : '';
        if (! is_string($configured) || $configured === '' || $configured[0] !== '/' || str_contains($configured, "\0")) return self::error();
        $root = realpath($configured);
        if (! $root || rtrim($configured, '/') !== $root || ! is_dir($root) || ! is_readable($root) || ! Filesystem::get()->is_writable($root)
            || (fileperms($root) & 0777) !== 0700 || ! self::outsideWeb($root)) return self::error();
        return $root;
    }

    /** Resolve WordPress's temp preference without treating a web-served fallback as private. */
    public static function temporaryRoot(): string
    {
        $dir = realpath(get_temp_dir());
        if (! $dir || ! is_dir($dir) || ! Filesystem::get()->is_writable($dir) || ! self::outsideWeb($dir)) return '';
        // Keep explicitly configured persistent archive storage out of temporary-file allocation.
        $configured = defined('ARRKHIVE_PRIVATE_LOCAL_DIR') ? ARRKHIVE_PRIVATE_LOCAL_DIR : '';
        $archive = is_string($configured) && $configured !== '' && ! str_contains($configured, "\0") ? realpath($configured) : false;
        if ($archive && ($dir === $archive || str_starts_with($dir, rtrim($archive, '/') . '/'))) return '';
        return $dir;
    }

    /** Allocate one empty file; reject and remove even an empty tempnam fallback. */
    public static function temporaryFile(string $prefix): string
    {
        $dir = self::temporaryRoot();
        if ($dir === '') return '';
        $old = umask(0077);
        try { $file = tempnam($dir, $prefix); }
        finally { umask($old); }
        if (! $file) return '';
        if (dirname($file) !== $dir || realpath($file) !== $file || is_link($file)
            || ! Filesystem::get()->chmod($file, 0600)) {
            wp_delete_file($file);
            return '';
        }
        return $file;
    }

    private static function outsideWeb(string $path): bool
    {
        // Cache the ordinary uploads path before installing our scoped upload filter.
        $site = get_current_blog_id();
        if (! array_key_exists($site, self::$publicUploadsRoots)) {
            $uploads = wp_upload_dir(null, false);
            self::$publicUploadsRoots[$site] = (string) ($uploads['basedir'] ?? '');
        }
        $roots = [ABSPATH, WP_CONTENT_DIR, isset($_SERVER['DOCUMENT_ROOT']) ? sanitize_text_field(wp_unslash($_SERVER['DOCUMENT_ROOT'])) : '', self::$publicUploadsRoots[$site]];
        foreach ($roots as $candidate) {
            if ($candidate === '') continue;
            $web = realpath($candidate);
            $web = $web ?: rtrim($candidate, '/');
            if ($path === $web || str_starts_with($path, rtrim($web, '/') . '/')) return false;
        }
        return true;
    }

    private static function error(): \WP_Error
    {
        return new \WP_Error('arrkhive_private_local_unavailable', __('Private local storage is unavailable. Ask the owner to configure it; no public local copy was created.', 'arrkhive-memory'));
    }

    public static function isPrivate(int $id): bool
    {
        return get_post_meta($id, self::META, true) === '1';
    }

    /** Resolves only a marked attachment and a named, generated derivative; never a caller path. */
    public static function path(int $id, string $variant = 'full'): string
    {
        if (! self::isPrivate($id)) return '';
        $file = (string) get_attached_file($id, true);
        $root = self::attachmentRoot($id);
        if ($root === '') return '';
        if ($variant !== 'full') {
            $meta = wp_get_attachment_metadata($id);
            $name = $variant === 'original' ? ($meta['original_image'] ?? '') : ($meta['sizes'][$variant === 'preview_full' ? 'full' : $variant]['file'] ?? '');
            if (! is_string($name) || $name === '' || basename($name) !== $name) return '';
            $file = dirname($file) . '/' . $name;
        }
        $real = realpath($file);
        if (! $real || $real !== $file || ! str_starts_with($real, $root . '/') || ! is_file($real)
            || ! is_readable($real) || (fileperms($real) & 0077) !== 0) return '';
        return $real;
    }

    /** Resolve either the current site's dedicated store or a pre-upgrade private path. */
    public static function attachmentRoot(int $id): string
    {
        if (! self::isPrivate($id)) return '';
        $file = (string) get_attached_file($id, true);
        $new = ProtectedUploads::location()['directory'] ?? '';
        if ($new !== '' && realpath($new) === $new && str_starts_with($file, $new . '/')) return $new;
        $legacy = self::legacyRoot();
        return is_string($legacy) && str_starts_with($file, $legacy . '/') ? $legacy : '';
    }

    /** A private attachment belongs to one Arrkhive record; ordinary attachments are unaffected. */
    public static function recordId(int $id): int
    {
        $parent = (int) wp_get_post_parent_id($id);
        return $parent > 0 && get_post_type($parent) === Core::recordType() ? $parent : 0;
    }

    public static function canRead(int $record, int $attachment): bool
    {
        return is_user_logged_in() && Access::canView() && $record > 0 && get_post_type($record) === Core::recordType()
            && get_post_status($record) !== 'trash' && !MailIntake::isStaging($record) && self::recordId($attachment) === $record && current_user_can('read_post', $record);
    }

    public static function url(int $id, string $variant = 'full'): string
    {
        $record = self::recordId($id);
        if (! self::isPrivate($id) || ! self::canRead($record, $id)) return '';
        return add_query_arg(['action' => self::ACTION, 'record_id' => $record, 'attachment_id' => $id, 'variant' => $variant,
            '_wpnonce' => wp_create_nonce(self::ACTION . '_' . $record . '_' . $id)], admin_url('admin-ajax.php'));
    }

    public static function location(int $id): string
    {
        return add_query_arg(['action' => self::ACTION, 'attachment_id' => $id], admin_url('admin-ajax.php'));
    }

    public static function attachmentUrl($url, int $id)
    {
        return self::isPrivate($id) ? self::url($id) : $url;
    }

    public static function originalUrl($url, int $id)
    {
        return self::isPrivate($id) ? self::url($id, 'original') : $url;
    }

    public static function imageDownsize($value, int $id, $size)
    {
        if (! self::isPrivate($id)) return $value;
        $meta = wp_get_attachment_metadata($id);
        $variant = is_string($size) && isset($meta['sizes'][$size]) ? $size : 'full';
        $data = $variant === 'full' ? $meta : $meta['sizes'][$variant];
        if ($variant === 'full' && get_post_mime_type($id) === 'application/pdf' && isset($meta['sizes']['full'])) {
            $variant = 'preview_full';
            $data = $meta['sizes']['full'];
        }
        return [self::url($id, $variant), (int) ($data['width'] ?? 0), (int) ($data['height'] ?? 0), $variant !== 'full'];
    }

    public static function srcset($sources, $size, $src, $meta, int $id)
    {
        return self::isPrivate($id) ? false : $sources;
    }

    /** Core deletion confines itself to uploads; private files need their own confined cleanup. */
    public static function rememberDeletion(int $id): void
    {
        $path = self::path($id);
        $root = ProtectedUploads::location()['directory'] ?? '';
        if ($path === '' || $root === '' || realpath($root) !== $root) return;
        $directory = dirname($path);
        if (dirname($directory) === $root && preg_match('/^[a-f0-9]{32}$/D', basename($directory))) {
            self::$pendingDeletion[$id] = $directory;
        }
    }

    public static function finishDeletion(int $id): void
    {
        $directory = self::$pendingDeletion[$id] ?? '';
        unset(self::$pendingDeletion[$id]);
        if ($directory === '' || ! is_dir($directory) || is_link($directory)) return;
        // Every attachment gets its own random directory. Never traverse another directory.
        foreach (new \DirectoryIterator($directory) as $entry) {
            if (! $entry->isDot() && ! $entry->isDir()) wp_delete_file($entry->getPathname());
        }
        Filesystem::get()->rmdir($directory);
    }

    /** PHP upload origins are checked by WordPress; only this operation gets a private upload_dir. */
    public static function upload(array $file, int $parent = 0)
    {
        if (! is_user_logged_in() || ! Access::canContribute()) return new \WP_Error('arrkhive_private_forbidden',__('You cannot add files.','arrkhive-memory'));
        return self::ingest($file, $parent, false);
    }

    public static function sideload(array $file, int $parent = 0)
    {
        return self::ingest($file, $parent, true);
    }

    public static function fromBytes(string $name, string $bytes, int $parent)
    {
        $root = self::root();
        if (is_wp_error($root)) return self::error();
        if (strlen($bytes) > self::MAX_BYTES || $bytes === '') return new \WP_Error('arrkhive_private_size',__('Choose a non-empty file no larger than32MiB.','arrkhive-memory'));
        $tmp = self::temporaryFile('arrkhive-memory-incoming-');
        if ($tmp === '') return self::error();
        try {
            if (file_put_contents($tmp, $bytes) !== strlen($bytes)) return self::error();
            return self::sideload(['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes)], $parent);
        } finally {
            if (is_file($tmp)) wp_delete_file($tmp);
        }
    }

    private static function ingest(array $file, int $parent, bool $sideload)
    {
        $root = self::root();
        if (is_wp_error($root)) return $root;
        $tmp = $file['tmp_name'] ?? '';
        if (! is_string($tmp) || ! is_file($tmp) || ! self::outsideWeb((string) realpath($tmp))
            || filesize($tmp) > self::MAX_BYTES || filesize($tmp) <= 0) return new \WP_Error('arrkhive_private_upload',__('Please choose a non-empty file within the32MiB and host upload limits.','arrkhive-memory'));
        // WordPress temporary files and native image/PDF delegates have separate settings.
        $tempRoot = realpath(sys_get_temp_dir());
        if (! $tempRoot || ! self::outsideWeb($tempRoot)) return self::error();
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $directory = $root . '/' . bin2hex(random_bytes(16));
        $old = umask(0077);
        $filter = static function ($uploads) use ($directory) {
            return ['path' => $directory, 'basedir' => $directory, 'url' => 'arrkhive-private:', 'baseurl' => 'arrkhive-private:', 'subdir' => '', 'error' => false];
        };
        $id = 0;
        $ok = false;
        try {
            if (! Filesystem::get()->mkdir($directory, 0700)) return self::error();
            add_filter('upload_dir', $filter, PHP_INT_MAX);
            $overrides = ['test_form' => false];
            $result = $sideload ? wp_handle_sideload($file, $overrides) : wp_handle_upload($file, $overrides);
            if (! empty($result['error'])) return new \WP_Error('arrkhive_private_upload', $result['error']);
            $path = $result['file'];
            if (dirname($path) !== $directory || ! Filesystem::get()->chmod($path, 0600)) return self::error();
            $id = wp_insert_attachment(['post_mime_type' => $result['type'], 'post_title' => pathinfo(sanitize_file_name($file['name']), PATHINFO_FILENAME),
                'post_status' => 'inherit', 'post_parent' => $parent, 'guid' => ''], $path, $parent, true);
            if (is_wp_error($id)) { $id = 0; return self::error(); }
            update_post_meta($id, self::META, '1');
            update_post_meta($id, '_wp_attached_file', $path);
            // Avoid WordPress creating unmarked secondary album-art attachments.
            // Audio/video originals remain downloadable; inline previews are raster images/PDF sizes only.
            $mime = (string) $result['type'];
            $metadata = str_starts_with($mime, 'image/') || $mime === 'application/pdf'
                ? wp_generate_attachment_metadata($id, $path) : [];
            if (is_array($metadata)) wp_update_attachment_metadata($id, $metadata);
            $generatedPath = (string) get_attached_file($id, true);
            update_post_meta($id, '_wp_attached_file', $generatedPath);
            // All generated sizes, scaled originals and PDF preview images stay in this directory.
            foreach (new \DirectoryIterator($directory) as $entry) {
                if ($entry->isDot()) continue;
                if ($entry->isLink() || ! $entry->isFile() || ! Filesystem::get()->chmod($entry->getPathname(), 0600)) return self::error();
            }
            remove_filter('upload_dir', $filter, PHP_INT_MAX);
            if (self::path($id) === '') return self::error();
            $ok = true;
            return $id;
        } finally {
            remove_filter('upload_dir', $filter, PHP_INT_MAX);
            umask($old);
            if (! $ok) {
                if ($id) wp_delete_attachment($id, true);
                // Only this invocation's random directory; never a legacy file or caller's source.
                if (is_dir($directory)) {
                    foreach (new \DirectoryIterator($directory) as $entry) if (! $entry->isDot() && ! $entry->isDir()) wp_delete_file($entry->getPathname());
                    Filesystem::get()->rmdir($directory);
                }
            }
        }
    }

    /** Same raster classification for file-action labels and actual delivery. */
    public static function inlineImageMime(string $path): string
    {
        if ($path === '' || ! is_file($path)) return '';
        $mime = class_exists('finfo') ? (new \finfo(FILEINFO_MIME_TYPE))->file($path) : '';
        return in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) && @getimagesize($path) !== false ? $mime : '';
    }

    public static function isInlineImage(int $id, string $variant = 'full'): bool
    {
        return self::inlineImageMime(self::path($id, $variant)) !== '';
    }

    public static function response(array $query, string $method): array
    {
        if ($method !== 'GET') return self::result(405);
        if (! is_user_logged_in() || ! Access::canView()) return self::result(403);
        if (array_diff(array_keys($query), ['action', 'record_id', 'attachment_id', 'variant', '_wpnonce']) || ($query['action'] ?? '') !== self::ACTION) return self::result(400);
        foreach (['record_id', 'attachment_id'] as $key) if (! is_scalar($query[$key] ?? null) || ! preg_match('/^[1-9][0-9]{0,9}$/D', (string) $query[$key])) return self::result(400);
        $record = (int) $query['record_id']; $id = (int) $query['attachment_id'];
        $variant = $query['variant'] ?? 'full';
        if (! is_string($variant) || ! preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $variant)) return self::result(400);
        if (! is_string($query['_wpnonce'] ?? null) || ! wp_verify_nonce($query['_wpnonce'], self::ACTION . '_' . $record . '_' . $id) || ! self::canRead($record, $id)) return self::result(403);
        $path = self::path($id, $variant);
        if ($path === '') return self::result(404);
        $size = filesize($path);
        if ($size === false || $size > self::MAX_BYTES) return self::result(413);
        $bytes = file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($bytes === false || strlen($bytes) !== $size) return self::result(502);
        $mime = self::inlineImageMime($path);
        $inline = $mime !== '';
        $r = self::result(200, $bytes, $inline ? $mime : 'application/octet-stream');
        $r['headers']['Content-Disposition'] = ($inline ? 'inline' : 'attachment') . '; filename="' . sanitize_file_name(basename($path)) . '"';
        return $r;
    }

    private static function result(int $status, string $body = '', string $mime = 'text/plain; charset=UTF-8'): array
    {
        if ($status !== 200) $body = __('File unavailable. Check your Arrkhive access or contact the owner.', 'arrkhive-memory');
        return ['status' => $status, 'body' => $body, 'headers' => ['Content-Type' => $mime, 'Content-Length' => (string) strlen($body),
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0', 'Pragma' => 'no-cache', 'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer', 'Content-Security-Policy' => "default-src 'none'; sandbox"]];
    }

    public static function handle(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- response() validates a session/record nonce before reading bytes; GET only.
        $query = map_deep(wp_unslash($_GET), 'sanitize_text_field');
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        $response = self::response($query, $method);
        header_remove('Access-Control-Allow-Origin'); header_remove('Access-Control-Allow-Credentials');
        status_header($response['status']);
        foreach ($response['headers'] as $key => $value) header($key . ': ' . $value);
        header('Vary: Cookie');
        if ($response['status'] === 405) header('Allow: GET');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authenticated exact binary bytes, raster-only inline; all other types are sandboxed nosniff attachments. Escaping corrupts files.
        echo $response['body']; exit;
    }
}
