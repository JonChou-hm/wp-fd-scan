<?php
/**
 * Custom Tables
 *
 * @package     GamiPress\Custom_Tables
 * @author      GamiPress <contact@gamipress.com>, Ruben Garcia <rubengcdev@gmail.com>
 * @since       1.2.8
 */
// Exit if accessed directly
if( !defined( 'ABSPATH' ) ) exit;

// Custom Tables
require_once GAMIPRESS_DIR . 'includes/custom-tables/logs.php';
require_once GAMIPRESS_DIR . 'includes/custom-tables/user-earnings.php';
// Rest API
require_once GAMIPRESS_DIR . 'includes/api/logs.php';
require_once GAMIPRESS_DIR . 'includes/api/user-earnings.php';


/**
 * Register all GamiPress Custom DB Tables
 *
 * @since   1.2.8
 * @updated 1.4.3 User Earnings v2: Added the field title
 * @updated 1.4.7 Logs v2: Added the field trigger_type
 * @updated 1.5.1 Logs v3: Removed the field description and make type and trigger_type indexes
 *
 * @return void
 */
function gamipress_register_custom_tables() {

    // User Earnings Table
    ct_register_table( 'gamipress_user_earnings', array(
        'show_ui' => true,
        'show_in_rest' => true,
        'rest_base' => 'gamipress-user-earnings',
        'version' => 4,
        'global' => gamipress_is_network_wide_active(),
        'capability' => gamipress_get_manager_capability(),
        'supports' => array( 'meta' ),
        'views' => array(
            'list' => array(
                'parent_slug' => 'gamipress',
                'priority' => 10,
            ),
            'add' => false,
            'edit' => array(
                'show_in_menu' => false,
            ),
        ),
        'schema' => array(
            'user_earning_id' => array(
                'type' => 'bigint',
                'length' => '20',
                'auto_increment' => true,
                'primary_key' => true,
            ),
            'title' => array(
                'type' => 'text',
            ),
            'user_id' => array(
                'type' => 'bigint',
                'length' => '20',
                'key' => true,
            ),
            'post_id' => array(
                'type' => 'bigint',
                'length' => '20',
                'key' => true,
            ),
            'post_type' => array(
                'type' => 'varchar',
                'length' => '50',
            ),
            'points' => array(
                'type' => 'bigint',
            ),
            'points_type' => array(
                'type' => 'varchar',
                'length' => '50',
            ),
            'date' => array(
                'type' => 'datetime',
                'default' => '0000-00-00 00:00:00'
            )
        ),
    ) );

    // Logs Table
    ct_register_table( 'gamipress_logs', array(
        'show_ui' => true,
        'show_in_rest' => true,
        'rest_base' => 'gamipress-logs',
        'version' => 6,
        'global' => gamipress_is_network_wide_active(),
        'capability' => gamipress_get_manager_capability(),
        'supports' => array( 'meta' ),
        'views' => array(
            'list' => array(
                'parent_slug' => 'gamipress',
                'priority' => 10,
            ),
            'add' => false,
            'edit' => array(
                'show_in_menu' => false,
            ),
        ),
        'schema' => array(
            'log_id' => array(
                'type' => 'bigint',
                'length' => '20',
                'auto_increment' => true,
                'primary_key' => true,
            ),
            'title' => array(
                'type' => 'text',
            ),
            'type' => array(
                'type' => 'varchar',
                'length' => '50',
                'key' => true,
            ),
            'trigger_type' => array(
                'type' => 'varchar',
                'length' => '255',
                'key' => true,
            ),
            'access' => array(
                'type' => 'varchar',
                'length' => '50',
            ),
            'user_id' => array(
                'type' => 'bigint',
                'length' => '20',
                'key' => true,
            ),
            'points' => array(
                'type' => 'bigint',
                'length' => '20',
                'key' => true,
            ),
            'points_type' => array(
                'type' => 'varchar',
                'length' => '255',
                'key' => true,
            ),
            'date' => array(
                'type' => 'datetime',
                'default' => '0000-00-00 00:00:00',
            )
        ),
    ) );

}
add_action( 'ct_init', 'gamipress_register_custom_tables' );

