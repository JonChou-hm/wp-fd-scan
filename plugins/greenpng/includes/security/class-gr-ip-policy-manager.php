<?php
/**
 * Firewall rules (ADR-0020): the owner's rules and the built-in ones,
 * and their evaluation for one request.
 *
 * Evaluation order:
 * 1. Allow list (Access Rules) -> allow, nothing else is examined.
 * 2. A crawler the owner set to block -> 403.
 * 3. A verified crawler the owner set to allow -> exempt from every rule.
 * 4. Rules in priority order. A matching rule in monitor mode, or with
 *    the tag action, is recorded and evaluation continues; the first
 *    matching enforced allow, challenge, block, or temporary-ban rule
 *    decides.
 *
 * A rule's conditions each test one fact (address, country, network,
 * provider, crawler, device, header signals, score, method, path, user
 * agent); the rule matches when any or all of its set conditions hold,
 * as the rule says. A condition can be negated.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Ip_Catalog;
use GreenPNG\Core\Gr_Ip_Lists;
use GreenPNG\Core\Gr_Request;

/**
 * Stores and evaluates firewall rules.
 */
final class Gr_Ip_Policy_Manager {

    /** Option key for the rules. */
    public const OPTION_POLICIES = 'greenpng_ip_policies';

    /** Policy action words. */
    public const ACTION_ALLOW        = 'allow';
    public const ACTION_ALLOW_SPIDER = 'allow_spider';
    public const ACTION_TAG_ONLY     = 'tag_only';
    public const ACTION_CHALLENGE    = 'challenge';
    public const ACTION_BLOCK_403    = 'block_403';
    public const ACTION_TEMP_BAN     = 'temp_ban';

    /** Rule modes. */
    public const MODE_ENFORCE = 'enforce';
    public const MODE_MONITOR = 'monitor';

    /** Policy scopes. */
    public const SCOPE_ALL            = 'all';
    public const SCOPE_LOGIN_REGISTER = 'login_register';
    public const SCOPE_CHECKOUT       = 'checkout';
    public const SCOPE_FORMS          = 'forms';
    public const SCOPE_REST_API       = 'rest_api';

    /** Condition keys that hold lists of words. */
    public const LIST_CONDITIONS = array( 'idc_vendors', 'countries', 'custom_cidrs', 'asns', 'crawlers', 'crawler_status', 'devices', 'signals', 'methods', 'paths', 'user_agents' );

    /** Crawler states a rule can test. */
    public const CRAWLER_STATES = array( 'verified', 'unverified', 'fake', 'none' );

    /**
     * Saved rules in memory for this request.
     *
     * @var array<int, array<string, mixed>>|null
     */
    private static ?array $memo = null;

    /**
     * Every rule, built-in ones included, in priority order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array {
        if ( null !== self::$memo ) {
            return self::$memo;
        }

        $stored = get_option( self::OPTION_POLICIES, null );
        if ( ! is_array( $stored ) ) {
            $stored = self::seed_defaults();
        }

        $rules = array();
        $seen  = array();
        foreach ( $stored as $raw ) {
            if ( is_array( $raw ) ) {
                $rule                = self::normalize( $raw );
                $rules[]             = $rule;
                $seen[ $rule['id'] ] = true;
            }
        }
        foreach ( self::builtins() as $rule ) {
            if ( ! isset( $seen[ $rule['id'] ] ) ) {
                $rules[] = self::normalize( $rule );
            }
        }

        self::$memo = self::sorted( $rules );

        return self::$memo;
    }

    /**
     * Forgets the in-memory copy.
     *
     * @return void
     */
    public static function reset(): void {
        self::$memo = null;
    }

    /**
     * Finds a rule by id.
     *
     * @param string $id Rule id.
     * @return array<string, mixed>|null
     */
    public static function find( string $id ): ?array {
        foreach ( self::all() as $policy ) {
            if ( $policy['id'] === $id ) {
                return $policy;
            }
        }

        return null;
    }

