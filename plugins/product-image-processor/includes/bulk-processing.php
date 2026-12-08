<?php
/**
 * Bulk / retroactive image processing.
 *
 * Lets an admin pick specific images from the Media Library (rather than
 * processing everything indiscriminately — many sites reuse the same
 * uploads directory for blog posts, sliders, and other design elements
 * that should never be touched) and run them through the same canvas
 * processing pipeline used for new product uploads.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Capability required to run the bulk processor.
 *
 * This tool destructively overwrites files that may be used anywhere on the site, so
 * it is gated more tightly than the plain 'upload_files' it used to require — that
 * capability is held by Authors, who have no business rewriting the shop's catalogue
 * imagery. Shop Managers and Administrators both hold 'manage_woocommerce'.
 *
 * @return string
 */
function cdpip_bulk_capability() {
    $capability = post_type_exists('product') ? 'manage_woocommerce' : 'manage_options';
    return apply_filters('cdpip_bulk_capability', $capability);
}

// Register the admin page under the Media menu.
add_action('admin_menu', 'cdpip_add_bulk_page');
function cdpip_add_bulk_page() {
    add_media_page(
        __('Bulk Process Images', 'product-image-processor'),
        __('Bulk Process Images', 'product-image-processor'),
        cdpip_bulk_capability(),
        'cdpip-bulk-process',
        'cdpip_render_bulk_page'
    );
}

// Load the WordPress media picker plus our own script, only on our admin page.
add_action('admin_enqueue_scripts', 'cdpip_enqueue_bulk_assets');
function cdpip_enqueue_bulk_assets($hook_suffix) {
    if ($hook_suffix !== 'media_page_cdpip-bulk-process') {
        return;
    }

    // Loads wp.media, required to open the standard Media Library picker modal.
    wp_enqueue_media();

    wp_enqueue_script(
        'cdpip-bulk-processor',
        CDPIP_PLUGIN_URL . 'assets/js/bulk-processor.js',
        ['jquery'],
        CDPIP_VERSION,
        true
    );

    wp_localize_script('cdpip-bulk-processor', 'cdpipBulk', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('cdpip_bulk_process'),
        'i18n'    => [
            'pickerTitle'   => __('Select images to process', 'product-image-processor'),
            'pickerButton'  => __('Add to selection', 'product-image-processor'),
            'remove'        => __('Remove', 'product-image-processor'),
            /* translators: %d: number of selected images. */
            'selectedOne'   => __('1 image selected', 'product-image-processor'),
            /* translators: %d: number of selected images. */
            'selectedMany'  => __('%d images selected', 'product-image-processor'),
            /* translators: 1: current image number, 2: total images, 3: image title. */
            'processing'    => __('Processing %1$d of %2$d: %3$s', 'product-image-processor'),
            /* translators: 1: number processed successfully, 2: total attempted, 3: number failed. */
            'done'          => __('Done. %1$d of %2$d processed successfully, %3$d failed.', 'product-image-processor'),
            'unknownError'  => __('Unknown error.', 'product-image-processor'),
            'requestFailed' => __('Request failed — check your connection and try again.', 'product-image-processor'),
            'reprocessWarn' => __('One or more of the selected images has already been processed by this plugin. Processing again will trim the canvas you already applied and re-pad it, which compounds quality loss. Continue anyway?', 'product-image-processor'),
        ],
    ]);
}

