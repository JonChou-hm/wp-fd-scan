<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Admin;

use AIST\Core\AdminLanguage;
use AIST\Core\AdminProviderRegistry;
use AIST\Core\AdminViewProviderRegistry;
use AIST\Core\FeatureRegistry;
use AIST\Services\Detector;
use AIST\Services\Generator;
use AIST\Services\Settings;
use AIST\Services\Robots;
use AIST\Services\CrawlAnalytics;
use AIST\Services\AiIndexFeed;
use AIST\Services\SearchConsole;
use AIST\Services\SubmissionCenter;
use AIST\Services\ExportHealth;
use AIST\Services\LargeSitemaps;
use AIST\Services\Backup;
use AIST\Services\ClassicSitemap;
use AIST\Services\OptimizationMethodology;
use AIST\Support\Compatibility;
use AIST\Support\Helpers;
use AIST\Support\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/* PIRAT-CANARY-DEV192-FREE-ADMIN-91C2E6B8 */
final class Admin
{
    private static ?Admin $instance = null;

    public static function instance(): Admin
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);

        add_action('admin_post_aist_generate_files', [$this, 'handle_generate_files']);
        add_action('admin_post_aist_generate_classic_sitemap', [$this, 'handle_generate_classic_sitemap']);
        add_action('admin_post_aist_clear_cache', [$this, 'handle_clear_cache']);
        add_action('admin_post_aist_clear_crawler_stats', [$this, 'handle_clear_crawler_stats']);
        AdminProviderRegistry::register_hooks(AdminProviderRegistry::PHASE_AFTER_CRAWLER_STATS, $this);
        add_action('admin_post_aist_clear_log', [$this, 'handle_clear_log']);
        add_action('admin_post_aist_export_settings', [$this, 'handle_export_settings']);
        add_action('admin_post_aist_import_settings', [$this, 'handle_import_settings']);
        add_action('admin_post_aist_generate_ai_index_feed', [$this, 'handle_generate_ai_index_feed']);
        add_action('admin_post_aist_update_robots', [$this, 'handle_update_robots']);
        add_action('admin_post_aist_validate_exports', [$this, 'handle_validate_exports']);
        add_action('admin_post_aist_submit_google', [$this, 'handle_submit_google']);
        add_action('admin_post_aist_submit_bing', [$this, 'handle_submit_bing']);
        add_action('admin_post_aist_submit_indexnow', [$this, 'handle_submit_indexnow']);
        add_action('admin_post_aist_verify_indexnow', [$this, 'handle_verify_indexnow']);
        AdminProviderRegistry::register_hooks(AdminProviderRegistry::PHASE_AFTER_SUBMISSION, $this);
        add_action('admin_post_aist_export_crawler_history', [$this, 'handle_export_crawler_history']);
        AdminProviderRegistry::register_hooks(AdminProviderRegistry::PHASE_AFTER_CRAWLER_HISTORY, $this);
        add_action('admin_post_aist_create_crawler_backup', [$this, 'handle_create_crawler_backup']);
        add_action('admin_post_aist_download_crawler_backup', [$this, 'handle_download_crawler_backup']);
        AdminProviderRegistry::register_hooks(AdminProviderRegistry::PHASE_AFTER_CRAWLER_BACKUP, $this);

    }

    public function admin_menu(): void
    {
        $lang = AdminLanguage::current();
        $labels = [
            'cs' => ['overview'=>'Přehled','settings'=>'Nastavení webu','taxonomy'=>'Audit kategorií a taxonomií','visibility'=>'AI Visibility Audit','nace'=>'Katalog oborů','ai_files'=>'AI soubory','sitemap'=>'Sitemap a XML','crawlers'=>'Přístup AI crawlerů','security'=>'AI Security Monitor','reports'=>'Reporty a exporty','intelligence'=>'Hloubková data webu','diagnostics'=>'Diagnostika','help'=>'Nápověda'],
            'sk' => ['overview'=>'Prehľad','settings'=>'Nastavenia webu','taxonomy'=>'Audit kategórií a taxonómií','visibility'=>'AI Visibility Audit','nace'=>'Katalóg odvetví','ai_files'=>'AI súbory','sitemap'=>'Sitemap a XML','crawlers'=>'Prístup AI crawlerov','security'=>'AI Security Monitor','reports'=>'Reporty a exporty','intelligence'=>'Hĺbkové údaje webu','diagnostics'=>'Diagnostika','help'=>'Pomocník'],
            'en' => ['overview'=>'Dashboard','settings'=>'Website Settings','taxonomy'=>'Category & Taxonomy Audit','visibility'=>'AI Visibility Audit','nace'=>'Industry Catalog','ai_files'=>'AI Files','sitemap'=>'Sitemap & XML','crawlers'=>'AI Crawler Access','security'=>'AI Security Monitor','reports'=>'Reports & Exports','intelligence'=>'Deep Website Data','diagnostics'=>'Diagnostics','help'=>'Help'],
            'de' => ['overview'=>'Übersicht','settings'=>'Website-Einstellungen','taxonomy'=>'Kategorien- und Taxonomie-Audit','visibility'=>'AI Visibility Audit','nace'=>'Branchenkatalog','ai_files'=>'KI-Dateien','sitemap'=>'Sitemap und XML','crawlers'=>'Zugriff für KI-Crawler','security'=>'AI Security Monitor','reports'=>'Berichte und Exporte','intelligence'=>'Vertiefte Website-Daten','diagnostics'=>'Diagnose','help'=>'Hilfe'],
        ];
        $l = $labels[$lang] ?? $labels['en'];

        add_menu_page('P-I-R-@-T™ Tools – AI Discovery Toolkit', 'P-I-R-@-T™ Tools – AI Discovery Toolkit', 'manage_options', 'ai-seo-toolkit', [$this, 'dashboard'], 'dashicons-superhero-alt', 58);
        add_submenu_page('ai-seo-toolkit', $l['overview'], $l['overview'], 'manage_options', 'ai-seo-toolkit', [$this, 'dashboard']);
        add_submenu_page('ai-seo-toolkit', $l['settings'], $l['settings'], 'manage_options', 'aist-settings', [$this, 'settings_page']);
        AdminProviderRegistry::register_menus(AdminProviderRegistry::MENU_AFTER_SETTINGS, $this, $l);

        add_submenu_page('ai-seo-toolkit', $l['ai_files'], $l['ai_files'], 'manage_options', 'aist-ai-exports', [$this, 'ai_exports']);
        add_submenu_page('ai-seo-toolkit', $l['sitemap'], $l['sitemap'], 'manage_options', 'aist-classic-sitemap', [$this, 'classic_sitemap_page']);
        add_submenu_page('ai-seo-toolkit', $l['crawlers'], $l['crawlers'], 'manage_options', 'aist-crawlers', [$this, 'crawlers']);
        AdminProviderRegistry::register_menus(AdminProviderRegistry::MENU_AFTER_CRAWLERS, $this, $l);
        add_submenu_page('ai-seo-toolkit', $l['reports'], $l['reports'], 'manage_options', 'aist-export-import', [$this, 'export_import']);
        add_submenu_page('ai-seo-toolkit', $l['diagnostics'], $l['diagnostics'], 'manage_options', 'aist-diagnostics', [$this, 'diagnostics']);
        add_submenu_page('ai-seo-toolkit', $l['help'], $l['help'], 'manage_options', 'aist-help', [$this, 'help_page']);

        // Hidden specialist pages stay registered under WordPress' non-menu options.php parent.
        // This preserves direct admin.php?page=... access without exposing submenu items.
        add_submenu_page('options.php', 'Robots.txt', 'Robots.txt', 'manage_options', 'aist-robots', [$this, 'robots_page']);
        add_submenu_page('options.php', AdminLanguage::text('ai_agent_monitoring_title'), AdminLanguage::text('ai_agent_monitoring_title'), 'manage_options', 'aist-agent-monitoring', [$this, 'agent_monitoring']);
        AdminProviderRegistry::register_menus(AdminProviderRegistry::MENU_AFTER_AGENT_MONITORING, $this, $l);
        add_submenu_page('options.php', AdminLanguage::text('ai_index_feed_title'), AdminLanguage::text('ai_index_feed_title'), 'manage_options', 'aist-ai-index-feed', [$this, 'ai_index_feed']);
        AdminProviderRegistry::register_menus(AdminProviderRegistry::MENU_AFTER_AI_INDEX_FEED, $this, $l);
        add_submenu_page('options.php', AdminLanguage::text('search_console_title'), AdminLanguage::text('search_console_title'), 'manage_options', 'aist-search-console', [$this, 'search_console']);
        add_submenu_page('options.php', AdminLanguage::text('submission_center_title'), AdminLanguage::text('submission_center_title'), 'manage_options', 'aist-submission-center', [$this, 'submission_center']);
        add_submenu_page('options.php', AdminLanguage::text('export_check'), AdminLanguage::text('export_check'), 'manage_options', 'aist-export-health', [$this, 'export_health_page']);
        add_submenu_page('options.php', AdminLanguage::text('log'), AdminLanguage::text('log'), 'manage_options', 'aist-log', [$this, 'log_page']);
    }

    public function register_settings(): void
    {
        register_setting('aist_general', 'aist_company_name', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('aist_general', 'aist_company_description', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('aist_general', 'aist_company_email', ['sanitize_callback' => 'sanitize_email']);
        register_setting('aist_general', 'aist_company_phone', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('aist_general', 'aist_company_address', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('aist_general', 'aist_include_products_limit', ['sanitize_callback' => 'absint']);
        register_setting('aist_general', 'aist_include_posts_limit', ['sanitize_callback' => 'absint']);
        register_setting('aist_general', 'aist_batch_size', ['sanitize_callback' => 'absint']);
        register_setting('aist_general', 'aist_generation_mode', ['sanitize_callback' => [$this, 'sanitize_generation_mode']]);
        register_setting('aist_general', 'aist_detector_enabled', ['sanitize_callback' => 'absint']);
        AdminProviderRegistry::register_settings(AdminProviderRegistry::SETTINGS_AFTER_DETECTOR, $this);
        register_setting('aist_general', 'aist_gsc_enabled', ['sanitize_callback' => 'absint']);
        register_setting('aist_general', 'aist_gsc_property', ['sanitize_callback' => [SubmissionCenter::class, 'sanitize_property']]);
        register_setting('aist_general', 'aist_bing_api_key', ['sanitize_callback' => [SubmissionCenter::class, 'sanitize_bing_api_key']]);
        register_setting('aist_general', 'aist_bing_site_url', ['sanitize_callback' => 'esc_url_raw']);
        register_setting('aist_general', 'aist_sitemap_urls_per_file', ['sanitize_callback' => [$this, 'sanitize_sitemap_urls_per_file']]);
        AdminProviderRegistry::register_settings(AdminProviderRegistry::SETTINGS_AFTER_SITEMAP_URLS, $this);
        register_setting('aist_general', 'aist_delete_data_on_uninstall', [
            'type' => 'boolean',
            'sanitize_callback' => [$this, 'sanitize_checkbox'],
            'default' => 0,
        ]);

        AdminProviderRegistry::register_settings(AdminProviderRegistry::SETTINGS_AFTER_DELETE_DATA, $this);

        register_setting('aist_classic_sitemap', 'aist_classic_sitemap_enabled', ['sanitize_callback' => [ClassicSitemap::class, 'sanitize_checkbox'], 'default' => 0]);
        register_setting('aist_classic_sitemap', 'aist_classic_sitemap_mode', ['sanitize_callback' => [ClassicSitemap::class, 'sanitize_mode'], 'default' => 'automatic']);
        register_setting('aist_classic_sitemap', 'aist_classic_sitemap_urls_per_file', ['sanitize_callback' => [ClassicSitemap::class, 'sanitize_urls_per_file'], 'default' => 5000]);
        register_setting('aist_classic_sitemap', 'aist_classic_sitemap_add_to_robots', ['sanitize_callback' => [ClassicSitemap::class, 'sanitize_checkbox'], 'default' => 1]);
        AdminProviderRegistry::register_settings(AdminProviderRegistry::SETTINGS_AFTER_CLASSIC_SITEMAP, $this);
    }

    /** Read-only query value. State-changing handlers use their own nonce checks. */
    private function query_text(string $key, string $default = ''): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin display/filter parameter.
        return isset($_GET[$key]) ? sanitize_text_field(wp_unslash((string)$_GET[$key])) : $default;
    }

    private function query_key(string $key, string $default = ''): string
    {
        return sanitize_key($this->query_text($key, $default));
    }

    private function query_has(string $key): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check for a read-only admin notice.
        return isset($_GET[$key]);
    }

    /** State-changing callers invoke this only after their capability and nonce checks. */
    private function post_text(string $key, string $default = ''): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Caller verifies the action nonce before reading.
        return isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string)$_POST[$key])) : $default;
    }

    /**
     * @return array<mixed>
     */
    private function post_array(string $key): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Caller verifies the action nonce; the selected array is recursively sanitized below.
        $post = wp_unslash($_POST);
        $value = isset($post[$key]) && is_array($post[$key]) ? $post[$key] : [];
        return map_deep($value, 'sanitize_text_field');
    }

    /**
     * @param mixed $value
     */
    public function sanitize_generation_mode($value): string
    {
        return in_array($value, ['manual', 'daily', 'weekly', 'monthly'], true) ? $value : 'manual';
    }

    /**
     * @param mixed $value
     */
    public function sanitize_sitemap_urls_per_file($value): int
    {
        return max(500, min(50000, absint($value)));
    }

    /**
     * @param mixed $value
     */
    public function sanitize_checkbox($value): int
    {
        return (int) ((string) $value === '1');
    }

    public function dashboard(): void
    {
        $mode = (string) get_option('aist_generation_mode', 'manual');
        $next = wp_next_scheduled(AIST_CRON_HOOK);
        ?>
        <div class="wrap">
            <h1>P-I-R-@-T™ Tools – AI Discovery Toolkit <?php echo esc_html(AIST_VERSION); ?> – <?php echo esc_html(OptimizationMethodology::releaseStatus()); ?></h1>
            <p class="description" style="font-size:14px;"><?php echo esc_html(OptimizationMethodology::overviewSubtitle()); ?></p>


            <div class="notice notice-info" style="padding: 14px 18px; max-width: 980px; border-left-width: 4px;">
                <h2 style="margin: 0 0 10px;">P-I-R-@-T™ Tools – AI Discovery Toolkit</h2>
                <p style="margin: 4px 0;"><strong><?php echo esc_html(AdminLanguage::text('version')); ?>:</strong> <?php echo esc_html(AIST_VERSION); ?></p>
                <p style="margin: 4px 0;"><strong><?php echo esc_html(AdminLanguage::text('build')); ?>:</strong> <?php echo esc_html(OptimizationMethodology::releaseStatus()); ?> · <?php echo esc_html(AIST_BUILD); ?></p>
                <p style="margin: 4px 0;"><strong><?php echo esc_html(AdminLanguage::text('author')); ?>:</strong> Ilja Hynek, P-I-R-@-T™ Tools</p>
                <p style="margin: 4px 0;"><strong><?php echo esc_html(AdminLanguage::text('release_date')); ?>:</strong> <?php echo esc_html(AIST_RELEASE_DATE); ?></p>
                <p style="margin: 4px 0;"><strong><?php echo esc_html(AdminLanguage::text('compatibility')); ?>:</strong> WordPress, WooCommerce, Rank Math, Yoast SEO</p>
                <p style="margin: 4px 0;"><strong>PHP:</strong> <?php echo esc_html(AdminLanguage::text('php_verified')); ?></p>
            </div>

            <?php if ($this->query_key('generated') === '1'): ?>
                <div class="notice notice-success"><p><?php echo esc_html(AdminLanguage::text('all_files_generated')); ?></p></div>
            <?php elseif ($this->query_key('generated') === 'partial'): ?>
                <div class="notice notice-warning"><p><?php echo esc_html(AdminLanguage::text('generation_partial')); ?></p></div>
            <?php endif; ?>
            <?php if ($this->query_has('cleared')): ?><div class="notice notice-success"><p><?php echo esc_html(AdminLanguage::text('cache_cleared')); ?></p></div><?php endif; ?>

            <p><strong><?php echo esc_html(AdminLanguage::text('generation_mode')); ?>:</strong> <?php echo esc_html(Helpers::generation_mode_label($mode)); ?></p>
            <p><strong><?php echo esc_html(AdminLanguage::text('last_generation')); ?>:</strong> <?php echo esc_html((string) get_option('aist_last_generation', AdminLanguage::text('not_run_yet'))); ?></p>
            <p><strong><?php echo esc_html(AdminLanguage::text('next_cron')); ?>:</strong> <?php echo $next ? esc_html(date_i18n('Y-m-d H:i:s', $next)) : esc_html(AdminLanguage::text('not_scheduled')); ?></p>
            <p><strong><?php echo esc_html(AdminLanguage::text('technical')); ?>:</strong> <?php echo esc_html(Helpers::safe_memory_note()); ?></p>

            <?php $err = get_option('aist_last_error', ''); if ($err): ?>
                <div class="notice notice-error"><p><?php echo esc_html($err); ?></p></div>
            <?php endif; ?>

            <h2><?php echo esc_html(AdminLanguage::text('generated_files_status')); ?></h2>
            <table class="widefat striped">
                <thead><tr><th><?php echo esc_html(AdminLanguage::text('file')); ?></th><th><?php echo esc_html(AdminLanguage::text('url')); ?></th><th><?php echo esc_html(AdminLanguage::text('exists')); ?></th><th><?php echo esc_html(AdminLanguage::text('size')); ?></th><th><?php echo esc_html(AdminLanguage::text('modified')); ?></th><th><?php echo esc_html(AdminLanguage::text('validation')); ?></th></tr></thead>
                <tbody>
                <?php foreach (Helpers::all_file_list() as $file): $st = Helpers::file_status($file); ?>
                    <tr>
                        <td><code><?php echo esc_html($file); ?></code></td>
                        <td><a href="<?php echo esc_url(home_url('/'.$file)); ?>" target="_blank">/<?php echo esc_html($file); ?></a></td>
                        <td><?php echo esc_html($st['exists'] ? AdminLanguage::text('yes') : AdminLanguage::text('no')); ?></td>
                        <td><?php echo esc_html($st['size_human']); ?></td>
                        <td><?php echo esc_html($st['modified']); ?></td>
                        <td><?php echo !empty($st['valid']) ? '✅ OK' : '❌ ' . esc_html(AdminLanguage::text('error')); ?><br><small><?php echo esc_html((string)$st['validation_message']); ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;">
                <?php wp_nonce_field('aist_generate_files'); ?>
                <input type="hidden" name="action" value="aist_generate_files">
                <?php submit_button(AdminLanguage::text('generate_ai_now')); ?>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('aist_clear_cache'); ?>
                <input type="hidden" name="action" value="aist_clear_cache">
                <?php submit_button(AdminLanguage::text('clear_file_cache'), 'delete'); ?>
            </form>
        </div>
        <?php
    }

    public function settings_page(): void
    {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('website_settings_title')); ?></h1>
            <?php if ($this->query_key('settings-updated') !== ''): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html(AdminLanguage::text('settings_saved')); ?></p></div>
            <?php endif; ?>
            <form method="post" action="options.php">
                <?php settings_fields('aist_general'); ?>
                <table class="form-table">
                    <tr><th><?php echo esc_html(AdminLanguage::text('company_name')); ?></th><td><input type="text" name="aist_company_name" value="<?php echo esc_attr(get_option('aist_company_name', get_bloginfo('name'))); ?>" class="regular-text"></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('company_description')); ?></th><td><textarea name="aist_company_description" class="large-text" rows="4"><?php echo esc_textarea(get_option('aist_company_description', get_bloginfo('description'))); ?></textarea></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('email')); ?></th><td><input type="email" name="aist_company_email" value="<?php echo esc_attr(get_option('aist_company_email')); ?>" class="regular-text"></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('phone')); ?></th><td><input type="text" name="aist_company_phone" value="<?php echo esc_attr(get_option('aist_company_phone')); ?>" class="regular-text"></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('address')); ?></th><td><textarea name="aist_company_address" class="large-text" rows="3"><?php echo esc_textarea(get_option('aist_company_address')); ?></textarea></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('generation_mode')); ?></th><td><?php $mode = (string) get_option('aist_generation_mode', 'manual'); ?><select name="aist_generation_mode"><option value="manual" <?php selected($mode, 'manual'); ?>><?php echo esc_html(AdminLanguage::text('manual_only')); ?></option><option value="daily" <?php selected($mode, 'daily'); ?>><?php echo esc_html(AdminLanguage::text('daily')); ?></option><option value="weekly" <?php selected($mode, 'weekly'); ?>><?php echo esc_html(AdminLanguage::text('weekly')); ?></option><option value="monthly" <?php selected($mode, 'monthly'); ?>><?php echo esc_html(AdminLanguage::text('monthly')); ?></option></select></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('batch_size')); ?></th><td><input type="number" min="25" max="500" name="aist_batch_size" value="<?php echo esc_attr(get_option('aist_batch_size', 100)); ?>"></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('sitemap_urls_part')); ?></th><td><input type="number" min="500" max="50000" name="aist_sitemap_urls_per_file" value="<?php echo esc_attr(get_option('aist_sitemap_urls_per_file', 5000)); ?>"><p class="description"><?php echo esc_html(AdminLanguage::text('sitemap_split_hint')); ?></p></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('product_limit_llms')); ?></th><td><input type="number" min="0" name="aist_include_products_limit" value="<?php echo esc_attr(get_option('aist_include_products_limit', 200)); ?>"><p class="description"><?php echo esc_html(AdminLanguage::text('llms_product_limit_hint')); ?></p></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('post_limit_llms')); ?></th><td><input type="number" min="0" name="aist_include_posts_limit" value="<?php echo esc_attr(get_option('aist_include_posts_limit', 100)); ?>"><p class="description"><?php echo esc_html(AdminLanguage::text('llms_post_limit_hint')); ?></p></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('crawler_stats')); ?></th><td><label><input type="checkbox" name="aist_detector_enabled" value="1" <?php checked((int)get_option('aist_detector_enabled', 0), 1); ?>> <?php echo esc_html(AdminLanguage::text('enable_json_logging')); ?></label></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('search_console_module')); ?></th><td><label><input type="checkbox" name="aist_gsc_enabled" value="1" <?php checked((int)get_option('aist_gsc_enabled', 0), 1); ?>> <?php echo esc_html(AdminLanguage::text('prepare_connection')); ?></label></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('search_console_property')); ?></th><td><input type="text" name="aist_gsc_property" value="<?php echo esc_attr(get_option('aist_gsc_property', home_url('/'))); ?>" class="regular-text"><p class="description"><?php echo esc_html(AdminLanguage::text('gsc_property_hint')); ?></p></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('bing_api_key')); ?></th><td><input type="password" autocomplete="new-password" name="aist_bing_api_key" value="" placeholder="<?php echo SubmissionCenter::has_bing_api_key() ? esc_attr(AdminLanguage::text('bing_key_saved_placeholder')) : esc_attr(AdminLanguage::text('bing_key_insert_placeholder')); ?>" class="regular-text"><p class="description"><?php echo esc_html(SubmissionCenter::bing_api_key_status_label()); ?> <?php echo esc_html(AdminLanguage::text('bing_key_private_hint')); ?></p><p class="description"><?php echo esc_html( AdminLanguage::text( 'bing_optional_explainer' ) ); ?> <a href="https://learn.microsoft.com/en-us/bingwebmaster/getting-access" target="_blank" rel="noopener noreferrer"><?php echo esc_html( AdminLanguage::text( 'bing_get_key' ) ); ?></a></p></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('bing_verified_site')); ?></th><td><input type="url" name="aist_bing_site_url" value="<?php echo esc_attr(get_option('aist_bing_site_url', home_url('/'))); ?>" class="regular-text"></td></tr>
                    <tr>
                        <th><?php echo esc_html(AdminLanguage::text('complete_data_removal')); ?></th>
                        <td>
                            <input type="hidden" name="aist_delete_data_on_uninstall" value="0">
                            <label>
                                <input type="checkbox" name="aist_delete_data_on_uninstall" value="1" <?php checked((int) get_option('aist_delete_data_on_uninstall', 0), 1); ?>>
                                <?php echo esc_html(AdminLanguage::text('delete_data_label')); ?>
                            </label>
                            <p class="description">
                                <?php echo esc_html(AdminLanguage::text('delete_data_hint_1')); ?>
                                <?php echo esc_html(AdminLanguage::text('delete_data_hint_2')); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }


    public function classic_sitemap_page(): void
    {
        $effective = ClassicSitemap::effective();
        $status = get_option('aist_classic_sitemap_status', []);
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('classic_sitemap_title')); ?></h1>
            <p><?php echo esc_html(AdminLanguage::text('classic_sitemap_intro')); ?></p>
            <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-robots')); ?>"><?php echo esc_html(AdminLanguage::text('open_robots_management')); ?></a></p>
            <?php if ($this->query_has('classic_generated')): ?><div class="notice notice-success"><p><?php echo esc_html(AdminLanguage::text('classic_sitemap_done')); ?></p></div><?php endif; ?>
            <form method="post" action="options.php">
                <?php settings_fields('aist_classic_sitemap'); ?>
                <table class="form-table">
                    <tr><th><?php echo esc_html(AdminLanguage::text('enable_module')); ?></th><td><input type="hidden" name="aist_classic_sitemap_enabled" value="0"><label><input type="checkbox" name="aist_classic_sitemap_enabled" value="1" <?php checked((int)get_option('aist_classic_sitemap_enabled',0),1); ?>> <?php echo esc_html(AdminLanguage::text('enable_classic_sitemap')); ?></label></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('mode')); ?></th><td><?php $mode=ClassicSitemap::mode(); ?><select name="aist_classic_sitemap_mode"><option value="automatic" <?php selected($mode,'automatic'); ?>><?php echo esc_html(AdminLanguage::text('automatic_detection_recommended')); ?></option><option value="existing" <?php selected($mode,'existing'); ?>><?php echo esc_html(AdminLanguage::text('use_existing_sitemap')); ?></option><option value="custom" <?php selected($mode,'custom'); ?>><?php echo esc_html(AdminLanguage::text('generate_custom_sitemap')); ?></option></select><p class="description"><?php echo esc_html(AdminLanguage::text('classic_auto_hint')); ?></p></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('urls_per_part')); ?></th><td><input type="number" min="500" max="50000" name="aist_classic_sitemap_urls_per_file" value="<?php echo esc_attr(get_option('aist_classic_sitemap_urls_per_file',5000)); ?>"><p class="description"><?php echo esc_html(AdminLanguage::text('classic_limit_hint')); ?></p></td></tr>
                    <tr><th>Robots.txt</th><td><input type="hidden" name="aist_classic_sitemap_add_to_robots" value="0"><label><input type="checkbox" name="aist_classic_sitemap_add_to_robots" value="1" <?php checked((int)get_option('aist_classic_sitemap_add_to_robots',1),1); ?>> <?php echo esc_html(AdminLanguage::text('add_classic_to_robots')); ?></label></td></tr>
                </table><?php submit_button(AdminLanguage::text('save_settings')); ?>
            </form>
            <h2><?php echo esc_html(AdminLanguage::text('current_decision')); ?></h2>
            <?php $detection = is_array($effective['detection'] ?? null) ? $effective['detection'] : []; $attempts = is_array($detection['attempts'] ?? null) ? $detection['attempts'] : []; ?>
            <table class="widefat striped" style="max-width:980px"><tbody><tr><th><?php echo esc_html(AdminLanguage::text('source')); ?></th><td><?php echo esc_html((string)$effective['source']); ?></td></tr><tr><th>URL</th><td><?php echo !empty($effective['url'])?'<a target="_blank" rel="noopener noreferrer" href="'.esc_url((string)$effective['url']).'">'.esc_html((string)$effective['url']).'</a>':'—'; ?></td></tr><tr><th><?php echo esc_html(AdminLanguage::text('existing_sitemap_verification')); ?></th><td><?php echo !empty($detection['ok']) ? esc_html(AdminLanguage::text('valid_xml_sitemap')) : esc_html(AdminLanguage::text('not_verified')); ?><?php if (!empty($detection['root'])) echo ' – '.esc_html((string)$detection['root']); ?><?php if (!empty($detection['http_code'])) echo ' – HTTP '.esc_html((string)$detection['http_code']); ?><?php if (!empty($detection['parser'])) echo ' – '.esc_html((string)$detection['parser']); ?></td></tr><tr><th>Content-Type</th><td><?php echo esc_html((string)(!empty($detection['content_type'])?$detection['content_type']:AdminLanguage::text('not_specified'))); ?></td></tr><tr><th><?php echo esc_html(AdminLanguage::text('candidates_checked')); ?></th><td><?php echo esc_html((string)($detection['candidates_checked']??0)); ?></td></tr><tr><th><?php echo esc_html(AdminLanguage::text('last_check')); ?></th><td><?php echo esc_html((string)($detection['checked_at'] ?? AdminLanguage::text('not_checked_yet'))); ?><?php if (!empty($detection['message'])): ?><br><span class="description"><?php echo esc_html((string)$detection['message']); ?></span><?php endif; ?></td></tr><tr><th><?php echo esc_html(AdminLanguage::text('custom_generation')); ?></th><td><?php echo !empty($effective['generate'])?esc_html(AdminLanguage::text('yes')):esc_html(AdminLanguage::text('no')); ?></td></tr><tr><th><?php echo esc_html(AdminLanguage::text('last_custom_generation')); ?></th><td><?php echo esc_html((string)($status['generated_at']??AdminLanguage::text('not_generated_yet'))); ?></td></tr><tr><th><?php echo esc_html(AdminLanguage::text('urls_parts')); ?></th><td><?php echo esc_html((string)($status['urls']??0).' / '.(string)($status['parts']??0)); ?></td></tr></tbody></table>
            <?php if ($attempts): ?><h3><?php echo esc_html(AdminLanguage::text('candidate_verification_progress')); ?></h3><table class="widefat striped" style="max-width:1200px"><thead><tr><th><?php echo esc_html(AdminLanguage::text('source')); ?></th><th><?php echo esc_html(AdminLanguage::text('checked_url')); ?></th><th>HTTP</th><th>Content-Type</th><th><?php echo esc_html(AdminLanguage::text('root_parser')); ?></th><th><?php echo esc_html(AdminLanguage::text('result')); ?></th></tr></thead><tbody><?php foreach ($attempts as $attempt): ?><tr><td><?php echo esc_html((string)($attempt['source']??'')); ?></td><td><code><?php echo esc_html((string)($attempt['requested_url']??'')); ?></code><?php if (!empty($attempt['url']) && ($attempt['url']??'') !== ($attempt['requested_url']??'')): ?><br><span class="description">→ <?php echo esc_html((string)$attempt['url']); ?></span><?php endif; ?></td><td><?php echo esc_html((string)($attempt['http_code']??0)); ?></td><td><?php echo esc_html((string)(!empty($attempt['content_type'])?$attempt['content_type']:'—')); ?></td><td><?php $rootParser=trim((string)($attempt['root']??'').' / '.(string)($attempt['parser']??''),' /'); echo esc_html($rootParser!==''?$rootParser:'—'); ?></td><td><?php echo !empty($attempt['ok'])?'✅ ': '❌ '; ?><?php echo esc_html((string)($attempt['message']??'')); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('aist_generate_classic_sitemap'); ?><input type="hidden" name="action" value="aist_generate_classic_sitemap"><?php submit_button(AdminLanguage::text('run_check_generation_now'),'secondary'); ?></form>
            <h2><?php echo esc_html(AdminLanguage::text('safety_rules')); ?></h2><p><?php echo esc_html(AdminLanguage::text('classic_safety_rules')); ?></p>
        </div><?php
    }

    public function diagnostics(): void
    {
        $summary = Compatibility::summary();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('diagnostics')); ?></h1>
            <table class="widefat striped">
                <thead><tr><th><?php echo esc_html(AdminLanguage::text('check')); ?></th><th><?php echo esc_html(AdminLanguage::text('status')); ?></th><th><?php echo esc_html(AdminLanguage::text('value')); ?></th><th><?php echo esc_html(AdminLanguage::text('note')); ?></th></tr></thead>
                <tbody>
                <?php foreach ($summary as $name => $row): ?>
                    <tr>
                        <td><?php echo esc_html($name); ?></td>
						<td><?php echo ! empty( $row['warning'] ) ? '⚠️ ' . esc_html( AdminLanguage::text( 'storage_limited_status' ) ) : ( $row['ok'] ? '✅ OK' : '❌ ' . esc_html( AdminLanguage::text( 'problem' ) ) ); ?></td>
                        <td><code><?php echo esc_html((string)$row['value']); ?></code></td>
                        <td><?php echo esc_html((string)$row['note']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2><?php echo esc_html(AdminLanguage::text('php_compat_checker')); ?></h2>
            <p><?php echo esc_html(AdminLanguage::text('php_compat_hint')); ?></p>
            <table class="widefat striped">
                <thead><tr><th><?php echo esc_html(AdminLanguage::text('check')); ?></th><th><?php echo esc_html(AdminLanguage::text('status')); ?></th><th><?php echo esc_html(AdminLanguage::text('note')); ?></th></tr></thead>
                <tbody>
                <?php foreach (Compatibility::php84_readiness() as $row): ?>
                    <tr>
                        <td><?php echo esc_html((string)$row['name']); ?></td>
                        <td><?php echo !empty($row['ok']) ? '✅ OK' : '⚠️ ' . esc_html(AdminLanguage::text('review_action')); ?></td>
                        <td><?php echo esc_html((string)$row['note']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
<?php AdminViewProviderRegistry::render(AdminViewProviderRegistry::DIAGNOSTICS_PANEL, ['quality_gate_status' => $this->query_key('quality_gate')]); ?>

            <h2><?php echo esc_html(AdminLanguage::text('additional_service_checks')); ?></h2>
            <p style="display:flex;gap:8px;flex-wrap:wrap;">
<?php AdminViewProviderRegistry::render(AdminViewProviderRegistry::DIAGNOSTICS_LINKS); ?>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-log')); ?>"><?php echo esc_html(AdminLanguage::text('operational_log')); ?></a>
            </p>
        </div>
        <?php
    }

    public function export_import(): void
    {
        $backups = Backup::list_backups();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('reports_exports')); ?></h1>
<?php AdminViewProviderRegistry::render(AdminViewProviderRegistry::REPORTS_INTRO, [], static function (): void {
                echo '            <p class="description">' . esc_html(AdminLanguage::text('reports_intro')) . '</p>' . "\n";
            }); ?>

            <?php if ($this->query_has('crawler_backup')): ?>
                <?php if ($this->query_key('crawler_backup') === 'created'): ?>
                    <div class="notice notice-success is-dismissible"><p><?php echo esc_html(AdminLanguage::text('crawler_backup_created')); ?></p></div>
                <?php else: ?>
                    <div class="notice notice-error is-dismissible"><p><?php echo esc_html(AdminLanguage::text('crawler_backup_failed')); ?></p></div>
                <?php endif; ?>
            <?php endif; ?>

            <?php $importStatus = $this->query_key('import'); ?>
            <?php if ($importStatus === 'success'): ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html(AdminLanguage::text('settings_imported')); ?></p></div><?php endif; ?>
            <?php if (in_array($importStatus, ['missing','upload','size','type','invalid','failed'], true)): ?><div class="notice notice-error is-dismissible"><p><?php echo esc_html(AdminLanguage::text('settings_import_failed')); ?></p></div><?php endif; ?>

            <h2><?php echo esc_html(AdminLanguage::text('plugin_settings')); ?></h2>
            <p><?php echo esc_html(AdminLanguage::text('settings_export_secret_note')); ?></p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('aist_export_settings'); ?>
                <input type="hidden" name="action" value="aist_export_settings">
                <?php submit_button(AdminLanguage::text('download_settings_json'), 'secondary'); ?>
            </form>

            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('aist_import_settings'); ?>
                <input type="hidden" name="action" value="aist_import_settings">
                <input type="file" name="aist_import_file" accept=".json,application/json" required><p class="description"><?php echo esc_html(AdminLanguage::text('import_json_hint')); ?></p>
                <?php submit_button(AdminLanguage::text('import_settings')); ?>
            </form>

            <hr>

            <h2><?php echo esc_html(AdminLanguage::text('ai_agent_history')); ?></h2>
            <p>
                <?php echo esc_html(AdminLanguage::text('ai_history_export_note')); ?>
            </p>

<?php AdminViewProviderRegistry::render(AdminViewProviderRegistry::REPORTS_EXPORTS); ?>

            <h3><?php echo esc_html(CrawlAnalytics::t('legacy_history_export')); ?></h3>
            <div style="display:flex; gap:12px; align-items:flex-start; flex-wrap:wrap;">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aist_export_crawler_history'); ?>
                    <input type="hidden" name="action" value="aist_export_crawler_history">
                    <?php submit_button(AdminLanguage::text('download_full_history_json'), 'secondary', 'submit', false); ?>
                </form>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aist_create_crawler_backup'); ?>
                    <input type="hidden" name="action" value="aist_create_crawler_backup">
                    <?php submit_button(AdminLanguage::text('create_server_backup'), 'secondary', 'submit', false); ?>
                </form>
            </div>

            <p>
                <?php echo esc_html(AdminLanguage::text('server_backup_location')); ?>
                <code><?php echo esc_html(Helpers::backups_dir()); ?></code>.
            </p>

            <h3><?php echo esc_html(AdminLanguage::text('stored_backups')); ?></h3>
            <table class="widefat striped" style="max-width:980px;">
                <thead>
                    <tr><th><?php echo esc_html(AdminLanguage::text('file')); ?></th><th><?php echo esc_html(AdminLanguage::text('size')); ?></th><th><?php echo esc_html(AdminLanguage::text('created')); ?></th><th><?php echo esc_html(AdminLanguage::text('download')); ?></th></tr>
                </thead>
                <tbody>
                <?php if (empty($backups)): ?>
                    <tr><td colspan="4"><?php echo esc_html(AdminLanguage::text('no_server_backups')); ?></td></tr>
                <?php else: ?>
                    <?php foreach ($backups as $backup): ?>
                        <tr>
                            <td><code><?php echo esc_html((string) $backup['filename']); ?></code></td>
                            <td><?php echo esc_html((string) $backup['size_human']); ?></td>
                            <td><?php echo esc_html((string) $backup['modified']); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php wp_nonce_field('aist_download_crawler_backup'); ?>
                                    <input type="hidden" name="action" value="aist_download_crawler_backup">
                                    <input type="hidden" name="backup_file" value="<?php echo esc_attr((string) $backup['filename']); ?>">
                                    <?php submit_button(AdminLanguage::text('download'), 'small', 'submit', false); ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>

            <h2><?php echo esc_html(AdminLanguage::text('more_reports_submissions')); ?></h2>
            <p style="display:flex;gap:8px;flex-wrap:wrap;">
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-search-console')); ?>"><?php echo esc_html(AdminLanguage::text('search_console_title')); ?></a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-submission-center')); ?>"><?php echo esc_html(AdminLanguage::text('submission_center_title')); ?></a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-export-health')); ?>"><?php echo esc_html(AdminLanguage::text('export_check')); ?></a>
            </p>

            <h2><?php echo esc_html(AdminLanguage::text('update_safety')); ?></h2>
            <p>
                <?php echo esc_html(AdminLanguage::text('update_safety_note')); ?>
            </p>
        </div>
        <?php
    }

    public function crawlers(): void
    {
        $dashboard = CrawlAnalytics::dashboard(30);
        $allTime = array_sum(CrawlAnalytics::summary());
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(CrawlAnalytics::t('summary_title')); ?></h1>
            <p class="description"><?php echo esc_html(CrawlAnalytics::t('summary_intro')); ?></p>
            <p><strong><?php echo esc_html(CrawlAnalytics::t('summary_period')); ?></strong></p>

            <div style="display:flex;gap:12px;flex-wrap:wrap;margin:18px 0;">
                <?php
                $cards = [
                    CrawlAnalytics::t('visits_30') => (string) $dashboard['total_hits'],
                    CrawlAnalytics::t('active_agents') => (string) $dashboard['active_agents'],
                    CrawlAnalytics::t('visited_urls') => (string) $dashboard['unique_urls'],
                    CrawlAnalytics::t('last_visit') => $dashboard['last_visit'] !== '' ? (string) $dashboard['last_visit'] : '—',
                    CrawlAnalytics::t('total_all_time') => (string) $allTime,
                ];
                if ((int) $dashboard['known_status_hits'] > 0) {
                    $cards[CrawlAnalytics::t('error_requests')] = (string) $dashboard['error_hits'];
                }
                foreach ($cards as $label => $value): ?>
                    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:3px;padding:14px 16px;min-width:180px;box-sizing:border-box;">
                        <div style="color:#50575e;"><?php echo esc_html($label); ?></div>
                        <div style="font-size:24px;font-weight:600;margin-top:4px;"><?php echo esc_html($value); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <p><?php echo esc_html(CrawlAnalytics::t('tracking_explanation')); ?></p>
            <?php if ((int) $dashboard['known_status_hits'] === 0 && !empty($dashboard['has_data'])): ?>
                <p class="description"><?php echo esc_html(CrawlAnalytics::t('status_not_available')); ?> <?php echo esc_html(CrawlAnalytics::t('http_known_note')); ?></p>
            <?php endif; ?>
            <p class="description"><?php echo esc_html(CrawlAnalytics::t('identity_disclaimer')); ?></p>

            <h2><?php echo esc_html(CrawlAnalytics::t('type_summary')); ?></h2>
            <table class="widefat striped" style="max-width:1180px;margin-bottom:20px;">
                <thead><tr><th><?php echo esc_html(CrawlAnalytics::t('agent_type')); ?></th><th><?php echo esc_html(CrawlAnalytics::t('description')); ?></th><th><?php echo esc_html(CrawlAnalytics::t('agents_count')); ?></th><th><?php echo esc_html(CrawlAnalytics::t('visits')); ?></th></tr></thead>
                <tbody>
                <?php foreach ((array) ($dashboard['type_summary'] ?? []) as $type => $stats): ?>
                    <tr>
                        <td><strong><?php echo esc_html(CrawlAnalytics::type_label((string) $type)); ?></strong></td>
                        <td><?php echo esc_html(CrawlAnalytics::type_description((string) $type)); ?></td>
                        <td><?php echo esc_html((string) ((int) ($stats['agents'] ?? 0))); ?></td>
                        <td><?php echo esc_html((string) ((int) ($stats['hits'] ?? 0))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px;max-width:1180px;">
                <div>
                    <h2><?php echo esc_html(CrawlAnalytics::t('top_agents')); ?></h2>
                    <table class="widefat striped">
                        <thead><tr><th><?php echo esc_html(CrawlAnalytics::t('agent')); ?></th><th><?php echo esc_html(CrawlAnalytics::t('visits')); ?></th></tr></thead>
                        <tbody>
                        <?php if (empty($dashboard['top_agents'])): ?>
                            <tr><td colspan="2"><?php echo esc_html(CrawlAnalytics::t('no_data')); ?></td></tr>
                        <?php else: foreach ((array) $dashboard['top_agents'] as $bot => $hits): ?>
                            <tr><td><?php echo esc_html((string) $bot); ?></td><td><?php echo esc_html((string) $hits); ?></td></tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h2><?php echo esc_html(CrawlAnalytics::t('top_urls')); ?></h2>
                    <table class="widefat striped">
                        <thead><tr><th><?php echo esc_html(CrawlAnalytics::t('visited_url')); ?></th><th><?php echo esc_html(CrawlAnalytics::t('visits')); ?></th></tr></thead>
                        <tbody>
                        <?php if (empty($dashboard['top_urls'])): ?>
                            <tr><td colspan="2"><?php echo esc_html(CrawlAnalytics::t('no_data')); ?></td></tr>
                        <?php else: foreach ((array) $dashboard['top_urls'] as $uri => $hits): ?>
                            <tr><td><code><?php echo esc_html((string) $uri); ?></code></td><td><?php echo esc_html((string) $hits); ?></td></tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

<?php AdminViewProviderRegistry::render(AdminViewProviderRegistry::CRAWLER_NOTE); ?>
            <p style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
<?php AdminViewProviderRegistry::render(AdminViewProviderRegistry::CRAWLER_ACTIONS); ?>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-export-import')); ?>"><?php echo esc_html(CrawlAnalytics::t('reports_backups')); ?></a>
            </p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;">
                <?php wp_nonce_field('aist_clear_crawler_stats'); ?>
                <input type="hidden" name="action" value="aist_clear_crawler_stats">
                <?php submit_button(CrawlAnalytics::t('clear_stats'), 'delete'); ?>
            </form>
        </div>
        <?php
    }

    public function robots_page(): void
    {
        $status = Robots::status();
        ?>
        <div class="wrap">
            <h1>Robots.txt</h1>

            <?php if ($this->query_has('robots_updated')): ?>
                <div class="notice notice-success"><p><?php echo esc_html(AdminLanguage::text('robots_updated')); ?></p></div>
            <?php endif; ?>

            <p><strong><?php echo esc_html(AdminLanguage::text('physical_robots_exists')); ?>:</strong> <?php echo esc_html(!empty($status['physical_exists']) ? AdminLanguage::text('yes') : AdminLanguage::text('no')); ?></p>
            <p><strong><?php echo esc_html(AdminLanguage::text('writable_status')); ?>:</strong> <?php echo esc_html(!empty($status['physical_writable']) ? AdminLanguage::text('yes') : AdminLanguage::text('no')); ?></p>
            <p><strong><?php echo esc_html(AdminLanguage::text('path')); ?>:</strong> <code><?php echo esc_html((string) $status['path']); ?></code></p>
            <p><strong><?php echo esc_html(AdminLanguage::text('standard_sitemap')); ?>:</strong> <code><?php echo esc_html((string) $status['standard_sitemap']); ?></code></p>
            <p><strong><?php echo esc_html(AdminLanguage::text('ai_sitemap')); ?>:</strong> <code><?php echo esc_html((string) $status['ai_sitemap']); ?></code></p>

            <?php if (!empty($status['message'])): ?>
                <div class="notice <?php echo !empty($status['ok']) ? 'notice-success' : 'notice-warning'; ?>">
                    <p><?php echo esc_html((string) $status['message']); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('aist_update_robots'); ?>
                <input type="hidden" name="action" value="aist_update_robots">
				<p><label for="aist_robots_virtual_opt_in">
					<input id="aist_robots_virtual_opt_in" type="checkbox" name="aist_robots_virtual_opt_in" value="1" <?php checked( 1, (int) get_option( 'aist_robots_virtual_opt_in', 0 ) ); ?>>
					<?php echo esc_html( AdminLanguage::text( 'robots_virtual_opt_in_label' ) ); ?>
				</label></p>
				<p class="description"><?php echo esc_html( AdminLanguage::text( 'robots_virtual_opt_in_hint' ) ); ?></p>
                <?php submit_button(AdminLanguage::text('create_update_robots')); ?>
            </form>

            <h2><?php echo esc_html(AdminLanguage::text('manual_block')); ?></h2>
            <p><?php echo esc_html(AdminLanguage::text('robots_managed_block_hint')); ?></p>
            <p><?php echo esc_html(AdminLanguage::text('robots_manual_hint')); ?></p>
            <textarea readonly class="large-text code" rows="28"><?php echo esc_textarea((string) $status['manual_block']); ?></textarea>
        </div>
        <?php
    }


    public function ai_exports(): void
    {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('ai_files')); ?></h1>
            <p><?php echo esc_html(AdminLanguage::text('ai_files_intro')); ?></p>
            <table class="widefat striped">
                <thead><tr><th><?php echo esc_html(AdminLanguage::text('file')); ?></th><th>URL</th><th><?php echo esc_html(AdminLanguage::text('purpose')); ?></th></tr></thead>
                <tbody>
                    <tr><td><code>ai-knowledge-graph.json</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-knowledge-graph.json')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('knowledge_graph_export_label')); ?></td></tr>
                    <tr><td><code>ai-product-feed.xml</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-product-feed.xml')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('ai_product_feed_label')); ?></td></tr>
                    <tr><td><code>ai-faq-feed.xml</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-faq-feed.xml')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('ai_faq_feed_label')); ?></td></tr>
                    <tr><td><code>ai-export-chatgpt.json</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-export-chatgpt.json')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('export_for_chatgpt')); ?></td></tr>
                    <tr><td><code>ai-export-claude.json</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-export-claude.json')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('export_for_claude')); ?></td></tr>
                    <tr><td><code>ai-export-perplexity.json</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-export-perplexity.json')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('export_for_perplexity')); ?></td></tr>
                </tbody>
            </table>
            <p style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap;">
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-ai-index-feed')); ?>"><?php echo esc_html(AdminLanguage::text('ai_index_feed_title')); ?></a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-export-health')); ?>"><?php echo esc_html(AdminLanguage::text('export_check')); ?></a>
            </p>
        </div>
        <?php
    }







    public function ai_index_feed(): void
    {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('ai_index_feed_title')); ?></h1>
            <p><?php echo esc_html(AdminLanguage::text('ai_index_feed_intro')); ?></p>

			<?php if ( $this->query_key( 'generated' ) === '1' ) : ?>
                <div class="notice notice-success"><p><?php echo esc_html(AdminLanguage::text('ai_index_feed_generated')); ?></p></div>
			<?php elseif ( $this->query_key( 'generated' ) === 'error' ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( (string) get_option( 'aist_last_error', AdminLanguage::text( 'error' ) ) ); ?></p></div>
            <?php endif; ?>

            <table class="widefat striped">
                <thead><tr><th><?php echo esc_html(AdminLanguage::text('file')); ?></th><th>URL</th><th><?php echo esc_html(AdminLanguage::text('description')); ?></th></tr></thead>
                <tbody>
                    <tr><td><code>ai-index.xml</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-index.xml')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('ai_index_desc')); ?></td></tr>
                    <tr><td><code>ai-feed.json</code></td><td><a target="_blank" href="<?php echo esc_url(home_url('/ai-feed.json')); ?>"><?php echo esc_html(AdminLanguage::text('open')); ?></a></td><td><?php echo esc_html(AdminLanguage::text('ai_feed_desc')); ?></td></tr>
                </tbody>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;">
                <?php wp_nonce_field('aist_generate_ai_index_feed'); ?>
                <input type="hidden" name="action" value="aist_generate_ai_index_feed">
                <?php submit_button(AdminLanguage::text('generate_ai_index_feed')); ?>
            </form>
        </div>
        <?php
    }

    public function agent_monitoring(): void
    {
        // Backward-compatible alias for bookmarks from older versions.
        $this->crawlers();
    }

    public function search_console(): void
    {
        $status = SearchConsole::status();
        ?>
        <div class="wrap">
            <h1>Google Search Console</h1>
            <p><?php echo esc_html(AdminLanguage::text('gsc_intro')); ?></p>
            <table class="widefat striped" style="max-width:980px;">
                <tbody>
                    <tr><th><?php echo esc_html(AdminLanguage::text('module_enabled')); ?></th><td><?php echo esc_html(!empty($status['enabled']) ? AdminLanguage::text('yes') : AdminLanguage::text('no')); ?></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('property')); ?></th><td><code><?php echo esc_html((string)$status['property']); ?></code></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('api_ready')); ?></th><td><?php echo esc_html(!empty($status['api_ready']) ? AdminLanguage::text('yes') : AdminLanguage::text('no')); ?></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('security')); ?></th><td><?php echo esc_html((string)$status['note']); ?></td></tr>
                </tbody>
            </table>
            <p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aist-submission-center')); ?>"><?php echo esc_html(AdminLanguage::text('open_submission_center')); ?></a>
            <a class="button" target="_blank" rel="noopener noreferrer" href="https://search.google.com/search-console"><?php echo esc_html(AdminLanguage::text('open_gsc')); ?></a></p>
        </div>
        <?php
    }



    public function submission_center(): void
    {
        $choices = SubmissionCenter::sitemap_choices();
        $google = SubmissionCenter::last_google();
        $bing = SubmissionCenter::last_bing();
        $indexnow = SubmissionCenter::last_indexnow();
        $indexnowChoices = SubmissionCenter::indexnow_url_choices();
        $indexnowKeyCheck = SubmissionCenter::ensure_indexnow_key_file();
        $reports = get_option('aist_large_sitemap_reports', []);
        if (!is_array($reports)) $reports = [];
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('submission_center_title')); ?></h1>
            <p><?php echo esc_html(AdminLanguage::text('submission_center_intro')); ?></p>

            <?php if ($this->query_has('google_result')): ?>
                <div class="notice <?php echo $this->query_key('google_result') === 'ok' ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html((string)($google['message'] ?? AdminLanguage::text('google_result_unavailable'))); ?></p></div>
            <?php endif; ?>
            <?php if ($this->query_has('bing_result')): ?>
                <div class="notice <?php echo $this->query_key('bing_result') === 'ok' ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html((string)($bing['message'] ?? AdminLanguage::text('bing_result_unavailable'))); ?></p></div>
            <?php endif; ?>
            <?php if ($this->query_has('indexnow_result')): ?>
                <div class="notice <?php echo $this->query_key('indexnow_result') === 'ok' ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html((string)($indexnow['message'] ?? AdminLanguage::text('indexnow_result_unavailable'))); ?></p></div>
            <?php endif; ?>
            <?php if ($this->query_has('indexnow_verify')): ?>
                <div class="notice <?php echo $this->query_key('indexnow_verify') === 'ok' ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html((string)($indexnow['message'] ?? AdminLanguage::text('indexnow_check_unavailable'))); ?></p></div>
            <?php endif; ?>

            <h2><?php echo esc_html(AdminLanguage::text('quick_links')); ?></h2>
            <p><a class="button" target="_blank" rel="noopener noreferrer" href="https://search.google.com/search-console">Google Search Console</a>
            <a class="button" target="_blank" rel="noopener noreferrer" href="https://www.bing.com/webmasters/home">Bing Webmaster Tools</a>
            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aist-export-health')); ?>"><?php echo esc_html(AdminLanguage::text('check_exports')); ?></a></p>

            <h2>Google Search Console API</h2>
            <p><?php echo esc_html(AdminLanguage::text('gsc_api_intro')); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:980px;">
                <?php wp_nonce_field('aist_submit_google'); ?>
                <input type="hidden" name="action" value="aist_submit_google">
                <table class="form-table">
                    <tr><th><?php echo esc_html(AdminLanguage::text('search_console_property')); ?></th><td><input type="text" class="regular-text" name="property" value="<?php echo esc_attr(get_option('aist_gsc_property', home_url('/'))); ?>"><p class="description"><?php echo esc_html(AdminLanguage::text('gsc_property_short_hint')); ?></p></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('sitemap')); ?></th><td><select name="sitemap_url"><?php foreach ($choices as $url => $label): ?><option value="<?php echo esc_attr($url); ?>"><?php echo esc_html($label . ' – ' . $url); ?></option><?php endforeach; ?></select></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('one_time_oauth_token')); ?></th><td><input type="password" autocomplete="off" class="large-text" name="access_token" value=""></td></tr>
                </table>
                <?php submit_button(AdminLanguage::text('submit_sitemap_google'), 'primary'); ?>
            </form>

            <h2>Bing Webmaster API</h2>
            <p><?php echo esc_html(AdminLanguage::text('bing_api_intro')); ?></p>
			<p><a href="https://learn.microsoft.com/en-us/bingwebmaster/getting-access" target="_blank" rel="noopener noreferrer"><?php echo esc_html( AdminLanguage::text( 'bing_get_key' ) ); ?></a></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:980px;">
                <?php wp_nonce_field('aist_submit_bing'); ?>
                <input type="hidden" name="action" value="aist_submit_bing">
                <table class="form-table">
                    <tr><th><?php echo esc_html(AdminLanguage::text('verified_site')); ?></th><td><input type="url" class="regular-text" name="site_url" value="<?php echo esc_attr(get_option('aist_bing_site_url', home_url('/'))); ?>"></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('sitemap')); ?></th><td><select name="sitemap_url"><?php foreach ($choices as $url => $label): ?><option value="<?php echo esc_attr($url); ?>"><?php echo esc_html($label . ' – ' . $url); ?></option><?php endforeach; ?></select></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('api_key')); ?></th><td><?php echo esc_html(SubmissionCenter::bing_api_key_status_label()); ?></td></tr>
                </table>
                <?php submit_button(AdminLanguage::text('submit_sitemap_bing'), 'primary'); ?>
            </form>

            <hr style="margin:32px 0;">

            <h2><?php echo esc_html(AdminLanguage::text('indexnow_title')); ?></h2>
            <p><?php echo esc_html(AdminLanguage::text('indexnow_intro')); ?></p>

            <table class="widefat striped" style="max-width:980px;margin-bottom:14px;">
                <tbody>
                    <tr><th><?php echo esc_html(AdminLanguage::text('key_ready')); ?></th><td><?php echo !empty($indexnowKeyCheck['ok']) ? '✅ ' . esc_html(AdminLanguage::text('yes')) : '❌ ' . esc_html(AdminLanguage::text('no')); ?></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('key_location')); ?></th><td><a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url(SubmissionCenter::indexnow_key_location()); ?>"><code><?php echo esc_html(SubmissionCenter::indexnow_key_location()); ?></code></a></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('last_status')); ?></th><td><?php echo esc_html((string)($indexnow['message'] ?? AdminLanguage::text('not_submitted_yet'))); ?></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('last_http_code')); ?></th><td><?php echo esc_html((string)($indexnow['code'] ?? '-')); ?></td></tr>
                    <tr><th><?php echo esc_html(AdminLanguage::text('last_time')); ?></th><td><?php echo esc_html((string)($indexnow['time'] ?? '-')); ?></td></tr>
                </tbody>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin:0 12px 18px 0;">
                <?php wp_nonce_field('aist_verify_indexnow'); ?>
                <input type="hidden" name="action" value="aist_verify_indexnow">
                <?php submit_button(AdminLanguage::text('verify_public_indexnow_key'), 'secondary', 'submit', false); ?>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:980px;">
                <?php wp_nonce_field('aist_submit_indexnow'); ?>
                <input type="hidden" name="action" value="aist_submit_indexnow">
                <table class="widefat striped">
                    <thead><tr><th style="width:42px;"><?php echo esc_html(AdminLanguage::text('submit')); ?></th><th><?php echo esc_html(AdminLanguage::text('file')); ?></th><th>URL</th></tr></thead>
                    <tbody>
                    <?php if (empty($indexnowChoices)): ?>
                        <tr><td colspan="3"><?php echo esc_html(AdminLanguage::text('no_generated_ai_files')); ?></td></tr>
                    <?php else: foreach ($indexnowChoices as $url => $label): ?>
                        <tr>
                            <td><input type="checkbox" name="indexnow_urls[]" value="<?php echo esc_attr($url); ?>" checked></td>
                            <td><?php echo esc_html($label); ?></td>
                            <td><a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url($url); ?>"><code><?php echo esc_html($url); ?></code></a></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
                <?php submit_button(AdminLanguage::text('submit_selected_indexnow'), 'primary', 'submit', true); ?>
            </form>

            <h2><?php echo esc_html(AdminLanguage::text('large_sitemap_splitting')); ?></h2>
            <p><?php echo esc_html(AdminLanguage::text('current_limit')); ?>: <strong><?php echo esc_html((string)LargeSitemaps::urls_per_file()); ?> URL</strong> <?php echo esc_html(AdminLanguage::text('per_part')); ?>.</p>
            <table class="widefat striped" style="max-width:980px;">
                <thead><tr><th><?php echo esc_html(AdminLanguage::text('sitemap')); ?></th><th><?php echo esc_html(AdminLanguage::text('mode')); ?></th><th>URL</th><th><?php echo esc_html(AdminLanguage::text('parts')); ?></th><th><?php echo esc_html(AdminLanguage::text('generated')); ?></th></tr></thead>
                <tbody>
                <?php if (empty($reports)): ?><tr><td colspan="5"><?php echo esc_html(AdminLanguage::text('no_data_generate')); ?></td></tr><?php else: foreach ($reports as $file => $row): ?>
                    <tr><td><code><?php echo esc_html((string)$file); ?></code></td><td><?php echo esc_html((string)($row['mode'] ?? '')); ?></td><td><?php echo esc_html((string)($row['urls'] ?? 0)); ?></td><td><?php echo esc_html((string)count((array)($row['parts'] ?? []))); ?></td><td><?php echo esc_html((string)($row['generated_at'] ?? '')); ?></td></tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function export_health_page(): void
    {
        $report = ExportHealth::report();
        $summary = $report['summary'];
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('damaged_exports_check')); ?></h1>
            <p><?php echo esc_html(AdminLanguage::text('checked')); ?>: <strong><?php echo esc_html((string)$summary['checked']); ?></strong>, <?php echo esc_html(AdminLanguage::text('ok_count')); ?>: <strong><?php echo esc_html((string)$summary['ok']); ?></strong>, <?php echo esc_html(AdminLanguage::text('errors_count')); ?>: <strong><?php echo esc_html((string)$summary['failed']); ?></strong>.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:16px;">
                <?php wp_nonce_field('aist_validate_exports'); ?>
                <input type="hidden" name="action" value="aist_validate_exports">
                <?php submit_button(AdminLanguage::text('run_check_again'), 'secondary', 'submit', false); ?>
            </form>
            <table class="widefat striped">
                <thead><tr><th><?php echo esc_html(AdminLanguage::text('file')); ?></th><th><?php echo esc_html(AdminLanguage::text('type')); ?></th><th><?php echo esc_html(AdminLanguage::text('status')); ?></th><th><?php echo esc_html(AdminLanguage::text('structure')); ?></th><th><?php echo esc_html(AdminLanguage::text('items')); ?></th><th><?php echo esc_html(AdminLanguage::text('size')); ?></th><th><?php echo esc_html(AdminLanguage::text('modified')); ?></th><th><?php echo esc_html(AdminLanguage::text('checksum')); ?></th></tr></thead>
                <tbody>
                <?php foreach ($report['rows'] as $row): ?>
                    <tr>
                        <td><a target="_blank" href="<?php echo esc_url($row['url']); ?>"><code><?php echo esc_html($row['file']); ?></code></a></td>
                        <td><?php echo esc_html(strtoupper($row['type'])); ?></td>
                        <td><?php echo $row['ok'] ? '✅ OK' : '❌ ' . esc_html(AdminLanguage::text('error')); ?><br><small><?php echo esc_html($row['message']); ?></small></td>
                        <td><?php echo esc_html($row['root'] !== '' ? $row['root'] : '-'); ?></td>
                        <td><?php echo esc_html((string)$row['items']); ?></td>
                        <td><?php echo esc_html($row['size_human']); ?></td>
                        <td><?php echo esc_html($row['modified']); ?></td>
                        <td><code title="<?php echo esc_attr($row['sha256']); ?>"><?php echo esc_html($row['sha256'] !== '' ? substr($row['sha256'], 0, 12) . '…' : '-'); ?></code></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function help_page(): void
    {
        Help::render();
    }

    public function log_page(): void
    {
        $rows = Logger::tail(100);
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(AdminLanguage::text('log')); ?></h1>
            <pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-height:500px;overflow:auto;"><?php echo esc_html(implode("\n", $rows)); ?></pre>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('aist_clear_log'); ?>
                <input type="hidden" name="action" value="aist_clear_log">
                <?php submit_button(AdminLanguage::text('clear_log'), 'delete'); ?>
            </form>
        </div>
        <?php
    }






    public function handle_generate_classic_sitemap(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_generate_classic_sitemap');
        try { ClassicSitemap::generate(); Robots::update_managed_block(false); }
        catch (\Throwable $e) { update_option('aist_last_error', AdminLanguage::text('classic_sitemap_error_prefix') . $e->getMessage()); }
        wp_safe_redirect(admin_url('admin.php?page=aist-classic-sitemap&classic_generated=1'));
        exit;
    }

    public function handle_generate_files(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_generate_files');
        $ok = Generator::generate_all(true);
        wp_safe_redirect(admin_url('admin.php?page=ai-seo-toolkit&generated=' . ($ok ? '1' : 'partial')));
        exit;
    }

    public function handle_clear_cache(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_clear_cache');
        Generator::clear_cache();
        wp_safe_redirect(admin_url('admin.php?page=ai-seo-toolkit&cleared=1'));
        exit;
    }

    public function handle_clear_crawler_stats(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_clear_crawler_stats');
        Detector::clear_stats();
        wp_safe_redirect(admin_url('admin.php?page=aist-crawlers&crawler_stats_cleared=1'));
        exit;
    }

    public function handle_clear_log(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_clear_log');
        Logger::clear();
        wp_safe_redirect(admin_url('admin.php?page=aist-log'));
        exit;
    }


    public function handle_update_robots(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_update_robots');

		// Explicit opt-in only from this verified, privileged admin form.
		$value = isset( $_POST['aist_robots_virtual_opt_in'] )
			&& is_string( $_POST['aist_robots_virtual_opt_in'] )
			? sanitize_text_field( wp_unslash( $_POST['aist_robots_virtual_opt_in'] ) ) : '';
		update_option( 'aist_robots_virtual_opt_in', '1' === $value ? 1 : 0, false );
        Robots::update_managed_block();

        wp_safe_redirect(admin_url('admin.php?page=aist-robots&robots_updated=1'));
        exit;
    }


    public function handle_generate_ai_index_feed(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_generate_ai_index_feed');
		$ok = false;
		try {
			AiIndexFeed::generate_all();
			ExportHealth::report();
			$ok = true;
		} catch ( \Throwable $e ) {
			update_option( 'aist_last_error', $e->getMessage() );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=aist-ai-index-feed&generated=' . ( $ok ? '1' : 'error' ) ) );
        exit;
    }

    public function handle_validate_exports(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_validate_exports');
        ExportHealth::report();
        wp_safe_redirect(admin_url('admin.php?page=aist-export-health&validated=1'));
        exit;
    }

    public function handle_submit_google(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_submit_google');
        $property = $this->post_text('property');
        $sitemap = esc_url_raw($this->post_text('sitemap_url'));
        $token = $this->post_text('access_token');
        update_option('aist_gsc_property', SubmissionCenter::sanitize_property($property), false);
        $result = SubmissionCenter::submit_google($property, $sitemap, $token);
        wp_safe_redirect(admin_url('admin.php?page=aist-submission-center&google_result=' . (!empty($result['ok']) ? 'ok' : 'error')));
        exit;
    }

    public function handle_submit_bing(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_submit_bing');
        $site = esc_url_raw($this->post_text('site_url'));
        $sitemap = esc_url_raw($this->post_text('sitemap_url'));
        update_option('aist_bing_site_url', $site, false);
        $result = SubmissionCenter::submit_bing(SubmissionCenter::bing_api_key(), $site, $sitemap);
        wp_safe_redirect(admin_url('admin.php?page=aist-submission-center&bing_result=' . (!empty($result['ok']) ? 'ok' : 'error')));
        exit;
    }

    public function handle_submit_indexnow(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_submit_indexnow');
        $urls = array_map('esc_url_raw', $this->post_array('indexnow_urls'));
        $result = SubmissionCenter::submit_indexnow($urls);
        wp_safe_redirect(admin_url('admin.php?page=aist-submission-center&indexnow_result=' . (!empty($result['ok']) ? 'ok' : 'error')));
        exit;
    }

    public function handle_verify_indexnow(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_verify_indexnow');
        $result = SubmissionCenter::verify_indexnow_key_file();
        update_option('aist_last_indexnow_submission', $result, false);
        wp_safe_redirect(admin_url('admin.php?page=aist-submission-center&indexnow_verify=' . (!empty($result['ok']) ? 'ok' : 'error')));
        exit;
    }


    public function handle_export_crawler_history(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(AdminLanguage::text('unauthorized')));
        }

        check_admin_referer('aist_export_crawler_history');

        $json = Backup::encode(Backup::payload());
        if ($json === '') {
            wp_die(esc_html(AdminLanguage::text('backup_create_failed')));
        }

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . Backup::current_export_filename() . '"');
        header('X-Content-Type-Options: nosniff');
        Helpers::output_raw((string)$json);
        exit;
    }

    public function handle_create_crawler_backup(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(AdminLanguage::text('unauthorized')));
        }

        check_admin_referer('aist_create_crawler_backup');
        $result = Backup::create_server_backup();

        wp_safe_redirect(
            admin_url(
                'admin.php?page=aist-export-import&crawler_backup='
                . (!empty($result['ok']) ? 'created' : 'failed')
            )
        );
        exit;
    }

    public function handle_download_crawler_backup(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(AdminLanguage::text('unauthorized')));
        }

        check_admin_referer('aist_download_crawler_backup');

        $filename = sanitize_file_name($this->post_text('backup_file'));

        $path = Backup::safe_backup_path($filename);
        if ($path === null) {
            wp_die(esc_html(AdminLanguage::text('backup_not_found')));
        }

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . (string) \AIST\Support\Filesystem::fileSize($path));
        header('X-Content-Type-Options: nosniff');
        Helpers::stream_file($path);
        exit;
    }

    public function handle_export_settings(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_export_settings');

        $json = wp_json_encode(Settings::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename=ai-seo-toolkit-settings.json');
        header('X-Content-Type-Options: nosniff');
        Helpers::output_raw((string)$json);
        exit;
    }

    public function handle_import_settings(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html(AdminLanguage::text('unauthorized')));
        check_admin_referer('aist_import_settings');

        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is verified above; PHP upload metadata is validated field by field before the temporary file is read.
        $upload = isset($_FILES['aist_import_file']) && is_array($_FILES['aist_import_file']) ? $_FILES['aist_import_file'] : [];
        $error = isset($upload['error']) ? absint($upload['error']) : UPLOAD_ERR_NO_FILE;
        $name = isset($upload['name']) ? sanitize_file_name(wp_unslash((string)$upload['name'])) : '';
        // The temporary path is created by PHP; validate it with is_uploaded_file() instead of altering the path.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $tmp = isset($upload['tmp_name']) ? (string)$upload['tmp_name'] : '';

        if ($error === UPLOAD_ERR_NO_FILE || $tmp === '') {
            wp_safe_redirect(admin_url('admin.php?page=aist-export-import&import=missing'));
            exit;
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            wp_safe_redirect(admin_url('admin.php?page=aist-export-import&import=upload'));
            exit;
        }

        $size = isset($upload['size']) ? absint($upload['size']) : (int)\AIST\Support\Filesystem::fileSize($tmp);
        if ($size <= 0 || $size > Settings::MAX_IMPORT_BYTES) {
            wp_safe_redirect(admin_url('admin.php?page=aist-export-import&import=size'));
            exit;
        }

        $fileType = wp_check_filetype($name, ['json' => 'application/json']);
        if ($fileType['ext'] !== 'json') {
            wp_safe_redirect(admin_url('admin.php?page=aist-export-import&import=type'));
            exit;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Validated PHP upload temp file, bounded to 512 KiB.
        $raw = \AIST\Support\Filesystem::readFile($tmp);
        try {
            $payload = is_string($raw) ? json_decode($raw, true, 64, JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException $e) {
            $payload = null;
        }

        if (!is_array($payload) || !Settings::import($payload)) {
            Logger::warning('Settings import rejected.', ['reason' => Settings::last_import_error()]);
            wp_safe_redirect(admin_url('admin.php?page=aist-export-import&import=invalid'));
            exit;
        }

        wp_safe_redirect(admin_url('admin.php?page=aist-export-import&import=success'));
        exit;
    }
}
