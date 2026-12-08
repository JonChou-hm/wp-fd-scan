<?php
/**
 * Universal static plugin scanner: analyzes arbitrary WordPress plugins
 * using PHP tokenization to discover action/filter hooks, Ajax endpoints,
 * user identity parameters, and lifecycle stages without executing external code.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Integrations\Universal;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Requirements;

/**
 * Static token-level scanner over any WordPress plugin directory.
 */
final class Gr_Plugin_Scanner {

    /** Maximum PHP files inspected per plugin to guarantee bounded latency. */
    public const MAX_FILES = 250;

    /** Maximum bytes read per PHP file (1MB). */
    public const MAX_FILE_SIZE = 1048576;

    /** Directories skipped during traversal. */
    private const IGNORED_DIRS = array(
        'vendor',
        'node_modules',
        'tests',
        'test',
        '.git',
        '.svn',
        'dist',
        'build',
    );

    /**
     * Lists all installed plugins in the current WordPress site.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function list_installed_plugins(): array {
        if ( ! function_exists( 'get_plugins' ) ) {
            if ( defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
        }

        $all_plugins = function_exists( 'get_plugins' ) ? get_plugins() : array();
        $active_list = (array) get_option( 'active_plugins', array() );

        $out = array();
        foreach ( $all_plugins as $file => $data ) {
            $slug = dirname( $file );
            if ( '.' === $slug ) {
                $slug = basename( $file, '.php' );
            }

            $out[] = array(
                'slug'       => $slug,
                'file'       => $file,
                'name'       => is_string( $data['Name'] ?? null ) ? $data['Name'] : $slug,
                'version'    => is_string( $data['Version'] ?? null ) ? $data['Version'] : '',
                'author'     => is_string( $data['Author'] ?? null ) ? $data['Author'] : '',
                'is_active'  => in_array( $file, $active_list, true ),
                'plugin_dir' => defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/' . $slug : '',
            );
        }

        return $out;
    }

    /**
     * Scans a target plugin directory and returns all discovered hooks and event flows.
     *
     * @param string $plugin_slug Target plugin directory name under WP_PLUGIN_DIR.
     * @return array<string, mixed>
     */
    public static function scan( string $plugin_slug ): array {
        if ( ! Gr_Requirements::has_tokenizer() ) {
            return array(
                'ok'            => false,
                'error'         => __( 'The PHP tokenizer extension is not available on this server, so plugin source cannot be scanned.', 'greenpng' ),
                'plugin_slug'   => $plugin_slug,
                'scanned_files' => 0,
                'events_found'  => 0,
                'events'        => array(),
                'event_flow'    => array(),
            );
        }

        $dir = self::resolve_plugin_dir( $plugin_slug );
        if ( '' === $dir || ! is_dir( $dir ) ) {
            return array(
                'ok'            => false,
                'error'         => 'Invalid or inaccessible plugin directory.',
                'plugin_slug'   => $plugin_slug,
                'scanned_files' => 0,
                'events_found'  => 0,
                'events'        => array(),
                'event_flow'    => array(),
            );
        }

        $php_files = self::collect_php_files( $dir );
        /**
         * Hook name to the first seen event. array_values() below is what turns the map into a list.
         *
         * @var array<string, array<string, mixed>> $events
         */
        $events = array();

        foreach ( $php_files as $file_path ) {
            $relative = ltrim( str_replace( $dir, '', $file_path ), '/\\' );
            self::scan_file_tokens( $file_path, $relative, $events );
        }

        // Deduplicate and organize events by lifecycle stage.
        $flow = self::build_lifecycle_flow( $events );

        // Calculate high-value business signals vs low-value technical noise.
        $signals = array();
        foreach ( $events as $ev ) {
            if ( self::is_business_signal( $ev ) ) {
                $signals[] = $ev;
            }
        }
        $noise_count         = count( $events ) - count( $signals );
        $noise_reduction_pct = count( $events ) > 0 ? round( ( $noise_count / count( $events ) ) * 100, 1 ) : 0.0;

        // Automatically cluster into business scenarios and assemble conversion funnel.
        $scenario_data = self::cluster_scenarios( $events, basename( $dir ) );

        // If no direct do_action hooks found, run consumer extension pattern detector.
        $consumer_meta = array(
            'is_consumer'       => false,
            'upstream_platform' => '',
            'upstream_hooks'    => array(),
            'shortcodes'        => array(),
        );
        if ( empty( $events ) ) {
            $consumer_meta = self::detect_consumer_patterns( $php_files, $dir );
            if ( $consumer_meta['is_consumer'] ) {
                $scenario_data = self::enrich_consumer_scenarios( $scenario_data, $consumer_meta, basename( $dir ) );
            }
        }

        return array(
            'ok'                  => true,
            'plugin_slug'         => basename( $dir ),
            'plugin_dir'          => $dir,
            'scanned_files'       => count( $php_files ),
            'events_found'        => count( $events ),
            'signals_found'       => count( $signals ),
            'noise_filtered'      => $noise_count,
            'noise_reduction_pct' => $noise_reduction_pct,
            'events'              => array_values( $events ),
            'signals'             => $signals,
            'event_flow'          => $flow,
            'scenarios'           => $scenario_data['scenarios'],
            'primary_funnel'      => $scenario_data['primary_funnel'],
            'funnel_diagram'      => $scenario_data['funnel_diagram'],
            'lifecycle_diagram'   => $scenario_data['lifecycle_diagram'],
            'recommended_funnel'  => $scenario_data['recommended_funnel'],
            'consumer_meta'       => $consumer_meta,
        );
    }

    /**
     * Resolves the safe absolute directory of a plugin.
     *
     * @param string $slug Plugin directory name.
     * @return string Validated absolute path or empty string.
     */
    private static function resolve_plugin_dir( string $slug ): string {
        $slug = trim( str_replace( array( '..', "\0" ), '', $slug ) );
        // Only one directory below the plugins root is ever read; '.' or a
        // path would open unrelated code to the scan.
        if ( '' === $slug || '.' === $slug || false !== strpbrk( $slug, '/\\' ) || ! defined( 'WP_PLUGIN_DIR' ) ) {
            return '';
        }

        $path = realpath( WP_PLUGIN_DIR . '/' . $slug );

        return false !== $path && is_dir( $path ) ? $path : '';
    }

    /**
     * Recursively collects PHP files up to MAX_FILES, skipping ignored folders.
     *
     * @param string $root Root directory.
     * @return string[]
     */
    private static function collect_php_files( string $root ): array {
        $collected       = array();
        $collected_count = 0;
        $queue           = array( $root );

        while ( ! empty( $queue ) && $collected_count < self::MAX_FILES ) {
            $current = array_shift( $queue );
            if ( ! is_dir( $current ) ) {
                continue;
            }
            $entries = scandir( $current );
            if ( ! is_array( $entries ) ) {
                continue;
            }

            foreach ( $entries as $entry ) {
                if ( '.' === $entry || '..' === $entry ) {
                    continue;
                }

                $full = $current . DIRECTORY_SEPARATOR . $entry;
                if ( is_dir( $full ) ) {
                    if ( in_array( strtolower( $entry ), self::IGNORED_DIRS, true ) ) {
                        continue;
                    }
                    $queue[] = $full;
                } elseif ( is_file( $full ) && 'php' === strtolower( pathinfo( $entry, PATHINFO_EXTENSION ) ) ) {
                    if ( filesize( $full ) <= self::MAX_FILE_SIZE ) {
                        $collected[] = $full;
                        ++$collected_count;
                        if ( $collected_count >= self::MAX_FILES ) {
                            break 2;
                        }
                    }
                }
            }
        }

        return $collected;
    }

