<?php
if (!defined('ABSPATH')) exit;

class RANKFORGE_Image_Seo {
    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {
        // Auto-generate alt text on upload
        add_action('add_attachment', [$this, 'auto_alt_on_upload']);

        // Clean filenames, but only for images the user actually uploads.
        // This used to hang off sanitize_file_name, which WordPress applies to
        // every filename it touches — plugin zips, theme files, exports, core
        // operations — not just our media. wp_handle_upload_prefilter fires
        // only on a real upload and hands us the mime type to check.
        add_filter('wp_handle_upload_prefilter', [$this, 'clean_upload_filename']);

        // Add alt text reminder in media library
        add_filter('attachment_fields_to_edit', [$this, 'alt_text_reminder'], 20, 2);
    }

    /**
 * Auto-generate alt text from filename when image is uploaded
 */
    public function auto_alt_on_upload($attachment_id) {
        if (!wp_attachment_is_image($attachment_id)) return;

        // Skip if alt text already set
        $existing_alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        if (!empty($existing_alt)) return;

        $attachment = get_post($attachment_id);
        if (!$attachment) return;

        // Generate alt from filename
        $filename = pathinfo(get_attached_file($attachment_id), PATHINFO_FILENAME);
        $alt = $this->filename_to_alt($filename);

        // If post has a parent, append post title for context
        if ($attachment->post_parent) {
            $parent = get_post($attachment->post_parent);
            if ($parent && !empty($parent->post_title)) {
                $alt .= ' - ' . $parent->post_title;
            }
        }

        if (!empty($alt)) {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($alt));
        }

        // Also set title if empty
        if (empty($attachment->post_title) || $attachment->post_title === $filename) {
            wp_update_post([
                'ID' => $attachment_id,
                'post_title' => $this->filename_to_alt($filename),
            ]);
        }
    }

    /**
 * Convert filename to readable alt text
 * "my-awesome-photo-2024" → "My Awesome Photo 2024"
 */
    private function filename_to_alt($filename) {
        // Take the tails off the end one at a time, in whatever order they come: a size (-1200x628), a suffix (-copy,
        // -scaled, ...), and the counter core appends when the name is taken (`wp_unique_filename` turns banner-1200x628
        // into banner-1200x628-1). The counter is dropped only when it follows one of those, so a number that is the
        // name (photo-2024) stays; a size or suffix in the middle of the name stays too.
        $size   = '[-_]?\d{2,4}x\d{2,4}';
        $suffix = '[-_](?:scaled|rotated|cropped|edited|copy|final|v\d+)';
        for ($i = 0; $i < 10; $i++) {
            $before   = $filename;
            $filename = preg_replace('/^(.+(?:' . $size . '|' . $suffix . '))[-_]\d{1,3}$/i', '$1', $filename);
            $filename = preg_replace('/(?:' . $size . '|' . $suffix . ')$/i', '', $filename);
            if ($filename === $before) break;
        }

        // Replace separators with spaces
        $alt = str_replace(['-', '_', '.'], ' ', $filename);

        // Remove multiple spaces
        $alt = preg_replace('/\s+/', ' ', $alt);

        // Capitalize words
        $alt = mb_convert_case(trim($alt), MB_CASE_TITLE);

        return $alt;
    }

    /**
 * Clean filenames on upload for SEO
 * "My Photo (1).JPG" → "my-photo-1.jpg"
 */
    public function clean_upload_filename($file) {
        if (empty($file['name'])) return $file;

        $settings = get_option('rankforge_settings', []);
        if (isset($settings['image_filename_cleanup']) && !$settings['image_filename_cleanup']) {
            return $file;
        }

        // Trust the sniffed type over the browser-supplied one; some clients
        // send application/octet-stream for perfectly ordinary images.
        $checked = wp_check_filetype($file['name']);
        $type = !empty($checked['type']) ? $checked['type'] : (isset($file['type']) ? $file['type'] : '');
        if (strpos($type, 'image/') !== 0) return $file;

        $clean = $this->clean_filename($file['name']);
        if ($clean !== null) $file['name'] = $clean;

        return $file;
    }

    /**
 * Returns null when the name cannot survive the ASCII pass, so the caller
 * leaves WordPress's own sanitisation in place.
 */
    public function clean_filename($filename) {
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $name = pathinfo($filename, PATHINFO_FILENAME);

        // remove_accents first, or "café" loses its é to the ASCII filter
        // below and comes out "caf-" instead of "cafe".
        $name = remove_accents($name);
        $name = mb_strtolower($name);
        $name = str_replace(['_', ' '], '-', $name);
        $name = preg_replace('/[^a-z0-9\-]/u', '-', $name);
        $name = preg_replace('/-+/', '-', $name);
        $name = trim($name, '-');

        // A filename written entirely in a non-Latin script leaves nothing
        // behind here. Replacing it with "image-<timestamp>" throws away what
        // the author called the file and makes the media library unsearchable
        // in their own language, so hand it back untouched instead.
        if ($name === '') return null;

        return $ext !== '' ? $name . '.' . strtolower($ext) : $name;
    }

    /**
 * Show reminder in media library if alt text is missing
 */
    public function alt_text_reminder($form_fields, $post) {
        if (!wp_attachment_is_image($post->ID)) return $form_fields;

        $alt = get_post_meta($post->ID, '_wp_attachment_image_alt', true);

        if (empty($alt)) {
            $form_fields['rankforge_alt_notice'] = [
                'label' => '',
                'input' => 'html',
                'html' => '<p style="color:#D97706;font-size:14px;padding:4px 8px;background:#FFFBEB;border-radius:4px;border-left:3px solid #D97706;"><strong>Rank Forge:</strong> ' . __('This image has no alt text. Alt text helps SEO and accessibility.', 'rank-forge') . '</p>',
            ];
        }

        return $form_fields;
    }
}
