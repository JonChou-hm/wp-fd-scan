<?php
/**
 * Settings Page Class
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

use RuxoSEO\Security\Encryption;
use RuxoSEO\API\Google_OAuth;
use RuxoSEO\Features\Image_Sitemap;
use RuxoSEO\Features\Video_Sitemap;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings Page class
 */
class Settings_Page
{
    /**
     * Encryption instance
     *
     * @var Encryption
     */
    private $encryption;

    /**
     * Google OAuth instance
     *
     * @var Google_OAuth
     */
    private $google_oauth;

    /**
     * Image Sitemap instance
     *
     * @var Image_Sitemap
     */
    private $image_sitemap;

    /**
     * Video Sitemap instance
     *
     * @var Video_Sitemap
     */
    private $video_sitemap;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->encryption = new Encryption();
        $this->google_oauth = new Google_OAuth();

        if (!class_exists('RuxoSEO\Features\Image_Sitemap')) {
            $image_sitemap_path = dirname(__DIR__) . '/features/class-image-sitemap.php';
            if (file_exists($image_sitemap_path)) {
                require_once $image_sitemap_path;
            }
        }

        if (!class_exists('RuxoSEO\Features\Video_Sitemap')) {
            $video_sitemap_path = dirname(__DIR__) . '/features/class-video-sitemap.php';
            if (file_exists($video_sitemap_path)) {
                require_once $video_sitemap_path;
            }
        }

