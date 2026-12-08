<?php

/**
 * Multilingual — Term translations, multilingual taxonomies, and outdated tracking
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Link translated terms into the same group.
 *
 * @param array $translations Map of language => term ID.
 * @return string|false
 */
function fluentor_link_term_translations(  array $translations  ) {
    $translations = array_filter( array_map( 'intval', $translations ) );
    if ( count( $translations ) < 2 ) {
        return false;
    }
    if ( function_exists( 'fluentor_is_polylang_bridge_mode' ) && fluentor_is_polylang_bridge_mode() ) {
        pll_save_term_translations( $translations );
        return 'polylang:' . md5( wp_json_encode( $translations ) );
    }
    $group = '';
    foreach ( $translations as $term_id ) {
        $existing_group = get_term_meta( $term_id, FLUENTOR_TERM_TRANSLATION_GROUP_META, true );
        if ( $existing_group ) {
            $group = $existing_group;
            break;
        }
    }
    if ( !$group ) {
        $group = wp_generate_uuid4();
    }
    foreach ( $translations as $language_code => $term_id ) {
        update_term_meta( $term_id, FLUENTOR_TERM_TRANSLATION_GROUP_META, $group );
        fluentor_set_term_language( $term_id, (string) $language_code );
    }
    return $group;
}

/**
 * Return translated sibling terms keyed by language.
 *
 * @param int    $term_id Term ID.
 * @param string $taxonomy Taxonomy.
 * @return array
 */
function fluentor_get_term_translations(  $term_id, $taxonomy = ''  ) {
    if ( function_exists( 'fluentor_is_polylang_bridge_mode' ) && fluentor_is_polylang_bridge_mode() ) {
        $translations = ( function_exists( 'fluentor_get_polylang_term_translations' ) ? fluentor_get_polylang_term_translations( $term_id ) : [] );
        if ( empty( $translations ) ) {
            return [
                fluentor_get_term_language( $term_id ) => (int) $term_id,
            ];
        }
        return $translations;
    }
    $group = get_term_meta( $term_id, FLUENTOR_TERM_TRANSLATION_GROUP_META, true );
    if ( !$group ) {
        return [
            fluentor_get_term_language( $term_id ) => (int) $term_id,
        ];
    }
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Resolves all terms in a translation group via shared term-meta; no index-friendly alternative exists.
    $terms = get_terms( [
        'taxonomy'   => ( $taxonomy ?: fluentor_get_multilingual_taxonomies() ),
        'hide_empty' => false,
        'meta_query' => [[
            'key'   => FLUENTOR_TERM_TRANSLATION_GROUP_META,
            'value' => $group,
        ]],
    ] );
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    $translations = [];
    if ( !is_wp_error( $terms ) ) {
        foreach ( $terms as $term ) {
            $translations[fluentor_get_term_language( $term->term_id )] = (int) $term->term_id;
        }
    }
    return $translations;
}

/**
 * Return one translated sibling term.
 *
 * @param int    $term_id Term ID.
 * @param string $target_language Target language.
 * @param string $taxonomy Taxonomy.
 * @return int
 */
function fluentor_get_translated_term_id(  $term_id, $target_language, $taxonomy = ''  ) {
    $translations = fluentor_get_term_translations( $term_id, $taxonomy );
    return ( isset( $translations[$target_language] ) ? (int) $translations[$target_language] : 0 );
}

/**
 * Unlink a term from its translation group.
 *
 * Removes only the given term from the shared translation group; sibling terms
 * remain linked to each other. The term's own language stays unchanged.
 *
 * @param int    $term_id Term ID.
 * @param string $taxonomy Taxonomy (used by the Polylang bridge).
 * @return true|WP_Error
 */
