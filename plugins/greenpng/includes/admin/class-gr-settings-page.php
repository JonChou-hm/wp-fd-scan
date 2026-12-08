<?php
/**
 * Settings page (docs/06 §1 first submenu, OQ-1 decision): the
 * owner-facing switches over the settings row every module already
 * reads. Three tabs — General, Security, Attribution — each saving
 * behind the double gate with an audit row carrying the recursive
 * diff of what moved.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Cart\Gr_Cart_Recovery;
use GreenPNG\Core\Gr_Secrets;
use GreenPNG\Core\Gr_Settings;
use GreenPNG\Core\Gr_Smtp_Manager;
use GreenPNG\Security\Gr_Access_Rules;
use GreenPNG\Security\Gr_Ip_Resolver;
use GreenPNG\Security\Gr_Login_Protection;
use GreenPNG\Storage\Gr_Audit_Repository;
use GreenPNG\Storage\Gr_Uninstall;

/**
 * Global switches, grouped by tab.
 */
final class Gr_Settings_Page {

    /** Menu slug; the first submenu entry under the top-level menu. */
    public const SLUG = 'greenpng-settings';

    /** Nonce action for every save on this page. */
    public const NONCE_ACTION = 'greenpng_settings_save';

    /** Nonce field name. */
    public const NONCE_FIELD = '_greenpng_settings_nonce';

    /** Save POST marker. */
    public const ACTION_SAVE = 'save';

    /** General tab key. */
    public const TAB_GENERAL = 'general';

    /** Security tab key. */
    public const TAB_SECURITY = 'security';

    /** Attribution tab key. */
    public const TAB_ATTRIBUTION = 'attribution';

    /** Notifications tab key. */
    public const TAB_NOTIFICATIONS = 'notifications';

    /** Attribution model vocabulary (the five documented models). */
    public const MODELS = array( 'first', 'last', 'linear', 'position', 'time_decay' );

    /** Action-mode vocabulary. */
    public const ACTION_MODES = array( 'log', 'block' );

    /** Encryption modes for SMTP. */
    public const ENCRYPTION_MODES = array( 'none', 'ssl', 'tls' );

    /** Available notification events. */
    public const NOTIFICATION_EVENTS = array( 'conversion', 'lead', 'security_lockout' );

    /** Cookie window ceiling, days. */
    public const MAX_COOKIE_DAYS = 365;

    /**
     * Hook registration: saves are handled on admin_init so the
     * post-save redirect is legal.
     *
     * @return void
     */
    public static function register_hooks(): void {
        add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
    }

