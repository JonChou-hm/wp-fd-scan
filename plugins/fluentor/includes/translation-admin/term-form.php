<?php

/**
 * Multilingual fields on taxonomy term add/edit forms
 *
 * Adds a language picker, a link-to-existing-translation picker, and an AI
 * translate control to the standard Category/Tag add & edit screens, closing
 * the gap between the term list-table (which already has a Language column and
 * a per-term Translate action) and the forms themselves.
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Superglobal reads in this file are read-only request-parameter access for term form fields; state changes are protected by the parent form's nonce checks.
/**
 * Register term-form fields and save hooks for enabled taxonomies.
 *
 * @return void
 */
function fluentor_register_term_form_multilingual_fields() {
    foreach ( fluentor_get_multilingual_taxonomies() as $taxonomy ) {
        if ( !taxonomy_exists( $taxonomy ) ) {
            continue;
        }
        add_action(
            $taxonomy . '_add_form_fields',
            'fluentor_render_term_add_language_field',
            10,
            1
        );
        add_action(
            $taxonomy . '_edit_form_fields',
            'fluentor_render_term_edit_multilingual_fields',
            10,
            2
        );
        add_action(
            'created_' . $taxonomy,
            'fluentor_save_term_form_multilingual_fields',
            10,
            2
        );
        add_action(
            'edited_' . $taxonomy,
            'fluentor_save_term_form_multilingual_fields',
            10,
            2
        );
    }
}

add_action( 'admin_init', 'fluentor_register_term_form_multilingual_fields' );
/**
 * Return the language <option> markup for the term forms.
 *
 * @param string $current_language Current term language code.
 * @param bool   $include_default  Whether to include a "Default" (clear) option.
 * @param string $exclude_language Language to exclude (e.g. the current term language for a target picker).
 * @return string
 */
function fluentor_get_term_form_language_options(  $current_language, $include_default = true, $exclude_language = ''  ) {
    $default_language = fluentor_get_default_language();
    $default_row = fluentor_get_language( $default_language );
    $default_label = ( $default_row ? trim( fluentor_get_flag_emoji( $default_row['flag'] ) . ' ' . fluentor_get_language_display_name( $default_row ) ) : strtoupper( $default_language ) );
    $options = '';
    if ( $include_default ) {
        /* translators: %s: name of the default language */
        $options .= '<option value=""' . selected( $current_language === '', true, false ) . '>' . esc_html( sprintf( __( 'Default (%s)', 'fluentor' ), $default_label ) ) . '</option>';
    }
    foreach ( fluentor_get_languages() as $language ) {
        if ( $exclude_language !== '' && $language['code'] === $exclude_language ) {
            continue;
        }
        $selected = $current_language !== '' && $language['code'] === $current_language;
        $options .= '<option value="' . esc_attr( $language['code'] ) . '"' . selected( $selected, true, false ) . '>' . esc_html( trim( fluentor_get_flag_emoji( $language['flag'] ) . ' ' . fluentor_get_language_display_name( $language ) . ' (' . $language['code'] . ')' ) ) . '</option>';
    }
    return $options;
}

/**
 * Allowed HTML for the term form language <option> markup.
 *
 * The option values/labels are escaped inside the helper; this allowlist lets
 * the returned markup pass through wp_kses() at the call sites.
 *
 * @return array
 */
function fluentor_get_term_form_language_options_allowed_html() {
    return [
        'option' => [
            'value'    => true,
            'selected' => true,
            'disabled' => true,
        ],
    ];
}

/**
 * Render the multilingual fields on the "Add New Term" form.
 *
 * The term does not exist yet, so the language is saved on creation and the
 * link/translate choices are carried through hidden fields.
 *
 * @param string $taxonomy Taxonomy slug.
 * @return void
 */
