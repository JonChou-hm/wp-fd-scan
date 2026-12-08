<?php
/**
 * UMEF_FieldMapper — free-plugin copy of UM_FieldMapper.
 * Resolves UM form field labels and decodes stored option keys to display labels.
 * All class/constant names are prefixed UMEF_ to avoid collision with Pro.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class UMEF_FieldMapper {

    const META_KEYS_CACHE_KEY       = 'umef_meta_keys';
    const META_KEYS_LIMIT_NOTICE_KEY = 'umef_meta_keys_limit';
    const FORM_FIELDS_CACHE_KEY     = 'umef_form_fields';

    private $excluded_keys = [
        'session_tokens', 'wp_capabilities', 'wp_user_level',
        'dismissed_wp_pointers', 'show_admin_bar_front', 'locale',
    ];

    private $keyed_option_field_types = [ 'select', 'multiselect', 'radio', 'checkbox' ];

    private $label_cache          = null;
    private $select_options_cache = null;
    private $form_fields_cache    = null;
    /** @var array<string, true> Meta keys where UM stores option keys instead of labels. */
    private $option_key_fields    = [];

    // ── Public API ──────────────────────────────────────────────────────────

    /**
     * Core user columns available for export (not stored as arbitrary usermeta).
     *
     * @return string[]
     */
    public static function get_core_columns() {
        return [
            'id',
            'user_login',
            'user_email',
            'display_name',
            'user_registered',
            'first_name',
            'last_name',
            'name',
            'role',
            'profile_photo',
        ];
    }

    /**
     * All columns the export UI and handlers may use.
     *
     * @return string[]
     */
    public function get_exportable_columns() {
        return array_values( array_unique( array_merge( self::get_core_columns(), $this->get_all_meta_keys() ) ) );
    }

    /**
     * Split meta keys into primary (UM/profile) vs advanced (technical) for the columns UI.
     * Core columns are excluded so they only appear under Basic Details.
     *
     * @param string[] $meta_keys
     * @return array{primary: string[], advanced: string[]}
     */
    public function partition_meta_keys_for_ui( array $meta_keys ) {
        $core_flip = array_flip( self::get_core_columns() );
        $primary   = [];
        $advanced  = [];

        foreach ( $meta_keys as $key ) {
            $key = (string) $key;
            if ( $key === '' || isset( $core_flip[ $key ] ) ) {
                continue;
            }
            if ( $this->is_advanced_meta_key( $key ) ) {
                $advanced[] = $key;
            } else {
                $primary[] = $key;
            }
        }

        return [
            'primary'  => array_values( $primary ),
            'advanced' => array_values( $advanced ),
        ];
    }

    /**
     * Technical / non-profile meta shown only after expanding Advanced fields.
     *
     * @param string $key
     * @return bool
     */
    public function is_advanced_meta_key( $key ) {
        $key = (string) $key;
        if ( $key === '' ) {
            return true;
        }

        if ( self::matches_advanced_meta_pattern( $key ) ) {
            return true;
        }

        $labels = $this->get_um_field_labels();
        if ( isset( $labels[ $key ] ) ) {
            return false;
        }

        if (
            function_exists( 'UM' )
            && UM()
            && method_exists( UM(), 'builtin' )
        ) {
            $um_builtin = UM()->builtin();
            if (
                is_object( $um_builtin )
                && isset( $um_builtin->all_user_fields )
                && is_array( $um_builtin->all_user_fields )
                && array_key_exists( $key, $um_builtin->all_user_fields )
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string $key
     * @return bool
     */
    public static function matches_advanced_meta_pattern( $key ) {
        $key = (string) $key;
        if ( $key === '' ) {
            return true;
        }

        $exact = [
            'admin_color',
            'rich_editing',
            'syntax_highlighting',
            'comment_shortcuts',
            'use_ssl',
            'show_welcome_panel',
            'locale',
            'show_admin_bar_front',
        ];
        if ( in_array( $key, $exact, true ) ) {
            return true;
        }

        $lower = strtolower( $key );
        if ( strpos( $lower, 'nonce' ) !== false || strpos( $lower, 'transient' ) !== false ) {
            return true;
        }

        $prefixes = [
            'metaboxhidden_',
            'meta-box-order_',
            'closedpostboxes_',
            'managenav-menus',
            'manageedit-',
            'nav_menu_',
            'screen_layout_',
            'edit_',
            'elementor',
            '_elementor',
            'dismissed_',
            'community-events',
            'wpseo_notice',
        ];
        foreach ( $prefixes as $prefix ) {
            if ( strpos( $lower, $prefix ) === 0 ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Columns that must not be written during import.
     *
     * @return string[]
     */
    public static function get_import_readonly_columns() {
        return [ 'name', 'profile_photo' ];
    }

    /**
     * WordPress user table / wp_insert_user fields supported on import.
     *
     * @return string[]
     */
    public static function get_userdata_field_keys() {
        return [
            'ID',
            'user_login',
            'user_pass',
            'user_email',
            'user_url',
            'user_nicename',
            'display_name',
            'user_registered',
            'first_name',
            'last_name',
            'nickname',
            'description',
            'role',
        ];
    }

    /**
     * All columns available for CSV import mapping.
     *
     * @return string[]
     */
    public function get_importable_columns() {
        $columns = array_values( array_unique( array_merge(
            self::get_core_columns(),
            $this->get_all_meta_keys(),
            [ 'account_status', 'user_pass' ]
        ) ) );

        $readonly = array_flip( self::get_import_readonly_columns() );
        $columns  = array_values( array_filter( $columns, function ( $key ) use ( $readonly ) {
            return ! isset( $readonly[ $key ] );
        } ) );

        $columns = apply_filters( 'umef_import_importable_columns', $columns );

        return array_values( array_unique( $columns ) );
    }

    /**
     * Reverse export normalization: display labels back to stored meta values.
     *
     * @param string $meta_key Field key.
     * @param mixed  $value    CSV cell value.
     * @return mixed
     */
    public function denormalize( $meta_key, $value ) {
        if ( ! is_scalar( $value ) ) {
            return $value;
        }

        $value = trim( (string) $value );
        if ( $value === '' ) {
            return '';
        }

        $options = $this->get_select_options_for_key( $meta_key );
        if ( empty( $options ) ) {
            return $value;
        }

        $stores_keys = $this->meta_stores_option_keys( $meta_key );

        if ( strpos( $value, ',' ) !== false ) {
            $parts        = array_map( 'trim', explode( ',', $value ) );
            $denormalized = [];
            foreach ( $parts as $part ) {
                if ( $part === '' ) {
                    continue;
                }
                $denormalized[] = $this->denormalize_option_value( $options, $part, $stores_keys );
            }
            return $denormalized;
        }

        return $this->denormalize_option_value( $options, $value, $stores_keys );
    }

    /**
     * @param array<string, string> $options
     * @param string                $value
     * @param bool                  $stores_keys Whether UM stores option keys (not labels).
     * @return string
     */
    private function denormalize_option_value( array $options, $value, $stores_keys ) {
        if ( $stores_keys ) {
            if ( array_key_exists( $value, $options ) ) {
                return $value;
            }

            $flipped = array_flip( $options );
            if ( array_key_exists( $value, $flipped ) ) {
                return (string) $flipped[ $value ];
            }

            return $value;
        }

        // Standard UM select/radio/checkbox: the stored value is the option label.
        if ( in_array( $value, $options, true ) ) {
            return $value;
        }

        // Recover a previous import that stored the numeric list index (0, 1, 2…).
        if ( array_key_exists( $value, $options ) && $this->is_numeric_option_key( $value ) ) {
            return $options[ $value ];
        }

        return $value;
    }

    /**
     * @param string $meta_key
     * @return bool
     */
    private function meta_stores_option_keys( $meta_key ) {
        $this->get_select_options_map();
        return ! empty( $this->option_key_fields[ (string) $meta_key ] );
    }

    /**
     * @param mixed $key
     * @return bool
     */
    private function is_numeric_option_key( $key ) {
        return is_int( $key ) || ( is_string( $key ) && $key !== '' && ctype_digit( $key ) );
    }

    public function get_all_meta_keys() {
        global $wpdb;
        $keys = get_transient( self::META_KEYS_CACHE_KEY );
        if ( false === $keys ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $keys = $wpdb->get_col( "
                SELECT DISTINCT meta_key
                FROM {$wpdb->usermeta}
                WHERE (
                    meta_key NOT LIKE '\\_%'
                    OR meta_key = '_um_last_login'
                )
                AND meta_key NOT LIKE 'wp_%'
                AND meta_key NOT LIKE 'session_%'
                LIMIT 2000
            " );
            if ( (int) $wpdb->num_rows >= 2000 ) {
                set_transient( self::META_KEYS_LIMIT_NOTICE_KEY, 1, DAY_IN_SECONDS );
            } else {
                delete_transient( self::META_KEYS_LIMIT_NOTICE_KEY );
            }
            set_transient( self::META_KEYS_CACHE_KEY, $keys, DAY_IN_SECONDS );
        }
        return array_filter( $keys, function( $key ) {
            if ( in_array( $key, $this->excluded_keys, true ) ) return false;
            if ( strpos( $key, 'wp_' ) === 0 ) return false;
            return true;
        } );
    }

    public static function clear_meta_keys_cache() {
        delete_transient( self::META_KEYS_CACHE_KEY );
        delete_transient( self::META_KEYS_LIMIT_NOTICE_KEY );
        delete_transient( self::FORM_FIELDS_CACHE_KEY );
    }

    public static function meta_keys_limit_reached() {
        return (bool) get_transient( self::META_KEYS_LIMIT_NOTICE_KEY );
    }

    public function get_label( $meta_key ) {
        $labels = $this->get_um_field_labels();
        return $labels[ $meta_key ] ?? ucwords( str_replace( [ '_', '-' ], ' ', $meta_key ) );
    }

    public function map( $user_id, $selected_fields = [] ) {
        $user = get_userdata( $user_id );
        if ( ! $user ) return [];
        $raw_meta = get_user_meta( $user_id );
        $meta = is_array( $raw_meta ) ? array_map(function($arr) {
            return is_array($arr) ? ($arr[0] ?? '') : $arr;
        }, $raw_meta) : [];

        $data = [
            'id'              => $user_id,
            'user_login'      => $user->user_login,
            'display_name'    => $user->display_name,
            'user_registered' => $user->user_registered,
            'user_email'      => $user->user_email,
            'email'           => $user->user_email,
            'first_name'      => $meta['first_name'] ?? '',
            'last_name'       => $meta['last_name']  ?? '',
            'name'            => trim( ( $meta['first_name'] ?? '' ) . ' ' . ( $meta['last_name'] ?? '' ) ),
            'role'            => implode( ',', $user->roles ),
        ];

        $protected = [ 'id','user_login','user_registered','display_name','user_email',
                        'email','first_name','last_name','name','role','profile_photo' ];

        foreach ( $selected_fields as $field ) {
            if ( in_array( $field, $protected, true ) ) {
                if ( $field === 'profile_photo' ) {
                    $raw = $meta['profile_photo'] ?? '';
                    $data['profile_photo'] = ( $raw !== '' && function_exists( 'um_get_user_avatar_url' ) )
                        ? um_get_user_avatar_url( $user_id ) : '';
                }
                continue;
            }
            $data[ $field ] = isset( $meta[ $field ] ) && $meta[ $field ] !== ''
                ? $this->normalize( $field, $meta[ $field ] ) : '';
        }

        return $data;
    }

    public function get_select_options_for_key( $meta_key ) {
        return ( $this->get_select_options_map() )[ $meta_key ] ?? [];
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    private function get_um_field_labels() {
        if ( $this->label_cache !== null ) return $this->label_cache;

        $labels = $this->default_labels();

        if ( function_exists( 'UM' ) && UM() && method_exists( UM(), 'builtin' ) ) {
            $um_builtin = UM()->builtin();
            if ( is_object( $um_builtin ) && isset( $um_builtin->all_user_fields ) && is_array( $um_builtin->all_user_fields ) ) {
            foreach ( $um_builtin->all_user_fields as $field ) {
                if ( ! is_array( $field ) ) continue;
                $key   = $field['metakey'] ?? '';
                $title = $field['title']   ?? '';
                if ( $key !== '' && $title !== '' ) $labels[ $key ] = $title;
            }
            }
        }

        foreach ( $this->get_um_form_fields() as $field ) {
            if ( ! is_array( $field ) ) continue;
            $key   = $field['metakey'] ?? '';
            $title = $field['title']   ?? '';
            if ( $key !== '' && $title !== '' ) $labels[ $key ] = $title;
        }

        $normalized = [];
        foreach ( $labels as $key => $label ) {
            if ( ! is_string( $key ) || $key === '' ) continue;
            $clean_label = trim( wp_strip_all_tags( $label ) );
            if ( $clean_label === '' ) continue;
            $normalized[ trim( $key ) ] = $clean_label;
        }

        $this->label_cache = apply_filters( 'umef_field_labels', $normalized );
        return $this->label_cache;
    }

    private function default_labels() {
        return [
            'id'                 => 'ID',
            'name'               => 'Name',
            'role'               => 'Role',
            'email'              => 'Email',
            'user_login'         => 'Username',
            'user_registered'    => 'Registered Date',
            'display_name'       => 'Display Name',
            'first_name'         => 'First Name',
            'last_name'          => 'Last Name',
            'user_email'         => 'Email',
            'phone_number'       => 'Phone Number',
            'profile_photo'      => 'Profile Photo',
            '_um_last_login'     => 'Last Login',
            'account_status'     => 'Account Status',
            '_um_account_status' => 'Account Status',
        ];
    }

    private function normalize( $meta_key, $value ) {
        if ( is_serialized( $value ) ) $value = maybe_unserialize( $value );
        $options = $this->get_select_options_for_key( $meta_key );
        if ( is_array( $value ) ) {
            return implode( ', ', array_map( fn( $item ) => $this->map_option_value( $options, $item ), $value ) );
        }
        return $this->map_option_value( $options, $value );
    }

    private function map_option_value( $options, $value ) {
        if ( ! is_array( $options ) || empty( $options ) ) return is_scalar( $value ) ? $value : '';
        if ( ! is_scalar( $value ) ) return '';
        $lookup = (string) $value;
        return array_key_exists( $lookup, $options ) ? $options[ $lookup ] : $value;
    }

    private function get_select_options_map() {
        if ( $this->select_options_cache !== null ) return $this->select_options_cache;
        $map = [];
        $this->option_key_fields = [];
        if ( function_exists( 'UM' ) && UM() && method_exists( UM(), 'builtin' ) ) {
            $um_builtin = UM()->builtin();
            if ( is_object( $um_builtin ) && isset( $um_builtin->all_user_fields ) && is_array( $um_builtin->all_user_fields ) ) {
                foreach ( $um_builtin->all_user_fields as $field ) {
                    $this->collect_field_options( $map, $field );
                }
            }
        }
        foreach ( $this->get_um_form_fields() as $field ) $this->collect_field_options( $map, $field );
        $this->select_options_cache = apply_filters( 'umef_select_options_map', $map );
        return $this->select_options_cache;
    }

    private function get_um_form_fields(): array {
        if ( $this->form_fields_cache !== null ) return $this->form_fields_cache;
        $cached = get_transient( self::FORM_FIELDS_CACHE_KEY );
        if ( $cached !== false && is_array( $cached ) ) {
            $this->form_fields_cache = $cached;
            return $cached;
        }
        $forms  = get_posts( [ 'post_type' => 'um_form', 'numberposts' => -1, 'post_status' => 'any' ] );
        $fields = [];
        foreach ( $forms as $form ) {
            $ff = get_post_meta( $form->ID, '_um_custom_fields', true );
            if ( is_array( $ff ) ) $fields = array_merge( $fields, array_values( $ff ) );
        }
        $this->form_fields_cache = $fields;
        set_transient( self::FORM_FIELDS_CACHE_KEY, $fields, 12 * HOUR_IN_SECONDS );
        return $fields;
    }

    private function collect_field_options( array &$map, $field ) {
        if ( ! is_array( $field ) ) return;
        $key  = $field['metakey'] ?? '';
        $type = $field['type']    ?? '';
        if ( $key === '' || ! in_array( $type, $this->keyed_option_field_types, true ) ) return;
        $options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : [];
        if ( empty( $options ) ) return;
        $normalized = [];
        foreach ( $options as $k => $label ) {
            if ( ! is_scalar( $label ) ) continue;
            $normalized[ (string) $k ] = wp_strip_all_tags( (string) $label );
        }
        if ( empty( $normalized ) ) return;
        $map[ $key ] = $normalized;
        if ( $this->field_stores_option_keys( $field ) ) {
            $this->option_key_fields[ $key ] = true;
        } else {
            unset( $this->option_key_fields[ $key ] );
        }
    }

    /**
     * UM stores the option label for normal select/radio/checkbox fields.
     * It stores the option key only when options-pair mode is on (callbacks, roles).
     *
     * @param array $field
     * @return bool
     */
    private function field_stores_option_keys( array $field ) {
        if ( ! empty( $field['custom_dropdown_options_source'] ) ) {
            return true;
        }

        $option_pairs = apply_filters( 'um_select_options_pair', null, $field );
        if ( $option_pairs ) {
            return true;
        }

        $metakey = (string) ( $field['metakey'] ?? '' );
        return in_array( $metakey, [ 'role', 'role_select', 'role_radio' ], true );
    }
}
