<?php
/**
 * What a WordPress page actually is, from the Pages tab's point of view.
 *
 * One definition of "blank", "has its Lesuto module", and "designed layout" shared by the
 * Pages tab status column, the Command Center sync, and the blank-page auto-fill.
 *
 * @package Lesuto_Chameleon_Commerce
 */

defined( 'ABSPATH' ) || exit;

final class Lesuto_Page_State {

    public const LIVE        = 'live';
    public const DRAFT       = 'draft';
    public const EMPTY       = 'empty';
    public const NO_MODULE   = 'no-module';
    public const SLUG_IN_USE = 'slug-in-use';
    public const NOT_CREATED = 'not-created';

    /** Page keys whose blank WordPress page renders its module without being filled. */
    public const AUTOFILL_KEYS = [ 'collections', 'brands', 'login', 'register', 'account', 'cart' ];

    /**
     * Page builders keep their layout outside post_content, or wrap it in their own markup.
     */
    public static function has_builder_layout( int $post_id, string $content ): bool {
        if ( $post_id ) {
            if ( get_post_meta( $post_id, '_elementor_edit_mode', true ) === 'builder' ) {
                return true;
            }
            if ( get_post_meta( $post_id, '_et_pb_use_builder', true ) === 'on' ) {
                return true;
            }
            $beaver = get_post_meta( $post_id, '_fl_builder_enabled', true );
            if ( $beaver === '1' || $beaver === 1 || $beaver === true ) {
                return true;
            }
        }
        if ( strpos( $content, '[et_pb_' ) !== false ) {
            return true;
        }
        return strpos( $content, 'elementor-' ) !== false || strpos( $content, 'data-elementor' ) !== false;
    }

    /** Elements that are content even though they carry no text. */
    private const NON_TEXT_CONTENT = '/<(?:img|picture|svg|video|audio|iframe|embed|object|canvas|form|input|select|textarea|button|script)\b/i';

    /** Self-closing (dynamic) block comments: reusable blocks, template parts, queries. They render real content. */
    private const DYNAMIC_BLOCK = '/<!--\s*wp:[a-z0-9_\/-]+(?:\s+\{.*?\})?\s*\/-->/s';

    /**
     * True when the page has no visible content and no builder layout. Media, embeds, forms, and
     * dynamic blocks count as content: they hold no text but are the merchant's page.
     */
    public static function is_blank( \WP_Post $post ): bool {
        $content = (string) $post->post_content;
        if ( self::has_builder_layout( (int) $post->ID, $content ) ) {
            return false;
        }
        if ( preg_match( self::DYNAMIC_BLOCK, $content ) || preg_match( self::NON_TEXT_CONTENT, $content ) ) {
            return false;
        }
        $text = html_entity_decode( wp_strip_all_tags( self::strip_comments( $content ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) ) === '';
    }

    /** Strip block comments so an empty Gutenberg wrapper counts as blank. */
    private static function strip_comments( string $content ): string {
        return (string) preg_replace( '/<!--.*?-->/s', '', $content );
    }

    /**
     * Does the page carry the module for this page definition (shortcode in content, or inside
     * builder data)?
     *
     * @param array<string, mixed> $def Entry from Lesuto_Settings::get_page_definitions().
     */
    public static function has_module( \WP_Post $post, array $def ): bool {
        $tag = (string) ( $def['shortcode'] ?? '' );
        if ( $tag === '' ) {
            return false;
        }
        $haystacks = [ (string) $post->post_content ];
        $elementor = get_post_meta( (int) $post->ID, '_elementor_data', true );
        if ( is_string( $elementor ) && $elementor !== '' ) {
            $haystacks[] = $elementor;
        }
        $module = class_exists( 'Lesuto_Module_Config' ) ? (string) ( Lesuto_Module_Config::SHORTCODE_MODULE_MAP[ $tag ] ?? '' ) : '';
        foreach ( $haystacks as $haystack ) {
            if ( preg_match( '/\[' . preg_quote( $tag, '/' ) . '(?:\s|\])/', $haystack ) ) {
                return true;
            }
            if ( $module !== '' && preg_match( '/\[lesuto_module\b[^\]]*key=\\\\?"' . preg_quote( $module, '/' ) . '\\\\?"/', $haystack ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * The WordPress page the merchant mapped to this Lesuto page type. Meta match only.
     */
    public static function mapped_page( string $page_key ): ?\WP_Post {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        $pages = get_posts( [
            'post_type'      => 'page',
            'meta_key'       => '_lesuto_page_type',
            'meta_value'     => $page_key,
            'posts_per_page' => 1,
            'post_status'    => 'any',
            'no_found_rows'  => true,
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        return ! empty( $pages ) && $pages[0] instanceof \WP_Post ? $pages[0] : null;
    }

    /**
     * A page at the default slug that is not mapped to this Lesuto type. It belongs to the
     * merchant and is never adopted just because the slug matches.
     */
    public static function slug_conflict( string $page_key, string $default_slug ): ?\WP_Post {
        $page = get_page_by_path( $default_slug );
        if ( ! $page instanceof \WP_Post ) {
            return null;
        }
        $type = (string) get_post_meta( (int) $page->ID, '_lesuto_page_type', true );
        return $type === $page_key ? null : $page;
    }

    /**
     * Status for one Pages tab row.
     *
     * @param array<string, mixed> $def
     * @return array{status: string, post: ?\WP_Post}
     */
    public static function status( string $page_key, array $def ): array {
        $mapped = self::mapped_page( $page_key );
        if ( $mapped instanceof \WP_Post ) {
            if ( $mapped->post_status !== 'publish' ) {
                return [ 'status' => self::DRAFT, 'post' => $mapped ];
            }
            if ( self::has_module( $mapped, $def ) ) {
                return [ 'status' => self::LIVE, 'post' => $mapped ];
            }
            if ( self::is_blank( $mapped ) ) {
                return [ 'status' => self::EMPTY, 'post' => $mapped ];
            }
            return [ 'status' => self::NO_MODULE, 'post' => $mapped ];
        }
        $conflict = self::slug_conflict( $page_key, (string) ( $def['default_slug'] ?? '' ) );
        if ( $conflict instanceof \WP_Post ) {
            return [ 'status' => self::SLUG_IN_USE, 'post' => $conflict ];
        }
        return [ 'status' => self::NOT_CREATED, 'post' => null ];
    }

    /**
     * A free slug suggestion for a row whose default slug belongs to a merchant page.
     */
    public static function free_slug( string $default_slug ): string {
        $candidate = sanitize_title( $default_slug . '-lesuto' );
        $n         = 2;
        while ( get_page_by_path( $candidate ) instanceof \WP_Post ) {
            $candidate = sanitize_title( $default_slug . '-lesuto-' . $n );
            ++$n;
        }
        return $candidate;
    }

    /**
     * Page key of the page being viewed, for the blank-page auto-fill: the mapped
     * _lesuto_page_type, else the default slug of an auto-fill page type.
     */
    public static function autofill_key_for( \WP_Post $post, array $defs ): string {
        $type = (string) get_post_meta( (int) $post->ID, '_lesuto_page_type', true );
        if ( $type !== '' ) {
            return in_array( $type, self::AUTOFILL_KEYS, true ) ? $type : '';
        }
        foreach ( self::AUTOFILL_KEYS as $key ) {
            if ( isset( $defs[ $key ]['default_slug'] ) && $defs[ $key ]['default_slug'] === $post->post_name && (int) $post->post_parent === 0 ) {
                return $key;
            }
        }
        return '';
    }
}