function fluentor_unlink_term_translation(  $term_id, $taxonomy = ''  ) {
    $term_id = (int) $term_id;
    if ( $term_id <= 0 ) {
        return new WP_Error('fluentor_invalid_term', __( 'The term could not be found.', 'fluentor' ));
    }
    if ( function_exists( 'fluentor_is_polylang_bridge_mode' ) && fluentor_is_polylang_bridge_mode() ) {
        $translations = fluentor_get_term_translations( $term_id, $taxonomy );
        $source_language = fluentor_get_term_language( $term_id );
        unset($translations[$source_language]);
        if ( !empty( $translations ) && function_exists( 'pll_save_term_translations' ) ) {
            pll_save_term_translations( $translations );
        }
        return true;
    }
    $group = get_term_meta( $term_id, FLUENTOR_TERM_TRANSLATION_GROUP_META, true );
    if ( $group === '' ) {
        return true;
    }
    delete_term_meta( $term_id, FLUENTOR_TERM_TRANSLATION_GROUP_META );
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Unlinked term from its translation group.', 'INFO', [
            'term_id'  => $term_id,
            'taxonomy' => $taxonomy,
            'group'    => $group,
        ] );
    }
    return true;
}

/**
 * Assign translated sibling terms to a newly created translation post.
 *
 * For every enabled taxonomy the source post belongs to, each source term is
 * mapped to its translated sibling in the target language (via the shared term
 * translation group) and those siblings are set on the target post. When a
 * source term has no translated sibling yet and AI term translation is
 * available (Pro + provider ready), the sibling is created on the fly so the
 * translated post receives the equivalent categories/tags.
 *
 * @param int    $source_post_id Source post ID.
 * @param int    $target_post_id Target post ID.
 * @param string $target_language Target language code.
 * @return array<string,array<int,int>> Taxonomy => list of assigned target term IDs.
 */
function fluentor_assign_translated_terms_to_post(  $source_post_id, $target_post_id, $target_language  ) {
    $source_post_id = (int) $source_post_id;
    $target_post_id = (int) $target_post_id;
    $target_language = sanitize_key( (string) $target_language );
    if ( $source_post_id <= 0 || $target_post_id <= 0 || !fluentor_language_exists( $target_language ) ) {
        return [];
    }
    // Terms whose name is listed under "Protected terms" in the settings are
    // never auto-translated, so no translated sibling is created for them.
    $protected_terms = [];
    if ( function_exists( 'fluentor_get_translation_provider_config' ) ) {
        $config = fluentor_get_translation_provider_config();
        $protected_terms = ( !empty( $config['no_translate_terms'] ) ? (array) $config['no_translate_terms'] : [] );
    }
    $assigned = [];
    foreach ( fluentor_get_multilingual_taxonomies() as $taxonomy ) {
        if ( !taxonomy_exists( $taxonomy ) ) {
            continue;
        }
        $source_terms = wp_get_object_terms( $source_post_id, $taxonomy, [
            'fields' => 'ids',
        ] );
        if ( is_wp_error( $source_terms ) || empty( $source_terms ) ) {
            continue;
        }
        $target_term_ids = [];
        foreach ( $source_terms as $source_term_id ) {
            $source_term_id = (int) $source_term_id;
            $translated_term_id = fluentor_get_translated_term_id( $source_term_id, $target_language, $taxonomy );
            if ( $translated_term_id ) {
                $target_term_ids[] = $translated_term_id;
                continue;
            }
            // Respect the "Protected terms" setting: a source term whose name is
            // listed there is never auto-translated, so no sibling is created.
            if ( !empty( $protected_terms ) ) {
                $source_term_object = get_term( $source_term_id );
                $source_term_name = ( $source_term_object instanceof WP_Term ? trim( (string) $source_term_object->name ) : '' );
                $name_lower = ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $source_term_name ) : strtolower( $source_term_name ) );
                $matched_protected = '';
                foreach ( $protected_terms as $protected_term ) {
                    $protected_term = trim( (string) $protected_term );
                    $protected_lower = ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $protected_term ) : strtolower( $protected_term ) );
                    if ( $protected_term !== '' && $protected_lower === $name_lower ) {
                        $matched_protected = $protected_term;
                        break;
                    }
                }
                if ( $matched_protected !== '' ) {
                    if ( function_exists( 'fluentor_add_debug_log' ) ) {
                        fluentor_add_debug_log( 'Skipped auto-creating a translated term: term name is protected.', 'DEBUG', [
                            'source_post_id'  => $source_post_id,
                            'target_post_id'  => $target_post_id,
                            'target_language' => $target_language,
                            'taxonomy'        => $taxonomy,
                            'source_term_id'  => $source_term_id,
                            'protected_term'  => $matched_protected,
                        ] );
                    }
                    continue;
                }
            }
            // No sibling yet — try to create one when AI term translation is
            // available (Pro + provider configured). A failure here must never
            // abort the surrounding post-translation save.
            if ( function_exists( 'fluentor_translate_term_to_language' ) && function_exists( 'fluentor_is_translation_provider_ready' ) && fluentor_is_translation_provider_ready() ) {
                try {
                    $result = fluentor_translate_term_to_language( $source_term_id, $target_language );
                    if ( !is_wp_error( $result ) && !empty( $result['term_id'] ) ) {
                        $target_term_ids[] = (int) $result['term_id'];
                    } elseif ( function_exists( 'fluentor_add_debug_log' ) ) {
                        fluentor_add_debug_log( 'Could not auto-create translated term for post translation.', 'DEBUG', [
                            'source_post_id'  => $source_post_id,
                            'target_post_id'  => $target_post_id,
                            'target_language' => $target_language,
                            'taxonomy'        => $taxonomy,
                            'source_term_id'  => $source_term_id,
                            'reason'          => ( is_wp_error( $result ) ? $result->get_error_message() : 'no result' ),
                        ] );
                    }
                } catch ( Exception $exception ) {
                    if ( function_exists( 'fluentor_add_debug_log' ) ) {
                        fluentor_add_debug_log( 'Auto-creating translated term raised an exception.', 'ERROR', [
                            'source_post_id'  => $source_post_id,
                            'target_post_id'  => $target_post_id,
                            'target_language' => $target_language,
                            'taxonomy'        => $taxonomy,
                            'source_term_id'  => $source_term_id,
                            'exception'       => $exception->getMessage(),
                        ] );
                    }
                }
            }
        }
        $target_term_ids = array_values( array_unique( array_map( 'intval', array_filter( $target_term_ids ) ) ) );
        if ( empty( $target_term_ids ) ) {
            continue;
        }
        wp_set_object_terms( $target_post_id, $target_term_ids, $taxonomy );
        $assigned[$taxonomy] = $target_term_ids;
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Assigned translated taxonomy terms to translated post.', 'DEBUG', [
            'source_post_id'  => $source_post_id,
            'target_post_id'  => $target_post_id,
            'target_language' => $target_language,
            'assigned'        => $assigned,
        ] );
    }
    return $assigned;
}