function cdpip_render_bulk_page() {
    if (!current_user_can(cdpip_bulk_capability())) {
        wp_die(esc_html__('You do not have permission to access this page.', 'product-image-processor'));
    }
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Bulk Process Images', 'product-image-processor'); ?></h1>
        <p>
            <?php
            printf(
                /* translators: %s: link to the plugin settings page. */
                esc_html__('Pick specific images from your Media Library to run through the canvas processor (trim, background removal, and canvas placement using your current %s). Only images you explicitly select here will be touched — nothing else in your Media Library is affected.', 'product-image-processor'),
                '<a href="' . esc_url(admin_url('options-general.php?page=product-image-processor')) . '">' . esc_html__('Product Image Processor settings', 'product-image-processor') . '</a>'
            );
            ?>
        </p>
        <p>
            <strong><?php esc_html_e('This overwrites the selected images in place', 'product-image-processor'); ?></strong>
            <?php esc_html_e('(an untouched backup of each original is still saved automatically, as with normal uploads). If any of these images are used elsewhere on your site — blog posts, sliders, page builders — the processed version will show there too. When in doubt, test on a staging copy of your site first.', 'product-image-processor'); ?>
        </p>

        <p>
            <button type="button" class="button button-primary" id="cdpip-select-images">
                <?php esc_html_e('Select Images…', 'product-image-processor'); ?>
            </button>
        </p>

        <div id="cdpip-selected-preview" style="display:flex; flex-wrap:wrap; gap:10px; margin:20px 0;"></div>

        <p>
            <button type="button" class="button button-primary" id="cdpip-start-processing" disabled>
                <?php esc_html_e('Process Selected Images', 'product-image-processor'); ?>
            </button>
            <span id="cdpip-selected-count" style="margin-left:10px; color:#666;"></span>
        </p>

        <div id="cdpip-progress-wrap" style="display:none; max-width:600px; margin-top:20px;">
            <div style="background:#e0e0e0; border-radius:4px; overflow:hidden; height:20px;">
                <div id="cdpip-progress-bar" style="background:#2271b1; height:100%; width:0%; transition:width 0.2s;"></div>
            </div>
            <p id="cdpip-progress-text" style="margin-top:8px;"></p>
        </div>

        <ul id="cdpip-results-log" style="margin-top:20px; max-width:700px;"></ul>
    </div>
    <?php
}

