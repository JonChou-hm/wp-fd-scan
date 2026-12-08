<?php

/**
 * List-table language filter, term language column, and inline language controls
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Superglobal reads here are read-only request-parameter access (filter display/routing) with no state change; nonce verification does not apply.
/**
 * Whether the current screen is a list table for an enabled post type.
 *
 * @return bool
 */
function fluentor_is_multilingual_post_list_screen() {
    $screen = get_current_screen();
    if ( !$screen || $screen->base !== 'edit' ) {
        return false;
    }
    $post_type = ( $screen->post_type ? $screen->post_type : (( isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post' )) );
    return $post_type !== '' && in_array( $post_type, fluentor_get_multilingual_post_types(), true );
}

/**
 * Render the language filter dropdown above enabled post type list tables.
 *
 * @return void
 */
function fluentor_render_post_language_filter() {
    if ( !fluentor_is_multilingual_post_list_screen() || !current_user_can( 'manage_options' ) ) {
        return;
    }
    $selected = ( isset( $_GET['fluentor_language'] ) ? sanitize_key( wp_unslash( $_GET['fluentor_language'] ) ) : '' );
    ?>
    <select name="fluentor_language" id="fluentor-language-filter">
        <option value=""><?php 
    esc_html_e( 'All languages', 'fluentor' );
    ?></option>
        <?php 
    foreach ( fluentor_get_languages() as $language ) {
        ?>
            <option value="<?php 
        echo esc_attr( $language['code'] );
        ?>" <?php 
        selected( $selected, $language['code'] );
        ?>>
                <?php 
        echo esc_html( trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) ) );
        ?>
            </option>
        <?php 
    }
    ?>
    </select>
<?php 
}

add_action( 'restrict_manage_posts', 'fluentor_render_post_language_filter' );
/**
 * Apply the language filter to the main post list query.
 *
 * Posts that resolve to the default language via the fallback are included when
 * the default language is selected, so pre-existing content without an explicit
 * language meta row still matches the filter.
 *
 * @param WP_Query $query Query.
 * @return void
 */
function fluentor_filter_posts_by_language(  $query  ) {
    if ( !is_admin() || !$query->is_main_query() || empty( $_GET['fluentor_language'] ) ) {
        return;
    }
    $post_type = $query->get( 'post_type' );
    if ( is_array( $post_type ) ) {
        $post_type = ( isset( $post_type[0] ) ? $post_type[0] : '' );
    }
    if ( !is_string( $post_type ) || $post_type === '' || !in_array( $post_type, fluentor_get_multilingual_post_types(), true ) ) {
        return;
    }
    $language = sanitize_key( wp_unslash( $_GET['fluentor_language'] ) );
    if ( $language === '' || !fluentor_language_exists( $language ) ) {
        return;
    }
    // Filtering by post language requires a meta lookup on the list query.
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $meta_query = (array) $query->get( 'meta_query' );
    if ( $language === fluentor_get_default_language() ) {
        $meta_query[] = [
            'relation' => 'OR',
            [
                'key'     => FLUENTOR_POST_LANGUAGE_META,
                'value'   => $language,
                'compare' => '=',
            ],
            [
                'key'     => FLUENTOR_POST_LANGUAGE_META,
                'compare' => 'NOT EXISTS',
            ],
        ];
    } else {
        $meta_query[] = [
            'key'     => FLUENTOR_POST_LANGUAGE_META,
            'value'   => $language,
            'compare' => '=',
        ];
    }
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $query->set( 'meta_query', $meta_query );
}

add_action( 'parse_query', 'fluentor_filter_posts_by_language' );
/**
 * Render the language filter dropdown on the Media Library list table.
 *
 * @param string $post_type Post type being listed.
 * @return void
 */
function fluentor_render_media_language_filter(  $post_type  ) {
    if ( $post_type !== 'attachment' || !current_user_can( 'manage_options' ) ) {
        return;
    }
    $settings = fluentor_get_multilingual_settings();
    if ( empty( $settings['enable_media_translations'] ) ) {
        return;
    }
    $selected = ( isset( $_GET['fluentor_language'] ) ? sanitize_key( wp_unslash( $_GET['fluentor_language'] ) ) : '' );
    ?>
    <select name="fluentor_language" id="fluentor-language-filter">
        <option value=""><?php 
    esc_html_e( 'All languages', 'fluentor' );
    ?></option>
        <?php 
    foreach ( fluentor_get_languages() as $language ) {
        ?>
            <option value="<?php 
        echo esc_attr( $language['code'] );
        ?>" <?php 
        selected( $selected, $language['code'] );
        ?>>
                <?php 
        echo esc_html( trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) ) );
        ?>
            </option>
        <?php 
    }
    ?>
    </select>
