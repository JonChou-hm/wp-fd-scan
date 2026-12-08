<?php

/**
 * Multilingual — Theme Builder template swapping, condition cache, and post-status hooks
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Clear Elementor Pro Theme Builder conditions cache when available.
 *
 * @param string $reason Context label.
 * @param int    $post_id Optional template ID.
 * @return bool
 */
function fluentor_clear_elementor_theme_builder_conditions_cache(  $reason = '', $post_id = 0  ) {
    $reason = (string) $reason;
    $post_id = (int) $post_id;
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Attempting to clear Elementor Theme Builder conditions cache.', 'INFO', [
            'reason'  => $reason,
            'post_id' => $post_id,
        ] );
    }
    $manager = null;
    try {
        if ( class_exists( '\\ElementorPro\\Plugin' ) && method_exists( '\\ElementorPro\\Plugin', 'instance' ) ) {
            $plugin = \ElementorPro\Plugin::instance();
            if ( is_object( $plugin ) && isset( $plugin->modules_manager ) && method_exists( $plugin->modules_manager, 'get_modules' ) ) {
                $theme_builder_module = $plugin->modules_manager->get_modules( 'theme-builder' );
                if ( is_object( $theme_builder_module ) ) {
                    if ( method_exists( $theme_builder_module, 'get_conditions_manager' ) ) {
                        $manager = $theme_builder_module->get_conditions_manager();
                    } elseif ( isset( $theme_builder_module->conditions_manager ) && is_object( $theme_builder_module->conditions_manager ) ) {
                        $manager = $theme_builder_module->conditions_manager;
                    }
                }
            }
        }
    } catch ( Throwable $throwable ) {
        if ( function_exists( 'fluentor_add_debug_log' ) ) {
            fluentor_add_debug_log( 'Skipped Elementor Theme Builder conditions cache clear because the runtime API lookup failed.', 'WARN', [
                'reason'  => $reason,
                'post_id' => $post_id,
                'error'   => $throwable->getMessage(),
            ] );
        }
        return false;
    }
    if ( !is_object( $manager ) ) {
        if ( function_exists( 'fluentor_add_debug_log' ) ) {
            fluentor_add_debug_log( 'Skipped Elementor Theme Builder conditions cache clear because the runtime API was unavailable.', 'WARN', [
                'reason'  => $reason,
                'post_id' => $post_id,
            ] );
        }
        return false;
    }
    $invoked_methods = [];
    try {
        $cache = null;
        if ( method_exists( $manager, 'get_cache' ) ) {
            $cache = $manager->get_cache();
        } elseif ( isset( $manager->cache ) && is_object( $manager->cache ) ) {
            $cache = $manager->cache;
        }
        $regenerated = false;
        if ( is_object( $cache ) && method_exists( $cache, 'regenerate' ) ) {
            $cache->regenerate();
            $invoked_methods[] = 'cache_regenerate';
            $regenerated = true;
        }
        if ( !$regenerated ) {
            if ( method_exists( $manager, 'clear_cache' ) ) {
                $manager->clear_cache();
                $invoked_methods[] = 'clear_cache';
            }
            if ( method_exists( $manager, 'clear_location_cache' ) ) {
                $reflection = new ReflectionMethod($manager, 'clear_location_cache');
                if ( $reflection->getNumberOfRequiredParameters() === 0 ) {
                    $manager->clear_location_cache();
                    $invoked_methods[] = 'clear_location_cache';
                }
            }
            if ( $post_id > 0 && method_exists( $manager, 'purge_post_from_cache' ) ) {
                $manager->purge_post_from_cache( $post_id );
                $invoked_methods[] = 'purge_post_from_cache';
            }
        }
    } catch ( Throwable $throwable ) {
        if ( function_exists( 'fluentor_add_debug_log' ) ) {
            fluentor_add_debug_log( 'Elementor Theme Builder conditions cache clear failed.', 'WARN', [
                'reason'          => $reason,
                'post_id'         => $post_id,
                'invoked_methods' => $invoked_methods,
                'error'           => $throwable->getMessage(),
            ] );
        }
        return false;
    }
    if ( empty( $invoked_methods ) ) {
        if ( function_exists( 'fluentor_add_debug_log' ) ) {
            fluentor_add_debug_log( 'Skipped Elementor Theme Builder conditions cache clear because no compatible manager methods were available.', 'WARN', [
                'reason'  => $reason,
                'post_id' => $post_id,
            ] );
        }
        return false;
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Elementor Theme Builder conditions cache cleared.', 'INFO', [
            'reason'          => $reason,
            'post_id'         => $post_id,
            'invoked_methods' => $invoked_methods,
        ] );
    }
    return true;
}