        $this->image_sitemap = new Image_Sitemap();
        $this->video_sitemap = new Video_Sitemap();

        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'handle_admin_actions']);
    }

    /**
     * Handle custom admin actions (like revoke google OAuth)
     */
    public function handle_admin_actions()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (isset($_GET['page']) && $_GET['page'] === 'ruxoseo-settings' && isset($_GET['action']) && $_GET['action'] === 'revoke') {
            check_admin_referer('ruxoseo_revoke_google');
            $this->google_oauth->revoke_access();
            wp_safe_redirect(admin_url('admin.php?page=ruxoseo-settings&google_revoked=1'));
            exit;
        }

        // Settings Export Action
        if (isset($_POST['ruxoseo_export_settings_action'])) {
            check_admin_referer('ruxoseo_export_settings_nonce', 'ruxoseo_export_nonce');
            
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
            $options = $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'ruxoseo_%'", ARRAY_A);
            
            $sensitive_keys = [
                'ruxoseo_api_key',
                'ruxoseo_gemini_key',
                'ruxoseo_gsc_token',
                'ruxoseo_bing_api_key',
                'ruxoseo_google_client_secret',
                'ruxoseo_indexnow_key',
                'ruxoseo_google_client_id'
            ];

            $settings_data = [];
            foreach ($options as $opt) {
                $key = $opt['option_name'];
                if (in_array($key, $sensitive_keys, true)) {
                    continue;
                }
                $settings_data[$key] = maybe_unserialize($opt['option_value']);
            }
            
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename=ruxoseo-settings-export-' . gmdate('Y-m-d') . '.json');
            echo wp_json_encode($settings_data);
            exit;
        }

        // Settings Import Action
        if (isset($_POST['ruxoseo_import_settings_action']) && isset($_FILES['ruxoseo_import_file'])) {
            check_admin_referer('ruxoseo_import_settings_nonce', 'ruxoseo_import_nonce');
            
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_FILES upload array; individual members validated (error, tmp_name) before use.
            $file = isset($_FILES['ruxoseo_import_file']) ? $_FILES['ruxoseo_import_file'] : array();
            if (isset($file['error']) && $file['error'] === UPLOAD_ERR_OK && isset($file['tmp_name']) && file_exists($file['tmp_name'])) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- Reading an uploaded settings JSON from the PHP temp upload path during import.
                $content = file_get_contents($file['tmp_name']);
                $data = json_decode($content, true);
                if (is_array($data)) {
                    $sensitive_keys = [
                        'ruxoseo_api_key',
                        'ruxoseo_gemini_key',
                        'ruxoseo_gsc_token',
                        'ruxoseo_bing_api_key',
                        'ruxoseo_google_client_secret',
                        'ruxoseo_indexnow_key',
                        'ruxoseo_google_client_id'
                    ];

                    $sanitizer_map = [
                        'ruxoseo_openai_model'            => 'sanitize_text_field',
                        'ruxoseo_ai_provider'             => 'sanitize_text_field',
                        'ruxoseo_gemini_model'            => 'sanitize_text_field',
                        'ruxoseo_global_language'         => 'sanitize_text_field',
                        'ruxoseo_plugin_language'         => 'sanitize_text_field',
                        'ruxoseo_global_tone'             => 'sanitize_text_field',
                        'ruxoseo_google_merchant_id'      => 'sanitize_text_field',
                        'ruxoseo_gmc_target_country'      => 'sanitize_text_field',
                        'ruxoseo_local_name'              => 'sanitize_text_field',
                        'ruxoseo_local_address'           => 'sanitize_text_field',
                        'ruxoseo_local_city'              => 'sanitize_text_field',
                        'ruxoseo_local_phone'             => 'sanitize_text_field',
                        'ruxoseo_local_price_range'       => 'sanitize_text_field',
                        'ruxoseo_local_opening_hours'     => 'sanitize_text_field',
                        'ruxoseo_local_logo'              => 'sanitize_text_field',
                        'ruxoseo_local_postal_code'       => 'sanitize_text_field',
                        'ruxoseo_ga_measurement_id'       => 'sanitize_text_field',
                        'ruxoseo_ga4_property_id'         => 'sanitize_text_field',
                        'ruxoseo_gtm_id'                  => 'sanitize_text_field',
                        'ruxoseo_facebook_pixel_id'       => 'sanitize_text_field',
                        'ruxoseo_google_ads_id'           => 'sanitize_text_field',
                        'ruxoseo_google_ads_label'        => 'sanitize_text_field',
                        'ruxoseo_google_ads_lead_label'   => 'sanitize_text_field',
                        'ruxoseo_ai_brand_name'           => 'sanitize_text_field',
                        'ruxoseo_ai_brand_keywords'       => 'sanitize_text_field',

                        'ruxoseo_store_context'           => 'sanitize_textarea_field',
                        'ruxoseo_custom_instructions'     => 'sanitize_textarea_field',
                        'ruxoseo_example_description'     => 'wp_kses_post',
                        'ruxoseo_ai_brand_description'    => 'sanitize_textarea_field',
                        'ruxoseo_ai_brand_tone'           => 'sanitize_textarea_field',
                        'ruxoseo_ai_brand_claims'         => 'sanitize_textarea_field',
                        'ruxoseo_ai_brand_not'            => 'sanitize_textarea_field',

                        'ruxoseo_webhook_url'             => 'esc_url_raw',

                        'ruxoseo_max_tokens'              => 'intval',
                        'ruxoseo_schema_return_days'      => 'intval',
                        'ruxoseo_lead_page_id'            => 'intval',
                        'ruxoseo_llms_full_product_limit' => function($v) { return max(10, min(500, (int)$v)); },

                        'ruxoseo_schema_shipping_cost'    => 'floatval',

                        'ruxoseo_gsc_auto_submit'         => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_gmc_exclude_zero_price'  => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_gmc_exclude_no_image'    => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_indexnow_enabled'        => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_image_sitemap_enabled'   => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_schema_free_return'      => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_schema_handling_days'    => 'intval',
                        'ruxoseo_schema_transit_days'     => 'intval',
                        'ruxoseo_schema_author'           => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_news_publication_name'   => 'sanitize_text_field',
                        'ruxoseo_social_facebook'         => 'esc_url_raw',
                        'ruxoseo_social_instagram'        => 'esc_url_raw',
                        'ruxoseo_social_twitter'          => 'esc_url_raw',
                        'ruxoseo_social_youtube'          => 'esc_url_raw',
                        'ruxoseo_social_linkedin'         => 'esc_url_raw',
                        'ruxoseo_social_tiktok'           => 'esc_url_raw',
                        'ruxoseo_social_pinterest'        => 'esc_url_raw',
                        'ruxoseo_datalayer_enabled'       => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_google_ads_enhanced'     => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_google_ads_global'       => function($v) { return $v ? '1' : '0'; },
                        'ruxoseo_video_sitemap_enabled'   => function($v) { return $v ? '1' : '0'; },

                        'ruxoseo_webhook_triggers'        => function($v) {
                            if (!is_array($v)) return [];
                            return array_map('sanitize_text_field', $v);
                        }
                    ];

                    foreach ($data as $key => $val) {
                        if (strpos($key, 'ruxoseo_') === 0 && !in_array($key, $sensitive_keys, true)) {
                            // Validate Webhook URL SSRF
                            if ($key === 'ruxoseo_webhook_url') {
                                if (class_exists('RuxoSEO\\Features\\Webhook_Manager') && !\RuxoSEO\Features\Webhook_Manager::is_valid_external_webhook_url($val)) {
                                    continue;
                                }
                            }

                            if (isset($sanitizer_map[$key])) {
                                $callback = $sanitizer_map[$key];
                                $val = is_callable($callback) ? call_user_func($callback, $val) : $callback($val);
                            } else {
                                $val = sanitize_text_field($val);
                            }

                            update_option($key, $val);
                        }
                    }
                    wp_safe_redirect(admin_url('admin.php?page=ruxoseo-settings&settings_imported=1'));
                    exit;
                }
            }
            wp_safe_redirect(admin_url('admin.php?page=ruxoseo-settings&settings_imported=error'));
            exit;
        }
    }

    /**
     * Register settings
     *
     * @return void
     */
    /**
     * Sanitize a checkbox value to '1' or '' for consistent storage.
     *
     * @param mixed $value Raw submitted value.
     * @return string '1' when checked, '' otherwise.
     */
    public function sanitize_checkbox($value)
    {
        return (!empty($value) && $value === '1') ? '1' : '';
    }

    /**
     * Sanitize the webhook triggers array (list of trigger slugs).
     *
     * @param mixed $value Raw value.
     * @return array Sanitized array of trigger keys.
     */
    public function sanitize_webhook_triggers($value)
    {
        if (!is_array($value)) {
            return [];
        }
        return array_map('sanitize_text_field', array_map('wp_unslash', $value));
    }

    public function register_settings()
    {
        // OpenAI Settings
        register_setting('ruxoseo_group', 'ruxoseo_api_key', [
            'type' => 'string',
            'sanitize_callback' => [$this, 'sanitize_and_encrypt']
        ]);
        register_setting('ruxoseo_group', 'ruxoseo_openai_model', ['sanitize_callback' => 'sanitize_text_field']);

        // Gemini Settings
        register_setting('ruxoseo_group', 'ruxoseo_ai_provider', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_gemini_key', [
            'type' => 'string',
            'sanitize_callback' => [$this, 'sanitize_and_encrypt']
        ]);
        register_setting('ruxoseo_group', 'ruxoseo_gemini_model', ['sanitize_callback' => 'sanitize_text_field']);

        register_setting('ruxoseo_group', 'ruxoseo_global_language', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_plugin_language', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_global_tone', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_store_context', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('ruxoseo_group', 'ruxoseo_custom_instructions', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('ruxoseo_group', 'ruxoseo_example_description', ['sanitize_callback' => 'wp_kses_post']);

        // Indexing / archive noindex controls (checkboxes: '1' or '')
        register_setting('ruxoseo_group', 'ruxoseo_noindex_author', ['sanitize_callback' => [$this, 'sanitize_checkbox']]);
        register_setting('ruxoseo_group', 'ruxoseo_noindex_date', ['sanitize_callback' => [$this, 'sanitize_checkbox']]);
        register_setting('ruxoseo_group', 'ruxoseo_noindex_empty_tax', ['sanitize_callback' => [$this, 'sanitize_checkbox']]);
        register_setting('ruxoseo_group', 'ruxoseo_noindex_paged', ['sanitize_callback' => [$this, 'sanitize_checkbox']]);
        register_setting('ruxoseo_group', 'ruxoseo_noindex_search', ['sanitize_callback' => [$this, 'sanitize_checkbox']]);

        // Breadcrumb settings
        register_setting('ruxoseo_group', 'ruxoseo_breadcrumbs_auto_product', ['sanitize_callback' => [$this, 'sanitize_checkbox']]);
        register_setting('ruxoseo_group', 'ruxoseo_breadcrumbs_home_label', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_breadcrumbs_separator', ['sanitize_callback' => 'sanitize_text_field']);

        // Google Business Profile (Local SEO) — stored programmatically via AJAX,
        // registered here so they are exported/imported with other settings.
        register_setting('ruxoseo_group', 'ruxoseo_gbp_account', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_gbp_location', ['sanitize_callback' => 'sanitize_text_field']);

        // Token Settings
        register_setting('ruxoseo_group', 'ruxoseo_max_tokens', [
            'type'              => 'integer',
            'default'           => 6000,
            'sanitize_callback' => function($val) {
                $val = (int) $val;
                return max(1000, min(16000, $val));
            }
        ]);

        // Google Settings
        register_setting('ruxoseo_group', 'ruxoseo_google_client_id', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ]);

        register_setting('ruxoseo_group', 'ruxoseo_google_client_secret', [
            'type' => 'string',
            'sanitize_callback' => [$this, 'sanitize_and_encrypt']
        ]);

        register_setting('ruxoseo_group', 'ruxoseo_gsc_auto_submit', [
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => 'rest_sanitize_boolean'
        ]);

        register_setting('ruxoseo_group', 'ruxoseo_google_merchant_id', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ]);
        register_setting('ruxoseo_group', 'ruxoseo_gmc_exclude_zero_price', ['type' => 'boolean', 'default' => true, 'sanitize_callback' => 'rest_sanitize_boolean']);
        register_setting('ruxoseo_group', 'ruxoseo_gmc_exclude_no_image', ['type' => 'boolean', 'default' => true, 'sanitize_callback' => 'rest_sanitize_boolean']);
        register_setting('ruxoseo_group', 'ruxoseo_gmc_target_country', ['type' => 'string', 'default' => 'RO', 'sanitize_callback' => 'sanitize_text_field']);

        // IndexNow Settings
        register_setting('ruxoseo_group', 'ruxoseo_indexnow_enabled', [
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => 'rest_sanitize_boolean'
        ]);

        // Bing Settings
        register_setting('ruxoseo_group', 'ruxoseo_bing_api_key', [
            'type' => 'string',
            'sanitize_callback' => [$this, 'sanitize_and_encrypt']
        ]);

        // Features Settings
        register_setting('ruxoseo_group', 'ruxoseo_image_sitemap_enabled', [
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean'
        ]);

        // Schema.org Settings
        register_setting('ruxoseo_group', 'ruxoseo_schema_shipping_cost', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ]);
        register_setting('ruxoseo_group', 'ruxoseo_schema_return_days', [
            'type' => 'integer',
            'default' => 14,
            'sanitize_callback' => 'absint'
        ]);
        register_setting('ruxoseo_group', 'ruxoseo_schema_free_return', [
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => 'rest_sanitize_boolean'
        ]);
        register_setting('ruxoseo_group', 'ruxoseo_schema_handling_days', ['type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint']);
        register_setting('ruxoseo_group', 'ruxoseo_schema_transit_days', ['type' => 'integer', 'default' => 3, 'sanitize_callback' => 'absint']);
        register_setting('ruxoseo_group', 'ruxoseo_schema_author', ['type' => 'string', 'default' => '1', 'sanitize_callback' => [$this, 'sanitize_checkbox']]);

        // News Sitemap
        register_setting('ruxoseo_group', 'ruxoseo_news_publication_name', ['sanitize_callback' => 'sanitize_text_field']);

        // Social Profiles (for Organization sameAs)
        foreach (['facebook', 'instagram', 'twitter', 'youtube', 'linkedin', 'tiktok', 'pinterest'] as $net) {
            register_setting('ruxoseo_group', 'ruxoseo_social_' . $net, ['sanitize_callback' => 'esc_url_raw']);
        }

        // Local SEO Settings
        register_setting('ruxoseo_group', 'ruxoseo_local_name', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_local_address', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_local_city', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_local_phone', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_local_price_range', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_local_opening_hours', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_local_logo', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_local_postal_code', ['sanitize_callback' => 'sanitize_text_field']);

        // Tracking & Analytics (New)
        register_setting('ruxoseo_group', 'ruxoseo_ga_measurement_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_ga4_property_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_gtm_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_datalayer_enabled', ['type' => 'boolean', 'default' => true, 'sanitize_callback' => 'rest_sanitize_boolean']);

        // Facebook Pixel Settings
        register_setting('ruxoseo_group', 'ruxoseo_facebook_pixel_id', ['sanitize_callback' => 'sanitize_text_field']);
        // Google Ads Settings (PRO)
        register_setting('ruxoseo_group', 'ruxoseo_google_ads_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_google_ads_label', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_google_ads_enhanced', ['type' => 'boolean', 'default' => false, 'sanitize_callback' => 'rest_sanitize_boolean']);
        register_setting('ruxoseo_group', 'ruxoseo_google_ads_global', ['type' => 'boolean', 'default' => true, 'sanitize_callback' => 'rest_sanitize_boolean']);
        register_setting('ruxoseo_group', 'ruxoseo_lead_page_id', ['type' => 'integer', 'default' => 0, 'sanitize_callback' => 'intval']);
        register_setting('ruxoseo_group', 'ruxoseo_google_ads_lead_label', ['sanitize_callback' => 'sanitize_text_field']);
        // GEO & AI Settings (v14.1)
        register_setting('ruxoseo_group', 'ruxoseo_ai_brand_name',        ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_ai_brand_description', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('ruxoseo_group', 'ruxoseo_ai_brand_keywords',    ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('ruxoseo_group', 'ruxoseo_ai_brand_tone',        ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('ruxoseo_group', 'ruxoseo_ai_brand_claims',      ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('ruxoseo_group', 'ruxoseo_ai_brand_not',         ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('ruxoseo_group', 'ruxoseo_llms_full_product_limit', [
            'type'              => 'integer',
            'default'           => 50,
            'sanitize_callback' => function($v) { return max(10, min(500, (int)$v)); }
        ]);

        // Video Sitemap Settings
        register_setting('ruxoseo_group', 'ruxoseo_video_sitemap_enabled', [
            'type'    => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean'
        ]);

        // Webhook Settings
        register_setting('ruxoseo_group', 'ruxoseo_webhook_url', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw'
        ]);
        register_setting('ruxoseo_group', 'ruxoseo_webhook_triggers', [
            'type'    => 'array',
            'default' => [],
            'sanitize_callback' => [$this, 'sanitize_webhook_triggers']
        ]);
    }

    /**
     * Sanitize and encrypt value
     *
     * @param string $value Value
     * @return string Encrypted value
     */
    public function sanitize_and_encrypt($value)
    {
        if (empty($value)) {
            return '';
        }

        // If it's already encrypted (doesn't change), keep it
        $decrypted = $this->encryption->decrypt($value);
        if ($decrypted && $decrypted !== $value) {
            return $value;
        }

        return $this->encryption->encrypt(sanitize_text_field($value));
    }

    /**
     * Render settings page
     *
     * @return void
     */
    public function render()
    {
        // phpcs:disable WordPress.WP.I18n.TextDomainMismatch
        // These are read-only notice flags appended to the admin URL after a
        // redirect (OAuth callback, settings import). They are only compared
        // against fixed strings and never stored or used to perform an action,
        // so a nonce is not applicable (the external OAuth callback cannot
        // carry our nonce). They are still unslashed and sanitized.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flags; no state change.
        $notice_revoked  = isset($_GET['google_revoked']) ? sanitize_text_field(wp_unslash($_GET['google_revoked'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flags; no state change.
        $notice_oauth    = isset($_GET['oauth']) ? sanitize_text_field(wp_unslash($_GET['oauth'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flags; no state change.
        $notice_imported = isset($_GET['settings_imported']) ? sanitize_text_field(wp_unslash($_GET['settings_imported'])) : '';

        // Handle Revoke action notice
        if ($notice_revoked === '1') {
            echo '<div class="notice notice-success"><p>' . esc_html__('Google access has been revoked.', 'ruxoseo') . '</p></div>';
        }

        if ($notice_oauth !== '') {
            if ($notice_oauth === 'success') {
                echo '<div class="notice notice-success"><p>' . esc_html__('Google connection successful!', 'ruxoseo') . '</p></div>';
            } elseif ($notice_oauth === 'error') {
                // Remove error param from URL
                echo '<div class="notice notice-error"><p>' . esc_html__('Error connecting to Google.', 'ruxoseo') . '</p></div>';
            }
        }

        // Handle Settings Import notice
        if ($notice_imported !== '') {
            if ($notice_imported === '1') {
                echo '<div class="notice notice-success"><p>' . esc_html__('The settings were imported successfully!', 'ruxoseo') . '</p></div>';
            } elseif ($notice_imported === 'error') {
                echo '<div class="notice notice-error"><p>' . esc_html__('Error importing settings. Check the JSON file.', 'ruxoseo') . '</p></div>';
            }
        }

        // Get values
        $ai_provider = get_option('ruxoseo_ai_provider', 'openai');
        $api_key = $this->encryption->decrypt(get_option('ruxoseo_api_key', ''));
        $gemini_key = $this->encryption->decrypt(get_option('ruxoseo_gemini_key', ''));
        $google_client_id = get_option('ruxoseo_google_client_id', '');
        $google_client_secret = $this->encryption->decrypt(get_option('ruxoseo_google_client_secret', ''));
        $bing_api_key = $this->encryption->decrypt(get_option('ruxoseo_bing_api_key', ''));
        $gsc_auto_submit = get_option('ruxoseo_gsc_auto_submit', false);
        $indexnow_enabled = get_option('ruxoseo_indexnow_enabled', false);
        $image_sitemap_enabled = get_option('ruxoseo_image_sitemap_enabled', true);
        
        $video_sitemap_enabled = get_option('ruxoseo_video_sitemap_enabled', true);
        $video_stats = $this->video_sitemap->get_stats();

        $webhook_url = get_option('ruxoseo_webhook_url', '');
        $webhook_triggers = get_option('ruxoseo_webhook_triggers', []);
        if (!is_array($webhook_triggers)) {
            $webhook_triggers = [];
        }

        // Schema Options
        $schema_shipping_cost = get_option('ruxoseo_schema_shipping_cost', '0');
        $schema_return_days = get_option('ruxoseo_schema_return_days', '14');
        $schema_free_return = get_option('ruxoseo_schema_free_return', false);

        // Local SEO Options
        $local_name = get_option('ruxoseo_local_name', get_bloginfo('name'));
        $local_address = get_option('ruxoseo_local_address', '');
        $local_city = get_option('ruxoseo_local_city', '');
        $local_phone = get_option('ruxoseo_local_phone', '');
        $local_price_range = get_option('ruxoseo_local_price_range', '$$');
        $local_price_range = get_option('ruxoseo_local_price_range', '$$');
        $local_opening_hours = get_option('ruxoseo_local_opening_hours', 'Mo-Fr 09:00-17:00');

        $local_price_range = get_option('ruxoseo_local_price_range', '$$');
        $local_opening_hours = get_option('ruxoseo_local_opening_hours', 'Mo-Fr 09:00-17:00');

        $google_merchant_id = get_option('ruxoseo_google_merchant_id', ''); // GMC ID
        $gmc_exclude_zero_price = get_option('ruxoseo_gmc_exclude_zero_price', true);
        $gmc_exclude_no_image = get_option('ruxoseo_gmc_exclude_no_image', true);
        $gmc_target_country = get_option('ruxoseo_gmc_target_country', 'RO');
        $gtm_id = get_option('ruxoseo_gtm_id', '');
        $datalayer_enabled = get_option('ruxoseo_datalayer_enabled', true);


        $google_authenticated = $this->google_oauth->is_authenticated();
        $stats = $this->image_sitemap->get_stats();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('⚙️ Ruxo SEO - Full Settings', 'ruxoseo'); ?></h1>

            <div style="background: #fff; border: 1px solid #ccd0d4; border-radius: 6px; padding: 12px 18px; margin: 15px 0 20px; max-width: 1200px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span class="dashicons dashicons-index-card" style="color: #2271b1; font-size: 20px; width: 20px; height: 20px; margin: 0;"></span>
                    <strong style="font-size: 13.5px; color: #1d2327;">📋 Resurse Indexare Active:</strong>
                </div>
                <div style="display: flex; gap: 20px; flex-wrap: wrap;">
                    <span style="font-size: 13px;">
                        🗺️ <strong>Sitemap XML Principal:</strong> 
                        <a href="<?php echo esc_url(home_url('/sitemap-ruxo.xml')); ?>" target="_blank" style="text-decoration: none; font-weight: 600; color: #2271b1;">
                            /sitemap-ruxo.xml
                        </a>
                    </span>
                    <span style="font-size: 13px;">
                        🎥 <strong>Sitemap Video:</strong> 
                        <a href="<?php echo esc_url(home_url('/sitemap-ruxo-video.xml')); ?>" target="_blank" style="text-decoration: none; font-weight: 600; color: #2271b1;">
                            /sitemap-ruxo-video.xml
                        </a>
                    </span>
                    <span style="font-size: 13px;">
                        🤖 <strong>Robots.txt:</strong> 
                        <a href="<?php echo esc_url(home_url('/robots.txt')); ?>" target="_blank" style="text-decoration: none; font-weight: 600; color: #2271b1;">
                            /robots.txt
                        </a>
                    </span>
                </div>
            </div>

            <h2 class="nav-tab-wrapper">
                <a href="#" class="nav-tab nav-tab-active" onclick="ruxoseoSwitchSettingsTab(event, 'general')"><?php echo esc_html__('General & OpenAI', 'ruxoseo'); ?></a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'google')"><?php echo esc_html__('Google Integration', 'ruxoseo'); ?></a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'tracking')">📈 Tracking & Ads</a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'bing')">Bing Webmaster</a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'schema')">📦 Schema.org</a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'indexing')">🗂️ <?php echo esc_html__('Titles &amp; Indexing', 'ruxoseo'); ?></a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'localseo')">📍 Local SEO</a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'geo')">🤖 GEO & AI</a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'pagespeed')">⚡ PageSpeed & CWV</a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'redirects')"><?php echo esc_html__("🔄 Redirects", "ruxoseo"); ?></a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'features')"><?php echo esc_html__('Features Status', 'ruxoseo'); ?></a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'webhooks')">🔌 Webhooks</a>
                <a href="#" class="nav-tab" onclick="ruxoseoSwitchSettingsTab(event, 'backup')">💾 Backup & Import</a>
            </h2>

            <form method="post" action="options.php">
                <?php settings_fields('ruxoseo_group'); ?>

                <div id="general" class="tab-content" style="display: block;">
                    <h3><?php echo esc_html__('🧠 Configure AI Brain', 'ruxoseo'); ?></h3>
                    <?php
                    $using_wp_ai_client = function_exists('wp_ai_client_prompt');
                    if ($using_wp_ai_client) {
                        echo '<div class="notice notice-info inline" style="margin: 0 0 20px 0; padding: 10px 15px; border-radius: 4px; border-left-color: #72aee6; background: #f0f6fc;">';
                        echo '<p style="margin: 0;">';
                        echo esc_html__('You are running WordPress 7.0+. The AI API keys are configured in ', 'ruxoseo' 
                        );
                        echo '<a href="' . esc_url( admin_url( 'options-general.php?page=connectors' ) ) . '" style="font-weight: 600; text-decoration: underline;">';
                        echo esc_html__('Settings → Connectors', 'ruxoseo' );
                        echo '</a>';
                        echo esc_html__('. The keys entered below are used as a fallback if no Connector is configured.', 'ruxoseo' 
                        );
                        echo '</p></div>';
                    }
                    ?>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_ai_provider">AI Provider</label></th>
                            <td>
                                <select name="ruxoseo_ai_provider" id="ruxoseo_ai_provider" onchange="toggleProvider()">
                                    <option value="openai" <?php selected($ai_provider, 'openai'); ?>>OpenAI (GPT-4)</option>
                                    <option value="gemini" <?php selected($ai_provider, 'gemini'); ?>>Google Gemini (Flash/Pro)
                                    </option>
                                </select>
                                <p class="description"><?php echo esc_html__("Choose the brain behind the generations.", "ruxoseo"); ?></p>
                            </td>
                        </tr>

                        <tr class="provider-row openai-row">
                            <th scope="row"><label for="ruxoseo_api_key">OpenAI API Key</label></th>
                            <td>
                                <input type="password" id="ruxoseo_api_key" name="ruxoseo_api_key"
                                    value="<?php echo esc_attr($api_key); ?>" class="regular-text">
                                <p class="description"><?php echo esc_html__("The OpenAI API key for content generation.", "ruxoseo"); ?> <a
                                        href="https://platform.openai.com/api-keys" target="_blank"><?php echo esc_html__("Get key", "ruxoseo"); ?></a></p>
                            </td>
                        </tr>

                        <tr class="provider-row openai-row">
                            <th scope="row"><label for="ruxoseo_openai_model">OpenAI Model</label></th>
                            <td>
                                <?php $selected_openai_model = get_option('ruxoseo_openai_model', 'gpt-4o-mini'); ?>
                                <select name="ruxoseo_openai_model" id="ruxoseo_openai_model">
                                    <option value="gpt-4o-mini" <?php selected($selected_openai_model, 'gpt-4o-mini'); ?>><?php echo esc_html__("gpt-4o-mini (Recommended - Fast & Economical)", "ruxoseo"); ?></option>
                                    <option value="gpt-4o" <?php selected($selected_openai_model, 'gpt-4o'); ?>><?php echo esc_html__("gpt-4o (Smart & Complex)", "ruxoseo"); ?></option>
                                    <option value="gpt-4" <?php selected($selected_openai_model, 'gpt-4'); ?>>gpt-4 (Legacy)</option>
                                    <option value="gpt-3.5-turbo" <?php selected($selected_openai_model, 'gpt-3.5-turbo'); ?>>gpt-3.5-turbo (Legacy)</option>
                                </select>
                                <p class="description"><?php echo esc_html__("Select the OpenAI model used as the primary generation option.", "ruxoseo"); ?></p>
                            </td>
                        </tr>

                        <tr class="provider-row gemini-row">
                            <th scope="row"><label for="ruxoseo_gemini_key">Gemini API Key</label></th>
                            <td>
                                <input type="password" id="ruxoseo_gemini_key" name="ruxoseo_gemini_key"
                                    value="<?php echo esc_attr($gemini_key); ?>" class="regular-text">
                                <p class="description"><?php echo esc_html__("The Google Gemini API key. It is fast and efficient.", "ruxoseo"); ?> <a
                                        href="https://aistudio.google.com/app/apikey" target="_blank"><?php echo esc_html__("Get key", "ruxoseo"); ?></a></p>
                            </td>
                        </tr>

                        <tr class="provider-row gemini-row">
                            <th scope="row"><label for="ruxoseo_gemini_model">Gemini Model</label></th>
                            <td>
                                <?php $selected_gemini_model = get_option('ruxoseo_gemini_model', 'gemini-1.5-flash'); ?>
                                <select name="ruxoseo_gemini_model" id="ruxoseo_gemini_model">
                                    <option value="gemini-1.5-flash" <?php selected($selected_gemini_model, 'gemini-1.5-flash'); ?>><?php echo esc_html__("gemini-1.5-flash (Recommended - Fast & Efficient)", "ruxoseo"); ?></option>
                                    <option value="gemini-1.5-pro" <?php selected($selected_gemini_model, 'gemini-1.5-pro'); ?>>gemini-1.5-pro (Foarte Capabil)</option>
                                </select>
                                <p class="description"><?php echo esc_html__("Select the Google Gemini model used as the primary generation option.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_global_language"><?php echo esc_html__('What language should the AI write in?', 'ruxoseo'); ?></label></th>
                            <td>
                                <select name="ruxoseo_global_language" id="ruxoseo_global_language">
                                    <option value="ro" <?php selected(get_option('ruxoseo_global_language', 'ro'), 'ro'); ?>>
                                        Română 🇷🇴</option>
                                    <option value="en" <?php selected(get_option('ruxoseo_global_language'), 'en'); ?>>English
                                        🇬🇧</option>
                                </select>
                                <p class="description">Limba pentru generarea AI.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_plugin_language"><?php echo esc_html__('Module Interface Language', 'ruxoseo'); ?></label></th>
                            <td>
                                <select name="ruxoseo_plugin_language" id="ruxoseo_plugin_language">
                                    <option value="en" <?php selected(get_option('ruxoseo_plugin_language', 'en'), 'en'); ?>>English
                                        🇬🇧</option>
                                    <option value="ro" <?php selected(get_option('ruxoseo_plugin_language', 'en'), 'ro'); ?>>
                                        Română 🇷🇴</option>
                                </select>
                                <p class="description"><?php echo esc_html__('Choose the language in which module menus and settings will be displayed.', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_global_tone"><?php echo esc_html__("Communication Tone", "ruxoseo"); ?></label></th>
                            <td>
                                <select name="ruxoseo_global_tone" id="ruxoseo_global_tone">
                                    <option value="professional" <?php selected(get_option('ruxoseo_global_tone', 'professional'), 'professional'); ?>>Profesional & Informativ</option>
                                    <option value="friendly" <?php selected(get_option('ruxoseo_global_tone'), 'friendly'); ?>>Prietenos & Apropiat</option>
                                    <option value="luxury" <?php selected(get_option('ruxoseo_global_tone'), 'luxury'); ?>>Lux
                                        & Eleganță</option>
                                    <option value="sales" <?php selected(get_option('ruxoseo_global_tone'), 'sales'); ?>>
                                        Urgent & Vânzare (FOMO)</option>
                                    <option value="educational" <?php selected(get_option('ruxoseo_global_tone'), 'educational'); ?>><?php echo esc_html__("Educational & Expert", "ruxoseo"); ?></option>
                                </select>
                                <p class="description">Personalitatea AI-ului.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_store_context">Descrierea Magazinului</label></th>
                            <td>
                                <textarea name="ruxoseo_store_context" id="ruxoseo_store_context" rows="5"
                                    class="large-text code"
                                    placeholder="Ex: Vindem bijuterii handmade din argint, create în atelierul nostru din Cluj. Clienții noștri caută cadouri unice și de calitate..."><?php echo esc_textarea(get_option('ruxoseo_store_context', '')); ?></textarea>
                                <p class="description">Descrie cuvintele tale magazinul. AI-ul va folosi acest context pentru a
                                    personaliza descrierile produselor.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_custom_instructions"><?php echo esc_html__("📝 Custom AI Instructions", "ruxoseo"); ?></label></th>
                            <td>
                                <textarea name="ruxoseo_custom_instructions" id="ruxoseo_custom_instructions" rows="8"
                                    class="large-text code"
                                    placeholder="Write here, in your own words, exactly what you want from the AI when it generates a product description. These instructions are added to every generation request.

Exemple:
- Menționează întotdeauna că livrarea este gratuită peste 200 RON
- Descrierea trebuie să aibă un ton prietenos și să se adreseze direct clientului cu 'tu'
- Include mereu o secțiune despre cum se folosește produsul
- Nu folosi superlative exagerate gen 'cel mai bun din lume'
- Accentuează materialele și proveniența românească
- Pentru fiecare produs adaugă 2-3 idei de cadou sau ocazii de folosire"><?php echo esc_textarea(get_option('ruxoseo_custom_instructions', '')); ?></textarea>
                                <p class="description">
                                    <strong>Aici controlezi tu cum scrie AI-ul.</strong> Orice regulă scrii aici va fi respectată la fiecare generare, pentru toate produsele.
                                    <?php echo esc_html__('Be specific — the more details you give about how you want the descriptions, the closer the result will be to what you want.', 'ruxoseo'); ?>
                                    Aceste instrucțiuni se combină cu datele reale ale fiecărui produs (nume, preț, specificații, descriere existentă), deci rezultatul rămâne specific fiecărui produs, nu generic.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_example_description"><?php echo esc_html__("⭐ Descriere model (exemplu de stil)", "ruxoseo"); ?></label></th>
                            <td>
                                <textarea name="ruxoseo_example_description" id="ruxoseo_example_description" rows="8"
                                    class="large-text code"
                                    placeholder="Lipește aici o singură descriere de produs care reprezintă EXACT stilul pe care îl vrei (una dintre cele mai bune descrieri scrise de tine manual).

AI-ul o va folosi ca model de stil, ton și structură — NU va copia conținutul, ci va imita felul în care scrii: cum construiești frazele, cum prezinți beneficiile, cum organizezi paragrafele.

Exemplu: dacă lipești o descriere caldă, cu paragrafe scurte și accent pe povestea produsului, toate descrierile generate vor urma acest tipar."><?php echo esc_textarea(get_option('ruxoseo_example_description', '')); ?></textarea>
                                <p class="description">
                                    <strong><?php echo esc_html__('This is the strongest lever for consistent style.', 'ruxoseo'); ?></strong>
                                    Modelele AI învață mult mai bine dintr-un exemplu concret decât din reguli abstracte. Pune aici cea mai bună descriere a ta și restul se vor alinia la stilul ei.
                                    Lasă gol dacă preferi să folosești doar tonul selectat mai sus.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_max_tokens">Tokens Maximi Generare</label></th>
                            <td>
                                <?php
                                $max_tokens = (int) get_option('ruxoseo_max_tokens', 6000);
                                $token_presets = [
                                    2000  => '2.000 — Descrieri scurte (rapid, ieftin)',
                                    4000  => '4.000 — Standard',
                                    6000  => '6.000 — Implicit (recomandat)',
                                    8000  => '8.000 — Descrieri lungi',
                                    12000 => '12.000 — Descrieri foarte detaliate',
                                    16000 => '16.000 — Maximum (lent, costisitor)',
                                ];
                                ?>
                                <select name="ruxoseo_max_tokens" id="ruxoseo_max_tokens">
                                    <?php foreach ($token_presets as $val => $label): ?>
                                        <option value="<?php echo esc_attr($val); ?>" <?php selected($max_tokens, $val); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">
                                    Controlează lungimea maximă a răspunsului AI.<br>
                                    <strong><?php echo esc_html__("If your product description is long and the AI returns truncated or generic content → increase the tokens.", "ruxoseo"); ?></strong><br>
                                    <em><?php echo esc_html__("Note: more tokens = higher API cost and longer response time.", "ruxoseo"); ?></em>
                                </p>
                                <div style="margin-top:8px; padding:10px 14px; background:#f0f6fc; border-left:3px solid #2271b1; border-radius:3px; font-size:12px; max-width:500px;">
                                    <strong><?php echo esc_html__("💡 How it works:", "ruxoseo"); ?></strong> Tokenii limitează câte caractere poate scrie AI-ul în răspuns.
                                    ~1 token ≈ 4 caractere în engleză / ~3 caractere în română.<br>
                                    <?php echo esc_html__('An 800-word description requires ~2,000–3,000 output tokens.', 'ruxoseo'); ?>
                                    <?php echo esc_html__('If you generate title + meta + tags + short desc + long desc at once, you need at least 6,000 tokens.', 'ruxoseo'); ?>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div id="google" class="tab-content" style="display: none;">
                    <h3>🔗 Google Search Console & Merchant Center</h3>

                    <?php
                    // Diagnostic complet
                    $has_client_id     = !empty($google_client_id);
                    $has_client_secret = !empty($google_client_secret);
                    $has_refresh_token = !empty(get_option('ruxoseo_google_refresh_token'));
                    $has_access_token  = !empty(get_option('ruxoseo_google_access_token'));
                    $token_expires     = get_option('ruxoseo_google_token_expires', 0);
                    $token_expired     = $token_expires > 0 && time() > $token_expires;
                    ?>

                    <!-- Ghid pas cu pas — mereu vizibil -->
                    <div style="background:#f0f6fc;border:1px solid #b3d4f5;border-radius:6px;padding:20px;max-width:780px;margin-bottom:24px;">
                        <h4 style="margin:0 0 12px;color:#1d4ed8">📋 Cum configurezi conexiunea Google (OAuth 2.0)</h4>
                        <p style="margin:0 0 12px;font-size:13px;color:#374151"><?php echo esc_html__("GSC requires OAuth 2.0 —", "ruxoseo"); ?> <strong><?php echo esc_html__("does not work with a simple API Key", "ruxoseo"); ?></strong><?php echo esc_html__(". Follow the steps:", "ruxoseo"); ?></p>

                        <ol style="margin:0;padding-left:20px;font-size:13px;color:#374151;line-height:2">
                            <li>Mergi la <a href="https://console.cloud.google.com/" target="_blank"><strong>Google Cloud Console</strong></a> <?php echo esc_html__("→ create a new project (or select an existing one)", "ruxoseo"); ?></li>
                            <li><strong>APIs &amp; Services → Enable APIs</strong> → activează:
                                <ul style="margin:4px 0;line-height:1.8">
                                    <li>✅ <strong>Google Search Console API</strong></li>
                                    <li>✅ <strong>Web Search Indexing API</strong> (pentru submit URL)</li>
                                    <li>✅ <strong>Content API for Shopping</strong> <?php echo esc_html__("(if you use Merchant Center)", "ruxoseo"); ?></li>
                                </ul>
                            </li>
                            <li><strong>APIs &amp; Services → Credentials → Create Credentials → OAuth 2.0 Client ID</strong></li>
                            <li>Application type: <strong>Web application</strong></li>
                            <li>La <strong>Authorized redirect URIs</strong> adaugă exact:
                                <br><code style="background:#fff;padding:3px 8px;border:1px solid #ddd;border-radius:3px;font-size:12px;user-select:all"><?php echo esc_url(admin_url('admin.php?page=ruxoseo-settings')); ?></code>
                                <button type="button" onclick="navigator.clipboard.writeText('<?php echo esc_js(admin_url('admin.php?page=ruxoseo-settings')); ?>');this.textContent='✅ Copiat!';setTimeout(()=>this.textContent='📋 Copiază',2000)" style="margin-left:8px;font-size:11px" class="button button-small"><?php echo esc_html__("📋 Copy", "ruxoseo"); ?></button>
                            </li>
                            <li><?php echo esc_html__("Copy", "ruxoseo"); ?> <strong>Client ID</strong> and <strong>Client Secret</strong> <?php echo esc_html__("in the fields below", "ruxoseo"); ?></li>
                            <li><?php echo esc_html__("Click", "ruxoseo"); ?> <strong><?php echo esc_html__("Save All Settings", "ruxoseo"); ?></strong>, apoi <strong><?php echo esc_html__("Connect with Google", "ruxoseo"); ?></strong></li>
                            <li><?php echo esc_html__("Authorize access for the Google account that has access to", "ruxoseo"); ?> <strong>Search Console pentru <?php echo esc_html(home_url()); ?></strong></li>
                        </ol>

                        <div style="margin-top:12px;padding:10px;background:#fef9c3;border:1px solid #fde047;border-radius:4px;font-size:12px;color:#713f12">
                            ⚠️ <strong>Important:</strong> <?php echo esc_html__("The Google account you log in with MUST have access", "ruxoseo"); ?> <strong>Owner</strong> or <strong>Full User</strong> on the property <code><?php echo esc_html(home_url('/')); ?></code> in <a href="https://search.google.com/search-console" target="_blank">Google Search Console</a>.
                        </div>
                    </div>

                    <!-- Status curent -->
                    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;max-width:780px;margin-bottom:24px;">
                        <h4 style="margin:0 0 12px">🔍 Status Conectare</h4>
                        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px">
                            <?php
                            $diag_items = [
                                ['Client ID',      $has_client_id,     $has_client_id     ? 'Configurat' : 'Lipsește'],
                                ['Client Secret',  $has_client_secret, $has_client_secret ? 'Configurat' : 'Lipsește'],
                                ['Refresh Token',  $has_refresh_token, $has_refresh_token ? 'Prezent'    : 'Lipsește — autentifică-te'],
                                ['Access Token',   $has_access_token && !$token_expired,
                                    $has_access_token ? ($token_expired ? 'Expirat — se reînnoiește auto' : 'Valid ' . ($token_expires > time() ? '(' . human_time_diff(time(), $token_expires) . ')' : '')) : 'Lipsește'],
                            ];
                            foreach ($diag_items as $item):
                                $ok = $item[1];
                            ?>
                            <div style="padding:10px;background:<?php echo $ok ? '#f0fdf4' : '#fef2f2'; ?>;border:1px solid <?php echo $ok ? '#bbf7d0' : '#fecaca'; ?>;border-radius:4px;text-align:center">
                                <div style="font-size:18px"><?php echo $ok ? '✅' : '❌'; ?></div>
                                <div style="font-size:11px;font-weight:600;color:#374151;margin-top:4px"><?php echo esc_html($item[0]); ?></div>
                                <div style="font-size:10px;color:#6b7280;margin-top:2px"><?php echo esc_html($item[2]); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($google_authenticated): ?>
                        <div style="margin-top:12px;padding:10px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:4px;font-size:13px;color:#166534">
                            ✅ <strong>Conectat cu succes.</strong> <?php echo esc_html__("You can view the data in", "ruxoseo"); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=ruxoseo-gsc')); ?>">Ruxo SEO → Search Console</a>.
                        </div>
                        <?php elseif ($token_expired && $has_refresh_token): ?>
                        <div style="margin-top:12px;padding:10px;background:#fff7ed;border:1px solid #fed7aa;border-radius:4px;font-size:13px;color:#9a3412">
                            <?php echo esc_html__('⚠️ Access token expired. It will renew automatically on the next API call. If you still get errors, disconnect and reconnect the account.', 'ruxoseo'); ?>
                        </div>
                        <?php elseif (!$has_refresh_token && $has_client_id && $has_client_secret): ?>
                        <div style="margin-top:12px;padding:10px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:4px;font-size:13px;color:#1e40af">
                            ℹ️ Client ID și Secret sunt configurate. Apasă <strong><?php echo esc_html__("Connect with Google", "ruxoseo"); ?></strong> pentru a autoriza accesul.
                        </div>
                        <?php endif; ?>
                    </div>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_google_client_id">Google Client ID</label></th>
                            <td>
                                <input type="text" id="ruxoseo_google_client_id" name="ruxoseo_google_client_id"
                                    value="<?php echo esc_attr($google_client_id); ?>" class="regular-text"
                                    placeholder="<?php echo esc_attr__('Your Google OAuth Client ID', 'ruxoseo'); ?>">
                                <p class="description">De la Google Cloud Console → Credentials → OAuth 2.0 Client IDs.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_google_client_secret">Google Client Secret</label></th>
                            <td>
                                <input type="password" id="ruxoseo_google_client_secret" name="ruxoseo_google_client_secret"
                                    value="<?php echo esc_attr($google_client_secret); ?>" class="regular-text"
                                    placeholder="GOCSPX-...">
                                <p class="description"><?php echo esc_html__("Stored encrypted AES-256. Never sent in plain text.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_google_merchant_id">Google Merchant ID</label></th>
                            <td>
                                <input type="text" id="ruxoseo_google_merchant_id" name="ruxoseo_google_merchant_id"
                                    value="<?php echo esc_attr($google_merchant_id); ?>" class="regular-text"
                                    placeholder="123456789">
                                <p class="description"><?php echo esc_html__("The numeric ID from Google Merchant Center (optional). Products sync automatically on save.", "ruxoseo"); ?></p>
                                <div style="margin-top:8px;padding:10px 14px;background:#fef3c7;border-left:3px solid #d97706;border-radius:3px;font-size:12px;color:#78350f;max-width:500px;line-height:1.5;">
                                    ⚠️ <strong>Depanare eroare HTTP 404:</strong> Dacă primești eroarea "HTTP 404: Eroare necunoscută Google API", înseamnă că:
                                    <ul style="margin:4px 0 0;padding-left:15px;list-style-type:disc;">
                                        <li>API-ul <strong>Content API for Shopping</strong> <?php echo esc_html__("is not enabled in your project in the Google Cloud Console.", "ruxoseo"); ?></li>
                                        <li><?php echo esc_html__("The Merchant ID above is entered incorrectly or does not exist.", "ruxoseo"); ?></li>
                                        <li>Contul Google conectat prin OAuth nu are permisiuni pe acest cont de Merchant Center.</li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_gmc_target_country"><?php echo esc_html__("Target Country (GMC)", "ruxoseo"); ?></label></th>
                            <td>
                                <input type="text" id="ruxoseo_gmc_target_country" name="ruxoseo_gmc_target_country"
                                    value="<?php echo esc_attr($gmc_target_country); ?>" class="small-text"
                                    placeholder="RO">
                                <p class="description"><?php echo esc_html__("The ISO 3166-1 alpha-2 country code (e.g., RO, US, DE).", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__("GMC Price Filter", "ruxoseo"); ?></th>
                            <td>
                                <input type="hidden" name="ruxoseo_gmc_exclude_zero_price" value="0">
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                                    <input type="checkbox" name="ruxoseo_gmc_exclude_zero_price" value="1" <?php checked($gmc_exclude_zero_price, 1); ?>>
                                    <?php echo esc_html__('Exclude zero-price products from GMC sync', 'ruxoseo'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Filtrare Imagini GMC</th>
                            <td>
                                <input type="hidden" name="ruxoseo_gmc_exclude_no_image" value="0">
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                                    <input type="checkbox" name="ruxoseo_gmc_exclude_no_image" value="1" <?php checked($gmc_exclude_no_image, 1); ?>>
                                    <?php echo esc_html__('Exclude products without an image from GMC sync', 'ruxoseo'); ?>
                                </label>
                            </td>
                        </tr>
                    </table>

                    <?php if ($has_client_id && $has_client_secret): ?>
                    <div style="margin-top:16px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                        <?php if ($google_authenticated): ?>
                            <!-- Sync GMC -->
                            <div style="background:#f6f7f7;border:1px solid #c3c4c7;border-radius:4px;padding:14px 18px;width:100%;max-width:600px">
                                <strong style="display:block;margin-bottom:8px">🛒 Sincronizare Google Merchant Center</strong>
                                <p style="font-size:12px;color:#646970;margin:0 0 10px"><?php echo esc_html__("Sends WooCommerce products directly to the Google Shopping Feed.", "ruxoseo"); ?></p>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                                    <button type="button" id="btn-test-gmc" class="button button-secondary"><?php echo esc_html__("🔍 Test the Connection", "ruxoseo"); ?></button>
                                    <button type="button" id="btn-sync-gmc" class="button button-primary"><?php echo esc_html__("🚀 Sync the Products", "ruxoseo"); ?></button>
                                </div>
                                <div id="gmc-test-status" style="margin-top:8px;font-size:12px"></div>
                                <div id="gmc-sync-status" style="margin-top:6px;font-size:12px"></div>
                                <div id="gmc-error-details" style="display:none;margin-top:8px;padding:8px;background:#fef2f2;border:1px solid #fecaca;border-radius:4px;font-size:11px;font-family:monospace;max-height:120px;overflow-y:auto;white-space:pre-line"></div>
                            </div>

                            <input type="hidden" name="ruxoseo_gsc_auto_submit" value="0">
                            <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                                <input type="checkbox" name="ruxoseo_gsc_auto_submit" value="1" <?php checked($gsc_auto_submit, 1); ?>>
                                Trimite automat URL-uri noi la GSC
                            </label>

                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=ruxoseo-settings&action=revoke'), 'ruxoseo_revoke_google')); ?>"
                                class="button button-link-delete"
                                onclick="return confirm('<?php echo esc_js('Sigur vrei să deconectezi contul Google?'); ?>')">
                                🔓 Deconectează Contul
                            </a>
                        <?php else: ?>
                            <a href="<?php echo esc_url($this->google_oauth->get_auth_url()); ?>"
                                class="button button-primary button-large">
                                <?php echo esc_html__('🔗 Connect with Google', 'ruxoseo'); ?>
                            </a>
                            <span style="font-size:12px;color:#646970"><?php echo esc_html__("You will be redirected to Google for authorization", "ruxoseo"); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <p style="color:#646970;font-size:13px;margin-top:8px">
                        Completează Client ID și Client Secret, apasă <strong><?php echo esc_html__("Save", "ruxoseo"); ?></strong>, apoi va apărea butonul de conectare.
                    </p>
                    <?php endif; ?>

                    <!-- GMC Diagnostics Section -->
                    <?php if ($google_authenticated && !empty($google_merchant_id)): ?>
                    <hr style="margin-top:30px;margin-bottom:20px;">
                    <h3>🛠️ Diagnostice Google Merchant Center & Corectare AI</h3>
                    <p class="description"><?php echo esc_html__("Check the validation issues reported directly by the Google Merchant Center API and use AI to fix them with a single click.", "ruxoseo"); ?></p>
                    
                    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:20px;max-width:780px;margin-top:15px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;">
                            <button type="button" id="btn-load-gmc-diagnostics" class="button button-secondary"><?php echo esc_html__("🔄 Load GMC Diagnostics", "ruxoseo"); ?></button>
                            <span id="gmc-diag-loader" style="margin-left:12px;display:none;color:#555">⏳ Se preiau datele din Merchant Center...</span>
                        </div>
                        
                        <div id="gmc-diag-container">
                            <p style="color:#646970;font-style:italic;margin:0;"><?php echo esc_html__("Click the button above to check the product status.", "ruxoseo"); ?></p>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>



                <div id="bing" class="tab-content" style="display: none;">
                    <h3>🔵 Bing Webmaster Tools & IndexNow</h3>
                    <p class="description"><?php echo esc_html__("Connect Bing Webmaster Tools for traffic statistics and enable IndexNow for instant indexing on Bing, Yandex, and Seznam.", "ruxoseo"); ?></p>

                    <hr>
                    <h3>⚡ IndexNow — Indexare Instantanee</h3>
                    <p class="description"><?php echo esc_html__("IndexNow automatically notifies search engines (Bing, Yandex, Seznam.cz, Naver) as soon as you publish or update a product or post. Without IndexNow, engines discover new content in hours or days.", "ruxoseo"); ?></p>

                    <table class="form-table">
                        <tr>
                            <th scope="row">Activare IndexNow</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_indexnow_enabled" value="1" <?php checked($indexnow_enabled, 1); ?>>
                                    <strong><?php echo esc_html__("Enable IndexNow", "ruxoseo"); ?></strong>
                                </label>
                                <p class="description">
                                    Notifică instant <strong>Bing, Yandex, Seznam.cz</strong> la fiecare publicare sau actualizare.<br>
                                    <?php echo esc_html__('No additional configuration required — the IndexNow key is generated automatically by Ruxo SEO.', 'ruxoseo'); ?>
                                </p>
                                <?php
                                $indexnow_key = get_option('ruxoseo_indexnow_key', '');
                                if (empty($indexnow_key)) {
                                    $indexnow_key = wp_generate_password(32, false);
                                    update_option('ruxoseo_indexnow_key', $indexnow_key);
                                }
                                ?>
                                <div style="margin-top:8px;padding:10px 14px;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:4px;max-width:500px;">
                                    <strong style="font-size:12px"><?php echo esc_html__("Automatically generated IndexNow key:", "ruxoseo"); ?></strong><br>
                                    <code style="font-size:11px;word-break:break-all"><?php echo esc_html($indexnow_key); ?></code>
                                    <br><span style="font-size:11px;color:#646970"><?php echo esc_html__("This is sent automatically to Bing with every notification.", "ruxoseo"); ?></span>
                                </div>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h3>📊 Bing Webmaster Tools API</h3>
                    <p class="description"><?php echo esc_html__("The Bing Webmaster Tools API Key allows displaying Bing traffic statistics in the Ruxo SEO dashboard.", "ruxoseo"); ?></p>

                    <div style="background:#f0f6fc;border:1px solid #b3d4f5;border-radius:6px;padding:16px;max-width:700px;margin-bottom:20px;">
                        <h4 style="margin:0 0 10px;color:#1d4ed8;font-size:13px"><?php echo esc_html__("📋 How to get the Bing Webmaster API Key", "ruxoseo"); ?></h4>
                        <ol style="margin:0;padding-left:18px;font-size:13px;color:#374151;line-height:2">
                            <li>Mergi la <a href="https://www.bing.com/webmasters" target="_blank"><strong>Bing Webmaster Tools</strong></a> <?php echo esc_html__("and log in", "ruxoseo"); ?></li>
                            <li><?php echo esc_html__("Add and verify the site", "ruxoseo"); ?> <strong><?php echo esc_html(home_url()); ?></strong></li>
                            <li><?php echo esc_html__("Click the user icon (top right) →", "ruxoseo"); ?> <strong>API Access</strong></li>
                            <li><?php echo esc_html__("Click", "ruxoseo"); ?> <strong>Generate API Key</strong></li>
                            <li><?php echo esc_html__("Copy the key and paste it below", "ruxoseo"); ?></li>
                        </ol>
                    </div>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_bing_api_key">Bing Webmaster API Key</label></th>
                            <td>
                                <input type="password" id="ruxoseo_bing_api_key" name="ruxoseo_bing_api_key"
                                    value="<?php echo esc_attr($bing_api_key); ?>" class="regular-text"
                                    placeholder="Paste the API Key from Bing Webmaster Tools">
                                <p class="description">
                                    Stocat criptat AES-256. Obține cheia din <a href="https://www.bing.com/webmasters/about" target="_blank">Bing Webmaster Tools → API Access</a>.
                                </p>

                                <?php if (!empty($bing_api_key)): ?>
                                <div style="margin-top:8px;padding:8px 12px;background:#d4edda;border:1px solid #c3e6cb;border-radius:4px;font-size:12px;color:#155724;max-width:500px;">
                                    <?php echo esc_html__('✅ API Key configured. Bing data appears in the dashboard.', 'ruxoseo'); ?>
                                </div>
                                <?php else: ?>
                                <div style="margin-top:8px;padding:8px 12px;background:#fff3cd;border:1px solid #ffc107;border-radius:4px;font-size:12px;color:#856404;max-width:500px;">
                                    <?php echo esc_html__('⚠️ Without an API Key, Bing statistics are not available. IndexNow works without this field too.', 'ruxoseo'); ?>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h3><?php echo esc_html__("ℹ️ The difference between IndexNow and the Bing API Key", "ruxoseo"); ?></h3>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;max-width:700px">
                        <div style="padding:14px;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:4px">
                            <strong>⚡ IndexNow</strong>
                            <ul style="margin:8px 0 0;padding-left:16px;font-size:12px;color:#374151;line-height:1.8">
                                <li>Trimite URL-uri noi spre indexare</li>
                                <li><?php echo esc_html__("Works without a Bing account", "ruxoseo"); ?></li>
                                <li><?php echo esc_html__("Free, no limits", "ruxoseo"); ?></li>
                                <li><?php echo esc_html__("Covers Bing + Yandex + Seznam", "ruxoseo"); ?></li>
                            </ul>
                        </div>
                        <div style="padding:14px;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:4px">
                            <strong>📊 Bing Webmaster API</strong>
                            <ul style="margin:8px 0 0;padding-left:16px;font-size:12px;color:#374151;line-height:1.8">
                                <li><?php echo esc_html__("Reads traffic statistics", "ruxoseo"); ?></li>
                                <li><?php echo esc_html__("Requires an account and site verification", "ruxoseo"); ?></li>
                                <li><?php echo esc_html__("Shows clicks, impressions, CTR", "ruxoseo"); ?></li>
                                <li>Doar pentru Bing</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div id="schema" class="tab-content" style="display: none;">
                    <h3><?php echo esc_html__("🛍️ Advanced Schema.org Settings (Rich Snippets)", "ruxoseo"); ?></h3>
                    <p class="description">Configurează detaliile de livrare și retur care vor apărea în rezultatele Google
                        (Rich Snippets).</p>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_schema_shipping_cost">Cost Transport Standard</label></th>
                            <td>
                                <input type="number" step="0.01" id="ruxoseo_schema_shipping_cost"
                                    name="ruxoseo_schema_shipping_cost" value="<?php echo esc_attr($schema_shipping_cost); ?>"
                                    class="regular-text">
                                <p class="description">Ex: <code>15.00</code>. Introdu <code>0</code> pentru transport gratuit.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_schema_return_days"><?php echo esc_html__("Return Period (Days)", "ruxoseo"); ?></label></th>
                            <td>
                                <input type="number" id="ruxoseo_schema_return_days" name="ruxoseo_schema_return_days"
                                    value="<?php echo esc_attr($schema_return_days); ?>" class="regular-text">
                                <p class="description">Ex: <code>14</code> sau <code>30</code> zile.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__("Return Policy", "ruxoseo"); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_schema_free_return" value="1" <?php checked($schema_free_return, 1); ?>>
                                    Retur Gratuit (Free Return)
                                </label>
                                <p class="description">Bifează dacă oferi retur gratuit. Dacă nu, se va considera că clientul
                                    plătește taxele.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_schema_handling_days"><?php echo esc_html__("Order Processing Days", "ruxoseo"); ?></label></th>
                            <td>
                                <input type="number" id="ruxoseo_schema_handling_days" name="ruxoseo_schema_handling_days"
                                    value="<?php echo esc_attr(get_option('ruxoseo_schema_handling_days', 1)); ?>" class="small-text" min="0">
                                <p class="description"><?php echo esc_html__("How many days it takes to prepare the parcel for shipping. Appears in Google results as delivery time.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_schema_transit_days"><?php echo esc_html__("Zile Transport (Curier)", "ruxoseo"); ?></label></th>
                            <td>
                                <input type="number" id="ruxoseo_schema_transit_days" name="ruxoseo_schema_transit_days"
                                    value="<?php echo esc_attr(get_option('ruxoseo_schema_transit_days', 3)); ?>" class="small-text" min="0">
                                <p class="description"><?php echo esc_html__("How many days the courier transport takes to reach the customer.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__("Schema Autor (Person)", "ruxoseo"); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_schema_author" value="1" <?php checked(get_option('ruxoseo_schema_author', '1'), '1'); ?>>
                                    <?php echo esc_html__("Add Person schema on articles (author name, bio, avatar)", "ruxoseo"); ?>
                                </label>
                                <p class="description"><?php echo esc_html__("Recommended for blogs. Strengthens E-E-A-T (authority) signals for Google.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" style="padding-top:25px;"><strong>🔗 <?php echo esc_html__("Profiluri Sociale (sameAs)", "ruxoseo"); ?></strong></th>
                            <td style="padding-top:25px;">
                                <p class="description" style="margin-bottom:10px;"><?php echo esc_html__("The full URLs of your social pages. They appear in the Organization schema and help Google associate your brand with the official accounts.", "ruxoseo"); ?></p>
                                <?php
                                $social_networks = [
                                    'facebook' => 'Facebook', 'instagram' => 'Instagram', 'twitter' => 'Twitter / X',
                                    'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'pinterest' => 'Pinterest'
                                ];
                                foreach ($social_networks as $key => $label) :
                                    ?>
                                    <p style="margin:5px 0;">
                                        <label style="display:inline-block; width:90px;"><?php echo esc_html($label); ?>:</label>
                                        <input type="url" name="ruxoseo_social_<?php echo esc_attr($key); ?>"
                                            value="<?php echo esc_attr(get_option('ruxoseo_social_' . $key, '')); ?>"
                                            class="regular-text" placeholder="<?php echo esc_attr__('Full profile URL', 'ruxoseo'); ?>">
                                    </p>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_news_publication_name">📰 <?php echo esc_html__("Publication Name (Google News)", "ruxoseo"); ?></label></th>
                            <td>
                                <input type="text" id="ruxoseo_news_publication_name" name="ruxoseo_news_publication_name"
                                    value="<?php echo esc_attr(get_option('ruxoseo_news_publication_name', get_bloginfo('name'))); ?>" class="regular-text">
                                <p class="description"><?php echo esc_html__("The publication name for the News Sitemap (/sitemap-ruxo-news.xml). Leave empty for the site name.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div id="localseo" class="tab-content" style="display: none;">
            <h3>🔗 <?php echo esc_html__('Google Business Profile', 'ruxoseo'); ?></h3>
            <p class="description"><?php echo esc_html__('Connect your Google Business Profile to import your verified business details (name, address, phone, opening hours) and keep your LocalBusiness schema in sync with Google.', 'ruxoseo'); ?></p>

            <?php
            $gbp_connected = false;
            if (class_exists('\\RuxoSEO\\API\\Google_Business_Profile')) {
                $gbp_obj = new \RuxoSEO\API\Google_Business_Profile();
                $gbp_connected = $gbp_obj->is_connected();
            }
            $gbp_saved_location = get_option('ruxoseo_gbp_location', '');
            $gbp_rating = get_option('ruxoseo_gbp_rating', '');
            $gbp_reviews = get_option('ruxoseo_gbp_review_count', '');
            ?>

            <?php if (!$gbp_connected) : ?>
                <div class="notice notice-warning inline" style="margin:10px 0;padding:10px;">
                    <p style="margin:0;">
                        <?php echo esc_html__('Not connected. First connect your Google account under', 'ruxoseo'); ?>
                        <a href="#" onclick="ruxoseoSwitchSettingsTab(event, 'google')"><?php echo esc_html__('Google Integration', 'ruxoseo'); ?></a>,
                        <?php echo esc_html__('then return here.', 'ruxoseo'); ?>
                    </p>
                </div>
            <?php else : ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Business location', 'ruxoseo'); ?></th>
                        <td>
                            <button type="button" class="button" id="ruxoseo-gbp-load"><?php echo esc_html__('Load my locations', 'ruxoseo'); ?></button>
                            <select id="ruxoseo-gbp-location-select" style="display:none;min-width:280px;margin-left:8px;"></select>
                            <button type="button" class="button button-primary" id="ruxoseo-gbp-import" style="display:none;margin-left:8px;"><?php echo esc_html__('Import details', 'ruxoseo'); ?></button>
                            <span id="ruxoseo-gbp-status" style="margin-left:8px;"></span>
                            <?php if (!empty($gbp_saved_location)) : ?>
                                <p class="description"><?php echo esc_html__('Currently linked location:', 'ruxoseo'); ?> <code><?php echo esc_html($gbp_saved_location); ?></code></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Reviews', 'ruxoseo'); ?></th>
                        <td>
                            <button type="button" class="button" id="ruxoseo-gbp-reviews"<?php echo empty($gbp_saved_location) ? ' disabled' : ''; ?>><?php echo esc_html__('Refresh review rating', 'ruxoseo'); ?></button>
                            <span id="ruxoseo-gbp-reviews-status" style="margin-left:8px;">
                                <?php if ($gbp_rating !== '' && $gbp_reviews !== '') : ?>
                                    ⭐ <?php echo esc_html(number_format_i18n((float) $gbp_rating, 1)); ?> (<?php echo esc_html((int) $gbp_reviews); ?>)
                                <?php endif; ?>
                            </span>
                            <p class="description"><?php echo esc_html__('Imports the aggregate rating shown on Google, used to enrich your schema.', 'ruxoseo'); ?></p>
                        </td>
                    </tr>
                </table>
            <?php endif; ?>

            <hr>

            <h3><?php echo esc_html__("📍 Local Business Schema", "ruxoseo"); ?></h3>
            <p class="description"><?php echo esc_html__("This data will appear as \"Store\" on the site's front page (Homepage).", "ruxoseo"); ?></p>

            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ruxoseo_local_name">Nume Afacere</label></th>
                    <td><input type="text" name="ruxoseo_local_name" value="<?php echo esc_attr($local_name); ?>"
                            class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_local_address"><?php echo esc_html__("Address (Street)", "ruxoseo"); ?></label></th>
                    <td><input type="text" name="ruxoseo_local_address" value="<?php echo esc_attr($local_address); ?>"
                            class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_local_city"><?php echo esc_html__("City", "ruxoseo"); ?></label></th>
                    <td><input type="text" name="ruxoseo_local_city" value="<?php echo esc_attr($local_city); ?>"
                            class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_local_postal_code"><?php echo esc_html__("Postal Code", "ruxoseo"); ?></label></th>
                    <td><input type="text" name="ruxoseo_local_postal_code"
                            value="<?php echo esc_attr(get_option('ruxoseo_local_postal_code', '')); ?>" class="regular-text">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_local_phone">Telefon</label></th>
                    <td><input type="text" name="ruxoseo_local_phone" value="<?php echo esc_attr($local_phone); ?>"
                            class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_local_logo">Logo URL</label></th>
                    <td>
                        <input type="text" name="ruxoseo_local_logo"
                            value="<?php echo esc_attr(get_option('ruxoseo_local_logo', '')); ?>" class="regular-text"
                            placeholder="<?php echo esc_attr__('Full URL to your logo image', 'ruxoseo'); ?>">
                        <p class="description"><?php echo esc_html__("Leave empty to use the Site Icon.", "ruxoseo"); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_local_opening_hours">Program (Opening Hours)</label></th>
                    <td><input type="text" name="ruxoseo_local_opening_hours"
                            value="<?php echo esc_attr($local_opening_hours); ?>" class="regular-text"
                            placeholder="Mo-Fr 09:00-17:00"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_local_price_range"><?php echo esc_html__("Price Range", "ruxoseo"); ?></label></th>
                    <td><input type="text" name="ruxoseo_local_price_range"
                            value="<?php echo esc_attr($local_price_range); ?>" class="regular-text" placeholder="$$"></td>
                </tr>
            </table>

            <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #c3c4c7; max-width: 800px;">
                <h3 style="margin-top: 0; font-size: 15px; font-weight: 600; color: #1d2327; display: flex; align-items: center; gap: 6px;">
                    <span class="dashicons dashicons-location" style="color: #2271b1;"></span>
                    🏢 Locații Multiple (Local SEO)
                </h3>
                <p class="description" style="margin-bottom: 15px;">
                    Gestionează locațiile tale fizice multiple (francize, magazine sau sedii suplimentare) cu scheme structured data dedicate.
                </p>
                <div style="display: flex; gap: 10px;">
                    <a href="<?php echo esc_url(admin_url('edit.php?post_type=ruxo_location')); ?>" class="button button-primary" style="display: inline-flex; align-items: center; gap: 5px;">
                        <span class="dashicons dashicons-edit" style="font-size: 16px; width: 16px; height: 16px; margin: 0; line-height: 1;"></span>
                        <?php esc_html_e('View/Edit All Locations', 'ruxoseo'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('post-new.php?post_type=ruxo_location')); ?>" class="button button-secondary" style="display: inline-flex; align-items: center; gap: 5px;">
                        <span class="dashicons dashicons-plus" style="font-size: 16px; width: 16px; height: 16px; margin: 0; line-height: 1;"></span>
                        <?php esc_html_e('Add New Location', 'ruxoseo'); ?>
                    </a>
                </div>
            </div>
                </div>

                <div id="tracking" class="tab-content" style="display: none;">
            <h3>📈 Google Analytics 4 (GA4)</h3>
            <p class="description"><?php echo esc_html__("Direct implementation without Google Tag Manager.", "ruxoseo"); ?> </p>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ruxoseo_ga_measurement_id">Measurement ID (G-XXXXXXXXXX)</label></th>
                    <td>
                        <input type="text" id="ruxoseo_ga_measurement_id" name="ruxoseo_ga_measurement_id"
                            value="<?php echo esc_attr(get_option('ruxoseo_ga_measurement_id', get_option('ruxoseo_ga4_id', ''))); ?>" class="regular-text"
                            placeholder="G-A1B2C3D4E5">
                        <p class="description">Găsești acest ID în GA4 > Admin > Data Streams.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_ga4_property_id">GA4 Property ID (Numeric)</label></th>
                    <td>
                        <input type="text" id="ruxoseo_ga4_property_id" name="ruxoseo_ga4_property_id"
                            value="<?php echo esc_attr(get_option('ruxoseo_ga4_property_id', '')); ?>" class="regular-text"
                            placeholder="Ex: 123456789">
                        <p class="description"><?php echo esc_html__("The numeric ID of your Google Analytics 4 property (required for retrieving data in the local GA4 dashboard).", "ruxoseo"); ?></p>
                    </td>
                </tr>
            </table>

            <hr>

            <h3>🏷️ Google Tag Manager (GTM)</h3>
            <p class="description"><?php echo esc_html__("Automatic implementation of GTM tracking codes (head &amp; body).", "ruxoseo"); ?></p>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ruxoseo_gtm_id">GTM Container ID (GTM-XXXXXX)</label></th>
                    <td>
                        <input type="text" id="ruxoseo_gtm_id" name="ruxoseo_gtm_id"
                            value="<?php echo esc_attr($gtm_id); ?>" class="regular-text"
                            placeholder="GTM-XXXXXX">
                        <p class="description">Găsești acest ID în Google Tag Manager > Workspace.</p>
                    </td>
                </tr>
            </table>

            <hr>

            <h3>🛒 WooCommerce DataLayer</h3>
            <p class="description"><?php echo esc_html__("Enables sending eCommerce events to window.dataLayer (for GTM).", "ruxoseo"); ?></p>
            <table class="form-table">
                <tr>
                    <th scope="row">WooCommerce DataLayer</th>
                    <td>
                        <input type="hidden" name="ruxoseo_datalayer_enabled" value="0">
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                            <input type="checkbox" name="ruxoseo_datalayer_enabled" value="1" <?php checked($datalayer_enabled, 1); ?>>
                            <?php echo esc_html__('Enable DataLayer for WooCommerce', 'ruxoseo'); ?>
                        </label>
                        <p class="description">Trimite automat evenimente precum <code>view_item</code>, <code>add_to_cart</code>, <code>purchase</code> <?php echo esc_html__("in GTM.", "ruxoseo"); ?></p>
                    </td>
                </tr>
            </table>

            <hr>

            <h3>📘 Facebook Pixel (Meta)</h3>
            <p class="description"><?php echo esc_html__("Automatic events implementation (PageView, ViewContent, AddToCart, Purchase).", "ruxoseo"); ?></p>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ruxoseo_facebook_pixel_id">Pixel ID</label></th>
                    <td>
                        <input type="text" id="ruxoseo_facebook_pixel_id" name="ruxoseo_facebook_pixel_id"
                            value="<?php echo esc_attr(get_option('ruxoseo_facebook_pixel_id', '')); ?>" class="regular-text"
                            placeholder="123456789012345">
                        <p class="description">ID-ul Pixelului din Facebook Business Manager.</p>
                    </td>
                </tr>
            </table>

            <hr>

            <h3>🎯 Google Ads Conversion Tracking</h3>
            <p class="description"><?php echo esc_html__("Configure Ads conversion tracking.", "ruxoseo"); ?></p>

            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ruxoseo_google_ads_id">Conversion ID (AW-XXXX)</label></th>
                    <td>
                        <input type="text" id="ruxoseo_google_ads_id" name="ruxoseo_google_ads_id"
                            value="<?php echo esc_attr(get_option('ruxoseo_google_ads_id', '')); ?>" class="regular-text"
                            placeholder="AW-123456789">
                        <p class="description">ID-ul contului Google Ads.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_google_ads_label">Conversion Label</label></th>
                    <td>
                        <input type="text" id="ruxoseo_google_ads_label" name="ruxoseo_google_ads_label"
                            value="<?php echo esc_attr(get_option('ruxoseo_google_ads_label', '')); ?>" class="regular-text"
                            placeholder="AbC_D1eF2G">
                        <p class="description">Eticheta pentru "Purchase".</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Enhanced Conversions</th>
                    <td>
                        <input type="hidden" name="ruxoseo_google_ads_enhanced" value="0">
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                            <input type="checkbox" name="ruxoseo_google_ads_enhanced" value="1" <?php checked(get_option('ruxoseo_google_ads_enhanced', false), 1); ?>>
                            <?php echo esc_html__('Enable Enhanced Conversions', 'ruxoseo'); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Global Configuration", "ruxoseo"); ?></th>
                    <td>
                        <input type="hidden" name="ruxoseo_google_ads_global" value="0">
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                            <input type="checkbox" name="ruxoseo_google_ads_global" value="1" <?php checked(get_option('ruxoseo_google_ads_global', true), 1); ?>>
                            Injectează Global Site Tag (gtag.js)
                        </label>
                        <p class="description">Dacă folosești și GA4 și Ads prin acest plugin, lasă bifat. Scriptul va fi
                            încărcat o singură dată inteligent.</p>
                    </td>
                </tr>
            </table>

            <hr>

            <h3><?php echo esc_html__("🎯 Lead Tracking (Conversion Pages)", "ruxoseo"); ?></h3>
            <p class="description"><?php echo esc_html__("Configure a custom \"Lead/Thank You\" page (for example, a completed contact form). When visitors reach this page, a Lead event will be triggered in Google Ads and Facebook Pixel.", "ruxoseo"); ?></p>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ruxoseo_lead_page_id">Alege pagina de Lead</label></th>
                    <td>
                        <?php
                        $lead_page_id = get_option('ruxoseo_lead_page_id', 0);
                        echo wp_kses(wp_dropdown_pages([
                            'name' => 'ruxoseo_lead_page_id',
                            'id' => 'ruxoseo_lead_page_id',
                            'selected' => $lead_page_id,
                            'show_option_none' => esc_html__('— No page lead tracking —', 'ruxoseo'),
                            'option_none_value' => '0',
                            'echo' => false,
                        ]), [
                            'select' => ['name' => [], 'id' => [], 'class' => [], 'multiple' => []],
                            'option' => ['value' => [], 'selected' => [], 'class' => []],
                            'optgroup' => ['label' => []],
                        ]);
                        ?>
                        <p class="description"><?php echo esc_html__("Select the WordPress page users are redirected to after submitting a form/lead.", "ruxoseo"); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ruxoseo_google_ads_lead_label">Google Ads Lead Label</label></th>
                    <td>
                        <input type="text" id="ruxoseo_google_ads_lead_label" name="ruxoseo_google_ads_lead_label"
                            value="<?php echo esc_attr(get_option('ruxoseo_google_ads_lead_label', '')); ?>" class="regular-text"
                            placeholder="Ex: XyZ_LeadLabel">
                        <p class="description"><?php echo esc_html__("The specific Google Ads conversion label for \"Lead\" (optional, if you want to send it separately from the global label).", "ruxoseo"); ?></p>
                    </td>
                </tr>
            </table>
                </div>

                <div id="indexing" class="tab-content" style="display: none;">
                    <h3>🗂️ <?php echo esc_html__('Titles &amp; Indexing', 'ruxoseo'); ?></h3>
                    <p class="description"><?php echo esc_html__('Control which archive types search engines are allowed to index. Adding a noindex to thin or duplicate archives (empty tags, author pages, date archives) helps focus your crawl budget on real content.', 'ruxoseo'); ?></p>

                    <hr>
                    <h3>🚫 <?php echo esc_html__('Archive Indexing (noindex)', 'ruxoseo'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php echo esc_html__('Author archives', 'ruxoseo'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_noindex_author" value="1" <?php checked(get_option('ruxoseo_noindex_author', '1'), '1'); ?>>
                                    <?php echo esc_html__('Add noindex to author archive pages', 'ruxoseo'); ?>
                                </label>
                                <p class="description"><?php echo esc_html__('Recommended for single-author sites, where author archives duplicate the blog listing.', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Date archives', 'ruxoseo'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_noindex_date" value="1" <?php checked(get_option('ruxoseo_noindex_date', '1'), '1'); ?>>
                                    <?php echo esc_html__('Add noindex to date-based archive pages', 'ruxoseo'); ?>
                                </label>
                                <p class="description"><?php echo esc_html__('Date archives (e.g. /2026/08/) are almost always thin/duplicate content.', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Empty tag/term archives', 'ruxoseo'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_noindex_empty_tax" value="1" <?php checked(get_option('ruxoseo_noindex_empty_tax', '1'), '1'); ?>>
                                    <?php echo esc_html__('Add noindex to tag/category/term archives that have no posts', 'ruxoseo'); ?>
                                </label>
                                <p class="description"><?php echo esc_html__('Prevents empty term pages from being indexed as thin content.', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Paginated pages (page 2+)', 'ruxoseo'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_noindex_paged" value="1" <?php checked(get_option('ruxoseo_noindex_paged', '0'), '1'); ?>>
                                    <?php echo esc_html__('Add noindex to paginated archive pages (/page/2/, /page/3/ ...)', 'ruxoseo'); ?>
                                </label>
                                <p class="description"><?php echo esc_html__('Optional. Some sites prefer to keep these indexed; leave off if unsure.', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Search results', 'ruxoseo'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_noindex_search" value="1" <?php checked(get_option('ruxoseo_noindex_search', '1'), '1'); ?>>
                                    <?php echo esc_html__('Add noindex to internal search result pages', 'ruxoseo'); ?>
                                </label>
                                <p class="description"><?php echo esc_html__('Strongly recommended — search result pages are duplicate content.', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h3>🧭 <?php echo esc_html__('Breadcrumbs', 'ruxoseo'); ?></h3>
                    <p class="description"><?php echo esc_html__('Display an SEO-friendly breadcrumb trail on your site. Use the shortcode [ruxoseo_breadcrumbs] in a template, or enable auto-display on WooCommerce product pages.', 'ruxoseo'); ?></p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php echo esc_html__('Auto-display on products', 'ruxoseo'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ruxoseo_breadcrumbs_auto_product" value="1" <?php checked(get_option('ruxoseo_breadcrumbs_auto_product', '0'), '1'); ?>>
                                    <?php echo esc_html__('Automatically show breadcrumbs above the title on single product pages', 'ruxoseo'); ?>
                                </label>
                                <p class="description"><?php echo esc_html__('Requires WooCommerce. Uses the WooCommerce category hierarchy (Home › Category › Product).', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_breadcrumbs_home_label"><?php echo esc_html__('Home label', 'ruxoseo'); ?></label></th>
                            <td>
                                <input type="text" id="ruxoseo_breadcrumbs_home_label" name="ruxoseo_breadcrumbs_home_label"
                                    value="<?php echo esc_attr(get_option('ruxoseo_breadcrumbs_home_label', esc_html__('Home', 'ruxoseo'))); ?>" class="regular-text">
                                <p class="description"><?php echo esc_html__('Text shown for the first (home) breadcrumb link.', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_breadcrumbs_separator"><?php echo esc_html__('Separator', 'ruxoseo'); ?></label></th>
                            <td>
                                <input type="text" id="ruxoseo_breadcrumbs_separator" name="ruxoseo_breadcrumbs_separator"
                                    value="<?php echo esc_attr(get_option('ruxoseo_breadcrumbs_separator', '›')); ?>" class="small-text">
                                <p class="description"><?php echo esc_html__('Character shown between breadcrumb items (e.g. › or / or »).', 'ruxoseo'); ?></p>
                            </td>
                        </tr>
                    </table>
                    <p class="description">
                        <strong><?php echo esc_html__('Shortcode:', 'ruxoseo'); ?></strong> <code>[ruxoseo_breadcrumbs]</code> &nbsp;|&nbsp;
                        <strong><?php echo esc_html__('PHP:', 'ruxoseo'); ?></strong> <code>&lt;?php echo do_shortcode('[ruxoseo_breadcrumbs]'); ?&gt;</code>
                    </p>
                </div>

                <div id="geo" class="tab-content" style="display: none;">
                    <h3>🤖 GEO — Generative Engine Optimization</h3>
                    <p class="description"><?php echo esc_html__("Configure how you present yourself to AI engines (ChatGPT, Perplexity, Google AI Overviews, Bing Copilot). This data is published at", "ruxoseo"); ?> <code>/ai-context.txt</code> and <code>/brand.json</code>.</p>

                    <hr>
                    <h3>🪪 Identitate Brand</h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_ai_brand_name">Nume Official Brand</label></th>
                            <td>
                                <input type="text" id="ruxoseo_ai_brand_name" name="ruxoseo_ai_brand_name"
                                    value="<?php echo esc_attr(get_option('ruxoseo_ai_brand_name', get_bloginfo('name'))); ?>" class="regular-text">
                                <p class="description"><?php echo esc_html__("Leave empty to use the WordPress site name.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_ai_brand_description">Descriere Brand pentru AI</label></th>
                            <td>
                                <textarea name="ruxoseo_ai_brand_description" id="ruxoseo_ai_brand_description" rows="3" class="large-text"
                                    placeholder="Ex: Magazin online specializat în momeli și accesorii pentru pescuit la crap, cu livrare în toată România."><?php echo esc_textarea(get_option('ruxoseo_ai_brand_description', '')); ?></textarea>
                                <p class="description"><?php echo esc_html__("A clear description the AI will use when mentioning your brand.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_ai_brand_keywords">Cuvinte Cheie Brand</label></th>
                            <td>
                                <input type="text" id="ruxoseo_ai_brand_keywords" name="ruxoseo_ai_brand_keywords"
                                    value="<?php echo esc_attr(get_option('ruxoseo_ai_brand_keywords', '')); ?>" class="large-text"
                                    placeholder="momeli crap, wafters, boilies, accesorii pescuit">
                                <p class="description"><?php echo esc_html__("Comma-separated keywords. The AI associates them with your brand.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="ruxoseo_ai_brand_tone"><?php echo esc_html__("Communication Tone and Style", "ruxoseo"); ?></label></th>
                            <td>
                                <textarea name="ruxoseo_ai_brand_tone" id="ruxoseo_ai_brand_tone" rows="2" class="large-text"
                                    placeholder="Ex: Profesional și prietenos, orientat spre pescari pasionați. Evităm limbajul tehnic excesiv."><?php echo esc_textarea(get_option('ruxoseo_ai_brand_tone', '')); ?></textarea>
                                <p class="description"><?php echo esc_html__("Describe the communication tone so the AI represents you correctly.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h3><?php echo esc_html__("✅ What You Can Say About Us", "ruxoseo"); ?></h3>
                    <p class="description"><?php echo esc_html__("Correct statements the AI can make about your brand.", "ruxoseo"); ?> <strong><?php echo esc_html__("One statement per line.", "ruxoseo"); ?></strong></p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_ai_brand_claims"><?php echo esc_html__("Correct Statements", "ruxoseo"); ?></label></th>
                            <td>
                                <textarea name="ruxoseo_ai_brand_claims" id="ruxoseo_ai_brand_claims" rows="6" class="large-text"
                                    placeholder="Vindem momeli de pescuit de calitate superioară&#10;Livrăm în toată România în 24-48h&#10;Oferim consultanță gratuită pentru pescarii începători&#10;Toate produsele sunt testate în condiții reale de pescuit"><?php echo esc_textarea(get_option('ruxoseo_ai_brand_claims', '')); ?></textarea>
                                <p class="description"><?php echo esc_html__("One statement per line. These will appear in", "ruxoseo"); ?> <code>/ai-context.txt</code> ca fapte verificate.</p>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h3>❌ Ce NU Suntem</h3>
                    <p class="description"><?php echo esc_html__("Corrections for common confusions. Helps the AI avoid describing you incorrectly.", "ruxoseo"); ?> <strong><?php echo esc_html__("One correction per line.", "ruxoseo"); ?></strong></p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_ai_brand_not"><?php echo esc_html__("Important Corrections", "ruxoseo"); ?></label></th>
                            <td>
                                <textarea name="ruxoseo_ai_brand_not" id="ruxoseo_ai_brand_not" rows="4" class="large-text"
                                    placeholder="Nu suntem producătorul produselor, suntem distribuitor&#10;Nu oferim servicii de pescuit sau ghidaj&#10;Nu livrăm în afara României"><?php echo esc_textarea(get_option('ruxoseo_ai_brand_not', '')); ?></textarea>
                                <p class="description"><?php echo esc_html__("One correction per line. Essential for preventing incorrect information in AI responses.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h3>📄 llms-full.txt — Configurare</h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="ruxoseo_llms_full_product_limit"><?php echo esc_html__("Number of Products in llms-full.txt", "ruxoseo"); ?></label></th>
                            <td>
                                <input type="number" id="ruxoseo_llms_full_product_limit" name="ruxoseo_llms_full_product_limit"
                                    value="<?php echo esc_attr(get_option('ruxoseo_llms_full_product_limit', 50)); ?>"
                                    min="10" max="500" class="small-text">
                                <p class="description"><?php echo esc_html__("How many products (the most popular) to include in the llms-full.txt file. Recommended: 50-100. More = a file harder for the AI to process.", "ruxoseo"); ?></p>
                            </td>
                        </tr>
                    </table>

                    <hr>
                    <h3><?php echo esc_html__("🔗 Generated AI Files", "ruxoseo"); ?></h3>
                    <div style="background:#f6f7f7;border:1px solid #c3c4c7;border-radius:4px;padding:16px;max-width:700px;">
                        <?php
                        $geo_files = [
                            home_url('/llms.txt')       => 'Index rapid — URL-uri, categorii, produse populare',
                            home_url('/llms-full.txt')  => 'Context complet cu descrieri și specificații produse',
                            home_url('/ai-context.txt') => 'Brand context — identitate, afirmații corecte, ton',
                            home_url('/brand.json')     => 'Schema JSON structurat pentru crawlere avansate',
                        ];
                        foreach ($geo_files as $url => $desc):
                        ?>
                        <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px;padding-bottom:10px;border-bottom:1px solid #dcdcde;">
                            <code style="flex:0 0 auto"><?php echo esc_html(wp_parse_url($url, PHP_URL_PATH)); ?></code>
                            <span style="color:#646970;font-size:12px;flex:1"><?php echo esc_html($desc); ?></span>
                            <a href="<?php echo esc_url($url); ?>" target="_blank" class="button button-small"><?php echo esc_html__("View", "ruxoseo"); ?></a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="pagespeed" class="tab-content" style="display: none;">
                    <h3>⚡ Monitorizare PageSpeed & Core Web Vitals</h3>
                    <p class="description"><?php echo esc_html__("The evolution of site performance on mobile and desktop for key pages. Data is collected automatically once a week.", "ruxoseo"); ?></p>
                    
                    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:20px;max-width:800px;margin-top:15px;margin-bottom:20px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
                            <button type="button" id="btn-run-pagespeed-audit" class="button button-primary"><?php echo esc_html__("🚀 Run New Audit Now", "ruxoseo"); ?></button>
                            <span id="pagespeed-audit-loader" style="margin-left:12px;display:none;color:#555"><?php echo esc_html__("⏳ Running the speed audit on Google PageSpeed Insights (may take up to 1-2 minutes)...", "ruxoseo"); ?></span>
                        </div>

                        <?php
                        $pagespeed_log = get_option('ruxoseo_pagespeed_log', []);
                        if (empty($pagespeed_log) || !is_array($pagespeed_log)):
                        ?>
                            <div id="pagespeed-history-container">
                                <p style="color:#646970;font-style:italic;margin:0;"><?php echo esc_html__("No audit data found. Click the button above to run your first audit.", "ruxoseo"); ?></p>
                            </div>
                        <?php else: ?>
                            <div id="pagespeed-history-container">
                                <?php foreach ($pagespeed_log as $idx => $audit): ?>
                                    <div style="margin-bottom:25px;border-bottom:1px solid #dcdcde;padding-bottom:15px;">
                                        <h4 style="margin:0 0 10px;color:#1d2327;">
                                            📅 Audit din data: <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $audit['timestamp'])); ?>
                                        </h4>
                                        <table class="widefat fixed striped" style="width:100%;">
                                            <thead>
                                                <tr>
                                                    <th style="width:50%;"><?php echo esc_html__("Analyzed page", "ruxoseo"); ?></th>
                                                    <th style="width:25%;text-align:center;"><?php echo esc_html__("Mobile Speed", "ruxoseo"); ?></th>
                                                    <th style="width:25%;text-align:center;"><?php echo esc_html__("Desktop Speed", "ruxoseo"); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($audit['results'] as $res): 
                                                    $m_score = $res['mobile'];
                                                    $d_score = $res['desktop'];
                                                    
                                                    $m_color = $m_score >= 90 ? '#00a32a' : ($m_score >= 50 ? '#dba617' : '#d63638');
                                                    $d_color = $d_score >= 90 ? '#00a32a' : ($d_score >= 50 ? '#dba617' : '#d63638');
                                                ?>
                                                    <tr>
                                                        <td>
                                                            <a href="<?php echo esc_url($res['url']); ?>" target="_blank" style="word-break:break-all;"><?php echo esc_html($res['url']); ?></a>
                                                        </td>
                                                        <td style="text-align:center;font-weight:bold;color:<?php echo esc_attr($m_color); ?>;font-size:15px;">
                                                            <?php echo $m_score !== null ? esc_html($m_score) : '— (Eroare API)*'; ?>
                                                        </td>
                                                        <td style="text-align:center;font-weight:bold;color:<?php echo esc_attr($d_color); ?>;font-size:15px;">
                                                            <?php echo $d_score !== null ? esc_html($d_score) : '— (Eroare API)*'; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div style="margin-top:15px;padding:12px;background:#fef3c7;border-left:3px solid #d97706;border-radius:3px;font-size:12px;color:#78350f;max-width:800px;line-height:1.5;">
                                ⚠️ <strong>*De ce apare „— (Eroare API)”?</strong><br>
                                <?php echo esc_html__('The Google PageSpeed Insights service analyzes the site from Google\'s servers. Therefore:', 'ruxoseo'); ?>
                                <ul style="margin:4px 0 0;padding-left:15px;list-style-type:disc;">
                                    <li><?php echo esc_html__("If your site is on a local/private development environment", "ruxoseo"); ?> <code>(127&#46;0&#46;0&#46;1)</code><?php echo esc_html__(", Google cannot visit it externally and the score cannot be retrieved.", "ruxoseo"); ?></li>
                                    <li><?php echo esc_html__("If you use a firewall, Cloudflare, or a security module that blocks bots or access from other countries, the Google request will be blocked.", "ruxoseo"); ?></li>
                                    <li><?php echo esc_html__("You can view the exact error returned by the Google API by accessing the section", "ruxoseo"); ?> <strong>Debug & Logs</strong> din tab-ul <em>Debug & Logs</em> al paginii **About RuxoSEO**.</li>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="features" class="tab-content" style="display: none;">
            <table class="form-table">
                <tr>
                    <th scope="row">Image Sitemap</th>
                    <td>
                        <label>
                            <input type="checkbox" name="ruxoseo_image_sitemap_enabled" value="1" <?php checked($image_sitemap_enabled, 1); ?>>
                            <?php echo esc_html__('Enable Image Sitemap', 'ruxoseo'); ?>
                        </label>
                        <p class="description">
                            Sitemap XML pentru imagini:
                            <a href="<?php echo esc_url($this->image_sitemap->get_sitemap_url()); ?>" target="_blank">
                                <?php echo esc_html($this->image_sitemap->get_sitemap_url()); ?>
                            </a>
                        </p>
                        <?php
                        if ($stats['exists']) {
                            /* translators: 1: number of products, 2: number of images, 3: date */
                            echo wp_kses_post("<p>" . sprintf(__('Generated: %1$d products, %2$d images. (Last update: %3$s)', 'ruxoseo'), $stats['product_count'], $stats['image_count'], $stats['last_generated']) . "</p>");
                        }
                        ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Video Sitemap</th>
                    <td>
                        <label>
                            <input type="checkbox" name="ruxoseo_video_sitemap_enabled" value="1" <?php checked($video_sitemap_enabled, 1); ?>>
                            <?php echo esc_html__('Enable Video Sitemap', 'ruxoseo'); ?>
                        </label>
                        <p class="description">
                            Sitemap XML pentru videoclipuri:
                            <a href="<?php echo esc_url($this->video_sitemap->get_sitemap_url()); ?>" target="_blank">
                                <?php echo esc_html($this->video_sitemap->get_sitemap_url()); ?>
                            </a>
                        </p>
                        <?php
                        if ($video_stats['exists']) {
                            /* translators: 1: number of items with videos, 2: last updated date */
                            echo wp_kses_post("<p>" . sprintf(__('Generated: %1$d items with videos. (Last updated: %2$s)', 'ruxoseo'), $video_stats['post_count'], $video_stats['last_generated']) . "</p>");
                        }
                        ?>
                    </td>
                </tr>
            </table>

            <h3>Status Componente</h3>
            <table class="widefat fixed" style="max-width: 800px;">
                <thead>
                    <tr>
                        <th><?php echo esc_html__("Component", "ruxoseo"); ?></th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Meta Box (AI Generator)</td>
                        <td><span style="color: green;">✅ Activ</span></td>
                    </tr>
                    <tr>
                        <td>Google Search Console API</td>
                        <td><?php echo $google_authenticated ? '<span style="color: green;">✅ ' . esc_html__('Active', 'ruxoseo') . '</span>' : '<span style="color: orange;">⚠ ' . esc_html__('Connection required', 'ruxoseo') . '</span>'; ?>
                        </td>
                    </tr>
                    <tr>
                        <td>Image Sitemap</td>
                        <td><?php echo $image_sitemap_enabled ? '<span style="color: green;">✅ ' . esc_html__('Active', 'ruxoseo') . '</span>' : '<span style="color: gray;">○ ' . esc_html__('Disabled', 'ruxoseo') . '</span>'; ?>
                        </td>
                    </tr>
                    <tr>
                        <td>Video Sitemap</td>
                        <td><?php echo $video_sitemap_enabled ? '<span style="color: green;">✅ ' . esc_html__('Active', 'ruxoseo') . '</span>' : '<span style="color: gray;">○ ' . esc_html__('Disabled', 'ruxoseo') . '</span>'; ?>
                        </td>
                    </tr>
                    <tr>
                        <td>XML Sitemap (Principal)</td>
                        <td>
                            <span style="color: green;">✅ Activ</span>
                            <a href="<?php echo esc_url(home_url('/sitemap-ruxo.xml')); ?>" target="_blank"
                                style="margin-left: 10px;">(View)</a>
                        </td>
                    </tr>
                    <tr>
                        <td>Robots.txt Virtual</td>
                        <td>
                            <span style="color: green;">✅ Activ</span>
                            <a href="<?php echo esc_url(home_url('/robots.txt')); ?>" target="_blank"
                                style="margin-left: 10px;">(View)</a>
                        </td>
                    </tr>

                    <tr>
                        <td>IndexNow API</td>
                        <td><?php echo $indexnow_enabled ? '<span style="color: green;">✅ ' . esc_html__('Active', 'ruxoseo') . '</span>' : '<span style="color: gray;">○ ' . esc_html__('Disabled', 'ruxoseo') . '</span>'; ?>
                        </td>
                    </tr>
                    <tr>
                        <td>OpenAI Generator</td>
                        <td><?php echo !empty($api_key) ? '<span style="color: green;">✅ ' . esc_html__('Configured', 'ruxoseo') . '</span>' : '<span style="color: red;">❌ ' . esc_html__('Missing API Key', 'ruxoseo') . '</span>'; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
                </div>

                <div id="redirects" class="tab-content" style="display: none;">
                    <h3><?php echo esc_html__("🔄 Advanced Redirect Manager", "ruxoseo"); ?></h3>
                    <p class="description"><?php echo esc_html__("Manage 301, 302, and 307 redirect rules to avoid 404 errors and preserve the SEO value of old links.", "ruxoseo"); ?></p>
                    
                    <div style="background:#fff; border:1px solid #c3c4c7; border-radius:6px; padding:20px; margin-bottom:20px; max-width:800px;">
                        <h4 style="margin-top:0; font-size:14px;"><?php echo esc_html__("Add a New Redirect", "ruxoseo"); ?></h4>
                        <div style="display:flex; flex-wrap:wrap; gap:16px; align-items:flex-end;">
                            <div style="flex:2; min-width:200px;">
                                <label for="mseo_redir_from" style="display:block; margin-bottom:6px; font-weight:600; font-size:12px;"><?php echo esc_html__("Source Path (from, e.g.: /old-product)", "ruxoseo"); ?></label>
                                <input type="text" id="mseo_redir_from" placeholder="/produs-vechi" style="width:100%; height:30px;" />
                            </div>
                            <div style="flex:2; min-width:200px;">
                                <label for="mseo_redir_to" style="display:block; margin-bottom:6px; font-weight:600; font-size:12px;"><?php echo esc_html__("Destination Path or URL (to, e.g.: /new-product)", "ruxoseo"); ?></label>
                                <input type="text" id="mseo_redir_to" placeholder="/produs-nou" style="width:100%; height:30px;" />
                            </div>
                            <div style="flex:1; min-width:120px;">
                                <label for="mseo_redir_status" style="display:block; margin-bottom:6px; font-weight:600; font-size:12px;"><?php echo esc_html__("Redirect Type", "ruxoseo"); ?></label>
                                <select id="mseo_redir_status" style="width:100%; height:30px;">
                                    <option value="301">301 Permanent</option>
                                    <option value="302">302 Temporar</option>
                                    <option value="307">307 Temporar</option>
                                    <option value="308">308 Permanent</option>
                                </select>
                            </div>
                            <div>
                                <button type="button" id="mseo_add_redir_btn" class="button button-primary" style="height:30px; line-height:28px;"><?php echo esc_html__("Add Rule", "ruxoseo"); ?></button>
                            </div>
                        </div>
                        <span id="mseo_redir_add_status" style="display:inline-block; margin-top:10px; font-size:12px; font-weight:600;"></span>
                    </div>

                    <div style="background:#fff; border:1px solid #c3c4c7; border-radius:6px; padding:20px; max-width:800px;">
                        <h4 style="margin-top:0; font-size:14px; margin-bottom:15px;"><?php echo esc_html__("Active Redirect Rules", "ruxoseo"); ?></h4>
                        <div id="mseo_redirects_table_container">
                            <p><?php echo esc_html__("⏳ Loading the redirects...", "ruxoseo"); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Webhooks Tab Content -->
                <div id="webhooks" class="tab-content" style="display: none;">
                    <h3><?php echo esc_html__("🔌 Outgoing Webhooks (Zapier / Make / Integrations)", "ruxoseo"); ?></h3>
                    <p class="description"><?php echo esc_html__("Sends automatic notifications to other systems or automation platforms on certain SEO events.", "ruxoseo"); ?></p>
                    
                    <table class="form-table" style="max-width: 800px;">
                        <tr>
                            <th scope="row"><label for="ruxoseo_webhook_url">URL Webhook</label></th>
                            <td>
                                <input type="url" name="ruxoseo_webhook_url" id="ruxoseo_webhook_url" class="regular-text" style="width: 100%; max-width: 450px;" value="<?php echo esc_url($webhook_url); ?>" placeholder="<?php echo esc_attr__('Webhook endpoint URL', 'ruxoseo'); ?>">
                                <p class="description">URL-ul unde se vor trimite cererile HTTP POST (JSON format).</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Evenimente Trigerate</th>
                            <td>
                                <fieldset>
                                    <label style="display:block; margin-bottom:8px;">
                                        <input type="checkbox" name="ruxoseo_webhook_triggers[]" value="ai_generation_completed" <?php checked(in_array('ai_generation_completed', $webhook_triggers, true), true); ?>>
                                        ✨ Generare AI finalizată (ai_generation_completed)
                                    </label>
                                    <label style="display:block; margin-bottom:8px;">
                                        <input type="checkbox" name="ruxoseo_webhook_triggers[]" value="redirect_created" <?php checked(in_array('redirect_created', $webhook_triggers, true), true); ?>>
                                        🔄 Redirecționare creată manual (redirect_created)
                                    </label>
                                    <label style="display:block; margin-bottom:8px;">
                                        <input type="checkbox" name="ruxoseo_webhook_triggers[]" value="404_error_logged" <?php checked(in_array('404_error_logged', $webhook_triggers, true), true); ?>>
                                        ❌ Eroare 404 detectată și înregistrată (404_error_logged)
                                    </label>
                                    <p class="description"><?php echo esc_html__("Select the actions that will trigger an automatic webhook.", "ruxoseo"); ?></p>
                                </fieldset>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button(esc_html__('💾 Save Settings', 'ruxoseo')); ?>
            </form>

            <!-- Backup & Import Tab Content -->
            <div id="backup" class="tab-content" style="display: none; background:#fff; border:1px solid #c3c4c7; border-radius:6px; padding:20px 24px; max-width:800px; margin-top:20px;">
                <h3><?php echo esc_html__("📥 Export Ruxo SEO Settings", "ruxoseo"); ?></h3>
                <p class="description"><?php echo esc_html__("Download the Ruxo SEO settings to a JSON file for backup or migration.", "ruxoseo"); ?> <strong><?php echo esc_html__("Note: For security reasons, API keys and sensitive credentials are not exported.", "ruxoseo"); ?></strong></p>
                <form method="post" action="" style="margin-bottom:0;">
                    <?php wp_nonce_field('ruxoseo_export_settings_nonce', 'ruxoseo_export_nonce'); ?>
                    <input type="hidden" name="ruxoseo_export_settings_action" value="1">
                    <?php submit_button(esc_html__('📥 Download JSON Backup', 'ruxoseo'), 'secondary', 'submit_export', false); ?>
                </form>

                <hr style="margin:25px 0; border:0; border-top:1px solid #dcdcde;">

                <h3><?php echo esc_html__("📤 Import Ruxo SEO Settings", "ruxoseo"); ?></h3>
                <p class="description"><?php echo esc_html__("Upload a previously created JSON backup file to restore the settings.", "ruxoseo"); ?> <strong><?php echo esc_html__("Note: After import, you will need to manually re-enter the API keys and login credentials.", "ruxoseo"); ?></strong></p>
                <form method="post" action="" enctype="multipart/form-data" style="margin-bottom:0;">
                    <?php wp_nonce_field('ruxoseo_import_settings_nonce', 'ruxoseo_import_nonce'); ?>
                    <input type="hidden" name="ruxoseo_import_settings_action" value="1">
                    <input type="file" name="ruxoseo_import_file" accept=".json" required style="margin-bottom: 15px;"><br>
                    <?php submit_button(esc_html__('📤 Import JSON File', 'ruxoseo'), 'primary', 'submit_import', false); ?>
                </form>
                    <input type="hidden" name="ruxoseo_import_settings_action" value="1">
                    <input type="file" name="ruxoseo_import_file" accept=".json" required style="margin-bottom: 15px;"><br>
                    <?php submit_button(esc_html__('📤 Import JSON File', 'ruxoseo'), 'primary', 'submit_import', false); ?>
                </form>
            </div>

        <!-- Reset Rate Limits -->
        <div style="margin-top:24px;padding:20px 24px;background:#fff;border:1px solid #dcdcde;border-radius:4px;max-width:800px;">
            <h3 style="margin:0 0 8px;font-size:14px;font-weight:600;color:#1d2327;">⏱ Rate Limits Generare AI</h3>
            <p style="margin:0 0 16px;color:#555;font-size:13px;">
                Limita curentă: <strong><?php echo esc_html__("100 requests / hour", "ruxoseo"); ?></strong> per utilizator (generate SEO, FAQ, Categorie).<br>
                <?php echo esc_html__('If you reached the limit and want to continue immediately, click the button below.', 'ruxoseo'); ?>
            </p>
            <button type="button" id="mseo_reset_limits_btn" class="button button-secondary">
                🔄 Reseteașă Rate Limits
            </button>
            <span id="mseo_reset_status" style="margin-left:12px;font-size:13px;"></span>
        </div>

        ?>
        </div>
        <?php
        // phpcs:enable WordPress.WP.I18n.TextDomainMismatch
    }
}
