<?php
namespace SentientAi;

use SentientAi\Logger;

// Exit if accessed directly.
defined('ABSPATH') || exit;

class Admin_Import {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_import_page']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_import_assets']);
    }

    public static function enqueue_import_assets() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'sentientai-training') === false) {
            return;
        }

        wp_enqueue_style(
            'sentientai-admin-css',
            plugins_url('../../assets/css/admin.css', __FILE__),
            [],
            defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '1.0'
        );
    }

    public static function register_import_page() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function render_import_page() {
        if (isset($_POST['sentient_ai_import_submit'])) {
            if (!isset($_POST['sentient_ai_import_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sentient_ai_import_nonce'])), 'sentient_ai_import_faqs')) {
                wp_die(esc_html__('Security check failed.', 'sentient-ai'));
            }
            self::handle_import();
        }

        include SENTIENTAI_ASSISTANT_DIR . 'admin/views/import-page.php';
    }

    protected static function handle_import() {
        if (!isset($_POST['sentient_ai_import_submit'])) {
            return;
        }

        if (!isset($_POST['sentient_ai_import_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sentient_ai_import_nonce'])), 'sentient_ai_import_faqs')) {
            wp_die(esc_html__('Security check failed.', 'sentient-ai'));
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sentient-ai'));
        }

        if (!isset($_FILES['faq_csv']) || empty($_FILES['faq_csv']['tmp_name'])) {
             echo '<div class="notice notice-error"><p>' . esc_html__('File upload failed.', 'sentient-ai') . '</p></div>';
             Logger::debug('FAQ import failed: no file received.');
             return;
        }

        $file_error = isset($_FILES['faq_csv']['error']) ? intval($_FILES['faq_csv']['error']) : UPLOAD_ERR_NO_FILE;
        if ($file_error !== UPLOAD_ERR_OK) {
            echo '<div class="notice notice-error"><p>' . esc_html__('File upload failed.', 'sentient-ai') . '</p></div>';
            Logger::debug('FAQ import failed: file upload error.', ['error_code' => $file_error]);
            return;
        }

        // Don't sanitize tmp_name - WordPress validates it already
        $file_tmp_path = $_FILES['faq_csv']['tmp_name'];
        $file_size = isset($_FILES['faq_csv']['size']) ? intval($_FILES['faq_csv']['size']) : 0;
        $file_name = isset($_FILES['faq_csv']['name']) ? sanitize_file_name(wp_unslash($_FILES['faq_csv']['name'])) : 'unknown.csv';


        // Check file size (max 2MB)
        if ($file_size > 2 * 1024 * 1024) {
            echo '<div class="notice notice-error"><p>' . esc_html__('CSV file is too large. Maximum size is 2MB.', 'sentient-ai') . '</p></div>';
            Logger::debug('FAQ import failed: CSV file too large.', ['size' => $file_size]);
            return;
        }

        // Secure file type validation
        $file_info = wp_check_filetype_and_ext($file_tmp_path, $file_name);
        if ($file_info['ext'] !== 'csv' || $file_info['type'] !== 'text/csv') {
            echo '<div class="notice notice-error"><p>' . esc_html__('Invalid file type. Please upload a valid CSV.', 'sentient-ai') . '</p></div>';
            Logger::debug('FAQ import failed: invalid file type.', $file_info);
            return;
        }

        global $wp_filesystem;
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        if (!$wp_filesystem->exists($file_tmp_path)) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Could not open CSV file.', 'sentient-ai') . '</p></div>';
            Logger::debug('FAQ import failed: could not open CSV file.', ['file_path' => $file_tmp_path]);
            return;
        }

        $file_contents = $wp_filesystem->get_contents($file_tmp_path);
        if (!$file_contents) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Could not read CSV file.', 'sentient-ai') . '</p></div>';
            return;
        }

        $lines = str_getcsv($file_contents, "\n");
        if (empty($lines)) {
            echo '<div class="notice notice-error"><p>' . esc_html__('CSV file is empty.', 'sentient-ai') . '</p></div>';
            return;
        }

        $row_count = 0;
        $skipped = 0;
        $max_rows = 1000; // Limit to prevent memory exhaustion
        $header = str_getcsv($lines[0]);

        if (strtolower($header[0]) !== 'question' || strtolower($header[1]) !== 'answer') {
            echo '<div class="notice notice-error"><p>' . esc_html__('CSV must contain "question" and "answer" headers.', 'sentient-ai') . '</p></div>';
            Logger::debug('FAQ import failed: missing required headers.');
            return;
        }

        for ($i = 1; $i < count($lines) && $row_count < $max_rows; $i++) {
            $data = str_getcsv($lines[$i]);
            if (count($data) < 2) {
                $skipped++;
                continue;
            }

            $question = trim($data[0] ?? '');
            $answer = trim($data[1] ?? '');

            if (!$question || !$answer) {
                $skipped++;
                continue;
            }

            $question = wp_strip_all_tags($question);
            $answer = wp_kses_post($answer);

            wp_insert_post([
                'post_type' => 'sentient_ai_faq',
                'post_title' => sanitize_text_field($question),
                'post_content' => $answer,
                'post_status' => 'publish',
            ]);
            do_action('sentient_ai_after_faq_import', $question, $answer);
            $row_count++;
        }

        wp_delete_file($file_tmp_path);

        Logger::debug("FAQ import completed: {$row_count} imported, {$skipped} skipped.");

        echo '<div class="notice notice-success"><p>' .
            /* translators: %1$d: number of FAQs imported, %2$d: number of rows skipped */
            sprintf(esc_html__('%1$d FAQs imported. %2$d rows skipped.', 'sentient-ai'), esc_html($row_count), esc_html($skipped)) .
            '</p></div>';
    }
}