    /**
     * Tokenizes a single PHP file and parses do_action, apply_filters, and wp_ajax hooks.
     *
     * @param string                              $file_path Full path to PHP file.
     * @param string                              $relative  Relative path within plugin.
     * @param array<string, array<string, mixed>> $events Accumlator by reference.
     * @return void
     */
    private static function scan_file_tokens( string $file_path, string $relative, array &$events ): void {
        if ( ! is_readable( $file_path ) ) {
            return;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local read of a file under the target plugin's own directory; wp_remote_get is for remote URLs and the sniff misfires on filesystem access.
        $content = file_get_contents( $file_path );
        if ( false === $content || '' === $content ) {
            return;
        }

        $tokens           = token_get_all( $content );
        $count            = count( $tokens );
        $last_doc         = '';
        $current_class    = '';
        $current_function = '';

        for ( $i = 0; $i < $count; $i++ ) {
            $token = $tokens[ $i ];

            if ( is_array( $token ) ) {
                // Keep track of docblock comments.
                if ( T_DOC_COMMENT === $token[0] ) {
                    $last_doc = (string) $token[1];
                    continue;
                }

                // Track enclosing class context.
                if ( T_CLASS === $token[0] ) {
                    for ( $j = $i + 1; $j < $count; $j++ ) {
                        if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) {
                            $current_class = (string) $tokens[ $j ][1];
                            break;
                        } elseif ( ! is_array( $tokens[ $j ] ) && ( '{' === $tokens[ $j ] || ';' === $tokens[ $j ] ) ) {
                            break;
                        }
                    }
                } elseif ( T_FUNCTION === $token[0] ) {
                    // Track enclosing function/method context.
                    for ( $j = $i + 1; $j < $count; $j++ ) {
                        if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) {
                            $current_function = (string) $tokens[ $j ][1];
                            break;
                        } elseif ( ! is_array( $tokens[ $j ] ) && ( '{' === $tokens[ $j ] || ';' === $tokens[ $j ] || '(' === $tokens[ $j ] ) ) {
                            break;
                        }
                    }
                }
            }

            // Look for function calls: do_action, doaction, do_action_ref_array, apply_filters, applyfilters, add_action.
            if ( is_array( $token ) && T_STRING === $token[0] ) {
                $name = strtolower( (string) $token[1] );
                $line = (int) $token[2];

                if ( in_array( $name, array( 'do_action', 'doaction', 'do_action_ref_array', 'apply_filters', 'applyfilters' ), true ) ) {
                    $parsed = self::parse_call_args( $tokens, $i + 1 );
                    if ( null !== $parsed && '' !== $parsed['hook'] ) {
                        $hook = $parsed['hook'];
                        if ( ! isset( $events[ $hook ] ) ) {
                            $stage     = self::categorize_stage( $hook );
                            $suggested = self::suggest_marketing_event( $hook, $stage );
                            $actor     = Gr_Actor_Extractor::predict_actor_param( $parsed['args'], $last_doc );
                            $behavior  = self::infer_human_behavior(
                                array(
                                    'hook'            => $hook,
                                    'file'            => $relative,
                                    'line'            => $line,
                                    'class'           => $current_class,
                                    'function'        => $current_function,
                                    'doc'             => $last_doc,
                                    'args'            => $parsed['args'],
                                    'stage'           => $stage,
                                    'suggested_event' => $suggested,
                                )
                            );

                            $events[ $hook ] = array(
                                'hook'            => $hook,
                                'type'            => ( 'apply_filters' === $name || 'applyfilters' === $name ) ? 'filter' : 'action',
                                'file'            => $relative,
                                'line'            => $line,
                                'class'           => $current_class,
                                'function'        => $current_function,
                                'doc'             => self::clean_docblock( $last_doc ),
                                'args'            => $parsed['args'],
                                'actor_hint'      => $actor,
                                'stage'           => $stage,
                                'suggested_event' => $suggested,
                                'payload_schema'  => self::predict_payload_schema( $parsed['args'], $hook, $suggested ),
                                'behavior'        => $behavior,
                            );
                        }
                    }
                    $last_doc = '';
                } elseif ( 'add_action' === $name ) {
                    // Check for wp_ajax_ hooks.
                    $parsed = self::parse_call_args( $tokens, $i + 1 );
                    if ( null !== $parsed && '' !== $parsed['hook'] ) {
                        $hook = $parsed['hook'];
                        if ( strpos( $hook, 'wp_ajax_' ) === 0 || strpos( $hook, 'wp_ajax_nopriv_' ) === 0 ) {
                            if ( ! isset( $events[ $hook ] ) ) {
                                $clean_action = str_replace( array( 'wp_ajax_nopriv_', 'wp_ajax_' ), '', $hook );
                                $stage        = self::categorize_stage( $clean_action );
                                $suggested    = self::suggest_marketing_event( $clean_action, $stage );
                                $behavior     = self::infer_human_behavior(
                                    array(
                                        'hook'            => $hook,
                                        'file'            => $relative,
                                        'line'            => $line,
                                        'class'           => $current_class,
                                        'function'        => $current_function,
                                        'doc'             => $last_doc,
                                        'args'            => array(),
                                        'stage'           => $stage,
                                        'suggested_event' => $suggested,
                                    )
                                );

                                $events[ $hook ] = array(
                                    'hook'            => $hook,
                                    'type'            => 'ajax',
                                    'file'            => $relative,
                                    'line'            => $line,
                                    'class'           => $current_class,
                                    'function'        => $current_function,
                                    'doc'             => self::clean_docblock( $last_doc ),
                                    'args'            => array(),
                                    'actor_hint'      => 'Request Actor (POST/Session/Logged In)',
                                    'stage'           => $stage,
                                    'suggested_event' => $suggested,
                                    'payload_schema'  => self::predict_payload_schema( array(), $hook, $suggested ),
                                    'behavior'        => $behavior,
                                );
                            }
                        }
                    }
                    $last_doc = '';
                }
            } elseif ( ! is_array( $token ) && ';' === $token ) {
                $last_doc = '';
            }
        }
    }

    /**
     * Parses the parentheses following a function call to extract hook name and variable arguments.
     *
     * @param array<int, mixed> $tokens Token stream.
     * @param int               $start  Index following the function name.
     * @return array{hook: string, args: string[]}|null
     */
    private static function parse_call_args( array $tokens, int $start ): ?array {
        $count = count( $tokens );
        $idx   = $start;

        // Advance to opening parenthesis.
        while ( $idx < $count && is_array( $tokens[ $idx ] ) && T_WHITESPACE === $tokens[ $idx ][0] ) {
            ++$idx;
        }
        if ( $idx >= $count || '(' !== $tokens[ $idx ] ) {
            return null;
        }

        ++$idx; // Move past '('.
        $raw_first_arg = '';
        $args          = array();
        $depth         = 1;
        $current_arg   = '';

        // Depth hits zero only in the branch that breaks, so the loop
        // condition does not also test it.
        while ( $idx < $count ) {
            $tok = $tokens[ $idx ];

            if ( '(' === $tok ) {
                ++$depth;
                $current_arg .= '(';
            } elseif ( ')' === $tok ) {
                --$depth;
                if ( 0 === $depth ) {
                    if ( '' !== trim( $current_arg ) ) {
                        if ( '' === $raw_first_arg ) {
                            $raw_first_arg = trim( $current_arg );
                        } else {
                            $args[] = trim( $current_arg );
                        }
                    }
                    break;
                }
                $current_arg .= ')';
            } elseif ( ',' === $tok && 1 === $depth ) {
                if ( '' === $raw_first_arg ) {
                    $raw_first_arg = trim( $current_arg );
                } else {
                    $args[] = trim( $current_arg );
                }
                $current_arg = '';
            } else {
                $text         = is_array( $tok ) ? $tok[1] : $tok;
                $current_arg .= $text;
            }
            ++$idx;
        }

        if ( '' === $raw_first_arg && '' !== trim( $current_arg ) ) {
            $raw_first_arg = trim( $current_arg );
        }

        $raw_first_arg = trim( $raw_first_arg );
        $clean_hook    = trim( $raw_first_arg, '\'" ' );

        if ( preg_match( '/^[A-Za-z0-9_\/\.\-]{2,120}$/', $clean_hook ) === 1 ) {
            $hook_name = $clean_hook;
        } elseif ( preg_match( '/^[\'"]([A-Za-z0-9_\/\.\-]{3,100}[\_\-\/])[\'"]\s*\./', $raw_first_arg, $m_prefix ) ) {
            $hook_name = $m_prefix[1] . '*';
        } elseif ( preg_match( '/^"([A-Za-z0-9_\/\.\-]{3,100}[\_\-\/])\{/', $raw_first_arg, $m_interp ) ) {
            $hook_name = $m_interp[1] . '*';
        } else {
            return null;
        }

        return array(
            'hook' => $hook_name,
            'args' => $args,
        );
    }

    /**
     * Categorizes a hook name into a lifecycle stage: init, interaction, process, conversion.
     *
     * @param string $hook Hook name.
     * @return string
     */
    private static function categorize_stage( string $hook ): string {
        $h = strtolower( $hook );

        if ( preg_match( '/(complete|success|paid|thank|finish|order_placed|order_processed|booked|enrolled|created|subscribed|confirmed|approved|sent|inserted|saved|done)/', $h ) ) {
            return 'conversion';
        }
        if ( preg_match( '/(submit|process|send|save|validate|verify|post|checkout|pay|payment)/', $h ) ) {
            return 'process';
        }
        if ( preg_match( '/(select|step|click|change|add_to|item|filter|slot|wishlist)/', $h ) ) {
            return 'interaction';
        }
        if ( preg_match( '/(init|start|open|before|render|load|view|form)/', $h ) ) {
            return 'init';
        }

        return 'step';
    }

    /**
     * Suggests a standard marketing event (GA4/Meta/TikTok) based on hook semantics.
     *
     * @param string $hook  Hook name.
     * @param string $stage Lifecycle stage.
     * @return string
     */
    private static function suggest_marketing_event( string $hook, string $stage ): string {
        $h = strtolower( $hook );

        // 1. Financial / Revenue / Donation / Fulfillment
        if ( preg_match( '/(thankyou|thank_you|thank-you|order_received|receipt)/', $h ) ) {
            return 'Purchase';
        }
        if ( preg_match( '/(donate|charity|donation)/', $h ) ) {
            return 'Donate';
        }
        if ( preg_match( '/(pay|order|purchase|bought|buy|charge|invoice)/', $h ) ) {
            return 'Purchase';
        }

        // 2. Subscription / Newsletter
        if ( preg_match( '/(subscribe|newsletter|subscriber|optin)/', $h ) ) {
            return 'Subscribe';
        }

        // 3. Ecommerce Journey
        if ( preg_match( '/(wishlist|favorite|favourite)/', $h ) ) {
            return 'AddToWishlist';
        }
        if ( preg_match( '/(cart|basket)/', $h ) ) {
            return 'AddToCart';
        }
        if ( preg_match( '/(checkout|apply_coupon)/', $h ) ) {
            return 'InitiateCheckout';
        }

        // 4. Booking & Appointments
        if ( preg_match( '/(book|appoint|schedule|slot|reserve)/', $h ) ) {
            return 'Schedule';
        }

        // 5. Account & Membership & Education
        if ( preg_match( '/(register|signup|new_user|registration|enrolled|enrollment)/', $h ) ) {
            return 'CompleteRegistration';
        }

        // 6. Download & Application
        if ( preg_match( '/(download|file_download)/', $h ) ) {
            return 'Download';
        }
        if ( preg_match( '/(job_submit|submit_job|application|resume|candidate)/', $h ) ) {
            return 'SubmitApplication';
        }

        // 7. General Lead & Feedback
        if ( preg_match( '/(lead|contact|mail|inquiry|inquire|quote|message|feedback|review|submission|save_sub|form_submit)/', $h ) ) {
            return 'Lead';
        }

        // Stage fallbacks.
        if ( 'conversion' === $stage ) {
            return 'Lead';
        }
        if ( 'init' === $stage ) {
            return 'ViewContent';
        }

        return 'CustomEvent';
    }

    /**
     * Statically predicts expected payload fields from hook arguments and semantics.
     *
     * @param string[] $args            Argument variable names.
     * @param string   $hook            Hook name.
     * @param string   $suggested_event Standardized event name.
     * @return array<string, string> Field name => predicted data type.
     */
    public static function predict_payload_schema( array $args, string $hook, string $suggested_event ): array {
        $schema     = array();
        $hook_lower = strtolower( $hook );

        // 1. Ecommerce / monetization
        if ( in_array( $suggested_event, array( 'Purchase', 'InitiateCheckout', 'AddToCart' ), true ) || preg_match( '/(order|checkout|payment|charge|transaction)/', $hook_lower ) ) {
            $schema['value']          = 'float (total amount)';
            $schema['currency']       = 'string (3-letter ISO)';
            $schema['transaction_id'] = 'string (order/payment ID)';
            $schema['email']          = 'string (customer email)';
            $schema['items']          = 'array<item> (line items)';
            return $schema;
        }

        // 2. Lead / form submission
        if ( in_array( $suggested_event, array( 'Lead', 'CompleteRegistration', 'Subscribe' ), true ) || preg_match( '/(form|submit|lead|contact|entry)/', $hook_lower ) ) {
            $schema['email']     = 'string (submitter email)';
            $schema['full_name'] = 'string (contact name)';
            $schema['phone']     = 'string (phone number)';
            $schema['fields']    = 'array<key, val> (form inputs)';
            return $schema;
        }

        // 3. Scheduling / booking
        if ( 'Schedule' === $suggested_event || preg_match( '/(booking|appointment|schedule|slot)/', $hook_lower ) ) {
            $schema['email']      = 'string (client email)';
            $schema['booking_id'] = 'string|int (booking/order ID)';
            $schema['value']      = 'float (service price/deposit)';
            return $schema;
        }

        // 4. Default interaction / engagement
        $schema['actor_id'] = 'string (visitor/user identifier)';
        $schema['path']     = 'string (URL path)';
        return $schema;
    }

    /**
     * Intelligently infers human behavior, form context, and page context
     * from AST tokens, class name, enclosing function, arguments, and docblocks.
     *
     * Connects abstract developer hooks with real-world user actions, form types,
     * and page locations, empowering website owners to immediately understand what
     * a hook monitors and make an informed decision on whether to activate it.
     *
     * @param array<string, mixed> $context Contextual code attributes.
     * @return array<string, mixed>
     */
    public static function infer_human_behavior( array $context ): array {
        $hook     = strtolower( (string) ( $context['hook'] ?? '' ) );
        $class    = strtolower( (string) ( $context['class'] ?? '' ) );
        $function = strtolower( (string) ( $context['function'] ?? '' ) );
        $file     = strtolower( (string) ( $context['file'] ?? '' ) );
        $doc      = strtolower( (string) ( $context['doc'] ?? '' ) );
        $stage    = (string) ( $context['stage'] ?? 'step' );
        $event    = (string) ( $context['suggested_event'] ?? 'CustomEvent' );

        // Aggregate semantic corpus.
        $corpus = "{$hook} {$class} {$function} {$file} {$doc}";

        // 1. Determine Form Association & Form Type
        $is_form    = false;
        $form_type  = __( 'Non-form interaction', 'greenpng' );
        $form_phase = __( 'N/A', 'greenpng' );

        if ( 'Lead' === $event || preg_match( '/(form|submit|field|input|entry|entries|post_data|fields|form_data|contact|inquiry|lead|message|wpcf7|wpforms|ninja|fluent|gravity)/', $corpus ) ) {
            $is_form = true;
        }

        if ( preg_match( '/(book|appoint|salon|schedule|slot|reserve)/', $corpus ) ) {
            $form_type = __( 'Booking form', 'greenpng' );
        } elseif ( preg_match( '/(pay|order|checkout|cart|stripe|paypal|receipt|commerce|invoice|bought)/', $corpus ) ) {
            $form_type = __( 'Checkout and payment form', 'greenpng' );
        } elseif ( preg_match( '/(donate|charit|donation|fundrais)/', $corpus ) ) {
            $form_type = __( 'Donation form', 'greenpng' );
        } elseif ( preg_match( '/(subscribe|newsletter|mailchimp|mailpoet|optin)/', $corpus ) ) {
            $form_type = __( 'Newsletter subscription form', 'greenpng' );
        } elseif ( preg_match( '/(register|signup|new_user|membership|member|account_validation)/', $corpus ) ) {
            $form_type = __( 'Registration and membership form', 'greenpng' );
        } elseif ( preg_match( '/(review|rating|comment|feedback|testimonial)/', $corpus ) ) {
            $form_type = __( 'Review and feedback form', 'greenpng' );
        } elseif ( preg_match( '/(job|career|applicant|application|resume)/', $corpus ) ) {
            $form_type = __( 'Application form', 'greenpng' );
        } elseif ( $is_form || 'Lead' === $event ) {
            $form_type = __( 'General lead and contact form', 'greenpng' );
        }

        if ( $is_form || 'conversion' === $stage || 'process' === $stage ) {
            if ( 'conversion' === $stage || preg_match( '/(complete|success|paid|thank|finish|done|saved|sent)/', $corpus ) ) {
                $form_phase = __( 'Submission completed', 'greenpng' );
            } elseif ( 'process' === $stage || preg_match( '/(process|validate|verify|handle|save|check)/', $corpus ) ) {
                $form_phase = __( 'Processing and validation', 'greenpng' );
            } else {
                $form_phase = __( 'Form display and rendering', 'greenpng' );
            }
        }

        // 2. Determine Page Context & Visitor Stage
        $page_type    = __( 'General page', 'greenpng' );
        $trigger_mode = __( 'Native WordPress hook interception', 'greenpng' );

        if ( preg_match( '/(thank|success|receipt|confirmation|order_received|complete)/', $corpus ) ) {
            $page_type = __( 'Thank-you / confirmation page', 'greenpng' );
        } elseif ( preg_match( '/(checkout|pay|cart|basket)/', $corpus ) ) {
            $page_type = __( 'Checkout / cart page', 'greenpng' );
        } elseif ( preg_match( '/(single|product|detail|service_view|course|download)/', $corpus ) ) {
            $page_type = __( 'Single detail page', 'greenpng' );
        } elseif ( preg_match( '/(account|profile|member|login|register)/', $corpus ) ) {
            $page_type = __( 'My account / registration', 'greenpng' );
        } elseif ( preg_match( '/(modal|popup|dialog|overlay|layer)/', $corpus ) ) {
            $page_type = __( 'Popup / modal overlay', 'greenpng' );
        }

        if ( preg_match( '/(ajax|api|rest|json|endpoint|xhr|fetch)/', $corpus ) ) {
            $trigger_mode = __( 'Front-end Ajax / REST request', 'greenpng' );
        } elseif ( 'init' === $stage || preg_match( '/(render|display|output|print|before|head|footer|template)/', $corpus ) ) {
            $trigger_mode = __( 'Page load / render', 'greenpng' );
        } elseif ( preg_match( '/(submit|save|process|post|action)/', $corpus ) ) {
            $trigger_mode = __( 'Customer action submit', 'greenpng' );
        }

        // 3. User Action Description (Natural Language for Store Owner)
        $action_desc = __( 'A visitor performed a business action on the page', 'greenpng' );
        switch ( $event ) {
            case 'Purchase':
                $action_desc = __( 'A customer completed an online payment; the charge was confirmed and an order was created', 'greenpng' );
                break;
            case 'Donate':
                $action_desc = __( 'A visitor entered a support amount and completed the online donation', 'greenpng' );
                break;
            case 'Schedule':
                $action_desc = __( 'A customer picked a service and time slot and submitted the booking form', 'greenpng' );
                break;
            case 'CompleteRegistration':
                $action_desc = __( 'A visitor filled in the registration form and created a member account', 'greenpng' );
                break;
            case 'Subscribe':
                $action_desc = __( 'A visitor entered an email in the subscription widget and joined the mailing list', 'greenpng' );
                break;
            case 'Lead':
                $action_desc = __( 'A prospect filled in contact details (name, email, request) and submitted the form', 'greenpng' );
                break;
            case 'AddToCart':
                $action_desc = __( 'A visitor picked an option on the detail page and added the item to the cart', 'greenpng' );
                break;
            case 'InitiateCheckout':
                $action_desc = __( 'A visitor started the checkout flow and began entering payment and delivery details', 'greenpng' );
                break;
            case 'AddToWishlist':
                $action_desc = __( 'A visitor clicked the wishlist button and saved the item for later', 'greenpng' );
                break;
            case 'Download':
                $action_desc = __( 'A user requested a download and received access to the digital asset', 'greenpng' );
                break;
            case 'SubmitApplication':
                $action_desc = __( 'An applicant filled in the application form and submitted it', 'greenpng' );
                break;
            case 'ViewContent':
                $action_desc = __( 'A visitor opened and viewed a core business page or component', 'greenpng' );
                break;
            default:
                if ( 'conversion' === $stage ) {
                    $action_desc = __( 'A visitor completed the final stage of a key business interaction', 'greenpng' );
                } elseif ( 'process' === $stage ) {
                    $action_desc = __( 'A visitor submitted data for processing', 'greenpng' );
                } elseif ( 'init' === $stage ) {
                    $action_desc = __( 'A visitor reached the page and the business component was displayed', 'greenpng' );
                }
                break;
        }

        // 4. Business State Transition
        $from_state = __( 'Initial browsing', 'greenpng' );
        $to_state   = __( 'Component displayed', 'greenpng' );
        $transition = __( 'Inbound traffic → page displayed', 'greenpng' );

        switch ( $stage ) {
            case 'init':
                $from_state = __( 'Off-site / inbound', 'greenpng' );
                $to_state   = __( 'Component shown and content exposed', 'greenpng' );
                $transition = __( 'Visitor lands → first render of the core component', 'greenpng' );
                break;
            case 'interaction':
                $from_state = __( 'Passive browsing', 'greenpng' );
                $to_state   = __( 'Active interaction / intent shown', 'greenpng' );
                $transition = __( 'Browsing → purchase or interaction intent', 'greenpng' );
                if ( 'AddToCart' === $event ) {
                    $transition = __( 'Product browsing → added to cart', 'greenpng' );
                } elseif ( 'AddToWishlist' === $event ) {
                    $transition = __( 'Product browsing → added to wishlist', 'greenpng' );
                }
                break;
            case 'process':
                $from_state = __( 'Intent formed', 'greenpng' );
                $to_state   = __( 'Data submitted, server-side validation', 'greenpng' );
                $transition = __( 'Form filled → submission and checkout started', 'greenpng' );
                if ( 'InitiateCheckout' === $event ) {
                    $transition = __( 'Cart → checkout started', 'greenpng' );
                }
                break;
            case 'conversion':
                $from_state = __( 'Submission in flight', 'greenpng' );
                $to_state   = __( 'Business outcome reached', 'greenpng' );
                $transition = __( 'Flow → goal completed', 'greenpng' );
                if ( 'Purchase' === $event ) {
                    $transition = __( 'Order pending payment → payment captured, order confirmed', 'greenpng' );
                } elseif ( 'Lead' === $event ) {
                    $transition = __( 'Form filled → lead stored and sales notified', 'greenpng' );
                } elseif ( 'Schedule' === $event ) {
                    $transition = __( 'Time slot picked → booking locked in', 'greenpng' );
                } elseif ( 'CompleteRegistration' === $event ) {
                    $transition = __( 'Visitor registered → member account activated', 'greenpng' );
                } elseif ( 'Subscribe' === $event ) {
                    $transition = __( 'Subscription → email added to the mailing list', 'greenpng' );
                } elseif ( 'Donate' === $event ) {
                    $transition = __( 'Donation intent → donation completed and recorded', 'greenpng' );
                }
                break;
        }

        // 5. Decision Guidance for Business Owner
        $priority       = 'RECOMMENDED';
        $guide          = '';
        $should_monitor = true;

        if ( in_array( $event, array( 'Purchase', 'Donate', 'Schedule', 'Lead', 'CompleteRegistration', 'Subscribe' ), true ) && 'conversion' === $stage ) {
            $priority = 'CRITICAL_CONVERSION';
            /* translators: %s: the suggested event name, e.g. Purchase. */
            $guide          = sprintf( __( 'Core conversion outcome — strongly recommended. This node is where a real visitor completes the business goal (%s). Once enabled, the system extracts the amount and hashed email from the payload and reports to Meta CAPI, TikTok Events API, and GA4 MP in real time, feeding ad-platform ROI optimization.', 'greenpng' ), $event );
            $should_monitor = true;
        } elseif ( in_array( $event, array( 'InitiateCheckout', 'AddToCart' ), true ) || 'process' === $stage ) {
            $priority       = 'HIGH_VALUE_FUNNEL';
            $guide          = __( 'High-intent funnel step — recommended. This node records strong purchase or sign-up intent (add to cart, checkout started, form validation passed). Enable it for funnel drop-off analysis and precise retargeting audiences.', 'greenpng' );
            $should_monitor = true;
        } elseif ( 'init' === $stage || 'ViewContent' === $event ) {
            $priority       = 'TOP_OF_FUNNEL';
            $guide          = __( 'Top-of-funnel view — optional. This node records a component or page load. Select it if you want the full funnel from page view to final form completion; keep it off if you only care about closed deals.', 'greenpng' );
            $should_monitor = false;
        } else {
            $priority       = 'OPTIONAL';
            $guide          = __( 'Supporting process event — as needed. This node is an internal helper or intermediate step; enable it only for deep drop-off diagnostics or multi-step micro-conversion funnels.', 'greenpng' );
            $should_monitor = false;
        }

        return array(
            'user_action'       => $action_desc,
            'behavior_category' => $is_form ? __( 'Form submission and interaction', 'greenpng' ) : ( 'conversion' === $stage ? __( 'Business conversion', 'greenpng' ) : __( 'Page browsing and micro-interaction', 'greenpng' ) ),
            'form_context'      => array(
                'is_form_related' => $is_form,
                'form_type'       => $form_type,
                'form_phase'      => $form_phase,
            ),
            'state_transition'  => array(
                'from_state'         => $from_state,
                'to_state'           => $to_state,
                'transition_summary' => $transition,
            ),
            'page_context'      => array(
                'page_type'    => $page_type,
                'trigger_mode' => $trigger_mode,
            ),
            'decision_guide'    => array(
                'priority'       => $priority,
                'recommendation' => $guide,
                'is_recommended' => $should_monitor,
            ),
        );
    }

    /**
     * Cleans up raw docblock comments into a concise single-line description.
     *
     * @param string $raw Raw docblock text.
     * @return string
     */
    private static function clean_docblock( string $raw ): string {
        if ( '' === $raw ) {
            return '';
        }

        $lines = explode( "\n", $raw );
        $clean = array();
        foreach ( $lines as $line ) {
            $l = trim( ltrim( trim( $line ), '/*@' ) );
            if ( '' !== $l && 0 !== strpos( $l, 'param' ) && 0 !== strpos( $l, 'return' ) && 0 !== strpos( $l, 'package' ) ) {
                $clean[] = $l;
                if ( count( $clean ) >= 2 ) {
                    break;
                }
            }
        }

        return implode( ' ', $clean );
    }

    /**
     * Arranges discovered events into a proposed chronological lifecycle flow.
     *
     * @param array<string, array<string, mixed>> $events Discovered events.
     * @return array<int, array<string, mixed>>
     */
    private static function build_lifecycle_flow( array $events ): array {
        $stage_order = array(
            'init'        => 1,
            'interaction' => 2,
            'step'        => 3,
            'process'     => 4,
            'conversion'  => 5,
        );

        $list = array_values( $events );
        usort(
            $list,
            static function ( array $a, array $b ) use ( $stage_order ): int {
                $sa = $stage_order[ $a['stage'] ?? 'step' ] ?? 3;
                $sb = $stage_order[ $b['stage'] ?? 'step' ] ?? 3;
                if ( $sa !== $sb ) {
                    return $sa <=> $sb;
                }
                return (int) ( $a['line'] ?? 0 ) <=> (int) ( $b['line'] ?? 0 );
            }
        );

        $flow     = array();
        $step_num = 1;
        foreach ( $list as $item ) {
            $flow[] = array(
                'step'            => $step_num++,
                'hook'            => $item['hook'],
                'stage'           => $item['stage'],
                'suggested_event' => $item['suggested_event'],
                'actor_hint'      => $item['actor_hint'],
                'payload_schema'  => $item['payload_schema'] ?? self::predict_payload_schema( $item['args'] ?? array(), $item['hook'], $item['suggested_event'] ),
                'behavior'        => $item['behavior'] ?? self::infer_human_behavior( $item ),
                'file_line'       => $item['file'] . ':' . $item['line'],
            );
        }

        return $flow;
    }

    /**
     * Identifies whether an event is low-value technical infrastructure noise.
     *
     * @param array<string, mixed> $ev Discovered event item.
     * @return bool
     */
    public static function is_noise_hook( array $ev ): bool {
        $h    = strtolower( (string) ( $ev['hook'] ?? '' ) );
        $type = (string) ( $ev['type'] ?? 'action' );
        $file = strtolower( (string) ( $ev['file'] ?? '' ) );

        // 1. Blacklist technical, architectural, network, permission and developer nouns.
        if ( preg_match( '/(?:upgrade|deactivat|activat|uninstall|delete|update_option|get_option|_options|_option|meta_cap|post_type|taxonomy|autoloader|styles?|scripts?|css|js|enqueue|migration|importer|export|debug|cron|notice|dashboard|toolbar|menu|metabox|column|screen|settings?|admin|capabilities|capability|can_view|can_edit|check_perm|query_args|pre_get|transient|cache|schema|list_table|table_items|table_columns|privacy|backwards|rate_limit|orderby|delimiter|decimal|format|sanitize|allowed_tags|fields_args|ssl_verify|api_verify|webhook_verify|log_control|log_selector|register_field|register_cap|register_view|register_action|register_block|register_mailer|register_services|register_endpoint)/i', $h ) ) {
            return true;
        }

        // 2. Blacklist admin file paths unless it's a known checkout/submission endpoint.
        if ( preg_match( '#(?:^|/)(?:admin|settings|importer|export|migrations?|upgrader?|cli|build|assets?)/#', $file ) ) {
            if ( ! preg_match( '/(?:checkout|payment|submission|webhook|cart)/', $h ) ) {
                return true;
            }
        }

        // 3. Low-value filters: filter modifying a pure scalar or label.
        if ( 'filter' === $type ) {
            if ( preg_match( '/(?:label|title|text|desc|placeholder|tooltip|class|id_attr|html|output_format|strings|fields_args|default_options|allowed_tags|columns|headers?|width|height|rate_limit|orderby|delimiter|decimal)/i', $h ) ) {
                if ( ! preg_match( '/(?:valid|verify|allow|block|check|eligible)/i', $h ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Determines whether an event is a genuine high-value customer business signal.
     *
     * @param array<string, mixed> $ev Discovered event item.
     * @return bool
     */
    public static function is_business_signal( array $ev ): bool {
        if ( self::is_noise_hook( $ev ) ) {
            return false;
        }

        $h = strtolower( (string) ( $ev['hook'] ?? '' ) );

        // Positive customer journey action verbs.
        if ( preg_match( '/(?:complete|success|paid|thank|finish|order|booked|enrolled|created|checkout|submit|process|send|mail|notify|cart|select|click|view|output|render|display|show|failed|error|spam|invalid|cancel|donate|download|lead|register|signup|subscribe|coupon|wishlist|save_sub|save_submission|submission_inserted|after_submission|form_submitted)/i', $h ) ) {
            return true;
        }

        return false;
    }

    /**
     * Scores a hook as a potential Step 1 (Init / ViewContent) milestone.
     *
     * @param array<string, mixed> $ev Discovered event item.
     * @return int
     */
    public static function score_milestone_init( array $ev ): int {
        $h    = strtolower( (string) ( $ev['hook'] ?? '' ) );
        $file = strtolower( (string) ( $ev['file'] ?? '' ) );
        $type = (string) ( $ev['type'] ?? 'action' );

        $score = 0;
        if ( preg_match( '/(render|display|output|frontend|before_form|form_response|single_product|show|view|template|shortcode|embed)/i', $h ) ) {
            $score += 50;
        } elseif ( ( $ev['stage'] ?? '' ) === 'init' ) {
            $score += 15;
        } else {
            return -1000;
        }

        if ( preg_match( '/(fragments|button|markup|label|title|header|footer|css|styles?|scripts?|preview|asset|meta_box|metabox|backend|dashboard|toolbar|screen|admin_bar)/i', $h ) ) {
            $score -= 80;
        }
        if ( preg_match( '#(?:^|/)(?:admin|settings|cli|build|assets)/#i', $file ) ) {
            $score -= 100;
        }
        if ( 'action' === $type ) {
            $score += 15;
        }
        return $score;
    }

    /**
     * Scores a hook as a potential Step 2 (Interaction / Intent) milestone.
     *
     * @param array<string, mixed> $ev Discovered event item.
     * @return int
     */
    public static function score_milestone_interaction( array $ev ): int {
        $h    = strtolower( (string) ( $ev['hook'] ?? '' ) );
        $file = strtolower( (string) ( $ev['file'] ?? '' ) );
        $type = (string) ( $ev['type'] ?? 'action' );

        $score = 0;
        if ( preg_match( '/(add_to_cart|wishlist|select|choose|interact|slot_selected|step|click|plan)/i', $h ) ) {
            $score += 50;
        } else {
            return -1000;
        }
        if ( preg_match( '/(thankyou|thank_you|thank-you|order_complete|payment_complete|submission_inserted|success)/i', $h ) ) {
            return -1000;
        }
        if ( preg_match( '/(fragments|markup|css|style|label|backend|meta_box|admin|screen|dashboard)/i', $h ) ) {
            $score -= 80;
        }
        if ( preg_match( '#(?:^|/)(?:admin|settings|cli)/#i', $file ) ) {
            $score -= 100;
        }
        if ( 'action' === $type ) {
            $score += 15;
        }
        return $score;
    }

    /**
     * Scores a hook as a potential Step 3 (Process / Submit) milestone.
     *
     * @param array<string, mixed> $ev Discovered event item.
     * @return int
     */
    public static function score_milestone_process( array $ev ): int {
        $h    = strtolower( (string) ( $ev['hook'] ?? '' ) );
        $file = strtolower( (string) ( $ev['file'] ?? '' ) );
        $args = (array) ( $ev['args'] ?? array() );
        $type = (string) ( $ev['type'] ?? 'action' );

        $score = 0;
        if ( preg_match( '/(submit|checkout_init|process_checkout|ajax_submit|before_processing|apply|process_form|validate|process_login)/i', $h ) ) {
            $score += 50;
        } else {
            return -1000;
        }
        if ( preg_match( '/(thankyou|thank_you|thank-you|order_complete|payment_complete)/i', $h ) ) {
            return -1000;
        }
        if ( preg_match( '/(fragments|markup|css|style|label|admin|backend|meta_box)/i', $h ) ) {
            $score -= 80;
        }
        if ( preg_match( '#(?:^|/)(?:controllers|actions|handlers|services|gateways)/#i', $file ) ) {
            $score += 30;
        }
        if ( 'action' === $type ) {
            $score += 15;
        }
        foreach ( $args as $arg ) {
            if ( preg_match( '/(form|order|data|entry|post)/i', $arg ) ) {
                $score += 10;
            }
        }
        return $score;
    }

    /**
     * Scores a hook as a potential Step 4 (Conversion / Fulfillment) milestone.
     *
     * @param array<string, mixed> $ev Discovered event item.
     * @return int
     */
    public static function score_milestone_conversion( array $ev ): int {
        $h    = strtolower( (string) ( $ev['hook'] ?? '' ) );
        $file = strtolower( (string) ( $ev['file'] ?? '' ) );
        $args = (array) ( $ev['args'] ?? array() );
        $type = (string) ( $ev['type'] ?? 'action' );

        $score = 0;
        if ( ! preg_match( '/(complete|success|paid|thank|finish|order|booked|enrolled|created|subscribed|confirmed|approved|sent|submission_inserted|save_sub|process_complete|mail_sent|receipt|donor|checkout|charge)/i', $h ) ) {
            return -1000;
        }

        if ( preg_match( '/(error|fail|invalid|spam|unsub|unsubscribe|license|password|lost_pass|reset_pass|recover|cancel|abandon|refund|unsuccessful|denied|deactivat)/i', $h ) ) {
            return -1000;
        }

        if ( preg_match( '/(fragments|button|markup|label|title|_before|_after|render|preview|template_part|html)/i', $h ) ) {
            $score -= 80;
        }
        if ( preg_match( '/(log|debug|trace|dump|selector|control|wrapper)/i', $h ) ) {
            $score -= 100;
        }
        if ( preg_match( '/(^pre_|_pre_)/i', $h ) ) {
            $score -= 40;
        }

        if ( preg_match( '/(payment_complete|process_complete|order_status_completed|mail_sent|booking_confirmed|submission_inserted|global_notify_completed|save_submission|order_processed|thankyou|checkout_order_processed|subscription_success|register_success)/i', $h ) ) {
            $score += 80;
        } elseif ( preg_match( '/(complete|success|paid|finish|booked|enrolled|registered|subscribed)/i', $h ) ) {
            $score += 40;
        }

        if ( preg_match( '#(?:^|/)(?:includes|app|src)/(?:controllers|actions|handlers|gateways|orders|submissions|services)/#i', $file ) ) {
            $score += 30;
        }
        if ( preg_match( '#(?:^|/)(?:templates|views)/#i', $file ) ) {
            $score -= 30;
        }
        if ( 'action' === $type ) {
            $score += 25;
        }

        foreach ( $args as $arg ) {
            if ( preg_match( '/(order|entry|form|booking|user|mail|data|amount|customer|student)/i', $arg ) ) {
                $score += 15;
            }
        }

        return $score;
    }

    /**
     * Categorizes discovered hooks into distinct business scenarios and assembles the primary funnel.
     *
     * @param array<string, array<string, mixed>> $events      Discovered events.
     * @param string                              $plugin_slug Plugin slug/name.
     * @return array<string, mixed>
     */
    public static function cluster_scenarios( array $events, string $plugin_slug ): array {
        $scenarios = array(
            'primary_funnel' => array(
                'title'       => __( 'Happy path conversion funnel', 'greenpng' ),
                'description' => __( 'The 2-5 key milestone steps the scoring extracted; together they form the main marketing conversion path.', 'greenpng' ),
                'items'       => array(),
            ),
            'monetization'   => array(
                'title'       => __( 'Payment and monetization flow', 'greenpng' ),
                'description' => __( 'Financial transaction events: checkout, order creation, payment gateways, and fulfillment.', 'greenpng' ),
                'items'       => array(),
            ),
            'exceptions'     => array(
                'title'       => __( 'Exception interception and validation failures', 'greenpng' ),
                'description' => __( 'Drop-off diagnostics: form validation errors, spam interception, payment failures.', 'greenpng' ),
                'items'       => array(),
            ),
            'notifications'  => array(
                'title'       => __( 'Notifications and webhooks flow', 'greenpng' ),
                'description' => __( 'Communication events: outgoing email, SMS, and third-party webhook triggers.', 'greenpng' ),
                'items'       => array(),
            ),
            'interactions'   => array(
                'title'       => __( 'Engagement and intent flow', 'greenpng' ),
                'description' => __( 'Interaction nodes: add to cart, multi-step form navigation, search, filtering.', 'greenpng' ),
                'items'       => array(),
            ),
        );

        $events_list = array_values( $events );
        $signals     = array();
        foreach ( $events_list as $item ) {
            if ( self::is_business_signal( $item ) ) {
                $signals[] = $item;
            }
        }
        $working_pool = ( count( $signals ) >= 2 ) ? $signals : $events_list;

        // 1. Group clean signals into scenarios based on semantic keywords.
        foreach ( $working_pool as $item ) {
            $h = strtolower( (string) $item['hook'] );

            if ( preg_match( '/(error|fail|invalid|spam|block|reject|denied|validation_error|cancel)/', $h ) ) {
                $scenarios['exceptions']['items'][] = $item;
            } elseif ( preg_match( '/(pay|order|purchase|checkout|stripe|paypal|price|amount|total|receipt|invoice|bought)/', $h ) ) {
                $scenarios['monetization']['items'][] = $item;
            } elseif ( preg_match( '/(mail|email|sms|webhook|notify|notice|message|sent|send|alert)/', $h ) ) {
                $scenarios['notifications']['items'][] = $item;
            } elseif ( preg_match( '/(cart|click|view|open|show|filter|search|tab|modal|popup|select|step)/', $h ) ) {
                $scenarios['interactions']['items'][] = $item;
            }
        }

        // 2. Synthesize the Primary Conversion Funnel using Pure Universal Algorithmic Scoring (100% Heuristic, Zero Hardcoded Profiles).
        $milestones = array();
        $used_hooks = array();

        // Step 1: Init / ViewContent. Nothing is recorded yet, so the
        // used-hook list cannot exclude a candidate here.
        $step1_candidate = null;
        $step1_score     = -100;
        foreach ( $working_pool as $ev ) {
            if ( self::is_noise_hook( $ev ) ) {
                continue;
            }
            $score = self::score_milestone_init( $ev );
            if ( $score > $step1_score ) {
                $step1_score     = $score;
                $step1_candidate = $ev;
            }
        }
        if ( null !== $step1_candidate && $step1_score > 0 ) {
            $used_hooks[] = $step1_candidate['hook'];
            $milestones[] = array(
                'name'            => __( 'Page / component load', 'greenpng' ) . ' (' . $step1_candidate['hook'] . ')',
                'hook'            => $step1_candidate['hook'],
                'stage'           => 'init',
                'suggested_event' => 'ViewContent',
                'actor_hint'      => $step1_candidate['actor_hint'] ?? 'Visitor',
                'payload_schema'  => $step1_candidate['payload_schema'] ?? array(),
                'behavior'        => $step1_candidate['behavior'] ?? null,
            );
        }

        // Step 2: Interaction / Intent (AddToCart, SelectPlan, StepNext, Wishlist).
        $step2_candidate = null;
        $step2_score     = -100;
        foreach ( $working_pool as $ev ) {
            if ( in_array( $ev['hook'], $used_hooks, true ) || self::is_noise_hook( $ev ) ) {
                continue;
            }
            $score = self::score_milestone_interaction( $ev );
            if ( $score > $step2_score ) {
                $step2_score     = $score;
                $step2_candidate = $ev;
            }
        }
        if ( null !== $step2_candidate && $step2_score > 0 ) {
            $used_hooks[] = $step2_candidate['hook'];
            $milestones[] = array(
                'name'            => __( 'Intent interaction', 'greenpng' ) . ' (' . $step2_candidate['hook'] . ')',
                'hook'            => $step2_candidate['hook'],
                'stage'           => 'interaction',
                'suggested_event' => $step2_candidate['suggested_event'] ?? 'AddToCart',
                'actor_hint'      => $step2_candidate['actor_hint'] ?? 'Visitor',
                'payload_schema'  => $step2_candidate['payload_schema'] ?? array(),
                'behavior'        => $step2_candidate['behavior'] ?? null,
            );
        }

        // Step 3: Process / Submit.
        $step3_candidate = null;
        $step3_score     = -100;
        foreach ( $working_pool as $ev ) {
            if ( in_array( $ev['hook'], $used_hooks, true ) || self::is_noise_hook( $ev ) ) {
                continue;
            }
            $score = self::score_milestone_process( $ev );
            if ( $score > $step3_score ) {
                $step3_score     = $score;
                $step3_candidate = $ev;
            }
        }
        if ( null !== $step3_candidate && $step3_score > 0 ) {
            $used_hooks[] = $step3_candidate['hook'];
            $milestones[] = array(
                'name'            => __( 'Submit / checkout', 'greenpng' ) . ' (' . $step3_candidate['hook'] . ')',
                'hook'            => $step3_candidate['hook'],
                'stage'           => 'process',
                'suggested_event' => $step3_candidate['suggested_event'] ?? 'InitiateCheckout',
                'actor_hint'      => $step3_candidate['actor_hint'] ?? 'User/Email',
                'payload_schema'  => $step3_candidate['payload_schema'] ?? array(),
                'behavior'        => $step3_candidate['behavior'] ?? null,
            );
        }

        // Step 4: Conversion / Completed.
        $step4_candidate = null;
        $step4_score     = -100;
        foreach ( $working_pool as $ev ) {
            if ( in_array( $ev['hook'], $used_hooks, true ) || self::is_noise_hook( $ev ) ) {
                continue;
            }
            $score = self::score_milestone_conversion( $ev );
            if ( $score > $step4_score ) {
                $step4_score     = $score;
                $step4_candidate = $ev;
            }
        }
        if ( null !== $step4_candidate && $step4_score > 0 ) {
            $used_hooks[] = $step4_candidate['hook'];
            $milestones[] = array(
                'name'            => __( 'Core outcome conversion', 'greenpng' ) . ' (' . $step4_candidate['hook'] . ')',
                'hook'            => $step4_candidate['hook'],
                'stage'           => 'conversion',
                'suggested_event' => $step4_candidate['suggested_event'] ?? 'Lead',
                'actor_hint'      => $step4_candidate['actor_hint'] ?? 'User/Email',
                'payload_schema'  => $step4_candidate['payload_schema'] ?? array(),
                'behavior'        => $step4_candidate['behavior'] ?? null,
            );
        }

        // If fewer than 2 milestones found, fallback to top distinct clean signals.
        if ( count( $milestones ) < 2 ) {
            $milestones = array();
            $cnt        = 1;
            foreach ( $working_pool as $ev ) {
                if ( ! self::is_noise_hook( $ev ) && ! in_array( $ev['hook'], $used_hooks, true ) ) {
                    $used_hooks[] = $ev['hook'];
                    $milestones[] = array(
                        'name'            => $ev['hook'],
                        'hook'            => $ev['hook'],
                        'stage'           => $ev['stage'] ?? 'step',
                        'suggested_event' => $ev['suggested_event'] ?? 'CustomEvent',
                        'actor_hint'      => $ev['actor_hint'] ?? 'Auto',
                        'payload_schema'  => $ev['payload_schema'] ?? array(),
                        'behavior'        => $ev['behavior'] ?? null,
                    );
                    ++$cnt;
                    if ( $cnt > 3 ) {
                        break;
                    }
                }
            }
        }

        // Renumber milestones sequentially.
        $seq = 1;
        foreach ( $milestones as &$m ) {
            $m['name'] = $seq . '. ' . preg_replace( '/^[0-9]+\.\s*/', '', (string) $m['name'] );
            ++$seq;
        }
        unset( $m );

        $milestones = array_map(
            static function ( array $m ): array {
                if ( empty( $m['payload_schema'] ) ) {
                    $m['payload_schema'] = self::predict_payload_schema( array(), (string) ( $m['hook'] ?? '' ), (string) $m['suggested_event'] );
                }
                if ( empty( $m['behavior'] ) ) {
                    $m['behavior'] = self::infer_human_behavior(
                        array(
                            'hook'            => (string) ( $m['hook'] ?? '' ),
                            'stage'           => (string) $m['stage'],
                            'suggested_event' => (string) $m['suggested_event'],
                        )
                    );
                }
                return $m;
            },
            $milestones
        );

        $scenarios['primary_funnel']['items'] = $milestones;

        // Auto-generate diagrams using Gr_Event_Flow.
        $funnel_mermaid    = Gr_Event_Flow::generate_funnel_mermaid( $milestones, $plugin_slug . ' ' . __( 'core conversion funnel', 'greenpng' ) );
        $lifecycle_mermaid = Gr_Event_Flow::generate_lifecycle_flowchart( $scenarios, $plugin_slug );

        return array(
            'scenarios'          => $scenarios,
            'primary_funnel'     => $milestones,
            'funnel_diagram'     => $funnel_mermaid,
            'lifecycle_diagram'  => $lifecycle_mermaid,
            'recommended_funnel' => array(
                'name'  => $plugin_slug . ' ' . __( 'recommended funnel', 'greenpng' ),
                'hooks' => array_column( $milestones, 'hook' ),
            ),
        );
    }

    /**
     * Inspects PHP files for consumer/extension patterns (add_action, add_filter, add_shortcode)
     * when a plugin does not emit custom do_action hooks directly.
     *
     * @param string[] $php_files List of PHP files.
     * @param string   $dir       Root directory.
     * @return array<string, mixed>
     */
    private static function detect_consumer_patterns( array $php_files, string $dir ): array {
        $upstream_hooks = array();
        $shortcodes     = array();
        $has_shortcode  = false;
        $slug           = strtolower( basename( $dir ) );

        foreach ( $php_files as $file_path ) {
            if ( ! is_readable( $file_path ) ) {
                continue;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local read of a file under the target plugin's own directory; wp_remote_get is for remote URLs and the sniff misfires on filesystem access.
            $content = file_get_contents( $file_path );
            if ( false === $content || '' === $content ) {
                continue;
            }

            // Match add_action / add_filter on woocommerce or core hooks.
            if ( preg_match_all( '/(?:add_action|add_filter)\s*\(\s*[\'"]([a-zA-Z0-9_\-\/]+)[\'"]/', $content, $m_hooks ) ) {
                foreach ( $m_hooks[1] as $hook ) {
                    if ( 0 === strpos( $hook, 'woocommerce_' ) || 0 === strpos( $hook, 'comment_' ) || 0 === strpos( $hook, 'wp_login' ) || 0 === strpos( $hook, 'user_' ) ) {
                        $upstream_hooks[ $hook ] = true;
                    }
                }
            }

            // Match add_shortcode with literal or variable.
            if ( preg_match_all( '/add_shortcode\s*\(\s*[\'"]([a-zA-Z0-9_\-]+)[\'"]/', $content, $m_sc ) ) {
                foreach ( $m_sc[1] as $tag ) {
                    $shortcodes[ $tag ] = true;
                }
            }
            if ( ! $has_shortcode && preg_match( '/add_shortcode\s*\(/', $content ) ) {
                $has_shortcode = true;
            }
        }

        if ( $has_shortcode && empty( $shortcodes ) ) {
            $shortcodes['component_shortcode'] = true;
        }

        $upstream_list = array_keys( $upstream_hooks );
        $sc_list       = array_keys( $shortcodes );
        $is_consumer   = ! empty( $upstream_list ) || ! empty( $sc_list ) || false !== strpos( $slug, 'woocommerce' ) || false !== strpos( $slug, 'addon' ) || false !== strpos( $slug, 'extension' );

        $platform = 'WordPress Core';
        if ( false !== strpos( $slug, 'woocommerce' ) || false !== strpos( $slug, 'woo' ) ) {
            $platform = 'WooCommerce';
        } else {
            foreach ( $upstream_list as $h ) {
                if ( 0 === strpos( $h, 'woocommerce_' ) ) {
                    $platform = 'WooCommerce';
                    break;
                }
            }
        }

        return array(
            'is_consumer'       => $is_consumer,
            'upstream_platform' => $platform,
            'upstream_hooks'    => $upstream_list,
            'shortcodes'        => $sc_list,
        );
    }

    /**
     * Enriches scenario data for consumer/extension plugins that attach to an upstream host.
     *
     * @param array<string, mixed> $scenario_data Existing scenario data.
     * @param array<string, mixed> $consumer_meta Consumer detection metadata.
     * @param string               $plugin_slug   Plugin directory slug.
     * @return array<string, mixed>
     */
    private static function enrich_consumer_scenarios( array $scenario_data, array $consumer_meta, string $plugin_slug ): array {
        $platform   = $consumer_meta['upstream_platform'] ?? 'Host Platform';
        $milestones = array();

        if ( 'WooCommerce' === $platform ) {
            $milestones[] = array(
                'name'            => '1. ' . __( 'Storefront product view', 'greenpng' ) . ' (woocommerce_before_single_product)',
                'hook'            => 'woocommerce_before_single_product',
                'stage'           => 'init',
                'suggested_event' => 'ViewContent',
                'actor_hint'      => 'Visitor',
            );
            $milestones[] = array(
                'name'            => '2. ' . __( 'Extension component interaction', 'greenpng' ) . ' (' . ( ! empty( $consumer_meta['shortcodes'] ) ? '[' . $consumer_meta['shortcodes'][0] . ']' : 'woocommerce_after_single_product_summary' ) . ')',
                'hook'            => ! empty( $consumer_meta['upstream_hooks'] ) ? $consumer_meta['upstream_hooks'][0] : 'comment_post',
                'stage'           => 'interaction',
                'suggested_event' => 'CustomEvent',
                'actor_hint'      => 'Customer/Reviewer',
            );
            $milestones[] = array(
                'name'            => '3. ' . __( 'Storefront order fulfillment', 'greenpng' ) . ' (woocommerce_payment_complete)',
                'hook'            => 'woocommerce_payment_complete',
                'stage'           => 'conversion',
                'suggested_event' => 'Purchase',
                'actor_hint'      => 'Order/Customer',
            );
        } else {
            $milestones[] = array(
                'name'            => '1. ' . __( 'Component rendered', 'greenpng' ) . ' (init)',
                'hook'            => 'init',
                'stage'           => 'init',
                'suggested_event' => 'ViewContent',
                'actor_hint'      => 'Visitor',
            );
            $milestones[] = array(
                'name'            => '2. ' . __( 'User action', 'greenpng' ) . ' (' . ( ! empty( $consumer_meta['upstream_hooks'] ) ? $consumer_meta['upstream_hooks'][0] : 'comment_post' ) . ')',
                'hook'            => ! empty( $consumer_meta['upstream_hooks'] ) ? $consumer_meta['upstream_hooks'][0] : 'comment_post',
                'stage'           => 'process',
                'suggested_event' => 'Lead',
                'actor_hint'      => 'User/Email',
            );
        }

        $scenario_data['primary_funnel']                       = $milestones;
        $scenario_data['scenarios']['primary_funnel']['items'] = $milestones;
        /* translators: %s: the host platform name, e.g. WooCommerce. */
        $scenario_data['scenarios']['primary_funnel']['description'] .= ' ' . sprintf( __( '(auto-linked to the %s host event chain)', 'greenpng' ), $platform );
        /* translators: %s: the host platform name, e.g. WooCommerce. */
        $scenario_data['funnel_diagram']     = Gr_Event_Flow::generate_funnel_mermaid( $milestones, $plugin_slug . ' ' . sprintf( __( '(%s extension funnel)', 'greenpng' ), $platform ) );
        $scenario_data['lifecycle_diagram']  = Gr_Event_Flow::generate_lifecycle_flowchart( $scenario_data['scenarios'], $plugin_slug );
        $scenario_data['recommended_funnel'] = array(
            /* translators: %s: the host platform name, e.g. WooCommerce. */
            'name'  => $plugin_slug . ' ' . sprintf( __( '(%s linked recommended funnel)', 'greenpng' ), $platform ),
            'hooks' => array_column( $milestones, 'hook' ),
        );

        return $scenario_data;
    }
}