    /**
     * Adds a rule.
     *
     * @param array<string, mixed> $data Rule fields.
     * @return string The new rule's id.
     */
    public static function add( array $data ): string {
        $data['id']         = 'pol_' . bin2hex( random_bytes( 6 ) );
        $data['builtin']    = '';
        $data['created_at'] = current_time( 'mysql' );

        $rules   = self::all();
        $rules[] = self::normalize( $data );
        self::save( $rules );

        return (string) $data['id'];
    }

    /**
     * Updates a rule. A built-in rule keeps its conditions; its
     * switch, mode, action, scope, and priority can change.
     *
     * @param string               $id   Rule id.
     * @param array<string, mixed> $data Changed fields.
     * @return bool
     */
    public static function update( string $id, array $data ): bool {
        $rules = self::all();
        foreach ( $rules as $index => $rule ) {
            if ( $rule['id'] !== $id ) {
                continue;
            }

            if ( '' !== $rule['builtin'] ) {
                unset( $data['conditions'], $data['match'], $data['name'] );
            }
            if ( isset( $data['conditions'] ) && is_array( $data['conditions'] ) ) {
                $data['conditions'] = array_merge( $rule['conditions'], $data['conditions'] );
            }
            $data['id']      = $rule['id'];
            $data['builtin'] = $rule['builtin'];

            $rules[ $index ] = self::normalize( array_merge( $rule, $data ) );
            self::save( $rules );

            return true;
        }

        return false;
    }

    /**
     * Deletes a rule. Built-in rules cannot be deleted, only switched off.
     *
     * @param string $id Rule id.
     * @return bool
     */
    public static function delete( string $id ): bool {
        $rules = self::all();
        $kept  = array();
        $found = false;
        foreach ( $rules as $rule ) {
            if ( $rule['id'] === $id && '' === $rule['builtin'] ) {
                $found = true;
                continue;
            }
            $kept[] = $rule;
        }

        if ( $found ) {
            self::save( $kept );
        }

        return $found;
    }

    /**
     * Toggles a rule's switch.
     *
     * @param string $id Rule id.
     * @return bool
     */
    public static function toggle( string $id ): bool {
        $policy = self::find( $id );

        return null !== $policy && self::update( $id, array( 'enabled' => ! $policy['enabled'] ) );
    }