/**
 * Return enabled post types.
 *
 * @return array
 */
function fluentor_get_multilingual_post_types() {
    if ( function_exists( 'fluentor_is_polylang_bridge_mode' ) && fluentor_is_polylang_bridge_mode() ) {
        $post_types = ( function_exists( 'fluentor_get_polylang_post_types' ) ? fluentor_get_polylang_post_types() : [] );
        if ( !empty( $post_types ) ) {
            return array_values( array_unique( array_map( 'sanitize_key', (array) $post_types ) ) );
        }
    }
    $settings = fluentor_get_multilingual_settings();
    $post_types = ( !empty( $settings['enabled_post_types'] ) ? $settings['enabled_post_types'] : ['post', 'page'] );
    if ( post_type_exists( 'elementor_library' ) && !in_array( 'elementor_library', $post_types, true ) ) {
        $post_types[] = 'elementor_library';
    }
    return array_values( array_unique( array_map( 'sanitize_key', (array) $post_types ) ) );
}

/**
 * Return enabled taxonomies.
 *
 * @return array
 */
function fluentor_get_multilingual_taxonomies() {
    if ( function_exists( 'fluentor_is_polylang_bridge_mode' ) && fluentor_is_polylang_bridge_mode() ) {
        return ( function_exists( 'fluentor_get_polylang_taxonomies' ) ? fluentor_get_polylang_taxonomies() : [] );
    }
    return fluentor_get_multilingual_settings()['enabled_taxonomies'];
}

/**
 * Return whether the current configuration can safely share identical slugs across languages.
 *
 * @return bool
 */
