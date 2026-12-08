<?php
/**
 * Lesuto Chameleon Commerce — Webhooks
 *
 * Receives webhook events from Lesuto Admin for real-time sync.
 * When products or collections change, the cache is automatically invalidated.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Webhooks {

    /**
     * Maximum allowed clock skew (seconds) on a webhook timestamp before
     * we treat it as a replay and reject the request.
     */
    const WEBHOOK_TIMESTAMP_SKEW_SECONDS = 300;

    /**
     * Allowed hostnames (or hostname suffixes) for Blog Sync featured-image
     * sideload. WordPress core download_url copies the file into the local
     * Media Library after an HMAC webhook. These hosts are not used to enqueue
     * CSS or JS on the storefront.
     *
     * Anything outside this list is rejected so a malicious webhook cannot make
     * WordPress fetch from internal IPs (SSRF) or arbitrary hosts. Site owners
     * can extend the list with lesuto_allowed_image_host_suffixes.
     */
    const ALLOWED_IMAGE_HOST_SUFFIXES = [
        '.lesuto.com',
    ];

    /**
     * Webhook ownership challenge. The site key is public, so Lesuto Admin only accepts this site's
     * webhook after the site proves it started the registration: the plugin keeps a one-time nonce
     * (hashed, CHALLENGE_TTL_SECONDS), admin POSTs the new secret to the webhook URL signed with the
     * nonce, and the plugin answers HMAC(secret, "lesuto-webhook-verify." + nonce). Admin side:
     * chameleon-admin/src/plugins/webhook-dispatcher/lib/integration-webhook-ownership.ts.
     */
    const VERIFY_EVENT          = 'webhook.verify';
    const CHALLENGE_OPTION      = 'lesuto_webhook_challenge';
    const PENDING_SECRET_OPTION = 'lesuto_webhook_pending_secret';
    /** Site key whose webhook secret was proven; only then does the secret sign site writes. */
    const VERIFIED_SITE_OPTION  = 'lesuto_webhook_verified_site';
    const CHALLENGE_TTL_SECONDS = 300;
    const SECRET_PATTERN        = '/^[a-f0-9]{64}$/';
    const NONCE_PATTERN         = '/^[A-Za-z0-9_-]{32,128}$/';

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_endpoints' ] );
        add_action( 'admin_init', [ $this, 'maybe_reverify_webhook' ] );
    }

    /**
     * Register the webhook receiver endpoint.
     */
    public function register_endpoints(): void {
        register_rest_route( 'lesuto-chameleon/v1', '/webhook', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_webhook' ],
            'permission_callback' => [ $this, 'verify_signature' ],
        ] );
    }

    /**
     * Verify the webhook HMAC signature.
     *
     * Sender ships:
     *   X-Lesuto-Signature: sha256=<hex(HMAC-SHA256(secret, "<timestamp>.<body>"))>
     *   X-Lesuto-Timestamp: <unix seconds>
     *
     * We require the timestamp to be within ±WEBHOOK_TIMESTAMP_SKEW_SECONDS
     * of `now`; this prevents an attacker who captured a single signed
     * payload from replaying it indefinitely.
     *
     * Production admin currently HMAC-signs the raw body and now also sends
     * X-Lesuto-Timestamp. We require the timestamp window when that header
     * is present, and accept either HMAC(body) or HMAC(timestamp + "." + body)
     * so a captured payload cannot be replayed after 5 minutes once admin
     * is shipping the header.
     *
     * If no timestamp is sent (older admin), we still verify HMAC(body).
     */
    public function verify_signature( \WP_REST_Request $request ): bool {
        // The body event picks the check, and handle_webhook dispatches on the same field: a
        // verification request is checked only against the pending challenge, every other event
        // only against the stored secret.
        $decoded = json_decode( $request->get_body(), true );
        if ( is_array( $decoded ) && ( $decoded['event'] ?? '' ) === self::VERIFY_EVENT ) {
            return self::verify_challenge_request( $request );
        }

        $signature = $request->get_header( 'X-Lesuto-Signature' );
        $secret    = get_option( 'lesuto_webhook_secret', '' );

        if ( empty( $signature ) || empty( $secret ) ) {
            return false;
        }

        $body      = $request->get_body();
        $timestamp = $request->get_header( 'X-Lesuto-Timestamp' );
        $body_mac  = 'sha256=' . hash_hmac( 'sha256', $body, $secret );

        if ( ! empty( $timestamp ) ) {
            $ts = (int) $timestamp;
            if ( $ts <= 0 ) {
                return false;
            }
            $skew = abs( time() - $ts );
            if ( $skew > self::WEBHOOK_TIMESTAMP_SKEW_SECONDS ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( 'Lesuto Webhook: rejected stale timestamp (skew=' . $skew . 's)' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                }
                return false;
            }
            $bound_mac = 'sha256=' . hash_hmac( 'sha256', $ts . '.' . $body, $secret );
            return hash_equals( $body_mac, $signature ) || hash_equals( $bound_mac, $signature );
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'Lesuto Webhook: request had no X-Lesuto-Timestamp. Caller should send it for replay protection.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }

        return hash_equals( $body_mac, $signature );
    }

    /**
     * Decide whether a webhook-supplied URL is safe to fetch from. Used as
     * an SSRF / arbitrary-fetch gate before downloading featured images.
     *
     * Rules:
     *   - URL must parse and be HTTPS
     *   - Host must be a Lesuto hostname (see ALLOWED_IMAGE_HOST_SUFFIXES).
     *     Subdomains match by suffix.
     *
     * Wrapped in a filter so site owners can add their own asset hosts.
     */
    public static function is_allowed_image_host( string $url ): bool {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
            return false;
        }
        $scheme = strtolower( $parts['scheme'] ?? '' );
        $host   = strtolower( $parts['host'] );

        if ( $scheme !== 'https' ) {
            return false;
        }

        $allowed = (array) apply_filters( 'lesuto_allowed_image_host_suffixes', self::ALLOWED_IMAGE_HOST_SUFFIXES, $url );
        foreach ( $allowed as $suffix ) {
            $suffix = strtolower( ltrim( (string) $suffix, '.' ) );
            if ( $suffix === '' ) {
                continue;
            }
            if ( $host === $suffix || str_ends_with( $host, '.' . $suffix ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Handle incoming webhook events.
     */
    public function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response {
        $body  = json_decode( $request->get_body(), true );
        $event = $body['event'] ?? '';
        $data  = $body['data'] ?? [];

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( "Lesuto Webhook: {$event}" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }

        if ( $event === self::VERIFY_EVENT ) {
            return self::complete_challenge( is_array( $data ) ? $data : [] );
        }

        switch ( $event ) {
            case 'product.created':
            case 'product.updated':
            case 'product.deleted':
                // Purge specific product cache
                if ( ! empty( $data['slug'] ) ) {
                    $cache_key = 'lesuto_product_' . md5( $data['slug'] );
                    delete_transient( $cache_key );
                }
                // Purge product list caches
                $this->purge_list_caches();
                break;

            case 'product-variant.created':
            case 'product-variant.updated':
            case 'product-variant.deleted':
                $this->purge_list_caches();
                break;

            case 'collection.modified':
                delete_transient( 'lesuto_collections' );
                delete_transient( 'lesuto_collections_g2' );
                delete_transient( 'lesuto_collections_g3' );
                delete_transient( 'lesuto_collections_g4' );
                $this->purge_list_caches();
                break;

            case 'blog.published':
            case 'blog.created':
            case 'blog.updated':
                if ( get_option( 'lesuto_blog_sync_enabled', '1' ) === '1' ) {
                    $this->sync_blog_post( $data );
                }
                break;

            case 'blog.unpublished':
                if ( get_option( 'lesuto_blog_sync_enabled', '1' ) === '1' ) {
                    $this->unpublish_blog_post( $data );
                }
                break;

            case 'blog.deleted':
                if ( get_option( 'lesuto_blog_sync_enabled', '1' ) === '1' ) {
                    $this->delete_blog_post( $data );
                }
                break;

            case 'config.updated':
                $this->sync_deployment_config( $body );
                break;

            default:
                // Unknown event — purge everything just in case
                Lesuto_API::purge_cache();
                break;
        }

        return new \WP_REST_Response( [ 'received' => true, 'event' => $event ] );
    }

    /**
     * Re-fetch deployment config from the gateway and refresh local options.
     * Triggered when Command Center saves a WordPress-platform DeploymentConfig.
     */
    private function sync_deployment_config( array $body ): void {
        $site_key = sanitize_text_field( (string) ( $body['siteKey'] ?? $body['data']['siteKey'] ?? '' ) );
        if ( $site_key === '' ) {
            $site_key = (string) get_option( 'lesuto_site_key', '' );
        }
        if ( $site_key === '' ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto Webhook: config.updated missing siteKey' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return;
        }

        $stored_key = (string) get_option( 'lesuto_site_key', '' );
        if ( $stored_key !== '' && ! hash_equals( $stored_key, $site_key ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto Webhook: config.updated siteKey mismatch' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return;
        }

        $config = Lesuto_API::fetch_deployment_config( $site_key );
        if ( ! $config || empty( $config['channelToken'] ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto Webhook: config.updated failed to fetch deployment config' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return;
        }

        update_option( 'lesuto_channel_token', $config['channelToken'] );
        update_option( 'lesuto_deployment_name', $config['name'] ?? '' );
        update_option( 'lesuto_layout_template', $config['layoutTemplate'] ?? 'classic' );
        update_option( 'lesuto_seo_config', $config['seoConfig'] ?? [] );
        update_option( 'lesuto_theme', $config['theme'] ?? [] );
        update_option( 'lesuto_module_config', $config['moduleConfig'] ?? [] );
        update_option( 'lesuto_enabled_modules', $config['enabledModules'] ?? [] );
        update_option( 'lesuto_page_rules', $config['pageRules'] ?? [] );
        update_option( 'lesuto_module_theme_overrides', $config['moduleThemeOverrides'] ?? [] );
        update_option( 'lesuto_sdk_update_mode', $config['sdkUpdateMode'] ?? 'auto' );
        update_option( 'lesuto_pinned_sdk_version', $config['pinnedSdkVersion'] ?? '' );
        update_option( 'lesuto_feature_flags', $config['featureFlags'] ?? [] );
        update_option( 'lesuto_min_sdk_version', $config['minSdkVersion'] ?? '' );

        Lesuto_API::purge_cache();
        // Layout and page-rule changes are baked into cached shortcode HTML. At most one full
        // page-cache purge a minute: a replayed signed webhook cannot keep flushing the site.
        if ( ! get_transient( 'lesuto_page_cache_purged' ) ) {
            set_transient( 'lesuto_page_cache_purged', 1, MINUTE_IN_SECONDS );
            Lesuto_API::purge_page_cache();
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'Lesuto Webhook: deployment config refreshed' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Register this site's webhook with Lesuto Admin (connect, Sync to Command Center, and once
     * after an upgrade from a plugin without the ownership challenge).
     *
     * Starts a challenge, then asks admin to register. Admin calls the webhook URL back
     * (verify_challenge_request / complete_challenge, in another PHP request) and answers verified
     * only when that proof checked out. The new secret is kept only then; a failed attempt leaves
     * the current secret alone. Against an admin without the challenge, falls back to the old
     * registration when $allow_legacy is true.
     */
    public static function register_webhook( string $site_key, bool $allow_legacy = true ): bool {
        $webhook_url = get_rest_url( null, 'lesuto-chameleon/v1/webhook' );
        $nonce       = self::begin_challenge( $site_key, $webhook_url );

        $payload = self::post_graphql(
            'mutation($siteKey: String!, $url: String!, $events: [String!]!, $nonce: String) {
                registerIntegrationWebhook(siteKey: $siteKey, url: $url, events: $events, nonce: $nonce) {
                    success
                    webhookId
                    verified
                    message
                }
            }',
            [
                'siteKey' => $site_key,
                'url'     => $webhook_url,
                'events'  => self::webhook_events(),
                'nonce'   => $nonce,
            ],
            // Admin calls this site back before it answers.
            30
        );

        if ( self::schema_lacks( $payload, [ 'nonce', 'verified' ] ) ) {
            self::clear_challenge();
            return $allow_legacy ? self::register_webhook_legacy( $site_key, $webhook_url ) : false;
        }

        $result  = is_array( $payload ) ? ( $payload['data']['registerIntegrationWebhook'] ?? null ) : null;
        $pending = self::fresh_option( self::PENDING_SECRET_OPTION );
        self::clear_challenge();

        $ok = is_array( $result ) && ! empty( $result['success'] ) && ! empty( $result['verified'] )
            && is_array( $pending )
            && ( $pending['site_key'] ?? '' ) === $site_key
            && preg_match( self::SECRET_PATTERN, (string) ( $pending['secret'] ?? '' ) );
        if ( $ok ) {
            update_option( 'lesuto_webhook_id', (string) ( $result['webhookId'] ?? '' ) );
            update_option( 'lesuto_webhook_secret', (string) $pending['secret'] );
            update_option( self::VERIFIED_SITE_OPTION, $site_key );
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto Webhook verified: ' . $result['webhookId'] ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return true;
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'Lesuto Webhook registration failed: ' . ( is_array( $result ) ? ( $result['message'] ?? 'Unknown error' ) : 'No response' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
        return false;
    }

    /** Registration for an admin without the ownership challenge (no nonce, secret in the response). */
    private static function register_webhook_legacy( string $site_key, string $webhook_url ): bool {
        $payload = self::post_graphql(
            'mutation($siteKey: String!, $url: String!, $events: [String!]!) {
                registerIntegrationWebhook(siteKey: $siteKey, url: $url, events: $events) {
                    success
                    webhookId
                    secret
                    message
                }
            }',
            [
                'siteKey' => $site_key,
                'url'     => $webhook_url,
                'events'  => self::webhook_events(),
            ],
            15
        );
        $result = is_array( $payload ) ? ( $payload['data']['registerIntegrationWebhook'] ?? null ) : null;
        if ( is_array( $result ) && ! empty( $result['success'] ) && preg_match( self::SECRET_PATTERN, (string) ( $result['secret'] ?? '' ) ) ) {
            update_option( 'lesuto_webhook_id', (string) ( $result['webhookId'] ?? '' ) );
            update_option( 'lesuto_webhook_secret', (string) $result['secret'] );
            delete_option( self::VERIFIED_SITE_OPTION );
            return true;
        }
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'Lesuto Webhook registration failed: ' . ( is_array( $result ) ? ( $result['message'] ?? 'Unknown error' ) : 'No response' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
        return false;
    }

    /** @return string[] */
    private static function webhook_events(): array {
        return [ 'product.*', 'product-variant.*', 'collection.*', 'blog.*', 'config.updated' ];
    }

    /**
     * Start a registration: a fresh one-time nonce, stored only as its SHA-256 with an expiry, the
     * webhook URL and the site key. Replaces any earlier pending challenge.
     */
    public static function begin_challenge( string $site_key, string $webhook_url ): string {
        $nonce = bin2hex( random_bytes( 32 ) );
        delete_option( self::PENDING_SECRET_OPTION );
        update_option(
            self::CHALLENGE_OPTION,
            [
                'hash'     => hash( 'sha256', $nonce ),
                'expires'  => time() + self::CHALLENGE_TTL_SECONDS,
                'url'      => $webhook_url,
                'site_key' => $site_key,
            ],
            false
        );
        return $nonce;
    }

    private static function clear_challenge(): void {
        delete_option( self::CHALLENGE_OPTION );
        delete_option( self::PENDING_SECRET_OPTION );
    }

    /**
     * permission_callback for a webhook.verify request: fresh timestamp, a nonce that matches the
     * pending challenge (constant-time, unexpired, same URL), a well-formed secret, and
     * X-Lesuto-Signature = HMAC(nonce, "<timestamp>.<body>").
     */
    public static function verify_challenge_request( \WP_REST_Request $request ): bool {
        $body      = $request->get_body();
        $signature = (string) $request->get_header( 'X-Lesuto-Signature' );
        $timestamp = (int) $request->get_header( 'X-Lesuto-Timestamp' );
        if ( $signature === '' || $timestamp <= 0 || abs( time() - $timestamp ) > self::WEBHOOK_TIMESTAMP_SKEW_SECONDS ) {
            return false;
        }
        $decoded = json_decode( $body, true );
        $data    = is_array( $decoded ) && is_array( $decoded['data'] ?? null ) ? $decoded['data'] : [];
        $nonce   = is_string( $data['nonce'] ?? null ) ? $data['nonce'] : '';
        $secret  = is_string( $data['secret'] ?? null ) ? $data['secret'] : '';
        $url     = is_string( $data['url'] ?? null ) ? $data['url'] : '';
        if ( ! preg_match( self::SECRET_PATTERN, $secret ) || ! self::pending_challenge_matches( $nonce, $url ) ) {
            return false;
        }
        return hash_equals( 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $nonce ), $signature );
    }

    private static function pending_challenge_matches( string $nonce, string $url ): bool {
        if ( ! preg_match( self::NONCE_PATTERN, $nonce ) ) {
            return false;
        }
        $pending = self::fresh_option( self::CHALLENGE_OPTION );
        if ( ! is_array( $pending ) || empty( $pending['hash'] ) ) {
            return false;
        }
        if ( (int) ( $pending['expires'] ?? 0 ) < time() ) {
            delete_option( self::CHALLENGE_OPTION );
            return false;
        }
        return hash_equals( (string) $pending['hash'], hash( 'sha256', $nonce ) )
            && hash_equals( (string) ( $pending['url'] ?? '' ), $url );
    }

    /**
     * Answer a verified challenge. Single use: only the request that deletes the pending challenge
     * answers, so a replay finds nothing. The secret waits in PENDING_SECRET_OPTION until
     * register_webhook sees admin confirm the registration.
     */
    private static function complete_challenge( array $data ): \WP_REST_Response {
        $nonce   = (string) ( $data['nonce'] ?? '' );
        $secret  = (string) ( $data['secret'] ?? '' );
        $pending = self::fresh_option( self::CHALLENGE_OPTION );
        if ( ! self::pending_challenge_matches( $nonce, (string) ( $data['url'] ?? '' ) )
            || ! delete_option( self::CHALLENGE_OPTION )
        ) {
            return new \WP_REST_Response( [ 'verified' => false ], 409 );
        }
        update_option(
            self::PENDING_SECRET_OPTION,
            [
                'secret'   => $secret,
                'site_key' => (string) ( $pending['site_key'] ?? '' ),
            ],
            false
        );
        return new \WP_REST_Response(
            [
                'verified' => true,
                'proof'    => hash_hmac( 'sha256', 'lesuto-webhook-verify.' . $nonce, $secret ),
            ],
            200
        );
    }

    /**
     * Once per six hours on an admin screen while this site's webhook secret is not proven (an
     * upgrade from a plugin without the challenge, or a domain added after connect), register
     * again. Never falls back to the old registration here, so an older admin gets no extra rows.
     */
    public function maybe_reverify_webhook(): void {
        if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $site_key = (string) get_option( 'lesuto_site_key', '' );
        if ( $site_key === '' || (string) get_option( self::VERIFIED_SITE_OPTION, '' ) === $site_key ) {
            return;
        }
        if ( get_transient( 'lesuto_webhook_reverify_wait' ) ) {
            return;
        }
        set_transient( 'lesuto_webhook_reverify_wait', 1, 6 * HOUR_IN_SECONDS );
        self::register_webhook( $site_key, false );
    }

    /**
     * Signature for a site write (ensureWordpressPageRules, reportDeploymentPlatform) with the
     * proven webhook secret, or null when this site key has none. Admin side:
     * chameleon-admin/src/plugins/webhook-dispatcher/lib/integration-site-proof.ts.
     *
     * @return array{timestamp: int, signature: string}|null
     */
    public static function site_proof( string $operation, string $site_key, string $canonical ): ?array {
        if ( $site_key === '' || (string) get_option( self::VERIFIED_SITE_OPTION, '' ) !== $site_key ) {
            return null;
        }
        $secret = (string) get_option( 'lesuto_webhook_secret', '' );
        if ( ! preg_match( self::SECRET_PATTERN, $secret ) ) {
            return null;
        }
        $timestamp = time();
        $message   = implode( "\n", [ 'lesuto-integration.v1', $operation, $site_key, (string) $timestamp, $canonical ] );
        return [
            'timestamp' => $timestamp,
            'signature' => hash_hmac( 'sha256', $message, $secret ),
        ];
    }

    /** site_proof(), registering the webhook first when this site key has no proven secret yet. */
    public static function site_proof_or_register( string $operation, string $site_key, string $canonical ): ?array {
        $proof = self::site_proof( $operation, $site_key, $canonical );
        if ( $proof === null && $site_key !== '' && self::register_webhook( $site_key, false ) ) {
            $proof = self::site_proof( $operation, $site_key, $canonical );
        }
        return $proof;
    }

    /**
     * Canonical ensureWordpressPageRules input for site_proof: "pageKey=slug" per page, in order.
     *
     * @param array<int, array{pageKey?: string, slug?: string}> $pages
     */
    public static function pages_proof_canonical( array $pages ): string {
        $lines = [];
        foreach ( $pages as $page ) {
            $lines[] = (string) ( $page['pageKey'] ?? '' ) . '=' . (string) ( $page['slug'] ?? '' );
        }
        return implode( "\n", $lines );
    }

    /** Tell admin this deployment runs on WordPress, signed when the webhook secret is proven. */
    public static function report_platform( string $site_key, string $platform ): void {
        $proof = self::site_proof( 'reportDeploymentPlatform', $site_key, $platform );
        if ( $proof !== null ) {
            $payload = self::post_graphql(
                'mutation($siteKey: String!, $platform: String!, $proof: IntegrationSiteProofInput) {
                    reportDeploymentPlatform(siteKey: $siteKey, platform: $platform, proof: $proof) { id platform }
                }',
                [
                    'siteKey'  => $site_key,
                    'platform' => $platform,
                    'proof'    => $proof,
                ],
                10
            );
            if ( is_array( $payload ) && empty( $payload['errors'] ) ) {
                return;
            }
        }
        // Admin without signed site writes still takes the unsigned report; a current admin
        // ignores it without a proof.
        Lesuto_API::report_platform( $site_key, $platform );
    }

    /**
     * POST a GraphQL operation and return the whole envelope (data and errors), or null on a
     * transport failure. Lesuto_API::graphql drops errors, and these callers read them to tell an
     * older admin schema apart.
     */
    public static function post_graphql( string $query, array $variables, int $timeout ): ?array {
        $response = wp_remote_post(
            Lesuto_API::get_api_url(),
            [
                'headers' => [
                    'Content-Type'  => 'application/json',
                    'vendure-token' => (string) get_option( 'lesuto_channel_token', '' ),
                ],
                'body'    => wp_json_encode(
                    [
                        'query'     => $query,
                        'variables' => $variables,
                    ]
                ),
                'timeout' => $timeout,
            ]
        );
        if ( is_wp_error( $response ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto GraphQL request error: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return null;
        }
        $decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        return is_array( $decoded ) ? $decoded : null;
    }

    /**
     * Whether a GraphQL error says the admin schema predates one of $names (an older admin).
     *
     * @param string[] $names Argument, field or type names.
     */
    public static function schema_lacks( ?array $payload, array $names ): bool {
        foreach ( (array) ( $payload['errors'] ?? [] ) as $error ) {
            $message = (string) ( is_array( $error ) ? ( $error['message'] ?? '' ) : '' );
            foreach ( $names as $name ) {
                if ( str_contains( $message, 'Unknown argument "' . $name . '"' )
                    || str_contains( $message, 'Cannot query field "' . $name . '"' )
                    || str_contains( $message, 'Unknown type "' . $name . '"' )
                ) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Read an option written by another PHP request (the challenge callback) in this request. */
    private static function fresh_option( string $name ) {
        wp_cache_delete( $name, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        return get_option( $name, null );
    }

    // ═══════════════════════════════════════════
    // Blog Sync — Lesuto → Native WordPress Posts
    // ═══════════════════════════════════════════

    /**
     * Sync a blog post from Lesuto into a native WordPress post.
     * Creates a new WP post or updates an existing one.
     */
    private function sync_blog_post( array $data ): void {
        $lesuto_id = $data['blogPostId'] ?? null;
        if ( ! $lesuto_id ) {
            return;
        }

        $existing_id = $this->find_wp_post_by_lesuto_id( $lesuto_id );

        $wp_status = 'draft';
        if ( ( $data['status'] ?? '' ) === 'published' ) {
            $wp_status = 'publish';
        } elseif ( ( $data['status'] ?? '' ) === 'scheduled' ) {
            $wp_status = 'future';
        }

        $post_data = [
            'post_title'   => sanitize_text_field( $data['title'] ?? 'Untitled' ),
            'post_content' => wp_kses_post( $data['body'] ?? '' ),
            'post_excerpt' => sanitize_text_field( $data['excerpt'] ?? '' ),
            'post_name'    => sanitize_title( $data['slug'] ?? '' ),
            'post_status'  => $wp_status,
            'post_type'    => 'post',
            'post_author'  => $this->resolve_author( $data['author'] ?? '' ),
        ];

        if ( ! empty( $data['publishedAt'] ) ) {
            $post_data['post_date']     = gmdate( 'Y-m-d H:i:s', strtotime( $data['publishedAt'] ) );
            $post_data['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', strtotime( $data['publishedAt'] ) );
        }

        if ( $existing_id ) {
            $post_data['ID'] = $existing_id;
            $result = wp_update_post( $post_data, true );
        } else {
            $result = wp_insert_post( $post_data, true );
        }

        if ( is_wp_error( $result ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto Blog Sync Error: ' . $result->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return;
        }

        $wp_post_id = (int) $result;

        update_post_meta( $wp_post_id, '_lesuto_blog_post_id', $lesuto_id );
        update_post_meta( $wp_post_id, '_lesuto_synced', true );
        update_post_meta( $wp_post_id, '_lesuto_synced_at', current_time( 'mysql' ) );

        // SEO meta (compatible with Yoast and RankMath)
        if ( ! empty( $data['seoTitle'] ) ) {
            update_post_meta( $wp_post_id, '_yoast_wpseo_title', sanitize_text_field( $data['seoTitle'] ) );
            update_post_meta( $wp_post_id, 'rank_math_title', sanitize_text_field( $data['seoTitle'] ) );
        }
        if ( ! empty( $data['seoDescription'] ) ) {
            update_post_meta( $wp_post_id, '_yoast_wpseo_metadesc', sanitize_text_field( $data['seoDescription'] ) );
            update_post_meta( $wp_post_id, 'rank_math_description', sanitize_text_field( $data['seoDescription'] ) );
        }

        // Tags
        $tags = $data['tags'] ?? [];
        if ( is_array( $tags ) && count( $tags ) > 0 ) {
            wp_set_post_tags( $wp_post_id, array_map( 'sanitize_text_field', $tags ), false );
        }

        // Featured image — download and attach if a valid URL is provided.
        // We require the URL to come from an allowlisted CDN host (HTTPS-only)
        // so a malicious webhook can't make WordPress fetch arbitrary internal
        // or attacker-controlled URLs (SSRF).
        if ( ! empty( $data['featuredImageUrl'] )
            && filter_var( $data['featuredImageUrl'], FILTER_VALIDATE_URL )
            && self::is_allowed_image_host( $data['featuredImageUrl'] )
        ) {
            $this->set_featured_image( $wp_post_id, $data['featuredImageUrl'] );
        } elseif ( ! empty( $data['featuredImageUrl'] ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'Lesuto Webhook: refused featured image from disallowed host: ' . $data['featuredImageUrl'] ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }

        // Add a "Lesuto" category for easy filtering
        $cat_id = $this->get_or_create_category( 'Lesuto Blog' );
        if ( $cat_id ) {
            wp_set_post_categories( $wp_post_id, [ $cat_id ], true );
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            $action = $existing_id ? 'updated' : 'created';
            error_log( "Lesuto Blog Sync: {$action} WP post #{$wp_post_id} from Lesuto #{$lesuto_id}" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Unpublish a WordPress post (set to draft) when the Lesuto post is unpublished.
     */
    private function unpublish_blog_post( array $data ): void {
        $lesuto_id = $data['blogPostId'] ?? null;
        if ( ! $lesuto_id ) {
            return;
        }

        $wp_post_id = $this->find_wp_post_by_lesuto_id( $lesuto_id );
        if ( ! $wp_post_id ) {
            return;
        }

        wp_update_post( [
            'ID'          => $wp_post_id,
            'post_status' => 'draft',
        ] );

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( "Lesuto Blog Sync: unpublished WP post #{$wp_post_id} (Lesuto #{$lesuto_id})" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Delete a WordPress post when the Lesuto post is deleted.
     */
    private function delete_blog_post( array $data ): void {
        $lesuto_id = $data['blogPostId'] ?? null;
        if ( ! $lesuto_id ) {
            return;
        }

        $wp_post_id = $this->find_wp_post_by_lesuto_id( $lesuto_id );
        if ( ! $wp_post_id ) {
            return;
        }

        wp_trash_post( $wp_post_id );

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( "Lesuto Blog Sync: trashed WP post #{$wp_post_id} (Lesuto #{$lesuto_id})" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Find the WordPress post ID linked to a Lesuto blog post.
     */
    private function find_wp_post_by_lesuto_id( $lesuto_id ): ?int {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-row lookup by Lesuto blog post id
        $post_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_lesuto_blog_post_id' AND meta_value = %s LIMIT 1",
                (string) $lesuto_id
            )
        );
        return $post_id ? (int) $post_id : null;
    }

    /**
     * Resolve a WP user ID from an author name, falling back to the first admin.
     */
    private function resolve_author( string $name ): int {
        if ( $name ) {
            $user = get_user_by( 'login', sanitize_user( $name ) );
            if ( $user ) {
                return $user->ID;
            }
        }
        // Fall back to first administrator
        $admins = get_users( [ 'role' => 'administrator', 'number' => 1 ] );
        return ! empty( $admins ) ? $admins[0]->ID : 1;
    }

    /**
     * Download a remote image and set it as the post's featured image.
     */
    private function set_featured_image( int $post_id, string $url ): void {
        $existing = get_post_thumbnail_id( $post_id );
        $existing_url = $existing ? wp_get_attachment_url( $existing ) : '';

        // Skip if the featured image URL hasn't changed
        if ( $existing_url && str_contains( $existing_url, basename( wp_parse_url( $url, PHP_URL_PATH ) ) ) ) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url( $url, 15 );
        if ( is_wp_error( $tmp ) ) {
            return;
        }

        $filename = basename( wp_parse_url( $url, PHP_URL_PATH ) );
        if ( empty( $filename ) ) {
            $filename = 'lesuto-blog-' . $post_id . '.jpg';
        }

        $file_array = [
            'name'     => sanitize_file_name( $filename ),
            'tmp_name' => $tmp,
        ];

        $attachment_id = media_handle_sideload( $file_array, $post_id );

        if ( is_wp_error( $attachment_id ) ) {
            wp_delete_file( $tmp );
            return;
        }

        set_post_thumbnail( $post_id, $attachment_id );
    }

    /**
     * Get or create a WordPress category by name.
     */
    private function get_or_create_category( string $name ): ?int {
        $cat = get_term_by( 'name', $name, 'category' );
        if ( $cat ) {
            return (int) $cat->term_id;
        }
        $result = wp_insert_term( $name, 'category', [ 'slug' => sanitize_title( $name ) ] );
        if ( is_wp_error( $result ) ) {
            return null;
        }
        return (int) $result['term_id'];
    }

    /**
     * Purge list caches (product grids).
     */
    private function purge_list_caches(): void {
        global $wpdb;
        $patterns = [
            $wpdb->esc_like( '_transient_lesuto_products_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_lesuto_products_' ) . '%',
            $wpdb->esc_like( '_transient_lesuto_collections_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_lesuto_collections_' ) . '%',
        ];
        foreach ( $patterns as $like_pattern ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- delete matching plugin transients
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $like_pattern
                )
            );
        }
    }
}