    /**
     * The owner's rules as portable JSON (built-in rules carry only
     * their settings).
     *
     * @return string
     */
    public static function export(): string {
        $rules = array();
        foreach ( self::all() as $rule ) {
            unset( $rule['created_at'] );
            $rules[] = $rule;
        }

        return (string) wp_json_encode(
            array(
                'greenpng_firewall' => 1,
                'rules'             => $rules,
            ),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * Imports exported rules: built-in rules and custom rules whose id
     * already exists take the imported settings, so importing the same
     * export twice never duplicates a rule; other custom rules are
     * added.
     *
     * @param string $json Exported JSON.
     * @return int Rules imported, -1 when the file is not an export.
     */
    public static function import( string $json ): int {
        $data = json_decode( $json, true );
        if ( ! is_array( $data ) || ! isset( $data['rules'] ) || ! is_array( $data['rules'] ) ) {
            return -1;
        }

        $count = 0;
        foreach ( $data['rules'] as $raw ) {
            if ( ! is_array( $raw ) ) {
                continue;
            }
            $builtin = sanitize_key( (string) ( $raw['builtin'] ?? '' ) );
            if ( '' !== $builtin ) {
                if ( null !== self::find( $builtin ) && self::update( $builtin, $raw ) ) {
                    ++$count;
                }
                continue;
            }
            $id = sanitize_key( (string) ( $raw['id'] ?? '' ) );
            if ( '' !== $id && null !== self::find( $id ) ) {
                unset( $raw['builtin'] );
                if ( self::update( $id, $raw ) ) {
                    ++$count;
                }
                continue;
            }
            self::add( $raw );
            ++$count;
        }

        return $count;
    }

    /**
     * Writes the rules.
     *
     * @param array<int, array<string, mixed>> $rules Rules.
     * @return void
     */
    private static function save( array $rules ): void {
        update_option( self::OPTION_POLICIES, array_values( $rules ), true );
        self::$memo = null;
    }

    /**
     * Rules sorted by priority, insertion order breaking ties.
     *
     * @param array<int, array<string, mixed>> $rules Rules.
     * @return array<int, array<string, mixed>>
     */
    private static function sorted( array $rules ): array {
        $order = array_keys( $rules );
        usort(
            $order,
            static function ( int $a, int $b ) use ( $rules ): int {
                return array( $rules[ $a ]['priority'], $a ) <=> array( $rules[ $b ]['priority'], $b );
            }
        );

        $out = array();
        foreach ( $order as $index ) {
            $out[] = $rules[ $index ];
        }

        return $out;
    }

    /**
     * Every action word a rule may carry.
     *
     * @return array<int, string>
     */
    public static function actions(): array {
        return array( self::ACTION_ALLOW, self::ACTION_TAG_ONLY, self::ACTION_CHALLENGE, self::ACTION_BLOCK_403, self::ACTION_TEMP_BAN );
    }

    /**
     * Every scope word.
     *
     * @return array<int, string>
     */
    public static function scopes(): array {
        return array( self::SCOPE_ALL, self::SCOPE_LOGIN_REGISTER, self::SCOPE_CHECKOUT, self::SCOPE_FORMS, self::SCOPE_REST_API );
    }

    /**
     * One rule in its full, clean shape.
     *
     * @param array<string, mixed> $raw Raw rule.
     * @return array<string, mixed>
     */
    public static function normalize( array $raw ): array {
        $in  = is_array( $raw['conditions'] ?? null ) ? $raw['conditions'] : array();
        $out = array();

        $out['idc_vendors']    = self::clean_vendors( (array) ( $in['idc_vendors'] ?? array() ) );
        $out['countries']      = self::words( (array) ( $in['countries'] ?? array() ), '/^[A-Z]{2}$/', true );
        $out['custom_cidrs']   = array_values( array_filter( self::texts( (array) ( $in['custom_cidrs'] ?? array() ) ), array( Gr_Ip_Matcher::class, 'is_valid' ) ) );
        $out['asns']           = array_values( array_unique( array_filter( array_map( array( self::class, 'asn_number' ), (array) ( $in['asns'] ?? array() ) ) ) ) );
        $out['crawlers']       = self::words( (array) ( $in['crawlers'] ?? array() ), '/^[a-z0-9_:\-]+$/' );
        $out['crawler_status'] = array_values( array_intersect( self::words( (array) ( $in['crawler_status'] ?? array() ), '/^[a-z]+$/' ), self::CRAWLER_STATES ) );
        $out['devices']        = array_values( array_intersect( self::words( (array) ( $in['devices'] ?? array() ), '/^[a-z]+$/' ), array_keys( Gr_Request_Profile::device_labels() ) ) );
        $out['signals']        = array_values( array_intersect( self::words( (array) ( $in['signals'] ?? array() ), '/^[a-z0-9_]+$/' ), array_keys( Gr_Request_Profile::signal_labels() ) ) );
        $out['min_score']      = max( 0, min( 100, (int) ( $in['min_score'] ?? 0 ) ) );
        $out['methods']        = self::words( (array) ( $in['methods'] ?? array() ), '/^[A-Z]{3,7}$/', true );
        $out['paths']          = array_values(
            array_filter(
                self::texts( (array) ( $in['paths'] ?? array() ) ),
                static function ( string $path ): bool {
                    return 0 === strpos( $path, '/' );
                }
            )
        );
        $out['user_agents']    = self::texts( (array) ( $in['user_agents'] ?? array() ) );
        $out['negate']         = array_values( array_intersect( self::words( (array) ( $in['negate'] ?? array() ), '/^[a-z_]+$/' ), array_merge( self::LIST_CONDITIONS, array( 'min_score' ) ) ) );

        $action  = (string) ( $raw['action'] ?? '' );
        $scope   = (string) ( $raw['scope'] ?? '' );
        $mode    = (string) ( $raw['mode'] ?? '' );
        $created = (string) ( $raw['created_at'] ?? '' );

        return array(
            'id'             => sanitize_key( (string) ( $raw['id'] ?? '' ) ),
            'builtin'        => sanitize_key( (string) ( $raw['builtin'] ?? '' ) ),
            'name'           => sanitize_text_field( (string) ( $raw['name'] ?? '' ) ),
            'enabled'        => ! empty( $raw['enabled'] ),
            'mode'           => self::MODE_MONITOR === $mode ? self::MODE_MONITOR : self::MODE_ENFORCE,
            'priority'       => max( 1, min( 999, (int) ( $raw['priority'] ?? 100 ) ) ),
            'scope'          => in_array( $scope, self::scopes(), true ) ? $scope : self::SCOPE_ALL,
            'match'          => 'all' === ( $raw['match'] ?? '' ) ? 'all' : 'any',
            'conditions'     => $out,
            'action'         => in_array( $action, self::actions(), true ) ? $action : self::ACTION_TAG_ONLY,
            'temp_ban_hours' => max( 1, min( 720, (int) ( $raw['temp_ban_hours'] ?? 24 ) ) ),
            'expires_at'     => max( 0, (int) ( $raw['expires_at'] ?? 0 ) ),
            'note'           => sanitize_text_field( (string) ( $raw['note'] ?? '' ) ),
            'created_at'     => '' !== $created ? $created : current_time( 'mysql' ),
        );
    }

    /**
     * An ASN from "AS13335", "13335", or an integer; 0 when invalid.
     *
     * @param mixed $value Raw value.
     * @return int
     */
    public static function asn_number( $value ): int {
        $text = strtoupper( trim( is_scalar( $value ) ? (string) $value : '' ) );
        if ( 1 !== preg_match( '/^(?:AS)?(\d{1,10})$/', $text, $hit ) ) {
            return 0;
        }
        $number = (int) $hit[1];

        return $number > 0 && $number <= 4294967295 ? $number : 0;
    }

    /**
     * Words from a list, filtered by a pattern.
     *
     * @param array<int|string, mixed> $values  Raw values.
     * @param string                   $pattern Allowed shape.
     * @param bool                     $upper   Upper-case instead of lower-case.
     * @return array<int, string>
     */
    private static function words( array $values, string $pattern, bool $upper = false ): array {
        $out = array();
        foreach ( $values as $value ) {
            $word = trim( is_scalar( $value ) ? (string) $value : '' );
            $word = $upper ? strtoupper( $word ) : strtolower( $word );
            if ( 1 === preg_match( $pattern, $word ) ) {
                $out[] = $word;
            }
        }

        return array_values( array_unique( $out ) );
    }

    /**
     * Non-empty text values from a list, at most 191 characters each.
     *
     * @param array<int|string, mixed> $values Raw values.
     * @return array<int, string>
     */
    private static function texts( array $values ): array {
        $out = array();
        foreach ( $values as $value ) {
            $text = substr( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), 0, 191 );
            if ( '' !== $text ) {
                $out[] = $text;
            }
        }

        return array_values( array_unique( $out ) );
    }

    /**
     * Provider slugs and "category:" conditions, lower-cased and
     * stripped to their alphabet.
     *
     * @param array<int|string, mixed> $vendors Raw values.
     * @return array<int, string>
     */
    private static function clean_vendors( array $vendors ): array {
        $out = array();
        foreach ( $vendors as $vendor ) {
            $clean = Gr_Idc_Registry::canonical( (string) preg_replace( '/[^a-z0-9_:\-]/', '', strtolower( is_scalar( $vendor ) ? (string) $vendor : '' ) ) );
            if ( '' !== $clean ) {
                $out[] = $clean;
            }
        }

        return array_values( array_unique( $out ) );
    }

    /**
     * Rules a fresh site starts with, beside the built-in rules.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function seed_defaults(): array {
        $defaults = array(
            array(
                'id'         => 'pol_budget_idc_login',
                'name'       => 'Block Budget IDC Scanners (Hetzner / OVH / Contabo) on Login',
                'enabled'    => true,
                'priority'   => 20,
                'scope'      => self::SCOPE_LOGIN_REGISTER,
                'conditions' => array(
                    'idc_vendors' => array( 'hetzner', 'ovh', 'contabo', 'leaseweb' ),
                ),
                'action'     => self::ACTION_BLOCK_403,
            ),
            array(
                'id'         => 'pol_monitor_hosting',
                'name'       => 'Monitor All Datacenter Traffic (Tag Only)',
                'enabled'    => true,
                'priority'   => 200,
                'scope'      => self::SCOPE_ALL,
                'conditions' => array(
                    'idc_vendors' => array( Gr_Idc_Registry::CATEGORY_PREFIX . Gr_Ip_Catalog::HOSTING_CLOUD, Gr_Idc_Registry::CATEGORY_PREFIX . Gr_Ip_Catalog::HOSTING_HOSTING ),
                ),
                'action'     => self::ACTION_TAG_ONLY,
            ),
        );

        update_option( self::OPTION_POLICIES, $defaults, true );

        return $defaults;
    }

    /**
     * The built-in rules with their default settings. High-confidence
     * rules are enforced from the start; heuristic ones start in
     * monitor mode so the owner sees what they would catch first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function builtins(): array {
        $hosting = array( Gr_Idc_Registry::CATEGORY_PREFIX . Gr_Ip_Catalog::HOSTING_CLOUD, Gr_Idc_Registry::CATEGORY_PREFIX . Gr_Ip_Catalog::HOSTING_HOSTING );
        $rules   = array(
            'fake_crawler'       => array( 'Spoofed search crawler (claims a search engine, fails verification, comes from a hosting network)', 5, self::SCOPE_ALL, array( 'crawler_status' => array( 'fake' ) ), self::ACTION_BLOCK_403, self::MODE_ENFORCE ),
            'tools_on_login'     => array(
                'HTTP tools, headless browsers, and empty user agents on login, registration, and XML-RPC',
                10,
                self::SCOPE_LOGIN_REGISTER,
                array(
                    'devices' => array( Gr_Request_Profile::DEVICE_TOOL ),
                    'signals' => array( 'no_ua' ),
                ),
                self::ACTION_BLOCK_403,
                self::MODE_ENFORCE,
            ),
            'suspicious_login'   => array( 'Suspicious request headers on login and registration', 30, self::SCOPE_LOGIN_REGISTER, array( 'min_score' => Gr_Request_Profile::SUSPICIOUS_AT ), self::ACTION_CHALLENGE, self::MODE_MONITOR ),
            'hosting_login'      => array( 'Cloud and hosting networks on login and registration', 35, self::SCOPE_LOGIN_REGISTER, array( 'idc_vendors' => $hosting ), self::ACTION_CHALLENGE, self::MODE_MONITOR ),
            'tools_sitewide'     => array(
                'HTTP tools, headless browsers, and empty user agents site-wide',
                40,
                self::SCOPE_ALL,
                array(
                    'devices' => array( Gr_Request_Profile::DEVICE_TOOL ),
                    'signals' => array( 'no_ua' ),
                ),
                self::ACTION_BLOCK_403,
                self::MODE_MONITOR,
            ),
            'scanner_ua'         => array( 'Known scanner user agents', 45, self::SCOPE_ALL, array( 'signals' => array( 'scanner_ua' ) ), self::ACTION_BLOCK_403, self::MODE_MONITOR ),
            'bad_headers'        => array( 'Request headers that no real browser sends (score 60 or more)', 50, self::SCOPE_ALL, array( 'min_score' => Gr_Request_Profile::BAD_AT ), self::ACTION_CHALLENGE, self::MODE_MONITOR ),
            'site_by_ip_address' => array( 'Site requested by IP address (typical of mass scanners)', 55, self::SCOPE_ALL, array( 'signals' => array( 'ip_host' ) ), self::ACTION_BLOCK_403, self::MODE_MONITOR ),
        );

        $out = array();
        foreach ( $rules as $slug => $rule ) {
            $out[] = array(
                'id'         => $slug,
                'builtin'    => $slug,
                'name'       => $rule[0],
                'enabled'    => true,
                'priority'   => $rule[1],
                'scope'      => $rule[2],
                'match'      => 'any',
                'conditions' => $rule[3],
                'action'     => $rule[4],
                'mode'       => $rule[5],
            );
        }

        return $out;
    }

    /**
     * Checks if a request path matches the given scope.
     *
     * @param string $scope Policy scope.
     * @param string $path  Request path.
     * @return bool
     */
    public static function matches_scope( string $scope, string $path ): bool {
        if ( self::SCOPE_ALL === $scope ) {
            return true;
        }

        $path = '/' . ltrim( $path, '/' );

        if ( self::SCOPE_LOGIN_REGISTER === $scope ) {
            return strpos( $path, '/wp-login.php' ) !== false
                || strpos( $path, '/wp-signup.php' ) !== false
                || strpos( $path, '/wp-register.php' ) !== false
                || strpos( $path, '/xmlrpc.php' ) !== false
                || strpos( $path, '/my-account' ) !== false;
        }

        if ( self::SCOPE_CHECKOUT === $scope ) {
            return strpos( $path, '/checkout' ) !== false
                || strpos( $path, '/cart' ) !== false
                || strpos( $path, '/wc/store/v1/checkout' ) !== false;
        }

        if ( self::SCOPE_FORMS === $scope ) {
            return ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
                && ( strpos( $path, '/wp-comments-post.php' ) !== false
                    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Passive scope detector for form submissions.
                    || isset( $_POST['_wpcf7'] )
                    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Passive scope detector for form submissions.
                    || isset( $_POST['wpforms'] )
                    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Passive scope detector for form submissions.
                    || isset( $_POST['fluentform_id'] ) );
        }

        if ( self::SCOPE_REST_API === $scope ) {
            return strpos( $path, '/wp-json/' ) !== false;
        }

        return false;
    }

    /**
     * Full evaluation pipeline for one request.
     *
     * @param string                    $ip      Client IP address.
     * @param string                    $path    Request path.
     * @param string                    $ua      Client User-Agent.
     * @param array<string, mixed>|null $profile Header profile of the real request; null judges the user agent alone.
     * @param string                    $method  Request method.
     * @return array{action: string, policy_id: string, policy_name: string, provider: string, reason: string, temp_ban_hours: int, mode: string, monitored: array<int, array{id: string, name: string, action: string, reason: string}>}
     */
    public static function evaluate( string $ip, string $path = '', string $ua = '', ?array $profile = null, string $method = '' ): array {
        $ip    = trim( $ip );
        $path  = '' !== $path ? $path : Gr_Request::path();
        $ua    = '' !== $ua ? $ua : ( null !== $profile ? (string) $profile['ua'] : greenpng_get_user_agent() );
        $facts = new Gr_Request_Facts( $ip, $path, $ua, $method, $profile );

        $result = array(
            'action'         => self::ACTION_ALLOW,
            'policy_id'      => '',
            'policy_name'    => '',
            'provider'       => '',
            'reason'         => 'No policy matched',
            'temp_ban_hours' => 24,
            'mode'           => self::MODE_ENFORCE,
            'monitored'      => array(),
        );

        if ( class_exists( Gr_Access_Rules::class ) && Gr_Access_Rules::is_trusted_ip( $ip ) ) {
            return array_merge(
                $result,
                array(
                    'policy_id'   => 'whitelist',
                    'policy_name' => 'Admin Trusted IP Whitelist',
                    'reason'      => 'IP matches administrative allowlist',
                )
            );
        }

        $crawler = $facts->crawler();
        if ( null !== $crawler['bot'] ) {
            $bot = $crawler['bot'];

            if ( Gr_Ip_Catalog::ACTION_BLOCK === $crawler['action'] && Gr_Ip_Lists::STATUS_FAKE !== $crawler['status'] ) {
                return array_merge(
                    $result,
                    array(
                        'action'      => self::ACTION_BLOCK_403,
                        'policy_id'   => 'crawler_block',
                        'policy_name' => 'Blocked Crawler',
                        'provider'    => $bot['id'],
                        'reason'      => $bot['name'] . ' is set to block',
                    )
                );
            }

            if ( Gr_Ip_Lists::STATUS_VERIFIED === $crawler['status'] && Gr_Ip_Catalog::ACTION_ALLOW === $crawler['action'] ) {
                return array_merge(
                    $result,
                    array(
                        'action'      => self::ACTION_ALLOW_SPIDER,
                        'policy_id'   => 'crawler_immunity',
                        'policy_name' => 'Verified Crawler Exemption',
                        'provider'    => $bot['id'],
                        'reason'      => $bot['name'] . ' verified via ' . $crawler['method'],
                    )
                );
            }
        }

        $hosting            = $facts->hosting();
        $result['provider'] = null !== $hosting ? (string) $hosting['name'] : '';
        $now                = time();
        $tag                = null;

        foreach ( self::all() as $rule ) {
            if ( ! $rule['enabled'] || ( $rule['expires_at'] > 0 && $rule['expires_at'] < $now ) || ! self::matches_scope( $rule['scope'], $path ) ) {
                continue;
            }

            $why = self::match( $rule, $facts );
            if ( null === $why ) {
                continue;
            }

            if ( self::MODE_MONITOR === $rule['mode'] ) {
                $result['monitored'][] = array(
                    'id'     => $rule['id'],
                    'name'   => $rule['name'],
                    'action' => $rule['action'],
                    'reason' => $why,
                );
                continue;
            }

            $decision = array(
                'action'         => $rule['action'],
                'policy_id'      => $rule['id'],
                'policy_name'    => $rule['name'],
                'reason'         => 'Matched policy: ' . $rule['name'] . ( '' !== $why ? ' (' . $why . ')' : '' ),
                'temp_ban_hours' => $rule['temp_ban_hours'],
            );

            if ( self::ACTION_TAG_ONLY === $rule['action'] ) {
                if ( null === $tag ) {
                    $tag = $decision;
                }
                continue;
            }

            return array_merge( $result, $decision );
        }

        return null !== $tag ? array_merge( $result, $tag ) : $result;
    }

    /**
     * Whether a rule matches, and why.
     *
     * @param array<string, mixed> $rule  Normalized rule.
     * @param Gr_Request_Facts     $facts Request facts.
     * @return string|null The matching facts as text, or null for no match.
     */
    public static function match( array $rule, Gr_Request_Facts $facts ): ?string {
        $conditions = $rule['conditions'];
        $negate     = array_flip( $conditions['negate'] );
        $results    = array();

        foreach ( array_merge( self::LIST_CONDITIONS, array( 'min_score' ) ) as $key ) {
            if ( empty( $conditions[ $key ] ) ) {
                continue;
            }

            $hit = self::test( $key, $conditions[ $key ], $facts );
            if ( isset( $negate[ $key ] ) ) {
                $hit = null === $hit ? 'not ' . $key : null;
            }
            $results[ $key ] = $hit;
        }

        if ( array() === $results ) {
            return null;
        }

        $hits = array_filter(
            $results,
            static function ( ?string $hit ): bool {
                return null !== $hit;
            }
        );

        if ( 'all' === $rule['match'] ? count( $hits ) !== count( $results ) : array() === $hits ) {
            return null;
        }

        return implode( ', ', $hits );
    }

    /**
     * One condition against the facts.
     *
     * @param string           $key    Condition key.
     * @param mixed            $values Condition values.
     * @param Gr_Request_Facts $facts  Request facts.
     * @return string|null What matched, or null.
     */
    private static function test( string $key, $values, Gr_Request_Facts $facts ): ?string {
        switch ( $key ) {
            case 'idc_vendors':
                $hit = $facts->hosting();
                if ( null !== $hit ) {
                    foreach ( (array) $values as $vendor ) {
                        if ( Gr_Idc_Registry::satisfies( $hit, (string) $vendor ) ) {
                            return (string) $hit['name'];
                        }
                    }
                }

                return null;

            case 'countries':
                $country = $facts->country();

                return '' !== $country && in_array( $country, (array) $values, true ) ? 'country ' . $country : null;

            case 'custom_cidrs':
                return Gr_Ip_Matcher::match( $facts->ip, (array) $values ) ? 'address range' : null;

            case 'asns':
                $asn = $facts->asn();

                return $asn['asn'] > 0 && in_array( $asn['asn'], (array) $values, true ) ? 'AS' . $asn['asn'] : null;

            case 'crawlers':
                $bot = $facts->crawler()['bot'];
                if ( null === $bot ) {
                    return null;
                }
                foreach ( (array) $values as $value ) {
                    if ( $value === $bot['id'] || 'category:' . $bot['category'] === $value ) {
                        return (string) $bot['name'];
                    }
                }

                return null;

            case 'crawler_status':
                $crawler = $facts->crawler();
                $state   = null === $crawler['bot'] ? 'none' : (string) $crawler['status'];
                if ( 'unclaimed' === $state ) {
                    $state = 'none';
                }

                return in_array( $state, (array) $values, true ) ? 'crawler ' . $state : null;

            case 'devices':
                $device = (string) $facts->profile()['device'];

                return in_array( $device, (array) $values, true ) ? 'device ' . $device : null;

            case 'signals':
                $found = array_intersect( $facts->signals(), (array) $values );

                return array() !== $found ? implode( '+', $found ) : null;

            case 'min_score':
                $score = (int) $facts->profile()['score'];

                return $score >= (int) $values ? 'score ' . $score : null;

            case 'methods':
                return '' !== $facts->method && in_array( $facts->method, (array) $values, true ) ? $facts->method : null;

            case 'paths':
                foreach ( (array) $values as $pattern ) {
                    if ( self::path_matches( $facts->path, (string) $pattern ) ) {
                        return 'path ' . $pattern;
                    }
                }

                return null;

            case 'user_agents':
                foreach ( (array) $values as $needle ) {
                    if ( '' !== $facts->ua && false !== stripos( $facts->ua, (string) $needle ) ) {
                        return 'user agent ' . $needle;
                    }
                }

                return null;
        }

        return null;
    }

    /**
     * A path against a prefix ('/wp-admin') or a wildcard pattern
     * ('/shop/*.php').
     *
     * @param string $path    Request path.
     * @param string $pattern Pattern.
     * @return bool
     */
    public static function path_matches( string $path, string $pattern ): bool {
        $query = strpos( $path, '?' );
        if ( false !== $query ) {
            $path = substr( $path, 0, $query );
        }

        if ( false === strpos( $pattern, '*' ) ) {
            return $path === $pattern || 0 === strpos( $path, rtrim( $pattern, '/' ) . '/' );
        }

        return 1 === preg_match( '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/i', $path );
    }
}
