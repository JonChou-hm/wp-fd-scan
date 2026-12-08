<?php
/**
 * Universal actor & user extractor: heuristic and rule-driven identity
 * resolution from arbitrary hook arguments, submission payloads, or
 * request contexts. Bounded, defensive, zero-leak.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Integrations\Universal;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Integrations\Gr_Semantic_Extractor;

/**
 * Resolves user identity (actor) from arbitrary hook invocations.
 */
final class Gr_Actor_Extractor {

    /**
     * User-indicating keywords in argument or parameter names.
     */
    private const USER_KEYWORDS = array(
        'user_id',
        'customer_id',
        'client_id',
        'author_id',
        'member_id',
        'account_id',
        'buyer_id',
        'uid',
    );

    /**
     * Email-indicating keywords in parameter names or array keys.
     */
    private const EMAIL_KEYWORDS = array(
        'email',
        'user_email',
        'customer_email',
        'billing_email',
        'contact_email',
        'client_email',
        'mail',
    );

    /**
     * Extracts actor identity from hook arguments and current context.
     *
     * @param array<int, mixed>         $hook_args           Positional arguments from do_action.
     * @param string|null               $custom_path         Optional explicit extraction path (e.g. "args.0.user_email" or "post.email").
     * @param array<string, mixed>|null $hydrated   Optional pre-hydrated entity data from Gr_Entity_Hydrator.
     * @param bool                      $is_admin_backoffice Whether current execution is in an administrative backoffice context.
     * @return array{actor_type: string, actor_id: string, email: ?string, name: ?string, is_guest: bool}
     */
    public static function extract( array $hook_args, ?string $custom_path = null, ?array $hydrated = null, bool $is_admin_backoffice = false ): array {
        // 1. Explicit path if provided.
        if ( null !== $custom_path && '' !== trim( $custom_path ) ) {
            $explicit = self::extract_by_path( $hook_args, trim( $custom_path ) );
            if ( null !== $explicit ) {
                return $explicit;
            }
        }

        // 2. Pre-hydrated domain entity (e.g. WC_Order, EDD_Payment, Form Entry).
        if ( null !== $hydrated && ! empty( $hydrated['is_hydrated'] ) ) {
            $h_email = is_string( $hydrated['email'] ?? null ) && '' !== trim( (string) $hydrated['email'] ) ? trim( (string) $hydrated['email'] ) : null;
            $h_uid   = is_string( $hydrated['customer_id'] ?? null ) && '' !== trim( (string) $hydrated['customer_id'] ) ? trim( (string) $hydrated['customer_id'] ) : null;
            $h_name  = is_string( $hydrated['name'] ?? null ) ? trim( (string) $hydrated['name'] ) : null;

            if ( null !== $h_email && is_email( $h_email ) ) {
                return array(
                    'actor_type' => null !== $h_uid ? 'user' : 'email',
                    'actor_id'   => null !== $h_uid ? $h_uid : hash( 'sha256', strtolower( $h_email ) ),
                    'email'      => $h_email,
                    'name'       => $h_name,
                    'is_guest'   => null === $h_uid,
                );
            }

            if ( null !== $h_uid ) {
                return array(
                    'actor_type' => 'user',
                    'actor_id'   => $h_uid,
                    'email'      => null,
                    'name'       => $h_name,
                    'is_guest'   => false,
                );
            }
        }

        // 3. Deep semantic inspection over all hook arguments.
        $semantic = Gr_Semantic_Extractor::extract( $hook_args );
        $email    = is_string( $semantic['email'] ?? null ) ? trim( (string) $semantic['email'] ) : null;
        $name     = is_string( $semantic['full_name'] ?? null ) ? trim( (string) $semantic['full_name'] ) : null;

        // 4. Inspect top-level hook arguments for WP_User or numeric user id.
        foreach ( $hook_args as $arg ) {
            if ( is_object( $arg ) ) {
                if ( $arg instanceof \WP_User || ( isset( $arg->ID ) && isset( $arg->user_email ) ) ) {
                    $uid        = (string) ( $arg->ID ?? '' );
                    $user_email = is_string( $arg->user_email ?? null ) ? trim( (string) $arg->user_email ) : $email;
                    $user_name  = is_string( $arg->display_name ?? null ) ? trim( (string) $arg->display_name ) : $name;

                    return array(
                        'actor_type' => 'user',
                        'actor_id'   => '' !== $uid ? $uid : (string) hash( 'sha256', strtolower( (string) $user_email ) ),
                        'email'      => $user_email,
                        'name'       => $user_name,
                        'is_guest'   => false,
                    );
                }
            } elseif ( is_array( $arg ) ) {
                foreach ( self::USER_KEYWORDS as $k ) {
                    if ( isset( $arg[ $k ] ) && is_numeric( $arg[ $k ] ) && (int) $arg[ $k ] > 0 ) {
                        return array(
                            'actor_type' => 'user',
                            'actor_id'   => (string) (int) $arg[ $k ],
                            'email'      => $email,
                            'name'       => $name,
                            'is_guest'   => false,
                        );
                    }
                }
            }
        }

        // 5. If email found from semantic traversal:
        if ( null !== $email && '' !== $email && is_email( $email ) ) {
            return array(
                'actor_type' => 'email',
                'actor_id'   => hash( 'sha256', strtolower( $email ) ),
                'email'      => $email,
                'name'       => $name,
                'is_guest'   => true,
            );
        }

        // 6. Inspect hook args deeply for email payloads.
        $deep_email = self::scan_payload_for_email( $hook_args );
        if ( null !== $deep_email ) {
            return array(
                'actor_type' => 'email',
                'actor_id'   => hash( 'sha256', strtolower( $deep_email ) ),
                'email'      => $deep_email,
                'name'       => $name,
                'is_guest'   => true,
            );
        }

        // 7. Check special plugin submission contexts (e.g. WPCF7_Submission) only in active CF7 context.
        if ( class_exists( 'WPCF7_Submission' ) && self::is_cf7_active_context( $hook_args ) ) {
            $sub = \WPCF7_Submission::get_instance();
            if ( $sub && method_exists( $sub, 'get_posted_data' ) ) {
                $sub_email = self::scan_payload_for_email( $sub->get_posted_data() );
                if ( null !== $sub_email ) {
                    return array(
                        'actor_type' => 'email',
                        'actor_id'   => hash( 'sha256', strtolower( $sub_email ) ),
                        'email'      => $sub_email,
                        'name'       => $name,
                        'is_guest'   => true,
                    );
                }
            }
        }

        // 8. Anti-Admin Drift check: If this is an administrative backoffice operation
        // (e.g. administrator bulk editing orders or approving leads in wp-admin),
        // do not let the administrator's account hijack the customer's conversion identity.
        if ( $is_admin_backoffice ) {
            $admin_uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
            return array(
                'actor_type' => 'backoffice_admin',
                'actor_id'   => 'admin_' . $admin_uid,
                'email'      => null,
                'name'       => 'Administrator (Backoffice)',
                'is_guest'   => false,
            );
        }

        // 9. Current logged-in user in WordPress (frontend consumer).
        $current_user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
        if ( $current_user_id > 0 ) {
            $u = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
            return array(
                'actor_type' => 'user',
                'actor_id'   => (string) $current_user_id,
                'email'      => ( null !== $u && is_string( $u->user_email ?? null ) ) ? $u->user_email : null,
                'name'       => ( null !== $u && is_string( $u->display_name ?? null ) ) ? $u->display_name : null,
                'is_guest'   => false,
            );
        }

        // 10. Visitor session fallback.
        $visitor_id = self::resolve_visitor_id();

        return array(
            'actor_type' => 'visitor',
            'actor_id'   => $visitor_id,
            'email'      => null,
            'name'       => null,
            'is_guest'   => true,
        );
    }

