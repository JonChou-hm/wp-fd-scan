<?php
/**
 * CSV Manager Class
 *
 * @package RuxoSEO\Admin
 * @since 16.2.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * CSV Manager Class
 *
 * Handles bulk CSV Import and Export for SEO Metadata.
 */
class CSV_Manager
{
    /**
     * Constructor
     */
    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_submenu'], 20);
        add_action('admin_init', [$this, 'handle_export']);
        add_action('admin_init', [$this, 'handle_import']);
    }

    /**
     * Add submenu page
     */
    public function add_submenu()
    {
        add_submenu_page(
            'ruxoseo-dashboard',
            __('CSV Import/Export SEO Meta', 'ruxoseo'),
            __('📤 CSV Manager', 'ruxoseo'),
            'manage_options',
            'ruxoseo-csv-manager',
            [$this, 'render_page']
        );
    }

    /**
     * Handle CSV Export Action
     */
    public function handle_export()
    {
        if (isset($_GET['page']) && $_GET['page'] === 'ruxoseo-csv-manager' && isset($_GET['action']) && $_GET['action'] === 'ruxoseo_export_csv') {
            check_admin_referer('ruxoseo_csv_export', 'ruxoseo_csv_nonce');

            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('Unauthorized access.', 'ruxoseo'));
            }

            // Set headers for download
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=ruxoseo-seo-meta-export-' . gmdate('Y-m-d') . '.csv');

            // Open output stream
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writing CSV to php://output stream; WP_Filesystem cannot stream to output.
            $output = fopen('php://output', 'w');

            // Add BOM for UTF-8 in Excel
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

            // Column headers
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Reading/writing CSV rows via native CSV functions; WP_Filesystem has no CSV parser.
            fputcsv($output, [
                'post_id',
                'post_title',
                'post_type',
                'seo_title',
                'seo_description',
                'focus_keyword',
                'og_image'
            ]);

            // Query all published posts/pages/products
            $query = new \WP_Query([
                'post_type'      => ['post', 'page', 'product'],
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids'
            ]);

            if ($query->have_posts()) {
                foreach ($query->posts as $post_id) {
                    $post = get_post($post_id);
                    $seo_title = get_post_meta($post_id, '_ruxoseo_title', true);
                    $seo_desc = get_post_meta($post_id, '_ruxoseo_desc', true);
                    $focus_keyword = get_post_meta($post_id, '_ruxoseo_focus_keyword', true);
                    $og_image = get_post_meta($post_id, '_ruxoseo_og_image', true);

                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Reading/writing CSV rows via native CSV functions; WP_Filesystem has no CSV parser.
                    fputcsv($output, [
                        $post_id,
                        $post->post_title,
                        $post->post_type,
                        $seo_title,
                        $seo_desc,
                        $focus_keyword,
                        $og_image
                    ]);
                }
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a stream/CSV handle opened for the export/import above.
            fclose($output);
            exit;
        }
    }

    /**
     * Handle CSV Import Action
     */
    public function handle_import()
    {
        if (isset($_POST['ruxoseo_csv_import_action'])) {
            check_admin_referer('ruxoseo_csv_import', 'ruxoseo_csv_nonce');

            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('Unauthorized access.', 'ruxoseo'));
            }

            if (!isset($_FILES['ruxoseo_csv_file'])) {
                wp_safe_redirect(admin_url('admin.php?page=ruxoseo-csv-manager&import_status=error&error_msg=missing_file'));
                exit;
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_FILES upload array; members validated (error, tmp_name) before use. Nonce checked above.
            $file = isset($_FILES['ruxoseo_csv_file']) ? $_FILES['ruxoseo_csv_file'] : array();

            // Validate file error
            if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
                wp_safe_redirect(admin_url('admin.php?page=ruxoseo-csv-manager&import_status=error&error_msg=upload_error'));
                exit;
            }

            // Validate file extension & real mime type using WordPress check
            $wp_filetype = wp_check_filetype_and_ext(
                $file['tmp_name'], 
                $file['name'], 
                ['csv' => 'text/csv']
            );
            if (empty($wp_filetype['ext']) || empty($wp_filetype['type']) || strtolower($wp_filetype['ext']) !== 'csv') {
                wp_safe_redirect(admin_url('admin.php?page=ruxoseo-csv-manager&import_status=error&error_msg=invalid_extension'));
                exit;
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgetcsv -- Reading/writing CSV rows via native CSV functions; WP_Filesystem has no CSV parser.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading an uploaded CSV line-by-line with fgetcsv; WP_Filesystem has no CSV parser.
            $handle = fopen($file['tmp_name'], 'r');
            if (!$handle) {
                wp_safe_redirect(admin_url('admin.php?page=ruxoseo-csv-manager&import_status=error&error_msg=read_error'));
                exit;
            }

            // Read header row
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgetcsv -- Reading/writing CSV rows via native CSV functions; WP_Filesystem has no CSV parser.
            $header = fgetcsv($handle, 0, ',');
            if (!$header) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a stream/CSV handle opened for the export/import above.
                fclose($handle);
                wp_safe_redirect(admin_url('admin.php?page=ruxoseo-csv-manager&import_status=error&error_msg=empty_csv'));
                exit;
            }

            // Strip BOM if present
            if (strpos($header[0], chr(0xEF).chr(0xBB).chr(0xBF)) === 0) {
                $header[0] = substr($header[0], 3);
            }

            // Map header indexes
            $map = array_flip(array_map('trim', $header));

            $required_cols = ['post_id', 'seo_title', 'seo_description', 'focus_keyword', 'og_image'];
            foreach ($required_cols as $col) {
                if (!isset($map[$col])) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a stream/CSV handle opened for the export/import above.
                    fclose($handle);
                    wp_safe_redirect(admin_url('admin.php?page=ruxoseo-csv-manager&import_status=error&error_msg=missing_headers'));
                    exit;
                }
            }

            $success_count = 0;
            $errors = [];

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgetcsv -- Reading/writing CSV rows via native CSV functions; WP_Filesystem has no CSV parser.
            while (($row = fgetcsv($handle, 0, ',')) !== false) {
                if (count($row) < count($header)) {
                    continue; // Skip malformed rows
                }

                // Map fields
                $post_id_val = isset($row[$map['post_id']]) ? trim($row[$map['post_id']]) : '';
                $post_id = absint($post_id_val);

                if (empty($post_id)) {
                    /* translators: %s = the invalid ID value from the CSV row */
                    $errors[] = sprintf(__('Row with invalid ID: "%s"', 'ruxoseo'), $post_id_val);
                    continue;
                }

                $post = get_post($post_id);
                if (!$post || $post->post_status !== 'publish') {
                    /* translators: %d = post ID */
                    $errors[] = sprintf(__('ID %d does not exist or is not published.', 'ruxoseo'), $post_id);
                    continue;
                }

                $seo_title = isset($row[$map['seo_title']]) ? sanitize_text_field($row[$map['seo_title']]) : '';
                $seo_desc  = isset($row[$map['seo_description']]) ? sanitize_textarea_field($row[$map['seo_description']]) : '';
                $keyword   = isset($row[$map['focus_keyword']]) ? sanitize_text_field($row[$map['focus_keyword']]) : '';
                $og_image  = isset($row[$map['og_image']]) ? esc_url_raw($row[$map['og_image']]) : '';

                update_post_meta($post_id, '_ruxoseo_title', $seo_title);
                update_post_meta($post_id, '_ruxoseo_desc', $seo_desc);
                update_post_meta($post_id, '_ruxoseo_focus_keyword', $keyword);
                update_post_meta($post_id, '_ruxoseo_og_image', $og_image);

                $success_count++;
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a stream/CSV handle opened for the export/import above.
            fclose($handle);

            // Store transient for displaying errors
            if (!empty($errors)) {
                set_transient('ruxoseo_csv_import_errors', $errors, 60);
            }

            wp_safe_redirect(admin_url('admin.php?page=ruxoseo-csv-manager&import_status=success&imported=' . $success_count));
            exit;
        }
    }

    /**
     * Render the CSV Manager UI page
     */
    public function render_page()
    {
        // Read-only status flags used to render an admin notice after a
        // redirect; no state change, so a nonce is not applicable.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag.
        $import_status = isset($_GET['import_status']) ? sanitize_text_field(wp_unslash($_GET['import_status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag.
        $imported = isset($_GET['imported']) ? intval($_GET['imported']) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag.
        $error_msg_key = isset($_GET['error_msg']) ? sanitize_text_field(wp_unslash($_GET['error_msg'])) : '';
        $errors = get_transient('ruxoseo_csv_import_errors');
        if ($errors) {
            delete_transient('ruxoseo_csv_import_errors');
        } else {
            $errors = [];
        }
        ?>
        <div class="wrap">
            <h1 style="font-weight:700; margin-bottom: 20px;">📤 <?php esc_html_e('CSV SEO Manager', 'ruxoseo'); ?></h1>
            <p class="description" style="margin-bottom: 20px; font-size: 14px;">
                <?php esc_html_e('Export and import SEO metadata (Title, Description, Keyword, and Facebook Image) in a simple CSV format.', 'ruxoseo'); ?>
            </p>

            <?php if ($import_status === 'success'): ?>
                <div class="notice notice-success is-dismissible" style="padding:12px; border-radius:6px;">
                    <p style="font-size:14px; margin:0;">
                        <?php /* translators: %d = number of imported rows */ ?>
                        <strong>✅ <?php echo esc_html(sprintf(__('%d rows imported successfully.', 'ruxoseo'), $imported)); ?></strong>
                        <?php if (!empty($errors)): ?>
                            <?php /* translators: %d = number of errors */ ?>
                            <br><span style="color:#d63638;"><?php echo esc_html(sprintf(__('However, %d errors were recorded. See the list below.', 'ruxoseo'), count($errors))); ?></span>
                        <?php endif; ?>
                    </p>
                </div>
            <?php elseif ($import_status === 'error'): ?>
                <div class="notice notice-error is-dismissible" style="padding:12px; border-radius:6px;">
                    <p style="font-size:14px; margin:0; color:#d63638;">
                        <strong>❌ <?php esc_html_e('Error importing the CSV file.', 'ruxoseo'); ?></strong>
                        <br>
                        <?php
                        switch ($error_msg_key) {
                            case 'missing_file':
                                esc_html_e('The CSV file is missing.', 'ruxoseo');
                                break;
                            case 'upload_error':
                                esc_html_e('Error uploading the file to the server.', 'ruxoseo');
                                break;
                            case 'invalid_extension':
                                esc_html_e('Invalid file extension. Please select a file with the .csv extension.', 'ruxoseo');
                                break;
                            case 'read_error':
                                esc_html_e('The file cannot be read.', 'ruxoseo');
                                break;
                            case 'empty_csv':
                                esc_html_e('The CSV file is empty.', 'ruxoseo');
                                break;
                            case 'missing_headers':
                                esc_html_e('The CSV file header is invalid. Make sure the file has the columns: post_id, seo_title, seo_description, focus_keyword, og_image.', 'ruxoseo');
                                break;
                            default:
                                esc_html_e('Invalid or unrecognized file format.', 'ruxoseo');
                                break;
                        }
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="notice notice-warning inline" style="margin-bottom:20px; border-radius:6px; max-width:800px; padding:15px;">
                    <h4 style="margin:0 0 10px 0; color:#d63638;"><?php esc_html_e('Errors detected during import:', 'ruxoseo'); ?></h4>
                    <ul style="margin:0; padding-left:20px; max-height: 150px; overflow-y: auto; font-family: monospace; font-size: 12px; background: #fff; padding: 10px; border:1px solid #dcdcde;">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo esc_html($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div style="display:flex; flex-wrap:wrap; gap:30px; margin-top:20px;">
                <!-- Export Section -->
                <div style="flex:1; min-width:300px; max-width: 500px; background:#fff; border:1px solid #c3c4c7; border-radius:6px; padding:24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                    <h3 style="margin-top:0; font-size:18px; font-weight:600; display:flex; align-items:center; gap:8px;">
                        <span>📥</span> <?php esc_html_e('Export SEO Metadata', 'ruxoseo'); ?>
                    </h3>
                    <p class="description" style="margin-bottom:20px;">
                        <?php esc_html_e('Download a CSV file with the current SEO data for all published posts and products.', 'ruxoseo'); ?>
                    </p>
                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=ruxoseo-csv-manager&action=ruxoseo_export_csv'), 'ruxoseo_csv_export', 'ruxoseo_csv_nonce')); ?>" class="button button-primary button-large" style="height:46px; line-height:44px; padding:0 24px; font-size:14px; font-weight:600; border-radius:4px;">
                        📥 <?php esc_html_e('Download CSV Export', 'ruxoseo'); ?>
                    </a>
                </div>

                <!-- Import Section -->
                <div style="flex:1; min-width:300px; max-width: 500px; background:#fff; border:1px solid #c3c4c7; border-radius:6px; padding:24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                    <h3 style="margin-top:0; font-size:18px; font-weight:600; display:flex; align-items:center; gap:8px;">
                        <span>📤</span> <?php esc_html_e('Import SEO Metadata', 'ruxoseo'); ?>
                    </h3>
                    <p class="description" style="margin-bottom:20px;">
                        <?php esc_html_e('Upload a previously edited CSV file to bulk-update the SEO metadata on your site.', 'ruxoseo'); ?>
                    </p>

                    <form method="post" enctype="multipart/form-data">
                        <?php wp_nonce_field('ruxoseo_csv_import', 'ruxoseo_csv_nonce'); ?>
                        <input type="hidden" name="ruxoseo_csv_import_action" value="1" />
                        
                        <div style="margin-bottom:20px;">
                            <input type="file" name="ruxoseo_csv_file" accept=".csv" required style="display:block; width:100%;" />
                        </div>

                        <button type="submit" class="button button-secondary button-large" style="height:46px; line-height:44px; padding:0 24px; font-size:14px; font-weight:600; border-radius:4px;">
                            📤 <?php esc_html_e('Upload and Import CSV', 'ruxoseo'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}

// Instantiate to register hooks
new \RuxoSEO\Admin\CSV_Manager();

// require_once RUXOSEO_DIR . 'admin/class-csv-manager.php';