function fluentor_render_term_add_language_field(  $taxonomy  ) {
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <div class="form-field fluentor-term-language-field">
        <?php 
    wp_nonce_field( 'fluentor_term_form', 'fluentor_term_form_nonce' );
    ?>
        <label for="fluentor-term-language"><?php 
    esc_html_e( 'Language', 'fluentor' );
    ?></label>
        <select name="fluentor_term_language" id="fluentor-term-language">
            <?php 
    echo wp_kses( fluentor_get_term_form_language_options( '', true ), fluentor_get_term_form_language_options_allowed_html() );
    ?>
        </select>
        <p class="description"><?php 
    esc_html_e( 'The language this term belongs to. Terms without an explicit language resolve to the site default.', 'fluentor' );
    ?></p>
    </div>

    <div class="form-field fluentor-term-link-field">
        <label><?php 
    esc_html_e( 'Link as a translation of an existing term', 'fluentor' );
    ?></label>
        <div class="fluentor-term-link-search-row">
            <select class="fluentor-term-link-language">
                <option value=""><?php 
    esc_html_e( 'Select language…', 'fluentor' );
    ?></option>
                <?php 
    echo wp_kses( fluentor_get_term_form_language_options( '', false ), fluentor_get_term_form_language_options_allowed_html() );
    ?>
            </select>
            <input type="search" class="fluentor-term-link-search" placeholder="<?php 
    esc_attr_e( 'Search existing terms…', 'fluentor' );
    ?>" autocomplete="off">
            <button type="button" class="button fluentor-term-link-search-button"><?php 
    esc_html_e( 'Search', 'fluentor' );
    ?></button>
        </div>
        <div class="fluentor-term-link-results" hidden></div>
        <input type="hidden" name="fluentor_term_link_existing_id" value="">
        <input type="hidden" name="fluentor_term_link_existing_language" value="">
        <p class="description"><?php 
    esc_html_e( 'When this term is created, it will be linked as the translation of the selected term.', 'fluentor' );
    ?></p>
    </div>

    <?php 
}

/**
 * Render the multilingual fields on the "Edit Term" form.
 *
 * @param WP_Term $term Term being edited.
 * @param string  $taxonomy Taxonomy slug.
 * @return void
 */
function fluentor_render_term_edit_multilingual_fields(  $term, $taxonomy  ) {
    if ( !$term instanceof WP_Term || !current_user_can( 'manage_options' ) ) {
        return;
    }
    $explicit = get_term_meta( $term->term_id, FLUENTOR_TERM_LANGUAGE_META, true );
    $current_language = ( fluentor_language_exists( $explicit ) ? fluentor_get_term_language( $term->term_id ) : '' );
    $translations = fluentor_get_term_translations( $term->term_id, $taxonomy );
    $source_language = fluentor_get_term_language( $term->term_id );
    ?>
    <tr class="form-field fluentor-term-language-field">
        <th scope="row"><label for="fluentor-term-language"><?php 
    esc_html_e( 'Language', 'fluentor' );
    ?></label></th>
        <td>
            <select name="fluentor_term_language" id="fluentor-term-language">
                <?php 
    echo wp_kses( fluentor_get_term_form_language_options( $current_language, true ), fluentor_get_term_form_language_options_allowed_html() );
    ?>
            </select>
            <p class="description"><?php 
    esc_html_e( 'The language this term belongs to. Clearing it makes the term resolve to the site default.', 'fluentor' );
    ?></p>
        </td>
    </tr>

    <tr class="form-field fluentor-term-translations-field">
        <th scope="row"><?php 
    esc_html_e( 'Translations', 'fluentor' );
    ?></th>
        <td>
            <?php 
    wp_nonce_field( 'fluentor_term_form', 'fluentor_term_form_nonce' );
    ?>
            <div class="fluentor-term-translations-list">
                <?php 
    $has_linked = false;
    foreach ( $translations as $language_code => $linked_term_id ) {
        if ( (int) $linked_term_id === (int) $term->term_id || $language_code === $source_language ) {
            continue;
        }
        $has_linked = true;
        $linked_term = get_term( (int) $linked_term_id );
        if ( !$linked_term instanceof WP_Term ) {
            continue;
        }
        $language_data = fluentor_get_language( $language_code );
        $flag = ( !empty( $language_data['flag'] ) && function_exists( 'fluentor_get_flag_emoji' ) ? fluentor_get_flag_emoji( $language_data['flag'] ) : '' );
        $edit_link = get_edit_term_link( (int) $linked_term_id, $taxonomy );
        echo '<div class="fluentor-term-translation-row">' . '<span class="fluentor-term-translation-flag">' . esc_html( $flag ) . '</span> ' . '<a href="' . esc_url( $edit_link ) . '">' . esc_html( $linked_term->name ) . '</a>' . ' <span class="fluentor-term-translation-lang">(' . esc_html( strtoupper( $language_code ) ) . ')</span>' . ' <button type="button" class="button button-small fluentor-term-unlink-button" data-term-id="' . esc_attr( (string) $linked_term_id ) . '" data-taxonomy="' . esc_attr( $taxonomy ) . '" aria-label="' . esc_attr__( 'Unlink this translation', 'fluentor' ) . '">' . esc_html__( 'Unlink', 'fluentor' ) . '</button>' . '</div>';
    }
    if ( !$has_linked ) {
        echo '<p class="description">' . esc_html__( 'No translations are linked to this term yet.', 'fluentor' ) . '</p>';
    }
    ?>
            </div>

            <div class="fluentor-term-link-field" data-term-id="<?php 
    echo esc_attr( (string) $term->term_id );
    ?>" data-taxonomy="<?php 
    echo esc_attr( $taxonomy );
    ?>">
                <label><?php 
    esc_html_e( 'Link an existing term as a translation', 'fluentor' );
    ?></label>
                <div class="fluentor-term-link-search-row">
                    <select class="fluentor-term-link-language">
                        <option value=""><?php 
    esc_html_e( 'Select language…', 'fluentor' );
    ?></option>
                        <?php 
    echo wp_kses( fluentor_get_term_form_language_options( '', false ), fluentor_get_term_form_language_options_allowed_html() );
    ?>
                    </select>
                    <input type="search" class="fluentor-term-link-search" placeholder="<?php 
    esc_attr_e( 'Search existing terms…', 'fluentor' );
    ?>" autocomplete="off">
                    <button type="button" class="button fluentor-term-link-search-button"><?php 
    esc_html_e( 'Search', 'fluentor' );
    ?></button>
                </div>
                <div class="fluentor-term-link-results" hidden></div>
                <p class="description"><?php 
    esc_html_e( 'Select a result to link it as this term’s translation. Linking requires the two terms to be in different languages.', 'fluentor' );
    ?></p>
            </div>

            <?php 
    ?>
        </td>
    </tr>
<?php 
}