/**
 * CT labels
 *
 * @since 1.0.0
 *
 * @param array $labels
 *
 * @return array
 */
function gamipress_custom_table_labels( $labels ) {
    return array_merge( $labels, array(
        // translators: %1$s: Singular
        'name' => '%1$s',
        // translators: %1$s: Singular
        'singular_name' => '%1$s',
        // translators: %2$s: Plural
        'plural_name' => '%2$s',
        'add_new' => __('Add New', 'gamipress'),
        // translators: %1$s: Singular
        'add_new_item' => __('Add New %1$s', 'gamipress'),
        // translators: %1$s: Singular
        'edit_item' => __('Edit %1$s', 'gamipress'),
        // translators: %1$s: Singular
        'new_item' => __('New %1$s', 'gamipress'),
        // translators: %1$s: Singular
        'view_item' => __('View %1$s', 'gamipress'),
        // translators: %2$s: Plural
        'view_items' => __('View %2$s', 'gamipress'),
        // translators: %2$s: Plural
        'search_items' => __( 'Search %2$s', 'gamipress' ),
        // translators: %2$s: Plural
        'not_found' => __( 'No %2$s found.', 'gamipress' ),
        // translators: %2$s: Plural
        'not_found_in_trash' => __( 'No %2$s found in Trash.', 'gamipress' ),
        // translators: %1$s: Singular
        'parent_item_colon' => __( 'Parent %1$s:', 'gamipress' ),
        // translators: %2$s: Plural
        'all_items' => __( 'All %2$s', 'gamipress' ),
        // translators: %1$s: Singular
        'archives' => __( '%1$s Archives', 'gamipress' ),
        // translators: %1$s: Singular
        'attributes' => __( '%1$s Attributes', 'gamipress' ),
        // translators: %1$s: Singular
        'insert_into_item' => __( 'Insert into %1$s', 'gamipress' ),
        // translators: %1$s: Singular
        'uploaded_to_this_item' => __( 'Uploaded to this %1$s', 'gamipress' ),
        'featured_image' => __( 'Featured Image', 'gamipress' ),
        'set_featured_image' => __( 'Set featured image', 'gamipress' ),
        'remove_featured_image' => __( 'Remove featured image', 'gamipress' ),
        'use_featured_image' => __( 'Use as featured image', 'gamipress' ),
        // translators: %2$s: Plural
        'filter_items_list' => __( 'Filter %2$s list', 'gamipress' ),
        // translators: %2$s: Plural
        'items_list_navigation' => __( '%2$s list navigation', 'gamipress' ),
        // translators: %2$s: Plural
        'items_list' => __( '%2$s list', 'gamipress' ),

        // -- COMMON --

        'add' => __('Add', 'gamipress'),
        'edit' => __('Edit', 'gamipress'),
        'update' => __('Update', 'gamipress'),
        'save' => __('Save', 'gamipress'),
        'save_changes' => __('Save Changes', 'gamipress'),
        'delete_permanently' => __('Delete Permanently', 'gamipress'),
        'undo' => __('Undo', 'gamipress'),
        'all' => __('All', 'gamipress'),
        /* translators: This is a comma-separated list of very common words that should be excluded from a search,
         * like a, an, and the. These are usually called "stopwords". You should not simply translate these individual
         * words into your language. Instead, look for and provide commonly accepted stopwords in your language.
         */
        'stopwords' => _x( 'about,an,are,as,at,be,by,com,for,from,how,in,is,it,of,on,or,that,the,this,to,was,what,when,where,who,will,with,www', 'Comma-separated list of search stopwords in your language', 'gamipress' ),
        'meta_name' => _x( 'Name', 'meta name', 'gamipress' ),
        'meta_value' => _x( 'Value', 'meta value', 'gamipress' ),
        'add_meta' => __( 'Add Custom Field', 'gamipress' ),
        'add_meta_title' => __( 'Add New Custom Field:', 'gamipress' ),
        'add_meta_select' => __( '&mdash; Select &mdash;', 'gamipress' ),
        'add_meta_enter_new' => __( 'Enter New', 'gamipress' ),
        'add_meta_cancel' => __( 'Cancel', 'gamipress' ),

        // -- VIEWS --

        // translators: %2$s: Plural
        'list_page_title' => '%2$s',
        // translators: %2$s: Plural
        'list_menu_title' => __( 'All %2$s', 'gamipress' ),
        'list_columns' => __( 'Columns', 'gamipress' ),
        'list_items_per_page' => __( 'Number of items per page:', 'gamipress' ),
        'list_pagination' => __( 'Pagination', 'gamipress' ),
        'list_show_more_details' => __( 'Show more details', 'gamipress' ),
        'add_page_title' => __( 'Add New', 'gamipress' ),
        'add_menu_title' => __( 'Add New', 'gamipress' ),
        // translators: %1$s: Singular
        'edit_page_title' => __( 'Edit %1$s', 'gamipress' ),
        // translators: %1$s: Singular
        'edit_menu_title' => __( 'Edit %1$s', 'gamipress' ),
        'edit_screen_elements' => __( 'Screen elements', 'gamipress' ),
        'edit_screen_elements_1' => __( 'Some screen elements can be shown or hidden by using the checkboxes.', 'gamipress' ),
        'edit_screen_elements_2' => __( 'Expand or collapse the elements by clicking on their headings, and arrange them by dragging their headings or by clicking on the up and down arrows.', 'gamipress' ),
        'edit_layout' => __( 'Layout', 'gamipress' ),


        // -- MESSAGES --

        'action_not_allowed' => __( 'Sorry, you are not allowed to perform this action.', 'gamipress'  ),
        'invalid_object_type' => __( 'Invalid object type.', 'gamipress' ),
        'invalid_object_id' => __( 'Invalid object ID.', 'gamipress' ),
        'invalid_ct_table' => __( 'Invalid CT Table object.', 'gamipress' ),
        'could_not_update_object' => __( 'Could not update object in the database.', 'gamipress' ),
        'could_not_create_draft' => __( 'Unable to create the draft item.', 'gamipress' ),
        // translators: %2$s: Plural
        'add_item_not_allowed' => __( 'Sorry, you are not allowed to add new %2$s.', 'gamipress' ),
        // translators: %1$s: Singular
        'edit_item_not_allowed' => __( 'Sorry, you are not allowed to edit this %1$s.', 'gamipress' ),
        // translators: %2$s: Plural
        'edit_items_not_allowed' => __( 'Sorry, you are not allowed to edit %2$s.', 'gamipress' ),
        // translators: %1$s: Singular
        'edit_item_deleted' => __( 'You attempted to edit a %1$s that doesn&#8217;t exist. Perhaps it was deleted?', 'gamipress' ),
        // translators: %1$s: Singular
        'delete_item_not_allowed' => __( 'Sorry, you are not allowed to delete this %1$s.', 'gamipress' ),
        // translators: %2$s: Plural
        'delete_items_not_allowed' => __( 'Sorry, you are not allowed to delete %2$s.', 'gamipress' ),
        // translators: %s: Singular
        'delete_item_confirm' => __( "Are you sure you want to delete this %s?\\n\\nClick \\'Cancel\\' to go back, \\'OK\\' to confirm the delete.", 'gamipress' ),

        // -- TEXTS --

        // translators: %s: Singular %d: ID
        'select_item' => __( 'Select %1$s #%2$d', 'gamipress' ),
        // translators: %s: Singular %d: ID
        'item_locked' => __( '&#8220;%1$s #%2$d&#8221; is locked', 'gamipress' ),

        // -- ERROR --

        // translators: %1$s: Singular
        'insert_error' => __( 'Could not insert %1$s into the database', 'gamipress' ),
        // translators: %s: Singular
        'update_error' => __( '%s could not be updated.', 'gamipress' ),
        // translators: %s: Singular
        'update_success' => __( '%s updated successfully.', 'gamipress' ),
        // translators: %1$s: Singular
        'delete_error' => __( 'The %1$s cannot be deleted.', 'gamipress' ),

        // -- REST API --

        'rest_id_desc' => __( 'Unique identifier for the object.', 'gamipress' ),
        'rest_offset_desc' => __( 'Offset the result set by a specific number of items.', 'gamipress' ),
        'rest_order_desc' => __( 'Order sort attribute ascending or descending.', 'gamipress' ),
        'rest_orderby_desc' => __( 'Sort collection by object attribute.', 'gamipress' ),
        'rest_force_desc' => __( 'Whether to bypass trash and force deletion.', 'gamipress' ),

        'rest_meta_database_error' => __( 'Could not update meta value in database.', 'gamipress' ),
        'rest_no_search_term_defined' => __( 'You need to define a search term to order by relevance.', 'gamipress' ),
        'rest_orderby_include_missing_include' => __( 'You need to define an include parameter to order by include.', 'gamipress' ),
        'rest_item_invalid_page_number' => __( 'The page number requested is larger than the number of pages available.', 'gamipress' ),
        'rest_item_invalid_id' => __( 'Invalid item ID.', 'gamipress' ),
        'rest_forbidden_context' => __( 'Sorry, you are not allowed to edit this item.', 'gamipress' ),
        'rest_item_exists' => __( 'Cannot create existing item.', 'gamipress' ),
        'rest_cannot_create' => __( 'Sorry, you are not allowed to create items as this user.', 'gamipress' ),
        'rest_cannot_edit' => __( 'Sorry, you are not allowed to edit this item.', 'gamipress' ),
        'rest_cannot_delete' => __( 'Sorry, you are not allowed to delete this item.', 'gamipress' ),
        'rest_user_cannot_delete' => __( 'Sorry, you are not allowed to delete this item.', 'gamipress' ),
        'rest_already_trashed' => __( 'The item has already been deleted.', 'gamipress' ),
    ) );
}
add_filter( 'ct_default_table_labels', 'gamipress_custom_table_labels' );

