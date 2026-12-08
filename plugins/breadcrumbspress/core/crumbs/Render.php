<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Crumbs;

use Dev4Press\v56\Core\Quick\Sanitize;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Render {
    private $seq = 0;

    private function __construct() {
    }

    public static function instance() : Render {
        static $instance = null;
        if ( !isset( $instance ) ) {
            $instance = new Render();
        }
        return $instance;
    }

    private function _aria_label() {
        return apply_filters( 'breadcrumbspress_nav_aria_label', 'breadcrumb' );
    }

    private function _sequence_id() : string {
        $this->seq++;
        return 'breadcrumbs-seq-' . $this->seq;
    }

    /**
     * @param \Dev4Press\Plugin\BreadcrumbsPress\Data\Crumb[] $breadcrumbs
     * @param array                                           $args
     *
     * @return string
     */
    public function html( array $breadcrumbs, array $args = array() ) : string {
        $defaults = array(
            'list'      => 'ol',
            'id'        => '',
            'class'     => '',
            'font_size' => '',
            'align'     => '',
            'hide'      => null,
        );
        $args = wp_parse_args( $args, $defaults );
        $hide = false;
        $id = sanitize_html_class( $args['id'] );
        if ( $id === '' ) {
            $id = $this->_sequence_id();
        }
        $list = ( $args['list'] === 'ol' ? 'ol' : 'ul' );
        $classes = array('breadcrumbs-block-wrapper');
        if ( !empty( $args['class'] ) ) {
            $classes[] = Sanitize::html_classes( $args['class'] );
        }
        $render = '<div id="' . esc_attr( $id ) . '" class="' . esc_attr( join( ' ', $classes ) ) . '">';
        $render .= '<nav role="navigation" aria-label="' . esc_attr( $this->_aria_label() ) . '">';
        $render .= '<' . $list . '>';
        $i = 0;
        $items = count( $breadcrumbs );
        foreach ( $breadcrumbs as $crumb ) {
            if ( $crumb ) {
                $extra = '';
                $render .= '<li class="' . esc_attr( $crumb->get_css_classes( $i + 1, $extra ) ) . '">';
                if ( !$crumb->is_current() && !empty( $crumb->url ) ) {
                    $render .= '<a href="' . esc_url( $crumb->url ) . '" ' . $crumb->get_tag_attributes() . '>' . $crumb->get_display() . '</a>';
                } else {
                    $aria_current = ( $crumb->is_current() ? ' aria-current="page"' : '' );
                    $render .= '<span' . $aria_current . '>' . $crumb->get_display() . '</span>';
                }
                if ( !$crumb->is_current() && $i < $items - 1 ) {
                    $render .= Builder::instance()->get_separator();
                }
                $render .= '</li>';
                $i++;
            }
        }
        $render .= '</' . $list . '>';
        $render .= '</nav>';
        $render .= $this->vars_override( $args, $id );
        $render .= '</div>';
        return $render;
    }

    /**
     * @param \Dev4Press\Plugin\BreadcrumbsPress\Data\Crumb[] $breadcrumbs
     * @param string                                          $name
     * @param bool                                            $pretty_print
     *
     * @return string
     */
    public function single_jsonld( array $breadcrumbs, string $name = '', bool $pretty_print = true ) : string {
        $jsonld = $this->jsonld_section( $breadcrumbs, $name );
        $render = '<script type="application/ld+json">';
        if ( $pretty_print ) {
            $render .= wp_json_encode( $jsonld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PRETTY_PRINT );
        } else {
            $render .= wp_json_encode( $jsonld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
        }
        $render .= '</script>';
        return $render;
    }

    /**
     * @param \Dev4Press\Plugin\BreadcrumbsPress\Data\Crumb[][] $breadcrumbs
     * @param bool                                              $pretty_print
     *
     * @return string
     */
    public function multi_jsonld( array $breadcrumbs, bool $pretty_print = true ) : string {
        $jsonld = array();
        foreach ( $breadcrumbs as $seq ) {
            $jsonld[] = $this->jsonld_section( $seq );
        }
        $render = '<script type="application/ld+json">';
        if ( $pretty_print ) {
            $render .= wp_json_encode( $jsonld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PRETTY_PRINT );
        } else {
            $render .= wp_json_encode( $jsonld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
        }
        $render .= '</script>';
        return $render;
    }

    public function vars_override( $args, $id ) : string {
        $vars = array();
        $alignments = array(
            'initial',
            'inherit',
            'flex-start',
            'center',
            'flex-end',
            'space-evenly',
            'space-between',
            'space-around'
        );
        if ( in_array( $args['align'] ?? '', $alignments, true ) ) {
            $vars[] = '--breadcrumbspress-base-block-align: ' . $args['align'] . ';';
        }
        $font_size = $args['font_size'] ?? '';
        if ( is_numeric( $font_size ) ) {
            $font_size = (float) $font_size;
            if ( is_finite( $font_size ) && $font_size > 0 ) {
                $vars[] = '--breadcrumbspress-base-font-size: ' . $font_size . 'px;';
            }
        }
        if ( !empty( $vars ) ) {
            $var_id = '#' . sanitize_html_class( $id );
            return '<style>' . PHP_EOL . $var_id . ' {' . PHP_EOL . DEV4PRESS_TAB . join( PHP_EOL . DEV4PRESS_TAB, $vars ) . PHP_EOL . '}' . PHP_EOL . '</style>';
        }
        return '';
    }

    private function jsonld_section( array $breadcrumbs, string $name = '' ) : array {
        $items = array();
        $order = 1;
        foreach ( $breadcrumbs as $crumb ) {
            if ( !empty( $crumb->url ) ) {
                $item = array(
                    '@type'    => 'ListItem',
                    'position' => $order,
                    'name'     => $crumb->get_title(),
                );
                if ( !$crumb->is_current() ) {
                    $item['item'] = $crumb->url;
                }
                $items[] = $item;
                $order++;
            }
        }
        $jsonld = array(
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $items,
        );
        if ( !empty( $name ) ) {
            $jsonld['name'] = $name;
        }
        return $jsonld;
    }

}