/**
 * Persist the term form multilingual fields.
 *
 * Runs on created_{$taxonomy} and edited_{$taxonomy}.
 *
 * @param int    $term_id Term ID.
 * @param int    $tt_id   Term taxonomy ID.
 * @return void
 */
function fluentor_save_term_form_multilingual_fields(  $term_id, $tt_id  ) {
    $term_id = (int) $term_id;
    if ( $term_id <= 0 || !current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( !isset( $_POST['fluentor_term_form_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fluentor_term_form_nonce'] ) ), 'fluentor_term_form' ) ) {
        return;
    }
    // Language picker.
    if ( isset( $_POST['fluentor_term_language'] ) ) {
        $language = fluentor_sanitize_language_code( sanitize_text_field( wp_unslash( $_POST['fluentor_term_language'] ) ) );
        if ( $language === '' ) {
            delete_term_meta( $term_id, FLUENTOR_TERM_LANGUAGE_META );
        } elseif ( fluentor_language_exists( $language ) ) {
            $resolved = fluentor_get_language( $language );
            fluentor_set_term_language( $term_id, ( $resolved ? $resolved['code'] : $language ) );
        }
    }
    // Link-as-translation choice made on the add form (term did not exist yet).
    $existing_id = ( isset( $_POST['fluentor_term_link_existing_id'] ) ? absint( wp_unslash( $_POST['fluentor_term_link_existing_id'] ) ) : 0 );
    $existing_language = ( isset( $_POST['fluentor_term_link_existing_language'] ) ? fluentor_sanitize_language_code( sanitize_text_field( wp_unslash( $_POST['fluentor_term_link_existing_language'] ) ) ) : '' );
    if ( $existing_id > 0 && $existing_id !== $term_id && fluentor_language_exists( $existing_language ) ) {
        $new_language = fluentor_get_term_language( $term_id );
        if ( $existing_language !== $new_language ) {
            fluentor_link_term_translations( [
                $existing_language => $existing_id,
                $new_language      => $term_id,
            ] );
            if ( function_exists( 'fluentor_add_debug_log' ) ) {
                fluentor_add_debug_log( 'Linked newly created term to an existing translation.', 'INFO', [
                    'term_id'           => $term_id,
                    'existing_term_id'  => $existing_id,
                    'existing_language' => $existing_language,
                    'new_language'      => $new_language,
                ] );
            }
        }
    }
    // Translate-after-creating choice (Pro).
    if ( !empty( $_POST['fluentor_term_translate_after_create'] ) && function_exists( 'fluentor_translate_term_to_language' ) ) {
        $target_language = fluentor_sanitize_language_code( sanitize_text_field( wp_unslash( $_POST['fluentor_term_translate_after_create'] ) ) );
        if ( fluentor_language_exists( $target_language ) && $target_language !== fluentor_get_term_language( $term_id ) ) {
            $result = fluentor_translate_term_to_language( $term_id, $target_language );
            if ( is_wp_error( $result ) && function_exists( 'fluentor_add_debug_log' ) ) {
                fluentor_add_debug_log( 'Translate-after-creating term failed.', 'ERROR', [
                    'term_id'         => $term_id,
                    'target_language' => $target_language,
                    'error'           => $result->get_error_message(),
                ] );
            }
        }
    }
}