/**
 * CT parametrized labels
 *
 * @since 1.0.0
 *
 * @param array $labels
 *
 * @return array
 */
function gamipress_custom_table_parametrized_labels( $labels ) {
    return array_merge( $labels, array(
        // translators: %s: count
        'edit_columns_singular' => __( '%s column', 'gamipress' ),
        // translators: %s: count
        'edit_columns_plural' => __( '%s columns', 'gamipress' ),

        // translators: %s: field name
        'list_edit_field' => __( 'Edit &#8220;%s&#8221;', 'gamipress' ),

        /* translators: %s: custom field key */
        'rest_cannot_update_meta' => __( 'Sorry, you are not allowed to edit the %s custom field.', 'gamipress' ),
        /* translators: %s: force=true */
        'rest_trash_not_supported' => __( "The item does not support trashing. Set '%s' to delete.", 'gamipress' ),

        // translators: %s: count
        'bulk_added_singular' => __( '%s item added.', 'gamipress' ),
        // translators: %s: count
        'bulk_added_plural' => __( '%s items added.', 'gamipress' ),
        // translators: %s: count
        'bulk_updated_singular' => __( '%s item updated.', 'gamipress' ),
        // translators: %s: count
        'bulk_updated_plural' => __( '%s items updated.', 'gamipress' ),
        // translators: %s: count
        'bulk_locked_singular' => __( '%s item not updated, somebody is editing it.', 'gamipress' ),
        // translators: %s: count
        'bulk_locked_plural' => __( '%s items not updated, somebody is editing them.', 'gamipress' ),
        // translators: %s: count
        'bulk_deleted_singular' => __( '%s item permanently deleted.', 'gamipress' ),
        // translators: %s: count
        'bulk_deleted_plural' => __( '%s items permanently deleted.', 'gamipress' ),
        // translators: %s: count
        'bulk_trashed_singular' => __( '%s item moved to the Trash.', 'gamipress' ),
        // translators: %s: count
        'bulk_trashed_plural' => __( '%s items moved to the Trash.', 'gamipress' ),
        // translators: %s: count
        'bulk_untrashed_singular' => __( '%s item restored from the Trash.', 'gamipress' ),
        // translators: %s: count
        'bulk_untrashed_plural' => __( '%s items restored from the Trash.', 'gamipress' ),
    ) );
}
add_filter( 'ct_parametrized_table_labels', 'gamipress_custom_table_parametrized_labels' );

