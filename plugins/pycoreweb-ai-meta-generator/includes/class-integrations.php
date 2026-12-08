<?php
/**
 * PyCoreWeb_AI_Meta_Integrations
 * Knows which SEO plugins PyCoreWeb AI Meta Generator can sync to, how to detect them and
 * which post meta keys they read.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_Integrations {

    /**
     * Integration definitions.
     *
     * 'fields' maps PyCoreWeb AI Meta Generator data keys to the SEO plugin's post meta keys.
     *
     * @return array<string, array{label:string, option:string, fields:array<string,string>}>
     */
    public static function all(): array {
        $list = [
            'yoast' => [
                'label'  => 'Yoast SEO',
                'option' => 'aiseometa_compat_yoast',
                'fields' => [
                    'meta_title' => '_yoast_wpseo_title',
                    'meta_desc'  => '_yoast_wpseo_metadesc',
                    'og_title'   => '_yoast_wpseo_opengraph-title',
                    'og_desc'    => '_yoast_wpseo_opengraph-description',
                ],
            ],
            'aioseo' => [
                'label'  => 'All in One SEO',
                'option' => 'aiseometa_compat_aioseo',
                'fields' => [
                    'meta_title' => '_aioseo_title',
                    'meta_desc'  => '_aioseo_description',
                ],
            ],
            'rank' => [
                'label'  => 'Rank Math SEO',
                'option' => 'aiseometa_compat_rank',
                'fields' => [
                    'meta_title' => 'rank_math_title',
                    'meta_desc'  => 'rank_math_description',
                    'og_title'   => 'rank_math_facebook_title',
                    'og_desc'    => 'rank_math_facebook_description',
                ],
            ],
            'pirajki' => [
                'label'  => 'Pirajki SEO',
                'option' => 'aiseometa_compat_pirajki',
                'fields' => [
                    'meta_title' => '_pirajki_seo_title',
                    'meta_desc'  => '_pirajki_seo_description',
                    'og_title'   => '_pirajki_seo_og_title',
                    'og_desc'    => '_pirajki_seo_og_description',
                ],
            ],
        ];

        return (array) apply_filters( 'aiseometa_integrations', $list );
    }

    /** Is the SEO plugin itself active on this site? */
    public static function is_active( string $key ): bool {
        switch ( $key ) {
            case 'yoast':   return defined( 'WPSEO_VERSION' );
            case 'aioseo':  return defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' );
            case 'rank':    return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
            case 'pirajki': return defined( 'PIRAJKI_SEO_VERSION' );
        }
        return (bool) apply_filters( 'aiseometa_integration_active', false, $key );
    }

    /**
     * Should generated meta be written into this plugin's fields?
     * Always when the plugin is active; otherwise only when forced in settings
     * (useful for pre-filling data before switching SEO plugins).
     */
    public static function should_sync( string $key ): bool {
        $all = self::all();
        if ( ! isset( $all[ $key ] ) ) return false;
        return self::is_active( $key ) || (bool) get_option( $all[ $key ]['option'] );
    }

    /** Is any supported SEO plugin active (then it outputs the head tags, not us)? */
    public static function seo_plugin_active(): bool {
        foreach ( array_keys( self::all() ) as $key ) {
            if ( self::is_active( $key ) ) return true;
        }
        return false;
    }

    /**
     * Write PyCoreWeb AI Meta Generator data into every SEO plugin that should receive it.
     * Empty values are skipped so they never wipe existing data.
     *
     * @return string[] Labels of the plugins that were updated.
     */
    public static function sync( int $post_id, array $data ): array {
        $synced = [];
        foreach ( self::all() as $key => $def ) {
            if ( ! self::should_sync( $key ) ) continue;
            $wrote = false;
            foreach ( $def['fields'] as $data_key => $meta_key ) {
                $value = isset( $data[ $data_key ] ) ? (string) $data[ $data_key ] : '';
                if ( '' === $value ) continue;
                update_post_meta( $post_id, $meta_key, $value );
                $wrote = true;
            }
            if ( $wrote ) $synced[] = $def['label'];
        }
        return $synced;
    }
}
