<?php
/**
 * OAIB_SEO — Lite schema injection.
 *
 * Lite version emits ONLY a basic Article JSON-LD schema in the page <head>
 * for posts the plugin generated. No FAQ schema, no internal-link injection,
 * no Yoast/RankMath integration, no webhooks.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_SEO {

    public static function init() {
        add_action( 'wp_head', [ __CLASS__, 'output_head_schema' ], 5 );
    }

    public static function build_article_schema( $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post ) return null;

        return [
            '@context'      => 'https://schema.org',
            '@type'         => 'Article',
            'headline'      => get_the_title( $post ),
            'datePublished' => get_the_date( 'c', $post ),
            'dateModified'  => get_the_modified_date( 'c', $post ),
            'author'        => [
                '@type' => 'Person',
                'name'  => get_the_author_meta( 'display_name', $post->post_author ),
            ],
            'mainEntityOfPage' => get_permalink( $post ),
        ];
    }

    public static function output_head_schema() {
        if ( ! is_singular() ) return;
        $schemas = get_post_meta( get_the_ID(), '_oaib_schemas', true );
        if ( ! is_array( $schemas ) || empty( $schemas ) ) return;

        foreach ( $schemas as $s ) {
            // The JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS flags
            // already encode every character that could break out of the surrounding
            // <script> tag (including any literal </script> in AI-generated text), so
            // additional escaping would corrupt the JSON. Plugin Check can't see that.
            $json = wp_json_encode( $s, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS );
            if ( $json ) {
                echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
        }
    }
}

OAIB_SEO::init();