/**
 * Helper function to sanitize a query args array
 *
 * @since 1.0.0
 *
 * @param array     $query_args         The query args
 * @param array     $rules              The rules applied to each query arg entry
 *
 * @return array
 */
function gamipress_sanitize_query_args( $query_args, $rules ) {

    $sanitized_query_args = array();

    foreach( $rules as $field => $rule ) {

        if( ! isset( $query_args[$field] ) ) {
            continue;
        }

        // Parse type
        switch ( $rule['type'] ) {
            case 'string':
                $query_args[$field] = sanitize_text_field( $query_args[$field] );
                break;
            case 'integer':
            case 'int':
                $query_args[$field] = absint( $query_args[$field] );
                break;
            case 'bool':
            case 'boolean':
                $query_args[$field] = (bool)( $query_args[$field] );
                break;
            case 'array':
                if( ! is_array( $query_args[$field] ) ) {
                    $query_args[$field] = array( $query_args[$field] );
                }
                break;
        }

        // Parse sanitize
        if( isset( $rule['sanitize'] ) ) {

            switch ( $rule['sanitize'] ) {
                case 'sanitize_text_field':
                case 'text':
                    if( $rule['type'] === 'array' ) {
                        $query_args[$field] = array_map( 'sanitize_text_field', $query_args[$field] );
                    } else {
                        $query_args[$field] = sanitize_text_field( $query_args[$field] );
                    }
                    break;
                case 'integer':
                case 'int':
                case 'absint':
                    if( $rule['type'] === 'array' ) {
                        $query_args[$field] = array_map( 'absint', $query_args[$field] );
                    } else {
                        $query_args[$field] = absint( $query_args[$field] );
                    }
                    break;
                case 'uppercase':
                case 'strtoupper':
                    if( $rule['type'] === 'array' ) {
                        $query_args[$field] = array_map( 'strtoupper', $query_args[$field] );
                    } else {
                        $query_args[$field] = strtoupper( $query_args[$field] );
                    }
                    break;
                case 'lowercase':
                case 'strtolower':
                    if( $rule['type'] === 'array' ) {
                        $query_args[$field] = array_map( 'strtolower', $query_args[$field] );
                    } else {
                        $query_args[$field] = strtolower( $query_args[$field] );
                    }
                    break;
            }

        }

        // Parse allowed values
        if( isset( $rule['allowed_values'] ) ) {

            if( ! is_array( $rule['allowed_values'] ) ) {
                $rule['allowed_values'] = array( $rule['allowed_values'] );
            }

            if( $field === 'orderby' ) {
                $rule['allowed_values'][] = 'rand';
                $rule['allowed_values'][] = 'none';
            }

            switch ( $rule['type'] ) {
                case 'string':
                case 'integer':
                case 'int':
                    if( ! in_array( $query_args[$field], $rule['allowed_values'] ) ) {
                        $query_args[$field] = $rule['allowed_values'][0];
                    };
                    break;
                case 'array':
                    $only_allowed = array();
                    foreach( $query_args[$field] as $k => $v ) {

                        if( in_array( $v, $rule['allowed_values'] ) ) {
                            $only_allowed[$k] = $v;
                        };

                    }

                    $query_args[$field] = $only_allowed;
                    break;
            }

        }

        $sanitized_query_args[$field] = $query_args[$field];

    }

    return $sanitized_query_args;

}

