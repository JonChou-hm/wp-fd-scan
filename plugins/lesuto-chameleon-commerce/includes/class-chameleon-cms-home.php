<?php
/**
 * Merchant homepage CMS → [lesuto_homepage] sections.
 *
 * The homepage content lives in the CMS plugin's `page(slug: "home") { blocks }` — the same
 * flat `StoreContent` object the storefront renders (chameleon-storefront/src/app/providers/
 * channel-provider.tsx). This maps it to the section arrays the shortcode renderers take.
 * Like the storefront, optional sections only show when their `*Enabled` flag is true.
 *
 * Guard: shared/test-utils/wordpress-cms-home.test.ts (every key read here exists on StoreContent).
 *
 * @package Lesuto_Chameleon_Commerce
 */

defined( 'ABSPATH' ) || exit;

final class Lesuto_Cms_Home {

    public const PAGE_SLUG = 'home';

    public const QUERY = 'query LesutoCmsHome { page(slug: "home") { blocks } }';

    /**
     * Section arrays keyed like the renderers expect (hero, about, valueProps, howItWorks,
     * testimonials, ctaBanner, faq, newsletter, contact). Empty sections are left out.
     *
     * @param mixed $blocks `page.blocks` — decoded JSON object, or its JSON string.
     */
    public static function sections_from_blocks( $blocks ): array {
        if ( is_string( $blocks ) ) {
            $blocks = json_decode( $blocks, true );
        }
        if ( ! is_array( $blocks ) ) {
            return [];
        }

        $sections = [
            'hero'         => self::hero( $blocks ),
            'about'        => self::about( $blocks ),
            'valueProps'   => self::enabled( $blocks, 'valuePropsEnabled' ) ? self::numbered( $blocks, 3, [
                'title' => 'valueProp%dTitle',
                'text'  => 'valueProp%dDesc',
            ], 'title' ) : [],
            'howItWorks'   => self::enabled( $blocks, 'howItWorksEnabled' ) ? self::numbered( $blocks, 3, [
                'title' => 'step%dTitle',
                'text'  => 'step%dDesc',
            ], 'title' ) : [],
            'testimonials' => self::enabled( $blocks, 'testimonialsEnabled' ) ? self::numbered( $blocks, 3, [
                'quote' => 'testimonial%dQuote',
                'name'  => 'testimonial%dName',
                'role'  => 'testimonial%dRole',
            ], 'quote' ) : [],
            'ctaBanner'    => self::enabled( $blocks, 'ctaEnabled' ) ? self::fields( $blocks, [
                'headline'    => 'ctaTitle',
                'subheadline' => 'ctaSubtitle',
                'ctaText'     => 'ctaButtonText',
                'ctaLink'     => 'ctaButtonLink',
            ], 'headline' ) : [],
            'faq'          => self::enabled( $blocks, 'faqEnabled' ) ? self::numbered( $blocks, 10, [
                'question' => 'faq%dQuestion',
                'answer'   => 'faq%dAnswer',
            ], 'question' ) : [],
            'newsletter'   => self::enabled( $blocks, 'newsletterEnabled' ) ? self::fields( $blocks, [
                'headline'    => 'newsletterTitle',
                'subheadline' => 'newsletterSubtitle',
            ] ) : [],
            'contact'      => self::fields( $blocks, [
                'email' => 'contactEmail',
                'phone' => 'contactPhone',
            ] ),
        ];

        return array_filter( $sections, static function ( $section ) {
            return ! empty( $section );
        } );
    }

    private static function hero( array $b ): array {
        $hero = self::fields( $b, [
            'headline'    => 'heroTitle',
            'subheadline' => 'heroSubtitle',
        ], 'headline' );
        if ( $hero && self::text( $b, 'heroStyle' ) === 'image' && self::text( $b, 'heroImageUrl' ) !== '' ) {
            $hero['backgroundImage'] = self::text( $b, 'heroImageUrl' );
        }
        return $hero;
    }

    private static function about( array $b ): array {
        return self::fields( $b, [ 'text' => 'aboutUs' ], 'text' );
    }

    private static function enabled( array $b, string $flag ): bool {
        return isset( $b[ $flag ] ) && true === $b[ $flag ];
    }

    private static function text( array $b, string $key ): string {
        return isset( $b[ $key ] ) && is_scalar( $b[ $key ] ) ? trim( (string) $b[ $key ] ) : '';
    }

    /**
     * Copy non-empty block fields into a section. Returns [] when `$required` is empty
     * (or, without `$required`, when every field is empty).
     *
     * @param array<string,string> $map section key => block key
     */
    private static function fields( array $b, array $map, string $required = '' ): array {
        $out = [];
        foreach ( $map as $to => $from ) {
            $value = self::text( $b, $from );
            if ( '' !== $value ) {
                $out[ $to ] = $value;
            }
        }
        if ( '' !== $required && ! isset( $out[ $required ] ) ) {
            return [];
        }
        return $out;
    }

    /**
     * Numbered block fields (`faq1Question`, `faq2Question`, …) into a list of items.
     *
     * @param array<string,string> $map section key => sprintf pattern with %d
     */
    private static function numbered( array $b, int $count, array $map, string $required ): array {
        $items = [];
        for ( $i = 1; $i <= $count; $i++ ) {
            $keys = [];
            foreach ( $map as $to => $pattern ) {
                $keys[ $to ] = sprintf( $pattern, $i );
            }
            $item = self::fields( $b, $keys, $required );
            if ( $item ) {
                $items[] = $item;
            }
        }
        return $items;
    }
}