<?php 
}

add_action( 'restrict_manage_posts', 'fluentor_render_media_language_filter' );
/**
 * Apply the language filter to the Media Library main query.
 *
 * @param WP_Query $query Query.
 * @return void
 */
function fluentor_filter_media_by_language(  $query  ) {
    if ( !is_admin() || !$query->is_main_query() || empty( $_GET['fluentor_language'] ) ) {
        return;
    }
    $post_type = $query->get( 'post_type' );
    if ( is_array( $post_type ) ) {
        $post_type = ( isset( $post_type[0] ) ? $post_type[0] : '' );
    }
    if ( $post_type !== 'attachment' ) {
        return;
    }
    $settings = fluentor_get_multilingual_settings();
    if ( empty( $settings['enable_media_translations'] ) ) {
        return;
    }
    $language = sanitize_key( wp_unslash( $_GET['fluentor_language'] ) );
    if ( $language === '' || !fluentor_language_exists( $language ) ) {
        return;
    }
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $meta_query = (array) $query->get( 'meta_query' );
    if ( $language === fluentor_get_default_language() ) {
        $meta_query[] = [
            'relation' => 'OR',
            [
                'key'     => FLUENTOR_POST_LANGUAGE_META,
                'value'   => $language,
                'compare' => '=',
            ],
            [
                'key'     => FLUENTOR_POST_LANGUAGE_META,
                'compare' => 'NOT EXISTS',
            ],
        ];
    } else {
        $meta_query[] = [
            'key'     => FLUENTOR_POST_LANGUAGE_META,
            'value'   => $language,
            'compare' => '=',
        ];
    }
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $query->set( 'meta_query', $meta_query );
}

add_action( 'parse_query', 'fluentor_filter_media_by_language' );
/**
 * Render an inline language selector for one post or term row.
 *
 * @param string $object_type post|term.
 * @param int    $object_id Object ID.
 * @param string $language_code Resolved language code.
 * @param string $current_label Display label for the current language.
 * @param bool   $is_explicit Whether the object stores an explicit language (as opposed to resolving to the default).
 * @return string
 */
function fluentor_render_inline_language_control(
    $object_type,
    $object_id,
    $language_code,
    $current_label,
    $is_explicit = false
) {
    if ( !current_user_can( 'manage_options' ) ) {
        return '<span class="fluentor-inline-language-current">' . esc_html( $current_label ) . '</span>';
    }
    $default_language = fluentor_get_default_language();
    $default_row = fluentor_get_language( $default_language );
    $default_label = ( $default_row ? trim( fluentor_get_flag_emoji( $default_row['flag'] ) . ' ' . fluentor_get_language_display_name( $default_row ) ) : strtoupper( $default_language ) );
    ob_start();
    ?>
    <span class="fluentor-inline-language-current"><?php 
    echo esc_html( $current_label );
    ?></span>
    <select class="fluentor-inline-language" data-object-type="<?php 
    echo esc_attr( $object_type );
    ?>" data-object-id="<?php 
    echo esc_attr( (string) $object_id );
    ?>" aria-label="<?php 
    esc_attr_e( 'Change language', 'fluentor' );
    ?>">
        <?php 
    /* translators: %s: name of the default language */
    ?>
        <option value="" <?php 
    selected( !$is_explicit );
    ?>><?php 
    /* translators: %s: name of the default language */
    echo esc_html( sprintf( __( 'Default (%s)', 'fluentor' ), $default_label ) );
    ?></option>
        <?php 
    foreach ( fluentor_get_languages() as $language ) {
        ?>
            <option value="<?php 
        echo esc_attr( $language['code'] );
        ?>" <?php 
        selected( $is_explicit && $language['code'] === $language_code );
        ?>>
                <?php 
        echo esc_html( trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) ) );
        ?>
            </option>
        <?php 
    }
    ?>
    </select>
<?php 
    return ob_get_clean();
}

/**
 * Add a Language column to enabled taxonomy term list tables.
 *
 * @param array $columns Columns.
 * @return array
 */
function fluentor_add_term_language_column(  $columns  ) {
    $columns['fluentor_language'] = __( 'Language', 'fluentor' );
    return $columns;
}