/**
 * Sanitizes a list of SQL expressions for GROUP BY / ORDER BY.
 *
 * Allows: "user_id", "user_id, points_type", "DAY(l.date), YEAR(l.date)",
 * and with $allow_direction = true, also "date DESC, user_id ASC".
 *
 * @param string $input             Value received from the user.
 * @param array  $allowed_columns   Allowed columns (with or without aliases, e.g., 'user_id', 'l.date').
 * @param array  $allowed_functions Allowed functions (e.g., 'DAY', 'YEAR').
 * @param bool   $allow_direction   Allow ASC/DESC (for ORDER BY).
 *
 * @return string Safe string, or '' if something is invalid.
 */
function gamipress_sanitize_sql_expression_list( $input, $allowed_columns, $allowed_functions = array(), $allow_direction = false ) {

    if ( ! is_string( $input ) ) return '';

    $input = trim( $input );
    if ( $input === '' || strlen( $input ) > 255 ) return '';

    // Lowercase maps => canonical value
    $columns = array();
    foreach ( $allowed_columns as $column )
        $columns[ strtolower( $column ) ] = $column;

    $functions = array();
    foreach ( $allowed_functions as $function )
        $functions[ strtolower( $function ) ] = strtoupper( $function );

    // Divide by first level commas
    $parts = gamipress_split_top_level_commas( $input );

    if ( $parts === false || empty( $parts ) || count( $parts ) > 10 )
        return '';

    $safe = array();

    foreach ( $parts as $part ) {

        $part      = trim( $part );
        $direction = '';

        // Optional direction (ORDER BY only)
        if ( $allow_direction && preg_match( '/^(.+?)\s+(ASC|DESC)$/i', $part, $m ) ) {
            $part      = trim( $m[1] );
            $direction = ' ' . strtoupper( $m[2] );
        }

        // Validate expression recursively
        $expression = gamipress_validate_sql_expression( $part, $columns, $functions );

        // A single invalid element invalidates everything!
        if ( $expression === false ) return '';

        $safe[] = $expression . $direction;
    }

    return implode( ', ', $safe );
}

