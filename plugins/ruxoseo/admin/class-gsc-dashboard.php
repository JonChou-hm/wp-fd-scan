<?php
/**
 * Google Search Console Dashboard
 *
 * Pagină dedicată pentru date GSC cu:
 *  - Grafice interactive (clicuri, impresii, CTR, poziție medie)
 *  - Selector perioadă: 7, 28, 60, 90 de zile
 *  - Top Keywords cu metrici complete
 *  - Top Pages cu metrici complete
 *  - Comparație perioadă curentă vs. anterioară
 *  - Date preluate via AJAX (fără reload pagină)
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

use RuxoSEO\API\Google_Search_Console;
use RuxoSEO\API\Google_OAuth;

if (!defined('ABSPATH')) {
    exit;
}

class GSC_Dashboard
{
    /** @var Google_Search_Console */
    private $gsc;

    /** @var Google_OAuth */
    private $oauth;

    public function __construct()
    {
        $this->gsc   = new Google_Search_Console();
        $this->oauth = new Google_OAuth();

        add_action('wp_ajax_ruxoseo_gsc_fetch',    [$this, 'ajax_fetch_data']);
        add_action('wp_ajax_ruxoseo_gsc_clear_cache', [$this, 'ajax_clear_cache']);
        add_action('wp_ajax_ruxoseo_gsc_list_sites',   [$this, 'ajax_list_sites']);
        add_action('wp_ajax_ruxoseo_gsc_save_property',[$this, 'ajax_save_property']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RENDER
    // ─────────────────────────────────────────────────────────────────────────

    public function render()
    {
        $connected = $this->gsc->is_connected();
        $nonce     = wp_create_nonce('ruxoseo_gsc_nonce');
        $site_url  = home_url('/');
        ?>
        <div class="wrap mseo-gsc-wrap">

            <?php if ($connected): ?>
            <h2 class="nav-tab-wrapper" style="margin-bottom: 20px;">
                <a href="#gsc-analytics" class="nav-tab nav-tab-active" id="mseo-gsc-tab-btn"><?php echo esc_html__('📊 Search Analytics', 'ruxoseo'); ?></a>
                <a href="#gsc-rank-tracker" class="nav-tab" id="mseo-rt-tab-btn"><?php echo esc_html__('🎯 Rank Tracker (AI Positions)', 'ruxoseo'); ?></a>
                <a href="#gsc-ai-overview" class="nav-tab" id="mseo-aio-tab-btn">🤖 AI Overview</a>
            </h2>
            <?php endif; ?>

            <!-- Header -->
            <div class="mseo-gsc-header">
                <div class="mseo-gsc-title">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="vertical-align:middle;margin-right:8px">
                        <path d="M10 20H4V4h6v16zm7-7h-5v7h5v-7zm6-4h-5v11h5V9z" fill="#4285F4"/>
                    </svg>
                    <h1>Google Search Console</h1>
                </div>
                <?php if ($connected): ?>
                <div class="mseo-gsc-controls">
                    <div class="mseo-period-selector">
                        <button class="mseo-period-btn active" data-days="28">28 zile</button>
                        <button class="mseo-period-btn" data-days="7">7 zile</button>
                        <button class="mseo-period-btn" data-days="60">60 zile</button>
                        <button class="mseo-period-btn" data-days="90">90 zile</button>
                    </div>
                    <button class="button button-small mseo-refresh-btn" title="Clear cache and reload">
                        🔄 Refresh
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <?php if (!$connected): ?>
            <!-- Not connected state -->
            <div class="mseo-gsc-connect-card">
                <div class="mseo-connect-icon">🔗</div>
                <h2><?php echo esc_html__('Connect Google Search Console', 'ruxoseo'); ?></h2>
                <p><?php echo esc_html__('View clicks, impressions, CTR, and average position directly in WordPress.', 'ruxoseo'); ?><br>
                   Datele sunt sincronizate în timp real din contul tău GSC.</p>
                <ol class="mseo-connect-steps">
                    <li>Mergi la <strong><?php echo esc_html__('Ruxo SEO → Settings → Google Integration', 'ruxoseo'); ?></strong></li>
                    <li><?php echo esc_html__('Add the Google Client ID and Client Secret from', 'ruxoseo'); ?> <a href="https://console.cloud.google.com/" target="_blank">Google Cloud Console</a></li>
                    <li><?php echo esc_html__('Click', 'ruxoseo'); ?> <strong><?php echo esc_html__('Connect with Google', 'ruxoseo'); ?></strong> <?php echo esc_html__('and authorize access', 'ruxoseo'); ?></li>
                </ol>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ruxoseo-settings')); ?>"
                   class="button button-primary button-large"><?php echo esc_html__('⚙️ Go to Settings', 'ruxoseo'); ?></a>
            </div>
            <?php else: ?>


            <!-- Property selector — mereu vizibil dacă conectat -->
            <?php
            $saved_property = get_option('ruxoseo_gsc_property', '');
            $auto_property  = home_url('/');
            $display_prop   = !empty($saved_property) ? $saved_property : $auto_property . ' (auto-detectat)';
            ?>
            <div class="mseo-property-bar" id="mseo-property-bar">
                <div class="mseo-property-current">
                    <span class="mseo-property-label">📍 Proprietate GSC:</span>
                    <code class="mseo-property-value" id="mseo-prop-display"><?php echo esc_html($display_prop); ?></code>
                    <?php if (!empty($saved_property)): ?>
                    <span class="mseo-prop-badge-saved">✅ Configurat manual</span>
                    <?php else: ?>
                    <span class="mseo-prop-badge-auto">⚙️ Auto-detectat</span>
                    <?php endif; ?>
                </div>
                <button type="button" class="button button-small" id="mseo-detect-btn">
                    🔍 Detectează/Schimbă Proprietatea
                </button>
            </div>

            <!-- Site picker dropdown — ascuns inițial -->
            <div id="mseo-site-picker" style="display:none" class="mseo-site-picker">
                <div class="mseo-site-picker-header">
                    <h4><?php echo esc_html__('Select the GSC property for', 'ruxoseo'); ?> <strong><?php echo esc_html(home_url()); ?></strong></h4>
                    <button type="button" id="mseo-picker-close" class="mseo-picker-close">✕</button>
                </div>
                <p class="mseo-picker-desc">
                    <?php echo esc_html__('Select the exact property from your GSC list. If you don\'t see it, make sure you have access in', 'ruxoseo'); ?>
                    <a href="https://search.google.com/search-console" target="_blank">Google Search Console</a>.
                </p>
                <div id="mseo-sites-list" class="mseo-sites-list">
                    <div class="mseo-sites-loading"><?php echo esc_html__('⏳ Loading the properties from your account...', 'ruxoseo'); ?></div>
                </div>
                <div class="mseo-picker-footer">
                    <p style="font-size:12px;color:#646970;margin:0">
                        ℹ️ Tipuri de proprietăți GSC: <code>https://site.ro/</code> (URL prefix) sau <code>sc-domain:site.ro</code> (Domain property)
                    </p>
                </div>
            </div>

            <!-- Loading skeleton -->
            <div id="mseo-gsc-loading" class="mseo-gsc-loading">
                <div class="mseo-loading-spinner"></div>
                <p><?php echo esc_html__('Loading data from Google Search Console...', 'ruxoseo'); ?></p>
            </div>

            <!-- Error state -->
            <div id="mseo-gsc-error" class="mseo-gsc-error" style="display:none">
                <div class="mseo-error-icon">⚠️</div>
                <h3 id="mseo-gsc-error-title"><?php echo esc_html__('Error loading data', 'ruxoseo'); ?></h3>
                <p id="mseo-gsc-error-msg"></p>
                <div id="mseo-gsc-error-actions" style="margin-top:12px"></div>
            </div>

            <!-- Main dashboard — hidden until data loads -->
            <div id="mseo-gsc-dashboard" style="display:none">

                <!-- Tab 1: Analytics -->
                <div id="mseo-tab-analytics" class="mseo-tab-content">
                    <!-- KPI Cards -->
                    <div class="mseo-kpi-row">
                        <div class="mseo-kpi-card" id="kpi-clicks">
                            <div class="mseo-kpi-icon" style="background:#1a73e8">👆</div>
                            <div class="mseo-kpi-body">
                                <div class="mseo-kpi-value" id="val-clicks">—</div>
                                <div class="mseo-kpi-label">Clicuri totale</div>
                                <div class="mseo-kpi-delta" id="delta-clicks"></div>
                            </div>
                        </div>
                        <div class="mseo-kpi-card" id="kpi-impressions">
                            <div class="mseo-kpi-icon" style="background:#34a853">👁️</div>
                            <div class="mseo-kpi-body">
                                <div class="mseo-kpi-value" id="val-impressions">—</div>
                                <div class="mseo-kpi-label">Impresii</div>
                                <div class="mseo-kpi-delta" id="delta-impressions"></div>
                            </div>
                        </div>
                        <div class="mseo-kpi-card" id="kpi-ctr">
                            <div class="mseo-kpi-icon" style="background:#fbbc04">📊</div>
                            <div class="mseo-kpi-body">
                                <div class="mseo-kpi-value" id="val-ctr">—</div>
                                <div class="mseo-kpi-label">CTR mediu</div>
                                <div class="mseo-kpi-delta" id="delta-ctr"></div>
                            </div>
                        </div>
                        <div class="mseo-kpi-card" id="kpi-position">
                            <div class="mseo-kpi-icon" style="background:#ea4335">🎯</div>
                            <div class="mseo-kpi-body">
                                <div class="mseo-kpi-value" id="val-position">—</div>
                                <div class="mseo-kpi-label"><?php echo esc_html__('Average position', 'ruxoseo'); ?></div>
                                <div class="mseo-kpi-delta" id="delta-position"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Chart tabs -->
                    <div class="mseo-chart-card">
                        <div class="mseo-chart-tabs">
                            <button class="mseo-chart-tab active" data-metric="clicks">Clicuri</button>
                            <button class="mseo-chart-tab" data-metric="impressions">Impresii</button>
                            <button class="mseo-chart-tab" data-metric="ctr">CTR</button>
                            <button class="mseo-chart-tab" data-metric="position"><?php echo esc_html__('Position', 'ruxoseo'); ?></button>
                        </div>
                        <div class="mseo-chart-wrap">
                            <canvas id="mseo-gsc-chart" height="80"></canvas>
                        </div>
                    </div>

                    <!-- Tables row -->
                    <div class="mseo-tables-row">

                        <!-- Top Queries -->
                        <div class="mseo-table-card">
                            <div class="mseo-table-header">
                                <h3>🔍 Top Cuvinte Cheie</h3>
                                <div class="mseo-table-sort">
                                    <select id="sort-queries">
                                        <option value="clicks">Sortare: Clicuri</option>
                                        <option value="impressions">Sortare: Impresii</option>
                                        <option value="ctr">Sortare: CTR</option>
                                        <option value="position"><?php echo esc_html__('Sort: Position', 'ruxoseo'); ?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="mseo-table-wrap">
                                <table class="mseo-data-table" id="table-queries">
                                    <thead>
                                        <tr>
                                            <th><?php echo esc_html__('Keyword', 'ruxoseo'); ?></th>
                                            <th class="num">Clicuri</th>
                                            <th class="num">Impresii</th>
                                            <th class="num">CTR</th>
                                            <th class="num"><?php echo esc_html__('Position', 'ruxoseo'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody-queries">
                                        <tr><td colspan="5" class="mseo-loading-row"><?php echo esc_html__('Loading...', 'ruxoseo'); ?></td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Top Pages -->
                        <div class="mseo-table-card">
                            <div class="mseo-table-header">
                                <h3>📄 Top Pagini</h3>
                                <div class="mseo-table-sort">
                                    <select id="sort-pages">
                                        <option value="clicks">Sortare: Clicuri</option>
                                        <option value="impressions">Sortare: Impresii</option>
                                        <option value="ctr">Sortare: CTR</option>
                                        <option value="position"><?php echo esc_html__('Sort: Position', 'ruxoseo'); ?></option>
                                    </select>
                                </div>
                            </div>
                            <div class="mseo-table-wrap">
                                <table class="mseo-data-table" id="table-pages">
                                    <thead>
                                        <tr>
                                            <th><?php echo esc_html__('Page', 'ruxoseo'); ?></th>
                                            <th class="num">Clicuri</th>
                                            <th class="num">Impresii</th>
                                            <th class="num">CTR</th>
                                            <th class="num"><?php echo esc_html__('Position', 'ruxoseo'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody-pages">
                                        <tr><td colspan="5" class="mseo-loading-row"><?php echo esc_html__('Loading...', 'ruxoseo'); ?></td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                    </div><!-- .mseo-tables-row -->

                    <!-- Cache info -->
                    <div class="mseo-cache-info">
                        <span id="mseo-cache-label"></span>
                        <span>·</span>
                        <span>Site: <code><?php echo esc_html($site_url); ?></code></span>
                        <span>·</span>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=ruxoseo-settings')); ?>"><?php echo esc_html__('Connection settings →', 'ruxoseo'); ?></a>
                    </div>
                </div><!-- #mseo-tab-analytics -->

                <!-- Tab 2: Rank Tracker -->
                <div id="mseo-tab-rank-tracker" class="mseo-tab-content" style="display:none;">
                    <div class="mseo-rt-container" style="display:grid; grid-template-columns: 1fr 2fr; gap: 20px; margin-top: 15px;">
                        <!-- Left column: Add/List Keywords -->
                        <div class="mseo-rt-sidebar" style="background:#fff; border:1px solid #e0e0e0; border-radius:8px; padding:18px;">
                            <h3 style="margin-top:0;">🎯 Monitorizare Cuvinte Cheie</h3>
                            
                            <!-- Add Keyword Form -->
                            <div class="mseo-rt-add-form" style="margin-bottom:20px; display:flex; gap:8px;">
                                <input type="text" id="mseo-rt-new-keyword" placeholder="e.g. keyword..." style="flex:1; padding:6px 10px; border:1px solid #ddd; border-radius:4px; font-size:13px;">
                                <button type="button" id="mseo-rt-add-btn" class="button button-primary"><?php echo esc_html__('Add', 'ruxoseo'); ?></button>
                            </div>
                            
                            <!-- Keywords Table -->
                            <div style="max-height: 400px; overflow-y: auto;">
                                <table class="mseo-data-table" style="width:100%;">
                                    <thead>
                                        <tr>
                                            <th style="padding:6px 8px;"><?php echo esc_html__('Keyword', 'ruxoseo'); ?></th>
                                            <th class="num" style="padding:6px 8px; width: 60px;">Poz.</th>
                                            <th style="width: 50px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="mseo-rt-keywords-body">
                                        <tr><td colspan="3" class="mseo-loading-row"><?php echo esc_html__('Loading keywords...', 'ruxoseo'); ?></td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Right column: Trend and history details -->
                        <div class="mseo-rt-main" style="background:#fff; border:1px solid #e0e0e0; border-radius:8px; padding:18px; display: flex; flex-direction: column; min-height: 350px;">
                            <div id="mseo-rt-no-selection" style="text-align:center; padding:60px 20px; color:#646970;">
                                <span style="font-size:32px;">📈</span>
                                <h3><?php echo esc_html__('Select a keyword', 'ruxoseo'); ?></h3>
                                <p><?php echo esc_html__('Select a keyword from the list to view the history of its position in Google.', 'ruxoseo'); ?></p>
                            </div>
                            <div id="mseo-rt-details" style="display:none;">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px; border-bottom:1px solid #f0f0f1; padding-bottom:10px;">
                                    <h3 id="mseo-rt-selected-title" style="margin:0;"><?php echo esc_html__('Keyword:', 'ruxoseo'); ?> <span style="color:#1a73e8;">-</span></h3>
                                    <button type="button" id="mseo-rt-refresh-keyword-btn" class="button button-small"><?php echo esc_html__('🔄 Refresh Pos.', 'ruxoseo'); ?></button>
                                </div>
                                
                                <!-- Mini stats grid -->
                                <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:15px;">
                                    <div style="background:#f8f9fa; border:1px solid #e2e4e7; border-radius:6px; padding:10px; text-align:center;">
                                        <div style="font-size:11px; color:#646970; text-transform:uppercase;"><?php echo esc_html__('Current Position', 'ruxoseo'); ?></div>
                                        <div id="mseo-rt-stat-pos" style="font-size:20px; font-weight:bold; color:#1d2327;">-</div>
                                    </div>
                                    <div style="background:#f8f9fa; border:1px solid #e2e4e7; border-radius:6px; padding:10px; text-align:center;">
                                        <div style="font-size:11px; color:#646970; text-transform:uppercase;">Click-uri (30 Zile)</div>
                                        <div id="mseo-rt-stat-clicks" style="font-size:20px; font-weight:bold; color:#1d2327;">-</div>
                                    </div>
                                    <div style="background:#f8f9fa; border:1px solid #e2e4e7; border-radius:6px; padding:10px; text-align:center;">
                                        <div style="font-size:11px; color:#646970; text-transform:uppercase;"><?php echo esc_html__('Impressions (30 Days)', 'ruxoseo'); ?></div>
                                        <div id="mseo-rt-stat-impressions" style="font-size:20px; font-weight:bold; color:#1d2327;">-</div>
                                    </div>
                                </div>
                                
                                <div style="position:relative; flex:1; min-height: 250px;">
                                    <canvas id="mseo-rt-history-chart" height="120"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div><!-- #mseo-tab-rank-tracker -->

                <!-- Tab 3: AI Overview Cannibalization -->
                <div id="mseo-tab-ai-overview" class="mseo-tab-content" style="display:none;">
                    <?php
                    if (class_exists('RuxoSEO\\Admin\\AI_Overview_Monitor')) {
                        $aio = new \RuxoSEO\Admin\AI_Overview_Monitor();
                        $aio->render_tab();
                    }
                    ?>
                </div>

            </div><!-- #mseo-gsc-dashboard -->

            <?php endif; ?>
        </div><!-- .mseo-gsc-wrap -->

        <?php $this->render_styles(); ?>

        <?php if ($connected): ?>
        <?php
        wp_enqueue_script(
            'ruxoseo-gsc-dashboard',
            RUXOSEO_URL . 'assets/js/admin-gsc-dashboard.js',
            ['jquery'],
            RUXOSEO_VERSION,
            true
        );

        wp_localize_script('ruxoseo-gsc-dashboard', 'ruxoseoGSCData', [
            'nonce' => $nonce,
            'ajaxurl' => admin_url('admin-ajax.php'),
            'site_base' => home_url('/'),
            'settings_url' => admin_url('admin.php?page=ruxoseo-settings')
        ]);
        endif;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AJAX: Fetch GSC data
    // ─────────────────────────────────────────────────────────────────────────

    public function ajax_fetch_data()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Insufficient permissions.']);
        }

        if (!$this->gsc->is_connected()) {
            wp_send_json_error([
                'message' => 'Google Search Console nu este conectat. Mergi la Setări → Google Integration și apasă "Conectează cu Google".',
                'action'  => 'reconnect',
            ]);
        }

        // Verifică dacă avem un access token valid
        $oauth  = new \RuxoSEO\API\Google_OAuth();
        $token  = $oauth->get_access_token();
        if (empty($token)) {
            wp_send_json_error([
                'message' => 'Token-ul Google a expirat sau lipsește. Te rugăm să reconectezi contul Google.',
                'action'  => 'reconnect',
            ]);
        }

        $days = isset($_POST['days']) ? (int) $_POST['days'] : 28;
        $days = in_array($days, [7, 28, 60, 90]) ? $days : 28;

        // Cache key per perioadă
        $cache_key = 'ruxoseo_gsc_dashboard_' . $days . 'd';
        $cached    = get_transient($cache_key);

        if ($cached !== false) {
            $cached['from_cache'] = true;
            $cached['cache_age']  = human_time_diff($cached['fetched_at'], time()) . ' în urmă';
            wp_send_json_success($cached);
            return;
        }

        $end_date   = gmdate('Y-m-d', strtotime('-2 days')); // GSC are delay de ~2 zile
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // Perioada anterioară pentru comparație (delta)
        $prev_end   = gmdate('Y-m-d', strtotime("-{$days} days -2 days"));
        $prev_start = gmdate('Y-m-d', strtotime('-' . ($days * 2) . ' days'));

        // ── 1. Date pentru grafic (pe zile) ──────────────────────────────────
        $chart_result = $this->gsc->get_search_analytics([
            'startDate'  => $start_date,
            'endDate'    => $end_date,
            'dimensions' => ['date'],
            'rowLimit'   => 90,
        ]);

        if (!$chart_result['success']) {
            wp_send_json_error([
                'message' => 'Eroare API GSC: ' . ($chart_result['error'] ?? 'Necunoscută'),
                'action'  => strpos($chart_result['error'] ?? '', 'token') !== false ? 'reconnect' : null,
            ]);
            return;
        }

        // Construim serii de date
        $chart_clicks      = [];
        $chart_impressions = [];
        $chart_ctr         = [];
        $chart_position    = [];
        $chart_labels      = [];

        foreach ($chart_result['data'] as $row) {
            $date_str            = $row['keys'][0];
            $chart_labels[]      = gmdate('d M', strtotime($date_str));
            $chart_clicks[]      = (int) $row['clicks'];
            $chart_impressions[] = (int) $row['impressions'];
            $chart_ctr[]         = round($row['ctr'] * 100, 2);
            $chart_position[]    = round($row['position'], 2);
        }

        // ── 2. Totaluri perioadă curentă ──────────────────────────────────────
        $totals_result = $this->gsc->get_search_analytics([
            'startDate'  => $start_date,
            'endDate'    => $end_date,
            'dimensions' => ['date'], // Aggregăm noi
            'rowLimit'   => 90,
        ]);

        $total_clicks      = array_sum($chart_clicks);
        $total_impressions = array_sum($chart_impressions);
        $total_ctr         = $total_impressions > 0
            ? round($total_clicks / $total_impressions * 100, 2)
            : 0;
        $total_position    = count($chart_position) > 0
            ? round(array_sum($chart_position) / count($chart_position), 1)
            : 0;

        // ── 3. Totaluri perioadă anterioară (pentru delta) ────────────────────
        $prev_result = $this->gsc->get_search_analytics([
            'startDate'  => $prev_start,
            'endDate'    => $prev_end,
            'dimensions' => ['date'],
            'rowLimit'   => 90,
        ]);

        $delta = null;
        if ($prev_result['success'] && !empty($prev_result['data'])) {
            $prev_clicks      = array_sum(array_column($prev_result['data'], 'clicks'));
            $prev_impressions = array_sum(array_column($prev_result['data'], 'impressions'));
            $prev_positions   = array_column($prev_result['data'], 'position');
            $prev_pos         = count($prev_positions) > 0
                ? round(array_sum($prev_positions) / count($prev_positions), 1)
                : 0;
            $prev_ctr         = $prev_impressions > 0
                ? round($prev_clicks / $prev_impressions * 100, 2)
                : 0;

            $delta = [
                'clicks'      => $prev_clicks > 0
                    ? round(($total_clicks - $prev_clicks) / $prev_clicks * 100, 1)
                    : null,
                'impressions' => $prev_impressions > 0
                    ? round(($total_impressions - $prev_impressions) / $prev_impressions * 100, 1)
                    : null,
                'ctr'         => $prev_ctr > 0
                    ? round(($total_ctr - $prev_ctr) / $prev_ctr * 100, 1)
                    : null,
                'position'    => $prev_pos > 0
                    ? round(($total_position - $prev_pos) / $prev_pos * 100, 1)
                    : null,
            ];
        }

        // ── 4. Top Queries ────────────────────────────────────────────────────
        $queries_result = $this->gsc->get_search_analytics([
            'startDate'  => $start_date,
            'endDate'    => $end_date,
            'dimensions' => ['query'],
            'rowLimit'   => 50,
        ]);

        $queries = [];
        if ($queries_result['success'] && !empty($queries_result['data'])) {
            foreach ($queries_result['data'] as $row) {
                $queries[] = [
                    'query'       => $row['keys'][0],
                    'clicks'      => (int) $row['clicks'],
                    'impressions' => (int) $row['impressions'],
                    'ctr'         => round($row['ctr'] * 100, 2),
                    'position'    => round($row['position'], 1),
                ];
            }
        }

        // ── 5. Top Pages ──────────────────────────────────────────────────────
        $pages_result = $this->gsc->get_search_analytics([
            'startDate'  => $start_date,
            'endDate'    => $end_date,
            'dimensions' => ['page'],
            'rowLimit'   => 50,
        ]);

        $pages = [];
        if ($pages_result['success'] && !empty($pages_result['data'])) {
            foreach ($pages_result['data'] as $row) {
                $page_url = $row['keys'][0];
                $post_id  = url_to_postid($page_url);
                $title    = $post_id ? get_the_title($post_id) : '';

                $pages[] = [
                    'page'        => $page_url,
                    'title'       => $title,
                    'clicks'      => (int) $row['clicks'],
                    'impressions' => (int) $row['impressions'],
                    'ctr'         => round($row['ctr'] * 100, 2),
                    'position'    => round($row['position'], 1),
                ];
            }
        }

        // ── Build response ────────────────────────────────────────────────────
        $response = [
            'fetched_at' => time(),
            'from_cache' => false,
            'period'     => ['start' => $start_date, 'end' => $end_date, 'days' => $days],
            'totals'     => [
                'clicks'      => $total_clicks,
                'impressions' => $total_impressions,
                'ctr'         => $total_ctr,
                'position'    => $total_position,
            ],
            'delta'  => $delta,
            'chart'  => [
                'labels'      => $chart_labels,
                'clicks'      => $chart_clicks,
                'impressions' => $chart_impressions,
                'ctr'         => $chart_ctr,
                'position'    => $chart_position,
            ],
            'queries' => $queries,
            'pages'   => $pages,
        ];

        // Cache 1h pentru 28+ zile, 30min pentru 7 zile
        $cache_duration = $days >= 28 ? HOUR_IN_SECONDS : 30 * MINUTE_IN_SECONDS;
        set_transient($cache_key, $response, $cache_duration);

        wp_send_json_success($response);
    }


    // ─────────────────────────────────────────────────────────────────────────
    // AJAX: Listează proprietățile GSC disponibile
    // ─────────────────────────────────────────────────────────────────────────

    public function ajax_list_sites()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Insufficient permissions.']);

        $result = $this->gsc->list_sites();

        if (!$result['success']) {
            wp_send_json_error(['message' => 'Nu am putut lista proprietățile: ' . $result['error']]);
        }

        $sites    = $result['data'];
        $current  = $this->gsc->get_configured_site_url();
        $home     = home_url('/');

        $formatted = [];
        foreach ($sites as $site) {
            $url        = $site['siteUrl']  ?? '';
            $permission = $site['permissionLevel'] ?? '';
            if (empty($url)) continue;

            // Detectăm dacă se potrivește cu site-ul curent
            $is_match = (
                $url === $current ||
                $url === rtrim($home, '/') . '/' ||
                $url === rtrim($home, '/') ||
                strpos($url, wp_parse_url($home, PHP_URL_HOST)) !== false
            );

            $formatted[] = [
                'url'        => $url,
                'permission' => $permission,
                'is_current' => ($url === $current),
                'is_match'   => $is_match,
            ];
        }

        // Sortăm: match-urile prime, apoi alphabetic
        usort($formatted, function($a, $b) {
            if ($a['is_match'] !== $b['is_match']) return $a['is_match'] ? -1 : 1;
            return strcmp($a['url'], $b['url']);
        });

        wp_send_json_success([
            'sites'   => $formatted,
            'current' => $current,
            'count'   => count($formatted),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AJAX: Salvează proprietatea selectată
    // ─────────────────────────────────────────────────────────────────────────

    public function ajax_save_property()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error();

        $property = isset($_POST['property']) ? sanitize_text_field(wp_unslash($_POST['property'])) : '';
        if (empty($property)) {
            wp_send_json_error(['message' => 'Proprietate invalidă.']);
        }

        update_option('ruxoseo_gsc_property', $property);

        // Golim cache-ul ca să se reîncarce cu noua proprietate
        foreach ([7, 28, 60, 90] as $d) {
            delete_transient('ruxoseo_gsc_dashboard_' . $d . 'd');
        }

        wp_send_json_success(['saved' => $property]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AJAX: Clear cache
    // ─────────────────────────────────────────────────────────────────────────

    public function ajax_clear_cache()
    {
        check_ajax_referer('ruxoseo_gsc_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error();

        foreach ([7, 28, 60, 90] as $d) {
            delete_transient('ruxoseo_gsc_dashboard_' . $d . 'd');
        }
        // Curăță și cache-ul vechi per-pagină
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ruxoseo_gsc_stats_%'");

        wp_send_json_success(['cleared' => true]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STYLES
    // ─────────────────────────────────────────────────────────────────────────

    private function render_styles()
    {
        
    }
}
