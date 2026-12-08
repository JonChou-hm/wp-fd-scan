<?php
/**
 * Plugin Name: Crates Product Image Processor for WooCommerce
 * Description: Automatically trims, resizes, and pads product images onto a branded canvas background before thumbnails are cut, to prevent cropping. Covers JPEG, PNG and WebP, product-screen uploads and images pulled in by the WooCommerce CSV product importer. Includes a Media Library bulk-processing tool for existing images.
 * Version:     1.4.0
 * Author:      Crates Digital
 * Author URI:  https://cratesdigital.com
 * License:     GPL2
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: product-image-processor
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('CDPIP_VERSION', '1.4.0');
define('CDPIP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CDPIP_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Default tolerance for background removal, as a percentage.
 *
 * Deliberately much lower than the trim tolerance. Trimming only removes uniform rows
 * and columns from the outside in, so it stops the moment it meets the product — a wide
 * tolerance there is harmless. Background removal is a flood fill, so it PROPAGATES:
 * any tolerance wide enough to include a light-grey product body will let the fill walk
 * out of the backdrop and eat into the product itself.
 */
define('CDPIP_DEFAULT_BG_FUZZ', 6);

/**
 * Tolerance used as the "definitely background only" reference when checking whether a
 * requested background-removal tolerance is leaking into the product.
 */
define('CDPIP_BG_FUZZ_REFERENCE', 0.02);

require_once CDPIP_PLUGIN_DIR . 'includes/bulk-processing.php';

// 1. Create the Administration Settings Menu Item
add_action('admin_menu', 'cdpip_add_settings_page');
function cdpip_add_settings_page() {
    add_options_page(
        __('Image Processor Settings', 'product-image-processor'),
        __('Product Image Processor', 'product-image-processor'),
        'manage_options',
        'product-image-processor',
        'cdpip_render_settings_page'
    );
}

// 2. Register Plugin Settings to the Database
add_action('admin_init', 'cdpip_register_settings');
function cdpip_register_settings() {
    register_setting('cdpip_settings_group', 'cdpip_canvas_width', [
        'type'              => 'integer',
        'default'           => 1200,
        'sanitize_callback' => 'cdpip_sanitize_canvas_dimension',
    ]);
    register_setting('cdpip_settings_group', 'cdpip_canvas_height', [
        'type'              => 'integer',
        'default'           => 1200,
        'sanitize_callback' => 'cdpip_sanitize_canvas_dimension',
    ]);
    register_setting('cdpip_settings_group', 'cdpip_padding', [
        'type'              => 'integer',
        'default'           => 120,
        'sanitize_callback' => 'cdpip_sanitize_padding',
    ]);
    register_setting('cdpip_settings_group', 'cdpip_bg_color', [
        'type'              => 'string',
        'default'           => '#eeeeee',
        'sanitize_callback' => 'cdpip_sanitize_bg_color',
    ]);
    register_setting('cdpip_settings_group', 'cdpip_trim_fuzz', [
        'type'              => 'integer',
        'default'           => 20,
        'sanitize_callback' => 'cdpip_sanitize_fuzz_percentage',
    ]);
    register_setting('cdpip_settings_group', 'cdpip_bg_fuzz', [
        'type'              => 'integer',
        'default'           => CDPIP_DEFAULT_BG_FUZZ,
        'sanitize_callback' => 'cdpip_sanitize_fuzz_percentage',
    ]);
    register_setting('cdpip_settings_group', 'cdpip_upscale_small', [
        'type'              => 'boolean',
        'default'           => false,
        'sanitize_callback' => 'rest_sanitize_boolean',
    ]);
    register_setting('cdpip_settings_group', 'cdpip_process_imports', [
        'type'              => 'boolean',
        'default'           => true,
        'sanitize_callback' => 'rest_sanitize_boolean',
    ]);
}

// Sanitization helpers for the settings above.
function cdpip_sanitize_canvas_dimension($value) {
    // Canvas width/height must be a positive integer; enforce the same
    // 100px floor shown as the "min" attribute on the settings page inputs.
    $value = absint($value);
    return $value >= 100 ? $value : 100;
}

/**
 * Padding must leave a usable area inside the canvas. Previously this was a bare
 * absint(), so a padding value of half the canvas (or more) produced a zero/negative
 * drawable area and every single image was silently skipped with no feedback anywhere.
 * Clamp it against the canvas being saved in the same request and tell the admin.
 */