/**
 * Render the Language column for one term row.
 *
 * @param string $content Column content.
 * @param string $column_name Column name.
 * @param int    $term_id Term ID.
 * @return string
 */
function fluentor_render_term_language_column(  $content, $column_name, $term_id  ) {
    if ( $column_name !== 'fluentor_language' ) {
        return $content;
    }
    $term_id = (int) $term_id;
    if ( $term_id <= 0 ) {
        return $content;
    }
    $language_code = fluentor_get_term_language( $term_id );
    $language = fluentor_get_language( $language_code );
    $label = ( $language ? trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) . ' (' . $language_code . ')' ) : strtoupper( $language_code ) );
    $explicit = get_term_meta( $term_id, FLUENTOR_TERM_LANGUAGE_META, true );
    $is_explicit = $explicit !== '' && fluentor_language_exists( $explicit );
    if ( !$is_explicit ) {
        $label .= ' (' . __( 'default', 'fluentor' ) . ')';
    }
    return fluentor_render_inline_language_control(
        'term',
        $term_id,
        $language_code,
        $label,
        $is_explicit
    );
}

/**
 * Register Language columns for enabled taxonomies.
 *
 * @return void
 */
function fluentor_register_term_language_columns() {
    foreach ( fluentor_get_multilingual_taxonomies() as $taxonomy ) {
        add_filter( 'manage_edit-' . $taxonomy . '_columns', 'fluentor_add_term_language_column' );
        add_action(
            'manage_' . $taxonomy . '_custom_column',
            'fluentor_render_term_language_column',
            10,
            3
        );
    }
}

add_action( 'admin_init', 'fluentor_register_term_language_columns' );
/**
 * Render the language filter dropdown above enabled taxonomy term list tables.
 *
 * @param string $taxonomy Taxonomy being listed.
 * @return void
 */
function fluentor_render_term_language_filter(  $taxonomy  ) {
    if ( !current_user_can( 'manage_options' ) || !in_array( $taxonomy, fluentor_get_multilingual_taxonomies(), true ) ) {
        return;
    }
    $selected = ( isset( $_GET['fluentor_language'] ) ? sanitize_key( wp_unslash( $_GET['fluentor_language'] ) ) : '' );
    ?>
    <select name="fluentor_language" id="fluentor-language-filter">
        <option value=""><?php 
    esc_html_e( 'All languages', 'fluentor' );
    ?></option>
        <?php 
    foreach ( fluentor_get_languages() as $language ) {
        ?>
            <option value="<?php 
        echo esc_attr( $language['code'] );
        ?>" <?php 
        selected( $selected, $language['code'] );
        ?>>
                <?php 
        echo esc_html( trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) ) );
        ?>
            </option>
        <?php 
    }
    ?>
    </select>
<?php 
}

add_action( 'restrict_manage_terms', 'fluentor_render_term_language_filter' );
/**
 * Apply the language filter to the term list query on enabled taxonomies.
 *
 * Terms that resolve to the default language via the fallback are included when
 * the default language is selected, so pre-existing terms without an explicit
 * language meta row still match the filter.
 *
 * @param WP_Term_Query $term_query Term query.
 * @return void
 */
function fluentor_filter_terms_by_language(  $term_query  ) {
    if ( !is_admin() || empty( $_GET['fluentor_language'] ) ) {
        return;
    }
    $taxonomies = ( isset( $term_query->query_vars['taxonomy'] ) ? (array) $term_query->query_vars['taxonomy'] : [] );
    $taxonomies = array_values( array_filter( array_map( 'sanitize_key', $taxonomies ) ) );
    if ( empty( $taxonomies ) || empty( array_intersect( $taxonomies, fluentor_get_multilingual_taxonomies() ) ) ) {
        return;
    }
    $language = sanitize_key( wp_unslash( $_GET['fluentor_language'] ) );
    if ( $language === '' || !fluentor_language_exists( $language ) ) {
        return;
    }
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $meta_query = ( isset( $term_query->query_vars['meta_query'] ) ? (array) $term_query->query_vars['meta_query'] : [] );
    if ( $language === fluentor_get_default_language() ) {
        $meta_query[] = [
            'relation' => 'OR',
            [
                'key'     => FLUENTOR_TERM_LANGUAGE_META,
                'value'   => $language,
                'compare' => '=',
            ],
            [
                'key'     => FLUENTOR_TERM_LANGUAGE_META,
                'compare' => 'NOT EXISTS',
            ],
        ];
    } else {
        $meta_query[] = [
            'key'     => FLUENTOR_TERM_LANGUAGE_META,
            'value'   => $language,
            'compare' => '=',
        ];
    }
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $term_query->query_vars['meta_query'] = $meta_query;
}

