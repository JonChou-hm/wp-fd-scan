<?php
/**
 * TamRank WebP Server Output
 *
 * Optioneel: wrap wp_get_attachment_image output in <picture> met WebP source.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_WebP_Server {
    /** @var array<string,array<string,int>> folder_owners() per uploads folder, this request. */
    private $folder_owners = array();

    public function __construct() {
        // Template / API images (featured images via the_post_thumbnail,
        // galleries, theme calls to wp_get_attachment_image()).
        add_filter('wp_get_attachment_image', array($this, 'filter_attachment_image'), 10, 5);

        // Content images: Gutenberg image blocks (and classic/page-builder
        // images) are stored as raw <img> in post_content and never pass
        // through wp_get_attachment_image. WP 6.0+'s wp_content_img_tag is the
        // per-<img> seam for those, so this is where the bulk of real frontend
        // images actually get a WebP source.
        add_filter('wp_content_img_tag', array($this, 'filter_content_img_tag'), 20, 3);
    }

    /**
     * Wrap a single content <img> in <picture> with a WebP <source> when a
     * .webp twin exists on disk. The original <img> stays as the fallback, so
     * browsers without WebP support (or images without a twin) are unaffected.
     */
    public function filter_content_img_tag($filtered_image, $context = '', $attachment_id = 0) {
        $settings = tamrank_webp_get_settings();
        if (empty($settings['picture_output'])) {
            return $filtered_image;
        }
        // Skip when there is no <img>, it is already inside a <picture>, or it
        // was already wrapped in an earlier filter pass. The content-tag filter
        // can run more than once per render (e.g. in block themes) and on the
        // second pass it only sees the bare inner <img>, so we mark it on wrap.
        if (stripos($filtered_image, '<img') === false
            || stripos($filtered_image, '<picture') !== false
            || strpos($filtered_image, 'data-tamrank-webp') !== false) {
            return $filtered_image;
        }
        if (!preg_match('/\ssrc=["\']([^"\']+)["\']/i', $filtered_image, $m)) {
            return $filtered_image;
        }

        $uploads  = wp_get_upload_dir();
        $foreign  = $this->foreign_twins($attachment_id);
        $webp_src = $this->maybe_get_webp_url($m[1], $uploads, $foreign, $attachment_id);
        if (!$webp_src) {
            return $filtered_image;
        }

        // Prefer a full WebP srcset (so each responsive size maps to its twin);
        // fall back to the single WebP src when there is no srcset.
        $source_attrs = '';
        if (preg_match('/\ssrcset=["\']([^"\']+)["\']/i', $filtered_image, $ss)) {
            $webp_srcset = $this->build_webp_srcset($ss[1], $uploads, $foreign, $attachment_id);
            if ($webp_srcset) {
                $source_attrs = ' srcset="' . esc_attr($webp_srcset) . '"';
                if (preg_match('/\ssizes=["\']([^"\']+)["\']/i', $filtered_image, $sz)) {
                    $source_attrs .= ' sizes="' . esc_attr($sz[1]) . '"';
                }
            }
        }
        if ($source_attrs === '') {
            $source_attrs = ' srcset="' . esc_url($webp_src) . '"';
        }

        return '<picture><source type="image/webp"' . $source_attrs . '>' . $this->mark_img($filtered_image) . '</picture>';
    }

    /**
     * Tag the <img> so a later filter pass over already-wrapped output does not
     * wrap it a second time (idempotency marker; survives re-extraction of the
     * bare <img> from inside our <picture>).
     */
    private function mark_img($html) {
        return preg_replace('/<img(\s)/i', '<img data-tamrank-webp="1"$1', $html, 1);
    }

    /**
     * Rebuild a srcset string with WebP twins. If ANY candidate lacks a twin we
     * bail out entirely (return false) rather than emit a WebP <source> with a
     * smaller candidate set than the <img> fallback — otherwise the browser could
     * pick a lower-resolution WebP than the original JPEG/PNG path would serve.
     */
    private function build_webp_srcset($srcset, $uploads, $foreign = array(), $attachment_id = 0) {
        $out = array();
        foreach (explode(',', $srcset) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') {
                continue;
            }
            $parts      = preg_split('/\s+/', $candidate, 2);
            $webp       = $this->maybe_get_webp_url($parts[0], $uploads, $foreign, $attachment_id);
            if (!$webp) {
                // Missing twin: don't offer a strictly smaller WebP candidate set
                // than the <img> fallback — leave the original responsive srcset.
                return false;
            }
            $descriptor = isset($parts[1]) ? ' ' . $parts[1] : '';
            $out[]      = esc_url_raw($webp) . $descriptor;
        }
        return empty($out) ? false : implode(', ', $out);
    }

    public function filter_attachment_image($html, $attachment_id, $size, $icon, $attr) {
        $settings = tamrank_webp_get_settings();
        if (empty($settings['picture_output'])) {
            return $html;
        }

        $uploads = wp_get_upload_dir();
        $src = wp_get_attachment_image_src($attachment_id, $size);
        if (!$src || empty($src[0])) {
            return $html;
        }

        $url = $src[0];
        $foreign  = $this->foreign_twins($attachment_id);
        $webp_url = $this->maybe_get_webp_url($url, $uploads, $foreign, $attachment_id);
        if (!$webp_url) {
            return $html;
        }

        // Offer the full responsive WebP srcset so each size maps to its twin
        // (matches the content path); fall back to the single WebP url.
        $source_attrs = '';
        $srcset = wp_get_attachment_image_srcset($attachment_id, $size);
        if ($srcset) {
            $webp_srcset = $this->build_webp_srcset($srcset, $uploads, $foreign, $attachment_id);
            if ($webp_srcset) {
                $source_attrs = ' srcset="' . esc_attr($webp_srcset) . '"';
                $sizes_attr = wp_get_attachment_image_sizes($attachment_id, $size);
                if ($sizes_attr) {
                    $source_attrs .= ' sizes="' . esc_attr($sizes_attr) . '"';
                }
            }
        }
        if ($source_attrs === '') {
            $source_attrs = ' srcset="' . esc_url($webp_url) . '"';
        }

        return '<picture><source type="image/webp"' . $source_attrs . '>' . $this->mark_img($html) . '</picture>';
    }

    /**
     * The .webp names next to this attachment that belong to another one.
     *
     * Recorded by the generator when it found the twin's name taken (A5).
     * Without this, foto.jpg would be served another attachment's foto.webp.
     *
     * @param int $attachment_id 0 when the image is not an attachment.
     * @return string[]|null Null when nothing was recorded: no attachment ID,
     *                       or converted before the generator kept the record.
     *                       maybe_get_webp_url() then asks the attachment
     *                       records itself.
     */
    private function foreign_twins($attachment_id) {
        $attachment_id = (int) $attachment_id;
        if ($attachment_id <= 0 || !metadata_exists('post', $attachment_id, TamRank_WebP_Generator::FOREIGN_META)) {
            return null;
        }
        $foreign = get_post_meta($attachment_id, TamRank_WebP_Generator::FOREIGN_META, true);
        return is_array($foreign) ? $foreign : array();
    }

    /**
     * Is this .webp file another attachment's own file or one of its sizes,
     * for an image without a generator record?
     *
     * The same question webp_belongs_to_other_attachment() answers for the
     * generator, answered from folder_owners(). The image's own attachment is
     * the one given, or, without an ID, the attachment whose own file is the
     * source. A twin owned by any other attachment is not served; without a
     * known owner of the source, a twin that any attachment owns is not served.
     *
     * @param string $webp_path     Absolute path of the twin.
     * @param string $source_path   Absolute path of the image it would stand in for.
     * @param array  $uploads       wp_get_upload_dir().
     * @param int    $attachment_id 0 when unknown.
     * @return bool
     */
    private function owned_by_other_attachment($webp_path, $source_path, $uploads, $attachment_id) {
        $base_real = realpath($uploads['basedir']);
        $base      = trailingslashit(wp_normalize_path(false !== $base_real ? $base_real : $uploads['basedir']));
        $path      = wp_normalize_path($webp_path);
        if (0 !== strpos($path, $base)) {
            return false;
        }
        $folder = dirname(substr($path, strlen($base)));
        $folder = ('.' === $folder) ? '' : $folder;

        $owners = $this->folder_owners($folder);
        $twin   = basename($path);
        if (!isset($owners[$twin])) {
            return false;
        }
        $own = (int) $attachment_id;
        if ($own <= 0) {
            $source = basename(wp_normalize_path($source_path));
            $own    = isset($owners[$source]) ? $owners[$source] : 0;
        }
        return $owners[$twin] !== $own;
    }

    /**
     * File name => attachment ID for the attachment files in one uploads folder
     * that a twin's name can collide with: every attachment's own file, and the
     * sizes and original_image of the attachments that have a .webp among them
     * (a twin is always a .webp, so only those can own its name).
     *
     * Two queries bounded to that one folder (not its subfolders), only the
     * columns needed, and only the metadata of attachments with a .webp file is
     * read. Kept per request and in the object cache until a post or its meta
     * changes (the posts last_changed key moves on uploads and deletions too).
     *
     * @param string $folder Folder relative to the uploads directory, '' for its root.
     * @return array<string,int>
     */
    private function folder_owners($folder) {
        if (isset($this->folder_owners[$folder])) {
            return $this->folder_owners[$folder];
        }
        $cache_key = 'owners:' . md5($folder) . ':' . wp_cache_get_last_changed('posts');
        $owners    = wp_cache_get($cache_key, 'tamrank_webp');
        if (is_array($owners)) {
            $this->folder_owners[$folder] = $owners;
            return $owners;
        }

        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- attachment ownership lookup on core postmeta for images without a generator record; bounded to one folder, cached in the object cache; the IN list is %d placeholders only.
        if ('' === $folder) {
            $files = $wpdb->get_results(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value NOT LIKE '%/%'"
            );
        } else {
            $prefix = $wpdb->esc_like($folder . '/');
            $files  = $wpdb->get_results($wpdb->prepare(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s AND meta_value NOT LIKE %s",
                $prefix . '%',
                $prefix . '%/%'
            ));
        }

        $owners = array();
        $ids    = array();
        foreach ((array) $files as $row) {
            $id = (int) $row->post_id;
            $owners[basename((string) $row->meta_value)] = $id;
            $ids[] = $id;
        }

        if ($ids) {
            $in    = implode(',', array_fill(0, count($ids), '%d'));
            $metas = $wpdb->get_results($wpdb->prepare(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attachment_metadata' AND post_id IN ($in) AND meta_value LIKE %s",
                array_merge($ids, array('%' . $wpdb->esc_like('.webp"') . '%'))
            ));
            foreach ((array) $metas as $row) {
                $meta = maybe_unserialize($row->meta_value);
                if (!is_array($meta)) {
                    continue;
                }
                $id = (int) $row->post_id;
                if (!empty($meta['original_image'])) {
                    $owners[basename((string) $meta['original_image'])] = $id;
                }
                if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                    foreach ($meta['sizes'] as $size) {
                        if (!empty($size['file'])) {
                            $owners[basename((string) $size['file'])] = $id;
                        }
                    }
                }
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        wp_cache_set($cache_key, $owners, 'tamrank_webp', HOUR_IN_SECONDS);
        $this->folder_owners[$folder] = $owners;
        return $owners;
    }

    private function maybe_get_webp_url($url, $uploads, $foreign = array(), $attachment_id = 0) {
        // Vervang extensie door .webp als bestand bestaat
        $ext = pathinfo($url, PATHINFO_EXTENSION);
        // No extension, or the source is already WebP — nothing to swap.
        if (!$ext || strtolower($ext) === 'webp') {
            return false;
        }

        // Genereer WebP URL door extensie te vervangen
        $webp_url = preg_replace('/\.' . preg_quote($ext, '/') . '$/', '.webp', $url);

        // Converteer URL naar file path. Een URL buiten baseurl komt hier als
        // URL uit de str_replace en is dus geen pad; de guard zegt dat met zoveel
        // woorden in plaats van het aan file_exists() over te laten.
        $webp_path = tam_rank_uploads_path(str_replace($uploads['baseurl'], $uploads['basedir'], $webp_url));

        // Not a twin when the name belongs to another attachment (A5).
        if ($webp_path && is_array($foreign) && in_array(basename($webp_path), $foreign, true)) {
            return false;
        }

        // Controleer of WebP bestand bestaat
        if ($webp_path && file_exists($webp_path)) {
            // No generator record to go by: ask the attachment records.
            if (null === $foreign && $this->owned_by_other_attachment($webp_path, str_replace($uploads['baseurl'], $uploads['basedir'], $url), $uploads, $attachment_id)) {
                return false;
            }
            return $webp_url;
        }

        return false;
    }
}