function cdpip_sanitize_padding($value) {
    $value = absint($value);

    // options.php has already verified the settings-group nonce before any sanitize
    // callback runs, so reading the sibling fields from the same submission is safe.
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified upstream by options.php.
    // absint() is applied directly to the superglobal (rather than relying on the
    // cdpip_sanitize_canvas_dimension() call to do it) so static analysis can see the
    // input being sanitized at the point of access.
    $width = isset($_POST['cdpip_canvas_width'])
        ? cdpip_sanitize_canvas_dimension(absint(wp_unslash($_POST['cdpip_canvas_width'])))
        : (int) get_option('cdpip_canvas_width', 1200);
    $height = isset($_POST['cdpip_canvas_height'])
        ? cdpip_sanitize_canvas_dimension(absint(wp_unslash($_POST['cdpip_canvas_height'])))
        : (int) get_option('cdpip_canvas_height', 1200);
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    // Leave at least a 2px drawable area on the smaller axis.
    $max_padding = (int) floor((min($width, $height) - 2) / 2);
    if ($max_padding < 0) {
        $max_padding = 0;
    }

    if ($value > $max_padding) {
        add_settings_error(
            'cdpip_padding',
            'cdpip_padding_too_large',
            sprintf(
                /* translators: 1: padding value entered, 2: padding value actually saved. */
                __('Padding of %1$dpx leaves no room inside your canvas, so it was reduced to %2$dpx. Padding is applied to both sides of each axis, so it must stay below half your smallest canvas dimension.', 'product-image-processor'),
                $value,
                $max_padding
            ),
            'error'
        );
        $value = $max_padding;
    }

    return $value;
}

function cdpip_sanitize_bg_color($value) {
    // sanitize_hex_color() returns null/empty for invalid input; fall back
    // to the documented default rather than storing an empty value.
    $sanitized = sanitize_hex_color($value);
    return $sanitized ? $sanitized : '#eeeeee';
}

function cdpip_sanitize_fuzz_percentage($value) {
    // Clamp to 0-100, matching the min/max attributes on the settings page input.
    $value = absint($value);
    return min(100, max(0, $value));
}