add_action( 'parse_term_query', 'fluentor_filter_terms_by_language' );
/**
 * Add an Unlink action to enabled taxonomy term rows.
 *
 * Free feature — breaks the translation-group link between a term and its
 * sibling terms without deleting any of them.
 *
 * @param array  $actions Row actions.
 * @param object $term    Term object.
 * @return array
 */
function fluentor_add_term_row_unlink_action(  $actions, $term  ) {
    if ( !is_object( $term ) || empty( $term->taxonomy ) ) {
        return $actions;
    }
    if ( !in_array( $term->taxonomy, fluentor_get_multilingual_taxonomies(), true ) ) {
        return $actions;
    }
    $translations = fluentor_get_term_translations( $term->term_id, $term->taxonomy );
    if ( count( $translations ) < 2 ) {
        return $actions;
    }
    $actions['fluentor_unlink'] = '<a href="#" class="fluentor-term-unlink-action" data-term-id="' . esc_attr( (string) $term->term_id ) . '" data-taxonomy="' . esc_attr( $term->taxonomy ) . '">' . esc_html__( 'Unlink', 'fluentor' ) . '</a>';
    return $actions;
}

add_filter(
    'term_row_actions',
    'fluentor_add_term_row_unlink_action',
    20,
    2
);
/**
 * Persist an inline language change for one post or term over AJAX.
 *
 * @return void
 */
function fluentor_ajax_set_inline_language() {
    check_ajax_referer( 'fluentor_inline_language', 'nonce' );
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Sorry, you are not allowed to change languages.', 'fluentor' ),
        ], 403 );
    }
    $object_type = ( isset( $_POST['object_type'] ) ? sanitize_key( wp_unslash( $_POST['object_type'] ) ) : '' );
    $object_id = ( isset( $_POST['object_id'] ) ? absint( wp_unslash( $_POST['object_id'] ) ) : 0 );
    $language = ( isset( $_POST['language'] ) ? fluentor_sanitize_language_code( sanitize_text_field( wp_unslash( $_POST['language'] ) ) ) : '' );
    if ( !in_array( $object_type, ['post', 'term'], true ) || !$object_id ) {
        wp_send_json_error( [
            'message' => __( 'Invalid request.', 'fluentor' ),
        ], 400 );
    }
    if ( $language === '' ) {
        // Clear the explicit language so the object resolves to the site default.
        if ( $object_type === 'post' ) {
            delete_post_meta( $object_id, FLUENTOR_POST_LANGUAGE_META );
            if ( function_exists( 'fluentor_invalidate_translation_group_cache' ) ) {
                fluentor_invalidate_translation_group_cache( $object_id );
            }
        } else {
            delete_term_meta( $object_id, FLUENTOR_TERM_LANGUAGE_META );
        }
    } else {
        if ( !fluentor_language_exists( $language ) ) {
            wp_send_json_error( [
                'message' => __( 'Unknown language.', 'fluentor' ),
            ], 400 );
        }
        // Store the canonical code (e.g. en-CA) regardless of input casing.
        $resolved_language = fluentor_get_language( $language );
        $language = ( $resolved_language ? $resolved_language['code'] : $language );
        if ( $object_type === 'post' ) {
            fluentor_set_post_language( $object_id, $language );
        } else {
            fluentor_set_term_language( $object_id, $language );
        }
    }
    $resolved = ( $object_type === 'post' ? fluentor_get_post_language( $object_id ) : fluentor_get_term_language( $object_id ) );
    $language_row = fluentor_get_language( $resolved );
    $label = ( $language_row ? trim( fluentor_get_flag_emoji( $language_row['flag'] ) . ' ' . fluentor_get_language_display_name( $language_row ) . ' (' . $resolved . ')' ) : strtoupper( $resolved ) );
    if ( $language === '' ) {
        $label .= ' (' . __( 'default', 'fluentor' ) . ')';
    }
    wp_send_json_success( [
        'language' => $resolved,
        'label'    => $label,
    ] );
}

add_action( 'wp_ajax_fluentor_set_inline_language', 'fluentor_ajax_set_inline_language' );