<?php

namespace Zeventra;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

class Helper {

    public static function get_options( $opt_id, $default = '' ) {
        static $zozo_eventcalendar = null;

        if ( null === $zozo_eventcalendar ) {
            $zozo_eventcalendar = get_option( 'zozo_eventcalendar' );
            if ( ! is_array( $zozo_eventcalendar ) ) {
                $zozo_eventcalendar = array();
            }
        }

        return isset( $zozo_eventcalendar[ $opt_id ] ) && $zozo_eventcalendar[ $opt_id ] != '' ? $zozo_eventcalendar[ $opt_id ] : $default;
    }

    /**
     * Resolve a stored color option to a sanitized hex value.
     *
     * Color fields are saved as array( 'normal' => '#hex' ). Legacy values may be a plain string.
     *
     * @param mixed  $value   Stored option value.
     * @param string $default Fallback hex color.
     * @return string
     */
    public static function get_hex_color( $value, $default = '' ) {
        if ( is_array( $value ) ) {
            if ( isset( $value['normal'] ) && '' !== $value['normal'] ) {
                $value = $value['normal'];
            } else {
                $first = reset( $value );
                $value = is_string( $first ) ? $first : '';
            }
        }

        if ( ! is_string( $value ) || '' === $value ) {
            return $default;
        }

        $sanitized = sanitize_hex_color( $value );

        return $sanitized ? $sanitized : $default;
    }

    /**
     * Global Appearance brand colors.
     *
     * Prefers the new color-picker array format. Falls back to a sanitized hex string
     * only when it is a valid hex (avoids empty output). Defaults always apply when unset.
     *
     * @return array{primary:string,secondary:string}
     */
    public static function get_brand_colors() {
        $opts = get_option( 'zozo_eventcalendar', array() );
        if ( ! is_array( $opts ) ) {
            $opts = array();
        }

        $primary_raw   = $opts['primary_color'] ?? '';
        $secondary_raw = $opts['secondary_color'] ?? '';

        // New Appearance pickers store array( 'normal' => '#hex' ).
        // Accept a plain hex string only if it validates; otherwise use defaults.
        $primary = '';
        if ( is_array( $primary_raw ) ) {
            $primary = self::get_hex_color( $primary_raw, '' );
        } elseif ( is_string( $primary_raw ) && sanitize_hex_color( $primary_raw ) ) {
            // Prefer array format; allow validated hex for robustness after import/legacy saves.
            $primary = sanitize_hex_color( $primary_raw );
        }

        $secondary = '';
        if ( is_array( $secondary_raw ) ) {
            $secondary = self::get_hex_color( $secondary_raw, '' );
        } elseif ( is_string( $secondary_raw ) && sanitize_hex_color( $secondary_raw ) ) {
            $secondary = sanitize_hex_color( $secondary_raw );
        }

        return array(
            'primary'   => $primary ? $primary : '#00AFFF',
            'secondary' => $secondary ? $secondary : '#384850',
        );
    }

    /**
     * Cache-busting version fragment for brand colors.
     *
     * @return string
     */
    public static function get_brand_colors_version() {
        $colors = self::get_brand_colors();

        return substr( md5( $colors['primary'] . '|' . $colors['secondary'] ), 0, 10 );
    }

    /**
     * CSS custom properties for the global Appearance colors.
     *
     * @return string
     */
    public static function get_brand_root_css() {
        $colors = self::get_brand_colors();

        return sprintf(
            ':root{--zozo-primary-color:%1$s;--zozo-secondary-color:%2$s;--zozo-primary:var(--zozo-primary-color);--zozo-secondary:var(--zozo-secondary-color);}',
            esc_attr( $colors['primary'] ),
            esc_attr( $colors['secondary'] )
        );
    }

    /**
     * Attach brand color CSS variables to an enqueued stylesheet handle.
     *
     * @param string $handle Style handle.
     * @return void
     */
    public static function enqueue_brand_styles( $handle ) {
        if ( ! $handle || ! wp_style_is( $handle, 'enqueued' ) ) {
            return;
        }

        wp_add_inline_style( $handle, self::get_brand_root_css() );
    }

    public static function find_in_array( $item, $array ) {
        if ( is_array( $array ) && in_array( $item, $array ) ) {
            return true;
        }
        return false;
    }