/**
 * Swap Elementor Theme Builder templates to the current language on the frontend.
 *
 * @param int    $template_id Resolved Elementor template ID.
 * @param string $location Theme Builder location slug.
 * @return int
 */
function fluentor_swap_elementor_template_to_current_language(  $template_id, $location = ''  ) {
    $template_id = (int) $template_id;
    $location = ( is_scalar( $location ) ? (string) $location : '' );
    fluentor_mark_theme_builder_resolution_state( 'template_swap_hook_fired', true );
    fluentor_set_active_theme_builder_template_id( 0 );
    if ( $template_id <= 0 ) {
        fluentor_log_theme_builder_template_swap( 'skip_empty_template_id', [
            'template_id' => $template_id,
            'location'    => $location,
        ] );
        fluentor_set_active_theme_builder_template_id( 0 );
        return $template_id;
    }
    if ( is_admin() || fluentor_is_elementor_runtime_request() ) {
        fluentor_log_theme_builder_template_swap( 'skip_admin_or_runtime_request', [
            'template_id'        => $template_id,
            'location'           => $location,
            'is_runtime_request' => fluentor_is_elementor_runtime_request(),
        ] );
        fluentor_set_active_theme_builder_template_id( $template_id );
        return $template_id;
    }
    $template_post = get_post( $template_id );
    if ( !$template_post instanceof WP_Post || $template_post->post_type !== 'elementor_library' ) {
        fluentor_log_theme_builder_template_swap( 'skip_non_elementor_library_template', [
            'template_id'        => $template_id,
            'location'           => $location,
            'resolved_post_type' => ( $template_post instanceof WP_Post ? (string) $template_post->post_type : '' ),
        ] );
        fluentor_set_active_theme_builder_template_id( $template_id );
        return $template_id;
    }
    $current_language = fluentor_get_current_language();
    $default_language = fluentor_get_default_language();
    if ( !fluentor_language_exists( $current_language ) || $current_language === $default_language ) {
        fluentor_log_theme_builder_template_swap( 'skip_default_language_or_invalid_language', [
            'template_id'      => $template_id,
            'location'         => $location,
            'current_language' => $current_language,
            'default_language' => $default_language,
        ] );
        fluentor_set_active_theme_builder_template_id( $template_id );
        return $template_id;
    }
    $translation_group = (string) get_post_meta( $template_id, FLUENTOR_POST_TRANSLATION_GROUP_META, true );
    $translations = fluentor_get_post_translations( $template_id );
    $translated_template_id = ( isset( $translations[$current_language] ) ? (int) $translations[$current_language] : 0 );
    fluentor_log_theme_builder_template_swap( 'translation_lookup', [
        'original_template_id'   => $template_id,
        'translated_template_id' => $translated_template_id,
        'translation_group'      => $translation_group,
        'translations'           => $translations,
        'current_language'       => $current_language,
        'default_language'       => $default_language,
        'location'               => $location,
    ] );
    fluentor_record_theme_builder_resolution(
        $location,
        $template_id,
        'translation_lookup',
        $translated_template_id
    );
    if ( !$translated_template_id ) {
        fluentor_log_theme_builder_template_swap( 'serving_source_template_due_to_missing_translation', [
            'original_template_id'   => $template_id,
            'translated_template_id' => 0,
            'current_language'       => $current_language,
            'default_language'       => $default_language,
            'location'               => $location,
        ] );
        fluentor_record_theme_builder_resolution( $location, $template_id, 'serving_source_template_due_to_missing_translation' );
        fluentor_set_active_theme_builder_template_id( $template_id );
        return $template_id;
    }
    $translated_template = get_post( $translated_template_id );
    if ( !$translated_template instanceof WP_Post || $translated_template->post_status !== 'publish' ) {
        fluentor_log_theme_builder_template_swap( 'serving_source_template_due_to_unpublished_translation', [
            'original_template_id'   => $template_id,
            'translated_template_id' => (int) $translated_template_id,
            'current_language'       => $current_language,
            'default_language'       => $default_language,
            'location'               => $location,
            'translated_post_status' => ( $translated_template instanceof WP_Post ? (string) $translated_template->post_status : 'missing' ),
        ] );
        fluentor_record_theme_builder_resolution(
            $location,
            $template_id,
            'serving_source_template_due_to_unpublished_translation',
            $translated_template_id
        );
        fluentor_set_active_theme_builder_template_id( $template_id );
        return $template_id;
    }
    $source_snapshot = fluentor_get_elementor_theme_document_snapshot( $template_id );
    $translated_snapshot = fluentor_get_elementor_theme_document_snapshot( $translated_template_id );
    $translated_matches_source_theme_document = !empty( $source_snapshot['is_theme_document'] ) && !empty( $translated_snapshot['is_theme_document'] ) && $source_snapshot['resolved_location'] === $translated_snapshot['resolved_location'] && $source_snapshot['resolved_document_type'] === $translated_snapshot['resolved_document_type'];
    if ( !empty( $source_snapshot['is_theme_document'] ) && empty( $translated_snapshot['is_theme_document'] ) && function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Elementor translated template could not hydrate into a Theme Builder document.', 'ERROR', [
            'event'                  => 'translated_template_not_theme_document',
            'request_url'            => fluentor_get_current_request_url(),
            'location'               => $location,
            'source_template_id'     => (int) $template_id,
            'translated_template_id' => (int) $translated_template_id,
            'source_snapshot'        => $source_snapshot,
            'translated_snapshot'    => $translated_snapshot,
        ] );
    } elseif ( !empty( $source_snapshot['is_theme_document'] ) && !empty( $translated_snapshot['is_theme_document'] ) && !$translated_matches_source_theme_document && function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Elementor translated template hydrated as an unexpected Theme Builder document.', 'ERROR', [
            'event'                  => 'translated_template_theme_document_mismatch',
            'request_url'            => fluentor_get_current_request_url(),
            'location'               => $location,
            'source_template_id'     => (int) $template_id,
            'translated_template_id' => (int) $translated_template_id,
            'source_snapshot'        => $source_snapshot,
            'translated_snapshot'    => $translated_snapshot,
        ] );
    }
    if ( !empty( $source_snapshot['is_theme_document'] ) && !$translated_matches_source_theme_document ) {
        fluentor_log_theme_builder_template_swap( 'serving_source_template_due_to_invalid_translation', [
            'original_template_id'   => $template_id,
            'translated_template_id' => (int) $translated_template_id,
            'current_language'       => $current_language,
            'default_language'       => $default_language,
            'location'               => $location,
        ] );
        fluentor_record_theme_builder_resolution(
            $location,
            $template_id,
            'serving_source_template_due_to_invalid_translation',
            $translated_template_id
        );
        fluentor_set_active_theme_builder_template_id( $template_id );
        return $template_id;
    }
    fluentor_log_theme_builder_template_swap( 'serving_translation', [
        'original_template_id'   => $template_id,
        'translated_template_id' => (int) $translated_template_id,
        'current_language'       => $current_language,
        'default_language'       => $default_language,
        'location'               => $location,
    ] );
    fluentor_record_theme_builder_resolution(
        $location,
        $template_id,
        'serving_translation',
        $translated_template_id
    );
    fluentor_set_active_theme_builder_template_id( $translated_template_id );
    return (int) $translated_template_id;
}