function fluentor_can_share_slugs_across_languages() {
    $settings = fluentor_get_multilingual_settings();
    $url_mode = ( isset( $settings['url_mode'] ) ? $settings['url_mode'] : 'directory' );
    if ( !in_array( $url_mode, ['directory', 'subdomain', 'different_domain'], true ) ) {
        return false;
    }
    if ( $url_mode === 'directory' && get_option( 'permalink_structure' ) === '' ) {
        return false;
    }
    return true;
}

/**
 * Return a stable signature of a source post payload.
 *
 * The signature deliberately leaves out the post's modified date. WordPress
 * bumps post_modified on every save, even when nothing changed, so including
 * it made a no-op save indistinguishable from a real content change and
 * flagged translations as outdated for no reason.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_build_source_signature(  $post_id  ) {
    $post = get_post( $post_id );
    if ( !$post instanceof WP_Post ) {
        return '';
    }
    return hash( 'sha256', wp_json_encode( [
        'post_title'     => $post->post_title,
        'post_excerpt'   => $post->post_excerpt,
        'post_content'   => $post->post_content,
        'elementor_data' => get_post_meta( $post_id, '_elementor_data', true ),
        'custom_fields'  => ( function_exists( 'fluentor_get_custom_field_signature_payload' ) ? fluentor_get_custom_field_signature_payload( $post_id ) : [] ),
        'thumbnail_id'   => get_post_thumbnail_id( $post_id ),
    ] ) );
}

/**
 * Return a source signature, memoised for the current request.
 *
 * The signature is expensive (it walks every translatable custom field) and
 * admin list screens ask for it once per row and language. The cache key
 * covers the signature's inputs (modified date plus the text fields), so a
 * save inside the same request, even within the same second, yields fresh
 * data.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_get_cached_source_signature(  $post_id  ) {
    global $fluentor_source_signature_cache;
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return '';
    }
    $post = get_post( $post_id );
    if ( !$post instanceof WP_Post ) {
        return '';
    }
    if ( !is_array( $fluentor_source_signature_cache ) ) {
        $fluentor_source_signature_cache = [];
    }
    $cache_key = $post_id . ':' . $post->post_modified_gmt . ':' . md5( $post->post_title . '|' . $post->post_excerpt . '|' . $post->post_content );
    if ( !array_key_exists( $cache_key, $fluentor_source_signature_cache ) ) {
        $fluentor_source_signature_cache[$cache_key] = fluentor_build_source_signature( $post_id );
    }
    return (string) $fluentor_source_signature_cache[$cache_key];
}

/**
 * Resolve the post a translation was built from.
 *
 * The stored source reference is trusted only when it still points at a live
 * member of the same translation group in another language. When the recorded
 * post is gone, the recorded source language is used to find its surviving
 * replacement. No other guess is made, because guessing can invert the
 * relationship and flag a source when its translation is saved.
 *
 * @param int $target_post_id Translation post ID.
 * @return int Source post ID, or 0 when no source can be resolved.
 */
function fluentor_resolve_translation_source_post_id(  $target_post_id  ) {
    $target_post_id = (int) $target_post_id;
    if ( $target_post_id <= 0 || !get_post( $target_post_id ) ) {
        return 0;
    }
    $translations = fluentor_get_post_translations( $target_post_id, true );
    if ( count( $translations ) < 2 ) {
        return 0;
    }
    $group_post_ids = array_map( 'intval', array_values( $translations ) );
    $target_language = fluentor_get_post_language( $target_post_id );
    $recorded_source = (int) get_post_meta( $target_post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META, true );
    $recorded_source_status = ( $recorded_source > 0 ? get_post_status( $recorded_source ) : false );
    if ( $recorded_source > 0 && $recorded_source !== $target_post_id && $recorded_source_status !== false && $recorded_source_status !== 'trash' && in_array( $recorded_source, $group_post_ids, true ) && fluentor_get_post_language( $recorded_source ) !== $target_language ) {
        return $recorded_source;
    }
    $recorded_language = (string) get_post_meta( $target_post_id, FLUENTOR_TRANSLATION_SOURCE_LANG_META, true );
    if ( $recorded_language !== '' && $recorded_language !== $target_language && isset( $translations[$recorded_language] ) && (int) $translations[$recorded_language] !== $target_post_id ) {
        return (int) $translations[$recorded_language];
    }
    return 0;
}

