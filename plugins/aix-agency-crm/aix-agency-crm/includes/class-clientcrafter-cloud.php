<?php
/**
 * HTTP client for the hosted aixplugins API.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Site connect, usage, and AI proxy on api.aixplugins.com/clientcrafter/*.
 */
class ClientCrafter_Cloud {

    /** @var string[] */
    private const KNOWN_CODES = array(
        'unauthorized',
        'license_inactive',
        'quota_exceeded',
        'rate_limited',
        'invalid_request',
        'unsupported_type',
        'freemius_verification_failed',
        'upstream_error',
        'timeout',
        'not_found',
        'connect_superseded',
    );

    /**
     * @return string
     */
    public static function base_url() {
        $default = trailingslashit( ClientCrafter_Settings::DEFAULT_API_BASE_URL );
        $url     = apply_filters( 'clientcrafter_api_base_url', ClientCrafter_Settings::api_base_url() );
        $url     = is_string( $url ) ? trim( $url ) : '';

        $parts = '' === $url ? false : wp_parse_url( $url );
        if (
            ! is_array( $parts )
            || ! isset( $parts['scheme'], $parts['host'] )
            || '' === $parts['host']
            || isset( $parts['user'] )
            || isset( $parts['pass'] )
            || ! self::is_allowed_api_base( $parts )
        ) {
            return $default;
        }

        return trailingslashit( $url );
    }

    /**
     * Normalize and validate a submitted API base URL.
     *
     * @param string $url Candidate URL.
     * @return string|WP_Error Canonical URL without trailing slash, or error.
     */
    public static function sanitize_api_base_url( $url ) {
        $url = is_string( $url ) ? trim( $url ) : '';
        if ( '' === $url ) {
            return rtrim( ClientCrafter_Settings::DEFAULT_API_BASE_URL, '/' );
        }

        $url   = esc_url_raw( $url );
        $parts = '' === $url ? false : wp_parse_url( $url );
        if (
            ! is_array( $parts )
            || ! isset( $parts['scheme'], $parts['host'] )
            || '' === $parts['host']
            || isset( $parts['user'] )
            || isset( $parts['pass'] )
            || ! self::is_allowed_api_base( $parts )
        ) {
            return new WP_Error(
                'invalid_api_base_url',
                __( 'API base URL must be https://api.aixplugins.com or a local http://localhost / host.docker.internal URL.', 'aix-agency-crm' ),
                array( 'status' => 400 )
            );
        }

        return rtrim( $url, '/' );
    }

    /**
     * @param array $parts wp_parse_url() result.
     * @return bool
     */
    private static function is_allowed_api_base( array $parts ) {
        $scheme = strtolower( (string) $parts['scheme'] );
        $host   = strtolower( (string) $parts['host'] );

        if ( 'https' === $scheme ) {
            return 'api.aixplugins.com' === $host;
        }

        if ( 'http' !== $scheme ) {
            return false;
        }

        return in_array(
            $host,
            array( 'localhost', '127.0.0.1', '::1', 'host.docker.internal' ),
            true
        );
    }

    /**
     * @return string
     */
    private static function token() {
        $token = ClientCrafter_Settings::get_local( ClientCrafter_Settings::SITE_TOKEN, '' );
        if ( ! is_string( $token ) || '' === trim( $token ) ) {
            return '';
        }
        if ( class_exists( 'ClientCrafter_Secrets' ) ) {
            $token = ClientCrafter_Secrets::decrypt( $token );
        }
        return trim( $token );
    }

    public static function is_connected() {
        return '' !== self::token();
    }

