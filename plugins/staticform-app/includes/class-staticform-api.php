<?php
/**
 * StaticForm API Client
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_API {

    const MAX_COUNT_FORM_IDS = 100;

    private $auth;
    private $base_url;

    public function __construct() {
        $this->auth = new StaticForm_API_Key_Auth();
        $this->base_url = STATICFORM_API_URL;
    }

    private function request( $method, $endpoint, $data = null ) {
        $api_key = $this->auth->get_api_key();
        if ( ! $api_key ) {
            return new WP_Error( 'not_authenticated', __( 'Not authenticated with StaticForm', 'staticform-app' ) );
        }

        $args = [
            'method'  => $method,
            'headers' => [ 'X-API-Key' => $api_key ],
            'timeout' => 30,
        ];

        if ( $data !== null && in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = json_encode( $data );
        }

        $response = wp_remote_request( $this->base_url . $endpoint, $args );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $status = wp_remote_retrieve_response_code( $response );
        $body   = wp_remote_retrieve_body( $response );

        if ( $status === 401 ) {
            return new WP_Error( 'unauthorized', __( 'API key is invalid or expired. Please reconnect.', 'staticform-app' ) );
        }

        if ( $status === 204 ) {
            return [ 'success' => true ];
        }

        $parsed = json_decode( $body, true );

        if ( $status >= 400 ) {
            $message = 'API request failed';
            if ( isset( $parsed['message'] ) ) {
                $message = $parsed['message'];
            } elseif ( isset( $parsed['errors'] ) ) {
                $parts = [];
                foreach ( $parsed['errors'] as $messages ) {
                    $parts[] = implode( ', ', (array) $messages );
                }
                $message = implode( '; ', $parts );
            }
            return new WP_Error( 'api_error', $message, [ 'status' => $status ] );
        }

        return $parsed;
    }

    public function list_forms( $page = 1, $page_size = 100 ) {
        return $this->request( 'GET', '/forms?pageNumber=' . $page . '&pageSize=' . $page_size );
    }

    public function get_form( $form_id ) {
        return $this->request( 'GET', '/forms/' . rawurlencode( (string) $form_id ) );
    }

    public static function form_cache_key( $form_id ) {
        return 'staticform_form_' . substr( md5( $form_id . '|' . StaticForm_API_Key_Auth::cache_scope() ), 0, 16 );
    }

    public static function elementor_fields_cache_key( $form_id ) {
        return 'staticform_el_fields_' . substr( md5( $form_id . '|' . StaticForm_API_Key_Auth::cache_scope() ), 0, 16 );
    }

    /**
     * get_form() for front-end renders: responses are cached for five minutes
     * and failures for one minute, so page views do not each call the API.
     */
    public function get_form_cached( $form_id ) {
        $cache_key = self::form_cache_key( $form_id );
        $cached    = get_transient( $cache_key );

        if ( is_array( $cached ) ) {
            if ( isset( $cached['staticform_error'] ) ) {
                return new WP_Error( $cached['staticform_error'][0], $cached['staticform_error'][1] );
            }
            return $cached;
        }

        $form = $this->get_form( $form_id );

        if ( is_wp_error( $form ) ) {
            if ( $form->get_error_code() !== 'not_authenticated' ) {
                set_transient( $cache_key, [ 'staticform_error' => [ $form->get_error_code(), $form->get_error_message() ] ], MINUTE_IN_SECONDS );
            }
            return $form;
        }

        if ( is_array( $form ) ) {
            set_transient( $cache_key, $form, 5 * MINUTE_IN_SECONDS );
        }

        return $form;
    }

    /**
     * Returns unread + total counts for inbox and spam from one call to the
     * count endpoint, which returns numbers only and no submission data.
     * With form ids, per_form holds exactly those forms (a form the key cannot
     * reach counts as zero) and the totals are their sum. Every count is null
     * when the API call fails (e.g. a key without the counts permission).
     */
    public function get_submission_stats( array $form_ids = [] ) {
        $form_ids = array_values( array_unique( array_filter( array_map( 'strval', $form_ids ) ) ) );

        $query = '';
        if ( ! empty( $form_ids ) && count( $form_ids ) <= self::MAX_COUNT_FORM_IDS ) {
            $query = '?' . implode( '&', array_map( function ( $form_id ) {
                return 'formIds=' . rawurlencode( $form_id );
            }, $form_ids ) );
        }

        $response = $this->request( 'GET', '/submissions/counts' . $query );
        $failed   = is_wp_error( $response ) || ! is_array( $response ) || ! isset( $response['forms'] ) || ! is_array( $response['forms'] );

        $rows = [];
        if ( ! $failed ) {
            foreach ( $response['forms'] as $row ) {
                if ( is_array( $row ) && isset( $row['formId'] ) ) {
                    $rows[ strtolower( (string) $row['formId'] ) ] = $row;
                }
            }
        }

        $per_form = [];
        foreach ( $form_ids as $form_id ) {
            $row = $rows[ strtolower( $form_id ) ] ?? [];
            $per_form[ $form_id ] = [
                'unread'      => $failed ? null : (int) ( $row['inboxUnreadCount'] ?? 0 ),
                'inbox_total' => $failed ? null : (int) ( $row['inboxTotalCount'] ?? 0 ),
                'spam_unread' => $failed ? null : (int) ( $row['spamUnreadCount'] ?? 0 ),
                'spam_total'  => $failed ? null : (int) ( $row['spamTotalCount'] ?? 0 ),
            ];
        }

        if ( $failed ) {
            return [
                'unread'      => null,
                'inbox_total' => null,
                'spam_unread' => null,
                'spam_total'  => null,
                'per_form'    => $per_form,
            ];
        }

        if ( empty( $form_ids ) ) {
            return [
                'unread'      => (int) ( $response['inboxUnreadCount'] ?? 0 ),
                'inbox_total' => (int) ( $response['inboxTotalCount'] ?? 0 ),
                'spam_unread' => (int) ( $response['spamUnreadCount'] ?? 0 ),
                'spam_total'  => (int) ( $response['spamTotalCount'] ?? 0 ),
                'per_form'    => [],
            ];
        }

        return [
            'unread'      => array_sum( array_column( $per_form, 'unread' ) ),
            'inbox_total' => array_sum( array_column( $per_form, 'inbox_total' ) ),
            'spam_unread' => array_sum( array_column( $per_form, 'spam_unread' ) ),
            'spam_total'  => array_sum( array_column( $per_form, 'spam_total' ) ),
            'per_form'    => $per_form,
        ];
    }

    public static function api_fields_to_block_fields( array $raw_fields ) {
        return array_map( function ( $f ) {
            $type    = $f['type']                       ?? '';
            $rule    = $f['rule']                       ?? '';
            $vc      = $f['config']['validationConfig'] ?? [];
            $opts    = $f['config']['options']          ?? [];

            $ui_type = 'text';
            $options = '';

            if ( $type === 'Text' && $rule === 'Email' ) {
                $ui_type = 'email';
            } elseif ( $type === 'Text' && ( $opts['isTextarea'] ?? '' ) === 'true' ) {
                $ui_type = 'textarea';
            } elseif ( $type === 'Number' ) {
                $ui_type = 'number';
            } elseif ( $type === 'Boolean' ) {
                $ui_type = 'checkbox';
            } elseif ( $type === 'Enum' ) {
                $ui_type = 'select';
                $raw_opts = $opts['options'] ?? '';
                if ( is_string( $raw_opts ) ) {
                    $decoded = json_decode( $raw_opts, true );
                    if ( is_array( $decoded ) ) {
                        $options = implode( "\n", array_filter( $decoded, 'is_string' ) );
                    }
                } elseif ( is_array( $opts ) ) {
                    $options = implode( "\n", array_filter( $opts, 'is_string' ) );
                }
            } elseif ( $type === 'File' ) {
                $ui_type = 'file';
            } elseif ( $type === 'Date' ) {
                $ui_type = 'date';
            } elseif ( $type === 'Datetime' ) {
                $ui_type = 'datetime';
            }

            $max_files = (int) ( $opts['maxFiles'] ?? 1 );
            $accept    = '';
            if ( ! empty( $vc['extensions'] ) ) {
                $exts   = array_map( 'trim', explode( ',', $vc['extensions'] ) );
                $accept = implode( ', ', array_map( function ( $e ) { return '.' . ltrim( $e, '.' ); }, array_filter( $exts ) ) );
            }

            $rule_type = $vc['ruleType'] ?? '';
            $min_val   = '';
            $max_val   = '';

            if ( $rule_type === 'PositiveNumber' ) {
                $min_val = '0';
            } elseif ( $rule_type === 'NumberRange' ) {
                $min_val = $vc['min'] ?? '';
                $max_val = $vc['max'] ?? '';
            }

            return [
                'id'          => '',
                'uiType'      => $ui_type,
                'name'        => $f['name']     ?? '',
                'label'       => ucwords( str_replace( '_', ' ', $f['name'] ?? '' ) ),
                'placeholder' => '',
                'helpText'    => '',
                'required'    => ! empty( $f['required'] ),
                'sensitive'   => ( $f['sensitive'] ?? false ) === true,
                'options'     => $options,
                'minVal'      => $min_val,
                'maxVal'      => $max_val,
                'step'        => $vc['step']      ?? '',
                'minLength'   => $vc['minLength'] ?? '',
                'maxLength'   => $vc['maxLength'] ?? '',
                'pattern'     => '',
                'multiple'    => $max_files > 1,
                'accept'      => $accept,
            ];
        }, $raw_fields );
    }
}