/**
 * Record the source a translation was built from and clear its outdated flag.
 *
 * @param int $target_post_id Translation post ID.
 * @param int $source_post_id Source post ID.
 * @return void
 */
function fluentor_anchor_translation_to_source(  $target_post_id, $source_post_id  ) {
    $target_post_id = (int) $target_post_id;
    $source_post_id = (int) $source_post_id;
    if ( $target_post_id <= 0 || $source_post_id <= 0 || $target_post_id === $source_post_id ) {
        return;
    }
    update_post_meta( $target_post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META, $source_post_id );
    update_post_meta( $target_post_id, FLUENTOR_TRANSLATION_SOURCE_LANG_META, fluentor_get_post_language( $source_post_id ) );
    $signature = fluentor_get_cached_source_signature( $source_post_id );
    if ( $signature !== '' ) {
        update_post_meta( $target_post_id, FLUENTOR_SOURCE_SIGNATURE_META, $signature );
    }
    delete_post_meta( $target_post_id, FLUENTOR_TRANSLATION_OUTDATED_META );
}

/**
 * Drop a translation's source reference when it no longer points at a live
 * sibling, and follow the recorded source language to a surviving member.
 *
 * @param int   $post_id       Translation post ID.
 * @param int[] $group_post_ids Known members of the translation group.
 * @return void
 */
function fluentor_reanchor_translation_source(  $post_id, array $group_post_ids = []  ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return;
    }
    $group_post_ids = array_values( array_filter( array_map( 'intval', $group_post_ids ) ) );
    if ( empty( $group_post_ids ) ) {
        $group_post_ids = array_values( array_map( 'intval', fluentor_get_post_translations( $post_id, true ) ) );
    }
    $post_language = fluentor_get_post_language( $post_id );
    $recorded_source = (int) get_post_meta( $post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META, true );
    $recorded_source_status = ( $recorded_source > 0 ? get_post_status( $recorded_source ) : false );
    $source_is_usable = $recorded_source > 0 && $recorded_source !== $post_id && $recorded_source_status !== false && $recorded_source_status !== 'trash' && in_array( $recorded_source, $group_post_ids, true ) && fluentor_get_post_language( $recorded_source ) !== $post_language;
    if ( $source_is_usable ) {
        return;
    }
    // Follow the recorded source language to a surviving sibling before the
    // reference is dropped, so an existing relationship is not lost.
    $replacement_source = 0;
    $recorded_language = (string) get_post_meta( $post_id, FLUENTOR_TRANSLATION_SOURCE_LANG_META, true );
    if ( $recorded_language !== '' && $recorded_language !== $post_language ) {
        foreach ( $group_post_ids as $candidate_post_id ) {
            if ( $candidate_post_id !== $post_id && fluentor_get_post_language( $candidate_post_id ) === $recorded_language ) {
                $replacement_source = $candidate_post_id;
                break;
            }
        }
    }
    delete_post_meta( $post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META );
    delete_post_meta( $post_id, FLUENTOR_TRANSLATION_SOURCE_LANG_META );
    delete_post_meta( $post_id, FLUENTOR_TRANSLATION_OUTDATED_META );
    // Only re-anchor when the candidate is not itself a translation of this
    // post, so the relationship never becomes mutual.
    if ( $replacement_source > 0 && (int) get_post_meta( $replacement_source, FLUENTOR_TRANSLATION_SOURCE_POST_META, true ) !== $post_id ) {
        fluentor_anchor_translation_to_source( $post_id, $replacement_source );
    }
}

/**
 * Keep translation groups consistent when a member is trashed or deleted.
 *
 * Trashing already drops the removed post's own group meta (see
 * fluentor_remove_translation_group_meta_on_trash()), but the surviving
 * members must not keep pointing at it as their source, or the next save of a
 * survivor would compare against a post that is gone.
 *
 * @param int $post_id Removed post ID.
 * @return void
 */
