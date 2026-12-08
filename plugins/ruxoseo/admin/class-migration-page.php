<?php
/**
 * Migration Admin Page
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

use RuxoSEO\Includes\Migration\Migration_Manager;

if (!defined('ABSPATH')) {
    exit;
}

class Migration_Page
{
    private $manager;

    public function __construct()
    {
        $this->manager = new Migration_Manager();
        add_action('admin_menu', [$this, 'add_menu_page'], 20);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Enqueue migration page scripts on the migration screen only.
     *
     * @param string $hook Current admin page hook suffix.
     * @return void
     */
    public function enqueue_assets($hook)
    {
        if (strpos($hook, 'ruxoseo-migration') === false) {
            return;
        }

        $js_path = RUXOSEO_DIR . 'assets/js/admin-migration-page.js';
        wp_enqueue_script(
            'ruxoseo-migration-page',
            RUXOSEO_URL . 'assets/js/admin-migration-page.js',
            ['jquery'],
            file_exists($js_path) ? filemtime($js_path) : RUXOSEO_VERSION,
            true
        );
        wp_localize_script('ruxoseo-migration-page', 'ruxoseoMigrationData', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('ruxoseo_migration'),
        ]);

        $css_path = RUXOSEO_DIR . 'assets/css/page-migration.css';
        wp_enqueue_style(
            'ruxoseo-migration-page',
            RUXOSEO_URL . 'assets/css/page-migration.css',
            [],
            file_exists($css_path) ? filemtime($css_path) : RUXOSEO_VERSION
        );
    }

    public function add_menu_page()
    {
        add_submenu_page(
            'ruxoseo-dashboard',
            'Migration Center',
            '📥 Import & Migration',
            'manage_options',
            'ruxoseo-migration',
            [$this, 'render']
        );
    }

    public function render()
    {
        $sources = $this->manager->get_sources();
        // Nonce generat la render — nu la enqueue
        $nonce = wp_create_nonce('ruxoseo_migration');
        ?>
        <div class="wrap">
            <h1>📥 Ruxo SEO Migration Center</h1>
            <p style="color:#646970"><?php echo esc_html__('Import SEO data from other plugins without losing your Google rankings. We automatically detect Yoast SEO and RankMath — even if the plugin is no longer active.', 'ruxoseo'); ?></p>
            <hr>

            <?php if (empty($sources)): ?>
                <div class="notice notice-warning inline" style="max-width:700px">
                    <p>
                        <strong>Niciun plugin SEO compatibil detectat.</strong><br>
                        Căutăm date Yoast SEO (<code>_yoast_wpseo_title</code><?php echo esc_html__(') and RankMath (', 'ruxoseo'); ?><code>rank_math_title</code><?php echo esc_html__(') in the database.', 'ruxoseo'); ?><br>
                        <?php echo esc_html__('If you used one of these plugins in the past, their data should be present.', 'ruxoseo'); ?>
                    </p>
                </div>
            <?php else: ?>

                <div class="mseo-migration-grid">
                    <?php foreach ($sources as $key => $source): ?>
                    <div class="mseo-source-card" id="card-<?php echo esc_attr($key); ?>" data-source="<?php echo esc_attr($key); ?>">

                        <!-- Header card -->
                        <div class="mseo-card-header">
                            <span class="mseo-source-icon"><?php echo $key === 'yoast' ? '🟣' : '🟠'; ?></span>
                            <div>
                                <h2><?php echo esc_html($source['name']); ?></h2>
                                <span class="mseo-status-badge" id="badge-<?php echo esc_attr($key); ?>">Nescanat</span>
                            </div>
                        </div>

                        <!-- Ce se importă -->
                        <div class="mseo-import-fields">
                            <strong><?php echo esc_html__('What is imported:', 'ruxoseo'); ?></strong>
                            <div class="mseo-fields-grid">
                                <?php foreach ($source['fields'] as $field): ?>
                                <span class="mseo-field-tag"><?php echo esc_html($field); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Stats după scan -->
                        <div class="mseo-stats-row" id="stats-<?php echo esc_attr($key); ?>" style="display:none">
                            <div class="mseo-stat-box">
                                <span class="mseo-stat-num" id="stat-total-<?php echo esc_attr($key); ?>">0</span>
                                <span class="mseo-stat-lbl">Total elemente</span>
                            </div>
                            <div class="mseo-stat-box">
                                <span class="mseo-stat-num" id="stat-with-title-<?php echo esc_attr($key); ?>">0</span>
                                <span class="mseo-stat-lbl">Cu titlu SEO</span>
                            </div>
                            <div class="mseo-stat-box">
                                <span class="mseo-stat-num" id="stat-with-desc-<?php echo esc_attr($key); ?>">0</span>
                                <span class="mseo-stat-lbl">Cu meta desc.</span>
                            </div>
                            <div class="mseo-stat-box">
                                <span class="mseo-stat-num" id="stat-with-kw-<?php echo esc_attr($key); ?>">0</span>
                                <span class="mseo-stat-lbl">Cu keyword</span>
                            </div>
                            <div class="mseo-stat-box">
                                <span class="mseo-stat-num" id="stat-with-og-<?php echo esc_attr($key); ?>">0</span>
                                <span class="mseo-stat-lbl">Cu OG/Social</span>
                            </div>
                        </div>

                        <!-- Progress bar -->
                        <div class="mseo-progress-wrap" id="progress-<?php echo esc_attr($key); ?>" style="display:none">
                            <div class="mseo-progress-bg">
                                <div class="mseo-progress-fill" id="pbar-<?php echo esc_attr($key); ?>" style="width:0%"></div>
                            </div>
                            <div class="mseo-progress-text" id="ptext-<?php echo esc_attr($key); ?>">0%</div>
                        </div>

                        <!-- Opțiuni + Butoane -->
                        <div class="mseo-actions">
                            <label class="mseo-checkbox-label">
                                <input type="checkbox" class="mseo-overwrite" id="overwrite-<?php echo esc_attr($key); ?>">
                                Suprascrie datele Ruxo SEO existente
                            </label>
                            <div class="mseo-btn-row">
                                <button type="button" class="button button-secondary mseo-btn-scan"
                                    data-source="<?php echo esc_attr($key); ?>"
                                    data-nonce="<?php echo esc_attr($nonce); ?>">
                                    🔍 Scanează Baza de Date
                                </button>
                                <button type="button" class="button button-primary mseo-btn-migrate"
                                    data-source="<?php echo esc_attr($key); ?>"
                                    data-nonce="<?php echo esc_attr($nonce); ?>"
                                    disabled>
                                    <?php echo esc_html__('🚀 Start Migration', 'ruxoseo'); ?>
                                </button>
                            </div>
                        </div>

                        <!-- Log output -->
                        <div class="mseo-log" id="log-<?php echo esc_attr($key); ?>" style="display:none"></div>

                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Info panel -->
                <div class="mseo-info-panel">
                    <h3><?php echo esc_html__('ℹ️ Imported fields', 'ruxoseo'); ?></h3>
                    <table class="widefat fixed" style="max-width:900px">
                        <thead>
                            <tr>
                                <th><?php echo esc_html__('Ruxo SEO Field', 'ruxoseo'); ?></th>
                                <th>Yoast SEO</th>
                                <th>RankMath</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $field_map = [
                                ['Meta Title',            '_yoast_wpseo_title',                 'rank_math_title'],
                                ['Meta Description',      '_yoast_wpseo_metadesc',              'rank_math_description'],
                                ['Focus Keyword',         '_yoast_wpseo_focuskw',               'rank_math_focus_keyword'],
                                ['Canonical URL',         '_yoast_wpseo_canonical',             'rank_math_canonical_url'],
                                ['Robots (noindex)',      '_yoast_wpseo_meta-robots-noindex',   'rank_math_robots'],
                                ['OG Title',              '_yoast_wpseo_opengraph-title',       'rank_math_facebook_title'],
                                ['OG Description',        '_yoast_wpseo_opengraph-description', 'rank_math_facebook_description'],
                                ['OG Image',              '_yoast_wpseo_opengraph-image',       'rank_math_facebook_image'],
                                ['Twitter Title',         '_yoast_wpseo_twitter-title',         'rank_math_twitter_title'],
                                ['Twitter Description',   '_yoast_wpseo_twitter-description',   'rank_math_twitter_description'],
                                ['Twitter Image',         '_yoast_wpseo_twitter-image',         'rank_math_twitter_image'],
                                ['Twitter Card Type',     '_yoast_wpseo_twitter-card-type',     'rank_math_twitter_card_type'],
                                ['OG Image ID',           '_yoast_wpseo_opengraph-image-id',    'rank_math_facebook_image_id'],
                                ['Breadcrumb Title',      '_yoast_wpseo_bctitle',               'rank_math_breadcrumb_title'],
                                ['Schema (articol)',      '_yoast_wpseo_schema_articletype',    'rank_math_schema_Article'],
                                ['Cornerstone',           '_yoast_wpseo_is_cornerstone',        'rank_math_pillar_content'],
                                ['SEO Score',             '_yoast_wpseo_linkdex',               'rank_math_seo_score'],
                            ];
                            foreach ($field_map as $row):
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html($row[0]); ?></strong></td>
                                <td><code style="font-size:10px"><?php echo esc_html($row[1]); ?></code></td>
                                <td><code style="font-size:10px"><?php echo esc_html($row[2]); ?></code></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>
        </div>

        
        <?php
    }
}
