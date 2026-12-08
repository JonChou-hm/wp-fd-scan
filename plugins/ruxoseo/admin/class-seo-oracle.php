<?php
/**
 * AI SEO Oracle
 *
 * Analizează datele din Google Search Console și generează recomandări
 * personalizate cu AI pentru a crește pozițiile în Google.
 *
 * Sub-features:
 *  - Keyword Opportunities    — cuvinte cheie cu potențial ridicat
 *  - Ranking Boost            — pagini aproape de top 3/10 care pot urca rapid
 *  - Content Improvements     — îmbunătățiri de conținut per pagină/categorie
 *  - Internal Linking Ideas   — oportunități de linkuri interne
 *  - Quick Wins               — acțiuni cu impact imediat
 *  - Schema Opportunities     — pagini fără schema structurată
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

use RuxoSEO\API\Google_Search_Console;
use RuxoSEO\API\AI_Factory;

if (!defined('ABSPATH')) {
    exit;
}

class SEO_Oracle
{
    /** @var Google_Search_Console */
    private $gsc;

    /** @var object AI provider */
    private $ai;

    /** @var bool GSC connected */
    private $gsc_connected;

    public function __construct()
    {
        $this->gsc           = new Google_Search_Console();
        $this->gsc_connected = $this->gsc->is_connected();

        add_action('wp_ajax_ruxoseo_oracle_generate', [$this, 'ajax_generate']);
        add_action('wp_ajax_ruxoseo_oracle_clear',    [$this, 'ajax_clear_cache']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RENDER
    // ─────────────────────────────────────────────────────────────────────────

    public function render()
    {
        $nonce          = wp_create_nonce('ruxoseo_oracle');
        $gsc_connected  = $this->gsc_connected;
        $ai_configured  = !empty(get_option('ruxoseo_api_key')) || !empty(get_option('ruxoseo_gemini_key'));
        $ai_provider    = get_option('ruxoseo_ai_provider', 'openai');
        $cached         = get_transient('ruxoseo_oracle_recommendations');
        $has_cache      = !empty($cached);
        ?>
        <div class="wrap mseo-oracle-wrap">

            <!-- ── HEADER ──────────────────────────────────────────────────── -->
            <div class="mseo-oracle-header">
                <div class="mseo-oracle-title">
                    <div class="mseo-oracle-icon">🔮</div>
                    <div>
                        <h1>AI SEO Oracle</h1>
                        <p><?php echo esc_html__('Personalized recommendations based on real data from Google Search Console', 'ruxoseo'); ?></p>
                    </div>
                </div>
                <div class="mseo-oracle-actions">
                    <?php if ($has_cache): ?>
                    <span class="mseo-cache-age">
                        Generat <?php echo esc_html(human_time_diff($cached['generated_at'], time())); ?> în urmă
                    </span>
                    <button class="button button-small" id="oracle-clear-btn"><?php echo esc_html__('🗑 Clear cache', 'ruxoseo'); ?></button>
                    <?php endif; ?>
                    <button class="button button-primary button-large" id="oracle-generate-btn"
                        <?php echo (!$ai_configured) ? 'disabled title="Configure the AI API Key in Settings"' : ''; ?>>
                        ✨ <?php echo $has_cache ? 'Regenerează Recomandări' : 'Generează Recomandări AI'; ?>
                    </button>
                </div>
            </div>

            <!-- ── STATUS CHECKS ───────────────────────────────────────────── -->
            <?php if (!$gsc_connected || !$ai_configured): ?>
            <div class="mseo-oracle-requirements">
                <h3><?php echo esc_html__('⚙️ Requirements', 'ruxoseo'); ?></h3>
                <div class="mseo-req-grid">
                    <div class="mseo-req-item <?php echo $gsc_connected ? 'ok' : 'missing'; ?>">
                        <span class="mseo-req-icon"><?php echo $gsc_connected ? '✅' : '❌'; ?></span>
                        <div>
                            <strong>Google Search Console</strong>
                            <p><?php echo $gsc_connected
                                ? 'Conectat — date disponibile'
                                : 'Neconectat — Oracle va folosi datele din site, fără GSC'; ?>
                            </p>
                            <?php if (!$gsc_connected): ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=ruxoseo-settings')); ?>" class="button button-small"><?php echo esc_html__('Connect →', 'ruxoseo'); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="mseo-req-item <?php echo $ai_configured ? 'ok' : 'missing'; ?>">
                        <span class="mseo-req-icon"><?php echo $ai_configured ? '✅' : '❌'; ?></span>
                        <div>
                            <strong>AI Provider (<?php echo $ai_provider === 'gemini' ? 'Google Gemini' : 'OpenAI'; ?>)</strong>
                            <p><?php echo $ai_configured
                                ? 'API Key configurat'
                                : 'API Key lipsă — necesar pentru generarea recomandărilor'; ?>
                            </p>
                            <?php if (!$ai_configured): ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=ruxoseo-settings')); ?>" class="button button-small"><?php echo esc_html__('Configure →', 'ruxoseo'); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- ── LOADING STATE ───────────────────────────────────────────── -->
            <div id="oracle-loading" style="display:none" class="mseo-oracle-loading">
                <div class="mseo-oracle-spinner"></div>
                <div class="mseo-oracle-loading-text">
                    <h3 id="oracle-loading-title">🔍 Analizez datele GSC...</h3>
                    <p id="oracle-loading-desc">Se preiau datele din Search Console</p>
                    <div class="mseo-oracle-progress">
                        <div class="mseo-oracle-progress-fill" id="oracle-progress-fill"></div>
                    </div>
                </div>
            </div>

            <!-- ── TABS ────────────────────────────────────────────────────── -->
            <div id="oracle-content" style="<?php echo $has_cache ? '' : 'display:none'; ?>">

                <div class="mseo-oracle-tabs">
                    <button class="mseo-oracle-tab active" data-tab="keyword-opportunities">
                        🎯 Keyword Opportunities
                    </button>
                    <button class="mseo-oracle-tab" data-tab="ranking-boost">
                        🚀 Ranking Boost
                    </button>
                    <button class="mseo-oracle-tab" data-tab="content-improvements">
                        ✍️ Content Improvements
                    </button>
                    <button class="mseo-oracle-tab" data-tab="internal-linking">
                        🔗 Internal Linking
                    </button>
                    <button class="mseo-oracle-tab" data-tab="quick-wins">
                        ⚡ Quick Wins
                    </button>
                    <button class="mseo-oracle-tab" data-tab="schema-opportunities">
                        📋 Schema & Technical
                    </button>
                </div>

                <!-- Tab panels — populated by JS -->
                <div id="tab-keyword-opportunities"  class="mseo-oracle-panel active"></div>
                <div id="tab-ranking-boost"          class="mseo-oracle-panel" style="display:none"></div>
                <div id="tab-content-improvements"   class="mseo-oracle-panel" style="display:none"></div>
                <div id="tab-internal-linking"       class="mseo-oracle-panel" style="display:none">
                    <div class="mseo-section-intro">
                        <h3><?php echo esc_html__('🔗 AI Internal Links (Link Whisperer)', 'ruxoseo'); ?></h3>
                        <p><?php echo esc_html__('Scan the site content to find keywords that can be turned into links to relevant pages.', 'ruxoseo'); ?></p>
                        <button type="button" class="button button-primary" id="mseo-lw-scan-btn"><?php echo esc_html__('🔍 Scan Linking Opportunities', 'ruxoseo'); ?></button>
                        <span class="spinner" id="mseo-lw-spinner" style="float:none; vertical-align:middle;"></span>
                    </div>
                    
                    <div id="mseo-lw-results" style="margin-top:20px;">
                        <div class="mseo-oracle-empty-small">
                            <span>🔗</span>
                            <p><?php echo esc_html__('Click the scan button to find opportunities in the site content.', 'ruxoseo'); ?></p>
                        </div>
                    </div>
                </div>
                <div id="tab-quick-wins"             class="mseo-oracle-panel" style="display:none"></div>
                <div id="tab-schema-opportunities"   class="mseo-oracle-panel" style="display:none"></div>

            </div><!-- #oracle-content -->

            <!-- ── EMPTY STATE ─────────────────────────────────────────────── -->
            <div id="oracle-empty" style="<?php echo $has_cache ? 'display:none' : ''; ?>" class="mseo-oracle-empty">
                <div class="mseo-oracle-empty-icon">🔮</div>
                <h2>Oracle-ul este gata</h2>
                <p><?php echo esc_html__('Click', 'ruxoseo'); ?> <strong><?php echo esc_html__('Generate AI Recommendations', 'ruxoseo'); ?></strong> <?php echo esc_html__('to receive a complete report of SEO opportunities based on your real data.', 'ruxoseo'); ?></p>
                <ul class="mseo-oracle-features-list">
                    <li>🎯 <strong>Keyword Opportunities</strong> <?php echo esc_html__('— high-volume, low-competition keywords', 'ruxoseo'); ?></li>
                    <li>🚀 <strong>Ranking Boost</strong> <?php echo esc_html__('— pages in positions 4-20 that can climb quickly', 'ruxoseo'); ?></li>
                    <li>✍️ <strong>Content Improvements</strong> <?php echo esc_html__('— specific content suggestions per page', 'ruxoseo'); ?></li>
                    <li>🔗 <strong>Internal Linking</strong> <?php echo esc_html__('— internal linking opportunities to distribute authority', 'ruxoseo'); ?></li>
                    <li>⚡ <strong>Quick Wins</strong> <?php echo esc_html__('— actions with immediate impact (CTR, titles, meta)', 'ruxoseo'); ?></li>
                    <li>📋 <strong>Schema & Technical</strong> <?php echo esc_html__('— pages without rich snippets and technical issues', 'ruxoseo'); ?></li>
                </ul>
                <?php if ($ai_configured): ?>
                <button class="button button-primary button-large" id="oracle-generate-btn-2">
                    <?php echo esc_html__('✨ Generate Recommendations Now', 'ruxoseo'); ?>
                </button>
                <?php endif; ?>
            </div>

        </div><!-- .mseo-oracle-wrap -->

        <?php $this->render_styles(); ?>

        <?php
        wp_enqueue_script(
            'ruxoseo-seo-oracle',
            RUXOSEO_URL . 'assets/js/admin-seo-oracle.js',
            ['jquery'],
            RUXOSEO_VERSION,
            true
        );

        wp_localize_script('ruxoseo-seo-oracle', 'ruxoseoOracleData', [
            'nonce' => $nonce,
            'ajaxurl' => admin_url('admin-ajax.php'),
            'has_cache' => $has_cache,
            'cached_data' => $has_cache ? $cached['data'] : null
        ]);
        ?>
        <?php
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AJAX: Generate recommendations
    // ─────────────────────────────────────────────────────────────────────────

    public function ajax_generate()
    {
        check_ajax_referer('ruxoseo_oracle', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        if (function_exists('set_time_limit')) set_time_limit(180);
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged

        try {
            $this->ai = AI_Factory::get_provider();

            // ── Colectare date ──────────────────────────────────────────────
            $gsc_data    = $this->collect_gsc_data();
            $site_data   = $this->collect_site_data();

            // ── Generare recomandări ────────────────────────────────────────
            $recommendations = [
                'keyword_opportunities'  => $this->generate_keyword_opportunities($gsc_data, $site_data),
                'ranking_boost'          => $this->generate_ranking_boost($gsc_data, $site_data),
                'content_improvements'   => $this->generate_content_improvements($gsc_data, $site_data),
                'internal_linking'       => $this->generate_internal_linking($site_data),
                'quick_wins'             => $this->generate_quick_wins($gsc_data, $site_data),
                'schema_opportunities'   => $this->generate_schema_opportunities($site_data),
            ];

            // ── Cache 12h ───────────────────────────────────────────────────
            $cache_data = [
                'generated_at' => time(),
                'data'         => $recommendations,
            ];
            set_transient('ruxoseo_oracle_recommendations', $cache_data, 12 * HOUR_IN_SECONDS);

            wp_send_json_success($recommendations);

        } catch (\Exception $e) {
            wp_send_json_error('Eroare generare Oracle: ' . $e->getMessage());
        }
    }

    public function ajax_clear_cache()
    {
        check_ajax_referer('ruxoseo_oracle', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error();
        delete_transient('ruxoseo_oracle_recommendations');
        wp_send_json_success();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DATA COLLECTION
    // ─────────────────────────────────────────────────────────────────────────

    private function collect_gsc_data()
    {
        if (!$this->gsc_connected) {
            return ['available' => false, 'queries' => [], 'pages' => []];
        }

        $end   = gmdate('Y-m-d', strtotime('-2 days'));
        $start = gmdate('Y-m-d', strtotime('-90 days'));

        // Top queries
        $q = $this->gsc->get_search_analytics([
            'startDate'  => $start,
            'endDate'    => $end,
            'dimensions' => ['query'],
            'rowLimit'   => 200,
        ]);

        // Top pages
        $p = $this->gsc->get_search_analytics([
            'startDate'  => $start,
            'endDate'    => $end,
            'dimensions' => ['page'],
            'rowLimit'   => 100,
        ]);

        // Query + Page combined (pentru ranking boost)
        $qp = $this->gsc->get_search_analytics([
            'startDate'  => $start,
            'endDate'    => $end,
            'dimensions' => ['query', 'page'],
            'rowLimit'   => 500,
        ]);

        return [
            'available'    => true,
            'queries'      => $q['success']  ? $q['data']  : [],
            'pages'        => $p['success']  ? $p['data']  : [],
            'query_pages'  => $qp['success'] ? $qp['data'] : [],
            'period'       => ['start' => $start, 'end' => $end],
        ];
    }

    private function collect_site_data()
    {
        global $wpdb;

        // Produse
        $products = get_posts([
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => 50,
            'orderby'        => 'modified',
            'order'          => 'DESC',
        ]);

        // Categorii
        $categories = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'number'     => 30,
            'orderby'    => 'count',
            'order'      => 'DESC',
        ]);

        // Produse fără meta SEO
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $no_title = (int) $wpdb->get_var(
            "SELECT COUNT(p.ID) FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_ruxoseo_title'
             WHERE p.post_type = 'product' AND p.post_status = 'publish'
             AND (pm.meta_value IS NULL OR pm.meta_value = '')"
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $no_desc = (int) $wpdb->get_var(
            "SELECT COUNT(p.ID) FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_ruxoseo_description'
             WHERE p.post_type = 'product' AND p.post_status = 'publish'
             AND (pm.meta_value IS NULL OR pm.meta_value = '')"
        );

        // Produse fără imagine
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $no_image = (int) $wpdb->get_var(
            "SELECT COUNT(p.ID) FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_thumbnail_id'
             WHERE p.post_type = 'product' AND p.post_status = 'publish'
             AND (pm.meta_value IS NULL OR pm.meta_value = '')"
        );

        $total_products = wp_count_posts('product')->publish;

        return [
            'site_name'      => get_bloginfo('name'),
            'site_url'       => home_url('/'),
            'store_context'  => get_option('ruxoseo_store_context', ''),
            'products'       => $products,
            'categories'     => is_wp_error($categories) ? [] : $categories,
            'total_products' => $total_products,
            'no_seo_title'   => $no_title,
            'no_seo_desc'    => $no_desc,
            'no_image'       => $no_image,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GENERATORS
    // ─────────────────────────────────────────────────────────────────────────

    private function generate_keyword_opportunities($gsc, $site)
    {
        $opportunities = [];

        if ($gsc['available'] && !empty($gsc['queries'])) {
            // Filtrăm: impresii > 50, CTR < 3%, poziție > 5
            $candidates = array_filter($gsc['queries'], function($r) {
                return $r['impressions'] > 50 && $r['ctr'] < 0.03 && $r['position'] > 5;
            });

            // Sortăm după impresii desc
            usort($candidates, fn($a, $b) => $b['impressions'] - $a['impressions']);

            $top = array_slice($candidates, 0, 10);

            if (!empty($top)) {
                // Construim prompt pentru AI
                $kw_list = implode("\n", array_map(function($r) {
                    return "- \"{$r['keys'][0]}\": {$r['impressions']} impresii, CTR " . round($r['ctr']*100,1) . "%, poziție " . round($r['position'],1);
                }, $top));

                $site_ctx = !empty($site['store_context']) ? "\nContext magazin: {$site['store_context']}" : '';

                $prompt = "Ești expert SEO pentru ecommerce.{$site_ctx}\n\n"
                    . "Analizează aceste cuvinte cheie din Google Search Console care au impresii mari dar CTR mic:\n"
                    . $kw_list . "\n\n"
                    . "Pentru fiecare cuvânt cheie, identifică:\n"
                    . "1. De ce are CTR scăzut (titlu neatractiv, meta desc lipsă, poziție sub fold etc.)\n"
                    . "2. O acțiune concretă pentru a crește CTR-ul și pozița\n"
                    . "Răspunde EXCLUSIV JSON valid, fără markdown:\n"
                    . '{"opportunities":[{"keyword":"","impressions":0,"clicks":0,"position":0,"ctr":"","urgency":"high|medium|low","analysis":"","action":""}]}';

                $result = $this->ai->call_with_retry($prompt);

                if ($result['success']) {
                    $parsed = $this->parse_json($result['content']);
                    if (!empty($parsed['opportunities'])) {
                        // Merge cu datele GSC reale
                        foreach ($parsed['opportunities'] as $i => $opp) {
                            $gsc_row = $top[$i] ?? null;
                            if ($gsc_row) {
                                $opp['impressions'] = $gsc_row['impressions'];
                                $opp['clicks']      = $gsc_row['clicks'];
                                $opp['position']    = round($gsc_row['position'], 1);
                                $opp['ctr']         = round($gsc_row['ctr'] * 100, 2) . '%';
                                $opp['keyword']     = $gsc_row['keys'][0];

                                // Găsim pagina asociată
                                $this->enrich_with_page($opp, $gsc['query_pages']);
                            }
                            $opportunities[] = $opp;
                        }
                    }
                }
            }
        }

        // Fallback fără GSC — analizăm categoriile
        if (empty($opportunities) && !empty($site['categories'])) {
            foreach (array_slice($site['categories'], 0, 5) as $cat) {
                $opportunities[] = [
                    'keyword'   => $cat->name,
                    'urgency'   => 'medium',
                    'analysis'  => "Categoria \"{$cat->name}\" cu {$cat->count} produse poate fi optimizată pentru cuvinte cheie specifice.",
                    'action'    => "Adaugă o descriere detaliată de 300+ cuvinte pentru categoria \"{$cat->name}\" cu keyword-uri relevante.",
                ];
            }
        }

        return $opportunities;
    }

    private function generate_ranking_boost($gsc, $site)
    {
        $boosts = [];

        if (!$gsc['available'] || empty($gsc['query_pages'])) {
            // Fallback: produse fără SEO
            foreach (array_slice($site['products'], 0, 8) as $p) {
                $title   = get_post_meta($p->ID, '_ruxoseo_title', true);
                $has_seo = !empty($title);
                if (!$has_seo) {
                    $boosts[] = [
                        'page'        => get_permalink($p->ID),
                        'page_title'  => $p->post_title,
                        'keyword'     => mb_strtolower($p->post_title),
                        'position'    => null,
                        'impressions' => null,
                        'potential'   => 'high',
                        'edit_url'    => get_edit_post_link($p->ID),
                        'actions'     => [
                            'Generează meta title SEO optimizat cu Ruxo SEO',
                            'Adaugă meta description cu call-to-action',
                            'Completează descrierea lungă a produsului',
                        ],
                    ];
                }
            }
            return $boosts;
        }

        // Pagini pe poziția 4-20 cu impresii semnificative
        $candidates = array_filter($gsc['query_pages'], function($r) {
            return $r['position'] >= 4 && $r['position'] <= 20 && $r['impressions'] >= 20;
        });
        usort($candidates, fn($a,$b) => $b['impressions'] - $a['impressions']);
        $top = array_slice($candidates, 0, 15);

        foreach ($top as $row) {
            $page_url  = $row['keys'][1] ?? '';
            $keyword   = $row['keys'][0] ?? '';
            $post_id   = url_to_postid($page_url);
            $post_title= $post_id ? get_the_title($post_id) : basename($page_url);
            $edit_url  = $post_id ? get_edit_post_link($post_id) : '';

            $pos      = round($row['position'], 1);
            $potential= $pos <= 10 ? 'high' : ($pos <= 15 ? 'medium' : 'low');

            // Acțiuni bazate pe poziție
            $actions = $this->get_boost_actions($pos, $keyword, $post_id);

            $boosts[] = [
                'page'        => $page_url,
                'page_title'  => $post_title,
                'keyword'     => $keyword,
                'position'    => $pos,
                'impressions' => $row['impressions'],
                'clicks'      => $row['clicks'],
                'potential'   => $potential,
                'edit_url'    => $edit_url,
                'actions'     => $actions,
            ];
        }

        return $boosts;
    }

    private function generate_content_improvements($gsc, $site)
    {
        $improvements = [];

        // Categorii fără descriere
        foreach (array_slice($site['categories'], 0, 5) as $cat) {
            $desc = term_description($cat->term_id);
            $desc_plain = wp_strip_all_tags($desc);

            if (strlen($desc_plain) < 100) {
                $edit_url = admin_url('term.php?taxonomy=product_cat&tag_ID=' . $cat->term_id);
                $improvements[] = [
                    'type'       => 'category',
                    'page_title' => 'Categoria: ' . $cat->name,
                    'edit_url'   => $edit_url,
                    'issue'      => "Categoria \"{$cat->name}\" nu are descriere sau are mai puțin de 100 de caractere.",
                    'suggestion' => "Adaugă o descriere de 200-400 cuvinte pentru categoria \"{$cat->name}\" care să includă: ce produse conține, pentru cine sunt potrivite, beneficii cheie și cuvinte cheie relevante.",
                    'example'    => "Ex: \"Categoria {$cat->name} include {$cat->count} produse special selectate pentru... Aceste produse sunt ideale pentru...\"",
                    'impact'     => 4,
                    'effort'     => 'low',
                ];
            }
        }

        // Produse cu descriere scurtă
        foreach (array_slice($site['products'], 0, 8) as $prod) {
            $long_desc   = wp_strip_all_tags($prod->post_content);
            $short_desc  = wp_strip_all_tags(get_post_meta($prod->ID, '_product_short_description', true) ?: '');
            $seo_long    = wp_strip_all_tags(get_post_meta($prod->ID, '_ruxoseo_long_desc', true) ?: '');

            $best_desc = !empty($seo_long) ? $seo_long : $long_desc;
            $wc = str_word_count($best_desc);

            if ($wc < 150) {
                $improvements[] = [
                    'type'       => 'product',
                    'page_title' => $prod->post_title,
                    'edit_url'   => get_edit_post_link($prod->ID),
                    'issue'      => "Descrierea produsului are doar {$wc} cuvinte — Google preferă descrieri de minim 300 cuvinte.",
                    'suggestion' => "Extinde descrierea cu: specificații tehnice detaliate, beneficii concrete, caz de utilizare ideal, comparație cu alternative, întrebări frecvente.",
                    'impact'     => 4,
                    'effort'     => 'medium',
                ];
            }
        }

        // Dacă avem date GSC, adăugăm recomandări bazate pe pagini cu CTR scăzut
        if ($gsc['available'] && !empty($gsc['pages'])) {
            $low_ctr_pages = array_filter($gsc['pages'], function($r) {
                return $r['impressions'] > 100 && $r['ctr'] < 0.02;
            });
            usort($low_ctr_pages, fn($a,$b) => $b['impressions'] - $a['impressions']);

            foreach (array_slice($low_ctr_pages, 0, 4) as $row) {
                $page_url  = $row['keys'][0];
                $post_id   = url_to_postid($page_url);
                if (!$post_id) continue;

                $title_tag = get_post_meta($post_id, '_ruxoseo_title', true) ?: get_the_title($post_id);
                $meta_desc = get_post_meta($post_id, '_ruxoseo_description', true);

                if (empty($meta_desc)) {
                    $improvements[] = [
                        'type'       => get_post_type($post_id),
                        'page_title' => get_the_title($post_id),
                        'edit_url'   => get_edit_post_link($post_id),
                        'issue'      => "CTR de " . round($row['ctr']*100, 1) . "% la " . $row['impressions'] . " impresii — meta description lipsă.",
                        'suggestion' => "Adaugă o meta description de 140-160 caractere cu: beneficiul principal, call-to-action clar și cuvântul cheie relevant.",
                        'impact'     => 5,
                        'effort'     => 'low',
                    ];
                }
            }
        }

        // AI pentru sugestii de conținut dacă avem categorii și AI disponibil
        if (!empty($site['categories']) && $this->ai) {
            $cat_list = implode(', ', array_map(fn($c) => $c->name, array_slice($site['categories'], 0, 5)));
            $ctx = get_option('ruxoseo_store_context', '');
            $prompt = "Ești expert SEO pentru ecommerce. Context: {$ctx}\n"
                . "Magazinul are categoriile: {$cat_list}\n"
                . "Sugerează 3 îmbunătățiri specifice de conținut pentru a crește traficul organic:\n"
                . "Răspunde EXCLUSIV JSON valid:\n"
                . '{"improvements":[{"type":"category|product|page","page_title":"","issue":"","suggestion":"","example":"","impact":1-5,"effort":"low|medium|high"}]}';

            $r = $this->ai->call_with_retry($prompt);
            if ($r['success']) {
                $parsed = $this->parse_json($r['content']);
                if (!empty($parsed['improvements'])) {
                    foreach ($parsed['improvements'] as $imp) {
                        $improvements[] = $imp;
                    }
                }
            }
        }

        return array_slice($improvements, 0, 12);
    }

    private function generate_internal_linking($site)
    {
        $links = [];

        if (empty($site['categories']) || empty($site['products'])) {
            return $links;
        }

        $categories = $site['categories'];
        $products   = $site['products'];

        // Construim prompt AI pentru internal linking
        $cat_list = implode(', ', array_map(fn($c) => $c->name . '(' . $c->count . ' produse)', array_slice($categories, 0, 8)));
        $prod_list = implode(', ', array_map(fn($p) => $p->post_title, array_slice($products, 0, 10)));
        $ctx = get_option('ruxoseo_store_context', '');

        $prompt = "Ești expert SEO. Context magazin: {$ctx}\n"
            . "Categorii principale: {$cat_list}\n"
            . "Produse reprezentative: {$prod_list}\n\n"
            . "Identifică 8 oportunități de internal linking strategic care să:\n"
            . "1. Distribuie autoritate spre paginile importante\n"
            . "2. Ajute utilizatorii să navigheze natural\n"
            . "3. Conecteze produse complementare\n\n"
            . "Răspunde EXCLUSIV JSON valid:\n"
            . '{"links":[{"source_title":"","target_title":"","anchor_text":"","reason":""}]}';

        if ($this->ai) {
            $result = $this->ai->call_with_retry($prompt);
            if ($result['success']) {
                $parsed = $this->parse_json($result['content']);
                if (!empty($parsed['links'])) {
                    foreach ($parsed['links'] as $link) {
                        // Încearcă să găsim edit URL-urile
                        $source_id = $this->find_post_by_title($link['source_title'] ?? '');
                        $target_id = $this->find_post_by_title($link['target_title'] ?? '');

                        $link['source_edit'] = $source_id ? get_edit_post_link($source_id) : '';
                        $link['target_url']  = $target_id ? get_permalink($target_id) : '';
                        $links[] = $link;
                    }
                }
            }
        }

        // Fallback: linking categorii → produse populare
        if (empty($links)) {
            foreach (array_slice($categories, 0, 4) as $cat) {
                $cat_products = get_posts([
                    'post_type'      => 'product',
                    'posts_per_page' => 1,
                    'tax_query'      => [['taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $cat->term_id]], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                    'orderby'        => 'meta_value_num',
                    'meta_key'       => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                ]);
                if (!empty($cat_products)) {
                    $prod = $cat_products[0];
                    $links[] = [
                        'source_title' => 'Categoria: ' . $cat->name,
                        'target_title' => $prod->post_title,
                        'anchor_text'  => mb_strtolower($prod->post_title),
                        'reason'       => "Linkuiește cel mai popular produs din categorie pentru a distribui autoritatea și a crește vizibilitatea produsului.",
                        'source_edit'  => admin_url('term.php?taxonomy=product_cat&tag_ID=' . $cat->term_id),
                    ];
                }
            }
        }

        return $links;
    }

    private function generate_quick_wins($gsc, $site)
    {
        $wins = [];

        // 1. Produse fără meta title
        if ($site['no_seo_title'] > 0) {
            $wins[] = [
                'title'         => "Generează meta titluri pentru {$site['no_seo_title']} produse",
                'description'   => "Produsele fără meta title SEO folosesc numele produsului ca titlu — de obicei neoptimizat pentru căutare.",
                'how_to'        => "Mergi la Produse → selectează → Bulk Actions → Generează SEO",
                'impact'        => 'high',
                'time_estimate' => '5 min (bulk)',
                'edit_url'      => admin_url('edit.php?post_type=product'),
            ];
        }

        // 2. Produse fără meta description
        if ($site['no_seo_desc'] > 0) {
            $wins[] = [
                'title'         => "Adaugă meta descriptions pentru {$site['no_seo_desc']} produse",
                'description'   => "Meta description apare în rezultatele Google. Fără ea, Google extrage text aleatoriu — CTR scăzut.",
                'how_to'        => "Folosește generatorul bulk Ruxo SEO sau completează manual pentru produsele prioritare.",
                'impact'        => 'high',
                'time_estimate' => '10 min (bulk AI)',
                'edit_url'      => admin_url('edit.php?post_type=product'),
            ];
        }

        // 3. Produse fără imagine
        if ($site['no_image'] > 0) {
            $wins[] = [
                'title'         => "Adaugă imagini la {$site['no_image']} produse",
                'description'   => "Produsele fără imagine sunt excluse din Google Shopping și au performanță slabă în organic.",
                'impact'        => 'high',
                'time_estimate' => '30+ min',
                'edit_url'      => admin_url('edit.php?post_type=product'),
            ];
        }

        // 4. Categorii fără descriere SEO
        $cats_no_desc = array_filter($site['categories'], function($cat) {
            return strlen(wp_strip_all_tags(term_description($cat->term_id))) < 50;
        });
        if (!empty($cats_no_desc)) {
            $wins[] = [
                'title'         => count($cats_no_desc) . " categorii fără descriere SEO",
                'description'   => "Paginile de categorii cu descrieri bune rankează cu până la 3 poziții mai sus decât cele goale.",
                'how_to'        => "Mergi la Produse → Categorii → editează fiecare categorie și adaugă o descriere de 200+ cuvinte.",
                'impact'        => 'high',
                'time_estimate' => '15 min/categorie',
                'edit_url'      => admin_url('edit-tags.php?taxonomy=product_cat&post_type=product'),
            ];
        }

        // 5. GSC-based quick wins
        if ($gsc['available'] && !empty($gsc['queries'])) {
            // Cuvinte cheie pe poz. 11-20 cu multe impresii
            $near_top = array_filter($gsc['queries'], fn($r) => $r['position'] >= 11 && $r['position'] <= 20 && $r['impressions'] > 100);
            if (!empty($near_top)) {
                $top5 = array_slice($near_top, 0, 5);
                $kws  = implode(', ', array_map(fn($r) => '"' . $r['keys'][0] . '" (poz.' . round($r['position'],1) . ')', $top5));
                $wins[] = [
                    'title'         => count($near_top) . " cuvinte cheie pe pagina 2 — pot ajunge pe pagina 1",
                    'description'   => "Aceste cuvinte cheie sunt pe pagina 2 și pot fi ridicate cu optimizări minore: {$kws}",
                    'how_to'        => "Găsește paginile asociate → adaugă keyword-ul în titlu, H1 și primele 100 cuvinte.",
                    'impact'        => 'high',
                    'time_estimate' => '20 min/keyword',
                    'edit_url'      => admin_url('admin.php?page=ruxoseo-gsc'),
                ];
            }

            // Pagini cu CTR sub 1%
            $low_ctr = array_filter($gsc['pages'], fn($r) => $r['impressions'] > 200 && $r['ctr'] < 0.01);
            if (!empty($low_ctr)) {
                $wins[] = [
                    'title'         => count($low_ctr) . " pagini cu CTR sub 1% — titlurile nu atrag click-uri",
                    'description'   => "Pagini cu vizibilitate bună dar titluri/descrieri care nu conving utilizatorii să apese.",
                    'how_to'        => "Rescrie meta title cu: număr, beneficiu clar, cuvânt de putere (Ghid, Complet, Cel mai bun).",
                    'impact'        => 'medium',
                    'time_estimate' => '5 min/pagină',
                    'edit_url'      => admin_url('admin.php?page=ruxoseo-gsc'),
                ];
            }
        }

        // 6. Sitemap
        $sitemap_url = home_url('/sitemap-ruxo.xml');
        $wins[] = [
            'title'         => "Verifică sitemap-ul în Search Console",
            'description'   => "Sitemap-ul tău este la {$sitemap_url}. Asigură-te că este trimis în GSC și nu are erori.",
            'how_to'        => "Search Console → Sitemaps → adaugă URL-ul sitemap-ului dacă nu este deja.",
            'impact'        => 'medium',
            'time_estimate' => '2 min',
            'edit_url'      => 'https://search.google.com/search-console/sitemaps',
        ];

        return array_slice($wins, 0, 10);
    }

    private function generate_schema_opportunities($site)
    {
        $opps = [];

        // Produse fără schema review
        $products_no_review = array_filter($site['products'], function($p) {
            $rating = get_post_meta($p->ID, '_wc_average_rating', true);
            $count  = get_post_meta($p->ID, '_wc_review_count', true);
            return (float) $rating > 0 && (int) $count > 0;
        });

        if (!empty($products_no_review)) {
            $sample = array_slice(array_values($products_no_review), 0, 3);
            foreach ($sample as $prod) {
                $rating = get_post_meta($prod->ID, '_wc_average_rating', true);
                $count  = get_post_meta($prod->ID, '_wc_review_count', true);
                $opps[] = [
                    'schema_type' => 'AggregateRating',
                    'page_title'  => $prod->post_title,
                    'edit_url'    => get_edit_post_link($prod->ID),
                    'description' => "Produsul are {$count} recenzii cu rating mediu {$rating}⭐ dar schema AggregateRating nu este configurată.",
                    'benefit'     => "Stelele apar direct în rezultatele Google — CTR crește cu 15-30%.",
                ];
            }
        }

        // Categorii fără BreadcrumbList
        if (!empty($site['categories'])) {
            $opps[] = [
                'schema_type' => 'BreadcrumbList',
                'page_title'  => 'Toate categoriile',
                'edit_url'    => admin_url('edit-tags.php?taxonomy=product_cat'),
                'description' => "Schema BreadcrumbList este activă automat prin Ruxo SEO dar poate fi verificată în Search Console.",
                'benefit'     => "Breadcrumb-urile apar în SERP și ajută Google să înțeleagă ierarhia site-ului.",
            ];
        }

        // FAQ Schema
        $opps[] = [
            'schema_type' => 'FAQPage',
            'page_title'  => 'Produse și pagini importante',
            'edit_url'    => admin_url('edit.php?post_type=product'),
            'description' => "FAQ Schema îmbunătățește rich snippets. Poți genera FAQ automat cu Ruxo SEO pe produsele prioritare.",
            'benefit'     => "FAQ-urile apar expanded în Google, ocupând mai mult spațiu vizual și crescând CTR.",
        ];

        // LocalBusiness
        $local_name = get_option('ruxoseo_local_name', '');
        $local_addr = get_option('ruxoseo_local_address', '');
        if (empty($local_name) || empty($local_addr)) {
            $opps[] = [
                'schema_type' => 'LocalBusiness',
                'page_title'  => 'Homepage',
                'edit_url'    => admin_url('admin.php?page=ruxoseo-settings#localseo'),
                'description' => "Schema LocalBusiness nu este complet configurată (lipsește adresa sau numele afacerii).",
                'benefit'     => "Apare în Google Maps Pack și Knowledge Graph pentru căutări locale.",
            ];
        }

        // HowTo pentru categorii
        if (!empty($site['categories'])) {
            $opps[] = [
                'schema_type' => 'HowTo',
                'page_title'  => 'Pagini de ghid / blog',
                'edit_url'    => admin_url('edit.php?post_type=post'),
                'description' => "Articolele de tip \"Cum să...\" pot folosi HowTo Schema pentru a apărea cu pași vizibili în Google.",
                'benefit'     => "Rich snippets cu pași vizibili în SERP — CTR crescut cu 20-40% față de snippet standard.",
            ];
        }

        return $opps;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function get_boost_actions($position, $keyword, $post_id)
    {
        $actions = [];

        if ($position <= 5) {
            $actions[] = "Adaugă keyword-ul \"{$keyword}\" în primele 100 cuvinte ale conținutului";
            $actions[] = "Obține 2-3 backlink-uri relevante de pe site-uri din nișă";
            $actions[] = "Îmbunătățește schema structurată pentru rich snippets";
        } elseif ($position <= 10) {
            $actions[] = "Rescrie meta title să conțină exact \"{$keyword}\" în primele cuvinte";
            $actions[] = "Extinde conținutul la minim 500 cuvinte cu subiecte conexe";
            $actions[] = "Adaugă FAQ Schema cu întrebări despre \"{$keyword}\"";
            $actions[] = "Îmbunătățește viteza de încărcare a paginii (PageSpeed)";
        } else {
            $actions[] = "Generează conținut nou focusat pe \"{$keyword}\" cu Ruxo SEO";
            $actions[] = "Adaugă keyword-ul în H1, H2 și meta title";
            $actions[] = "Construiește internal links spre această pagină de pe alte pagini relevante";
            $actions[] = "Verifică că pagina este indexată în Search Console";
        }

        // Verificăm dacă produsul are meta desc
        if ($post_id) {
            $meta_desc = get_post_meta($post_id, '_ruxoseo_description', true);
            if (empty($meta_desc)) {
                $actions[] = "‼️ Adaugă meta description — lipsește complet";
            }
        }

        return $actions;
    }

    private function enrich_with_page(&$opp, $query_pages)
    {
        foreach ($query_pages as $row) {
            if (isset($row['keys'][0]) && $row['keys'][0] === $opp['keyword']) {
                $page_url     = $row['keys'][1] ?? '';
                $post_id      = $page_url ? url_to_postid($page_url) : 0;
                $opp['target_page']      = $page_url;
                $opp['target_page_edit'] = $post_id ? get_edit_post_link($post_id) : '';
                break;
            }
        }
    }

    private function find_post_by_title($title)
    {
        if (empty($title)) return 0;

        // Caută în produse
        $posts = get_posts([
            'post_type'   => ['product', 'page', 'post'],
            'title'       => $title,
            'numberposts' => 1,
            'post_status' => 'publish',
        ]);
        return !empty($posts) ? $posts[0]->ID : 0;
    }

    private function parse_json($text)
    {
        $text = preg_replace('/^```(?:json)?\s*/i', '', trim($text));
        $text = preg_replace('/```\s*$/i', '', $text);
        $text = trim($text);

        $data = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE) return $data;

        // Extrage primul JSON object
        if (preg_match('/\{.*\}/s', $text, $m)) {
            $data = json_decode($m[0], true);
            if (json_last_error() === JSON_ERROR_NONE) return $data;
        }

        return [];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STYLES
    // ─────────────────────────────────────────────────────────────────────────

    private function render_styles()
    {
        
    }
}
