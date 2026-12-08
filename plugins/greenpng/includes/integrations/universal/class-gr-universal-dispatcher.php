<?php
/**
 * Universal production dispatcher: mounts active user-configured rules,
 * extracts actors and payloads at runtime, drives the GreenPNG event bus
 * and funnel progression, and dispatches to GA4, Meta CAPI, and TikTok CAPI.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Integrations\Universal;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Ga4_Mp;
use GreenPNG\Core\Gr_Http_Client;
use GreenPNG\Core\Gr_Meta_Capi;
use GreenPNG\Core\Gr_Queue;
use GreenPNG\Core\Gr_Secrets;
use GreenPNG\Core\Gr_Tiktok_Capi;
use GreenPNG\Integrations\Gr_Semantic_Extractor;
use GreenPNG\Privacy\Gr_Consent;
use GreenPNG\Storage\Gr_Session_Repository;

/**
 * Executes active universal monitoring rules on front-end and back-end requests.
 */
final class Gr_Universal_Dispatcher {

    /** Option key for persistent universal event rules. */
    public const OPTION_RULES = 'greenpng_universal_rules';

    /**
     * In-memory recursion defense.
     *
     * @var array<string, bool>
     */
    private static array $active_frames = array();

    /**
     * Registers active rules onto WordPress actions and filters.
     *
     * @return void
     */
    public static function register_hooks(): void {
        $rules = self::get_active_rules();
        if ( empty( $rules ) ) {
            return;
        }

        $hooks     = array();
        $wildcards = array();
        foreach ( $rules as $rule ) {
            $hook = trim( (string) ( $rule['hook'] ?? '' ) );
            if ( '' === $hook ) {
                continue;
            }
            if ( strpos( $hook, '*' ) !== false ) {
                $wildcards[ $hook ][] = $rule;
            } else {
                $hooks[ $hook ][] = $rule;
            }
        }

        foreach ( $hooks as $hook => $hook_rules ) {
            add_action(
                $hook,
                static function ( ...$args ) use ( $hook, $hook_rules ): void {
                    self::on_hook_fired( $hook, $args, $hook_rules );
                },
                10,
                10
            );
        }

        if ( ! empty( $wildcards ) ) {
            add_action(
                'all',
                static function ( string $tag, ...$args ) use ( $wildcards ): void {
                    foreach ( $wildcards as $pattern => $hook_rules ) {
                        $regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#';
                        if ( preg_match( $regex, $tag ) ) {
                            self::on_hook_fired( $tag, $args, $hook_rules );
                        }
                    }
                },
                10,
                10
            );
        }
    }

    /**
     * Retrieves all saved rules.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_rules(): array {
        $rules = get_option( self::OPTION_RULES, array() );
        return is_array( $rules ) ? $rules : array();
    }

    /**
     * Retrieves only currently active rules.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_active_rules(): array {
        return array_values(
            array_filter(
                self::get_rules(),
                static function ( array $r ): bool {
                    return ! empty( $r['is_active'] );
                }
            )
        );
    }

    /**
     * Saves or updates a single rule.
     *
     * @param array<string, mixed> $rule Rule attributes.
     * @return string Rule ID.
     */
    public static function save_rule( array $rule ): string {
        $rules = self::get_rules();
        $id    = is_string( $rule['id'] ?? null ) && '' !== sanitize_key( $rule['id'] )
            ? sanitize_key( $rule['id'] )
            : 'urule_' . substr( md5( (string) ( $rule['hook'] ?? '' ) . microtime() . wp_rand() ), 0, 12 );

        $clean = array(
            'id'         => $id,
            'hook'       => sanitize_text_field( (string) ( $rule['hook'] ?? '' ) ),
            'event_name' => sanitize_text_field( (string) ( $rule['event_name'] ?? 'CustomEvent' ) ),
            'actor_path' => isset( $rule['actor_path'] ) ? sanitize_text_field( (string) $rule['actor_path'] ) : null,
            'is_active'  => ! empty( $rule['is_active'] ),
            'channels'   => array(
                'ga4'     => ! empty( $rule['channels']['ga4'] ),
                'meta'    => ! empty( $rule['channels']['meta'] ),
                'tiktok'  => ! empty( $rule['channels']['tiktok'] ),
                'webhook' => ! empty( $rule['channels']['webhook'] ),
                'funnel'  => ! empty( $rule['channels']['funnel'] ),
            ),
            'params'     => is_array( $rule['params'] ?? null ) ? $rule['params'] : array(),
            'created_at' => $rule['created_at'] ?? current_time( 'mysql' ),
        );

        $found = false;
        foreach ( $rules as $idx => $existing ) {
            if ( ( $existing['id'] ?? '' ) === $id ) {
                $rules[ $idx ] = $clean;
                $found         = true;
                break;
            }
        }

        if ( ! $found ) {
            $rules[] = $clean;
        }

        update_option( self::OPTION_RULES, $rules, false );
        return $id;
    }