/**
 * Translate Elementor Theme Builder condition sub-target IDs for translated templates.
 *
 * @param int   $sub_id Sub-condition object ID.
 * @param array $parsed_condition Parsed condition parts.
 * @return int
 */
function fluentor_translate_elementor_theme_builder_condition_sub_id(  $sub_id, $parsed_condition  ) {
    $sub_id = (int) $sub_id;
    if ( $sub_id <= 0 ) {
        return $sub_id;
    }
    $template_id = fluentor_get_active_theme_builder_template_id();
    if ( $template_id <= 0 || !fluentor_is_secondary_translation( $template_id ) ) {
        return $sub_id;
    }
    $target_language = fluentor_get_post_language( $template_id );
    if ( !fluentor_language_exists( $target_language ) ) {
        return $sub_id;
    }
    $parsed_condition = ( is_array( $parsed_condition ) ? $parsed_condition : [] );
    $sub_name = ( isset( $parsed_condition['sub_name'] ) && is_scalar( $parsed_condition['sub_name'] ) ? sanitize_key( (string) $parsed_condition['sub_name'] ) : '' );
    $resolved_sub_id = 0;
    $target_type = '';
    if ( $sub_name !== '' && in_array( $sub_name, get_post_types(), true ) ) {
        $target_type = 'post';
        $resolved_sub_id = fluentor_get_translated_post_id( $sub_id, $target_language );
        if ( $resolved_sub_id > 0 && get_post_status( $resolved_sub_id ) !== 'publish' ) {
            $resolved_sub_id = 0;
        }
    } else {
        $target_type = 'term';
        $resolved_sub_id = fluentor_get_translated_term_id( $sub_id, $target_language, $sub_name );
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Translated Elementor Theme Builder condition sub-target for the active translated template.', 'DEBUG', [
            'template_id'                 => $template_id,
            'template_language'           => $target_language,
            'target_type'                 => $target_type,
            'sub_name'                    => $sub_name,
            'original_sub_id'             => $sub_id,
            'translated_sub_id'           => (int) $resolved_sub_id,
            'resolved_sub_id'             => ( $resolved_sub_id > 0 ? (int) $resolved_sub_id : $sub_id ),
            'fallback_to_original_sub_id' => $resolved_sub_id <= 0,
        ] );
    }
    return ( $resolved_sub_id > 0 ? (int) $resolved_sub_id : $sub_id );
}