    /**
     * Identifiers the hosted AI Copilot service needs to issue a site token.
     *
     * The service (api.aixplugins.com) meters AI credits per Freemius install.
     * Nothing local is locked: this is only used when the user clicks Connect.
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function connect_payload() {
        $fs = function_exists( 'clientcrafter_fs' ) ? clientcrafter_fs() : null;
        if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_registered' ) || ! $fs->is_registered() ) {
            return new WP_Error( 'not_registered', __( 'Opt in to Freemius first so the AI Copilot service can verify this site.', 'aix-agency-crm' ) );
        }

        $site           = method_exists( $fs, 'get_site' ) ? $fs->get_site() : null;
        $install_id     = ( is_object( $site ) && isset( $site->id ) ) ? (int) $site->id : 0;
        $install_secret = ( is_object( $site ) && isset( $site->secret_key ) && is_string( $site->secret_key ) ) ? $site->secret_key : '';

        $license     = method_exists( $fs, '_get_license' ) ? $fs->_get_license() : null;
        $license_id  = ( is_object( $license ) && isset( $license->id ) && (int) $license->id > 0 ) ? (int) $license->id : null;
        $license_key = ( is_object( $license ) && isset( $license->secret_key ) && is_string( $license->secret_key ) ) ? $license->secret_key : '';

        return array(
            'install_id'         => $install_id,
            'license_id'         => $license_id,
            'license_key'        => $license_key,
            'install_secret_key' => $install_secret,
            'site_url'           => function_exists( 'home_url' ) ? (string) home_url() : '',
        );
    }

    /**
     * @param array<string, mixed> $payload Connect payload.
     * @return array<string, mixed>|WP_Error
     */
    public static function connect( array $payload ) {
        $seq = self::next_connect_seq();
        $payload['connect_seq'] = $seq;
        $data = self::request( 'POST', 'clientcrafter/sites/connect', $payload, false, 20 );
        if ( is_wp_error( $data ) ) {
            return $data;
        }
        if ( self::read_connect_seq() !== $seq ) {
            return new WP_Error( 'connect_superseded', __( 'Another connection replaced this one. Refresh and try again.', 'aix-agency-crm' ) );
        }

        $token = isset( $data['site_token'] ) && is_string( $data['site_token'] ) ? trim( $data['site_token'] ) : '';
        if ( '' === $token ) {
            return new WP_Error( 'invalid_response', __( 'The aixplugins API returned an unexpected response.', 'aix-agency-crm' ) );
        }

        $stored = class_exists( 'ClientCrafter_Secrets' ) ? ClientCrafter_Secrets::encrypt( $token ) : $token;
        update_option( ClientCrafter_Settings::SITE_TOKEN, $stored, false );
        unset( $data['site_token'] );

        return $data;
    }

