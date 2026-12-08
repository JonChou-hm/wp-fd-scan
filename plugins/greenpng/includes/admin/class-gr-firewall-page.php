<?php
/**
 * Firewall screen: one place for how requests are judged and refused —
 * an overview of what was stopped, the rule list (built-in and the
 * owner's own), the allow and block lists, the request-header checks
 * and challenge settings, a full analysis of any IP address, and the
 * firewall log.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Asn_Db;
use GreenPNG\Core\Gr_Geoip;
use GreenPNG\Core\Gr_Ip_Catalog;
use GreenPNG\Core\Gr_Ip_Lists;
use GreenPNG\Security\Gr_Access_Rules;
use GreenPNG\Security\Gr_Blackhole;
use GreenPNG\Security\Gr_Challenge;
use GreenPNG\Security\Gr_Crawler_Verify;
use GreenPNG\Security\Gr_Firewall;
use GreenPNG\Security\Gr_Honeypot;
use GreenPNG\Security\Gr_Idc_Registry;
use GreenPNG\Security\Gr_Ip_Policy_Manager;
use GreenPNG\Security\Gr_Ip_Report;
use GreenPNG\Security\Gr_Login_Protection;
use GreenPNG\Security\Gr_Payload_Inspector;
use GreenPNG\Security\Gr_Progressive_Verification;
use GreenPNG\Security\Gr_Request_Profile;
use GreenPNG\Security\Gr_Security_Gate;
use GreenPNG\Security\Gr_Temp_Bans;
use GreenPNG\Storage\Gr_Access_Rules_Repository;
use GreenPNG\Storage\Gr_Audit_Repository;
use GreenPNG\Storage\Gr_Security_Log_Repository;

/**
 * Renders the Firewall page and handles its writes.
 */
final class Gr_Firewall_Page {

    /** Submenu slug. */
    public const SLUG = 'greenpng-firewall';

    /** Nonce action shared by every form on the page. */
    public const NONCE_ACTION = 'greenpng_firewall';

    /** Nonce field name. */
    public const NONCE_FIELD = '_greenpng_firewall_nonce';

    /** Which write a form asks for. */
    public const ACTION_FIELD = 'greenpng_fw_action';

    /** Slug of the former Access Rules page, redirected here. */
    private const OLD_ACCESS_SLUG = 'greenpng-access';

    /** Log rows per page. */
    private const LOG_PAGE = 50;

    /** Outcomes the daily trend shows, in column order. */
    private const TREND_OUTCOMES = array( 'blocked', 'challenged', 'temp_banned', 'monitored' );

    /**
     * Wires the write handler and the redirect from the old page.
     *
     * @return void
     */
    public static function register_hooks(): void {
        // The old slug has no menu entry, so WordPress refuses it in menu.php before admin_init runs.
        add_action( 'admin_page_access_denied', array( self::class, 'redirect_old_page' ) );
        add_action( 'admin_init', array( self::class, 'handle_actions' ) );
    }

    /**
     * Sends bookmarks of the former Access Rules page to the lists tab.
     *
     * @return void
     */
    public static function redirect_old_page(): void {
        $target = self::old_page_target();
        if ( null !== $target ) {
            wp_safe_redirect( $target );
            exit;
        }
    }

    /**
     * Where a request for the former Access Rules page belongs, or null
     * for any other request.
     *
     * @return string|null
     */
    public static function old_page_target(): ?string {
        // phpcs:disable WordPress.Security.NonceVerification -- read-only redirect between two admin screens.
        if ( ! isset( $_GET['page'] ) || self::OLD_ACCESS_SLUG !== sanitize_key( (string) wp_unslash( $_GET['page'] ) ) || isset( $_POST[ self::NONCE_FIELD ] ) ) {
            return null;
        }
        $list = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : Gr_Access_Rules::TYPE_BAN;
        // phpcs:enable WordPress.Security.NonceVerification

        return self::url( 'lists', array( 'list' => $list ) );
    }