/**
 * Emit one request-scoped Theme Builder diagnostic late in the frontend request.
 *
 * @return void
 */
function fluentor_log_theme_builder_request_diagnostics() {
    static $logged = false;
    if ( $logged || is_admin() || wp_doing_ajax() || !is_singular() ) {
        return;
    }
    $logged = true;
    $state = fluentor_get_theme_builder_resolution_state();
    $queried_post_id = get_queried_object_id();
    $request_path = fluentor_get_request_path();
    $request_language = fluentor_get_language_from_path( $request_path );
    $hydrated_documents = ( $request_language !== '' ? fluentor_get_elementor_theme_builder_hydrated_documents_summary( [
        'header',
        'footer',
        'single',
        'archive'
    ] ) : [] );
    if ( !function_exists( 'fluentor_add_debug_log' ) ) {
        return;
    }
    fluentor_add_debug_log( 'Elementor Theme Builder request diagnostics.', 'DEBUG', [
        'request_url'                      => fluentor_get_current_request_url(),
        'request_path'                     => $request_path,
        'current_language'                 => fluentor_get_current_language(),
        'request_language'                 => $request_language,
        'is_localized_request'             => $request_language !== '',
        'queried_post_id'                  => (int) $queried_post_id,
        'queried_post_language'            => ( $queried_post_id ? fluentor_get_post_language( $queried_post_id ) : '' ),
        'template_swap_hook_fired'         => !empty( $state['template_swap_hook_fired'] ),
        'template_resolution_summary'      => ( isset( $state['template_resolution_summary'] ) ? $state['template_resolution_summary'] : [] ),
        'hydrated_theme_builder_documents' => $hydrated_documents,
    ] );
    if ( $request_language !== '' && !empty( $state['template_resolution_summary'] ) ) {
        foreach ( (array) $state['template_resolution_summary'] as $location => $location_summary ) {
            $render_mode = ( isset( $location_summary['render_mode'] ) ? (string) $location_summary['render_mode'] : 'none' );
            $served_template_ids = ( !empty( $location_summary['served_template_ids'] ) && is_array( $location_summary['served_template_ids'] ) ? array_values( array_map( 'intval', $location_summary['served_template_ids'] ) ) : [] );
            $source_only_fallback_original_template_ids = ( !empty( $location_summary['source_only_fallback_original_template_ids'] ) && is_array( $location_summary['source_only_fallback_original_template_ids'] ) ? array_values( array_map( 'intval', $location_summary['source_only_fallback_original_template_ids'] ) ) : [] );
            if ( empty( $served_template_ids ) && empty( $source_only_fallback_original_template_ids ) ) {
                continue;
            }
            $hydrated_template_ids = ( !empty( $hydrated_documents[$location]['hydrated_document_ids'] ) && is_array( $hydrated_documents[$location]['hydrated_document_ids'] ) ? array_values( array_map( 'intval', $hydrated_documents[$location]['hydrated_document_ids'] ) ) : [] );
            if ( $render_mode === 'source_only_fallback' ) {
                $expected_hydrated_ids = $source_only_fallback_original_template_ids;
            } else {
                $expected_hydrated_ids = $served_template_ids;
            }
            $missing_hydrated_ids = array_values( array_diff( $expected_hydrated_ids, $hydrated_template_ids ) );
            if ( $render_mode === 'source_only_fallback' ) {
                fluentor_add_debug_log( 'Elementor Theme Builder request fell back to the source document because translated rendering was unavailable.', ( empty( $missing_hydrated_ids ) ? 'WARN' : 'ERROR' ), [
                    'event'                       => 'source_only_translation_fallback',
                    'request_url'                 => fluentor_get_current_request_url(),
                    'location'                    => (string) $location,
                    'render_mode'                 => $render_mode,
                    'source_template_ids'         => $source_only_fallback_original_template_ids,
                    'translated_template_ids'     => ( !empty( $location_summary['source_only_fallback_translation_template_ids'] ) && is_array( $location_summary['source_only_fallback_translation_template_ids'] ) ? array_values( array_map( 'intval', $location_summary['source_only_fallback_translation_template_ids'] ) ) : [] ),
                    'hydrated_template_ids'       => $hydrated_template_ids,
                    'missing_hydrated_ids'        => $missing_hydrated_ids,
                    'template_resolution_summary' => $location_summary,
                    'hydrated_documents'          => ( isset( $hydrated_documents[$location] ) ? $hydrated_documents[$location] : [] ),
                ] );
            }
            if ( $render_mode !== 'translated' || empty( $missing_hydrated_ids ) ) {
                continue;
            }
            fluentor_add_debug_log( 'Elementor Theme Builder translated template was selected but not hydrated.', 'ERROR', [
                'event'                       => 'selected_template_not_hydrated',
                'request_url'                 => fluentor_get_current_request_url(),
                'location'                    => (string) $location,
                'render_mode'                 => $render_mode,
                'served_template_ids'         => $served_template_ids,
                'hydrated_template_ids'       => $hydrated_template_ids,
                'missing_hydrated_ids'        => $missing_hydrated_ids,
                'template_resolution_summary' => $location_summary,
                'hydrated_documents'          => ( isset( $hydrated_documents[$location] ) ? $hydrated_documents[$location] : [] ),
            ] );
        }
    }
}

