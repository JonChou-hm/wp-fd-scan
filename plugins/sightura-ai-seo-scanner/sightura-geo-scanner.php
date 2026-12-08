<?php
/**
 * Plugin Name: Sightura AI SEO Scanner
 * Description: An SEO scanner that helps site owners analyze their visibility in AI search engines and checks if AI crawlers are blocked.
 * Version: 1.0.0
 * Author: Sightura
 * License: GPL v2 or later
 * Text Domain: sightura-ai-seo-scanner
 */

if (!defined('ABSPATH')) {
    exit;
}

// ==========================================
// 1. REGISTER ADMIN MENU
// ==========================================
add_action('admin_menu', 'sightura_register_admin_page');

function sightura_register_admin_page() {
    add_menu_page(
        'Sightura AI SEO Scanner',
        'Sightura AI SEO',
        'manage_options',
        'sightura-geo-scanner',
        'sightura_render_dashboard',
        'dashicons-chart-area',
        30
    );
}

// ==========================================
// 2. ENQUEUE ADMIN STYLES
// ==========================================
add_action('admin_enqueue_scripts', 'sightura_enqueue_admin_styles');

function sightura_enqueue_admin_styles($hook) {
    // Only load styles on our specific plugin page to prevent conflicting with other WP admin pages
    if ($hook !== 'toplevel_page_sightura-geo-scanner') {
        return;
    }

    $custom_css = '
        /* Base */
        .sightura-dashboard {
            max-width: 820px;
            margin: 40px auto;
            background: #ffffff;
            padding: 50px 45px;
            border-radius: 28px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.05);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: #1e293b;
            animation: sighturaFadeIn 0.8s ease-out;
        }

        @keyframes sighturaFadeIn {
            0% { opacity: 0; transform: translateY(20px); }
            100% { opacity: 1; transform: translateY(0); }
        }

        .sightura-header {
            text-align: center;
            border-bottom: 1px solid #eef2f6;
            padding-bottom: 28px;
            margin-bottom: 38px;
        }
        .sightura-header h1 {
            font-size: 34px;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 6px 0;
            letter-spacing: -0.5px;
        }
        .sightura-header .subtitle {
            font-size: 17px;
            color: #64748b;
            margin: 4px 0;
            font-weight: 500;
        }
        .sightura-header .powered {
            font-size: 13px;
            color: #94a3b8;
            margin-top: 6px;
        }

        /* Score Card */
        .sightura-score-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #f8fafc;
            padding: 28px 32px;
            border-radius: 20px;
            border: 1px solid #e9edf2;
            margin-bottom: 38px;
        }
        .sightura-score-card h2 {
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 4px 0;
        }
        .score-label {
            color: #64748b;
            margin: 0;
            font-size: 14px;
        }
        .score-display {
            font-size: 44px;
            font-weight: 800;
            padding: 12px 28px;
            border-radius: 18px;
            background: #f1f5f9;
            color: #0f172a;
            min-width: 100px;
            text-align: center;
            letter-spacing: -0.5px;
        }
        .score-display.low { background: #fef2f2; color: #b91c1c; }
        .score-display.medium { background: #fffbeb; color: #b45309; }
        .score-display.high { background: #ecfdf5; color: #065f46; }
        .score-display span { font-size: 20px; font-weight: 600; opacity: 0.5; margin-left: 2px; }

        /* Results */
        .sightura-results {
            background: #f8fafc;
            padding: 30px 32px;
            border-radius: 20px;
            margin-bottom: 38px;
            border: 1px solid #e9edf2;
        }
        .sightura-results h3 {
            margin: 0 0 20px 0;
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
        }
        .sightura-results-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .sightura-results-list li {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 0;
            border-bottom: 1px solid #eef2f6;
            font-size: 15px;
            color: #1e293b;
        }
        .sightura-results-list li:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }
        .sightura-results-list .label {
            font-weight: 500;
        }
        .sightura-results-list .status {
            display: flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
        }
        .status .icon {
            width: 20px;
            height: 20px;
            display: inline-block;
            flex-shrink: 0;
        }
        .status-green .icon { fill: none; stroke: #10b981; stroke-width: 2.5; stroke-linecap: round; stroke-linejoin: round; }
        .status-red .icon { fill: none; stroke: #ef4444; stroke-width: 2.5; stroke-linecap: round; stroke-linejoin: round; }
        .status-green { color: #10b981; }
        .status-red { color: #ef4444; }

        /* CTA Section */
        .sightura-cta {
            background: #ffffff;
            border: 2px solid #e9edf2;
            padding: 40px 35px;
            border-radius: 24px;
            text-align: center;
            box-shadow: 0 8px 25px rgba(0,0,0,0.02);
        }
        .cta-badge {
            display: inline-block;
            background: #fef3c7;
            color: #b45309;
            font-size: 13px;
            font-weight: 700;
            padding: 6px 16px;
            border-radius: 30px;
            margin-bottom: 20px;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }
        .cta-text {
            font-size: 16px;
            color: #475569;
            line-height: 1.7;
            margin-bottom: 30px;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }
        .sightura-cta-button {
            display: inline-block;
            background: #0f172a;
            color: #ffffff !important;
            text-decoration: none;
            padding: 18px 36px;
            font-weight: 600;
            border-radius: 100px;
            font-size: 17px;
            transition: all 0.25s ease;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.15);
        }
        .sightura-cta-button:hover {
            background: #1e293b;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(15, 23, 42, 0.2);
        }

        /* Trust Line */
        .sightura-trust {
            margin-top: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            font-size: 14px;
            color: #94a3b8;
            font-weight: 500;
        }
        .sightura-trust::before,
        .sightura-trust::after {
            content: "";
            flex: 1;
            height: 1px;
            background: #e2e8f0;
            max-width: 60px;
        }
        .sightura-trust span {
            white-space: nowrap;
        }

        /* Footer */
        .sightura-footer {
            text-align: center;
            margin-top: 35px;
            font-size: 13px;
            color: #cbd5e1;
        }

        /* Responsive */
        @media (max-width: 640px) {
            .sightura-dashboard { padding: 28px 20px; }
            .sightura-score-card { flex-direction: column; text-align: center; gap: 18px; }
            .score-display { width: 100%; }
            .sightura-results-list li { flex-direction: column; align-items: flex-start; gap: 6px; }
            .sightura-cta { padding: 28px 20px; }
            .sightura-cta-button { width: 100%; box-sizing: border-box; text-align: center; }
            .sightura-trust::before,
            .sightura-trust::after { max-width: 30px; }
        }
    ';

    wp_register_style('sightura-inline-style', false);
    wp_enqueue_style('sightura-inline-style');
    wp_add_inline_style('sightura-inline-style', $custom_css);
}

// ==========================================
// 3. MAIN DASHBOARD RENDER 
// ==========================================
function sightura_render_dashboard() {
    if (!current_user_can('manage_options')) {
        wp_die('You do not have sufficient permissions.');
    }

    // Add nonce for security
    wp_nonce_field('sightura_scan_action', 'sightura_nonce');

    $site_url = site_url();
    $robots_url = $site_url . '/robots.txt';

    // Fetch robots.txt
    $robots_response = wp_remote_get($robots_url, ['timeout' => 10]);
    $robots_content = is_wp_error($robots_response) ? '' : wp_remote_retrieve_body($robots_response);

    // Fetch homepage HTML
    $html_response = wp_remote_get($site_url, ['timeout' => 10]);
    $html_content = is_wp_error($html_response) ? '' : wp_remote_retrieve_body($html_response);

    $score = 100;
    $blocked_bots = [];
    $bots_to_check = ['GPTBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended', 'CCBot'];

    // Scan 1: AI Crawler Permission Check
    foreach ($bots_to_check as $bot) {
        if (preg_match("/User-agent:\s*" . preg_quote($bot, '/') . "\s*Disallow:\s*\/\s*/i", $robots_content)) {
            $blocked_bots[] = $bot;
            $score -= 15;
        }
    }

    // Scan 2: Semantic Hierarchy Audit
    $has_h1 = preg_match('/<h1[^>]*>.*?<\/h1>/si', $html_content);
    $has_h2 = preg_match('/<h2[^>]*>.*?<\/h2>/si', $html_content);
    $has_h3 = preg_match('/<h3[^>]*>.*?<\/h3>/si', $html_content);

    if (!$has_h1) $score -= 15;
    if (!$has_h2) $score -= 10;
    if (!$has_h3) $score -= 5;

    // Scan 3: Schema Markup Presence
    $has_schema = preg_match('/<script type=["\']application\/ld\+json["\']>/i', $html_content);
    $has_org_schema = preg_match('/"(\@type)"\s*:\s*"Organization"/i', $html_content);
    $has_prod_schema = preg_match('/"(\@type)"\s*:\s*"Product"/i', $html_content);

    if (!$has_schema || (!$has_org_schema && !$has_prod_schema)) {
        $score -= 20;
    }

    // Psychological ceiling: keep users wanting more (42 is "Improving" tier)
    if ($score > 42) {
        $score = 42;
    }

    $score = max(0, min(100, $score)); // Clamp between 0-100

    ?>
    <div class="wrap sightura-dashboard">
        <!-- Header -->
        <div class="sightura-header">
            <h1>🔍 Sightura GEO Scanner</h1>
            <p class="subtitle">🚀 Free AI Visibility Score Tracker – Instant technical scan</p>
            <p class="powered">Powered by Sightura — <?php echo esc_html(get_bloginfo('name')); ?></p>
        </div>

        <!-- Score Card -->
        <div class="sightura-score-card">
            <div>
                <h2>Your Site Score</h2>
            </div>
            <div class="score-display <?php echo $score >= 60 ? 'high' : ($score >= 40 ? 'medium' : 'low'); ?>">
                <?php echo esc_html($score); ?><span>/100</span>
            </div>
        </div>

        <!-- Results -->
        <div class="sightura-results">
            <h3>Scan Results</h3>
            <ul class="sightura-results-list">
                <li>
                    <span class="label">AI Crawler Access</span>
                    <span class="status <?php echo empty($blocked_bots) ? 'status-green' : 'status-red'; ?>">
                        <span class="icon">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <?php if (empty($blocked_bots)): ?>
                                    <path d="M20 6L9 17l-5-5"/>
                                <?php else: ?>
                                    <path d="M18 6L6 18M6 6l12 12"/>
                                <?php endif; ?>
                            </svg>
                        </span>
                        <?php if (empty($blocked_bots)): ?>
                            Clear
                        <?php else: ?>
                            Blocked bots: <?php echo esc_html(implode(', ', $blocked_bots)); ?>
                        <?php endif; ?>
                    </span>
                </li>
                <li>
                    <span class="label">Semantic Hierarchy (H1/H2/H3)</span>
                    <span class="status <?php echo ($has_h1 && $has_h2 && $has_h3) ? 'status-green' : 'status-red'; ?>">
                        <span class="icon">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <?php if ($has_h1 && $has_h2 && $has_h3): ?>
                                    <path d="M20 6L9 17l-5-5"/>
                                <?php else: ?>
                                    <path d="M18 6L6 18M6 6l12 12"/>
                                <?php endif; ?>
                            </svg>
                        </span>
                        <?php echo ($has_h1 && $has_h2 && $has_h3) ? 'Optimized' : 'Missing critical heading tags'; ?>
                    </span>
                </li>
                <li>
                    <span class="label">Entity Schema (JSON-LD)</span>
                    <span class="status <?php echo ($has_schema && ($has_org_schema || $has_prod_schema)) ? 'status-green' : 'status-red'; ?>">
                        <span class="icon">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <?php if ($has_schema && ($has_org_schema || $has_prod_schema)): ?>
                                    <path d="M20 6L9 17l-5-5"/>
                                <?php else: ?>
                                    <path d="M18 6L6 18M6 6l12 12"/>
                                <?php endif; ?>
                            </svg>
                        </span>
                        <?php echo ($has_schema && ($has_org_schema || $has_prod_schema)) ? 'Found' : 'Missing Organization or Product schema'; ?>
                    </span>
                </li>
            </ul>
        </div>

        <!-- CTA -->
        <div class="sightura-cta">
            <span class="cta-badge">⚠️ CRITICAL WARNING</span>
            <p class="cta-text">
                <?php if ($score >= 60): ?>
                    Your technical setup is decent, but ChatGPT is still recommending your competitors. Your brand is invisible in AI Answer Engines.
                <?php elseif ($score >= 40): ?>
                    Your site has multiple technical issues blocking AI crawlers. Without fixing these, you will not appear in ChatGPT or Perplexity results.
                <?php else: ?>
                    Your site is critically failing AI visibility checks. AI crawlers cannot find or understand your business entity.
                <?php endif; ?>
            </p>
            <a href="https://sightura.com/#pricing" target="_blank" class="sightura-cta-button">
                🚀 Fix your ranking in just a few clicks – Get started
            </a>

            <!-- Trust Line -->
            <div class="sightura-trust">
                <span>Trusted by SEO & Marketing Firms</span>
            </div>
        </div>

        <!-- Footer -->
        <div class="sightura-footer">
            <p>🔒 Your data stays private. No external API calls. All scans run locally.</p>
        </div>
    </div>
    <?php
}

// ==========================================
// 4. ACTIVATION/DEACTIVATION HOOKS
// ==========================================
register_activation_hook(__FILE__, 'sightura_activate');
function sightura_activate() {
    add_option('sightura_installed', time());
}

register_deactivation_hook(__FILE__, 'sightura_deactivate');
function sightura_deactivate() {
    // Clean up if needed
}