function fluentor_reanchor_translations_after_removal(  $post_id  ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 || wp_is_post_revision( $post_id ) ) {
        return;
    }
    $translations = fluentor_get_post_translations( $post_id, true );
    if ( count( $translations ) < 2 ) {
        return;
    }
    $group_post_ids = [];
    foreach ( $translations as $translation_post_id ) {
        $translation_post_id = (int) $translation_post_id;
        if ( $translation_post_id > 0 && $translation_post_id !== $post_id ) {
            $group_post_ids[] = $translation_post_id;
        }
    }
    foreach ( $group_post_ids as $translation_post_id ) {
        if ( (int) get_post_meta( $translation_post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META, true ) !== $post_id ) {
            continue;
        }
        fluentor_reanchor_translation_source( $translation_post_id, $group_post_ids );
    }
    if ( function_exists( 'fluentor_invalidate_translation_group_cache' ) ) {
        fluentor_invalidate_translation_group_cache( $post_id );
    }
}

add_action( 'wp_trash_post', 'fluentor_reanchor_translations_after_removal' );
add_action( 'before_delete_post', 'fluentor_reanchor_translations_after_removal' );
/**
 * Detect whether a translated post is outdated.
 *
 * The stored flag is treated as a hint: the resolved source's current
 * signature is compared with the signature the translation was built from. A
 * match means the flag is stale (for example written by a save that only
 * touched the modified date), so it is cleared here and the status self-heals
 * instead of requiring a re-translate.
 *
 * @param int $target_post_id Target post ID.
 * @return bool
 */
function fluentor_is_translation_outdated(  $target_post_id  ) {
    $target_post_id = (int) $target_post_id;
    if ( $target_post_id <= 0 ) {
        return false;
    }
    if ( !get_post_meta( $target_post_id, FLUENTOR_TRANSLATION_OUTDATED_META, true ) ) {
        return false;
    }
    $source_post_id = fluentor_resolve_translation_source_post_id( $target_post_id );
    if ( $source_post_id <= 0 ) {
        // Nothing left to compare against, so the translation cannot be stale.
        delete_post_meta( $target_post_id, FLUENTOR_TRANSLATION_OUTDATED_META );
        return false;
    }
    $baseline = (string) get_post_meta( $target_post_id, FLUENTOR_SOURCE_SIGNATURE_META, true );
    if ( $baseline === '' ) {
        return true;
    }
    $current_signature = fluentor_get_cached_source_signature( $source_post_id );
    if ( $current_signature !== '' && hash_equals( $baseline, $current_signature ) ) {
        delete_post_meta( $target_post_id, FLUENTOR_TRANSLATION_OUTDATED_META );
        return false;
    }
    return true;
}

/**
 * Mark a translation outdated when its source content actually changed.
 *
 * Only the post a translation was built from can mark it outdated, so saving a
 * translation never flags its source or its siblings. The stored signature is
 * the baseline: it is compared, never overwritten here, because the apply path
 * owns the source reference and the baseline.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 * @return void
 */
function fluentor_mark_translation_siblings_outdated(  $post_id, $post  ) {
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || !$post instanceof WP_Post ) {
        return;
    }
    // Trashing is not a content change; the removal hook re-anchors instead.
    if ( $post->post_status === 'trash' ) {
        return;
    }
    // Ignore the plugin's own translated-post writes.
    if ( function_exists( 'fluentor_get_translation_insert_context' ) && !empty( fluentor_get_translation_insert_context() ) ) {
        return;
    }
    // Include scheduled/pending translations so saving the source marks them
    // outdated too; they are valid siblings even before they publish.
    $translations = fluentor_get_post_translations( $post_id, true );
    if ( count( $translations ) < 2 ) {
        return;
    }
    $source_language = fluentor_get_post_language( $post_id );
    $source_signature = fluentor_build_source_signature( $post_id );
    foreach ( $translations as $language_code => $translation_post_id ) {
        $translation_post_id = (int) $translation_post_id;
        if ( $translation_post_id <= 0 || $translation_post_id === (int) $post_id || $language_code === $source_language ) {
            continue;
        }
        if ( fluentor_resolve_translation_source_post_id( $translation_post_id ) !== (int) $post_id ) {
            // The saved post is not this translation's source, so nothing
            // about it is stale.
            continue;
        }
        $baseline = (string) get_post_meta( $translation_post_id, FLUENTOR_SOURCE_SIGNATURE_META, true );
        if ( $baseline !== '' && $source_signature !== '' && hash_equals( $baseline, $source_signature ) ) {
            // The content the translation was built from is unchanged.
            delete_post_meta( $translation_post_id, FLUENTOR_TRANSLATION_OUTDATED_META );
            continue;
        }
        update_post_meta( $translation_post_id, FLUENTOR_TRANSLATION_OUTDATED_META, 1 );
    }
}