/**
 * Search existing terms that can be linked as translation counterparts.
 *
 * @return void
 */
function fluentor_handle_term_counterpart_search_ajax() {
    $term_id = ( isset( $_POST['term_id'] ) ? absint( wp_unslash( $_POST['term_id'] ) ) : 0 );
    $taxonomy = ( isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '' );
    $target_language = ( isset( $_POST['target_language'] ) ? fluentor_resolve_language_code( sanitize_text_field( wp_unslash( $_POST['target_language'] ) ) ) : '' );
    $search = ( isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '' );
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Sorry, you are not allowed to search terms.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_manage', 'nonce' );
    if ( !taxonomy_exists( $taxonomy ) || !fluentor_language_exists( $target_language ) ) {
        wp_send_json_error( [
            'message' => __( 'Select a valid taxonomy and language before searching.', 'fluentor' ),
        ], 400 );
    }
    $items = fluentor_get_term_counterpart_candidates(
        $term_id,
        $taxonomy,
        $target_language,
        $search
    );
    wp_send_json_success( [
        'items' => $items,
    ] );
}

add_action( 'wp_ajax_fluentor_search_term_counterparts', 'fluentor_handle_term_counterpart_search_ajax' );
/**
 * Return existing terms that can be linked as translation counterparts.
 *
 * @param int    $term_id Current term ID (0 when creating).
 * @param string $taxonomy Taxonomy.
 * @param string $target_language Target language.
 * @param string $search Optional name search.
 * @param int    $limit Max results.
 * @return array
 */
function fluentor_get_term_counterpart_candidates(
    $term_id,
    $taxonomy,
    $target_language,
    $search = '',
    $limit = 20
) {
    $term_id = (int) $term_id;
    $taxonomy = sanitize_key( (string) $taxonomy );
    $target_language = sanitize_key( (string) $target_language );
    $search = sanitize_text_field( (string) $search );
    $limit = max( 1, min( 50, (int) $limit ) );
    if ( !taxonomy_exists( $taxonomy ) || !fluentor_language_exists( $target_language ) ) {
        return [];
    }
    $current_translations = ( $term_id ? fluentor_get_term_translations( $term_id, $taxonomy ) : [] );
    $exclude = array_values( array_unique( array_filter( array_merge( [$term_id], array_map( 'intval', $current_translations ) ) ) ) );
    $args = [
        'taxonomy'        => $taxonomy,
        'hide_empty'      => false,
        'number'          => $limit,
        'orderby'         => 'name',
        'order'           => 'ASC',
        'suppress_filter' => true,
    ];
    if ( $search !== '' ) {
        $args['search'] = $search;
        $args['search_columns'] = ['name', 'slug'];
    }
    $terms = get_terms( $args );
    if ( is_wp_error( $terms ) ) {
        return [];
    }
    $items = [];
    foreach ( $terms as $candidate ) {
        if ( in_array( (int) $candidate->term_id, $exclude, true ) ) {
            continue;
        }
        $candidate_language = fluentor_get_term_language( $candidate->term_id );
        if ( $candidate_language !== $target_language ) {
            continue;
        }
        $language_data = fluentor_get_language( $target_language );
        $flag = ( !empty( $language_data['flag'] ) && function_exists( 'fluentor_get_flag_emoji' ) ? fluentor_get_flag_emoji( $language_data['flag'] ) : '' );
        $items[] = [
            'term_id'    => (int) $candidate->term_id,
            'name'       => (string) $candidate->name,
            'language'   => $candidate_language,
            'flag_emoji' => $flag,
            'edit_link'  => get_edit_term_link( $candidate->term_id, $taxonomy ),
        ];
    }
    return $items;
}