    /**
     * @return int
     */
    private static function next_connect_seq() {
        $key = 'clientcrafter_connect_seq';
        global $wpdb;
        if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && ! empty( $wpdb->options ) ) {
            $ok = $wpdb->query(
                $wpdb->prepare(
                    "INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, LAST_INSERT_ID(1), 'no') ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + 1)",
                    $wpdb->options,
                    $key
                )
            );
            if ( false !== $ok ) {
                $seq = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
                if ( $seq > 0 ) {
                    return $seq;
                }
            }
        }
        $seq = (int) get_option( $key, 0 ) + 1;
        update_option( $key, $seq, false );
        return $seq;
    }

    /**
     * @return int
     */
    private static function read_connect_seq() {
        $key = 'clientcrafter_connect_seq';
        global $wpdb;
        if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) && ! empty( $wpdb->options ) ) {
            $val = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $key ) );
            if ( null !== $val ) {
                return (int) $val;
            }
        }
        return (int) get_option( $key, 0 );
    }

    /**
     * @return true|WP_Error
     */
    public static function disconnect() {
        if ( ! self::is_connected() ) {
            delete_option( ClientCrafter_Settings::SITE_TOKEN );
            return true;
        }

        $data = self::request( 'POST', 'clientcrafter/sites/disconnect', array(), true, 20 );
        if ( is_wp_error( $data ) && 'unauthorized' !== $data->get_error_code() ) {
            return $data;
        }

        delete_option( ClientCrafter_Settings::SITE_TOKEN );
        return true;
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public static function usage() {
        $data = self::request( 'GET', 'clientcrafter/usage', null, true, 15 );
        if ( is_wp_error( $data ) ) {
            return $data;
        }
        if ( ! isset( $data['credits'] ) || ! is_array( $data['credits'] ) ) {
            return new WP_Error( 'invalid_response', __( 'The aixplugins API returned an unexpected response.', 'aix-agency-crm' ) );
        }
        return $data['credits'];
    }

    /** Allowed Copilot actions (must match api/lib/clientcrafter-ai.ts). */
    private const AI_ACTIONS = array( 'enrich_company', 'summarize_notes', 'draft_followup' );

    /** Soft cap on serialized AI request body (bytes). */
    private const AI_MAX_BODY_BYTES = 32000;

    /**
     * Allowlist Copilot action + payload fields before proxying to the API.
     *
     * Prefer record IDs and rebuild context from the local CRM database so the
     * client cannot inject arbitrary text into hosted AI requests. Legacy text
     * fields remain as a fallback when IDs are absent (tests / older clients).
     *
     * @param array<string, mixed> $body Raw REST JSON body.
     * @return array<string, mixed>|WP_Error
     */
    public static function sanitize_ai_request( array $body ) {
        // Never read a CRM record the current user is not allowed to view.
        if ( class_exists( 'ClientCrafter_REST' ) ) {
            foreach ( ClientCrafter_REST::ai_record_refs( $body ) as $ref ) {
                if ( ! ClientCrafter_Capabilities::current_user_can_view_record( $ref['type'], $ref['id'] ) ) {
                    return new WP_Error(
                        'rest_forbidden',
                        __( 'You are not allowed to view this record.', 'aix-agency-crm' ),
                        array( 'status' => 403 )
                    );
                }
            }
        }

        $action = isset( $body['action'] ) ? sanitize_key( (string) $body['action'] ) : '';
        if ( ! in_array( $action, self::AI_ACTIONS, true ) ) {
            return new WP_Error(
                'invalid_request',
                __( 'Unknown AI Copilot action.', 'aix-agency-crm' ),
                array( 'status' => 400 )
            );
        }

        $raw_payload = ( isset( $body['payload'] ) && is_array( $body['payload'] ) ) ? $body['payload'] : array();
        $payload     = array();

        if ( 'enrich_company' === $action ) {
            $built = self::build_enrich_payload( $raw_payload );
            if ( is_wp_error( $built ) ) {
                return $built;
            }
            $payload = $built;
        } elseif ( 'summarize_notes' === $action ) {
            $built = self::build_summarize_payload( $raw_payload );
            if ( is_wp_error( $built ) ) {
                return $built;
            }
            $payload = $built;
        } else {
            $built = self::build_followup_payload( $raw_payload );
            if ( is_wp_error( $built ) ) {
                return $built;
            }
            $payload = $built;
        }

        $out = array(
            'action'  => $action,
            'payload' => $payload,
            'meta'    => array(),
        );

        $encoded = wp_json_encode( $out );
        if ( ! is_string( $encoded ) || strlen( $encoded ) > self::AI_MAX_BODY_BYTES ) {
            return new WP_Error(
                'invalid_request',
                __( 'AI Copilot request is too large.', 'aix-agency-crm' ),
                array( 'status' => 400 )
            );
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $raw Client payload.
     * @return array{name: string, domain: string}|WP_Error
     */
    private static function build_enrich_payload( array $raw ) {
        $company_id = isset( $raw['company_id'] ) ? absint( $raw['company_id'] ) : 0;
        if ( $company_id > 0 ) {
            $company = self::fetch_entity_row( 'companies', $company_id );
            if ( ! $company ) {
                return new WP_Error( 'invalid_request', __( 'Company not found for enrichment.', 'aix-agency-crm' ), array( 'status' => 404 ) );
            }
            $domain = isset( $company['domain'] ) ? sanitize_text_field( (string) $company['domain'] ) : '';
            if ( '' === $domain ) {
                return new WP_Error( 'invalid_request', __( 'Company domain is required for enrichment.', 'aix-agency-crm' ), array( 'status' => 400 ) );
            }
            return array(
                'name'   => isset( $company['name'] ) ? sanitize_text_field( (string) $company['name'] ) : '',
                'domain' => $domain,
            );
        }

        $payload = array(
            'name'   => isset( $raw['name'] ) ? sanitize_text_field( (string) $raw['name'] ) : '',
            'domain' => isset( $raw['domain'] ) ? sanitize_text_field( (string) $raw['domain'] ) : '',
        );
        if ( '' === $payload['domain'] ) {
            return new WP_Error( 'invalid_request', __( 'Company domain is required for enrichment.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        return $payload;
    }

    /**
     * @param array<string, mixed> $raw Client payload.
     * @return array{notes: string}|WP_Error
     */
    private static function build_summarize_payload( array $raw ) {
        $entity = self::resolve_entity_ref( $raw );
        if ( $entity ) {
            $notes = self::notes_text_for_entity( $entity['type'], $entity['id'] );
            $notes = self::truncate_text( $notes, 12000 );
            if ( '' === trim( $notes ) ) {
                return new WP_Error( 'invalid_request', __( 'Notes text is required to summarize.', 'aix-agency-crm' ), array( 'status' => 400 ) );
            }
            return array( 'notes' => $notes );
        }

        $notes = isset( $raw['notes'] ) ? wp_strip_all_tags( (string) $raw['notes'] ) : '';
        $notes = self::truncate_text( $notes, 12000 );
        if ( '' === trim( $notes ) ) {
            return new WP_Error( 'invalid_request', __( 'Notes text is required to summarize.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        return array( 'notes' => $notes );
    }

    /**
     * @param array<string, mixed> $raw Client payload.
     * @return array{context: string}|WP_Error
     */
    private static function build_followup_payload( array $raw ) {
        $entity = self::resolve_entity_ref( $raw );
        if ( $entity ) {
            $context = self::build_followup_context( $entity['type'], $entity['id'] );
            $context = self::truncate_text( $context, 12000 );
            if ( '' === trim( $context ) ) {
                return new WP_Error( 'invalid_request', __( 'Context is required to draft a follow-up.', 'aix-agency-crm' ), array( 'status' => 400 ) );
            }
            return array( 'context' => $context );
        }

        $context = isset( $raw['context'] ) ? wp_strip_all_tags( (string) $raw['context'] ) : '';
        $context = self::truncate_text( $context, 12000 );
        if ( '' === trim( $context ) ) {
            return new WP_Error( 'invalid_request', __( 'Context is required to draft a follow-up.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        return array( 'context' => $context );
    }

    /**
     * @param array<string, mixed> $raw Client payload.
     * @return array{type: string, id: int}|null
     */
    private static function resolve_entity_ref( array $raw ) {
        $type = isset( $raw['entity_type'] ) ? sanitize_key( (string) $raw['entity_type'] ) : '';
        $id   = isset( $raw['entity_id'] ) ? absint( $raw['entity_id'] ) : 0;
        if ( $id < 1 || ! in_array( $type, array( 'company', 'person', 'deal' ), true ) ) {
            return null;
        }
        return array( 'type' => $type, 'id' => $id );
    }

    /**
     * @param string $type Entity type (company|person|deal).
     * @param int    $id   Entity ID.
     * @return string
     */
    private static function build_followup_context( $type, $id ) {
        $table_map = array(
            'company' => 'companies',
            'person'  => 'people',
            'deal'    => 'deals',
        );
        $table = $table_map[ $type ] ?? '';
        $row   = '' !== $table ? self::fetch_entity_row( $table, $id ) : null;
        if ( ! $row ) {
            return '';
        }

        $lines = array( ucfirst( $type ) . ':' );
        foreach ( array( 'name', 'title', 'domain', 'industry', 'email', 'phone', 'amount', 'currency', 'status' ) as $key ) {
            if ( isset( $row[ $key ] ) && '' !== (string) $row[ $key ] && null !== $row[ $key ] ) {
                $lines[] = ucfirst( $key ) . ': ' . wp_strip_all_tags( (string) $row[ $key ] );
            }
        }
        if ( 'person' === $type ) {
            $name = trim( (string) ( $row['first_name'] ?? '' ) . ' ' . (string) ( $row['last_name'] ?? '' ) );
            if ( '' !== $name ) {
                $lines[] = 'Name: ' . $name;
            }
        }

        $notes = self::notes_text_for_entity( $type, $id );
        if ( '' !== $notes ) {
            $lines[] = 'Notes:';
            $lines[] = $notes;
        }

        $tasks = self::open_task_titles_for_entity( $type, $id, $row );
        if ( $tasks ) {
            $lines[] = 'Open tasks:';
            foreach ( $tasks as $title ) {
                $lines[] = '- ' . $title;
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * @param string $entity_type Entity type.
     * @param int    $entity_id   Entity ID.
     * @return string
     */
    private static function notes_text_for_entity( $entity_type, $entity_id ) {
        global $wpdb;
        if ( ! class_exists( 'ClientCrafter_Db' ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return '';
        }
        $table = ClientCrafter_Db::table( 'notes' );
        $rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT body FROM %i WHERE entity_type = %s AND entity_id = %d ORDER BY id ASC LIMIT 50",
                $table,
                $entity_type,
                $entity_id
            )
        );
        if ( ! is_array( $rows ) || ! $rows ) {
            return '';
        }
        $parts = array();
        foreach ( $rows as $body ) {
            $text = wp_strip_all_tags( (string) $body );
            if ( '' !== trim( $text ) ) {
                $parts[] = $text;
            }
        }
        return implode( "\n\n", $parts );
    }

    /**
     * @param string               $entity_type Entity type.
     * @param int                  $entity_id   Entity ID.
     * @param array<string, mixed> $row         Entity row.
     * @return string[]
     */
    private static function open_task_titles_for_entity( $entity_type, $entity_id, array $row ) {
        global $wpdb;
        if ( ! class_exists( 'ClientCrafter_Db' ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return array();
        }
        $table = ClientCrafter_Db::table( 'tasks' );
        $col   = 'company' === $entity_type ? 'company_id' : ( 'person' === $entity_type ? 'person_id' : 'deal_id' );
        $tasks = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE %i = %d AND status <> %s ORDER BY id ASC LIMIT 30",
                $table,
                $col,
                $entity_id,
                'done'
            )
        );
        // A task can also belong to other records; leave out tasks tied to any
        // record the current user may not view.
        $titles = array();
        foreach ( (array) $tasks as $task ) {
            if ( ClientCrafter_Access::can_access_row( 'tasks', $task ) ) {
                $titles[] = $task->title;
            }
        }
        unset( $row );
        $out = array();
        foreach ( (array) $titles as $title ) {
            $title = sanitize_text_field( (string) $title );
            if ( '' !== $title ) {
                $out[] = $title;
            }
        }
        return $out;
    }

    /**
     * @param string $table Short table name (companies|people|deals).
     * @param int    $id    Row ID.
     * @return array<string, mixed>|null
     */
    private static function fetch_entity_row( $table, $id ) {
        global $wpdb;
        if ( ! class_exists( 'ClientCrafter_Db' ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return null;
        }
        $full = ClientCrafter_Db::table( $table );
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $full, $id ) );
        return ClientCrafter_Db::format_row( $row );
    }

    /**
     * @param string $text  Input.
     * @param int    $max   Max characters.
     * @return string
     */
    private static function truncate_text( $text, $max ) {
        $text = (string) $text;
        if ( strlen( $text ) <= $max ) {
            return $text;
        }
        return substr( $text, 0, $max );
    }

    /**
     * @param array<string, mixed> $body AI request body (already sanitized).
     * @return array<string, mixed>|WP_Error
     */
    public static function ai_run( array $body ) {
        if ( ! isset( $body['meta'] ) || ! is_array( $body['meta'] ) ) {
            $body['meta'] = array();
        }

        $data = self::request( 'POST', 'clientcrafter/ai', $body, true, 60 );
        if ( is_wp_error( $data ) ) {
            return $data;
        }
        return $data;
    }

    /**
     * @param string               $method  HTTP method.
     * @param string               $path    Path under API host.
     * @param array<string,mixed>|null $body    JSON body.
     * @param bool                 $auth    Send bearer token.
     * @param int                  $timeout Seconds.
     * @return array<string,mixed>|WP_Error
     */
    private static function request( $method, $path, $body, $auth, $timeout ) {
        $headers = array( 'Accept' => 'application/json' );
        if ( $auth ) {
            $token = self::token();
            if ( '' === $token ) {
                return new WP_Error( 'not_connected', __( 'This site is not connected to aixplugins Cloud.', 'aix-agency-crm' ) );
            }
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $args = array(
            'timeout'     => $timeout,
            'redirection' => 0,
            'headers'     => $headers,
        );
        $url  = self::base_url() . ltrim( $path, '/' );

        if ( 'POST' === $method ) {
            $json = wp_json_encode( $body ?? array() );
            if ( ! is_string( $json ) ) {
                return new WP_Error( 'invalid_request', __( 'Could not encode the request.', 'aix-agency-crm' ) );
            }
            $args['headers']['Content-Type'] = 'application/json';
            $args['body']                    = $json;
            $response                        = wp_remote_post( $url, $args );
        } else {
            $response = wp_remote_get( $url, $args );
        }

        if ( is_wp_error( $response ) ) {
            $message = $response->get_error_message();
            $code    = false !== stripos( $message, 'timed out' ) ? 'timeout' : 'network_error';
            return new WP_Error( $code, $message );
        }

        $status  = (int) wp_remote_retrieve_response_code( $response );
        $raw     = wp_remote_retrieve_body( $response );
        $decoded = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
        $decoded = is_array( $decoded ) ? $decoded : null;

        if ( $status >= 200 && $status < 300 ) {
            if ( null === $decoded ) {
                return new WP_Error( 'invalid_response', __( 'The aixplugins API returned an unexpected response.', 'aix-agency-crm' ) );
            }
            return $decoded;
        }

        return self::error_from_response( $status, $decoded );
    }

    /**
     * @param int                    $status  HTTP status.
     * @param array<string,mixed>|null $decoded Body.
     * @return WP_Error
     */
    private static function error_from_response( $status, $decoded ) {
        $api_code = ( null !== $decoded && isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) ? $decoded['error'] : '';

        if ( '' !== $api_code && in_array( $api_code, self::KNOWN_CODES, true ) ) {
            $code = $api_code;
        } elseif ( 404 === $status ) {
            $code = 'not_found';
        } elseif ( 400 === $status ) {
            $code = 'invalid_request';
        } elseif ( 401 === $status ) {
            $code = 'unauthorized';
        } elseif ( 403 === $status ) {
            $code = 'license_inactive';
        } elseif ( 429 === $status ) {
            $code = 'rate_limited';
        } elseif ( 504 === $status ) {
            $code = 'timeout';
        } elseif ( $status >= 500 ) {
            $code = 'upstream_error';
        } else {
            $code = 'http_error';
        }

        return new WP_Error( $code, self::message_for( $code ) );
    }

    /**
     * @param string $code Error code.
     * @return string
     */
    private static function message_for( $code ) {
        switch ( $code ) {
            case 'unauthorized':
                return __( 'This site is not connected to aixplugins Cloud, or its connection was revoked.', 'aix-agency-crm' );
            case 'license_inactive':
                return __( 'Your AI Copilot subscription is not active.', 'aix-agency-crm' );
            case 'quota_exceeded':
                return __( 'You have used all of your AI credits for this period.', 'aix-agency-crm' );
            case 'rate_limited':
                return __( 'Too many requests. Please try again shortly.', 'aix-agency-crm' );
            case 'invalid_request':
                return __( 'The aixplugins API rejected the request.', 'aix-agency-crm' );
            case 'freemius_verification_failed':
                return __( 'Could not verify this site with the AI Copilot service.', 'aix-agency-crm' );
            case 'connect_superseded':
                return __( 'Another connection replaced this one. Refresh and try again.', 'aix-agency-crm' );
            case 'timeout':
                return __( 'The aixplugins API timed out.', 'aix-agency-crm' );
            case 'not_found':
                return __( 'The aixplugins API endpoint was not found. Check the API base URL and that the AIX Agency CRM routes are deployed.', 'aix-agency-crm' );
            case 'upstream_error':
                return __( 'The aixplugins API had a temporary problem. Please try again.', 'aix-agency-crm' );
            default:
                return __( 'The aixplugins API returned an unexpected error.', 'aix-agency-crm' );
        }
    }
}