    public static function get_allowed_tags() {
        $allowed_tags = [
            'a'       => [
                'href'   => true,
                'title'  => true,
                'class'  => true,
                'rel'    => true,
                'id'     => true,
                'style'  => true,
                'target' => true,
                'download' => true,
                'aria-label' => true,
                'data-mfp-src' => true,
                'data-elementor-open-lightbox' => true,
            ],
            'i'		=> [
                'class'	=> true,
            ],
            'form' => [
                'action'        => true,
                'method'        => true,
                'accept'        => true,
                'accept-charset'=> true,
                'autocomplete'  => true,
                'enctype'       => true,
                'name'          => true,
                'id'            => true,
                'class'         => true,
                'style'         => true,
                'target'        => true,
                'novalidate'    => true,
                'rel'           => true,
            ],
            'input' => [
                'type'          => true,
                'name'          => true,
                'value'         => true,
                'placeholder'   => true,
                'checked'       => true,
                'selected'      => true,
                'disabled'      => true,
                'readonly'      => true,
                'required'      => true,
                'min'           => true,
                'max'           => true,
                'maxLength'     => true,
                'maxlength'     => true,
                'minLength'     => true,
                'minlength'     => true,
                'step'          => true,
                'autocomplete'  => true,
                'pattern'       => true,
                'id'            => true,
                'class'         => true,
                'style'         => true,
            ],
            'button' => [
                'type'          => true,
                'name'          => true,
                'value'         => true,
                'placeholder'   => true,
                'checked'       => true,
                'selected'      => true,
                'disabled'      => true,
                'readonly'      => true,
                'required'      => true,
                'min'           => true,
                'max'           => true,
                'maxLength'     => true,
                'minLength'     => true,
                'step'          => true,
                'autocomplete'  => true,
                'pattern'       => true,
                'id'            => true,
                'class'         => true,
                'style'         => true,
                'aria-label'    => true,
            ],
            'label' => [
                'for'    => true,
                'id'     => true,
                'class'  => true,
                'style'  => true,
            ],
            'select' => [
                'name'          => true,
                'value'         => true,
                'placeholder'   => true,
                'checked'       => true,
                'selected'      => true,
                'disabled'      => true,
                'readonly'      => true,
                'required'      => true,
                'min'           => true,
                'max'           => true,
                'maxLength'     => true,
                'minLength'     => true,
                'step'          => true,
                'autocomplete'  => true,
                'pattern'       => true,
                'id'            => true,
                'class'         => true,
                'style'         => true,
            ],
            'option' => [
                'value'         => true,
                'placeholder'   => true,
                'checked'       => true,
                'selected'      => true,
                'disabled'      => true,
                'readonly'      => true,
                'required'      => true,
                'min'           => true,
                'max'           => true,
                'maxLength'     => true,
                'minLength'     => true,
                'step'          => true,
                'autocomplete'  => true,
                'pattern'       => true,
                'id'            => true,
                'class'         => true,
                'style'         => true,
            ],
            'optgroup' => [
                'label'         => true,
                'disabled'      => true,
                'class'     	=> true,
            ],
            'textarea' => [
                'name'          => true,
                'value'         => true,
                'placeholder'   => true,
                'rows'          => true,
                'checked'       => true,
                'selected'      => true,
                'disabled'      => true,
                'readonly'      => true,
                'required'      => true,
                'min'           => true,
                'max'           => true,
                'maxLength'     => true,
                'minLength'     => true,
                'step'          => true,
                'autocomplete'  => true,
                'pattern'       => true,
                'id'            => true,
                'class'         => true,
                'style'         => true,
            ],
            'fieldset' => [
                'disabled'  	=> true,
                'form'      	=> true,
                'name'      	=> true,
                'legend'        => true,
                'id'            => true,
                'class'         => true,
                'style'         => true,
            ],
            'legend' => [
                'align'         => true,
                'id'    		=> true,
                'class' 		=> true,
                'style' 		=> true,
            ],
            'q'       => [
                'cite'  => true,
                'class' => true,
                'id'    => true,
            ],
            'img'     => [
                'src'       => true,
                'alt'       => true,
                'title'     => true,
                'height'    => true,
                'width'     => true,
                'class'     => true,
                'id'        => true,
                'style'     => true,
                'loading'   => true,
                'srcset'    => true,
                'sizes'     => true,
                'decoding'  => true,
            ],
            'video' => [
                'src'            => true,
                'poster'         => true,
                'preload'        => true,
                'width'          => true,
                'height'         => true,
                'id'             => true,
                'class'          => true,
                'style'          => true,
                'title'          => true,
                'alt'            => true,
                'controls'       => true,
                'autoplay'       => true,
                'loop'           => true,
                'muted'          => true,
                'playsinline'    => true,
                'disablepictureinpicture' => true,
                'controlslist'   => true,
                'crossorigin'    => true,
                'tabindex'       => true,
            ],
            'audio' => [
                'src'            => true,
                'preload'        => true,
                'id'             => true,
                'class'          => true,
                'style'          => true,
                'title'          => true,
                'alt'            => true,
                'controls'       => true,
                'autoplay'       => true,
                'loop'           => true,
                'muted'          => true,
                'crossorigin'    => true,
                'controlslist'   => true,
                'tabindex'       => true,
            ],
            'source' => [
                'src'            => true,
                'type'           => true,
                'media'          => true,
                'sizes'          => true,
                'srcset'         => true,
            ],
            'track' => [
                'src'            => true,
                'kind'           => true,
                'label'          => true,
                'srclang'        => true,
                'default'        => true,
            ],
            'span'    => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'dfn'     => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'time'    => [
                'datetime' => true,
                'class'    => true,
                'id'       => true,
                'style'    => true,
            ],
            'cite'    => [
                'title' => true,
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'hr'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'b'       => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'p'       => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'i'       => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'u'       => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            's'       => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'br'      => [],
            'em'      => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'code'    => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'mark'    => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'small'   => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'abbr'    => [
                'title' => true,
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'strong'  => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'del'     => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'ins'     => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'sub'     => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'sup'     => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'div'     => [
                'class'              => true,
                'id'                 => true,
                'style'              => true,
                'aria-live'          => true,
                'aria-label'         => true,
                'role'               => true,
                'hidden'             => true,
                'data-attachment-id' => true,
                'data-id'            => true,
                'data-event-id'      => true,
                'data-zeventra-map'  => true,
            ],
            'strike'  => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'acronym' => [],
            'h1'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'h2'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'h3'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'h4'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'h5'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'h6'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'center'  => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'ul'      => [
                'class'     => true,
                'id'        => true,
                'style'     => true,
                'aria-live' => true,
            ],
            'ol'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'li'      => [
                'class'         => true,
                'id'            => true,
                'style'         => true,
                'data-file-url' => true,
            ],
            'table'   => [
                'class' => true,
                'id'    => true,
                'style' => true,
                'dir'   => true,
                'align' => true,
            ],
            'thead'   => [
                'class' => true,
                'id'    => true,
                'style' => true,
                'align' => true,
            ],
            'tbody'   => [
                'class' => true,
                'id'    => true,
                'style' => true,
                'align' => true,
            ],
            'tfoot'   => [
                'class' => true,
                'id'    => true,
                'style' => true,
                'align' => true,
            ],
            'th'      => [
                'class'   => true,
                'id'      => true,
                'style'   => true,
                'align'   => true,
                'colspan' => true,
                'rowspan' => true,
            ],
            'tr'      => [
                'class' => true,
                'id'    => true,
                'style' => true,
                'align' => true,
            ],
            'td'     => [
                'class'   => true,
                'id'      => true,
                'style'   => true,
                'align'   => true,
                'colspan' => true,
                'rowspan' => true,
            ],
            'svg'   => [
                'class'           => true,
                'aria-hidden'     => true,
                'aria-labelledby' => true,
                'role'            => true,
                'xmlns'           => true,
                'width'           => true,
                'height'          => true,
                'viewbox'         => true
            ],
            'g'     => [ 'fill'  => true ],
            'title' => [ 'title' => true ],
            'path'     => [
                'd'    => true, 
                'fill' => true,
                'transform' => true 
            ],
            'i'      => [
                'class' => true,
                'id'    => true,
                'style' => true
            ],
            'header' => [
                'class' => true,
                'id'    => true,
                'style' => true,
            ],
            'iframe' => [
                'class'            => true,
                'id'               => true,
                'style'            => true,
                'title'            => true,
                'width'            => true,
                'height'           => true,
                'src'              => true,
                'allowfullscreen'  => true,
                'loading'          => true,
                'referrerpolicy'   => true,
                'frameborder'      => true,
                'allow'            => true,
            ],
        ];

        foreach ( $allowed_tags as $tag => $attrs ) {
            $allowed_tags[ $tag ]['data-*'] = true;
            $allowed_tags[ $tag ]['aria-*'] = true;
        }

        return $allowed_tags;
    }

    public function get_adjacent_term( $term_id, $taxonomy, $next = true, $orderby = 'name', $order = 'ASC' ) {
        $terms = get_terms( array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'orderby'    => $orderby,
            'order'      => $order,
        ) );

        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return false;
        }

        $term_ids = wp_list_pluck( $terms, 'term_id' );
        $current  = array_search( (int) $term_id, $term_ids, true );

        if ( false === $current ) {
            return false;
        }

        $target = $next ? $current + 1 : $current - 1;

        return isset( $terms[ $target ] ) ? $terms[ $target ] : false;
    }

    public function render_admin_nav_links( $current_page ) {
        $links = array(
			array(
				'url'   => admin_url( 'admin.php?page=zeventra' ),
				'label' => esc_html__( 'Dashboard', 'zeventra' ),
				'icon'  => 'dashicons-admin-home',
				'slug'  => 'toplevel_page_zeventra',
			),
			array(
				'url'   => admin_url( 'admin.php?page=zeventra-settings' ),
				'label' => esc_html__( 'Plugin Options', 'zeventra' ),
				'icon'  => 'dashicons-admin-tools',
				'slug'  => 'zozo_page_zeventra-settings',
			),
		);

        foreach ( $links as $link ) {
            $active = $current_page === $link['slug'] ? 'active-page' : '';
            echo '<a href="' . esc_url( $link['url'] ) . '" class="nav-theme-option ' . esc_attr( $active ) . '" data-id="' . esc_attr( $link['slug'] ) . '">';
            echo '<span class="dashicons ' . esc_attr( $link['icon'] ) . '"></span>';
            echo esc_html( $link['label'] );
            echo '</a>';
        }
    }

}