/**
 * Validates an expression: a column or FUNC( expression ).
 */
function gamipress_validate_sql_expression( $expr, $columns, $functions, $depth = 0 ) {

    // Nesting limit
    if ( $depth > 3 ) return false;

    $expr = trim( $expr );

    // Function: NAME( ... )
    if ( preg_match( '/^([A-Za-z_]+)\s*\((.*)\)$/s', $expr, $m ) ) {

        $function = strtolower( $m[1] );
        if ( ! isset( $functions[ $function ] ) ) return false;

        $inner = gamipress_validate_sql_expression( $m[2], $columns, $functions, $depth + 1 );
        if ( $inner === false ) return false;

        return $functions[ $function ] . '(' . $inner . ')';
    }

    // Column (with optional alias): identifier characters only
    if ( preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $expr ) ) {

        $key = strtolower( $expr );

        // Canonical value of the whitelist
        if ( isset( $columns[ $key ] ) ) return $columns[ $key ];
    }

    return false;
}

/**
 * Split by commas that are not inside parentheses.
 * Returns false if the parentheses are unbalanced.
 */
function gamipress_split_top_level_commas( $string ) {

    $parts = array();
    $depth = 0;
    $current = '';
    $length = strlen( $string );

    for ( $i = 0; $i < $length; $i++ ) {
        $char = $string[ $i ];

        if ( $char === '(' ) {
            $depth++;
        } elseif ( $char === ')' ) {
            $depth--;
            if ( $depth < 0 ) return false;
        }

        if ( $char === ',' && $depth === 0 ) {
            $parts[] = $current;
            $current = '';
            continue;
        }

        $current .= $char;
    }

    if ( $depth !== 0 ) return false;

    $parts[] = $current;

    return $parts;
}
