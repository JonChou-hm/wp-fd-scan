<?php
/**
 * OAIB_Admin — Lite admin menu + shared helpers + locked-feature previews.
 *
 * Strategy: Lite mirrors the FULL Pro menu structure so users can discover
 * what Pro does. Functional pages (Dashboard / Manual / API / Prompt Studio /
 * Logs / Upgrade) work normally. Pro-only pages (AutoPilot / Calendar / Queue /
 * Writing Styles / SEO & Schema) load a shared lock screen describing the
 * feature with an upgrade CTA.
 *
 * Top-level menu at position 80 (next to Settings, well below all core items).
 * The wp.org reviewer's TRM-LIC complaint was specifically position 25 (next
 * to Posts/Pages/Comments — core hierarchy); their email explicitly allows
 * top-level "if a top-level item is necessary" with a lower position. An
 * 11-page content tool with distinct functional areas is necessary.
 *
 * Critically: NO Pro feature code ships in Lite. The lock screens are static
 * HTML built from the FEATURES table below — they neither call nor stub any
 * of the Pro pipeline. build-lite.php enforces this with a leak scanner that
 * fails the build if any Pro-only class name shows up in the output zip.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_Admin {

    const PAGES_DIR = OAIB_DIR . 'admin/pages/';

    // Per-locked-feature copy. Single source of truth for the lock screens.
    // Keys match the menu callback names (e.g. 'autopilot' → page_autopilot).
    const FEATURES = [
        'autopilot' => [
            'icon'        => '🤖',
            'title'       => 'AutoPilot',
            'tagline'     => 'Set it once. Articles publish on a schedule, automatically.',
            'description' => 'AutoPilot picks categories at random from your site, generates SEO-friendly title ideas for each, queues full articles, and publishes them on the cadence you choose — daily, weekly, or every few days. You wake up to fresh, on-brand content without ever opening WP admin.',
            'bullets'     => [
                'Daily, weekly, or custom-interval scheduling',
                'Automatically rotates through your WordPress categories',
                'Generates 1–10 articles per run',
                'Save as draft, schedule for later, or publish immediately',
                'Pause / resume from the AutoPilot dashboard',
                'Activity log showing every cron run + result',
            ],
        ],
        'calendar' => [
            'icon'        => '📅',
            'title'       => 'Content Calendar',
            'tagline'     => 'See every scheduled article on a familiar month-view calendar.',
            'description' => 'Visual calendar of all scheduled and published AI-generated articles. Drag to reschedule, click to edit, see at a glance which categories are getting attention and which are quiet.',
            'bullets'     => [
                'Month / week / list views',
                'Drag-to-reschedule for upcoming posts',
                'Color-coded by category',
                'Click any cell to edit the post directly',
                'See queue + AutoPilot output in one view',
            ],
        ],
        'queue' => [
            'icon'        => '⏳',
            'title'       => 'Generation Queue',
            'tagline'     => 'Background queue. No PHP timeouts. Bulk-generate hundreds of articles.',
            'description' => 'Pro processes articles in a background queue, one every two minutes. You can queue 50 articles in a click, walk away, and come back to a stack of finished drafts. No PHP timeouts on shared hosting, no lost work, no babysitting.',
            'bullets'     => [
                'Process articles in the background (cron every 2 min)',
                'Bulk-queue from category selection',
                'Retry on transient OpenAI errors',
                'See pending / in-progress / done counts',
                'Pause queue or clear pending jobs',
                'No timeouts even on $5/mo shared hosting',
            ],
        ],
        'styles' => [
            'icon'        => '🎨',
            'title'       => 'Writing Styles',
            'tagline'     => 'Save tone profiles. One niche site = formal. Another = conversational.',
            'description' => 'Save multiple voice / tone profiles — formal, conversational, technical, journalistic, witty — and pick one per generation. Each profile is its own system prompt + article prompt + style notes. Run multiple sites from one WP install? Each can have its own house style.',
            'bullets'     => [
                'Unlimited named style profiles',
                'Per-profile system prompt, article prompt, length & tone',
                'Pick a style at generation time or set a default',
                'Profiles stored in DB, exportable as JSON',
                'Pre-built starters: SEO, journalistic, conversational, technical',
            ],
        ],
        'seo' => [
            'icon'        => '🔍',
            'title'       => 'SEO & Schema',
            'tagline'     => 'Yoast / Rank Math injection, FAQ schema, internal linking, webhooks.',
            'description' => 'MrNiche Autoblogger AI emits a basic Article JSON-LD schema. Pro auto-fills Yoast and Rank Math meta descriptions + focus keywords, builds FAQPage schema from each article, links to your existing posts contextually, and fires webhooks (Zapier, Make, Slack, custom) on every publish.',
            'bullets'     => [
                'Auto meta description + focus keyword for Yoast / Rank Math',
                'FAQPage JSON-LD schema generated from article content',
                'Contextual internal linking to your existing posts',
                'Webhooks with HMAC-signed payloads (Zapier, Make, Slack, custom)',
                'Auto keyword extraction → post tags',
                'Configurable schema type (Article, BlogPosting, NewsArticle)',
            ],
        ],
    ];

    public static function init() {
        add_action( 'admin_menu',            [ __CLASS__, 'register_menu'  ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
    }

    // ── Menu — top-level entry at position 80, full Pro structure with 🔒 ─────
    // Parent slug intentionally matches the plugin slug ("mrniche-autoblogger-ai")
    // so the option/menu prefix derived from it satisfies wp.org's 4+-character
    // distinct-prefix rule.
    public static function register_menu() {
        add_menu_page(
            'MrNiche Autoblogger AI',
            'MrNiche Autoblogger AI',
            'manage_options',
            'mrniche-autoblogger-ai',
            [ __CLASS__, 'page_dashboard' ],
            // v1.0.5: branded menu icon — filled hexagon with an "M" cut out
            // in negative space. Base64 SVG, menu-grey fill (#a7aaad) to sit
            // naturally beside the dashicons.
            'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iI2E3YWFhZCIgZmlsbC1ydWxlPSJldmVub2RkIiBkPSJNMTAgLjggMTggNS40djkuMkwxMCAxOS4yIDIgMTQuNlY1LjRMMTAgLjh6TTUuNCAxNFY2aDJsMi42IDQuMkwxMi42IDZoMnY4aC0xLjdWOS40bC0yLjIgMy40SDkuM0w3LjEgOS40VjE0SDUuNHoiLz48L3N2Zz4=',
            80
        );

        $pages = [
            [ 'mrniche-autoblogger-ai',           '📊 Dashboard',              'page_dashboard' ],
            [ 'mrniche-autoblogger-ai-manual',    '✍️ Manual Posting',         'page_manual'    ],
            [ 'mrniche-autoblogger-ai-prompts',   '💬 Prompt Studio',          'page_prompts'   ],
            [ 'mrniche-autoblogger-ai-calendar',  '🔒 Content Calendar',       'page_calendar'  ],
            [ 'mrniche-autoblogger-ai-autopilot', '🔒 AutoPilot',              'page_autopilot' ],
            [ 'mrniche-autoblogger-ai-queue',     '🔒 Generation Queue',       'page_queue'     ],
            [ 'mrniche-autoblogger-ai-styles',    '🔒 Writing Styles',         'page_styles'    ],
            [ 'mrniche-autoblogger-ai-seo',       '🔒 SEO & Schema',           'page_seo'       ],
            [ 'mrniche-autoblogger-ai-api',       '🔑 API & Integrations',     'page_api'       ],
            [ 'mrniche-autoblogger-ai-logs',      '📋 Logs',                   'page_logs'      ],
            [ 'mrniche-autoblogger-ai-upgrade',   '⭐ Upgrade to Pro',          'page_upgrade'   ],
        ];

        foreach ( $pages as [ $slug, $title, $callback ] ) {
            add_submenu_page( 'mrniche-autoblogger-ai', $title, $title, 'manage_options', $slug, [ __CLASS__, $callback ] );
        }
    }

    public static function enqueue_assets( $hook ) {
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if ( ! $page || strpos( $page, 'mrniche-autoblogger-ai' ) !== 0 ) {
            return;
        }
        wp_enqueue_style(
            'mrniche-admin',
            OAIB_URL . 'admin/assets/admin.css',
            [],
            OAIB_VERSION
        );
        // Lite ships no shared admin JavaScript. The few admin pages that need
        // tiny UI sugar (confirm dialogs, hidden-field copy on submit) use
        // inline onclick attributes — no shared file required.
    }

    public static function verify_nonce( $action ) {
        $nonce = isset( $_POST['_oaib_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_oaib_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, $action ) ) {
            wp_die( esc_html__( 'Security check failed.', 'mrniche-autoblogger-ai' ) );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'mrniche-autoblogger-ai' ) );
        }
    }

    // ── Reusable upgrade banner (used at the bottom of working pages) ─────────
    public static function upgrade_banner( $headline = '', $sub = '' ) {
        $headline = $headline ?: 'Want to do more?';
        $sub      = $sub ?: 'Upgrade to Pro for multi-pass writing, the humanizer, AutoPilot scheduling, SEO injection and more.';
        ?>
        <div class="oaib-card" style="background:linear-gradient(135deg,#4f46e5,#06b6d4);color:#fff;border:none;margin:20px 0">
            <h2 style="color:#fff;margin:0 0 6px"><?php echo esc_html( $headline ); ?></h2>
            <p style="color:rgba(255,255,255,.92);margin:0 0 12px;font-size:14px;line-height:1.6"><?php echo esc_html( $sub ); ?></p>
            <a href="<?php echo esc_url( OAIB_PRO_URL ); ?>" target="_blank" rel="noopener"
               style="display:inline-block;background:#fff;color:#4338ca;padding:10px 22px;border-radius:6px;font-weight:700;text-decoration:none;font-size:14px">
                Upgrade to Pro →
            </a>
        </div>
        <?php
    }

    // ── Locked-feature preview screen ────────────────────────────────────────
    // Static, self-contained — no calls into any Pro pipeline class.
    public static function render_lock_screen( $feature_key ) {
        $f = self::FEATURES[ $feature_key ] ?? null;
        if ( ! $f ) {
            wp_die( 'Unknown feature.' );
        }
        ?>
        <div class="wrap oaib-wrap">
            <div class="oaib-page-title"><h1><?php echo esc_html( $f['icon'] . ' ' . $f['title'] ); ?> <span style="font-size:14px;font-weight:600;background:#fbbf24;color:#78350f;padding:3px 10px;border-radius:4px;vertical-align:middle;margin-left:8px">PRO</span></h1></div>
            <p class="oaib-subtitle"><?php echo esc_html( $f['tagline'] ); ?></p>

            <div class="oaib-cards cols-2" style="margin-top:18px">
                <div class="oaib-card oaib-card-accent" style="background:linear-gradient(135deg,rgba(79,70,229,.05),rgba(6,182,212,.05))">
                    <h2 style="margin-top:0">What it does</h2>
                    <p style="font-size:14px;line-height:1.7;color:#444"><?php echo esc_html( $f['description'] ); ?></p>
                    <ul style="font-size:13px;line-height:2;padding-left:20px;margin:14px 0 0">
                        <?php foreach ( $f['bullets'] as $b ) : ?>
                            <li><?php echo esc_html( $b ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="oaib-card" style="text-align:center;background:linear-gradient(135deg,#4f46e5,#06b6d4);color:#fff;border:none;display:flex;flex-direction:column;justify-content:center;align-items:center">
                    <div style="font-size:48px;margin-bottom:12px"><?php echo esc_html( $f['icon'] ); ?></div>
                    <h2 style="color:#fff;margin:0 0 8px;font-size:22px">Unlock <?php echo esc_html( $f['title'] ); ?></h2>
                    <p style="color:rgba(255,255,255,.92);margin:0 0 18px;font-size:13px;max-width:300px">Available on every Pro plan, from $49.99/year — every update included.</p>
                    <a href="<?php echo esc_url( OAIB_PRO_URL ); ?>" target="_blank" rel="noopener"
                       style="display:inline-block;background:#fff;color:#4338ca;padding:12px 28px;border-radius:6px;font-weight:700;text-decoration:none;font-size:14px">
                        🔓 Unlock with Pro →
                    </a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=mrniche-autoblogger-ai-upgrade' ) ); ?>" style="color:rgba(255,255,255,.9);margin-top:14px;font-size:12px;text-decoration:underline">See full feature comparison</a>
                </div>
            </div>

            <div class="oaib-card" style="margin-top:24px">
                <h2>You're using MrNiche Autoblogger AI</h2>
                <p style="font-size:13px;color:#666;line-height:1.7;margin:0">The free version writes single-pass articles on demand — perfect for getting started or occasional posts. Pro adds this feature plus the full Pro toolkit.</p>
                <p style="margin:12px 0 0">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=mrniche-autoblogger-ai-manual' ) ); ?>" class="oaib-btn oaib-btn-ghost" style="font-size:12px">← Back to Manual Posting</a>
                </p>
            </div>
        </div>
        <?php
    }

    // ── Page callbacks ───────────────────────────────────────────────────────
    public static function page_dashboard() { require self::PAGES_DIR . 'page-dashboard.php'; }
    public static function page_manual()    { require self::PAGES_DIR . 'page-manual.php';    }
    public static function page_prompts()   { require self::PAGES_DIR . 'page-prompts.php';   }
    public static function page_api()       { require self::PAGES_DIR . 'page-api.php';       }
    public static function page_logs()      { require self::PAGES_DIR . 'page-logs.php';      }
    public static function page_upgrade()   { require self::PAGES_DIR . 'page-upgrade.php';   }

    // Locked previews — all share render_lock_screen(). No per-feature page files.
    public static function page_autopilot() { self::render_lock_screen( 'autopilot' ); }
    public static function page_calendar()  { self::render_lock_screen( 'calendar'  ); }
    public static function page_queue()     { self::render_lock_screen( 'queue'     ); }
    public static function page_styles()    { self::render_lock_screen( 'styles'    ); }
    public static function page_seo()       { self::render_lock_screen( 'seo'       ); }
}