    /**
     * Resolves actor from explicit dot-path expression.
     * Supported roots: args.<index>.<key>, post.<key>, current_user.
     *
     * @param array<int, mixed> $hook_args Positional hook arguments.
     * @param string            $path      Path string.
     * @return array{actor_type: string, actor_id: string, email: ?string, name: ?string, is_guest: bool}|null
     */
    private static function extract_by_path( array $hook_args, string $path ): ?array {
        $path = strtolower( trim( $path ) );
        if ( 'current_user' === $path ) {
            $uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
            if ( $uid > 0 ) {
                $u = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
                return array(
                    'actor_type' => 'user',
                    'actor_id'   => (string) $uid,
                    'email'      => ( null !== $u && is_string( $u->user_email ?? null ) ) ? $u->user_email : null,
                    'name'       => ( null !== $u && is_string( $u->display_name ?? null ) ) ? $u->display_name : null,
                    'is_guest'   => false,
                );
            }
            return null;
        }

        $parts = explode( '.', $path );
        $root  = array_shift( $parts );

        if ( 'args' === $root && count( $parts ) >= 1 ) {
            $idx = is_numeric( $parts[0] ) ? (int) array_shift( $parts ) : 0;
            if ( ! isset( $hook_args[ $idx ] ) ) {
                return null;
            }
            $target = $hook_args[ $idx ];
            foreach ( $parts as $p ) {
                if ( is_array( $target ) && isset( $target[ $p ] ) ) {
                    $target = $target[ $p ];
                } elseif ( is_object( $target ) && isset( $target->$p ) ) {
                    $target = $target->$p;
                } else {
                    return null;
                }
            }

            if ( is_scalar( $target ) ) {
                $str = trim( (string) $target );
                if ( is_email( $str ) ) {
                    return array(
                        'actor_type' => 'email',
                        'actor_id'   => hash( 'sha256', strtolower( $str ) ),
                        'email'      => $str,
                        'name'       => null,
                        'is_guest'   => true,
                    );
                }
                if ( is_numeric( $str ) && (int) $str > 0 ) {
                    return array(
                        'actor_type' => 'user',
                        'actor_id'   => (string) (int) $str,
                        'email'      => null,
                        'name'       => null,
                        'is_guest'   => false,
                    );
                }
            }
        } elseif ( 'post' === $root && count( $parts ) >= 1 ) {
            $key = implode( '.', $parts );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Passive observer hook for third-party form fields.
            if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Passive observer hook for third-party form fields.
                $str = trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
                if ( is_email( $str ) ) {
                    return array(
                        'actor_type' => 'email',
                        'actor_id'   => hash( 'sha256', strtolower( $str ) ),
                        'email'      => $str,
                        'name'       => null,
                        'is_guest'   => true,
                    );
                }
            }
        }