    /**
     * Every write on the page: rules, import, export, check settings,
     * and the quick actions on an analyzed address.
     *
     * @return void
     */
    public static function handle_actions(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the export link carries its own nonce, checked below.
        if ( isset( $_GET['greenpng_fw_export'] ) ) {
            self::export();
            return;
        }

        if ( ! isset( $_POST[ self::NONCE_FIELD ], $_POST[ self::ACTION_FIELD ] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD ) ) {
            return;
        }

        $action = sanitize_key( (string) wp_unslash( $_POST[ self::ACTION_FIELD ] ) );
        $id     = isset( $_POST['rule_id'] ) ? sanitize_key( (string) wp_unslash( $_POST['rule_id'] ) ) : '';

        switch ( $action ) {
            case 'save_rule':
                self::save_rule( $id );
                return;

            case 'toggle_rule':
            case 'set_mode':
            case 'delete_rule':
                self::change_rule( $action, $id );
                return;

            case 'import_rules':
                $json  = isset( $_POST['greenpng_fw_import'] ) ? (string) wp_unslash( $_POST['greenpng_fw_import'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every rule field is sanitized by Gr_Ip_Policy_Manager::normalize().
                $count = Gr_Ip_Policy_Manager::import( $json );
                if ( $count >= 0 ) {
                    self::audit( 'firewall_rules_import', array(), array( 'rules' => $count ) );
                }
                self::back(
                    'rules',
                    array(
                        'notice' => $count >= 0 ? 'imported' : 'import_failed',
                        'count'  => max( 0, $count ),
                    )
                );
                return;

            case 'save_checks':
                self::save_checks();
                return;

            case 'quick':
                self::quick_action();
                return;
        }
    }

    /**
     * Adds or updates a rule from the rule form.
     *
     * @param string $id Rule id, '' for a new rule.
     * @return void
     */
    private static function save_rule( string $id ): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_actions().
        $text = static function ( string $field ): string {
            return isset( $_POST[ $field ] ) ? sanitize_textarea_field( (string) wp_unslash( $_POST[ $field ] ) ) : '';
        };
        $list = static function ( string $field ): array {
            return isset( $_POST[ $field ] ) && is_array( $_POST[ $field ] ) ? array_map( 'strval', map_deep( wp_unslash( $_POST[ $field ] ), 'sanitize_text_field' ) ) : array();
        };
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $days    = (int) $text( 'rule_expires_days' );
        $current = '' !== $id ? Gr_Ip_Policy_Manager::find( $id ) : null;
        $expires = 0;
        if ( $days > 0 ) {
            $expires = time() + $days * DAY_IN_SECONDS;
        } elseif ( null !== $current && 'keep' === $text( 'rule_expires_keep' ) ) {
            $expires = (int) $current['expires_at'];
        }

        $data = array(
            'name'           => $text( 'rule_name' ),
            'enabled'        => '1' === $text( 'rule_enabled' ),
            'mode'           => $text( 'rule_mode' ),
            'priority'       => (int) $text( 'rule_priority' ),
            'scope'          => $text( 'rule_scope' ),
            'match'          => $text( 'rule_match' ),
            'action'         => $text( 'rule_action' ),
            'temp_ban_hours' => (int) $text( 'rule_ban_hours' ),
            'expires_at'     => $expires,
            'note'           => $text( 'rule_note' ),
            'conditions'     => array(
                'countries'      => self::split( $text( 'c_countries' ) ),
                'asns'           => self::split( $text( 'c_asns' ) ),
                'custom_cidrs'   => self::split( $text( 'c_custom_cidrs' ), true ),
                'idc_vendors'    => $list( 'c_idc_vendors' ),
                'crawlers'       => $list( 'c_crawlers' ),
                'crawler_status' => $list( 'c_crawler_status' ),
                'devices'        => $list( 'c_devices' ),
                'signals'        => $list( 'c_signals' ),
                'min_score'      => (int) $text( 'c_min_score' ),
                'methods'        => $list( 'c_methods' ),
                'paths'          => self::split( $text( 'c_paths' ), true ),
                'user_agents'    => self::split( $text( 'c_user_agents' ), true ),
                'negate'         => $list( 'c_negate' ),
            ),
        );

        $probe = Gr_Ip_Policy_Manager::normalize( $data );
        if ( ( null === $current || '' === $current['builtin'] ) && ! self::has_condition( $probe['conditions'] ) ) {
            self::back(
                'rules',
                array(
                    'notice' => 'no_condition',
                    'edit'   => '' !== $id ? $id : 'new',
                )
            );
            return;
        }
        if ( '' === $data['name'] ) {
            $data['name'] = __( 'Untitled rule', 'greenpng' );
        }

        if ( null !== $current ) {
            Gr_Ip_Policy_Manager::update( $id, $data );
            self::audit( 'firewall_rule_update', $current, (array) Gr_Ip_Policy_Manager::find( $id ) );
        } else {
            $id = Gr_Ip_Policy_Manager::add( $data );
            self::audit( 'firewall_rule_add', array(), (array) Gr_Ip_Policy_Manager::find( $id ) );
        }

        self::back( 'rules', array( 'notice' => 'saved' ) );
    }

    /**
     * Toggle, mode switch, or delete on one rule.
     *
     * @param string $action Write word.
     * @param string $id     Rule id.
     * @return void
     */
    private static function change_rule( string $action, string $id ): void {
        $before = Gr_Ip_Policy_Manager::find( $id );
        if ( null === $before ) {
            self::back( 'rules' );
            return;
        }

        if ( 'toggle_rule' === $action ) {
            Gr_Ip_Policy_Manager::toggle( $id );
        } elseif ( 'set_mode' === $action ) {
            $mode = Gr_Ip_Policy_Manager::MODE_MONITOR === $before['mode'] ? Gr_Ip_Policy_Manager::MODE_ENFORCE : Gr_Ip_Policy_Manager::MODE_MONITOR;
            Gr_Ip_Policy_Manager::update( $id, array( 'mode' => $mode ) );
        } else {
            Gr_Ip_Policy_Manager::delete( $id );
        }
        self::audit( 'firewall_rule_' . str_replace( '_rule', '', $action ), $before, (array) Gr_Ip_Policy_Manager::find( $id ) );

        self::back( 'rules', array( 'notice' => 'saved' ) );
    }

    /**
     * Saves the request-check, challenge, and automatic-ban settings.
     *
     * @return void
     */
    private static function save_checks(): void {
        $settings = greenpng()->settings();
        $before   = array();
        $after    = array();

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_actions().
        $flags = array( 'firewall_header_checks', 'firewall_skip_logged_in', 'firewall_autoban' );
        foreach ( $flags as $key ) {
            $before[ $key ] = (int) $settings->get( $key );
            $after[ $key ]  = isset( $_POST[ $key ] ) ? 1 : 0;
        }
        $numbers = array(
            'firewall_pass_hours'        => array( 1, 168 ),
            'firewall_autoban_threshold' => array( 3, 1000 ),
            'firewall_autoban_window'    => array( 1, 1440 ),
            'firewall_autoban_hours'     => array( 1, 720 ),
        );
        foreach ( $numbers as $key => $range ) {
            $before[ $key ] = (int) $settings->get( $key );
            $value          = isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : $before[ $key ];
            $after[ $key ]  = max( $range[0], min( $range[1], $value ) );
        }
        $method                       = isset( $_POST['firewall_challenge'] ) ? sanitize_key( (string) wp_unslash( $_POST['firewall_challenge'] ) ) : 'pow';
        $before['firewall_challenge'] = (string) $settings->get( 'firewall_challenge' );
        $after['firewall_challenge']  = 'captcha' === $method ? 'captcha' : 'pow';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        foreach ( $after as $key => $value ) {
            $settings->set( $key, $value );
        }
        self::audit( 'firewall_checks_update', $before, $after );

        self::back( 'checks', array( 'notice' => 'saved' ) );
    }

    /**
     * Allow, block, temporarily ban, or release one analyzed address.
     *
     * @return void
     */
    private static function quick_action(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_actions().
        $ip   = isset( $_POST['ip'] ) ? trim( sanitize_text_field( (string) wp_unslash( $_POST['ip'] ) ) ) : '';
        $kind = isset( $_POST['quick'] ) ? sanitize_key( (string) wp_unslash( $_POST['quick'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            self::back( 'analyze', array( 'notice' => 'bad_ip' ) );
            return;
        }

        $note = __( 'Added from the Firewall IP analysis', 'greenpng' );
        switch ( $kind ) {
            case 'allow':
            case 'ban':
                $type = 'allow' === $kind ? Gr_Access_Rules::TYPE_ALLOW : Gr_Access_Rules::TYPE_BAN;
                ( new Gr_Access_Rules_Repository() )->add( $type, Gr_Access_Rules::KIND_IP, $ip, $note );
                Gr_Access_Rules::invalidate();
                break;

            case 'temp_ban':
                Gr_Temp_Bans::block( $ip, Gr_Firewall::BAN_PREFIX . __( 'banned by the site owner', 'greenpng' ), (int) greenpng()->settings()->get( 'firewall_autoban_hours' ) * HOUR_IN_SECONDS );
                break;

            case 'unban':
                Gr_Temp_Bans::unblock( $ip );
                break;

            default:
                self::back( 'analyze', array( 'ip' => $ip ) );
                return;
        }
        self::audit( 'firewall_quick_' . $kind, array(), array( 'ip' => $ip ) );

        self::back(
            'analyze',
            array(
                'ip'     => $ip,
                'notice' => 'saved',
            )
        );
    }

    /**
     * Streams the rules as a JSON download.
     *
     * @return void
     */
    private static function export(): void {
        if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( self::NONCE_ACTION . '_export' ) ) {
            return;
        }

        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="greenpng-firewall-' . gmdate( 'Ymd' ) . '.json"' );
        echo Gr_Ip_Policy_Manager::export(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download, not HTML.
        exit;
    }

    /**
     * Page output.
     *
     * @return void
     */
    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $tabs = array(
            'overview' => __( 'Overview', 'greenpng' ),
            'rules'    => __( 'Rules', 'greenpng' ),
            'lists'    => __( 'Allow and block lists', 'greenpng' ),
            'checks'   => __( 'Request checks', 'greenpng' ),
            'analyze'  => __( 'IP analysis', 'greenpng' ),
            'log'      => __( 'Log', 'greenpng' ),
        );
        $tab  = self::query( 'tab' );
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'overview';
        }
        ?>
        <div class="wrap greenpng-firewall">
            <h1><?php echo esc_html__( 'Firewall', 'greenpng' ); ?></h1>
            <hr class="wp-header-end" />
            <?php self::render_notice(); ?>
            <?php if ( ! Gr_Security_Gate::active() ) : ?>
                <div class="notice notice-warning inline"><p>
                    <?php echo esc_html__( 'Security protection is switched off, so the firewall only analyzes and does not act on requests.', 'greenpng' ); ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Gr_Settings_Page::SLUG . '&tab=' . Gr_Settings_Page::TAB_SECURITY ) ); ?>"><?php echo esc_html__( 'Switch it on in Settings', 'greenpng' ); ?></a>
                </p></div>
            <?php endif; ?>
            <nav class="nav-tab-wrapper">
                <?php foreach ( $tabs as $key => $label ) : ?>
                    <a class="nav-tab<?php echo esc_attr( $key === $tab ? ' nav-tab-active' : '' ); ?>" href="<?php echo esc_url( self::url( $key ) ); ?>"><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php
            switch ( $tab ) {
                case 'rules':
                    self::render_rules();
                    break;
                case 'lists':
                    Gr_Access_Rules_Page::render_lists();
                    break;
                case 'checks':
                    self::render_checks();
                    break;
                case 'analyze':
                    self::render_analyze();
                    break;
                case 'log':
                    self::render_log();
                    break;
                default:
                    self::render_overview();
            }
            ?>
        </div>
        <?php
    }

    /**
     * Overview: what was stopped, the noisiest addresses, and status.
     *
     * @return void
     */
    private static function render_overview(): void {
        $repo   = new Gr_Security_Log_Repository();
        $day    = self::totals( $repo->hits_by_rule( 24 ) );
        $week   = self::totals( $repo->hits_by_rule( 24 * 7 ) );
        $top    = $repo->top_refused_ips( 24 * 7, 10 );
        $daily  = $repo->daily_outcomes( 14 );
        $acting = self::acting_rules( $repo->hits_by_rule( 24 * 7 ) );
        $places = self::refused_countries( $repo->top_refused_ips( 24 * 7, 500 ) );
        $rules  = Gr_Ip_Policy_Manager::all();
        $counts = array(
            'enforce' => 0,
            'monitor' => 0,
            'off'     => 0,
        );
        foreach ( $rules as $rule ) {
            $key = ! $rule['enabled'] ? 'off' : $rule['mode'];
            ++$counts[ $key ];
        }
        $settings = greenpng()->settings();
        $outcomes = self::outcome_labels();
        ?>
        <h2><?php echo esc_html__( 'How it works', 'greenpng' ); ?></h2>
        <ol>
            <li><?php echo esc_html__( 'Addresses on your allow list pass straight through; nothing else is checked.', 'greenpng' ); ?></li>
            <li><?php echo esc_html__( 'Verified search engine crawlers you allow pass; crawlers you block, and spoofed ones, are refused.', 'greenpng' ); ?></li>
            <li><?php echo esc_html__( 'Every other request is analyzed — country, network and company, hosting provider, the browser and device its headers describe — and the rules run in priority order. The first rule that enforces decides: allow, challenge, block, or ban.', 'greenpng' ); ?></li>
            <li><?php echo esc_html__( 'Rules in monitor mode only record what they would have done, so you can watch a rule before you let it act.', 'greenpng' ); ?></li>
            <li><?php echo esc_html__( 'Addresses on your block list, banned addresses, and addresses refused again and again are blocked.', 'greenpng' ); ?></li>
        </ol>

        <h2><?php echo esc_html__( 'Activity', 'greenpng' ); ?></h2>
        <table class="widefat striped" style="max-width:640px;">
            <thead><tr>
                <th><?php echo esc_html__( 'Outcome', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Last 24 hours', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Last 7 days', 'greenpng' ); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ( array( 'blocked', 'challenged', 'temp_banned', 'monitored', 'tagged', 'allowed', 'logged' ) as $word ) : ?>
                <tr>
                    <td><a href="<?php echo esc_url( self::url( 'log', array( 'outcome' => $word ) ) ); ?>"><?php echo esc_html( $outcomes[ $word ] ?? $word ); ?></a></td>
                    <td><?php echo esc_html( number_format_i18n( $day[ $word ] ?? 0 ) ); ?></td>
                    <td><?php echo esc_html( number_format_i18n( $week[ $word ] ?? 0 ) ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h2><?php echo esc_html__( 'Last 14 days', 'greenpng' ); ?></h2>
        <table class="widefat striped" style="max-width:640px;">
            <thead><tr>
                <th><?php echo esc_html__( 'Date', 'greenpng' ); ?></th>
                <?php foreach ( self::TREND_OUTCOMES as $word ) : ?>
                    <th><?php echo esc_html( $outcomes[ $word ] ?? $word ); ?></th>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php foreach ( array_reverse( $daily, true ) as $date => $hits ) : ?>
                <tr>
                    <td><?php echo esc_html( (string) $date ); ?></td>
                    <?php foreach ( self::TREND_OUTCOMES as $word ) : ?>
                        <td>
                            <?php if ( ( $hits[ $word ] ?? 0 ) > 0 ) : ?>
                                <a href="<?php echo esc_url( self::day_link( $word, (string) $date ) ); ?>"><?php echo esc_html( number_format_i18n( $hits[ $word ] ) ); ?></a>
                            <?php else : ?>
                                0
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h2><?php echo esc_html__( 'Rules and detectors that acted most (7 days)', 'greenpng' ); ?></h2>
        <?php if ( array() === $acting ) : ?>
            <p><?php echo esc_html__( 'No rule has acted yet.', 'greenpng' ); ?></p>
        <?php else : ?>
            <table class="widefat striped" style="max-width:640px;">
                <thead><tr>
                    <th><?php echo esc_html__( 'Rule or detector', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Refused', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Would have acted (monitor)', 'greenpng' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $acting as $id => $hits ) : ?>
                    <tr>
                        <td><a href="<?php echo esc_url( self::url( 'log', array( 'rule' => $id ) ) ); ?>"><?php echo esc_html( self::rule_label( $id ) ); ?></a></td>
                        <td><?php echo esc_html( number_format_i18n( $hits['refused'] ) ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( $hits['monitored'] ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2><?php echo esc_html__( 'Refused requests by country (7 days)', 'greenpng' ); ?></h2>
        <?php if ( array() === $places ) : ?>
            <p><?php echo esc_html__( 'Nothing refused yet.', 'greenpng' ); ?></p>
        <?php else : ?>
            <table class="widefat striped" style="max-width:640px;">
                <thead><tr>
                    <th><?php echo esc_html__( 'Country', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Addresses', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Refused', 'greenpng' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $places as $code => $place ) : ?>
                    <tr>
                        <td><?php echo esc_html( self::country_text( (string) $code ) ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( $place['addresses'] ) ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( $place['hits'] ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="description"><?php echo esc_html__( 'Counted over the 500 most refused addresses, located with the local country database.', 'greenpng' ); ?></p>
        <?php endif; ?>

        <h2><?php echo esc_html__( 'Most refused addresses (7 days)', 'greenpng' ); ?></h2>
        <?php if ( array() === $top ) : ?>
            <p><?php echo esc_html__( 'Nothing refused yet.', 'greenpng' ); ?></p>
        <?php else : ?>
            <table class="widefat striped" style="max-width:640px;">
                <thead><tr>
                    <th><?php echo esc_html__( 'Address', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Country', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Refused', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Last seen', 'greenpng' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $top as $row ) : ?>
                    <tr>
                        <td><a href="<?php echo esc_url( self::url( 'analyze', array( 'ip' => $row['ip'] ) ) ); ?>"><code><?php echo esc_html( $row['ip'] ); ?></code></a></td>
                        <td><?php echo esc_html( self::country_text( strtoupper( Gr_Geoip::country( $row['ip'] ) ) ) ); ?></td>
                        <td><?php echo esc_html( number_format_i18n( $row['hits'] ) ); ?></td>
                        <td><?php echo esc_html( $row['last_seen'] ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2><?php echo esc_html__( 'Status', 'greenpng' ); ?></h2>
        <ul>
            <li>
                <?php
                printf(
                    /* translators: 1: rules that act, 2: rules in monitor mode, 3: rules switched off. */
                    esc_html__( 'Rules: %1$d enforcing, %2$d monitoring, %3$d switched off.', 'greenpng' ),
                    (int) $counts['enforce'],
                    (int) $counts['monitor'],
                    (int) $counts['off']
                );
                ?>
                <a href="<?php echo esc_url( self::url( 'rules' ) ); ?>"><?php echo esc_html__( 'Manage rules', 'greenpng' ); ?></a>
            </li>
            <li><?php echo esc_html( 1 === (int) $settings->get( 'firewall_header_checks' ) ? __( 'Request header and device checks: on.', 'greenpng' ) : __( 'Request header and device checks: off (rules judge the user agent alone).', 'greenpng' ) ); ?></li>
            <li><?php echo esc_html( 'captcha' === Gr_Challenge::method() ? __( 'Challenge: CAPTCHA widget.', 'greenpng' ) : __( 'Challenge: automatic browser check (proof of work).', 'greenpng' ) ); ?></li>
            <li>
                <?php
                echo esc_html(
                    1 === (int) $settings->get( 'firewall_autoban' )
                        /* translators: 1: refusals, 2: minutes, 3: ban hours. */
                        ? sprintf( __( 'Automatic ban: after %1$d refusals within %2$d minutes, for %3$d hours.', 'greenpng' ), (int) $settings->get( 'firewall_autoban_threshold' ), (int) $settings->get( 'firewall_autoban_window' ), (int) $settings->get( 'firewall_autoban_hours' ) )
                        : __( 'Automatic ban: off.', 'greenpng' )
                );
                ?>
            </li>
            <li><?php echo esc_html( Gr_Geoip::state()['available'] ? __( 'Country lookup: available.', 'greenpng' ) : __( 'Country lookup: no country database yet, so country conditions never match.', 'greenpng' ) ); ?></li>
            <li><?php echo esc_html( Gr_Asn_Db::available() ? __( 'Network (ASN) lookup: full database, every address.', 'greenpng' ) : __( 'Network (ASN) lookup: built-in lists only (hosting providers and crawlers). Turn on the full ASN database under IP Lists to cover every address.', 'greenpng' ) ); ?></li>
        </ul>
        <p class="description"><?php echo esc_html__( 'A page cache that serves pages without starting WordPress also skips the firewall for those pages; login, forms, and other uncached requests are always checked.', 'greenpng' ); ?></p>
        <?php
    }

    /**
     * Rule list, the rule form, and import and export.
     *
     * @return void
     */
    private static function render_rules(): void {
        $edit = self::query( 'edit' );
        if ( '' !== $edit ) {
            $rule = 'new' === $edit ? null : Gr_Ip_Policy_Manager::find( $edit );
            self::render_rule_form( $rule );
            return;
        }

        $hits    = ( new Gr_Security_Log_Repository() )->hits_by_rule( 24 * 7 );
        $actions = self::action_labels();
        $scopes  = self::scope_labels();
        ?>
        <p>
            <?php echo esc_html__( 'Rules run in priority order (lowest number first). Monitor mode records matches without acting; switch a rule to enforce once its log looks right. Built-in rules cannot be deleted, but you can switch them off or change what they do.', 'greenpng' ); ?>
        </p>
        <p>
            <a class="button button-primary" href="<?php echo esc_url( self::url( 'rules', array( 'edit' => 'new' ) ) ); ?>"><?php echo esc_html__( 'Add rule', 'greenpng' ); ?></a>
        </p>
        <table class="widefat striped">
            <thead><tr>
                <th style="width:60px;"><?php echo esc_html__( 'Priority', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Rule', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Applies to', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Action', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Mode', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Matches (7 days)', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Manage', 'greenpng' ); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ( Gr_Ip_Policy_Manager::all() as $rule ) : ?>
                <?php
                $expired = $rule['expires_at'] > 0 && $rule['expires_at'] < time();
                $count   = array_sum( $hits[ $rule['id'] ] ?? array() );
                ?>
                <tr<?php echo $rule['enabled'] ? '' : ' style="opacity:.6"'; ?>>
                    <td><?php echo esc_html( (string) $rule['priority'] ); ?></td>
                    <td>
                        <strong><?php echo esc_html( self::rule_name( $rule ) ); ?></strong>
                        <?php if ( '' !== $rule['builtin'] ) : ?>
                            <span class="description">— <?php echo esc_html__( 'built-in', 'greenpng' ); ?></span>
                        <?php endif; ?>
                        <?php if ( ! $rule['enabled'] ) : ?>
                            <span class="description">— <?php echo esc_html__( 'off', 'greenpng' ); ?></span>
                        <?php elseif ( $expired ) : ?>
                            <span class="description">— <?php echo esc_html__( 'expired', 'greenpng' ); ?></span>
                        <?php endif; ?>
                        <br /><span class="description"><?php echo esc_html( self::summary( $rule ) ); ?></span>
                        <?php if ( '' !== $rule['note'] ) : ?>
                            <br /><em><?php echo esc_html( $rule['note'] ); ?></em>
                        <?php endif; ?>
                    </td>
                    <td><?php echo esc_html( $scopes[ $rule['scope'] ] ?? $rule['scope'] ); ?></td>
                    <td>
                        <?php
                        echo esc_html( $actions[ $rule['action'] ] ?? $rule['action'] );
                        if ( Gr_Ip_Policy_Manager::ACTION_TEMP_BAN === $rule['action'] ) {
                            /* translators: %d: hours. */
                            echo ' ' . esc_html( sprintf( _n( '(%d hour)', '(%d hours)', $rule['temp_ban_hours'], 'greenpng' ), $rule['temp_ban_hours'] ) );
                        }
                        ?>
                    </td>
                    <td><?php echo esc_html( Gr_Ip_Policy_Manager::MODE_MONITOR === $rule['mode'] ? __( 'Monitor', 'greenpng' ) : __( 'Enforce', 'greenpng' ) ); ?></td>
                    <td>
                        <?php if ( $count > 0 ) : ?>
                            <a href="<?php echo esc_url( self::url( 'log', array( 'rule' => $rule['id'] ) ) ); ?>"><?php echo esc_html( number_format_i18n( $count ) ); ?></a>
                        <?php else : ?>
                            0
                        <?php endif; ?>
                    </td>
                    <td>
                        <a class="button button-small" href="<?php echo esc_url( self::url( 'rules', array( 'edit' => $rule['id'] ) ) ); ?>"><?php echo esc_html__( 'Edit', 'greenpng' ); ?></a>
                        <?php self::rule_button( 'toggle_rule', $rule['id'], $rule['enabled'] ? __( 'Switch off', 'greenpng' ) : __( 'Switch on', 'greenpng' ) ); ?>
                        <?php self::rule_button( 'set_mode', $rule['id'], Gr_Ip_Policy_Manager::MODE_MONITOR === $rule['mode'] ? __( 'Enforce', 'greenpng' ) : __( 'Monitor only', 'greenpng' ) ); ?>
                        <?php if ( '' === $rule['builtin'] ) : ?>
                            <?php self::rule_button( 'delete_rule', $rule['id'], __( 'Delete', 'greenpng' ), true ); ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h2><?php echo esc_html__( 'Import and export', 'greenpng' ); ?></h2>
        <p>
            <a class="button" href="<?php echo esc_url( wp_nonce_url( self::url( 'rules', array( 'greenpng_fw_export' => 1 ) ), self::NONCE_ACTION . '_export' ) ); ?>"><?php echo esc_html__( 'Export rules', 'greenpng' ); ?></a>
        </p>
        <form method="post" action="">
            <?php self::form_fields( 'import_rules' ); ?>
            <p><label for="greenpng_fw_import"><?php echo esc_html__( 'Paste an export to import it. Your own rules are added; built-in rules take the imported settings.', 'greenpng' ); ?></label></p>
            <textarea id="greenpng_fw_import" name="greenpng_fw_import" rows="4" class="large-text code"></textarea>
            <?php submit_button( __( 'Import', 'greenpng' ), 'secondary' ); ?>
        </form>
        <?php
    }

    /**
     * Add or edit form.
     *
     * @param array<string, mixed>|null $rule Rule, or null for a new one.
     * @return void
     */
    private static function render_rule_form( ?array $rule ): void {
        $builtin = null !== $rule && '' !== $rule['builtin'];
        if ( null === $rule ) {
            $rule       = Gr_Ip_Policy_Manager::normalize(
                array(
                    'enabled'    => true,
                    'priority'   => 100,
                    'action'     => Gr_Ip_Policy_Manager::ACTION_BLOCK_403,
                    'mode'       => Gr_Ip_Policy_Manager::MODE_ENFORCE,
                    'conditions' => self::prefill(),
                    'name'       => self::query( 'name' ),
                )
            );
            $rule['id'] = '';
        }
        $c        = $rule['conditions'];
        $negate   = array_flip( $c['negate'] );
        $disabled = $builtin ? ' disabled' : '';
        ?>
        <h2><?php echo esc_html( '' === $rule['id'] ? __( 'Add rule', 'greenpng' ) : __( 'Edit rule', 'greenpng' ) ); ?></h2>
        <?php if ( $builtin ) : ?>
            <p class="description"><?php echo esc_html__( 'A built-in rule keeps its conditions; you can change its action, mode, scope, priority, and switch.', 'greenpng' ); ?></p>
        <?php endif; ?>
        <form method="post" action="">
            <?php self::form_fields( 'save_rule' ); ?>
            <input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) $rule['id'] ); ?>" />
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="rule_name"><?php echo esc_html__( 'Name', 'greenpng' ); ?></label></th>
                    <td><input type="text" id="rule_name" name="rule_name" class="regular-text" value="<?php echo esc_attr( self::rule_name( $rule ) ); ?>"<?php echo esc_attr( $disabled ); ?> /></td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__( 'Switch', 'greenpng' ); ?></th>
                    <td><label><input type="checkbox" name="rule_enabled" value="1" <?php checked( $rule['enabled'] ); ?> /> <?php echo esc_html__( 'Rule is on', 'greenpng' ); ?></label></td>
                </tr>
                <tr>
                    <th scope="row"><label for="rule_mode"><?php echo esc_html__( 'Mode', 'greenpng' ); ?></label></th>
                    <td>
                        <select id="rule_mode" name="rule_mode">
                            <option value="enforce" <?php selected( $rule['mode'], 'enforce' ); ?>><?php echo esc_html__( 'Enforce: act on matching requests', 'greenpng' ); ?></option>
                            <option value="monitor" <?php selected( $rule['mode'], 'monitor' ); ?>><?php echo esc_html__( 'Monitor: only record matches', 'greenpng' ); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="rule_action"><?php echo esc_html__( 'Action', 'greenpng' ); ?></label></th>
                    <td>
                        <select id="rule_action" name="rule_action">
                            <?php foreach ( self::action_labels() as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $rule['action'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label><?php echo esc_html__( 'Ban length (hours)', 'greenpng' ); ?>
                            <input type="number" name="rule_ban_hours" min="1" max="720" class="small-text" value="<?php echo esc_attr( (string) $rule['temp_ban_hours'] ); ?>" /></label>
                        <p class="description"><?php echo esc_html__( 'Allow skips the remaining rules and the attack detectors. Tag only records the match and lets the request continue. Challenge asks a browser to prove itself once; tools and scripts cannot. Block refuses the request; Temporary ban refuses every request from the address for a while.', 'greenpng' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="rule_scope"><?php echo esc_html__( 'Applies to', 'greenpng' ); ?></label></th>
                    <td>
                        <select id="rule_scope" name="rule_scope">
                            <?php foreach ( self::scope_labels() as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $rule['scope'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="rule_priority"><?php echo esc_html__( 'Priority', 'greenpng' ); ?></label></th>
                    <td><input type="number" id="rule_priority" name="rule_priority" min="1" max="999" class="small-text" value="<?php echo esc_attr( (string) $rule['priority'] ); ?>" />
                        <span class="description"><?php echo esc_html__( '1 runs first.', 'greenpng' ); ?></span></td>
                </tr>
                <tr>
                    <th scope="row"><label for="rule_expires_days"><?php echo esc_html__( 'Expires', 'greenpng' ); ?></label></th>
                    <td>
                        <input type="number" id="rule_expires_days" name="rule_expires_days" min="0" max="3650" class="small-text" value="0" />
                        <?php echo esc_html__( 'days from now (0: never)', 'greenpng' ); ?>
                        <?php if ( $rule['expires_at'] > 0 ) : ?>
                            <br /><label><input type="checkbox" name="rule_expires_keep" value="keep" checked="checked" />
                            <?php
                            /* translators: %s: date and time. */
                            echo esc_html( sprintf( __( 'Keep the current expiry (%s)', 'greenpng' ), wp_date( 'Y-m-d H:i', (int) $rule['expires_at'] ) ) );
                            ?>
                            </label>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="rule_note"><?php echo esc_html__( 'Note', 'greenpng' ); ?></label></th>
                    <td><input type="text" id="rule_note" name="rule_note" class="large-text" value="<?php echo esc_attr( (string) $rule['note'] ); ?>" /></td>
                </tr>
            </table>

            <h3><?php echo esc_html__( 'Conditions', 'greenpng' ); ?></h3>
            <?php if ( $builtin ) : ?>
                <p><?php echo esc_html( self::summary( $rule ) ); ?></p>
            <?php else : ?>
                <p>
                    <label><input type="radio" name="rule_match" value="any" <?php checked( $rule['match'], 'any' ); ?> /> <?php echo esc_html__( 'Match when any condition below is true', 'greenpng' ); ?></label><br />
                    <label><input type="radio" name="rule_match" value="all" <?php checked( $rule['match'], 'all' ); ?> /> <?php echo esc_html__( 'Match only when every condition below is true', 'greenpng' ); ?></label>
                </p>
                <p class="description"><?php echo esc_html__( 'Leave a condition empty to ignore it. Tick "Not" to match requests that fail the condition instead, for example every country except yours.', 'greenpng' ); ?></p>
                <table class="form-table" role="presentation">
                    <?php
                    self::text_condition( 'countries', __( 'Countries', 'greenpng' ), implode( ', ', $c['countries'] ), __( 'Two-letter codes, e.g. CN, RU, US.', 'greenpng' ), isset( $negate['countries'] ) );
                    self::text_condition(
                        'asns',
                        __( 'Networks (ASN)', 'greenpng' ),
                        implode(
                            ', ',
                            array_map(
                                static function ( int $asn ): string {
                                    return 'AS' . $asn;
                                },
                                $c['asns']
                            )
                        ),
                        __( 'e.g. AS14061, AS16509. Every address is covered with the full ASN database; otherwise only hosting and crawler networks.', 'greenpng' ),
                        isset( $negate['asns'] )
                    );
                    self::text_condition( 'custom_cidrs', __( 'Addresses and ranges', 'greenpng' ), implode( "\n", $c['custom_cidrs'] ), __( 'One per line: 203.0.113.7, 203.0.113.0/24, 203.0.113.10 - 203.0.113.99, 2001:db8::/32.', 'greenpng' ), isset( $negate['custom_cidrs'] ), true );
                    self::choice_condition( 'idc_vendors', __( 'Hosting providers', 'greenpng' ), self::vendor_choices(), $c['idc_vendors'], isset( $negate['idc_vendors'] ), true );
                    self::choice_condition( 'crawlers', __( 'Crawlers (by user agent)', 'greenpng' ), self::crawler_choices(), $c['crawlers'], isset( $negate['crawlers'] ), true );
                    self::choice_condition( 'crawler_status', __( 'Crawler verification', 'greenpng' ), self::crawler_state_labels(), $c['crawler_status'], isset( $negate['crawler_status'] ) );
                    self::choice_condition( 'devices', __( 'Device', 'greenpng' ), Gr_Request_Profile::device_labels(), $c['devices'], isset( $negate['devices'] ) );
                    self::choice_condition( 'signals', __( 'Header signals', 'greenpng' ), Gr_Request_Profile::signal_labels(), $c['signals'], isset( $negate['signals'] ) );
                    ?>
                    <tr>
                        <th scope="row"><label for="c_min_score"><?php echo esc_html__( 'Header score at least', 'greenpng' ); ?></label></th>
                        <td>
                            <input type="number" id="c_min_score" name="c_min_score" min="0" max="100" class="small-text" value="<?php echo esc_attr( (string) $c['min_score'] ); ?>" />
                            <label><input type="checkbox" name="c_negate[]" value="min_score" <?php checked( isset( $negate['min_score'] ) ); ?> /> <?php echo esc_html__( 'Not', 'greenpng' ); ?></label>
                            <p class="description">
                                <?php
                                /* translators: 1: suspicious score, 2: bad score. */
                                echo esc_html( sprintf( __( 'The sum of the header signal weights (see Request checks): %1$d is suspicious, %2$d is almost never a real browser. 0 ignores the score.', 'greenpng' ), Gr_Request_Profile::SUSPICIOUS_AT, Gr_Request_Profile::BAD_AT ) );
                                ?>
                            </p>
                        </td>
                    </tr>
                    <?php
                    self::choice_condition( 'methods', __( 'Request methods', 'greenpng' ), array_combine( array( 'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS' ), array( 'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS' ) ), $c['methods'], isset( $negate['methods'] ) );
                    self::text_condition( 'paths', __( 'Paths', 'greenpng' ), implode( "\n", $c['paths'] ), __( 'One per line, starting with /. A path covers everything below it; * matches any text, e.g. /wp-content/*.php.', 'greenpng' ), isset( $negate['paths'] ), true );
                    self::text_condition( 'user_agents', __( 'User agent contains', 'greenpng' ), implode( "\n", $c['user_agents'] ), __( 'One per line, case does not matter.', 'greenpng' ), isset( $negate['user_agents'] ), true );
                    ?>
                </table>
            <?php endif; ?>
            <p class="submit">
                <?php submit_button( __( 'Save rule', 'greenpng' ), 'primary', 'submit', false ); ?>
                <a class="button" href="<?php echo esc_url( self::url( 'rules' ) ); ?>"><?php echo esc_html__( 'Cancel', 'greenpng' ); ?></a>
            </p>
        </form>
        <?php
    }

    /**
     * Header checks, challenge, and automatic-ban settings.
     *
     * @return void
     */
    private static function render_checks(): void {
        $settings = greenpng()->settings();
        $provider = Gr_Progressive_Verification::active_provider();
        $mine     = Gr_Request_Profile::current();
        $labels   = Gr_Request_Profile::signal_labels();
        ?>
        <p><?php echo esc_html__( 'Every request that is not on your allow list is checked: the user agent is parsed into browser, system, and device, and the headers are compared with what that browser really sends. Each mismatch adds to a score that rules can act on.', 'greenpng' ); ?></p>
        <form method="post" action="">
            <?php self::form_fields( 'save_checks' ); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php echo esc_html__( 'Header and device checks', 'greenpng' ); ?></th>
                    <td>
                        <label><input type="checkbox" name="firewall_header_checks" value="1" <?php checked( 1, (int) $settings->get( 'firewall_header_checks' ) ); ?> /> <?php echo esc_html__( 'Analyze request headers', 'greenpng' ); ?></label>
                        <p class="description"><?php echo esc_html__( 'Off: rules judge the user agent alone. Turn this off if a proxy in front of the site strips browser headers.', 'greenpng' ); ?></p>
                        <label><input type="checkbox" name="firewall_skip_logged_in" value="1" <?php checked( 1, (int) $settings->get( 'firewall_skip_logged_in' ) ); ?> /> <?php echo esc_html__( 'Do not analyze the headers of logged-in users', 'greenpng' ); ?></label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__( 'Challenge', 'greenpng' ); ?></th>
                    <td>
                        <label><input type="radio" name="firewall_challenge" value="pow" <?php checked( 'captcha' !== $settings->get( 'firewall_challenge' ) ); ?> /> <?php echo esc_html__( 'Automatic browser check: the browser solves a short computation, no clicks and no third party.', 'greenpng' ); ?></label><br />
                        <label><input type="radio" name="firewall_challenge" value="captcha" <?php checked( 'captcha', $settings->get( 'firewall_challenge' ) ); ?> /> <?php echo esc_html__( 'CAPTCHA widget (Turnstile or hCaptcha)', 'greenpng' ); ?></label>
                        <p class="description">
                            <?php
                            echo esc_html(
                                '' !== $provider
                                    /* translators: %s: provider name. */
                                    ? sprintf( __( 'Configured provider: %s.', 'greenpng' ), 'turnstile' === $provider ? 'Cloudflare Turnstile' : 'hCaptcha' )
                                    : __( 'No CAPTCHA provider is configured under Login Protection, so the automatic browser check is used.', 'greenpng' )
                            );
                            ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Gr_Login_Protection_Page::SLUG . '&tab=' . Gr_Login_Protection_Page::TAB_PROVIDERS ) ); ?>"><?php echo esc_html__( 'Set up the CAPTCHA provider', 'greenpng' ); ?></a>
                        </p>
                        <label><?php echo esc_html__( 'A passed check lasts', 'greenpng' ); ?>
                            <input type="number" name="firewall_pass_hours" min="1" max="168" class="small-text" value="<?php echo esc_attr( (string) $settings->get( 'firewall_pass_hours' ) ); ?>" />
                            <?php echo esc_html__( 'hours (a functional cookie, greenpng_pass, bound to the address and browser)', 'greenpng' ); ?></label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__( 'Automatic ban', 'greenpng' ); ?></th>
                    <td>
                        <label><input type="checkbox" name="firewall_autoban" value="1" <?php checked( 1, (int) $settings->get( 'firewall_autoban' ) ); ?> /> <?php echo esc_html__( 'Ban addresses the firewall keeps refusing', 'greenpng' ); ?></label>
                        <p>
                            <?php echo esc_html__( 'After', 'greenpng' ); ?>
                            <input type="number" name="firewall_autoban_threshold" min="3" max="1000" class="small-text" value="<?php echo esc_attr( (string) $settings->get( 'firewall_autoban_threshold' ) ); ?>" />
                            <?php echo esc_html__( 'refusals within', 'greenpng' ); ?>
                            <input type="number" name="firewall_autoban_window" min="1" max="1440" class="small-text" value="<?php echo esc_attr( (string) $settings->get( 'firewall_autoban_window' ) ); ?>" />
                            <?php echo esc_html__( 'minutes, ban for', 'greenpng' ); ?>
                            <input type="number" name="firewall_autoban_hours" min="1" max="720" class="small-text" value="<?php echo esc_attr( (string) $settings->get( 'firewall_autoban_hours' ) ); ?>" />
                            <?php echo esc_html__( 'hours.', 'greenpng' ); ?>
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>

        <h2><?php echo esc_html__( 'Header signals', 'greenpng' ); ?></h2>
        <table class="widefat striped" style="max-width:760px;">
            <thead><tr>
                <th><?php echo esc_html__( 'Signal', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Weight', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Your browser', 'greenpng' ); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ( Gr_Request_Profile::WEIGHTS as $signal => $weight ) : ?>
                <tr>
                    <td><?php echo esc_html( $labels[ $signal ] ?? $signal ); ?> <code><?php echo esc_html( $signal ); ?></code></td>
                    <td><?php echo esc_html( (string) $weight ); ?></td>
                    <td><?php echo in_array( $signal, $mine['signals'], true ) ? '&#9888;' : '&mdash;'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p>
            <?php
            $devices = Gr_Request_Profile::device_labels();
            printf(
                /* translators: 1: browser and version, 2: operating system, 3: device type, 4: score. */
                esc_html__( 'Your own request right now: %1$s on %2$s, %3$s, score %4$d.', 'greenpng' ),
                esc_html( trim( $mine['browser'] . ' ' . $mine['version'] ) ),
                esc_html( '' !== $mine['os'] ? $mine['os'] : '?' ),
                esc_html( $devices[ $mine['device'] ] ?? $mine['device'] ),
                (int) $mine['score']
            );
            ?>
        </p>
        <?php
    }

    /**
     * IP analysis form and report.
     *
     * @return void
     */
    private static function render_analyze(): void {
        $ip   = self::query( 'ip' );
        $ua   = self::query( 'ua' );
        $path = self::query( 'path' );
        $dns  = '1' === self::query( 'dns' );
        ?>
        <p><?php echo esc_html__( 'Look up an address: where it is, which network and company it belongs to, whether it is a data center or a real crawler, its reputation and history here, and what the firewall would do with it.', 'greenpng' ); ?></p>
        <form method="get" action="">
            <input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
            <input type="hidden" name="tab" value="analyze" />
            <p>
                <input type="text" name="ip" class="regular-text" placeholder="203.0.113.7" value="<?php echo esc_attr( $ip ); ?>" />
                <input type="text" name="path" class="regular-text" placeholder="/wp-login.php" value="<?php echo esc_attr( $path ); ?>" />
            </p>
            <p><input type="text" name="ua" class="large-text" placeholder="<?php echo esc_attr__( 'User agent (optional)', 'greenpng' ); ?>" value="<?php echo esc_attr( $ua ); ?>" /></p>
            <p><label><input type="checkbox" name="dns" value="1" <?php checked( $dns ); ?> /> <?php echo esc_html__( 'Verify a claimed crawler with reverse DNS now', 'greenpng' ); ?></label></p>
            <?php submit_button( __( 'Analyze', 'greenpng' ), 'primary', '', false ); ?>
        </form>
        <?php
        if ( '' === $ip ) {
            return;
        }

        $report = Gr_Ip_Report::analyze( $ip, $ua, '' !== $path ? $path : '/', $dns );
        if ( ! $report['valid'] ) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That is not a valid IP address.', 'greenpng' ) . '</p></div>';
            return;
        }

        self::render_report( $report );
    }

    /**
     * One analysis report.
     *
     * @param array<string, mixed> $report From Gr_Ip_Report::analyze().
     * @return void
     */
    private static function render_report( array $report ): void {
        $risk_labels = array(
            Gr_Ip_Report::RISK_LOW    => __( 'Looks normal', 'greenpng' ),
            Gr_Ip_Report::RISK_MEDIUM => __( 'Worth watching', 'greenpng' ),
            Gr_Ip_Report::RISK_HIGH   => __( 'High risk', 'greenpng' ),
        );
        $colors      = array(
            Gr_Ip_Report::RISK_LOW    => '#00a32a',
            Gr_Ip_Report::RISK_MEDIUM => '#dba617',
            Gr_Ip_Report::RISK_HIGH   => '#d63638',
        );
        $ip          = (string) $report['ip'];
        $hosting     = $report['hosting'];
        $crawler     = $report['crawler'];
        $decision    = $report['decision'];
        $reputation  = $report['reputation'];
        $actions     = self::action_labels();
        $category    = array(
            Gr_Ip_Catalog::HOSTING_CLOUD   => __( 'cloud', 'greenpng' ),
            Gr_Ip_Catalog::HOSTING_HOSTING => __( 'hosting', 'greenpng' ),
            Gr_Ip_Catalog::HOSTING_CDN     => __( 'CDN', 'greenpng' ),
        );
        ?>
        <h2>
            <code><?php echo esc_html( $ip ); ?></code>
            <span style="color:<?php echo esc_attr( $colors[ $report['risk'] ] ); ?>;">● <?php echo esc_html( $risk_labels[ $report['risk'] ] ); ?></span>
        </h2>
        <ul>
            <?php foreach ( $report['points'] as $point ) : ?>
                <li><span style="color:<?php echo esc_attr( $colors[ $point['level'] ] ); ?>;">●</span> <?php echo esc_html( $point['text'] ); ?></li>
            <?php endforeach; ?>
        </ul>

        <table class="widefat striped" style="max-width:860px;">
            <tbody>
                <tr><th style="width:220px;"><?php echo esc_html__( 'Country or region', 'greenpng' ); ?></th><td><?php echo esc_html( self::country_text( (string) $report['country'] ) ); ?></td></tr>
                <tr>
                    <th><?php echo esc_html__( 'Network and company', 'greenpng' ); ?></th>
                    <td>
                        <?php
                        if ( $report['asn'] > 0 ) {
                            echo esc_html( 'AS' . $report['asn'] . ( '' !== $report['asn_name'] ? ' — ' . $report['asn_name'] : '' ) );
                        } else {
                            echo esc_html__( 'Unknown', 'greenpng' );
                        }
                        if ( ! $report['asn_db'] ) {
                            echo '<br /><span class="description">' . esc_html__( 'Only hosting and crawler networks are known. Turn on the full ASN database under IP Lists to name the network of every address.', 'greenpng' ) . '</span>';
                        }
                        ?>
                    </td>
                </tr>
                <tr>
                    <th><?php echo esc_html__( 'Hosting provider', 'greenpng' ); ?></th>
                    <td>
                        <?php
                        echo esc_html(
                            is_array( $hosting )
                                ? $hosting['name'] . ' (' . ( $category[ $hosting['category'] ] ?? $hosting['category'] ) . ', ' . $hosting['matched_cidr'] . ')'
                                : __( 'Not a known data center network', 'greenpng' )
                        );
                        ?>
                    </td>
                </tr>
                <tr>
                    <th><?php echo esc_html__( 'Crawler', 'greenpng' ); ?></th>
                    <td>
                        <?php
                        if ( null !== $crawler['bot'] ) {
                            $states = self::crawler_state_labels();
                            echo esc_html( $crawler['bot']['name'] . ': ' . ( $states[ $crawler['status'] ] ?? $crawler['status'] ) . ( '' !== $crawler['ptr_host'] ? ' (' . $crawler['ptr_host'] . ')' : '' ) );
                        } elseif ( is_array( $crawler['range'] ) ) {
                            /* translators: %s: crawler or operator name. */
                            echo esc_html( sprintf( __( 'Address is in the published ranges of %s; give a user agent to check a claim.', 'greenpng' ), $crawler['range']['name'] ) );
                        } else {
                            echo esc_html__( 'No crawler claim', 'greenpng' );
                        }
                        ?>
                    </td>
                </tr>
                <tr>
                    <th><?php echo esc_html__( 'Reputation (AbuseIPDB)', 'greenpng' ); ?></th>
                    <td>
                        <?php
                        echo esc_html(
                            $reputation['at'] > 0
                                /* translators: 1: confidence score, 2: number of reports. */
                                ? sprintf( __( 'Abuse confidence %1$d%%, %2$d reports', 'greenpng' ), $reputation['score'], $reputation['reports'] )
                                : __( 'Not checked (only checked when the AbuseIPDB lookup is configured and the address reaches a protected form)', 'greenpng' )
                        );
                        ?>
                    </td>
                </tr>
                <tr>
                    <th><?php echo esc_html__( 'Your lists', 'greenpng' ); ?></th>
                    <td>
                        <?php
                        $state = array();
                        if ( $report['trusted'] ) {
                            $state[] = __( 'on the allow list', 'greenpng' );
                        }
                        if ( $report['banned'] ) {
                            $state[] = __( 'on the block list', 'greenpng' );
                        }
                        if ( is_array( $report['temp_ban'] ) ) {
                            /* translators: 1: reason, 2: time left. */
                            $state[] = sprintf( __( 'temporarily banned (%1$s), %2$s left', 'greenpng' ), $report['temp_ban']['reason'], human_time_diff( time(), time() + (int) $report['temp_ban']['remaining'] ) );
                        }
                        echo esc_html( array() !== $state ? implode( '; ', $state ) : __( 'not listed', 'greenpng' ) );
                        ?>
                    </td>
                </tr>
                <tr>
                    <th><?php echo esc_html__( 'Firewall decision', 'greenpng' ); ?></th>
                    <td>
                        <?php
                        $name = '' !== $decision['policy_id'] ? self::rule_label( $decision['policy_id'], $decision['policy_name'] ) : __( 'no rule matched', 'greenpng' );
                        echo esc_html( ( $actions[ $decision['action'] ] ?? $decision['action'] ) . ' — ' . $name );
                        foreach ( $decision['monitored'] as $seen ) {
                            /* translators: 1: rule name, 2: action. */
                            echo '<br /><span class="description">' . esc_html( sprintf( __( 'Monitor: %1$s would %2$s', 'greenpng' ), self::rule_label( $seen['id'], $seen['name'] ), strtolower( $actions[ $seen['action'] ] ?? $seen['action'] ) ) ) . '</span>';
                        }
                        ?>
                        <br /><span class="description"><?php echo esc_html__( 'For a GET of the path above with the given user agent, judged without browser headers.', 'greenpng' ); ?></span>
                    </td>
                </tr>
            </tbody>
        </table>

        <h3><?php echo esc_html__( 'Act on this address', 'greenpng' ); ?></h3>
        <p>
            <?php
            if ( ! $report['trusted'] ) {
                self::quick_button( $ip, 'allow', __( 'Add to allow list', 'greenpng' ) );
            }
            if ( ! $report['banned'] ) {
                self::quick_button( $ip, 'ban', __( 'Add to block list', 'greenpng' ) );
            }
            if ( is_array( $report['temp_ban'] ) ) {
                self::quick_button( $ip, 'unban', __( 'Lift the temporary ban', 'greenpng' ) );
            } else {
                self::quick_button( $ip, 'temp_ban', __( 'Ban temporarily', 'greenpng' ) );
            }
            ?>
        </p>
        <p>
            <?php echo esc_html__( 'Create a rule for:', 'greenpng' ); ?>
            <?php if ( '' !== $report['country'] ) : ?>
                <?php /* translators: %s: country code. */ ?>
                <a class="button button-small" href="<?php echo esc_url( self::new_rule_url( array( 'c_countries' => $report['country'] ), sprintf( __( 'Requests from %s', 'greenpng' ), $report['country'] ) ) ); ?>"><?php echo esc_html( sprintf( __( 'Requests from %s', 'greenpng' ), $report['country'] ) ); ?></a>
            <?php endif; ?>
            <?php if ( $report['asn'] > 0 ) : ?>
                <?php /* translators: %s: network number. */ ?>
                <a class="button button-small" href="<?php echo esc_url( self::new_rule_url( array( 'c_asns' => 'AS' . $report['asn'] ), sprintf( __( 'Network %s', 'greenpng' ), 'AS' . $report['asn'] ) ) ); ?>"><?php echo esc_html( sprintf( __( 'Network %s', 'greenpng' ), 'AS' . $report['asn'] ) ); ?></a>
            <?php endif; ?>
            <?php if ( is_array( $hosting ) ) : ?>
                <a class="button button-small" href="<?php echo esc_url( self::new_rule_url( array( 'c_idc_vendors' => $hosting['slug'] ), (string) $hosting['name'] ) ); ?>"><?php echo esc_html( (string) $hosting['name'] ); ?></a>
            <?php endif; ?>
            <?php if ( is_array( $hosting ) && '' !== $hosting['matched_cidr'] ) : ?>
                <?php /* translators: %s: address range. */ ?>
                <a class="button button-small" href="<?php echo esc_url( self::new_rule_url( array( 'c_custom_cidrs' => $hosting['matched_cidr'] ), $hosting['matched_cidr'] ) ); ?>"><?php echo esc_html( sprintf( __( 'Range %s', 'greenpng' ), $hosting['matched_cidr'] ) ); ?></a>
            <?php endif; ?>
        </p>

        <h3><?php echo esc_html__( 'Recent firewall history', 'greenpng' ); ?></h3>
        <?php
        if ( array() === $report['history'] ) {
            echo '<p>' . esc_html__( 'Nothing recorded for this address.', 'greenpng' ) . '</p>';
        } else {
            self::log_table( $report['history'], false );
        }
    }

    /**
     * The firewall log with filters.
     *
     * @return void
     */
    private static function render_log(): void {
        $outcome  = self::query( 'outcome' );
        $ip       = self::query( 'ip' );
        $rule     = self::query( 'rule' );
        $dates    = Gr_List_Filters::parse();
        $page     = max( 1, (int) self::query( 'paged' ) );
        $outcomes = self::outcome_labels();
        $rows     = ( new Gr_Security_Log_Repository() )->search( '' !== $outcome ? array( $outcome ) : array(), $ip, $rule, self::LOG_PAGE + 1, ( $page - 1 ) * self::LOG_PAGE, $dates['from'], $dates['to'] );
        $more     = count( $rows ) > self::LOG_PAGE;
        $rows     = array_slice( $rows, 0, self::LOG_PAGE );
        $export   = Gr_List_Filters::export_url(
            'firewall_log',
            array(
                'from'    => $dates['from'],
                'to'      => $dates['to'],
                'outcome' => $outcome,
                'ip'      => $ip,
                'rule'    => $rule,
            )
        );
        ?>
        <form method="get" action="">
            <input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
            <input type="hidden" name="tab" value="log" />
            <p>
                <select name="outcome">
                    <option value=""><?php echo esc_html__( 'All outcomes', 'greenpng' ); ?></option>
                    <?php foreach ( $outcomes as $word => $label ) : ?>
                        <option value="<?php echo esc_attr( $word ); ?>" <?php selected( $outcome, $word ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="ip" placeholder="<?php echo esc_attr__( 'IP address', 'greenpng' ); ?>" value="<?php echo esc_attr( $ip ); ?>" />
                <select name="rule">
                    <option value=""><?php echo esc_html__( 'All rules and detectors', 'greenpng' ); ?></option>
                    <optgroup label="<?php echo esc_attr__( 'Firewall rules', 'greenpng' ); ?>">
                        <?php foreach ( Gr_Ip_Policy_Manager::all() as $item ) : ?>
                            <option value="<?php echo esc_attr( $item['id'] ); ?>" <?php selected( $rule, $item['id'] ); ?>><?php echo esc_html( self::rule_name( $item ) ); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="<?php echo esc_attr__( 'Lists and detectors', 'greenpng' ); ?>">
                        <?php foreach ( array_diff_key( self::detector_labels(), array_column( Gr_Ip_Policy_Manager::all(), 'id', 'id' ) ) as $id => $label ) : ?>
                            <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $rule, $id ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
                <label for="greenpng-log-from"><?php echo esc_html__( 'From date', 'greenpng' ); ?></label>
                <input type="date" id="greenpng-log-from" name="<?php echo esc_attr( Gr_List_Filters::ARG_FROM ); ?>" value="<?php echo esc_attr( $dates['from'] ); ?>" />
                <label for="greenpng-log-to"><?php echo esc_html__( 'To date', 'greenpng' ); ?></label>
                <input type="date" id="greenpng-log-to" name="<?php echo esc_attr( Gr_List_Filters::ARG_TO ); ?>" value="<?php echo esc_attr( $dates['to'] ); ?>" />
                <?php submit_button( __( 'Filter', 'greenpng' ), 'secondary', '', false ); ?>
                <a class="button" href="<?php echo esc_attr( $export ); ?>"><?php echo esc_html__( 'Export CSV', 'greenpng' ); ?></a>
            </p>
        </form>
        <?php
        if ( array() === $rows ) {
            echo '<p>' . esc_html__( 'No entries.', 'greenpng' ) . '</p>';
            return;
        }

        self::log_table( $rows, true );

        $args = array_filter(
            array(
                'outcome' => $outcome,
                'ip'      => $ip,
                'rule'    => $rule,
                'from'    => $dates['from'],
                'to'      => $dates['to'],
            )
        );
        echo '<p>';
        if ( $page > 1 ) {
            echo '<a class="button" href="' . esc_url( self::url( 'log', array_merge( $args, array( 'paged' => $page - 1 ) ) ) ) . '">' . esc_html__( 'Newer', 'greenpng' ) . '</a> ';
        }
        if ( $more ) {
            echo '<a class="button" href="' . esc_url( self::url( 'log', array_merge( $args, array( 'paged' => $page + 1 ) ) ) ) . '">' . esc_html__( 'Older', 'greenpng' ) . '</a>';
        }
        echo '</p>';
    }

    /**
     * Log rows as a table.
     *
     * @param array<int, array<string, string>> $rows    Rows from search().
     * @param bool                              $with_ip Show the address column.
     * @return void
     */
    private static function log_table( array $rows, bool $with_ip ): void {
        $outcomes = self::outcome_labels();
        ?>
        <table class="widefat striped">
            <thead><tr>
                <th><?php echo esc_html__( 'Last seen', 'greenpng' ); ?></th>
                <?php if ( $with_ip ) : ?>
                    <th><?php echo esc_html__( 'Address', 'greenpng' ); ?></th>
                <?php endif; ?>
                <th><?php echo esc_html__( 'Outcome', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Rule', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Hits', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Path', 'greenpng' ); ?></th>
                <th><?php echo esc_html__( 'Details', 'greenpng' ); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ( $rows as $row ) : ?>
                <tr>
                    <td><?php echo esc_html( (string) $row['last_seen'] ); ?></td>
                    <?php if ( $with_ip ) : ?>
                        <td><a href="
                        <?php
                        echo esc_url(
                            self::url(
                                'analyze',
                                array(
                                    'ip'   => $row['ip'],
                                    'ua'   => $row['user_agent'],
                                    'path' => $row['request_path'],
                                )
                            )
                        );
                        ?>
                                        "><code><?php echo esc_html( (string) $row['ip'] ); ?></code></a></td>
                    <?php endif; ?>
                    <td><?php echo esc_html( $outcomes[ $row['action_taken'] ] ?? (string) $row['action_taken'] ); ?></td>
                    <td><?php echo esc_html( self::rule_label( (string) $row['rule_id'], '' ) ); ?></td>
                    <td><?php echo esc_html( number_format_i18n( (int) $row['hit_count'] ) ); ?></td>
                    <td><code><?php echo esc_html( (string) $row['request_path'] ); ?></code></td>
                    <td>
                        <?php echo esc_html( (string) $row['reason'] ); ?>
                        <?php if ( '' !== (string) $row['user_agent'] ) : ?>
                            <br /><span class="description"><?php echo esc_html( mb_strimwidth( (string) $row['user_agent'], 0, 120, '…' ) ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * One-line plain-language summary of a rule's conditions.
     *
     * @param array<string, mixed> $rule Normalized rule.
     * @return string
     */
    public static function summary( array $rule ): string {
        $c       = $rule['conditions'];
        $negate  = array_flip( $c['negate'] );
        $vendors = self::vendor_choices();
        $bots    = self::crawler_choices();
        $devices = Gr_Request_Profile::device_labels();
        $signals = Gr_Request_Profile::signal_labels();
        $states  = self::crawler_state_labels();
        $names   = static function ( array $values, array $labels ): string {
            $out = array();
            foreach ( $values as $value ) {
                $out[] = $labels[ $value ] ?? $value;
            }

            return implode( ', ', $out );
        };

        $parts = array(
            'countries'      => array( __( 'country', 'greenpng' ), implode( ', ', $c['countries'] ) ),
            'asns'           => array(
                __( 'network', 'greenpng' ),
                implode(
                    ', ',
                    array_map(
                        static function ( int $asn ): string {
                            return 'AS' . $asn;
                        },
                        $c['asns']
                    )
                ),
            ),
            'custom_cidrs'   => array( __( 'address', 'greenpng' ), implode( ', ', $c['custom_cidrs'] ) ),
            'idc_vendors'    => array( __( 'hosting', 'greenpng' ), $names( $c['idc_vendors'], $vendors ) ),
            'crawlers'       => array( __( 'crawler', 'greenpng' ), $names( $c['crawlers'], $bots ) ),
            'crawler_status' => array( __( 'crawler check', 'greenpng' ), $names( $c['crawler_status'], $states ) ),
            'devices'        => array( __( 'device', 'greenpng' ), $names( $c['devices'], $devices ) ),
            'signals'        => array( __( 'signal', 'greenpng' ), $names( $c['signals'], $signals ) ),
            'min_score'      => array( __( 'header score at least', 'greenpng' ), $c['min_score'] > 0 ? (string) $c['min_score'] : '' ),
            'methods'        => array( __( 'method', 'greenpng' ), implode( ', ', $c['methods'] ) ),
            'paths'          => array( __( 'path', 'greenpng' ), implode( ', ', $c['paths'] ) ),
            'user_agents'    => array( __( 'user agent contains', 'greenpng' ), implode( ', ', $c['user_agents'] ) ),
        );

        $out = array();
        foreach ( $parts as $key => $part ) {
            if ( '' === $part[1] ) {
                continue;
            }
            $out[] = ( isset( $negate[ $key ] ) ? __( 'not', 'greenpng' ) . ' ' : '' ) . $part[0] . ': ' . $part[1];
        }
        if ( array() === $out ) {
            return __( 'No conditions: never matches.', 'greenpng' );
        }

        return implode( 'all' === $rule['match'] ? ' ' . __( 'and', 'greenpng' ) . ' ' : ' ' . __( 'or', 'greenpng' ) . ' ', $out );
    }

    /**
     * Display name of a rule; built-in rules are translated.
     *
     * @param array<string, mixed> $rule Rule.
     * @return string
     */
    public static function rule_name( array $rule ): string {
        $builtin = self::builtin_names();

        return '' !== $rule['builtin'] && isset( $builtin[ $rule['builtin'] ] ) ? $builtin[ $rule['builtin'] ] : (string) $rule['name'];
    }

    /**
     * Display name for a rule id from the log or a decision.
     *
     * @param string $id       Rule id.
     * @param string $fallback Name to show for an unknown id.
     * @return string
     */
    public static function rule_label( string $id, string $fallback = '' ): string {
        $rule = Gr_Ip_Policy_Manager::find( $id );
        if ( null !== $rule ) {
            return self::rule_name( $rule );
        }
        $fixed = self::detector_labels();
        if ( isset( $fixed[ $id ] ) ) {
            return $fixed[ $id ];
        }
        if ( '' !== $fallback ) {
            return $fallback;
        }

        /* translators: %s: rule id. */
        return 0 === strpos( $id, 'pol_' ) ? sprintf( __( 'Deleted rule (%s)', 'greenpng' ), $id ) : $id;
    }

    /**
     * Names of the log entries that come from the built-in detectors
     * and lists rather than from a firewall rule.
     *
     * @return array<string, string>
     */
    public static function detector_labels(): array {
        return array(
            'whitelist'                          => __( 'Allow list', 'greenpng' ),
            'ip_ban'                             => __( 'Block list', 'greenpng' ),
            'temp_ban'                           => __( 'Temporary ban', 'greenpng' ),
            Gr_Firewall::AUTOBAN_RULE            => __( 'Automatic ban', 'greenpng' ),
            Gr_Firewall::PASSED_RULE             => __( 'Challenge passed', 'greenpng' ),
            'crawler_block'                      => __( 'Blocked crawler', 'greenpng' ),
            'crawler_immunity'                   => __( 'Verified crawler', 'greenpng' ),
            Gr_Crawler_Verify::LOG_RULE          => __( 'Crawler DNS verification', 'greenpng' ),
            'scanner_ua'                         => __( 'Scanner detector', 'greenpng' ),
            Gr_Payload_Inspector::RULE_SQLI      => __( 'SQL injection attempt', 'greenpng' ),
            Gr_Payload_Inspector::RULE_LFI       => __( 'Path traversal attempt', 'greenpng' ),
            Gr_Honeypot::RULE_ID                 => __( 'Form honeypot', 'greenpng' ),
            Gr_Blackhole::RULE_ID                => __( 'Bot trap link', 'greenpng' ),
            Gr_Login_Protection::RULE_FAIL       => __( 'Failed sign-in', 'greenpng' ),
            Gr_Login_Protection::RULE_LOCKOUT    => __( 'Login lockout', 'greenpng' ),
            Gr_Progressive_Verification::RULE_ID => __( 'Login CAPTCHA', 'greenpng' ),
        );
    }

    /**
     * Translated names of the built-in rules.
     *
     * @return array<string, string>
     */
    private static function builtin_names(): array {
        return array(
            'fake_crawler'       => __( 'Spoofed search crawler (claims a search engine, fails verification)', 'greenpng' ),
            'tools_on_login'     => __( 'HTTP tools, headless browsers, and empty user agents on login, registration, and XML-RPC', 'greenpng' ),
            'suspicious_login'   => __( 'Suspicious request headers on login and registration', 'greenpng' ),
            'hosting_login'      => __( 'Cloud and hosting networks on login and registration', 'greenpng' ),
            'tools_sitewide'     => __( 'HTTP tools, headless browsers, and empty user agents site-wide', 'greenpng' ),
            'scanner_ua'         => __( 'Known scanner user agents', 'greenpng' ),
            'bad_headers'        => __( 'Request headers no real browser sends', 'greenpng' ),
            'site_by_ip_address' => __( 'Site requested by IP address (typical of mass scanners)', 'greenpng' ),
        );
    }

    /**
     * Action words and labels.
     *
     * @return array<string, string>
     */
    private static function action_labels(): array {
        return array(
            Gr_Ip_Policy_Manager::ACTION_ALLOW        => __( 'Allow', 'greenpng' ),
            Gr_Ip_Policy_Manager::ACTION_TAG_ONLY     => __( 'Tag only', 'greenpng' ),
            Gr_Ip_Policy_Manager::ACTION_CHALLENGE    => __( 'Challenge', 'greenpng' ),
            Gr_Ip_Policy_Manager::ACTION_BLOCK_403    => __( 'Block', 'greenpng' ),
            Gr_Ip_Policy_Manager::ACTION_TEMP_BAN     => __( 'Temporary ban', 'greenpng' ),
            Gr_Ip_Policy_Manager::ACTION_ALLOW_SPIDER => __( 'Allow (verified crawler)', 'greenpng' ),
        );
    }

    /**
     * Scope words and labels.
     *
     * @return array<string, string>
     */
    private static function scope_labels(): array {
        return array(
            Gr_Ip_Policy_Manager::SCOPE_ALL            => __( 'Every request', 'greenpng' ),
            Gr_Ip_Policy_Manager::SCOPE_LOGIN_REGISTER => __( 'Login, registration, and XML-RPC', 'greenpng' ),
            Gr_Ip_Policy_Manager::SCOPE_CHECKOUT       => __( 'Cart and checkout', 'greenpng' ),
            Gr_Ip_Policy_Manager::SCOPE_FORMS          => __( 'Comments and forms', 'greenpng' ),
            Gr_Ip_Policy_Manager::SCOPE_REST_API       => __( 'REST API', 'greenpng' ),
        );
    }

    /**
     * Log outcome words and labels.
     *
     * @return array<string, string>
     */
    public static function outcome_labels(): array {
        return array(
            'blocked'                            => __( 'Blocked', 'greenpng' ),
            'challenged'                         => __( 'Challenged', 'greenpng' ),
            'temp_banned'                        => __( 'Banned', 'greenpng' ),
            'monitored'                          => __( 'Would have acted (monitor)', 'greenpng' ),
            'tagged'                             => __( 'Tagged', 'greenpng' ),
            'allowed'                            => __( 'Passed a challenge', 'greenpng' ),
            'logged'                             => __( 'Recorded', 'greenpng' ),
            Gr_Crawler_Verify::STATUS_VERIFIED   => __( 'Crawler verified', 'greenpng' ),
            Gr_Crawler_Verify::STATUS_UNVERIFIED => __( 'Crawler not verified', 'greenpng' ),
        );
    }

    /**
     * Crawler verification states and labels.
     *
     * @return array<string, string>
     */
    private static function crawler_state_labels(): array {
        return array(
            Gr_Ip_Lists::STATUS_VERIFIED   => __( 'verified', 'greenpng' ),
            Gr_Ip_Lists::STATUS_UNVERIFIED => __( 'claimed, not verifiable', 'greenpng' ),
            Gr_Ip_Lists::STATUS_FAKE       => __( 'spoofed', 'greenpng' ),
            'none'                         => __( 'no crawler claim', 'greenpng' ),
        );
    }

    /**
     * Hosting categories and providers for the condition picker.
     *
     * @return array<string, string>
     */
    private static function vendor_choices(): array {
        $out   = array(
            Gr_Idc_Registry::CATEGORY_PREFIX . Gr_Ip_Catalog::HOSTING_CLOUD   => __( 'Every cloud network', 'greenpng' ),
            Gr_Idc_Registry::CATEGORY_PREFIX . Gr_Ip_Catalog::HOSTING_HOSTING => __( 'Every hosting network', 'greenpng' ),
            Gr_Idc_Registry::CATEGORY_PREFIX . Gr_Ip_Catalog::HOSTING_CDN     => __( 'Every CDN network', 'greenpng' ),
        );
        $named = array();
        foreach ( Gr_Idc_Registry::catalog() as $slug => $provider ) {
            $named[ $slug ] = $provider['name'];
        }
        asort( $named, SORT_NATURAL | SORT_FLAG_CASE );

        return $out + $named;
    }

    /**
     * Crawler categories and crawlers for the condition picker.
     *
     * @return array<string, string>
     */
    private static function crawler_choices(): array {
        $out = array();
        foreach ( Gr_Ip_Catalog::crawler_categories() as $key => $category ) {
            /* translators: %s: crawler category name. */
            $out[ 'category:' . $key ] = sprintf( __( 'Every crawler in: %s', 'greenpng' ), $category['name'] );
        }
        $named = array();
        foreach ( Gr_Ip_Catalog::bots() as $id => $bot ) {
            $named[ $id ] = $bot['name'];
        }
        asort( $named, SORT_NATURAL | SORT_FLAG_CASE );

        return $out + $named;
    }

    /**
     * Country code with its name when the platform knows it.
     *
     * @param string $code Two-letter code.
     * @return string
     */
    public static function country_text( string $code ): string {
        if ( '' === $code || 'ZZ' === strtoupper( $code ) ) {
            return __( 'Unknown', 'greenpng' );
        }
        if ( class_exists( '\Locale' ) ) {
            $name = \Locale::getDisplayRegion( '-' . $code, get_user_locale() );
            if ( is_string( $name ) && '' !== $name && $name !== $code ) {
                return $name . ' (' . $code . ')';
            }
        }

        return $code;
    }

    /**
     * The log filtered to one outcome on one day.
     *
     * @param string $outcome Outcome word.
     * @param string $date    Y-m-d.
     * @return string
     */
    private static function day_link( string $outcome, string $date ): string {
        return self::url(
            'log',
            array(
                'outcome'                 => $outcome,
                Gr_List_Filters::ARG_FROM => $date,
                Gr_List_Filters::ARG_TO   => $date,
            )
        );
    }

    /**
     * Rules and detectors ranked by what they refused, with their
     * monitor-mode hits beside; recorded-only engine hits are left out.
     *
     * @param array<string, array<string, int>> $by_rule From hits_by_rule().
     * @return array<string, array{refused: int, monitored: int}> Top ten, most refusals first.
     */
    private static function acting_rules( array $by_rule ): array {
        $out = array();
        foreach ( $by_rule as $id => $outcomes ) {
            $refused   = (int) ( $outcomes['blocked'] ?? 0 ) + (int) ( $outcomes['challenged'] ?? 0 ) + (int) ( $outcomes['temp_banned'] ?? 0 );
            $monitored = (int) ( $outcomes['monitored'] ?? 0 );
            if ( $refused + $monitored > 0 ) {
                $out[ (string) $id ] = array(
                    'refused'   => $refused,
                    'monitored' => $monitored,
                );
            }
        }
        uasort(
            $out,
            static function ( array $a, array $b ): int {
                return array( $b['refused'], $b['monitored'] ) <=> array( $a['refused'], $a['monitored'] );
            }
        );

        return array_slice( $out, 0, 10, true );
    }

    /**
     * Refusals grouped by the country of each address.
     *
     * @param array<int, array{ip: string, hits: int, last_seen: string}> $top From top_refused_ips().
     * @return array<string, array{addresses: int, hits: int}> Top ten, most refusals first; '' is unknown.
     */
    private static function refused_countries( array $top ): array {
        $out = array();
        foreach ( $top as $row ) {
            $code = strtoupper( Gr_Geoip::country( $row['ip'] ) );
            if ( ! isset( $out[ $code ] ) ) {
                $out[ $code ] = array(
                    'addresses' => 0,
                    'hits'      => 0,
                );
            }
            ++$out[ $code ]['addresses'];
            $out[ $code ]['hits'] += $row['hits'];
        }
        uasort(
            $out,
            static function ( array $a, array $b ): int {
                return $b['hits'] <=> $a['hits'];
            }
        );

        return array_slice( $out, 0, 10, true );
    }

    /**
     * Sums hits per outcome.
     *
     * @param array<string, array<string, int>> $by_rule From hits_by_rule().
     * @return array<string, int>
     */
    public static function totals( array $by_rule ): array {
        $out = array();
        foreach ( $by_rule as $outcomes ) {
            foreach ( $outcomes as $word => $hits ) {
                $out[ $word ] = ( $out[ $word ] ?? 0 ) + $hits;
            }
        }

        return $out;
    }

    /**
     * Whether a rule has any condition.
     *
     * @param array<string, mixed> $conditions Normalized conditions.
     * @return bool
     */
    private static function has_condition( array $conditions ): bool {
        foreach ( Gr_Ip_Policy_Manager::LIST_CONDITIONS as $key ) {
            if ( ! empty( $conditions[ $key ] ) ) {
                return true;
            }
        }

        return $conditions['min_score'] > 0;
    }

    /**
     * Conditions handed over in the query by "create a rule" links.
     *
     * @return array<string, array<int, string>>
     */
    private static function prefill(): array {
        $out = array();
        foreach ( array(
            'c_countries'    => 'countries',
            'c_asns'         => 'asns',
            'c_idc_vendors'  => 'idc_vendors',
            'c_custom_cidrs' => 'custom_cidrs',
        ) as $param => $key ) {
            $value = self::query( $param );
            if ( '' !== $value ) {
                $out[ $key ] = self::split( $value, 'custom_cidrs' === $key );
            }
        }

        return $out;
    }

    /**
     * Link to the rule form with prefilled conditions.
     *
     * @param array<string, string> $conditions Query condition values.
     * @param string                $name       Suggested rule name.
     * @return string
     */
    private static function new_rule_url( array $conditions, string $name ): string {
        return self::url(
            'rules',
            array_merge(
                array(
                    'edit' => 'new',
                    'name' => $name,
                ),
                $conditions
            )
        );
    }

    /**
     * Splits a comma or newline separated field.
     *
     * @param string $text       Field text.
     * @param bool   $lines_only Split on new lines only.
     * @return array<int, string>
     */
    private static function split( string $text, bool $lines_only = false ): array {
        $parts = preg_split( $lines_only ? '/[\r\n]+/' : '/[\s,;]+/', $text );

        return array_values(
            array_filter(
                array_map( 'trim', false === $parts ? array() : $parts ),
                static function ( string $part ): bool {
                    return '' !== $part;
                }
            )
        );
    }

    /**
     * A text or textarea condition row.
     *
     * @param string $key      Condition key.
     * @param string $label    Row label.
     * @param string $value    Current value.
     * @param string $help     Help text.
     * @param bool   $negated  "Not" is ticked.
     * @param bool   $textarea Multi-line input.
     * @return void
     */
    private static function text_condition( string $key, string $label, string $value, string $help, bool $negated, bool $textarea = false ): void {
        $field = 'c_' . $key;
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label></th>
            <td>
                <?php if ( $textarea ) : ?>
                    <textarea id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" rows="3" class="large-text code"><?php echo esc_textarea( $value ); ?></textarea>
                <?php else : ?>
                    <input type="text" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" class="regular-text" value="<?php echo esc_attr( $value ); ?>" />
                <?php endif; ?>
                <label><input type="checkbox" name="c_negate[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $negated ); ?> /> <?php echo esc_html__( 'Not', 'greenpng' ); ?></label>
                <p class="description"><?php echo esc_html( $help ); ?></p>
            </td>
        </tr>
        <?php
    }

    /**
     * A checkbox group or multi-select condition row.
     *
     * @param string                $key      Condition key.
     * @param string                $label    Row label.
     * @param array<string, string> $choices  Value to label.
     * @param array<int, string>    $selected Selected values.
     * @param bool                  $negated  "Not" is ticked.
     * @param bool                  $select   Long list: render a multi-select.
     * @return void
     */
    private static function choice_condition( string $key, string $label, array $choices, array $selected, bool $negated, bool $select = false ): void {
        $field = 'c_' . $key;
        ?>
        <tr>
            <th scope="row"><?php echo esc_html( $label ); ?></th>
            <td>
                <?php if ( $select ) : ?>
                    <select name="<?php echo esc_attr( $field ); ?>[]" multiple="multiple" size="8" style="min-width:320px;" aria-label="<?php echo esc_attr( $label ); ?>">
                        <?php foreach ( $choices as $value => $text ) : ?>
                            <option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( in_array( (string) $value, $selected, true ) ); ?>><?php echo esc_html( $text ); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <?php foreach ( $choices as $value => $text ) : ?>
                        <label style="display:inline-block;margin-right:12px;"><input type="checkbox" name="<?php echo esc_attr( $field ); ?>[]" value="<?php echo esc_attr( (string) $value ); ?>" <?php checked( in_array( (string) $value, $selected, true ) ); ?> /> <?php echo esc_html( $text ); ?></label>
                    <?php endforeach; ?>
                <?php endif; ?>
                <br /><label><input type="checkbox" name="c_negate[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $negated ); ?> /> <?php echo esc_html__( 'Not', 'greenpng' ); ?></label>
            </td>
        </tr>
        <?php
    }

    /**
     * A one-button form for a rule row.
     *
     * @param string $action  Write word.
     * @param string $id      Rule id.
     * @param string $label   Button text.
     * @param bool   $confirm Ask before submitting.
     * @return void
     */
    private static function rule_button( string $action, string $id, string $label, bool $confirm = false ): void {
        ?>
        <form method="post" action="" style="display:inline;"<?php echo $confirm ? ' onsubmit="return confirm(\'' . esc_js( __( 'Delete this rule?', 'greenpng' ) ) . '\');"' : ''; ?>>
            <?php self::form_fields( $action ); ?>
            <input type="hidden" name="rule_id" value="<?php echo esc_attr( $id ); ?>" />
            <button type="submit" class="button button-small"><?php echo esc_html( $label ); ?></button>
        </form>
        <?php
    }

    /**
     * A one-button quick action on an address.
     *
     * @param string $ip    Address.
     * @param string $kind  Quick action word.
     * @param string $label Button text.
     * @return void
     */
    private static function quick_button( string $ip, string $kind, string $label ): void {
        ?>
        <form method="post" action="" style="display:inline;">
            <?php self::form_fields( 'quick' ); ?>
            <input type="hidden" name="ip" value="<?php echo esc_attr( $ip ); ?>" />
            <input type="hidden" name="quick" value="<?php echo esc_attr( $kind ); ?>" />
            <button type="submit" class="button"><?php echo esc_html( $label ); ?></button>
        </form>
        <?php
    }

    /**
     * Nonce and action fields of a form.
     *
     * @param string $action Write word.
     * @return void
     */
    private static function form_fields( string $action ): void {
        wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
        echo '<input type="hidden" name="' . esc_attr( self::ACTION_FIELD ) . '" value="' . esc_attr( $action ) . '" />';
    }

    /**
     * Notice after a write.
     *
     * @return void
     */
    private static function render_notice(): void {
        $notice   = self::query( 'notice' );
        $messages = array(
            'saved'         => array( 'success', __( 'Saved.', 'greenpng' ) ),
            /* translators: %d: number of rules. */
            'imported'      => array( 'success', sprintf( __( 'Imported %d rules.', 'greenpng' ), (int) self::query( 'count' ) ) ),
            'import_failed' => array( 'error', __( 'That is not a firewall rules export.', 'greenpng' ) ),
            'no_condition'  => array( 'error', __( 'Give the rule at least one condition.', 'greenpng' ) ),
            'bad_ip'        => array( 'error', __( 'That is not a valid IP address.', 'greenpng' ) ),
        );
        if ( ! isset( $messages[ $notice ] ) ) {
            return;
        }
        printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
    }

    /**
     * One sanitized query value.
     *
     * @param string $key Query key.
     * @return string
     */
    private static function query( string $key ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view state on an owner-gated screen.
        return isset( $_GET[ $key ] ) ? trim( sanitize_text_field( (string) wp_unslash( $_GET[ $key ] ) ) ) : '';
    }

    /**
     * Records a write in the audit log.
     *
     * @param string               $verb   Audit verb.
     * @param array<string, mixed> $before State before.
     * @param array<string, mixed> $after  State after.
     * @return void
     */
    private static function audit( string $verb, array $before, array $after ): void {
        ( new Gr_Audit_Repository() )->log( $verb, 'firewall', 'firewall', $before, $after, get_current_user_id() );
    }

    /**
     * Redirects back to a tab after a write.
     *
     * @param string               $tab  Tab key.
     * @param array<string, mixed> $args Extra query args.
     * @return void
     */
    private static function back( string $tab, array $args = array() ): void {
        wp_safe_redirect( self::url( $tab, $args ) );
    }

    /**
     * Page URL.
     *
     * @param string               $tab  Tab key.
     * @param array<string, mixed> $args Extra query args.
     * @return string
     */
    public static function url( string $tab, array $args = array() ): string {
        return add_query_arg( array_merge( array( 'tab' => $tab ), $args ), admin_url( 'admin.php?page=' . self::SLUG ) );
    }
}