    /**
     * Toggles a rule between active and inactive.
     *
     * @param string $rule_id Rule ID.
     * @return bool
     */
    public static function toggle_rule( string $rule_id ): bool {
        $rules = self::get_rules();
        $found = false;

        foreach ( $rules as $idx => $r ) {
            if ( ( $r['id'] ?? '' ) === $rule_id ) {
                $rules[ $idx ]['is_active'] = empty( $rules[ $idx ]['is_active'] );
                $found                      = true;
                break;
            }
        }

        if ( $found ) {
            update_option( self::OPTION_RULES, $rules, false );
        }

        return $found;
    }

    /**
     * Deletes a rule by ID.
     *
     * @param string $rule_id Rule ID.
     * @return bool
     */
    public static function delete_rule( string $rule_id ): bool {
        $rules = self::get_rules();
        $fresh = array();
        $found = false;

        foreach ( $rules as $r ) {
            if ( ( $r['id'] ?? '' ) === $rule_id ) {
                $found = true;
            } else {
                $fresh[] = $r;
            }
        }

        if ( $found ) {
            update_option( self::OPTION_RULES, $fresh, false );
        }

        return $found;
    }

    /**
     * Checks if current execution is an administrative backoffice context
     * (e.g. administrator bulk editing orders or managing posts in wp-admin).
     *
     * @return bool
     */
    public static function is_admin_backoffice_context(): bool {
        if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
            return false;
        }