/**
 * Link an existing term as a translation counterpart over AJAX (edit form).
 *
 * @return void
 */
function fluentor_handle_term_counterpart_link_ajax() {
    $term_id = ( isset( $_POST['term_id'] ) ? absint( wp_unslash( $_POST['term_id'] ) ) : 0 );
    $target_term_id = ( isset( $_POST['target_term_id'] ) ? absint( wp_unslash( $_POST['target_term_id'] ) ) : 0 );
    $target_language = ( isset( $_POST['target_language'] ) ? fluentor_resolve_language_code( sanitize_text_field( wp_unslash( $_POST['target_language'] ) ) ) : '' );
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Sorry, you are not allowed to link terms.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_manage', 'nonce' );
    if ( $term_id <= 0 || $target_term_id <= 0 || $term_id === $target_term_id || !fluentor_language_exists( $target_language ) ) {
        wp_send_json_error( [
            'message' => __( 'Invalid term link request.', 'fluentor' ),
        ], 400 );
    }
    $result = fluentor_link_term_counterpart( $term_id, $target_term_id, $target_language );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( [
            'message' => $result->get_error_message(),
        ], 400 );
    }
    $term = get_term( $term_id );
    wp_send_json_success( [
        'message'      => __( 'The terms are now linked as translations.', 'fluentor' ),
        'translations' => $result['translations'],
        'term_name'    => ( $term instanceof WP_Term ? $term->name : '' ),
    ] );
}

add_action( 'wp_ajax_fluentor_link_term_counterpart', 'fluentor_handle_term_counterpart_link_ajax' );
/**
 * Unlink a term from its translation group over AJAX.
 *
 * @return void
 */
function fluentor_handle_term_unlink_ajax() {
    $term_id = ( isset( $_POST['term_id'] ) ? absint( wp_unslash( $_POST['term_id'] ) ) : 0 );
    $taxonomy = ( isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '' );
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Sorry, you are not allowed to unlink terms.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_manage', 'nonce' );
    if ( $term_id <= 0 ) {
        wp_send_json_error( [
            'message' => __( 'Invalid term unlink request.', 'fluentor' ),
        ], 400 );
    }
    $result = fluentor_unlink_term_translation( $term_id, $taxonomy );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( [
            'message' => $result->get_error_message(),
        ], 400 );
    }
    wp_send_json_success( [
        'message'      => __( 'The term is no longer linked to its translations.', 'fluentor' ),
        'translations' => fluentor_get_term_translations( $term_id, $taxonomy ),
    ] );
}

add_action( 'wp_ajax_fluentor_unlink_term_counterpart', 'fluentor_handle_term_unlink_ajax' );
/**
 * Link one term to an existing sibling term as a translation.
 *
 * @param int    $term_id Current term ID.
 * @param int    $target_term_id Target term ID.
 * @param string $target_language Target language.
 * @return array|WP_Error
 */
function fluentor_link_term_counterpart(  $term_id, $target_term_id, $target_language  ) {
    $term = get_term( (int) $term_id );
    $target = get_term( (int) $target_term_id );
    if ( !$term instanceof WP_Term || !$target instanceof WP_Term ) {
        return new WP_Error('fluentor_invalid_terms', __( 'The terms could not be found.', 'fluentor' ));
    }
    if ( $term->taxonomy !== $target->taxonomy ) {
        return new WP_Error('fluentor_taxonomy_mismatch', __( 'Terms from different taxonomies cannot be linked.', 'fluentor' ));
    }
    $source_language = fluentor_get_term_language( $term->term_id );
    if ( $source_language === $target_language ) {
        return new WP_Error('fluentor_same_language', __( 'The two terms are already in the same language.', 'fluentor' ));
    }
    $group = fluentor_link_term_translations( [
        $source_language => (int) $term->term_id,
        $target_language => (int) $target->term_id,
    ] );
    if ( !$group ) {
        return new WP_Error('fluentor_link_failed', __( 'The terms could not be linked.', 'fluentor' ));
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Linked term to an existing translation counterpart.', 'INFO', [
            'term_id'         => (int) $term->term_id,
            'target_term_id'  => (int) $target->term_id,
            'source_language' => $source_language,
            'target_language' => $target_language,
            'taxonomy'        => $term->taxonomy,
            'group'           => $group,
        ] );
    }
    return [
        'group'        => $group,
        'translations' => fluentor_get_term_translations( $term->term_id, $term->taxonomy ),
    ];
}