    /**
     * Dispatches saves; each tab whitelists its own fields, so a
     * foreign POST key never reaches storage.
     *
     * @return void
     */
    public static function handle_actions(): void {
        if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD ) ) {
            return;
        }

        $action = isset( $_POST['greenpng_settings_action'] ) ? sanitize_key( (string) wp_unslash( $_POST['greenpng_settings_action'] ) ) : '';
        if ( self::ACTION_SAVE !== $action ) {
            return;
        }

        $tab = isset( $_POST['tab'] ) ? sanitize_key( (string) wp_unslash( $_POST['tab'] ) ) : '';

        $before = self::snapshot();
        if ( self::TAB_SECURITY === $tab ) {
            self::save_security();
        } elseif ( self::TAB_ATTRIBUTION === $tab ) {
            self::save_attribution();
        } elseif ( self::TAB_NOTIFICATIONS === $tab ) {
            self::save_notifications();
        } else {
            self::save_general();
        }
        $after = self::snapshot();

        if ( $before !== $after ) {
            ( new Gr_Audit_Repository() )->log(
                'save',
                'settings',
                $tab,
                $before,
                $after,
                get_current_user_id()
            );
        }

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'           => self::SLUG,
                    'tab'            => $tab,
                    'greenpng_saved' => 1,
                ),
                admin_url( 'admin.php' )
            )
        );
    }

    /**
     * The comparable view both sides of a save: every setting this
     * page can move plus the uninstall flag, in one flat array —
     * flat keys keep the audit diff readable end to end.
     *
     * @return array<string, mixed>
     */
    private static function snapshot(): array {
        $settings = new Gr_Settings();
        $keys     = array(
            'marketing_ip_anonymize',
            'marketing_consent_fallback',
            'security_enabled',
            'security_action_mode',
            'security_log_anonymize',
            'trust_proxy_headers',
            'trusted_proxies',
            'proxy_ip_header',
            'cloudflare_client_ip',
            'probe_enabled',
            'behavior_enabled',
            'bot_verdict_threshold',
            'login_fail_threshold',
            'login_lockout_base',
            'login_lockout_action',
            'honeypot_enabled',
            'blackhole_enabled',
            'attribution_enabled',
            'attribution_cookie_days',
            'attribution_default_model',
            'cart_recovery_enabled',
            'cart_recovery_delay',
            'cart_recovery_subject',
            'smtp_enabled',
            'smtp_host',
            'smtp_port',
            'smtp_encryption',
            'smtp_auth',
            'smtp_user',
            'smtp_from_email',
            'smtp_from_name',
            'notify_email_enabled',
            'notify_email_recipients',
            'notify_email_events',
        );

        $out = array();
        foreach ( $keys as $key ) {
            $out[ $key ] = $settings->get( $key );
        }
        $out['delete_data_on_uninstall'] = get_option( Gr_Uninstall::DELETE_FLAG_OPTION, '0' );
        // The mail body template is an option this page can move, so
        // it rides the audit diff like every other movable value.
        $out[ Gr_Cart_Recovery::TEMPLATE_OPTION ] = get_option( Gr_Cart_Recovery::TEMPLATE_OPTION, '' );

        return $out;
    }

    /**
     * Closes the running form table, prints a section heading, and
     * opens the next table, so one form can carry titled groups.
     *
     * @param string $title       Section title.
     * @param string $description Optional one-line explanation.
     * @return void
     */
    private static function section( string $title, string $description = '' ): void {
        echo '</table><h2 class="title">' . esc_html( $title ) . '</h2>';
        if ( '' !== $description ) {
            echo '<p class="description">' . esc_html( $description ) . '</p>';
        }
        echo '<table class="form-table" role="presentation">';
    }

    /**
     * Option labels of the visitor address header select, naming the
     * services that set each header.
     *
     * @return array<string, string>
     */
    private static function header_labels(): array {
        return array(
            'x-forwarded-for'           => __( 'X-Forwarded-For (most reverse proxies and load balancers)', 'greenpng' ),
            'cf-connecting-ip'          => __( 'CF-Connecting-IP (Cloudflare Tunnel, or Cloudflare in front of your own proxy)', 'greenpng' ),
            'true-client-ip'            => __( 'True-Client-IP (Akamai, Cloudflare Enterprise)', 'greenpng' ),
            'x-real-ip'                 => __( 'X-Real-IP (nginx, OpenResty)', 'greenpng' ),
            'fastly-client-ip'          => __( 'Fastly-Client-IP (Fastly)', 'greenpng' ),
            'x-sucuri-clientip'         => __( 'X-Sucuri-ClientIP (Sucuri)', 'greenpng' ),
            'incap-client-ip'           => __( 'Incap-Client-IP (Imperva)', 'greenpng' ),
            'cloudfront-viewer-address' => __( 'CloudFront-Viewer-Address (Amazon CloudFront)', 'greenpng' ),
            'ali-cdn-real-ip'           => __( 'Ali-Cdn-Real-Ip (Alibaba Cloud CDN)', 'greenpng' ),
            'eo-connecting-ip'          => __( 'EO-Connecting-IP (Tencent EdgeOne)', 'greenpng' ),
        );
    }

    /**
     * Display names of the edge services the resolver recognizes.
     *
     * @return array<string, string>
     */
    private static function provider_labels(): array {
        return array(
            'cloudflare' => 'Cloudflare',
            'akamai'     => 'Akamai',
            'fastly'     => 'Fastly',
            'sucuri'     => 'Sucuri',
            'imperva'    => 'Imperva',
            'cloudfront' => 'Amazon CloudFront',
            'alibaba'    => __( 'Alibaba Cloud CDN', 'greenpng' ),
            'edgeone'    => __( 'Tencent EdgeOne', 'greenpng' ),
        );
    }

    /**
     * What the resolver concluded on the request rendering this page,
     * with the setting change it needs when headers are being ignored.
     *
     * @return void
     */
    private static function render_ip_detection(): void {
        $trace     = Gr_Ip_Resolver::inspect();
        $labels    = self::provider_labels();
        $providers = array();
        foreach ( $trace['providers'] as $provider ) {
            $providers[] = $labels[ $provider ] ?? $provider;
        }

        $rows = array(
            __( 'Connecting address', 'greenpng' )      => '' !== $trace['peer'] ? $trace['peer'] : __( 'none', 'greenpng' ),
            __( 'CDN or firewall headers', 'greenpng' ) => array() !== $providers ? implode( ', ', $providers ) : __( 'none', 'greenpng' ),
            __( 'Visitor address used', 'greenpng' )    => $trace['ip'],
        );

        echo '<ul class="greenpng-ip-detection">';
        foreach ( $rows as $label => $value ) {
            echo '<li>' . esc_html( $label ) . ': <code>' . esc_html( $value ) . '</code></li>';
        }
        echo '</ul>';

        $warn   = false;
        $header = '';
        switch ( $trace['via'] ) {
            case 'cloudflare':
                $note = __( 'This request came through Cloudflare: the connecting address is in Cloudflare\'s published ranges, so the visitor address is read from CF-Connecting-IP.', 'greenpng' );
                break;
            case 'proxy':
                /* translators: 1: header name, 2: proxy address. */
                $note = sprintf( __( 'The visitor address is read from %1$s, sent by the trusted proxy %2$s.', 'greenpng' ), $trace['header'], $trace['peer'] );
                break;
            case 'proxy_missing':
                $warn = true;
                /* translators: 1: proxy address, 2: header name. */
                $note = sprintf( __( '%1$s is a trusted proxy, but this request has no valid address in %2$s. Pick the header your proxy sends.', 'greenpng' ), $trace['peer'], $trace['header'] );
                break;
            default:
                $note = __( 'No CDN or proxy headers on this request: the connecting address is the visitor address.', 'greenpng' );

                if ( $trace['cloudflare_peer'] ) {
                    $warn = true;
                    $note = __( 'This request came through Cloudflare, but the Cloudflare option below is off, so every visitor is recorded with a Cloudflare address.', 'greenpng' );
                } elseif ( $trace['server_resolved'] ) {
                    $note = __( 'CDN or proxy headers are present, and the web server has already replaced the connecting address with the visitor address (for example Apache mod_remoteip or nginx real_ip). Nothing to change here.', 'greenpng' );
                } elseif ( array() !== $trace['providers'] ) {
                    $first  = $trace['providers'][0];
                    $header = Gr_Ip_Resolver::PROVIDER_HEADER[ $first ] ?? Gr_Ip_Resolver::DEFAULT_HEADER;
                } elseif ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || isset( $_SERVER['HTTP_X_REAL_IP'] ) ) {
                    $header = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? Gr_Ip_Resolver::DEFAULT_HEADER : 'x-real-ip';
                }

                if ( '' !== $header && '' !== $trace['peer'] ) {
                    $warn = true;
                    $note = sprintf(
                        /* translators: 1: connecting address, 2: header name. */
                        __( 'Proxy headers are present, but %1$s is not a trusted proxy, so they are ignored and every visitor is recorded as %1$s. If this site sits behind that service (with Cloudflare Tunnel, cloudflared connects from %1$s), add %1$s to the trusted proxies, turn on "Trust proxy headers", and choose %2$s.', 'greenpng' ),
                        $trace['peer'],
                        $header
                    );
                }
        }

        printf(
            '<p class="description" id="greenpng-ip-detection-note" style="%1$s">%2$s</p>',
            esc_attr( $warn ? 'color:#b32d2e' : '' ),
            esc_html( $note )
        );
        echo '<p class="description">' . esc_html__( 'This reflects your own request to this page. Requests that reach the site another way, for example directly on the server address, follow the same rules.', 'greenpng' ) . '</p>';
    }

    /**
     * Readable names for the attribution model words.
     *
     * @return array<string, string>
     */
    private static function model_labels(): array {
        return array(
            'first'      => __( 'First touch', 'greenpng' ),
            'last'       => __( 'Last touch', 'greenpng' ),
            'linear'     => __( 'Linear (equal credit)', 'greenpng' ),
            'position'   => __( 'Position-based (40/20/40)', 'greenpng' ),
            'time_decay' => __( 'Time decay', 'greenpng' ),
        );
    }

    /**
     * The login-lockout action select, shared with the Login
     * Protection page so both surfaces word the choice the same way.
     *
     * @param string $id Element id.
     * @return void
     */
    public static function login_action_select( string $id ): void {
        $current = Gr_Login_Protection::enforcing() ? Gr_Login_Protection::ACTION_BLOCK : Gr_Login_Protection::ACTION_LOG;
        ?>
        <select name="login_lockout_action" id="<?php echo esc_attr( $id ); ?>">
            <option value="<?php echo esc_attr( Gr_Login_Protection::ACTION_BLOCK ); ?>" <?php selected( Gr_Login_Protection::ACTION_BLOCK, $current ); ?>><?php echo esc_html__( 'Block sign-in and log it (recommended)', 'greenpng' ); ?></option>
            <option value="<?php echo esc_attr( Gr_Login_Protection::ACTION_LOG ); ?>" <?php selected( Gr_Login_Protection::ACTION_LOG, $current ); ?>><?php echo esc_html__( 'Log only, still allow sign-in', 'greenpng' ); ?></option>
        </select>
        <?php
    }

    /**
     * The posted login-lockout action, whitelisted; anything else
     * falls back to blocking.
     *
     * @return string
     */
    public static function posted_login_action(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify their own nonce first; the value is whitelist-checked below.
        $action = isset( $_POST['login_lockout_action'] ) ? sanitize_key( (string) wp_unslash( $_POST['login_lockout_action'] ) ) : '';

        return Gr_Login_Protection::ACTION_LOG === $action ? Gr_Login_Protection::ACTION_LOG : Gr_Login_Protection::ACTION_BLOCK;
    }

    /**
     * Reads a checkbox the way unchecked boxes POST: absent means 0.
     *
     * @param string $key POST key.
     * @return int 1 or 0.
     */
    private static function checkbox( string $key ): int {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); value is a strict '1' comparison.
        return isset( $_POST[ $key ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ? 1 : 0;
    }

    /**
     * General tab: privacy defaults, the retention entry point, and
     * the uninstall behavior flag.
     *
     * @return void
     */
    private static function save_general(): void {
        $settings = new Gr_Settings();

        $settings->set( 'marketing_ip_anonymize', self::checkbox( 'marketing_ip_anonymize' ) );
        $settings->set( 'marketing_consent_fallback', self::checkbox( 'marketing_consent_fallback' ) );

        // The uninstall flag lives as its own autoload=no option; off
        // removes the row entirely so the default is absence, not a
        // stored zero someone could mistrust.
        if ( 1 === self::checkbox( 'delete_data_on_uninstall' ) ) {
            update_option( Gr_Uninstall::DELETE_FLAG_OPTION, '1' );
        } else {
            delete_option( Gr_Uninstall::DELETE_FLAG_OPTION );
        }
    }

    /**
     * Security tab: the master switch, action mode, anonymization,
     * proxy trust, and the probe switch.
     *
     * @return void
     */
    private static function save_security(): void {
        $settings = new Gr_Settings();

        $settings->set( 'security_enabled', self::checkbox( 'security_enabled' ) );
        $settings->set( 'security_log_anonymize', self::checkbox( 'security_log_anonymize' ) );
        $settings->set( 'trust_proxy_headers', self::checkbox( 'trust_proxy_headers' ) );
        $settings->set( 'probe_enabled', self::checkbox( 'probe_enabled' ) );
        $settings->set( 'behavior_enabled', self::checkbox( 'behavior_enabled' ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); the value is whitelist-checked below.
        $mode = isset( $_POST['security_action_mode'] ) ? sanitize_key( (string) wp_unslash( $_POST['security_action_mode'] ) ) : 'log';
        $settings->set( 'security_action_mode', in_array( $mode, self::ACTION_MODES, true ) ? $mode : 'log' );

        // Proxy list: comma-separated CIDRs and bare addresses; kept
        // as a cleaned array, every entry still validated by the
        // resolver when it is used.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); free-text list parsed and trimmed below.
        $raw  = isset( $_POST['trusted_proxies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['trusted_proxies'] ) ) : '';
        $list = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
        $settings->set( 'trusted_proxies', array_slice( $list, 0, 20 ) );

        $settings->set( 'cloudflare_client_ip', self::checkbox( 'cloudflare_client_ip' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); the value is whitelist-checked below.
        $header = isset( $_POST['proxy_ip_header'] ) ? sanitize_key( (string) wp_unslash( $_POST['proxy_ip_header'] ) ) : Gr_Ip_Resolver::DEFAULT_HEADER;
        $settings->set( 'proxy_ip_header', isset( Gr_Ip_Resolver::HEADERS[ $header ] ) ? $header : Gr_Ip_Resolver::DEFAULT_HEADER );

        // Engine dials that were settings keys with no writer until
        // v1.0.1 (ADR-0009 D5); every number clamps to the same range
        // its engine enforces on read.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); absint coerces before the clamp.
        $fail_threshold = isset( $_POST['login_fail_threshold'] ) ? absint( (int) wp_unslash( $_POST['login_fail_threshold'] ) ) : 5;
        $settings->set( 'login_fail_threshold', max( 2, min( 100, $fail_threshold ) ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); absint coerces before the clamp.
        $lockout_base = isset( $_POST['login_lockout_base'] ) ? absint( (int) wp_unslash( $_POST['login_lockout_base'] ) ) : 300;
        $settings->set( 'login_lockout_base', max( 60, min( 86400, $lockout_base ) ) );
        $settings->set( 'login_lockout_action', self::posted_login_action() );

        $settings->set( 'honeypot_enabled', self::checkbox( 'honeypot_enabled' ) );
        $settings->set( 'blackhole_enabled', self::checkbox( 'blackhole_enabled' ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); absint coerces before the clamp.
        $verdict_threshold = isset( $_POST['bot_verdict_threshold'] ) ? absint( (int) wp_unslash( $_POST['bot_verdict_threshold'] ) ) : 70;
        $settings->set( 'bot_verdict_threshold', max( 1, min( 100, $verdict_threshold ) ) );
    }

    /**
     * Attribution tab: enablement, cookie window, default model, and
     * the cart-recovery controls (ADR-0015 D4).
     *
     * @return void
     */
    private static function save_attribution(): void {
        $settings = new Gr_Settings();

        $settings->set( 'attribution_enabled', self::checkbox( 'attribution_enabled' ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); value is absint-clamped.
        $days = isset( $_POST['attribution_cookie_days'] ) ? absint( (int) wp_unslash( $_POST['attribution_cookie_days'] ) ) : 30;
        $settings->set( 'attribution_cookie_days', max( 1, min( self::MAX_COOKIE_DAYS, $days ) ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); the value is whitelist-checked below.
        $model = isset( $_POST['attribution_default_model'] ) ? sanitize_key( (string) wp_unslash( $_POST['attribution_default_model'] ) ) : 'last';
        $settings->set( 'attribution_default_model', in_array( $model, self::MODELS, true ) ? $model : 'last' );

        // Cart recovery: the master ask. Off means no checkbox on
        // checkout, no capture, no mail — the whole feature, one arm.
        $settings->set( 'cart_recovery_enabled', self::checkbox( 'cart_recovery_enabled' ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); absint coerces before the clamp.
        $delay = isset( $_POST['cart_recovery_delay'] ) ? absint( (int) wp_unslash( $_POST['cart_recovery_delay'] ) ) : 15;
        $settings->set( 'cart_recovery_delay', max( Gr_Cart_Recovery::DELAY_MIN, min( Gr_Cart_Recovery::DELAY_MAX, $delay ) ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); sanitize_text_field runs below.
        $subject = isset( $_POST['cart_recovery_subject'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['cart_recovery_subject'] ) ) : '';
        $subject = substr( $subject, 0, 191 );
        $settings->set( 'cart_recovery_subject', '' !== $subject ? $subject : Gr_Settings::defaults()['cart_recovery_subject'] );

        // The mail body: owner markup through wp_kses_post, bounded,
        // and only stored when both links survive — a recovery mail
        // without its recovery and unsubscribe links cannot do its
        // job, so an invalid template falls back to the built-in
        // default rather than reaching a mailbox.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions().
        $template = isset( $_POST['cart_recovery_template'] ) ? wp_kses_post( wp_unslash( $_POST['cart_recovery_template'] ) ) : '';
        $template = substr( $template, 0, Gr_Cart_Recovery::TEMPLATE_MAX );

        if ( Gr_Cart_Recovery::template_is_valid( $template ) ) {
            if ( '' !== get_option( Gr_Cart_Recovery::TEMPLATE_OPTION, '' ) ) {
                update_option( Gr_Cart_Recovery::TEMPLATE_OPTION, $template );
            } else {
                add_option( Gr_Cart_Recovery::TEMPLATE_OPTION, $template, '', 'no' );
            }
        } else {
            // Veto to the default: an absent option reads as the
            // built-in default on every render.
            delete_option( Gr_Cart_Recovery::TEMPLATE_OPTION );
        }
    }

    /**
     * Notifications tab: SMTP server configurations and event subscriptions.
     *
     * @return void
     */
    private static function save_notifications(): void {
        $settings = new Gr_Settings();

        // 1. SMTP Settings
        $settings->set( 'smtp_enabled', self::checkbox( 'smtp_enabled' ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); sanitized below.
        $host = isset( $_POST['smtp_host'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['smtp_host'] ) ) : '';
        $settings->set( 'smtp_host', substr( $host, 0, 191 ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); absint coerces before clamp.
        $port = isset( $_POST['smtp_port'] ) ? absint( (int) wp_unslash( $_POST['smtp_port'] ) ) : 465;
        $settings->set( 'smtp_port', max( 1, min( 65535, $port ) ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); checked against whitelist.
        $encryption = isset( $_POST['smtp_encryption'] ) ? sanitize_key( (string) wp_unslash( $_POST['smtp_encryption'] ) ) : 'ssl';
        $settings->set( 'smtp_encryption', in_array( $encryption, self::ENCRYPTION_MODES, true ) ? $encryption : 'ssl' );

        $settings->set( 'smtp_auth', self::checkbox( 'smtp_auth' ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); sanitized below.
        $user = isset( $_POST['smtp_user'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['smtp_user'] ) ) : '';
        $settings->set( 'smtp_user', substr( $user, 0, 191 ) );

        // Taken verbatim, as core does for passwords: any text sanitizer
        // would silently drop characters the mail server expects. The
        // value is only sealed by Gr_Secrets (AES-256-GCM) and handed to
        // PHPMailer; it is never echoed or stored in clear.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in handle_actions(); raw password by design, see above.
        $entered_pass = isset( $_POST['smtp_pass'] ) ? (string) wp_unslash( $_POST['smtp_pass'] ) : '';

        if ( 1 === self::checkbox( 'smtp_pass_clear' ) ) {
            Gr_Secrets::forget( Gr_Secrets::SMTP_PASS_OPTION );
        } elseif ( '' !== trim( $entered_pass ) ) {
            Gr_Secrets::store( Gr_Secrets::SMTP_PASS_OPTION, $entered_pass );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); sanitize_email runs below.
        $from_email = isset( $_POST['smtp_from_email'] ) ? sanitize_email( (string) wp_unslash( $_POST['smtp_from_email'] ) ) : '';
        $settings->set( 'smtp_from_email', $from_email );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); sanitize_text_field runs below.
        $from_name = isset( $_POST['smtp_from_name'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['smtp_from_name'] ) ) : '';
        $settings->set( 'smtp_from_name', substr( $from_name, 0, 191 ) );

        // 2. Notification Hub Subscriptions
        $settings->set( 'notify_email_enabled', self::checkbox( 'notify_email_enabled' ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); parsed and sanitized email array below.
        $raw_recipients   = isset( $_POST['notify_email_recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notify_email_recipients'] ) ) : '';
        $recipients_list  = preg_split( '/[\r\n,]+/', $raw_recipients );
        $clean_recipients = array();
        if ( is_array( $recipients_list ) ) {
            foreach ( $recipients_list as $email ) {
                $email = sanitize_email( trim( (string) $email ) );
                if ( '' !== $email && is_email( $email ) ) {
                    $clean_recipients[] = $email;
                }
            }
        }
        $settings->set( 'notify_email_recipients', implode( ', ', array_unique( $clean_recipients ) ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); every entry passes sanitize_key and the closed whitelist below.
        $raw_events   = isset( $_POST['notify_email_events'] ) && is_array( $_POST['notify_email_events'] ) ? map_deep( wp_unslash( $_POST['notify_email_events'] ), 'sanitize_text_field' ) : array();
        $clean_events = array();
        foreach ( $raw_events as $event ) {
            $event_str = sanitize_key( (string) $event );
            if ( in_array( $event_str, self::NOTIFICATION_EVENTS, true ) ) {
                $clean_events[] = $event_str;
            }
        }
        $settings->set( 'notify_email_events', array_values( array_unique( $clean_events ) ) );

        // 3. Test Email Trigger
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); the button press itself is the owner's word.
        if ( isset( $_POST['send_test_email'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions(); fallback to admin_email.
            $test_to = isset( $_POST['test_email_recipient'] ) ? sanitize_email( (string) wp_unslash( $_POST['test_email_recipient'] ) ) : '';
            if ( '' === $test_to || ! is_email( $test_to ) ) {
                $test_to = (string) get_option( 'admin_email', 'admin@example.com' );
            }
            $result = Gr_Smtp_Manager::test_connection( $test_to );
            set_transient( 'greenpng_smtp_test_result_' . get_current_user_id(), $result, 60 );
        }
    }

    /**
     * Page output: tab bar plus the active tab's form.
     *
     * @return void
     */
    public static function render(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch on an owner-gated screen.
        $tab = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : self::TAB_GENERAL;
        if ( ! in_array( $tab, array( self::TAB_GENERAL, self::TAB_SECURITY, self::TAB_ATTRIBUTION, self::TAB_NOTIFICATIONS ), true ) ) {
            $tab = self::TAB_GENERAL;
        }

        $settings = new Gr_Settings();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only PRG flag on an owner-gated screen.
        $saved = isset( $_GET['greenpng_saved'] ) ? 1 : 0;

        // The one-shot test verdict rides the redirected GET only:
        // the PRG flow's POST-side render (the response the browser
        // never shows) also reaches this code, and a naked
        // read-and-delete there would consume the verdict before the
        // greenpng_saved GET can display it. The flag is what separates
        // the two renders.
        $test_result = null;
        if ( $saved ) {
            $test_result = get_transient( 'greenpng_smtp_test_result_' . get_current_user_id() );
            if ( false !== $test_result && is_array( $test_result ) ) {
                delete_transient( 'greenpng_smtp_test_result_' . get_current_user_id() );
            } else {
                $test_result = null;
            }
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Settings', 'greenpng' ); ?></h1>
            <hr class="wp-header-end" />

            <?php if ( $saved ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Settings saved.', 'greenpng' ); ?></p></div>
            <?php endif; ?>

            <?php if ( null !== $test_result ) : ?>
                <?php $is_success = ! empty( $test_result['success'] ); ?>
                <div class="notice notice-<?php echo $is_success ? 'success' : 'error'; ?> is-dismissible">
                    <p><strong><?php echo esc_html__( 'SMTP test result:', 'greenpng' ); ?></strong> <?php echo esc_html( (string) ( $test_result['message'] ?? '' ) ); ?></p>
                </div>
            <?php endif; ?>

            <nav class="nav-tab-wrapper">
                <?php
                $tabs = array(
                    self::TAB_GENERAL       => __( 'General', 'greenpng' ),
                    self::TAB_SECURITY      => __( 'Security', 'greenpng' ),
                    self::TAB_ATTRIBUTION   => __( 'Attribution', 'greenpng' ),
                    self::TAB_NOTIFICATIONS => __( 'Notifications & SMTP', 'greenpng' ),
                );
                foreach ( $tabs as $key => $label ) :
                    $class = ( $key === $tab ) ? ' nav-tab-active' : '';
                    ?>
                    <a class="nav-tab<?php echo esc_attr( $class ); ?>"
                        href="<?php echo esc_attr( '?page=' . self::SLUG . '&amp;tab=' . $key ); ?>">
                        <?php echo esc_html( (string) $label ); ?>
                    </a>
                    <?php endforeach; ?>
            </nav>

            <form method="post">
                <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
                <input type="hidden" name="greenpng_settings_action" value="<?php echo esc_attr( self::ACTION_SAVE ); ?>" />
                <input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
                <table class="form-table" role="presentation">
                    <?php if ( self::TAB_GENERAL === $tab ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Anonymize marketing IPs', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="marketing_ip_anonymize" value="1" <?php checked( 1, (int) $settings->get( 'marketing_ip_anonymize' ) ); ?> />
                                    <?php echo esc_html__( 'Store marketing-track addresses anonymized (on by default).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Consent fallback', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="marketing_consent_fallback" value="1" <?php checked( 1, (int) $settings->get( 'marketing_consent_fallback' ) ); ?> />
                                    <?php echo esc_html__( 'Track marketing data when no Consent API is present (off by default).', 'greenpng' ); ?>
                                </label>
                                <p class="description">
                                    <?php
                                    echo function_exists( 'wp_has_consent' )
                                        ? esc_html__( 'A WP Consent API plugin is active, so each visitor\'s own choice decides and this switch is not used.', 'greenpng' )
                                        : esc_html__( 'No WP Consent API plugin is active. While this is off, attribution, conversion forwarding, behavior signals, and cart recovery record nobody. Turn it on only where your privacy rules allow tracking without a consent banner.', 'greenpng' );
                                    ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Data retention', 'greenpng' ); ?></th>
                            <td>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=greenpng-retention' ) ); ?>"><?php echo esc_html__( 'Open the Data Retention page', 'greenpng' ); ?></a>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Delete data on uninstall', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( '1', (string) get_option( Gr_Uninstall::DELETE_FLAG_OPTION, '0' ) ); ?> />
                                    <?php echo esc_html__( 'Remove every plugin table and option when the plugin is uninstalled (off by default: data belongs to the site owner).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                    <?php elseif ( self::TAB_SECURITY === $tab ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Security engine', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="security_enabled" value="1" <?php checked( 1, (int) $settings->get( 'security_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Master switch for every traffic-security engine (on by default).', 'greenpng' ); ?>
                                </label>
                                <p class="description">
                                    <?php echo esc_html__( 'Firewall rules, IP lists and challenges are configured on the Firewall page.', 'greenpng' ); ?>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Gr_Firewall_Page::SLUG ) ); ?>"><?php echo esc_html__( 'Open the Firewall page', 'greenpng' ); ?></a>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Anonymize security logs', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="security_log_anonymize" value="1" <?php checked( 1, (int) $settings->get( 'security_log_anonymize' ) ); ?> />
                                    <?php echo esc_html__( 'Store security-log addresses anonymized (off by default: full addresses on the legitimate-interest track; degrades ban precision).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <?php self::section( __( 'Visitor addresses', 'greenpng' ), __( 'When the site sits behind Cloudflare, another CDN or firewall service, or a reverse proxy, the visitor address arrives in a request header. A wrong setting makes every visitor look like the proxy.', 'greenpng' ) ); ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Detected on this request', 'greenpng' ); ?></th>
                            <td id="greenpng-ip-detection"><?php self::render_ip_detection(); ?></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Cloudflare', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="cloudflare_client_ip" value="1" <?php checked( 1, (int) $settings->get( 'cloudflare_client_ip' ) ); ?> />
                                    <?php echo esc_html__( 'Use the CF-Connecting-IP header when the connecting address is in Cloudflare\'s published ranges (on by default; nothing else to set when Cloudflare proxies the site directly).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Trust proxy headers', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="trust_proxy_headers" value="1" <?php checked( 1, (int) $settings->get( 'trust_proxy_headers' ) ); ?> />
                                    <?php echo esc_html__( 'Read the visitor address from the header below, only on requests from the trusted proxies (off by default: the connecting address only). Needed for Cloudflare Tunnel, other CDN and firewall services, and load balancers.', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-trusted-proxies"><?php echo esc_html__( 'Trusted proxies', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="text" name="trusted_proxies" id="greenpng-trusted-proxies" class="regular-text"
                                    value="<?php echo esc_attr( implode( ', ', (array) $settings->get( 'trusted_proxies' ) ) ); ?>" />
                                <p class="description"><?php echo esc_html__( 'Comma-separated addresses or CIDR ranges, at most 20: the addresses your proxy connects from. For Cloudflare Tunnel, that is the machine or container running cloudflared.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-proxy-ip-header"><?php echo esc_html__( 'Visitor address header', 'greenpng' ); ?></label></th>
                            <td>
                                <select name="proxy_ip_header" id="greenpng-proxy-ip-header">
                                    <?php foreach ( self::header_labels() as $header => $label ) : ?>
                                        <option value="<?php echo esc_attr( $header ); ?>" <?php selected( $header, Gr_Ip_Resolver::header_setting() ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php echo esc_html__( 'Pick the header your proxy sets itself. A header the proxy only passes through can be forged by any visitor.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <?php self::section( __( 'Bot detection', 'greenpng' ) ); ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Client probe', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="probe_enabled" value="1" <?php checked( 1, (int) $settings->get( 'probe_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Collect client safety signals (on by default; disclosed in the readme).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Behavior signals', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="behavior_enabled" value="1" <?php checked( 1, (int) $settings->get( 'behavior_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Collect dwell time, scroll depth, rage and dead clicks for consenting visitors only (off by default; marketing consent required).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-verdict-threshold"><?php echo esc_html__( 'Bot verdict threshold', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="number" name="bot_verdict_threshold" id="greenpng-verdict-threshold" class="small-text" min="1" max="100"
                                    value="<?php echo esc_attr( (string) (int) $settings->get( 'bot_verdict_threshold' ) ); ?>" />
                                <?php echo esc_html__( 'probe score (1 to 100, default 70: two corroborating signals). At or above it a session is treated as a bot and its conversions are not forwarded to analytics.', 'greenpng' ); ?>
                            </td>
                        </tr>
                        <?php self::section( __( 'Login protection', 'greenpng' ) ); ?>
                        <tr>
                            <th scope="row"><label for="greenpng-login-action"><?php echo esc_html__( 'When an address is locked out', 'greenpng' ); ?></label></th>
                            <td>
                                <?php self::login_action_select( 'greenpng-login-action' ); ?>
                                <p class="description">
                                    <?php echo esc_html__( 'A lockout only affects signing in; the locked address can still browse and buy. Your own address can be put on the allow list.', 'greenpng' ); ?>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Gr_Login_Protection_Page::SLUG ) ); ?>"><?php echo esc_html__( 'Open Login Protection', 'greenpng' ); ?></a>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-fail-threshold"><?php echo esc_html__( 'Login failure threshold', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="number" name="login_fail_threshold" id="greenpng-fail-threshold" class="small-text" min="2" max="100"
                                    value="<?php echo esc_attr( (string) (int) $settings->get( 'login_fail_threshold' ) ); ?>" />
                                <?php echo esc_html__( 'failed sign-ins before the address locks out (2 to 100, default 5).', 'greenpng' ); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-lockout-base"><?php echo esc_html__( 'Lockout base duration', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="number" name="login_lockout_base" id="greenpng-lockout-base" class="small-text" min="60" max="86400"
                                    value="<?php echo esc_attr( (string) (int) $settings->get( 'login_lockout_base' ) ); ?>" />
                                <?php echo esc_html__( 'seconds; each round doubles, capped at 24 hours (default 300).', 'greenpng' ); ?>
                            </td>
                        </tr>
                        <?php self::section( __( 'Bot traps', 'greenpng' ) ); ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Honeypot traps', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="honeypot_enabled" value="1" <?php checked( 1, (int) $settings->get( 'honeypot_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Add hidden trap fields to the login and registration forms (off by default).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Blackhole trap', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="blackhole_enabled" value="1" <?php checked( 1, (int) $settings->get( 'blackhole_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Declare a disallowed trap path in robots.txt and answer crawls of it (off by default).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-action-mode"><?php echo esc_html__( 'When a trap is triggered', 'greenpng' ); ?></label></th>
                            <td>
                                <select name="security_action_mode" id="greenpng-action-mode">
                                    <option value="log" <?php selected( 'log', (string) $settings->get( 'security_action_mode' ) ); ?>><?php echo esc_html__( 'Log only (default)', 'greenpng' ); ?></option>
                                    <option value="block" <?php selected( 'block', (string) $settings->get( 'security_action_mode' ) ); ?>><?php echo esc_html__( 'Log and block', 'greenpng' ); ?></option>
                                </select>
                                <p class="description"><?php echo esc_html__( 'Log and block refuses a login or registration that filled a honeypot field, and locks an address that crawls the blackhole path out of the whole site for 24 hours.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                    <?php elseif ( self::TAB_ATTRIBUTION === $tab ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Attribution engine', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="attribution_enabled" value="1" <?php checked( 1, (int) $settings->get( 'attribution_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Record touchpoints and bind conversions (on by default).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-cookie-days"><?php echo esc_html__( 'Cookie window', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="number" name="attribution_cookie_days" id="greenpng-cookie-days" class="small-text" min="1" max="<?php echo esc_attr( (string) self::MAX_COOKIE_DAYS ); ?>"
                                    value="<?php echo esc_attr( (string) (int) $settings->get( 'attribution_cookie_days' ) ); ?>" />
                                <?php echo esc_html__( 'days (1 to 365, default 30).', 'greenpng' ); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-default-model"><?php echo esc_html__( 'Default model', 'greenpng' ); ?></label></th>
                            <td>
                                <select name="attribution_default_model" id="greenpng-default-model">
                                    <?php foreach ( self::model_labels() as $model => $model_label ) : ?>
                                        <option value="<?php echo esc_attr( $model ); ?>" <?php selected( $model, (string) $settings->get( 'attribution_default_model' ) ); ?>><?php echo esc_html( $model_label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php echo esc_html__( 'Reports compare all five models; this is the highlighted default.', 'greenpng' ); ?>
                            </td>
                        </tr>
                        <?php self::section( __( 'Abandoned cart recovery', 'greenpng' ) ); ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Cart recovery', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="cart_recovery_enabled" value="1" <?php checked( 1, (int) $settings->get( 'cart_recovery_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Offer shoppers a recovery link by mail when a consented checkout is left behind (off by default; the mail rides this site\'s own wp_mail, never a third-party service).', 'greenpng' ); ?>
                                </label>
                                <?php if ( ! function_exists( 'wp_has_consent' ) && 1 !== (int) $settings->get( 'marketing_consent_fallback' ) ) : ?>
                                    <p class="description" id="greenpng-cart-consent-warning" style="color:#b32d2e">
                                        <?php echo esc_html__( 'No consent plugin is active and the consent fallback is off, so no shopper email can be captured yet. Install a WP Consent API plugin, or turn on "Consent fallback" on the General tab.', 'greenpng' ); ?>
                                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . self::TAB_GENERAL ) ); ?>"><?php echo esc_html__( 'General tab', 'greenpng' ); ?></a>
                                    </p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-cart-delay"><?php echo esc_html__( 'Recovery delay', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="number" name="cart_recovery_delay" id="greenpng-cart-delay" class="small-text" min="<?php echo esc_attr( (string) Gr_Cart_Recovery::DELAY_MIN ); ?>" max="<?php echo esc_attr( (string) Gr_Cart_Recovery::DELAY_MAX ); ?>"
                                    value="<?php echo esc_attr( (string) (int) $settings->get( 'cart_recovery_delay' ) ); ?>" />
                                <?php echo esc_html__( 'minutes after capture before the abandonment check runs (5 to 120, default 15).', 'greenpng' ); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-cart-subject"><?php echo esc_html__( 'Recovery mail subject', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="text" name="cart_recovery_subject" id="greenpng-cart-subject" class="regular-text"
                                    value="<?php echo esc_attr( (string) $settings->get( 'cart_recovery_subject' ) ); ?>" />
                                <p class="description"><?php echo esc_html__( '{site} becomes the site name; empty falls back to the default subject.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-cart-template"><?php echo esc_html__( 'Recovery mail body', 'greenpng' ); ?></label></th>
                            <td>
                                <textarea name="cart_recovery_template" id="greenpng-cart-template" class="large-text code" rows="6" cols="50"><?php echo esc_textarea( (string) get_option( Gr_Cart_Recovery::TEMPLATE_OPTION, '' ) ); ?></textarea>
                                <p class="description">
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: 1: required link placeholders, 2: available placeholders, 3: length ceiling. */
                                            __( 'Both links are required: %1$s. Also available: %2$s. At most %3$d characters; empty or invalid falls back to the built-in default. Basic markup only.', 'greenpng' ),
                                            '{recover_url} {unsubscribe}',
                                            '{site} {items} {total}',
                                            Gr_Cart_Recovery::TEMPLATE_MAX
                                        )
                                    );
                                    ?>
                                </p>
                            </td>
                        </tr>
                    <?php elseif ( self::TAB_NOTIFICATIONS === $tab ) : ?>
                        <?php self::section( __( 'Outgoing mail (SMTP)', 'greenpng' ), __( 'Optional. When on, every email this WordPress site sends goes through the SMTP server below; no separate SMTP plugin is needed. Leave it off if another plugin already handles mail.', 'greenpng' ) ); ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Enable SMTP dispatch', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="smtp_enabled" value="1" <?php checked( 1, (int) $settings->get( 'smtp_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Use built-in SMTP to deliver all outgoing emails from this WordPress site.', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-smtp-host"><?php echo esc_html__( 'SMTP host', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="text" name="smtp_host" id="greenpng-smtp-host" class="regular-text"
                                    placeholder="smtp.example.com"
                                    value="<?php echo esc_attr( (string) $settings->get( 'smtp_host' ) ); ?>" />
                                <p class="description"><?php echo esc_html__( 'Hostname of your SMTP provider (e.g., smtp.gmail.com, smtp.feishu.cn, smtp.office365.com).', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-smtp-port"><?php echo esc_html__( 'SMTP port', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="number" name="smtp_port" id="greenpng-smtp-port" class="small-text" min="1" max="65535"
                                    value="<?php echo esc_attr( (string) (int) $settings->get( 'smtp_port' ) ); ?>" />
                                <p class="description"><?php echo esc_html__( 'Common ports: 465 (SSL/TLS), 587 (STARTTLS), 25 (Plain).', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-smtp-encryption"><?php echo esc_html__( 'Encryption', 'greenpng' ); ?></label></th>
                            <td>
                                <select name="smtp_encryption" id="greenpng-smtp-encryption">
                                    <option value="ssl" <?php selected( 'ssl', (string) $settings->get( 'smtp_encryption' ) ); ?>><?php echo esc_html__( 'SSL/TLS (usually port 465)', 'greenpng' ); ?></option>
                                    <option value="tls" <?php selected( 'tls', (string) $settings->get( 'smtp_encryption' ) ); ?>><?php echo esc_html__( 'STARTTLS (usually port 587)', 'greenpng' ); ?></option>
                                    <option value="none" <?php selected( 'none', (string) $settings->get( 'smtp_encryption' ) ); ?>><?php echo esc_html__( 'None (usually port 25, not recommended)', 'greenpng' ); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Authentication', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="smtp_auth" value="1" <?php checked( 1, (int) $settings->get( 'smtp_auth' ) ); ?> />
                                    <?php echo esc_html__( 'Log in to the SMTP server (required by almost all mail services).', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-smtp-user"><?php echo esc_html__( 'SMTP username', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="text" name="smtp_user" id="greenpng-smtp-user" class="regular-text" autocomplete="off"
                                    value="<?php echo esc_attr( (string) $settings->get( 'smtp_user' ) ); ?>" />
                                <p class="description"><?php echo esc_html__( 'Your mail account username or full email address.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-smtp-pass"><?php echo esc_html__( 'SMTP password', 'greenpng' ); ?></label></th>
                            <td>
                                <?php
                                $has_pass = '' !== Gr_Secrets::reveal( Gr_Secrets::SMTP_PASS_OPTION );
                                ?>
                                <input type="password" name="smtp_pass" id="greenpng-smtp-pass" class="regular-text" autocomplete="new-password"
                                    placeholder="<?php echo $has_pass ? esc_attr( (string) __( '●●●●●●●● (Password saved, leave empty to keep unchanged)', 'greenpng' ) ) : ''; ?>" />
                                <?php if ( $has_pass ) : ?>
                                    <label style="margin-left: 10px;">
                                        <input type="checkbox" name="smtp_pass_clear" value="1" />
                                        <?php echo esc_html__( 'Clear saved password', 'greenpng' ); ?>
                                    </label>
                                <?php endif; ?>
                                <p class="description"><?php echo esc_html__( 'Encrypted via AES-256-GCM and stored securely in protected storage.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-smtp-from-email"><?php echo esc_html__( 'From email', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="email" name="smtp_from_email" id="greenpng-smtp-from-email" class="regular-text"
                                    placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"
                                    value="<?php echo esc_attr( (string) $settings->get( 'smtp_from_email' ) ); ?>" />
                                <p class="description"><?php echo esc_html__( 'The sender email address. Empty falls back to WordPress admin email.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-smtp-from-name"><?php echo esc_html__( 'From name', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="text" name="smtp_from_name" id="greenpng-smtp-from-name" class="regular-text"
                                    placeholder="<?php echo esc_attr( (string) get_bloginfo( 'name' ) ); ?>"
                                    value="<?php echo esc_attr( (string) $settings->get( 'smtp_from_name' ) ); ?>" />
                                <p class="description"><?php echo esc_html__( 'The sender display name. Empty falls back to site title.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Test email', 'greenpng' ); ?></th>
                            <td>
                                <div style="display: flex; gap: 10px; align-items: center;">
                                    <label for="greenpng-test-recipient" class="screen-reader-text"><?php echo esc_html__( 'Test recipient', 'greenpng' ); ?></label>
                                    <input type="email" name="test_email_recipient" id="greenpng-test-recipient" class="regular-text"
                                        placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" />
                                    <button type="submit" name="send_test_email" value="1" class="button button-secondary">
                                        <?php echo esc_html__( 'Send test email', 'greenpng' ); ?>
                                    </button>
                                </div>
                                <p class="description"><?php echo esc_html__( 'Saves your changes and sends a test email with diagnostic log if connection fails.', 'greenpng' ); ?></p>
                            </td>
                        </tr>

                        <?php self::section( __( 'Email alerts', 'greenpng' ), __( 'Choose which events send an email to the recipients below. Mails are sent in the background, with addresses and emails masked.', 'greenpng' ) ); ?>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Enable email notifications', 'greenpng' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="notify_email_enabled" value="1" <?php checked( 1, (int) $settings->get( 'notify_email_enabled' ) ); ?> />
                                    <?php echo esc_html__( 'Send instant email notifications to subscribers when selected events occur.', 'greenpng' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenpng-notify-recipients"><?php echo esc_html__( 'Recipients', 'greenpng' ); ?></label></th>
                            <td>
                                <input type="text" name="notify_email_recipients" id="greenpng-notify-recipients" class="large-text"
                                    placeholder="owner@example.com, alerts@example.com"
                                    value="<?php echo esc_attr( (string) $settings->get( 'notify_email_recipients' ) ); ?>" />
                                <p class="description"><?php echo esc_html__( 'Comma-separated recipient email addresses who will receive alerts.', 'greenpng' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__( 'Events', 'greenpng' ); ?></th>
                            <td>
                                <?php
                                $subscribed_events = (array) $settings->get( 'notify_email_events' );
                                ?>
                                <fieldset>
                                    <legend class="screen-reader-text"><span><?php echo esc_html__( 'Events', 'greenpng' ); ?></span></legend>
                                    <label style="display: block; margin-bottom: 8px;">
                                        <input type="checkbox" name="notify_email_events[]" value="conversion" <?php checked( in_array( 'conversion', $subscribed_events, true ) ); ?> />
                                        <strong><?php echo esc_html__( 'Orders and conversions', 'greenpng' ); ?></strong>
                                        <span class="description"> &mdash; <?php echo esc_html__( 'Triggered when an order is completed or a high-value conversion is registered.', 'greenpng' ); ?></span>
                                    </label>
                                    <label style="display: block; margin-bottom: 8px;">
                                        <input type="checkbox" name="notify_email_events[]" value="lead" <?php checked( in_array( 'lead', $subscribed_events, true ) ); ?> />
                                        <strong><?php echo esc_html__( 'Leads and contact forms', 'greenpng' ); ?></strong>
                                        <span class="description"> &mdash; <?php echo esc_html__( 'Triggered when a visitor submits a contact or inquiry form.', 'greenpng' ); ?></span>
                                    </label>
                                    <label style="display: block; margin-bottom: 8px;">
                                        <input type="checkbox" name="notify_email_events[]" value="security_lockout" <?php checked( in_array( 'security_lockout', $subscribed_events, true ) ); ?> />
                                        <strong><?php echo esc_html__( 'Security lockouts', 'greenpng' ); ?></strong>
                                        <span class="description"> &mdash; <?php echo esc_html__( 'Triggered when an abusive IP or brute-force attempt is banned/locked out.', 'greenpng' ); ?></span>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>
                <?php submit_button( __( 'Save settings', 'greenpng' ) ); ?>
            </form>
        </div>
        <?php
    }
}