        // Frontend ajax actions (e.g. checkout, add to cart, contact form submit) are NOT admin backoffice.
        if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only passive sniff of AJAX action name.
            $action        = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
            $frontend_ajax = array(
                'woocommerce_checkout',
                'woocommerce_add_to_cart',
                'woocommerce_apply_coupon',
                'wpforms_submit',
                'fluentform_submit',
                'ninja_forms_ajax_submit',
                'mailpoet_subscription',
            );
            if ( in_array( $action, $frontend_ajax, true ) ) {
                return false;
            }
            // If action is admin order update / bulk edit.
            if ( strpos( $action, 'order' ) !== false || strpos( $action, 'bulk' ) !== false ) {
                return true;
            }
        }

        // Standard wp-admin request (e.g. post.php, edit.php).
        // phpcs:ignore WordPress.WP.Capabilities.Unknown -- manage_woocommerce is WooCommerce's own capability; the sniff's whitelist only knows core capabilities.
        if ( function_exists( 'current_user_can' ) && ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) ) ) {
            return true;
        }

        return false;
    }

    /**
     * Executes when a monitored hook fires.
     *
     * @param string                           $hook       Hook name.
     * @param array<int, mixed>                $hook_args  Arguments passed to hook.
     * @param array<int, array<string, mixed>> $hook_rules Rules targeting this hook.
     * @return void
     */
    private static function on_hook_fired( string $hook, array $hook_args, array $hook_rules ): void {
        if ( isset( self::$active_frames[ $hook ] ) ) {
            return; // Prevent infinite loop.
        }
        self::$active_frames[ $hook ] = true;

        try {
            // 1. Detect execution context (Admin Backoffice vs Frontend / Webhook).
            $is_admin_backoffice = self::is_admin_backoffice_context();

            // 2. Hydrate high-level domain entities from hook arguments (WC_Order, EDD_Payment, Form Entries).
            $hydrated = Gr_Entity_Hydrator::hydrate( $hook, $hook_args );

            foreach ( $hook_rules as $rule ) {
                if ( empty( $rule['is_active'] ) ) {
                    continue;
                }

                $event_name = sanitize_text_field( (string) ( $rule['event_name'] ?? 'CustomEvent' ) );
                if ( '' === $event_name ) {
                    $event_name = 'CustomEvent';
                }

                // 3. Resolve user actor identity with anti-admin drift protection.
                $actor_path = isset( $rule['actor_path'] ) ? (string) $rule['actor_path'] : null;
                $actor      = Gr_Actor_Extractor::extract( $hook_args, $actor_path, $hydrated, $is_admin_backoffice );

                // 4. Resolve semantic variables (amount, currency, email, etc.).
                $semantic = Gr_Semantic_Extractor::extract( $hook_args );
                if ( ! empty( $hydrated['is_hydrated'] ) ) {
                    if ( null === $semantic['amount'] && null !== $hydrated['amount'] ) {
                        $semantic['amount'] = $hydrated['amount'];
                    }
                    if ( null === $semantic['currency'] && null !== $hydrated['currency'] ) {
                        $semantic['currency'] = $hydrated['currency'];
                    }
                    if ( empty( $semantic['email'] ) && ! empty( $hydrated['email'] ) ) {
                        $semantic['email'] = $hydrated['email'];
                    }
                    if ( empty( $semantic['full_name'] ) && ! empty( $hydrated['name'] ) ) {
                        $semantic['full_name'] = $hydrated['name'];
                    }
                }

                $event_id = 'greenpng_evt_' . substr( md5( $hook . microtime() . wp_rand() ), 0, 16 );

                // 5. Assemble unified GreenPNG event payload.
                $payload = array(
                    'hook'           => $hook,
                    'event_id'       => $event_id,
                    'actor_type'     => $actor['actor_type'],
                    'actor_id'       => $actor['actor_id'],
                    'email'          => $actor['email'],
                    'amount'         => $semantic['amount'],
                    'currency'       => $semantic['currency'] ?? ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD' ),
                    'path'           => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
                    'context'        => $is_admin_backoffice ? 'admin_backoffice' : 'frontend',
                    'transaction_id' => $hydrated['transaction_id'] ?? null,
                    'items'          => $hydrated['items'],
                );

                // 6. Dispatch to GreenPNG Event Bus (advances funnels & local analytics).
                if ( function_exists( 'greenpng_dispatch_event' ) ) {
                    greenpng_dispatch_event( $event_name, $payload );
                }

                // An admin's request carries no consent signal from the
                // customer the event is about, so backoffice events stay
                // on the local bus and never reach an ad network.
                if ( $is_admin_backoffice ) {
                    continue;
                }

                // The same gates the order forwarders apply: marketing
                // consent and a visitor the bot filter has not flagged.
                $visitor = self::current_visitor_id();
                if ( ! Gr_Consent::allows( 'marketing' ) || true === ( new Gr_Session_Repository() )->visitor_bot_verdict( $visitor ) ) {
                    continue;
                }

                $channels = is_array( $rule['channels'] ?? null ) ? $rule['channels'] : array();

                // 7. Multi-channel forward: Meta Conversions API (CAPI).
                if ( ! empty( $channels['meta'] ) ) {
                    self::forward_meta( $event_name, $event_id, $actor, $semantic, $hydrated );
                }

                // 8. Multi-channel forward: TikTok Events API.
                if ( ! empty( $channels['tiktok'] ) ) {
                    self::forward_tiktok( $event_name, $event_id, $actor, $semantic, $hydrated, $visitor );
                }

                // 9. Multi-channel forward: GA4 Measurement Protocol.
                if ( ! empty( $channels['ga4'] ) ) {
                    self::forward_ga4( $event_name, $semantic, $hydrated );
                }
            }
        } finally {
            unset( self::$active_frames[ $hook ] );
        }
    }

    /**
     * The current visitor's id from the plugin's identity, or '' when
     * the plugin is not booted.
     *
     * @return string
     */
    private static function current_visitor_id(): string {
        return function_exists( 'greenpng' ) ? greenpng()->identity()->visitor_id() : '';
    }

    /**
     * Forwards event to Meta CAPI queue. Meta matches on the hashed
     * email alone, so an event without one is not sent; no IP address
     * or user agent ever travels.
     *
     * @param string               $event_name Standardized event name.
     * @param string               $event_id   Unique deduplication ID.
     * @param array<string, mixed> $actor      Resolved actor identity.
     * @param array<string, mixed> $semantic   Semantic variables.
     * @param array<string, mixed> $hydrated   Domain entity attributes.
     * @return void
     */
    private static function forward_meta( string $event_name, string $event_id, array $actor, array $semantic, array $hydrated = array() ): void {
        if ( ! Gr_Http_Client::is_configured( Gr_Http_Client::SERVICE_META_CAPI ) ) {
            return;
        }

        $email_digest = ! empty( $actor['email'] ) ? Gr_Secrets::hash_pii_sha256( (string) $actor['email'] ) : '';
        if ( '' === $email_digest ) {
            return;
        }

        $meta_payload = array(
            'event_name'    => $event_name,
            'event_time'    => time(),
            'event_id'      => $event_id,
            'action_source' => 'website',
            'user_data'     => array( 'em' => $email_digest ),
        );

        if ( null !== ( $semantic['amount'] ?? null ) && (float) $semantic['amount'] > 0 ) {
            $custom_data = array(
                'value'    => number_format( (float) $semantic['amount'], 2, '.', '' ),
                'currency' => strtoupper( (string) ( $semantic['currency'] ?? 'USD' ) ),
            );

            if ( ! empty( $hydrated['items'] ) && is_array( $hydrated['items'] ) ) {
                $custom_data['contents'] = array_map(
                    static function ( array $item ): array {
                        return array(
                            'id'         => $item['item_id'] ?? '',
                            'quantity'   => $item['quantity'] ?? 1,
                            'item_price' => $item['price'] ?? 0.0,
                        );
                    },
                    $hydrated['items']
                );
            }

            $meta_payload['custom_data'] = $custom_data;
        }

        Gr_Queue::enqueue( Gr_Meta_Capi::SEND_HOOK, array( $meta_payload ) );
    }

    /**
     * Forwards event to TikTok Events API queue: the hashed email when
     * present and the plugin's own visitor id, never an IP address or
     * user agent.
     *
     * @param string               $event_name Standardized event name.
     * @param string               $event_id   Deduplication ID.
     * @param array<string, mixed> $actor      Resolved actor identity.
     * @param array<string, mixed> $semantic   Semantic variables.
     * @param array<string, mixed> $hydrated   Domain entity attributes.
     * @param string               $visitor    The plugin's visitor id.
     * @return void
     */
    private static function forward_tiktok( string $event_name, string $event_id, array $actor, array $semantic, array $hydrated, string $visitor ): void {
        if ( ! Gr_Http_Client::is_configured( Gr_Http_Client::SERVICE_TIKTOK ) ) {
            return;
        }

        $user_data    = array();
        $email_digest = ! empty( $actor['email'] ) ? Gr_Secrets::hash_pii_sha256( (string) $actor['email'] ) : '';
        if ( '' !== $email_digest ) {
            $user_data['email'] = array( 'sha256' => $email_digest );
        }
        if ( '' !== $visitor ) {
            $user_data['external_id'] = $visitor;
        }

        $tt_payload = array(
            'event'      => $event_name,
            'event_time' => time(),
            'event_id'   => $event_id,
        );
        if ( array() !== $user_data ) {
            $tt_payload['user'] = $user_data;
        }

        if ( null !== ( $semantic['amount'] ?? null ) && (float) $semantic['amount'] > 0 ) {
            $properties = array(
                'value'    => (float) $semantic['amount'],
                'currency' => strtoupper( (string) ( $semantic['currency'] ?? 'USD' ) ),
            );

            if ( ! empty( $hydrated['items'] ) && is_array( $hydrated['items'] ) ) {
                $properties['contents'] = array_map(
                    static function ( array $item ): array {
                        return array(
                            'content_id'   => $item['item_id'] ?? '',
                            'content_name' => $item['item_name'] ?? '',
                            'quantity'     => $item['quantity'] ?? 1,
                            'price'        => $item['price'] ?? 0.0,
                        );
                    },
                    $hydrated['items']
                );
            }

            $tt_payload['properties'] = $properties;
        }

        Gr_Queue::enqueue( Gr_Tiktok_Capi::SEND_HOOK, array( $tt_payload ) );
    }

    /**
     * Forwards event to GA4 Measurement Protocol queue. GA4 only ever
     * receives the client id from the visitor's own _ga cookie; without
     * it nothing is sent.
     *
     * @param string               $event_name Standardized event name.
     * @param array<string, mixed> $semantic   Semantic variables.
     * @param array<string, mixed> $hydrated   Domain entity attributes.
     * @return void
     */
    private static function forward_ga4( string $event_name, array $semantic, array $hydrated = array() ): void {
        if ( ! Gr_Http_Client::is_configured( Gr_Http_Client::SERVICE_GA4_MP ) ) {
            return;
        }

        $ga_cid = Gr_Ga4_Mp::client_id_from_cookie();
        if ( '' === $ga_cid ) {
            return;
        }

        $params = array();
        if ( null !== ( $semantic['amount'] ?? null ) && (float) $semantic['amount'] > 0 ) {
            $params['value']    = (float) $semantic['amount'];
            $params['currency'] = strtoupper( (string) ( $semantic['currency'] ?? 'USD' ) );
        }

        if ( ! empty( $hydrated['transaction_id'] ) ) {
            $params['transaction_id'] = (string) $hydrated['transaction_id'];
        }

        if ( ! empty( $hydrated['items'] ) && is_array( $hydrated['items'] ) ) {
            $params['items'] = array_map(
                static function ( array $item ): array {
                    return array(
                        'item_id'   => $item['item_id'] ?? '',
                        'item_name' => $item['item_name'] ?? '',
                        'quantity'  => $item['quantity'] ?? 1,
                        'price'     => $item['price'] ?? 0.0,
                    );
                },
                $hydrated['items']
            );
        }

        // GA4 standard naming format (snake_case).
        $snake_name = strtolower( (string) preg_replace( '/(?<!^)[A-Z]/', '_$0', $event_name ) );

        $ga_payload = array(
            'client_id' => $ga_cid,
            'events'    => array(
                array(
                    'name'   => $snake_name,
                    'params' => $params,
                ),
            ),
        );

        Gr_Queue::enqueue( Gr_Ga4_Mp::SEND_HOOK, array( $ga_payload ) );
    }
}
