<?php
/**
 * FixSeal — First-run Setup Wizard
 *
 * Full-screen, multi-step onboarding shown once after activation.
 * Steps: Welcome → Your Info → Appearance → Access → Done / Upsell
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Setup {

    const COMPLETED_KEY = 'fixseal_setup_completed';
    const PAGE_SLUG     = 'fixseal-setup';

    public function __construct() {
        add_action( 'admin_init',  [ $this, 'maybe_redirect' ] );
        add_action( 'admin_menu',  [ $this, 'register_page' ] );
        add_action( 'admin_head',  [ $this, 'hide_from_menu' ] );
        add_action( 'wp_ajax_fixseal_save_step',      [ $this, 'ajax_save_step' ] );
        add_action( 'wp_ajax_fixseal_wizard_test_email', [ $this, 'ajax_wizard_test_email' ] );
    }

    // ─── AJAX: test email from wizard (uses setup nonce) ──────────────────────
    public function ajax_wizard_test_email() {
        check_ajax_referer( 'fixseal_setup_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );

        $to = sanitize_email( wp_unslash( $_POST['to'] ?? '' ) );
        if ( ! is_email( $to ) ) {
            wp_send_json_error( 'Invalid email address.' );
        }

        $result = FixSeal_Mailer::send_test( $to );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        wp_send_json_success();
    }

    // ─── Redirect to wizard on first activation ───────────────────────────────
    public function maybe_redirect() {
        if ( ! get_transient( 'fixseal_do_setup_redirect' ) ) return;
        if ( get_option( self::COMPLETED_KEY ) ) return;
        if ( wp_doing_ajax() ) return;

        delete_transient( 'fixseal_do_setup_redirect' );
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
        exit;
    }

    // ─── Register a hidden admin page ─────────────────────────────────────────
    public function register_page() {
        add_menu_page(
            'FixSeal Setup',
            'FixSeal Setup',
            'manage_options',
            self::PAGE_SLUG,
            [ $this, 'render' ]
        );
    }

    public function hide_from_menu() {
        remove_menu_page( self::PAGE_SLUG );
    }

    // ─── AJAX: save a step's settings ─────────────────────────────────────────
    public function ajax_save_step() {
        check_ajax_referer( 'fixseal_setup_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );

        $step = sanitize_key( $_POST['step'] ?? '' );
        $opts = get_option( 'fixseal_settings', [] );

        switch ( $step ) {
            case 'info':
                $opts['developer_name']     = sanitize_text_field( wp_unslash( $_POST['developer_name']     ?? '' ) );
                $opts['notification_email'] = sanitize_email( wp_unslash( $_POST['notification_email']      ?? '' ) );
                break;

            case 'appearance':
                $raw_position            = sanitize_key( wp_unslash( $_POST['button_position'] ?? '' ) );
                $opts['button_label']    = sanitize_text_field( wp_unslash( $_POST['button_label']  ?? 'FixSeal' ) );
                $opts['button_color']    = sanitize_hex_color( wp_unslash( $_POST['button_color']   ?? '#0f0f0f' ) ) ?: '#0f0f0f';
                $opts['button_position'] = in_array( $raw_position, [ 'bottom-right', 'bottom-left' ], true )
                                            ? $raw_position : 'bottom-right';
                break;

            case 'access':
                $raw_show_to          = sanitize_key( wp_unslash( $_POST['show_to'] ?? '' ) );
                $opts['show_to']      = in_array( $raw_show_to, [ 'everyone', 'loggedin', 'roles' ], true )
                                         ? $raw_show_to : 'everyone';
                $opts['allowed_roles'] = sanitize_text_field( wp_unslash( $_POST['allowed_roles'] ?? '' ) );
                break;

            case 'monitoring':
                $opts['monitoring_opt_in']  = ! empty( $_POST['monitoring_opt_in'] )   ? '1' : '0';
                $opts['show_fixseal_badge'] = ! empty( $_POST['show_fixseal_badge'] ) ? '1' : '0';
                update_option( 'fixseal_settings', $opts );
                update_option( self::COMPLETED_KEY, true );
                update_option( 'fixseal_wizard_done', 1 );
                wp_send_json_success( [ 'redirect' => admin_url( 'admin.php?page=fixseal' ) ] );
                return;

            case 'complete':
                update_option( self::COMPLETED_KEY, true );
                wp_send_json_success( [ 'redirect' => admin_url( 'admin.php?page=fixseal' ) ] );
                return;
        }

        update_option( 'fixseal_settings', $opts );
        wp_send_json_success();
    }

    // ─── Render full-screen wizard ────────────────────────────────────────────
    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $nonce = wp_create_nonce( 'fixseal_setup_nonce' );
        $ajax  = admin_url( 'admin-ajax.php' );
        $opts  = get_option( 'fixseal_settings', [] );
        $skip  = admin_url( 'admin.php?page=fixseal' );
        $plans_url = 'https://fixseal.dmitru.com';

        wp_enqueue_style( 'fixseal-setup', FIXSEAL_PLUGIN_URL . 'assets/css/setup.css', [], FIXSEAL_VERSION );
        wp_enqueue_script( 'fixseal-setup', FIXSEAL_PLUGIN_URL . 'assets/js/setup.js', [], FIXSEAL_VERSION, true );
        wp_localize_script( 'fixseal-setup', 'fixsealSetupData', [
            'ajaxUrl'        => $ajax,
            'nonce'          => $nonce,
            'buttonPosition' => $opts['button_position'] ?? 'bottom-right',
        ] );
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo( 'charset' ); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>FixSeal Setup</title>
            <?php wp_print_styles( [ 'wp-admin', 'fixseal-setup' ] ); ?>
        </head>
        <body>
        <div class="sd-wizard">

            <!-- ── Sidebar ── -->
            <aside class="sd-sidebar">
                <div class="sd-logo">
                    <div class="sd-logo-mark">🦭</div>
                    <span class="sd-logo-name">FixSeal</span>
                </div>

                <nav class="sd-steps" aria-label="Setup steps">
                    <div class="sd-step-item active" data-step-nav="1">
                        <div class="sd-step-num">1</div>
                        <span class="sd-step-label">Welcome</span>
                    </div>
                    <div class="sd-step-item" data-step-nav="2">
                        <div class="sd-step-num">2</div>
                        <span class="sd-step-label">Your Info</span>
                    </div>
                    <div class="sd-step-item" data-step-nav="3">
                        <div class="sd-step-num">3</div>
                        <span class="sd-step-label">Button Style</span>
                    </div>
                    <div class="sd-step-item" data-step-nav="4">
                        <div class="sd-step-num">4</div>
                        <span class="sd-step-label">Access</span>
                    </div>
                    <div class="sd-step-item" data-step-nav="5">
                        <div class="sd-step-num">✓</div>
                        <span class="sd-step-label">All set!</span>
                    </div>
                </nav>

                <div class="sd-sidebar-footer">
                    FixSeal v<?php echo esc_html( FIXSEAL_VERSION ); ?><br>
                    <a href="<?php echo esc_url( $skip ); ?>" style="color:rgba(255,255,255,0.35);text-decoration:none">Skip setup →</a>
                </div>
            </aside>

            <!-- ── Main ── -->
            <main class="sd-main">

                <!-- Step 1: Welcome -->
                <div class="sd-card active" id="sd-step-1">
                    <div class="sd-eyebrow">Step 1 of 4 — Welcome</div>
                    <h1 class="sd-heading">Turn client chaos into clear requests</h1>
                    <p class="sd-sub">FixSeal adds a floating button to your client's site. They click it, draw a box around the problem, describe it — you get a detailed email. Setup takes 2 minutes.</p>

                    <div class="sd-bullets">
                        <div class="sd-bullet">
                            <div class="sd-bullet-icon">🎯</div>
                            <div class="sd-bullet-text">
                                <strong>Visual selection</strong>
                                <span>Clients highlight exactly what needs fixing — no more "the thing in the top bit"</span>
                            </div>
                        </div>
                        <div class="sd-bullet">
                            <div class="sd-bullet-icon">📧</div>
                            <div class="sd-bullet-text">
                                <strong>Instant structured emails</strong>
                                <span>You get page URL, element info, urgency, browser, and a screenshot — automatically</span>
                            </div>
                        </div>
                    </div>

                    <div class="sd-btn-row">
                        <button class="sd-btn sd-btn-primary" type="button" data-sd-step="2">Get started →</button>
                        <a href="<?php echo esc_url( $skip ); ?>" class="sd-btn sd-btn-ghost">Skip for now</a>
                    </div>
                </div>

                <!-- Step 2: Your Info -->
                <div class="sd-card" id="sd-step-2">
                    <div class="sd-eyebrow">Step 2 of 4 — Your Info</div>
                    <h1 class="sd-heading">Who are you?</h1>
                    <p class="sd-sub">Your name appears in the panel so clients know who they're talking to. All request emails go to the address below.</p>

                    <div class="sd-field">
                        <label class="sd-label" for="sd-dev-name">Your name or studio name</label>
                        <input id="sd-dev-name" class="sd-input" type="text"
                            placeholder="e.g. Acme Web Studio"
                            value="<?php echo esc_attr( $opts['developer_name'] ?? '' ); ?>">
                        <div class="sd-field-error" id="sd-dev-name-err">Please enter your name.</div>
                    </div>

                    <div class="sd-field">
                        <label class="sd-label" for="sd-notif-email">Notification email</label>
                        <input id="sd-notif-email" class="sd-input" type="email"
                            placeholder="you@yourstudio.com"
                            value="<?php echo esc_attr( $opts['notification_email'] ?? get_option( 'admin_email' ) ); ?>">
                        <div class="sd-field-error" id="sd-notif-email-err">Please enter a valid email.</div>
                    </div>

                    <div class="sd-btn-row">
                        <button class="sd-btn sd-btn-primary" type="button" id="sd-step2-next">Continue →</button>
                        <button class="sd-btn sd-btn-ghost" type="button" data-sd-step="1">← Back</button>
                    </div>
                </div>

                <!-- Step 3: Appearance -->
                <div class="sd-card" id="sd-step-3">
                    <div class="sd-eyebrow">Step 3 of 4 — Button Style</div>
                    <h1 class="sd-heading">Customise the button</h1>
                    <p class="sd-sub">The button appears on your client's site. Make it feel on-brand — or keep it subtle.</p>

                    <div class="sd-preview-area">
                        <span class="sd-preview-label">Preview</span>
                        <button id="sd-btn-preview"
                            style="background: <?php echo esc_attr( $opts['button_color'] ?? '#0f0f0f' ); ?>">
                            <?php echo esc_html( $opts['button_label'] ?? 'FixSeal' ); ?>
                        </button>
                    </div>

                    <div class="sd-field">
                        <label class="sd-label" for="sd-btn-label">Button label</label>
                        <input id="sd-btn-label" class="sd-input" type="text"
                            placeholder="e.g. FixSeal"
                            value="<?php echo esc_attr( $opts['button_label'] ?? 'FixSeal' ); ?>">
                    </div>

                    <div class="sd-field">
                        <label class="sd-label">Button colour</label>
                        <div class="sd-color-row">
                            <input id="sd-btn-color-picker" class="sd-color-input" type="color"
                                value="<?php echo esc_attr( $opts['button_color'] ?? '#0f0f0f' ); ?>">
                            <input id="sd-btn-color-hex" class="sd-input sd-color-hex" type="text"
                                value="<?php echo esc_attr( $opts['button_color'] ?? '#0f0f0f' ); ?>"
                                maxlength="7" placeholder="#0f0f0f">
                        </div>
                    </div>

                    <div class="sd-field">
                        <label class="sd-label">Position</label>
                        <div class="sd-toggle-group">
                            <button class="sd-toggle-btn <?php echo ( ( $opts['button_position'] ?? 'bottom-right' ) === 'bottom-right' ) ? 'selected' : ''; ?>"
                                type="button" data-pos="bottom-right">↘ Bottom right</button>
                            <button class="sd-toggle-btn <?php echo ( ( $opts['button_position'] ?? '' ) === 'bottom-left' ) ? 'selected' : ''; ?>"
                                type="button" data-pos="bottom-left">↙ Bottom left</button>
                        </div>
                    </div>

                    <div class="sd-btn-row">
                        <button class="sd-btn sd-btn-primary" type="button" id="sd-step3-next">Continue →</button>
                        <button class="sd-btn sd-btn-ghost" type="button" data-sd-step="2">← Back</button>
                    </div>
                </div>

                <!-- Step 4: Access Control -->
                <div class="sd-card" id="sd-step-4">
                    <div class="sd-eyebrow">Step 4 of 4 — Access</div>
                    <h1 class="sd-heading">Who sees the button?</h1>
                    <p class="sd-sub">You can show it to everyone, or restrict it so only your client (as a logged-in user) can see it.</p>

                    <div class="sd-radio-cards">
                        <label class="sd-radio-card">
                            <input type="radio" name="sd-show-to" value="everyone"
                                <?php checked( $opts['show_to'] ?? 'everyone', 'everyone' ); ?>>
                            <div>
                                <div class="sd-radio-title">Everyone</div>
                                <div class="sd-radio-desc">Any visitor sees the button. Good for public feedback.</div>
                            </div>
                        </label>
                        <label class="sd-radio-card">
                            <input type="radio" name="sd-show-to" value="loggedin"
                                <?php checked( $opts['show_to'] ?? '', 'loggedin' ); ?>>
                            <div>
                                <div class="sd-radio-title">Logged-in users only</div>
                                <div class="sd-radio-desc">Only people with a WordPress account on this site see it.</div>
                            </div>
                        </label>
                        <label class="sd-radio-card">
                            <input type="radio" name="sd-show-to" value="roles"
                                <?php checked( $opts['show_to'] ?? '', 'roles' ); ?>>
                            <div>
                                <div class="sd-radio-title">Specific roles</div>
                                <div class="sd-radio-desc">Only users with roles you specify below (e.g. <code>editor</code>).</div>
                            </div>
                        </label>
                    </div>

                    <div class="sd-field" style="margin-top:16px">
                        <label class="sd-label" for="sd-roles">Allowed roles (comma-separated)</label>
                        <input id="sd-roles" class="sd-input" type="text"
                            placeholder="editor, author"
                            value="<?php echo esc_attr( $opts['allowed_roles'] ?? '' ); ?>">
                    </div>

                    <div class="sd-btn-row">
                        <button class="sd-btn sd-btn-primary" type="button" id="sd-step4-next">Finish setup →</button>
                        <button class="sd-btn sd-btn-ghost" type="button" data-sd-step="3">← Back</button>
                    </div>
                </div>

                <!-- Step 5: Done -->
                <div class="sd-card" id="sd-step-5">
                    <div class="sd-success-icon">✓</div>
                    <div class="sd-eyebrow">You're live</div>
                    <h1 class="sd-heading">FixSeal is ready!</h1>
                    <p class="sd-sub">The feedback button is now active on your site. Visit your front-end to see it — every submission goes straight to your inbox.</p>

                    <!-- Quick test email -->
                    <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:16px 18px;margin-bottom:20px">
                        <p style="font-size:13px;font-weight:700;color:#111827;margin:0 0 10px">📧 Send yourself a test email</p>
                        <div style="display:flex;gap:8px;align-items:center">
                            <input id="sd-test-email" class="sd-input" type="email" style="flex:1;margin:0"
                                value="<?php echo esc_attr( $opts['notification_email'] ?? get_option( 'admin_email' ) ); ?>"
                                placeholder="you@example.com">
                            <button class="sd-btn sd-btn-primary" type="button" style="flex:0;white-space:nowrap;padding:11px 16px" id="sd-test-btn">Send test</button>
                        </div>
                        <p id="sd-test-result" style="font-size:12px;margin:8px 0 0;display:none"></p>
                    </div>

                    <!-- Free vs Pro comparison -->
                    <div class="sd-plan-grid">
                        <div class="sd-plan">
                            <div class="sd-plan-name">Free (this plugin)</div>
                            <ul class="sd-plan-features">
                                <li>Visual feedback widget</li>
                                <li>Fix requests dashboard</li>
                                <li>Email alerts (wp_mail)</li>
                                <li>Custom SMTP</li>
                                <li>Site health monitoring</li>
                                <li>404 log &amp; redirects</li>
                                <li>Cache &amp; site tools</li>
                            </ul>
                        </div>
                        <div class="sd-plan pro">
                            <div class="sd-plan-badge">Pro / Agency</div>
                            <div class="sd-plan-name">Add-ons</div>
                            <ul class="sd-plan-features">
                                <li>Mailgun / SendGrid delivery</li>
                                <li>Webhook ticket workflows</li>
                                <li>Jira / Linear / GitHub / Teamwork</li>
                                <li>White-label branding</li>
                                <li>Booking CTA</li>
                                <li>Central client reporting</li>
                                <li>Agency workflow tools</li>
                            </ul>
                        </div>
                    </div>

                    <a href="<?php echo esc_url( $plans_url ); ?>"
                        target="_blank" rel="noopener" class="sd-upsell-btn">
                        View Pro &amp; Agency add-ons →
                    </a>
                    <div class="sd-upsell-sub">Download from <strong>fixseal.dmitru.com</strong> · Install alongside this plugin</div>

                    <!-- Opt-ins -->
                    <div style="margin-top:20px;display:flex;flex-direction:column;gap:10px">
                        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:12px 14px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:9px">
                            <input type="checkbox" id="sd-monitoring-opt-in" style="width:16px;height:16px;cursor:pointer;margin-top:2px;flex-shrink:0" checked>
                            <span style="font-size:13px;color:#374151;line-height:1.5">
                                <strong style="display:block;margin-bottom:2px">Enable site monitoring</strong>
                                Automatic background checks every 6 hours — SSL, speed, updates, forms.
                            </span>
                        </label>
                        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:12px 14px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:9px">
                            <input type="checkbox" id="sd-powered-by-opt-in" style="width:16px;height:16px;cursor:pointer;margin-top:2px;flex-shrink:0">
                            <span style="font-size:13px;color:#374151;line-height:1.5">
                                <strong style="display:block;margin-bottom:2px">Show "Powered by FixSeal" in the popup</strong>
                                Displays a small credit link inside the feedback overlay. Helps spread the word — thank you! You can change this in Settings anytime.
                            </span>
                        </label>
                    </div>

                    <div class="sd-btn-row" style="margin-top:24px">
                        <button class="sd-btn sd-btn-primary" type="button" id="sd-finish-btn">Go to Dashboard →</button>
                        <button class="sd-btn sd-btn-ghost" type="button" data-sd-step="4">← Back</button>
                    </div>
                </div>

            </main>
        </div>
        <?php wp_print_scripts( 'fixseal-setup' ); ?>
        </body>
        </html>
        <?php
        exit; // prevent WP from wrapping with admin chrome
    }
}