add_action( 'wp_footer', 'fluentor_log_theme_builder_request_diagnostics', 999 );
/**
 * Clear Theme Builder conditions cache when a translated Elementor template is published.
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post Post object.
 * @return void
 */
function fluentor_maybe_clear_theme_builder_conditions_cache_on_publish(  $new_status, $old_status, $post  ) {
    if ( !$post instanceof WP_Post || $post->post_type !== 'elementor_library' || $new_status !== 'publish' || $old_status === 'publish' ) {
        return;
    }
    $translation_group = (string) get_post_meta( $post->ID, FLUENTOR_POST_TRANSLATION_GROUP_META, true );
    if ( $translation_group === '' || fluentor_get_post_language( $post->ID ) === fluentor_get_default_language() ) {
        return;
    }
    $source_post_id = fluentor_get_translation_source_post_id( (int) $post->ID );
    if ( $source_post_id > 0 ) {
        fluentor_validate_translated_elementor_theme_document( $source_post_id, (int) $post->ID, 'translated_template_published' );
    }
    fluentor_clear_elementor_theme_builder_conditions_cache( 'translated_template_published', (int) $post->ID );
}

add_action(
    'transition_post_status',
    'fluentor_maybe_clear_theme_builder_conditions_cache_on_publish',
    10,
    3
);
/**
 * Scope Elementor Loop Grid / Loop Carousel queries to the current language.
 *
 * Elementor Pro builds loop widget queries through the 'elementor/query/query_args'
 * filter. On localized frontend requests we constrain the query to posts of the
 * current language so a translated page lists translated content. On the default
 * language, posts without an explicit language resolve to the default and are
 * included; on other languages only explicitly assigned posts match. The filter
 * only applies when every queried post type is multilingual-enabled, so unrelated
 * widgets (e.g. product grids that are not enabled) are never affected.
 *
 * @param array $query_args Query arguments.
 * @param mixed $widget Widget instance, when provided by Elementor Pro.
 * @return array
 */