add_action(
    'save_post',
    'fluentor_mark_translation_siblings_outdated',
    20,
    2
);
/**
 * Clear Theme Builder conditions cache whenever an Elementor template is saved.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post Post object.
 * @param bool    $update Whether this is an existing post update.
 * @return void
 */
function fluentor_maybe_clear_theme_builder_conditions_cache_on_template_save(  $post_id, $post, $update  ) {
    if ( !$post instanceof WP_Post || $post->post_type !== 'elementor_library' || wp_is_post_revision( $post_id ) || defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || !function_exists( 'fluentor_clear_elementor_theme_builder_conditions_cache' ) ) {
        return;
    }
    fluentor_clear_elementor_theme_builder_conditions_cache( ( $update ? 'elementor_template_updated' : 'elementor_template_saved' ), (int) $post_id );
}

add_action(
    'save_post_elementor_library',
    'fluentor_maybe_clear_theme_builder_conditions_cache_on_template_save',
    30,
    3
);
/**
 * Remove translation group membership when a post is trashed.
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post Post object.
 * @return void
 */
function fluentor_remove_translation_group_meta_on_trash(  $new_status, $old_status, $post  ) {
    if ( !$post instanceof WP_Post || $new_status !== 'trash' || $old_status === 'trash' ) {
        return;
    }
    $translation_group = (string) get_post_meta( $post->ID, FLUENTOR_POST_TRANSLATION_GROUP_META, true );
    if ( $translation_group === '' ) {
        return;
    }
    delete_post_meta( $post->ID, FLUENTOR_POST_TRANSLATION_GROUP_META );
    if ( function_exists( 'fluentor_invalidate_translation_group_cache' ) ) {
        fluentor_invalidate_translation_group_cache( $translation_group );
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Removed translation group meta from trashed post.', 'DEBUG', [
            'post_id'                   => (int) $post->ID,
            'post_type'                 => (string) $post->post_type,
            'old_status'                => (string) $old_status,
            'new_status'                => (string) $new_status,
            'removed_translation_group' => $translation_group,
        ] );
    }
    if ( $post->post_type === 'elementor_library' && function_exists( 'fluentor_clear_elementor_theme_builder_conditions_cache' ) ) {
        fluentor_clear_elementor_theme_builder_conditions_cache( 'elementor_template_trashed', (int) $post->ID );
    }
}

add_action(
    'transition_post_status',
    'fluentor_remove_translation_group_meta_on_trash',
    10,
    3
);
/**
 * Copy source term meta to a translated sibling, excluding translation internals.
 *
 * @param int $source_term_id Source term ID.
 * @param int $target_term_id Target term ID.
 * @return void
 */
function fluentor_copy_term_meta_to_translation(  $source_term_id, $target_term_id  ) {
    $protected = [FLUENTOR_TERM_LANGUAGE_META, FLUENTOR_TERM_TRANSLATION_GROUP_META];
    $existing = get_term_meta( (int) $target_term_id, '', false );
    foreach ( $existing as $meta_key => $values ) {
        if ( in_array( $meta_key, $protected, true ) ) {
            continue;
        }
        delete_term_meta( (int) $target_term_id, $meta_key );
    }
    $source_meta = get_term_meta( (int) $source_term_id, '', false );
    foreach ( $source_meta as $meta_key => $values ) {
        if ( in_array( $meta_key, $protected, true ) ) {
            continue;
        }
        foreach ( (array) $values as $value ) {
            add_term_meta( (int) $target_term_id, $meta_key, maybe_unserialize( $value ) );
        }
    }
}