// 3. Render the HTML Settings UI Interface
function cdpip_render_settings_page() {
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Product Image Processor Settings', 'product-image-processor'); ?></h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('cdpip_settings_group');
            do_settings_sections('cdpip_settings_group');

            $width   = get_option('cdpip_canvas_width', 1200);
            $height  = get_option('cdpip_canvas_height', 1200);
            $padding = get_option('cdpip_padding', 120);
            $color   = get_option('cdpip_bg_color', '#eeeeee');
            $fuzz    = get_option('cdpip_trim_fuzz', 20);
            $bg_fuzz = get_option('cdpip_bg_fuzz', CDPIP_DEFAULT_BG_FUZZ);
            $upscale = get_option('cdpip_upscale_small', false);
            $imports = get_option('cdpip_process_imports', true);
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Canvas Width (px)', 'product-image-processor'); ?></th>
                    <td><input type="number" name="cdpip_canvas_width" value="<?php echo esc_attr($width); ?>" class="regular-text" min="100" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Canvas Height (px)', 'product-image-processor'); ?></th>
                    <td><input type="number" name="cdpip_canvas_height" value="<?php echo esc_attr($height); ?>" class="regular-text" min="100" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Internal Padding / Offset (px)', 'product-image-processor'); ?></th>
                    <td>
                        <input type="number" name="cdpip_padding" value="<?php echo esc_attr($padding); ?>" class="regular-text" min="0" />
                        <p class="description"><?php esc_html_e('Distance from the actual edges of the object to the edge of the canvas boundary. Applied to both sides, so it must stay below half your smallest canvas dimension.', 'product-image-processor'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Canvas Background Color', 'product-image-processor'); ?></th>
                    <td>
                        <input type="text" name="cdpip_bg_color" value="<?php echo esc_attr($color); ?>" class="regular-text" placeholder="#eeeeee" />
                        <p class="description"><?php esc_html_e('Use standard Hex color notation.', 'product-image-processor'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Trim Tolerance / Fuzz (%)', 'product-image-processor'); ?></th>
                    <td>
                        <input type="number" name="cdpip_trim_fuzz" value="<?php echo esc_attr($fuzz); ?>" class="regular-text" min="0" max="100" />
                        <p class="description"><?php esc_html_e('How aggressively the outer margin is cropped away. Trimming works inward from the edges and stops as soon as it meets the product, so a generous value here is safe.', 'product-image-processor'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Background Removal Tolerance (%)', 'product-image-processor'); ?></th>
                    <td>
                        <input type="number" name="cdpip_bg_fuzz" value="<?php echo esc_attr($bg_fuzz); ?>" class="regular-text" min="0" max="100" />
                        <p class="description">
                            <?php esc_html_e('How close to the backdrop colour a pixel must be to be erased when clearing the leftover edge halo. Keep this LOW. Unlike trimming, this spreads outward from the image corners, so a high value on a light-coloured product (silver, white, pale grey) will let it flow out of the backdrop and eat into the product itself. Set to 0 to disable background removal entirely and keep the trimmed image exactly as-is.', 'product-image-processor'); ?>
                        </p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Upscale Small Images', 'product-image-processor'); ?></th>
                    <td>
                        <input type="hidden" name="cdpip_upscale_small" value="0" />
                        <label>
                            <input type="checkbox" name="cdpip_upscale_small" value="1" <?php checked($upscale, true); ?> />
                            <?php esc_html_e('Scale images up to fill the available canvas space', 'product-image-processor'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('If disabled (default), images smaller than the canvas padding area are kept at their original size and simply centered — avoiding pixelation. If enabled, small images are stretched up to fit, which may reduce quality.', 'product-image-processor'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('CSV Product Imports', 'product-image-processor'); ?></th>
                    <td>
                        <input type="hidden" name="cdpip_process_imports" value="0" />
                        <label>
                            <input type="checkbox" name="cdpip_process_imports" value="1" <?php checked($imports, true); ?> />
                            <?php esc_html_e('Process images downloaded from external URLs by the WooCommerce product CSV importer', 'product-image-processor'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('When a CSV row lists an image by its full URL on another site, WooCommerce downloads it into your Media Library; with this enabled, it is processed onto your canvas before its thumbnails are made. Images the CSV refers to that are already in your Media Library are reused as they are and not processed again.', 'product-image-processor'); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

// 4. Intercept upload immediately upon hitting the server before sub-sizes exist
add_filter('wp_handle_upload', 'cdpip_process_image_before_thumbnails');
function cdpip_process_image_before_thumbnails($upload) {
    // Basic verification that we are handling an image file
    if (empty($upload['file']) || !empty($upload['error'])) {
        return $upload;
    }

    $mime_type = isset($upload['type']) ? $upload['type'] : '';
    if (!in_array($mime_type, cdpip_supported_mime_types(), true)) {
        return $upload;
    }

    // Context validation: Confirm the file is being uploaded inside a product page context.
    // Note: $post_id here is used only to look up context (which product is being edited);
    // it does not perform any privileged action on its own. The actual authorization gate is
    // the current_user_can('edit_post', $post_id) check below. A nonce check is intentionally
    // not enforced here because this filter runs inside WordPress's own upload flow, which has
    // already verified its own nonce, and because the filter can legitimately fire from several
    // different upload contexts (product edit screen, gallery uploader, bulk import) that don't
    // share one nonce action name.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only context lookup, see note above.
    $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
    // phpcs:enable WordPress.Security.NonceVerification.Recommended

    if ($post_id === 0 || get_post_type($post_id) !== 'product') {
        return $upload;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return $upload;
    }

    // The actual image processing is shared with the bulk/retroactive processor
    // (see includes/bulk-processing.php) so both entry points stay in sync.
    cdpip_process_image_file($upload['file']);

    return $upload;
}

/**
 * Process images the WooCommerce product CSV importer downloads from external URLs.
 *
 * The importer fetches each external image with wc_rest_upload_image_from_url(), which
 * fires this action once the file is on disk and before the attachment and its sub-sizes
 * are created, so the processed file is the one thumbnails get cut from. The upload filter
 * above also runs for that download, but skips it: the importer's request carries no
 * post_id. Images the CSV names that are already in the Media Library (by uploads URL,
 * filename, or an earlier import of the same URL) never reach this point and are reused
 * untouched.
 *
 * The same helper serves the WooCommerce REST API, so this only acts once the importer
 * has started on a row in the current request. The importer has already checked the
 * user's permission to import products before it gets that far.
 *
 * @param array  $file      wp_handle_sideload() result: 'file', 'url', 'type'.
 * @param string $image_url Source URL from the CSV.
 * @return void
 */
add_action('woocommerce_rest_api_uploaded_image_from_url', 'cdpip_process_imported_image', 10, 2);
function cdpip_process_imported_image($file, $image_url = '') {
    if (!did_action('woocommerce_product_import_before_process_item')) {
        return;
    }

    if (!get_option('cdpip_process_imports', true)) {
        return;
    }

    if (empty($file['file']) || !empty($file['error'])) {
        return;
    }

    $mime_type = isset($file['type']) ? $file['type'] : '';
    if (!in_array($mime_type, cdpip_supported_mime_types(), true)) {
        return;
    }

    cdpip_process_image_file($file['file']);
}

/**
 * MIME types this plugin will process.
 *
 * @return string[]
 */
function cdpip_supported_mime_types() {
    return apply_filters('cdpip_supported_mime_types', ['image/jpeg', 'image/png', 'image/webp']);
}

/**
 * Remember a file processed before its attachment exists, so the attachment can be tagged
 * once WordPress creates it (see cdpip_tag_new_attachment()).
 *
 * @param string|null $file_path   Absolute path of the processed file, or null to read.
 * @param string      $backup_name Backup filename in cdpip-originals, or '' if none was made.
 * @return array Map of normalised file path => backup filename.
 */
function cdpip_pending_attachments($file_path = null, $backup_name = '') {
    static $pending = [];

    if ($file_path !== null) {
        $pending[wp_normalize_path($file_path)] = $backup_name;
    }

    return $pending;
}

/**
 * Tag an attachment whose file was processed on its way in, the same way the bulk tool
 * tags the ones it processes. Without this, an image processed at upload or import time
 * looked unprocessed to the bulk tool, which then neither warned before running it through
 * a second time nor found its original backup.
 *
 * @param int $attachment_id New attachment ID.
 * @return void
 */
add_action('add_attachment', 'cdpip_tag_new_attachment');
function cdpip_tag_new_attachment($attachment_id) {
    $pending = cdpip_pending_attachments();
    if (empty($pending)) {
        return;
    }

    $file_path = get_attached_file($attachment_id, true);
    if (empty($file_path)) {
        return;
    }

    $key = wp_normalize_path($file_path);
    if (!array_key_exists($key, $pending)) {
        return;
    }

    update_post_meta($attachment_id, '_cdpip_processed', time());
    if ($pending[$key] !== '') {
        update_post_meta($attachment_id, '_cdpip_backup_file', $pending[$key]);
    }
}

/**
 * Core image processing routine: trim, de-halo, orient, and composite onto
 * the configured canvas. Shared by the upload-time hook above and the bulk
 * processing AJAX handler in includes/bulk-processing.php.
 *
 * @param string $file_path     Absolute path to the image file to process in place.
 * @param int    $attachment_id Optional attachment ID, used to de-duplicate original backups.
 * @return bool True on success, false if processing was skipped or failed.
 */
function cdpip_process_image_file($file_path, $attachment_id = 0) {
    if (!class_exists('Imagick') || empty($file_path) || !file_exists($file_path)) {
        return false;
    }

    $image  = null;
    $canvas = null;

    try {
        $canvas_w = (int) get_option('cdpip_canvas_width', 1200);
        $canvas_h = (int) get_option('cdpip_canvas_height', 1200);
        $padding  = (int) get_option('cdpip_padding', 120);
        $bg_color = sanitize_hex_color(get_option('cdpip_bg_color', '#eeeeee')) ?: '#eeeeee';
        $fuzz_pct = (int) get_option('cdpip_trim_fuzz', 20) / 100;
        $bg_fuzz_pct = (int) get_option('cdpip_bg_fuzz', CDPIP_DEFAULT_BG_FUZZ) / 100;
        $upscale_small = (bool) get_option('cdpip_upscale_small', false);

        // Calculate limits inside padding before doing any work, so a misconfigured
        // canvas/padding combination bails out before we touch the file.
        $max_allowed_w = $canvas_w - ($padding * 2);
        $max_allowed_h = $canvas_h - ($padding * 2);

        if ($max_allowed_w <= 0 || $max_allowed_h <= 0) {
            return false;
        }

        // Cap Imagick's own memory/map usage so one unusually large upload
        // (e.g. a 40MP phone photo) can't exhaust PHP's memory limit and
        // affect other requests on shared hosting.
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 256 * 1024 * 1024);

        $image = new Imagick($file_path);

        // An animated WebP (or APNG) loads as several frames, and the canvas below is a
        // single frame, so processing would flatten the animation into one still. Leave
        // animations exactly as uploaded.
        if ($image->getNumberImages() > 1) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional production logging.
            error_log(sprintf('Product Image Processor: skipped an animated image (file: %s)', $file_path));
            return false;
        }

        // Correct any EXIF-based rotation (e.g. from phone cameras) before
        // trimming/measuring, so dimensions and composition are accurate.
        // Guarded because some hosts run Imagick builds without this method.
        if (method_exists($image, 'autoOrientImage')) {
            $image->autoOrientImage();
        }

        // Supplier-provided product photography is frequently CMYK. Compositing a
        // CMYK image onto an sRGB canvas produces visibly wrong colours, so normalise
        // the source before anything else measures or blends it.
        if ($image->getImageColorspace() !== Imagick::COLORSPACE_SRGB) {
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }

        // Trim existing raw edges out
        $quantum_range = Imagick::getQuantumRange();
        $fuzz = $fuzz_pct * $quantum_range['quantumRangeLong'];

        $image->trimImage($fuzz);
        $image->setImagePage(0, 0, 0, 0);

        // Guard against trimming an image down to nothing (e.g. a near solid-colour
        // source). ImageMagick returns a 1x1 image in that case, NOT a 0x0 one — the
        // previous "=== 0" check therefore never fired, and a solid-colour source got
        // blown up into a single-pixel smear that overwrote the original.
        if ($image->getImageWidth() <= 1 || $image->getImageHeight() <= 1) {
            return false;
        }

        // Remove the leftover background halo.
        //
        // 1.3.0 used transparentPaintImage(), a GLOBAL operation that erased every
        // matching pixel anywhere in the frame — including white areas inside the
        // product. 1.3.1 replaced that with a corner-seeded flood fill, which protects
        // *disconnected* interior areas but still propagates through anything connected
        // to the backdrop. On a light-coloured product (silver, white, pale grey) whose
        // body is within tolerance of the backdrop, the fill walks straight out of the
        // background and into the chassis.
        //
        // This step therefore has its own, much lower tolerance than trimming, plus a
        // guard that measures whether the requested tolerance is leaking and backs it
        // off if so. See cdpip_remove_background_halo().
        cdpip_remove_background_halo($image, $bg_fuzz_pct, $quantum_range['quantumRangeLong'], $file_path);

        // Proportional constraint scaling.
        // Always scale DOWN oversized images to fit; only scale UP undersized images if
        // the admin has opted into it (avoids pixelation by default). The ratio is
        // computed explicitly rather than relying on scaleImage()'s "bestfit" flag,
        // whose enlargement behaviour differs between Imagick builds. resizeImage() with
        // a Lanczos filter also resamples noticeably better than scaleImage() for the
        // large downscales typical of product photography.
        $src_w = $image->getImageWidth();
        $src_h = $image->getImageHeight();
        $ratio = min($max_allowed_w / $src_w, $max_allowed_h / $src_h);

        if ($ratio < 1 || ($upscale_small && $ratio > 1)) {
            $new_w = max(1, (int) round($src_w * $ratio));
            $new_h = max(1, (int) round($src_h * $ratio));
            $image->resizeImage($new_w, $new_h, Imagick::FILTER_LANCZOS, 1, false);
        }

        // Prepare new source frame layout
        $canvas = new Imagick();
        $canvas->newImage($canvas_w, $canvas_h, $bg_color);

        $format = $image->getImageFormat();
        $canvas->setImageFormat($format);

        // compositeImage() takes integers. Odd-sized images previously produced a
        // fractional offset here, which throws an implicit-conversion deprecation on
        // PHP 8.1+ and will be a TypeError in PHP 9.
        $x = (int) round(($canvas_w - $image->getImageWidth()) / 2);
        $y = (int) round(($canvas_h - $image->getImageHeight()) / 2);

        // Overlay the product image onto the canvas. The background has already been
        // made transparent above, so a plain COMPOSITE_OVER places the product cleanly
        // on the canvas colour with no halo and no colour tinting.
        $canvas->compositeImage($image, Imagick::COMPOSITE_OVER, $x, $y);

        // Flatten away the (now fully opaque) alpha channel for lossy formats, and honour
        // WordPress's configured quality instead of falling back to Imagick's default,
        // which ignored the jpeg_quality filter entirely and produced unpredictable file
        // sizes. Dropping the alpha plane also keeps WebP output from carrying a fully
        // opaque one it doesn't need.
        $format_lc = strtolower($format);
        if (in_array($format_lc, ['jpg', 'jpeg', 'webp'], true)) {
            if (defined('Imagick::ALPHACHANNEL_REMOVE')) {
                $canvas->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            } elseif (defined('Imagick::ALPHACHANNEL_DEACTIVATE')) {
                $canvas->setImageAlphaChannel(Imagick::ALPHACHANNEL_DEACTIVATE);
            }
        }

        if ($format_lc === 'webp') {
            // Lossy WebP at WordPress's own WebP default (86), adjustable through the same
            // core filter WordPress uses for the WebP sub-sizes it generates.
            $canvas->setOption('webp:lossless', 'false');
            $canvas->setImageCompressionQuality(
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 'wp_editor_set_quality' is a WordPress core filter being applied, not a hook introduced by this plugin.
                (int) apply_filters('wp_editor_set_quality', 86, 'image/webp', ['width' => $canvas_w, 'height' => $canvas_h])
            );
        } elseif ($format_lc === 'jpg' || $format_lc === 'jpeg') {
            $canvas->setImageCompression(Imagick::COMPRESSION_JPEG);
            $canvas->setImageCompressionQuality(
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 'jpeg_quality' is a WordPress core filter being applied, not a hook introduced by this plugin.
                (int) apply_filters('jpeg_quality', 82, 'image_resize')
            );
        }

        // Keep a copy of the untouched original in case the trim/fuzz/canvas
        // settings produce an unwanted result — without this, recovering the
        // source means re-uploading it from scratch.
        // Stored in a dedicated plugin subdirectory under the uploads folder,
        // resolved at runtime via wp_upload_dir() (never a hard-coded path),
        // rather than next to the processed file in the general uploads path.
        $backup_name = cdpip_backup_original_file($file_path, $attachment_id);

        // Overwrite the uploaded full-sized file instantly
        $canvas->writeImage($file_path);

        // No attachment exists yet at upload/import time; tag it once WordPress makes it.
        if ($attachment_id <= 0) {
            cdpip_pending_attachments($file_path, $backup_name);
        }

        return true;
    } catch (\Throwable $e) {
        // Intentional production error logging (not leftover debug code) — without this,
        // a processing failure fails silently and looks like the plugin isn't running at all.
        // The file path is included because a bare message is useless when 200 images are
        // being processed in a bulk run.
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional production error logging, see note above.
        error_log(sprintf('Product Image Processor: %s (file: %s)', $e->getMessage(), $file_path));
        return false;
    } finally {
        // Every exit path above returns directly, so clean-up lives here. This matters
        // under a bulk run on shared hosting, where a few hundred leaked Imagick handles
        // will exhaust the memory limit.
        if ($image instanceof Imagick) {
            $image->clear();
            $image->destroy();
        }
        if ($canvas instanceof Imagick) {
            $canvas->clear();
            $canvas->destroy();
        }
    }
}

/**
 * Make the connected background region transparent, without letting the fill eat into
 * the product.
 *
 * The fill is seeded from each of the four corners using that corner's own colour as
 * the target, so it only ever travels through background that touches the frame edge.
 * A corner that happens to sit on the product simply fills nothing, and the remaining
 * corners still do their job.
 *
 * Before committing, the requested tolerance is checked for leakage on a downscaled
 * probe copy: a correct background removal takes away roughly the same area as an
 * extremely tight tolerance does, because the halo it adds is only a thin fringe. If
 * the requested tolerance removes materially more than that, the fill has escaped into
 * the product, and the tolerance is stepped down until it hasn't.
 *
 * @param Imagick $image        Image to modify in place (already trimmed).
 * @param float   $fuzz_pct     Requested tolerance, 0..1.
 * @param float   $quantum_long Quantum range for this Imagick build.
 * @param string  $file_path    Only used for log context.
 * @return void
 */
function cdpip_remove_background_halo(Imagick $image, $fuzz_pct, $quantum_long, $file_path = '') {
    if ($fuzz_pct <= 0 || !method_exists($image, 'floodFillPaintImage')) {
        return; // Explicitly disabled, or unsupported build — leave the trim as-is.
    }

    // floodFillPaintImage() will not create an alpha channel for us the way
    // transparentPaintImage() did, so enable it explicitly first. This must be SET, not
    // ACTIVATE: on ImageMagick 7, ACTIVATE switches on an alpha channel for a JPEG without
    // initialising it, so the image starts out randomly (often fully) transparent. That
    // produced blank canvases and streaked products in 1.3.1/1.3.2. SET initialises a new
    // channel to opaque and keeps any transparency the source already has.
    $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);

    $safe_pct = cdpip_pick_safe_background_fuzz($image, $fuzz_pct, $quantum_long);

    if ($safe_pct < $fuzz_pct) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional production logging.
        error_log(sprintf(
            'Product Image Processor: background removal tolerance reduced from %.0f%% to %.0f%% because the fill was spreading into the product (file: %s). Lower the Background Removal Tolerance setting if this happens often.',
            $fuzz_pct * 100,
            $safe_pct * 100,
            $file_path
        ));
    }

    cdpip_flood_fill_corners($image, $safe_pct * $quantum_long);
}

/**
 * Flood-fill transparency inward from each corner of the image.
 *
 * 1.3.1/1.3.2 painted 'transparent' straight into the image with CHANNEL_ALPHA. On
 * ImageMagick 7 that restricts the fill's colour COMPARISON to the alpha channel too, so
 * the fill matched on alpha alone rather than on colour and could run straight into the
 * product. Once a corner had been made transparent, the next corner also used that
 * transparent pixel as its target, which spread the damage further.
 *
 * The fill now runs on an opaque working copy and paints a marker colour, which floods
 * correctly on both ImageMagick 6 and 7. The marked region is then turned into a mask and
 * multiplied into the image's alpha, so any transparency the source already had is kept.
 *
 * Seeding from the four corner pixels alone also missed backdrop: after trimming, the
 * product touches every edge, which can split the backdrop into pockets that touch an edge
 * but none of the corners (e.g. between two legs of a stand). Each backdrop-coloured corner
 * therefore gets a 1px frame of its own colour around the working copy and the fill starts
 * from that frame, so it reaches every edge-connected pocket. Corners that sit on the
 * product rather than the backdrop are not used as seeds.
 *
 * @param Imagick $image Image to modify in place.
 * @param float   $fuzz  Tolerance in quantum units.
 * @return void
 */
function cdpip_flood_fill_corners(Imagick $image, $fuzz) {
    $w = $image->getImageWidth();
    $h = $image->getImageHeight();

    $corners = [
        [0, 0],
        [$w - 1, 0],
        [0, $h - 1],
        [$w - 1, $h - 1],
    ];

    $marker = new ImagickPixel('rgb(255,0,255)');
    $work   = null;

    try {
        $work = clone $image;
        $work->setImagePage(0, 0, 0, 0);

        // Flatten any existing transparency onto white so the fill sees an opaque image
        // and can travel through already-transparent backdrop like any other backdrop.
        $work->setImageBackgroundColor(new ImagickPixel('white'));
        $work->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);

        // The marker has to be unique in the image, or a product pixel that happens to be
        // exactly that colour would be treated as background. Nudge any such pixel aside.
        $work->opaquePaintImage($marker, new ImagickPixel('rgb(254,0,255)'), 0, false);

        $targets = [];
        foreach ($corners as $corner) {
            $targets[] = $work->getImagePixelColor($corner[0], $corner[1]);
        }

        foreach (cdpip_backdrop_corner_colors($targets, $fuzz) as $target) {
            try {
                // Frame the image in this corner's colour and flood from the frame, then
                // crop the frame back off.
                $work->borderImage($target, 1, 1);
                $work->floodFillPaintImage($marker, $fuzz, $target, 0, 0, false);
                $work->cropImage($w, $h, 1, 1);
                $work->setImagePage(0, 0, 0, 0);
            } catch (\Throwable $e) {
                // One seed failing shouldn't abort the whole image. Restore the frame-free
                // size if the failure happened between the border and the crop.
                if ($work->getImageWidth() !== $w || $work->getImageHeight() !== $h) {
                    $work->cropImage($w, $h, 1, 1);
                    $work->setImagePage(0, 0, 0, 0);
                }
                continue;
            }
        }

        // Build the keep-mask: marked background -> black, everything else -> white,
        // then copy that into the mask's alpha and multiply it into the image.
        $work->opaquePaintImage($marker, new ImagickPixel('white'), 0, true);
        $work->opaquePaintImage($marker, new ImagickPixel('black'), 0, false);
        $work->setImageAlphaChannel(Imagick::ALPHACHANNEL_COPY);

        $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        $image->compositeImage($work, Imagick::COMPOSITE_DSTIN, 0, 0);
    } finally {
        if ($work instanceof Imagick) {
            $work->clear();
            $work->destroy();
        }
    }
}

/**
 * Pick the corner colours that belong to the backdrop, to seed the background fill from.
 *
 * A corner counts as backdrop when its colour matches at least one other corner, since a
 * product rarely covers two corners in the same colour while the backdrop nearly always
 * shows in two or more. If no two corners agree there is no clear backdrop, so only the
 * lightest corner is used (product photography is shot on a light backdrop far more often
 * than a dark one). Exact duplicates are dropped so a plain white backdrop is filled once.
 *
 * @param ImagickPixel[] $colors Corner colours.
 * @param float          $fuzz   Fill tolerance in quantum units.
 * @return ImagickPixel[]
 */
function cdpip_backdrop_corner_colors(array $colors, $fuzz) {
    $quantum = Imagick::getQuantumRange();
    // Compare with at least a small tolerance so JPEG noise in a plain backdrop still
    // reads as one colour, even when background removal itself runs very tight.
    $match = max(0.05, $fuzz / $quantum['quantumRangeLong']);

    $rgb = [];
    foreach ($colors as $i => $color) {
        $c = $color->getColor(1);
        $rgb[$i] = [$c['r'], $c['g'], $c['b']];
    }

    $distance = function ($a, $b) {
        return sqrt(pow($a[0] - $b[0], 2) + pow($a[1] - $b[1], 2) + pow($a[2] - $b[2], 2)) / sqrt(3);
    };

    $picked = [];
    foreach ($rgb as $i => $c) {
        foreach ($rgb as $j => $other) {
            if ($i !== $j && $distance($c, $other) <= $match) {
                $picked[$i] = $c;
                break;
            }
        }
    }

    if (empty($picked)) {
        $lightest = null;
        foreach ($rgb as $i => $c) {
            if ($lightest === null || array_sum($c) > array_sum($rgb[$lightest])) {
                $lightest = $i;
            }
        }
        $picked[$lightest] = $rgb[$lightest];
    }

    $seen   = [];
    $result = [];
    foreach ($picked as $i => $c) {
        $key = implode(',', $c);
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $result[]   = $colors[$i];
        }
    }

    return $result;
}

/**
 * Choose a background-removal tolerance that clears the halo without bleeding into the
 * product.
 *
 * Works on a small probe copy so the search costs a handful of milliseconds regardless
 * of the source resolution. If the measurement can't be taken on this Imagick build,
 * it fails safe by returning the tight reference tolerance rather than gambling with
 * the requested one.
 *
 * @param Imagick $image        Trimmed source image.
 * @param float   $requested_pct Requested tolerance, 0..1.
 * @param float   $quantum_long Quantum range for this Imagick build.
 * @return float Tolerance to actually use, 0..1.
 */
function cdpip_pick_safe_background_fuzz(Imagick $image, $requested_pct, $quantum_long) {
    $reference_pct = CDPIP_BG_FUZZ_REFERENCE;

    if ($requested_pct <= $reference_pct) {
        return $requested_pct;
    }

    // How much more area than the reference tolerance a legitimate halo removal may
    // account for, as a fraction. Measured against real product photography: a clean
    // removal lands a few percent above the reference, while a fill that has escaped
    // into the product jumps well past it.
    $leak_tolerance = (float) apply_filters('cdpip_background_leak_tolerance', 0.06);

    try {
        $probe = clone $image;
        $probe->setImagePage(0, 0, 0, 0);
        if ($probe->getImageWidth() > 600 || $probe->getImageHeight() > 600) {
            $probe->resizeImage(600, 600, Imagick::FILTER_TRIANGLE, 1, true);
        }
    } catch (\Throwable $e) {
        return $reference_pct;
    }

    $baseline = cdpip_probe_removed_fraction($probe, $reference_pct, $quantum_long);

    if ($baseline === null) {
        // Can't measure on this build — don't gamble.
        $probe->destroy();
        return min($requested_pct, $reference_pct);
    }

    if ($baseline <= 0.0) {
        // Nothing was removed even at the reference tolerance, so there is no connected
        // background to escape from and the requested value can't leak.
        $probe->destroy();
        return $requested_pct;
    }

    $ceiling = $baseline * (1 + $leak_tolerance);

    // Walk down from the requested tolerance in 2% steps until the removal stops
    // growing faster than a thin fringe can explain.
    for ($pct = $requested_pct; $pct > $reference_pct; $pct -= 0.02) {
        $removed = cdpip_probe_removed_fraction($probe, $pct, $quantum_long);
        if ($removed !== null && $removed <= $ceiling) {
            $probe->destroy();
            return $pct;
        }
    }

    $probe->destroy();
    return $reference_pct;
}

/**
 * Fraction of the frame a corner flood fill at the given tolerance would remove.
 *
 * @param Imagick $probe        Probe image (not modified).
 * @param float   $fuzz_pct     Tolerance, 0..1.
 * @param float   $quantum_long Quantum range for this Imagick build.
 * @return float|null Fraction 0..1, or null if this build can't report channel means.
 */
function cdpip_probe_removed_fraction(Imagick $probe, $fuzz_pct, $quantum_long) {
    if (!method_exists($probe, 'getImageChannelMean')) {
        return null;
    }

    $attempt = null;

    try {
        $attempt = clone $probe;
        $attempt->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        cdpip_flood_fill_corners($attempt, $fuzz_pct * $quantum_long);

        $stats = $attempt->getImageChannelMean(Imagick::CHANNEL_ALPHA);

        if (empty($stats) || !isset($stats['mean']) || $quantum_long <= 0) {
            return null;
        }

        $opaque_fraction = $stats['mean'] / $quantum_long;

        return max(0.0, min(1.0, 1 - $opaque_fraction));
    } catch (\Throwable $e) {
        return null;
    } finally {
        if ($attempt instanceof Imagick) {
            $attempt->clear();
            $attempt->destroy();
        }
    }
}

/**
 * Absolute path to the plugin's originals-backup directory.
 *
 * @return string
 */
function cdpip_get_backup_dir() {
    $upload_dir = wp_upload_dir();
    return trailingslashit($upload_dir['basedir']) . 'cdpip-originals';
}

/**
 * Copy a file to the plugin's dedicated backup directory under wp-content/uploads,
 * before it gets overwritten by processing. Shared by the upload-time flow and the
 * bulk processor.
 *
 * If an attachment ID is supplied and a backup is already on record for it, no second
 * copy is made. Without this, re-running the bulk tool on an image "backed up" the
 * already-processed file under a -1 suffix, leaving the admin with two files and no
 * way to tell which was the true original.
 *
 * @param string $file_path     Absolute path to the file to back up.
 * @param int    $attachment_id Optional attachment ID for de-duplication.
 * @return string Backup filename inside the backup directory, or '' if none was made.
 */
function cdpip_backup_original_file($file_path, $attachment_id = 0) {
    $backup_dir = cdpip_get_backup_dir();

    if ($attachment_id > 0) {
        $existing = get_post_meta($attachment_id, '_cdpip_backup_file', true);
        if ($existing && file_exists(trailingslashit($backup_dir) . $existing)) {
            return $existing; // A true original is already on record; never overwrite it.
        }
    }

    if (!file_exists($backup_dir)) {
        wp_mkdir_p($backup_dir);
    }

    // Prevent directory listing, consistent with how WordPress protects similar
    // non-public-facing upload subdirectories. Note that index.php only stops Apache
    // from generating a listing — it does not block direct access to a known filename,
    // and does nothing at all on nginx. The .htaccess below covers Apache properly;
    // nginx users need an equivalent location block in their server config.
    $index_file = trailingslashit($backup_dir) . 'index.php';
    if (!file_exists($index_file)) {
        @file_put_contents($index_file, "<?php\n// Silence is golden.\n");
    }

    $htaccess_file = trailingslashit($backup_dir) . '.htaccess';
    if (!file_exists($htaccess_file)) {
        @file_put_contents($htaccess_file, "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
    }

    if (is_dir($backup_dir) && wp_is_writable($backup_dir)) {
        $original_name = wp_basename($file_path);
        $backup_name   = wp_unique_filename($backup_dir, $original_name);
        $backup_path   = trailingslashit($backup_dir) . $backup_name;

        if (@copy($file_path, $backup_path)) {
            if ($attachment_id > 0) {
                update_post_meta($attachment_id, '_cdpip_backup_file', $backup_name);
            }
            return $backup_name;
        }
    }

    return '';
}