function fluentor_scope_elementor_loop_query_by_language(  $query_args, $widget = null  ) {
    if ( !is_array( $query_args ) || !function_exists( 'fluentor_get_current_language' ) || !function_exists( 'fluentor_get_multilingual_post_types' ) ) {
        return $query_args;
    }
    // Never scope inside the Elementor editor (including its AJAX preview
    // requests); the editor must show every post regardless of language.
    if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->editor ) && method_exists( \Elementor\Plugin::$instance->editor, 'is_edit_mode' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
        return $query_args;
    }
    // Only loop widgets are scoped, and only when we can identify the widget.
    if ( !is_object( $widget ) || !method_exists( $widget, 'get_name' ) ) {
        return $query_args;
    }
    if ( !in_array( (string) $widget->get_name(), ['loop-grid', 'loop-carousel'], true ) ) {
        return $query_args;
    }
    $current_language = fluentor_get_current_language();
    if ( $current_language === '' || !fluentor_language_exists( $current_language ) ) {
        return $query_args;
    }
    // Only apply when every queried post type is multilingual-enabled.
    $post_types = ( isset( $query_args['post_type'] ) ? (array) $query_args['post_type'] : ['post'] );
    $post_types = array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
    if ( empty( $post_types ) || !empty( array_diff( $post_types, fluentor_get_multilingual_post_types() ) ) ) {
        return $query_args;
    }
    $default_language = fluentor_get_default_language();
    // Filtering by post language requires a meta lookup on the loop query.
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    if ( $current_language === $default_language ) {
        $language_meta = [
            'relation' => 'OR',
            [
                'key'     => FLUENTOR_POST_LANGUAGE_META,
                'value'   => $current_language,
                'compare' => '=',
            ],
            [
                'key'     => FLUENTOR_POST_LANGUAGE_META,
                'compare' => 'NOT EXISTS',
            ],
        ];
    } else {
        $language_meta = [
            'key'     => FLUENTOR_POST_LANGUAGE_META,
            'value'   => $current_language,
            'compare' => '=',
        ];
    }
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    $meta_query = ( isset( $query_args['meta_query'] ) && is_array( $query_args['meta_query'] ) ? $query_args['meta_query'] : [] );
    $meta_query[] = $language_meta;
    $query_args['meta_query'] = $meta_query;
    return $query_args;
}

add_filter(
    'elementor/query/query_args',
    'fluentor_scope_elementor_loop_query_by_language',
    10,
    2
);