        return null;
    }

    /**
     * Resolves visitor identifier from session cookie or IP/UA fallback.
     *
     * @return string
     */
    private static function resolve_visitor_id(): string {
        if ( isset( $_COOKIE['greenpng_vid'] ) && is_string( $_COOKIE['greenpng_vid'] ) ) {
            $vid = sanitize_text_field( wp_unslash( $_COOKIE['greenpng_vid'] ) );
            if ( preg_match( '/^[a-f0-9]{32,64}$/', $vid ) ) {
                return $vid;
            }
        }

        $ip = greenpng_get_client_ip();
        $ua = greenpng_get_user_agent();

        return substr( hash( 'sha256', 'anon_' . $ip . '_' . $ua ), 0, 32 );
    }

    /**
     * Static inspection: predicts which parameter in a hook signature carries user identity.
     *
     * @param string[] $param_names Array of variable names, e.g. ['$order_id', '$user', '$cart'].
     * @param string   $docblock    Preceding PHPDoc string if available.
     * @return string Human-readable prediction hint (e.g. "User object from $user" or "Automatic").
     */
    public static function predict_actor_param( array $param_names, string $docblock = '' ): string {
        $doc_lower = strtolower( $docblock );

        foreach ( $param_names as $idx => $raw_name ) {
            $clean = strtolower( ltrim( trim( $raw_name ), '$&' ) );

            // Check name against keywords.
            foreach ( self::USER_KEYWORDS as $kw ) {
                if ( strpos( $clean, $kw ) !== false || $clean === 'user' || $clean === 'customer' ) {
                    return sprintf( 'User ID/Actor from %s (arg %d)', $raw_name, $idx );
                }
            }
            foreach ( self::EMAIL_KEYWORDS as $kw ) {
                if ( strpos( $clean, $kw ) !== false ) {
                    return sprintf( 'Email from %s (arg %d)', $raw_name, $idx );
                }
            }

            // Check docblock if mention of param.
            if ( '' !== $doc_lower && ( strpos( $doc_lower, '@param wp_user ' . strtolower( $raw_name ) ) !== false || strpos( $doc_lower, 'user ' . strtolower( $raw_name ) ) !== false ) ) {
                return sprintf( 'WP_User instance from %s (arg %d)', $raw_name, $idx );
            }
        }

        return 'Auto (Session / Current User / Form Payload)';
    }

    /**
     * Recursively scans an array or object payload for a valid email address.
     *
     * @param mixed $data  Payload to inspect.
     * @param int   $depth Recursion guard.
     * @return string|null
     */
    public static function scan_payload_for_email( $data, int $depth = 0 ): ?string {
        if ( $depth > 4 || empty( $data ) ) {
            return null;
        }

        if ( is_object( $data ) ) {
            if ( method_exists( $data, 'get_posted_data' ) ) {
                return self::scan_payload_for_email( $data->get_posted_data(), $depth + 1 );
            }
            if ( method_exists( $data, 'get_data' ) ) {
                return self::scan_payload_for_email( $data->get_data(), $depth + 1 );
            }
            if ( method_exists( $data, 'to_array' ) ) {
                return self::scan_payload_for_email( $data->to_array(), $depth + 1 );
            }
            $data = get_object_vars( $data );
        }

        if ( ! is_array( $data ) ) {
            return null;
        }

        // Pass 1: Prioritize keys that contain 'email' or 'mail' (e.g. 'your-email', 'email-1', 'input_email').
        foreach ( $data as $key => $val ) {
            if ( is_string( $key ) && preg_match( '/(email|mail)/i', $key ) ) {
                if ( is_string( $val ) ) {
                    $clean = trim( $val );
                    if ( is_email( $clean ) ) {
                        return $clean;
                    }
                }
            }
            if ( is_array( $val ) || is_object( $val ) ) {
                $sub = self::scan_payload_for_email( $val, $depth + 1 );
                if ( null !== $sub ) {
                    return $sub;
                }
            }
        }

        // Pass 2: Check any scalar value that is formatted as an email.
        foreach ( $data as $val ) {
            if ( is_string( $val ) && strlen( $val ) >= 6 && strlen( $val ) <= 120 ) {
                $clean = trim( $val );
                if ( strpos( $clean, '@' ) !== false && is_email( $clean ) ) {
                    return $clean;
                }
            }
        }

        return null;
    }

    /**
     * Determines whether the current execution context corresponds to Contact Form 7.
     *
     * @param array<int, mixed> $hook_args Hook arguments.
     * @return bool
     */
    private static function is_cf7_active_context( array $hook_args ): bool {
        foreach ( $hook_args as $arg ) {
            if ( is_object( $arg ) && false !== strpos( strtolower( get_class( $arg ) ), 'wpcf7' ) ) {
                return true;
            }
        }

        if ( function_exists( 'doing_action' ) ) {
            if ( doing_action( 'wpcf7_submit' ) || doing_action( 'wpcf7_mail_sent' ) || doing_action( 'wpcf7_before_send_mail' ) ) {
                return true;
            }
        }

        return false;
    }
}