// AJAX handler: processes ONE attachment per request, called in a loop from the browser.
add_action('wp_ajax_cdpip_bulk_process_image', 'cdpip_ajax_bulk_process_image');
function cdpip_ajax_bulk_process_image() {
    check_ajax_referer('cdpip_bulk_process', 'nonce');

    if (!current_user_can(cdpip_bulk_capability())) {
        wp_send_json_error(['message' => __('You do not have permission to do this.', 'product-image-processor')], 403);
    }

    $attachment_id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;

    if ($attachment_id === 0 || get_post_type($attachment_id) !== 'attachment') {
        wp_send_json_error(['message' => __('Invalid attachment.', 'product-image-processor')]);
    }

    if (!current_user_can('edit_post', $attachment_id)) {
        wp_send_json_error(['message' => __('You do not have permission to edit this attachment.', 'product-image-processor')], 403);
    }

    $mime_type = get_post_mime_type($attachment_id);
    if (!in_array($mime_type, cdpip_supported_mime_types(), true)) {
        wp_send_json_error(['message' => __('Not a supported image type (JPEG, PNG or WebP only).', 'product-image-processor')]);
    }

    $file_path = get_attached_file($attachment_id);
    if (empty($file_path) || !file_exists($file_path)) {
        wp_send_json_error(['message' => __('Original file could not be found on disk.', 'product-image-processor')]);
    }

    if (!class_exists('Imagick')) {
        wp_send_json_error(['message' => __('The Imagick PHP extension is not available on this server.', 'product-image-processor')]);
    }

    // Capture the existing metadata BEFORE anything changes, so we can carry forward
    // the keys wp_generate_attachment_metadata() does not reproduce (see below).
    $old_metadata = wp_get_attachment_metadata($attachment_id);

    // cdpip_process_image_file() is the same routine used for new uploads —
    // see product-image-processor.php. It also takes care of backing up the
    // original file before overwriting it.
    $processed = cdpip_process_image_file($file_path, $attachment_id);

    if (!$processed) {
        // Bail out before touching anything else. The previous version deleted the
        // thumbnail FILES before attempting processing, so a failure here left the
        // attachment metadata pointing at sub-size files that no longer existed —
        // broken images everywhere the attachment was rendered.
        wp_send_json_error(['message' => __('Processing failed or was skipped for this image — check the server error log for details.', 'product-image-processor')]);
    }

    // Only now that the full-size file has definitely been rewritten do we clear the
    // stale sub-size files, so old differently-proportioned thumbnails don't linger
    // orphaned on disk once the new set is generated.
    cdpip_delete_existing_subsizes($attachment_id);

    // The full-size file has changed, so WordPress's stored metadata
    // (dimensions, thumbnail sizes) needs to be regenerated to match.
    if (!function_exists('wp_generate_attachment_metadata')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    $metadata = wp_generate_attachment_metadata($attachment_id, $file_path);

    if (!empty($metadata)) {
        // wp_generate_attachment_metadata() does not reproduce the 'original_image'
        // key — that is set by wp_create_image_subsizes() at upload time. Without
        // carrying it over, wp_get_original_image_path() stops resolving and the
        // -original file is orphaned on disk with nothing referencing it.
        if (!empty($old_metadata['original_image']) && empty($metadata['original_image'])) {
            $metadata['original_image'] = $old_metadata['original_image'];
        }

        wp_update_attachment_metadata($attachment_id, $metadata);
    }

    update_post_meta($attachment_id, '_cdpip_processed', time());

    wp_send_json_success([
        'message' => __('Processed successfully.', 'product-image-processor'),
        'title'   => get_the_title($attachment_id),
    ]);
}

/**
 * Report which of the given attachment IDs this plugin has already processed, so the
 * UI can warn before compounding quality loss by running them through a second time.
 */
add_action('wp_ajax_cdpip_check_processed', 'cdpip_ajax_check_processed');
function cdpip_ajax_check_processed() {
    check_ajax_referer('cdpip_bulk_process', 'nonce');

    if (!current_user_can(cdpip_bulk_capability())) {
        wp_send_json_error(['message' => __('You do not have permission to do this.', 'product-image-processor')], 403);
    }

    // Received as a comma-separated string rather than an array so the input can be
    // run through a recognised sanitiser at the point of access; wp_parse_id_list()
    // then does the integer coercion and de-duplication.
    $raw_ids = isset($_POST['attachment_ids'])
        ? sanitize_text_field(wp_unslash($_POST['attachment_ids']))
        : '';
    $ids = wp_parse_id_list($raw_ids);

    $already = [];
    foreach ($ids as $id) {
        if (get_post_meta($id, '_cdpip_processed', true)) {
            $already[] = $id;
        }
    }

    wp_send_json_success(['already_processed' => $already]);
}

/**
 * Delete the physical files for an attachment's existing thumbnail sizes,
 * without touching the full-size file itself. Used before regenerating
 * metadata for a bulk-processed image, so resized files from the previous
 * (unprocessed) version of the image don't linger orphaned on disk.
 *
 * @param int $attachment_id
 * @return void
 */
function cdpip_delete_existing_subsizes($attachment_id) {
    $metadata = wp_get_attachment_metadata($attachment_id);
    if (empty($metadata['sizes']) || !is_array($metadata['sizes'])) {
        return;
    }

    $file_path = get_attached_file($attachment_id);
    if (empty($file_path)) {
        // get_attached_file() returns false when the file record is missing; passing
        // that straight to dirname() is an implicit-conversion deprecation on PHP 8.1+.
        return;
    }

    $base_dir = trailingslashit(dirname($file_path));

    foreach ($metadata['sizes'] as $size_data) {
        if (empty($size_data['file'])) {
            continue;
        }
        $size_file_path = $base_dir . $size_data['file'];
        if (file_exists($size_file_path)) {
            wp_delete_file($size_file_path);
        }
    }
}
