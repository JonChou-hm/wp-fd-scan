<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_Head_Output {
    public function __construct() {
        if ( $this->should_output() ) {
            add_filter( 'pre_get_document_title', [ $this, 'filter_title' ] );
            add_action( 'wp_head', [ $this, 'output_tags' ], 1 );
        }
    }

    /**
     * Only print our own tags when no SEO plugin is active. When one is,
     * the generated meta has been synced into it and it prints the tags —
     * printing ours too would create duplicate titles/descriptions/OG tags.
     */
    private function should_output(): bool {
        return ! PyCoreWeb_AI_Meta_Integrations::seo_plugin_active();
    }

    public function filter_title( string $title ): string {
        if ( ! is_singular() ) return $title;
        $t = get_post_meta( get_the_ID(), '_aiseometa_title', true );
        return $t ?: $title;
    }

    public function output_tags() {
        if ( ! is_singular() ) return;
        $id    = get_the_ID();
        $desc  = get_post_meta( $id, '_aiseometa_desc',     true );
        $ogt   = get_post_meta( $id, '_aiseometa_og_title', true );
        $ogd   = get_post_meta( $id, '_aiseometa_og_desc',  true );
        $sch   = get_post_meta( $id, '_aiseometa_schema',   true );
        $thumb = get_the_post_thumbnail_url( $id, 'large' );

        echo "\n<!-- PyCoreWeb AI Meta Generator -->\n";
        if ( $desc ) echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
        if ( $ogt  ) echo '<meta property="og:title" content="' . esc_attr( $ogt ) . '">' . "\n";
        if ( $ogd  ) echo '<meta property="og:description" content="' . esc_attr( $ogd ) . '">' . "\n";
        echo '<meta property="og:url" content="' . esc_url( get_permalink( $id ) ) . '">' . "\n";
        echo '<meta property="og:type" content="article">' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
        if ( $thumb ) echo '<meta property="og:image" content="' . esc_url( $thumb ) . '">' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
        if ( $ogt ) echo '<meta name="twitter:title" content="' . esc_attr( $ogt ) . '">' . "\n";
        if ( $ogd ) echo '<meta name="twitter:description" content="' . esc_attr( $ogd ) . '">' . "\n";

        if ( $sch ) {
            $schema = is_array( $sch ) ? $sch : json_decode( $sch, true );
            if ( $schema ) {
                wp_print_inline_script_tag(
                    wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ),
                    [ 'type' => 'application/ld+json' ]
                );
            }
        }
        echo "<!-- /PyCoreWeb AI Meta Generator -->\n";
    }
}
